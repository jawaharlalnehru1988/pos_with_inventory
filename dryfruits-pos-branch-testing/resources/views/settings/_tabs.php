<ul class="nav nav-tabs mb-3">
    <li class="nav-item">
        <a class="nav-link <?= ($active ?? '') === 'shop' ? 'active' : '' ?>" href="<?= e(url('settings/shop')) ?>">
            <i class="fa-solid fa-store me-1"></i>Shop Profile
        </a>
    </li>
    <?php if (!empty($canChangeFinancialYear)): ?>
    <li class="nav-item">
        <a class="nav-link <?= ($active ?? '') === 'financial-year' ? 'active' : '' ?>" href="<?= e(url('settings/financial-year')) ?>">
            <i class="fa-solid fa-calendar-range me-1"></i>Financial Year
        </a>
    </li>
    <?php endif; ?>
    <li class="nav-item">
        <a class="nav-link <?= ($active ?? '') === 'email' ? 'active' : '' ?>" href="<?= e(url('settings/email')) ?>">
            <i class="fa-solid fa-envelope me-1"></i>Email Settings
        </a>
    </li>
    <li class="nav-item">
        <a class="nav-link <?= ($active ?? '') === 'invoice' ? 'active' : '' ?>" href="<?= e(url('settings/invoice')) ?>">
            <i class="fa-solid fa-file-invoice me-1"></i>Invoice Settings
        </a>
    </li>
    <li class="nav-item">
        <a class="nav-link <?= ($active ?? '') === 'gst' ? 'active' : '' ?>" href="<?= e(url('settings/gst')) ?>">
            <i class="fa-solid fa-percent me-1"></i>GST Settings
        </a>
    </li>
    <li class="nav-item">
        <a class="nav-link <?= ($active ?? '') === 'barcode' ? 'active' : '' ?>" href="<?= e(url('settings/barcode')) ?>">
            <i class="fa-solid fa-barcode me-1"></i>Barcode Settings
        </a>
    </li>
    <li class="nav-item">
        <a class="nav-link <?= ($active ?? '') === 'best-before-alerts' ? 'active' : '' ?>" href="<?= e(url('settings/best-before')) ?>">
            <i class="fa-solid fa-calendar-day me-1"></i>Best Before Alerts
        </a>
    </li>
    <li class="nav-item">
        <a class="nav-link <?= ($active ?? '') === 'reward-settings' ? 'active' : '' ?>" href="<?= e(url('settings/rewards')) ?>">
            <i class="fa-solid fa-star me-1"></i>Reward Points
        </a>
    </li>
    <li class="nav-item">
        <a class="nav-link <?= ($active ?? '') === 'printer' ? 'active' : '' ?>" href="<?= e(url('settings/printer')) ?>">
            <i class="fa-solid fa-print me-1"></i>Printer Settings
        </a>
    </li>
    <li class="nav-item">
        <a class="nav-link <?= ($active ?? '') === 'payment-methods' ? 'active' : '' ?>" href="<?= e(url('settings/payment-methods')) ?>">
            <i class="fa-solid fa-credit-card me-1"></i>Payment Methods
        </a>
    </li>
    <li class="nav-item">
        <a class="nav-link <?= ($active ?? '') === 'whatsapp' ? 'active' : '' ?>" href="<?= e(url('whatsapp/settings')) ?>">
            <i class="fa-brands fa-whatsapp me-1"></i>WhatsApp Cloud API
        </a>
    </li>

</ul>
