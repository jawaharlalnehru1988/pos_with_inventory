<?php
declare(strict_types=1);

// Dynamic pages must never be served from the browser cache after an update.
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');

require dirname(__DIR__) . '/vendor/autoload.php';

date_default_timezone_set((string) config('app', 'timezone'));

$secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'domain' => '',
    'secure' => $secure,
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_name((string) config('app', 'session_name'));
session_start();

// Keep the tracked login session alive for this request. A failed lookup must
// never stop the app from loading, for example during an upgrade.
if (\App\Core\Database::isInstalled() && \App\Core\Auth::check()) {
    try {
        \App\Services\LoginSessionService::touch(\App\Core\Database::connect());
    } catch (\Throwable $e) {
        error_log('Login session touch failed: ' . $e->getMessage());
    }
}

$request = new App\Core\Request();

// React SPA (/app) is the default front-facing UI.
// Legacy PHP HTML views remain hidden in the codebase for reference (?legacy=1).
if (
    $request->method() === 'GET'
    && empty($_GET['legacy'])
) {
    $routePath = $request->route();
    $isBackendEndpoint = str_starts_with($routePath, '/api/')
        || str_starts_with($routePath, '/app')
        || $routePath === '/reports/export'
        || str_starts_with($routePath, '/reports/export/')
        || str_starts_with($routePath, '/gst-returns/export/')
        || str_starts_with($routePath, '/gst-returns/download/')
        || str_starts_with($routePath, '/purchases/import')
        || str_starts_with($routePath, '/whatsapp/webhook')
        || str_starts_with($routePath, '/install')
        || str_ends_with($routePath, '/print')
        || str_ends_with($routePath, '/download')
        || str_ends_with($routePath, '/attachment')
        || str_ends_with($routePath, '/pdf');

    if (!$isBackendEndpoint) {
        $target = $routePath === '/' ? '/app/' : '/app' . $routePath;
        $qs = $_SERVER['QUERY_STRING'] ?? '';
        // Strip internal rewrite param `r` if present
        if ($qs !== '') {
            parse_str($qs, $queryParams);
            unset($queryParams['r']);
            $cleanQs = http_build_query($queryParams);
            if ($cleanQs !== '') {
                $target .= '?' . $cleanQs;
            }
        }
        header('Location: ' . $target, true, 302);
        exit;
    }
}

$routes = require dirname(__DIR__) . '/routes/web.php';
$apiRoutes = require dirname(__DIR__) . '/routes/api.php';
foreach (['GET', 'POST'] as $httpMethod) {
    if (!empty($apiRoutes[$httpMethod]) && is_array($apiRoutes[$httpMethod])) {
        $routes[$httpMethod] = array_merge($routes[$httpMethod] ?? [], $apiRoutes[$httpMethod]);
    }
}

try {
    (new App\Core\Router($routes))->dispatch($request);
} catch (Throwable $e) {
    http_response_code(500);
    error_log('Application error: ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
    $debug = (bool) config('app', 'debug');
    if (str_starts_with($request->route(), '/api/')) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'ok' => false,
            'message' => $debug ? $e->getMessage() : 'Internal server error.',
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        exit;
    }
    echo '<!doctype html><meta charset="utf-8"><title>Application error</title>';
    echo '<div style="font-family:sans-serif;padding:40px;max-width:900px">';
    echo '<h1>Something went wrong</h1>';
    echo $debug ? '<pre>' . e($e->getMessage() . "\n" . $e->getTraceAsString()) . '</pre>'
                : '<p>Please try again or contact the shop administrator.</p>';
    echo '<p><a href="' . e(url('dashboard')) . '">Back to dashboard</a></p></div>';
}
