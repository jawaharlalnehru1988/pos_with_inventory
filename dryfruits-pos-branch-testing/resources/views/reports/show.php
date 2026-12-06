<?php
$formatCell = static function (mixed $value, string $format): string {
    if ($value === null || $value === '') {
        return '-';
    }
    if ($format === 'money') {
        return e(money((float) $value));
    }
    if ($format === 'number') {
        return e(number_format((float) $value, 2));
    }
    if ($format === 'date') {
        $timestamp = strtotime((string) $value);
        return $timestamp === false ? e((string) $value) : e(date('d M Y', $timestamp));
    }
    return e((string) $value);
};
$hasTotals = false;
foreach ($report['columns'] as $column) {
    if (array_key_exists((string) $column['key'], $totals)) {
        $hasTotals = true;
        break;
    }
}
?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <h4 class="mb-0"><?= e($report['title']) ?></h4>
        <div class="text-muted small"><?= e($report['description']) ?></div>
    </div>
    <?php if (!empty($canExport)): ?>
        <div class="btn-group btn-group-sm">
            <?php foreach (['csv' => 'CSV', 'xlsx' => 'Excel', 'pdf' => 'PDF'] as $format => $label): ?>
                <?php
                    $exportQuery = ['report' => $slug, 'format' => $format];
                    if (!empty($report['dateFilter'])) {
                        $exportQuery['from'] = $from;
                        $exportQuery['to'] = $to;
                    }
                ?>
                <a class="btn btn-outline-secondary" href="<?= e(url_with_query('reports/export', $exportQuery)) ?>"><?= e($label) ?></a>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<?php if (!empty($report['dateFilter'])): ?>
    <form method="get" action="<?= e(url($slug)) ?>" class="row g-2 mb-3">
        <input type="hidden" name="r" value="<?= e($slug) ?>">
        <div class="col-md-3"><input type="date" name="from" class="form-control" value="<?= e($from) ?>"></div>
        <div class="col-md-3"><input type="date" name="to" class="form-control" value="<?= e($to) ?>"></div>
        <div class="col-md-2"><button class="btn btn-primary w-100">Filter</button></div>
    </form>
<?php endif; ?>

<?php if (!empty($chart['labels'])): ?>
    <div class="card panel mb-3">
        <div class="panel-head"><h6><?= e(($chart['label'] ?? '') ?: $report['title']) ?></h6></div>
        <div class="panel-body"><canvas id="reportChart" height="120"></canvas></div>
    </div>
    <script>
    document.addEventListener('DOMContentLoaded', function () {
        var canvas = document.getElementById('reportChart');
        var data = <?= json_encode($chart, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;
        if (!canvas || typeof window.Chart === 'undefined') { return; }
        var dark = document.documentElement.getAttribute('data-bs-theme') === 'dark';
        var textColor = dark ? '#9ca3af' : '#6b7280';
        var gridColor = dark ? 'rgba(255,255,255,.08)' : 'rgba(15,23,42,.07)';
        new window.Chart(canvas, {
            type: <?= json_encode(!empty($report['dateFilter']) ? 'line' : 'bar') ?>,
            data: {
                labels: data.labels || [],
                datasets: [{
                    label: data.label || 'Value',
                    data: data.values || [],
                    borderColor: '#c47a2c',
                    backgroundColor: 'rgba(196,122,44,.35)',
                    fill: false,
                    tension: .3,
                    pointRadius: 3,
                    pointBackgroundColor: '#8a4b18'
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: { legend: { display: false } },
                scales: {
                    x: { ticks: { color: textColor, font: { size: 10 } }, grid: { color: gridColor } },
                    y: { ticks: { color: textColor, font: { size: 10 } }, grid: { color: gridColor } }
                }
            }
        });
    });
    </script>
<?php endif; ?>

<div class="card panel">
    <div class="table-responsive">
        <table class="table datatable align-middle mb-0">
            <thead>
                <tr>
                    <?php foreach ($report['columns'] as $column): ?>
                        <th class="<?= in_array((string) $column['format'], ['money', 'number'], true) ? 'text-end' : '' ?>"><?= e($column['label']) ?></th>
                    <?php endforeach; ?>
                </tr>
            </thead>
            <tbody>
                <?php if ($rows === []): ?>
                    <tr><td class="text-center text-muted py-4" colspan="<?= count($report['columns']) ?>">No records found.</td></tr>
                <?php else: ?>
                    <?php foreach ($rows as $row): ?>
                        <tr>
                            <?php foreach ($report['columns'] as $column): ?>
                                <?php $key = (string) $column['key']; ?>
                                <td class="<?= in_array((string) $column['format'], ['money', 'number'], true) ? 'text-end' : '' ?>"><?= $formatCell($row[$key] ?? null, (string) $column['format']) ?></td>
                            <?php endforeach; ?>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
            <?php if ($hasTotals): ?>
                <tfoot>
                    <tr class="table-light">
                        <?php foreach ($report['columns'] as $index => $column): ?>
                            <?php $key = (string) $column['key']; ?>
                            <th class="<?= in_array((string) $column['format'], ['money', 'number'], true) ? 'text-end' : '' ?>">
                                <?= $index === 0 ? 'Total' : (array_key_exists($key, $totals) ? $formatCell($totals[$key], (string) $column['format']) : '') ?>
                            </th>
                        <?php endforeach; ?>
                    </tr>
                </tfoot>
            <?php endif; ?>
        </table>
    </div>
</div>
