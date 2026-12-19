<?php

namespace LaravelWebApp\Tests;

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Bootstrap\SetRequestForConsole;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\ServiceProvider;
use LaravelWebApp\Console\Commands\DeployManifest;
use LaravelWebApp\Providers\LaravelWebAppServiceProvider;
use LaravelWebApp\Services\ManifestService;
use PHPUnit\Framework\Attributes\DataProvider;

/** Ejecuta los comandos reales sobre archivos exclusivos de la aplicación temporal. */
final class ConsoleTest extends TestCase
{
    public function test_publish_groups_copy_their_resources_and_preserve_local_edits(): void
    {
        $provider = LaravelWebAppServiceProvider::class;
        $groups = [
            'config' => ['Config/config.php', config_path('laravelwebapp.php')],
            'views' => ['resources/views', resource_path('views/vendor/laravelwebapp')],
            'icons' => ['assets/images/icons', public_path('images/icons')],
            'serviceworker' => ['assets/js', public_path()],
        ];

        foreach ($groups as $tag => [$source, $destination]) {
            $paths = ServiceProvider::pathsToPublish($provider, $tag);
            self::assertCount(1, $paths);
            self::assertSame(str_replace('\\', '/', $destination), str_replace('\\', '/', reset($paths)));
            self::assertSame(realpath(dirname(__DIR__).'/'.$source), realpath(array_key_first($paths)));

            $this->artisan('vendor:publish', ['--provider' => $provider, '--tag' => [$tag]])->assertSuccessful();
        }

        self::assertFileEquals(dirname(__DIR__).'/Config/config.php', config_path('laravelwebapp.php'));
        foreach (['meta', 'offline'] as $view) {
            self::assertFileExists(resource_path("views/vendor/laravelwebapp/$view.blade.php"));
        }
        $resources = ['serviceworker.js', 'laravelwebapp-offline.html'];
        foreach ($resources as $file) {
            self::assertFileEquals(dirname(__DIR__).'/assets/js/'.$file, public_path($file));
            file_put_contents(public_path($file), 'Local '.$file);
        }
        $this->artisan('vendor:publish', ['--provider' => $provider, '--tag' => ['serviceworker']])->assertSuccessful();
        foreach ($resources as $file) {
            self::assertSame('Local '.$file, file_get_contents(public_path($file)));
        }
        $manifest = (new ManifestService())->generate();
        foreach (array_merge(array_column($manifest['icons'], 'src'), $manifest['splash']) as $path) {
            self::assertFileEquals(dirname(__DIR__).'/assets'.$path, public_path(ltrim($path, '/')));
        }

        $custom = resource_path('views/vendor/laravelwebapp/meta.blade.php');
        file_put_contents($custom, '<title>Local</title>');
        $this->artisan('vendor:publish', ['--provider' => $provider, '--tag' => ['views']])->assertSuccessful();
        self::assertSame('<title>Local</title>', file_get_contents($custom));
    }

