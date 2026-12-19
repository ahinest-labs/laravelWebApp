<?php

namespace LaravelWebApp\Tests;

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use LaravelWebApp\Providers\LaravelWebAppServiceProvider;
use LaravelWebApp\Services\ManifestService;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

/** Comprueba el uso programático de Artisan sin heredar registros estáticos de otras pruebas. */
final class HttpArtisanTest extends TestCase
{
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_manifest_deploy_is_available_after_http_boot(): void
    {
        $_SERVER['APP_RUNNING_IN_CONSOLE'] = $_ENV['APP_RUNNING_IN_CONSOLE'] = 'false';
        $workspace = new TemporaryApplication();

        try {
            $base = $workspace->path;
            mkdir($base.'/app');
            file_put_contents($base.'/composer.json', json_encode([
                'autoload' => ['psr-4' => ['App\\' => 'app/']],
            ], JSON_THROW_ON_ERROR));
            file_put_contents(
                $base.'/bootstrap/providers.php',
                '<?php return ['.LaravelWebAppServiceProvider::class.'::class];'
            );
            if (version_compare(Application::VERSION, '11.0', '<')) {
                (new Filesystem())->copyDirectory(__DIR__.'/Fixtures/legacy', $base.'/config');
            }

            $app = require __DIR__.'/Fixtures/app.php';
            self::assertFalse($app->runningInConsole());
            $request = Request::create('https://webapp.test/manifest.json');
            $response = $app->make(Kernel::class)->handle($request);
            self::assertSame(200, $response->getStatusCode());
            self::assertFalse($app->runningInConsole());
            self::assertTrue($app->providerIsLoaded(LaravelWebAppServiceProvider::class));

            $path = $base.'/public/manifest.json';
            self::assertFileDoesNotExist($path);
            $expected = (new ManifestService())->generate();
            self::assertSame(0, Artisan::call('webapp:manifest-deploy'));
            self::assertFileExists($path);
            self::assertSame($expected, json_decode(file_get_contents($path), true, flags: JSON_THROW_ON_ERROR));
        } finally {
            // Devolver a PHPUnit sus manejadores antes de que cierre el proceso aislado.
            if (isset($app) && $app->hasBeenBootstrapped()) {
                restore_exception_handler();
                restore_error_handler();
            }
            $workspace->remove();
        }
    }
}
