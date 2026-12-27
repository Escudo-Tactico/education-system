<?php

declare(strict_types=1);

/**
 * Ejecutor general de pruebas del backend.
 *
 * Ejecuta cada suite en un proceso independiente y presenta un resumen breve.
 * La salida completa de las suites se conserva temporalmente en memoria para
 * extraer los resultados y mostrar detalles únicamente cuando hay fallos.
 *
 * Las pruebas utilizan transportes simulados cuando corresponde.
 * No ejecutan operaciones reales sobre Supabase.
 */

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "Este archivo solo puede ejecutarse desde CLI.\n");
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
    __DIR__ . '/recaudos_descarga_tests.php',
    __DIR__ . '/horario_tests.php',
    __DIR__ . '/pruebas_pendientes_siges.php',
];

function nombreSuite(string $archivo): string
{
    return pathinfo($archivo, PATHINFO_FILENAME);
}

/**
 * Extrae el total de comprobaciones y fallos usando los formatos
 * de resumen que ya utilizan las suites del proyecto.
 *
 * @return array{comprobaciones:?int, fallos:?int}
 */
function extraerResumenSuite(string $salida): array
{
    $comprobaciones = null;
    $fallos = null;

    $patronesComprobaciones = [
        '/Comprobaciones(?: de [^:\r\n]+)?:\s*(\d+)/i',
        '/(\d+)\s+comprobaciones(?: de [^:\r\n]+)?\s+(?:ejecutadas|completadas|superadas)/i',
        '/OK:\s*(\d+)\s+comprobaciones/i',
    ];

    foreach ($patronesComprobaciones as $patron) {
        if (preg_match_all($patron, $salida, $coincidencias) && !empty($coincidencias[1])) {
            $valores = array_map('intval', $coincidencias[1]);
            $comprobaciones = max($valores);
            break;
        }
    }

    if (preg_match_all('/Fallos:\s*(\d+)/i', $salida, $coincidencias) && !empty($coincidencias[1])) {
        $valores = array_map('intval', $coincidencias[1]);
        $fallos = max($valores);
    }

    return [
        'comprobaciones' => $comprobaciones,
        'fallos' => $fallos,
    ];
}

/**
 * Muestra un detalle corto de una suite fallida.
 */
function mostrarDetallesFallo(string $salida): void
{
    $lineas = preg_split('/\R/', $salida) ?: [];
    $detalles = [];
    $vistos = [];

    foreach ($lineas as $linea) {
        $linea = trim($linea);

        if ($linea === '') {
            continue;
        }

        $esRelevante =
            preg_match('/\[FALLO\]/i', $linea) ||
            preg_match('/\b(?:Fatal error|Parse error|Uncaught Error)\b/i', $linea) ||
            preg_match('/\bPHP Warning\b/i', $linea) ||
            preg_match('/^Warning:/i', $linea) ||
            preg_match('/^Fallo la suite:/i', $linea);

        if (!$esRelevante) {
            continue;
        }

        // Evita repetir decenas de advertencias idénticas de cabeceras.
        if (
            stripos($linea, 'headers already sent') !== false ||
            stripos($linea, 'Cannot modify header information') !== false ||
            stripos($linea, 'Cannot set response code') !== false
        ) {
            $clave = 'advertencia_cabeceras';
            $linea = 'Advertencias HTTP: se intentó modificar la respuesta después de enviar la salida.';
        } else {
            $clave = $linea;
        }

        if (isset($vistos[$clave])) {
            continue;
        }

        $vistos[$clave] = true;
        $detalles[] = $linea;

        if (count($detalles) >= 12) {
            $detalles[] = '... Se omitieron más mensajes para mantener el resumen breve.';
            break;
        }
    }

    if ($detalles === []) {
        echo "  Detalle: la suite terminó con código de error; no se identificó un mensaje breve.\n";
        return;
    }

    foreach ($detalles as $detalle) {
        echo "  - {$detalle}\n";
    }
}

echo "\n========================================\n";
echo "      PRUEBAS DEL BACKEND\n";
echo "========================================\n\n";

$totalSuites = count($tests);
$suitesEjecutadas = 0;
$suitesAprobadas = 0;
$suitesFallidas = 0;
$totalComprobaciones = 0;
$totalFallos = 0;
$comprobacionesConocidas = true;

foreach ($tests as $test) {
    $nombre = nombreSuite($test);

    if (!is_file($test)) {
        echo "[FALTA] {$nombre}\n";
        $suitesFallidas++;
        continue;
    }

    $comando = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($test) . ' 2>&1';
    $lineasSalida = [];
    $codigoSalida = 0;

    exec($comando, $lineasSalida, $codigoSalida);

    $salida = implode("\n", $lineasSalida);
    $resumen = extraerResumenSuite($salida);

    $suitesEjecutadas++;

    if ($resumen['comprobaciones'] === null) {
        $comprobacionesConocidas = false;
    } else {
        $totalComprobaciones += $resumen['comprobaciones'];
    }

    if ($resumen['fallos'] !== null) {
        $totalFallos += $resumen['fallos'];
    }

    if ($codigoSalida === 0 && ($resumen['fallos'] === null || $resumen['fallos'] === 0)) {
        $suitesAprobadas++;

        $detalle = $resumen['comprobaciones'] !== null
            ? " ({$resumen['comprobaciones']} comprobaciones)"
            : '';

        echo "[OK]     {$nombre}{$detalle}\n";
        continue;
    }

    $suitesFallidas++;

    $detalle = $resumen['fallos'] !== null
        ? " ({$resumen['fallos']} fallos"
        : ' (fallida';

    if ($resumen['comprobaciones'] !== null) {
        $detalle .= ", {$resumen['comprobaciones']} comprobaciones";
    }

    $detalle .= ')';

    echo "[FALLO]  {$nombre}{$detalle}\n";
    mostrarDetallesFallo($salida);
}

echo "\n========================================\n";
echo "             RESUMEN\n";
echo "========================================\n";
echo "Suites: {$suitesAprobadas}/{$totalSuites} aprobadas";

if ($suitesFallidas > 0) {
    echo " | {$suitesFallidas} con problemas";
}

echo "\n";

if ($comprobacionesConocidas) {
    echo "Comprobaciones: {$totalComprobaciones}\n";
}

echo "Suites ejecutadas: {$suitesEjecutadas}/{$totalSuites}\n";

if ($totalFallos > 0) {
    echo "Fallos reportados: {$totalFallos}\n";
}

if ($suitesFallidas === 0 && $suitesEjecutadas === $totalSuites) {
    echo "\nOK: todas las suites finalizaron correctamente.\n";
    exit(0);
}

echo "\nERROR: hay suites pendientes o con fallos.\n";
exit(1);
