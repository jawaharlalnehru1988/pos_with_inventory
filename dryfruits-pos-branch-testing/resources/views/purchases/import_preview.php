<?php include __DIR__ . '/../partials/errors.php'; ?>
<?php if (!empty($warnings)): ?><div class="alert alert-warning"><strong>Import warnings:</strong><ul class="mb-0"><?php foreach ($warnings as $w): ?><li><?= e($w) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
<div class="d-flex justify-content-between align-items-center mb-3">
  <div><h4 class="mb-0">Preview Imported Purchase</h4><div class="text-muted small">Review and edit extracted supplier, items, GST and totals before creating purchase.</div></div>
  <a href="<?= e(url('purchases/import')) ?>" class="btn btn-sm btn-outline-secondary">Upload another file</a>
</div>
<form method="post" action="<?= e(url('purchases/import/confirm')) ?>" id="purchaseImportForm">
  <?= csrf_field() ?>
  <input type="hidden" name="import_token" value="<?= e((string)$import['token']) ?>">
  <div class="card panel mb-3"><div class="panel-head"><h6>Supplier details</h6></div><div class="panel-body"><div class="row g-2">
    <div class="col-md-4"><label class="form-label">Existing supplier</label><select name="supplier_id" class="form-select"><option value="0">-- Create / match below --</option><?php foreach ($suppliers as $s): ?><option value="<?= (int)$s['id'] ?>" <?= selected_if($values['supplier_id'] ?? 0, $s['id']) ?>><?= e($s['name']) ?><?= $s['gstin'] ? ' ('.e($s['gstin']).')':'' ?></option><?php endforeach; ?></select></div>
    <div class="col-md-4"><label class="form-label">Supplier name</label><input type="text" name="supplier_name" class="form-control" value="<?= e((string)($supplierInput['name'] ?? '')) ?>"></div>
    <div class="col-md-4"><label class="form-label">GSTIN</label><input type="text" name="supplier_gstin" class="form-control" value="<?= e((string)($supplierInput['gstin'] ?? '')) ?>"></div>
    <div class="col-md-3"><label class="form-label">Phone</label><input type="text" name="supplier_phone" class="form-control" value="<?= e((string)($supplierInput['phone'] ?? '')) ?>"></div>
    <div class="col-md-3"><label class="form-label">Email</label><input type="text" name="supplier_email" class="form-control" value="<?= e((string)($supplierInput['email'] ?? '')) ?>"></div>
    <div class="col-md-2"><label class="form-label">State code</label><input type="text" name="supplier_state_code" class="form-control" value="<?= e((string)($supplierInput['state_code'] ?? '')) ?>"></div>
    <div class="col-md-4"><label class="form-label">State</label><input type="text" name="supplier_state" class="form-control" value="<?= e((string)($supplierInput['state'] ?? '')) ?>"></div>
    <div class="col-12"><label class="form-label">Address</label><input type="text" name="supplier_address" class="form-control" value="<?= e((string)($supplierInput['address'] ?? '')) ?>"></div>
    <div class="col-12"><div class="form-check"><input class="form-check-input" type="checkbox" name="create_missing_supplier" value="1" id="createMissingSupplier" checked><label class="form-check-label" for="createMissingSupplier">Create supplier if not matched (uses name/GSTIN/phone matching first)</label></div></div>
  </div></div></div>

  <div class="card panel mb-3"><div class="panel-head"><h6>Purchase details</h6></div><div class="panel-body"><div class="row g-2">
    <div class="col-md-3"><label class="form-label">Supplier bill no.</label><input type="text" name="supplier_bill_no" class="form-control" maxlength="100" placeholder="Supplier's bill/invoice number" value="<?= e((string)($values['supplier_bill_no'] ?? '')) ?>"></div>
    <div class="col-md-3"><label class="form-label">Purchase date</label><input type="date" name="purchase_date" class="form-control" value="<?= e((string)$values['purchase_date']) ?>" required></div>
    <div class="col-md-3"><label class="form-label">Place of supply</label><input type="text" name="place_of_supply" class="form-control" value="<?= e((string)$values['place_of_supply']) ?>"></div>
    <div class="col-md-2"><label class="form-label">GST</label><select name="gst_applicable" class="form-select"><option value="1" <?= selected_if($values['gst_applicable']??'1','1') ?>>GST</option><option value="0" <?= selected_if($values['gst_applicable']??'1','0') ?>>Non-GST</option></select></div>
    <div class="col-md-2"><label class="form-label">Status</label><select name="status" class="form-select"><option value="received" <?= selected_if($values['status']??'received','received') ?>>Received</option><option value="draft" <?= selected_if($values['status']??'received','draft') ?>>Draft</option></select></div>
    <div class="col-md-2"><label class="form-label">Bill discount</label><input type="number" step="0.01" min="0" name="bill_discount" class="form-control" value="<?= e((string)$values['bill_discount']) ?>"></div>
    <div class="col-md-2"><label class="form-label">Freight</label><input type="number" step="0.01" min="0" name="freight" class="form-control" value="<?= e((string)$values['freight']) ?>"></div>
    <div class="col-md-2"><label class="form-label">Other charges</label><input type="number" step="0.01" min="0" name="additional_charges" class="form-control" value="<?= e((string)$values['additional_charges']) ?>"></div>
    <div class="col-md-8"><label class="form-label">Notes</label><input type="text" name="notes" class="form-control" value="<?= e((string)$values['notes']) ?>"></div>
  </div></div></div>

  <div class="card panel mb-3"><div class="panel-head d-flex justify-content-between"><h6>Imported items (editable)</h6><div class="form-check"><input class="form-check-input" type="checkbox" name="create_missing_items" value="1" id="createMissingItems" checked><label class="form-check-label" for="createMissingItems">Create missing products</label></div></div>
  <div class="table-responsive"><table class="table table-sm align-middle mb-0"><thead><tr><th>Matched</th><th>Product</th><th>Name/SKU/Barcode/HSN</th><th>Qty</th><th>Price</th><th>Disc%</th><th>GST%</th><th>Unit</th><th>Batch</th><th>Expiry</th></tr></thead><tbody>
  <?php foreach (($values['items'] ?? []) as $i => $item): ?>
    <tr>
      <td><?= !empty($item['matched']) ? '<span class="badge text-bg-success">Matched</span>' : '<span class="badge text-bg-warning">New</span>' ?></td>
      <td style="min-width:220px"><select name="items[<?= $i ?>][product_id]" class="form-select form-select-sm"><option value="">-- create/select --</option><?php foreach ($products as $p): ?><option value="<?= (int)$p['id'] ?>" <?= selected_if($item['product_id'] ?? '', $p['id']) ?>><?= e($p['name']) ?><?= $p['sku']?' ('.e($p['sku']).')':'' ?></option><?php endforeach; ?></select></td>
      <td style="min-width:260px">
        <input type="text" name="items[<?= $i ?>][name]" class="form-control form-control-sm mb-1" placeholder="Name" value="<?= e((string)($item['name'] ?? '')) ?>">
        <div class="d-flex gap-1"><input type="text" name="items[<?= $i ?>][sku]" class="form-control form-control-sm" placeholder="SKU" value="<?= e((string)($item['sku'] ?? '')) ?>"><input type="text" name="items[<?= $i ?>][barcode]" class="form-control form-control-sm" placeholder="Barcode" value="<?= e((string)($item['barcode'] ?? '')) ?>"><input type="text" name="items[<?= $i ?>][hsn_code]" class="form-control form-control-sm" placeholder="HSN" value="<?= e((string)($item['hsn_code'] ?? '')) ?>"></div>
      </td>
      <td><input type="number" step="0.0001" min="0.0001" name="items[<?= $i ?>][quantity]" class="form-control form-control-sm" value="<?= e((string)($item['quantity'] ?? '1')) ?>"></td>
      <td><input type="number" step="0.01" min="0" name="items[<?= $i ?>][unit_price]" class="form-control form-control-sm" value="<?= e((string)($item['unit_price'] ?? '0')) ?>"></td>
      <td><input type="number" step="0.01" min="0" max="100" name="items[<?= $i ?>][discount_percent]" class="form-control form-control-sm" value="<?= e((string)($item['discount_percent'] ?? '0')) ?>"></td>
      <td><input type="number" step="0.01" min="0" max="100" name="items[<?= $i ?>][gst_percent]" class="form-control form-control-sm" value="<?= e((string)($item['gst_percent'] ?? '0')) ?>"></td>
      <td><select name="items[<?= $i ?>][unit_id]" class="form-select form-select-sm"><?php foreach ($units as $u): ?><option value="<?= (int)$u['id'] ?>" <?= selected_if($item['unit_id'] ?? '', $u['id']) ?>><?= e($u['name']) ?></option><?php endforeach; ?></select></td>
      <td><input type="text" name="items[<?= $i ?>][batch_no]" class="form-control form-control-sm" value="<?= e((string)($item['batch_no'] ?? '')) ?>"></td>
      <td><input type="date" name="items[<?= $i ?>][expiry_date]" class="form-control form-control-sm" value="<?= e((string)($item['expiry_date'] ?? '')) ?>"></td><td><button type="button" class="btn btn-sm btn-outline-danger import-remove-row">x</button></td>
    </tr>
  <?php endforeach; ?>
  </tbody></table></div>
  <div class="panel-body border-top small text-muted">Imported file: <?= e((string)$import['file_name']) ?>. It will be attached to the purchase after confirmation.</div></div>
  <?php if (!empty($parsedText ?? $values['__parsed_text'] ?? ($text ?? ''))): $debugText = (string)($parsedText ?? $values['__parsed_text'] ?? ($text ?? '')); ?>
  <details class="card panel mb-3"><summary class="panel-head"><h6 class="mb-0">Extracted data / text (debug)</h6></summary><div class="panel-body"><pre class="small mb-0" style="white-space:pre-wrap;max-height:260px;overflow:auto"><?= e(mb_substr($debugText,0,12000)) ?></pre></div></details>
  <?php endif; ?>

  <div class="d-flex gap-2"><button type="submit" class="btn btn-primary"><i class="fa-solid fa-check me-1"></i>Confirm & Create Purchase</button><a href="<?= e(url('purchases/import')) ?>" class="btn btn-outline-secondary">Cancel</a></div>
</form>
