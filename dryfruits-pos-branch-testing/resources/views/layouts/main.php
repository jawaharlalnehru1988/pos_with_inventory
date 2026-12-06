<!doctype html>
<html lang="en" data-bs-theme="light">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= e($pageTitle ?? 'Sri Raani Dry Fruits Traders') ?> - Sri Raani Dry Fruits Traders</title>
<link rel="stylesheet" href="<?= e(asset('vendor/bootstrap/bootstrap.min.css')) ?>">
<link rel="stylesheet" href="<?= e(asset('vendor/fontawesome/all.min.css')) ?>">
<link rel="stylesheet" href="<?= e(asset('vendor/datatables/dataTables.bootstrap5.min.css')) ?>">
<link rel="stylesheet" href="<?= e(asset('vendor/flatpickr/flatpickr.min.css')) ?>">
<link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
</head>
<body>
<?php include __DIR__ . '/../partials/sidebar.php'; ?>
<div class="app-main">
    <?php include __DIR__ . '/../partials/header.php'; ?>
    <?php include __DIR__ . '/../branches/_support_banner.php'; ?>
    <main class="app-content">
        <?php foreach (take_flashes() as $flash): ?>
            <div class="alert alert-<?= e($flash['type'] === 'error' ? 'danger' : $flash['type']) ?> alert-dismissible fade show" role="alert">
                <?= e($flash['message']) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endforeach; ?>
        <?= $content ?>
    </main>
    <?php include __DIR__ . '/../partials/footer.php'; ?>
</div>
<script src="<?= e(asset('vendor/jquery/jquery.min.js')) ?>"></script>
<script src="<?= e(asset('vendor/bootstrap/bootstrap.bundle.min.js')) ?>"></script>
<script src="<?= e(asset('vendor/datatables/dataTables.min.js')) ?>"></script>
<script src="<?= e(asset('vendor/datatables/dataTables.bootstrap5.min.js')) ?>"></script>
<script src="<?= e(asset('vendor/flatpickr/flatpickr.min.js')) ?>"></script>
<script src="<?= e(asset('vendor/chartjs/chart.umd.min.js')) ?>"></script>
<script src="<?= e(asset('js/app.js')) ?>"></script>
<script src="<?= e(asset('js/item-picker.js')) ?>"></script>
<?php if (!empty($chartData)): ?>
<script>
window.POS_CHART = <?= json_encode($chartData, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?>;
</script>
<?php endif; ?>
</body>
</html>
