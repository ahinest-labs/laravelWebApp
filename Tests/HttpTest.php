<?php

namespace LaravelWebApp\Tests;

use LaravelWebApp\Providers\LaravelWebAppServiceProvider;
use LaravelWebApp\Services\ManifestService;
use Orchestra\Testbench\Attributes\DefineEnvironment;

/** Verifica las rutas del proveedor y el middleware aplicado al despachar peticiones. */
final class HttpTest extends TestCase
{
    public function test_named_manifest_route_serves_json_with_web_middleware(): void
    {
        self::assertTrue($this->app->providerIsLoaded(LaravelWebAppServiceProvider::class));
        self::assertSame('/manifest.json', route('laravelwebapp.manifest', [], false));
        $this->get('/manifest.json')
            ->assertOk()
            ->assertHeader('Content-Type', 'application/json')
            ->assertExactJson((new ManifestService())->generate());
        self::assertContains('web', request()->route()->gatherMiddleware());
        self::assertTrue(request()->hasSession());
    }

    public function test_offline_page_uses_the_consumer_layout(): void
    {
        $this->get('/offline')->assertOk()
            ->assertSeeInOrder(['<main>', 'Connect to the internet to continue.', '</main>'], false);
        self::assertContains('web', request()->route()->gatherMiddleware());
    }

    public function test_dynamic_and_deployed_manifests_match_with_translations_and_subdirectory(): void
    {
        $this->app['translator']->addLines(['site.title' => 'Catálogo', 'site.about' => 'Tienda'], 'es');
        $this->app->setLocale('es');
        config([
            'laravelwebapp.manifest.name' => 'site.title',
            'laravelwebapp.manifest.custom' => ['description' => 'site.about', 'start_url' => 'browse'],
        ]);
        $response = $this->withServerVariables([
            'SCRIPT_NAME' => '/shop/index.php', 'SCRIPT_FILENAME' => public_path('index.php'),
            'PHP_SELF' => '/shop/index.php',
        ])->get('https://webapp.test/shop/manifest.json');
        $response->assertOk()->assertHeader('Content-Type', 'application/json')
            ->assertJsonPath('name', 'Catálogo')->assertJsonPath('description', 'Tienda')
            ->assertJsonPath('start_url', 'https://webapp.test/shop/browse');
        $this->artisan('webapp:manifest-deploy')->assertSuccessful();
        $static = json_decode(file_get_contents(public_path('manifest.json')), true, flags: JSON_THROW_ON_ERROR);
        self::assertSame($response->json(), $static);
    }

    public function test_configuration_errors_return_generic_json_even_in_debug_mode(): void
    {
        config(['app.debug' => true]);
        foreach ([['start_url' => 'https://internal.invalid/secret'], ['bad' => "\xff"]] as $custom) {
            config(['laravelwebapp.manifest.custom' => $custom]);
            $this->get('/manifest.json')->assertStatus(500)->assertHeader('Content-Type', 'application/json')
                ->assertExactJson(['error' => 'No se pudo generar el manifiesto.']);
        }
    }

    public function test_nested_extension_failure_returns_generic_json(): void
    {
        config([
            'app.debug' => true,
            'laravelwebapp.manifest.custom.extension' => (object) ['callback' => static fn () => true],
        ]);

        $this->get('/manifest.json')->assertStatus(500)->assertHeader('Content-Type', 'application/json')
            ->assertExactJson(['error' => 'No se pudo generar el manifiesto.']);
    }

    protected function requireAuthentication(): void
    {
        config(['laravelwebapp.middleware' => ['auth']]);
    }

    #[DefineEnvironment('requireAuthentication')]
    public function test_root_middleware_protects_both_routes(): void
    {
        foreach (['/manifest.json', '/offline'] as $path) {
            $this->getJson($path)->assertUnauthorized();
            self::assertSame(['auth'], request()->route()->gatherMiddleware());
        }
    }
}
