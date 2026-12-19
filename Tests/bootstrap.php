<?php

require dirname(__DIR__).'/vendor/autoload.php';

// Evita que una variable heredada redirija las escrituras fuera de la aplicación temporal.
foreach ([
    'APP_CONFIG_CACHE', 'APP_ROUTES_CACHE', 'APP_PACKAGES_CACHE', 'APP_SERVICES_CACHE',
    'APP_EVENTS_CACHE', 'LARAVEL_STORAGE_PATH', 'VIEW_COMPILED_PATH', 'COMPOSER_VENDOR_DIR',
    'APP_NAME_WA', 'APP_SN_WA', 'APP_DESCRIPTION_WA', 'ASSET_URL',
] as $variable) {
    unset($_ENV[$variable], $_SERVER[$variable]);
    putenv($variable);
}
