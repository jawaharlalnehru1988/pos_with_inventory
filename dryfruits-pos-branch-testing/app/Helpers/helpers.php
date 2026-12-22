<?php
declare(strict_types=1);

if (!function_exists('ensure_session')) {
    function ensure_session(): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }
    }
}

if (!function_exists('e')) {
    function e(mixed $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

if (!function_exists('config')) {
    function config(string $file, ?string $key = null): mixed
    {
        static $cache = [];
        $path = dirname(__DIR__, 2) . '/config/' . $file . '.php';
        if (!isset($cache[$file])) {
            $cache[$file] = is_file($path) ? require $path : [];
        }
        if ($key === null) {
            return $cache[$file];
        }
        return $cache[$file][$key] ?? null;
    }
}

if (!function_exists('base_url')) {
    function base_url(): string
    {
        $script = $_SERVER['SCRIPT_NAME'] ?? '/index.php';
        $dir = str_replace('\\', '/', dirname($script));
        if ($dir === '.' || $dir === '/') {
            return '';
        }
        return rtrim($dir, '/');
    }
}

if (!function_exists('url')) {
    function url(string $path = ''): string
    {
        return base_url() . '/' . ltrim($path, '/');
    }
}

if (!function_exists('asset')) {
    function asset(string $path): string
    {
        $relative = ltrim($path, '/');
        $url = url('assets/' . $relative);
        $file = dirname(__DIR__, 2) . '/public/assets/' . str_replace('/', DIRECTORY_SEPARATOR, $relative);
        if (is_file($file)) {
            $modified = filemtime($file);
            if ($modified !== false) {
                $url .= (str_contains($url, '?') ? '&' : '?') . 'v=' . $modified;
            }
        }
        return $url;
    }
}

if (!function_exists('url_with_query')) {
    function url_with_query(string $path, array $params): string
    {
        $url = url($path);
        return $url . (str_contains($url, '?') ? '&' : '?') . http_build_query($params);
    }
}

if (!function_exists('redirect')) {
    function redirect(string $path): void
    {
        header('Location: ' . url($path));
        exit;
    }
}

if (!function_exists('flash')) {
    function flash(string $message, string $type = 'success'): void
    {
        ensure_session();
        $_SESSION['flash'][] = ['message' => $message, 'type' => $type];
    }

    function take_flashes(): array
    {
        ensure_session();
        $items = $_SESSION['flash'] ?? [];
        unset($_SESSION['flash']);
        return is_array($items) ? $items : [];
    }
}

if (!function_exists('old')) {
    function old(string $key, string $default = ''): string
    {
        ensure_session();
        $value = $_SESSION['old'][$key] ?? $default;
        unset($_SESSION['old'][$key]);
        return (string) $value;
    }

    function keep_old(array $values): void
    {
        ensure_session();
        $_SESSION['old'] = $values;
    }
}

if (!function_exists('csrf_token')) {
    function csrf_token(): string
    {
        ensure_session();
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        return (string) $_SESSION['csrf_token'];
    }

    function csrf_field(): string
    {
        return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
    }

    function csrf_check(): void
    {
        ensure_session();
        $token = (string) ($_POST['csrf_token'] ?? $_POST['_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
        $stored = (string) ($_SESSION['csrf_token'] ?? '');
        if ($stored === '' || !hash_equals($stored, $token)) {
            http_response_code(419);
            $isAjax = strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest'
                || str_contains(strtolower((string) ($_SERVER['HTTP_ACCEPT'] ?? '')), 'application/json');
            if ($isAjax) {
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['ok' => false, 'message' => 'Invalid CSRF token. Refresh and try again.', 'errors' => ['Invalid CSRF token. Refresh and try again.']], JSON_UNESCAPED_SLASHES);
                exit;
            }
            exit('Invalid CSRF token. Please refresh the page and try again.');
        }
    }
}

if (!function_exists('money')) {
    function money(float $amount): string
    {
        return 'Rs ' . number_format($amount, 2);
    }
}

if (!function_exists('whatsapp_number')) {
    /**
     * Normalize a customer or supplier phone number for WhatsApp Cloud API recipients.
     * Indian 10-digit mobile numbers are prefixed with the country code.
     */
    function whatsapp_number(mixed $phone): string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone) ?? '';
        if (str_starts_with($digits, '00')) {
            $digits = substr($digits, 2);
        }
        if (str_starts_with($digits, '0') && strlen($digits) === 11) {
            $digits = substr($digits, 1);
        }
        if (strlen($digits) === 10) {
            $digits = '91' . $digits;
        }
        if (strlen($digits) < 8 || strlen($digits) > 15) {
            return '';
        }
        return $digits;
    }
}

if (!function_exists('whatsapp_cloud_graph_url')) {
    /** Build the Meta Graph API messages endpoint for a WhatsApp business phone number. */
    function whatsapp_cloud_graph_url(string $version, string $phoneNumberId): string
    {
        $version = trim($version) !== '' ? trim($version) : 'v24.0';
        return 'https://graph.facebook.com/' . rawurlencode($version)
            . '/' . rawurlencode($phoneNumberId) . '/messages';
    }
}

if (!function_exists('whatsapp_cloud_mask_token')) {
    /** Mask a token for display without revealing it in the settings screen. */
    function whatsapp_cloud_mask_token(string $token): string
    {
        if ($token === '') {
            return '';
        }
        return str_repeat('•', 8) . substr($token, -6);
    }
}

if (!function_exists('gstin_lookup_mask_secret')) {
    /** Mask a configured GSTIN API secret for display without revealing it. */
    function gstin_lookup_mask_secret(string $value): string
    {
        if ($value === '') {
            return '';
        }
        return str_repeat('•', 8) . substr($value, -6);
    }
}

if (!function_exists('module_map')) {
    function module_map(): array
    {
        static $map = null;
        if ($map === null) {
            $groups = config('modules') ?: [];
            $map = [];
            foreach ($groups as $items) {
                foreach ($items as $item) {
                    $map[$item['slug']] = $item;
                }
            }
        }
        return $map;
    }

    function module_info(string $slug): ?array
    {
        return module_map()[$slug] ?? null;
    }

    function module_section(string $slug): string
    {
        foreach ((config('modules') ?: []) as $section => $items) {
            foreach ($items as $item) {
                if (($item['slug'] ?? '') === $slug) {
                    return (string) $section;
                }
            }
        }
        return 'Dashboard';
    }
}

if (!function_exists('settings_cache')) {
    /** @return array<string,string> */
    function &settings_cache(): array
    {
        static $cache = [];
        return $cache;
    }
}

if (!function_exists('settings_get')) {
    function settings_get(\PDO $pdo, string $key, string $default = ''): string
    {
        $cache = &settings_cache();
        if (!array_key_exists($key, $cache)) {
            $stmt = $pdo->prepare('SELECT setting_value FROM settings WHERE setting_key = ? LIMIT 1');
            $stmt->execute([$key]);
            $value = $stmt->fetchColumn();
            $cache[$key] = $value === false ? $default : (string) $value;
        }
        return $cache[$key];
    }

    function settings_set(\PDO $pdo, string $key, string $value, string $group = 'general'): void
    {
        $stmt = $pdo->prepare(
            'INSERT INTO settings(setting_key, setting_value, group_name)
             VALUES(?,?,?)
             ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), group_name = VALUES(group_name)'
        );
        $stmt->execute([$key, $value, $group]);
        $cache = &settings_cache();
        $cache[$key] = $value;
    }
}

