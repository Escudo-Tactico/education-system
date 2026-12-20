<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/src/bootstrap.php';

use App\Config\Env;

const RESULTADO_OK  = 'PRUEBA SUPERADA';
const RESULTADO_KO  = 'PRUEBA NO SUPERADA';
const PREVIEW_LIMIT = 1000;

/**
 * Finaliza la prueba mostrando un error.
 */
function salirConError(string $mensaje, ?string $detalle = null, int $codigo = 1): void
{
    echo "[ERROR] {$mensaje}" . PHP_EOL;

    if ($detalle !== null && $detalle !== '') {
        echo "Detalle: {$detalle}" . PHP_EOL;
    }

    echo PHP_EOL . 'RESULTADO: ' . RESULTADO_KO . PHP_EOL;
    exit($codigo);
}

/**
 * Imprime una linea con salto final.
 */
function linea(string $texto = ''): void
{
    echo $texto . PHP_EOL;
}

/**
 * Recorta la respuesta para no volcar cuerpos gigantes.
 */
function preview(string $cuerpo, int $limite = PREVIEW_LIMIT): string
{
    $cuerpo = trim($cuerpo);

    if ($cuerpo === '') {
        return '(sin cuerpo)';
    }

    if (strlen($cuerpo) > $limite) {
        return substr($cuerpo, 0, $limite) . '... (truncado)';
    }

    return $cuerpo;
}

// Encabezado.
linea('============================================');
linea(' SIGES - PRUEBA DE CONEXION CON SUPABASE');
linea('============================================');
linea();

/**
 * 1. Verificar configuracion.
 */
linea('[1] Verificando configuracion...');

$url       = trim((string) Env::get('SUPABASE_URL', ''));
$publicKey = trim((string) Env::get('SUPABASE_PUBLISHABLE_KEY', Env::get('SUPABASE_ANON_KEY', Env::get('SUPABASE_KEY', ''))));

if ($url === '') {
    salirConError('Falta SUPABASE_URL en backend/.env');
}

if ($publicKey === '') {
    salirConError('Falta SUPABASE_PUBLISHABLE_KEY (o SUPABASE_ANON_KEY / SUPABASE_KEY) en backend/.env');
}

if (!filter_var($url, FILTER_VALIDATE_URL)) {
    salirConError('SUPABASE_URL no contiene una URL valida.');
}

$scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
if ($scheme !== 'https') {
    salirConError('La conexion debe utilizar HTTPS.');
}

$url = rtrim($url, '/');

linea('[OK] URL de Supabase configurada.');
linea('[OK] Clave publica configurada.');
linea('[OK] No se requiere una clave administrativa.');
linea();

/**
 * 2. Verificar extension cURL.
 */
linea('[2] Verificando extension cURL...');

if (!extension_loaded('curl') || !function_exists('curl_init')) {
    salirConError('La extension cURL de PHP no esta habilitada.');
}

linea('[OK] Extension cURL disponible.');
linea();

/**
 * 3. Preparar consulta de solo lectura.
 *
 * Se consulta un registro de roles sin modificar datos.
 * La respuesta depende de los permisos y de las politicas RLS.
 */
linea('[3] Consultando Supabase...');

$endpoint = $url . '/rest/v1/roles?select=id_rol&limit=1';

$curl = curl_init($endpoint);
if ($curl === false) {
    salirConError('No se pudo inicializar cURL.');
}

$configurado = curl_setopt_array($curl, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HTTPGET        => true,
    CURLOPT_HTTPHEADER     => [
        'apikey: ' . $publicKey,
        'Accept: application/json',
    ],
    CURLOPT_CONNECTTIMEOUT => 15,
    CURLOPT_TIMEOUT        => 30,
    CURLOPT_SSL_VERIFYPEER => true,
    CURLOPT_SSL_VERIFYHOST => 2,
    CURLOPT_FOLLOWLOCATION => false,
]);

if (!$configurado) {
    curl_close($curl);
    salirConError('No se pudo configurar la solicitud HTTPS.');
}

/**
 * 4. Ejecutar solicitud.
 */
$response        = curl_exec($curl);
$httpCode        = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
$curlError       = curl_error($curl);
$curlErrorNumber = curl_errno($curl);

curl_close($curl);

/**
 * 5. Evaluar resultado.
 */
if ($response === false) {
    if ($curlErrorNumber === CURLE_OPERATION_TIMEDOUT) {
        salirConError('La conexion con Supabase supero el tiempo limite.');
    }

    salirConError(
        'Fallo la conexion HTTPS.',
        $curlError !== '' ? $curlError : 'Error de comunicacion.'
    );
}

linea("Codigo HTTP: {$httpCode}");

$cuerpo = preview((string) $response);

switch ($httpCode) {
    case 200:
        linea('[OK] Conexion con Supabase establecida.');
        linea('[OK] Consulta de roles ejecutada correctamente.');
        linea('[OK] No se modificaron datos.');
        linea('[OK] Se utilizo la clave publica.');
        linea();
        linea('RESULTADO: ' . RESULTADO_OK);
        exit(0);

    case 401:
        salirConError('Supabase rechazo la autenticacion. Verifica SUPABASE_KEY.', $cuerpo);

    case 403:
        salirConError('La solicitud fue rechazada por permisos o politicas RLS.', $cuerpo);

    case 404:
        salirConError('No se encontro el endpoint o la tabla roles.', $cuerpo);

    default:
        salirConError(
            'Supabase respondio con un codigo HTTP inesperado: ' . $httpCode,
            $cuerpo
        );
}