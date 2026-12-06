<?php include __DIR__ . '/../partials/errors.php'; ?>
<div class="d-flex justify-content-between align-items-center mb-3">
  <div><h4 class="mb-0">Import Supplier Bill</h4><div class="text-muted small">Upload supplier bill (PDF/CSV/XLS/XLSX), preview extracted data, then confirm to create purchase.</div></div>
  <div class="d-flex gap-2">
    <a href="<?= e(url('purchases/create')) ?>" class="btn btn-sm btn-outline-secondary">Back to New Purchase</a>
  </div>
</div>
<div class="card panel"><div class="panel-body">
<form method="post" action="<?= e(url('purchases/import/preview')) ?>" enctype="multipart/form-data">
  <?= csrf_field() ?>
  <div class="mb-3">
    <label class="form-label">Supplier bill file</label>
    <input type="file" name="bill_file" class="form-control" accept=".pdf,.csv,.xls,.xlsx,application/pdf,text/csv,application/vnd.ms-excel,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" required>
    <div class="form-text">Supported: PDF, CSV, XLS, XLSX. Max 10 MB. Extracted data is editable before save; verify it against the original bill.</div>
  </div>
  <button type="submit" class="btn btn-primary"><i class="fa-solid fa-file-import me-1"></i>Upload & Preview</button>
</form>
</div></div>