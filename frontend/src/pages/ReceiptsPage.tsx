import React, { useEffect, useMemo, useState } from 'react';
import { useQuery } from '@tanstack/react-query';
import { api } from '@/lib/api';
import {
  compareValues,
  rsMoney,
  SortDir,
  SortTh,
  TablePagination,
  TableToolbar,
} from '@/components/DataTableControls';

interface ReceiptEntryRow {
  entry_date: string;
  type: string;
  reference: string;
  party?: string | null;
  payment_method?: string | null;
  account_name?: string | null;
  amount: number;
}

function fmtDate(val: string | null | undefined): string {
  if (!val) return '-';
  const d = new Date(val);
  if (Number.isNaN(d.getTime())) return val;
  return d.toLocaleDateString('en-GB', { day: '2-digit', month: 'short', year: 'numeric' });
}

export function ReceiptsPage() {
  const today = new Date().toISOString().slice(0, 10);
  const monthStart = `${today.slice(0, 7)}-01`;
  const [from, setFrom] = useState(monthStart);
  const [to, setTo] = useState(today);
  const [applied, setApplied] = useState({ from: monthStart, to: today });

  const [pageSize, setPageSize] = useState(25);
  const [tableSearch, setTableSearch] = useState('');
  const [currentPage, setCurrentPage] = useState(1);
  const [sortKey, setSortKey] = useState<string>('entry_date');
  const [sortDir, setSortDir] = useState<SortDir>('desc');

  const { data, isLoading } = useQuery({
    queryKey: ['accounting', 'receipts', applied.from, applied.to],
    queryFn: () =>
      api.get<{ ok: boolean; data: { rows: ReceiptEntryRow[] } }>(
        `/api/v1/accounting/receipts?from=${applied.from}&to=${applied.to}`
      ),
  });

  const rows = data?.data.rows ?? [];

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
            (r.type ?? '').toLowerCase().includes(q) ||
            (r.reference ?? '').toLowerCase().includes(q) ||
            (r.party ?? '').toLowerCase().includes(q) ||
            (r.payment_method ?? '').toLowerCase().includes(q) ||
            (r.account_name ?? '').toLowerCase().includes(q)
        )
      : rows;
    return [...filtered].sort((a, b) => {
      switch (sortKey) {
        case 'type':
          return compareValues(a.type || '', b.type || '', sortDir);
        case 'reference':
          return compareValues(a.reference || '', b.reference || '', sortDir);
        case 'party':
          return compareValues(a.party || '', b.party || '', sortDir);
        case 'payment_method':
          return compareValues(a.payment_method || '', b.payment_method || '', sortDir);
        case 'account_name':
          return compareValues(a.account_name || '', b.account_name || '', sortDir);
        case 'amount':
          return compareValues(Number(a.amount ?? 0), Number(b.amount ?? 0), sortDir);
        case 'entry_date':
        default:
          return compareValues(a.entry_date || '', b.entry_date || '', sortDir);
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
      <div>
        <h4 className="text-[1.45rem] font-semibold text-gray-900 dark:text-white leading-tight">Receipts</h4>
        <div className="text-xs text-gray-500 dark:text-gray-400 mt-0.5">
          Sale receipts, customer payments and other income.
        </div>
      </div>

      <form
        onSubmit={(e) => {
          e.preventDefault();
          setApplied({ from, to });
          setCurrentPage(1);
        }}
        className="grid grid-cols-1 sm:grid-cols-12 gap-2 text-xs"
      >
        <div className="sm:col-span-3">
          <input type="date" value={from} onChange={(e) => setFrom(e.target.value)} className="w-full h-9 px-2.5 rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-800" />
        </div>
        <div className="sm:col-span-3">
          <input type="date" value={to} onChange={(e) => setTo(e.target.value)} className="w-full h-9 px-2.5 rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-800" />
        </div>
        <div className="sm:col-span-2">
          <button type="submit" className="w-full h-9 rounded-md bg-[#0d6efd] hover:bg-[#0b5ed7] text-white font-medium cursor-pointer">
            Filter
          </button>
        </div>
      </form>

      <div className="bg-white dark:bg-gray-800 rounded-[14px] border border-[#e6e8ee] dark:border-gray-700 shadow-[0_8px_24px_rgba(15,23,42,0.07)] overflow-hidden">
        <TableToolbar pageSize={pageSize} onPageSize={setPageSize} search={tableSearch} onSearch={setTableSearch} />
        <div className="overflow-x-auto">
          <table className="w-full text-xs sm:text-sm">
            <thead className="bg-gray-50/70 dark:bg-gray-700/40 border-b border-[#e6e8ee] dark:border-gray-700">
              <tr>
                <th className="text-center px-3 py-2.5 text-[11px] uppercase tracking-wide font-semibold text-gray-500 dark:text-gray-400 w-12">S.No</th>
                <SortTh label="Date" sortKey="entry_date" activeKey={sortKey} dir={sortDir} onSort={handleSort} className="px-4" />
                <SortTh label="Type" sortKey="type" activeKey={sortKey} dir={sortDir} onSort={handleSort} className="px-3" />
                <SortTh label="Reference" sortKey="reference" activeKey={sortKey} dir={sortDir} onSort={handleSort} className="px-3" />
                <SortTh label="Party" sortKey="party" activeKey={sortKey} dir={sortDir} onSort={handleSort} className="px-3" />
                <SortTh label="Method" sortKey="payment_method" activeKey={sortKey} dir={sortDir} onSort={handleSort} className="px-3" />
                <SortTh label="Account" sortKey="account_name" activeKey={sortKey} dir={sortDir} onSort={handleSort} className="px-3" />
                <SortTh label="Amount" sortKey="amount" activeKey={sortKey} dir={sortDir} onSort={handleSort} align="right" className="px-4" />
              </tr>
            </thead>
            <tbody className="divide-y divide-[#e6e8ee] dark:divide-gray-700">
              {isLoading ? (
                <tr><td colSpan={8} className="px-4 py-8 text-center text-gray-400">Loading receipts...</td></tr>
              ) : paginated.length === 0 ? (
                <tr><td colSpan={8} className="px-4 py-6 text-center text-gray-500">No records found.</td></tr>
              ) : (
                paginated.map((r, idx) => (
                  <tr key={idx} className="hover:bg-gray-50 dark:hover:bg-gray-700/30">
                    <td className="px-3 py-2.5 text-center text-xs font-semibold text-gray-500 dark:text-gray-400 tabular-nums whitespace-nowrap">{startIdx + idx + 1}</td>
                    <td className="px-4 py-2.5 whitespace-nowrap">{fmtDate(r.entry_date)}</td>
                    <td className="px-3 py-2.5">{r.type}</td>
                    <td className="px-3 py-2.5">{r.reference}</td>
                    <td className="px-3 py-2.5">{r.party || '-'}</td>
                    <td className="px-3 py-2.5">{r.payment_method || '-'}</td>
                    <td className="px-3 py-2.5">{r.account_name || '-'}</td>
                    <td className="px-4 py-2.5 text-right whitespace-nowrap">{rsMoney(r.amount)}</td>
                  </tr>
                ))
              )}
            </tbody>
          </table>
        </div>
        <TablePagination showingFrom={showingFrom} showingTo={showingTo} totalEntries={totalEntries} safePage={safePage} totalPages={totalPages} onPage={setCurrentPage} />
      </div>
    </div>
  );
}
