# Laravel Web App

[![Laravel 10.x](https://img.shields.io/badge/Laravel-10.x-red.svg)](https://laravel.com/docs/10.x)
[![Laravel 11.x](https://img.shields.io/badge/Laravel-11.x-red.svg)](https://laravel.com/docs/11.x)
[![Laravel 12.x](https://img.shields.io/badge/Laravel-12.x-red.svg)](https://laravel.com/docs/12.x)
[![Laravel 13.x](https://img.shields.io/badge/Laravel-13.x-red.svg)](https://laravel.com/docs/13.x)

[![CI](https://github.com/ahinest-labs/laravelWebApp/actions/workflows/tests.yml/badge.svg?branch=main)](https://github.com/ahinest-labs/laravelWebApp/actions/workflows/tests.yml)
[![CI legacy](https://github.com/ahinest-labs/laravelWebApp/actions/workflows/tests-legacy.yml/badge.svg?branch=main)](https://github.com/ahinest-labs/laravelWebApp/actions/workflows/tests-legacy.yml)
[![Versión estable](https://img.shields.io/packagist/v/ahinest/laravelwebapp)](https://packagist.org/packages/ahinest/laravelwebapp)
[![Descargas totales](https://img.shields.io/packagist/dt/ahinest/laravelwebapp)](https://packagist.org/packages/ahinest/laravelwebapp)
[![Licencia MIT](https://img.shields.io/github/license/ahinest-labs/laravelWebApp)](https://github.com/ahinest-labs/laravelWebApp/blob/main/LICENSE)

## Guía de uso

[![English](https://img.shields.io/badge/lang-en-red.svg)](README.md)
[![Español](https://img.shields.io/badge/lang-es-yellow.svg)](README.es.md)

Laravel Web App añade un manifiesto de aplicación web y metadatos para móviles a un sitio Laravel. Si una petición de documento falla por falta de red, un Service Worker puede mostrar un aviso público sin conexión.

## Características

- Servir un manifiesto traducido desde Laravel o generar un archivo estático para el servidor web.
- Renderizar metadatos con escape HTML mediante `@laravelWebApp`. Usar los iconos y pantallas de inicio incluidos o aportar imágenes propias.
- Registrar el Worker en el origen de la aplicación. El sitio sigue gestionando sus páginas, navegación y recursos.

## Requisitos y compatibilidad

El paquete requiere PHP `^8.1` y `laravel/framework` `^10.0 || ^11.0 || ^12.0 || ^13.0`. El framework determina el mínimo efectivo. La tabla recoge pruebas locales en Linux con intérpretes reales.

| Laravel | PHP mínimo | PHP probado localmente |
| --- | --- | --- |
| 10.x | 8.1 | 8.1, 8.2, 8.3 |
| 11.x | 8.2 | 8.2, 8.3, 8.4 |
| 12.x | 8.2 | 8.2, 8.3, 8.4, 8.5 |
| 13.x | 8.3 | 8.3, 8.4, 8.5 |

**Advertencia de seguridad.** Laravel 10 y 11 tienen avisos de seguridad pendientes. Estas filas comprueban la compatibilidad en entornos aislados. Para producción, utilizar una versión con mantenimiento y parches de seguridad. Consultar [Seguridad](#seguridad).

## Instalación

Respaldar los archivos publicados existentes antes de ejecutar estos comandos en la aplicación.

```bash
composer require "ahinest/laravelwebapp:^2.0"
php artisan vendor:publish --provider="LaravelWebApp\Providers\LaravelWebAppServiceProvider" --tag=icons
php artisan vendor:publish --provider="LaravelWebApp\Providers\LaravelWebAppServiceProvider" --tag=serviceworker
```

Laravel descubre automáticamente `LaravelWebApp\Providers\LaravelWebAppServiceProvider`. Si el descubrimiento está desactivado, registrarlo en la lista de proveedores de la aplicación. Servir el directorio público mediante HTTPS o usar localhost en desarrollo. El navegador debe admitir Service Workers y permitir el script de registro.

## Configuración

Usar el mismo comando de publicación con el `--tag` deseado. Conservar el filtro del proveedor porque otros paquetes pueden compartir etiquetas. De forma predeterminada se conservan los archivos existentes.

| Etiqueta | Destino |
| --- | --- |
| `config` | `config/laravelwebapp.php` |
| `views` | `resources/views/vendor/laravelwebapp/` |
| `icons` | `public/images/icons/` |
| `serviceworker` | `public/serviceworker.js`, `public/laravelwebapp-offline.html` |

El paquete completa las claves ausentes en la raíz de `laravelwebapp` y dentro de `manifest`. Cada colección indicada sustituye por completo la predeterminada, incluso con un `[]` explícito. Las dos rutas utilizan la primera lista de middleware definida, en este orden — `laravelwebapp.middleware`, `laravelwebapp.manifest.middleware` y finalmente `['web']`. Una lista vacía elimina ese grupo.

| Opciones de manifest | Valores predeterminados |
| --- | --- |
| `name`, `short_name` | `APP_NAME_WA` y `APP_SN_WA`, ambas con valor inicial `My Web App` |
| `description` | `APP_DESCRIPTION_WA`, con valor inicial `Made with love by EVillegas` |
| `lang`, `start_url` | `app.locale`, `/` |
| `display`, `orientation`, `status_bar` | `standalone`, `any`, `black` |
| `theme_color`, `background_color` | `#69F78C`, `#A1F188` |
| `icons`, `splash`, `shortcuts`, `custom` | Ocho iconos PNG, once pantallas de inicio, un acceso directo a `/` y ninguna extensión |

Por ejemplo, una aplicación con rutas de libros puede usar este archivo parcial en `config/laravelwebapp.php`.

```php
<?php

return [
    'middleware' => ['web'],
    'manifest' => [
        'name' => 'Library',
        'short_name' => 'Books',
        'start_url' => 'books/',
        'shortcuts' => [['name' => 'New books', 'url' => 'books/new']],
        'custom' => ['scope' => 'books/', 'categories' => ['books']],
    ],
];
```

## Uso

Incluir la directiva una sola vez en `resources/views/layouts/app.blade.php`. La vista de `/offline` extiende `layouts.app` y proporciona la sección `content`.

```blade
<!doctype html>
<html>
<head>
    <title>{{ config('app.name') }}</title>
    @laravelWebApp
</head>
<body>
    @yield('content')
</body>
</html>
```

Inspeccionar la cabecera renderizada y abrir `/manifest.json`. En una instalación bajo `https://example.org/shop`, el ejemplo enlaza `/shop/manifest.json` y empieza en `https://example.org/shop/books/`. El Worker se registra desde `/shop/serviceworker.js` con ámbito `/shop/`. Estas URL se mantienen al navegar por páginas anidadas o usar un CDN en `ASSET_URL`. Definir `APP_URL` con la base completa de la aplicación para Artisan. Vite, Mix y los recursos compilados corresponden a la aplicación. La directiva funciona sin ambos compiladores.

## Personalización

- `ManifestService::generate()` devuelve un array. Publica los campos conocidos y las extensiones explícitas de `custom`. Cada clave de `custom` sustituye el campo correspondiente antes de validarlo. `middleware` y `custom` permanecen internos. El nombre, nombre corto, descripción y textos de accesos directos aceptan claves de traducción de Laravel.
- Usar extensiones compatibles con JSON. Los ciclos, el UTF-8 inválido, las funciones anónimas y los valores incorrectos en campos conocidos producen `InvalidArgumentException`. Los serializadores propios deben devolver datos estables. La validación cubre los campos que interpreta el paquete.
- Las URL de navegación deben usar HTTP o HTTPS en el mismo origen. Tanto `books/` como `/books/` se resuelven desde la base de la aplicación. Un `scope` explícito debe incluir la URL de inicio y cada acceso directo. Los accesos directos requieren `name` y `url`. El campo opcional `icons` admite un descriptor con `src` o una lista.
- Ejemplo de iconos disponibles en la aplicación — `'icons' => ['192x192' => ['path' => 'brand/logo.png', 'purpose' => 'any']]`. Un `sizes` explícito tiene prioridad sobre la clave de tamaño. Usar dimensiones positivas o `any` y propósitos `any`, `maskable` o `monochrome`. El MIME se deduce de la ruta y se omite si se desconoce. Sin iconos se omiten sus enlaces. Solo se enlazan resoluciones reconocidas presentes en `splash`.
- Las imágenes incluidas siguen la base de la aplicación. El recurso personalizado `brand/logo.png` se resuelve bajo esa base, `/shared/logo.png` conserva la raíz del servidor y las URL absolutas de CDN se mantienen. Personalizar las copias publicadas de `meta.blade.php` u `offline.blade.php` del espacio de vistas `laravelwebapp::`.

## Rutas y comandos

| Interfaz | Comportamiento |
| --- | --- |
| `GET /manifest.json` · `laravelwebapp.manifest` | Respuesta dinámica `application/json`. Si falla la generación, devuelve un error JSON genérico con estado 500. |
| `GET /offline` | Renderiza `laravelwebapp::offline` mediante Laravel. El Worker utiliza un aviso estático independiente. |
| `php artisan webapp:manifest-deploy` | Escribe `public/manifest.json` con el idioma actual. También se puede invocar con `Artisan::call('webapp:manifest-deploy')`. |

El comando valida y codifica antes de escribir un archivo temporal exclusivo junto al destino. Comprueba la escritura, cierra el archivo y lo renombra. Se requieren permisos de creación y reemplazo en el directorio público. Los fallos devuelven un código distinto de cero y conservan el manifiesto anterior. Un archivo físico puede tener prioridad sobre Laravel y evitar el middleware de la ruta. Regenerarlo cuando cambien configuración, traducciones o URL base.

En Windows, `view:cache` puede compilar la plantilla con una clave distinta de la que utiliza la búsqueda por nombre. La vista se renderiza, aunque puede volver a compilarse. También sucede sin el proveedor.

## Funcionamiento sin conexión

El Worker consulta la red para navegaciones GET de documentos dentro de su origen y ámbito. Entrega los errores HTTP sin sustituirlos. Solo muestra el aviso ante un fallo de red. Quedan fuera las cancelaciones, peticiones con `Authorization`, URL con consulta (incluidos formularios GET), el prefijo relativo `api`, marcos, recursos y solicitudes fetch/XHR. Revisar los demás prefijos de API de la aplicación.

Solo se almacena `laravelwebapp-offline.html`. Servirlo como HTML público autocontenido con estado 200, sin redirecciones, cookies, personalización ni datos privados. Mantener `<meta name="laravelwebapp-offline" content="public">`. El Worker lo solicita sin credenciales y rechaza respuestas privadas, no almacenables o inesperadas. Un aviso integrado con estado 503 cubre la ausencia del recurso o fallos de almacenamiento. Las páginas y operaciones de los usuarios nunca se guardan para uso sin conexión.

Publicar el HTML antes del Worker. Incrementar `CACHE_VERSION` al cambiar el aviso o la política de almacenamiento. La activación sigue el ciclo del navegador y solo retira versiones anteriores de la caché del paquete para el mismo ámbito. Se respeta el registro de otro script en ese ámbito. Los nombres de caché reducen colisiones accidentales. Las aplicaciones del mismo origen pueden acceder al almacenamiento de caché de las demás.

## Actualización desde 1.0.0

1. Revisar la tabla de compatibilidad. La versión 1.0.0 declaraba PHP `>=7.2.5` sin una restricción explícita del framework. Respaldar configuración, vistas, scripts e imágenes publicados.
2. Sustituir expresamente el requisito Composer cuando se publique el paquete nuevo. `replace: self.version` cubre la versión equivalente del nombre anterior. La versión 2.0.0 no satisface `^1.0`.

```bash
composer remove edwinylil1/laravelwebapp --no-update
composer require "ahinest/laravelwebapp:^2.0" --no-update
composer update edwinylil1/laravelwebapp ahinest/laravelwebapp --with-all-dependencies
```

3. Conservar el namespace `LaravelWebApp\` y `config/laravelwebapp.php`. Comprobar la precedencia del middleware. Validar URL, tamaños y accesos directos, trasladar las extensiones a `manifest.custom` y revisar las colecciones vacías.
4. Comparar las copias con `vendor/ahinest/laravelwebapp`. Integrar manualmente los cambios en las vistas Blade personalizadas, el registro y el Worker. Usar los comandos de publicación para añadir recursos ausentes, incluido el HTML sin conexión. Actualizar `icon-96x96.png` si se conserva la imagen original anterior. Respetar los diseños personalizados.
5. Regenerar las cachés de configuración, rutas y vistas que use el despliegue. Regenerar el manifiesto estático si existe. Revisar registros relativos antiguos del Worker y cachés `webapp-*`. Confirmar a qué aplicación pertenecen antes de retirarlos.

## Pruebas

Desde una copia del repositorio con Composer, Node.js y npm, ejecutar los siguientes comandos. El consumidor independiente necesita acceso a los repositorios Composer. Las pruebas de navegador usan un solo worker y un perfil temporal de Chromium.

```bash
composer install
composer check-platform-reqs
composer audit --locked
composer test
npm ci
npm audit --include=dev
npm test
npx playwright install chromium --only-shell
npm run test:browser
```

Chromium comprueba el registro, ciclo de vida y comportamiento sin conexión del Worker. Queda pendiente verificar la instalación en Android, iOS y sistemas de escritorio.

## Seguridad

Ejecutar `composer audit --locked` con el lock de la aplicación. Las pruebas aisladas de Laravel 10.50.5 y 11.57.2 admiten únicamente identificadores revisados para esas versiones y, en Laravel 10, Carbon 2.73.0. Las auditorías siguen mostrando esos avisos. No trasladar las excepciones a producción. Comunicar los problemas sensibles en privado al [mantenedor](mailto:devvillegas@proton.me).

## Historial

Consultar el [historial de cambios](CHANGELOG.es.md).

## Licencia

[MIT](LICENSE).
