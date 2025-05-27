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

            // Set the schema for the current request
            config(['database.connections.pgsql.schema' => $tenantName]);
            
            // Verify if tenant exists
            $schemaExists = DB::select("SELECT schema_name FROM information_schema.schemata WHERE schema_name = ?", [$tenantName]);
            
            if (empty($schemaExists)) {
                Log::error("Tenant schema not found: {$tenantName}", [
                    'host' => $host,
                    'tenant' => $tenantName
                ]);
                abort(404, 'Tenant not found');
            }

            // Store tenant information in the request for later use
            $request->merge(['tenant' => $tenantName]);
            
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
