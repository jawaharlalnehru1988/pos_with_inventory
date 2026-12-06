(function () {
    'use strict';

    document.addEventListener('DOMContentLoaded', function () {
        var configNode = document.getElementById('quickItemConfig');
        if (!configNode) { return; }

        var config;
        try {
            config = JSON.parse(configNode.textContent || '{}');
        } catch (error) {
            return;
        }

        var form = document.getElementById(config.source === 'sales' ? 'posForm' : 'purchaseForm');
        var modal = document.getElementById(config.modalId);
        var modalForm = modal ? modal.querySelector('form') : null;
        if (!form || !modal || !modalForm) { return; }

        var searchTimers = new WeakMap();
        var searchItems = new WeakMap();
        var searchSequences = new WeakMap();
        var activeSuggestion = new WeakMap();
        var activeRow = null;
        var unitRowTemplate = '';
        var tierRowTemplate = '';
        var quickPreviousPurchase = 0;

        var initialUnitRow = document.querySelector('#quickItemUnits [data-quick-row]');
        var initialTierRow = document.querySelector('#quickItemTiers [data-quick-row]');
        if (initialUnitRow) { unitRowTemplate = initialUnitRow.outerHTML; }
        if (initialTierRow) { tierRowTemplate = initialTierRow.outerHTML; }

        function num(value) {
            var n = parseFloat(value);
            return isFinite(n) ? n : 0;
        }

        function money(value) {
            return (Math.round(num(value) * 100) / 100).toFixed(2);
        }

        function roundRupee(value) {
            return Math.round(Math.max(0, num(value))).toFixed(2);
        }

        function hikePercent() {
            var field = document.getElementById('quickRetailHikePercent');
            var value = parseFloat(field ? field.value : '25');
            if (!isFinite(value)) { value = 25; }
            return Math.max(0, Math.min(1000, value));
        }

        function packSellingPrice(retail, grams) {
            var hundred = num(money(num(retail) / 10));
            var price;
            switch (Math.round(grams)) {
                case 20: price = num(retail) / 50 + 5; break;
                case 25: price = num(retail) / 40 + 5; break;
                case 50: price = num(retail) / 20 + 5; break;
                case 100: price = hundred; break;
                case 250: price = (hundred - 2) * 2.5; break;
                case 500: price = (hundred - 6) * 5; break;
                case 1000: price = num(retail) - (num(retail) * 0.06); break;
                default: price = num(retail) * grams / 1000; break;
            }
            return money(Math.max(0, Math.round(price)));
        }

        function recalcQuickBasePrices() {
            var purchaseField = document.getElementById('quickItemPurchasePrice');
            var manualField = document.getElementById('quickItemRetailManual');
            if (manualField && manualField.value === '1') {
                var keptRetail = roundRupee(num((document.getElementById('quickItemRetailPrice') || {}).value));
                setField('quickItemMrp', keptRetail);
                return keptRetail;
            }
            var retail = roundRupee(num(purchaseField ? purchaseField.value : 0) * (1 + hikePercent() / 100));
            setField('quickItemRetailPrice', retail);
            setField('quickItemMrp', retail);
            setField('quickItemRetailManual', '0');
            return retail;
        }

        function applyQuickCostIncrease(purchase) {
            var retail = roundRupee(num(purchase) * (1 + hikePercent() / 100));
            setField('quickItemRetailPrice', retail);
            setField('quickItemMrp', retail);
            setField('quickItemRetailManual', '0');
            return retail;
        }

        function quickRetailChanged() {
            setField('quickItemRetailManual', '1');
            setField('quickItemMrp', roundRupee(num((document.getElementById('quickItemRetailPrice') || {}).value)));
        }

        function quickUnitField(row, name) {
            return row ? row.querySelector('[name$="[' + name + ']"]') : null;
        }

        function quickGrams(select) {
            if (!select || !select.value) { return 0; }
            var option = select.options[select.selectedIndex];
            var value = option ? parseFloat(option.getAttribute('data-conversion-to-base') || '0') : 0;
            return isFinite(value) && value > 0 ? value : 0;
        }

        function markQuickManual(input) {
            if (input) { input.setAttribute('data-manual', '1'); }
        }

        function clearQuickManual(row) {
            ['conversion_factor', 'purchase_price', 'selling_price'].forEach(function (name) {
                var input = quickUnitField(row, name);
                if (input) { input.removeAttribute('data-manual'); }
            });
        }

        function recalcQuickUnit(row) {
            if (!row) { return; }
            var baseUnit = document.getElementById('quickItemUnit');
            var unitSelect = quickUnitField(row, 'unit_id');
            var baseGrams = quickGrams(baseUnit);
            var unitGrams = quickGrams(unitSelect);
            if (baseGrams <= 0 || unitGrams <= 0) { return; }
            var factor = unitGrams / baseGrams;
            var retailField = document.getElementById('quickItemRetailPrice');
            var values = {
                conversion_factor: factor.toFixed(6),
                purchase_price: money(num((document.getElementById('quickItemPurchasePrice') || {}).value) * factor),
                selling_price: packSellingPrice(retailField ? retailField.value : 0, unitGrams)
            };
            Object.keys(values).forEach(function (name) {
                var input = quickUnitField(row, name);
                if (input && input.getAttribute('data-manual') !== '1') {
                    input.value = values[name];
                }
            });
        }

        function recalcAllQuickUnits() {
            var container = document.getElementById('quickItemUnits');
            if (!container) { return; }
            Array.prototype.forEach.call(container.querySelectorAll('[data-quick-row]'), recalcQuickUnit);
        }

        function findRow(element) {
            return element ? element.closest('tr') : null;
        }

        function productSelect(row) {
            return row ? row.querySelector('.p-product, .pos-product') : null;
        }

        function unitSelect(row) {
            return row ? row.querySelector('.p-unit, .pos-unit') : null;
        }

        function priceInput(row) {
            return row ? row.querySelector('.p-price, .pos-price') : null;
        }

        function csrfToken() {
            var input = form.querySelector('input[name="csrf_token"]');
            return input ? input.value : '';
        }

        function customerId() {
            var input = document.getElementById('posCustomerId');
            return input ? parseInt(input.value, 10) || 0 : 0;
        }

        function saleType() {
            var input = form.querySelector('input[name="sale_type"]');
            return input && input.value === 'wholesale' ? 'wholesale' : 'retail';
        }

        function fetchJson(url, options) {
            return fetch(url, Object.assign({ credentials: 'same-origin' }, options || {}))
                .then(function (response) {
                    if (response.status === 419) {
                        throw new Error('Session expired. Refresh the page and try again.');
                    }
                    if (!response.ok) {
                        throw new Error('Could not reach the item service. Please try again.');
                    }
                    return response.json();
                });
        }

        function dispatchChange(element) {
            if (element) { element.dispatchEvent(new Event('change', { bubbles: true })); }
        }

        function dispatchInput(element) {
            if (element) { element.dispatchEvent(new Event('input', { bubbles: true })); }
        }

        function showModal() {
            if (window.bootstrap && window.bootstrap.Modal) {
                window.bootstrap.Modal.getOrCreateInstance(modal).show();
            } else {
                modal.classList.add('show');
                modal.style.display = 'block';
            }
            var name = modalForm.querySelector('#quickItemName');
            if (name) { setTimeout(function () { name.focus(); }, 80); }
        }

        function hideModal() {
            if (window.bootstrap && window.bootstrap.Modal) {
                window.bootstrap.Modal.getOrCreateInstance(modal).hide();
            } else {
                modal.classList.remove('show');
                modal.style.display = 'none';
            }
        }

        function toast(message, isError) {
            var node = document.getElementById('quickItemToast');
            if (!node) { return; }
            var body = node.querySelector('.toast-body');
            if (body) { body.textContent = message; }
            node.classList.remove('text-bg-success', 'text-bg-danger');
            node.classList.add(isError ? 'text-bg-danger' : 'text-bg-success');
            if (window.bootstrap && window.bootstrap.Toast) {
                window.bootstrap.Toast.getOrCreateInstance(node, { delay: 3500 }).show();
            } else {
                node.style.display = 'block';
            }
        }

        function statusMessage(message, isError) {
            var nodes = [
                document.getElementById('purchaseQuickItemStatus'),
                document.getElementById('posQuickItemStatus')
            ];
            nodes.forEach(function (node) {
                if (!node) { return; }
                node.textContent = message || '';
                node.className = 'small ms-2 ' + (isError ? 'text-danger' : 'text-success');
            });
        }

        function showErrors(messages) {
            var box = document.getElementById('quickItemErrors');
            if (!box) { return; }
            box.innerHTML = '';
            var list = Array.isArray(messages) ? messages : [messages];
            list.forEach(function (message) {
                var line = document.createElement('div');
                line.textContent = String(message);
                box.appendChild(line);
            });
            box.classList.remove('d-none');
        }

        function clearErrors() {
            var box = document.getElementById('quickItemErrors');
            if (box) {
                box.textContent = '';
                box.classList.add('d-none');
            }
        }

        function productLabel(item) {
            var name = String(item.name || '');
            var sku = String(item.sku || '');
            return name + (sku ? ' (' + sku + ')' : '');
        }

        function setOptionData(option, item) {
            option.textContent = productLabel(item);
            var id = String(item.product_id || item.id || '');
            var values = {
                'data-price': item.purchase_price || item.price || '0',
                'data-purchase-price': item.purchase_price || item.price || '0',
                'data-retail-price': item.retail_price || '0',
                'data-wholesale-price': item.wholesale_price || '0',
                'data-price-r': item.retail_price || '0',
                'data-price-w': item.wholesale_price || '0',
                'data-gst': item.effective_gst || item.gst_percent || '0',
                'data-stock': item.stock_qty || '0',
                'data-disc': item.discount_percent || '0',
                'data-unit-id': String(item.unit_id || ''),
                'data-category-id': String(item.category_id || 0),
                'data-category-name': item.category_name || '',
                'data-category-discount': item.category_discount_percent || '0',
                'data-item-discount': item.item_discount_percent || item.discount_percent || '0',
                'data-conversion': item.conversion_factor || '1.000000',
                'data-packed-counts': item.packed_packages ? JSON.stringify(item.packed_packages) : '{}',
                'data-sku': item.sku || '',
                'data-barcode': item.barcode || ''
            };
            if (Array.isArray(item.units) && item.units.length) {
                option.setAttribute('data-units', JSON.stringify(item.units));
            }
            Object.keys(values).forEach(function (key) {
                option.setAttribute(key, String(values[key]));
            });
            return option;
        }

        function ensureOption(select, item) {
            if (!select) { return null; }
            var id = String(item.product_id || item.id || '');
            var options = Array.prototype.slice.call(select.options);
            var option = options.filter(function (candidate) { return candidate.value === id; })[0];
            if (!option) {
                option = document.createElement('option');
                option.value = id;
                select.appendChild(option);
            }
            return setOptionData(option, item);
        }

        function addOptionEverywhere(item) {
            var selects = Array.prototype.slice.call(form.querySelectorAll('.p-product, .pos-product'));
            ['purchaseItemTemplate', 'posItemTemplate'].forEach(function (templateId) {
                var template = document.getElementById(templateId);
                var select = template && template.content ? template.content.querySelector('.p-product, .pos-product') : null;
                if (select) { selects.push(select); }
            });
            selects.forEach(function (select) { ensureOption(select, item); });
        }

        function rebuildUnits(row, item, preferredUnitId) {
            var select = unitSelect(row);
            if (!select) { return; }
            var fallbackSalePrice = item.default_price !== undefined && item.default_price !== null && config.source === 'sales'
                ? item.default_price
                : item.retail_price;
            var units = Array.isArray(item.units) && item.units.length ? item.units : [{
                unit_id: item.unit_id,
                unit_name: item.unit_name || 'Base unit',
                unit_symbol: item.unit_symbol || '',
                conversion_factor: item.conversion_factor || '1.000000',
                purchase_price: item.purchase_price || item.price || '0',
                selling_price: fallbackSalePrice || '0',
                wholesale_price: fallbackSalePrice || item.wholesale_price || '0',
                barcode: item.matched_barcode || item.barcode || ''
            }];

            select.innerHTML = '';
            units.forEach(function (unit) {
                var option = document.createElement('option');
                option.value = String(unit.unit_id);
                option.textContent = String(unit.unit_name || unit.unit_symbol || 'Unit')
                    + (Number(unit.conversion_factor) !== 1 ? ' (' + unit.conversion_factor + ')' : '');
                var availablePacks = num(unit.available_packs || 0);
                if (availablePacks > 0) {
                    option.textContent += ' - ' + availablePacks.toFixed(2) + ' packs ready';
                }
                option.setAttribute('data-conversion', String(unit.conversion_factor || '1.000000'));
                option.setAttribute('data-packs', String(availablePacks));
                option.setAttribute('data-purchase-price', String(unit.purchase_price || '0'));
                option.setAttribute('data-selling-price', String(unit.selling_price || '0'));
                option.setAttribute('data-wholesale-price', String(unit.wholesale_price || '0'));
                option.setAttribute('data-barcode', String(unit.barcode || ''));
                select.appendChild(option);
            });

            var wanted = String(preferredUnitId || item.unit_id || '');
            var exists = Array.prototype.some.call(select.options, function (option) { return option.value === wanted; });
            select.value = exists ? wanted : String(units[0].unit_id || '');
        }

        function selectedUnitDetail(row) {
            var select = unitSelect(row);
            if (!select || select.selectedIndex < 0) { return null; }
            var option = select.options[select.selectedIndex];
            if (!option) { return null; }
            return {
                unit_id: parseInt(option.value, 10) || 0,
                conversion_factor: num(option.getAttribute('data-conversion')) || 1,
                purchase_price: option.getAttribute('data-purchase-price') || '0',
                selling_price: option.getAttribute('data-selling-price') || '0',
                wholesale_price: option.getAttribute('data-wholesale-price') || '0',
                barcode: option.getAttribute('data-barcode') || ''
            };
        }

        function effectivePrice(item, unit, quantity) {
            var unitId = unit ? unit.unit_id : 0;
            if (config.source === 'purchase') {
                return unit && num(unit.purchase_price) > 0
                    ? unit.purchase_price
                    : (item.purchase_price || item.price || '0');
            }
            if (saleType() === 'wholesale') {
                var tiers = (item.tiers || []).filter(function (tier) {
                    return parseInt(tier.unit_id, 10) === unitId && num(tier.min_qty) <= quantity;
                }).sort(function (a, b) { return num(b.min_qty) - num(a.min_qty); });
                if (tiers.length) { return tiers[0].price; }
                return unit && num(unit.wholesale_price) > 0
                    ? unit.wholesale_price
                    : (item.wholesale_price || item.default_price || '0');
            }
            return unit && num(unit.selling_price) > 0
                ? unit.selling_price
                : (item.retail_price || item.default_price || item.price || '0');
        }

        function refreshPrice(row, item) {
            var input = priceInput(row);
            if (!input || !item) { return; }
            if (input.dataset.autoPrice === '0') { return; }
            var unit = selectedUnitDetail(row);
            var qtyInput = row ? row.querySelector('.p-qty, .pos-qty') : null;
            var quantity = qtyInput ? num(qtyInput.value) : 1;
            input.value = money(effectivePrice(item, unit, quantity));
            input.dataset.autoPrice = '1';
            dispatchInput(input);
        }

        function syncPurchaseDetails(row, item) {
            if (!row || !item) { return; }
            var fields = [
                ['.p-sku', item.sku],
                ['.p-barcode', item.barcode],
                ['.p-hsn', item.hsn_code]
            ];
            fields.forEach(function (pair) {
                var input = row.querySelector(pair[0]);
                if (input) { input.value = pair[1] === undefined || pair[1] === null ? '' : String(pair[1]); }
            });

            var gstValue = String(item.effective_gst || item.gst_percent || '0');
            var gstRate = num(gstValue);
            Array.prototype.forEach.call(row.querySelectorAll('.p-gst, .pos-gst'), function (gst) {
                var option = Array.prototype.filter.call(gst.options, function (candidate) {
                    return Math.abs(num(candidate.value) - gstRate) < 0.000001;
                })[0];
                if (!option && gstRate > 0) {
                    option = document.createElement('option');
                    option.value = gstValue;
                    option.textContent = gstValue + '%';
                    gst.appendChild(option);
                }
                gst.value = option ? option.value : '0';
                dispatchChange(gst);
            });

            var modeSelect = row.querySelector('.p-mode, .pos-mode');
            if (modeSelect) {
                var requestedMode = item.price_inclusive;
                var defaultMode = config.source === 'purchase' ? '0' : (gstRate > 0 ? '1' : '0');
                var mode = String(requestedMode) === '0' || requestedMode === 0
                    ? '0'
                    : (String(requestedMode) === '1' || requestedMode === 1 ? '1' : defaultMode);
                if (modeSelect.value !== mode) {
                    modeSelect.value = mode;
                    dispatchChange(modeSelect);
                }
            }
        }

        function clearSelection(row) {
            if (!row) { return; }
            var select = productSelect(row);
            if (select) {
                select.value = '';
                dispatchChange(select);
            }
            row._itemDetail = null;
            var clearedPrice = priceInput(row);
            if (clearedPrice) { clearedPrice.dataset.autoPrice = '1'; }
            ['.p-sku', '.p-barcode', '.p-hsn'].forEach(function (selector) {
                var input = row.querySelector(selector);
                if (input) { input.value = ''; }
            });
        }

        function applyDetail(row, item, preferredUnitId) {
            if (!row || !item) { return; }
            var select = productSelect(row);
            if (!select) { return; }
            addOptionEverywhere(item);
            ensureOption(select, item);
            select.value = String(item.product_id || item.id || '');
            row._itemDetail = item;
            var detailPrice = priceInput(row);
            if (detailPrice) { detailPrice.dataset.autoPrice = '1'; }
            rebuildUnits(row, item, preferredUnitId);
            refreshPrice(row, item);
            syncPurchaseDetails(row, item);

            var discount = row.querySelector('.p-disc, .pos-disc');
            if (discount) {
                discount.value = String(config.source === 'purchase' ? '0' : (item.discount_percent || '0'));
                dispatchInput(discount);
            }
            var search = row.querySelector('.bill-product-search');
            if (search) { search.value = productLabel(item); }
            hideSuggestions(search);
            dispatchChange(select);
            var unit = unitSelect(row);
            if (unit) { dispatchChange(unit); }
            var qty = row.querySelector('.p-qty, .pos-qty');
            if (qty && document.activeElement !== qty) {
                qty.focus();
                qty.select();
            }
        }

        function suggestionsBox(input) {
            var field = input ? input.closest('.bill-product-field') : null;
            return field ? field.querySelector('.bill-product-suggestions') : null;
        }

        function hideSuggestions(input) {
            var box = suggestionsBox(input);
            if (box) {
                box.hidden = true;
                box.innerHTML = '';
            }
            if (input) { activeSuggestion.set(input, -1); }
        }

        function highlightSuggestion(box, index) {
            var buttons = Array.prototype.slice.call(box.querySelectorAll('button[data-suggestion]'));
            buttons.forEach(function (button, position) {
                button.classList.toggle('active', position === index);
            });
            if (buttons[index]) { buttons[index].scrollIntoView({ block: 'nearest' }); }
        }

        function renderSuggestions(input, items) {
            var box = suggestionsBox(input);
            if (!box) { return; }
            var row = findRow(input);
            box.innerHTML = '';
            var list = Array.isArray(items) ? items.slice(0, 10) : [];

            if (!list.length) {
                var empty = document.createElement('div');
                empty.className = 'bill-product-suggestion-empty';
                empty.textContent = 'No matching items. Create one below.';
                box.appendChild(empty);
            }

            list.forEach(function (item, index) {
                var button = document.createElement('button');
                button.type = 'button';
                button.className = 'bill-product-suggestion';
                button.setAttribute('data-suggestion', String(index));
                var showPrice = (config.source === 'sales') ? (item.default_price_incl_gst || item.default_price || item.retail_price || item.price || 0) : (item.default_price || item.purchase_price || item.price || 0);
                var showGstSuffix = config.source === 'sales' && config.gstEnabled && num(item.effective_gst || item.gst_percent) > 0;
                button.textContent = productLabel(item) + '  -  Rs ' + money(showPrice) + (showGstSuffix ? ' (incl. GST)' : '');
                button.addEventListener('click', function () {
                    applyDetail(row, item);
                });
                box.appendChild(button);
            });

            var create = document.createElement('button');
            create.type = 'button';
            create.className = 'bill-product-suggestion bill-product-create';
            create.setAttribute('data-create-item', '1');
            create.innerHTML = '<i class="fa-solid fa-circle-plus me-1"></i>+ Create New Item';
            create.addEventListener('click', function () {
                openModal(row, input.value.trim());
            });
            box.appendChild(create);

            box.hidden = false;
            activeSuggestion.set(input, -1);
        }

        function searchProducts(input) {
            var term = String(input.value || '').trim();
            var url = config.searchUrl + (config.searchUrl.indexOf('?') >= 0 ? '&' : '?')
                + 'q=' + encodeURIComponent(term)
                + '&context=' + encodeURIComponent(config.source)
                + '&customer_id=' + encodeURIComponent(customerId())
                + '&sale_type=' + encodeURIComponent(saleType());
            var sequence = (searchSequences.get(input) || 0) + 1;
            searchSequences.set(input, sequence);

            fetchJson(url).then(function (data) {
                if (searchSequences.get(input) !== sequence) { return; }
                var items = (data && data.items) || [];
                searchItems.set(input, items);
                if (document.activeElement === input) { renderSuggestions(input, items); }
            }).catch(function () {
                if (searchSequences.get(input) !== sequence) { return; }
                searchItems.set(input, []);
                if (document.activeElement === input) { renderSuggestions(input, []); }
            });
        }

        function scheduleSearch(input) {
            if (searchTimers.get(input)) { clearTimeout(searchTimers.get(input)); }
            searchTimers.set(input, setTimeout(function () { searchProducts(input); }, 180));
        }

        form.addEventListener('focusin', function (event) {
            if (event.target.matches('.bill-product-search')) { scheduleSearch(event.target); }
        });

        form.addEventListener('input', function (event) {
            var target = event.target;
            if (target.matches('.bill-product-search')) {
                var row = findRow(target);
                var select = productSelect(row);
                if (select && select.value) {
                    var detail = row._itemDetail;
                    var assigned = detail
                        ? productLabel(detail)
                        : (select.selectedIndex >= 0 ? select.options[select.selectedIndex].textContent : '');
                    if (String(target.value || '').trim() !== String(assigned || '').trim()) {
                        clearSelection(row);
                    }
                }
                scheduleSearch(target);
            }
            if (target.matches('.p-price, .pos-price') && event.isTrusted) {
                target.dataset.autoPrice = '0';
            }
            if (target.matches('.p-qty, .pos-qty')) {
                var row = findRow(target);
                if (row && row._itemDetail) { refreshPrice(row, row._itemDetail); }
            }
        });

        form.addEventListener('keydown', function (event) {
            if (!event.target.matches('.bill-product-search')) { return; }
            var input = event.target;
            var box = suggestionsBox(input);
            var buttons = box ? Array.prototype.slice.call(box.querySelectorAll('button[data-suggestion]')) : [];
            var items = searchItems.get(input) || [];
            var index = activeSuggestion.get(input) === undefined ? -1 : activeSuggestion.get(input);

            if (event.key === 'ArrowDown') {
                event.preventDefault();
                index = buttons.length ? (index + 1) % buttons.length : -1;
                activeSuggestion.set(input, index);
                if (box) { highlightSuggestion(box, index); }
                return;
            }
            if (event.key === 'ArrowUp') {
                event.preventDefault();
                index = buttons.length ? (index <= 0 ? buttons.length - 1 : index - 1) : -1;
                activeSuggestion.set(input, index);
                if (box) { highlightSuggestion(box, index); }
                return;
            }
            if (event.key === 'Escape') {
                hideSuggestions(input);
                return;
            }
            if (event.key === 'Enter') {
                event.preventDefault();
                var row = findRow(input);
                if (items.length && (index >= 0 || config.source !== 'purchase')) {
                    applyDetail(row, items[index >= 0 ? index : 0]);
                } else if (config.source !== 'purchase' && !items.length) {
                    openModal(row, String(input.value || '').trim());
                }
            }
        });

        document.addEventListener('click', function (event) {
            if (event.target.matches('.bill-product-search')) { return; }
            if (event.target.closest('.bill-product-suggestions')) { return; }
            form.querySelectorAll('.bill-product-search').forEach(function (input) { hideSuggestions(input); });
        });

        form.addEventListener('change', function (event) {
            if (event.target.matches('.p-unit, .pos-unit')) {
                var unitRow = findRow(event.target);
                if (unitRow && unitRow._itemDetail) {
                    var unitPrice = priceInput(unitRow);
                    if (unitPrice) { unitPrice.dataset.autoPrice = '1'; }
                    refreshPrice(unitRow, unitRow._itemDetail);
                }
                return;
            }
            if (!event.isTrusted || !event.target.matches('.p-product, .pos-product')) { return; }
            var select = event.target;
            var row = findRow(select);
            if (!row || !select.value) { return; }
            var url = config.detailUrlTemplate.replace('{id}', encodeURIComponent(select.value))
                + '?context=' + encodeURIComponent(config.source)
                + '&customer_id=' + encodeURIComponent(customerId())
                + '&sale_type=' + encodeURIComponent(saleType());
            fetchJson(url).then(function (item) {
                if (item && item.ok) { applyDetail(row, item); }
            }).catch(function () {});
        });

        function ensureActiveRow(preferred) {
            if (preferred && form.contains(preferred)) { return preferred; }
            var rows = Array.prototype.slice.call(form.querySelectorAll('.purchase-item-row, .pos-item-row'));
            var blank = rows.filter(function (candidate) {
                var select = productSelect(candidate);
                return select && select.value === '';
            })[0];
            if (blank) { return blank; }
            if (rows.length) { return rows[0]; }
            var addButton = form.querySelector('[data-add-row-target]');
            if (addButton) { addButton.click(); }
            var body = document.getElementById(config.source === 'sales' ? 'posItemsBody' : 'purchaseItemsBody');
            return body ? body.lastElementChild : null;
        }

        function openModal(row, name) {
            activeRow = ensureActiveRow(row);
            clearErrors();
            if (name) {
                var nameInput = modalForm.querySelector('#quickItemName');
                if (nameInput && !nameInput.value) { nameInput.value = name; }
            }
            showModal();
        }

        document.addEventListener('click', function (event) {
            var trigger = event.target.closest('[data-new-item]');
            if (!trigger || (!form.contains(trigger) && !modal.contains(trigger))) { return; }
            event.preventDefault();
            openModal(findRow(trigger));
        });

        function reindexRows(container) {
            if (!container) { return; }
            Array.prototype.forEach.call(container.querySelectorAll('[data-quick-row]'), function (row, index) {
                Array.prototype.forEach.call(row.querySelectorAll('[name]'), function (field) {
                    field.name = field.name.replace(/\[\d+\]/, '[' + index + ']');
                });
            });
        }

        function resetDynamicRows(containerId, templateHtml) {
            var container = document.getElementById(containerId);
            if (!container || !templateHtml) { return; }
            container.innerHTML = templateHtml;
            reindexRows(container);
        }

        modalForm.addEventListener('click', function (event) {
            var addButton = event.target.closest('[data-quick-add]');
            if (addButton) {
                var kind = addButton.getAttribute('data-quick-add');
                var container = document.getElementById(kind === 'tier' ? 'quickItemTiers' : 'quickItemUnits');
                var rowClass = kind === 'tier' ? '.quick-tier-row' : '.quick-unit-row';
                var first = container ? container.querySelector(rowClass) : null;
                if (!container || !first) { return; }
                var clone = first.cloneNode(true);
                Array.prototype.forEach.call(clone.querySelectorAll('input, select'), function (field) {
                    if (field.type === 'checkbox') {
                        field.checked = false;
                    } else if (field.tagName === 'SELECT') {
                        field.selectedIndex = 0;
                    } else if ((field.getAttribute('name') || '').indexOf('[conversion_factor]') >= 0) {
                        field.value = '1';
                    } else {
                        field.value = field.getAttribute('type') === 'number' ? (field.getAttribute('min') || '0') : '';
                    }
                });
                container.appendChild(clone);
                reindexRows(container);
                if (kind === 'unit') { recalcQuickUnit(clone); }
                return;
            }
            var removeButton = event.target.closest('[data-quick-remove]');
            if (removeButton) {
                var containerRow = removeButton.closest('[data-quick-row]');
                var parent = containerRow ? containerRow.parentNode : null;
                var siblingRows = parent ? parent.querySelectorAll('[data-quick-row]') : [];
                if (parent && siblingRows.length > 1) {
                    parent.removeChild(containerRow);
                    reindexRows(parent);
                } else if (containerRow) {
                    Array.prototype.forEach.call(containerRow.querySelectorAll('input, select'), function (field) {
                        if (field.tagName === 'SELECT') {
                            field.selectedIndex = 0;
                        } else if ((field.getAttribute('name') || '').indexOf('[conversion_factor]') >= 0) {
                            field.value = '1';
                        } else {
                            field.value = field.getAttribute('type') === 'number' ? (field.getAttribute('min') || '0') : '';
                        }
                    });
                }
            }
        });

        function setField(id, value) {
            var field = document.getElementById(id);
            if (field) { field.value = value === null || value === undefined ? '' : String(value); }
        }

        function fillModalFromItem(item) {
            setField('quickItemName', item.name);
            setField('quickItemSku', item.sku);
            setField('quickItemBarcode', item.barcode);
            setField('quickItemCategory', item.category_id || 0);
            setField('quickItemHsn', item.hsn_code);
            setField('quickItemType', item.item_type || 'product');
            setField('quickItemUnit', item.unit_id);
            setField('quickItemPurchasePrice', item.purchase_price || item.price || '0');
            setField('quickItemRetailPrice', item.retail_price || '0');
            setField('quickItemWholesalePrice', item.wholesale_price || '0');
            setField('quickItemMrp', item.mrp || '0');
            var loadedPurchase = num(item.purchase_price || item.price || 0);
            quickPreviousPurchase = loadedPurchase;
            var loadedRetail = num(item.retail_price || 0);
            var loadedManual = String(item.retail_price_manual ?? '') === '1'
                || Math.abs(loadedRetail - num(roundRupee(loadedPurchase * (1 + hikePercent() / 100)))) > 0.01;
            setField('quickItemRetailManual', loadedManual ? '1' : '0');
            setField('quickItemGst', item.gst_percent || '0');
            setField('quickItemMinStock', item.min_stock || '0');
            setField('quickItemStatusField', item.status || 1);
            setField('quickItemDescription', item.description || '');
            var negative = document.getElementById('quickItemAllowNegative');
            if (negative) { negative.checked = Number(item.allow_negative_stock) === 1; }

            var unitContainer = document.getElementById('quickItemUnits');
            if (unitContainer) {
                resetDynamicRows('quickItemUnits', unitRowTemplate);
                var alternatives = (item.units || []).filter(function (unit) {
                    return parseInt(unit.unit_id, 10) !== parseInt(item.unit_id, 10);
                });
                if (!alternatives.length) { alternatives = [{}]; }
                var templateRow = document.createElement('div');
                templateRow.innerHTML = unitRowTemplate;
                var sourceRow = templateRow.firstElementChild;
                if (sourceRow) {
                    alternatives.forEach(function () {
                        unitContainer.appendChild(sourceRow.cloneNode(true));
                    });
                    reindexRows(unitContainer);
                    Array.prototype.forEach.call(unitContainer.querySelectorAll('[data-quick-row]'), function (row, index) {
                        var unit = alternatives[index] || {};
                        var fields = row.querySelectorAll('[name]');
                        Array.prototype.forEach.call(fields, function (field) {
                            var name = field.getAttribute('name') || '';
                            if (name.indexOf('[unit_id]') >= 0) { field.value = String(unit.unit_id || ''); }
                            if (name.indexOf('[conversion_factor]') >= 0) { field.value = String(unit.conversion_factor || '1'); }
                            if (name.indexOf('[purchase_price]') >= 0) { field.value = String(unit.purchase_price || '0'); }
                            if (name.indexOf('[selling_price]') >= 0) { field.value = String(unit.selling_price || '0'); }
                            if (name.indexOf('[barcode]') >= 0) { field.value = String(unit.barcode || ''); }
                        });
                    });
                }
            }

            var tierContainer = document.getElementById('quickItemTiers');
            if (tierContainer) {
                var tierRows = (item.tiers || []).filter(function (tier) {
                    return parseInt(tier.status || 1, 10) === 1;
                });
                if (!tierRows.length) { tierRows = [{}]; }
                var tierTemplate = document.createElement('div');
                tierTemplate.innerHTML = tierRowTemplate;
                var tierSource = tierTemplate.firstElementChild;
                if (tierSource) {
                    resetDynamicRows('quickItemTiers', tierRowTemplate);
                    tierRows.forEach(function () { tierContainer.appendChild(tierSource.cloneNode(true)); });
                    reindexRows(tierContainer);
                    Array.prototype.forEach.call(tierContainer.querySelectorAll('[data-quick-row]'), function (row, index) {
                        var tier = tierRows[index] || {};
                        Array.prototype.forEach.call(row.querySelectorAll('[name]'), function (field) {
                            var name = field.getAttribute('name') || '';
                            if (name.indexOf('[unit_id]') >= 0) { field.value = String(tier.unit_id || item.unit_id || ''); }
                            if (name.indexOf('[min_qty]') >= 0) { field.value = String(tier.min_qty || '1'); }
                            if (name.indexOf('[price]') >= 0) { field.value = String(tier.price || '0'); }
                        });
                    });
                }
            }
        }

        modalForm.addEventListener('input', function (event) {
            if (event.target.id === 'quickItemPurchasePrice') {
                var currentPurchase = num(event.target.value);
                var increased = currentPurchase > quickPreviousPurchase + 0.005;
                quickPreviousPurchase = currentPurchase;
                if (increased) {
                    applyQuickCostIncrease(currentPurchase);
                } else {
                    recalcQuickBasePrices();
                }
                recalcAllQuickUnits();
                return;
            }
            if (event.target.id === 'quickItemRetailPrice') {
                quickRetailChanged();
                recalcAllQuickUnits();
                return;
            }
            var row = event.target.closest ? event.target.closest('#quickItemUnits [data-quick-row]') : null;
            if (row && event.target.matches('[name$="[conversion_factor]"], [name$="[purchase_price]"], [name$="[selling_price]"]')) {
                markQuickManual(event.target);
            }
        });

        modalForm.addEventListener('change', function (event) {
            if (event.target.id === 'quickItemUnit') {
                recalcAllQuickUnits();
            }
            if (event.target.matches && event.target.matches('#quickItemUnits select[name$="[unit_id]"]')) {
                var unitRow = event.target.closest('[data-quick-row]');
                clearQuickManual(unitRow);
                recalcQuickUnit(unitRow);
            }
            if (event.target.id !== 'quickItemExisting') { return; }
            var id = parseInt(event.target.value, 10) || 0;
            if (!id) {
                modalForm.reset();
                resetDynamicRows('quickItemUnits', unitRowTemplate);
                resetDynamicRows('quickItemTiers', tierRowTemplate);
                return;
            }
            var url = config.detailUrlTemplate.replace('{id}', encodeURIComponent(id))
                + '?context=' + encodeURIComponent(config.source);
            fetchJson(url).then(function (item) {
                if (item && item.ok) { fillModalFromItem(item); }
            }).catch(function () {
                showErrors(['Could not load the selected item.']);
            });
        });

        modalForm.addEventListener('submit', function (event) {
            event.preventDefault();
            clearErrors();
            reindexRows(document.getElementById('quickItemUnits'));
            reindexRows(document.getElementById('quickItemTiers'));

            var nameInput = document.getElementById('quickItemName');
            if (!nameInput || String(nameInput.value).trim() === '') {
                showErrors(['Enter an item name.']);
                nameInput.focus();
                return;
            }

            var data = new FormData(modalForm);
            var barcode = String((document.getElementById('quickItemBarcode') || {}).value || '').trim();
            data.set('source', config.source);
            data.set('barcode_mode', barcode === '' ? 'auto' : 'custom');
            data.set('csrf_token', csrfToken());

            var saveButton = document.getElementById('quickItemSave');
            var originalHtml = saveButton ? saveButton.innerHTML : '';
            if (saveButton) {
                saveButton.disabled = true;
                saveButton.innerHTML = '<i class="fa-solid fa-spinner fa-spin me-1"></i>Saving...';
            }

            fetch(config.url, {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                body: data
            }).then(function (response) {
                if (response.status === 419) {
                    return { response: response, data: { ok: false, errors: ['Session expired. Refresh the page and try again.'] } };
                }
                return response.json().catch(function () {
                    return { ok: false, errors: ['Unexpected response from server.'] };
                }).then(function (payload) {
                    return { response: response, data: payload };
                });
            }).then(function (result) {
                if (!result.response.ok || !result.data.ok) {
                    showErrors(result.data.errors || ['Item could not be saved.']);
                    return;
                }
                applyDetail(activeRow, result.data);
                statusMessage(result.data.message || 'Item saved.');
                toast(result.data.message || 'Item saved.', false);
                modalForm.reset();
                resetDynamicRows('quickItemUnits', unitRowTemplate);
                resetDynamicRows('quickItemTiers', tierRowTemplate);
                hideModal();
            }).catch(function () {
                showErrors(['Could not reach the server. Try again.']);
            }).then(function () {
                if (saveButton) {
                    saveButton.disabled = false;
                    saveButton.innerHTML = originalHtml;
                }
            });
        });

        function hydrateExistingRows() {
            Array.prototype.forEach.call(form.querySelectorAll('.purchase-item-row, .pos-item-row'), function (row) {
                var select = productSelect(row);
                if (!select || !select.value) { return; }
                var option = select.options[select.selectedIndex];
                if (!option) { return; }

                var units = [];
                var rawUnits = option.getAttribute('data-units');
                if (rawUnits) {
                    try { units = JSON.parse(rawUnits) || []; } catch (error) { units = []; }
                }
                var detail = {
                    product_id: select.value,
                    name: option.textContent,
                    purchase_price: option.getAttribute('data-purchase-price') || option.getAttribute('data-price') || '0',
                    retail_price: option.getAttribute('data-price-r') || '0',
                    wholesale_price: option.getAttribute('data-price-w') || '0',
                    effective_gst: option.getAttribute('data-gst') || '0',
                    stock_qty: option.getAttribute('data-stock') || '0',
                    discount_percent: option.getAttribute('data-disc') || '0',
                    unit_id: option.getAttribute('data-unit-id') || '',
                    units: units
                };
                row._itemDetail = detail;
                var unit = unitSelect(row);
                if (unit && units.length) {
                    rebuildUnits(row, detail, unit.value || detail.unit_id);
                }
            });
        }
        hydrateExistingRows();

        window.ItemPicker = {
            applyDetail: applyDetail,
            openModal: openModal,
            ensureActiveRow: ensureActiveRow
        };
    });
})();
