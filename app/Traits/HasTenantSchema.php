<?php

namespace App\Traits;

use App\Services\TenantSchemaService;
use Illuminate\Support\Facades\Request;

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
    }

    /**
     * Get the table associated with the model.
     *
     * @return string
     */
    public function getTable()
    {
        $table = parent::getTable();
        if (strpos($table, '.') !== false) {
            return $table;
        }
        return $this->schema . '.' . $table;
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
        return $this->schema . '.' . $table;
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
} 