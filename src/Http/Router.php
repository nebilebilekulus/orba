<?php
declare(strict_types=1);
namespace Orba\Http;

final class Router
{
    /** @var array<string,array<string,callable>> */
    private array $routes = [];

    public function get(string $path, callable $h): void { $this->routes['GET'][$path] = $h; }
    public function post(string $path, callable $h): void { $this->routes['POST'][$path] = $h; }

    /** Paths may contain {name} segments (letters, digits, dash); handlers receive them as an array. */
    public function dispatch(string $method, string $uri): void
    {
        $path = rtrim(parse_url($uri, PHP_URL_PATH) ?: '/', '/') ?: '/';
        $h = $this->routes[$method][$path] ?? null;
        $params = [];
        if ($h === null) {
            foreach ($this->routes[$method] ?? [] as $pattern => $handler) {
                if (!str_contains($pattern, '{')) { continue; }
                $rx = '#^' . preg_replace('#\{([a-z_]+)\}#', '(?P<$1>[A-Za-z0-9-]+)', $pattern) . '$#';
                if (preg_match($rx, $path, $m)) {
                    $h = $handler;
                    $params = array_filter($m, 'is_string', ARRAY_FILTER_USE_KEY);
                    break;
                }
            }
        }
        if ($h === null) {
            http_response_code(404);
            echo 'Not found';
            return;
        }
        $h($params);
    }
}
