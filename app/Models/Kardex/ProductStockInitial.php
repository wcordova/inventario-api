<?php

namespace App\Models\Kardex;

use Carbon\Carbon;
use App\Traits\HasTenantSchema;
use App\Models\Config\Unit;
use App\Models\Product\Product;
use App\Models\Config\Warehouse;
use Illuminate\Database\Eloquent\Model;

class ProductStockInitial extends Model
{
    use HasTenantSchema;

    protected $fillable = [
        "product_id",
        "unit_id",
        "warehouse_id",
        "stock",
        "price_unit_avg",
        "created_at"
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

    public function setUpdatedAtAttribute($value)
    {
    	date_default_timezone_set("America/Lima");
        $this->attributes["updated_at"]= Carbon::now();
    }

    public function product() {
        return $this->belongsTo(Product::class,"product_id");
    }
    public function unit() {
        return $this->belongsTo(Unit::class,"unit_id");
    }
    public function warehouse() {
        return $this->belongsTo(Warehouse::class,"warehouse_id");
    }
}
