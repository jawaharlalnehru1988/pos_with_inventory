(function () {
    'use strict';

    var body = document.body;

    /* Top menu ------------------------------------------------------------- */

    var menuSearch = document.getElementById('menuSearch');
    var menuSearchEmpty = document.getElementById('menuSearchEmpty');
    var menuGroupStates = null;

    function setMenuGroupOpen(group, open) {
        var button = group.querySelector('.nav-group-title');
        var menu = group.querySelector('.dropdown-menu');
        if (!button || !menu) { return; }

        var isOpen = menu.classList.contains('show') || button.getAttribute('aria-expanded') === 'true';
        if (isOpen !== open) {
            if (window.bootstrap && window.bootstrap.Dropdown) {
                var instance = window.bootstrap.Dropdown.getOrCreateInstance(button, { autoClose: 'outside' });
                if (open) { instance.show(); } else { instance.hide(); }
            } else {
                group.classList.toggle('show', open);
            }
        }
        button.setAttribute('aria-expanded', open ? 'true' : 'false');
    }

    function applyMenuSearch() {
        if (!menuSearch) { return; }
        var query = menuSearch.value.trim().toLowerCase();
        var groups = document.querySelectorAll('.app-topmenu .nav-group');

        if (menuGroupStates === null) {
            menuGroupStates = [];
            groups.forEach(function (group) {
                var button = group.querySelector('.nav-group-title');
                var menu = group.querySelector('.dropdown-menu');
                menuGroupStates.push((menu && menu.classList.contains('show')) || (button && button.getAttribute('aria-expanded') === 'true'));
            });
        }

        var visibleGroups = 0;
        groups.forEach(function (group, index) {
            var title = group.querySelector('.nav-group-title');
            var groupText = title ? (title.textContent || '').toLowerCase() : '';
            var groupMatches = query !== '' && groupText.indexOf(query) !== -1;
            var groupVisible = false;

            group.querySelectorAll('.dropdown-item.nav-link').forEach(function (link) {
                var label = (link.getAttribute('data-menu-search') || link.textContent || '').toLowerCase();
                var match = query === '' || groupMatches || label.indexOf(query) !== -1;
                link.classList.toggle('d-none', !match);
                if (match) { groupVisible = true; }
            });

            group.classList.toggle('d-none', !groupVisible);
            if (groupVisible) { visibleGroups++; }
            if (query === '') {
                setMenuGroupOpen(group, menuGroupStates[index]);
            } else if (groupVisible) {
                setMenuGroupOpen(group, true);
            } else {
                setMenuGroupOpen(group, false);
            }
        });

        if (menuSearchEmpty) {
            menuSearchEmpty.classList.toggle('d-none', visibleGroups > 0);
        }
    }

    if (menuSearch) {
        menuSearch.addEventListener('input', applyMenuSearch);
    }

    /* Theme ---------------------------------------------------------------- */

    var themeToggle = document.getElementById('themeToggle');

    function applyTheme(theme) {
        document.documentElement.setAttribute('data-bs-theme', theme);
        try { localStorage.setItem('dfp-theme', theme); } catch (e) {}
        if (themeToggle) {
            themeToggle.innerHTML = theme === 'dark'
                ? '<i class="fa-solid fa-sun"></i>'
                : '<i class="fa-solid fa-moon"></i>';
        }
        if (window.POS_CHART) {
            renderCharts();
        }
    }

    var savedTheme = 'light';
    try { savedTheme = localStorage.getItem('dfp-theme') || 'light'; } catch (e) {}
    applyTheme(savedTheme);

    if (themeToggle) {
        themeToggle.addEventListener('click', function () {
            var current = document.documentElement.getAttribute('data-bs-theme') || 'light';
            applyTheme(current === 'dark' ? 'light' : 'dark');
        });
    }

    /* DataTables, Flatpickr and toasts ------------------------------------- */

    function initComponents() {
        function initDatepickers(root) {
            if (!window.flatpickr) { return; }
            var fields = root
                ? root.querySelectorAll('.datepicker:not(.flatpickr-input)')
                : document.querySelectorAll('.datepicker');
            window.flatpickr(fields, {
                dateFormat: 'Y-m-d',
                allowInput: true,
                changeMonth: true,
                changeYear: true
            });
        }

        function syncBatchAvailability() {
            document.querySelectorAll('tr').forEach(function (row) {
                var select = row.querySelector('.js-batch-select');
                var hint = row.querySelector('.js-available-qty');
                if (!select || !hint) { return; }
                var option = select.options[select.selectedIndex];
                var available = option && option.dataset.available !== undefined
                    ? Number(option.dataset.available)
                    : null;
                hint.textContent = available === null || isNaN(available)
                    ? '-'
                    : available.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
                var qty = row.querySelector('input[name$="[quantity]"]');
                if (qty && available !== null && !isNaN(available)) {
                    qty.max = String(available);
                }
            });
        }

        function syncAdjustmentBatches() {
            var product = document.getElementById('adjustProduct');
            var batch = document.getElementById('adjustBatch');
            if (!product || !batch) { return; }
            var productId = product.value;
            var selectedBatch = batch.value;
            var available = null;
            Array.prototype.forEach.call(batch.options, function (option) {
                if (!option.value) { return; }
                var show = !productId || option.dataset.product === productId;
                option.hidden = !show;
                option.disabled = !show;
                if (show && option.value === selectedBatch && option.dataset.available !== undefined) {
                    available = Number(option.dataset.available);
                }
            });
            if (selectedBatch && available === null) {
                batch.value = '';
                selectedBatch = '';
            }
            var hint = document.getElementById('adjustBatchHint');
            var qty = document.getElementById('adjustQuantity');
            var type = document.querySelector('select[name="adjustment_type"]');
            if (hint) {
                hint.textContent = available === null
                    ? 'Available quantity is shown on each batch.'
                    : 'Available in this batch: ' + available.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
            }
            if (qty) {
                if (type && type.value === 'deduct' && available !== null) {
                    qty.max = String(available);
                } else {
                    qty.removeAttribute('max');
                }
            }
        }

        if (window.DataTable) {
            document.querySelectorAll('table.datatable').forEach(function (table) {
                if (table.dataset.dtReady === '1') { return; }
                // Server-rendered fallback rows use a single colspan cell. DataTables
                // pads those rows with empty cells and then warns about missing column
                // data, so let DataTables render its own empty-state message instead.
                Array.prototype.slice.call(table.tBodies[0] ? table.tBodies[0].rows : []).forEach(function (row) {
                    if (row.cells.length === 1 && row.cells[0].colSpan > 1) {
                        row.parentNode.removeChild(row);
                    }
                });
                table.dataset.dtReady = '1';
                new window.DataTable(table, {
                    pageLength: 25,
                    order: [],
                    autoWidth: false,
                    language: {
                        search: '',
                        searchPlaceholder: 'Search records...',
                        lengthMenu: 'Show _MENU_ entries',
                        info: 'Showing _START_ to _END_ of _TOTAL_ entries',
                        emptyTable: 'No records found.'
                    }
                });
            });
        }

        initDatepickers(null);

        document.querySelectorAll('[data-add-row-target]').forEach(function (button) {
            button.addEventListener('click', function () {
                var target = document.querySelector(button.dataset.addRowTarget);
                var template = document.getElementById(button.dataset.template);
                if (!target || !template) { return; }
                var index = Date.now().toString(36) + Math.floor(Math.random() * 1000).toString(36);
                target.insertAdjacentHTML('beforeend', template.innerHTML.replace(/__INDEX__/g, index));
                var addedRow = target.lastElementChild;
                if (addedRow && typeof CustomEvent === 'function') {
                    target.dispatchEvent(new CustomEvent('row:added', {
                        bubbles: true,
                        detail: { row: addedRow }
                    }));
                }
                initDatepickers(target);
                syncBatchAvailability();
            });
        });

        document.addEventListener('change', function (event) {
            if (event.target.matches('.js-batch-select')) {
                syncBatchAvailability();
            }
            if (event.target.matches('#adjustProduct, #adjustBatch, select[name="adjustment_type"]')) {
                syncAdjustmentBatches();
            }
        });
        syncBatchAvailability();
        syncAdjustmentBatches();

        document.addEventListener('click', function (event) {
            var remove = event.target.closest('[data-remove-row]');
            if (!remove) { return; }
            var row = remove.closest('tr');
            if (row) { row.remove(); }
        });

        function syncBarcodeMode() {
            var selected = document.querySelector('input[name="barcode_mode"]:checked');
            var isCustom = !!selected && selected.value === 'custom';
            var wrap = document.getElementById('barcodeCustomWrap');
            var hint = document.getElementById('barcodeAutoHint');
            var input = document.getElementById('barcodeCustom');
            if (wrap) { wrap.style.display = isCustom ? '' : 'none'; }
            if (hint) { hint.style.display = isCustom ? 'none' : ''; }
            if (input) {
                input.disabled = !isCustom;
                input.required = isCustom;
            }
        }

        var barcodeModeInputs = document.querySelectorAll('input[name="barcode_mode"]');
        if (barcodeModeInputs.length) {
            barcodeModeInputs.forEach(function (input) {
                input.addEventListener('change', syncBarcodeMode);
            });
            syncBarcodeMode();
        }

        function syncBarcodeTarget() {
            var select = document.getElementById('barcodeTarget');
            var preview = document.getElementById('barcodeCurrent');
            if (!select || !preview) { return; }
            var option = select.options[select.selectedIndex];
            var current = option ? (option.getAttribute('data-current') || '') : '';
            if (!option || !option.value) {
                preview.textContent = 'Select a target to see its current barcode.';
            } else if (current !== '') {
                preview.textContent = 'Current barcode: ' + current;
            } else {
                preview.textContent = 'No barcode assigned to this target yet.';
            }
        }

        var barcodeTarget = document.getElementById('barcodeTarget');
        if (barcodeTarget) {
            barcodeTarget.addEventListener('change', syncBarcodeTarget);
            syncBarcodeTarget();
        }

        function setupProductUnitDefaults() {
            var baseUnit = document.querySelector('form select[name="base_unit_id"]');
            var purchaseInput = document.querySelector('form input[name="purchase_price"]');
            var retailInput = document.querySelector('form input[name="retail_price"]');
            var mrpInput = document.querySelector('form input[name="mrp"]');
            var manualInput = document.querySelector('form input[name="retail_price_manual"]');
            var rowsBody = document.getElementById('unitRowsBody');
            if (!baseUnit || !purchaseInput || !retailInput || !rowsBody) { return; }
            var previousPurchase = numberValue(purchaseInput);

            function numberValue(input) {
                var value = parseFloat(input ? input.value : '0');
                return isFinite(value) ? value : 0;
            }

            function roundMoney(value) {
                return Math.round((Math.max(0, value) + Number.EPSILON) * 100) / 100;
            }

            function roundRupee(value) {
                return Math.round(Math.max(0, value)).toFixed(2);
            }

            function hikePercent() {
                var field = document.getElementById('retailHikePercent');
                var value = parseFloat(field ? field.value : '25');
                if (!isFinite(value)) { value = 25; }
                return Math.max(0, Math.min(1000, value));
            }

            function packSellingPrice(retail, grams) {
                var hundred = roundMoney(retail / 10);
                var price;
                switch (Math.round(grams)) {
                    case 20: price = retail / 50 + 5; break;
                    case 25: price = Math.round(retail / 40 + 5); break;
                    case 50: price = retail / 20 + 5; break;
                    case 100: price = hundred; break;
                    case 250: price = (hundred - 2) * 2.5; break;
                    case 500: price = (hundred - 6) * 5; break;
                    case 1000: price = retail - (retail * 0.06); break;
                    default: price = retail * grams / 1000; break;
                }
                return Math.round(price).toFixed(2);
            }

            function recalcBasePrices() {
                var retail = roundRupee(numberValue(purchaseInput) * (1 + hikePercent() / 100));
                retailInput.value = retail;
                if (mrpInput) { mrpInput.value = retail; }
                if (manualInput) { manualInput.value = '0'; }
            }

            function retailChanged() {
                if (manualInput) { manualInput.value = '1'; }
                if (mrpInput) { mrpInput.value = roundRupee(numberValue(retailInput)); }
                rowsBody.querySelectorAll('.repeat-row').forEach(function (row) {
                    var sellInput = field(row, 'selling_price');
                    if (sellInput) { sellInput.removeAttribute('data-manual'); }
                });
                recalcAll();
            }

            function grams(select) {
                if (!select || !select.value) { return 0; }
                var option = select.options[select.selectedIndex];
                var value = option ? parseFloat(option.getAttribute('data-conversion-to-base') || '0') : 0;
                return isFinite(value) && value > 0 ? value : 0;
            }

            function field(row, suffix) {
                return row ? row.querySelector('[name$="[' + suffix + ']"]') : null;
            }

            function markManual(input) {
                if (input) { input.setAttribute('data-manual', '1'); }
            }

            function clearManual(row) {
                ['conversion_factor', 'purchase_price', 'selling_price'].forEach(function (name) {
                    var input = field(row, name);
                    if (input) { input.removeAttribute('data-manual'); }
                });
            }

            function recalcRow(row) {
                if (!row) { return; }
                var unitSelect = field(row, 'unit_id');
                var factor = grams(baseUnit) > 0 && grams(unitSelect) > 0
                    ? grams(unitSelect) / grams(baseUnit)
                    : 0;
                if (factor <= 0) { return; }

                var values = {
                    conversion_factor: factor.toFixed(6),
                    purchase_price: (numberValue(purchaseInput) * factor).toFixed(2),
                    selling_price: packSellingPrice(numberValue(retailInput), grams(unitSelect))
                };
                Object.keys(values).forEach(function (name) {
                    var input = field(row, name);
                    if (input && input.getAttribute('data-manual') !== '1') {
                        input.value = values[name];
                    }
                });
            }

            function recalcAll() {
                rowsBody.querySelectorAll('.repeat-row').forEach(recalcRow);
            }

            rowsBody.addEventListener('row:added', function (event) {
                recalcRow(event.detail && event.detail.row ? event.detail.row : rowsBody.lastElementChild);
            });
            rowsBody.addEventListener('input', function (event) {
                if (event.target.matches('[name$="[conversion_factor]"], [name$="[purchase_price]"], [name$="[selling_price]"]')) {
                    markManual(event.target);
                }
            });
            rowsBody.addEventListener('change', function (event) {
                var row = event.target.closest('.repeat-row');
                if (event.target.matches('[name$="[unit_id]"]')) {
                    clearManual(row);
                    recalcRow(row);
                } else {
                    markManual(event.target);
                }
            });
            baseUnit.addEventListener('change', recalcAll);
            function retailIsManual() {
                return !!manualInput && manualInput.value === '1';
            }
            function syncMrpToRetail() {
                if (mrpInput) { mrpInput.value = roundRupee(numberValue(retailInput)); }
            }
            function purchaseChanged() {
                var currentPurchase = numberValue(purchaseInput);
                var increased = currentPurchase > previousPurchase + 0.005;
                previousPurchase = currentPurchase;
                if (increased || !retailIsManual()) {
                    recalcBasePrices();
                } else {
                    syncMrpToRetail();
                }
                recalcAll();
            }
            purchaseInput.addEventListener('change', purchaseChanged);
            purchaseInput.addEventListener('input', purchaseChanged);
            retailInput.addEventListener('change', retailChanged);
            retailInput.addEventListener('input', retailChanged);
            if (retailIsManual()) {
                syncMrpToRetail();
                recalcAll();
            } else {
                recalcBasePrices();
                recalcAll();
            }
        }
        setupProductUnitDefaults();

        var applyBarcodeCopies = document.getElementById('applyBarcodeCopies');
        if (applyBarcodeCopies) {
            applyBarcodeCopies.addEventListener('click', function () {
                var source = document.getElementById('barcodeBulkCopies');
                var value = source ? parseInt(source.value, 10) : 1;
                if (!isFinite(value) || value < 1) { value = 1; }
                if (value > 50) { value = 50; }
                if (source) { source.value = value; }
                document.querySelectorAll('.barcode-copies').forEach(function (input) {
                    if (!input.disabled) { input.value = value; }
                });
            });
        }

        function postBarcodeAction(url, fields) {
            if (!url) { return; }
            var tokenField = document.querySelector('#barcodeListForm input[name="csrf_token"]');
            var form = document.createElement('form');
            form.method = 'post';
            form.action = url;
            form.style.display = 'none';
            Object.keys(fields).forEach(function (name) {
                var input = document.createElement('input');
                input.type = 'hidden';
                input.name = name;
                input.value = fields[name] === null || fields[name] === undefined ? '' : String(fields[name]);
                form.appendChild(input);
            });
            var token = document.createElement('input');
            token.type = 'hidden';
            token.name = 'csrf_token';
            token.value = tokenField ? tokenField.value : '';
            form.appendChild(token);
            document.body.appendChild(form);
            form.submit();
        }

        document.addEventListener('click', function (event) {
            var saveButton = event.target.closest('[data-barcode-save]');
            if (saveButton) {
                var row = saveButton.closest('tr');
                var barcodeInput = row ? row.querySelector('.barcode-inline-input') : null;
                var mode = saveButton.getAttribute('data-barcode-save') === 'auto' ? 'auto' : 'custom';
                var target = saveButton.getAttribute('data-target') || (barcodeInput ? barcodeInput.getAttribute('data-target') : '');
                if (!target) { return; }
                postBarcodeAction(saveButton.getAttribute('data-url'), {
                    target: target,
                    barcode_mode: mode,
                    barcode: mode === 'auto' ? '' : (barcodeInput ? barcodeInput.value.trim() : '')
                });
                return;
            }
            var bulkButton = event.target.closest('#generateMissingUnitBarcodes');
            if (bulkButton) {
                postBarcodeAction(bulkButton.getAttribute('data-url'), {});
            }
        });

        document.querySelectorAll('form[data-confirm]').forEach(function (form) {
            form.addEventListener('submit', function (event) {
                if (!window.confirm(form.dataset.confirm || 'Are you sure?')) {
                    event.preventDefault();
                }
            });
        });

        document.querySelectorAll('[data-confirm]:not(form)').forEach(function (button) {
            button.addEventListener('click', function (event) {
                if (!window.confirm(button.dataset.confirm || 'Are you sure?')) {
                    event.preventDefault();
                }
            });
        });

        var selectAllBarcodes = document.getElementById('selectAllBarcodes');
        if (selectAllBarcodes) {
            selectAllBarcodes.addEventListener('change', function () {
                document.querySelectorAll('.barcode-check').forEach(function (checkbox) {
                    if (!checkbox.disabled) { checkbox.checked = selectAllBarcodes.checked; }
                });
            });
        }

        document.querySelectorAll('[data-toast]').forEach(function (button) {
            button.addEventListener('click', function () {
                var host = document.getElementById('toastHost');
                if (!host) {
                    host = document.createElement('div');
                    host.id = 'toastHost';
                    host.className = 'toast-container position-fixed bottom-0 end-0 p-3';
                    body.appendChild(host);
                }
                var type = button.dataset.toastType || 'success';
                var toast = document.createElement('div');
                toast.className = 'toast align-items-center text-bg-' + type + ' border-0';
                toast.setAttribute('role', 'status');
                toast.innerHTML = '<div class="d-flex"><div class="toast-body">'
                    + String(button.dataset.toast).replace(/[<>&]/g, '')
                    + '</div><button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast"></button></div>';
                host.appendChild(toast);
                if (window.bootstrap) {
                    new window.bootstrap.Toast(toast, { delay: 3000 }).show();
                }
                toast.addEventListener('hidden.bs.toast', function () { toast.remove(); });
            });
        });
    }

    /* Dashboard charts ----------------------------------------------------- */

    function renderCharts() {
        var data = window.POS_CHART;
        if (!data || typeof window.Chart === 'undefined') { return; }

        var dark = document.documentElement.getAttribute('data-bs-theme') === 'dark';
        var textColor = dark ? '#9ca3af' : '#6b7280';
        var gridColor = dark ? 'rgba(255,255,255,.08)' : 'rgba(15,23,42,.07)';

        var salesCanvas = document.getElementById('salesChart');
        if (salesCanvas && !salesCanvas.dataset.chartReady) {
            salesCanvas.dataset.chartReady = '1';
            new window.Chart(salesCanvas, {
                type: 'line',
                data: {
                    labels: data.labels || [],
                    datasets: [{
                        label: 'Sales',
                        data: data.amounts || [],
                        borderColor: '#c47a2c',
                        backgroundColor: 'rgba(196,122,44,.16)',
                        fill: true,
                        tension: .35,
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
                        y: { ticks: { color: textColor, font: { size: 10 }, callback: function (v) { return 'Rs ' + v; } }, grid: { color: gridColor } }
                    }
                }
            });
        }

        var mixCanvas = document.getElementById('mixChart');
        if (mixCanvas && !mixCanvas.dataset.chartReady) {
            mixCanvas.dataset.chartReady = '1';
            new window.Chart(mixCanvas, {
                type: 'doughnut',
                data: {
                    labels: ['Retail', 'Wholesale'],
                    datasets: [{
                        data: data.mix || [0, 0],
                        backgroundColor: ['#8a4b18', '#e0a458'],
                        borderWidth: 0
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    cutout: '66%',
                    plugins: { legend: { labels: { color: textColor, boxWidth: 12, font: { size: 11 } } } }
                }
            });
        }
    }

    /* Keyboard shortcuts --------------------------------------------------- */

    document.addEventListener('keydown', function (event) {
        if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'k') {
            var search = menuSearch || document.querySelector('.dt-search input, #globalSearch, input[type="search"]');
            if (search) {
                event.preventDefault();
                search.focus();
            }
        }

        if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 's') {
            var saveTarget = document.querySelector('[data-shortcut-save]');
            if (saveTarget) {
                event.preventDefault();
                saveTarget.requestSubmit ? saveTarget.requestSubmit() : saveTarget.submit();
            }
        }

        if (event.key === 'Escape' && menuSearch && document.activeElement === menuSearch && menuSearch.value !== '') {
            menuSearch.value = '';
            applyMenuSearch();
            return;
        }

        if (event.key === 'Escape') {
            closeMobileSidebar();
        }
    });

    document.addEventListener('DOMContentLoaded', function () {
        initComponents();
        applyMenuSearch();
        renderCharts();
    });
})();
