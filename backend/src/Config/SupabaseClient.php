<?php

declare(strict_types=1);

namespace App\Config;

use RuntimeException;
use JsonException;

final class SupabaseClient
{
    private string $baseUrl;
    private string $apiKey;
    private ?string $accessToken = null;
    private string $adminKey;
    private $transport;

    private const STORAGE_BUCKETS = [
        'documentos-escolares' => [
            'max_bytes' => 15728640,
            'mime' => ['application/pdf', 'image/jpeg', 'image/png'],
        ],
        'fotos-estudiantes' => [
            'max_bytes' => 5242880,
            'mime' => ['image/jpeg', 'image/png', 'image/webp'],
        ],
        'fotos-personal' => [
            'max_bytes' => 5242880,
            'mime' => ['image/jpeg', 'image/png', 'image/webp'],
        ],
        'galeria-institucional' => [
            'max_bytes' => 10485760,
            'mime' => ['image/jpeg', 'image/png', 'image/webp'],
        ],
    ];

    public function __construct(
        ?string $baseUrl = null,
        ?string $apiKey = null,
        ?callable $transport = null,
        ?string $adminKey = null
    ) {
        $this->baseUrl = rtrim(
            trim((string) ($baseUrl ?? Env::get('SUPABASE_URL', ''))),
            '/'
        );

        $this->apiKey = trim((string) (
            $apiKey
            ?? Env::get(
                'SUPABASE_PUBLISHABLE_KEY',
                Env::get('SUPABASE_ANON_KEY', '')
            )
        ));

        $secretKey = trim((string) Env::get('SUPABASE_SECRET_KEY', ''));
        $legacyServiceRoleKey = trim(
            (string) Env::get('SUPABASE_SERVICE_ROLE_KEY', '')
        );

        $this->adminKey = trim((string) (
            $adminKey
            ?? ($secretKey !== '' ? $secretKey : $legacyServiceRoleKey)
        ));

        $this->transport = $transport;
    }

    public static function fromEnv(): ?self
    {
        $url = trim((string) Env::get('SUPABASE_URL', ''));

        $key = trim((string) Env::get(
            'SUPABASE_PUBLISHABLE_KEY',
            Env::get('SUPABASE_ANON_KEY', '')
        ));

        $secretKey = trim((string) Env::get('SUPABASE_SECRET_KEY', ''));
        $legacyServiceRoleKey = trim(
            (string) Env::get('SUPABASE_SERVICE_ROLE_KEY', '')
        );

        $adminKey = $secretKey !== ''
            ? $secretKey
            : $legacyServiceRoleKey;

        return ($url !== '' && $key !== '')
            ? new self($url, $key, null, $adminKey)
            : null;
    }

    public function isConfigured(): bool
    {
        return $this->baseUrl !== '' && $this->apiKey !== '';
    }

    public function setAccessToken(?string $accessToken): void
    {
        $token = trim((string) $accessToken);
        $this->accessToken = $token !== '' ? $token : null;
    }

    public function clearAccessToken(): void
    {
        $this->accessToken = null;
    }

    public function hasAdminKey(): bool
    {
        return $this->adminKey !== '';
    }

    private function isValidUuid(string $uuid): bool
    {
        return preg_match(
            '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i',
            $uuid
        ) === 1;
    }

    private function adminBearer(): ?string
    {
        return str_starts_with($this->adminKey, 'sb_secret_')
            ? null
            : $this->adminKey;
    }

    private function adminHeaders(): array
    {
        $bearer = $this->adminBearer();

        return [
            'bearer' => $bearer,
            'apiKey' => $this->adminKey,
            'skipAuthorization' => $bearer === null,
        ];
    }

