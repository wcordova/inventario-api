<?php

namespace App\Imports\Product;

use App\Models\Config\Unit;
use Illuminate\Support\Str;
use App\Models\Product\Product;
use App\Models\Config\Sucursale;
use App\Models\Config\Warehouse;
use App\Models\Product\ProductWallet;
use App\Models\Config\ProductCategorie;
use Illuminate\Database\Eloquent\Model;
use Maatwebsite\Excel\Concerns\ToModel;
use App\Models\Product\ProductWarehouse;
use App\Services\ProductSkuService;
use Maatwebsite\Excel\Concerns\Importable;
use Maatwebsite\Excel\Concerns\SkipsEmptyRows;
use Maatwebsite\Excel\Concerns\SkipsFailures;
use Maatwebsite\Excel\Concerns\SkipsOnFailure;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Maatwebsite\Excel\Concerns\WithValidation;
use RuntimeException;

class ImportExcelProducts implements ToModel, WithHeadingRow, WithValidation, SkipsOnFailure, SkipsEmptyRows
{
    use Importable, SkipsFailures;

    public array $created = [];
    public array $updated = [];
    public array $skipped = [];

    public function model(array $row): ?Model
    {
        $nombre = trim((string) ($row['nombre_producto'] ?? ''));
        $sku = trim((string) ($row['sku'] ?? ''));

        if ($nombre === '') {
            return null;
        }

        $product_categorie = ProductCategorie::where('title', 'ilike', Str::lower((string) ($row['categoria'] ?? '')))->first();
        $warehouse = Warehouse::where('name', 'ilike', Str::lower((string) ($row['almacen'] ?? '')))->first();
        $unit = Unit::where('name', 'ilike', Str::lower((string) ($row['unidad_almacen'] ?? '')))->first();
        $sucursale = Sucursale::where('name', 'ilike', Str::lower((string) ($row['sucursal'] ?? '')))->first();
        $unit_price = Unit::where('name', 'ilike', Str::lower((string) ($row['unidad_precio'] ?? '')))->first();

        $missing = [];
        if (!$product_categorie) $missing[] = 'categoria';
        if (!$warehouse) $missing[] = 'almacen';
        if (!$unit) $missing[] = 'unidad_almacen';
        if (!$sucursale) $missing[] = 'sucursal';
        if (!$unit_price) $missing[] = 'unidad_precio';

        if ($missing) {
            $this->skipped[] = [
                'sku' => $sku,
                'nombre_producto' => $nombre,
                'reason' => 'No se encontraron: ' . implode(', ', $missing),
            ];

            return null;
        }

        $skuService = app(ProductSkuService::class);
        $productBySku = $sku !== '' ? Product::where('sku', $sku)->first() : null;
        $productByTitle = Product::where('title', $nombre)->first();

        // Mismo título, distinto SKU → conflicto
        if ($productByTitle && $productBySku && $productByTitle->id !== $productBySku->id) {
            $this->skipped[] = [
                'sku' => $sku,
                'nombre_producto' => $nombre,
                'reason' => 'Ya existe un producto con ese nombre y otro SKU',
            ];

            return null;
        }

        // Si no hay SKU pero sí existe por nombre → actualizar ese producto
        if (!$productBySku && $productByTitle) {
            $productBySku = $productByTitle;
            $sku = $productByTitle->sku;
        }

        try {
            $sku = $skuService->resolve($sku === '' ? null : $sku, $product_categorie->id);
        } catch (RuntimeException $e) {
            $this->skipped[] = [
                'sku' => $sku,
                'nombre_producto' => $nombre,
                'reason' => $e->getMessage(),
            ];

            return null;
        }

        // Re-buscar por SKU resuelto (por si se generó o se reutilizó)
        if (!$productBySku) {
            $productBySku = Product::where('sku', $sku)->first();
        }

        $disponibilidad = $this->mapDisponibilidad($row['disponibilidad'] ?? null);
        $tax_selected = $this->mapTaxSelected($row['tipo_impuesto'] ?? null);
        $is_gift = Str::upper(trim((string) ($row['es_regalo'] ?? 'NO'))) === 'SI' ? 2 : 1;
        $state = Str::upper(trim((string) ($row['estado'] ?? 'ACTIVO'))) === 'ACTIVO' ? 1 : 2;
        $descuento = $row['descuento'] ?? null;
        $is_discount = ($descuento !== null && $descuento !== '' && (float) $descuento > 0) ? 2 : 1;
        $type_client = Str::upper(trim((string) ($row['tipo_de_cliente'] ?? ''))) === 'CLIENTE FINAL' ? 1 : 2;
        $imagen = trim((string) ($row['imagen'] ?? ''));
        $stock = (float) ($row['stock'] ?? 0);
        $umbral = (float) ($row['umbral'] ?? 0);

        $payload = [
            'title' => $nombre,
            'sku' => $sku,
            'imagen' => $imagen !== '' ? $imagen : ($productBySku->imagen ?? ''),
            'product_categorie_id' => $product_categorie->id,
            'price_general' => $row['precio_general'],
            'price_company' => $row['precio_empresa'],
            'description' => $row['descripcion'] ?? '',
            'is_discount' => $is_discount,
            'max_discount' => $is_discount === 2 ? (float) $descuento : 0,
            'is_gift' => $is_gift,
            'disponibilidad' => $disponibilidad,
            'state' => $state,
            'warranty_day' => (int) ($row['dias_garantia'] ?? 0),
            'tax_selected' => $tax_selected,
            'importe_iva' => $row['importe_iva'] ?? 0,
        ];

        if ($productBySku) {
            $productBySku->update($payload);
            $this->upsertWarehouse($productBySku->id, $warehouse->id, $unit->id, $stock, $umbral);
            $this->upsertWallet($productBySku->id, $type_client, $sucursale->id, $unit_price->id, (float) $row['precio']);

            $this->updated[] = [
                'sku' => $sku,
                'nombre_producto' => $nombre,
                'product_id' => $productBySku->id,
                'stock_set' => $stock,
            ];

            return null;
        }

        $product = Product::create($payload);

        ProductWarehouse::create([
            'product_id' => $product->id,
            'warehouse_id' => $warehouse->id,
            'unit_id' => $unit->id,
            'stock' => $stock,
            'umbral' => $umbral,
        ]);

        ProductWallet::create([
            'product_id' => $product->id,
            'type_client' => $type_client,
            'sucursale_id' => $sucursale->id,
            'unit_id' => $unit_price->id,
            'price' => (float) $row['precio'],
        ]);

        $this->created[] = [
            'sku' => $sku,
            'nombre_producto' => $nombre,
            'product_id' => $product->id,
        ];

        return $product;
    }

