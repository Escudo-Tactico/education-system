<?php

declare(strict_types=1);

/**
 * Ejecutor de pruebas vigente.
 *
 * La suite cubre autenticación JWT, rutas y permisos, Superadministrador,
 * Dirección, Secretaría, Portal público, bitácora, Representante y Docente mediante transportes
 * simulados. No sustituye las pruebas integrales con cuentas reales de Supabase.
 */

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "Este archivo solo puede ejecutarse desde CLI.\n");
    exit(1);
}

$tests = [
    __DIR__ . '/auth_tests.php',
    __DIR__ . '/route_tests.php',
    __DIR__ . '/portal_tests.php',
    __DIR__ . '/superadmin_tests.php',
    __DIR__ . '/director_tests.php',
    __DIR__ . '/secretaria_tests.php',
    __DIR__ . '/bitacora_tests.php',
    __DIR__ . '/representante_tests.php',
    __DIR__ . '/docente_tests.php',
];

foreach ($tests as $test) {
    fwrite(STDOUT, "\n=== " . basename($test) . " ===\n");
    $command = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($test);
    passthru($command, $status);
    if ($status !== 0) {
        fwrite(STDERR, "\nFalló la suite: " . basename($test) . "\n");
        exit($status);
    }
}

fwrite(STDOUT, "\nOK: todas las suites vigentes finalizaron correctamente.\n");
