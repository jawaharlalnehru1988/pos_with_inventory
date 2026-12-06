<?php $active = 'whatsapp'; include __DIR__ . '/../settings/_tabs.php'; include __DIR__ . '/../partials/errors.php'; ?>

<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <div>
        <h4 class="mb-0">WhatsApp Cloud API</h4>
        <div class="text-muted small">Official Meta Cloud API — approved utility templates, automatic bill delivery and status webhooks.</div>
    </div>
    <div class="d-flex gap-2">
        <a href="<?= e(url('whatsapp/logs')) ?>" class="btn btn-sm btn-outline-secondary">
            <i class="fa-solid fa-list me-1"></i>Delivery Logs
        </a>
    </div>
</div>

<?php if (!empty($configured)): ?>
    <div class="alert alert-success small">
        <i class="fa-solid fa-circle-check me-1"></i>
        Cloud API is configured. Completed bills are sent automatically when the recipient has a valid WhatsApp number.
    </div>
<?php else: ?>
    <div class="alert alert-warning small">
        <i class="fa-solid fa-triangle-exclamation me-1"></i>
        Add your Meta access token and phone number ID, then create and approve the utility templates below.
    </div>
<?php endif; ?>

<form method="post" action="<?= e(url('whatsapp/settings')) ?>">
    <?= csrf_field() ?>
    <div class="row g-3">
        <div class="col-lg-7">
            <div class="card panel mb-3">
                <div class="panel-head"><h6>Meta credentials</h6></div>
                <div class="panel-body">
                    <div class="mb-3">
                        <label class="form-label">Meta access token</label>
                        <input type="password" name="whatsapp_access_token" class="form-control"
                               value="<?= e((string) ($values['whatsapp_access_token'] ?? '')) ?>"
                               placeholder="Paste a long-lived Meta access token" autocomplete="off">
                        <div class="form-text">
                            Stored encrypted. Leave the masked value unchanged to keep the current token.
                        </div>
                    </div>
                    <div class="form-check mb-3">
                        <input class="form-check-input" type="checkbox" name="clear_whatsapp_token" value="1" id="clearWhatsappToken">
                        <label class="form-check-label" for="clearWhatsappToken">Clear the saved token</label>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">WhatsApp phone number ID <span class="text-danger">*</span></label>
                        <input type="text" name="whatsapp_phone_number_id" class="form-control" required
                               value="<?= e((string) ($values['whatsapp_phone_number_id'] ?? '')) ?>"
                               placeholder="Meta WhatsApp Business phone number ID">
                    </div>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">WhatsApp Business Account ID</label>
                            <input type="text" name="whatsapp_business_account_id" class="form-control"
                                   value="<?= e((string) ($values['whatsapp_business_account_id'] ?? '')) ?>">
                            <div class="form-text">Optional; used for webhook verification.</div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Graph API version</label>
                            <input type="text" name="whatsapp_api_version" class="form-control"
                                   value="<?= e((string) ($values['whatsapp_api_version'] ?? 'v24.0')) ?>">
                        </div>
                    </div>
                    <div class="form-check form-switch mt-3">
                        <input class="form-check-input" type="checkbox" name="whatsapp_enabled" value="1" id="whatsappEnabled"
                               <?= checked_if($values['whatsapp_enabled'] ?? '1', '1') ?>>
                        <label class="form-check-label" for="whatsappEnabled">Enable WhatsApp Cloud API sending</label>
                    </div>
                </div>
            </div>

            <div class="card panel mb-3">
                <div class="panel-head"><h6>Approved templates</h6></div>
                <div class="panel-body">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">Sale bill template</label>
                            <input type="text" name="whatsapp_sale_template" class="form-control"
                                   value="<?= e((string) ($values['whatsapp_sale_template'] ?? 'sale_bill')) ?>">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Purchase bill template</label>
                            <input type="text" name="whatsapp_purchase_template" class="form-control"
                                   value="<?= e((string) ($values['whatsapp_purchase_template'] ?? 'purchase_bill')) ?>">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Offer / test template</label>
                            <input type="text" name="whatsapp_offer_template" class="form-control"
                                   value="<?= e((string) ($values['whatsapp_offer_template'] ?? 'product_offer')) ?>">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Template language</label>
                            <input type="text" name="whatsapp_language_code" class="form-control"
                                   value="<?= e((string) ($values['whatsapp_language_code'] ?? 'en')) ?>">
                        </div>
                    </div>
                    <div class="alert alert-light border small mt-3 mb-0">
                        <div class="fw-semibold mb-1">Template variable order</div>
                        <div><strong>Sale bill:</strong> invoice no., date, customer, total, paid, balance, shop name</div>
                        <div><strong>Purchase bill:</strong> purchase no., date, supplier, supplier bill no., total, paid, balance, shop name</div>
                        <div><strong>Offer/test:</strong> product/test title, SKU/test ID, regular price, offer price, shop name</div>
                        <div class="mt-1">Submit these as <code>Utility</code> templates in Meta and use the same names here.</div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-lg-5">
            <div class="card panel mb-3">
                <div class="panel-head"><h6>Automatic sending</h6></div>
                <div class="panel-body">
                    <div class="form-check form-switch mb-2">
                        <input class="form-check-input" type="checkbox" name="whatsapp_auto_send_sale" value="1" id="autoSale"
                               <?= checked_if($values['whatsapp_auto_send_sale'] ?? '1', '1') ?>>
                        <label class="form-check-label" for="autoSale">Send sale bill after every completed POS sale</label>
                    </div>
                    <div class="form-check form-switch mb-2">
                        <input class="form-check-input" type="checkbox" name="whatsapp_auto_send_purchase" value="1" id="autoPurchase"
                               <?= checked_if($values['whatsapp_auto_send_purchase'] ?? '1', '1') ?>>
                        <label class="form-check-label" for="autoPurchase">Send purchase bill after recording a purchase</label>
                    </div>
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" name="whatsapp_require_opt_in" value="1" id="requireOptIn"
                               <?= checked_if($values['whatsapp_require_opt_in'] ?? '1', '1') ?>>
                        <label class="form-check-label" for="requireOptIn">Only send to customers/suppliers marked WhatsApp opted-in</label>
                    </div>
                    <div class="form-text mt-2">
                        Send only to numbers that have agreed to receive WhatsApp messages from your business.
                    </div>
                </div>
            </div>

            <div class="card panel mb-3">
                <div class="panel-head"><h6>Delivery webhook</h6></div>
                <div class="panel-body">
                    <div class="mb-3">
                        <label class="form-label">Verify token</label>
                        <input type="text" name="whatsapp_webhook_verify_token" class="form-control"
                               value="<?= e((string) ($values['whatsapp_webhook_verify_token'] ?? '')) ?>">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Meta app secret</label>
                        <input type="password" name="whatsapp_app_secret" class="form-control"
                               value="<?= e((string) ($values['whatsapp_app_secret'] ?? '')) ?>" autocomplete="off">
                        <div class="form-text">Optional. When set, webhook POSTs must include a valid X-Hub-Signature-256 header.</div>
                    </div>
                    <div class="small text-muted">
                        Webhook URL:
                        <code><?= e(url('whatsapp/webhook')) ?></code>
                    </div>
                    <div class="small text-muted mt-1">
                        Subscribe to <code>messages</code> field events in Meta Business Suite to record sent, delivered, read and failed statuses.
                    </div>
                </div>
            </div>

            <div class="card panel">
                <div class="panel-head border-top">
                    <button type="submit" class="btn btn-primary w-100" data-shortcut-save>
                        <i class="fa-solid fa-floppy-disk me-1"></i>Save WhatsApp Settings
                    </button>
                </div>
            </div>
        </div>
    </div>
</form>

<div class="card panel mt-4">
    <div class="panel-head"><h6>Send a test message</h6></div>
    <div class="panel-body">
        <form method="post" action="<?= e(url('whatsapp/send/test')) ?>" class="row g-2 align-items-end">
            <?= csrf_field() ?>
            <div class="col-md-8">
                <label class="form-label">WhatsApp number</label>
                <input type="text" name="test_phone" class="form-control" required placeholder="9876543210">
            </div>
            <div class="col-md-4">
                <button type="submit" class="btn btn-outline-success w-100">
                    <i class="fa-brands fa-whatsapp me-1"></i>Send Test
                </button>
            </div>
        </form>
    </div>
</div>
