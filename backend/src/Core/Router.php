<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Enrutador HTTP ligero con soporte para parámetros dinámicos (:id),
 * métodos HTTP y middlewares.
 */
final class Router
{
    /** @var array<int, array{method: string, pattern: string, regex: string, paramNames: array<int, string>, middlewares: array<int, callable>, handler: callable}> */
    private array $routes = [];

    public function add(string $method, string $pattern, callable $handler, array $middlewares = []): void
    {
        $normalized = '/' . trim($pattern, '/');

        if ($normalized === '/') {
            $normalized = '/';
        }

        $paramNames = [];

        $regex = preg_replace_callback(
            '/\/:([a-zA-Z_][a-zA-Z0-9_]*)/',
            function (array $matches) use (&$paramNames): string {
                $paramNames[] = $matches[1];

                return '/(?P<' . $matches[1] . '>[^/]+)';
            },
            $normalized
        );

        $this->routes[] = [
            'method' => strtoupper($method),
            'pattern' => $normalized,
            'regex' => '#' . '^' . $regex . '$' . '#',
            'paramNames' => $paramNames,
            'middlewares' => $middlewares,
            'handler' => $handler,
        ];
    }

    public function get(string $pattern, callable $handler, array $middlewares = []): void
    {
        $this->add('GET', $pattern, $handler, $middlewares);
    }

    public function post(string $pattern, callable $handler, array $middlewares = []): void
    {
        $this->add('POST', $pattern, $handler, $middlewares);
    }

    public function put(string $pattern, callable $handler, array $middlewares = []): void
    {
        $this->add('PUT', $pattern, $handler, $middlewares);
    }

    /**
     * Registra una ruta HTTP PATCH.
     */
    public function patch(string $pattern, callable $handler, array $middlewares = []): void
    {
        $this->add('PATCH', $pattern, $handler, $middlewares);
    }

    /**
     * Registra una ruta HTTP DELETE.
     */
    public function delete(string $pattern, callable $handler, array $middlewares = []): void
    {
        $this->add('DELETE', $pattern, $handler, $middlewares);
    }

    public function dispatch(array $req): array
    {
        $method = strtoupper((string) ($req['method'] ?? 'GET'));
        $path = '/' . trim((string) ($req['path'] ?? '/'), '/');

        foreach ($this->routes as $route) {
            if ($route['method'] !== $method) {
                continue;
            }

            if (preg_match($route['regex'], $path, $matches) !== 1) {
                continue;
            }

            $params = [];

            foreach ($route['paramNames'] as $name) {
                $params[$name] = urldecode((string) $matches[$name]);
            }

            $req['params'] = $params;

            // Ejecutar la cadena de middlewares antes del controlador final.
            $pipeline = array_reduce(
                array_reverse($route['middlewares']),
                fn (callable $next, callable $mw): callable =>
                    fn (array $r): array => $mw($r, $next),
                fn (array $r): array => ($route['handler'])($r)
            );

            return $pipeline($req);
        }

        return Http::json(
            ['mensaje' => 'Ruta no encontrada en el servidor.'],
            404
        );
    }
}
