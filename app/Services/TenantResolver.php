<?php
namespace App\Services;

use Illuminate\Support\Facades\DB;

class TenantResolver
{
    public function resolve(string $subdomain): ?object
    {
        return DB::connection('master')->table('tenants')->where('subdomain', $subdomain)->first();
    }
}
