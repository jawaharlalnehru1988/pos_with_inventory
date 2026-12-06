<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= e($pageTitle ?? 'Print') ?> - Sri Raani Dry Fruits Traders</title>
<style>
    body { font-family: Arial, Helvetica, sans-serif; margin: 12px; color: #111; }
    .no-print { margin-bottom: 12px; }
    button { padding: 8px 14px; border: 0; border-radius: 6px; background: #8a4b18; color: #fff; cursor: pointer; }
    @media print {
        body { margin: 0; }
        .no-print { display: none !important; }
    }
</style>
</head>
<body>
<?= $content ?>
</body>
</html>
