<?php

namespace App\Models\Product;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use App\Models\Config\ProductCategorie;
use App\Traits\HasTenantSchema;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Product extends Model
{
    use SoftDeletes;
    use HasTenantSchema;

    public const KIND_SIMPLE = 1;
    public const KIND_PARENT = 2;
    public const KIND_VARIANT = 3;

    protected $fillable = [
        "title",
        "sku",
        "imagen",
        "product_categorie_id",
        "price_general",
        "price_company",
        "description",
        "is_discount",
        "max_discount",
        "is_gift",
        "disponibilidad",
        "state",
        "state_stock",
        "warranty_day",
        "tax_selected",
        "importe_iva",
        "parent_id",
        "product_kind",
        "size_label",
        "color_label",
        "attributes",
        "size_type",
    ];

    protected $casts = [
        "attributes" => "array",
        "product_kind" => "integer",
        "parent_id" => "integer",
        "size_type" => "integer",
    ];

    /**
     * Create a new model instance.
     *
     * @return void
     */
    public function __construct(array $attributes = [])
    {
        parent::__construct($attributes);
        $this->schema = request()->tenant ?? 'public';
    }

    /**
     * Get the table associated with the model.
     *
     * @return string
     */
    public function getTable()
    {
        // Self-relations alias the table as laravel_reserved_N. Prefixing the
        // tenant schema turns that alias into demo.laravel_reserved_N and
        // Postgres rejects the subquery.
        if (is_string($this->table) && str_starts_with($this->table, 'laravel_reserved_')) {
            return $this->table;
        }

        $table = parent::getTable();
        if (!str_contains($table, $this->schema . '.')) {
            $table = $this->schema . '.' . $table;
        }
        return $table;
    }

    /**
     * Get the schema associated with the model.
     *
     * @return string
     */
    public function getSchema()
    {
        return $this->schema;
    }

    public function setCreatedAtAttribute($value)
    {
    	date_default_timezone_set('America/Lima');
        $this->attributes["created_at"]= Carbon::now();
    }

    public function setUpdatedAtAttribute($value)
    {
    	date_default_timezone_set("America/Lima");
        $this->attributes["updated_at"]= Carbon::now();
    }

    public function product_categorie() {
        return $this->belongsTo(ProductCategorie::class,"product_categorie_id");
    }

    public function parent()
    {
        return $this->belongsTo(self::class, "parent_id");
    }

    public function variants()
    {
        return $this->hasMany(self::class, "parent_id");
    }

    public function scopeCatalog($query)
    {
        return $query->where(function ($inner) {
            $inner->whereNull("product_kind")
                ->orWhere("product_kind", "!=", self::KIND_VARIANT);
        });
    }

    public function scopeSellable($query)
    {
        return $query->where(function ($inner) {
            $inner->whereNull("product_kind")
                ->orWhereIn("product_kind", [self::KIND_SIMPLE, self::KIND_VARIANT]);
        });
    }

    // LAS EXISTENCIAS DISPONIBLES DE UN PRODUCTO
    public function warehouses() {
        return $this->hasMany(ProductWarehouse::class);
    }

    // LOS PRECIOS DE UN PRODUCTO
    public function wallets() {
        return $this->hasMany(ProductWallet::class);
    }

    public function getProductImagenAttribute()
    {
        $link = null;
        if($this->imagen){
            if(str_contains($this->imagen,"https://") || str_contains($this->imagen,"http://")){
                $link = $this->imagen;
            }else{
                $link =  env('APP_URL').'storage/'.$this->imagen;
            }
        }
        return $link;
    }

    public function scopeFilterAdvance($query,$search,$categorie_id,$warehouse_id,$unit_id,$sucursale_id,$disponibilidad,$is_gift){
        if($search){
            $like = "%".$search."%";
            $query->where(function ($inner) use ($like) {
                $inner->where(DB::raw("products.title || '' || products.sku"), "ilike", $like)
                    ->orWhereHas("variants", function ($variant) use ($like) {
                        $variant->where(function ($match) use ($like) {
                            $match->where("title", "ilike", $like)
                                ->orWhere("sku", "ilike", $like)
                                ->orWhere("size_label", "ilike", $like);
                        });
                    });
            });
        }
        if($categorie_id){
            $query->where("product_categorie_id",$categorie_id);
        }
        if($disponibilidad){
            $query->where("disponibilidad",$disponibilidad);
        }
        if($is_gift){
            $query->where("is_gift",$is_gift);
        }
        if($warehouse_id){
            $query->whereHas("warehouses",function($warehouse) use($warehouse_id){
                $warehouse->where("warehouse_id",$warehouse_id);
            });
        }
        if($unit_id){
            $query->whereHas("warehouses",function($warehouse) use($unit_id){
                $warehouse->where("unit_id",$unit_id);
            });
        }
        if($sucursale_id){
            $query->whereHas("wallets",function($wallet) use($sucursale_id){
                $wallet->where("sucursale_id",$sucursale_id);
            });
        }
        return $query;
    }
}
