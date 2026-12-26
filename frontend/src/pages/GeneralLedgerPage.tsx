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

interface GeneralLedgerRow {
  entry_date: string;
  entry_no: string;
  code: string;
  account_name: string;
  description?: string | null;
  debit: number;
  credit: number;
}

function fmtDate(val: string | null | undefined): string {
  if (!val) return '-';
  const d = new Date(val);
  if (Number.isNaN(d.getTime())) return val;
  return d.toLocaleDateString('en-GB', { day: '2-digit', month: 'short', year: 'numeric' });
}

export function GeneralLedgerPage() {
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
    queryKey: ['accounting', 'general-ledger', applied.from, applied.to],
    queryFn: () =>
      api.get<{ ok: boolean; data: { general_ledger: GeneralLedgerRow[] } }>(
        `/api/v1/accounting?from=${applied.from}&to=${applied.to}`
      ),
  });

  const rows = data?.data.general_ledger ?? [];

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
            (r.entry_no ?? '').toLowerCase().includes(q) ||
            `${r.code} - ${r.account_name}`.toLowerCase().includes(q) ||
            (r.description ?? '').toLowerCase().includes(q)
        )
      : rows;
    return [...filtered].sort((a, b) => {
      switch (sortKey) {
        case 'entry_no':
          return compareValues(a.entry_no || '', b.entry_no || '', sortDir);
        case 'account':
          return compareValues(`${a.code} - ${a.account_name}`, `${b.code} - ${b.account_name}`, sortDir);
        case 'description':
          return compareValues(a.description || '', b.description || '', sortDir);
        case 'debit':
          return compareValues(Number(a.debit ?? 0), Number(b.debit ?? 0), sortDir);
        case 'credit':
          return compareValues(Number(a.credit ?? 0), Number(b.credit ?? 0), sortDir);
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
        <h4 className="text-[1.45rem] font-semibold text-gray-900 dark:text-white leading-tight">
          General Ledger
        </h4>
        <div className="text-xs text-gray-500 dark:text-gray-400 mt-0.5">
          Posted journal lines from chart of accounts.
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
                <SortTh label="Entry" sortKey="entry_no" activeKey={sortKey} dir={sortDir} onSort={handleSort} className="px-3" />
                <SortTh label="Account" sortKey="account" activeKey={sortKey} dir={sortDir} onSort={handleSort} className="px-3" />
                <SortTh label="Description" sortKey="description" activeKey={sortKey} dir={sortDir} onSort={handleSort} className="px-3" />
                <SortTh label="Debit" sortKey="debit" activeKey={sortKey} dir={sortDir} onSort={handleSort} align="right" className="px-3" />
                <SortTh label="Credit" sortKey="credit" activeKey={sortKey} dir={sortDir} onSort={handleSort} align="right" className="px-4" />
              </tr>
            </thead>
            <tbody className="divide-y divide-[#e6e8ee] dark:divide-gray-700">
              {isLoading ? (
                <tr><td colSpan={7} className="px-4 py-8 text-center text-gray-400">Loading general ledger...</td></tr>
              ) : paginated.length === 0 ? (
                <tr><td colSpan={7} className="px-4 py-6 text-center text-gray-500">No records found.</td></tr>
              ) : (
                paginated.map((r, idx) => (
                  <tr key={idx} className="hover:bg-gray-50 dark:hover:bg-gray-700/30">
                    <td className="px-3 py-2.5 text-center text-xs font-semibold text-gray-500 dark:text-gray-400 tabular-nums whitespace-nowrap">{startIdx + idx + 1}</td>
                    <td className="px-4 py-2.5 whitespace-nowrap">{fmtDate(r.entry_date)}</td>
                    <td className="px-3 py-2.5 whitespace-nowrap">{r.entry_no}</td>
                    <td className="px-3 py-2.5">{r.code} - {r.account_name}</td>
                    <td className="px-3 py-2.5">{r.description || '-'}</td>
                    <td className="px-3 py-2.5 text-right whitespace-nowrap">
                      {Number(r.debit ?? 0) > 0 ? rsMoney(r.debit) : '-'}
                    </td>
                    <td className="px-4 py-2.5 text-right whitespace-nowrap">
                      {Number(r.credit ?? 0) > 0 ? rsMoney(r.credit) : '-'}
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
