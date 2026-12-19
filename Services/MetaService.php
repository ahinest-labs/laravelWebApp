<?php

namespace LaravelWebApp\Services;

/** Compila la directiva y selecciona el icono común a los metadatos de la vista del paquete. */
class MetaService
{
    public function render()
    {
        return "<?php \$config = (new \LaravelWebApp\Services\ManifestService)->generate(); echo \$__env->make( 'laravelwebapp::meta' , ['config' => \$config])->render(); ?>";
    }

    /** Prioriza uso general y dimensiones cuadradas. Desempata por URL, sin reordenar el manifiesto. */
    public static function primaryIcon(array $icons): ?array
    {
        $best = null;
        $rank = null;
        foreach ($icons as $icon) {
            $size = 0;
            foreach (preg_split('/\s+/', $icon['sizes'] ?? '') as $token) {
                if (strtolower($token) === 'any') {
                    $size = PHP_INT_MAX;
                } elseif (preg_match('/^(\d+)x\1$/i', $token, $match)) {
                    $size = max($size, (int) $match[1]);
                }
            }
            $general = in_array('any', preg_split('/\s+/', $icon['purpose'] ?? 'any'), true);
            $candidate = [$general, $size, $icon['src'], $icon['sizes'] ?? ''];
            if ($rank === null || $candidate > $rank) {
                $best = $icon;
                $rank = $candidate;
            }
        }

        return $best;
    }
}
