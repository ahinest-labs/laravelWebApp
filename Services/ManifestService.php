<?php

namespace LaravelWebApp\Services;

use Closure;
use InvalidArgumentException;
use JsonSerializable;
use Symfony\Component\Mime\MimeTypes;
use Throwable;

/** Genera el manifiesto común a Blade, HTTP y Artisan con la configuración e idioma actuales. */
class ManifestService
{
    private const PUBLIC_FIELDS = [
        'name', 'short_name', 'description', 'lang', 'start_url', 'scope',
        'display', 'orientation', 'status_bar', 'theme_color', 'background_color',
        'icons', 'shortcuts', 'splash',
    ];

    private const OPTIONS = [
        'display' => ['fullscreen', 'standalone', 'minimal-ui', 'browser'],
        'orientation' => [
            'any', 'natural', 'landscape', 'landscape-primary', 'landscape-secondary',
            'portrait', 'portrait-primary', 'portrait-secondary',
        ],
        'status_bar' => ['default', 'black', 'black-translucent'],
    ];

    /**
     * @return array<string, mixed>
     * @throws InvalidArgumentException Si la configuración o una traducción no es válida.
     */
    public function generate()
    {
        $settings = config('laravelwebapp.manifest');
        if (!is_array($settings)) {
            throw new InvalidArgumentException('laravelwebapp.manifest debe ser un array.');
        }
        $settings += ['custom' => [], 'icons' => [], 'shortcuts' => [], 'splash' => []];
        $custom = $this->collection($settings['custom'], 'custom');
        foreach (array_keys($custom) as $key) {
            if (!is_string($key) || trim($key) === '') {
                $this->invalid('custom');
            }
        }

        $public = array_intersect_key($settings, array_flip(self::PUBLIC_FIELDS));
        unset($custom['middleware'], $custom['custom']);
        $manifest = $this->presentation(array_replace($public, $custom));

        $urls = new ManifestUrls(url('/'));
        $scope = null;
        if (array_key_exists('scope', $manifest)) {
            $scope = $urls->navigation($this->text($manifest['scope'], 'scope'), 'scope');
            $manifest['scope'] = $scope;
        }
        $manifest['start_url'] = $urls->navigation(
            $this->text($manifest['start_url'] ?? null, 'start_url'),
            'start_url',
            $scope
        );
        $manifest['icons'] = $this->icons($manifest['icons'], 'icons', $urls);
        $manifest['shortcuts'] = $this->shortcuts($manifest['shortcuts'], $urls, $scope);
        foreach ($this->collection($manifest['splash'], 'splash') as $size => $path) {
            $field = "splash.$size";
            $manifest['splash'][$size] = $urls->resource($this->text($path, $field), $field);
        }

        $this->validateJson($manifest);

        return $manifest;
    }

    private function presentation(array $manifest): array
    {
        foreach (['name', 'short_name', 'description'] as $field) {
            $manifest[$field] = $this->translate($manifest[$field] ?? null, $field);
        }
        foreach (self::OPTIONS as $field => $allowed) {
            if (!in_array($manifest[$field] ?? null, $allowed, true)) {
                $this->invalid($field);
            }
        }
        foreach (['theme_color', 'background_color'] as $field) {
            $color = $this->text($manifest[$field] ?? null, $field);
            if (!preg_match('/\A(?:#(?:[a-f0-9]{3,4}|[a-f0-9]{6}|[a-f0-9]{8})|[a-z]+|'
                .'(?:rgba?|hsla?|hwb|lab|lch|oklab|oklch|color)\([a-z0-9.,%+\s\/-]+\))\z/i', $color)) {
                $this->invalid($field);
            }
        }
        if (!preg_match('/\A[a-z]{2,8}(?:[-_][a-z0-9]{1,8})*\z/i', $this->text($manifest['lang'] ?? null, 'lang'))) {
            $this->invalid('lang');
        }

        return $manifest;
    }

    private function validateJson(array $manifest): void
    {
        try {
            // El codificador detecta referencias circulares antes del recorrido de propiedades.
            json_encode($manifest, JSON_THROW_ON_ERROR);
            $invalid = $this->closurePath($manifest, '');
        } catch (Throwable $error) {
            throw new InvalidArgumentException('laravelwebapp.manifest contiene datos incompatibles con JSON.', 0, $error);
        }

        if ($invalid !== null) {
            $this->invalid($invalid);
        }
    }

