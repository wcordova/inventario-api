<?php

namespace App\Http\Controllers\Kardex;

use Carbon\Carbon;
use App\Models\Config\Unit;
use Illuminate\Http\Request;
use App\Models\Product\Product;
use Illuminate\Support\Facades\DB;
use App\Http\Controllers\Controller;
use App\Models\Kardex\ProductStockInitial;
use App\Support\ProductSizeLabel;
use PhpOffice\PhpSpreadsheet\Reader\Xls\RC4;

class KardexProductController extends Controller
{

    protected $schema;

    public function __construct()
    {
        $this->schema = request()->tenant ?? 'public';
    }
    
    public function kardex_products(Request $request) {
        $year = $request->year;
        $month = $request->month;
        $warehouse_id = $request->warehouse_id;
        $product_id = $request->product_id;
        // El modelo (padre) no tiene stock. El kardex vive en cada talla.
        $productIds = $this->kardexProductIds($product_id);
        if ($productIds === []) {
            return response()->json([
                "kardex_products" => [],
            ]);
        }

        $movimients_products = collect([]);
        // 1.- AGRUPAR LAS ENTRADAS Y SALIDAS DE LOS PRODUCTOS
            // ENTRADAS
            $query_purchase = DB::table("$this->schema.purchase_details")
                                ->whereNull("$this->schema.purchase_details.deleted_at")
                                ->join("$this->schema.purchases", "$this->schema.purchase_details.purchase_id", "=", "$this->schema.purchases.id")
                                ->whereNull("$this->schema.purchases.deleted_at")
                                ->join("$this->schema.products", "$this->schema.purchase_details.product_id", "=", "$this->schema.products.id")
                                ->whereNotNull("$this->schema.purchase_details.date_entrega")
                                ->whereYear("$this->schema.purchase_details.date_entrega", $year)
                                ->whereMonth("$this->schema.purchase_details.date_entrega", $month);
            if($warehouse_id){
                $query_purchase->where("$this->schema.purchases.warehouse_id",$warehouse_id);
            }
            $this->restrictProducts($query_purchase, "$this->schema.purchase_details.product_id", $productIds);

            $query_purchase = $query_purchase->selectRaw("
                        $this->schema.purchase_details.product_id as product_id,
                        $this->schema.products.title as product_title,
                        $this->schema.purchase_details.unit_id as unit_id,
                        1 as type_op,
                        TO_CHAR($this->schema.purchase_details.date_entrega, 'YYYY-MM-DD HH24:MI:SS') as date_entrega_format,
                        EXTRACT(EPOCH FROM $this->schema.purchase_details.date_entrega) as date_entrega_num,
                        $this->schema.purchase_details.quantity as product_quantity,
                        $this->schema.purchase_details.price_unit as product_price_unit,
                        ('COMPRA N° ' || $this->schema.purchases.id) as detalle
                    ")->get();
            
            foreach ($query_purchase as $key => $purchase) {
                $movimients_products->push($purchase);
            }
            // dd($query_purchase);
            $query_transport_entrega = DB::table("$this->schema.transport_details")
                                        ->whereNull("$this->schema.transport_details.deleted_at")
                                        ->join("$this->schema.transports", "$this->schema.transport_details.transport_id", "=", "$this->schema.transports.id")
                                        ->whereNull("$this->schema.transports.deleted_at")
                                        ->join("$this->schema.products", "$this->schema.transport_details.product_id", "=", "$this->schema.products.id")
                                        ->whereNotNull("$this->schema.transport_details.date_entrega")
                                        ->whereYear("$this->schema.transport_details.date_entrega",$year)
                                        ->whereMonth("$this->schema.transport_details.date_entrega",$month);
            if($warehouse_id){
                $query_transport_entrega->where("$this->schema.transports.warehouse_end_id",$warehouse_id);
            }
            $this->restrictProducts($query_transport_entrega, "$this->schema.transport_details.product_id", $productIds); 

            $query_transport_entrega = $query_transport_entrega->selectRaw("
                $this->schema.transport_details.product_id as product_id,
                $this->schema.products.title as product_title,
                $this->schema.transport_details.unit_id as unit_id,
                1 as type_op,
                TO_CHAR($this->schema.transport_details.date_entrega, 'YYYY-MM-DD HH24:MI:SS') as date_entrega_format,
                EXTRACT(EPOCH FROM $this->schema.transport_details.date_entrega) as date_entrega_num,
                $this->schema.transport_details.quantity as product_quantity,
                $this->schema.transport_details.price_unit as product_price_unit,
                ('TRANSPORTE N° ' || $this->schema.transports.id) as detalle
            ")->get();
            // dd($query_transport_entrega);
            foreach ($query_transport_entrega as $key => $transport) {
                $movimients_products->push($transport);
            }

            $query_conversions_entrega = DB::table("$this->schema.conversions")
                                        ->whereNull("$this->schema.conversions.deleted_at")
                                        ->join("$this->schema.products", "$this->schema.conversions.product_id", "=", "$this->schema.products.id")
                                        ->whereYear("$this->schema.conversions.created_at",$year)
                                        ->whereMonth("$this->schema.conversions.created_at",$month);

            if($warehouse_id){
                $query_conversions_entrega->where("$this->schema.conversions.warehouse_id",$warehouse_id);
            }
            $this->restrictProducts($query_conversions_entrega, "$this->schema.conversions.product_id", $productIds);   
            $query_conversions_entrega = $query_conversions_entrega->selectRaw("
                $this->schema.conversions.product_id as product_id,
                $this->schema.products.title as product_title,
                $this->schema.conversions.unit_end_id as unit_id,
                1 as type_op,
                TO_CHAR($this->schema.conversions.created_at, 'YYYY-MM-DD HH24:MI:SS') as date_entrega_format,
                EXTRACT(EPOCH FROM $this->schema.conversions.created_at) as date_entrega_num,
                $this->schema.conversions.quantity_end as product_quantity,
                0 as product_price_unit,
                ('CONVERSION N° ' || $this->schema.conversions.id) as detalle
            ")->get();
            foreach ($query_conversions_entrega as $key => $conversion) {
                $movimients_products->push($conversion);
            }
            // dd($query_conversions_entrega);
            //SALIDAS

            $query_sale_details_attentions = DB::table("$this->schema.sale_detail_attentions")
                                            ->whereNull("$this->schema.sale_detail_attentions.deleted_at")
                                            ->join("$this->schema.products", "$this->schema.sale_detail_attentions.product_id", "=", "$this->schema.products.id")
                                            ->join("$this->schema.sale_details", "$this->schema.sale_detail_attentions.sale_detail_id", "=", "$this->schema.sale_details.id")
                                            ->whereYear("$this->schema.sale_detail_attentions.created_at",$year)
                                            ->whereMonth("$this->schema.sale_detail_attentions.created_at",$month);
            if($warehouse_id){
                $query_sale_details_attentions->where("$this->schema.sale_detail_attentions.warehouse_id",$warehouse_id);
            }
            $this->restrictProducts($query_sale_details_attentions, "$this->schema.sale_detail_attentions.product_id", $productIds);    
            
            $query_sale_details_attentions = $query_sale_details_attentions->selectRaw("
                $this->schema.sale_detail_attentions.product_id as product_id,
                $this->schema.products.title as product_title,
                $this->schema.sale_detail_attentions.unit_id as unit_id,
                2 as type_op,
                TO_CHAR($this->schema.sale_detail_attentions.created_at, 'YYYY-MM-DD HH24:MI:SS') as date_entrega_format,
                EXTRACT(EPOCH FROM $this->schema.sale_detail_attentions.created_at) as date_entrega_num,
                $this->schema.sale_detail_attentions.quantity as product_quantity,
                $this->schema.sale_details.price_unit as product_price_unit,
                ('VENTA N° ' || $this->schema.sale_details.sale_id) as detalle,
                1 as value_at_average
            ")->get();

            foreach ($query_sale_details_attentions as $key => $sale_detail_attention) {
                $movimients_products->push($sale_detail_attention);
            }
            // dd($query_sale_details_attentions);

            $query_transport_salida = DB::table("$this->schema.transport_details")
                                        ->whereNull("$this->schema.transport_details.deleted_at")
                                        ->join("$this->schema.transports", "$this->schema.transport_details.transport_id", "=", "$this->schema.transports.id")
                                        ->whereNull("$this->schema.transports.deleted_at")
                                        ->join("$this->schema.products", "$this->schema.transport_details.product_id", "=", "$this->schema.products.id")
                                        ->whereNotNull("$this->schema.transport_details.date_salida")
                                        ->whereYear("$this->schema.transport_details.date_salida",$year)
                                        ->whereMonth("$this->schema.transport_details.date_salida",$month);
            if($warehouse_id){
                $query_transport_salida->where("$this->schema.transports.warehouse_start_id",$warehouse_id);
            }
            $this->restrictProducts($query_transport_salida, "$this->schema.transport_details.product_id", $productIds); 

            $query_transport_salida = $query_transport_salida->selectRaw("
                $this->schema.transport_details.product_id as product_id,
                $this->schema.products.title as product_title,
                $this->schema.transport_details.unit_id as unit_id,
                2 as type_op,
                TO_CHAR($this->schema.transport_details.date_salida, 'YYYY-MM-DD HH24:MI:SS') as date_entrega_format,
                EXTRACT(EPOCH FROM $this->schema.transport_details.date_salida) as date_entrega_num,
                $this->schema.transport_details.quantity as product_quantity,
                $this->schema.transport_details.price_unit as product_price_unit,
                ('TRANSPORTE N° ' || $this->schema.transports.id) as detalle
            ")->get();

            foreach ($query_transport_salida as $key => $transport) {
                $movimients_products->push($transport);
            }

            $query_conversions_salida = DB::table("$this->schema.conversions")
                                        ->whereNull("$this->schema.conversions.deleted_at")
                                        ->join("$this->schema.products", "$this->schema.conversions.product_id", "=", "$this->schema.products.id")
                                        ->whereYear("$this->schema.conversions.created_at",$year)
                                        ->whereMonth("$this->schema.conversions.created_at",$month);

            if($warehouse_id){
                $query_conversions_salida->where("$this->schema.conversions.warehouse_id",$warehouse_id);
            }
            $this->restrictProducts($query_conversions_salida, "$this->schema.conversions.product_id", $productIds);   
            $query_conversions_salida = $query_conversions_salida->selectRaw("
                $this->schema.conversions.product_id as product_id,
                $this->schema.products.title as product_title,
                $this->schema.conversions.unit_start_id as unit_id,
                2 as type_op,
                TO_CHAR($this->schema.conversions.created_at, 'YYYY-MM-DD HH24:MI:SS') as date_entrega_format,
                EXTRACT(EPOCH FROM $this->schema.conversions.created_at) as date_entrega_num,
                $this->schema.conversions.quantity_start as product_quantity,
                0 as product_price_unit,
                ('CONVERSION N° ' || $this->schema.conversions.id) as detalle
            ")->get();

            foreach ($query_conversions_salida as $key => $conversion) {
                $movimients_products->push($conversion);
            }

            // dd($query_transport_salida);

            $query_refound_products = DB::table("$this->schema.refound_products")
                                        ->whereNull("$this->schema.refound_products.deleted_at")
                                        ->where("type",2)
                                        ->join("$this->schema.products", "$this->schema.refound_products.product_id", "=", "$this->schema.products.id")
                                        ->join("$this->schema.sale_details", "$this->schema.refound_products.sale_detail_id", "=", "$this->schema.sale_details.id")
                                        ->whereYear("$this->schema.refound_products.created_at",$year)
                                        ->whereMonth("$this->schema.refound_products.created_at",$month);
            if($warehouse_id){
                $query_refound_products->where("$this->schema.refound_products.warehouse_id",$warehouse_id);
            }
            $this->restrictProducts($query_refound_products, "$this->schema.refound_products.product_id", $productIds);   

            $query_refound_products = $query_refound_products->selectRaw("
                $this->schema.refound_products.product_id as product_id,
                $this->schema.products.title as product_title,
                $this->schema.refound_products.unit_id as unit_id,
                2 as type_op,
                TO_CHAR($this->schema.refound_products.created_at, 'YYYY-MM-DD HH24:MI:SS') as date_entrega_format,
                EXTRACT(EPOCH FROM $this->schema.refound_products.created_at) as date_entrega_num,
                $this->schema.refound_products.quantity as product_quantity,
                $this->schema.sale_details.price_unit as product_price_unit,
                ('DEVOLUCIÓN N° ' || $this->schema.refound_products.id) as detalle,
                1 as value_at_average
            ")->get();

            foreach ($query_refound_products as $key => $refound_product) {
                $movimients_products->push($refound_product);
            }

            // La devolución (type 3) regresa unidades al almacén. Entra al costo promedio,
            // no al precio de venta.
            $query_refound_entries = DB::table("$this->schema.refound_products")
                                        ->whereNull("$this->schema.refound_products.deleted_at")
                                        ->where("$this->schema.refound_products.type", 3)
                                        ->join("$this->schema.products", "$this->schema.refound_products.product_id", "=", "$this->schema.products.id")
                                        ->whereYear("$this->schema.refound_products.created_at", $year)
                                        ->whereMonth("$this->schema.refound_products.created_at", $month);
            if ($warehouse_id) {
                $query_refound_entries->where("$this->schema.refound_products.warehouse_id", $warehouse_id);
            }
            $this->restrictProducts($query_refound_entries, "$this->schema.refound_products.product_id", $productIds);

            $query_refound_entries = $query_refound_entries->selectRaw("
                $this->schema.refound_products.product_id as product_id,
                $this->schema.products.title as product_title,
                $this->schema.refound_products.unit_id as unit_id,
                1 as type_op,
                TO_CHAR($this->schema.refound_products.created_at, 'YYYY-MM-DD HH24:MI:SS') as date_entrega_format,
                EXTRACT(EPOCH FROM $this->schema.refound_products.created_at) as date_entrega_num,
                $this->schema.refound_products.quantity as product_quantity,
                0 as product_price_unit,
                ('INGRESO POR DEVOLUCIÓN N° ' || $this->schema.refound_products.id) as detalle,
                1 as value_at_average
            ")->get();

            foreach ($query_refound_entries as $key => $refound_product) {
                $movimients_products->push($refound_product);
            }

            foreach ($this->initialStockMovements($year, $month, $warehouse_id, $productIds) as $initial_stock) {
                $movimients_products->push($initial_stock);
            }
        //2. AGRUPAR LOS PRODUCTOS
        $kardex_products = collect([]);
        foreach ($movimients_products->groupBy("product_id") as $key => $movimient_product) {
            // LA LISTA DE MOVIMIENTOS DE UN PRODUCTO EN ESPECIFICO
            // dd($movimient_product);
            //3. AGRUPAR POR UNIDAD DE LOS PRODUCTOS
            $movimients_for_units = collect([]);
            $units = collect([]);
            foreach ($movimient_product->groupBy("unit_id") as $movimient_unit) {
                // UNA LIDA DE MOVIMIENTOS POR UNIDAD DEL PRODUCTO
                // dd($movimient_unit[0]);
                $movimients = collect([]);

                // product_id,unit_id,warehouse,quantity,price_unit_avg
                $product_stock_initials = ProductStockInitial::where("product_id",$movimient_unit[0]->product_id)
                                    ->where("unit_id",$movimient_unit[0]->unit_id);
                if($warehouse_id){
                    $product_stock_initials->where("warehouse_id",$warehouse_id);
                }

                $product_stock_initials = $product_stock_initials->whereDate("created_at","$year-$month-01")->get();
                // Un almacén creado después del día 1 no existía al abrir el mes.
                // Su stock entra como movimiento; si el cierre lo dejó en el snapshot, no se usa aquí.
                $loaded_after_opening = DB::table($this->schema.".product_warehouses")
                    ->where("product_id", $movimient_unit[0]->product_id)
                    ->where("unit_id", $movimient_unit[0]->unit_id)
                    ->whereNull("deleted_at")
                    ->whereYear("created_at", $year)
                    ->whereMonth("created_at", $month)
                    ->whereDate("created_at", ">", sprintf("%s-%s-01", $year, $month))
                    ->pluck("warehouse_id");
                $product_stock_initials = $product_stock_initials
                    ->reject(fn ($row) => $loaded_after_opening->contains($row->warehouse_id))
                    ->values();

                // Promedio ponderado: (5 * 60 + 3 * 55) / 8, no el promedio simple de los costos.
                $quantity_total = (float) $product_stock_initials->sum("stock");
                $total = (float) $product_stock_initials->sum(function ($stock_initial) {
                    return (float) $stock_initial->stock * (float) $stock_initial->price_unit_avg;
                });
                $price_unit_avg = $quantity_total > 0 ? round($total / $quantity_total, 2) : null;
                $total = round($total, 2);

                $quantity_anterior = $quantity_total;
                $total_anterior = $total;
                $movimients->push([
                    "fecha" => Carbon::parse($year."-".$month."-01")->format("Y-m-d")." 00:00:00",
                    "detalle" => "Stock inicial del producto",
                    "entrada" => NULL,
                    "salida" => NULL,
                    "existencia" => [
                        "quantity" => $quantity_total,
                        "price_unit" => $price_unit_avg,
                        "total" => $total
                    ],
                ]);
                //4. ORDENAR LOS MOVIMIENTOS SEGUN LA FECHA

                foreach ($movimient_unit->sortBy("date_entrega_num") as $movimient) {

                    $quantity = (float) $movimient->product_quantity;
                    $line = $this->movementLineValue($movimient, (float) $quantity_anterior, (float) $total_anterior, $quantity);
                    $is_entry = (int) $movimient->type_op === 1;

                    if ($is_entry) {
                        $quantity_existencia = $quantity_anterior + $quantity;
                        $total_existencia = $total_anterior + $line["total"];
                    } else {
                        $quantity_existencia = $quantity_anterior - $quantity;
                        $total_existencia = $total_anterior - $line["total"];
                    }
                    
                    $movimients->push([
                        "fecha" => $movimient->date_entrega_format,
                        "detalle" => $movimient->detalle,
                        "entrada" => $is_entry ? [
                            "quantity" => $movimient->product_quantity,
                            "price_unit" => $line["unit"],
                            "total" => $line["total"],
                        ]: NULL,
                        "salida" => !$is_entry ? [
                            "quantity" => $movimient->product_quantity,
                            "price_unit" => $line["unit"],
                            "total" => $line["total"],
                        ]: NULL,
                        "existencia" => [
                            "quantity" => $quantity_existencia,
                            "price_unit" => $quantity_existencia > 0 ? round($total_existencia/$quantity_existencia,2) : 0,
                            "total" =>round($total_existencia,2),
                        ]
                    ]);

                    $quantity_anterior = $quantity_existencia;
                    $total_anterior =round($total_existencia,2);
                }
                // 5. ALMACENANDO CADA UNA DE LAS UNIDADES QUE SE ITERAN

                $movimients_for_units->push([
                    "unit_id" => $movimient_unit[0]->unit_id,
                    "movimients" => $movimients,
                ]);
                $units->push(Unit::find($movimient_unit[0]->unit_id));
            }
            // dd($movimients_for_units);
            $product = Product::findOrFail($movimient_product[0]->product_id);
            $kardex_products->push([
                "product_id" => $movimient_product[0]->product_id,
                "title" => $movimient_product[0]->product_title,
                "sku" => $product->sku,
                "categoria" => $product->product_categorie->title,
                "movimient_for_units" => $movimients_for_units,
                "unit_first" => $units->first(),
                "units" => $units,
                "sort" => ProductSizeLabel::sortKey((string) ($product->size_label ?? '')),
            ]);
        }

        $kardex_products = $kardex_products
            ->sortBy("sort")
            ->map(function ($row) {
                unset($row["sort"]);

                return $row;
            })
            ->values();

        return response()->json([
            "kardex_products" => $kardex_products,
        ]);
    }

    /**
     * Ventas y devoluciones se valúan al costo promedio vigente.
     * El precio del documento de venta no es costo de inventario.
     *
     * @return array{unit: float, total: float}
     */
    private function movementLineValue(object $movimient, float $quantityBefore, float $totalBefore, float $quantity): array
    {
        $useAverage = (int) ($movimient->value_at_average ?? 0) === 1;
        if ($useAverage) {
            if ($quantityBefore <= 0 || $quantity == 0.0) {
                return ["unit" => 0.0, "total" => 0.0];
            }

            $total = round($quantity * ($totalBefore / $quantityBefore), 2);

            return [
                "unit" => round($total / $quantity, 2),
                "total" => $total,
            ];
        }

        $unit = (float) $movimient->product_price_unit;

        return [
            "unit" => $unit,
            "total" => round($quantity * $unit, 2),
        ];
    }

    /**
     * Null mantiene el reporte de todos los productos. Un arreglo vacío no coincide con ninguno.
     *
     * @return list<int>|null
     */
    private function kardexProductIds(mixed $productId): ?array
    {
        if (!$productId) {
            return null;
        }

        $product = Product::query()->find($productId);
        if (!$product) {
            return [(int) $productId];
        }

        if ((int) $product->product_kind === Product::KIND_PARENT) {
            return Product::query()
                ->where("parent_id", $product->id)
                ->pluck("id")
                ->map(fn ($id) => (int) $id)
                ->all();
        }

        return [(int) $product->id];
    }

    /**
     * @param  list<int>|null  $productIds
     */
    private function restrictProducts($query, string $column, ?array $productIds): void
    {
        if ($productIds === null) {
            return;
        }

        $query->whereIn($column, $productIds);
    }

    /**
     * Stock cargado al crear el producto. No queda en un movimiento, solo en
     * product_warehouses.stock, así que se reconstruye: stock actual menos
     * el neto de compras, ventas, traslados, conversiones y devoluciones.
     * El alta no guarda costo, por eso el valor unitario es 0.
     *
     * @param  list<int>|null  $productIds
     */
    private function initialStockMovements($year, $month, $warehouseId, ?array $productIds)
    {
        $schema = $this->schema;
        $monthStart = sprintf("%s-%s-01", $year, $month);

        $warehouses = DB::table("$schema.product_warehouses as pw")
            ->join("$schema.products as p", "p.id", "=", "pw.product_id")
            ->whereNull("pw.deleted_at")
            ->whereYear("pw.created_at", $year)
            ->whereMonth("pw.created_at", $month);
        if ($warehouseId) {
            $warehouses->where("pw.warehouse_id", $warehouseId);
        }
        if ($productIds === []) {
            return collect();
        }
        if ($productIds !== null) {
            $warehouses->whereIn("pw.product_id", $productIds);
        }

        $warehouses = $warehouses->selectRaw("
            pw.product_id,
            p.title as product_title,
            pw.unit_id,
            pw.warehouse_id,
            pw.stock,
            TO_CHAR(pw.created_at, 'YYYY-MM-DD HH24:MI:SS') as date_entrega_format,
            EXTRACT(EPOCH FROM pw.created_at) as date_entrega_num
        ")->get();

        if ($warehouses->isEmpty()) {
            return collect();
        }

        $productIds = $warehouses->pluck("product_id")->unique()->values()->all();
        $nets = $this->stockMovementNets($productIds, $warehouseId);
        $snapshotKeys = $this->openingSnapshotKeys($productIds, $monthStart, $warehouseId);

        $entries = collect();
        foreach ($warehouses as $warehouse) {
            $key = $warehouse->product_id."|".$warehouse->unit_id."|".$warehouse->warehouse_id;
            $createdOnOpeningDay = substr((string) $warehouse->date_entrega_format, 0, 10) === $monthStart;
            if ($createdOnOpeningDay && isset($snapshotKeys[$key])) {
                continue;
            }

            $initial = round((float) $warehouse->stock - (float) ($nets[$key] ?? 0), 2);
            if ($initial <= 0) {
                continue;
            }

            $entries->push((object) [
                "product_id" => $warehouse->product_id,
                "product_title" => $warehouse->product_title,
                "unit_id" => $warehouse->unit_id,
                "type_op" => 1,
                "date_entrega_format" => $warehouse->date_entrega_format,
                "date_entrega_num" => $warehouse->date_entrega_num,
                "product_quantity" => $initial,
                "product_price_unit" => 0,
                "detalle" => "Ingreso de stock inicial",
                "value_at_average" => 0,
            ]);
        }

        return $entries;
    }

    /**
     * @param  array<int, mixed>  $productIds
     * @return array<string, true>
     */
    private function openingSnapshotKeys(array $productIds, string $monthStart, $warehouseId): array
    {
        $snapshots = DB::table($this->schema.".product_stock_initials")
            ->whereIn("product_id", $productIds)
            ->whereDate("created_at", $monthStart);
        if ($warehouseId) {
            $snapshots->where("warehouse_id", $warehouseId);
        }

        $keys = [];
        foreach ($snapshots->get(["product_id", "unit_id", "warehouse_id"]) as $snapshot) {
            $keys[$snapshot->product_id."|".$snapshot->unit_id."|".$snapshot->warehouse_id] = true;
        }

        return $keys;
    }

    /**
     * Neto de existencias explicadas por movimientos: entradas positivas, salidas negativas.
     *
     * @param  array<int, mixed>  $productIds
     * @return array<string, float>
     */
    private function stockMovementNets(array $productIds, $warehouseId): array
    {
        $nets = [];
        $add = function ($productId, $unitId, $warehouse, $quantity) use (&$nets): void {
            $key = $productId."|".$unitId."|".$warehouse;
            $nets[$key] = ($nets[$key] ?? 0) + (float) $quantity;
        };

        $schema = $this->schema;

        $purchases = DB::table("$schema.purchase_details as pd")
            ->join("$schema.purchases as pu", "pu.id", "=", "pd.purchase_id")
            ->whereNull("pd.deleted_at")
            ->whereNull("pu.deleted_at")
            ->whereNotNull("pd.date_entrega")
            ->whereIn("pd.product_id", $productIds);
        if ($warehouseId) {
            $purchases->where("pu.warehouse_id", $warehouseId);
        }
        foreach ($purchases->selectRaw("pd.product_id, pd.unit_id, pu.warehouse_id, SUM(pd.quantity) as quantity")
            ->groupBy("pd.product_id", "pd.unit_id", "pu.warehouse_id")
            ->get() as $row) {
            $add($row->product_id, $row->unit_id, $row->warehouse_id, $row->quantity);
        }

        $transportIn = DB::table("$schema.transport_details as td")
            ->join("$schema.transports as t", "t.id", "=", "td.transport_id")
            ->whereNull("td.deleted_at")
            ->whereNull("t.deleted_at")
            ->whereNotNull("td.date_entrega")
            ->whereIn("td.product_id", $productIds);
        if ($warehouseId) {
            $transportIn->where("t.warehouse_end_id", $warehouseId);
        }
        foreach ($transportIn->selectRaw("td.product_id, td.unit_id, t.warehouse_end_id as warehouse_id, SUM(td.quantity) as quantity")
            ->groupBy("td.product_id", "td.unit_id", "t.warehouse_end_id")
            ->get() as $row) {
            $add($row->product_id, $row->unit_id, $row->warehouse_id, $row->quantity);
        }

        $transportOut = DB::table("$schema.transport_details as td")
            ->join("$schema.transports as t", "t.id", "=", "td.transport_id")
            ->whereNull("td.deleted_at")
            ->whereNull("t.deleted_at")
            ->whereNotNull("td.date_salida")
            ->whereIn("td.product_id", $productIds);
        if ($warehouseId) {
            $transportOut->where("t.warehouse_start_id", $warehouseId);
        }
        foreach ($transportOut->selectRaw("td.product_id, td.unit_id, t.warehouse_start_id as warehouse_id, SUM(td.quantity) as quantity")
            ->groupBy("td.product_id", "td.unit_id", "t.warehouse_start_id")
            ->get() as $row) {
            $add($row->product_id, $row->unit_id, $row->warehouse_id, -1 * (float) $row->quantity);
        }

        $conversionIn = DB::table("$schema.conversions")
            ->whereNull("deleted_at")
            ->whereIn("product_id", $productIds);
        if ($warehouseId) {
            $conversionIn->where("warehouse_id", $warehouseId);
        }
        foreach ($conversionIn->selectRaw("product_id, unit_end_id as unit_id, warehouse_id, SUM(quantity_end) as quantity")
            ->groupBy("product_id", "unit_end_id", "warehouse_id")
            ->get() as $row) {
            $add($row->product_id, $row->unit_id, $row->warehouse_id, $row->quantity);
        }

        $conversionOut = DB::table("$schema.conversions")
            ->whereNull("deleted_at")
            ->whereIn("product_id", $productIds);
        if ($warehouseId) {
            $conversionOut->where("warehouse_id", $warehouseId);
        }
        foreach ($conversionOut->selectRaw("product_id, unit_start_id as unit_id, warehouse_id, SUM(quantity_start) as quantity")
            ->groupBy("product_id", "unit_start_id", "warehouse_id")
            ->get() as $row) {
            $add($row->product_id, $row->unit_id, $row->warehouse_id, -1 * (float) $row->quantity);
        }

        $sales = DB::table("$schema.sale_detail_attentions")
            ->whereNull("deleted_at")
            ->whereIn("product_id", $productIds);
        if ($warehouseId) {
            $sales->where("warehouse_id", $warehouseId);
        }
        foreach ($sales->selectRaw("product_id, unit_id, warehouse_id, SUM(quantity) as quantity")
            ->groupBy("product_id", "unit_id", "warehouse_id")
            ->get() as $row) {
            $add($row->product_id, $row->unit_id, $row->warehouse_id, -1 * (float) $row->quantity);
        }

        $replacements = DB::table("$schema.refound_products")
            ->whereNull("deleted_at")
            ->where("type", 2)
            ->whereIn("product_id", $productIds);
        if ($warehouseId) {
            $replacements->where("warehouse_id", $warehouseId);
        }
        foreach ($replacements->selectRaw("product_id, unit_id, warehouse_id, SUM(quantity) as quantity")
            ->groupBy("product_id", "unit_id", "warehouse_id")
            ->get() as $row) {
            $add($row->product_id, $row->unit_id, $row->warehouse_id, -1 * (float) $row->quantity);
        }

        $returns = DB::table("$schema.refound_products")
            ->whereNull("deleted_at")
            ->where("type", 3)
            ->whereIn("product_id", $productIds);
        if ($warehouseId) {
            $returns->where("warehouse_id", $warehouseId);
        }
        foreach ($returns->selectRaw("product_id, unit_id, warehouse_id, SUM(quantity) as quantity")
            ->groupBy("product_id", "unit_id", "warehouse_id")
            ->get() as $row) {
            $add($row->product_id, $row->unit_id, $row->warehouse_id, $row->quantity);
        }

        return $nets;
    }
}
