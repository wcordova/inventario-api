<?php

namespace App\Permission;

use Spatie\Permission\PermissionRegistrar as OriginalPermissionRegistrar;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class CustomPermissionRegistrar extends OriginalPermissionRegistrar
{
    public function getPermissions(array $params = [], bool $onlyOne = false): Collection
    {
        $permissions = parent::getPermissions($params, $onlyOne);

        // Forzar el esquema dinámico en todas las consultas
        $permissions->each(function ($permission) {
            $permission->setTable($permission->getSchema() . '.' . $permission->getTable());
        });

        return $permissions;
    }
}