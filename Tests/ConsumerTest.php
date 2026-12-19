<?php

namespace LaravelWebApp\Tests;

use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Application;
use LaravelWebApp\Providers\LaravelWebAppServiceProvider;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

/** Instala el paquete por Composer y arranca cada escenario fuera de Testbench. */
final class ConsumerTest extends TestCase
{
    private const PACKAGE = 'ahinest/laravelwebapp';
    private const CANDIDATE = '2.0.0';

    private static TemporaryApplication $installation;
    private TemporaryApplication $workspace;

    /** Comparte solo la instalación de producción, nunca el contenedor ni las cachés. */
    public static function setUpBeforeClass(): void
    {
        self::$installation = new TemporaryApplication();
        $base = self::$installation->path;
        $files = new Filesystem();
        $source = $base.'/source';
        foreach (['Config', 'Console', 'Http', 'Providers', 'Services', 'assets', 'resources'] as $directory) {
            $files->copyDirectory(dirname(__DIR__).'/'.$directory, $source.'/'.$directory);
        }
        foreach (['composer.json', 'module.json', 'start.php'] as $file) {
            $files->copy(dirname(__DIR__).'/'.$file, $source.'/'.$file);
        }

        $major = (int) Application::VERSION;
        $project = Compatibility::isolated([
            'name' => 'tests/consumer',
            'repositories' => [[
                'type' => 'path',
                'url' => './source',
                'options' => ['symlink' => false, 'versions' => [self::PACKAGE => self::CANDIDATE]],
            ]],
            'require' => [
                self::PACKAGE => self::CANDIDATE,
                'laravel/framework' => Application::VERSION,
            ],
        ], $major);
        $files->put($base.'/composer.json', json_encode($project, JSON_THROW_ON_ERROR));

        $process = new Process([
            'composer', 'install', '--no-plugins', '--no-scripts', '--no-dev', '--prefer-dist',
            '--no-progress', '--no-interaction',
        ], $base, ['COMPOSER' => false, 'COMPOSER_VENDOR_DIR' => false]);
        $process->setTimeout(600)->mustRun();
        (new Process(['composer', 'check-platform-reqs', '--no-dev'], $base, ['COMPOSER' => false]))->mustRun();
        Compatibility::audit($base, $major, 'composer.json', 'consumer');
    }

    public static function tearDownAfterClass(): void
    {
        self::$installation->remove();
    }

    protected function setUp(): void
    {
        $this->workspace = new TemporaryApplication();
        $base = $this->workspace->path;
        $files = new Filesystem();
        $files->ensureDirectoryExists($base.'/app');
        $files->copy(__DIR__.'/Fixtures/app.php', $base.'/bootstrap/app.php');
        $files->put($base.'/composer.json', json_encode([
            'autoload' => ['psr-4' => ['App\\' => 'app/']],
        ], JSON_THROW_ON_ERROR));
        if (version_compare(Application::VERSION, '11.0', '<')) {
            $files->copyDirectory(__DIR__.'/Fixtures/legacy', $base.'/config');
        }
    }

    protected function tearDown(): void
    {
        $this->workspace->remove();
    }

    public function test_composer_discovers_the_installed_package_without_registration(): void
    {
        $this->artisan('package:discover');
        $packages = require $this->workspace->path.'/bootstrap/cache/packages.php';
        self::assertContains(LaravelWebAppServiceProvider::class, $packages[self::PACKAGE]['providers']);

        $result = $this->inspect();
        $vendor = self::$installation->path.'/vendor';
        self::assertSame(
            realpath($vendor.'/'.self::PACKAGE.'/Providers/LaravelWebAppServiceProvider.php'),
            $result['source']
        );
        self::assertSame(
            realpath($vendor.'/laravel/framework/src/Illuminate/Foundation/Application.php'),
            $result['framework']
        );
        self::assertDirectoryDoesNotExist($vendor.'/orchestra/testbench');
        self::assertDirectoryDoesNotExist($vendor.'/phpunit/phpunit');
        $lock = json_decode(file_get_contents(self::$installation->path.'/composer.lock'), true, flags: JSON_THROW_ON_ERROR);
        $installed = array_column($lock['packages'], null, 'name')[self::PACKAGE];
        self::assertSame(self::CANDIDATE, $installed['version']);
        self::assertSame('path', $installed['dist']['type']);
        self::assertSame('./source', $installed['dist']['url']);
        self::assertSame(['LaravelWebApp\\' => ''], $installed['autoload']['psr-4']);
        self::assertFileEquals(dirname(__DIR__).'/composer.json', $vendor.'/'.self::PACKAGE.'/composer.json');
        self::assertTrue($result['provider']);
        $this->artisan('webapp:manifest-deploy');
        $json = file_get_contents($this->workspace->path.'/public/manifest.json');
        self::assertSame(
            json_decode($result['responses']['manifest.json']['body'], true, flags: JSON_THROW_ON_ERROR),
            json_decode($json, true, flags: JSON_THROW_ON_ERROR)
        );
    }

