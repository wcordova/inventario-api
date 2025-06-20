<?php

namespace App\Models;

use App\Traits\HasTenantSchema;
use Spatie\Permission\Models\RoleHasPermission as SpatieRoleHasPermission;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RoleHasPermission extends SpatieRoleHasPermission
{
    use HasTenantSchema;

    /**
     * The table associated with the model.
     *
     * @var string
     */
    protected $table = 'role_has_permissions';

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
     * Get the role that owns the permission.
     */
    public function role(): BelongsTo
    {
        return $this->belongsTo(
            Role::class,
            'role_id',
            'id'
        );
    }

    /**
     * Get the permission that belongs to the role.
     */
    public function permission(): BelongsTo
    {
        return $this->belongsTo(
            Permission::class,
            'permission_id',
            'id'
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
} 