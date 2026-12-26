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

interface LedgerRow {
  entry_date: string | null;
  entry_type: string;
  reference: string;
  party?: string | null;
  debit: number;
  credit: number;
}

interface PartyOption {
  id: number;
  name: string;
}

interface YearOption {
  id: number;
  label: string;
  start_date: string;
  end_date: string;
}

function fmtLedgerDate(val: string | null | undefined): string {
  if (!val) return '-';
  const d = new Date(val);
  if (Number.isNaN(d.getTime())) return val;
  return d.toLocaleDateString('en-GB', { day: '2-digit', month: 'short', year: 'numeric' });
}

export function CustomerLedgerPage() {
  const [customerId, setCustomerId] = useState('0');
  const [financialYearId, setFinancialYearId] = useState('');
  const [from, setFrom] = useState('');
  const [to, setTo] = useState('');
  const [applied, setApplied] = useState({ customer_id: '0', financial_year_id: '', from: '', to: '' });

  const [pageSize, setPageSize] = useState(25);
  const [tableSearch, setTableSearch] = useState('');
  const [currentPage, setCurrentPage] = useState(1);
  const [sortKey, setSortKey] = useState<string>('entry_date');
  const [sortDir, setSortDir] = useState<SortDir>('desc');

  const queryStr = useMemo(() => {
    const p = new URLSearchParams();
    if (applied.customer_id && applied.customer_id !== '0') p.set('customer_id', applied.customer_id);
    if (applied.financial_year_id) p.set('financial_year_id', applied.financial_year_id);
    if (applied.from) p.set('from', applied.from);
    if (applied.to) p.set('to', applied.to);
    const qs = p.toString();
    return qs ? `?${qs}` : '';
  }, [applied]);

  const { data, isLoading } = useQuery({
    queryKey: ['ledgers', 'customer', queryStr],
    queryFn: () =>
      api.get<{
        ok: boolean;
        data: {
          rows: LedgerRow[];
          customers: PartyOption[];
          years: YearOption[];
          customer_id: number;
          financial_year_id: number;
          from: string;
          to: string;
        };
      }>(`/api/v1/ledgers/customer${queryStr}`),
  });

  const d = data?.data;
  const rows = d?.rows ?? [];
  const customers = d?.customers ?? [];
  const years = d?.years ?? [];

  useEffect(() => {
    if (!d) return;
    if (!financialYearId && d.financial_year_id) setFinancialYearId(String(d.financial_year_id));
    if (!from && d.from) setFrom(d.from);
    if (!to && d.to) setTo(d.to);
  }, [d, financialYearId, from, to]);

  const handleSort = (key: string) => {
    if (sortKey === key) setSortDir((prev) => (prev === 'asc' ? 'desc' : 'asc'));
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
            (r.entry_date ?? '').toLowerCase().includes(q) ||
            (r.entry_type ?? '').toLowerCase().includes(q) ||
            (r.reference ?? '').toLowerCase().includes(q) ||
            (r.party ?? '').toLowerCase().includes(q)
        )
      : rows;

    return [...filtered].sort((a, b) => {
      switch (sortKey) {
        case 'entry_type':
          return compareValues(a.entry_type || '', b.entry_type || '', sortDir);
        case 'reference':
          return compareValues(a.reference || '', b.reference || '', sortDir);
        case 'party':
          return compareValues(a.party || '', b.party || '', sortDir);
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
      <div className="flex flex-wrap items-center justify-between gap-2">
        <div>
          <h4 className="text-[1.45rem] font-semibold text-gray-900 dark:text-white leading-tight">
            Customer Ledger
          </h4>
          <div className="text-xs text-gray-500 dark:text-gray-400 mt-0.5">
            Sales, receipts, returns and credit notes.
          </div>
        </div>
      </div>

      {/* Filter Panel (1:1 with resources/views/ledgers/customer.php) */}
      <div className="bg-white dark:bg-gray-800 rounded-[14px] border border-[#e6e8ee] dark:border-gray-700 shadow-[0_8px_24px_rgba(15,23,42,0.07)] p-4">
        <form
          onSubmit={(e) => {
            e.preventDefault();
            setApplied({
              customer_id: customerId,
              financial_year_id: financialYearId,
              from,
              to,
            });
            setCurrentPage(1);
          }}
          className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-3 items-end text-xs"
        >
          <div className="lg:col-span-3">
            <label className="block font-medium text-gray-700 dark:text-gray-200 mb-1">Customer</label>
            <select
              value={customerId}
              onChange={(e) => setCustomerId(e.target.value)}
              className="w-full h-9 px-2.5 rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
            >
              <option value="0">All customers</option>
              {customers.map((c) => (
                <option key={c.id} value={String(c.id)}>
                  {c.name}
                </option>
              ))}
            </select>
          </div>
          <div className="lg:col-span-2">
            <label className="block font-medium text-gray-700 dark:text-gray-200 mb-1">
              Financial year
            </label>
            <select
              value={financialYearId}
              onChange={(e) => {
                const yr = years.find((y) => String(y.id) === e.target.value);
                setFinancialYearId(e.target.value);
                if (yr) {
                  setFrom(yr.start_date);
                  setTo(yr.end_date);
                }
              }}
              className="w-full h-9 px-2.5 rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
            >
              {years.map((y) => (
                <option key={y.id} value={String(y.id)}>
                  {y.label}
                </option>
              ))}
            </select>
          </div>
          <div className="lg:col-span-2">
            <label className="block font-medium text-gray-700 dark:text-gray-200 mb-1">From</label>
            <input
              type="date"
              value={from}
              onChange={(e) => setFrom(e.target.value)}
              className="w-full h-9 px-2.5 rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
            />
          </div>
          <div className="lg:col-span-2">
            <label className="block font-medium text-gray-700 dark:text-gray-200 mb-1">To</label>
            <input
              type="date"
              value={to}
              onChange={(e) => setTo(e.target.value)}
              className="w-full h-9 px-2.5 rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
            />
          </div>
          <div className="lg:col-span-2">
            <button
              type="submit"
              className="w-full h-9 px-4 rounded-md bg-[#0d6efd] hover:bg-[#0b5ed7] text-white text-xs font-medium shadow-xs transition-colors cursor-pointer"
            >
              Filter
            </button>
          </div>
        </form>
      </div>

      {/* Ledger DataTable Card */}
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
                <SortTh label="Date" sortKey="entry_date" activeKey={sortKey} dir={sortDir} onSort={handleSort} className="px-4" />
                <SortTh label="Type" sortKey="entry_type" activeKey={sortKey} dir={sortDir} onSort={handleSort} className="px-3" />
                <SortTh label="Reference" sortKey="reference" activeKey={sortKey} dir={sortDir} onSort={handleSort} className="px-3" />
                <SortTh label="Party" sortKey="party" activeKey={sortKey} dir={sortDir} onSort={handleSort} className="px-3" />
                <SortTh label="Debit" sortKey="debit" activeKey={sortKey} dir={sortDir} onSort={handleSort} align="right" className="px-3" />
                <SortTh label="Credit" sortKey="credit" activeKey={sortKey} dir={sortDir} onSort={handleSort} align="right" className="px-4" />
              </tr>
            </thead>
            <tbody className="divide-y divide-[#e6e8ee] dark:divide-gray-700">
              {isLoading ? (
                <tr>
                  <td colSpan={7} className="px-4 py-8 text-center text-gray-400">
                    Loading customer ledger...
                  </td>
                </tr>
              ) : paginated.length === 0 ? (
                <tr>
                  <td colSpan={7} className="px-4 py-6 text-center text-gray-500 dark:text-gray-400">
                    No records found.
                  </td>
                </tr>
              ) : (
                paginated.map((r, idx) => (
                  <tr key={idx} className="hover:bg-gray-50 dark:hover:bg-gray-700/30">
                    <td className="px-3 py-2.5 text-center text-xs font-semibold text-gray-500 dark:text-gray-400 tabular-nums whitespace-nowrap">{startIdx + idx + 1}</td>
                    <td className="px-4 py-2.5 whitespace-nowrap">{fmtLedgerDate(r.entry_date)}</td>
                    <td className="px-3 py-2.5 whitespace-nowrap">{r.entry_type}</td>
                    <td className="px-3 py-2.5 whitespace-nowrap">{r.reference}</td>
                    <td className="px-3 py-2.5">{r.party || '-'}</td>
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
