<?php

declare(strict_types=1);

use App\Config\Env;

// Compatibilidad con PHP 8.0 del proyecto (array_is_list existe desde 8.1).
if (!function_exists('array_is_list')) {
    function array_is_list(array $array): bool
    {
        $indiceEsperado = 0;

        foreach ($array as $clave => $_) {
            if ($clave !== $indiceEsperado) {
                return false;
            }
            $indiceEsperado++;
        }

        return true;
    }
}

spl_autoload_register(function (string $class): void {
    $prefix = 'App\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }

    $relative = substr($class, strlen($prefix));
    $file = __DIR__ . '/' . str_replace('\\', '/', $relative) . '.php';
    if (is_file($file)) {
        require_once $file;
    }
});

Env::load(dirname(__DIR__) . '/.env');
