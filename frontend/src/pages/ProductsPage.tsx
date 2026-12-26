import React, { useEffect, useMemo, useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Link } from 'react-router-dom';
import { Pen, Plus, Sprout, Trash2, X } from 'lucide-react';
import { api, ApiError } from '@/lib/api';
import {
  compareValues,
  fmtNum,
  rsMoney,
  SortDir,
  SortTh,
  TablePagination,
  TableToolbar,
} from '@/components/DataTableControls';

interface ProductRow {
  id: number;
  name: string;
  sku: string | null;
  barcode: string | null;
  image_path?: string | null;
  category_name?: string | null;
  unit_symbol?: string | null;
  unit_name?: string | null;
  best_before: string | null;
  gst_percent: number;
  effective_gst?: number;
  retail_price: number;
  wholesale_price: number;
  label_discount_percent?: number;
  stock_qty: number;
  min_stock: number;
  status: number;
}

interface ProductsResponse {
  ok: boolean;
  data: {
    products: ProductRow[];
    gst_enabled?: boolean;
    gst_inclusive?: boolean;
    permissions: { create: boolean; edit: boolean; delete: boolean };
  };
}

const ASSET_ORIGIN = import.meta.env.DEV ? 'http://localhost:8088' : '';

export function ProductsPage() {
  const qc = useQueryClient();
  const [pageSize, setPageSize] = useState(25);
  const [tableSearch, setTableSearch] = useState('');
  const [currentPage, setCurrentPage] = useState(1);
  const [sortKey, setSortKey] = useState<string>('name');
  const [sortDir, setSortDir] = useState<SortDir>('asc');
  const [feedback, setFeedback] = useState<{ type: 'ok' | 'err'; text: string } | null>(null);

  const { data, isLoading } = useQuery({
    queryKey: ['products'],
    queryFn: () => api.get<ProductsResponse>('/api/v1/products'),
  });

  const deleteMut = useMutation({
    mutationFn: (id: number) =>
      api.post<{ ok: boolean; message: string }>(`/api/v1/products/${id}/delete`, {}),
    onSuccess: (res) => {
      void qc.invalidateQueries({ queryKey: ['products'] });
      setFeedback({ type: 'ok', text: res.message || 'Product deleted.' });
    },
    onError: (e) =>
      setFeedback({ type: 'err', text: e instanceof ApiError ? e.message : 'Product could not be deleted.' }),
  });

  const rows = data?.data.products ?? [];
  const gstEnabled = data?.data.gst_enabled ?? true;
  const gstInclusive = data?.data.gst_inclusive ?? false;
  const perms = data?.data.permissions ?? { create: false, edit: false, delete: false };

  const handleSort = (key: string) => {
    if (sortKey === key) setSortDir((d) => (d === 'asc' ? 'desc' : 'asc'));
    else {
      setSortKey(key);
      setSortDir('asc');
    }
    setCurrentPage(1);
  };

  const processed = useMemo(() => {
    const q = tableSearch.trim().toLowerCase();
    const filtered = q
      ? rows.filter(
          (r) =>
            r.name.toLowerCase().includes(q) ||
            (r.sku ?? '').toLowerCase().includes(q) ||
            (r.barcode ?? '').toLowerCase().includes(q) ||
            (r.category_name ?? '').toLowerCase().includes(q) ||
            (r.unit_symbol ?? r.unit_name ?? '').toLowerCase().includes(q)
        )
      : rows;

    return [...filtered].sort((a, b) => {
      const gstA = gstEnabled && !gstInclusive ? 1 + Number(a.effective_gst ?? a.gst_percent ?? 0) / 100 : 1;
      const gstB = gstEnabled && !gstInclusive ? 1 + Number(b.effective_gst ?? b.gst_percent ?? 0) / 100 : 1;
      switch (sortKey) {
        case 'category_name':
          return compareValues(a.category_name || '', b.category_name || '', sortDir);
        case 'unit':
          return compareValues(a.unit_symbol || a.unit_name || '', b.unit_symbol || b.unit_name || '', sortDir);
        case 'best_before':
          return compareValues(a.best_before || '', b.best_before || '', sortDir);
        case 'retail_price':
          return compareValues(Number(a.retail_price ?? 0) * gstA, Number(b.retail_price ?? 0) * gstB, sortDir);
        case 'wholesale_price':
          return compareValues(Number(a.wholesale_price ?? 0) * gstA, Number(b.wholesale_price ?? 0) * gstB, sortDir);
        case 'stock_qty':
          return compareValues(Number(a.stock_qty ?? 0), Number(b.stock_qty ?? 0), sortDir);
        case 'status':
          return compareValues(Number(a.status ?? 0), Number(b.status ?? 0), sortDir);
        case 'name':
        default:
          return compareValues(a.name, b.name, sortDir);
      }
    });
  }, [rows, tableSearch, sortKey, sortDir, gstEnabled, gstInclusive]);

  const totalEntries = processed.length;
  const totalPages = Math.max(1, Math.ceil(totalEntries / pageSize));
  const safePage = Math.min(currentPage, totalPages);
  const startIdx = (safePage - 1) * pageSize;
  const paginated = processed.slice(startIdx, startIdx + pageSize);
  const showingFrom = totalEntries === 0 ? 0 : startIdx + 1;
  const showingTo = Math.min(startIdx + pageSize, totalEntries);

  useEffect(() => {
    setCurrentPage(1);
  }, [tableSearch, pageSize]);

  return (
    <div className="space-y-4">
      <div className="flex flex-wrap items-center justify-between gap-2">
        <div>
          <h4 className="text-[1.45rem] font-semibold text-gray-900 dark:text-white leading-tight">Products</h4>
          <div className="text-xs text-gray-500 dark:text-gray-400 mt-0.5">
            Dry fruit catalogue with base-unit pricing and pack conversions.
          </div>
        </div>
        {perms.create && (
          <Link
            to="/products/create"
            className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md bg-[#0d6efd] hover:bg-[#0b5ed7] text-white text-xs font-medium shadow-xs transition-colors"
          >
            <Plus className="w-3.5 h-3.5" /> New Product
          </Link>
        )}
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

      <div className="bg-white dark:bg-gray-800 rounded-[14px] border border-[#e6e8ee] dark:border-gray-700 shadow-[0_8px_24px_rgba(15,23,42,0.07)] overflow-hidden">
        <TableToolbar
          pageSize={pageSize}
          onPageSize={setPageSize}
          search={tableSearch}
          onSearch={setTableSearch}
        />

        <div className="overflow-x-auto">
          <table className="w-full text-xs sm:text-sm">
            <thead className="bg-gray-50/70 dark:bg-gray-700/40 border-b border-[#e6e8ee] dark:border-gray-700">
              <tr>
                <th className="text-center px-3 py-2.5 text-[11px] uppercase tracking-wide font-semibold text-gray-500 dark:text-gray-400 w-12">S.No</th>
                <SortTh label="Product" sortKey="name" activeKey={sortKey} dir={sortDir} onSort={handleSort} className="px-4" />
                <SortTh label="Category" sortKey="category_name" activeKey={sortKey} dir={sortDir} onSort={handleSort} className="px-3" />
                <SortTh label="Base unit" sortKey="unit" activeKey={sortKey} dir={sortDir} onSort={handleSort} className="px-3" />
                <SortTh label="Best before" sortKey="best_before" activeKey={sortKey} dir={sortDir} onSort={handleSort} className="px-3" />
                <SortTh label="Retail (incl. GST)" sortKey="retail_price" activeKey={sortKey} dir={sortDir} onSort={handleSort} align="right" className="px-3" />
                <SortTh label="Wholesale (incl. GST)" sortKey="wholesale_price" activeKey={sortKey} dir={sortDir} onSort={handleSort} align="right" className="px-3" />
                <SortTh label="Stock" sortKey="stock_qty" activeKey={sortKey} dir={sortDir} onSort={handleSort} align="right" className="px-3" />
                <SortTh label="Status" sortKey="status" activeKey={sortKey} dir={sortDir} onSort={handleSort} className="px-3" />
                <th className="text-right px-4 py-2.5 text-[11px] uppercase tracking-wide font-semibold text-gray-500 dark:text-gray-400">
                  Actions
                </th>
              </tr>
            </thead>
            <tbody className="divide-y divide-[#e6e8ee] dark:divide-gray-700">
              {isLoading ? (
                <tr>
                  <td colSpan={10} className="px-4 py-8 text-center text-gray-400">
                    Loading products...
                  </td>
                </tr>
              ) : paginated.length === 0 ? (
                <tr>
                  <td colSpan={10} className="px-4 py-6 text-center text-gray-500 dark:text-gray-400">
                    No records found.
                  </td>
                </tr>
              ) : (
                paginated.map((row, idx) => {
                  const effGst = Number(row.effective_gst ?? row.gst_percent ?? 0);
                  const gstFactor = gstEnabled && !gstInclusive ? 1 + effGst / 100 : 1;
                  const retailInclGst = Math.round(Number(row.retail_price || 0) * gstFactor * 100) / 100;
                  const wholesaleInclGst =
                    Math.round(Number(row.wholesale_price || 0) * gstFactor * 100) / 100;
                  const lowStock = Number(row.stock_qty || 0) <= Number(row.min_stock || 0);

                  return (
                    <tr key={row.id} className="hover:bg-gray-50 dark:hover:bg-gray-700/30">
                      <td className="px-3 py-2.5 text-center text-xs font-semibold text-gray-500 dark:text-gray-400 tabular-nums whitespace-nowrap">{startIdx + idx + 1}</td>
                      <td className="px-4 py-2.5">
                        <div className="flex items-center gap-2.5">
                          {row.image_path ? (
                            <img
                              src={`${ASSET_ORIGIN}/assets/${row.image_path.replace(/^\/+/, '').replace(/^assets\//, '')}`}
                              alt=""
                              className="w-9 h-9 rounded object-cover shrink-0"
                            />
                          ) : (
                            <span className="w-9 h-9 rounded bg-gray-100 dark:bg-gray-700 text-gray-500 flex items-center justify-center shrink-0">
                              <Sprout className="w-4 h-4" />
                            </span>
                          )}
                          <div>
                            <div className="font-semibold text-gray-900 dark:text-white">{row.name}</div>
                            <div className="text-[11px] text-gray-500 dark:text-gray-400">
                              {row.sku || 'No SKU'}
                              {row.barcode ? ` · ${row.barcode}` : ''}
                            </div>
                          </div>
                        </div>
                      </td>
                      <td className="px-3 py-2.5">{row.category_name || '-'}</td>
                      <td className="px-3 py-2.5 whitespace-nowrap">
                        {row.unit_symbol || row.unit_name || '-'}
                      </td>
                      <td className="px-3 py-2.5 whitespace-nowrap">{row.best_before || '-'}</td>
                      <td
                        className="px-3 py-2.5 text-right whitespace-nowrap"
                        title={`Base price ${rsMoney(row.retail_price)}`}
                      >
                        {rsMoney(retailInclGst)}
                      </td>
                      <td
                        className="px-3 py-2.5 text-right whitespace-nowrap"
                        title={`Base price ${rsMoney(row.wholesale_price)}`}
                      >
                        {rsMoney(wholesaleInclGst)}
                      </td>
                      <td
                        className={`px-3 py-2.5 text-right whitespace-nowrap ${
                          lowStock ? 'text-[#dc3545] font-bold' : ''
                        }`}
                      >
                        {fmtNum(row.stock_qty, 2)}
                      </td>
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
                        <div className="inline-flex items-center gap-1">
                          {perms.edit && (
                            <Link
                              to={`/products/${row.id}/edit`}
                              className="p-1.5 rounded border border-[#0d6efd] text-[#0d6efd] hover:bg-[#0d6efd] hover:text-white inline-flex items-center justify-center transition-colors"
                              title="Edit"
                            >
                              <Pen className="w-3.5 h-3.5" />
                            </Link>
                          )}
                          {perms.delete && (
                            <button
                              type="button"
                              disabled={deleteMut.isPending}
                              onClick={() => {
                                if (
                                  window.confirm(
                                    `Delete product "${row.name}"? Products with transactions are archived instead.`
                                  )
                                ) {
                                  deleteMut.mutate(row.id);
                                }
                              }}
                              className="p-1.5 rounded border border-[#dc3545] text-[#dc3545] hover:bg-[#dc3545] hover:text-white inline-flex items-center justify-center transition-colors cursor-pointer disabled:opacity-50"
                              title="Delete or archive"
                            >
                              <Trash2 className="w-3.5 h-3.5" />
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
