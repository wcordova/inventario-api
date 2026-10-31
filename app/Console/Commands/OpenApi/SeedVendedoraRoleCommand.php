<?php

namespace App\Console\Commands\OpenApi;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

class SeedVendedoraRoleCommand extends Command
{
    protected $signature = 'vendedora:role {schema : Schema PostgreSQL del tenant}';

    protected $description = 'Crea el rol Vendedora y le asigna los permisos del MVP móvil';

    public function handle(): int
    {
        $schema = (string) $this->argument('schema');
        if (! preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $schema)) {
            $this->error('El schema solo puede contener letras, números y guion bajo.');

            return self::FAILURE;
        }

        $exists = DB::select(
            'SELECT schema_name FROM information_schema.schemata WHERE schema_name = ?',
            [$schema]
        );
        if ($exists === []) {
            $this->error("No existe el schema {$schema}.");

            return self::FAILURE;
        }

        DB::statement('SET search_path TO "'.$schema.'", public');

        $permissions = [
            'register_sale',
            'list_sale',
            'register_product',
            'list_product',
            'edit_product',
            'register_client',
            'list_client',
        ];

        $role = DB::table($schema.'.roles')
            ->where('name', 'Vendedora')
            ->where('guard_name', 'api')
            ->first();

        if (! $role) {
            $roleId = DB::table($schema.'.roles')->insertGetId([
                'name' => 'Vendedora',
                'guard_name' => 'api',
                'created_at' => now(),
            ]);
            $this->info("Rol Vendedora creado (id {$roleId}).");
        } else {
            $roleId = $role->id;
            $this->info("Rol Vendedora ya existía (id {$roleId}). Se actualizan permisos.");
        }

        foreach ($permissions as $name) {
            $permissionId = DB::table($schema.'.permissions')
                ->where('name', $name)
                ->where('guard_name', 'api')
                ->value('id');

            if (! $permissionId) {
                $this->warn("Permiso ausente en {$schema}: {$name}");
                continue;
            }

            $linked = DB::table($schema.'.role_has_permissions')
                ->where('role_id', $roleId)
                ->where('permission_id', $permissionId)
                ->exists();

            if (! $linked) {
                DB::table($schema.'.role_has_permissions')->insert([
                    'role_id' => $roleId,
                    'permission_id' => $permissionId,
                ]);
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->info('Asigna este rol a las usuarias desde el admin. Eso copia los permisos al usuario.');

        return self::SUCCESS;
    }
}
