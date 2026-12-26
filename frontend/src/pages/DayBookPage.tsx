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

interface DayBookRow {
  entry_date: string;
  type: string;
  reference: string;
  party?: string | null;
  amount_in: number;
  amount_out: number;
}

function fmtDate(val: string | null | undefined): string {
  if (!val) return '-';
  const d = new Date(val);
  if (Number.isNaN(d.getTime())) return val;
  return d.toLocaleDateString('en-GB', { day: '2-digit', month: 'short', year: 'numeric' });
}

export function DayBookPage() {
  const today = new Date().toISOString().slice(0, 10);
  const [dateInput, setDateInput] = useState(today);
  const [appliedDate, setAppliedDate] = useState(today);

  const [pageSize, setPageSize] = useState(25);
  const [tableSearch, setTableSearch] = useState('');
  const [currentPage, setCurrentPage] = useState(1);
  const [sortKey, setSortKey] = useState<string>('entry_date');
  const [sortDir, setSortDir] = useState<SortDir>('desc');

  const { data, isLoading } = useQuery({
    queryKey: ['accounting', 'day-book', appliedDate],
    queryFn: () =>
      api.get<{ ok: boolean; data: { day_book: DayBookRow[] } }>(`/api/v1/accounting?date=${appliedDate}`),
  });

  const rows = data?.data.day_book ?? [];

  const totals = useMemo(() => {
    let totalIn = 0;
    let totalOut = 0;
    for (const r of rows) {
      totalIn += Number(r.amount_in ?? 0);
      totalOut += Number(r.amount_out ?? 0);
    }
    return { totalIn, totalOut, net: totalIn - totalOut };
  }, [rows]);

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
            (r.party ?? '').toLowerCase().includes(q)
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
        case 'amount_in':
          return compareValues(Number(a.amount_in ?? 0), Number(b.amount_in ?? 0), sortDir);
        case 'amount_out':
          return compareValues(Number(a.amount_out ?? 0), Number(b.amount_out ?? 0), sortDir);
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
        <h4 className="text-[1.45rem] font-semibold text-gray-900 dark:text-white leading-tight">Day Book</h4>
        <div className="text-xs text-gray-500 dark:text-gray-400 mt-0.5">
          All cash-impacting entries for a day.
        </div>
      </div>

      <form
        onSubmit={(e) => {
          e.preventDefault();
          setAppliedDate(dateInput);
          setCurrentPage(1);
        }}
        className="grid grid-cols-1 sm:grid-cols-12 gap-2 text-xs"
      >
        <div className="sm:col-span-3">
          <input type="date" value={dateInput} onChange={(e) => setDateInput(e.target.value)} className="w-full h-9 px-2.5 rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-800" />
        </div>
        <div className="sm:col-span-2">
          <button type="submit" className="w-full h-9 rounded-md bg-[#0d6efd] hover:bg-[#0b5ed7] text-white font-medium cursor-pointer">
            View
          </button>
        </div>
      </form>

      <div className="grid grid-cols-1 md:grid-cols-3 gap-4">
        <div className="bg-white dark:bg-gray-800 rounded-[14px] border border-[#e6e8ee] dark:border-gray-700 shadow-[0_8px_24px_rgba(15,23,42,0.07)] p-4">
          <div className="text-xs text-gray-500 dark:text-gray-400">Total In</div>
          <div className="text-2xl font-semibold text-gray-900 dark:text-white mt-0.5">{rsMoney(totals.totalIn)}</div>
        </div>
        <div className="bg-white dark:bg-gray-800 rounded-[14px] border border-[#e6e8ee] dark:border-gray-700 shadow-[0_8px_24px_rgba(15,23,42,0.07)] p-4">
          <div className="text-xs text-gray-500 dark:text-gray-400">Total Out</div>
          <div className="text-2xl font-semibold text-gray-900 dark:text-white mt-0.5">{rsMoney(totals.totalOut)}</div>
        </div>
        <div className="bg-white dark:bg-gray-800 rounded-[14px] border border-[#e6e8ee] dark:border-gray-700 shadow-[0_8px_24px_rgba(15,23,42,0.07)] p-4">
          <div className="text-xs text-gray-500 dark:text-gray-400">Net</div>
          <div className="text-2xl font-semibold text-gray-900 dark:text-white mt-0.5">{rsMoney(totals.net)}</div>
        </div>
      </div>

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
                <SortTh label="Party/Desc" sortKey="party" activeKey={sortKey} dir={sortDir} onSort={handleSort} className="px-3" />
                <SortTh label="In" sortKey="amount_in" activeKey={sortKey} dir={sortDir} onSort={handleSort} align="right" className="px-3" />
                <SortTh label="Out" sortKey="amount_out" activeKey={sortKey} dir={sortDir} onSort={handleSort} align="right" className="px-4" />
              </tr>
            </thead>
            <tbody className="divide-y divide-[#e6e8ee] dark:divide-gray-700">
              {isLoading ? (
                <tr><td colSpan={7} className="px-4 py-8 text-center text-gray-400">Loading day book...</td></tr>
              ) : paginated.length === 0 ? (
                <tr><td colSpan={7} className="px-4 py-6 text-center text-gray-500">No records found.</td></tr>
              ) : (
                paginated.map((r, idx) => (
                  <tr key={idx} className="hover:bg-gray-50 dark:hover:bg-gray-700/30">
                    <td className="px-3 py-2.5 text-center text-xs font-semibold text-gray-500 dark:text-gray-400 tabular-nums whitespace-nowrap">{startIdx + idx + 1}</td>
                    <td className="px-4 py-2.5 whitespace-nowrap">{fmtDate(r.entry_date)}</td>
                    <td className="px-3 py-2.5">{r.type}</td>
                    <td className="px-3 py-2.5">{r.reference}</td>
                    <td className="px-3 py-2.5">{r.party || '-'}</td>
                    <td className="px-3 py-2.5 text-right whitespace-nowrap">
                      {Number(r.amount_in ?? 0) > 0 ? rsMoney(r.amount_in) : '-'}
                    </td>
                    <td className="px-4 py-2.5 text-right whitespace-nowrap">
                      {Number(r.amount_out ?? 0) > 0 ? rsMoney(r.amount_out) : '-'}
                    </td>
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
