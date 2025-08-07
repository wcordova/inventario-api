<?php

namespace App\Http\Controllers\Kardex;

use Carbon\Carbon;
use App\Models\Config\Unit;
use Illuminate\Http\Request;
use App\Models\Product\Product;
use Illuminate\Support\Facades\DB;
use App\Http\Controllers\Controller;
use App\Models\Kardex\ProductStockInitial;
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
            if($product_id){
                $query_purchase->where("$this->schema.purchase_details.product_id",$product_id);
            }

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
            if($product_id){
                $query_transport_entrega->where("$this->schema.transport_details.product_id",$product_id);
            } 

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
            if($product_id){
                $query_conversions_entrega->where("$this->schema.conversions.product_id",$product_id);
            }   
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
            if($product_id){
                $query_sale_details_attentions->where("$this->schema.sale_detail_attentions.product_id",$product_id);
            }    
            
            $query_sale_details_attentions = $query_sale_details_attentions->selectRaw("
                $this->schema.sale_detail_attentions.product_id as product_id,
                $this->schema.products.title as product_title,
                $this->schema.sale_detail_attentions.unit_id as unit_id,
                2 as type_op,
                TO_CHAR($this->schema.sale_detail_attentions.created_at, 'YYYY-MM-DD HH24:MI:SS') as date_entrega_format,
                EXTRACT(EPOCH FROM $this->schema.sale_detail_attentions.created_at) as date_entrega_num,
                $this->schema.sale_detail_attentions.quantity as product_quantity,
                $this->schema.sale_details.price_unit as product_price_unit,
                ('VENTA N° ' || $this->schema.sale_details.sale_id) as detalle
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
            if($product_id){
                $query_transport_salida->where("$this->schema.transport_details.product_id",$product_id);
            } 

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
            if($product_id){
                $query_conversions_salida->where("$this->schema.conversions.product_id",$product_id);
            }   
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
            if($product_id){
                $query_refound_products->where("$this->schema.refound_products.product_id",$product_id);
            }   

            $query_refound_products = $query_refound_products->selectRaw("
                $this->schema.refound_products.product_id as product_id,
                $this->schema.products.title as product_title,
                $this->schema.refound_products.unit_id as unit_id,
                2 as type_op,
                TO_CHAR($this->schema.refound_products.created_at, 'YYYY-MM-DD HH24:MI:SS') as date_entrega_format,
                EXTRACT(EPOCH FROM $this->schema.refound_products.created_at) as date_entrega_num,
                $this->schema.refound_products.quantity as product_quantity,
                $this->schema.sale_details.price_unit as product_price_unit,
                ('DEVOLUCIÓN N° ' || $this->schema.refound_products.id) as detalle
            ")->get();

            foreach ($query_refound_products as $key => $refound_product) {
                $movimients_products->push($refound_product);
            }
            // dd($movimients_products);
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
                //LIMA CAJA - 5 - 60
                //TRUJILLO CAJA - 3 - 55
                // CAJA - 5 - 60 / CAJA - 3 - 55

                $quantity_total = $product_stock_initials->sum("stock");// 8
                $price_unit_avg = $product_stock_initials->avg("price_unit_avg");// 60 + 55 / 2
                $total = $quantity_total * $price_unit_avg;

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

                    $quantity_existencia = 0;

                    if($movimient->type_op == 1){
                        $quantity_existencia = $quantity_anterior + $movimient->product_quantity;
                        $total_existencia = $total_anterior + round((float)$movimient->product_quantity * (float)$movimient->product_price_unit,2);
                    }else{
                        $quantity_existencia = $quantity_anterior - $movimient->product_quantity;
                        $total_existencia = $total_anterior - round((float)$movimient->product_quantity * (float)$movimient->product_price_unit,2);
                    }
                    
                    $movimients->push([
                        "fecha" => $movimient->date_entrega_format,
                        "detalle" => $movimient->detalle,
                        "entrada" => $movimient->type_op == 1 ? [
                            "quantity" => $movimient->product_quantity,
                            "price_unit" => $movimient->product_price_unit,
                            "total" => round((float)$movimient->product_quantity * (float)$movimient->product_price_unit,2)
                        ]: NULL,
                        "salida" => $movimient->type_op == 2 ? [
                            "quantity" => $movimient->product_quantity,
                            "price_unit" => $movimient->product_price_unit,
                            "total" => round((float)$movimient->product_quantity * (float)$movimient->product_price_unit,2)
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
                // 
                "unit_first" => $units->first(),
                "units" => $units,
            ]);
        }

        return response()->json([
            "kardex_products" => $kardex_products,
        ]);
    }
}
