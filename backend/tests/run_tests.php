<?php

declare(strict_types=1);

/**
 * Ejecutor de pruebas vigente.
 *
 * La suite activa cubre autenticación JWT, Superadministrador, bitácora,
 * consulta de representante y validación de reportes docentes mediante
 * transportes simulados. No sustituye las pruebas integrales con cuentas reales.
 */

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "Este archivo solo puede ejecutarse desde CLI.\n");
    exit(1);
}

$tests = [
    __DIR__ . '/auth_tests.php',
    __DIR__ . '/superadmin_tests.php',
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
