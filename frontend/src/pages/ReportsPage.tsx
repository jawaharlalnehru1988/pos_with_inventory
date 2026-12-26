import React, { useEffect, useMemo, useState } from 'react';
import { useQuery } from '@tanstack/react-query';
import {
  Bar,
  BarChart,
  CartesianGrid,
  Line,
  LineChart,
  ResponsiveContainer,
  Tooltip,
  XAxis,
  YAxis,
} from 'recharts';
import { api } from '@/lib/api';
import {
  compareValues,
  fmtNum,
  rsMoney,
  SortDir,
  SortTh,
  TablePagination,
  TableToolbar,
} from '@/components/DataTableControls';

interface ReportColumn {
  key: string;
  label: string;
  format: 'money' | 'number' | 'date' | 'text';
}

interface ReportPayload {
  slug: string;
  title: string;
  description: string;
  dateFilter: boolean;
  columns: ReportColumn[];
  rows: Array<Record<string, unknown>>;
  totals: Record<string, number | string>;
  chart?: {
    labels?: string[];
    values?: number[];
    label?: string;
  };
  can_export?: boolean;
}

const LEGACY_ORIGIN = import.meta.env.DEV ? 'http://localhost:8088' : '';

function formatCell(value: unknown, format: ReportColumn['format']): string {
  if (value === null || value === undefined || value === '') return '-';
  if (format === 'money') return rsMoney(value as number | string);
  if (format === 'number') return fmtNum(value as number | string, 2);
  if (format === 'date') {
    const d = new Date(String(value));
    if (Number.isNaN(d.getTime())) return String(value);
    return d.toLocaleDateString('en-GB', { day: '2-digit', month: 'short', year: 'numeric' });
  }
  return String(value);
}

