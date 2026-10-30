<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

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
        'logo',
        'email',
        'phone',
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

    /**
     * Ruta absoluta o URL usable por DomPDF para el logo del tenant.
     * Acepta: URL http(s), data URI, archivo en public/, o path en storage.
     */
    public function resolveLogoSrc(?string $fallback = 'devcreative.png'): ?string
    {
        $logo = trim((string) ($this->logo ?: $fallback));
        if ($logo === '') {
            return null;
        }

        if (str_starts_with($logo, 'http://')
            || str_starts_with($logo, 'https://')
            || str_starts_with($logo, 'data:')) {
            return $logo;
        }

        $publicPath = public_path(ltrim($logo, '/'));
        if (is_file($publicPath)) {
            return $publicPath;
        }

        $storagePath = storage_path('app/public/'.ltrim($logo, '/'));
        if (is_file($storagePath)) {
            return $storagePath;
        }

        if (Storage::disk('public')->exists(ltrim($logo, '/'))) {
            return Storage::disk('public')->path(ltrim($logo, '/'));
        }

        $fallbackPath = public_path(ltrim((string) $fallback, '/'));
        return is_file($fallbackPath) ? $fallbackPath : null;
    }

    public static function currentFromRequest(): ?self
    {
        $subdomain = request()->tenant ?? null;
        if (!$subdomain || $subdomain === 'public') {
            return null;
        }

        return static::query()->where('subdomain', $subdomain)->first();
    }
}