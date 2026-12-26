import React, { useEffect, useMemo, useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Link } from 'react-router-dom';
import { Check, Plus, X } from 'lucide-react';
import { api, ApiError } from '@/lib/api';
import { TablePagination, TableToolbar, rsMoney } from '@/components/DataTableControls';

interface RewardClaimRow {
  id: number;
  claim_no: string;
  claim_date: string;
  customer_name?: string | null;
  customer_phone?: string | null;
  points: number;
  status: string;
  notes?: string | null;
  approved_by_name?: string | null;
}

function formatDateShort(dateStr: string | null | undefined): string {
  if (!dateStr) return '-';
  const d = new Date(dateStr.replace(' ', 'T'));
  if (Number.isNaN(d.getTime())) return dateStr;
  return d.toLocaleDateString('en-GB', { day: '2-digit', month: 'short', year: 'numeric' });
}

export function RewardClaimsPage() {
  const qc = useQueryClient();
  const [statusInput, setStatusInput] = useState('');
  const [appliedStatus, setAppliedStatus] = useState('');
  const [pageSize, setPageSize] = useState(25);
  const [tableSearch, setTableSearch] = useState('');
  const [currentPage, setCurrentPage] = useState(1);
  const [feedback, setFeedback] = useState<{ type: 'ok' | 'err'; text: string } | null>(null);

  const { data, isLoading } = useQuery({
    queryKey: ['reward-claims', appliedStatus],
    queryFn: () => {
      const qs = appliedStatus ? `?status=${encodeURIComponent(appliedStatus)}` : '';
      return api.get<{
        ok: boolean;
        data: {
          rows: RewardClaimRow[];
          pending_count: number;
          settings: { rate?: number | string; value?: number | string; expiry_days?: number | string };
          can_claim: boolean;
          can_approve: boolean;
        };
      }>(`/api/v1/reward-claims${qs}`);
    },
  });

  const approveMut = useMutation({
    mutationFn: (id: number) =>
      api.post<{ ok: boolean; message: string }>(`/api/v1/reward-claims/${id}/approve`, {}),
    onSuccess: (res) => {
      void qc.invalidateQueries({ queryKey: ['reward-claims'] });
      void qc.invalidateQueries({ queryKey: ['customers'] });
      setFeedback({ type: 'ok', text: res.message || 'Reward claim approved and points deducted.' });
    },
    onError: (e) =>
      setFeedback({ type: 'err', text: e instanceof ApiError ? e.message : 'Could not approve reward claim.' }),
  });

  const rejectMut = useMutation({
    mutationFn: (id: number) =>
      api.post<{ ok: boolean; message: string }>(`/api/v1/reward-claims/${id}/reject`, {
        reason: 'Rejected by approver',
      }),
    onSuccess: (res) => {
      void qc.invalidateQueries({ queryKey: ['reward-claims'] });
      void qc.invalidateQueries({ queryKey: ['customers'] });
      setFeedback({
        type: 'ok',
        text: res.message || 'Reward claim rejected; points were returned to the customer.',
      });
    },
    onError: (e) =>
      setFeedback({ type: 'err', text: e instanceof ApiError ? e.message : 'Could not reject reward claim.' }),
  });

  const rows = data?.data.rows ?? [];
  const pendingCount = data?.data.pending_count ?? 0;
  const valuePerPoint = Number(data?.data.settings?.value ?? 0);
  const expiryDays = Number(data?.data.settings?.expiry_days ?? 365);
  const canClaim = data?.data.can_claim ?? false;
  const canApprove = data?.data.can_approve ?? false;

  const filtered = useMemo(() => {
    const q = tableSearch.trim().toLowerCase();
    if (!q) return rows;
    return rows.filter(
      (r) =>
        (r.claim_no ?? '').toLowerCase().includes(q) ||
        (r.customer_name ?? '').toLowerCase().includes(q) ||
        (r.customer_phone ?? '').toLowerCase().includes(q) ||
        (r.status ?? '').toLowerCase().includes(q) ||
        (r.notes ?? '').toLowerCase().includes(q)
    );
  }, [rows, tableSearch]);

  const totalEntries = filtered.length;
  const totalPages = Math.max(1, Math.ceil(totalEntries / pageSize));
  const safePage = Math.min(currentPage, totalPages);
  const startIdx = (safePage - 1) * pageSize;
  const paginated = filtered.slice(startIdx, startIdx + pageSize);
  const showingFrom = totalEntries === 0 ? 0 : startIdx + 1;
  const showingTo = Math.min(startIdx + pageSize, totalEntries);

  useEffect(() => {
    setCurrentPage(1);
  }, [tableSearch, pageSize, appliedStatus]);

  const statusBadge = (st: string) => {
    if (st === 'approved') return 'bg-[#198754] text-white';
    if (st === 'rejected') return 'bg-[#dc3545] text-white';
    return 'bg-[#ffc107] text-gray-900';
  };

  return (
    <div className="space-y-4">
      {/* Header Row (1:1 with resources/views/reward_claims/index.php) */}
      <div className="flex flex-wrap items-center justify-between gap-2">
        <div>
          <h4 className="text-xl font-bold text-gray-900 dark:text-white leading-tight">Reward Claims</h4>
          <div className="text-xs text-gray-500 dark:text-gray-400">
            Customer claims are created by staff and approved by a Manager or Administrator.
          </div>
        </div>
        {canClaim && (
          <Link
            to="/reward-claims/create"
            className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md bg-[#0d6efd] hover:bg-[#0b5ed7] text-white text-xs font-semibold shadow-xs"
          >
            <Plus className="w-3.5 h-3.5" /> New Claim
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

      {/* 3 KPI Summary Cards */}
      <div className="grid grid-cols-1 md:grid-cols-3 gap-4">
        <div className="bg-white dark:bg-gray-800 rounded-[14px] border border-[#e6e8ee] dark:border-gray-700 shadow-[0_8px_24px_rgba(15,23,42,0.07)] p-4">
          <div className="text-xs text-gray-500 dark:text-gray-400">Pending claims</div>
          <div className="text-2xl font-bold text-gray-900 dark:text-white mt-0.5">{pendingCount}</div>
        </div>
        <div className="bg-white dark:bg-gray-800 rounded-[14px] border border-[#e6e8ee] dark:border-gray-700 shadow-[0_8px_24px_rgba(15,23,42,0.07)] p-4">
          <div className="text-xs text-gray-500 dark:text-gray-400">Value per point</div>
          <div className="text-2xl font-bold text-gray-900 dark:text-white mt-0.5">{rsMoney(valuePerPoint)}</div>
        </div>
        <div className="bg-white dark:bg-gray-800 rounded-[14px] border border-[#e6e8ee] dark:border-gray-700 shadow-[0_8px_24px_rgba(15,23,42,0.07)] p-4">
          <div className="text-xs text-gray-500 dark:text-gray-400">Expiry window</div>
          <div className="text-2xl font-bold text-gray-900 dark:text-white mt-0.5">{expiryDays} days</div>
        </div>
      </div>

      {/* Status Filter Card */}
      <div className="bg-white dark:bg-gray-800 rounded-[14px] border border-[#e6e8ee] dark:border-gray-700 shadow-[0_8px_24px_rgba(15,23,42,0.07)] p-4">
        <form
          onSubmit={(e) => {
            e.preventDefault();
            setAppliedStatus(statusInput);
          }}
          className="flex flex-wrap items-end gap-3"
        >
          <div className="w-full sm:w-72">
            <label className="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">Status</label>
            <select
              value={statusInput}
              onChange={(e) => setStatusInput(e.target.value)}
              className="w-full h-8 px-2.5 text-xs rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
            >
              <option value="">All claims</option>
              <option value="pending">Pending</option>
              <option value="approved">Approved</option>
              <option value="rejected">Rejected</option>
            </select>
          </div>
          <button
            type="submit"
            className="h-8 px-3 rounded-md border border-[#0d6efd] text-[#0d6efd] hover:bg-blue-50 dark:hover:bg-blue-950/30 text-xs font-medium cursor-pointer"
          >
            Apply
          </button>
        </form>
      </div>

      {/* DataTables Card */}
      <div className="bg-white dark:bg-gray-800 rounded-[14px] border border-[#e6e8ee] dark:border-gray-700 shadow-[0_8px_24px_rgba(15,23,42,0.07)] overflow-hidden">
        <TableToolbar pageSize={pageSize} onPageSize={setPageSize} search={tableSearch} onSearch={setTableSearch} />

        <div className="overflow-x-auto">
          <table className="w-full text-xs sm:text-sm">
            <thead className="bg-gray-50 dark:bg-gray-700/40 text-xs text-gray-500 dark:text-gray-400 border-b border-[#e6e8ee] dark:border-gray-700">
              <tr>
                <th className="text-center px-3 py-2.5 text-[11px] uppercase tracking-wide font-semibold text-gray-500 dark:text-gray-400 w-12">S.No</th>
                <th className="text-left px-4 py-2.5 font-semibold">Claim no.</th>
                <th className="text-left px-3 py-2.5 font-semibold">Date</th>
                <th className="text-left px-3 py-2.5 font-semibold">Customer</th>
                <th className="text-right px-3 py-2.5 font-semibold">Points</th>
                <th className="text-right px-3 py-2.5 font-semibold">Value</th>
                <th className="text-left px-3 py-2.5 font-semibold">Status</th>
                <th className="text-left px-3 py-2.5 font-semibold">Notes</th>
                <th className="text-right px-4 py-2.5 font-semibold">Actions</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-[#e6e8ee] dark:divide-gray-700">
              {isLoading ? (
                <tr>
                  <td colSpan={9} className="px-4 py-8 text-center text-gray-400">
                    Loading reward claims...
                  </td>
                </tr>
              ) : paginated.length === 0 ? (
                <tr>
                  <td colSpan={9} className="px-4 py-8 text-center text-gray-400">
                    No reward claims found.
                  </td>
                </tr>
              ) : (
                paginated.map((row, idx) => (
                  <tr key={row.id} className="hover:bg-gray-50 dark:hover:bg-gray-700/30">
                    <td className="px-3 py-2.5 text-center text-xs font-semibold text-gray-500 dark:text-gray-400 tabular-nums whitespace-nowrap">{startIdx + idx + 1}</td>
                    <td className="px-4 py-2.5 font-semibold whitespace-nowrap">{row.claim_no}</td>
                    <td className="px-3 py-2.5 whitespace-nowrap">{formatDateShort(row.claim_date)}</td>
                    <td className="px-3 py-2.5">
                      <div>{row.customer_name || '-'}</div>
                      {row.customer_phone && (
                        <div className="text-[11px] text-gray-500 dark:text-gray-400">{row.customer_phone}</div>
                      )}
                    </td>
                    <td className="px-3 py-2.5 text-right font-semibold whitespace-nowrap">{row.points}</td>
                    <td className="px-3 py-2.5 text-right whitespace-nowrap">
                      {rsMoney(Number(row.points || 0) * valuePerPoint)}
                    </td>
                    <td className="px-3 py-2.5">
                      <span className={`inline-block px-2 py-0.5 rounded text-[11px] font-semibold capitalize ${statusBadge(row.status)}`}>
                        {row.status}
                      </span>
                    </td>
                    <td className="px-3 py-2.5 text-xs text-gray-500 dark:text-gray-400">{row.notes || '-'}</td>
                    <td className="px-4 py-2.5 text-right whitespace-nowrap">
                      {canApprove && row.status === 'pending' ? (
                        <div className="inline-flex items-center gap-1">
                          <button
                            type="button"
                            disabled={approveMut.isPending || rejectMut.isPending}
                            onClick={() => {
                              if (window.confirm('Approve this reward claim?')) {
                                approveMut.mutate(row.id);
                              }
                            }}
                            className="p-1.5 rounded border border-[#198754] text-[#198754] hover:bg-emerald-50 dark:hover:bg-emerald-950/30 cursor-pointer disabled:opacity-50"
                            title="Approve"
                          >
                            <Check className="w-3.5 h-3.5" />
                          </button>
                          <button
                            type="button"
                            disabled={approveMut.isPending || rejectMut.isPending}
                            onClick={() => {
                              if (window.confirm('Reject this reward claim?')) {
                                rejectMut.mutate(row.id);
                              }
                            }}
                            className="p-1.5 rounded border border-[#dc3545] text-[#dc3545] hover:bg-red-50 dark:hover:bg-red-950/30 cursor-pointer disabled:opacity-50"
                            title="Reject"
                          >
                            <X className="w-3.5 h-3.5" />
                          </button>
                        </div>
                      ) : (
                        <span className="text-xs text-gray-500 dark:text-gray-400">
                          {row.approved_by_name || '-'}
                        </span>
                      )}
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
    </div>
  );
}
