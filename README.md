# Laravel Web App

[![Laravel 10.x](https://img.shields.io/badge/Laravel-10.x-red.svg)](https://laravel.com/docs/10.x)
[![Laravel 11.x](https://img.shields.io/badge/Laravel-11.x-red.svg)](https://laravel.com/docs/11.x)
[![Laravel 12.x](https://img.shields.io/badge/Laravel-12.x-red.svg)](https://laravel.com/docs/12.x)
[![Laravel 13.x](https://img.shields.io/badge/Laravel-13.x-red.svg)](https://laravel.com/docs/13.x)

[![CI](https://github.com/ahinest-labs/laravelWebApp/actions/workflows/tests.yml/badge.svg?branch=main)](https://github.com/ahinest-labs/laravelWebApp/actions/workflows/tests.yml)
[![CI legacy](https://github.com/ahinest-labs/laravelWebApp/actions/workflows/tests-legacy.yml/badge.svg?branch=main)](https://github.com/ahinest-labs/laravelWebApp/actions/workflows/tests-legacy.yml)
[![Latest stable version](https://img.shields.io/packagist/v/ahinest/laravelwebapp)](https://packagist.org/packages/ahinest/laravelwebapp)
[![Total downloads](https://img.shields.io/packagist/dt/ahinest/laravelwebapp)](https://packagist.org/packages/ahinest/laravelwebapp)
[![License MIT](https://img.shields.io/github/license/ahinest-labs/laravelWebApp)](https://github.com/ahinest-labs/laravelWebApp/blob/main/LICENSE)

## User guide

[![English](https://img.shields.io/badge/lang-en-red.svg)](README.md)
[![Español](https://img.shields.io/badge/lang-es-yellow.svg)](README.es.md)

Laravel Web App adds a web app manifest and mobile metadata to a Laravel site. When a document request fails because the network is unavailable, a Service Worker can display a public offline notice.

## Features

- Serve a translated manifest through Laravel or generate a static file for the web server.
- Render escaped metadata with `@laravelWebApp`. Use the bundled icons and startup images or supply your own.
- Register the Worker on the application origin. The site remains responsible for its pages, navigation and assets.

## Requirements and compatibility

The package requires PHP `^8.1` and `laravel/framework` `^10.0 || ^11.0 || ^12.0 || ^13.0`. The framework determines the effective minimum. The table lists local Linux tests with real PHP interpreters.

| Laravel | Minimum PHP | PHP tested locally |
| --- | --- | --- |
| 10.x | 8.1 | 8.1, 8.2, 8.3 |
| 11.x | 8.2 | 8.2, 8.3, 8.4 |
| 12.x | 8.2 | 8.2, 8.3, 8.4, 8.5 |
| 13.x | 8.3 | 8.3, 8.4, 8.5 |

**Security warning.** Laravel 10 and 11 have outstanding security advisories. These rows verify compatibility in isolated environments. Use a maintained, patched framework for production. See [Security](#security).

## Installation

Back up existing published files before running these commands in the application.

```bash
composer require "ahinest/laravelwebapp:^2.0"
php artisan vendor:publish --provider="LaravelWebApp\Providers\LaravelWebAppServiceProvider" --tag=icons
php artisan vendor:publish --provider="LaravelWebApp\Providers\LaravelWebAppServiceProvider" --tag=serviceworker
```

Laravel discovers `LaravelWebApp\Providers\LaravelWebAppServiceProvider` automatically. If discovery is disabled, register it in the application's provider list. Serve the public directory over HTTPS or use localhost for development. The browser must support Service Workers and allow the registration script.

## Configuration

Use the same publication command with the desired `--tag`. Keep the provider filter because tag names are shared with other packages. Existing files are preserved by default.

| Tag | Destination |
| --- | --- |
| `config` | `config/laravelwebapp.php` |
| `views` | `resources/views/vendor/laravelwebapp/` |
| `icons` | `public/images/icons/` |
| `serviceworker` | `public/serviceworker.js`, `public/laravelwebapp-offline.html` |

The package fills missing keys at the root of `laravelwebapp` and inside `manifest`. Each supplied collection replaces the complete default collection, including an explicit `[]`. The two routes use the first defined middleware list in this order — `laravelwebapp.middleware`, `laravelwebapp.manifest.middleware`, then `['web']`. An empty list removes that group.

| Manifest settings | Defaults |
| --- | --- |
| `name`, `short_name` | `APP_NAME_WA` and `APP_SN_WA`, both default to `My Web App` |
| `description` | `APP_DESCRIPTION_WA`, defaults to `Made with love by EVillegas` |
| `lang`, `start_url` | `app.locale`, `/` |
| `display`, `orientation`, `status_bar` | `standalone`, `any`, `black` |
| `theme_color`, `background_color` | `#69F78C`, `#A1F188` |
| `icons`, `splash`, `shortcuts`, `custom` | Eight PNG icons, eleven startup images, one shortcut to `/` and no extensions |

For example, an application with book routes can use this partial `config/laravelwebapp.php`.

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

## Usage

Place the directive once in `resources/views/layouts/app.blade.php`. The bundled `/offline` view extends `layouts.app` and supplies its `content` section.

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

View the rendered head and open `/manifest.json`. For an installation at `https://example.org/shop`, the example links to `/shop/manifest.json` and starts at `https://example.org/shop/books/`. The Worker script lives at `/shop/serviceworker.js` with scope `/shop/`. Neither a nested page nor a CDN in `ASSET_URL` changes those URLs. Set `APP_URL` to the full application base for Artisan. Vite, Mix and their bundles belong to the application. The directive requires neither build tool.

## Customization

- `ManifestService::generate()` returns an array. It publishes known settings and explicit `custom` entries. Each custom key overrides the corresponding field before validation. `middleware` and `custom` stay internal. The name, short name, description and shortcut texts accept Laravel translation keys.
- Use JSON-compatible extensions. Circular data, invalid UTF-8, closures and invalid known values raise `InvalidArgumentException`. A custom serializer must return stable data. Validation covers the fields interpreted by the package.
- Navigation URLs use HTTP or HTTPS on the same origin. Both `books/` and `/books/` resolve from the application base. Explicit `scope` must contain the start URL and every shortcut. A shortcut requires `name` and `url`. Its optional `icons` accepts a single descriptor with `src` or a list.
- For example, `'icons' => ['192x192' => ['path' => 'brand/logo.png', 'purpose' => 'any']]`. Explicit `sizes` overrides the size key. Use positive dimensions or `any`, and purposes `any`, `maskable` or `monochrome`. MIME inference uses the URL path and omits unknown types. Empty icons omit the associated links. Only supported resolutions present in `splash` produce startup links.
- Bundled image paths follow the application base. Custom `brand/logo.png` resolves under that base, `/shared/logo.png` stays at the server root and absolute CDN URLs are preserved. Customize published `meta.blade.php` or `offline.blade.php` in the `laravelwebapp::` namespace.

## Routes and commands

| Interface | Behavior |
| --- | --- |
| `GET /manifest.json` · `laravelwebapp.manifest` | Dynamic `application/json` response. Generation failures return a generic JSON error with status 500. |
| `GET /offline` | Renders `laravelwebapp::offline` through Laravel. The Worker uses a separate static notice. |
| `php artisan webapp:manifest-deploy` | Writes `public/manifest.json` in the current locale. Also available as `Artisan::call('webapp:manifest-deploy')`. |

The command validates and encodes before writing an exclusive temporary file next to the target. It checks the write, closes the file and renames it. Allow creation and replacement in the public directory. Failure returns a nonzero status and preserves the previous manifest. A physical file may take priority over Laravel and bypass route middleware. Regenerate it after configuration, translation or base URL changes.

On Windows, `view:cache` can compile the template under a different key from the one used by a named lookup. Rendering succeeds but can compile it again. This also occurs without the provider.

## Offline behavior

The Worker uses the network for same-origin, in-scope GET document navigations. It passes through HTTP errors. Only a network failure triggers the notice. Cancellations, requests with `Authorization`, query strings (including GET forms), the relative `api` prefix, frames, assets and fetch/XHR requests are excluded. Review other API prefixes in your application.

Only `laravelwebapp-offline.html` is stored. Serve it as self-contained public HTML with status 200, no redirects, cookies, personalization or private data. Keep `<meta name="laravelwebapp-offline" content="public">`. The Worker fetches it without credentials and rejects private, non-cacheable or unexpected responses. A built-in 503 notice covers missing or inaccessible storage. Pages and user actions are never stored for offline use.

Publish the HTML before the Worker. Increase `CACHE_VERSION` when changing the notice or storage policy. Activation follows the browser lifecycle and removes only older versions of this package's cache for the same scope. A different registration at the same scope is respected. Cache names reduce accidental collisions. Applications sharing an origin can still access each other's Cache Storage.

## Upgrading from 1.0.0

1. Check the compatibility table. Version 1.0.0 declared PHP `>=7.2.5` without an explicit framework constraint. Back up published configuration, views, scripts and images.
2. Replace the Composer requirement explicitly once the new package is published. `replace: self.version` covers the matching version of the old name. Version 2.0.0 cannot satisfy `^1.0`.

```bash
composer remove edwinylil1/laravelwebapp --no-update
composer require "ahinest/laravelwebapp:^2.0" --no-update
composer update edwinylil1/laravelwebapp ahinest/laravelwebapp --with-all-dependencies
```

3. Keep the `LaravelWebApp\` namespace and `config/laravelwebapp.php`. Check the middleware precedence above. Validate URLs, sizes and shortcuts, move extensions into `manifest.custom` and review empty collections.
4. Compare your copies with `vendor/ahinest/laravelwebapp`. Merge customized Blade views, registration code and Worker changes manually. Use the publication commands to add missing files, including the new offline HTML. Update the bundled `icon-96x96.png` if you still use the old image. Preserve custom designs.
5. Rebuild any configuration, route and view caches used by your deployment. Regenerate the static manifest if present. Review old relative Worker registrations and `webapp-*` caches. Confirm ownership before removing any of them.

## Tests

From a source checkout with Composer, Node.js and npm, run the following. The independent consumer needs access to Composer repositories. Browser tests use a single worker and a temporary Chromium profile.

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

Chromium verifies Worker registration, lifecycle and offline behavior. Installation on Android, iOS and desktop operating systems remains unverified.

## Security

Run `composer audit --locked` against your application's lock. The isolated tests for Laravel 10.50.5 and 11.57.2 allow only reviewed advisory IDs for those versions and, on Laravel 10, Carbon 2.73.0. The audits still report them. Do not copy those exceptions into production. Send sensitive reports privately to [the maintainer](mailto:devvillegas@proton.me).

## Changelog

See the [changelog](CHANGELOG.md).

## License

[MIT](LICENSE).
