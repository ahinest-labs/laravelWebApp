<?php

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Foundation\Application;
use Illuminate\Http\Request;
use LaravelWebApp\Providers\LaravelWebAppServiceProvider;
use Symfony\Component\Console\Input\ArgvInput;
use Symfony\Component\Console\Output\ConsoleOutput;

// Este proceso usa exclusivamente las dependencias de producción instaladas por el consumidor.
require getenv('COMPOSER_VENDOR_DIR').'/autoload.php';
$app = require getcwd().'/bootstrap/app.php';
$kernel = $app->make(Kernel::class);
if ($argv[1] !== 'inspect') {
    $input = new ArgvInput();
    $status = $kernel->handle($input, new ConsoleOutput());
    $kernel->terminate($input, $status);
    exit($status);
}

$kernel->bootstrap();
$compiler = $app['blade.compiler'];
$source = view('head')->getPath();
$compiled = $compiler->getCompiledPath(realpath($source));
$precompiled = is_file($compiled) && !$compiler->isExpired(realpath($source));
$namedViewCached = !$compiler->isExpired($source);
$cachedHtml = $precompiled ? view()->file($compiled)->render() : null;
$http = $app->make(HttpKernel::class);
$responses = [];
foreach (['manifest.json', 'offline'] as $uri) {
    $request = Request::create('https://webapp.test/'.$uri);
    $response = $http->handle($request);
    $responses[$uri] = [
        'status' => $response->getStatusCode(),
        'maxAge' => $response->getMaxAge(),
        'body' => $response->getContent(),
    ];
    $http->terminate($request, $response);
}

echo json_encode([
    'provider' => $app->providerIsLoaded(LaravelWebAppServiceProvider::class),
    'source' => (new ReflectionClass(LaravelWebAppServiceProvider::class))->getFileName(),
    'framework' => (new ReflectionClass(Application::class))->getFileName(),
    'version' => Application::VERSION,
    'routes' => $app->routesAreCached(),
    'config' => $app->configurationIsCached(),
    'views' => $precompiled,
    'namedViewCached' => $namedViewCached,
    'cachedHtml' => $cachedHtml,
    'route' => route('laravelwebapp.manifest', [], false),
    'responses' => $responses,
    'head' => view('head')->render(),
], JSON_THROW_ON_ERROR);
