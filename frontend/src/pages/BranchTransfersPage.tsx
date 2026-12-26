import React, { useMemo, useState } from 'react';
import { Link } from 'react-router-dom';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Eye, Plus, Trash2, X } from 'lucide-react';
import { api } from '@/lib/api';
import {
  SortDir,
  SortTh,
  TablePagination,
  TableToolbar,
  compareValues,
  fmtNum,
  statusBadgeClass,
} from '@/components/DataTableControls';

interface BranchTransferRow {
  id: number;
  transfer_no: string;
  to_type?: string;
  from_location: string;
  to_location: string;
  transfer_date: string;
  status: string;
  created_by_name?: string | null;
  received_at?: string | null;
  notes?: string | null;
}

interface BranchTransfersResponse {
  ok: boolean;
  data: {
    rows: BranchTransferRow[];
    is_hub: boolean;
    can_dispatch: boolean;
  };
}

interface TransferInitResponse {
  ok: boolean;
  data: {
    is_hub: boolean;
    default_from_location_id: number;
    from_options: Array<{ id: number; name: string; type: string }>;
    to_options: Array<{ id: number; name: string; type: string }>;
    products: Array<{
      id: number;
      name: string;
      sku?: string;
      base_unit_id?: number;
      unit_id?: number;
      units?: Array<{ unit_id?: number; id?: number; name?: string; symbol?: string }>;
    }>;
  };
}

interface TransferDetailResponse {
  ok: boolean;
  data: {
    transfer: BranchTransferRow & { cancel_reason?: string | null };
    items: Array<{
      product_name: string;
      sku?: string;
      quantity: number | string;
      unit_symbol?: string;
      unit_name?: string;
    }>;
    can_receive: boolean;
    can_cancel: boolean;
  };
}

type SortKey = 'transfer_no' | 'to_type' | 'from_location' | 'to_location' | 'transfer_date' | 'status' | 'created_by_name' | 'received_at';