    /** PHP codifica las funciones anónimas como objetos vacíos sin comunicar un error. */
    private function closurePath(mixed $value, string $path, int $depth = 0): ?string
    {
        if ($value instanceof Closure) {
            return $path;
        }
        // Acota también serializadores que cambian de resultado entre llamadas.
        if ($depth > 512) {
            $this->invalid($path);
        }
        if ($value instanceof JsonSerializable) {
            $serialized = $value->jsonSerialize();
            if ($serialized !== $value) {
                return $this->closurePath($serialized, $path, $depth + 1);
            }
        }
        if (is_object($value)) {
            $value = get_object_vars($value);
        }
        if (is_array($value)) {
            foreach ($value as $key => $child) {
                $childPath = $path === '' ? (string) $key : "$path.$key";
                $invalid = $this->closurePath($child, $childPath, $depth + 1);
                if ($invalid !== null) {
                    return $invalid;
                }
            }
        }

        return null;
    }

    private function shortcuts(mixed $value, ManifestUrls $urls, ?string $scope): array
    {
        $shortcuts = [];
        foreach ($this->collection($value, 'shortcuts') as $key => $item) {
            $field = "shortcuts.$key";
            $shortcut = $this->collection($item, $field);
            $shortcut['name'] = $this->translate($shortcut['name'] ?? null, "$field.name");
            foreach (['short_name', 'description'] as $text) {
                if (array_key_exists($text, $shortcut)) {
                    $shortcut[$text] = $this->translate($shortcut[$text], "$field.$text");
                }
            }
            $shortcut['url'] = $urls->navigation(
                $this->text($shortcut['url'] ?? null, "$field.url"),
                "$field.url",
                $scope
            );
            if (array_key_exists('icons', $shortcut)) {
                $icons = $this->collection($shortcut['icons'], "$field.icons");
                // La configuración histórica usa un descriptor único en lugar de una lista.
                if (array_key_exists('src', $icons) || array_key_exists('path', $icons)) {
                    $icons = [$icons];
                }
                unset($shortcut['icons']);
                if ($icons !== []) {
                    $shortcut['icons'] = $this->icons($icons, "$field.icons", $urls);
                }
            }
            $shortcuts[] = $shortcut;
        }

        return $shortcuts;
    }

    private function icons(mixed $value, string $field, ManifestUrls $urls): array
    {
        $icons = [];
        foreach ($this->collection($value, $field) as $key => $item) {
            $prefix = "$field.$key";
            $icon = $this->collection($item, $prefix);
            $historical = array_key_exists('path', $icon);
            if ($historical && array_key_exists('src', $icon)) {
                $this->invalid("$prefix.src");
            }
            $source = $historical ? 'path' : 'src';
            $src = $urls->resource($this->text($icon[$source] ?? null, "$prefix.$source"), "$prefix.$source");
            unset($icon[$source]);
            if (!array_key_exists('sizes', $icon) && ($historical || is_string($key))) {
                $icon['sizes'] = $key;
            }
            if (array_key_exists('sizes', $icon)) {
                $this->tokens($icon['sizes'], "$prefix.sizes", '/\A(?:any|[1-9]\d*x[1-9]\d*)\z/i');
            }
            if (array_key_exists('purpose', $icon)) {
                $this->tokens($icon['purpose'], "$prefix.purpose", '/\A(?:any|maskable|monochrome)\z/');
            }

            $result = ['src' => $src];
            if (array_key_exists('type', $icon)) {
                if (!preg_match('~\Aimage/[a-z0-9.+-]+\z~i', $this->text($icon['type'], "$prefix.type"))) {
                    $this->invalid("$prefix.type");
                }
            } else {
                $type = $this->imageType($src);
                if ($type !== null) {
                    $result['type'] = $type;
                }
            }
            if ($historical) {
                $result['sizes'] = $icon['sizes'];
            }
            $icons[] = $result + $icon;
        }

        return $icons;
    }

    private function imageType(string $src): ?string
    {
        $extension = strtolower(pathinfo(parse_url($src, PHP_URL_PATH) ?? '', PATHINFO_EXTENSION));
        if ($extension === 'ico') {
            return 'image/x-icon';
        }
        foreach (MimeTypes::getDefault()->getMimeTypes($extension) as $type) {
            if (str_starts_with($type, 'image/')) {
                return $type;
            }
        }

        return null;
    }

    private function tokens(mixed $value, string $field, string $pattern): void
    {
        foreach (preg_split('/\s+/', trim($this->text($value, $field))) as $token) {
            if (!preg_match($pattern, $token)) {
                $this->invalid($field);
            }
        }
    }

    private function translate(mixed $value, string $field): string
    {
        return $this->text(trans($this->text($value, $field)), $field);
    }

    private function text(mixed $value, string $field): string
    {
        if (!is_string($value) || trim($value) === '') {
            $this->invalid($field);
        }

        return $value;
    }

    private function collection(mixed $value, string $field): array
    {
        if (!is_array($value)) {
            $this->invalid($field);
        }

        return $value;
    }

    private function invalid(string $field): never
    {
        throw new InvalidArgumentException("Configuración no válida en laravelwebapp.manifest.$field.");
    }
}
