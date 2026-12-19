<?php

namespace LaravelWebApp\Services;

use InvalidArgumentException;

/** Resuelve las URL desde la instalación de Laravel, con ámbito solo para la navegación. */
final class ManifestUrls
{
    private string $origin;
    private string $base;
    private array $defaults;

    public function __construct(string $root)
    {
        $parts = $this->parse($root, 'start_url');
        if (!isset($parts['scheme'], $parts['host'])) {
            throw new InvalidArgumentException('Se requiere una URL HTTP de aplicación para start_url.');
        }

        $this->origin = $this->origin($parts);
        $this->base = rtrim($parts['path'] ?? '', '/');
        $defaults = (require __DIR__.'/../Config/config.php')['manifest'];
        $this->defaults = array_merge(array_column($defaults['icons'], 'path'), $defaults['splash']);
    }

    /** Conserva rutas explícitas del consumidor referidas a la raíz del servidor y a otros orígenes. */
    public function resource(string $url, string $field): string
    {
        $parts = $this->parse(str_starts_with($url, '//') ? 'https:'.$url : $url, $field);
        if (isset($parts['host'])) {
            return $url;
        }
        if (str_starts_with($url, '/') && !in_array($parts['path'], $this->defaults, true)) {
            return $url;
        }

        return $this->base.'/'.ltrim($url, '/');
    }

    public function navigation(string $url, string $field, ?string $scope = null): string
    {
        $parts = $this->parse($url, $field);
        $absolute = isset($parts['host']);
        if ($absolute && $this->originKey($parts) !== $this->originKey(parse_url($this->origin))) {
            throw new InvalidArgumentException("laravelwebapp.manifest.$field debe usar el origen de la aplicación.");
        }

        $path = $parts['path'] ?? '/';
        if (!$absolute && !str_starts_with($path, $this->base.'/') && $path !== $this->base) {
            $path = $this->base.'/'.ltrim($path, '/');
        }
        $path = $this->normalizePath($path);
        if ($scope !== null) {
            $prefix = parse_url($scope, PHP_URL_PATH) ?: '/';
            if ($path !== $prefix && !str_starts_with($path, rtrim($prefix, '/').'/')) {
                throw new InvalidArgumentException("laravelwebapp.manifest.$field queda fuera de scope.");
            }
        }

        $origin = $absolute ? $this->origin($parts) : ($field === 'start_url' ? $this->origin : '');

        return $origin.$path.substr($url, strcspn($url, '?#'));
    }

    private function origin(array $parts): string
    {
        return $parts['scheme'].'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '');
    }

    private function originKey(array $parts): array
    {
        $scheme = strtolower($parts['scheme']);

        return [$scheme, strtolower($parts['host']), $parts['port'] ?? ($scheme === 'https' ? 443 : 80)];
    }

    private function parse(string $url, string $field): array
    {
        $parts = parse_url($url);
        if (!$parts || preg_match('/[\x00-\x20\x7f\\\\]|%(?![a-f0-9]{2})/i', $url)
            || str_starts_with($url, '//') || isset($parts['user'])
            || isset($parts['host']) !== isset($parts['scheme'])) {
            throw new InvalidArgumentException("URL no válida en laravelwebapp.manifest.$field.");
        }
        if (isset($parts['host']) && (!filter_var($this->origin($parts), FILTER_VALIDATE_URL)
            || !preg_match('~\Ahttps?://(?:\[[^\]]+\]|[^:/?#]+)(?::[0-9]+)?(?:[/?#]|\z)~i', $url))) {
            throw new InvalidArgumentException("URL HTTP no válida en laravelwebapp.manifest.$field.");
        }

        return $parts;
    }

    /** Los navegadores también interpretan como puntos los segmentos escritos con %2e. */
    private function normalizePath(string $path): string
    {
        $segments = [];
        foreach (explode('/', $path) as $segment) {
            $dot = str_ireplace('%2e', '.', $segment);
            if ($dot === '..') {
                array_pop($segments);
            } elseif ($dot !== '.' && $segment !== '') {
                $segments[] = $segment;
            }
        }

        $directory = str_ends_with($path, '/') || in_array($dot, ['.', '..'], true);

        return '/'.implode('/', $segments).($segments && $directory ? '/' : '');
    }
}
