<?php

namespace LaravelWebApp\Providers;

use Illuminate\Routing\Router;
use Illuminate\Support\ServiceProvider;

/** Carga únicamente las rutas del paquete y deja la caché global a la aplicación. */
class RouteServiceProvider extends ServiceProvider
{
    public function boot(Router $router): void
    {
        $this->map($router);
    }

    /** Conserva el punto de extensión histórico para consumidores del proveedor. */
    public function before(Router $router): void
    {
    }

    /** Omite la carga del archivo cuando Laravel utiliza rutas en caché. */
    public function map(Router $router): void
    {
        $this->loadRoutesFrom(__DIR__.'/../Http/routes.php');
    }
}
