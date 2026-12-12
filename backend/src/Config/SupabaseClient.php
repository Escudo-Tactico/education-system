<?php

declare(strict_types=1);

namespace App\Config;

use RuntimeException;

/**
 * Cliente HTTP ligero para la API REST (PostgREST) de Supabase usando cURL.
 */
final class SupabaseClient
{
    private string $baseUrl;
    private string $serviceKey;
    /** @var callable|null */
    private $transport;

    public function __construct(?string $baseUrl = null, ?string $serviceKey = null, ?callable $transport = null)
    {
        $this->baseUrl = rtrim((string) ($baseUrl ?? Env::get('SUPABASE_URL', '')), '/');
        $this->serviceKey = trim((string) ($serviceKey ?? Env::get('SUPABASE_SERVICE_ROLE_KEY', '')));
        $this->transport = $transport;
    }

    public static function fromEnv(): ?self
    {
        $url = trim((string) Env::get('SUPABASE_URL', ''));
        $key = trim((string) Env::get('SUPABASE_SERVICE_ROLE_KEY', ''));

        if ($url === '' || $key === '') {
            return null;
        }

        return new self($url, $key);
    }

    public function isConfigured(): bool
    {
        return $this->baseUrl !== '' && $this->serviceKey !== '';
    }

    /**
     * Ejecuta una consulta SELECT sobre PostgREST.
     *
     * @param array<string, mixed> $filters
     * @param array<string, mixed> $options keys: order, limit, single, maybeSingle
     * @return array{data: mixed, error: ?string, status: int}
     */
    public function select(string $table, string $columns = '*', array $filters = [], array $options = []): array
    {
        $queryParts = ['select=' . $this->encodeSelect($columns)];

        foreach ($filters as $column => $condition) {
            if ($column === 'or') {
                $queryParts[] = 'or=' . rawurlencode((string) $condition);
                continue;
            }
            if (is_array($condition) && isset($condition['in'])) {
                $values = array_map(fn ($v) => is_numeric($v) ? (string) $v : '"' . str_replace('"', '\"', (string) $v) . '"', $condition['in']);
                $queryParts[] = rawurlencode((string) $column) . '=in.(' . implode(',', $values) . ')';
                continue;
            }
            $queryParts[] = rawurlencode((string) $column) . '=' . $this->encodeFilterValue((string) $condition);
        }

        if (!empty($options['order'])) {
            $queryParts[] = 'order=' . rawurlencode((string) $options['order']);
        }
        if (isset($options['limit'])) {
            $queryParts[] = 'limit=' . (int) $options['limit'];
        }

        $headers = [];
        if (!empty($options['single'])) {
            $headers[] = 'Accept: application/vnd.pgrst.object+json';
        }

        $url = $this->tableUrl($table) . '?' . implode('&', $queryParts);
        $response = $this->request('GET', $url, null, $headers);

        if ($response['error'] !== null) {
            return $response;
        }

        $data = $response['data'];
        if (!empty($options['maybeSingle'])) {
            if (is_array($data)) {
                $response['data'] = $data[0] ?? null;
            }
        }

        return $response;
    }

    /**
     * Inserta uno o varios registros en una tabla.
     *
     * @param array<int, array<string, mixed>>|array<string, mixed> $rows
     * @return array{data: mixed, error: ?string, status: int}
     */
    public function insert(string $table, array $rows, bool $single = false): array
    {
        $isList = $rows === [] || array_keys($rows) === range(0, count($rows) - 1);
        $payload = $isList ? $rows : [$rows];
        $headers = ['Prefer: return=representation'];
        if ($single) {
            $headers[] = 'Accept: application/vnd.pgrst.object+json';
        }

        return $this->request('POST', $this->tableUrl($table), $payload, $headers);
    }

    /**
     * Actualiza registros que coincidan con los filtros.
     *
     * @param array<string, mixed> $values
     * @param array<string, mixed> $filters
     * @return array{data: mixed, error: ?string, status: int}
     */
    public function update(string $table, array $values, array $filters, bool $single = false): array
    {
        $queryParts = [];
        foreach ($filters as $column => $condition) {
            $queryParts[] = rawurlencode((string) $column) . '=' . $this->encodeFilterValue((string) $condition);
        }

        $url = $this->tableUrl($table) . ($queryParts ? '?' . implode('&', $queryParts) : '');
        $headers = ['Prefer: return=representation'];
        if ($single) {
            $headers[] = 'Accept: application/vnd.pgrst.object+json';
        }

        return $this->request('PATCH', $url, $values, $headers);
    }

    private function tableUrl(string $table): string
    {
        return $this->baseUrl . '/rest/v1/' . rawurlencode($table);
    }

    private function encodeSelect(string $columns): string
    {
        // Preservar paréntesis y comas de relaciones PostgREST mientras se limpian espacios
        $compact = preg_replace('/\s+/', '', $columns) ?? $columns;
        return str_replace([' ', '"'], ['%20', '%22'], $compact);
    }

    private function encodeFilterValue(string $condition): string
    {
        $dotPos = strpos($condition, '.');
        if ($dotPos === false) {
            return 'eq.' . rawurlencode($condition);
        }
        $operator = substr($condition, 0, $dotPos);
        $value = substr($condition, $dotPos + 1);
        return $operator . '.' . rawurlencode($value);
    }

    /**
     * @return array{data: mixed, error: ?string, status: int}
     */
    private function request(string $method, string $url, ?array $body = null, array $extraHeaders = []): array
    {
        $headers = array_merge([
            'apikey: ' . $this->serviceKey,
            'Authorization: Bearer ' . $this->serviceKey,
            'Content-Type: application/json',
        ], $extraHeaders);

        $jsonBody = $body !== null ? json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null;

        if ($this->transport !== null) {
            return ($this->transport)($method, $url, $jsonBody, $headers);
        }

        if (!function_exists('curl_init')) {
            throw new RuntimeException('La extensión PHP cURL es requerida para conectar con Supabase.');
        }

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_TIMEOUT => 15,
        ]);

        if ($jsonBody !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $jsonBody);
        }

        $raw = curl_exec($ch);
        $curlError = curl_error($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($raw === false) {
            return ['data' => null, 'error' => $curlError ?: 'Error de conexión con Supabase', 'status' => 502];
        }

        $decoded = json_decode($raw, true);
        if ($status >= 400) {
            $msg = is_array($decoded)
                ? ($decoded['message'] ?? $decoded['error'] ?? $decoded['hint'] ?? "HTTP {$status}")
                : "HTTP {$status}";
            return ['data' => null, 'error' => (string) $msg, 'status' => $status];
        }

        return ['data' => $decoded, 'error' => null, 'status' => $status];
    }
}