export function BranchTransfersPage() {
  const qc = useQueryClient();
  const [search, setSearch] = useState('');
  const [perPage, setPerPage] = useState(25);
  const [page, setPage] = useState(1);
  const [sortKey, setSortKey] = useState<SortKey>('transfer_date');
  const [sortDir, setSortDir] = useState<SortDir>('desc');

  const [createOpen, setCreateOpen] = useState(false);
  const [formError, setFormError] = useState('');
  const [form, setForm] = useState({
    from_location_id: '',
    to_location_id: '',
    transfer_date: new Date().toISOString().slice(0, 10),
    notes: '',
    items: [{ product_id: '', unit_id: '', quantity: '' }],
  });

  const [viewId, setViewId] = useState<number | null>(null);
  const [cancelReason, setCancelReason] = useState('');
  const [actionError, setActionError] = useState('');

  const { data, isLoading } = useQuery({
    queryKey: ['branches', 'transfers'],
    queryFn: () => api.get<BranchTransfersResponse>('/api/v1/branches/transfers'),
  });

  const { data: initData } = useQuery({
    queryKey: ['branches', 'transfers', 'init'],
    queryFn: () => api.get<TransferInitResponse>('/api/v1/branches/transfers/init'),
    enabled: createOpen,
  });

  const { data: detailData, isLoading: detailLoading } = useQuery({
    queryKey: ['branches', 'transfers', 'detail', viewId],
    queryFn: () => api.get<TransferDetailResponse>(`/api/v1/branches/transfers/${viewId}`),
    enabled: viewId !== null,
  });

  const createMutation = useMutation({
    mutationFn: (payload: typeof form) =>
      api.post<{ ok: boolean; message: string }>('/api/v1/branches/transfers', {
        from_location_id: Number(payload.from_location_id || 0),
        to_location_id: Number(payload.to_location_id || 0),
        transfer_date: payload.transfer_date,
        notes: payload.notes,
        items: payload.items.map((i) => ({
          product_id: Number(i.product_id || 0),
          unit_id: Number(i.unit_id || 0),
          quantity: Number(i.quantity || 0),
        })),
      }),
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: ['branches', 'transfers'] });
      setCreateOpen(false);
    },
    onError: (err: Error) => setFormError(err.message || 'Failed to dispatch transfer.'),
  });

  const receiveMutation = useMutation({
    mutationFn: (id: number) => api.post<{ ok: boolean; message: string }>(`/api/v1/branches/transfers/${id}/receive`, {}),
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: ['branches', 'transfers'] });
      setViewId(null);
    },
    onError: (err: Error) => setActionError(err.message || 'Failed to receive transfer.'),
  });

  const cancelMutation = useMutation({
    mutationFn: ({ id, reason }: { id: number; reason: string }) =>
      api.post<{ ok: boolean; message: string }>(`/api/v1/branches/transfers/${id}/cancel`, { reason }),
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: ['branches', 'transfers'] });
      setViewId(null);
      setCancelReason('');
    },
    onError: (err: Error) => setActionError(err.message || 'Failed to cancel transfer.'),
  });

  const rows = data?.data.rows ?? [];
  const canDispatch = data?.data.can_dispatch ?? false;
  const init = initData?.data;

  const openCreate = () => {
    setFormError('');
    setForm({
      from_location_id: init?.default_from_location_id ? String(init.default_from_location_id) : '',
      to_location_id: '',
      transfer_date: new Date().toISOString().slice(0, 10),
      notes: '',
      items: [{ product_id: '', unit_id: '', quantity: '' }],
    });
    setCreateOpen(true);
  };

  // Sync default from_location_id once init loads
  if (createOpen && init && !form.from_location_id && init.default_from_location_id) {
    setForm((prev) => ({ ...prev, from_location_id: String(init.default_from_location_id) }));
  }

  const handleSort = (key: string) => {
    const k = key as SortKey;
    if (sortKey === k) setSortDir((d) => (d === 'asc' ? 'desc' : 'asc'));
    else {
      setSortKey(k);
      setSortDir('asc');
    }
    setPage(1);
  };

  const filtered = useMemo(() => {
    const q = search.trim().toLowerCase();
    const list = q
      ? rows.filter((r) =>
          [r.transfer_no, r.from_location, r.to_location, r.transfer_date, r.status, r.created_by_name]
            .filter(Boolean)
            .join(' ')
            .toLowerCase()
            .includes(q)
        )
      : rows;
    return [...list].sort((a, b) => compareValues(a[sortKey] ?? '', b[sortKey] ?? '', sortDir));
  }, [rows, search, sortKey, sortDir]);

  const totalPages = Math.max(1, Math.ceil(filtered.length / perPage));
  const safePage = Math.min(page, totalPages);
  const pageRows = filtered.slice((safePage - 1) * perPage, safePage * perPage);

  return (
    <div className="space-y-4">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h1 className="text-2xl font-bold text-gray-900 dark:text-white">Branch Stock Transfers</h1>
          <p className="text-sm text-gray-500 dark:text-gray-400">
            Hub dispatch to a branch, or branch return to the hub, through audited In Transit stock.
          </p>
        </div>
        <div className="flex items-center gap-2">
          <Link
            to="/branches"
            className="px-3.5 py-2 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 text-gray-700 dark:text-gray-200 hover:bg-gray-50 text-sm font-medium"
          >
            Branches
          </Link>
          {canDispatch && (
            <button
              type="button"
              onClick={openCreate}
              className="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-md bg-[#0d6efd] hover:bg-[#0b5ed7] text-white text-sm font-medium shadow-xs cursor-pointer"
            >
              <Plus className="w-4 h-4" /> New transfer
            </button>
          )}
        </div>
      </div>

      <div className="bg-white dark:bg-gray-800 rounded-xl border border-[#e6e8ee] dark:border-gray-700 shadow-xs overflow-hidden">
        <TableToolbar
          pageSize={perPage}
          onPageSize={(n) => {
            setPerPage(n);
            setPage(1);
          }}
          search={search}
          onSearch={(v) => {
            setSearch(v);
            setPage(1);
          }}
        />
        <div className="overflow-x-auto">
          <table className="w-full text-sm">
            <thead className="bg-gray-50 dark:bg-gray-700/50 border-y border-[#e6e8ee] dark:border-gray-700">
              <tr>
                <th className="text-center px-3 py-2.5 text-[11px] uppercase tracking-wide font-semibold text-gray-500 dark:text-gray-400 w-12">S.No</th>
                <SortTh label="Transfer no." sortKey="transfer_no" activeKey={sortKey} dir={sortDir} onSort={handleSort} />
                <SortTh label="Direction" sortKey="to_type" activeKey={sortKey} dir={sortDir} onSort={handleSort} />
                <SortTh label="From" sortKey="from_location" activeKey={sortKey} dir={sortDir} onSort={handleSort} />
                <SortTh label="To" sortKey="to_location" activeKey={sortKey} dir={sortDir} onSort={handleSort} />
                <SortTh label="Date" sortKey="transfer_date" activeKey={sortKey} dir={sortDir} onSort={handleSort} />
                <SortTh label="Status" sortKey="status" activeKey={sortKey} dir={sortDir} onSort={handleSort} />
                <SortTh label="Created by" sortKey="created_by_name" activeKey={sortKey} dir={sortDir} onSort={handleSort} />
                <SortTh label="Received" sortKey="received_at" activeKey={sortKey} dir={sortDir} onSort={handleSort} />
                <th className="px-4 py-2.5 text-right text-[11px] uppercase tracking-wide font-semibold text-gray-500">Actions</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-[#e6e8ee] dark:divide-gray-700">
              {isLoading ? (
                <tr>
                  <td colSpan={10} className="px-4 py-10 text-center text-gray-400">Loading branch transfers...</td>
                </tr>
              ) : pageRows.length === 0 ? (
                <tr>
                  <td colSpan={10} className="px-4 py-10 text-center text-gray-400">No branch transfers recorded yet.</td>
                </tr>
              ) : (
                pageRows.map((r, idx) => {
                  const direction =
                    r.to_type === 'hub' ? 'Branch → Hub' : r.to_type === 'branch' ? 'Hub → Branch' : '—';
                  return (
                    <tr key={r.id} className="hover:bg-gray-50/70 dark:hover:bg-gray-700/30">
                      <td className="px-3 py-2.5 text-center text-xs font-semibold text-gray-500 dark:text-gray-400 tabular-nums whitespace-nowrap">{(safePage - 1) * perPage + idx + 1}</td>
                      <td className="px-4 py-2.5 font-semibold text-gray-900 dark:text-white">{r.transfer_no}</td>
                      <td className="px-4 py-2.5 text-gray-700 dark:text-gray-300 whitespace-nowrap">{direction}</td>
                      <td className="px-4 py-2.5">{r.from_location}</td>
                      <td className="px-4 py-2.5">{r.to_location}</td>
                      <td className="px-4 py-2.5 whitespace-nowrap text-xs">{r.transfer_date}</td>
                      <td className="px-4 py-2.5">
                        <span className={`inline-block px-2 py-0.5 rounded-full text-[11px] font-semibold capitalize ${statusBadgeClass(r.status)}`}>
                          {r.status}
                        </span>
                      </td>
                      <td className="px-4 py-2.5 text-gray-600 dark:text-gray-300">{r.created_by_name || '—'}</td>
                      <td className="px-4 py-2.5 text-xs text-gray-600 dark:text-gray-300 whitespace-nowrap">{r.received_at || '—'}</td>
                      <td className="px-4 py-2.5 text-right">
                        <button
                          type="button"
                          onClick={() => {
                            setActionError('');
                            setCancelReason('');
                            setViewId(r.id);
                          }}
                          className="inline-flex items-center gap-1 px-2.5 py-1 rounded border border-gray-300 dark:border-gray-600 text-gray-700 dark:text-gray-200 hover:bg-gray-100 dark:hover:bg-gray-700 text-xs font-medium cursor-pointer"
                        >
                          <Eye className="w-3.5 h-3.5" /> View
                        </button>
                      </td>
                    </tr>
                  );
                })
              )}
            </tbody>
          </table>
        </div>
        <TablePagination
          showingFrom={filtered.length === 0 ? 0 : (safePage - 1) * perPage + 1}
          showingTo={Math.min(safePage * perPage, filtered.length)}
          totalEntries={filtered.length}
          safePage={safePage}
          totalPages={totalPages}
          onPage={setPage}
        />
      </div>

      {/* Dispatch Transfer Modal */}
      {createOpen && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
          <div className="bg-white dark:bg-gray-800 rounded-xl border border-[#e6e8ee] dark:border-gray-700 w-full max-w-3xl shadow-xl overflow-hidden">
            <div className="flex items-center justify-between px-5 py-3.5 border-b border-[#e6e8ee] dark:border-gray-700">
              <h2 className="text-base font-bold text-gray-900 dark:text-white">Dispatch Branch Stock</h2>
              <button type="button" onClick={() => setCreateOpen(false)} className="text-gray-400 hover:text-gray-600 cursor-pointer">
                <X className="w-5 h-5" />
              </button>
            </div>
            <form
              onSubmit={(e) => {
                e.preventDefault();
                setFormError('');
                createMutation.mutate(form);
              }}
              className="p-5 space-y-4 max-h-[80vh] overflow-y-auto"
            >
              {formError && (
                <div className="p-3 rounded-lg bg-red-50 border border-red-200 text-red-700 text-xs">{formError}</div>
              )}
              <div className="grid grid-cols-1 sm:grid-cols-3 gap-4">
                <div>
                  <label className="block text-xs font-semibold text-gray-600 dark:text-gray-300 mb-1">From Location *</label>
                  <select
                    required
                    value={form.from_location_id}
                    onChange={(e) => setForm({ ...form, from_location_id: e.target.value })}
                    className="w-full px-3 py-2 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-sm"
                  >
                    <option value="">Select source</option>
                    {(init?.from_options ?? []).map((l) => (
                      <option key={l.id} value={l.id}>{l.name}</option>
                    ))}
                  </select>
                </div>
                <div>
                  <label className="block text-xs font-semibold text-gray-600 dark:text-gray-300 mb-1">To Location *</label>
                  <select
                    required
                    value={form.to_location_id}
                    onChange={(e) => setForm({ ...form, to_location_id: e.target.value })}
                    className="w-full px-3 py-2 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-sm"
                  >
                    <option value="">Select destination</option>
                    {(init?.to_options ?? []).map((l) => (
                      <option key={l.id} value={l.id}>{l.name}</option>
                    ))}
                  </select>
                </div>
                <div>
                  <label className="block text-xs font-semibold text-gray-600 dark:text-gray-300 mb-1">Transfer Date *</label>
                  <input
                    required
                    type="date"
                    value={form.transfer_date}
                    onChange={(e) => setForm({ ...form, transfer_date: e.target.value })}
                    className="w-full px-3 py-2 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-sm"
                  />
                </div>
              </div>

              <div className="space-y-2">
                <div className="flex items-center justify-between">
                  <label className="text-xs font-semibold text-gray-600 dark:text-gray-300">Items *</label>
                  <button
                    type="button"
                    onClick={() =>
                      setForm({ ...form, items: [...form.items, { product_id: '', unit_id: '', quantity: '' }] })
                    }
                    className="text-xs font-semibold text-[#0d6efd] hover:underline cursor-pointer"
                  >
                    + Add row
                  </button>
                </div>
                {form.items.map((item, idx) => {
                  const selectedProduct = (init?.products ?? []).find((p) => String(p.id) === item.product_id);
                  const productUnits = selectedProduct?.units ?? [];
                  return (
                    <div key={idx} className="grid grid-cols-12 gap-2 items-center">
                      <select
                        required
                        value={item.product_id}
                        onChange={(e) => {
                          const pid = e.target.value;
                          const prod = (init?.products ?? []).find((p) => String(p.id) === pid);
                          const defaultUnit = prod?.units?.[0]?.unit_id ?? prod?.units?.[0]?.id ?? prod?.base_unit_id ?? prod?.unit_id ?? '';
                          const next = [...form.items];
                          next[idx] = { ...next[idx], product_id: pid, unit_id: defaultUnit ? String(defaultUnit) : '' };
                          setForm({ ...form, items: next });
                        }}
                        className="col-span-6 px-2.5 py-1.5 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-sm"
                      >
                        <option value="">Select product</option>
                        {(init?.products ?? []).map((p) => (
                          <option key={p.id} value={p.id}>
                            {p.name} {p.sku ? `(${p.sku})` : ''}
                          </option>
                        ))}
                      </select>
                      <select
                        required
                        value={item.unit_id}
                        onChange={(e) => {
                          const next = [...form.items];
                          next[idx] = { ...next[idx], unit_id: e.target.value };
                          setForm({ ...form, items: next });
                        }}
                        className="col-span-3 px-2.5 py-1.5 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-sm"
                      >
                        <option value="">Unit</option>
                        {productUnits.map((u) => {
                          const uid = u.unit_id ?? u.id;
                          return (
                            <option key={uid} value={uid}>
                              {u.symbol || u.name}
                            </option>
                          );
                        })}
                      </select>
                      <input
                        required
                        type="number"
                        step="0.001"
                        min="0.001"
                        placeholder="Qty"
                        value={item.quantity}
                        onChange={(e) => {
                          const next = [...form.items];
                          next[idx] = { ...next[idx], quantity: e.target.value };
                          setForm({ ...form, items: next });
                        }}
                        className="col-span-2 px-2.5 py-1.5 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-sm"
                      />
                      <div className="col-span-1 text-right">
                        {form.items.length > 1 && (
                          <button
                            type="button"
                            onClick={() => setForm({ ...form, items: form.items.filter((_, i) => i !== idx) })}
                            className="p-1.5 text-red-500 hover:text-red-700 cursor-pointer"
                          >
                            <Trash2 className="w-4 h-4" />
                          </button>
                        )}
                      </div>
                    </div>
                  );
                })}
              </div>

              <div>
                <label className="block text-xs font-semibold text-gray-600 dark:text-gray-300 mb-1">Notes</label>
                <textarea
                  rows={2}
                  value={form.notes}
                  onChange={(e) => setForm({ ...form, notes: e.target.value })}
                  className="w-full px-3 py-2 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-sm"
                />
              </div>

              <div className="flex justify-end gap-2 pt-2 border-t border-[#e6e8ee] dark:border-gray-700">
                <button
                  type="button"
                  onClick={() => setCreateOpen(false)}
                  className="px-4 py-2 rounded-md border border-gray-300 dark:border-gray-600 text-sm font-medium cursor-pointer"
                >
                  Cancel
                </button>
                <button
                  type="submit"
                  disabled={createMutation.isPending}
                  className="px-4 py-2 rounded-md bg-[#0d6efd] hover:bg-[#0b5ed7] text-white text-sm font-medium disabled:opacity-50 cursor-pointer"
                >
                  {createMutation.isPending ? 'Dispatching...' : 'Dispatch Stock'}
                </button>
              </div>
            </form>
          </div>
        </div>
      )}

      {/* View / Receive / Cancel Modal */}
      {viewId !== null && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
          <div className="bg-white dark:bg-gray-800 rounded-xl border border-[#e6e8ee] dark:border-gray-700 w-full max-w-2xl shadow-xl overflow-hidden">
            <div className="flex items-center justify-between px-5 py-3.5 border-b border-[#e6e8ee] dark:border-gray-700">
              <h2 className="text-base font-bold text-gray-900 dark:text-white">
                Transfer {detailData?.data.transfer.transfer_no || `#${viewId}`}
              </h2>
              <button type="button" onClick={() => setViewId(null)} className="text-gray-400 hover:text-gray-600 cursor-pointer">
                <X className="w-5 h-5" />
              </button>
            </div>
            <div className="p-5 space-y-4 max-h-[80vh] overflow-y-auto">
              {actionError && (
                <div className="p-3 rounded-lg bg-red-50 border border-red-200 text-red-700 text-xs">{actionError}</div>
              )}
              {detailLoading ? (
                <div className="py-8 text-center text-gray-400 text-sm">Loading transfer details...</div>
              ) : detailData?.data ? (
                <>
                  <div className="grid grid-cols-2 sm:grid-cols-4 gap-3 text-xs">
                    <div>
                      <div className="text-gray-500">From</div>
                      <div className="font-semibold text-gray-900 dark:text-white">{detailData.data.transfer.from_location}</div>
                    </div>
                    <div>
                      <div className="text-gray-500">To</div>
                      <div className="font-semibold text-gray-900 dark:text-white">{detailData.data.transfer.to_location}</div>
                    </div>
                    <div>
                      <div className="text-gray-500">Date</div>
                      <div className="font-semibold text-gray-900 dark:text-white">{detailData.data.transfer.transfer_date}</div>
                    </div>
                    <div>
                      <div className="text-gray-500">Status</div>
                      <span className={`inline-block mt-0.5 px-2 py-0.5 rounded-full text-[11px] font-semibold capitalize ${statusBadgeClass(detailData.data.transfer.status)}`}>
                        {detailData.data.transfer.status}
                      </span>
                    </div>
                  </div>

                  <div className="border border-[#e6e8ee] dark:border-gray-700 rounded-lg overflow-hidden">
                    <table className="w-full text-sm">
                      <thead className="bg-gray-50 dark:bg-gray-700/50 text-[11px] uppercase tracking-wide text-gray-500">
                        <tr>
                          <th className="text-center px-3 py-2 text-[11px] uppercase tracking-wide font-semibold text-gray-500 dark:text-gray-400 w-12">S.No</th>
                          <th className="px-4 py-2 text-left font-semibold">Product</th>
                          <th className="px-4 py-2 text-right font-semibold">Quantity</th>
                        </tr>
                      </thead>
                      <tbody className="divide-y divide-[#e6e8ee] dark:divide-gray-700">
                        {detailData.data.items.map((it, idx) => (
                          <tr key={idx}>
                            <td className="px-3 py-2 text-center text-xs font-semibold text-gray-500 dark:text-gray-400 tabular-nums whitespace-nowrap">{idx + 1}</td>
                            <td className="px-4 py-2 font-medium">{it.product_name}</td>
                            <td className="px-4 py-2 text-right">
                              {fmtNum(it.quantity, 3)} {it.unit_symbol || it.unit_name || ''}
                            </td>
                          </tr>
                        ))}
                      </tbody>
                    </table>
                  </div>

                  {detailData.data.can_cancel && (
                    <div className="pt-2 border-t border-[#e6e8ee] dark:border-gray-700 space-y-2">
                      <label className="block text-xs font-semibold text-gray-600 dark:text-gray-300">Cancel Reason (optional)</label>
                      <div className="flex gap-2">
                        <input
                          value={cancelReason}
                          onChange={(e) => setCancelReason(e.target.value)}
                          placeholder="Reason for cancellation"
                          className="flex-1 px-3 py-1.5 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-sm"
                        />
                        <button
                          type="button"
                          disabled={cancelMutation.isPending}
                          onClick={() => {
                            if (window.confirm('Cancel this transfer and return stock to the sending location?')) {
                              cancelMutation.mutate({ id: detailData.data.transfer.id, reason: cancelReason });
                            }
                          }}
                          className="px-3.5 py-1.5 rounded-md bg-red-600 hover:bg-red-700 text-white text-xs font-semibold cursor-pointer"
                        >
                          Cancel Transfer
                        </button>
                      </div>
                    </div>
                  )}
                </>
              ) : null}
            </div>
            <div className="flex justify-end gap-2 px-5 py-3.5 border-t border-[#e6e8ee] dark:border-gray-700">
              <button
                type="button"
                onClick={() => setViewId(null)}
                className="px-4 py-2 rounded-md border border-gray-300 dark:border-gray-600 text-sm font-medium cursor-pointer"
              >
                Close
              </button>
              {detailData?.data.can_receive && (
                <button
                  type="button"
                  disabled={receiveMutation.isPending}
                  onClick={() => {
                    if (window.confirm('Confirm receipt of all items into destination stock?')) {
                      receiveMutation.mutate(detailData.data.transfer.id);
                    }
                  }}
                  className="px-4 py-2 rounded-md bg-emerald-600 hover:bg-emerald-700 text-white text-sm font-medium disabled:opacity-50 cursor-pointer"
                >
                  {receiveMutation.isPending ? 'Receiving...' : 'Receive Stock'}
                </button>
              )}
            </div>
          </div>
        </div>
      )}
    </div>
  );
}