    public function test_deploy_creates_and_replaces_the_public_manifest(): void
    {
        $path = public_path('manifest.json');
        self::assertFileDoesNotExist($path);
        foreach (['Library', 'Shop'] as $name) {
            config(['laravelwebapp.manifest.name' => $name]);
            $this->artisan('webapp:manifest-deploy')->assertSuccessful();
            self::assertFileExists($path);
            $actual = json_decode(file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
            self::assertSame($name, $actual['name']);
            self::assertSame((new ManifestService())->generate(), $actual);
            self::assertSame(['.', '..', 'manifest.json'], scandir(public_path()));
        }
    }

    public function test_published_dimensions_match_all_declared_images(): void
    {
        $this->artisan('vendor:publish', [
            '--provider' => LaravelWebAppServiceProvider::class, '--tag' => ['icons'],
        ])->assertSuccessful();
        $manifest = (new ManifestService())->generate();
        $images = array_column($manifest['icons'], 'src', 'sizes') + $manifest['splash'];
        self::assertCount(19, $images);
        foreach ($images as $size => $src) {
            [$width, $height, $type] = getimagesize(public_path(ltrim($src, '/')));
            self::assertSame(IMAGETYPE_PNG, $type);
            self::assertSame($size, $width.'x'.$height, $src);
        }
    }

    public function test_console_uses_app_url_under_a_subdirectory(): void
    {
        config(['app.url' => 'https://webapp.test/shop', 'laravelwebapp.manifest.start_url' => 'catalogue']);
        (new SetRequestForConsole())->bootstrap($this->app);
        $this->artisan('webapp:manifest-deploy')->assertSuccessful();
        $manifest = json_decode(file_get_contents(public_path('manifest.json')), true, flags: JSON_THROW_ON_ERROR);
        self::assertSame('https://webapp.test/shop/catalogue', $manifest['start_url']);
        self::assertSame('/shop/', $manifest['shortcuts'][0]['url']);
        self::assertSame('/shop/images/icons/icon-72x72.png', $manifest['shortcuts'][0]['icons'][0]['src']);
    }

    public function test_generation_and_encoding_failures_preserve_the_previous_bytes(): void
    {
        $stream = fopen('php://memory', 'rb');
        try {
            $cases = [
                ['display' => false], ['bad' => "\xff"], ['resource' => $stream],
                ['nan' => NAN], ['callback' => static fn () => true],
            ];
            foreach ($cases as $custom) {
                config(['laravelwebapp.manifest.custom' => $custom]);
                $this->assertFailedDeploymentPreservesFile();
            }
        } finally {
            fclose($stream);
        }
    }

    public function test_nested_extension_failure_preserves_previous_manifest(): void
    {
        config(['laravelwebapp.manifest.custom.extension' => (object) ['callback' => static fn () => true]]);
        $this->assertFailedDeploymentPreservesFile();
    }

    public function test_real_directory_at_destination_is_preserved(): void
    {
        $path = public_path('manifest.json');
        mkdir($path);
        file_put_contents($path.'/keep', 'untouched');
        self::assertSame(1, Artisan::call('webapp:manifest-deploy'));
        self::assertStringContainsString('No se pudo escribir', Artisan::output());
        self::assertSame('untouched', file_get_contents($path.'/keep'));
        self::assertSame(['.', '..', 'manifest.json'], scandir(public_path()));
    }

    public function test_read_only_file_on_windows_is_preserved(): void
    {
        if (PHP_OS_FAMILY !== 'Windows') {
            self::markTestSkipped('El atributo de solo lectura se comprueba en Windows.');
        }
        $path = public_path('manifest.json');
        file_put_contents($path, 'previous');
        try {
            self::assertTrue(chmod($path, 0444));
            clearstatcache(true, $path);
            self::assertFalse(is_writable($path));
            self::assertSame(1, Artisan::call('webapp:manifest-deploy'));
            self::assertSame('previous', file_get_contents($path));
            self::assertSame(['.', '..', 'manifest.json'], scandir(public_path()));
        } finally {
            chmod($path, 0644);
        }
    }

    public static function simulatedFailures(): array
    {
        return [['short write'], ['failed write'], ['failed rename']];
    }

    #[DataProvider('simulatedFailures')]
    public function test_simulated_io_failure_cleans_real_temporary_file(string $failure): void
    {
        // Solo se simula la operación indicada. El temporal y el destino son archivos reales.
        $command = new class extends DeployManifest {
            public string $failure;
            public string $temporary;
            public mixed $stream;
            public bool $closedBeforeRename = false;

            protected function write($stream, string $json): int|false
            {
                $this->stream = $stream;
                $this->temporary = stream_get_meta_data($stream)['uri'];

                return match ($this->failure) {
                    'short write' => parent::write($stream, substr($json, 0, 7)),
                    'failed write' => false,
                    default => parent::write($stream, $json),
                };
            }

            protected function replace(string $temporary, string $path): bool
            {
                $this->closedBeforeRename = !is_resource($this->stream) && is_file($temporary) && is_file($path);

                return false;
            }
        };
        $command->failure = $failure;
        $this->app->make(Kernel::class)->registerCommand($command);
        $this->assertFailedDeploymentPreservesFile();
        self::assertSame(realpath(public_path()), realpath(dirname($command->temporary)));
        self::assertFileDoesNotExist($command->temporary);
        self::assertFalse(is_resource($command->stream));
        self::assertSame($failure === 'failed rename', $command->closedBeforeRename);
    }

    private function assertFailedDeploymentPreservesFile(): void
    {
        $path = public_path('manifest.json');
        $previous = "{ \"name\" : \"Anterior\" }\r\n";
        file_put_contents($path, $previous);
        self::assertSame(1, Artisan::call('webapp:manifest-deploy'));
        self::assertNotSame('', trim(Artisan::output()));
        self::assertSame($previous, file_get_contents($path));
        self::assertSame(['.', '..', 'manifest.json'], scandir(public_path()));
    }
}
