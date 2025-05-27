<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Request;

class TenantSchemaService
{
    /**
     * Set the schema for the current request.
     *
     * @return void
     */
    public static function setSchema()
    {
        $schema = Request::get('tenant') ?? 'public';
        DB::statement("SET search_path TO \"{$schema}\"");
    }

    /**
     * Get the current schema.
     *
     * @return string
     */
    public static function getCurrentSchema()
    {
        return Request::get('tenant') ?? 'public';
    }
} 