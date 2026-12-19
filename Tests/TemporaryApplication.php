<?php

namespace LaravelWebApp\Tests;

use Illuminate\Filesystem\Filesystem;
use RuntimeException;

/** Prepara un directorio exclusivo por aplicación y elimina solo esa copia al terminar. */
final class TemporaryApplication
{
    public readonly string $path;

    public function __construct()
    {
        $this->path = dirname(__DIR__).'/.phpunit.cache/app-'.bin2hex(random_bytes(6));
        $files = new Filesystem();
        foreach (['bootstrap/cache', 'config', 'public', 'resources/views/layouts', 'storage/framework/views'] as $dir) {
            $files->ensureDirectoryExists($this->path.'/'.$dir);
        }

        $files->put($this->path.'/resources/views/layouts/app.blade.php', "<main>@yield('content')</main>");
        $files->put($this->path.'/resources/views/head.blade.php', '<head>@laravelWebApp</head>');
        // Blade considera caducada una compilación del mismo segundo que su plantilla.
        touch($this->path.'/resources/views/head.blade.php', time() - 2);
    }

    public function remove(): void
    {
        if (!(new Filesystem())->deleteDirectory($this->path)) {
            throw new RuntimeException('No se pudo eliminar la aplicación temporal.');
        }
    }
}
