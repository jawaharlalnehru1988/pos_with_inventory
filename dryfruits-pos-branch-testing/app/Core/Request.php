<?php
declare(strict_types=1);

namespace App\Core;

final class Request
{
    public function method(): string
    {
        return strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
    }

    public function route(): string
    {
        $route = trim((string) ($_GET['r'] ?? ''), '/');
        if ($route !== '') {
            return '/' . preg_replace('#[^A-Za-z0-9/_-]#', '', $route);
        }
        return '/';
    }

    public function input(string $key, mixed $default = null): mixed
    {
        return $_POST[$key] ?? $_GET[$key] ?? $default;
    }

    public function isPost(): bool
    {
        return $this->method() === 'POST';
    }
}
