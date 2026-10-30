<?php

namespace App\Services;

use App\Models\Config\ProductCategorie;
use App\Models\Product\Product;
use App\Models\Tenant;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class ProductSkuService
{
    public function currentTenant(): ?Tenant
    {
        $subdomain = request()->tenant;

        if (!$subdomain) {
            $host = (string) request()->getHost();
            $subdomain = str_contains($host, '.') ? explode('.', $host)[0] : $host;
        }

        if (!$subdomain || in_array($subdomain, ['localhost', '127.0.0.1'], true)) {
            return null;
        }

        return Tenant::query()->where('subdomain', $subdomain)->first()
            ?? Tenant::query()->where('name', $subdomain)->first();
    }

    public function config(?int $categoryId = null): array
    {
        $tenant = $this->currentTenant();
        $defaultPrefix = $this->normalizePrefix($tenant->sku_prefix ?? 'PRD');
        $pad = (int) ($tenant->sku_pad ?? 6);
        $prefix = $this->resolvePrefix($categoryId, $tenant);

        return [
            'mode' => $tenant->sku_mode ?? 'hybrid',
            'prefix' => $prefix,
            'default_prefix' => $defaultPrefix,
            'pad' => $pad,
            'sku_required' => ($tenant->sku_mode ?? 'hybrid') === 'manual',
            'example' => $this->formatSku($prefix, $pad, 1),
            'from_category' => $categoryId !== null && $prefix !== $defaultPrefix,
        ];
    }

    /**
     * Resuelve el SKU a guardar según el modo del tenant.
     */
    public function resolve(?string $sku, ?int $categoryId = null): string
    {
        $sku = trim((string) $sku);
        $config = $this->config($categoryId);

        if ($sku !== '') {
            return $sku;
        }

        if ($config['mode'] === 'manual') {
            throw new RuntimeException('El SKU es obligatorio para este tenant (modo manual).');
        }

        return $this->allocate($categoryId);
    }

    /**
     * Reserva el siguiente SKU único (avanza el contador del prefijo).
     */
    public function allocate(?int $categoryId = null): string
    {
        $tenant = $this->currentTenant();
        if (!$tenant) {
            throw new RuntimeException('No se pudo resolver el tenant para generar SKU.');
        }

        $schema = $tenant->subdomain;
        $prefix = $this->resolvePrefix($categoryId, $tenant);
        $pad = max(1, (int) ($tenant->sku_pad ?: 6));

        for ($i = 0; $i < 25; $i++) {
            $next = $this->nextNumberForPrefix($schema, $prefix);
            $candidate = $this->formatSku($prefix, $pad, $next);

            if (!Product::where('sku', $candidate)->exists()) {
                return $candidate;
            }
        }

        throw new RuntimeException('No se pudo generar un SKU único. Revise product_sku_counters.');
    }

    /**
     * Prefijo: sku_prefix de categoría → derivado del título → default del tenant.
     */
    public function resolvePrefix(?int $categoryId, ?Tenant $tenant = null): string
    {
        $tenant = $tenant ?: $this->currentTenant();
        $fallback = $this->normalizePrefix($tenant->sku_prefix ?? 'PRD');

        if (!$categoryId) {
            return $fallback;
        }

        $category = ProductCategorie::find($categoryId);
        if (!$category) {
            return $fallback;
        }

        if (!empty($category->sku_prefix)) {
            return $this->normalizePrefix($category->sku_prefix) ?: $fallback;
        }

        $derived = $this->derivePrefixFromTitle((string) $category->title);

        return $derived !== '' ? $derived : $fallback;
    }

    public function derivePrefixFromTitle(string $title): string
    {
        $clean = strtoupper(preg_replace('/[^A-Za-z0-9]+/', '', $title) ?? '');

        if ($clean === '') {
            return '';
        }

        if (strlen($clean) >= 3) {
            return substr($clean, 0, 3);
        }

        return str_pad($clean, 3, 'X');
    }

    public function normalizePrefix(string $prefix): string
    {
        $prefix = strtoupper(preg_replace('/[^A-Za-z0-9]+/', '', $prefix) ?? '');

        return $prefix !== '' ? $prefix : 'PRD';
    }

    public function formatSku(string $prefix, int $pad, int $number): string
    {
        $prefix = rtrim($this->normalizePrefix($prefix), '-');

        return $prefix . '-' . str_pad((string) $number, $pad, '0', STR_PAD_LEFT);
    }

    private function nextNumberForPrefix(string $schema, string $prefix): int
    {
        // Identificadores de schema controlados (subdomain del tenant)
        if (!preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/', $schema)) {
            throw new RuntimeException('Schema de tenant inválido para generar SKU.');
        }

        $prefix = $this->normalizePrefix($prefix);

        $row = DB::selectOne("
            INSERT INTO {$schema}.product_sku_counters (prefix, last_value)
            VALUES (?, 1)
            ON CONFLICT (prefix) DO UPDATE
            SET last_value = {$schema}.product_sku_counters.last_value + 1
            RETURNING last_value
        ", [$prefix]);

        return (int) $row->last_value;
    }
}
