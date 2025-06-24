<?php

namespace App\Models;

use App\Traits\HasTenantSchema;
use Spatie\Permission\Models\ModelHasRole as SpatieModelHasRole;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ModelHasRole extends SpatieModelHasRole
{
    use HasTenantSchema;

    /**
     * The table associated with the model.
     *
     * @var string
     */
    protected $table = 'model_has_roles';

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
     * Get the role that owns the model.
     */
    public function role(): BelongsTo
    {
        return $this->belongsTo(
            Role::class,
            'role_id',
            'id'
        );
    }
} 