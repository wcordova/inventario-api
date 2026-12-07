<?php

namespace App\Http\Controllers\Product;

use App\Models\Config\Unit;
use Illuminate\Http\Request;
use App\Models\Product\Product;
use App\Imports\ImportExcelDemo;
use App\Models\Config\Sucursale;
use App\Models\Config\Warehouse;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Gate;
use Maatwebsite\Excel\Facades\Excel;
use App\Models\Product\ProductWallet;
use App\Models\Config\ProductCategorie;
use Illuminate\Support\Facades\Storage;
use App\Models\Product\ProductWarehouse;
use App\Imports\Product\ImportExcelProducts;
use App\Exports\Product\ProductDownloadExcel;
use App\Http\Resources\Product\ProductResource;
use App\Http\Resources\Product\ProductCollection;
use App\Services\ProductSkuService;
use App\Services\ProductVariantService;
use App\Support\ProductSizeLabel;
use Barryvdh\DomPDF\Facade\Pdf;
use Picqer\Barcode\BarcodeGeneratorPNG;
use InvalidArgumentException;
use RuntimeException;

class ProductController extends Controller
{
    protected $schema;

    public function __construct()
    {
        $this->schema = request()->tenant ?? 'public';
    }

    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        Gate::authorize("viewAny",Product::class);
        $search = $request->search;
        $categorie_id = $request->product_categorie_id;
        $warehouse_id = $request->warehouse_id;
        $unit_id = $request->unit_id;
        $sucursale_id = $request->sucursale_id;
        $disponibilidad = $request->disponibilidad;
        $is_gift = $request->is_gift;

        $includeVariants = filter_var($request->input('include_variants', false), FILTER_VALIDATE_BOOLEAN);

        $products = Product::with($this->productRelations())
                            ->filterAdvance($search,$categorie_id,$warehouse_id,$unit_id,$sucursale_id,$disponibilidad,$is_gift)
                            ->when(!$includeVariants, fn ($query) => $query->catalog())
                            ->orderBy("id","desc")
                            ->paginate(15);

