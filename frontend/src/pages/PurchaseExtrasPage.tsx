import React, { useState } from 'react';
import { useQuery } from '@tanstack/react-query';
import { api } from '@/lib/api';
import { formatMoney } from '@/lib/pricing';

interface PurchaseExtrasData {
  purchase_orders: Array<{ id: number; po_number?: string; order_no?: string; supplier_name?: string; order_date?: string; total: number; status: string }>;
  purchase_returns: Array<{ id: number; return_no: string; purchase_no?: string; supplier_name?: string; return_date: string; total?: number; total_amount?: number }>;
  supplier_payments: Array<{ id: number; purchase_no: string; supplier_name?: string; payment_date: string; payment_method?: string; amount: number }>;
}

export function PurchaseExtrasPage() {
  const [tab, setTab] = useState<'po' | 'returns' | 'payments'>('po');

  const { data, isLoading } = useQuery({
    queryKey: ['purchase-extras'],
    queryFn: () => api.get<{ ok: boolean; data: PurchaseExtrasData }>('/api/v1/purchase-extras'),
  });

  const d = data?.data;

  return (
    <div className="space-y-4">
      <div className="flex flex-wrap gap-2">
        {(
          [
            ['po', `Purchase Orders (${d?.purchase_orders.length ?? 0})`],
            ['returns', `Purchase Returns (${d?.purchase_returns.length ?? 0})`],
            ['payments', `Supplier Payments (${d?.supplier_payments.length ?? 0})`],
          ] as const
        ).map(([id, label]) => (
          <button
            key={id}
            onClick={() => setTab(id)}
            className={`px-3.5 py-2 rounded-lg text-xs font-bold cursor-pointer ${
              tab === id ? 'bg-[#8a4b18] text-white' : 'bg-white dark:bg-gray-800 border border-[#e6e8ee] dark:border-gray-700'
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
          ) : tab === 'po' ? (
            <table className="w-full text-sm">
              <thead className="bg-gray-50 dark:bg-gray-700/50 text-xs text-gray-500 uppercase">
                <tr>
                  <th className="text-center px-3 py-3 text-[11px] uppercase tracking-wide font-semibold text-gray-500 dark:text-gray-400 w-12">S.No</th>
                  <th className="text-left px-4 py-3 font-semibold">PO #</th>
                  <th className="text-left px-4 py-3 font-semibold">Supplier</th>
                  <th className="text-left px-4 py-3 font-semibold">Date</th>
                  <th className="text-right px-4 py-3 font-semibold">Total</th>
                  <th className="text-center px-4 py-3 font-semibold">Status</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-[#e6e8ee] dark:divide-gray-700">
                {(d?.purchase_orders ?? []).length === 0 ? (
                  <tr><td colSpan={6} className="px-4 py-8 text-center text-gray-400">No purchase orders found.</td></tr>
                ) : (
                  d!.purchase_orders.map((po, idx) => (
                    <tr key={po.id}>
                      <td className="px-3 py-2.5 text-center text-xs font-semibold text-gray-500 dark:text-gray-400 tabular-nums whitespace-nowrap">{idx + 1}</td>
                      <td className="px-4 py-2.5 font-semibold text-[#8a4b18] dark:text-[#f6d365]">{po.po_number || po.order_no || `#${po.id}`}</td>
                      <td className="px-4 py-2.5">{po.supplier_name || '—'}</td>
                      <td className="px-4 py-2.5 text-xs">{po.order_date || '—'}</td>
                      <td className="px-4 py-2.5 text-right font-bold">{formatMoney(po.total)}</td>
                      <td className="px-4 py-2.5 text-center capitalize text-xs">{po.status}</td>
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
                  <th className="text-left px-4 py-3 font-semibold">Purchase #</th>
                  <th className="text-left px-4 py-3 font-semibold">Supplier</th>
                  <th className="text-left px-4 py-3 font-semibold">Date</th>
                  <th className="text-right px-4 py-3 font-semibold">Amount</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-[#e6e8ee] dark:divide-gray-700">
                {(d?.purchase_returns ?? []).length === 0 ? (
                  <tr><td colSpan={6} className="px-4 py-8 text-center text-gray-400">No purchase returns recorded.</td></tr>
                ) : (
                  d!.purchase_returns.map((r, idx) => (
                    <tr key={r.id}>
                      <td className="px-3 py-2.5 text-center text-xs font-semibold text-gray-500 dark:text-gray-400 tabular-nums whitespace-nowrap">{idx + 1}</td>
                      <td className="px-4 py-2.5 font-semibold text-[#8a4b18] dark:text-[#f6d365]">{r.return_no}</td>
                      <td className="px-4 py-2.5 text-xs">{r.purchase_no || '—'}</td>
                      <td className="px-4 py-2.5">{r.supplier_name || '—'}</td>
                      <td className="px-4 py-2.5 text-xs">{r.return_date}</td>
                      <td className="px-4 py-2.5 text-right font-bold">{formatMoney(r.total ?? r.total_amount ?? 0)}</td>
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
                  <th className="text-left px-4 py-3 font-semibold">Date</th>
                  <th className="text-left px-4 py-3 font-semibold">Purchase #</th>
                  <th className="text-left px-4 py-3 font-semibold">Supplier</th>
                  <th className="text-left px-4 py-3 font-semibold">Method</th>
                  <th className="text-right px-4 py-3 font-semibold">Amount</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-[#e6e8ee] dark:divide-gray-700">
                {(d?.supplier_payments ?? []).length === 0 ? (
                  <tr><td colSpan={6} className="px-4 py-8 text-center text-gray-400">No supplier payments recorded.</td></tr>
                ) : (
                  d!.supplier_payments.map((p, idx) => (
                    <tr key={p.id}>
                      <td className="px-3 py-2.5 text-center text-xs font-semibold text-gray-500 dark:text-gray-400 tabular-nums whitespace-nowrap">{idx + 1}</td>
                      <td className="px-4 py-2.5 text-xs">{p.payment_date}</td>
                      <td className="px-4 py-2.5 font-semibold">{p.purchase_no}</td>
                      <td className="px-4 py-2.5">{p.supplier_name || '—'}</td>
                      <td className="px-4 py-2.5 uppercase text-xs">{p.payment_method || '—'}</td>
                      <td className="px-4 py-2.5 text-right font-bold">{formatMoney(p.amount)}</td>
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