    private function errorResponse(string $message, int $status): array
    {
        return [
            'data' => null,
            'error' => $message,
            'status' => $status,
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | AUTH ADMIN
    |--------------------------------------------------------------------------
    */

    public function authAdminCreateUser(
        string $email,
        string $password,
        bool $emailConfirmed = true
    ): array {
        if (!$this->hasAdminKey()) {
            return $this->errorResponse(
                'Falta configurar SUPABASE_SECRET_KEY en el servidor.',
                503
            );
        }

        $admin = $this->adminHeaders();

        return $this->request(
            'POST',
            $this->baseUrl . '/auth/v1/admin/users',
            [
                'email' => $email,
                'password' => $password,
                'email_confirm' => $emailConfirmed,
            ],
            [],
            $admin['bearer'],
            $admin['apiKey'],
            $admin['skipAuthorization']
        );
    }

    public function authAdminUpdateUserPassword(
        string $userId,
        string $password
    ): array {
        if (!$this->hasAdminKey()) {
            return $this->errorResponse(
                'Falta configurar SUPABASE_SECRET_KEY en el servidor.',
                503
            );
        }

        $userId = trim($userId);

        if (!$this->isValidUuid($userId)) {
            return $this->errorResponse(
                'El UUID del usuario no tiene un formato válido.',
                400
            );
        }

        if ($password === '') {
            return $this->errorResponse('Se requiere una contraseña.', 400);
        }

        $admin = $this->adminHeaders();

        return $this->request(
            'PUT',
            $this->baseUrl . '/auth/v1/admin/users/' . rawurlencode($userId),
            ['password' => $password],
            [],
            $admin['bearer'],
            $admin['apiKey'],
            $admin['skipAuthorization']
        );
    }

    public function authAdminDeleteUser(string $userId): array
    {
        if (!$this->hasAdminKey()) {
            return $this->errorResponse(
                'Falta configurar SUPABASE_SECRET_KEY en el servidor.',
                503
            );
        }

        $userId = trim($userId);

        if (!$this->isValidUuid($userId)) {
            return $this->errorResponse(
                'El UUID del usuario no tiene un formato válido.',
                400
            );
        }

        $admin = $this->adminHeaders();

        return $this->request(
            'DELETE',
            $this->baseUrl . '/auth/v1/admin/users/' . rawurlencode($userId),
            null,
            [],
            $admin['bearer'],
            $admin['apiKey'],
            $admin['skipAuthorization']
        );
    }

    /*
    |--------------------------------------------------------------------------
    | AUTH NORMAL
    |--------------------------------------------------------------------------
    */

    public function authSignInWithPassword(
        string $email,
        string $password
    ): array {
        return $this->request(
            'POST',
            $this->baseUrl . '/auth/v1/token?grant_type=password',
            ['email' => $email, 'password' => $password],
            [],
            null,
            null,
            true
        );
    }

    public function authGetUser(string $accessToken): array
    {
        return $this->request(
            'GET',
            $this->baseUrl . '/auth/v1/user',
            null,
            [],
            $accessToken
        );
    }

    public function authSignOut(
        string $accessToken,
        string $scope = 'local'
    ): array {
        if (!in_array($scope, ['local', 'global', 'others'], true)) {
            return $this->errorResponse(
                'Alcance de cierre de sesión no válido.',
                400
            );
        }

        return $this->request(
            'POST',
            $this->baseUrl . '/auth/v1/logout?scope=' . $scope,
            null,
            [],
            $accessToken
        );
    }

    public function authRecover(
        string $email,
        ?string $redirectTo = null
    ): array {
        $url = $this->baseUrl . '/auth/v1/recover';

        if ($redirectTo !== null && trim($redirectTo) !== '') {
            $url .= '?redirect_to=' . rawurlencode(trim($redirectTo));
        }

        return $this->request(
            'POST',
            $url,
            ['email' => $email],
            [],
            null,
            null,
            true
        );
    }

    public function authUpdateUserPassword(
        string $accessToken,
        string $password
    ): array {
        return $this->request(
            'PUT',
            $this->baseUrl . '/auth/v1/user',
            ['password' => $password],
            [],
            $accessToken
        );
    }

    public function authRefresh(string $refreshToken): array
    {
        return $this->request(
            'POST',
            $this->baseUrl . '/auth/v1/token?grant_type=refresh_token',
            ['refresh_token' => $refreshToken],
            [],
            null,
            null,
            true
        );
    }

    /*
    |--------------------------------------------------------------------------
    | POSTGREST: FUNCIONES RPC
    |--------------------------------------------------------------------------
    */

    public function rpc(string $function, array $params = []): array
    {
        if (!$this->isConfigured()) {
            return $this->errorResponse(
                'El cliente de Supabase no está configurado.',
                503
            );
        }

        if ($this->accessToken === null || $this->accessToken === '') {
            return $this->errorResponse(
                'Se requiere una sesión autenticada para ejecutar esta operación.',
                401
            );
        }

        $function = trim($function);

        if (
            $function === ''
            || preg_match('/^[a-z_][a-z0-9_]*$/', $function) !== 1
        ) {
            return $this->errorResponse(
                'El nombre de la función RPC no es válido.',
                400
            );
        }

        return $this->request(
            'POST',
            $this->baseUrl . '/rest/v1/rpc/' . rawurlencode($function),
            $params
        );
    }

    /*
    |--------------------------------------------------------------------------
    | POSTGREST: CONSULTAS
    |--------------------------------------------------------------------------
    */

    public function select(
        string $table,
        string $columns = '*',
        array $filters = [],
        array $options = []
    ): array {
        $queryParts = ['select=' . $this->encodeSelect($columns)];

        foreach ($filters as $column => $condition) {
            if ($column === 'or') {
                $queryParts[] = 'or=' . rawurlencode((string) $condition);
                continue;
            }

            if (is_array($condition) && isset($condition['in'])) {
                $values = array_map(
                    static fn ($value) => is_numeric($value)
                        ? (string) $value
                        : '"' . str_replace('"', '\"', (string) $value) . '"',
                    $condition['in']
                );

                $queryParts[] = rawurlencode((string) $column)
                    . '=in.(' . implode(',', $values) . ')';
                continue;
            }

            $queryParts[] = rawurlencode((string) $column)
                . '=' . $this->encodeFilterValue((string) $condition);
        }

        if (!empty($options['order'])) {
            $queryParts[] = 'order=' . rawurlencode(
                (string) $options['order']
            );
        }

        if (isset($options['limit'])) {
            $queryParts[] = 'limit=' . (int) $options['limit'];
        }

        $headers = !empty($options['single'])
            ? ['Accept: application/vnd.pgrst.object+json']
            : [];

        $response = $this->request(
            'GET',
            $this->tableUrl($table) . '?' . implode('&', $queryParts),
            null,
            $headers
        );

        if (
            $response['error'] === null
            && !empty($options['maybeSingle'])
            && is_array($response['data'])
        ) {
            $response['data'] = $response['data'][0] ?? null;
        }

        return $response;
    }

    public function selectPrivileged(
        string $table,
        string $columns = '*',
        array $filters = [],
        array $options = []
    ): array {
        if (!$this->hasAdminKey()) {
            return $this->errorResponse(
                'Falta configurar SUPABASE_SECRET_KEY en el servidor.',
                503
            );
        }

        $queryParts = ['select=' . $this->encodeSelect($columns)];

        foreach ($filters as $column => $condition) {
            $queryParts[] = rawurlencode((string) $column)
                . '=' . $this->encodeFilterValue((string) $condition);
        }

        if (!empty($options['order'])) {
            $queryParts[] = 'order=' . rawurlencode(
                (string) $options['order']
            );
        }

        if (isset($options['limit'])) {
            $queryParts[] = 'limit=' . (int) $options['limit'];
        }

        $admin = $this->adminHeaders();

        $response = $this->request(
            'GET',
            $this->tableUrl($table) . '?' . implode('&', $queryParts),
            null,
            [],
            $admin['bearer'],
            $admin['apiKey'],
            $admin['skipAuthorization']
        );

        if (
            $response['error'] === null
            && !empty($options['maybeSingle'])
            && is_array($response['data'])
        ) {
            $response['data'] = $response['data'][0] ?? null;
        }

        return $response;
    }

    /*
    |--------------------------------------------------------------------------
    | POSTGREST: INSERCIONES
    |--------------------------------------------------------------------------
    */

    public function insert(
        string $table,
        array $rows,
        bool $single = false
    ): array {
        $isList = $rows === []
            || array_keys($rows) === range(0, count($rows) - 1);

        $payload = $isList ? $rows : [$rows];

        $headers = ['Prefer: return=representation'];

        if ($single) {
            $headers[] = 'Accept: application/vnd.pgrst.object+json';
        }

        return $this->request(
            'POST',
            $this->tableUrl($table),
            $payload,
            $headers
        );
    }

    public function insertPrivileged(string $table, array $row): array
    {
        if (!$this->hasAdminKey()) {
            return $this->errorResponse(
                'Falta configurar SUPABASE_SECRET_KEY en el servidor.',
                503
            );
        }

        if ($row === []) {
            return $this->errorResponse(
                'Se requieren datos para insertar.',
                400
            );
        }

        $admin = $this->adminHeaders();

        return $this->request(
            'POST',
            $this->tableUrl($table),
            [$row],
            ['Prefer: return=representation'],
            $admin['bearer'],
            $admin['apiKey'],
            $admin['skipAuthorization']
        );
    }

    /*
    |--------------------------------------------------------------------------
    | POSTGREST: ACTUALIZACIONES
    |--------------------------------------------------------------------------
    */

    public function update(
        string $table,
        array $values,
        array $filters,
        bool $single = false
    ): array {
        if ($filters === []) {
            return $this->errorResponse(
                'Se requiere al menos un filtro para actualizar registros.',
                400
            );
        }

        if ($values === []) {
            return $this->errorResponse(
                'Se requieren valores para actualizar.',
                400
            );
        }

        $queryParts = [];

        foreach ($filters as $column => $condition) {
            $queryParts[] = rawurlencode((string) $column)
                . '=' . $this->encodeFilterValue((string) $condition);
        }

        $headers = ['Prefer: return=representation'];

        if ($single) {
            $headers[] = 'Accept: application/vnd.pgrst.object+json';
        }

        return $this->request(
            'PATCH',
            $this->tableUrl($table) . '?' . implode('&', $queryParts),
            $values,
            $headers
        );
    }

    public function updatePrivileged(
        string $table,
        array $values,
        array $filters,
        bool $single = false
    ): array {
        if (!$this->hasAdminKey()) {
            return $this->errorResponse(
                'Falta configurar SUPABASE_SECRET_KEY en el servidor.',
                503
            );
        }

        if ($filters === []) {
            return $this->errorResponse(
                'Se requiere al menos un filtro para actualizar registros.',
                400
            );
        }

        if ($values === []) {
            return $this->errorResponse(
                'Se requieren valores para actualizar.',
                400
            );
        }

        $queryParts = [];

        foreach ($filters as $column => $condition) {
            $queryParts[] = rawurlencode((string) $column)
                . '=' . $this->encodeFilterValue((string) $condition);
        }

        $headers = ['Prefer: return=representation'];

        if ($single) {
            $headers[] = 'Accept: application/vnd.pgrst.object+json';
        }

        $admin = $this->adminHeaders();

        return $this->request(
            'PATCH',
            $this->tableUrl($table) . '?' . implode('&', $queryParts),
            $values,
            $headers,
            $admin['bearer'],
            $admin['apiKey'],
            $admin['skipAuthorization']
        );
    }

    /*
    |--------------------------------------------------------------------------
    | POSTGREST: ELIMINACIONES
    |--------------------------------------------------------------------------
    */

    public function deletePrivileged(string $table, array $filters): array
    {
        if (!$this->hasAdminKey()) {
            return $this->errorResponse(
                'Falta configurar SUPABASE_SECRET_KEY en el servidor.',
                503
            );
        }

        if ($filters === []) {
            return $this->errorResponse(
                'Se requiere al menos un filtro para eliminar registros.',
                400
            );
        }

        $queryParts = [];

        foreach ($filters as $column => $condition) {
            $queryParts[] = rawurlencode((string) $column)
                . '=' . $this->encodeFilterValue((string) $condition);
        }

        $admin = $this->adminHeaders();

        return $this->request(
            'DELETE',
            $this->tableUrl($table) . '?' . implode('&', $queryParts),
            null,
            [],
            $admin['bearer'],
            $admin['apiKey'],
            $admin['skipAuthorization']
        );
    }

    /*
    |--------------------------------------------------------------------------
    | STORAGE: VALIDACIÓN DE ARCHIVOS Y RUTAS
    |--------------------------------------------------------------------------
    */

    private function validarStorageObject(
        string $bucket,
        string $path
    ): ?string {
        if (!isset(self::STORAGE_BUCKETS[$bucket])) {
            return 'El bucket solicitado no está permitido.';
        }

        if (
            $path === ''
            || $path !== trim($path)
            || strlen($path) > 1024
            || str_starts_with($path, '/')
            || str_contains($path, '\\')
            || str_contains($path, "\0")
            || str_contains($path, '?')
            || str_contains($path, '#')
        ) {
            return 'La ruta del archivo no es válida.';
        }

        foreach (explode('/', $path) as $segment) {
            if (
                $segment === ''
                || $segment === '.'
                || $segment === '..'
                || strlen($segment) > 255
                || preg_match('/[\x00-\x1F\x7F]/', $segment)
            ) {
                return 'La ruta contiene segmentos no permitidos.';
            }
        }

        return null;
    }

    private function encodeStoragePath(string $path): string
    {
        return implode(
            '/',
            array_map('rawurlencode', explode('/', $path))
        );
    }

    /*
    |--------------------------------------------------------------------------
    | STORAGE: SUBIR ARCHIVOS
    |--------------------------------------------------------------------------
    */

    public function uploadStorageObject(
        string $bucket,
        string $path,
        string $contents,
        string $contentType,
        bool $upsert = false
    ): array {
        $invalidPath = $this->validarStorageObject($bucket, $path);

        if ($invalidPath !== null) {
            return $this->errorResponse($invalidPath, 400);
        }

        $config = self::STORAGE_BUCKETS[$bucket];

        if ($contents === '') {
            return $this->errorResponse('El archivo está vacío.', 400);
        }

        if (strlen($contents) > $config['max_bytes']) {
            return $this->errorResponse(
                'El archivo supera el tamaño permitido.',
                413
            );
        }

        $contentType = strtolower(trim($contentType));

        if (!in_array($contentType, $config['mime'], true)) {
            return $this->errorResponse(
                'El tipo de archivo no está permitido para este bucket.',
                415
            );
        }

        if ($this->accessToken === null || $this->accessToken === '') {
            return $this->errorResponse(
                'Se requiere una sesión autenticada para cargar archivos.',
                401
            );
        }

        if (!$this->isConfigured()) {
            return $this->errorResponse(
                'El cliente de Supabase no está configurado.',
                503
            );
        }

        $url = $this->baseUrl
            . '/storage/v1/object/'
            . rawurlencode($bucket)
            . '/'
            . $this->encodeStoragePath($path);

        return $this->request(
            'POST',
            $url,
            $contents,
            ['x-upsert: ' . ($upsert ? 'true' : 'false')],
            null,
            null,
            false,
            $contentType
        );
    }

    /*
    |--------------------------------------------------------------------------
    | STORAGE: ENLACES FIRMADOS
    |--------------------------------------------------------------------------
    */

    public function createSignedStorageUrl(
        string $bucket,
        string $path,
        int $expiresIn = 300
    ): array {
        $invalidPath = $this->validarStorageObject($bucket, $path);

        if ($invalidPath !== null) {
            return $this->errorResponse($invalidPath, 400);
        }

        if (!$this->hasAdminKey()) {
            return $this->errorResponse(
                'Falta configurar la clave administrativa de Supabase.',
                503
            );
        }

        if ($expiresIn < 1 || $expiresIn > 3600) {
            return $this->errorResponse(
                'La duración del enlace debe estar entre 1 y 3600 segundos.',
                400
            );
        }

        if (!$this->isConfigured()) {
            return $this->errorResponse(
                'El cliente de Supabase no está configurado.',
                503
            );
        }

        $admin = $this->adminHeaders();

        $url = $this->baseUrl
            . '/storage/v1/object/sign/'
            . rawurlencode($bucket)
            . '/'
            . $this->encodeStoragePath($path);

        $result = $this->request(
            'POST',
            $url,
            ['expiresIn' => $expiresIn],
            [],
            $admin['bearer'],
            $admin['apiKey'],
            $admin['skipAuthorization']
        );

        if ($result['error'] !== null) {
            return $result;
        }

        $signedPath = $result['data']['signedURL'] ?? null;

        if (!is_string($signedPath) || trim($signedPath) === '') {
            return $this->errorResponse(
                'Supabase no devolvió un enlace firmado válido.',
                502
            );
        }

        $signedPath = trim($signedPath);

        if (str_starts_with($signedPath, 'https://')) {
            $baseHost = parse_url($this->baseUrl, PHP_URL_HOST);
            $signedHost = parse_url($signedPath, PHP_URL_HOST);

            if (
                !is_string($baseHost)
                || !is_string($signedHost)
                || strtolower($baseHost) !== strtolower($signedHost)
            ) {
                return $this->errorResponse(
                    'Supabase devolvió un enlace de un dominio inesperado.',
                    502
                );
            }

            $signedUrl = $signedPath;
        } elseif (str_starts_with($signedPath, '/storage/v1/')) {
            $signedUrl = $this->baseUrl . $signedPath;
        } else {
            $signedUrl = $this->baseUrl
                . '/storage/v1/'
                . ltrim($signedPath, '/');
        }

        return [
            'data' => [
                'signedUrl' => $signedUrl,
                'expiresIn' => $expiresIn,
            ],
            'error' => null,
            'status' => $result['status'],
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | STORAGE: ELIMINAR ARCHIVOS
    |--------------------------------------------------------------------------
    */

    /**
     * Por defecto elimina usando el JWT del usuario.
     * $useAdminKey=true permite usar la clave administrativa del servidor.
     */
    public function deleteStorageObject(
        string $bucket,
        string $path,
        bool $useAdminKey = false
    ): array {
        $invalidPath = $this->validarStorageObject($bucket, $path);

        if ($invalidPath !== null) {
            return $this->errorResponse($invalidPath, 400);
        }

        if (!$this->isConfigured()) {
            return $this->errorResponse(
                'El cliente de Supabase no está configurado.',
                503
            );
        }

        $url = $this->baseUrl
            . '/storage/v1/object/'
            . rawurlencode($bucket)
            . '/'
            . $this->encodeStoragePath($path);

        if ($useAdminKey) {
            if (!$this->hasAdminKey()) {
                return $this->errorResponse(
                    'Falta configurar la clave administrativa de Supabase.',
                    503
                );
            }

            $admin = $this->adminHeaders();

            return $this->request(
                'DELETE',
                $url,
                null,
                [],
                $admin['bearer'],
                $admin['apiKey'],
                $admin['skipAuthorization']
            );
        }

        if ($this->accessToken === null || $this->accessToken === '') {
            return $this->errorResponse(
                'Se requiere una sesión autenticada para eliminar archivos.',
                401
            );
        }

        return $this->request('DELETE', $url, null);
    }

    /*
    |--------------------------------------------------------------------------
    | UTILIDADES POSTGREST
    |--------------------------------------------------------------------------
    */

    private function tableUrl(string $table): string
    {
        return $this->baseUrl . '/rest/v1/' . rawurlencode($table);
    }

    private function encodeSelect(string $columns): string
    {
        $compact = preg_replace('/\s+/', '', $columns) ?? $columns;

        return str_replace(
            [' ', '"'],
            ['%20', '%22'],
            $compact
        );
    }

    private function encodeFilterValue(string $condition): string
    {
        $dotPos = strpos($condition, '.');

        if ($dotPos === false) {
            return 'eq.' . rawurlencode($condition);
        }

        return substr($condition, 0, $dotPos)
            . '.'
            . rawurlencode(substr($condition, $dotPos + 1));
    }

    /*
    |--------------------------------------------------------------------------
    | TRANSPORTE HTTP
    |--------------------------------------------------------------------------
    */

    private function request(
        string $method,
        string $url,
        array|string|null $body = null,
        array $extraHeaders = [],
        ?string $bearerToken = null,
        ?string $apiKeyOverride = null,
        bool $skipAuthorization = false,
        ?string $contentType = null
    ): array {
        $key = trim((string) ($apiKeyOverride ?? $this->apiKey));

        $token = trim((string) (
            $bearerToken ?? $this->accessToken ?? ''
        ));

        /*
         * Primero se prepara el cuerpo para determinar si corresponde
         * enviar Content-Type.
         */
        $requestBody = null;

        if (is_string($body)) {
            $requestBody = $body;
        } elseif ($body !== null) {
            try {
                $requestBody = json_encode(
                    $body,
                    JSON_UNESCAPED_UNICODE
                    | JSON_UNESCAPED_SLASHES
                    | JSON_THROW_ON_ERROR
                );
            } catch (JsonException $e) {
                return $this->errorResponse(
                    'El cuerpo de la solicitud contiene datos que no se pueden codificar como JSON.',
                    400
                );
            }
        }

        /*
         * No se envía Content-Type en solicitudes sin cuerpo.
         * Las cargas binarias y solicitudes JSON conservan su tipo.
         */
        $headers = [
            'apikey: ' . $key,
        ];

        if (!$skipAuthorization && $token !== '') {
            $headers[] = 'Authorization: Bearer ' . $token;
        }

        if ($requestBody !== null || $contentType !== null) {
            $headers[] = 'Content-Type: '
                . ($contentType ?? 'application/json');
        }

        $headers = array_merge($headers, $extraHeaders);

        if ($this->transport !== null) {
            try {
                return ($this->transport)(
                    $method,
                    $url,
                    $requestBody,
                    $headers
                );
            } catch (\Throwable $e) {
                error_log(
                    '[SupabaseClient] Error en transporte simulado: '
                    . $e->getMessage()
                );

                return $this->errorResponse(
                    'No se pudo completar la solicitud a Supabase.',
                    502
                );
            }
        }

        if (!function_exists('curl_init')) {
            throw new RuntimeException(
                'La extensión PHP cURL es requerida para conectar con Supabase.'
            );
        }

        $ch = curl_init($url);

        if ($ch === false) {
            return $this->errorResponse(
                'No se pudo inicializar la conexión segura con Supabase.',
                502
            );
        }

        $options = [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_TIMEOUT => 15,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_FOLLOWLOCATION => false,
        ];

        if (!curl_setopt_array($ch, $options)) {
            $curlError = curl_error($ch);
            curl_close($ch);

            return $this->errorResponse(
                $curlError !== ''
                    ? $curlError
                    : 'No se pudieron configurar las opciones de conexión segura.',
                502
            );
        }

        if ($requestBody !== null) {
            if (!curl_setopt($ch, CURLOPT_POSTFIELDS, $requestBody)) {
                $curlError = curl_error($ch);
                curl_close($ch);

                return $this->errorResponse(
                    $curlError !== ''
                        ? $curlError
                        : 'No se pudo preparar el cuerpo de la solicitud.',
                    502
                );
            }
        }

        $raw = curl_exec($ch);
        $curlError = curl_error($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);

        curl_close($ch);

        if ($raw === false) {
            return $this->errorResponse(
                $curlError !== ''
                    ? $curlError
                    : 'Error de conexión con Supabase.',
                502
            );
        }

        $decoded = json_decode($raw, true);

        if ($status >= 400) {
            $message = is_array($decoded)
                ? (
                    $decoded['msg']
                    ?? $decoded['message']
                    ?? $decoded['error_description']
                    ?? $decoded['error']
                    ?? $decoded['hint']
                    ?? "HTTP {$status}"
                )
                : "HTTP {$status}";

            return [
                'data' => $decoded,
                'error' => (string) $message,
                'status' => $status,
            ];
        }

        return [
            'data' => $decoded,
            'error' => null,
            'status' => $status,
        ];
    }
}
