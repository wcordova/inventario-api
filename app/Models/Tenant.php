<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Tenant extends Model
{
    protected $table = 'tenants';
    protected $fillable = [
        'name',
        'subdomain',
        'nit',
        'direccion',
        'state',
        'created_at',
        'sku_mode',
        'sku_prefix',
        'sku_pad',
    ];

    /**
     * Forzar schema public: el search_path del request apunta al tenant.
     */
    public function getTable()
    {
        return 'public.tenants';
    }

    public function users()
    {
        return $this->hasMany(User::class);
    }
}