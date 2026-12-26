import React, { useEffect, useMemo, useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Link } from 'react-router-dom';
import { Eye, PackageCheck, Pen, Trash2, X } from 'lucide-react';
import { api, ApiError } from '@/lib/api';
import { StockTabs } from '@/components/StockTabs';
import {
  compareValues,
  fmtNum,
  SortDir,
  SortTh,
  TablePagination,
  TableToolbar,
} from '@/components/DataTableControls';

interface PackingRow {
  id: number;
  transfer_no: string;
  transfer_date: string;
  from_location: string;
  item_count: number;
  total_quantity: number;
  total_base_quantity: number;
  status: string;
  notes?: string | null;
}

export function StockPackingPage() {
  const qc = useQueryClient();
  const [pageSize, setPageSize] = useState(25);
  const [tableSearch, setTableSearch] = useState('');
  const [currentPage, setCurrentPage] = useState(1);
  const [sortKey, setSortKey] = useState<string>('transfer_date');
  const [sortDir, setSortDir] = useState<SortDir>('desc');
  const [viewId, setViewId] = useState<number | null>(null);
  const [feedback, setFeedback] = useState<{ type: 'ok' | 'err'; text: string } | null>(null);

  const { data, isLoading } = useQuery({
    queryKey: ['stock', 'packing'],
    queryFn: () =>
      api.get<{
        ok: boolean;
        data: {
          rows: PackingRow[];
          can_edit: boolean;
          can_delete: boolean;
        };
      }>('/api/v1/stock/packing'),
  });

  const { data: detailRes } = useQuery({
    queryKey: ['stock', 'packing', 'detail', viewId],
    queryFn: () =>
      api.get<{
        ok: boolean;
        data: {
          transfer: PackingRow;
          items: Array<{
            id: number;
            product_name?: string;
            unit_name?: string;
            unit_symbol?: string;
            quantity: number;
            base_quantity: number;
          }>;
        };
      }>(`/api/v1/stock/packing/${viewId}`),
    enabled: viewId !== null,
  });

  const deleteMut = useMutation({
    mutationFn: (id: number) =>
      api.post<{ ok: boolean; message: string }>(`/api/v1/stock/packing/${id}/delete`, {
        reason: 'Cancelled from packing list',
      }),
    onSuccess: (res) => {
      void qc.invalidateQueries({ queryKey: ['stock'] });
      void qc.invalidateQueries({ queryKey: ['products'] });
      setFeedback({ type: 'ok', text: res.message || 'Packing cancelled and bulk stock restored.' });
    },
    onError: (e) =>
      setFeedback({ type: 'err', text: e instanceof ApiError ? e.message : 'Packing could not be cancelled.' }),
  });

  const rows = data?.data.rows ?? [];
  const canEdit = data?.data.can_edit ?? false;
  const canDelete = data?.data.can_delete ?? false;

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
            r.transfer_no.toLowerCase().includes(q) ||
            (r.from_location ?? '').toLowerCase().includes(q) ||
            (r.status ?? '').toLowerCase().includes(q)
        )
      : rows;
    return [...base].sort((a, b) => {
      switch (sortKey) {
        case 'transfer_no':
          return compareValues(a.transfer_no, b.transfer_no, sortDir);
        case 'from_location':
          return compareValues(a.from_location || '', b.from_location || '', sortDir);
        case 'item_count':
          return compareValues(Number(a.item_count ?? 0), Number(b.item_count ?? 0), sortDir);
        case 'total_quantity':
          return compareValues(Number(a.total_quantity ?? 0), Number(b.total_quantity ?? 0), sortDir);
        case 'total_base_quantity':
          return compareValues(Number(a.total_base_quantity ?? 0), Number(b.total_base_quantity ?? 0), sortDir);
        case 'status':
          return compareValues(a.status || '', b.status || '', sortDir);
        case 'transfer_date':
        default:
          return compareValues(a.transfer_date || '', b.transfer_date || '', sortDir);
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

  return (
    <div className="space-y-4">
      <StockTabs active="packing" />

      {/* Header Row (1:1 with resources/views/stock/packing.php) */}
      <div className="flex flex-wrap items-center justify-between gap-2">
        <div>
          <h4 className="text-[1.45rem] font-semibold text-gray-900 dark:text-white leading-tight">Stock Packing</h4>
          <div className="text-xs text-gray-500 dark:text-gray-400 mt-0.5">
            Convert bulk stock into sellable packs. Packed stock is consumed by POS before bulk stock for the same unit.
          </div>
        </div>
        {canEdit && (
          <Link
            to="/stock/packing/create"
            className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md bg-[#0d6efd] hover:bg-[#0b5ed7] text-white text-xs font-medium shadow-xs transition-colors"
          >
            <PackageCheck className="w-3.5 h-3.5" /> New Packing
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
          <button type="button" onClick={() => setFeedback(null)} className="cursor-pointer"><X className="w-3.5 h-3.5" /></button>
        </div>
      )}

      {/* DataTables Card */}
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
                <SortTh label="Packing no" sortKey="transfer_no" activeKey={sortKey} dir={sortDir} onSort={handleSort} className="px-4" />
                <SortTh label="Date" sortKey="transfer_date" activeKey={sortKey} dir={sortDir} onSort={handleSort} className="px-3" />
                <SortTh label="From" sortKey="from_location" activeKey={sortKey} dir={sortDir} onSort={handleSort} className="px-3" />
                <SortTh label="Lines" sortKey="item_count" activeKey={sortKey} dir={sortDir} onSort={handleSort} align="center" className="px-3" />
                <SortTh label="Packs" sortKey="total_quantity" activeKey={sortKey} dir={sortDir} onSort={handleSort} align="right" className="px-3" />
                <SortTh label="Base stock" sortKey="total_base_quantity" activeKey={sortKey} dir={sortDir} onSort={handleSort} align="right" className="px-3" />
                <SortTh label="Status" sortKey="status" activeKey={sortKey} dir={sortDir} onSort={handleSort} className="px-3" />
                <th className="text-right px-4 py-2.5 text-[11px] uppercase tracking-wide font-semibold text-gray-500 dark:text-gray-400">Actions</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-[#e6e8ee] dark:divide-gray-700">
              {isLoading ? (
                <tr><td colSpan={9} className="px-4 py-8 text-center text-gray-400">Loading packing records...</td></tr>
              ) : paginated.length === 0 ? (
                <tr><td colSpan={9} className="px-4 py-6 text-center text-gray-500">No records found.</td></tr>
              ) : (
                paginated.map((row, idx) => (
                  <tr key={row.id} className="hover:bg-gray-50 dark:hover:bg-gray-700/30">
                    <td className="px-3 py-2.5 text-center text-xs font-semibold text-gray-500 dark:text-gray-400 tabular-nums whitespace-nowrap">{startIdx + idx + 1}</td>
                    <td className="px-4 py-2.5 font-semibold whitespace-nowrap">{row.transfer_no}</td>
                    <td className="px-3 py-2.5 whitespace-nowrap">{row.transfer_date}</td>
                    <td className="px-3 py-2.5 whitespace-nowrap">{row.from_location} → Packed Stock</td>
                    <td className="px-3 py-2.5 text-center">{Number(row.item_count ?? 0)}</td>
                    <td className="px-3 py-2.5 text-right whitespace-nowrap">{fmtNum(row.total_quantity, 2)}</td>
                    <td className="px-3 py-2.5 text-right whitespace-nowrap">{fmtNum(row.total_base_quantity, 4)}</td>
                    <td className="px-3 py-2.5">
                      <span className={`inline-block px-2 py-0.5 rounded text-[11px] font-semibold capitalize ${row.status?.toLowerCase() === 'cancelled' ? 'bg-[#dc3545] text-white' : 'bg-[#198754] text-white'}`}>
                        {row.status}
                      </span>
                    </td>
                    <td className="px-4 py-2.5 text-right whitespace-nowrap">
                      <div className="inline-flex items-center gap-1">
                        <button
                          type="button"
                          onClick={() => setViewId(row.id)}
                          className="p-1.5 rounded border border-blue-300 text-blue-600 hover:bg-blue-50 cursor-pointer"
                          title="View packing"
                        >
                          <Eye className="w-3.5 h-3.5" />
                        </button>
                        {canEdit && (
                          <Link
                            to={`/stock/packing/${row.id}/edit`}
                            className="p-1.5 rounded border border-gray-300 text-gray-600 hover:bg-gray-100 inline-flex items-center justify-center"
                            title="Edit packing"
                          >
                            <Pen className="w-3.5 h-3.5" />
                          </Link>
                        )}
                        {canDelete && (
                          <button
                            type="button"
                            disabled={deleteMut.isPending}
                            onClick={() => {
                              if (
                                window.confirm(
                                  `Cancel packing "${row.transfer_no}"? Packed stock will be reversed and bulk stock restored.`
                                )
                              ) {
                                deleteMut.mutate(row.id);
                              }
                            }}
                            className="p-1.5 rounded border border-[#dc3545] text-[#dc3545] hover:bg-red-50 cursor-pointer disabled:opacity-50"
                            title="Cancel packing"
                          >
                            <Trash2 className="w-3.5 h-3.5" />
                          </button>
                        )}
                      </div>
                    </td>
                  </tr>
                ))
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

      {/* View Detail Modal */}
      {viewId !== null && detailRes?.data && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
          <div className="w-full max-w-xl bg-white dark:bg-gray-800 rounded-xl shadow-2xl border border-[#e6e8ee] dark:border-gray-700 overflow-hidden">
            <div className="px-5 py-3.5 border-b border-[#e6e8ee] dark:border-gray-700 flex justify-between items-center">
              <h3 className="font-bold text-sm">Packing {detailRes.data.transfer.transfer_no}</h3>
              <button onClick={() => setViewId(null)} className="cursor-pointer"><X className="w-4 h-4" /></button>
            </div>
            <div className="p-5 space-y-3 text-xs">
              <div className="grid grid-cols-3 gap-2">
                <div><span className="text-gray-500">From:</span> {detailRes.data.transfer.from_location}</div>
                <div><span className="text-gray-500">Date:</span> {detailRes.data.transfer.transfer_date}</div>
                <div className="text-right"><span className="text-gray-500">Status:</span> <strong className="capitalize">{detailRes.data.transfer.status}</strong></div>
              </div>
              <table className="w-full border border-[#e6e8ee] dark:border-gray-700">
                <thead className="bg-gray-50 dark:bg-gray-700/50">
                  <tr>
                    <th className="text-center px-3 py-2 text-[11px] uppercase tracking-wide font-semibold text-gray-500 dark:text-gray-400 w-12">S.No</th>
                    <th className="text-left px-3 py-2">Product</th>
                    <th className="text-left px-2 py-2">Pack unit</th>
                    <th className="text-right px-2 py-2">Packs</th>
                    <th className="text-right px-3 py-2">Base stock</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-[#e6e8ee] dark:divide-gray-700">
                  {detailRes.data.items.map((it, idx) => (
                    <tr key={it.id}>
                      <td className="px-3 py-2 text-center text-xs font-semibold text-gray-500 dark:text-gray-400 tabular-nums whitespace-nowrap">{idx + 1}</td>
                      <td className="px-3 py-2 font-medium">{it.product_name || 'Item'}</td>
                      <td className="px-2 py-2">{it.unit_name || it.unit_symbol || '-'}</td>
                      <td className="px-2 py-2 text-right">{Number(it.quantity).toFixed(2)}</td>
                      <td className="px-3 py-2 text-right font-semibold">{Number(it.base_quantity).toFixed(4)}</td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          </div>
        </div>
      )}
    </div>
  );
}
