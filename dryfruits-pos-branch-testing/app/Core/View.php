<?php
declare(strict_types=1);

namespace App\Core;

final class View
{
    public static function render(string $template, array $data = [], string $layout = 'main'): void
    {
        $base = dirname(__DIR__, 2) . '/resources/views/';
        $templatePath = $base . ltrim($template, '/') . '.php';
        $layoutPath = $base . 'layouts/' . $layout . '.php';

        if (!is_file($templatePath)) {
            throw new \RuntimeException("View not found: {$templatePath}");
        }

        extract($data, EXTR_SKIP);
        ob_start();
        include $templatePath;
        $content = (string) ob_get_clean();

        include $layoutPath;
    }
}
