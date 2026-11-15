<?php
declare(strict_types=1);

namespace Tto\Http;

defined('TTO_PUBLIC') || exit;

/**
 * Minimal method + path router. Patterns use {name} for one path segment.
 * A route may require roles (for example ['owner'] or ['owner', 'staff']); App checks them on the
 * server before the handler runs, so a hidden button is never the only protection.
 */
final class Router
{
    /** @var list<array{method:string, pattern:string, regex:string, handler:callable, roles:list<string>}> */
    private array $routes = [];

    /** @param list<string> $roles */
    public function get(string $pattern, callable $handler, array $roles = []): void
    {
        $this->add('GET', $pattern, $handler, $roles);
    }

    /** @param list<string> $roles */
    public function post(string $pattern, callable $handler, array $roles = []): void
    {
        $this->add('POST', $pattern, $handler, $roles);
    }

    /** @param list<string> $roles */
    public function add(string $method, string $pattern, callable $handler, array $roles = []): void
    {
        $norm = rtrim($pattern, '/') ?: '/';
        $regex = '#^' . preg_replace('#\\\\\{([a-z_]+)\\\\\}#', '(?P<$1>[^/]+)', preg_quote($norm, '#')) . '$#';
        $this->routes[] = ['method' => strtoupper($method), 'pattern' => $norm, 'regex' => $regex, 'handler' => $handler, 'roles' => array_values($roles)];
    }

    /**
     * @return array{status:string, handler?:callable, params?:array<string,string>, roles?:list<string>, allowed?:list<string>}
     *         status is "found", "method_not_allowed" or "not_found".
     */
    public function match(string $method, string $path): array
    {
        $method = strtoupper($method);
        if ($method === 'HEAD') {
            $method = 'GET';
        }
        $path = '/' . trim(rawurldecode($path), '/');
        $allowed = [];
        foreach ($this->routes as $r) {
            if (preg_match($r['regex'], $path, $mm)) {
                if ($r['method'] !== $method) {
                    $allowed[] = $r['method'];
                    continue;
                }
                $params = array_filter($mm, 'is_string', ARRAY_FILTER_USE_KEY);
                return ['status' => 'found', 'handler' => $r['handler'], 'params' => $params, 'roles' => $r['roles']];
            }
        }
        return $allowed ? ['status' => 'method_not_allowed', 'allowed' => array_values(array_unique($allowed))] : ['status' => 'not_found'];
    }

    /** @return list<array{method:string, pattern:string, roles:list<string>}> */
    public function routes(): array
    {
        return array_map(static fn ($r) => ['method' => $r['method'], 'pattern' => $r['pattern'], 'roles' => $r['roles']], $this->routes);
    }

    public static function pathFromUri(string $uri): string
    {
        $path = parse_url($uri, PHP_URL_PATH);
        return is_string($path) && $path !== '' ? $path : '/';
    }
}
