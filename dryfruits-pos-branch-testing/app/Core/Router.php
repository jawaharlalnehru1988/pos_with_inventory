<?php
declare(strict_types=1);

namespace App\Core;

use RuntimeException;

final class Router
{
    /** @param array<string,array<string,string>> $routes */
    public function __construct(private array $routes)
    {
    }

    public function dispatch(Request $request): void
    {
        $method = $request->method();
        $route = $request->route();
        $routes = $this->routes[$method] ?? [];

        $handler = $routes[$route] ?? null;
        $params = [];

        if (!$handler) {
            foreach ($routes as $pattern => $candidate) {
                $regex = $this->compilePattern((string) $pattern);
                if ($regex !== null && preg_match($regex, $route, $matches)) {
                    $handler = $candidate;
                    foreach ($matches as $key => $value) {
                        if (is_string($key)) {
                            $params[$key] = $value;
                        }
                    }
                    break;
                }
            }
        }

        if (!$handler || !str_contains($handler, '@')) {
            http_response_code(404);
            echo '<!doctype html><title>404 Not Found</title><div style="font-family:sans-serif;padding:40px"><h1>404</h1><p>Page not found.</p><a href="' . e(url('dashboard')) . '">Go to dashboard</a></div>';
            return;
        }

        [$class, $action] = explode('@', $handler, 2);
        $fqcn = 'App\\Controllers\\' . $class;
        if (!class_exists($fqcn)) {
            throw new RuntimeException("Controller not found: {$fqcn}");
        }

        $controller = new $fqcn();
        if (!method_exists($controller, $action)) {
            throw new RuntimeException("Action not found: {$fqcn}@{$action}");
        }

        if ($params !== []) {
            $controller->{$action}($request, $params);
            return;
        }

        $controller->{$action}($request);
    }

    private function compilePattern(string $pattern): ?string
    {
        if (!str_contains($pattern, '{')) {
            return null;
        }

        $parts = explode('/', trim($pattern, '/'));
        $regexParts = [];

        foreach ($parts as $part) {
            if (preg_match('/^\{([a-z_]+)\}$/', $part, $match)) {
                $regexParts[] = '(?P<' . $match[1] . '>[0-9]+)';
            } else {
                $regexParts[] = preg_quote($part, '#');
            }
        }

        return '#^/' . implode('/', $regexParts) . '$#';
    }
}