    public static function middlewareCaches(): array
    {
        $header = [\Illuminate\Http\Middleware\SetCacheHeaders::class.':public;max_age=42'];

        return [
            'route:cache historical' => ['route:cache', ['manifest' => ['middleware' => $header]], 42],
            'config:cache historical' => ['config:cache', ['manifest' => ['middleware' => $header]], 42],
            'route:cache root' => ['route:cache', ['middleware' => $header, 'manifest' => ['middleware' => []]], 42],
            'config:cache empty root' => ['config:cache', ['middleware' => [], 'manifest' => ['middleware' => $header]], null],
        ];
    }

    #[DataProvider('middlewareCaches')]
    public function test_cached_middleware_on_both_routes(string $command, array $settings, ?int $maxAge): void
    {
        $file = $this->workspace->path.'/config/laravelwebapp.php';
        file_put_contents($file, '<?php return '.var_export($settings, true).';');
        $this->artisan($command);
        // El proceso nuevo debe usar la caché incluso si el archivo original ya no aporta el middleware.
        file_put_contents($file, "<?php return ['middleware' => ['invalid']];");
        $result = $this->inspect();
        self::assertTrue($result[$command === 'route:cache' ? 'routes' : 'config']);
        foreach ($result['responses'] as $response) {
            self::assertSame($maxAge, $response['maxAge']);
        }
    }

    public static function views(): array
    {
        return [['unpublished'], ['published'], ['custom']];
    }

    #[DataProvider('views')]
    public function test_view_cache_and_fresh_render(string $scenario): void
    {
        $path = $this->workspace->path.'/resources/views/vendor/laravelwebapp';
        self::assertDirectoryDoesNotExist($path);
        if ($scenario !== 'unpublished') {
            $this->artisan('vendor:publish', '--provider='.LaravelWebAppServiceProvider::class, '--tag=views');
            self::assertFileExists($path.'/meta.blade.php');
        }
        if ($scenario === 'custom') {
            file_put_contents($path.'/meta.blade.php', '<title>{{ $config["short_name"] }}</title>');
        }
        $this->artisan('view:cache');
        $result = $this->inspect($scenario === 'custom');
        self::assertTrue($result['views']);
        self::assertSame($result['head'], $result['cachedHtml']);
        if ($scenario === 'unpublished') {
            self::assertDirectoryDoesNotExist($path);
        }
        fwrite(STDERR, sprintf(
            "\nview:cache (%s) compilada y renderizada, reutilización por nombre %s\n",
            $scenario,
            $result['namedViewCached'] ? 'sí' : 'no'
        ));
    }

    /** Cada invocación inicia PHP de nuevo, sin reutilizar el contenedor anterior. */
    private function inspect(bool $custom = false): array
    {
        $result = json_decode($this->artisan('inspect'), true, flags: JSON_THROW_ON_ERROR);
        self::assertSame(Application::VERSION, $result['version']);
        self::assertSame('/manifest.json', $result['route']);
        $manifest = $result['responses']['manifest.json'];
        self::assertSame(200, $manifest['status'], substr($manifest['body'], 0, 300));
        self::assertSame('My Web App', json_decode($manifest['body'], true, flags: JSON_THROW_ON_ERROR)['name']);
        self::assertSame(200, $result['responses']['offline']['status']);
        self::assertStringContainsString('Connect to the internet', $result['responses']['offline']['body']);
        self::assertStringContainsString($custom ? '<title>My Web App</title>' : 'rel="manifest"', $result['head']);
        return $result;
    }

    private function artisan(string ...$arguments): string
    {
        $process = new Process([PHP_BINARY, __DIR__.'/Fixtures/console.php', ...$arguments], $this->workspace->path, [
            'COMPOSER_VENDOR_DIR' => realpath(self::$installation->path.'/vendor'),
            'APP_ENV' => 'testing',
            'APP_URL' => 'https://webapp.test',
            'APP_KEY' => '12345678901234567890123456789012',
            'SESSION_DRIVER' => 'array',
            'CACHE_STORE' => 'array',
        ]);
        return $process->mustRun()->getOutput();
    }
}
