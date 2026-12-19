<?php

use Illuminate\Contracts\Console\Kernel as ConsoleKernel;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Console\Kernel;
use Illuminate\Foundation\Exceptions\Handler;
use Illuminate\Session\Middleware\StartSession;

$base = $base ?? dirname(__DIR__);
if (method_exists(Application::class, 'configure')) {
    return Application::configure(basePath: $base)
        ->withRouting(using: static function (): void {
            // El consumidor no añade rutas propias.
        })
        ->withMiddleware()
        ->withExceptions()
        ->create();
}

// Laravel 10 registra los kernels y el manejador de excepciones desde bootstrap/app.php.
$app = new Application($base);
$app->singleton(ConsoleKernel::class, Kernel::class);
$app->singleton(ExceptionHandler::class, Handler::class);
$app->singleton(HttpKernel::class, static function ($app) {
    return new class ($app, $app['router']) extends Illuminate\Foundation\Http\Kernel {
        protected $middlewareGroups = ['web' => [StartSession::class]];
    };
});

return $app;
