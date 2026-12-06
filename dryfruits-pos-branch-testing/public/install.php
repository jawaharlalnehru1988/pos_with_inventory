<?php
declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

date_default_timezone_set((string) config('app', 'timezone'));
session_name((string) config('app', 'session_name'));
session_start();

$error = '';
$done = false;
$loadDemo = false;
$form = [
    'db_host' => '127.0.0.1',
    'db_port' => '3306',
    'db_name' => 'dryfruits_pos',
    'db_user' => 'root',
    'db_pass' => '',
    'admin_name' => 'Shop Owner',
    'admin_username' => 'admin',
    'admin_password' => '',
    'shop_name' => 'Sri Raani Dry Fruits Traders',
    'shop_gstin' => '',
    'shop_phone' => '',
    'shop_address' => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    foreach ($form as $key => $default) {
        $form[$key] = (string) ($_POST[$key] ?? $default);
    }
    $loadDemo = isset($_POST['load_demo']) && (string) $_POST['load_demo'] === '1';

    if (strlen($form['admin_password']) < 6) {
        $error = 'Admin password must be at least 6 characters.';
    } elseif (!preg_match('/^[a-z0-9._-]{3,50}$/', strtolower($form['admin_username']))) {
        $error = 'Admin username contains invalid characters.';
    } else {
        try {
            $serverDsn = sprintf('mysql:host=%s;port=%s;charset=utf8mb4', $form['db_host'], $form['db_port']);
            $server = new PDO($serverDsn, $form['db_user'], $form['db_pass'], [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            ]);
            $server->exec('CREATE DATABASE IF NOT EXISTS `' . str_replace('`', '', $form['db_name']) . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');

            $configPath = dirname(__DIR__) . '/config/database.php';
            $configContent = "<?php\ndeclare(strict_types=1);\n\nreturn " . var_export([
                'host' => $form['db_host'],
                'port' => (int) $form['db_port'],
                'name' => $form['db_name'],
                'user' => $form['db_user'],
                'pass' => $form['db_pass'],
                'charset' => 'utf8mb4',
            ], true) . ";\n";
            file_put_contents($configPath, $configContent);

            $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $form['db_host'], $form['db_port'], $form['db_name']);
            $pdo = new PDO($dsn, $form['db_user'], $form['db_pass'], [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]);

            $schema = file_get_contents(dirname(__DIR__) . '/database/schema.sql');
            $seed = file_get_contents(dirname(__DIR__) . '/database/seeders/seed.sql');
            if ($schema === false || $seed === false) {
                throw new RuntimeException('Database SQL files are missing.');
            }
            $pdo->exec($schema);
            $pdo->exec($seed);

            $stmt = $pdo->prepare(
                'INSERT IGNORE INTO users(id, name, username, password_hash, role_id, status, created_at)
                 VALUES(1,?,?,?,(SELECT id FROM roles WHERE name="Administrator" LIMIT 1),1,NOW())'
            );
            $stmt->execute([
                $form['admin_name'],
                strtolower($form['admin_username']),
                password_hash($form['admin_password'], PASSWORD_DEFAULT),
            ]);

            if ($loadDemo) {
                $demo = file_get_contents(dirname(__DIR__) . '/database/seeders/demo.sql');
                if ($demo === false) {
                    throw new RuntimeException('Demo SQL file is missing.');
                }
                $pdo->exec($demo);
            }

            $stmt = $pdo->prepare('UPDATE shop_settings SET shop_name=?, gstin=?, phone=?, address=? WHERE id=1');
            $stmt->execute([$form['shop_name'], $form['shop_gstin'], $form['shop_phone'], $form['shop_address']]);

            App\Models\AuditLog::log($pdo, null, 'install', 'system', null, 'Database installed');

            $done = true;
        } catch (Throwable $e) {
            $error = 'Installation failed: ' . $e->getMessage();
        }
    }
}
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Install - Dry Fruits POS</title>
<link rel="stylesheet" href="assets/vendor/bootstrap/bootstrap.min.css">
<link rel="stylesheet" href="assets/vendor/fontawesome/all.min.css">
<style>
body{background:#f4f6f8;color:#1f2937;padding:36px 16px}
.card{max-width:760px;margin:auto;box-shadow:0 8px 24px rgba(15,23,42,.08);border:0;border-radius:16px}
.brand{color:#8a4b18;font-weight:800;letter-spacing:.3px}
</style>
</head>
<body>
<div class="card bg-white p-4 p-md-5">
    <h2 class="brand mb-1"><i class="fa-solid fa-seedling"></i> Dry Fruits POS</h2>
    <p class="text-muted">Local installation - Phase 1</p>

    <?php if ($done): ?>
        <div class="alert alert-success">
            <strong>Installation completed.</strong> Database and administrator account are ready.
        </div>
        <a class="btn btn-primary" href="login">Go to login</a>
    <?php else: ?>
        <?php if ($error): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endif; ?>
        <form method="post">
            <?= csrf_field() ?>
            <h5 class="mt-4">Database</h5>
            <div class="row g-3">
                <div class="col-md-6"><label class="form-label">Host</label><input class="form-control" name="db_host" value="<?= e($form['db_host']) ?>" required></div>
                <div class="col-md-3"><label class="form-label">Port</label><input class="form-control" name="db_port" value="<?= e($form['db_port']) ?>" required></div>
                <div class="col-md-3"><label class="form-label">Database</label><input class="form-control" name="db_name" value="<?= e($form['db_name']) ?>" required></div>
                <div class="col-md-6"><label class="form-label">DB user</label><input class="form-control" name="db_user" value="<?= e($form['db_user']) ?>" required></div>
                <div class="col-md-6"><label class="form-label">DB password</label><input class="form-control" type="password" name="db_pass" value="<?= e($form['db_pass']) ?>"></div>
            </div>

            <h5 class="mt-4">Administrator</h5>
            <div class="row g-3">
                <div class="col-md-4"><label class="form-label">Name</label><input class="form-control" name="admin_name" value="<?= e($form['admin_name']) ?>" required></div>
                <div class="col-md-4"><label class="form-label">Username</label><input class="form-control" name="admin_username" value="<?= e($form['admin_username']) ?>" required></div>
                <div class="col-md-4"><label class="form-label">Password</label><input class="form-control" type="password" name="admin_password" required minlength="6"></div>
            </div>

            <h5 class="mt-4">Shop</h5>
            <div class="row g-3">
                <div class="col-md-8"><label class="form-label">Shop name</label><input class="form-control" name="shop_name" value="<?= e($form['shop_name']) ?>" required></div>
                <div class="col-md-4"><label class="form-label">GSTIN</label><input class="form-control" name="shop_gstin" value="<?= e($form['shop_gstin']) ?>"></div>
                <div class="col-md-6"><label class="form-label">Phone</label><input class="form-control" name="shop_phone" value="<?= e($form['shop_phone']) ?>"></div>
                <div class="col-md-6"><label class="form-label">Address</label><input class="form-control" name="shop_address" value="<?= e($form['shop_address']) ?>"></div>
            </div>

            <div class="form-check mt-4">
                <input class="form-check-input" type="checkbox" name="load_demo" value="1" id="loadDemo" <?= $loadDemo ? 'checked' : '' ?>>
                <label class="form-check-label" for="loadDemo">
                    Load realistic demo data
                    <span class="d-block text-muted small">Recommended for testing only. Adds sample products, a sale, a purchase, stock batches and an expense.</span>
                </label>
            </div>

            <button class="btn btn-primary mt-3" type="submit">Install database</button>
        </form>
    <?php endif; ?>
</div>
</body>
</html>
