import React, { useState } from 'react';
import { Link, useNavigate, useParams, useSearchParams } from 'react-router-dom';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { ArrowLeft, Headset, MapPin, Truck, X } from 'lucide-react';
import { api } from '@/lib/api';
import { fmtNum, rsMoney, statusBadgeClass } from '@/components/DataTableControls';

interface BranchCardRow {
  id: number;
  name: string;
  code: string;
  type: string;
  stock_value: number | string;
  active_batches: number | string;
  sales_total: number | string;
  active_users: number | string;
  receivable: number | string;
  payable: number | string;
}

interface SupportSession {
  id?: number;
  location: string;
  hub_user_name: string;
  reason: string;
  started_at: string;
  ended_at?: string | null;
}

interface BranchesIndexResponse {
  ok: boolean;
  data: {
    rows: BranchCardRow[];
    is_hub: boolean;
    support: { location_name?: string; reason?: string; started_at?: string } | null;
    sessions: SupportSession[];
    can_edit_locations: boolean;
    can_support: boolean;
  };
}

interface BranchDetailResponse {
  ok: boolean;
  data: {
    location: { id: number; name: string; code: string; type: string; phone?: string | null; address?: string | null };
    summary: {
      stock_value: number | string;
      stock_batches: number | string;
      sales_total: number | string;
      purchase_total: number | string;
      receivable: number | string;
      payable: number | string;
    };
    transactions: Array<{ txn_date: string; type: string; number: string; party: string; amount: number | string; status: string }>;
    transfers: Array<{ id: number; transfer_no: string; from_location: string; to_location: string; transfer_date: string; status: string }>;
    support: { hub_user_name: string; started_at: string } | null;
    stock: Array<{ product_name?: string; name?: string; sku?: string; quantity?: number | string; stock_qty?: number | string; unit?: string; unit_symbol?: string; stock_value?: number | string; value?: number | string; batch_count?: number | string }>;
    accounts: Array<{ name?: string; account_name?: string; type?: string; balance?: number | string }>;
    users: Array<{ id: number; name: string; username: string; role_name?: string; phone?: string; status: number | string; last_login_at?: string | null }>;
    can_view_accounts: boolean;
    can_manage_users: boolean;
    is_hub: boolean;
  };
}

type DetailTab = 'overview' | 'stock' | 'accounts' | 'users';

export function BranchOperationsPage() {
  const { id } = useParams<{ id?: string }>();
  if (id) {
    return <BranchDetailView branchId={Number(id)} />;
  }
  return <BranchOperationsIndex />;
}

