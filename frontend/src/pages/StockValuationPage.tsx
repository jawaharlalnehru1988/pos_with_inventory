import React, { useEffect, useMemo, useState } from 'react';
import { useQuery } from '@tanstack/react-query';
import { Coins } from 'lucide-react';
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

interface ValuationRow {
  id: number;
  name: string;
  sku?: string | null;
  category_name?: string | null;
  stock_qty: number;
  unit_symbol?: string | null;
  avg_cost: number;
  stock_value: number;
}

export function StockValuationPage() {
  const [pageSize, setPageSize] = useState(25);
  const [tableSearch, setTableSearch] = useState('');
  const [currentPage, setCurrentPage] = useState(1);
  const [sortKey, setSortKey] = useState<string>('stock_value');
  const [sortDir, setSortDir] = useState<SortDir>('desc');

  const { data, isLoading } = useQuery({
    queryKey: ['stock', 'valuation'],
    queryFn: () =>
      api.get<{
        ok: boolean;
        data: {
          rows: ValuationRow[];
          total: number;
        };
      }>('/api/v1/stock/valuation'),
  });

  const rows = data?.data.rows ?? [];
  const total = data?.data.total ?? 0;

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
            r.name.toLowerCase().includes(q) ||
            (r.sku ?? '').toLowerCase().includes(q) ||
            (r.category_name ?? '').toLowerCase().includes(q)
        )
      : rows;

    return [...filtered].sort((a, b) => {
      switch (sortKey) {
        case 'name':
          return compareValues(a.name, b.name, sortDir);
        case 'category_name':
          return compareValues(a.category_name || '', b.category_name || '', sortDir);
        case 'stock_qty':
          return compareValues(Number(a.stock_qty ?? 0), Number(b.stock_qty ?? 0), sortDir);
        case 'avg_cost':
          return compareValues(Number(a.avg_cost ?? 0), Number(b.avg_cost ?? 0), sortDir);
        case 'stock_value':
        default:
          return compareValues(Number(a.stock_value ?? 0), Number(b.stock_value ?? 0), sortDir);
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
      <StockTabs active="summary" />

      <div className="flex flex-wrap items-center justify-between gap-2">
        <div>
          <h4 className="text-[1.45rem] font-semibold text-gray-900 dark:text-white leading-tight">
            Stock Valuation
          </h4>
          <div className="text-xs text-gray-500 dark:text-gray-400 mt-0.5">
            Valued at actual batch purchase rates, not selling prices.
          </div>
        </div>
      </div>

      {/* Total Stock Value Banner Card (1:1 with valuation.php) */}
      <div className="bg-white dark:bg-gray-800 rounded-[14px] border border-[#e6e8ee] dark:border-gray-700 shadow-[0_8px_24px_rgba(15,23,42,0.07)] p-4 flex items-center justify-between">
        <div>
          <div className="text-xs text-gray-500 dark:text-gray-400">Total stock value</div>
          <div className="text-3xl font-bold text-[#198754] mt-0.5">{rsMoney(total)}</div>
        </div>
        <Coins className="w-9 h-9 text-[#ffc107] shrink-0" />
      </div>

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
                <SortTh label="Product" sortKey="name" activeKey={sortKey} dir={sortDir} onSort={handleSort} className="px-4" />
                <SortTh label="Category" sortKey="category_name" activeKey={sortKey} dir={sortDir} onSort={handleSort} className="px-3" />
                <SortTh label="Quantity" sortKey="stock_qty" activeKey={sortKey} dir={sortDir} onSort={handleSort} align="right" className="px-3" />
                <SortTh label="Average cost" sortKey="avg_cost" activeKey={sortKey} dir={sortDir} onSort={handleSort} align="right" className="px-3" />
                <SortTh label="Stock value" sortKey="stock_value" activeKey={sortKey} dir={sortDir} onSort={handleSort} align="right" className="px-4" />
              </tr>
            </thead>
            <tbody className="divide-y divide-[#e6e8ee] dark:divide-gray-700">
              {isLoading ? (
                <tr>
                  <td colSpan={6} className="px-4 py-8 text-center text-gray-400">
                    Loading stock valuation...
                  </td>
                </tr>
              ) : paginated.length === 0 ? (
                <tr>
                  <td colSpan={6} className="px-4 py-6 text-center text-gray-500 dark:text-gray-400">
                    No records found.
                  </td>
                </tr>
              ) : (
                paginated.map((row, idx) => (
                  <tr key={row.id} className="hover:bg-gray-50 dark:hover:bg-gray-700/30">
                    <td className="px-3 py-2.5 text-center text-xs font-semibold text-gray-500 dark:text-gray-400 tabular-nums whitespace-nowrap">{startIdx + idx + 1}</td>
                    <td className="px-4 py-2.5">
                      <div className="font-semibold text-gray-900 dark:text-white">{row.name}</div>
                      <div className="text-[11px] text-gray-500">{row.sku || 'No SKU'}</div>
                    </td>
                    <td className="px-3 py-2.5 whitespace-nowrap">{row.category_name || '-'}</td>
                    <td className="px-3 py-2.5 text-right whitespace-nowrap">
                      {fmtNum(row.stock_qty, 2)} {row.unit_symbol || ''}
                    </td>
                    <td className="px-3 py-2.5 text-right whitespace-nowrap">{rsMoney(row.avg_cost)}</td>
                    <td className="px-4 py-2.5 text-right font-bold whitespace-nowrap">
                      {rsMoney(row.stock_value)}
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
