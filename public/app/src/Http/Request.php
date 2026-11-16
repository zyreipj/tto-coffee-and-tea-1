<?php
declare(strict_types=1);

namespace Tto\Http;

defined('TTO_PUBLIC') || exit;

/** The parts of a request the app uses. Built from PHP's globals, or by hand in tests. */
final class Request
{
    /**
     * @param array<string,mixed> $post
     * @param array<string,string> $query
     */
    public function __construct(
        public string $method = 'GET',
        public string $path = '/',
        public array $post = [],
        public array $query = [],
        public string $ip = '0.0.0.0',
        /** @var array<string,array<string,mixed>> uploaded files, as in $_FILES */
        public array $files = [],
    ) {
        $this->method = strtoupper($this->method);
    }

    public static function fromGlobals(): self
    {
        return new self(
            (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'),
            Router::pathFromUri((string) ($_SERVER['REQUEST_URI'] ?? '/')),
            $_POST,
            array_map('strval', array_filter($_GET, 'is_scalar')),
            (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'),
            $_FILES,
        );
    }

    public function input(string $key, string $default = ''): string
    {
        $v = $this->post[$key] ?? $default;
        return is_string($v) ? trim($v) : $default;
    }
}