function BranchOperationsIndex() {
  const qc = useQueryClient();
  const [supportTarget, setSupportTarget] = useState<BranchCardRow | null>(null);
  const [reason, setReason] = useState('');
  const [supportError, setSupportError] = useState('');

  const { data, isLoading } = useQuery({
    queryKey: ['branches', 'index'],
    queryFn: () => api.get<BranchesIndexResponse>('/api/v1/branches'),
  });

  const startSupportMutation = useMutation({
    mutationFn: ({ id, reasonText }: { id: number; reasonText: string }) =>
      api.post<{ ok: boolean; message: string }>(`/api/v1/branches/${id}/support/start`, { reason: reasonText }),
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: ['branches'] });
      setSupportTarget(null);
      setReason('');
    },
    onError: (err: Error) => setSupportError(err.message || 'Failed to start support mode.'),
  });

  const stopSupportMutation = useMutation({
    mutationFn: () => api.post<{ ok: boolean; message: string }>('/api/v1/branches/support/stop', {}),
    onSuccess: () => qc.invalidateQueries({ queryKey: ['branches'] }),
  });

  const d = data?.data;
  const rows = d?.rows ?? [];
  const sessions = d?.sessions ?? [];
  const activeSessions = sessions.filter((s) => !s.ended_at);
  const pastSessions = sessions.filter((s) => !!s.ended_at).slice(0, 20);

  return (
    <div className="space-y-4">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h1 className="text-2xl font-bold text-gray-900 dark:text-white">Branch Operations</h1>
          <p className="text-sm text-gray-500 dark:text-gray-400">
            Head office hub, branch stock, accounts, staff and audited remote support.
          </p>
        </div>
        <div className="flex flex-wrap items-center gap-2">
          <Link
            to="/branches/transfers"
            className="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-md bg-[#0d6efd] hover:bg-[#0b5ed7] text-white text-sm font-medium shadow-xs"
          >
            <Truck className="w-4 h-4" /> Stock Transfers
          </Link>
          {d?.is_hub && d?.can_edit_locations && (
            <Link
              to="/branches/locations"
              className="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700 text-sm font-medium"
            >
              <MapPin className="w-4 h-4" /> Locations
            </Link>
          )}
        </div>
      </div>

      {d?.support && (
        <div className="flex flex-wrap items-center justify-between gap-3 p-3.5 rounded-xl bg-amber-50 dark:bg-amber-900/30 border border-amber-300 dark:border-amber-700 text-amber-900 dark:text-amber-200 text-sm">
          <div className="flex items-center gap-2">
            <Headset className="w-4 h-4 shrink-0" />
            <span>
              Remote support active for <strong>{d.support.location_name || 'Branch'}</strong>
              {d.support.reason ? ` — ${d.support.reason}` : ''}
            </span>
          </div>
          <button
            type="button"
            disabled={stopSupportMutation.isPending}
            onClick={() => stopSupportMutation.mutate()}
            className="px-3 py-1 rounded-md bg-amber-700 hover:bg-amber-800 text-white text-xs font-semibold cursor-pointer"
          >
            Exit Support Mode
          </button>
        </div>
      )}

      {isLoading ? (
        <div className="bg-white dark:bg-gray-800 rounded-xl border border-[#e6e8ee] dark:border-gray-700 p-10 text-center text-gray-400 text-sm">
          Loading branches...
        </div>
      ) : rows.length === 0 ? (
        <div className="p-4 rounded-xl bg-sky-50 dark:bg-sky-900/20 border border-sky-200 dark:border-sky-800 text-sky-800 dark:text-sky-200 text-sm">
          No active branches found. Add one from Locations.
        </div>
      ) : (
        <div className="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4">
          {rows.map((row) => (
            <div
              key={row.id}
              className="bg-white dark:bg-gray-800 rounded-xl border border-[#e6e8ee] dark:border-gray-700 shadow-xs flex flex-col justify-between overflow-hidden"
            >
              <div className="px-4 py-3 border-b border-[#e6e8ee] dark:border-gray-700 flex items-center justify-between gap-2 bg-gray-50/60 dark:bg-gray-700/30">
                <h2 className="text-sm font-bold text-gray-900 dark:text-white truncate">{row.name}</h2>
                <span className="px-2 py-0.5 rounded bg-gray-100 dark:bg-gray-700 text-gray-800 dark:text-gray-200 font-mono text-[11px] font-semibold uppercase">
                  {row.code}
                </span>
              </div>
              <div className="p-4 space-y-4">
                <div className="grid grid-cols-2 gap-3 text-sm">
                  <div>
                    <div className="text-xs text-gray-500">Stock value</div>
                    <div className="font-semibold text-gray-900 dark:text-white">{rsMoney(row.stock_value)}</div>
                  </div>
                  <div>
                    <div className="text-xs text-gray-500">Active batches</div>
                    <div className="font-semibold text-gray-900 dark:text-white">{fmtNum(row.active_batches, 0)}</div>
                  </div>
                  <div>
                    <div className="text-xs text-gray-500">Sales</div>
                    <div className="font-semibold text-gray-900 dark:text-white">{rsMoney(row.sales_total)}</div>
                  </div>
                  <div>
                    <div className="text-xs text-gray-500">Active users</div>
                    <div className="font-semibold text-gray-900 dark:text-white">{fmtNum(row.active_users, 0)}</div>
                  </div>
                  <div>
                    <div className="text-xs text-gray-500">Receivable</div>
                    <div className="font-semibold text-amber-600 dark:text-amber-400">{rsMoney(row.receivable)}</div>
                  </div>
                  <div>
                    <div className="text-xs text-gray-500">Payable</div>
                    <div className="font-semibold text-red-600 dark:text-red-400">{rsMoney(row.payable)}</div>
                  </div>
                </div>
                <div className="flex flex-wrap gap-1.5 pt-1">
                  <Link
                    to={`/branches/${row.id}?tab=overview`}
                    className="px-2.5 py-1 rounded border border-[#0d6efd] text-[#0d6efd] hover:bg-blue-50 dark:hover:bg-blue-900/20 text-xs font-medium"
                  >
                    Overview
                  </Link>
                  <Link
                    to={`/branches/${row.id}?tab=stock`}
                    className="px-2.5 py-1 rounded border border-gray-300 dark:border-gray-600 text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700 text-xs font-medium"
                  >
                    Stock
                  </Link>
                  <Link
                    to={`/branches/${row.id}?tab=accounts`}
                    className="px-2.5 py-1 rounded border border-sky-500 text-sky-600 dark:text-sky-400 hover:bg-sky-50 dark:hover:bg-sky-900/20 text-xs font-medium"
                  >
                    Accounts
                  </Link>
                  <Link
                    to={`/branches/${row.id}?tab=users`}
                    className="px-2.5 py-1 rounded border border-gray-700 dark:border-gray-400 text-gray-800 dark:text-gray-200 hover:bg-gray-100 dark:hover:bg-gray-700 text-xs font-medium"
                  >
                    Users
                  </Link>
                  {d?.can_support && (
                    <button
                      type="button"
                      onClick={() => {
                        setSupportError('');
                        setReason('');
                        setSupportTarget(row);
                      }}
                      className="inline-flex items-center gap-1 px-2.5 py-1 rounded border border-amber-500 text-amber-700 dark:text-amber-400 hover:bg-amber-50 dark:hover:bg-amber-900/20 text-xs font-medium cursor-pointer"
                    >
                      <Headset className="w-3.5 h-3.5" /> Remote support
                    </button>
                  )}
                </div>
              </div>
            </div>
          ))}
        </div>
      )}

      {d?.is_hub && sessions.length > 0 && (
        <div className="bg-white dark:bg-gray-800 rounded-xl border border-[#e6e8ee] dark:border-gray-700 shadow-xs overflow-hidden">
          <div className="px-4 py-3 border-b border-[#e6e8ee] dark:border-gray-700 font-semibold text-sm text-gray-900 dark:text-white">
            Remote support history
          </div>
          <div className="overflow-x-auto">
            <table className="w-full text-sm">
              <thead className="bg-gray-50 dark:bg-gray-700/50 text-[11px] uppercase tracking-wide text-gray-500">
                <tr>
                  <th className="text-center px-3 py-2.5 text-[11px] uppercase tracking-wide font-semibold text-gray-500 dark:text-gray-400 w-12">S.No</th>
                  <th className="px-4 py-2.5 text-left font-semibold">Branch</th>
                  <th className="px-4 py-2.5 text-left font-semibold">Hub user</th>
                  <th className="px-4 py-2.5 text-left font-semibold">Reason</th>
                  <th className="px-4 py-2.5 text-left font-semibold">Started</th>
                  <th className="px-4 py-2.5 text-left font-semibold">Ended</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-[#e6e8ee] dark:divide-gray-700">
                {activeSessions.map((s, idx) => (
                  <tr key={`a-${idx}`} className="bg-amber-50/70 dark:bg-amber-900/20">
                    <td className="px-3 py-2.5 text-center text-xs font-semibold text-gray-500 dark:text-gray-400 tabular-nums whitespace-nowrap">{idx + 1}</td>
                    <td className="px-4 py-2.5 font-medium">{s.location}</td>
                    <td className="px-4 py-2.5">{s.hub_user_name}</td>
                    <td className="px-4 py-2.5">{s.reason}</td>
                    <td className="px-4 py-2.5 text-xs">{s.started_at}</td>
                    <td className="px-4 py-2.5 font-semibold text-amber-700 dark:text-amber-300">Active</td>
                  </tr>
                ))}
                {pastSessions.map((s, idx) => (
                  <tr key={`p-${idx}`}>
                    <td className="px-3 py-2.5 text-center text-xs font-semibold text-gray-500 dark:text-gray-400 tabular-nums whitespace-nowrap">{activeSessions.length + idx + 1}</td>
                    <td className="px-4 py-2.5">{s.location}</td>
                    <td className="px-4 py-2.5">{s.hub_user_name}</td>
                    <td className="px-4 py-2.5">{s.reason}</td>
                    <td className="px-4 py-2.5 text-xs">{s.started_at}</td>
                    <td className="px-4 py-2.5 text-xs">{s.ended_at}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </div>
      )}

      {supportTarget && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
          <div className="bg-white dark:bg-gray-800 rounded-xl border border-[#e6e8ee] dark:border-gray-700 w-full max-w-md shadow-xl overflow-hidden">
            <div className="flex items-center justify-between px-5 py-3.5 border-b border-[#e6e8ee] dark:border-gray-700">
              <h2 className="text-base font-bold text-gray-900 dark:text-white">
                Remote Support - {supportTarget.name}
              </h2>
              <button type="button" onClick={() => setSupportTarget(null)} className="text-gray-400 hover:text-gray-600 cursor-pointer">
                <X className="w-5 h-5" />
              </button>
            </div>
            <form
              onSubmit={(e) => {
                e.preventDefault();
                setSupportError('');
                startSupportMutation.mutate({ id: supportTarget.id, reasonText: reason });
              }}
              className="p-5 space-y-4"
            >
              {supportError && (
                <div className="p-3 rounded-lg bg-red-50 border border-red-200 text-red-700 text-xs">{supportError}</div>
              )}
              <p className="text-xs text-gray-600 dark:text-gray-300">
                All actions taken while operating <strong>{supportTarget.name}</strong> in remote support mode are logged in the audit trail.
              </p>
              <div>
                <label className="block text-xs font-semibold text-gray-600 dark:text-gray-300 mb-1">Reason for support *</label>
                <textarea
                  required
                  rows={3}
                  value={reason}
                  onChange={(e) => setReason(e.target.value)}
                  placeholder="Describe why you are entering branch support mode..."
                  className="w-full px-3 py-2 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-sm"
                />
              </div>
              <div className="flex justify-end gap-2 pt-2 border-t border-[#e6e8ee] dark:border-gray-700">
                <button
                  type="button"
                  onClick={() => setSupportTarget(null)}
                  className="px-4 py-2 rounded-md border border-gray-300 dark:border-gray-600 text-sm font-medium cursor-pointer"
                >
                  Cancel
                </button>
                <button
                  type="submit"
                  disabled={startSupportMutation.isPending}
                  className="px-4 py-2 rounded-md bg-[#0d6efd] hover:bg-[#0b5ed7] text-white text-sm font-medium disabled:opacity-50 cursor-pointer"
                >
                  {startSupportMutation.isPending ? 'Starting...' : 'Enter Support Mode'}
                </button>
              </div>
            </form>
          </div>
        </div>
      )}
    </div>
  );
}

function BranchDetailView({ branchId }: { branchId: number }) {
  const navigate = useNavigate();
  const [searchParams, setSearchParams] = useSearchParams();
  const activeTab = (searchParams.get('tab') as DetailTab) || 'overview';

  const { data, isLoading } = useQuery({
    queryKey: ['branches', 'detail', branchId],
    queryFn: () => api.get<BranchDetailResponse>(`/api/v1/branches/${branchId}`),
  });

  const d = data?.data;

  const setTab = (t: DetailTab) => {
    setSearchParams({ tab: t });
  };

  if (isLoading) {
    return (
      <div className="bg-white dark:bg-gray-800 rounded-xl border border-[#e6e8ee] dark:border-gray-700 p-10 text-center text-gray-400 text-sm">
        Loading branch details...
      </div>
    );
  }

  if (!d) {
    return (
      <div className="space-y-3">
        <div className="p-4 rounded-xl bg-red-50 border border-red-200 text-red-700 text-sm">Branch not found.</div>
        <button
          type="button"
          onClick={() => navigate('/branches')}
          className="px-3.5 py-2 rounded-md border border-gray-300 text-sm cursor-pointer"
        >
          Back to Branches
        </button>
      </div>
    );
  }

  const { location, summary } = d;

  return (
    <div className="space-y-4">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h1 className="text-2xl font-bold text-gray-900 dark:text-white">{location.name} Overview</h1>
          <p className="text-sm text-gray-500">
            <span className="capitalize">{location.type}</span> · Code {location.code}
            {location.phone ? ` · ${location.phone}` : ''}
          </p>
        </div>
        <Link
          to="/branches"
          className="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 text-gray-700 dark:text-gray-200 hover:bg-gray-50 text-sm font-medium"
        >
          <ArrowLeft className="w-4 h-4" /> Branches
        </Link>
      </div>

      {d.support && (
        <div className="p-3 rounded-lg bg-amber-50 border border-amber-200 text-amber-800 text-xs flex items-center gap-2">
          <Headset className="w-4 h-4" />
          <span>
            {d.support.hub_user_name} is currently operating this branch remotely since {d.support.started_at}.
          </span>
        </div>
      )}

      {/* 6 KPI cards */}
      <div className="grid grid-cols-2 lg:grid-cols-3 gap-3">
        {[
          { label: 'Stock value', value: rsMoney(summary.stock_value) },
          { label: 'Active batches', value: fmtNum(summary.stock_batches, 0) },
          { label: 'Sales', value: rsMoney(summary.sales_total) },
          { label: 'Purchases', value: rsMoney(summary.purchase_total) },
          { label: 'Receivable', value: rsMoney(summary.receivable) },
          { label: 'Payable', value: rsMoney(summary.payable) },
        ].map((card) => (
          <div key={card.label} className="bg-white dark:bg-gray-800 rounded-xl border border-[#e6e8ee] dark:border-gray-700 p-4 shadow-xs">
            <div className="text-xs text-gray-500">{card.label}</div>
            <div className="text-lg font-bold text-gray-900 dark:text-white mt-0.5">{card.value}</div>
          </div>
        ))}
      </div>

      {/* Sub-navigation pills */}
      <div className="flex flex-wrap gap-2">
        {(
          [
            ['overview', 'Overview'],
            ['stock', `Stock (${d.stock.length})`],
            ['accounts', `Accounts (${d.accounts.length})`],
            ['users', `Users (${d.users.length})`],
          ] as Array<[DetailTab, string]>
        ).map(([k, label]) => (
          <button
            key={k}
            type="button"
            onClick={() => setTab(k)}
            className={`px-3.5 py-1.5 rounded-md text-xs font-semibold cursor-pointer ${
              activeTab === k
                ? 'bg-[#0d6efd] text-white'
                : 'bg-white dark:bg-gray-800 border border-gray-300 dark:border-gray-600 text-gray-700 dark:text-gray-200 hover:bg-gray-50'
            }`}
          >
            {label}
          </button>
        ))}
        <Link
          to="/branches/transfers"
          className="px-3.5 py-1.5 rounded-md border border-emerald-600 text-emerald-700 dark:text-emerald-400 hover:bg-emerald-50 text-xs font-semibold"
        >
          Stock transfers
        </Link>
      </div>

      {activeTab === 'overview' && (
        <div className="space-y-4">
          <div className="bg-white dark:bg-gray-800 rounded-xl border border-[#e6e8ee] dark:border-gray-700 shadow-xs overflow-hidden">
            <div className="px-4 py-3 border-b border-[#e6e8ee] dark:border-gray-700 font-semibold text-sm">Recent transactions</div>
            <div className="overflow-x-auto">
              <table className="w-full text-sm">
                <thead className="bg-gray-50 dark:bg-gray-700/50 text-[11px] uppercase tracking-wide text-gray-500">
                  <tr>
                    <th className="text-center px-3 py-2.5 text-[11px] uppercase tracking-wide font-semibold text-gray-500 dark:text-gray-400 w-12">S.No</th>
                    <th className="px-4 py-2.5 text-left font-semibold">Date</th>
                    <th className="px-4 py-2.5 text-left font-semibold">Type</th>
                    <th className="px-4 py-2.5 text-left font-semibold">Number</th>
                    <th className="px-4 py-2.5 text-left font-semibold">Party / description</th>
                    <th className="px-4 py-2.5 text-right font-semibold">Amount</th>
                    <th className="px-4 py-2.5 text-left font-semibold">Status</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-[#e6e8ee] dark:divide-gray-700">
                  {d.transactions.length === 0 ? (
                    <tr>
                      <td colSpan={7} className="px-4 py-6 text-center text-gray-400">
                        No transactions recorded for this branch yet.
                      </td>
                    </tr>
                  ) : (
                    d.transactions.map((t, i) => (
                      <tr key={i}>
                        <td className="px-3 py-2 text-center text-xs font-semibold text-gray-500 dark:text-gray-400 tabular-nums whitespace-nowrap">{i + 1}</td>
                        <td className="px-4 py-2 whitespace-nowrap text-xs">{t.txn_date}</td>
                        <td className="px-4 py-2 capitalize">{t.type}</td>
                        <td className="px-4 py-2 font-mono text-xs">{t.number}</td>
                        <td className="px-4 py-2">{t.party}</td>
                        <td className="px-4 py-2 text-right font-medium">{rsMoney(t.amount)}</td>
                        <td className="px-4 py-2 capitalize text-xs">{t.status}</td>
                      </tr>
                    ))
                  )}
                </tbody>
              </table>
            </div>
          </div>

          <div className="bg-white dark:bg-gray-800 rounded-xl border border-[#e6e8ee] dark:border-gray-700 shadow-xs overflow-hidden">
            <div className="px-4 py-3 border-b border-[#e6e8ee] dark:border-gray-700 font-semibold text-sm">Recent branch transfers</div>
            <div className="overflow-x-auto">
              <table className="w-full text-sm">
                <thead className="bg-gray-50 dark:bg-gray-700/50 text-[11px] uppercase tracking-wide text-gray-500">
                  <tr>
                    <th className="text-center px-3 py-2.5 text-[11px] uppercase tracking-wide font-semibold text-gray-500 dark:text-gray-400 w-12">S.No</th>
                    <th className="px-4 py-2.5 text-left font-semibold">No.</th>
                    <th className="px-4 py-2.5 text-left font-semibold">From</th>
                    <th className="px-4 py-2.5 text-left font-semibold">To</th>
                    <th className="px-4 py-2.5 text-left font-semibold">Date</th>
                    <th className="px-4 py-2.5 text-left font-semibold">Status</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-[#e6e8ee] dark:divide-gray-700">
                  {d.transfers.length === 0 ? (
                    <tr>
                      <td colSpan={6} className="px-4 py-6 text-center text-gray-400">No branch transfers yet.</td>
                    </tr>
                  ) : (
                    d.transfers.slice(0, 10).map((t, idx) => (
                      <tr key={t.id}>
                        <td className="px-3 py-2 text-center text-xs font-semibold text-gray-500 dark:text-gray-400 tabular-nums whitespace-nowrap">{idx + 1}</td>
                        <td className="px-4 py-2 font-semibold">{t.transfer_no}</td>
                        <td className="px-4 py-2">{t.from_location}</td>
                        <td className="px-4 py-2">{t.to_location}</td>
                        <td className="px-4 py-2 text-xs">{t.transfer_date}</td>
                        <td className="px-4 py-2">
                          <span className={`inline-block px-2 py-0.5 rounded-full text-[11px] font-semibold capitalize ${statusBadgeClass(t.status)}`}>
                            {t.status}
                          </span>
                        </td>
                      </tr>
                    ))
                  )}
                </tbody>
              </table>
            </div>
          </div>
        </div>
      )}

      {activeTab === 'stock' && (
        <div className="bg-white dark:bg-gray-800 rounded-xl border border-[#e6e8ee] dark:border-gray-700 shadow-xs overflow-hidden">
          <div className="overflow-x-auto">
            <table className="w-full text-sm">
              <thead className="bg-gray-50 dark:bg-gray-700/50 text-[11px] uppercase tracking-wide text-gray-500">
                <tr>
                  <th className="text-center px-3 py-2.5 text-[11px] uppercase tracking-wide font-semibold text-gray-500 dark:text-gray-400 w-12">S.No</th>
                  <th className="px-4 py-2.5 text-left font-semibold">Product</th>
                  <th className="px-4 py-2.5 text-left font-semibold">SKU</th>
                  <th className="px-4 py-2.5 text-right font-semibold">Quantity</th>
                  <th className="px-4 py-2.5 text-right font-semibold">Stock Value</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-[#e6e8ee] dark:divide-gray-700">
                {d.stock.length === 0 ? (
                  <tr>
                    <td colSpan={5} className="px-4 py-8 text-center text-gray-400">No stock found at this location.</td>
                  </tr>
                ) : (
                  d.stock.map((s, i) => (
                    <tr key={i}>
                      <td className="px-3 py-2.5 text-center text-xs font-semibold text-gray-500 dark:text-gray-400 tabular-nums whitespace-nowrap">{i + 1}</td>
                      <td className="px-4 py-2.5 font-semibold">{s.product_name || s.name || '—'}</td>
                      <td className="px-4 py-2.5 font-mono text-xs">{s.sku || '—'}</td>
                      <td className="px-4 py-2.5 text-right">
                        {fmtNum(Number(s.quantity ?? s.stock_qty ?? 0), 3)} {s.unit_symbol || s.unit || ''}
                      </td>
                      <td className="px-4 py-2.5 text-right font-medium">{rsMoney(Number(s.stock_value ?? s.value ?? 0))}</td>
                    </tr>
                  ))
                )}
              </tbody>
            </table>
          </div>
        </div>
      )}

      {activeTab === 'accounts' && (
        <div className="bg-white dark:bg-gray-800 rounded-xl border border-[#e6e8ee] dark:border-gray-700 shadow-xs overflow-hidden">
          <div className="overflow-x-auto">
            <table className="w-full text-sm">
              <thead className="bg-gray-50 dark:bg-gray-700/50 text-[11px] uppercase tracking-wide text-gray-500">
                <tr>
                  <th className="text-center px-3 py-2.5 text-[11px] uppercase tracking-wide font-semibold text-gray-500 dark:text-gray-400 w-12">S.No</th>
                  <th className="px-4 py-2.5 text-left font-semibold">Account</th>
                  <th className="px-4 py-2.5 text-left font-semibold">Type</th>
                  <th className="px-4 py-2.5 text-right font-semibold">Balance</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-[#e6e8ee] dark:divide-gray-700">
                {d.accounts.length === 0 ? (
                  <tr>
                    <td colSpan={4} className="px-4 py-8 text-center text-gray-400">No branch accounts found.</td>
                  </tr>
                ) : (
                  d.accounts.map((a, i) => (
                    <tr key={i}>
                      <td className="px-3 py-2.5 text-center text-xs font-semibold text-gray-500 dark:text-gray-400 tabular-nums whitespace-nowrap">{i + 1}</td>
                      <td className="px-4 py-2.5 font-semibold">{a.name || a.account_name || '—'}</td>
                      <td className="px-4 py-2.5 capitalize">{a.type || '—'}</td>
                      <td className="px-4 py-2.5 text-right font-medium">{rsMoney(Number(a.balance ?? 0))}</td>
                    </tr>
                  ))
                )}
              </tbody>
            </table>
          </div>
        </div>
      )}

      {activeTab === 'users' && (
        <div className="bg-white dark:bg-gray-800 rounded-xl border border-[#e6e8ee] dark:border-gray-700 shadow-xs overflow-hidden">
          <div className="overflow-x-auto">
            <table className="w-full text-sm">
              <thead className="bg-gray-50 dark:bg-gray-700/50 text-[11px] uppercase tracking-wide text-gray-500">
                <tr>
                  <th className="text-center px-3 py-2.5 text-[11px] uppercase tracking-wide font-semibold text-gray-500 dark:text-gray-400 w-12">S.No</th>
                  <th className="px-4 py-2.5 text-left font-semibold">Name</th>
                  <th className="px-4 py-2.5 text-left font-semibold">Username</th>
                  <th className="px-4 py-2.5 text-left font-semibold">Role</th>
                  <th className="px-4 py-2.5 text-left font-semibold">Phone</th>
                  <th className="px-4 py-2.5 text-left font-semibold">Status</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-[#e6e8ee] dark:divide-gray-700">
                {d.users.length === 0 ? (
                  <tr>
                    <td colSpan={6} className="px-4 py-8 text-center text-gray-400">No users assigned to this branch.</td>
                  </tr>
                ) : (
                  d.users.map((u, idx) => (
                    <tr key={u.id}>
                      <td className="px-3 py-2.5 text-center text-xs font-semibold text-gray-500 dark:text-gray-400 tabular-nums whitespace-nowrap">{idx + 1}</td>
                      <td className="px-4 py-2.5 font-semibold">{u.name}</td>
                      <td className="px-4 py-2.5 font-mono text-xs">{u.username}</td>
                      <td className="px-4 py-2.5">{u.role_name || '—'}</td>
                      <td className="px-4 py-2.5">{u.phone || '—'}</td>
                      <td className="px-4 py-2.5">
                        <span className={`inline-block px-2 py-0.5 rounded-full text-[11px] font-semibold ${statusBadgeClass(Number(u.status) === 1 ? 'active' : 'inactive')}`}>
                          {Number(u.status) === 1 ? 'Active' : 'Inactive'}
                        </span>
                      </td>
                    </tr>
                  ))
                )}
              </tbody>
            </table>
          </div>
        </div>
      )}
    </div>
  );
}
