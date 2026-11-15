<?php
declare(strict_types=1);

namespace Tto;

use Tto\Http\Response;
use Tto\Http\Router;
use Tto\Http\Security;
use Tto\View\View;

defined('TTO_PUBLIC') || exit;

final class App
{
    public static function router(): Router
    {
        $router = new Router();
        (require TTO_APP . '/routes.php')($router);
        return $router;
    }

    /** Handle one request and return the response (no output); used by run() and by tests. */
    public static function handle(string $method, string $uri): Response
    {
        try {
            $match = self::router()->match($method, Router::pathFromUri($uri));
            if ($match['status'] === 'found') {
                $res = ($match['handler'])($match['params'] ?? []);
                return $res instanceof Response ? $res : Response::html((string) $res);
            }
            if ($match['status'] === 'method_not_allowed') {
                $res = Response::text('Method not allowed', 405);
                $res->headers['Allow'] = implode(', ', $match['allowed'] ?? []);
                return $res;
            }
            return self::notFound();
        } catch (\Throwable $e) {
            error_log('[tto] ' . $e::class . ': ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
            return self::serverError($e);
        }
    }

    public static function run(string $method, string $uri): void
    {
        $res = self::handle($method, $uri);
        http_response_code($res->status);
        foreach (Security::headers() + $res->headers as $name => $value) {
            header($name . ': ' . $value);
        }
        if (strtoupper($method) !== 'HEAD') {
            echo $res->body;
        }
    }

    public static function notFound(): Response
    {
        return Response::html(View::render('pages/404', ['title' => 'Page not found', 'active' => '']), 404);
    }

    private static function serverError(\Throwable $e): Response
    {
        try {
            $detail = Config::isLocal() ? $e::class . ': ' . $e->getMessage() : null;
            return Response::html(View::render('pages/500', ['title' => 'Something went wrong', 'active' => '', 'detail' => $detail]), 500);
        } catch (\Throwable) {
            return Response::text('Something went wrong on our side. Please try again in a moment.', 500);
        }
    }
}