if (!function_exists('schema_has_column')) {
    /**
     * True when a table column exists in the current database. Used for
     * forward-compatible code that must also run before a migration is applied.
     */
    function schema_has_column(\PDO $pdo, string $table, string $column): bool
    {
        static $cache = [];
        $key = spl_object_id($pdo) . ':' . $table . ':' . $column;
        if (!array_key_exists($key, $cache)) {
            $stmt = $pdo->prepare(
                'SELECT COUNT(*) FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?'
            );
            $stmt->execute([$table, $column]);
            $cache[$key] = (int) $stmt->fetchColumn() > 0;
        }
        return $cache[$key];
    }
}

if (!function_exists('old_selected')) {
    function old_selected(string $key, string $value, string $default = ''): string
    {
        return old($key, $default) === $value ? ' selected' : '';
    }

    function old_checked(string $key, string $value = '1', string $default = ''): string
    {
        return old($key, $default) === $value ? ' checked' : '';
    }
}

if (!function_exists('selected_if')) {
    function selected_if(mixed $current, mixed $value): string
    {
        return (string) $current === (string) $value ? ' selected' : '';
    }

    function checked_if(mixed $current, mixed $value = 1): string
    {
        return (string) $current === (string) $value ? ' checked' : '';
    }
}

if (!function_exists('bill_round_off')) {
    /**
     * Rounds a final bill total to whole rupees using the shop rule:
     * 50 paise or more goes up to the next rupee, below 50 paise drops.
     *
     * @return array{round_off:float,total:float}
     */
    function bill_round_off(float $amount): array
    {
        $amount = round($amount, 2);
        $whole = floor($amount);
        $paise = (int) round(($amount - $whole) * 100);
        if ($paise >= 100) {
            $whole += 1;
            $paise = 0;
        }
        $total = $whole + ($paise >= 50 ? 1 : 0);
        return [
            'round_off' => round($total - $amount, 2),
            'total' => (float) $total,
        ];
    }
}

if (!function_exists('status_badge')) {
    function status_badge(mixed $status): string
    {
        $status = (string) $status;
        $map = [
            '1' => ['Active', 'success'],
            'active' => ['Active', 'success'],
            'posted' => ['Posted', 'success'],
            '0' => ['Inactive', 'secondary'],
            'inactive' => ['Inactive', 'secondary'],
            'draft' => ['Draft', 'warning'],
            'expired' => ['Expired', 'warning'],
            'exhausted' => ['Exhausted', 'secondary'],
            'negative' => ['Negative', 'danger'],
        ];
        [$label, $color] = $map[$status] ?? [ucfirst($status), 'secondary'];
        return '<span class="badge bg-' . e($color) . '">' . e($label) . '</span>';
    }
}

if (!function_exists('payment_status_badge')) {
    function payment_status_badge(mixed $status): string
    {
        $status = (string) $status;
        $map = [
            'paid' => ['Paid', 'success'],
            'partial' => ['Partial', 'warning'],
            'unpaid' => ['Pay later', 'warning'],
        ];
        [$label, $color] = $map[$status] ?? [ucfirst($status), 'secondary'];
        return '<span class="badge bg-' . e($color) . (in_array($status, ['partial', 'unpaid'], true) ? ' text-dark' : '') . '">'
            . e($label) . '</span>';
    }
}
