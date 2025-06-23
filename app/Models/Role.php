<?php

namespace App\Models;

use App\Traits\HasTenantSchema;
use Spatie\Permission\Models\Role as SpatieRole;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Database\Eloquent\Builder;

class Role extends SpatieRole
{
    use HasTenantSchema;

    /**
     * The table associated with the model.
     *
     * @var string
     */
    protected $table = 'roles';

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
     * Get the users that have this role.
     */
    public function users(): MorphToMany
    {
        return $this->morphedByMany(
            User::class,
            'model',
            $this->getPivotTable('model_has_roles'),
            'role_id',
            'model_id'
        )->withPivot(['model_type']);
    }

    /**
     * Get the permissions that belong to this role.
     */
    public function permissions(): BelongsToMany
    {
        \Log::info("Esquema actual: {$this->schema}");
        $pivotTable = $this->getPivotTable('role_has_permissions');
        \Log::info("Tabla pivote generada: {$pivotTable}");

        return $this->belongsToMany(
            Permission::class,
            $pivotTable,
            'role_id',
            'permission_id'
        );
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

    // Deshabilitar la eliminación automática de relaciones
    public static function boot()
    {
        parent::boot();

        static::deleting(function ($role) {
            // No hacer nada aquí, manejaremos la eliminación manualmente
            return false;
        });
    }
} 