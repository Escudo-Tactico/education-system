<?php

declare(strict_types=1);

/**
 * Ejecutor general de pruebas del backend.
 *
 * Las pruebas utilizan transportes simulados cuando corresponde.
 * No ejecutan operaciones reales sobre Supabase.
 */

if (PHP_SAPI !== 'cli') {
    fwrite(
        STDERR,
        "Este archivo solo puede ejecutarse desde CLI.\n"
    );

    exit(1);
}

$tests = [
    __DIR__ . '/docente_tests.php',
    __DIR__ . '/representante_tests.php',
    __DIR__ . '/auth_tests.php',
    __DIR__ . '/superadmin_tests.php',
    __DIR__ . '/asistencia_tests.php',
    __DIR__ . '/bitacora_tests.php',
    __DIR__ . '/asignacion_tests.php',
    __DIR__ . '/director_tests.php',
    __DIR__ . '/supabase_client_tests.php',
    __DIR__ . '/secretaria_tests.php',
];

$totalSuites = count($tests);
$completedSuites = 0;

foreach ($tests as $test) {
    if (!is_file($test)) {
        fwrite(
            STDERR,
            "\nNo se encontro la suite: "
            . basename($test)
            . "\n"
        );

        exit(1);
    }

    fwrite(
        STDOUT,
        "\n=== " . basename($test) . " ===\n"
    );

    $command = escapeshellarg(PHP_BINARY)
        . ' '
        . escapeshellarg($test);

    passthru($command, $status);

    if ($status !== 0) {
        fwrite(
            STDERR,
            "\nFallo la suite: "
            . basename($test)
            . "\n"
        );

        exit($status);
    }

    $completedSuites++;
}

fwrite(
    STDOUT,
    "\n========================================\n"
);

fwrite(
    STDOUT,
    "Suites ejecutadas: {$completedSuites}/{$totalSuites}\n"
);

fwrite(
    STDOUT,
    "OK: todas las suites finalizaron correctamente.\n"
);

fwrite(
    STDOUT,
    "========================================\n"
);
