<?php

namespace LaravelWebApp\Tests;

use RuntimeException;
use Symfony\Component\Process\Process;

/** Acota la resolución y verifica los avisos de cada lock en la matriz y el consumidor aislado. */
final class Compatibility
{
    private const FRAMEWORK = [10 => '10.50.5', 11 => '11.57.2'];
    private const FRAMEWORK_IDS = [
        'PKSA-16fm-tg19-kz9f', 'PKSA-273f-gxck-7gpy', 'PKSA-2jm5-zg8t-gmsk', 'PKSA-3hwq-8887-7jyg',
        'PKSA-3x2y-3rbt-8qtd', 'PKSA-4wqj-2k6d-zyg3', 'PKSA-4zx3-v5y3-4kd2', 'PKSA-5dj2-fd25-jhbd',
        'PKSA-6gnv-zb3x-x4nv', 'PKSA-72qz-99bg-gc1h', 'PKSA-7567-ypy7-f3yn', 'PKSA-7fhc-d1t3-wccc',
        'PKSA-8xww-thk8-8pd2', 'PKSA-9k58-88tz-n56v', 'PKSA-c3qv-pyjx-rn63', 'PKSA-ckqv-7yzv-gvdp',
        'PKSA-d5tc-s1qs-h781', 'PKSA-gzfy-jkc7-87gz', 'PKSA-h3t8-9js4-fnmt', 'PKSA-m5cs-t1y6-qpcs',
        'PKSA-mdq4-51ck-6kdq', 'PKSA-nbbk-znnv-3y2b', 'PKSA-nrwf-drgv-dtyn', 'PKSA-qvhs-ry2j-51w5',
        'PKSA-sgm8-1xcp-bj7c', 'PKSA-sr9t-nhyt-2gqs', 'PKSA-t3j2-z489-s8s7', 'PKSA-ttj4-387d-f4dg',
        'PKSA-wc5q-4dzj-9kcd', 'PKSA-xdzw-wz88-g4fr', 'PKSA-xggw-63vc-6cjz', 'PKSA-yxbx-3c9s-cjt9',
        'PKSA-z7tc-rpn4-1cc2', 'PKSA-zqv1-wb2k-m778', 'PKSA-zz6c-99qn-3hnd',
    ];
    private const CARBON_IDS = ['PKSA-4m8w-st5d-6d84', 'PKSA-f7y1-63y2-26n7'];

    /** Solo las versiones revisadas tienen excepciones. Las alertas permanecen en la auditoría. */
    private static function exceptions(int $major): array
    {
        if (!isset(self::FRAMEWORK[$major])) {
            return [];
        }

        $rules = ['laravel/framework' => [self::FRAMEWORK[$major], self::FRAMEWORK_IDS]];
        if ($major === 10) {
            $rules['nesbot/carbon'] = ['2.73.0', self::CARBON_IDS];
        }

        return $rules;
    }

    public static function isolated(array $project, int $major): array
    {
        foreach (self::exceptions($major) as $package => [$version, $ids]) {
            $project['require'][$package] = $version;
            foreach ($ids as $id) {
                $project['config']['policy']['advisories']['ignore-id'][$id] = [
                    'on-audit' => false,
                    'reason' => "Solo pruebas aisladas de $package $version. Retirar al disponer de parche.",
                ];
            }
        }

        return $project;
    }

    /** Rechaza errores de Composer y cualquier hallazgo fuera de la lista por paquete y versión. */
    public static function audit(string $directory, int $major, string $manifest, string $label): void
    {
        $lock = substr($manifest, 0, -5).'.lock';
        $data = json_decode(file_get_contents("$directory/$lock"), true, flags: JSON_THROW_ON_ERROR);
        $versions = array_column($data['packages'], 'version', 'name');
        $allowed = self::exceptions($major);
        foreach ($allowed as $package => [$version]) {
            if (ltrim($versions[$package] ?? '', 'v') !== $version) {
                throw new RuntimeException("Versión sin revisar para $package.");
            }
        }

        $audit = new Process(['composer', 'audit', '--locked', '--format=json', '--no-interaction'], $directory, [
            'COMPOSER' => $manifest,
            // Las copias aisladas carecen de metadatos de Git para inferir la rama raíz.
            'COMPOSER_ROOT_VERSION' => 'dev-main',
        ]);
        $status = $audit->setTimeout(180)->run();
        $output = $audit->getOutput();
        $evidence = dirname(__DIR__).'/.phpunit.cache';
        if (!is_dir($evidence)) {
            mkdir($evidence, 0755, true);
        }
        file_put_contents("$evidence/$label-audit.json", $output);
        file_put_contents("$evidence/$label-packages.json", json_encode($versions, JSON_THROW_ON_ERROR));
        if ($audit->getErrorOutput() !== '') {
            throw new RuntimeException($audit->getErrorOutput());
        }
        $report = json_decode($output, true, flags: JSON_THROW_ON_ERROR);
        if (!is_array($report['advisories'] ?? null)
            || $status !== ($report['advisories'] === [] ? 0 : 1)
            || array_filter(array_diff_key($report, ['advisories' => true]))) {
            throw new RuntimeException("Auditoría inesperada en $label (código $status). ".$output);
        }
        foreach ($report['advisories'] as $package => $items) {
            foreach ($items as $item) {
                $id = $item['advisoryId'];
                $version = $versions[$package] ?? '?';
                fwrite(STDERR, "$label $package $version $id ".$item['title'].PHP_EOL);
                if (!in_array($id, $allowed[$package][1] ?? [], true)) {
                    throw new RuntimeException("Aviso sin revisar en $package $version ($id).");
                }
            }
        }
        fwrite(STDERR, "Auditoría comprobada para $label.".PHP_EOL);
    }
}
