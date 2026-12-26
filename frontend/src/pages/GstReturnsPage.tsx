import React, { useState } from 'react';
import { useQuery } from '@tanstack/react-query';
import { Link } from 'react-router-dom';
import { Building2, Download, RotateCw } from 'lucide-react';
import { api } from '@/lib/api';
import { rsMoney } from '@/components/DataTableControls';

interface GstReturnPayload {
  fp?: string;
  gstin?: string;
  warnings?: string[];
  preview?: {
    outward?: { txval?: number; camt?: number; samt?: number; iamt?: number };
    itc_net?: { camt?: number; samt?: number; iamt?: number };
    cash_payable?: number;
  };
  gstr1?: {
    b2b?: Array<{ ctin?: string; inv?: Array<{ val?: number }> }>;
    b2cl?: Array<{ pos?: string; inv?: Array<{ val?: number }> }>;
    b2cs?: Array<{ pos?: string; rt?: number; txval?: number; camt?: number; samt?: number; iamt?: number }>;
    hsn?: { data?: Array<{ hsn_sc?: string; desc?: string; uqc?: string; qty?: number; rt?: number; txval?: number }> };
  };
  gstr3b?: {
    sup_details?: { osup_det?: { txval?: number; iamt?: number; camt?: number; samt?: number } };
    itc_elg?: {
      itc_avl?: Array<{ iamt?: number; camt?: number; samt?: number }>;
      itc_net?: { iamt?: number; camt?: number; samt?: number };
    };
    tx_pmt?: {
      txpd?: Array<Record<string, { tx?: number; citc?: number; csh?: number }>>;
    };
  };
}

const LEGACY_ORIGIN = import.meta.env.DEV ? 'http://localhost:8088' : '';

