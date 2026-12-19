<?php

namespace LaravelWebApp\Tests;

use LaravelWebApp\Providers\LaravelWebAppServiceProvider;
use Illuminate\Foundation\Application;
use Illuminate\Filesystem\Filesystem;
use Orchestra\Testbench\TestCase as OrchestraTestCase;

/** Arranca Testbench con registro explícito del proveedor y rutas propias para cada prueba. */
abstract class TestCase extends OrchestraTestCase
{
    private TemporaryApplication $workspace;

    protected function setUp(): void
    {
        $this->workspace = new TemporaryApplication();
        $base = $this->workspace->path;
        if (version_compare(Application::VERSION, '11.0', '<')) {
            // Laravel 10 obtiene la configuración base del esqueleto de la aplicación.
            (new Filesystem())->copyDirectory(\Orchestra\Testbench\default_skeleton_path('config'), $base.'/config');
        }
        $this->prepareConsumer($base);
        parent::setUp();
    }

    /** Permite instalar archivos del consumidor antes del registro de proveedores. */
    protected function prepareConsumer(string $base): void
    {
    }

    protected function getApplicationBasePath(): string
    {
        return $this->workspace->path;
    }

    protected function getPackageProviders($app): array
    {
        return [LaravelWebAppServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set([
            'view.paths' => [$app->resourcePath('views')],
            'view.compiled' => $app->storagePath('framework/views'),
        ]);
    }

    protected function tearDown(): void
    {
        try {
            parent::tearDown();
        } finally {
            $this->workspace->remove();
        }
    }
}
