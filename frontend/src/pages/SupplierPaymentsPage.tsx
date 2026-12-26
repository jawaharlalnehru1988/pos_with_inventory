import React, { useEffect, useMemo, useState } from 'react';
import { useQuery } from '@tanstack/react-query';
import { Link } from 'react-router-dom';
import { Plus } from 'lucide-react';
import { api } from '@/lib/api';
import { TablePagination, TableToolbar, rsMoney } from '@/components/DataTableControls';

interface SupplierPaymentRow {
  id: number;
  purchase_id: number;
  purchase_no: string;
  payment_date: string;
  supplier_name?: string | null;
  payment_method: string;
  reference_no?: string | null;
  amount: number;
}

function formatDateShort(dateStr: string | null | undefined): string {
  if (!dateStr) return '-';
  const d = new Date(dateStr.replace(' ', 'T'));
  if (Number.isNaN(d.getTime())) return dateStr;
  return d.toLocaleDateString('en-GB', { day: '2-digit', month: 'short', year: 'numeric' });
}

export function SupplierPaymentsPage() {
  const [pageSize, setPageSize] = useState(25);
  const [tableSearch, setTableSearch] = useState('');
  const [currentPage, setCurrentPage] = useState(1);

  const { data, isLoading } = useQuery({
    queryKey: ['supplier-payments'],
    queryFn: () =>
      api.get<{
        ok: boolean;
        data: {
          rows: SupplierPaymentRow[];
          can_create: boolean;
        };
      }>('/api/v1/supplier-payments'),
  });

  const rows = data?.data.rows ?? [];
  const canCreate = data?.data.can_create ?? false;

  const filtered = useMemo(() => {
    const q = tableSearch.trim().toLowerCase();
    if (!q) return rows;
    return rows.filter(
      (r) =>
        r.purchase_no.toLowerCase().includes(q) ||
        (r.supplier_name || 'Walk-in Supplier').toLowerCase().includes(q) ||
        (r.payment_method ?? '').toLowerCase().includes(q) ||
        (r.reference_no ?? '').toLowerCase().includes(q)
    );
  }, [rows, tableSearch]);

  const totalEntries = filtered.length;
  const totalPages = Math.max(1, Math.ceil(totalEntries / pageSize));
  const safePage = Math.min(currentPage, totalPages);
  const startIdx = (safePage - 1) * pageSize;
  const paginated = filtered.slice(startIdx, startIdx + pageSize);
  const showingFrom = totalEntries === 0 ? 0 : startIdx + 1;
  const showingTo = Math.min(startIdx + pageSize, totalEntries);

  useEffect(() => {
    setCurrentPage(1);
  }, [tableSearch, pageSize]);

  return (
    <div className="space-y-4">
      {/* Header Row (1:1 with resources/views/supplier_payments/index.php) */}
      <div className="flex flex-wrap items-center justify-between gap-2">
        <div>
          <h4 className="text-xl font-bold text-gray-900 dark:text-white leading-tight">
            Supplier Payments
          </h4>
          <div className="text-xs text-gray-500 dark:text-gray-400">
            Payments made against received purchase bills.
          </div>
        </div>
        {canCreate && (
          <Link
            to="/supplier-payments/create"
            className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md bg-[#0d6efd] hover:bg-[#0b5ed7] text-white text-xs font-semibold shadow-xs"
          >
            <Plus className="w-3.5 h-3.5" /> Record Payment
          </Link>
        )}
      </div>

      {/* DataTables Card */}
      <div className="bg-white dark:bg-gray-800 rounded-[14px] border border-[#e6e8ee] dark:border-gray-700 shadow-[0_8px_24px_rgba(15,23,42,0.07)] overflow-hidden">
        <TableToolbar pageSize={pageSize} onPageSize={setPageSize} search={tableSearch} onSearch={setTableSearch} />

        <div className="overflow-x-auto">
          <table className="w-full text-xs sm:text-sm">
            <thead className="bg-gray-50 dark:bg-gray-700/40 text-xs text-gray-500 dark:text-gray-400 border-b border-[#e6e8ee] dark:border-gray-700">
              <tr>
                <th className="text-center px-3 py-2.5 text-[11px] uppercase tracking-wide font-semibold text-gray-500 dark:text-gray-400 w-12">S.No</th>
                <th className="text-left px-4 py-2.5 font-semibold">Date</th>
                <th className="text-left px-3 py-2.5 font-semibold">Purchase</th>
                <th className="text-left px-3 py-2.5 font-semibold">Supplier</th>
                <th className="text-left px-3 py-2.5 font-semibold">Method</th>
                <th className="text-left px-3 py-2.5 font-semibold">Reference</th>
                <th className="text-right px-4 py-2.5 font-semibold">Amount</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-[#e6e8ee] dark:divide-gray-700">
              {isLoading ? (
                <tr>
                  <td colSpan={7} className="px-4 py-8 text-center text-gray-400">
                    Loading supplier payments...
                  </td>
                </tr>
              ) : paginated.length === 0 ? (
                <tr>
                  <td colSpan={7} className="px-4 py-8 text-center text-gray-400">
                    No supplier payments found.
                  </td>
                </tr>
              ) : (
                paginated.map((row, idx) => (
                  <tr key={row.id} className="hover:bg-gray-50 dark:hover:bg-gray-700/30">
                    <td className="px-3 py-2.5 text-center text-xs font-semibold text-gray-500 dark:text-gray-400 tabular-nums whitespace-nowrap">{startIdx + idx + 1}</td>
                    <td className="px-4 py-2.5 whitespace-nowrap">{formatDateShort(row.payment_date)}</td>
                    <td className="px-3 py-2.5 font-semibold whitespace-nowrap">
                      <Link
                        to="/purchases"
                        className="text-[#0d6efd] hover:underline"
                      >
                        {row.purchase_no}
                      </Link>
                    </td>
                    <td className="px-3 py-2.5">{row.supplier_name || 'Walk-in Supplier'}</td>
                    <td className="px-3 py-2.5 capitalize whitespace-nowrap">{row.payment_method}</td>
                    <td className="px-3 py-2.5">{row.reference_no || '-'}</td>
                    <td className="px-4 py-2.5 text-right font-semibold whitespace-nowrap">
                      {rsMoney(row.amount)}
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