export function GstReturnsPage() {
  const defaultPeriod = new Date().toISOString().slice(0, 7);
  const [periodInput, setPeriodInput] = useState(defaultPeriod);
  const [appliedPeriod, setAppliedPeriod] = useState(defaultPeriod);

  const { data, isLoading } = useQuery({
    queryKey: ['gst-returns', appliedPeriod],
    queryFn: () =>
      api.get<{ ok: boolean; period: string; data: GstReturnPayload }>(
        `/api/v1/gst-returns?period=${appliedPeriod}`
      ),
  });

  const d = data?.data;
  const preview = d?.preview;
  const warnings = d?.warnings ?? [];
  const gstr1 = d?.gstr1;
  const gstr3b = d?.gstr3b;

  const outwardGst =
    Number(preview?.outward?.camt ?? 0) +
    Number(preview?.outward?.samt ?? 0) +
    Number(preview?.outward?.iamt ?? 0);
  const netItc =
    Number(preview?.itc_net?.camt ?? 0) +
    Number(preview?.itc_net?.samt ?? 0) +
    Number(preview?.itc_net?.iamt ?? 0);

  const b2bRows = gstr1?.b2b ?? [];
  const b2clRows = gstr1?.b2cl ?? [];
  const b2csRows = gstr1?.b2cs ?? [];
  const hsnRows = gstr1?.hsn?.data ?? [];
  const txpd = gstr3b?.tx_pmt?.txpd?.[0] ?? {};

  return (
    <div className="space-y-4">
      {/* Header + Period Picker (1:1 with resources/views/gst_returns/index.php) */}
      <div className="flex flex-wrap items-center justify-between gap-2">
        <div>
          <h4 className="text-[1.45rem] font-semibold text-gray-900 dark:text-white leading-tight">
            GST Returns
          </h4>
          <div className="text-xs text-gray-500 dark:text-gray-400 mt-0.5">
            GSTR-1 outward supplies and GSTR-3B summary with purchase ITC, in GSTN offline-utility JSON format.
          </div>
        </div>
        <form
          onSubmit={(e) => {
            e.preventDefault();
            setAppliedPeriod(periodInput);
          }}
          className="flex flex-wrap items-end gap-2 text-xs"
        >
          <div>
            <label htmlFor="gstPeriod" className="block text-gray-500 mb-1">
              Return period
            </label>
            <input
              id="gstPeriod"
              type="month"
              required
              value={periodInput}
              onChange={(e) => setPeriodInput(e.target.value)}
              className="h-8 px-2.5 rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-800"
            />
          </div>
          <button
            type="submit"
            className="h-8 px-3 rounded-md bg-[#0d6efd] hover:bg-[#0b5ed7] text-white font-medium inline-flex items-center gap-1.5 cursor-pointer"
          >
            <RotateCw className="w-3.5 h-3.5" /> Preview
          </button>
        </form>
      </div>

      {/* Warnings */}
      {warnings.length > 0 && (
        <div className="px-4 py-3 rounded-lg bg-[#fff3cd] dark:bg-amber-900/30 border border-[#ffecb5] dark:border-amber-800 text-[#664d03] dark:text-amber-200 text-xs">
          <div className="font-semibold mb-1">Review before filing</div>
          <ul className="list-disc pl-5 space-y-0.5">
            {warnings.map((w, idx) => (
              <li key={idx}>{w}</li>
            ))}
          </ul>
        </div>
      )}

      {/* 4 KPI Cards */}
      <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
        <div className="bg-white dark:bg-gray-800 rounded-[14px] border border-[#e6e8ee] dark:border-gray-700 shadow-[0_8px_24px_rgba(15,23,42,0.07)] p-4">
          <div className="text-xs text-gray-500">Period / GSTIN</div>
          <div className="font-semibold text-base text-gray-900 dark:text-white mt-0.5">
            {d?.fp || appliedPeriod}
          </div>
          <div className="text-xs text-gray-500">{d?.gstin || 'GSTIN not set'}</div>
        </div>
        <div className="bg-white dark:bg-gray-800 rounded-[14px] border border-[#e6e8ee] dark:border-gray-700 shadow-[0_8px_24px_rgba(15,23,42,0.07)] p-4">
          <div className="text-xs text-gray-500">Outward taxable value</div>
          <div className="font-semibold text-base text-gray-900 dark:text-white mt-0.5">
            {rsMoney(preview?.outward?.txval)}
          </div>
          <div className="text-xs text-gray-500">GST: {rsMoney(outwardGst)}</div>
        </div>
        <div className="bg-white dark:bg-gray-800 rounded-[14px] border border-[#e6e8ee] dark:border-gray-700 shadow-[0_8px_24px_rgba(15,23,42,0.07)] p-4">
          <div className="text-xs text-gray-500">Net ITC</div>
          <div className="font-semibold text-base text-gray-900 dark:text-white mt-0.5">
            {rsMoney(netItc)}
          </div>
          <div className="text-xs text-gray-500">From received purchases</div>
        </div>
        <div className="bg-white dark:bg-gray-800 rounded-[14px] border border-[#e6e8ee] dark:border-gray-700 shadow-[0_8px_24px_rgba(15,23,42,0.07)] p-4">
          <div className="text-xs text-gray-500">Cash payable</div>
          <div className="font-semibold text-base text-gray-900 dark:text-white mt-0.5">
            {rsMoney(preview?.cash_payable)}
          </div>
          <div className="text-xs text-gray-500">After simplified set-off</div>
        </div>
      </div>

      {/* Download Buttons */}
      <div className="flex flex-wrap gap-2 text-xs">
        <a
          href={`${LEGACY_ORIGIN}/gst-returns/download/gstr1?period=${appliedPeriod}`}
          className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md bg-[#198754] hover:bg-[#157347] text-white font-medium"
        >
          <Download className="w-3.5 h-3.5" /> Download GSTR-1 JSON
        </a>
        <a
          href={`${LEGACY_ORIGIN}/gst-returns/download/gstr3b?period=${appliedPeriod}`}
          className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md border border-[#198754] text-[#198754] hover:bg-[#198754] hover:text-white font-medium transition-colors"
        >
          <Download className="w-3.5 h-3.5" /> Download GSTR-3B JSON
        </a>
        <Link
          to="/settings"
          className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 hover:bg-gray-50 dark:hover:bg-gray-700 text-gray-700 dark:text-gray-200 font-medium"
        >
          <Building2 className="w-3.5 h-3.5" /> Set GSTIN / state
        </Link>
      </div>

      {isLoading ? (
        <div className="bg-white dark:bg-gray-800 rounded-[14px] border border-[#e6e8ee] dark:border-gray-700 p-8 text-center text-gray-400 text-sm">
          Computing GST return for {appliedPeriod}...
        </div>
      ) : (
        <div className="grid grid-cols-1 xl:grid-cols-12 gap-4">
          {/* Left Column: GSTR-1 */}
          <div className="xl:col-span-7 space-y-4">
            <div className="bg-white dark:bg-gray-800 rounded-[14px] border border-[#e6e8ee] dark:border-gray-700 shadow-[0_8px_24px_rgba(15,23,42,0.07)] overflow-hidden">
              <div className="px-4 py-3 border-b border-[#e6e8ee] dark:border-gray-700">
                <h6 className="text-sm font-bold text-gray-900 dark:text-white">GSTR-1 — B2B invoices</h6>
              </div>
              <div className="overflow-x-auto p-3">
                <table className="w-full text-xs">
                  <thead className="border-b border-[#e6e8ee] dark:border-gray-700 text-gray-500">
                    <tr>
                      <th className="text-center px-2 py-2 text-[11px] uppercase tracking-wide font-semibold text-gray-500 dark:text-gray-400 w-12">S.No</th>
                      <th className="text-left py-2 px-2">Recipient GSTIN</th>
                      <th className="text-right py-2 px-2">Invoices</th>
                      <th className="text-right py-2 px-2">Invoice value</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-[#e6e8ee] dark:divide-gray-700">
                    {b2bRows.length === 0 ? (
                      <tr><td colSpan={4} className="py-3 px-2 text-gray-400">No B2B invoices in this period.</td></tr>
                    ) : (
                      b2bRows.map((g, idx) => (
                        <tr key={idx}>
                          <td className="px-2 py-2 text-center text-xs font-semibold text-gray-500 dark:text-gray-400 tabular-nums whitespace-nowrap">{idx + 1}</td>
                          <td className="py-2 px-2">{g.ctin || ''}</td>
                          <td className="py-2 px-2 text-right">{(g.inv ?? []).length}</td>
                          <td className="py-2 px-2 text-right">
                            {rsMoney((g.inv ?? []).reduce((s, inv) => s + Number(inv.val ?? 0), 0))}
                          </td>
                        </tr>
                      ))
                    )}
                  </tbody>
                </table>
              </div>
            </div>

            <div className="bg-white dark:bg-gray-800 rounded-[14px] border border-[#e6e8ee] dark:border-gray-700 shadow-[0_8px_24px_rgba(15,23,42,0.07)] overflow-hidden">
              <div className="px-4 py-3 border-b border-[#e6e8ee] dark:border-gray-700">
                <h6 className="text-sm font-bold text-gray-900 dark:text-white">GSTR-1 — B2C large and B2C small</h6>
              </div>
              <div className="overflow-x-auto p-3">
                <table className="w-full text-xs">
                  <thead className="border-b border-[#e6e8ee] dark:border-gray-700 text-gray-500">
                    <tr>
                      <th className="text-center px-2 py-2 text-[11px] uppercase tracking-wide font-semibold text-gray-500 dark:text-gray-400 w-12">S.No</th>
                      <th className="text-left py-2 px-2">Section</th>
                      <th className="text-left py-2 px-2">POS</th>
                      <th className="text-right py-2 px-2">Rate %</th>
                      <th className="text-right py-2 px-2">Taxable</th>
                      <th className="text-right py-2 px-2">Tax</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-[#e6e8ee] dark:divide-gray-700">
                    {b2clRows.length === 0 && b2csRows.length === 0 ? (
                      <tr><td colSpan={6} className="py-3 px-2 text-gray-400">No B2C supplies in this period.</td></tr>
                    ) : (
                      (() => {
                        let b2cRowNo = 0;
                        return (
                          <>
                            {b2clRows.flatMap((g, gi) =>
                              (g.inv ?? []).map((inv, ii) => {
                                b2cRowNo += 1;
                                return (
                                  <tr key={`b2cl-${gi}-${ii}`}>
                                    <td className="px-2 py-2 text-center text-xs font-semibold text-gray-500 dark:text-gray-400 tabular-nums whitespace-nowrap">{b2cRowNo}</td>
                                    <td className="py-2 px-2">B2CL</td>
                                    <td className="py-2 px-2">{g.pos || ''}</td>
                                    <td className="py-2 px-2 text-right">—</td>
                                    <td className="py-2 px-2 text-right">{rsMoney(inv.val)}</td>
                                    <td className="py-2 px-2 text-right text-gray-400">invoice-wise</td>
                                  </tr>
                                );
                              })
                            )}
                            {b2csRows.map((r, idx) => {
                              b2cRowNo += 1;
                              return (
                                <tr key={`b2cs-${idx}`}>
                                  <td className="px-2 py-2 text-center text-xs font-semibold text-gray-500 dark:text-gray-400 tabular-nums whitespace-nowrap">{b2cRowNo}</td>
                                  <td className="py-2 px-2">B2CS</td>
                                  <td className="py-2 px-2">{r.pos || ''}</td>
                                  <td className="py-2 px-2 text-right">{Number(r.rt ?? 0)}</td>
                                  <td className="py-2 px-2 text-right">{rsMoney(r.txval)}</td>
                                  <td className="py-2 px-2 text-right">
                                    {rsMoney(Number(r.camt ?? 0) + Number(r.samt ?? 0) + Number(r.iamt ?? 0))}
                                  </td>
                                </tr>
                              );
                            })}
                          </>
                        );
                      })()
                    )}
                  </tbody>
                </table>
              </div>
            </div>

            <div className="bg-white dark:bg-gray-800 rounded-[14px] border border-[#e6e8ee] dark:border-gray-700 shadow-[0_8px_24px_rgba(15,23,42,0.07)] overflow-hidden">
              <div className="px-4 py-3 border-b border-[#e6e8ee] dark:border-gray-700">
                <h6 className="text-sm font-bold text-gray-900 dark:text-white">GSTR-1 — HSN summary</h6>
              </div>
              <div className="overflow-x-auto max-h-[420px] p-3">
                <table className="w-full text-xs">
                  <thead className="border-b border-[#e6e8ee] dark:border-gray-700 text-gray-500">
                    <tr>
                      <th className="text-center px-2 py-2 text-[11px] uppercase tracking-wide font-semibold text-gray-500 dark:text-gray-400 w-12">S.No</th>
                      <th className="text-left py-2 px-2">HSN</th>
                      <th className="text-left py-2 px-2">Description</th>
                      <th className="text-left py-2 px-2">UQC</th>
                      <th className="text-right py-2 px-2">Qty</th>
                      <th className="text-right py-2 px-2">Rate %</th>
                      <th className="text-right py-2 px-2">Taxable</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-[#e6e8ee] dark:divide-gray-700">
                    {hsnRows.length === 0 ? (
                      <tr><td colSpan={7} className="py-3 px-2 text-gray-400">No HSN rows in this period.</td></tr>
                    ) : (
                      hsnRows.map((r, idx) => (
                        <tr key={idx}>
                          <td className="px-2 py-2 text-center text-xs font-semibold text-gray-500 dark:text-gray-400 tabular-nums whitespace-nowrap">{idx + 1}</td>
                          <td className="py-2 px-2">{r.hsn_sc || ''}</td>
                          <td className="py-2 px-2">{r.desc || ''}</td>
                          <td className="py-2 px-2">{r.uqc || ''}</td>
                          <td className="py-2 px-2 text-right">{Number(r.qty ?? 0)}</td>
                          <td className="py-2 px-2 text-right">{Number(r.rt ?? 0)}</td>
                          <td className="py-2 px-2 text-right">{rsMoney(r.txval)}</td>
                        </tr>
                      ))
                    )}
                  </tbody>
                </table>
              </div>
            </div>
          </div>

          {/* Right Column: GSTR-3B */}
          <div className="xl:col-span-5 space-y-4">
            <div className="bg-white dark:bg-gray-800 rounded-[14px] border border-[#e6e8ee] dark:border-gray-700 shadow-[0_8px_24px_rgba(15,23,42,0.07)] overflow-hidden">
              <div className="px-4 py-3 border-b border-[#e6e8ee] dark:border-gray-700">
                <h6 className="text-sm font-bold text-gray-900 dark:text-white">GSTR-3B — Table 3.1 and ITC</h6>
              </div>
              <div className="overflow-x-auto p-3">
                <table className="w-full text-xs">
                  <thead className="border-b border-[#e6e8ee] dark:border-gray-700 text-gray-500">
                    <tr>
                      <th className="text-center px-2 py-2 text-[11px] uppercase tracking-wide font-semibold text-gray-500 dark:text-gray-400 w-12">S.No</th>
                      <th className="text-left py-2 px-2">Head</th>
                      <th className="text-right py-2 px-2">Taxable</th>
                      <th className="text-right py-2 px-2">IGST</th>
                      <th className="text-right py-2 px-2">CGST</th>
                      <th className="text-right py-2 px-2">SGST</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-[#e6e8ee] dark:divide-gray-700">
                    <tr>
                      <td className="px-2 py-2 text-center text-xs font-semibold text-gray-500 dark:text-gray-400 tabular-nums whitespace-nowrap">1</td>
                      <td className="py-2 px-2">Outward taxable supplies</td>
                      <td className="py-2 px-2 text-right">{rsMoney(gstr3b?.sup_details?.osup_det?.txval)}</td>
                      <td className="py-2 px-2 text-right">{rsMoney(gstr3b?.sup_details?.osup_det?.iamt)}</td>
                      <td className="py-2 px-2 text-right">{rsMoney(gstr3b?.sup_details?.osup_det?.camt)}</td>
                      <td className="py-2 px-2 text-right">{rsMoney(gstr3b?.sup_details?.osup_det?.samt)}</td>
                    </tr>
                    <tr>
                      <td className="px-2 py-2 text-center text-xs font-semibold text-gray-500 dark:text-gray-400 tabular-nums whitespace-nowrap">2</td>
                      <td className="py-2 px-2">ITC available</td>
                      <td className="py-2 px-2 text-right text-gray-400">—</td>
                      <td className="py-2 px-2 text-right">{rsMoney(gstr3b?.itc_elg?.itc_avl?.[0]?.iamt)}</td>
                      <td className="py-2 px-2 text-right">{rsMoney(gstr3b?.itc_elg?.itc_avl?.[0]?.camt)}</td>
                      <td className="py-2 px-2 text-right">{rsMoney(gstr3b?.itc_elg?.itc_avl?.[0]?.samt)}</td>
                    </tr>
                    <tr className="font-semibold">
                      <td className="px-2 py-2 text-center text-xs font-semibold text-gray-500 dark:text-gray-400 tabular-nums whitespace-nowrap">3</td>
                      <td className="py-2 px-2">Net ITC</td>
                      <td className="py-2 px-2 text-right text-gray-400">—</td>
                      <td className="py-2 px-2 text-right">{rsMoney(gstr3b?.itc_elg?.itc_net?.iamt)}</td>
                      <td className="py-2 px-2 text-right">{rsMoney(gstr3b?.itc_elg?.itc_net?.camt)}</td>
                      <td className="py-2 px-2 text-right">{rsMoney(gstr3b?.itc_elg?.itc_net?.samt)}</td>
                    </tr>
                  </tbody>
                </table>
              </div>
            </div>

            <div className="bg-white dark:bg-gray-800 rounded-[14px] border border-[#e6e8ee] dark:border-gray-700 shadow-[0_8px_24px_rgba(15,23,42,0.07)] overflow-hidden">
              <div className="px-4 py-3 border-b border-[#e6e8ee] dark:border-gray-700">
                <h6 className="text-sm font-bold text-gray-900 dark:text-white">GSTR-3B — Table 6.1 tax payment</h6>
              </div>
              <div className="overflow-x-auto p-3">
                <table className="w-full text-xs">
                  <thead className="border-b border-[#e6e8ee] dark:border-gray-700 text-gray-500">
                    <tr>
                      <th className="text-center px-2 py-2 text-[11px] uppercase tracking-wide font-semibold text-gray-500 dark:text-gray-400 w-12">S.No</th>
                      <th className="text-left py-2 px-2">Head</th>
                      <th className="text-right py-2 px-2">Tax</th>
                      <th className="text-right py-2 px-2">Credit</th>
                      <th className="text-right py-2 px-2">Cash</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-[#e6e8ee] dark:divide-gray-700">
                    {(
                      [
                        ['igst', 'IGST'],
                        ['cgst', 'CGST'],
                        ['sgst', 'SGST'],
                        ['cess', 'Cess'],
                      ] as const
                    ).map(([k, lbl], idx) => {
                      const head = txpd[k] ?? {};
                      return (
                        <tr key={k}>
                          <td className="px-2 py-2 text-center text-xs font-semibold text-gray-500 dark:text-gray-400 tabular-nums whitespace-nowrap">{idx + 1}</td>
                          <td className="py-2 px-2">{lbl}</td>
                          <td className="py-2 px-2 text-right">{rsMoney(head.tx)}</td>
                          <td className="py-2 px-2 text-right">{rsMoney(head.citc)}</td>
                          <td className="py-2 px-2 text-right">{rsMoney(head.csh)}</td>
                        </tr>
                      );
                    })}
                  </tbody>
                </table>
                <div className="text-[11px] text-gray-500 mt-2">
                  Set-off is simplified: IGST credit is applied to IGST, then CGST, then SGST. Verify in the portal before payment.
                </div>
              </div>
            </div>

            <div className="bg-white dark:bg-gray-800 rounded-[14px] border border-[#e6e8ee] dark:border-gray-700 shadow-[0_8px_24px_rgba(15,23,42,0.07)] overflow-hidden">
              <div className="px-4 py-3 border-b border-[#e6e8ee] dark:border-gray-700">
                <h6 className="text-sm font-bold text-gray-900 dark:text-white">JSON preview</h6>
              </div>
              <div className="p-3 space-y-2 text-xs">
                <details>
                  <summary className="cursor-pointer font-medium">GSTR-1 JSON</summary>
                  <pre className="mt-2 p-2 rounded bg-gray-50 dark:bg-gray-900 max-h-[260px] overflow-auto text-[11px]">
                    {JSON.stringify(gstr1 ?? {}, null, 2).slice(0, 20000)}
                  </pre>
                </details>
                <details>
                  <summary className="cursor-pointer font-medium">GSTR-3B JSON</summary>
                  <pre className="mt-2 p-2 rounded bg-gray-50 dark:bg-gray-900 max-h-[260px] overflow-auto text-[11px]">
                    {JSON.stringify(gstr3b ?? {}, null, 2).slice(0, 20000)}
                  </pre>
                </details>
              </div>
            </div>
          </div>
        </div>
      )}
    </div>
  );
}
