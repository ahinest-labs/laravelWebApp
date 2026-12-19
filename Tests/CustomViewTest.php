<?php

namespace LaravelWebApp\Tests;

/** Verifica la prioridad de las vistas publicadas antes del arranque. */
final class CustomViewTest extends TestCase
{
    protected function prepareConsumer(string $base): void
    {
        $path = $base.'/resources/views/vendor/laravelwebapp';
        mkdir($path, 0755, true);
        file_put_contents($path.'/meta.blade.php', '<title>{{ $config["short_name"] }}</title>');
    }

    public function test_consumer_meta_template_has_priority(): void
    {
        self::assertSame('<head><title>My Web App</title></head>', view('head')->render());
    }
}
