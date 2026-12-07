<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Product\Product;
use App\Models\Product\ProductWallet;
use App\Models\Product\ProductWarehouse;
use App\Support\ProductSizeLabel;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;

class ProductVariantService
{
    /**
     * @param  array<string, mixed>  $parentData
     * @param  list<array<string, mixed>>  $variants
     * @param  list<array<string, mixed>>  $wallets
     */
    public function createParentWithVariants(array $parentData, array $variants, array $wallets): Product
    {
        $variants = $this->normalizeVariants($variants);
        if ($variants === []) {
            throw new InvalidArgumentException('Agrega al menos una talla.');
        }

        $parentData['size_type'] = ProductSizeLabel::assertType((int) ($parentData['size_type'] ?? 0));

        return DB::transaction(function () use ($parentData, $variants, $wallets) {
            $parentData['product_kind'] = Product::KIND_PARENT;
            $parentData['parent_id'] = null;
            $parentData['size_label'] = null;
            $parentData['color_label'] = null;
            $parentData['state_stock'] = $parentData['state_stock'] ?? 1;

            $parent = Product::create($parentData);
            $this->createWallets($parent, $wallets);

            foreach ($variants as $variant) {
                $this->createVariantRecord($parent, $variant['size_label'], $variant['sku'], $variant['warehouses']);
            }

            return $parent->fresh(['variants']);
        });
    }

    /**
     * @param  list<array<string, mixed>>  $warehouses
     */
    public function addVariant(Product $parent, string $sizeLabel, ?string $sku, array $warehouses): Product
    {
        if ((int) $parent->product_kind !== Product::KIND_PARENT) {
            throw new InvalidArgumentException('Solo un producto con variantes puede recibir tallas.');
        }

        $sizeLabel = ProductSizeLabel::normalize($sizeLabel);
        $this->assertSizeAvailable($parent, $sizeLabel);

        return DB::transaction(function () use ($parent, $sizeLabel, $sku, $warehouses) {
            return $this->createVariantRecord($parent, $sizeLabel, $sku, $warehouses);
        });
    }

    public function propagate(Product $parent): void
    {
        if ((int) $parent->product_kind !== Product::KIND_PARENT) {
            return;
        }

        $parent->load('variants');

        foreach ($parent->variants as $variant) {
            $data = [
                'title' => ProductSizeLabel::variantTitle((string) $parent->title, (string) $variant->size_label),
                'imagen' => $parent->imagen,
                'product_categorie_id' => $parent->product_categorie_id,
                'price_general' => $parent->price_general,
                'price_company' => $parent->price_company,
                'description' => $parent->description,
                'is_discount' => $parent->is_discount,
                'max_discount' => $parent->max_discount,
                'is_gift' => $parent->is_gift,
                'disponibilidad' => $parent->disponibilidad,
                'warranty_day' => $parent->warranty_day,
                'tax_selected' => $parent->tax_selected,
                'importe_iva' => $parent->importe_iva,
            ];

            if ((int) $parent->state === 0) {
                $data['state'] = 0;
            }

            $variant->update($data);
        }
    }

    /**
     * @return 'deleted'|'deactivated'
     */
    public function removeVariant(Product $variant, bool $deactivateOnly = false): string
    {
        if ((int) $variant->product_kind !== Product::KIND_VARIANT) {
            throw new InvalidArgumentException('El producto indicado no es una talla.');
        }

        $stock = $this->totalStock($variant);
        if ($stock > 0) {
            throw new RuntimeException('Esta talla tiene stock. Ajusta o traslada las existencias antes de quitarla.');
        }

        if ($deactivateOnly || $this->hasHistory($variant)) {
            $variant->update(['state' => 0]);

            return 'deactivated';
        }

        ProductWarehouse::where('product_id', $variant->id)->delete();
        $variant->delete();

        return 'deleted';
    }

