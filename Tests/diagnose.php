<?php

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Application;
use LaravelWebApp\Providers\LaravelWebAppServiceProvider;
use LaravelWebApp\Services\ManifestService;
use LaravelWebApp\Tests\TemporaryApplication;
use Symfony\Component\Finder\Exception\DirectoryNotFoundException;
use Symfony\Component\Process\Process;

require __DIR__.'/bootstrap.php';

// Las regresiones se prueban también en PHPUnit. La comparación de claves depende de la plataforma.
$cases = [
    'integración' => ['middleware', 'partial'],
    'regresiones del manifiesto corregidas' => ['shortcut', 'encoding', 'writing'],
    'limitación de claves de vistas en Windows' => ['views', 'views-mixed', 'views-control'],
];
if ($argc === 1) {
    $failed = false;
    foreach ($cases as $group => $scenarios) {
        echo $group, PHP_EOL;
        foreach ($scenarios as $case) {
            $process = new Process([PHP_BINARY, __FILE__, $case]);
            $process->run();
            echo $case, ' -> ', $process->getOutput(), $process->getErrorOutput(), PHP_EOL;
            $failed = $failed || !$process->isSuccessful();
        }
    }
    exit($failed ? 1 : 0);
}

$case = $argv[1];
$workspace = new TemporaryApplication();

try {
    $base = $case === 'views-mixed' ? $workspace->path : realpath($workspace->path);
    mkdir($base.'/app');
    file_put_contents($base.'/composer.json', json_encode([
        'autoload' => ['psr-4' => ['App\\' => 'app/']],
    ], JSON_THROW_ON_ERROR));
    if ($case !== 'views-control') {
        file_put_contents($base.'/bootstrap/providers.php', '<?php return ['.LaravelWebAppServiceProvider::class.'::class];');
    }
    if ($case === 'middleware') {
        $config = var_export(dirname(__DIR__).'/Config/config.php', true);
        file_put_contents($base.'/config/laravelwebapp.php', "<?php
            \$config = require $config;
            \$config['manifest']['middleware'] = ['auth'];
            return \$config;");
    } elseif ($case === 'partial') {
        file_put_contents($base.'/config/laravelwebapp.php', "<?php return ['manifest' => ['name' => 'Local']];");
    }

    if (version_compare(Application::VERSION, '11.0', '<')) {
        (new Filesystem())->copyDirectory(__DIR__.'/Fixtures/legacy', $base.'/config');
    }
    $app = require __DIR__.'/Fixtures/app.php';
    $kernel = $app->make(Kernel::class);
    $kernel->bootstrap();
    $service = new ManifestService();
    $file = public_path('manifest.json');

    switch ($case) {
        case 'views':
        case 'views-control':
        case 'views-mixed':
            // Una plantilla sin directivas del paquete permite comparar Laravel con y sin el proveedor.
            file_put_contents(resource_path('views/plain.blade.php'), '<p>{{ 2 + 2 }}</p>');
            $status = $kernel->call('view:cache');
            $compiler = $app['blade.compiler'];
            $path = view('plain')->getPath();
            $compiled = $compiler->getCompiledPath(realpath($path));
            $named = $compiler->getCompiledPath($path);
            echo json_encode([
                'provider' => $app->providerIsLoaded(LaravelWebAppServiceProvider::class),
                'exit' => $status,
                'compiled' => is_file($compiled),
                'same_key' => $named === $compiled,
                'before' => is_file($named),
                'html' => view('plain')->render(),
                'after' => is_file($named),
            ], JSON_THROW_ON_ERROR);
            break;
        case 'middleware':
            $route = $app['router']->getRoutes()->getByName('laravelwebapp.manifest');
            echo json_encode($route->gatherMiddleware(), JSON_THROW_ON_ERROR);
            break;
        case 'partial':
            $result = $service->generate();
            echo json_encode(['name' => $result['name'], 'icons' => count($result['icons'])], JSON_THROW_ON_ERROR);
            break;
        case 'shortcut':
            config(['laravelwebapp.manifest.shortcuts' => [[
                'name' => 'Home', 'description' => 'Open home', 'url' => '/',
            ]]]);
            $shortcuts = $service->generate()['shortcuts'];
            echo json_encode($shortcuts, JSON_THROW_ON_ERROR);
            $failed = count($shortcuts) !== 1 || array_key_exists('icons', $shortcuts[0]);
            break;
        case 'encoding':
        case 'writing':
            if ($case === 'encoding') {
                config(['laravelwebapp.manifest.custom' => ['invalid' => "\xFF"]]);
                file_put_contents($file, '{"name":"Local"}');
            } else {
                mkdir($file);
            }
            $status = $kernel->call('webapp:manifest-deploy');
            echo 'exit=', $status, ' ', trim($kernel->output());
            $preserved = $case === 'encoding'
                ? is_file($file) && file_get_contents($file) === '{"name":"Local"}'
                : is_dir($file);
            $clean = scandir(public_path()) === ['.', '..', 'manifest.json'];
            echo ' ', json_encode(['preserved' => $preserved, 'clean' => $clean], JSON_THROW_ON_ERROR);
            $failed = $status === 0 || !$preserved || !$clean;
            break;
        default:
            throw new InvalidArgumentException('Caso desconocido.');
    }
} catch (ErrorException | DirectoryNotFoundException $error) {
    fwrite(STDERR, $error::class.' '.$error->getMessage());
    $failed = true;
} finally {
    $workspace->remove();
}

exit(($failed ?? false) ? 1 : 0);
