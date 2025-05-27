<?php
namespace App\Services;

use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;

class DatabaseConnectionManager
{
    public function setTenantConnection(object $tenant): void
    {
        $schema = $tenant->nombre_negocio;

        Config::set('database.connections.tenant', [
            'driver' => 'pgsql',
            'host' => env('DB_HOST'),
            'database' => $schema,
            'username' => env('DB_USERNAME'),
            'password' => env('DB_PASSWORD'),
            'charset' => 'utf8mb4',
            'collation' => 'utf8mb4_unicode_ci',
        ]);

        DB::purge('tenant');
        DB::reconnect('tenant');
    }
}