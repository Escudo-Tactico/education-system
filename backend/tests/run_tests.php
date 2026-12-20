<?php

declare(strict_types=1);

/**
 * Ejecutor de pruebas vigente.
 *
 * Las pruebas utilizan transportes simulados cuando corresponde.
 * No ejecutan operaciones reales sobre Supabase.
 */

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "Este archivo solo puede ejecutarse desde CLI.\n");
    exit(1);
}

$tests = [
    __DIR__ . '/auth_tests.php',
    __DIR__ . '/superadmin_tests.php',
    __DIR__ . '/asistencia_tests.php',
    __DIR__ . '/supabase_client_tests.php',
];

foreach ($tests as $test) {
    if (!is_file($test)) {
        fwrite(
            STDERR,
            "\nNo se encontró la suite: " . basename($test) . "\n"
        );

        exit(1);
    }

    fwrite(STDOUT, "\n=== " . basename($test) . " ===\n");

    $command = escapeshellarg(PHP_BINARY)
        . ' '
        . escapeshellarg($test);

    passthru($command, $status);

    if ($status !== 0) {
        fwrite(
            STDERR,
            "\nFalló la suite: " . basename($test) . "\n"
        );

        exit($status);
    }
}

fwrite(
    STDOUT,
    "\nOK: todas las suites vigentes finalizaron correctamente.\n"
);
