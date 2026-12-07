<?php

namespace App\Http\Resources\Product;

use App\Models\Product\Product;
use App\Support\ProductSizeLabel;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProductResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $payload = $this->payloadFor($this->resource);

        if ((int) $this->resource->product_kind === Product::KIND_PARENT && $this->resource->relationLoaded('variants')) {
            $variants = $this->resource->variants
                ->sort(function ($left, $right) {
                    return ProductSizeLabel::sortKey((string) $left->size_label) <=> ProductSizeLabel::sortKey((string) $right->size_label);
                })
                ->values();

            $payload['variants'] = $variants->map(function (Product $variant) {
                $variant->setRelation('parent', $this->resource);
                if ($this->resource->relationLoaded('wallets')) {
                    $variant->setRelation('wallets', $this->resource->wallets);
                }
                if ($this->resource->relationLoaded('product_categorie')) {
                    $variant->setRelation('product_categorie', $this->resource->product_categorie);
                }

                return $this->payloadFor($variant);
            })->all();

            $payload['variants_count'] = $variants->count();
            $payload['stock_total'] = $this->number($this->stockTotal($variants));
            $payload['sizes_below_threshold'] = $this->sizesBelowThreshold($variants);
            $payload['stock_rows'] = $this->aggregatedStockRows($variants);
        }

        return $payload;
    }

    /**
     * @return array<string, mixed>
     */
    private function payloadFor(Product $product): array
    {
        $pricing = $this->pricingSource($product);
        $imageSource = $pricing->imagen ? $pricing : $product;

        return [
            "id" => $product->id,
            "title" => $product->title,
            "sku" => $product->sku,
            "imagen" => $imageSource->product_imagen,
            "product_categorie_id" => $pricing->product_categorie_id,
            "product_categorie" => $pricing->product_categorie ? [
                "id" => $pricing->product_categorie->id,
                "name" => $pricing->product_categorie->title,
            ] : null,
            "price_general" => $this->number($pricing->price_general),
            "price_company" => $this->number($pricing->price_company),
            "description" => $pricing->description,
            "is_discount" => $pricing->is_discount,
            "max_discount" => $this->number($pricing->max_discount),
            "is_gift" => $pricing->is_gift,
            "disponibilidad" => $pricing->disponibilidad,
            "state" => $product->state,
            "state_stock" => $product->state_stock,
            "warranty_day" => $pricing->warranty_day,
            "tax_selected" => $pricing->tax_selected,
            "importe_iva" => $this->number($pricing->importe_iva),
            "created_at" => $product->created_at?->format("Y/m/d h:i A"),
            "product_kind" => (int) ($product->product_kind ?: Product::KIND_SIMPLE),
            "parent_id" => $product->parent_id,
            "size_label" => $product->size_label,
            "size_type" => $pricing->size_type ? (int) $pricing->size_type : ($product->size_type ? (int) $product->size_type : null),
            "warehouses" => $product->warehouses->map(fn ($warehouse) => $this->warehousePayload($warehouse))->values()->all(),
            "wallets" => $this->walletPayloads($pricing),
        ];
    }

    private function pricingSource(Product $product): Product
    {
        if ((int) $product->product_kind === Product::KIND_VARIANT
            && $product->relationLoaded('parent')
            && $product->parent) {
            return $product->parent;
        }

        return $product;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function walletPayloads(Product $product): array
    {
        return $product->wallets->sortByDesc("id")->map(function ($wallet) {
            return [
                "id" => $wallet->id,
                "type_client" => $wallet->type_client,
                "type_client_name" => $wallet->type_client == 1 ? 'Cliente Final' : 'Cliente Empresa',
                "sucursale_id" => $wallet->sucursale_id,
                "sucursale" => $wallet->sucursale ? [
                    "name" => $wallet->sucursale->name,
                ] : null,
                "unit_id" => $wallet->unit_id,
                "unit" => [
                    "name" => $wallet->unit?->name,
                ],
                "price" => $this->number($wallet->price),
            ];
        })->values()->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function warehousePayload(mixed $warehouse): array
    {
        return [
            "id" => $warehouse->id,
            "warehouse_id" => $warehouse->warehouse_id,
            "warehouse" => [
                "name" => $warehouse->warehouse?->name,
            ],
            "unit_id" => $warehouse->unit_id,
            "unit" => [
                "name" => $warehouse->unit?->name,
            ],
            "stock" => $this->number($warehouse->stock),
            "umbral" => $warehouse->umbral,
            "state_stock" => $warehouse->state_stock,
        ];
    }

    /**
     * @param  \Illuminate\Support\Collection<int, Product>  $variants
     * @return list<array<string, mixed>>
     */
    private function aggregatedStockRows($variants): array
    {
        $rows = [];
        foreach ($variants as $variant) {
            if (!$variant->relationLoaded('warehouses')) {
                continue;
            }
            foreach ($variant->warehouses as $warehouse) {
                $key = $warehouse->warehouse_id.'-'.$warehouse->unit_id;
                if (!isset($rows[$key])) {
                    $rows[$key] = $this->warehousePayload($warehouse);
                    continue;
                }
                $rows[$key]['stock'] = $this->number(((float) $rows[$key]['stock']) + (float) $warehouse->stock);
            }
        }

        return array_values($rows);
    }

    /**
     * @param  \Illuminate\Support\Collection<int, Product>  $variants
     */
    private function stockTotal($variants): float
    {
        $total = 0.0;
        foreach ($variants as $variant) {
            if (!$variant->relationLoaded('warehouses')) {
                continue;
            }
            foreach ($variant->warehouses as $warehouse) {
                $total += (float) $warehouse->stock;
            }
        }

        return $total;
    }

    /**
     * @param  \Illuminate\Support\Collection<int, Product>  $variants
     */
    private function sizesBelowThreshold($variants): int
    {
        $count = 0;
        foreach ($variants as $variant) {
            if ((int) $variant->state === 0 || !$variant->relationLoaded('warehouses')) {
                continue;
            }
            foreach ($variant->warehouses as $warehouse) {
                $threshold = (float) $warehouse->umbral;
                if ($threshold > 0 && (float) $warehouse->stock <= $threshold) {
                    $count++;
                    break;
                }
            }
        }

        return $count;
    }

    private function number(mixed $value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }

        return (float) $value;
    }
}
