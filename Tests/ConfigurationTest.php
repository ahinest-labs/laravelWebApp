<?php

namespace LaravelWebApp\Tests;

use LaravelWebApp\Services\ManifestService;
use PHPUnit\Framework\Attributes\DataProvider;

/** Comprueba archivos parciales reales, leídos antes de registrar las rutas. */
final class ConfigurationTest extends TestCase
{
    protected function prepareConsumer(string $base): void
    {
        $settings = $this->providedData()[0];
        file_put_contents($base.'/config/laravelwebapp.php', '<?php return '.var_export($settings, true).';');
    }

    public static function middleware(): array
    {
        return [
            'default' => [[], ['web']],
            'root' => [['middleware' => ['auth']], ['auth']],
            'historical' => [['manifest' => ['middleware' => ['auth']]], ['auth']],
            'both' => [['middleware' => ['web'], 'manifest' => ['middleware' => ['auth']]], ['web']],
            'empty root' => [['middleware' => [], 'manifest' => ['middleware' => ['auth']]], []],
            'empty historical' => [['manifest' => ['middleware' => []]], []],
        ];
    }

    #[DataProvider('middleware')]
    public function test_effective_middleware_on_both_routes(array $settings, array $expected): void
    {
        foreach (['/manifest.json', '/offline'] as $uri) {
            $response = $this->getJson($uri);
            $response->assertStatus($expected === ['auth'] ? 401 : 200);
            self::assertSame($expected, request()->route()->gatherMiddleware());
            self::assertSame($expected === ['web'], request()->hasSession());
        }
    }

    public static function manifests(): array
    {
        return [
            'name only' => [['manifest' => ['name' => 'Local']]],
            'collections' => [['manifest' => [
                'icons' => ['32x32' => ['path' => '/brand.png', 'purpose' => 'any']],
                'splash' => ['640x1136' => '/custom.png'],
                'shortcuts' => [['name' => 'Read', 'url' => '/read', 'description' => 'Read now']],
                'custom' => ['categories' => ['books']],
                'display' => 'fullscreen',
            ]]],
            'empty collections' => [['manifest' => [
                'icons' => [], 'splash' => [], 'shortcuts' => [], 'custom' => [],
            ]]],
        ];
    }

    #[DataProvider('manifests')]
    public function test_only_missing_fields_are_filled(array $settings): void
    {
        $manifest = config('laravelwebapp.manifest');
        foreach ($settings['manifest'] as $key => $value) {
            self::assertSame($value, $manifest[$key]);
        }
        self::assertSame('#69F78C', $manifest['theme_color']);
        self::assertSame('LaravelWebApp', config('laravelwebapp.name'));
        if (isset($settings['manifest']['name'])) {
            $generated = (new ManifestService())->generate();
            self::assertSame('Local', $generated['name']);
            self::assertCount(8, $generated['icons']);
            self::assertCount(11, $generated['splash']);
            self::assertSame('standalone', $generated['display']);
        }
    }
}
