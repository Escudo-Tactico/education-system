<?php

declare(strict_types=1);

namespace App\Config;

use RuntimeException;

/**
 * Cliente HTTP Supabase.
 *
 * Las consultas ordinarias heredan el JWT del usuario y respetan RLS.
 * Las operaciones privilegiadas requieren una clave administrativa
 * configurada exclusivamente en el servidor.
 */
final class SupabaseClient
{
    private string $baseUrl;
    private string $apiKey;
    private ?string $accessToken = null;
    private string $adminKey;
    private $transport;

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

        $this->apiKey = trim(
            (string) (
                $apiKey
                ?? Env::get(
                    'SUPABASE_PUBLISHABLE_KEY',
                    Env::get('SUPABASE_ANON_KEY', '')
                )
            )
        );

        $secretKey = trim((string) Env::get('SUPABASE_SECRET_KEY', ''));
        $legacyServiceRoleKey = trim(
            (string) Env::get('SUPABASE_SERVICE_ROLE_KEY', '')
        );

        $this->adminKey = trim(
            (string) (
                $adminKey
                ?? ($secretKey !== '' ? $secretKey : $legacyServiceRoleKey)
            )
        );

        $this->transport = $transport;
    }

    public static function fromEnv(): ?self
    {
        $url = trim((string) Env::get('SUPABASE_URL', ''));

        $key = trim(
            (string) Env::get(
                'SUPABASE_PUBLISHABLE_KEY',
                Env::get('SUPABASE_ANON_KEY', '')
            )
        );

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

    /**
     * Comprueba que un identificador tenga formato UUID.
     */
    private function isValidUuid(string $uuid): bool
    {
        return preg_match(
            '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i',
            $uuid
        ) === 1;
    }

    /**
     * Obtiene el Bearer correspondiente a la clave administrativa.
     *
     * Las claves sb_secret_ se envían como apikey y no como Bearer.
     * Las claves antiguas service_role conservan compatibilidad.
     */
    private function adminBearer(): ?string
    {
        return str_starts_with($this->adminKey, 'sb_secret_')
            ? null
            : $this->adminKey;
    }

    /**
     * Crea una identidad mediante Auth Admin API.
     */
    public function authAdminCreateUser(
        string $email,
        string $password,
        bool $emailConfirmed = true
    ): array {
        if (!$this->hasAdminKey()) {
            return [
                'data' => null,
                'error' => 'Falta configurar SUPABASE_SECRET_KEY en el servidor.',
                'status' => 503,
            ];
        }

        $legacyBearer = $this->adminBearer();

        return $this->request(
            'POST',
            $this->baseUrl . '/auth/v1/admin/users',
            [
                'email' => $email,
                'password' => $password,
                'email_confirm' => $emailConfirmed,
            ],
            [],
            $legacyBearer,
            $this->adminKey,
            $legacyBearer === null
        );
    }

    /**
     * Actualiza la contraseña de una identidad mediante Auth Admin API.
     */
    public function authAdminUpdateUserPassword(
        string $userId,
        string $password
    ): array {
        if (!$this->hasAdminKey()) {
            return [
                'data' => null,
                'error' => 'Falta configurar SUPABASE_SECRET_KEY en el servidor.',
                'status' => 503,
            ];
        }

        $userId = trim($userId);

        if (!$this->isValidUuid($userId)) {
            return [
                'data' => null,
                'error' => 'El UUID del usuario no tiene un formato válido.',
                'status' => 400,
            ];
        }

        if ($password === '') {
            return [
                'data' => null,
                'error' => 'Se requiere una contraseña.',
                'status' => 400,
            ];
        }

        $legacyBearer = $this->adminBearer();

        return $this->request(
            'PUT',
            $this->baseUrl . '/auth/v1/admin/users/' . rawurlencode($userId),
            ['password' => $password],
            [],
            $legacyBearer,
            $this->adminKey,
            $legacyBearer === null
        );
    }

    /**
     * Elimina una identidad mediante Auth Admin API.
     */
    public function authAdminDeleteUser(string $userId): array
    {
        if (!$this->hasAdminKey()) {
            return [
                'data' => null,
                'error' => 'Falta configurar SUPABASE_SECRET_KEY en el servidor.',
                'status' => 503,
            ];
        }

        $userId = trim($userId);

        if (!$this->isValidUuid($userId)) {
            return [
                'data' => null,
                'error' => 'El UUID del usuario no tiene un formato válido.',
                'status' => 400,
            ];
        }

        $legacyBearer = $this->adminBearer();

        return $this->request(
            'DELETE',
            $this->baseUrl . '/auth/v1/admin/users/' . rawurlencode($userId),
            null,
            [],
            $legacyBearer,
            $this->adminKey,
            $legacyBearer === null
        );
    }

    /**
     * Inserta exclusivamente el perfil institucional durante el alta administrativa.
     */
    public function insertPrivileged(string $table, array $row): array
    {
        if (!$this->hasAdminKey()) {
            return [
                'data' => null,
                'error' => 'Falta configurar SUPABASE_SECRET_KEY en el servidor.',
                'status' => 503,
            ];
        }

        if ($row === []) {
            return [
                'data' => null,
                'error' => 'Se requieren datos para insertar.',
                'status' => 400,
            ];
        }

        $legacyBearer = $this->adminBearer();

        return $this->request(
            'POST',
            $this->tableUrl($table),
            [$row],
            ['Prefer: return=representation'],
            $legacyBearer,
            $this->adminKey,
            $legacyBearer === null
        );
    }

    /**
     * Consulta privilegiada.
     * Reservar para controladores protegidos por autorización administrativa.
     */
    public function selectPrivileged(
        string $table,
        string $columns = '*',
        array $filters = [],
        array $options = []
    ): array {
        if (!$this->hasAdminKey()) {
            return [
                'data' => null,
                'error' => 'Falta configurar SUPABASE_SECRET_KEY en el servidor.',
                'status' => 503,
            ];
        }

        $queryParts = [
            'select=' . $this->encodeSelect($columns),
        ];

        foreach ($filters as $column => $condition) {
            $queryParts[] = rawurlencode((string) $column)
                . '='
                . $this->encodeFilterValue((string) $condition);
        }

        if (!empty($options['order'])) {
            $queryParts[] = 'order=' . rawurlencode(
                (string) $options['order']
            );
        }

        if (isset($options['limit'])) {
            $queryParts[] = 'limit=' . (int) $options['limit'];
        }

        $legacyBearer = $this->adminBearer();

        $response = $this->request(
            'GET',
            $this->tableUrl($table) . '?' . implode('&', $queryParts),
            null,
            [],
            $legacyBearer,
            $this->adminKey,
            $legacyBearer === null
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

    /**
     * Actualización privilegiada.
     * Exige filtros y valores para evitar modificaciones masivas accidentales.
     */
    public function updatePrivileged(
        string $table,
        array $values,
        array $filters,
        bool $single = false
    ): array {
        if (!$this->hasAdminKey()) {
            return [
                'data' => null,
                'error' => 'Falta configurar SUPABASE_SECRET_KEY en el servidor.',
                'status' => 503,
            ];
        }

        if ($filters === []) {
            return [
                'data' => null,
                'error' => 'Se requiere al menos un filtro para actualizar registros.',
                'status' => 400,
            ];
        }

        if ($values === []) {
            return [
                'data' => null,
                'error' => 'Se requieren valores para actualizar.',
                'status' => 400,
            ];
        }

        $queryParts = [];

        foreach ($filters as $column => $condition) {
            $queryParts[] = rawurlencode((string) $column)
                . '='
                . $this->encodeFilterValue((string) $condition);
        }

        $headers = ['Prefer: return=representation'];

        if ($single) {
            $headers[] = 'Accept: application/vnd.pgrst.object+json';
        }

        $url = $this->tableUrl($table)
            . '?'
            . implode('&', $queryParts);

        $legacyBearer = $this->adminBearer();

        return $this->request(
            'PATCH',
            $url,
            $values,
            $headers,
            $legacyBearer,
            $this->adminKey,
            $legacyBearer === null
        );
    }

    /**
     * Eliminación privilegiada.
     * Reservar para compensaciones y rollback en operaciones administrativas.
     */
    public function deletePrivileged(string $table, array $filters): array
    {
        if (!$this->hasAdminKey()) {
            return [
                'data' => null,
                'error' => 'Falta configurar SUPABASE_SECRET_KEY en el servidor.',
                'status' => 503,
            ];
        }

        if ($filters === []) {
            return [
                'data' => null,
                'error' => 'Se requiere al menos un filtro para eliminar registros.',
                'status' => 400,
            ];
        }

        $queryParts = [];

        foreach ($filters as $column => $condition) {
            $queryParts[] = rawurlencode((string) $column)
                . '='
                . $this->encodeFilterValue((string) $condition);
        }

        $url = $this->tableUrl($table)
            . '?'
            . implode('&', $queryParts);

        $legacyBearer = $this->adminBearer();

        return $this->request(
            'DELETE',
            $url,
            null,
            [],
            $legacyBearer,
            $this->adminKey,
            $legacyBearer === null
        );
    }

    public function authSignInWithPassword(
        string $email,
        string $password
    ): array {
        return $this->request(
            'POST',
            $this->baseUrl . '/auth/v1/token?grant_type=password',
            [
                'email' => $email,
                'password' => $password,
            ],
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
            return [
                'data' => null,
                'error' => 'Alcance de cierre de sesión no válido.',
                'status' => 400,
            ];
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

    /**
     * Consulta ordinaria: utiliza el JWT del usuario y respeta RLS.
     */
    public function select(
        string $table,
        string $columns = '*',
        array $filters = [],
        array $options = []
    ): array {
        $queryParts = [
            'select=' . $this->encodeSelect($columns),
        ];

        foreach ($filters as $column => $condition) {
            if ($column === 'or') {
                $queryParts[] = 'or=' . rawurlencode((string) $condition);
                continue;
            }

            if (is_array($condition) && isset($condition['in'])) {
                $values = array_map(
                    fn ($value) => is_numeric($value)
                        ? (string) $value
                        : '"' . str_replace('"', '\"', (string) $value) . '"',
                    $condition['in']
                );

                $queryParts[] = rawurlencode((string) $column)
                    . '=in.('
                    . implode(',', $values)
                    . ')';

                continue;
            }

            $queryParts[] = rawurlencode((string) $column)
                . '='
                . $this->encodeFilterValue((string) $condition);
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

    /**
     * Actualización ordinaria.
     * Evita ejecutar PATCH sin filtros.
     */
    public function update(
        string $table,
        array $values,
        array $filters,
        bool $single = false
    ): array {
        if ($filters === []) {
            return [
                'data' => null,
                'error' => 'Se requiere al menos un filtro para actualizar registros.',
                'status' => 400,
            ];
        }

        if ($values === []) {
            return [
                'data' => null,
                'error' => 'Se requieren valores para actualizar.',
                'status' => 400,
            ];
        }

        $queryParts = [];

        foreach ($filters as $column => $condition) {
            $queryParts[] = rawurlencode((string) $column)
                . '='
                . $this->encodeFilterValue((string) $condition);
        }

        $headers = ['Prefer: return=representation'];

        if ($single) {
            $headers[] = 'Accept: application/vnd.pgrst.object+json';
        }

        $url = $this->tableUrl($table)
            . '?'
            . implode('&', $queryParts);

        return $this->request(
            'PATCH',
            $url,
            $values,
            $headers
        );
    }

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

    /**
     * Ejecuta una petición HTTP.
     *
     * Si existe un transporte simulado, lo utiliza para pruebas aisladas.
     */
    private function request(
        string $method,
        string $url,
        ?array $body = null,
        array $extraHeaders = [],
        ?string $bearerToken = null,
        ?string $apiKeyOverride = null,
        bool $skipAuthorization = false
    ): array {
        $key = trim((string) ($apiKeyOverride ?? $this->apiKey));

        $token = trim(
            (string) ($bearerToken ?? $this->accessToken ?? '')
        );

        $headers = [
            'apikey: ' . $key,
            'Content-Type: application/json',
        ];

        if (!$skipAuthorization && $token !== '') {
            $headers[] = 'Authorization: Bearer ' . $token;
        }

        $headers = array_merge($headers, $extraHeaders);

        $jsonBody = null;

        if ($body !== null) {
            try {
                $jsonBody = json_encode(
                    $body,
                    JSON_UNESCAPED_UNICODE
                    | JSON_UNESCAPED_SLASHES
                    | JSON_THROW_ON_ERROR
                );
            } catch (\JsonException $e) {
                return [
                    'data' => null,
                    'error' => 'El cuerpo de la solicitud contiene datos que no se pueden codificar como JSON.',
                    'status' => 400,
                ];
            }
        }

        if ($this->transport !== null) {
            return ($this->transport)(
                $method,
                $url,
                $jsonBody,
                $headers
            );
        }

        if (!function_exists('curl_init')) {
            throw new RuntimeException(
                'La extensión PHP cURL es requerida para conectar con Supabase.'
            );
        }

        $ch = curl_init($url);

        if ($ch === false) {
            return [
                'data' => null,
                'error' => 'No se pudo inicializar la conexión segura con Supabase.',
                'status' => 502,
            ];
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

            return [
                'data' => null,
                'error' => $curlError
                    ?: 'No se pudieron configurar las opciones de conexión segura.',
                'status' => 502,
            ];
        }

        if ($jsonBody !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $jsonBody);
        }

        $raw = curl_exec($ch);
        $curlError = curl_error($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);

        curl_close($ch);

        if ($raw === false) {
            return [
                'data' => null,
                'error' => $curlError ?: 'Error de conexión con Supabase.',
                'status' => 502,
            ];
        }

        $decoded = json_decode($raw, true);

        if ($status >= 400) {
            $msg = is_array($decoded)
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
                'error' => (string) $msg,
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
