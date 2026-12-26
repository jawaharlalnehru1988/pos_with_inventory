import React, { useEffect, useMemo, useState } from 'react';
import { useQuery } from '@tanstack/react-query';
import { Link } from 'react-router-dom';
import { AlertCircle, Trash2 } from 'lucide-react';
import { api } from '@/lib/api';
import { StockTabs } from '@/components/StockTabs';
import {
  compareValues,
  fmtNum,
  rsMoney,
  SortDir,
  SortTh,
  TablePagination,
  TableToolbar,
} from '@/components/DataTableControls';

interface ExpiringRow {
  id: number;
  product_id: number;
  product_name: string;
  batch_no: string;
  location: string;
  expiry_date: string;
  expiry_days: number;
  quantity: number;
  unit_symbol?: string | null;
  purchase_price: number;
}

export function StockExpiryPage() {
  const [daysInput, setDaysInput] = useState('30');
  const [appliedDays, setAppliedDays] = useState(30);
  const [pageSize, setPageSize] = useState(25);
  const [tableSearch, setTableSearch] = useState('');
  const [currentPage, setCurrentPage] = useState(1);
  const [sortKey, setSortKey] = useState<string>('expiry_days');
  const [sortDir, setSortDir] = useState<SortDir>('asc');

  const { data, isLoading } = useQuery({
    queryKey: ['stock', 'expiry', appliedDays],
    queryFn: () =>
      api.get<{
        ok: boolean;
        data: {
          rows: ExpiringRow[];
          days: number;
          best_before_settings?: { enabled: boolean; days: number; critical_days: number; message?: string };
          best_before_summary?: { total: number; expired: number; critical: number; warning: number };
        };
      }>(`/api/v1/stock/expiry?days=${appliedDays}`),
  });

  const rows = data?.data.rows ?? [];
  const bbSettings = data?.data.best_before_settings;
  const bbSummary = data?.data.best_before_summary;
  const criticalDays = bbSettings?.critical_days ?? 7;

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
            r.product_name.toLowerCase().includes(q) ||
            r.batch_no.toLowerCase().includes(q) ||
            (r.location ?? '').toLowerCase().includes(q) ||
            (r.expiry_date ?? '').toLowerCase().includes(q)
        )
      : rows;

    return [...filtered].sort((a, b) => {
      switch (sortKey) {
        case 'product_name':
          return compareValues(a.product_name, b.product_name, sortDir);
        case 'batch_no':
          return compareValues(a.batch_no, b.batch_no, sortDir);
        case 'location':
          return compareValues(a.location || '', b.location || '', sortDir);
        case 'expiry_date':
          return compareValues(a.expiry_date || '', b.expiry_date || '', sortDir);
        case 'quantity':
          return compareValues(Number(a.quantity ?? 0), Number(b.quantity ?? 0), sortDir);
        case 'value':
          return compareValues(
            Number(a.quantity ?? 0) * Number(a.purchase_price ?? 0),
            Number(b.quantity ?? 0) * Number(b.purchase_price ?? 0),
            sortDir
          );
        case 'expiry_days':
        default:
          return compareValues(Number(a.expiry_days ?? 0), Number(b.expiry_days ?? 0), sortDir);
      }
    });
  }, [rows, tableSearch, sortKey, sortDir]);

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
      <StockTabs active="batches" />

      <div className="flex flex-wrap items-center justify-between gap-2">
        <div>
          <h4 className="text-[1.45rem] font-semibold text-gray-900 dark:text-white leading-tight">
            Expiry Management
          </h4>
          <div className="text-xs text-gray-500 dark:text-gray-400 mt-0.5">
            Batches expiring within the selected window. Expired batches appear first.
          </div>
        </div>
        <form
          onSubmit={(e) => {
            e.preventDefault();
            const parsed = Math.max(1, Math.min(365, Number(daysInput) || 30));
            setDaysInput(String(parsed));
            setAppliedDays(parsed);
          }}
          className="inline-flex items-center gap-2 text-xs"
        >
          <span className="text-gray-600 dark:text-gray-300">Within</span>
          <input
            type="number"
            min={1}
            max={365}
            value={daysInput}
            onChange={(e) => setDaysInput(e.target.value)}
            className="w-[84px] h-8 px-2 rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
          />
          <span className="text-gray-600 dark:text-gray-300">days</span>
          <button
            type="submit"
            className="px-3 py-1.5 rounded-md border border-[#0d6efd] text-[#0d6efd] hover:bg-[#0d6efd] hover:text-white font-medium transition-colors cursor-pointer"
          >
            Apply
          </button>
        </form>
      </div>

      {bbSettings?.enabled && (
        <div
          role="status"
          className="px-4 py-2.5 rounded-lg bg-[#fff3cd] dark:bg-amber-900/30 border border-[#ffecb5] dark:border-amber-800 text-[#664d03] dark:text-amber-200 text-xs flex items-center gap-2"
        >
          <AlertCircle className="w-4 h-4 shrink-0" />
          <span>
            <strong>Best Before alerts:</strong> {bbSummary?.total ?? 0} active ({bbSummary?.expired ?? 0}{' '}
            expired, {bbSummary?.critical ?? 0} critical within {criticalDays} days).{' '}
            {bbSettings.message ? `${bbSettings.message} ` : ''}
            <Link to="/settings" className="font-bold underline">
              Customize alerts
            </Link>
          </span>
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
                <SortTh label="Product" sortKey="product_name" activeKey={sortKey} dir={sortDir} onSort={handleSort} className="px-4" />
                <SortTh label="Batch" sortKey="batch_no" activeKey={sortKey} dir={sortDir} onSort={handleSort} className="px-3" />
                <SortTh label="Location" sortKey="location" activeKey={sortKey} dir={sortDir} onSort={handleSort} className="px-3" />
                <SortTh label="Expiry" sortKey="expiry_date" activeKey={sortKey} dir={sortDir} onSort={handleSort} className="px-3" />
                <SortTh label="Days remaining" sortKey="expiry_days" activeKey={sortKey} dir={sortDir} onSort={handleSort} className="px-3" />
                <SortTh label="Quantity" sortKey="quantity" activeKey={sortKey} dir={sortDir} onSort={handleSort} align="right" className="px-3" />
                <SortTh label="Value at risk" sortKey="value" activeKey={sortKey} dir={sortDir} onSort={handleSort} align="right" className="px-3" />
                <th className="text-right px-4 py-2.5 text-[11px] uppercase tracking-wide font-semibold text-gray-500 dark:text-gray-400">
                  Actions
                </th>
              </tr>
            </thead>
            <tbody className="divide-y divide-[#e6e8ee] dark:divide-gray-700">
              {isLoading ? (
                <tr>
                  <td colSpan={9} className="px-4 py-8 text-center text-gray-400">
                    Loading expiring batches...
                  </td>
                </tr>
              ) : paginated.length === 0 ? (
                <tr>
                  <td colSpan={9} className="px-4 py-6 text-center text-gray-500 dark:text-gray-400">
                    No records found.
                  </td>
                </tr>
              ) : (
                paginated.map((row, idx) => {
                  const daysLeft = Number(row.expiry_days ?? 0);
                  const badgeCls =
                    daysLeft < 0
                      ? 'bg-[#dc3545] text-white'
                      : daysLeft <= criticalDays
                      ? 'bg-[#ffc107] text-gray-900'
                      : 'bg-[#6c757d] text-white';
                  return (
                    <tr key={row.id} className="hover:bg-gray-50 dark:hover:bg-gray-700/30">
                      <td className="px-3 py-2.5 text-center text-xs font-semibold text-gray-500 dark:text-gray-400 tabular-nums whitespace-nowrap">{startIdx + idx + 1}</td>
                      <td className="px-4 py-2.5 font-semibold text-gray-900 dark:text-white">
                        {row.product_name}
                      </td>
                      <td className="px-3 py-2.5 whitespace-nowrap">{row.batch_no}</td>
                      <td className="px-3 py-2.5 whitespace-nowrap">{row.location}</td>
                      <td className="px-3 py-2.5 whitespace-nowrap">{row.expiry_date}</td>
                      <td className="px-3 py-2.5 whitespace-nowrap">
                        <span className={`inline-block px-2 py-0.5 rounded text-[11px] font-semibold ${badgeCls}`}>
                          {daysLeft < 0 ? `${Math.abs(daysLeft)} days overdue` : `${daysLeft} days`}
                        </span>
                      </td>
                      <td className="px-3 py-2.5 text-right whitespace-nowrap">
                        {fmtNum(row.quantity, 2)} {row.unit_symbol || ''}
                      </td>
                      <td className="px-3 py-2.5 text-right whitespace-nowrap">
                        {rsMoney(Number(row.quantity ?? 0) * Number(row.purchase_price ?? 0))}
                      </td>
                      <td className="px-4 py-2.5 text-right whitespace-nowrap">
                        <Link
                          to={`/stock/adjustments/create?product_id=${row.product_id}&batch_id=${row.id}`}
                          className="inline-flex items-center gap-1 px-2.5 py-1 rounded border border-[#dc3545] text-[#dc3545] hover:bg-[#dc3545] hover:text-white text-xs font-medium transition-colors"
                          title="Deduct or remove this batch"
                        >
                          <Trash2 className="w-3 h-3" /> Adjust
                        </Link>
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
