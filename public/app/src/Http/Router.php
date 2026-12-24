<?php
declare(strict_types=1);

namespace Tto\Http;

defined('TTO_PUBLIC') || exit;

/**
 * Minimal method + path router. Patterns use {name} for one path segment.
 * A route may require a team permission (for example 'menu.manage') and a registered device ('pos'
 * or 'kds'). App checks both on the server before the handler runs, so a hidden button is never the
 * only protection.
 */
final class Router
{
    /** @var list<array{method:string, pattern:string, regex:string, handler:callable, permission:?string, device:?string}> */
    private array $routes = [];

    public function get(string $pattern, callable $handler, ?string $permission = null, ?string $device = null): void
    {
        $this->add('GET', $pattern, $handler, $permission, $device);
    }

    public function post(string $pattern, callable $handler, ?string $permission = null, ?string $device = null): void
    {
        $this->add('POST', $pattern, $handler, $permission, $device);
    }

    public function add(string $method, string $pattern, callable $handler, ?string $permission = null, ?string $device = null, bool $customer = false): void
    {
        $norm = rtrim($pattern, '/') ?: '/';
        $regex = '#^' . preg_replace('#\\\\\{([a-z_]+)\\\\\}#', '(?P<$1>[^/]+)', preg_quote($norm, '#')) . '$#';
        $this->routes[] = ['method' => strtoupper($method), 'pattern' => $norm, 'regex' => $regex, 'handler' => $handler, 'permission' => $permission, 'device' => $device, 'customer' => $customer];
    }

    /** A page for signed-in customers. */
    public function customer(string $method, string $pattern, callable $handler): void
    {
        $this->add($method, $pattern, $handler, null, null, true);
    }

    /**
     * @return array{status:string, handler?:callable, params?:array<string,string>, permission?:?string, device?:?string, allowed?:list<string>}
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
                return ['status' => 'found', 'handler' => $r['handler'], 'params' => $params, 'permission' => $r['permission'], 'device' => $r['device'], 'customer' => $r['customer']];
            }
        }
        return $allowed ? ['status' => 'method_not_allowed', 'allowed' => array_values(array_unique($allowed))] : ['status' => 'not_found'];
    }

    /** @return list<array{method:string, pattern:string, permission:?string, device:?string}> */
    public function routes(): array
    {
        return array_map(static fn ($r) => ['method' => $r['method'], 'pattern' => $r['pattern'], 'permission' => $r['permission'], 'device' => $r['device'], 'customer' => $r['customer']], $this->routes);
    }

    public static function pathFromUri(string $uri): string
    {
        $path = parse_url($uri, PHP_URL_PATH);
        return is_string($path) && $path !== '' ? $path : '/';
    }
}
