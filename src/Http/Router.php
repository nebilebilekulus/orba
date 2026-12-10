<?php
declare(strict_types=1);
namespace Orba\Http;

final class Router
{
    /** @var array<string,array<string,callable>> */
    private array $routes = [];

    public function get(string $path, callable $h): void { $this->routes['GET'][$path] = $h; }
    public function post(string $path, callable $h): void { $this->routes['POST'][$path] = $h; }

    public function dispatch(string $method, string $uri): void
    {
        $path = rtrim(parse_url($uri, PHP_URL_PATH) ?: '/', '/') ?: '/';
        $h = $this->routes[$method][$path] ?? null;
        if ($h === null) {
            http_response_code(404);
            echo 'Not found';
            return;
        }
        $h();
    }
}
