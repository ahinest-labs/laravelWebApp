<?php

namespace LaravelWebApp\Tests;

use InvalidArgumentException;
use JsonSerializable;
use LaravelWebApp\Services\ManifestService;
use PHPUnit\Framework\Attributes\DataProvider;

/** Caracteriza el manifiesto generado en el contexto de la aplicación consumidora. */
final class ManifestTest extends TestCase
{
    public function test_default_manifest_has_installation_fields_and_public_images(): void
    {
        $manifest = (new ManifestService())->generate();

        self::assertSame('My Web App', $manifest['name']);
        self::assertSame('My Web App', $manifest['short_name']);
        self::assertSame('Made with love by EVillegas', $manifest['description']);
        self::assertSame('https://webapp.test/', $manifest['start_url']);
        self::assertSame('en', $manifest['lang']);
        self::assertSame('standalone', $manifest['display']);
        self::assertSame('any', $manifest['orientation']);
        self::assertSame('#69F78C', $manifest['theme_color']);
        self::assertSame('#A1F188', $manifest['background_color']);
        self::assertSame('black', $manifest['status_bar']);
        self::assertCount(11, $manifest['splash']);
        self::assertSame('/images/icons/splash-640x1136.png', $manifest['splash']['640x1136']);
        self::assertCount(8, $manifest['icons']);
        foreach (['192x192', '512x512'] as $size) {
            self::assertContains([
                'src' => "/images/icons/icon-$size.png",
                'type' => 'image/png',
                'sizes' => $size,
                'purpose' => 'any',
            ], $manifest['icons']);
        }
    }

    public function test_texts_are_translated_and_start_url_uses_the_consumer_origin(): void
    {
        $this->app['translator']->addLines([
            'pwa.title' => 'Biblioteca', 'pwa.short' => 'Libros', 'pwa.about' => 'Mis lecturas',
        ], 'es');
        $this->app->setLocale('es');
        config([
            'laravelwebapp.manifest.name' => 'pwa.title',
            'laravelwebapp.manifest.short_name' => 'pwa.short',
            'laravelwebapp.manifest.description' => 'pwa.about',
            'laravelwebapp.manifest.start_url' => '/libros',
        ]);

        $manifest = (new ManifestService())->generate();
        self::assertSame('Biblioteca', $manifest['name']);
        self::assertSame('Libros', $manifest['short_name']);
        self::assertSame('Mis lecturas', $manifest['description']);
        self::assertSame('https://webapp.test/libros', $manifest['start_url']);
    }

    public function test_explicit_icon_size_and_translated_shortcut(): void
    {
        $this->app['translator']->addLines(['links.name' => 'Library', 'links.about' => 'Open library'], 'en');
        config([
            'laravelwebapp.manifest.icons' => [
                'small' => ['path' => '/logo.webp', 'sizes' => '96x96', 'purpose' => 'maskable'],
            ],
            'laravelwebapp.manifest.shortcuts' => [[
                'name' => 'links.name',
                'description' => 'links.about',
                'url' => '/library',
                'icons' => ['src' => '/book.png', 'purpose' => 'any', 'sizes' => '72x72'],
            ]],
        ]);

        $manifest = (new ManifestService())->generate();
        self::assertSame([[
            'src' => '/logo.webp', 'type' => 'image/webp', 'sizes' => '96x96', 'purpose' => 'maskable',
        ]], $manifest['icons']);
        self::assertSame([[
            'name' => 'Library',
            'description' => 'Open library',
            'url' => '/library',
            'icons' => [['src' => '/book.png', 'type' => 'image/png', 'purpose' => 'any', 'sizes' => '72x72']],
        ]], $manifest['shortcuts']);
    }

    public function test_custom_fields_take_priority_and_shortcuts_can_be_disabled(): void
    {
        $this->app['translator']->addLines(['custom.about' => 'New description'], 'en');
        config([
            'laravelwebapp.manifest.shortcuts' => [],
            'laravelwebapp.manifest.custom' => [
                'description' => 'custom.about', 'display' => 'fullscreen', 'categories' => ['books'],
            ],
        ]);

        $manifest = (new ManifestService())->generate();
        self::assertSame([], $manifest['shortcuts']);
        self::assertSame('New description', $manifest['description']);
        self::assertSame('fullscreen', $manifest['display']);
        self::assertSame(['books'], $manifest['categories']);
    }

