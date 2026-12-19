<?php

use Composer\InstalledVersions;
use LaravelWebApp\Tests\Compatibility;

require_once __DIR__.'/Compatibility.php';

// El manifiesto de prueba se genera junto al original para conservar las rutas de autoload.
[, $task, $line, $php] = $argv;
$major = (int) $line;
$unit = [10 => '10.5', 11 => '11.5', 12 => '11.5', 13 => '12.5'][$major];
$testbench = $major - 2;
$manifest = 'composer.matrix.json';

if (PHP_MAJOR_VERSION.'.'.PHP_MINOR_VERSION !== $php) {
    throw new RuntimeException('Intérprete inesperado '.PHP_VERSION);
}
if ($task === 'prepare') {
    $config = json_decode(file_get_contents('composer.json'), true, flags: JSON_THROW_ON_ERROR);
    $config['require']['laravel/framework'] = "$major.*";
    $config['require-dev']['orchestra/testbench'] = "$testbench.*";
    $config['require-dev']['phpunit/phpunit'] = "$unit.*";
    $config = Compatibility::isolated($config, $major);
    file_put_contents($manifest, json_encode($config, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
    exit;
}
if ($task !== 'check') {
    throw new InvalidArgumentException('Operación desconocida.');
}

require 'vendor/autoload.php';
$expected = ['laravel/framework' => $major, 'orchestra/testbench' => $testbench, 'phpunit/phpunit' => $unit];
echo 'PHP ', PHP_VERSION, PHP_EOL;
foreach ($expected as $package => $prefix) {
    $version = InstalledVersions::getPrettyVersion($package);
    echo "$package $version", PHP_EOL;
    if (!str_starts_with(ltrim($version, 'v'), "$prefix.")) {
        throw new RuntimeException("Se esperaba $package $prefix.*");
    }
}
Compatibility::audit(getcwd(), $major, $manifest, 'matrix');
