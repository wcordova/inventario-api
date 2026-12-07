<?php

namespace App\Services;

use App\Models\Config\Unit;
use App\Models\Config\Warehouse;
use App\Models\Product\Product;
use App\Models\Product\ProductWallet;
use App\Models\Product\ProductWarehouse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class MobileProductService
{
    public function __construct(private ProductSkuService $skuService)
    {
    }

    public function create(Request $request): Product
    {
        $input = $this->validate($request, true);
        $sku = $this->resolveSku($input['sku'], null);

        $this->assertUniqueTitle($input['title'], null);
        $this->assertUniqueSku($sku, null);

        $defaults = $this->defaultsForUser();

        return DB::transaction(function () use ($request, $input, $sku, $defaults) {
            $product = Product::create([
                'title' => $input['title'],
                'sku' => $sku,
                'product_kind' => Product::KIND_SIMPLE,
                'product_categorie_id' => null,
                'price_general' => $input['price'],
                'price_company' => $input['price'],
                'description' => '',
                'is_discount' => 1,
                'max_discount' => 0,
                'is_gift' => 1,
                'disponibilidad' => 1,
                'state' => 1,
                'state_stock' => 3,
                'warranty_day' => 30,
                'tax_selected' => 1,
                'importe_iva' => 12,
            ]);

            $this->applyImage($request, $product, false);
            $this->upsertWallet($product, $defaults, $input['price']);
            $this->ensureWarehouse($product, $defaults);

            return $this->fresh($product);
        });
    }

    public function update(Request $request, int $id): Product
    {
        $product = Product::findOrFail($id);
        $input = $this->validate($request, false);
        $incomingSku = $input['sku'] !== '' ? $input['sku'] : (string) $product->sku;
        $sku = $this->resolveSku($incomingSku, $product->product_categorie_id ? (int) $product->product_categorie_id : null);

        $this->assertUniqueTitle($input['title'], $product->id);
        $this->assertUniqueSku($sku, $product->id);

        $defaults = $this->defaultsForUser();

        return DB::transaction(function () use ($request, $product, $input, $sku, $defaults) {
            $product->update([
                'title' => $input['title'],
                'sku' => $sku,
                'price_general' => $input['price'],
                'price_company' => $input['price'],
            ]);

            $this->applyImage($request, $product, true);
            $this->upsertWallet($product, $defaults, $input['price']);
            $this->ensureWarehouse($product, $defaults);

            return $this->fresh($product);
        });
    }

    private function validate(Request $request, bool $creating): array
    {
        $title = trim((string) $request->input('title', ''));
        $sku = trim((string) $request->input('sku', ''));
        $priceRaw = $request->input('price');

        if ($title === '') {
            throw new MobileProductException(422, 'El título es obligatorio.');
        }
        if ($priceRaw === null || $priceRaw === '' || ! is_numeric($priceRaw) || (float) $priceRaw < 0) {
            throw new MobileProductException(422, 'El precio debe ser un número mayor o igual a 0.');
        }
        if ($creating && $sku === '') {
            // El servicio de SKU lo genera si el tenant no está en modo manual.
        }

        $imagen = trim((string) $request->input('imagen', ''));
        if ($imagen !== '' && ! $request->hasFile('image')) {
            if (! filter_var($imagen, FILTER_VALIDATE_URL) || ! preg_match('#^https?://#i', $imagen)) {
                throw new MobileProductException(422, 'La URL de la imagen debe empezar con http:// o https://.');
            }
        }

        if ($request->hasFile('image')) {
            $file = $request->file('image');
            $allowed = ['jpg', 'jpeg', 'png', 'webp'];
            $extension = strtolower((string) $file->getClientOriginalExtension());
            if (! in_array($extension, $allowed, true)) {
                throw new MobileProductException(422, 'La imagen debe ser jpg, png o webp.');
            }
            if ($file->getSize() > 5 * 1024 * 1024) {
                throw new MobileProductException(422, 'La imagen no puede superar 5 MB.');
            }
        }

        return [
            'title' => $title,
            'sku' => $sku,
            'price' => round((float) $priceRaw, 2),
        ];
    }

    private function resolveSku(string $sku, ?int $categoryId): string
    {
        try {
            return $this->skuService->resolve($sku, $categoryId);
        } catch (RuntimeException $e) {
            throw new MobileProductException(422, $e->getMessage());
        }
    }

    private function assertUniqueTitle(string $title, ?int $ignoreId): void
    {
        $query = Product::where('title', $title);
        if ($ignoreId) {
            $query->where('id', '<>', $ignoreId);
        }
        if ($query->first()) {
            throw new MobileProductException(409, 'EL NOMBRE DEL PRODUCTO YA EXISTE');
        }
    }

    private function assertUniqueSku(string $sku, ?int $ignoreId): void
    {
        $query = Product::where('sku', $sku);
        if ($ignoreId) {
            $query->where('id', '<>', $ignoreId);
        }
        if ($query->first()) {
            throw new MobileProductException(409, 'EL SKU DEL PRODUCTO YA EXISTE');
        }
    }

    /**
     * @return array{warehouse: Warehouse, unit: Unit, sucursale_id: int}
     */
    private function defaultsForUser(): array
    {
        $user = auth('api')->user();
        if (! $user || ! $user->sucursale_id) {
            throw new MobileProductException(422, 'La usuaria no tiene sucursal asignada.');
        }

        $warehouse = Warehouse::where('state', 1)
            ->where('sucursale_id', $user->sucursale_id)
            ->orderBy('id')
            ->first();
        if (! $warehouse) {
            throw new MobileProductException(422, 'No hay un almacén activo en la sucursal.');
        }

        $unit = Unit::where('state', 1)->orderBy('id')->first();
        if (! $unit) {
            throw new MobileProductException(422, 'No hay una unidad activa para asignar el precio.');
        }

        return [
            'warehouse' => $warehouse,
            'unit' => $unit,
            'sucursale_id' => (int) $user->sucursale_id,
        ];
    }

    private function applyImage(Request $request, Product $product, bool $isUpdate): void
    {
        if ($request->hasFile('image')) {
            $filePath = $request->file('image')->store('uploads', 's3');
            if ($filePath == false) {
                if ($isUpdate && $product->imagen && ! $this->isRemoteUrl($product->imagen)) {
                    Storage::delete($product->imagen);
                }
                $path = Storage::putFile('products', $request->file('image'));
                $product->update(['imagen' => $path]);
            } else {
                $url = Storage::disk('s3')->url($filePath);
                $product->update(['imagen' => $url]);
            }

            return;
        }

        $imageUrl = trim((string) $request->input('imagen', ''));
        if ($imageUrl === '') {
            return;
        }

        $product->update(['imagen' => $imageUrl]);
    }

    private function upsertWallet(Product $product, array $defaults, float $price): void
    {
        $wallet = ProductWallet::where('product_id', $product->id)
            ->where('type_client', 1)
            ->where('sucursale_id', $defaults['sucursale_id'])
            ->where('unit_id', $defaults['unit']->id)
            ->first();

        if ($wallet) {
            $wallet->update(['price' => $price]);

            return;
        }

        ProductWallet::create([
            'product_id' => $product->id,
            'type_client' => 1,
            'sucursale_id' => $defaults['sucursale_id'],
            'unit_id' => $defaults['unit']->id,
            'price' => $price,
        ]);
    }

    private function ensureWarehouse(Product $product, array $defaults): void
    {
        $row = ProductWarehouse::where('product_id', $product->id)
            ->where('warehouse_id', $defaults['warehouse']->id)
            ->where('unit_id', $defaults['unit']->id)
            ->first();

        if ($row) {
            return;
        }

        ProductWarehouse::create([
            'product_id' => $product->id,
            'warehouse_id' => $defaults['warehouse']->id,
            'unit_id' => $defaults['unit']->id,
            'stock' => 0,
            'umbral' => 0,
            'state_stock' => 3,
        ]);
    }

    private function fresh(Product $product): Product
    {
        return $product->fresh()->load([
            'product_categorie',
            'warehouses.warehouse',
            'warehouses.unit',
            'wallets.unit',
            'wallets.sucursale',
        ]);
    }

    private function isRemoteUrl(?string $value): bool
    {
        return is_string($value) && (str_contains($value, 'https://') || str_contains($value, 'http://'));
    }
}