    public function rules(): array
    {
        return [
            'nombre_producto' => ['required'],
            'sku' => ['nullable'],
            'categoria' => ['required'],
            'precio_general' => ['required', 'numeric'],
            'precio_empresa' => ['required', 'numeric'],
            'descripcion' => ['nullable'],
            'tipo_impuesto' => ['required'],
            'importe_iva' => ['required', 'numeric'],
            'estado' => ['required'],
            'dias_garantia' => ['required', 'numeric'],
            'disponibilidad' => ['required'],
            'unidad_almacen' => ['required'],
            'almacen' => ['required'],
            'stock' => ['required', 'numeric'],
            'umbral' => ['required', 'numeric'],
            'sucursal' => ['required'],
            'unidad_precio' => ['required'],
            'tipo_de_cliente' => ['required'],
            'precio' => ['required', 'numeric'],
            'imagen' => ['nullable'],
            'es_regalo' => ['nullable'],
            'descuento' => ['nullable'],
        ];
    }

    private function mapDisponibilidad(mixed $value): int
    {
        $v = Str::upper(trim((string) $value));
        $v = Str::of($v)->replace('_', ' ')->toString();

        return match (true) {
            in_array($v, ['NO VENDER SIN STOCK', 'NO ATENDER SIN STOCK', '2'], true) => 2,
            in_array($v, ['VENDER SIN STOCK', 'ATENDER SIN STOCK', '1'], true) => 1,
            default => 1,
        };
    }

    private function mapTaxSelected(mixed $value): int
    {
        $v = Str::upper(trim((string) $value));

        return match (true) {
            in_array($v, ['LIBRE DE IMPUESTO', '2'], true) => 2,
            default => 1,
        };
    }

    private function upsertWarehouse(int $productId, int $warehouseId, int $unitId, float $stock, float $umbral): void
    {
        $existing = ProductWarehouse::where('product_id', $productId)
            ->where('warehouse_id', $warehouseId)
            ->where('unit_id', $unitId)
            ->first();

        if ($existing) {
            $existing->update([
                'stock' => $stock,
                'umbral' => $umbral,
            ]);

            return;
        }

        ProductWarehouse::create([
            'product_id' => $productId,
            'warehouse_id' => $warehouseId,
            'unit_id' => $unitId,
            'stock' => $stock,
            'umbral' => $umbral,
        ]);
    }

    private function upsertWallet(int $productId, int $typeClient, int $sucursaleId, int $unitId, float $price): void
    {
        $existing = ProductWallet::where('product_id', $productId)
            ->where('type_client', $typeClient)
            ->where('sucursale_id', $sucursaleId)
            ->where('unit_id', $unitId)
            ->first();

        if ($existing) {
            $existing->update(['price' => $price]);

            return;
        }

        ProductWallet::create([
            'product_id' => $productId,
            'type_client' => $typeClient,
            'sucursale_id' => $sucursaleId,
            'unit_id' => $unitId,
            'price' => $price,
        ]);
    }
}
