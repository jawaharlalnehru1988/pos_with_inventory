import React from 'react';
import { ArrowDown, ArrowUp, ArrowUpDown } from 'lucide-react';

export type SortDir = 'asc' | 'desc';

export function fmtNum(value: number | string | null | undefined, decimals = 2): string {
  const num = Number(value ?? 0);
  if (!Number.isFinite(num)) return (0).toFixed(decimals);
  return num.toLocaleString('en-US', {
    minimumFractionDigits: decimals,
    maximumFractionDigits: decimals,
  });
}

export function rsMoney(value: number | string | null | undefined): string {
  return 'Rs ' + fmtNum(value, 2);
}

export function statusBadgeClass(st: string | number | null | undefined): string {
  if (st === 1 || st === '1') return 'bg-[#198754] text-white';
  if (st === 0 || st === '0') return 'bg-[#6c757d] text-white';
  const s = String(st ?? '').toLowerCase();
  if (s === 'completed' || s === 'received' || s === 'active' || s === 'present' || s === 'paid') return 'bg-[#198754] text-white';
  if (s === 'pending' || s === 'in_transit' || s === 'draft' || s === 'leave' || s === 'half_day') return 'bg-[#ffc107] text-gray-900';
  if (s === 'cancelled' || s === 'rejected' || s === 'expired' || s === 'negative' || s === 'damaged' || s === 'absent') {
    return 'bg-[#dc3545] text-white';
  }
  return 'bg-[#6c757d] text-white';
}

export function compareValues(a: string | number, b: string | number, dir: SortDir): number {
  const cmp =
    typeof a === 'number' && typeof b === 'number'
      ? a - b
      : String(a).localeCompare(String(b), undefined, { numeric: true, sensitivity: 'base' });
  return dir === 'asc' ? cmp : -cmp;
}

export interface SortThProps {
  label: string;
  sortKey: string;
  activeKey: string;
  dir: SortDir;
  onSort: (key: string) => void;
  align?: 'left' | 'right' | 'center';
  className?: string;
}

export function SortTh({
  label,
  sortKey,
  activeKey,
  dir,
  onSort,
  align = 'left',
  className = '',
}: SortThProps) {
  const isActive = activeKey === sortKey;
  const justify =
    align === 'right' ? 'justify-end' : align === 'center' ? 'justify-center' : 'justify-start';
  const padClass = /\b(px|pl|pr)-/.test(className) ? '' : 'px-4';
  return (
    <th
      className={`py-2.5 ${padClass} text-[11px] uppercase tracking-wide font-semibold text-gray-500 dark:text-gray-400 select-none ${className}`}
    >
      <button
        type="button"
        onClick={() => onSort(sortKey)}
        className={`w-full inline-flex items-center gap-1 uppercase tracking-wide ${justify} hover:text-gray-800 dark:hover:text-gray-200 cursor-pointer`}
      >
        <span>{label}</span>
        {isActive ? (
          dir === 'asc' ? (
            <ArrowUp className="w-3 h-3 text-[#0d6efd] shrink-0" />
          ) : (
            <ArrowDown className="w-3 h-3 text-[#0d6efd] shrink-0" />
          )
        ) : (
          <ArrowUpDown className="w-3 h-3 opacity-35 shrink-0" />
        )}
      </button>
    </th>
  );
}

export function TableToolbar({
  pageSize,
  onPageSize,
  search,
  onSearch,
}: {
  pageSize: number;
  onPageSize: (n: number) => void;
  search: string;
  onSearch: (v: string) => void;
}) {
  return (
    <div className="px-4 py-3 border-b border-[#e6e8ee] dark:border-gray-700 flex flex-wrap items-center justify-between gap-2 text-xs text-gray-600 dark:text-gray-300">
      <label className="inline-flex items-center gap-2">
        <span>Show</span>
        <select
          aria-label="Entries per page"
          value={pageSize}
          onChange={(e) => onPageSize(Number(e.target.value))}
          className="h-8 px-2 rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-800 dark:text-gray-100"
        >
          {[10, 25, 50, 100].map((n) => (
            <option key={n} value={n}>
              {n}
            </option>
          ))}
        </select>
        <span>entries</span>
      </label>
      <div>
        <input
          type="search"
          aria-label="Search records"
          placeholder="Search records..."
          value={search}
          onChange={(e) => onSearch(e.target.value)}
          className="h-8 w-48 sm:w-56 px-2.5 rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-800 dark:text-gray-100 placeholder:text-gray-400 focus:outline-none focus:border-[#0d6efd]"
        />
      </div>
    </div>
  );
}

export function TablePagination({
  showingFrom,
  showingTo,
  totalEntries,
  safePage,
  totalPages,
  onPage,
}: {
  showingFrom: number;
  showingTo: number;
  totalEntries: number;
  safePage: number;
  totalPages: number;
  onPage: (page: number) => void;
}) {
  return (
    <div className="px-4 py-3 border-t border-[#e6e8ee] dark:border-gray-700 flex flex-wrap items-center justify-between gap-2 text-xs text-gray-600 dark:text-gray-300">
      <div>
        Showing <strong>{showingFrom}</strong> to <strong>{showingTo}</strong> of{' '}
        <strong>{totalEntries}</strong> {totalEntries === 1 ? 'entry' : 'entries'}
      </div>
      <div className="inline-flex items-center gap-1">
        <button
          type="button"
          disabled={safePage <= 1}
          onClick={() => onPage(1)}
          className="px-2.5 py-1 rounded border border-[#d1d5db] dark:border-gray-600 disabled:opacity-40 hover:bg-gray-50 dark:hover:bg-gray-700 cursor-pointer"
        >
          «
        </button>
        <button
          type="button"
          disabled={safePage <= 1}
          onClick={() => onPage(Math.max(1, safePage - 1))}
          className="px-2.5 py-1 rounded border border-[#d1d5db] dark:border-gray-600 disabled:opacity-40 hover:bg-gray-50 dark:hover:bg-gray-700 cursor-pointer"
        >
          ‹
        </button>
        {totalEntries > 0 &&
          Array.from({ length: totalPages }, (_, i) => i + 1)
            .slice(Math.max(0, safePage - 3), Math.min(totalPages, safePage + 2))
            .map((n) => (
              <button
                key={n}
                type="button"
                onClick={() => onPage(n)}
                className={`px-2.5 py-1 rounded border cursor-pointer ${
                  n === safePage
                    ? 'bg-[#0d6efd] border-[#0d6efd] text-white font-semibold'
                    : 'border-[#d1d5db] dark:border-gray-600 hover:bg-gray-50 dark:hover:bg-gray-700'
                }`}
              >
                {n}
              </button>
            ))}
        <button
          type="button"
          disabled={safePage >= totalPages}
          onClick={() => onPage(Math.min(totalPages, safePage + 1))}
          className="px-2.5 py-1 rounded border border-[#d1d5db] dark:border-gray-600 disabled:opacity-40 hover:bg-gray-50 dark:hover:bg-gray-700 cursor-pointer"
        >
          ›
        </button>
        <button
          type="button"
          disabled={safePage >= totalPages}
          onClick={() => onPage(totalPages)}
          className="px-2.5 py-1 rounded border border-[#d1d5db] dark:border-gray-600 disabled:opacity-40 hover:bg-gray-50 dark:hover:bg-gray-700 cursor-pointer"
        >
          »
        </button>
      </div>
    </div>
  );
}