export function ReportsPage({ reportType = 'sales' }: { reportType?: string }) {
  const [from, setFrom] = useState('');
  const [to, setTo] = useState('');
  const [applied, setApplied] = useState({ from: '', to: '' });
  const [exportingFormat, setExportingFormat] = useState<'csv' | 'xlsx' | 'pdf' | null>(null);
  const [exportError, setExportError] = useState('');

  const [pageSize, setPageSize] = useState(25);
  const [tableSearch, setTableSearch] = useState('');
  const [currentPage, setCurrentPage] = useState(1);
  const [sortKey, setSortKey] = useState<string>('');
  const [sortDir, setSortDir] = useState<SortDir>('asc');

  useEffect(() => {
    setFrom('');
    setTo('');
    setApplied({ from: '', to: '' });
    setTableSearch('');
    setCurrentPage(1);
    setSortKey('');
    setExportError('');
  }, [reportType]);

  const { data, isLoading } = useQuery({
    queryKey: ['reports', reportType, applied.from, applied.to],
    queryFn: () => {
      const p = new URLSearchParams({ type: reportType });
      if (applied.from) p.set('from', applied.from);
      if (applied.to) p.set('to', applied.to);
      return api.get<{ ok: boolean; data: ReportPayload }>(`/api/v1/reports?${p.toString()}`);
    },
  });

  const report = data?.data;
  const columns = report?.columns ?? [];
  const rows = report?.rows ?? [];
  const totals = report?.totals ?? {};
  const chart = report?.chart;

  const chartData = useMemo(() => {
    const labels = chart?.labels ?? [];
    const values = chart?.values ?? [];
    return labels.map((lbl, idx) => ({
      name: lbl,
      value: Number(values[idx] ?? 0),
    }));
  }, [chart]);

  const hasTotals = useMemo(
    () => columns.some((c) => Object.prototype.hasOwnProperty.call(totals, c.key)),
    [columns, totals]
  );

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
      ? rows.filter((row) =>
          columns.some((c) => String(row[c.key] ?? '').toLowerCase().includes(q))
        )
      : rows;
    if (!sortKey) return filtered;
    const col = columns.find((c) => c.key === sortKey);
    const isNum = col?.format === 'money' || col?.format === 'number';
    return [...filtered].sort((a, b) =>
      compareValues(
        isNum ? Number(a[sortKey] ?? 0) : String(a[sortKey] ?? ''),
        isNum ? Number(b[sortKey] ?? 0) : String(b[sortKey] ?? ''),
        sortDir
      )
    );
  }, [rows, columns, tableSearch, sortKey, sortDir]);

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

  const buildExportUrl = (format: 'csv' | 'xlsx' | 'pdf') => {
    const p = new URLSearchParams({
      type: reportType,
      report: report?.slug || `report-${reportType}`,
      format,
    });
    if (report?.dateFilter) {
      const effFrom = applied.from || from;
      const effTo = applied.to || to;
      if (effFrom) p.set('from', effFrom);
      if (effTo) p.set('to', effTo);
    }
    return `${LEGACY_ORIGIN}/api/v1/reports/export?${p.toString()}`;
  };

  const handleExport = async (format: 'csv' | 'xlsx' | 'pdf') => {
    if (exportingFormat) return;
    setExportError('');
    setExportingFormat(format);
    try {
      const res = await fetch(buildExportUrl(format), {
        method: 'GET',
        credentials: 'include',
      });
      if (!res.ok) {
        const errJson = (await res.json().catch(() => null)) as { message?: string } | null;
        throw new Error(errJson?.message || `Report export failed (${res.status}).`);
      }
      const contentType = (res.headers.get('Content-Type') || '').toLowerCase();
      if (contentType.includes('text/html') || contentType.includes('application/json')) {
        const errJson = (await res.json().catch(() => null)) as { message?: string } | null;
        throw new Error(errJson?.message || 'Unexpected response while generating report.');
      }
      const disposition = res.headers.get('Content-Disposition') || '';
      const nameMatch = disposition.match(/filename="?([^";]+)"?/i);
      const fallbackName = `${report?.slug || `report-${reportType}`}-${new Date().toISOString().slice(0, 10)}.${format}`;
      const downloadName = nameMatch?.[1] || fallbackName;

      const blob = await res.blob();
      const objUrl = URL.createObjectURL(blob);
      const a = document.createElement('a');
      a.href = objUrl;
      a.download = downloadName;
      document.body.appendChild(a);
      a.click();
      document.body.removeChild(a);
      setTimeout(() => URL.revokeObjectURL(objUrl), 5000);
    } catch (e) {
      setExportError(e instanceof Error ? e.message : 'Failed to generate report file.');
    } finally {
      setExportingFormat(null);
    }
  };

  return (
    <div className="space-y-4">
      {/* Header Row (1:1 with resources/views/reports/show.php) */}
      <div className="flex flex-wrap items-center justify-between gap-2">
        <div>
          <h4 className="text-[1.45rem] font-semibold text-gray-900 dark:text-white leading-tight">
            {report?.title || 'Reports'}
          </h4>
          <div className="text-xs text-gray-500 dark:text-gray-400 mt-0.5">
            {report?.description || ''}
          </div>
        </div>
        {report?.can_export && (
          <div className="inline-flex rounded-md shadow-xs overflow-hidden border border-gray-300 dark:border-gray-600 text-xs">
            {(
              [
                ['csv', 'CSV'],
                ['xlsx', 'Excel'],
                ['pdf', 'PDF'],
              ] as const
            ).map(([fmt, label], idx) => {
              const busy = exportingFormat === fmt;
              return (
                <button
                  key={fmt}
                  type="button"
                  disabled={exportingFormat !== null}
                  onClick={() => void handleExport(fmt)}
                  className={`px-3 py-1.5 bg-white dark:bg-gray-800 hover:bg-gray-50 dark:hover:bg-gray-700 text-gray-700 dark:text-gray-200 font-medium cursor-pointer disabled:opacity-50 ${
                    idx > 0 ? 'border-l border-gray-300 dark:border-gray-600' : ''
                  }`}
                >
                  {busy ? `${label}...` : label}
                </button>
              );
            })}
          </div>
        )}
      </div>

      {exportError && (
        <div className="p-3 rounded-lg bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-800 text-red-700 dark:text-red-300 text-xs">
          {exportError}
        </div>
      )}

      {/* Date Filter Row */}
      {report?.dateFilter && (
        <form
          onSubmit={(e) => {
            e.preventDefault();
            setApplied({ from, to });
            setCurrentPage(1);
          }}
          className="grid grid-cols-1 sm:grid-cols-12 gap-2 text-xs"
        >
          <div className="sm:col-span-3">
            <input
              type="date"
              value={from}
              onChange={(e) => setFrom(e.target.value)}
              className="w-full h-9 px-2.5 rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-800"
            />
          </div>
          <div className="sm:col-span-3">
            <input
              type="date"
              value={to}
              onChange={(e) => setTo(e.target.value)}
              className="w-full h-9 px-2.5 rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-800"
            />
          </div>
          <div className="sm:col-span-2">
            <button
              type="submit"
              className="w-full h-9 rounded-md bg-[#0d6efd] hover:bg-[#0b5ed7] text-white font-medium cursor-pointer"
            >
              Filter
            </button>
          </div>
        </form>
      )}

      {/* Chart Card */}
      {chartData.length > 0 && (
        <div className="bg-white dark:bg-gray-800 rounded-[14px] border border-[#e6e8ee] dark:border-gray-700 shadow-[0_8px_24px_rgba(15,23,42,0.07)] overflow-hidden">
          <div className="px-4 py-3 border-b border-[#e6e8ee] dark:border-gray-700">
            <h6 className="text-sm font-bold text-gray-900 dark:text-white">
              {chart?.label || report?.title}
            </h6>
          </div>
          <div className="p-4 h-[210px]">
            <ResponsiveContainer width="100%" height="100%">
              {report?.dateFilter ? (
                <LineChart data={chartData}>
                  <CartesianGrid strokeDasharray="3 3" stroke="rgba(15,23,42,0.08)" />
                  <XAxis dataKey="name" tick={{ fontSize: 10, fill: '#6b7280' }} />
                  <YAxis tick={{ fontSize: 10, fill: '#6b7280' }} />
                  <Tooltip />
                  <Line
                    type="monotone"
                    dataKey="value"
                    stroke="#c47a2c"
                    strokeWidth={2}
                    dot={{ r: 3, fill: '#8a4b18' }}
                  />
                </LineChart>
              ) : (
                <BarChart data={chartData}>
                  <CartesianGrid strokeDasharray="3 3" stroke="rgba(15,23,42,0.08)" />
                  <XAxis dataKey="name" tick={{ fontSize: 10, fill: '#6b7280' }} />
                  <YAxis tick={{ fontSize: 10, fill: '#6b7280' }} />
                  <Tooltip />
                  <Bar dataKey="value" fill="rgba(196,122,44,0.65)" stroke="#c47a2c" />
                </BarChart>
              )}
            </ResponsiveContainer>
          </div>
        </div>
      )}

      {/* Report DataTable Card */}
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
                {columns.map((col, idx) => {
                  const isNumeric = col.format === 'money' || col.format === 'number';
                  return (
                    <SortTh
                      key={col.key}
                      label={col.label}
                      sortKey={col.key}
                      activeKey={sortKey}
                      dir={sortDir}
                      onSort={handleSort}
                      align={isNumeric ? 'right' : 'left'}
                      className={idx === 0 ? 'px-4' : idx === columns.length - 1 ? 'px-4' : 'px-3'}
                    />
                  );
                })}
              </tr>
            </thead>
            <tbody className="divide-y divide-[#e6e8ee] dark:divide-gray-700">
              {isLoading ? (
                <tr>
                  <td colSpan={columns.length + 1} className="px-4 py-8 text-center text-gray-400">
                    Generating report...
                  </td>
                </tr>
              ) : paginated.length === 0 ? (
                <tr>
                  <td colSpan={columns.length + 1} className="px-4 py-6 text-center text-gray-500">
                    No records found.
                  </td>
                </tr>
              ) : (
                paginated.map((row, rIdx) => (
                  <tr key={rIdx} className="hover:bg-gray-50 dark:hover:bg-gray-700/30">
                    <td className="px-3 py-2.5 text-center text-xs font-semibold text-gray-500 dark:text-gray-400 tabular-nums whitespace-nowrap">
                      {startIdx + rIdx + 1}
                    </td>
                    {columns.map((col, cIdx) => {
                      const isNumeric = col.format === 'money' || col.format === 'number';
                      return (
                        <td
                          key={col.key}
                          className={`py-2.5 whitespace-nowrap ${
                            cIdx === 0 ? 'px-4' : cIdx === columns.length - 1 ? 'px-4' : 'px-3'
                          } ${isNumeric ? 'text-right' : ''}`}
                        >
                          {formatCell(row[col.key], col.format)}
                        </td>
                      );
                    })}
                  </tr>
                ))
              )}
            </tbody>
            {hasTotals && !isLoading && (
              <tfoot>
                <tr className="bg-gray-100/80 dark:bg-gray-700/50 border-t border-[#e6e8ee] dark:border-gray-700 font-semibold">
                  <th className="px-3 py-2.5" />
                  {columns.map((col, idx) => {
                    const isNumeric = col.format === 'money' || col.format === 'number';
                    return (
                      <th
                        key={col.key}
                        className={`py-2.5 whitespace-nowrap ${
                          idx === 0 ? 'px-4 text-left' : idx === columns.length - 1 ? 'px-4' : 'px-3'
                        } ${isNumeric ? 'text-right' : 'text-left'}`}
                      >
                        {idx === 0
                          ? 'Total'
                          : Object.prototype.hasOwnProperty.call(totals, col.key)
                          ? formatCell(totals[col.key], col.format)
                          : ''}
                      </th>
                    );
                  })}
                </tr>
              </tfoot>
            )}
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
