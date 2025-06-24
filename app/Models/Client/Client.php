<?php

namespace App\Models\Client;

use Carbon\Carbon;
use App\Models\User;
use App\Models\Config\Sucursale;
use App\Traits\HasTenantSchema;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Client extends Model
{
    use SoftDeletes;
    use HasTenantSchema;

    protected $fillable = [
        "name",
        "surname",
        "full_name",
        "phone",
        "email",
        "type_client",
        "type_document",
        "n_document",
        "birth_date",
        "user_id",
        "sucursale_id",
        "state",
        "gender",
        "ubigeo_region",
        "ubigeo_provincia",
        "ubigeo_distrito",
        "region",
        "provincia",
        "distrito",
        "address"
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

    public function user(){
        return $this->belongsTo(User::class,"user_id");
    }

    public function sucursale(){
        return $this->belongsTo(Sucursale::class,"sucursale_id");
    }

}
