<?php

namespace App\Console\Commands\OpenApi;

use Illuminate\Console\Command;
use Symfony\Component\Yaml\Yaml;

class PublishOpenApiCommand extends Command
{
    protected $signature = 'openapi:publish';

    protected $description = 'Publica api/docs/openapi.yaml como storage/api-docs/api-docs.json para Swagger UI';

    public function handle(): int
    {
        $source = base_path('docs/openapi.yaml');
        if (! is_file($source)) {
            $this->error('No existe api/docs/openapi.yaml');

            return self::FAILURE;
        }

        $parsed = Yaml::parseFile($source);
        $directory = storage_path('api-docs');
        if (! is_dir($directory) && ! mkdir($directory, 0755, true) && ! is_dir($directory)) {
            $this->error('No se pudo crear storage/api-docs');

            return self::FAILURE;
        }

        $json = json_encode($parsed, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if ($json === false) {
            $this->error('No se pudo convertir el spec a JSON');

            return self::FAILURE;
        }

        $target = $directory.DIRECTORY_SEPARATOR.'api-docs.json';
        file_put_contents($target, $json.PHP_EOL);
        $this->info('Spec publicado en storage/api-docs/api-docs.json');
        $this->line('Swagger UI: /api/documentation');

        return self::SUCCESS;
    }
}
