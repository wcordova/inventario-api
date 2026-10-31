<?php
namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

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
            $tenantName = $this->resolveTenantName($request, $host);

            if (! preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $tenantName)) {
                Log::error('Tenant inválido', ['host' => $host, 'tenant' => $tenantName]);
                abort(404, 'Tenant not found');
            }

            Log::info('Identificando tenant', [
                'host' => $host,
                'tenant' => $tenantName,
            ]);

            // Set the search_path (schema) for the current request on PostgreSQL
            config(['database.connections.pgsql.search_path' => $tenantName]);

            // Verify if tenant exists using the pgsql connection
            $schemaExists = DB::connection('pgsql')->select(
                'SELECT schema_name FROM information_schema.schemata WHERE schema_name = ?',
                [$tenantName]
            );

            // Apply schema for this request/connection
            if (! empty($schemaExists)) {
                DB::connection('pgsql')->statement("SET search_path TO \"$tenantName\", public");
            }

            if (empty($schemaExists)) {
                Log::error("Tenant schema not found: {$tenantName}", [
                    'host' => $host,
                    'tenant' => $tenantName,
                ]);
                abort(404, 'Tenant not found');
            }

            // Store tenant information in the request for later use
            $request->merge(['tenant' => $tenantName]);

            // Aislar caché de Spatie por tenant (clave distinta por tenant)
            // Importante: no limpiar la caché en cada request; solo ajustar la clave
            config(['permission.cache.key' => 'spatie.permission.cache.'.$tenantName]);

            return $next($request);
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            throw $e;
        } catch (\Exception $e) {
            Log::error('Error identifying tenant: '.$e->getMessage(), [
                'host' => $request->getHost(),
                'exception' => $e,
            ]);
            abort(500, 'Error identifying tenant');
        }
    }

    /**
     * Producción: subdominio del host (demo.midominio.com → demo).
     * Local / IP / emulador Android: body `tenant`, query o header X-Tenant
     * (la app no puede usar subdominio real contra 127.0.0.1 / 10.0.2.2).
     */
    private function resolveTenantName(Request $request, string $host): string
    {
        if ($this->isLocalOrIpHost($host)) {
            $explicit = $request->header('X-Tenant')
                ?? $request->input('tenant');

            if (is_string($explicit) && trim($explicit) !== '') {
                return trim($explicit);
            }

            return 'public';
        }

        $parts = explode('.', $host);

        return $parts[0];
    }

    private function isLocalOrIpHost(string $host): bool
    {
        if ($host === 'localhost' || $host === '10.0.2.2' || str_starts_with($host, '127.')) {
            return true;
        }

        return filter_var($host, FILTER_VALIDATE_IP) !== false;
    }
}