    public function deleteCatalogProduct(Product $product): void
    {
        if ((int) $product->product_kind !== Product::KIND_PARENT) {
            if ((int) $product->product_kind === Product::KIND_VARIANT) {
                $this->removeVariant($product);

                return;
            }

            $product->delete();

            return;
        }

        $product->load('variants');
        foreach ($product->variants as $variant) {
            if ($this->totalStock($variant) > 0 || $this->hasHistory($variant)) {
                throw new RuntimeException('El modelo tiene tallas con stock o historial. Desactiva las tallas; no se puede eliminar el modelo.');
            }
        }

        DB::transaction(function () use ($product) {
            foreach ($product->variants as $variant) {
                ProductWarehouse::where('product_id', $variant->id)->delete();
                $variant->delete();
            }
            $product->delete();
        });
    }

    /**
     * @param  list<int>  $productIds
     * @return array{message:int,message_text:string}|null
     */
    public function guardMovableIds(array $productIds): ?array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $productIds))));
        if ($ids === []) {
            return null;
        }

        $parent = Product::query()
            ->whereIn('id', $ids)
            ->where('product_kind', Product::KIND_PARENT)
            ->first();

        if (!$parent) {
            return null;
        }

        return [
            'message' => 403,
            'message_text' => "El modelo \"{$parent->title}\" no se vende ni mueve stock. Elige una talla.",
        ];
    }

    /**
     * @param  mixed  $details
     * @return list<int>
     */
    public function productIdsFromDetails(mixed $details): array
    {
        if (!is_array($details)) {
            return [];
        }

        $ids = [];
        foreach ($details as $detail) {
            if (!is_array($detail)) {
                continue;
            }
            $id = $detail['product']['id'] ?? $detail['product_id'] ?? null;
            if ($id) {
                $ids[] = (int) $id;
            }
        }

        return $ids;
    }

    public function totalStock(Product $product): float
    {
        return (float) ProductWarehouse::where('product_id', $product->id)->sum('stock');
    }

    public function hasHistory(Product $product): bool
    {
        $schema = $product->getSchema();
        $tables = [
            'sale_details',
            'purchase_details',
            'transport_details',
            'refound_products',
            'conversions',
            'sale_detail_attentions',
            'product_stock_initials',
        ];

        foreach ($tables as $table) {
            $exists = DB::selectOne(
                'SELECT 1 AS ok FROM information_schema.tables WHERE table_schema = ? AND table_name = ?',
                [$schema, $table]
            );
            if (!$exists) {
                continue;
            }

            $found = DB::table($schema.'.'.$table)->where('product_id', $product->id)->exists();
            if ($found) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  list<array<string, mixed>>  $variants
     * @return list<array{size_label:string,sku:?string,warehouses:list<array<string,mixed>>}>
     */
    private function normalizeVariants(array $variants): array
    {
        $normalized = [];
        $seen = [];

        foreach ($variants as $variant) {
            if (!is_array($variant)) {
                throw new InvalidArgumentException('Cada talla debe ser un objeto.');
            }

            $sizeLabel = ProductSizeLabel::normalize((string) ($variant['size_label'] ?? ''));
            $key = mb_strtolower($sizeLabel);
            if (isset($seen[$key])) {
                throw new InvalidArgumentException("La talla {$sizeLabel} está repetida.");
            }
            $seen[$key] = true;

            $sku = trim((string) ($variant['sku'] ?? ''));
            $normalized[] = [
                'size_label' => $sizeLabel,
                'sku' => $sku !== '' ? $sku : null,
                'warehouses' => $this->normalizeWarehouses($variant['warehouses'] ?? []),
            ];
        }

        return $normalized;
    }

    /**
     * @param  mixed  $rows
     * @return list<array{warehouse_id:int,unit_id:int,stock:float,umbral:float}>
     */
    private function normalizeWarehouses(mixed $rows): array
    {
        if ($rows === null || $rows === '') {
            return [];
        }
        if (!is_array($rows)) {
            throw new InvalidArgumentException('Las existencias de la talla no tienen un formato válido.');
        }

        $warehouses = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                throw new InvalidArgumentException('Cada existencia de la talla debe indicar almacén y unidad.');
            }
            $warehouseId = (int) ($row['warehouse_id'] ?? 0);
            $unitId = (int) ($row['unit_id'] ?? 0);
            if ($warehouseId <= 0 || $unitId <= 0) {
                throw new InvalidArgumentException('Cada existencia de la talla debe indicar almacén y unidad.');
            }

            $stock = (float) ($row['stock'] ?? 0);
            $umbral = (float) ($row['umbral'] ?? 0);
            if ($stock < 0 || $umbral < 0) {
                throw new InvalidArgumentException('El stock y el umbral de la talla no pueden ser negativos.');
            }

            $warehouses[] = [
                'warehouse_id' => $warehouseId,
                'unit_id' => $unitId,
                'stock' => $stock,
                'umbral' => $umbral,
            ];
        }

        return $warehouses;
    }

    /**
     * @param  list<array<string, mixed>>  $warehouses
     */
    private function createVariantRecord(Product $parent, string $sizeLabel, ?string $sku, array $warehouses): Product
    {
        $sku = $this->resolveVariantSku($parent, $sizeLabel, $sku);
        if (Product::where('sku', $sku)->exists()) {
            throw new RuntimeException("El SKU {$sku} ya existe.");
        }

        $title = ProductSizeLabel::variantTitle((string) $parent->title, $sizeLabel);
        if (Product::where('title', $title)->exists()) {
            throw new RuntimeException("Ya existe un producto con el nombre {$title}.");
        }

        $variant = Product::create([
            'title' => $title,
            'sku' => $sku,
            'imagen' => $parent->imagen,
            'product_categorie_id' => $parent->product_categorie_id,
            'price_general' => $parent->price_general,
            'price_company' => $parent->price_company,
            'description' => $parent->description,
            'is_discount' => $parent->is_discount,
            'max_discount' => $parent->max_discount,
            'is_gift' => $parent->is_gift,
            'disponibilidad' => $parent->disponibilidad,
            'state' => 1,
            'state_stock' => $parent->state_stock ?? 1,
            'warranty_day' => $parent->warranty_day,
            'tax_selected' => $parent->tax_selected,
            'importe_iva' => $parent->importe_iva,
            'parent_id' => $parent->id,
            'product_kind' => Product::KIND_VARIANT,
            'size_label' => $sizeLabel,
        ]);

        foreach ($this->normalizeWarehouses($warehouses) as $row) {
            ProductWarehouse::create([
                'product_id' => $variant->id,
                'warehouse_id' => $row['warehouse_id'],
                'unit_id' => $row['unit_id'],
                'stock' => $row['stock'],
                'umbral' => $row['umbral'],
                'state_stock' => 1,
            ]);
        }

        return $variant;
    }

    private function resolveVariantSku(Product $parent, string $sizeLabel, ?string $sku): string
    {
        $sku = trim((string) $sku);
        if ($sku !== '') {
            return $sku;
        }

        $base = $parent->sku.'-'.ProductSizeLabel::skuSuffix($sizeLabel);
        if (strlen($base) > 100) {
            throw new RuntimeException('El SKU de la talla supera 100 caracteres. Acorta el SKU del modelo.');
        }
        $candidate = $base;
        $suffix = 2;
        while (Product::where('sku', $candidate)->exists()) {
            $candidate = $base.'-'.$suffix;
            $suffix++;
            if ($suffix > 50) {
                throw new RuntimeException('No se pudo generar un SKU único para la talla '.$sizeLabel.'.');
            }
        }

        return $candidate;
    }

    private function assertSizeAvailable(Product $parent, string $sizeLabel): void
    {
        $exists = Product::query()
            ->where('parent_id', $parent->id)
            ->whereRaw('lower(size_label) = ?', [mb_strtolower($sizeLabel)])
            ->exists();

        if ($exists) {
            throw new RuntimeException("La talla {$sizeLabel} ya existe en este modelo.");
        }
    }

    /**
     * @param  list<array<string, mixed>>  $wallets
     */
    private function createWallets(Product $parent, array $wallets): void
    {
        foreach ($wallets as $wallet) {
            if (!is_array($wallet)) {
                continue;
            }
            ProductWallet::create([
                'product_id' => $parent->id,
                'type_client' => $wallet['type_client'],
                'sucursale_id' => $wallet['sucursale_id'] ?? null,
                'unit_id' => $wallet['unit_id'],
                'price' => $wallet['price'],
            ]);
        }
    }
}
