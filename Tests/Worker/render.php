<?php

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Application;
use Illuminate\Http\Request;
use LaravelWebApp\Providers\LaravelWebAppServiceProvider;
use LaravelWebApp\Tests\TemporaryApplication;

require dirname(__DIR__).'/bootstrap.php';

// Renderiza la directiva con el origen del servidor local y una base independiente del CDN.
[$script, $origin, $mount, $path] = $argv;
$_SERVER['APP_RUNNING_IN_CONSOLE'] = 'false';
$_SERVER['ASSET_URL'] = 'https://cdn.invalid/bundles';
$workspace = new TemporaryApplication();

try {
    $base = $workspace->path;
    file_put_contents(
        $base.'/bootstrap/providers.php',
        '<?php return ['.LaravelWebAppServiceProvider::class.'::class];'
    );
    if (version_compare(Application::VERSION, '11.0', '<')) {
        (new Filesystem())->copyDirectory(dirname(__DIR__).'/Fixtures/legacy', $base.'/config');
    }

    $app = require dirname(__DIR__).'/Fixtures/app.php';
    $request = Request::create($origin.$path, server: [
        'SCRIPT_NAME' => $mount.'index.php',
        'SCRIPT_FILENAME' => $base.'/public/index.php',
        'PHP_SELF' => $mount.'index.php',
    ]);
    $app->instance('request', $request);
    $app->make(Kernel::class)->bootstrap();
    config(['laravelwebapp.manifest.start_url' => '/other/start']);
    echo view('head')->render();
} finally {
    $workspace->remove();
}
