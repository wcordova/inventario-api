<?php
namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;
use Spatie\Permission\PermissionRegistrar;

class IdentifyTenant
{
    /**
     * Handle an incoming request.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \Closure  $next
     * @return mixed
     */
    public function handle(Request $request, Closure $next): Response
    {
        try {
            $host = $request->getHost();
            
            // Handle localhost and IP address cases
            if ($host === 'localhost' || $host === '127.0.0.1' || str_starts_with($host, '127.')) {
                $tenantName = 'public';
            } else {
                $parts = explode('.', $host);
                $tenantName = $parts[0];
            }

            Log::info('Identificando tenant', [
                'host' => $host,
                'tenant' => $tenantName
            ]);

            // Set the search_path (schema) for the current request on PostgreSQL
            config(['database.connections.pgsql.search_path' => $tenantName]);
            
            // Verify if tenant exists using the pgsql connection
            $schemaExists = DB::connection('pgsql')->select(
                "SELECT schema_name FROM information_schema.schemata WHERE schema_name = ?",
                [$tenantName]
            );

            // Apply schema for this request/connection
            if (!empty($schemaExists)) {
                DB::connection('pgsql')->statement("SET search_path TO \"$tenantName\", public");
            }

            if (empty($schemaExists)) {
                Log::error("Tenant schema not found: {$tenantName}", [
                    'host' => $host,
                    'tenant' => $tenantName
                ]);
                abort(404, 'Tenant not found');
        }

            // Store tenant information in the request for later use
            $request->merge(['tenant' => $tenantName]);

            // Aislar caché de Spatie por tenant (clave distinta por tenant)
            // Importante: no limpiar la caché en cada request; solo ajustar la clave
            config(['permission.cache.key' => 'spatie.permission.cache.' . $tenantName]);

        return $next($request);
        } catch (\Exception $e) {
            Log::error("Error identifying tenant: " . $e->getMessage(), [
                'host' => $request->getHost(),
                'exception' => $e
            ]);
            abort(500, 'Error identifying tenant');
        }
    }
}
