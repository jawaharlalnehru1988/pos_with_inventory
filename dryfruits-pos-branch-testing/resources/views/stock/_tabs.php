<?php $activeTab = $activeTab ?? ''; ?>
<ul class="nav nav-pills nav-fill gap-1 mb-3 small">
    <li class="nav-item"><a class="nav-link <?= $activeTab === 'summary' ? 'active' : '' ?>" href="<?= e(url('stock')) ?>">Summary</a></li>
    <li class="nav-item"><a class="nav-link <?= $activeTab === 'opening' ? 'active' : '' ?>" href="<?= e(url('stock/opening')) ?>">Opening</a></li>
    <li class="nav-item"><a class="nav-link <?= $activeTab === 'adjustments' ? 'active' : '' ?>" href="<?= e(url('stock/adjustments')) ?>">Adjustments</a></li>
    <li class="nav-item"><a class="nav-link <?= $activeTab === 'packing' ? 'active' : '' ?>" href="<?= e(url('stock/packing')) ?>">Packing</a></li>
    <li class="nav-item"><a class="nav-link <?= $activeTab === 'wastage' ? 'active' : '' ?>" href="<?= e(url('stock/wastage')) ?>">Wastage</a></li>
    <li class="nav-item"><a class="nav-link <?= $activeTab === 'transfers' ? 'active' : '' ?>" href="<?= e(url('stock/transfers')) ?>">Transfers</a></li>
    <li class="nav-item"><a class="nav-link <?= $activeTab === 'batches' ? 'active' : '' ?>" href="<?= e(url('stock/batches')) ?>">Batches</a></li>
    <li class="nav-item"><a class="nav-link <?= $activeTab === 'movements' ? 'active' : '' ?>" href="<?= e(url('stock/movements')) ?>">Movements</a></li>
</ul>