    public function test_optional_shortcut_fields_and_explicit_empty_icons(): void
    {
        config(['laravelwebapp.manifest.icons' => [], 'laravelwebapp.manifest.shortcuts' => [
            ['name' => 'Open', 'url' => '/open'],
            ['name' => 'Read', 'short_name' => 'R', 'description' => 'Book', 'url' => '/read', 'icons' => []],
        ]]);
        $manifest = (new ManifestService())->generate();
        self::assertSame([], $manifest['icons']);
        self::assertSame(['name' => 'Open', 'url' => '/open'], $manifest['shortcuts'][0]);
        self::assertSame('R', $manifest['shortcuts'][1]['short_name']);
        self::assertArrayNotHasKey('icons', $manifest['shortcuts'][1]);
    }

    public function test_icon_types_use_the_url_path_and_respect_custom_fields(): void
    {
        $types = [
            'PNG' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'svg' => 'image/svg+xml',
            'webp' => 'image/webp', 'gif' => 'image/gif', 'ico' => 'image/x-icon', 'avif' => 'image/avif',
            'unknown' => null,
        ];
        $icons = [];
        foreach ($types as $extension => $type) {
            $icons[] = ['src' => "https://cdn.test/logo.$extension?v=.css#x.jpg", 'sizes' => '32x32 72x72',
                'purpose' => 'any maskable', 'label' => 'Brand'];
        }
        config(['laravelwebapp.manifest.custom' => ['icons' => $icons]]);
        $actual = (new ManifestService())->generate()['icons'];
        foreach (array_values($types) as $index => $type) {
            self::assertSame($icons[$index]['src'], $actual[$index]['src']);
            self::assertSame('Brand', $actual[$index]['label']);
            if ($type === null) {
                self::assertArrayNotHasKey('type', $actual[$index]);
            } else {
                self::assertSame($type, $actual[$index]['type']);
            }
        }
    }

    public function test_custom_scope_absolute_start_and_relative_shortcuts(): void
    {
        config(['laravelwebapp.manifest.custom' => [
            'scope' => '/books/',
            'start_url' => 'https://webapp.test:443/books/list?q=1#top',
            'icons' => [],
            'shortcuts' => [[
                'url' => './books/new', 'name' => 'New', 'icons' => [['src' => 'book.svg', 'sizes' => 'any']],
            ]],
            'extension' => ['feature' => true],
        ]]);
        $manifest = (new ManifestService())->generate();
        self::assertSame('/books/', $manifest['scope']);
        self::assertSame('https://webapp.test:443/books/list?q=1#top', $manifest['start_url']);
        self::assertSame([], $manifest['icons']);
        self::assertSame('/books/new', $manifest['shortcuts'][0]['url']);
        self::assertSame('image/svg+xml', $manifest['shortcuts'][0]['icons'][0]['type']);
        self::assertSame(['feature' => true], $manifest['extension']);
    }

    public function test_custom_collections_can_replace_all_defaults_with_empty_lists(): void
    {
        config(['laravelwebapp.manifest.custom' => ['icons' => [], 'shortcuts' => [], 'splash' => []]]);
        $manifest = (new ManifestService())->generate();
        foreach (['icons', 'shortcuts', 'splash'] as $field) {
            self::assertSame([], $manifest[$field]);
        }
        self::assertArrayNotHasKey('middleware', $manifest);
        self::assertArrayNotHasKey('custom', $manifest);
    }

    public function test_only_public_settings_and_explicit_extensions_are_published(): void
    {
        config([
            'laravelwebapp.manifest.internal_probe' => 'private',
            'laravelwebapp.manifest.scope' => '/',
            'laravelwebapp.manifest.custom' => [
                'extension' => ['enabled' => true], 'display' => 'browser',
                'middleware' => ['auth'], 'custom' => ['other' => true],
            ],
        ]);

        $manifest = (new ManifestService())->generate();
        self::assertSame(['enabled' => true], $manifest['extension']);
        self::assertSame('browser', $manifest['display']);
        self::assertSame('/', $manifest['scope']);
        self::assertArrayNotHasKey('internal_probe', $manifest);
        self::assertArrayNotHasKey('middleware', $manifest);
        self::assertArrayNotHasKey('custom', $manifest);
    }

    public function test_valid_extension_preserves_shared_objects_and_json_values(): void
    {
        $shared = (object) ['items' => [null, true, false, 0, 2.5, 'text', []]];
        $serializable = new class implements JsonSerializable {
            public function jsonSerialize(): array
            {
                return ['label' => 'Public'];
            }
        };
        $extension = ['first' => $shared, 'again' => $shared, 'details' => $serializable];
        config(['laravelwebapp.manifest.custom.extension' => $extension]);

        $manifest = (new ManifestService())->generate();
        self::assertSame($extension, $manifest['extension']);
        $json = json_decode(json_encode($manifest, JSON_THROW_ON_ERROR), true, flags: JSON_THROW_ON_ERROR);
        self::assertSame(['label' => 'Public'], $json['extension']['details']);
        self::assertSame($shared->items, $json['extension']['first']['items']);
        self::assertSame($json['extension']['first'], $json['extension']['again']);
    }

