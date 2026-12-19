<?php

use Illuminate\Foundation\Support\Providers\RouteServiceProvider;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\ServiceProvider;

// Laravel 10 requiere la configuración de aplicación en el propio consumidor.
$providers = base_path('bootstrap/providers.php');

return [
    'name' => 'Consumer',
    'env' => 'testing',
    'url' => 'https://webapp.test',
    'key' => '12345678901234567890123456789012',
    'cipher' => 'AES-256-CBC',
    'locale' => 'en',
    'providers' => ServiceProvider::defaultProviders()
        ->merge([RouteServiceProvider::class])
        ->merge(is_file($providers) ? require $providers : [])
        ->toArray(),
    'aliases' => Facade::defaultAliases()->toArray(),
];
