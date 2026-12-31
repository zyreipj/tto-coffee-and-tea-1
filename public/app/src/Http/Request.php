<?php
declare(strict_types=1);

namespace Tto\Http;

defined('TTO_PUBLIC') || exit;

/** The parts of a request the app uses. Built from PHP's globals, or by hand in tests. */
final class Request
{
    /** The only fields that may hold a list, like extras[]. In any other field a list is left out, as if nothing was typed. */
    private const LISTS = ['shown', 'extras', 'groups', 'open', 'opens', 'closes'];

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
        $this->post = self::clean($this->post);
        $this->query = self::clean($this->query);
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

    /** Only what a form can really send. A browser never sends lists in other fields, broken letters or a zero character; a program could, and got an error page. */
    private static function clean(array $sent): array
    {
        $out = [];
        foreach ($sent as $name => $v) {
            if (is_array($v)) {
                if (in_array($name, self::LISTS, true)) {
                    $out[$name] = array_map([self::class, 'text'], array_filter($v, 'is_scalar'));
                }
            } else {
                $out[$name] = self::text($v);
            }
        }
        return $out;
    }

    private static function text(mixed $v): mixed
    {
        return is_string($v) ? str_replace("\0", '', mb_scrub($v, 'UTF-8')) : $v;
    }

    public function input(string $key, string $default = ''): string
    {
        $v = $this->post[$key] ?? $default;
        return is_string($v) ? trim($v) : $default;
    }
}
