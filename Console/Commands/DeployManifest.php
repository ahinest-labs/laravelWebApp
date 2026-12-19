<?php

namespace LaravelWebApp\Console\Commands;

use Illuminate\Console\Command;
use InvalidArgumentException;
use LaravelWebApp\Services\ManifestService;
use RuntimeException;
use Throwable;

/** Publica el manifiesto completo mediante un renombrado dentro del directorio público. */
class DeployManifest extends Command
{
    protected $signature = 'webapp:manifest-deploy';

    protected $description = 'Deploy the manifest.json into a json file.';

    public function handle()
    {
        try {
            $manifest = (new ManifestService())->generate();
            $json = json_encode($manifest, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR);
        } catch (InvalidArgumentException $error) {
            $this->error($error->getMessage());

            return self::FAILURE;
        } catch (Throwable $error) {
            $this->error('No se pudo generar o codificar manifest.json.');

            return self::FAILURE;
        }

        try {
            $this->publish(public_path('manifest.json'), $json);
        } catch (Throwable $error) {
            $this->error('No se pudo escribir o reemplazar manifest.json. Comprueba el destino y sus permisos.');

            return self::FAILURE;
        }

        $this->line('manifest.json file has been created.');

        return self::SUCCESS;
    }

    private function publish(string $path, string $json): void
    {
        clearstatcache(true, $path);
        if (is_link($path) || (file_exists($path) && (!is_file($path) || !is_writable($path)))) {
            throw new RuntimeException('Destino no escribible.');
        }

        $temporary = $path.'.'.bin2hex(random_bytes(16)).'.tmp';
        $stream = fopen($temporary, 'xb');
        if ($stream === false) {
            throw new RuntimeException('No se pudo crear el archivo temporal.');
        }

        $published = false;
        try {
            try {
                if ($this->write($stream, $json) !== strlen($json) || !fflush($stream)) {
                    throw new RuntimeException('Escritura incompleta.');
                }
            } finally {
                if (!fclose($stream)) {
                    throw new RuntimeException('No se pudo cerrar el archivo temporal.');
                }
            }

            $published = $this->replace($temporary, $path);
            if (!$published) {
                throw new RuntimeException('Falló el reemplazo del manifiesto.');
            }
        } finally {
            if (!$published && !unlink($temporary)) {
                throw new RuntimeException('No se pudo retirar el archivo temporal.');
            }
        }
    }

    /** @param resource $stream Archivo exclusivo abierto en modo binario. */
    protected function write($stream, string $json): int|false
    {
        return fwrite($stream, $json);
    }

    protected function replace(string $temporary, string $path): bool
    {
        return rename($temporary, $path);
    }
}
