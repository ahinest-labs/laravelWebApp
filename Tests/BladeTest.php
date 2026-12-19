<?php

namespace LaravelWebApp\Tests;

use Illuminate\Support\Js;
use LaravelWebApp\Services\ManifestService;
use Orchestra\Testbench\Attributes\DefineEnvironment;

/** Comprueba la salida HTML generada al ejecutar las plantillas Blade. */
final class BladeTest extends TestCase
{
    public function test_compiled_directive_reads_current_settings_and_escapes_attributes(): void
    {
        $compiler = $this->app['blade.compiler'];
        $source = view('head')->getPath();
        $compiler->compile($source);
        $compiled = $compiler->getCompiledPath($source);
        self::assertFileExists($compiled);
        $initial = view('head')->render();
        self::assertStringContainsString('<link rel="manifest" href="https://webapp.test/manifest.json">', $initial);
        self::assertStringContainsString('<meta name="theme-color" content="#69F78C">', $initial);
        self::assertStringContainsString('<meta name="application-name" content="My Web App">', $initial);
        self::assertStringContainsString('rel="apple-touch-icon" href="/images/icons/icon-512x512.png"', $initial);
        self::assertStringContainsString('href="/images/icons/splash-640x1136.png"', $initial);
        self::assertStringContainsString((string) Js::from('https://webapp.test/serviceworker.js'), $initial);
        self::assertStringContainsString('navigator.serviceWorker.register(script.href, { scope })', $initial);

        $title = 'A "book" & <tag> O\'Neil';
        config(['laravelwebapp.manifest.short_name' => $title, 'laravelwebapp.manifest.theme_color' => '#123456']);
        $html = $this->app['view']->file($compiled)->render();
        self::assertStringContainsString('content="A &quot;book&quot; &amp; &lt;tag&gt; O&#039;Neil"', $html);
        self::assertStringNotContainsString($title, $html);
        self::assertStringContainsString('<meta name="theme-color" content="#123456">', $html);
    }

    public function test_only_existing_view_directories_are_registered(): void
    {
        $paths = $this->app['view']->getFinder()->getHints()['laravelwebapp'];
        self::assertNotEmpty($paths);
        foreach ($paths as $path) {
            self::assertDirectoryExists($path);
        }
    }

    public function test_empty_and_partial_resources_render_only_supported_links(): void
    {
        config(['laravelwebapp.manifest.icons' => [], 'laravelwebapp.manifest.splash' => []]);
        $head = view('head')->render();
        foreach (['rel="icon"', 'apple-touch-icon', 'msapplication-TileImage', 'apple-touch-startup-image'] as $tag) {
            self::assertStringNotContainsString($tag, $head);
        }
        self::assertStringContainsString('rel="manifest"', $head);
        config(['laravelwebapp.manifest.splash' => [
            '640x1136' => '/splash.png?mode=1&lang=en', '123x456' => '/unknown.png',
        ]]);
        $head = view('head')->render();
        self::assertSame(1, substr_count($head, 'apple-touch-startup-image'));
        self::assertStringContainsString('/splash.png?mode=1&amp;lang=en', $head);
        self::assertStringNotContainsString('unknown.png', $head);
    }

    public function test_icon_selection_is_independent_of_order_and_sizes_are_optional(): void
    {
        $icons = [
            '512x512' => ['path' => '/mask.png', 'purpose' => 'maskable'],
            '192x192' => ['path' => '/brand.png?x=1&y=2', 'purpose' => 'any'],
            '72x72' => ['path' => '/small.png'],
        ];
        foreach ([$icons, array_reverse($icons)] as $list) {
            config(['laravelwebapp.manifest.icons' => $list]);
            $head = view('head')->render();
            self::assertSame(3, substr_count($head, '/brand.png?x=1&amp;y=2'));
            self::assertStringContainsString('sizes="192x192"', $head);
        }
        config(['laravelwebapp.manifest.custom.icons' => [['src' => '/logo.svg']]]);
        $head = view('head')->render();
        self::assertStringContainsString('href="/logo.svg"', $head);
        self::assertStringNotContainsString('sizes=', $head);
    }

    protected function configureCdn(): void
    {
        config(['app.asset_url' => 'https://cdn.test', 'app.mix_url' => 'https://mix.test']);
    }

    #[DefineEnvironment('configureCdn')]
    public function test_nested_consumer_with_and_without_vite_and_mix_manifests(): void
    {
        $this->app['router']->get('/nested/page', static fn () => view('head'));
        $this->withServerVariables([
            'SCRIPT_NAME' => '/shop/index.php', 'SCRIPT_FILENAME' => public_path('index.php'),
            'PHP_SELF' => '/shop/index.php',
        ]);
        $head = $this->get('https://webapp.test/shop/nested/page')->assertOk()->getContent();
        self::assertSame('https://cdn.test/test', asset('test'));
        self::assertStringContainsString('https://webapp.test/shop/manifest.json', $head);
        self::assertStringContainsString((string) Js::from('https://webapp.test/shop/serviceworker.js'), $head);
        self::assertStringContainsString('href="/shop/images/icons/icon-512x512.png"', $head);
        self::assertStringContainsString('href="/shop/images/icons/splash-640x1136.png"', $head);
        foreach (['/css/app.css', '/js/app.js', 'cdn.test', 'mix.test'] as $reference) {
            self::assertStringNotContainsString($reference, $head);
        }

        mkdir(public_path('build'));
        file_put_contents(public_path('build/manifest.json'), json_encode([
            'resources/site.js' => ['src' => 'resources/site.js', 'file' => 'assets/site-abc.js', 'isEntry' => true],
        ], JSON_THROW_ON_ERROR));
        file_put_contents(public_path('mix-manifest.json'), '{"/legacy.css":"/legacy.css?id=123"}');
        file_put_contents(resource_path('views/bundles.blade.php'), <<<'BLADE'
            @vite('resources/site.js')
            <link rel="stylesheet" href="{{ mix('/legacy.css') }}">
            @laravelWebApp
            BLADE);
        $bundles = view('bundles')->render();
        self::assertStringContainsString('https://cdn.test/build/assets/site-abc.js', $bundles);
        self::assertStringContainsString('https://mix.test/legacy.css?id=123', $bundles);
        self::assertStringContainsString((string) Js::from('https://webapp.test/shop/serviceworker.js'), $bundles);
        self::assertSame('https://webapp.test/shop/', (new ManifestService())->generate()['start_url']);
        $this->artisan('webapp:manifest-deploy')->assertSuccessful();
        $json = json_decode(file_get_contents(public_path('manifest.json')), true, flags: JSON_THROW_ON_ERROR);
        self::assertSame('https://webapp.test/shop/', $json['start_url']);
        config(['laravelwebapp.manifest.icons' => [
            ['src' => 'brand/logo.svg'], ['src' => '/shared/site.png'], ['src' => 'https://cdn.test/icon.png'],
        ]]);
        self::assertSame(
            ['/shop/brand/logo.svg', '/shared/site.png', 'https://cdn.test/icon.png'],
            array_column((new ManifestService())->generate()['icons'], 'src')
        );
    }
}
