<?php

namespace App\Traits;

use App\Services\TenantSchemaService;
use Illuminate\Support\Facades\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\DB;

trait HasTenantSchema
{
    /**
     * The schema associated with the model.
     *
     * @var string
     */
    protected $schema;

    /**
     * Create a new model instance.
     *
     * @return void
     */
    public function __construct(array $attributes = [])
    {
        parent::__construct($attributes);
        $this->schema = Request::get('tenant') ?? 'public';
        TenantSchemaService::setSchema();
        DB::enableQueryLog();
    }

    /**
     * Get the table associated with the model.
     *
     * @return string
     */
    public function getTable()
    {
        $schema = request()->tenant ?? 'public';
        return "{$schema}.{$this->table}";
    }

    /**
     * Get the pivot table name for a many-to-many relationship.
     *
     * @param string $table
     * @return string
     */
    public function getPivotTable($table)
    {
        if (strpos($table, '.') !== false) {
            return $table;
        }
        \Log::info("Generando tabla pivote para esquema: {$this->schema}.{$table}");    
        return $this->schema . '.' . $table;
    }

    /**
     * Get the schema associated with the model.
     *
     * @return string
     */
    public function getSchema()
    {
        return request()->tenant ?? 'public'; // Fallback a 'public' si no hay tenant
    }

    public function getSchemaAttribute()
    {
        return request()->tenant ?? 'public';
    }
} 