    public function test_nested_extension_rejects_closure_in_object_property(): void
    {
        $nested = (object) ['items' => [(object) ['callback' => static fn () => true]]];
        config(['laravelwebapp.manifest.custom.extension' => $nested]);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('extension.items.0.callback');
        (new ManifestService())->generate();
    }

    public function test_nested_extension_rejects_closure_returned_by_json_serializer(): void
    {
        $extension = new class implements JsonSerializable {
            public function jsonSerialize(): object
            {
                return (object) ['callback' => static fn () => true];
            }
        };
        config(['laravelwebapp.manifest.custom.extension' => $extension]);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('extension.callback');
        (new ManifestService())->generate();
    }

    public function test_circular_extension_rejects_recursive_array(): void
    {
        $extension = [];
        $extension['self'] = &$extension;
        config(['laravelwebapp.manifest.custom.extension' => $extension]);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('JSON');
        (new ManifestService())->generate();
    }

    public function test_circular_extension_rejects_object_referenced_through_list(): void
    {
        $extension = new \stdClass();
        $extension->children = [$extension];
        config(['laravelwebapp.manifest.custom.extension' => $extension]);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('JSON');
        (new ManifestService())->generate();
    }

    public static function invalidSettings(): iterable
    {
        foreach ([
            'name' => false, 'short_name' => ' ', 'description' => [], 'display' => 'floating',
            'orientation' => 'left', 'status_bar' => 42, 'lang' => '', 'theme_color' => '#ZZZ',
            'background_color' => [], 'icons' => null, 'splash' => 'screen', 'shortcuts' => true,
        ] as $key => $value) {
            yield $key => [$key, $value, $key];
            yield "custom.$key" => ["custom.$key", $value, $key];
        }
        yield 'custom list' => ['custom', ['wrong'], 'custom'];
        yield 'null custom' => ['custom', null, 'custom'];
        yield 'splash path' => ['splash', ['640x1136' => null], 'splash'];
        yield 'invalid key' => ['icons', ['small' => ['path' => 'x.png']], 'sizes'];
        yield 'missing path' => ['icons', ['32x32' => []], 'icons'];
        yield 'bad purpose' => ['icons', ['32x32' => ['path' => 'x', 'purpose' => 'any false']], 'purpose'];
        yield 'invalid size' => ['custom.icons', [['src' => '/img', 'sizes' => '1x1 0x5']], 'sizes'];
        yield 'invalid type' => ['custom.icons', [['src' => '/img', 'type' => 'script']], 'type'];
        yield 'unsafe icon' => ['icons', [['src' => 'javascript:alert(1)']], 'icons'];
        yield 'missing name' => ['shortcuts', [['url' => '/']], 'name'];
        yield 'blank name' => ['shortcuts', [['name' => ' ', 'url' => '/']], 'name'];
        yield 'missing url' => ['shortcuts', [['name' => 'Bad']], 'url'];
        yield 'bad shortcut icon' => ['custom.shortcuts', [['name' => 'Bad', 'url' => '/', 'icons' => [[]]]], 'icons'];
        foreach (['javascript:alert(1)', '//else.test', 'https://else.test', 'http://webapp.test',
            'https://webapp.test:9000/', 'https://user@webapp.test/', 'https:/bad', '/\\else.test', "a\nb",
            'webapp.test:443/invalid', 'https://webapp.test:/invalid'] as $url) {
            yield ['start_url', $url, 'start_url'];
            yield ['custom.shortcuts', [['name' => 'Open', 'url' => $url]], 'url'];
        }
        yield 'foreign scope' => ['custom.scope', 'https://else.test/', 'scope'];
        yield 'outside scope' => ['custom', ['scope' => '/app', 'start_url' => '/apple'], 'start_url'];
        yield 'encoded traversal' => ['custom', ['scope' => '/app/', 'start_url' => '/app/%2e%2E/out'], 'start_url'];
        yield 'shortcut scope' => ['custom', ['scope' => '/app/', 'start_url' => '/app/home'], 'shortcuts'];
    }

    #[DataProvider('invalidSettings')]
    public function test_invalid_settings_identify_the_field(string $key, mixed $value, string $field): void
    {
        config(["laravelwebapp.manifest.$key" => $value]);
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage($field);
        (new ManifestService())->generate();
    }
}
