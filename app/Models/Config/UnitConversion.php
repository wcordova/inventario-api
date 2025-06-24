<?php

namespace App\Models\Config;

use Carbon\Carbon;
use App\Traits\HasTenantSchema;
use Illuminate\Database\Eloquent\Model;

class UnitConversion extends Model
{
    use HasTenantSchema;

    protected $fillable = [
        "unit_id",
        "unit_to_id"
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

    // LA UNIDAD A LA QUE ESTA RELACIONADA
    public function unit(){
        return $this->belongsTo(Unit::class,"unit_id");
    }

    // LA UNIDAD A LA QUE se puede convertir
    public function unit_to(){
        return $this->belongsTo(Unit::class,"unit_to_id");
    }
}
