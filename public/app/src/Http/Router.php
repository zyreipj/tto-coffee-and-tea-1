<?php
declare(strict_types=1);

namespace Tto\Http;

defined('TTO_PUBLIC') || exit;

/** Minimal method + path router. Patterns use {name} for one path segment. */
final class Router
{
    /** @var array<int, array{0:string,1:string,2:callable}> */
    private array $routes = [];

    public function get(string $pattern, callable $handler): void
    {
        $this->add('GET', $pattern, $handler);
    }

    public function post(string $pattern, callable $handler): void
    {
        $this->add('POST', $pattern, $handler);
    }

    public function add(string $method, string $pattern, callable $handler): void
    {
        $regex = '#^' . preg_replace('#\\\\\{([a-z_]+)\\\\\}#', '(?P<$1>[^/]+)', preg_quote(rtrim($pattern, '/') ?: '/', '#')) . '$#';
        $this->routes[] = [strtoupper($method), $regex, $handler];
    }

    /**
     * @return array{status:string, handler?:callable, params?:array<string,string>, allowed?:list<string>}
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
        foreach ($this->routes as [$m, $regex, $handler]) {
            if (preg_match($regex, $path, $mm)) {
                if ($m !== $method) {
                    $allowed[] = $m;
                    continue;
                }
                $params = array_filter($mm, 'is_string', ARRAY_FILTER_USE_KEY);
                return ['status' => 'found', 'handler' => $handler, 'params' => $params];
            }
        }
        return $allowed ? ['status' => 'method_not_allowed', 'allowed' => array_values(array_unique($allowed))] : ['status' => 'not_found'];
    }

    public static function pathFromUri(string $uri): string
    {
        $path = parse_url($uri, PHP_URL_PATH);
        return is_string($path) && $path !== '' ? $path : '/';
    }
}
