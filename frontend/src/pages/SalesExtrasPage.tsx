import React, { useEffect, useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Check, Printer, X } from 'lucide-react';
import { api } from '@/lib/api';
import { formatMoney } from '@/lib/pricing';

export type SalesExtrasTab = 'quotations' | 'returns' | 'credit_notes' | 'payments' | 'rewards';

interface SalesExtrasData {
  quotations: Array<{ id: number; quotation_no: string; customer_name?: string; quotation_date: string; valid_until?: string; total: number; status: string }>;
  sales_returns: Array<{ id: number; return_no: string; invoice_no?: string; customer_name?: string; return_date: string; total_amount?: number; total?: number; status?: string }>;
  credit_notes: Array<{ id: number; note_no: string; customer_name?: string; note_date: string; amount?: number; total?: number; status: string }>;
  customer_payments: Array<{ id: number; receipt_no?: string; customer_name?: string; payment_date: string; amount: number; payment_method?: string }>;
  reward_claims: Array<{ id: number; claim_no?: string; customer_name?: string; points_claimed?: number; points?: number; claim_value?: number; status: string; created_at?: string }>;
  can_approve_rewards: boolean;
}

const PRINT_ORIGIN = import.meta.env.DEV ? 'http://localhost:8088' : '';

export function SalesExtrasPage({ initialTab = 'quotations' }: { initialTab?: SalesExtrasTab }) {
  const qc = useQueryClient();
  const [tab, setTab] = useState<SalesExtrasTab>(initialTab);
  const [toast, setToast] = useState('');

  useEffect(() => {
    setTab(initialTab);
  }, [initialTab]);

  const { data, isLoading } = useQuery({
    queryKey: ['sales-extras'],
    queryFn: () => api.get<{ ok: boolean; data: SalesExtrasData }>('/api/v1/sales-extras'),
  });

  const approveMut = useMutation({
    mutationFn: (id: number) => api.post<{ ok: boolean; message: string }>(`/api/v1/reward-claims/${id}/approve`),
    onSuccess: (res) => {
      void qc.invalidateQueries({ queryKey: ['sales-extras'] });
      setToast(res.message);
      setTimeout(() => setToast(''), 3000);
    },
  });

  const rejectMut = useMutation({
    mutationFn: (id: number) => api.post<{ ok: boolean; message: string }>(`/api/v1/reward-claims/${id}/reject`, { reason: 'Rejected' }),
    onSuccess: (res) => {
      void qc.invalidateQueries({ queryKey: ['sales-extras'] });
      setToast(res.message);
      setTimeout(() => setToast(''), 3000);
    },
  });

  const d = data?.data;

  return (
    <div className="space-y-4">
      {toast && (
        <div className="fixed bottom-5 right-5 z-50 px-4 py-2.5 rounded-xl bg-[#4b260d] text-white text-sm shadow-xl">
          {toast}
        </div>
      )}

      <div className="flex flex-wrap gap-2">
        {(
          [
            ['quotations', `Quotations (${d?.quotations.length ?? 0})`],
            ['returns', `Sales Returns (${d?.sales_returns.length ?? 0})`],
            ['credit_notes', `Credit Notes (${d?.credit_notes.length ?? 0})`],
            ['payments', `Customer Payments (${d?.customer_payments.length ?? 0})`],
            ['rewards', `Reward Claims (${d?.reward_claims.length ?? 0})`],
          ] as Array<[SalesExtrasTab, string]>
        ).map(([id, label]) => (
          <button
            key={id}
            onClick={() => setTab(id)}
            className={`px-3.5 py-2 rounded-lg text-xs font-bold cursor-pointer ${
              tab === id
                ? 'bg-[#8a4b18] text-white'
                : 'bg-white dark:bg-gray-800 border border-[#e6e8ee] dark:border-gray-700'
            }`}
          >
            {label}
          </button>
        ))}
      </div>

      <div className="bg-white dark:bg-gray-800 rounded-xl border border-[#e6e8ee] dark:border-gray-700 overflow-hidden shadow-xs">
        <div className="overflow-x-auto">
          {isLoading ? (
            <div className="p-10 text-center text-gray-400 text-sm">Loading...</div>
          ) : tab === 'quotations' ? (
            <table className="w-full text-sm">
              <thead className="bg-gray-50 dark:bg-gray-700/50 text-xs text-gray-500 uppercase">
                <tr>
                  <th className="text-center px-3 py-3 text-[11px] uppercase tracking-wide font-semibold text-gray-500 dark:text-gray-400 w-12">S.No</th>
                  <th className="text-left px-4 py-3 font-semibold">Quotation #</th>
                  <th className="text-left px-4 py-3 font-semibold">Customer</th>
                  <th className="text-left px-4 py-3 font-semibold">Date</th>
                  <th className="text-right px-4 py-3 font-semibold">Total</th>
                  <th className="text-center px-4 py-3 font-semibold">Status</th>
                  <th className="text-right px-4 py-3 font-semibold">Print</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-[#e6e8ee] dark:divide-gray-700">
                {(d?.quotations ?? []).length === 0 ? (
                  <tr><td colSpan={7} className="px-4 py-8 text-center text-gray-400">No quotations found.</td></tr>
                ) : (
                  d!.quotations.map((q, idx) => (
                    <tr key={q.id}>
                      <td className="px-3 py-2.5 text-center text-xs font-semibold text-gray-500 dark:text-gray-400 tabular-nums whitespace-nowrap">{idx + 1}</td>
                      <td className="px-4 py-2.5 font-semibold text-[#8a4b18] dark:text-[#f6d365]">{q.quotation_no}</td>
                      <td className="px-4 py-2.5">{q.customer_name || 'Walk-in'}</td>
                      <td className="px-4 py-2.5 text-xs">{q.quotation_date}</td>
                      <td className="px-4 py-2.5 text-right font-bold">{formatMoney(q.total)}</td>
                      <td className="px-4 py-2.5 text-center capitalize text-xs">{q.status}</td>
                      <td className="px-4 py-2.5 text-right">
                        <a href={`${PRINT_ORIGIN}/quotations/${q.id}/print`} target="_blank" rel="noreferrer" className="p-1.5 inline-block hover:bg-gray-100 dark:hover:bg-gray-700 rounded">
                          <Printer className="w-4 h-4" />
                        </a>
                      </td>
                    </tr>
                  ))
                )}
              </tbody>
            </table>
          ) : tab === 'returns' ? (
            <table className="w-full text-sm">
              <thead className="bg-gray-50 dark:bg-gray-700/50 text-xs text-gray-500 uppercase">
                <tr>
                  <th className="text-center px-3 py-3 text-[11px] uppercase tracking-wide font-semibold text-gray-500 dark:text-gray-400 w-12">S.No</th>
                  <th className="text-left px-4 py-3 font-semibold">Return #</th>
                  <th className="text-left px-4 py-3 font-semibold">Invoice #</th>
                  <th className="text-left px-4 py-3 font-semibold">Customer</th>
                  <th className="text-left px-4 py-3 font-semibold">Date</th>
                  <th className="text-right px-4 py-3 font-semibold">Amount</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-[#e6e8ee] dark:divide-gray-700">
                {(d?.sales_returns ?? []).length === 0 ? (
                  <tr><td colSpan={6} className="px-4 py-8 text-center text-gray-400">No sales returns recorded.</td></tr>
                ) : (
                  d!.sales_returns.map((r, idx) => (
                    <tr key={r.id}>
                      <td className="px-3 py-2.5 text-center text-xs font-semibold text-gray-500 dark:text-gray-400 tabular-nums whitespace-nowrap">{idx + 1}</td>
                      <td className="px-4 py-2.5 font-semibold text-[#8a4b18] dark:text-[#f6d365]">{r.return_no}</td>
                      <td className="px-4 py-2.5 text-xs">{r.invoice_no || '—'}</td>
                      <td className="px-4 py-2.5">{r.customer_name || 'Cash Sales'}</td>
                      <td className="px-4 py-2.5 text-xs">{r.return_date}</td>
                      <td className="px-4 py-2.5 text-right font-bold">{formatMoney(r.total ?? r.total_amount ?? 0)}</td>
                    </tr>
                  ))
                )}
              </tbody>
            </table>
          ) : tab === 'credit_notes' ? (
            <table className="w-full text-sm">
              <thead className="bg-gray-50 dark:bg-gray-700/50 text-xs text-gray-500 uppercase">
                <tr>
                  <th className="text-center px-3 py-3 text-[11px] uppercase tracking-wide font-semibold text-gray-500 dark:text-gray-400 w-12">S.No</th>
                  <th className="text-left px-4 py-3 font-semibold">Note #</th>
                  <th className="text-left px-4 py-3 font-semibold">Customer</th>
                  <th className="text-left px-4 py-3 font-semibold">Date</th>
                  <th className="text-right px-4 py-3 font-semibold">Amount</th>
                  <th className="text-center px-4 py-3 font-semibold">Status</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-[#e6e8ee] dark:divide-gray-700">
                {(d?.credit_notes ?? []).length === 0 ? (
                  <tr><td colSpan={6} className="px-4 py-8 text-center text-gray-400">No credit notes found.</td></tr>
                ) : (
                  d!.credit_notes.map((n, idx) => (
                    <tr key={n.id}>
                      <td className="px-3 py-2.5 text-center text-xs font-semibold text-gray-500 dark:text-gray-400 tabular-nums whitespace-nowrap">{idx + 1}</td>
                      <td className="px-4 py-2.5 font-semibold text-[#8a4b18] dark:text-[#f6d365]">{n.note_no}</td>
                      <td className="px-4 py-2.5">{n.customer_name || '—'}</td>
                      <td className="px-4 py-2.5 text-xs">{n.note_date}</td>
                      <td className="px-4 py-2.5 text-right font-bold">{formatMoney(n.total ?? n.amount ?? 0)}</td>
                      <td className="px-4 py-2.5 text-center capitalize text-xs">{n.status}</td>
                    </tr>
                  ))
                )}
              </tbody>
            </table>
          ) : tab === 'payments' ? (
            <table className="w-full text-sm">
              <thead className="bg-gray-50 dark:bg-gray-700/50 text-xs text-gray-500 uppercase">
                <tr>
                  <th className="text-center px-3 py-3 text-[11px] uppercase tracking-wide font-semibold text-gray-500 dark:text-gray-400 w-12">S.No</th>
                  <th className="text-left px-4 py-3 font-semibold">Date</th>
                  <th className="text-left px-4 py-3 font-semibold">Customer</th>
                  <th className="text-left px-4 py-3 font-semibold">Method</th>
                  <th className="text-right px-4 py-3 font-semibold">Amount</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-[#e6e8ee] dark:divide-gray-700">
                {(d?.customer_payments ?? []).length === 0 ? (
                  <tr><td colSpan={5} className="px-4 py-8 text-center text-gray-400">No customer payments recorded.</td></tr>
                ) : (
                  d!.customer_payments.map((p, idx) => (
                    <tr key={p.id}>
                      <td className="px-3 py-2.5 text-center text-xs font-semibold text-gray-500 dark:text-gray-400 tabular-nums whitespace-nowrap">{idx + 1}</td>
                      <td className="px-4 py-2.5 text-xs">{p.payment_date}</td>
                      <td className="px-4 py-2.5 font-semibold">{p.customer_name || '—'}</td>
                      <td className="px-4 py-2.5 uppercase text-xs">{p.payment_method || '—'}</td>
                      <td className="px-4 py-2.5 text-right font-bold">{formatMoney(p.amount)}</td>
                    </tr>
                  ))
                )}
              </tbody>
            </table>
          ) : (
            <table className="w-full text-sm">
              <thead className="bg-gray-50 dark:bg-gray-700/50 text-xs text-gray-500 uppercase">
                <tr>
                  <th className="text-center px-3 py-3 text-[11px] uppercase tracking-wide font-semibold text-gray-500 dark:text-gray-400 w-12">S.No</th>
                  <th className="text-left px-4 py-3 font-semibold">Claim #</th>
                  <th className="text-left px-4 py-3 font-semibold">Customer</th>
                  <th className="text-right px-4 py-3 font-semibold">Points</th>
                  <th className="text-right px-4 py-3 font-semibold">Value</th>
                  <th className="text-center px-4 py-3 font-semibold">Status</th>
                  <th className="text-right px-4 py-3 font-semibold">Actions</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-[#e6e8ee] dark:divide-gray-700">
                {(d?.reward_claims ?? []).length === 0 ? (
                  <tr><td colSpan={7} className="px-4 py-8 text-center text-gray-400">No reward claims found.</td></tr>
                ) : (
                  d!.reward_claims.map((r, idx) => (
                    <tr key={r.id}>
                      <td className="px-3 py-2.5 text-center text-xs font-semibold text-gray-500 dark:text-gray-400 tabular-nums whitespace-nowrap">{idx + 1}</td>
                      <td className="px-4 py-2.5 font-semibold">{r.claim_no || `#${r.id}`}</td>
                      <td className="px-4 py-2.5">{r.customer_name || '—'}</td>
                      <td className="px-4 py-2.5 text-right font-bold">{r.points_claimed ?? r.points ?? 0}</td>
                      <td className="px-4 py-2.5 text-right">{formatMoney(r.claim_value ?? 0)}</td>
                      <td className="px-4 py-2.5 text-center capitalize text-xs">{r.status}</td>
                      <td className="px-4 py-2.5 text-right">
                        {d?.can_approve_rewards && r.status === 'pending' && (
                          <div className="inline-flex gap-1">
                            <button onClick={() => approveMut.mutate(r.id)} className="p-1 text-emerald-700 hover:bg-emerald-50 rounded cursor-pointer" title="Approve"><Check className="w-4 h-4" /></button>
                            <button onClick={() => rejectMut.mutate(r.id)} className="p-1 text-red-600 hover:bg-red-50 rounded cursor-pointer" title="Reject"><X className="w-4 h-4" /></button>
                          </div>
                        )}
                      </td>
                    </tr>
                  ))
                )}
              </tbody>
            </table>
          )}
        </div>
      </div>
    </div>
  );
}
