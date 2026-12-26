import React, { useEffect, useMemo, useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Link } from 'react-router-dom';
import { Eraser, Info, PackageCheck, Plus, Printer, Settings, Sparkles, X } from 'lucide-react';
import { api, ApiError, getCsrfToken } from '@/lib/api';
import {
  compareValues,
  SortDir,
  SortTh,
  TablePagination,
  TableToolbar,
} from '@/components/DataTableControls';

interface BarcodeRow {
  scope: 'product' | 'unit';
  target_id: number;
  product_id?: number;
  unit_id?: number;
  name: string;
  sku?: string | null;
  unit_name: string;
  unit_symbol?: string | null;
  base_unit_symbol?: string | null;
  conversion_factor?: number;
  bulk_qty?: number;
  packed_count?: number;
  packed_base_qty?: number;
  barcode?: string | null;
  gst_percent?: number;
  retail_price: number;
  status: number;
}

const LEGACY_ORIGIN = import.meta.env.DEV ? 'http://localhost:8088' : '';

function fmtQty(value: number | string | null | undefined, maxDec = 3): string {
  const num = Number(value ?? 0);
  if (!Number.isFinite(num)) return '0';
  return num.toLocaleString('en-IN', { minimumFractionDigits: 0, maximumFractionDigits: maxDec });
}

