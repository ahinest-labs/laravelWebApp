<?php

namespace LaravelWebApp\Providers;

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\ServiceProvider;
use LaravelWebApp\Console\Commands\DeployManifest;
use LaravelWebApp\Services\MetaService;

/** Integra la configuración, rutas, vistas y recursos publicables de Laravel Web App. */
class LaravelWebAppServiceProvider extends ServiceProvider
{
    /** Prepara la configuración antes de registrar el proveedor de rutas. */
    public function register(): void
    {
        $this->registerConfig();
        $this->app->register(RouteServiceProvider::class);
    }

    /** Registra los recursos cuando los demás proveedores ya están disponibles. */
    public function boot(): void
    {
        $this->publishes([
            __DIR__.'/../Config/config.php' => config_path('laravelwebapp.php'),
        ], 'config');

        $this->registerIcons();
        $this->registerViews();
        $this->registerServiceworker();
        $this->registerDirective();

        // Artisan::call() también puede ejecutarse después de un arranque HTTP.
        $this->registerCommands();
    }

    /**
     * Completa los dos niveles de opciones sin mezclar el contenido de colecciones.
     * Una configuración en caché ya incluye los valores resueltos al generarla.
     */
    protected function registerConfig(): void
    {
        if ($this->app->configurationIsCached()) {
            return;
        }

        $config = $this->app['config'];
        $defaults = require __DIR__.'/../Config/config.php';
        $settings = $config->get('laravelwebapp', []) + $defaults;
        $settings['manifest'] += $defaults['manifest'];

        $config->set('laravelwebapp', $settings);
    }

    /** Laravel da prioridad a las vistas del consumidor solo si su directorio existe. */
    public function registerViews(): void
    {
        $source = __DIR__.'/../resources/views';
        $this->publishes([$source => base_path('resources/views/vendor/laravelwebapp')], 'views');
        $this->loadViewsFrom($source, 'laravelwebapp');
    }

    /** Publica los iconos y las pantallas de inicio en el directorio público. */
    protected function registerIcons(): void
    {
        $this->publishes([
            __DIR__.'/../assets/images/icons' => public_path('images/icons'),
        ], 'icons');
    }

    /** Conserva la ubicación pública del script del Service Worker. */
    protected function registerServiceworker(): void
    {
        $this->publishes([__DIR__.'/../assets/js' => public_path()], 'serviceworker');
    }

    /** La directiva genera PHP que consulta el manifiesto al renderizar la vista. */
    public function registerDirective(): void
    {
        Blade::directive('laravelWebApp', static fn (): string => (new MetaService())->render());
    }

    /** Expone el comando que escribe el manifiesto estático. */
    public function registerCommands(): void
    {
        $this->commands([DeployManifest::class]);
    }
}