        return response()->json([
            "total" => $products->total(),
            "total_page" => $products->lastPage(),
            "products" => ProductCollection::make($products),
        ]);
    }

    public function config(ProductSkuService $skuService) {
        $sucursales = Sucursale::where("state",1)->get();
        $warehouses = Warehouse::where("state",1)->get();
        $units = Unit::where("state",1)->get();
        $categories = ProductCategorie::where("state",1)->get();

        return response()->json([
            "sucursales" => $sucursales->map(function($sucursale) {
                return [
                    "id" => $sucursale->id,
                    "name" => $sucursale->name
                ];
            }),
            "warehouses" => $warehouses->map(function($warehouse) {
                return [
                    "id" => $warehouse->id,
                    "name" => $warehouse->name
                ];
            }),
            "units" => $units->map(function($unit) {
                return [
                    "id" => $unit->id,
                    "name" => $unit->name,
                    "conversions" => $unit->conversions->map(function($conversion) {
                        return [
                            "id" => $conversion->unit_to->id,
                            "name" => $conversion->unit_to->name,
                        ];
                    })
                ];
            }),
            "categories" => $categories->map(function($categorie) {
                return [
                    "id" => $categorie->id,
                    "name" => $categorie->title,
                    "sku_prefix" => $categorie->sku_prefix,
                    "suggest_variants" => $this->suggestedSizeType($categorie->title) !== null,
                    "suggested_size_type" => $this->suggestedSizeType($categorie->title),
                ];
            }),
            "sku" => $skuService->config(request()->integer('product_categorie_id') ?: null),
            "size_types" => ProductSizeLabel::catalogs(),
        ]);
    }

    public function next_sku(Request $request, ProductSkuService $skuService)
    {
        try {
            $categoryId = $request->integer('product_categorie_id') ?: null;

            return response()->json([
                "sku" => $skuService->allocate($categoryId),
                "prefix" => $skuService->resolvePrefix($categoryId),
            ]);
        } catch (RuntimeException $e) {
            return response()->json([
                "message" => 403,
                "message_text" => $e->getMessage(),
            ], 403);
        }
    }

    public function download_excel(Request $request) {
        $search = $request->get("search");
        $categorie_id = $request->get("product_categorie_id");
        $warehouse_id = $request->get("warehouse_id");
        $unit_id = $request->get("unit_id");
        $sucursale_id = $request->get("sucursale_id");
        $disponibilidad = $request->get("disponibilidad");
        $is_gift = $request->get("is_gift");

        $products = Product::from("$this->schema.products")
                            ->filterAdvance($search,$categorie_id,$warehouse_id,$unit_id,$sucursale_id,$disponibilidad,$is_gift)
                            ->sellable()
                            ->orderBy("id","desc")
                            ->get();

        return Excel::download(new ProductDownloadExcel($products),"lista_products.xlsx");
    }

    /**
     * PDF hoja carta: etiquetas SKU + código de barras (Code128) en columnas.
     * Respeta los mismos filtros que el excel de productos.
     */
    public function barcodes_pdf(Request $request)
    {
        $search = $request->get("search");
        $categorie_id = $request->get("product_categorie_id");
        $warehouse_id = $request->get("warehouse_id");
        $unit_id = $request->get("unit_id");
        $sucursale_id = $request->get("sucursale_id");
        $disponibilidad = $request->get("disponibilidad");
        $is_gift = $request->get("is_gift");
        $cols = max(2, min(4, (int) $request->get('cols', 3)));

        $products = Product::from("$this->schema.products")
            ->with('product_categorie')
            ->filterAdvance($search, $categorie_id, $warehouse_id, $unit_id, $sucursale_id, $disponibilidad, $is_gift)
            ->sellable()
            ->whereNotNull('sku')
            ->where('sku', '<>', '')
            ->orderBy('sku')
            ->get(['id', 'title', 'sku', 'product_categorie_id']);

        $generator = new BarcodeGeneratorPNG();
        $labels = [];

        foreach ($products as $product) {
            $sku = trim((string) $product->sku);
            if ($sku === '') {
                continue;
            }
            try {
                $png = $generator->getBarcode($sku, $generator::TYPE_CODE_128, 1, 36);
                $barcode = 'data:image/png;base64,'.base64_encode($png);
            } catch (\Throwable $e) {
                $barcode = null;
            }
            $labels[] = [
                'sku' => $sku,
                'title' => $product->title,
                'categorie' => optional($product->product_categorie)->title,
                'barcode' => $barcode,
            ];
        }

        $pdf = Pdf::loadView('product.pdf_barcodes', [
            'labels' => $labels,
            'cols' => $cols,
            'generated_at' => now(),
        ])->setPaper('letter', 'portrait');

        return $pdf->stream('productos_codigos_barras.pdf');
    }

    public function import_excel(Request $request) {
        $request->validate([
            "excel" => 'required|file|mimes:xls,xlsx,csv'
        ]);
        $import = new ImportExcelProducts;
        Excel::import($import, $request->file("excel"));

        $failures = collect($import->failures())->map(function ($failure) {
            return [
                "row" => $failure->row(),
                "attribute" => $failure->attribute(),
                "errors" => $failure->errors(),
                "values" => $failure->values(),
            ];
        })->values();

        return response()->json([
            "message" => 200,
            "created" => count($import->created),
            "updated" => count($import->updated),
            "skipped" => count($import->skipped),
            "validation_failures" => $failures->count(),
            "details" => [
                "created" => $import->created,
                "updated" => $import->updated,
                "skipped" => $import->skipped,
                "validation_failures" => $failures,
            ],
        ]);
    }

    public function s3_imagen(Request $request){
        $filePath = $request->file("imagen")->store('uploads','s3');
        if($filePath == false){
            $path = Storage::putFile("products",$request->file("imagen"));
            return response()->json(["path" => $path]);
        }else{
            $url = Storage::disk('s3')->url($filePath);
            return response()->json(["file_path" => $url]);
        }
    }
    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request, ProductSkuService $skuService)
    {
        Gate::authorize("create",Product::class);
        if ((int) $request->input('product_kind', Product::KIND_SIMPLE) === Product::KIND_PARENT) {
            return $this->storeWithVariants($request, $skuService);
        }
        if ((int) $request->input('product_kind') === Product::KIND_VARIANT) {
            return response()->json([
                "message" => 403,
                "message_text" => "Una talla se crea desde el modelo, no como producto suelto.",
            ]);
        }

        $is_product_exits = Product::where("title",$request->title)->first();
        if($is_product_exits){
            return response()->json([
                "message" => 403,
                "message_text" => "EL NOMBRE DEL PRODUCTO YA EXISTE"
            ]);
        }

        try {
            $sku = $skuService->resolve(
                $request->input('sku'),
                $request->integer('product_categorie_id') ?: null
            );
        } catch (RuntimeException $e) {
            return response()->json([
                "message" => 403,
                "message_text" => $e->getMessage(),
            ], 403);
        }

        $is_product_sku_exits = Product::where("sku", $sku)->first();
        if($is_product_sku_exits){
            return response()->json([
                "message" => 403,
                "message_text" => "EL SKU DEL PRODUCTO YA EXISTE"
            ]);
        }

        $data = $request->except(['image', 'product_warehouses', 'product_wallets', 'variants', 'product_kind', 'parent_id', 'size_label', 'size_type', 'color_label', 'attributes']);
        $data['sku'] = $sku;
        $data['product_kind'] = Product::KIND_SIMPLE;
        $data['parent_id'] = null;
        $data['size_label'] = null;
        $data['size_type'] = null;

        // Imagen opcional: archivo subido o URL externa
        if (!$request->hasFile('image')) {
            $imageUrl = trim((string) $request->input('imagen', ''));
            if ($imageUrl !== '' && filter_var($imageUrl, FILTER_VALIDATE_URL)) {
                $data['imagen'] = $imageUrl;
            } else {
                unset($data['imagen']);
            }
        } else {
            unset($data['imagen']);
        }

        $product = Product::create($data);

        $product_warehouses = json_decode($request->product_warehouses, true) ?: [];

        foreach ($product_warehouses as $key => $product_warehouse) {
            ProductWarehouse::create([
                "product_id" => $product->id,
                "warehouse_id" => $product_warehouse["warehouse_id"],
                "unit_id" => $product_warehouse["unit_id"],
                "stock" => $product_warehouse["stock"],
                "umbral" => $product_warehouse["umbral"]
            ]);
        }

        // Opcional: si no hay wallets, ventas usan price_general / price_company
        $product_wallets = json_decode($request->product_wallets, true) ?: [];

        foreach ($product_wallets as $key => $product_wallet) {
            ProductWallet::create([
                "product_id" => $product->id,
                "type_client" => $product_wallet["type_client"],
                "sucursale_id" => $product_wallet["sucursale_id"],
                "unit_id" => $product_wallet["unit_id"],
                "price" => $product_wallet["price"]
            ]);
        }

        if($request->hasFile("image")){
            $filePath = $request->file("image")->store('uploads','s3');
            if($filePath == false){
                $path = Storage::putFile("products",$request->file("image"));
                $product->update([
                    "imagen" => $path,
                ]);
            }else{
                $url = Storage::disk('s3')->url($filePath);
                $product->update([
                    "imagen" => $url,
                ]);
            }
        }

        return response()->json([
            "message" => 200,
        ]);
    }

    /**
     * Display the specified resource.
     */
    public function show(string $id)
    {
        Gate::authorize("update",Product::class);
        $product = Product::with($this->productRelations())->findOrFail($id);

        return response()->json([
            "product" => ProductResource::make($product),
        ]);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id, ProductSkuService $skuService)
    {
        Gate::authorize("update",Product::class);
        $is_product_exits = Product::where("title",$request->title)->where("id","<>",$id)->first();
        if($is_product_exits){
            return response()->json([
                "message" => 403,
                "message_text" => "EL NOMBRE DEL PRODUCTO YA EXISTE"
            ]);
        }

        $product = Product::findOrFail($id);
        if ((int) $product->product_kind === Product::KIND_VARIANT) {
            return response()->json([
                "message" => 403,
                "message_text" => "Edita el modelo. La talla hereda nombre, precio e imagen.",
            ]);
        }

        $incomingSku = trim((string) $request->input('sku', ''));

        // En edición: si dejan vacío y el modo lo permite, conservar el SKU actual
        if ($incomingSku === '') {
            $incomingSku = $product->sku;
        }

        try {
            $sku = $skuService->resolve(
                $incomingSku,
                $request->integer('product_categorie_id') ?: ($product->product_categorie_id ?: null)
            );
        } catch (RuntimeException $e) {
            return response()->json([
                "message" => 403,
                "message_text" => $e->getMessage(),
            ], 403);
        }

        $is_product_sku_exits = Product::where("sku", $sku)->where("id","<>",$id)->first();
        if($is_product_sku_exits){
            return response()->json([
                "message" => 403,
                "message_text" => "EL SKU DEL PRODUCTO YA EXISTE"
            ]);
        }

        $data = $request->except(['image', 'product_warehouses', 'product_wallets', 'variants', 'product_kind', 'parent_id', 'size_label', 'size_type', 'color_label', 'attributes']);
        $data['sku'] = $sku;
        if ((int) $product->product_kind === Product::KIND_PARENT && $request->filled('size_type')) {
            try {
                $data['size_type'] = ProductSizeLabel::assertType((int) $request->input('size_type'));
            } catch (InvalidArgumentException $e) {
                return response()->json([
                    "message" => 403,
                    "message_text" => $e->getMessage(),
                ]);
            }
        }

        if (!$request->hasFile('image')) {
            $imageUrl = trim((string) $request->input('imagen', ''));
            if ($imageUrl !== '' && filter_var($imageUrl, FILTER_VALIDATE_URL)) {
                $data['imagen'] = $imageUrl;
            } else {
                unset($data['imagen']);
            }
        } else {
            unset($data['imagen']);
        }

        $product->update($data);

        if($request->hasFile("image")){
            $filePath = $request->file("image")->store('uploads','s3');
            if($filePath == false){
                if($product->imagen){
                    Storage::delete($product->imagen);
                }
                $path = Storage::putFile("products",$request->file("image"));
                $product->update([
                    "imagen" => $path,
                ]);
            }else{
                if($product->imagen){
                    Storage::disk("s3")->delete($product->imagen);
                }
                $url = Storage::disk('s3')->url($filePath);
                $product->update([
                    "imagen" => $url,
                ]);
            }
        }

        if ((int) $product->product_kind === Product::KIND_PARENT) {
            app(ProductVariantService::class)->propagate($product->fresh());
        }

        return response()->json([
            "message" => 200,
        ]);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        Gate::authorize("delete",Product::class);
        $product = Product::findOrFail($id);

        try {
            app(ProductVariantService::class)->deleteCatalogProduct($product);
        } catch (RuntimeException $e) {
            return response()->json([
                "message" => 403,
                "message_text" => $e->getMessage(),
            ], 403);
        }

        return response()->json([
            "message" => 200,
        ]);
    }

    public function storeVariant(Request $request, string $id, ProductVariantService $variants)
    {
        Gate::authorize("update", Product::class);
        $parent = Product::findOrFail($id);

        try {
            $variant = $variants->addVariant(
                $parent,
                (string) $request->input('size_label', ''),
                $request->input('sku'),
                $request->input('warehouses', []) ?: []
            );
        } catch (QueryException $e) {
            report($e);

            return response()->json([
                "message" => 403,
                "message_text" => "No se pudo agregar la talla.",
            ]);
        } catch (InvalidArgumentException | RuntimeException $e) {
            return response()->json([
                "message" => 403,
                "message_text" => $e->getMessage(),
            ]);
        }

        $variant->load($this->productRelations());

        return response()->json([
            "message" => 200,
            "variant" => ProductResource::make($variant),
        ]);
    }

    public function destroyVariant(string $id, string $variantId, ProductVariantService $variants)
    {
        return $this->closeVariant($id, $variantId, $variants, false);
    }

    public function deactivateVariant(string $id, string $variantId, ProductVariantService $variants)
    {
        return $this->closeVariant($id, $variantId, $variants, true);
    }

    private function closeVariant(string $id, string $variantId, ProductVariantService $variants, bool $deactivateOnly)
    {
        Gate::authorize("update", Product::class);
        $parent = Product::findOrFail($id);
        $variant = Product::where('parent_id', $parent->id)->findOrFail($variantId);

        try {
            $result = $variants->removeVariant($variant, $deactivateOnly);
        } catch (QueryException $e) {
            report($e);

            return response()->json([
                "message" => 403,
                "message_text" => "No se pudo quitar la talla.",
            ]);
        } catch (InvalidArgumentException | RuntimeException $e) {
            return response()->json([
                "message" => 403,
                "message_text" => $e->getMessage(),
            ]);
        }

        return response()->json([
            "message" => 200,
            "result" => $result,
        ]);
    }

    private function storeWithVariants(Request $request, ProductSkuService $skuService)
    {
        $is_product_exits = Product::where("title", $request->title)->first();
        if ($is_product_exits) {
            return response()->json([
                "message" => 403,
                "message_text" => "EL NOMBRE DEL PRODUCTO YA EXISTE",
            ]);
        }

        try {
            $sku = $skuService->resolve(
                $request->input('sku'),
                $request->integer('product_categorie_id') ?: null
            );
        } catch (RuntimeException $e) {
            return response()->json([
                "message" => 403,
                "message_text" => $e->getMessage(),
            ], 403);
        }

        if (Product::where("sku", $sku)->exists()) {
            return response()->json([
                "message" => 403,
                "message_text" => "EL SKU DEL PRODUCTO YA EXISTE",
            ]);
        }

        $data = $request->except(['image', 'product_warehouses', 'product_wallets', 'variants', 'product_kind', 'parent_id', 'size_label']);
        $data['sku'] = $sku;
        $data['size_type'] = $request->input('size_type');
        unset($data['imagen']);

        $variants = $request->input('variants', []);
        if (is_string($variants)) {
            $variants = json_decode($variants, true) ?: [];
        }
        $wallets = json_decode($request->product_wallets, true) ?: [];
        if (!is_array($wallets)) {
            $wallets = [];
        }

        try {
            $product = app(ProductVariantService::class)->createParentWithVariants($data, $variants, $wallets);
        } catch (QueryException $e) {
            report($e);

            return response()->json([
                "message" => 403,
                "message_text" => "No se pudo guardar el producto.",
            ]);
        } catch (InvalidArgumentException | RuntimeException $e) {
            return response()->json([
                "message" => 403,
                "message_text" => $e->getMessage(),
            ]);
        }

        if ($request->hasFile("image")) {
            $filePath = $request->file("image")->store('uploads', 's3');
            if ($filePath == false) {
                $path = Storage::putFile("products", $request->file("image"));
                $product->update(["imagen" => $path]);
            } else {
                $url = Storage::disk('s3')->url($filePath);
                $product->update(["imagen" => $url]);
            }
            app(ProductVariantService::class)->propagate($product->fresh());
        } elseif (filter_var(trim((string) $request->input('imagen', '')), FILTER_VALIDATE_URL)) {
            $product->update(["imagen" => trim((string) $request->input('imagen'))]);
            app(ProductVariantService::class)->propagate($product->fresh());
        }

        return response()->json([
            "message" => 200,
        ]);
    }

    private function suggestedSizeType(mixed $title): ?int
    {
        $title = (string) $title;
        if (preg_match('/calzado|zapato|tennis|sneaker|bota/i', $title) === 1) {
            return ProductSizeLabel::TYPE_SHOES;
        }
        if (preg_match('/camisa|pantal[oó]n|ropa|polo|blusa|vestido|jean/i', $title) === 1) {
            return ProductSizeLabel::TYPE_APPAREL;
        }

        return null;
    }

    /**
     * @return list<string>
     */
    private function productRelations(): array
    {
        return [
            'product_categorie',
            'warehouses.warehouse',
            'warehouses.unit',
            'wallets.sucursale',
            'wallets.unit',
            'variants.warehouses.warehouse',
            'variants.warehouses.unit',
        ];
    }
}