function rsMoney(value: number | string | null | undefined): string {
  const num = Number(value ?? 0);
  if (!Number.isFinite(num)) return 'Rs 0.00';
  return 'Rs ' + num.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

export function BarcodesPage() {
  const qc = useQueryClient();
  const [pageSize, setPageSize] = useState(25);
  const [tableSearch, setTableSearch] = useState('');
  const [currentPage, setCurrentPage] = useState(1);
  const [sortKey, setSortKey] = useState<string>('name');
  const [sortDir, setSortDir] = useState<SortDir>('asc');
  const [bulkCopies, setBulkCopies] = useState(1);
  const [draftBarcodes, setDraftBarcodes] = useState<Record<string, string>>({});
  const [copiesByKey, setCopiesByKey] = useState<Record<string, number>>({});
  const [selectedKeys, setSelectedKeys] = useState<Record<string, boolean>>({});
  const [feedback, setFeedback] = useState<{ type: 'ok' | 'err'; text: string } | null>(null);

  const { data, isLoading } = useQuery({
    queryKey: ['barcodes'],
    queryFn: () =>
      api.get<{
        ok: boolean;
        data: {
          rows: BarcodeRow[];
          target_count: number;
          missing_unit_count: number;
          gst_enabled: boolean;
          gst_inclusive: boolean;
          default_copies: number;
          can_create: boolean;
          can_print: boolean;
          can_pack?: boolean;
        };
      }>('/api/v1/barcodes'),
  });

  const rows = data?.data.rows ?? [];
  const targetCount = data?.data.target_count ?? rows.length;
  const missingUnitCount = data?.data.missing_unit_count ?? 0;
  const gstEnabled = data?.data.gst_enabled ?? true;
  const gstInclusive = data?.data.gst_inclusive ?? false;
  const defaultCopies = data?.data.default_copies ?? 1;
  const canCreate = data?.data.can_create ?? false;
  const canPack = data?.data.can_pack ?? true;

  useEffect(() => {
    setBulkCopies(defaultCopies);
  }, [defaultCopies]);

  useEffect(() => {
    const nextDrafts: Record<string, string> = {};
    for (const r of rows) {
      const key = `${r.scope}:${r.target_id}`;
      nextDrafts[key] = (r.barcode ?? '').trim();
    }
    setDraftBarcodes(nextDrafts);
  }, [rows]);

  const assignMissingMut = useMutation({
    mutationFn: () => api.post<{ ok: boolean; message: string }>('/api/v1/barcodes/assign-missing', {}),
    onSuccess: (res) => {
      void qc.invalidateQueries({ queryKey: ['barcodes'] });
      setFeedback({ type: 'ok', text: res.message });
    },
    onError: (e) =>
      setFeedback({ type: 'err', text: e instanceof ApiError ? e.message : 'Could not generate missing barcodes.' }),
  });

  const saveRowMut = useMutation({
    mutationFn: (payload: { target: string; barcode_mode: 'auto' | 'custom'; barcode?: string }) =>
      api.post<{ ok: boolean; message: string; barcode?: string }>('/api/v1/barcodes/save', payload),
    onSuccess: (res) => {
      void qc.invalidateQueries({ queryKey: ['barcodes'] });
      setFeedback({ type: 'ok', text: res.message });
    },
    onError: (e) =>
      setFeedback({ type: 'err', text: e instanceof ApiError ? e.message : 'Barcode could not be saved.' }),
  });

  const clearMut = useMutation({
    mutationFn: (payload: { scope: 'product' | 'unit'; target_id: number }) =>
      api.post<{ ok: boolean; message: string }>('/api/v1/barcodes/clear', payload),
    onSuccess: (res) => {
      void qc.invalidateQueries({ queryKey: ['barcodes'] });
      setFeedback({ type: 'ok', text: res.message });
    },
    onError: (e) =>
      setFeedback({ type: 'err', text: e instanceof ApiError ? e.message : 'Barcode could not be cleared.' }),
  });

  const submitPrintForm = (itemsToPrint: Array<{ key: string; copies: number }>) => {
    if (itemsToPrint.length === 0) return;
    const form = document.createElement('form');
    form.method = 'post';
    form.action = `${LEGACY_ORIGIN}/barcodes/print?autoprint=1`;
    form.target = '_blank';

    const csrfToken =
      getCsrfToken() ||
      document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ||
      '';
    if (csrfToken) {
      const csrf = document.createElement('input');
      csrf.type = 'hidden';
      csrf.name = 'csrf_token';
      csrf.value = csrfToken;
      form.appendChild(csrf);
    }

    for (const item of itemsToPrint) {
      const idInput = document.createElement('input');
      idInput.type = 'hidden';
      idInput.name = 'ids[]';
      idInput.value = item.key;
      form.appendChild(idInput);

      const copyInput = document.createElement('input');
      copyInput.type = 'hidden';
      copyInput.name = `copies[${item.key}]`;
      copyInput.value = String(item.copies);
      form.appendChild(copyInput);
    }

    document.body.appendChild(form);
    form.submit();
    document.body.removeChild(form);
  };

  const inlinePackMut = useMutation({
    mutationFn: (payload: {
      items: Array<{ target: string; quantity: number }>;
      printAfter?: Array<{ key: string; copies: number }>;
    }) =>
      api.post<{ ok: boolean; message: string }>('/api/v1/barcodes/pack', {
        items: payload.items,
      }),
    onSuccess: (res, variables) => {
      void qc.invalidateQueries({ queryKey: ['barcodes'] });
      void qc.invalidateQueries({ queryKey: ['stock'] });
      void qc.invalidateQueries({ queryKey: ['products'] });
      setFeedback({ type: 'ok', text: res.message });
      if (variables.printAfter && variables.printAfter.length > 0) {
        submitPrintForm(variables.printAfter);
      }
    },
    onError: (e) =>
      setFeedback({
        type: 'err',
        text: e instanceof ApiError ? e.message : 'Inline stock packing could not be completed.',
      }),
  });

  // Live per-product bulk deduction from checked pack-unit rows (or individual row input)
  const selectedDeductionByProduct = useMemo(() => {
    const map: Record<number, number> = {};
    for (const r of rows) {
      if (r.scope !== 'unit') continue;
      const key = `${r.scope}:${r.target_id}`;
      if (!selectedKeys[key]) continue;
      const prodId = Number(r.product_id ?? 0);
      if (!prodId) continue;
      const copies = Math.max(1, Number(copiesByKey[key] ?? defaultCopies) || 1);
      const factor = Math.max(0.000001, Number(r.conversion_factor ?? 1));
      map[prodId] = (map[prodId] ?? 0) + copies * factor;
    }
    return map;
  }, [rows, selectedKeys, copiesByKey, defaultCopies]);

  const handleSort = (key: string) => {
    if (sortKey === key) setSortDir((d) => (d === 'asc' ? 'desc' : 'asc'));
    else {
      setSortKey(key);
      setSortDir('asc');
    }
    setCurrentPage(1);
  };

  const filtered = useMemo(() => {
    const q = tableSearch.trim().toLowerCase();
    const base = q
      ? rows.filter(
          (r) =>
            (r.name ?? '').toLowerCase().includes(q) ||
            (r.sku ?? '').toLowerCase().includes(q) ||
            (r.unit_name ?? '').toLowerCase().includes(q) ||
            (r.barcode ?? '').toLowerCase().includes(q)
        )
      : rows;
    return [...base].sort((a, b) => {
      switch (sortKey) {
        case 'unit_name':
          return compareValues(a.unit_name || '', b.unit_name || '', sortDir);
        case 'barcode':
          return compareValues(a.barcode || '', b.barcode || '', sortDir);
        case 'scope':
          return compareValues(a.scope, b.scope, sortDir);
        case 'retail_price':
          return compareValues(Number(a.retail_price ?? 0), Number(b.retail_price ?? 0), sortDir);
        case 'status':
          return compareValues(Number(a.status ?? 0), Number(b.status ?? 0), sortDir);
        case 'name':
        default:
          return compareValues(a.name || '', b.name || '', sortDir);
      }
    });
  }, [rows, tableSearch, sortKey, sortDir]);

  const totalEntries = filtered.length;
  const totalPages = Math.max(1, Math.ceil(totalEntries / pageSize));
  const safePage = Math.min(currentPage, totalPages);
  const startIdx = (safePage - 1) * pageSize;
  const paginated = filtered.slice(startIdx, startIdx + pageSize);
  const showingFrom = totalEntries === 0 ? 0 : startIdx + 1;
  const showingTo = Math.min(startIdx + pageSize, totalEntries);

  useEffect(() => {
    setCurrentPage(1);
  }, [tableSearch, pageSize]);

  const selectableVisible = paginated.filter(
    (r) => r.scope === 'unit' || (r.barcode ?? '').trim() !== ''
  );
  const allVisibleSelected =
    selectableVisible.length > 0 &&
    selectableVisible.every((r) => selectedKeys[`${r.scope}:${r.target_id}`]);

  const handleToggleAll = (checked: boolean) => {
    setSelectedKeys((prev) => {
      const next = { ...prev };
      for (const r of selectableVisible) {
        next[`${r.scope}:${r.target_id}`] = checked;
      }
      return next;
    });
  };

  const handleApplyCopies = () => {
    const clamped = Math.max(1, Math.min(500, Number(bulkCopies) || 1));
    setBulkCopies(clamped);
    const next: Record<string, number> = {};
    for (const r of rows) {
      next[`${r.scope}:${r.target_id}`] = clamped;
    }
    setCopiesByKey(next);
  };

  const handlePrintSelected = () => {
    const chosen = rows.filter((r) => {
      const key = `${r.scope}:${r.target_id}`;
      return selectedKeys[key] && (r.barcode ?? '').trim() !== '';
    });

    if (chosen.length === 0) {
      setFeedback({ type: 'err', text: 'Please select at least one barcode row before printing.' });
      return;
    }

    submitPrintForm(
      chosen.map((r) => {
        const key = `${r.scope}:${r.target_id}`;
        return { key, copies: Math.max(1, Math.min(500, Number(copiesByKey[key] ?? defaultCopies) || 1)) };
      })
    );
  };

  const handlePackAndPrintSelected = () => {
    const chosen = rows.filter((r) => {
      const key = `${r.scope}:${r.target_id}`;
      return selectedKeys[key];
    });

    if (chosen.length === 0) {
      setFeedback({ type: 'err', text: 'Please select at least one pack unit row to pack and print.' });
      return;
    }

    const packRows = chosen.filter((r) => r.scope === 'unit');
    if (packRows.length === 0) {
      setFeedback({
        type: 'err',
        text: 'Selected rows are Base units only. Select at least one Pack unit row (e.g., 100g, 250g, 500g) to pack from bulk stock.',
      });
      return;
    }

    const packItems = packRows.map((r) => {
      const key = `${r.scope}:${r.target_id}`;
      return {
        target: key,
        quantity: Math.max(1, Math.min(500, Number(copiesByKey[key] ?? defaultCopies) || 1)),
      };
    });

    const printItems = chosen.map((r) => {
      const key = `${r.scope}:${r.target_id}`;
      return {
        key,
        copies: Math.max(1, Math.min(500, Number(copiesByKey[key] ?? defaultCopies) || 1)),
      };
    });

    inlinePackMut.mutate({ items: packItems, printAfter: printItems });
  };

  return (
    <div className="space-y-4">
      {/* Header Row (1:1 with resources/views/barcodes/index.php) */}
      <div className="flex flex-wrap items-center justify-between gap-2">
        <div>
          <h4 className="text-xl font-bold text-gray-900 dark:text-white leading-tight">
            Barcode Management
          </h4>
          <div className="text-xs text-gray-500 dark:text-gray-400">
            Assign, edit and print barcodes for product base units and additional pack units.
          </div>
        </div>
        <div className="flex flex-wrap items-center gap-2">
          {canCreate && (
            <button
              type="button"
              disabled={assignMissingMut.isPending}
              onClick={() => assignMissingMut.mutate()}
              className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md border border-[#198754] text-[#198754] hover:bg-emerald-50 dark:hover:bg-emerald-950/30 text-xs font-semibold cursor-pointer disabled:opacity-50"
              title="Generate unique barcodes for additional units that are still unassigned"
            >
              <Sparkles className="w-3.5 h-3.5" /> Generate missing
            </button>
          )}
          {canCreate && (
            <Link
              to="/barcodes/create"
              className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md bg-[#0d6efd] hover:bg-[#0b5ed7] text-white text-xs font-medium shadow-xs transition-colors"
            >
              <Plus className="w-3.5 h-3.5" /> Assign Barcode
            </Link>
          )}
          <Link
            to="/settings/barcode"
            className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 hover:bg-gray-50 dark:hover:bg-gray-700 text-xs font-medium text-gray-700 dark:text-gray-200"
          >
            <Settings className="w-3.5 h-3.5" /> Settings
          </Link>
        </div>
      </div>

      {/* Info Alert */}
      <div className="p-3 rounded-lg bg-[#cff4fc] dark:bg-sky-900/30 border border-[#9eeaf9] dark:border-sky-800 text-[#055160] dark:text-sky-200 text-xs flex items-start gap-2">
        <Info className="w-4 h-4 shrink-0 mt-0.5" />
        <span>
          {targetCount} product or unit targets are available.{' '}
          {missingUnitCount > 0 ? (
            <strong>{missingUnitCount} additional unit(s)</strong>
          ) : (
            'All additional units have a barcode.'
          )}
          {missingUnitCount > 0 ? ' still need a barcode.' : ''}{' '}
          Edit any barcode in the table and click Save, or click Auto to generate a unique EAN-13 value using
          the configured prefix. Select multiple rows and set a different label count for each row before
          printing.
        </span>
      </div>

      {feedback && (
        <div
          className={`p-3 rounded-lg border text-xs flex items-center justify-between ${
            feedback.type === 'ok'
              ? 'bg-emerald-50 border-emerald-200 text-emerald-800 dark:bg-emerald-900/20 dark:border-emerald-800 dark:text-emerald-300'
              : 'bg-red-50 border-red-200 text-red-700 dark:bg-red-900/20 dark:border-red-800 dark:text-red-300'
          }`}
        >
          <span>{feedback.text}</span>
          <button type="button" onClick={() => setFeedback(null)} className="cursor-pointer">
            <X className="w-3.5 h-3.5" />
          </button>
        </div>
      )}

      {/* Main Card */}
      <div className="bg-white dark:bg-gray-800 rounded-[14px] border border-[#e6e8ee] dark:border-gray-700 shadow-[0_8px_24px_rgba(15,23,42,0.07)] overflow-hidden">
        {/* Card Header: Product and unit barcodes + bulk copies + Print selected labels */}
        <div className="px-4 py-3 border-b border-[#e6e8ee] dark:border-gray-700 flex flex-wrap items-center justify-between gap-2">
          <h6 className="text-sm font-bold text-gray-900 dark:text-white">Product and unit barcodes</h6>
          <div className="flex flex-wrap items-center gap-2">
            <input
              type="number"
              min={1}
              max={500}
              aria-label="Label count for all rows"
              value={bulkCopies}
              onChange={(e) => setBulkCopies(Number(e.target.value))}
              className="w-20 h-8 px-2 text-xs rounded border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
            />
            <button
              type="button"
              onClick={handleApplyCopies}
              className="h-8 px-3 rounded border border-gray-300 dark:border-gray-600 hover:bg-gray-50 dark:hover:bg-gray-700 text-xs font-medium cursor-pointer"
            >
              Apply to all
            </button>
            {canPack && (
              <button
                type="button"
                disabled={inlinePackMut.isPending}
                onClick={handlePackAndPrintSelected}
                className="h-8 px-3 rounded bg-[#198754] hover:bg-[#157347] text-white text-xs font-semibold inline-flex items-center gap-1.5 cursor-pointer disabled:opacity-50"
                title="Deduct selected pack counts from bulk stock, move into Packed Stock, and print labels"
              >
                <PackageCheck className="w-3.5 h-3.5" />
                {inlinePackMut.isPending ? 'Packing...' : 'Pack & Print selected'}
              </button>
            )}
            <button
              type="button"
              onClick={handlePrintSelected}
              className="h-8 px-3 rounded border border-[#0d6efd] text-[#0d6efd] hover:bg-blue-50 dark:hover:bg-blue-950/30 text-xs font-semibold inline-flex items-center gap-1.5 cursor-pointer"
            >
              <Printer className="w-3.5 h-3.5" /> Print selected labels
            </button>
          </div>
        </div>

        {/* DataTables Top Bar */}
        <TableToolbar
          pageSize={pageSize}
          onPageSize={setPageSize}
          search={tableSearch}
          onSearch={setTableSearch}
        />

        {/* 9-Column Table */}
        <div className="overflow-x-auto">
          <table className="w-full text-xs sm:text-sm">
            <thead className="bg-gray-50/70 dark:bg-gray-700/40 border-b border-[#e6e8ee] dark:border-gray-700">
              <tr>
                <th className="text-center px-3 py-2.5 text-[11px] uppercase tracking-wide font-semibold text-gray-500 dark:text-gray-400 w-12">S.No</th>
                <th className="w-9 px-3 py-2.5">
                  <input
                    type="checkbox"
                    checked={allVisibleSelected}
                    onChange={(e) => handleToggleAll(e.target.checked)}
                    aria-label="Select all barcodes"
                  />
                </th>
                <SortTh label="Product" sortKey="name" activeKey={sortKey} dir={sortDir} onSort={handleSort} className="px-3" />
                <SortTh label="Unit" sortKey="unit_name" activeKey={sortKey} dir={sortDir} onSort={handleSort} className="px-3" />
                <SortTh label="Barcode" sortKey="barcode" activeKey={sortKey} dir={sortDir} onSort={handleSort} className="px-3 min-w-[240px]" />
                <th className="text-right px-3 py-2.5 text-[11px] uppercase tracking-wide font-semibold text-gray-500 dark:text-gray-400 w-28">Labels / Packs</th>
                <th className="text-left px-3 py-2.5 text-[11px] uppercase tracking-wide font-semibold text-gray-500 dark:text-gray-400 min-w-[185px]">Stock &amp; Effect</th>
                <SortTh label="Scope" sortKey="scope" activeKey={sortKey} dir={sortDir} onSort={handleSort} className="px-3" />
                <SortTh label="Price" sortKey="retail_price" activeKey={sortKey} dir={sortDir} onSort={handleSort} align="right" className="px-3" />
                <SortTh label="Status" sortKey="status" activeKey={sortKey} dir={sortDir} onSort={handleSort} className="px-3" />
                <th className="text-right px-4 py-2.5 text-[11px] uppercase tracking-wide font-semibold text-gray-500 dark:text-gray-400">Actions</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-[#e6e8ee] dark:divide-gray-700">
              {isLoading ? (
                <tr>
                  <td colSpan={11} className="px-4 py-8 text-center text-gray-400">
                    Loading barcodes...
                  </td>
                </tr>
              ) : paginated.length === 0 ? (
                <tr>
                  <td colSpan={11} className="px-4 py-8 text-center text-gray-400">
                    No barcode targets found.
                  </td>
                </tr>
              ) : (
                paginated.map((row, idx) => {
                  const key = `${row.scope}:${row.target_id}`;
                  const savedBarcode = (row.barcode ?? '').trim();
                  const draftVal = draftBarcodes[key] ?? savedBarcode;
                  const effGst = gstEnabled ? Number(row.gst_percent ?? 0) : 0;
                  const gstFactor = gstEnabled && !gstInclusive ? 1 + effGst / 100 : 1;
                  const price = Math.round(Number(row.retail_price || 0) * gstFactor * 100) / 100;

                  const prodId = Number(row.product_id ?? row.target_id);
                  const copies = Math.max(1, Number(copiesByKey[key] ?? defaultCopies) || 1);
                  const factor = Math.max(0.000001, Number(row.conversion_factor ?? 1));
                  const bulkQty = Number(row.bulk_qty ?? 0);
                  const packedCount = Number(row.packed_count ?? 0);
                  const packedBaseQty = Number(row.packed_base_qty ?? 0);
                  const baseSym = row.base_unit_symbol || (row.scope === 'product' ? row.unit_symbol : '') || 'kg';
                  const rowDeduction = row.scope === 'unit' ? Math.round(copies * factor * 10000) / 10000 : 0;
                  const isRowChecked = Boolean(selectedKeys[key]);
                  const productCheckedDeduction = selectedDeductionByProduct[prodId] ?? 0;
                  const projectedBulk =
                    row.scope === 'unit'
                      ? Math.round((bulkQty - (isRowChecked ? productCheckedDeduction : rowDeduction)) * 10000) / 10000
                      : Math.round((bulkQty - productCheckedDeduction) * 10000) / 10000;
                  const insufficientBulk = row.scope === 'unit' && projectedBulk < -0.0001;

                  return (
                    <tr key={key} className="hover:bg-gray-50 dark:hover:bg-gray-700/30">
                      <td className="px-3 py-2.5 text-center text-xs font-semibold text-gray-500 dark:text-gray-400 tabular-nums whitespace-nowrap">{startIdx + idx + 1}</td>
                      <td className="px-3 py-2.5">
                        <input
                          type="checkbox"
                          disabled={savedBarcode === '' && row.scope === 'product'}
                          checked={isRowChecked}
                          onChange={(e) =>
                            setSelectedKeys((prev) => ({ ...prev, [key]: e.target.checked }))
                          }
                          title={
                            savedBarcode === '' && row.scope === 'product'
                              ? 'Assign a barcode before printing'
                              : undefined
                          }
                        />
                      </td>
                      <td className="px-3 py-2.5">
                        <div className="font-semibold text-gray-900 dark:text-white">{row.name}</div>
                        <div className="text-[11px] text-gray-500 dark:text-gray-400">
                          {row.sku || 'No SKU'}
                        </div>
                      </td>
                      <td className="px-3 py-2.5 whitespace-nowrap">
                        {row.unit_name}
                        {row.unit_symbol ? ` (${row.unit_symbol})` : ''}
                      </td>
                      <td className="px-3 py-2">
                        <div className="flex items-stretch">
                          <input
                            type="text"
                            maxLength={80}
                            placeholder="Not assigned"
                            value={draftVal}
                            onChange={(e) =>
                              setDraftBarcodes((prev) => ({ ...prev, [key]: e.target.value }))
                            }
                            className="flex-1 min-w-0 h-8 px-2 font-mono text-xs rounded-l border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
                          />
                          <button
                            type="button"
                            disabled={saveRowMut.isPending}
                            onClick={() =>
                              saveRowMut.mutate({
                                target: key,
                                barcode_mode: 'custom',
                                barcode: draftVal,
                              })
                            }
                            className="px-2.5 h-8 text-xs font-medium border-y border-r border-[#0d6efd] text-[#0d6efd] hover:bg-blue-50 dark:hover:bg-blue-950/30 cursor-pointer"
                            title="Save this barcode"
                          >
                            Save
                          </button>
                          <button
                            type="button"
                            disabled={saveRowMut.isPending}
                            onClick={() =>
                              saveRowMut.mutate({
                                target: key,
                                barcode_mode: 'auto',
                              })
                            }
                            className="px-2.5 h-8 text-xs font-medium rounded-r border-y border-r border-[#198754] text-[#198754] hover:bg-emerald-50 dark:hover:bg-emerald-950/30 cursor-pointer"
                            title="Generate a unique barcode"
                          >
                            Auto
                          </button>
                        </div>
                        {savedBarcode === '' && (
                          <div className="text-[11px] text-red-600 mt-0.5">Not assigned yet</div>
                        )}
                      </td>
                      <td className="px-3 py-2 text-right">
                        <input
                          type="number"
                          min={1}
                          max={500}
                          disabled={savedBarcode === '' && row.scope === 'product'}
                          value={copiesByKey[key] ?? defaultCopies}
                          onChange={(e) => {
                            const nextVal = Math.max(1, Math.min(500, Number(e.target.value) || 1));
                            setCopiesByKey((prev) => ({
                              ...prev,
                              [key]: nextVal,
                            }));
                            // Auto-select pack unit row when user edits its label/pack count
                            if (row.scope === 'unit') {
                              setSelectedKeys((prev) => (prev[key] ? prev : { ...prev, [key]: true }));
                            }
                          }}
                          className="w-20 h-8 px-2 text-right text-xs rounded border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700 disabled:opacity-40"
                        />
                      </td>
                      <td className="px-3 py-2 text-[11px] leading-snug">
                        {row.scope === 'product' ? (
                          <div>
                            <div>
                              <span className="text-gray-500 dark:text-gray-400">Bulk avail:</span>{' '}
                              <strong className="text-gray-900 dark:text-white">
                                {fmtQty(bulkQty)} {baseSym}
                              </strong>
                            </div>
                            {productCheckedDeduction > 0 ? (
                              <div className={projectedBulk < -0.0001 ? 'text-red-600 dark:text-red-400 font-semibold' : 'text-amber-600 dark:text-amber-400 font-medium'}>
                                Selected: -{fmtQty(productCheckedDeduction)} {baseSym} &rarr;{' '}
                                <strong>{fmtQty(Math.max(0, projectedBulk))} {baseSym}</strong> left
                              </div>
                            ) : (
                              <div className="text-gray-500 dark:text-gray-400">
                                Packed stock: {fmtQty(packedBaseQty)} {baseSym}
                              </div>
                            )}
                          </div>
                        ) : (
                          <div>
                            <div className="flex items-center gap-1.5 flex-wrap">
                              <span className="text-gray-500 dark:text-gray-400">
                                Ready: <strong className="text-emerald-600 dark:text-emerald-400">{fmtQty(packedCount, 2)}</strong> packs
                              </span>
                              <span className="text-gray-300 dark:text-gray-600">&middot;</span>
                              <span className="text-gray-500 dark:text-gray-400">
                                Bulk: <strong>{fmtQty(bulkQty)} {baseSym}</strong>
                              </span>
                            </div>
                            <div
                              className={
                                insufficientBulk
                                  ? 'text-red-600 dark:text-red-400 font-semibold'
                                  : isRowChecked
                                  ? 'text-emerald-700 dark:text-emerald-300 font-medium'
                                  : 'text-gray-500 dark:text-gray-400'
                              }
                            >
                              {copies} &times; {row.unit_symbol || row.unit_name} ={' '}
                              <strong>-{fmtQty(rowDeduction)} {baseSym}</strong> &rarr;{' '}
                              <strong>{fmtQty(projectedBulk)} {baseSym}</strong> left
                            </div>
                          </div>
                        )}
                      </td>
                      <td className="px-3 py-2.5 whitespace-nowrap">
                        {row.scope === 'product' ? 'Base' : 'Pack unit'}
                      </td>
                      <td className="px-3 py-2.5 text-right whitespace-nowrap">{rsMoney(price)}</td>
                      <td className="px-3 py-2.5">
                        <span
                          className={`inline-block px-2 py-0.5 rounded text-[11px] font-semibold ${
                            Number(row.status) === 1
                              ? 'bg-[#198754] text-white'
                              : 'bg-[#6c757d] text-white'
                          }`}
                        >
                          {Number(row.status) === 1 ? 'Active' : 'Inactive'}
                        </span>
                      </td>
                      <td className="px-4 py-2.5 text-right whitespace-nowrap">
                        <div className="inline-flex items-center justify-end gap-1.5">
                          {canPack && row.scope === 'unit' && (
                            <button
                              type="button"
                              disabled={inlinePackMut.isPending || insufficientBulk}
                              onClick={() =>
                                inlinePackMut.mutate({
                                  items: [{ target: key, quantity: copies }],
                                })
                              }
                              className="px-2 py-1 rounded border border-[#198754] text-[#198754] hover:bg-emerald-50 dark:hover:bg-emerald-950/30 inline-flex items-center gap-1 text-[11px] font-semibold cursor-pointer disabled:opacity-40"
                              title={
                                insufficientBulk
                                  ? `Insufficient bulk stock (needs ${fmtQty(rowDeduction)} ${baseSym}, available ${fmtQty(bulkQty)} ${baseSym})`
                                  : `Inline pack ${copies} × ${row.unit_symbol || row.unit_name} (-${fmtQty(rowDeduction)} ${baseSym} from bulk stock)`
                              }
                            >
                              <PackageCheck className="w-3.5 h-3.5" /> Pack
                            </button>
                          )}
                          {savedBarcode !== '' && canCreate && (
                            <button
                              type="button"
                              disabled={clearMut.isPending}
                              onClick={() => {
                                if (window.confirm(`Clear barcode ${savedBarcode}?`)) {
                                  clearMut.mutate({ scope: row.scope, target_id: row.target_id });
                                }
                              }}
                              className="p-1.5 rounded border border-[#dc3545] text-[#dc3545] hover:bg-red-50 cursor-pointer disabled:opacity-50"
                              title="Clear barcode"
                            >
                              <Eraser className="w-3.5 h-3.5" />
                            </button>
                          )}
                        </div>
                      </td>
                    </tr>
                  );
                })
              )}
            </tbody>
          </table>
        </div>

        {/* DataTables Bottom Pagination */}
        <TablePagination
          showingFrom={showingFrom}
          showingTo={showingTo}
          totalEntries={totalEntries}
          safePage={safePage}
          totalPages={totalPages}
          onPage={setCurrentPage}
        />
      </div>
    </div>
  );
}
