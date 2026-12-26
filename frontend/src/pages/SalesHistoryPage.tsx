import React, { useEffect, useMemo, useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Link } from 'react-router-dom';
import {
  ChevronDown,
  ChevronRight,
  Download,
  Eye,
  MessageCircle,
  PenSquare,
  Plus,
  Printer,
  Search,
  Trash2,
  X,
} from 'lucide-react';
import { api, ApiError } from '@/lib/api';
import { TablePagination, TableToolbar, rsMoney } from '@/components/DataTableControls';

interface SaleRow {
  id: number;
  invoice_no: string;
  customer_name?: string | null;
  customer_phone?: string | null;
  sale_type: string;
  sale_date: string;
  payment_type?: string | null;
  total: number;
  paid_amount: number;
  balance?: number;
  payment_status: string;
  status: string;
  reward_points_earned?: number;
}

const LEGACY_ORIGIN = import.meta.env.DEV ? 'http://localhost:8088' : '';

function formatDateDmy(dateStr: string): string {
  const d = new Date(dateStr.replace(' ', 'T'));
  if (Number.isNaN(d.getTime())) return dateStr.slice(0, 10);
  const pad = (n: number) => String(n).padStart(2, '0');
  return `${pad(d.getDate())}/${pad(d.getMonth() + 1)}/${d.getFullYear()}`;
}

function computePeriodRange(period: string): { from: string; to: string } {
  const today = new Date();
  const iso = (d: Date) => d.toISOString().slice(0, 10);
  if (period === 'today') {
    const t = iso(today);
    return { from: t, to: t };
  }
  if (period === 'last7') {
    const start = new Date(today);
    start.setDate(start.getDate() - 6);
    return { from: iso(start), to: iso(today) };
  }
  if (period === 'month') {
    const start = new Date(today.getFullYear(), today.getMonth(), 1);
    return { from: iso(start), to: iso(today) };
  }
  return { from: '', to: '' };
}

export function SalesHistoryPage({
  initialTab = 'sales',
  lockedSaleType = '',
}: {
  initialTab?: 'sales' | 'held';
  lockedSaleType?: '' | 'retail' | 'wholesale';
}) {
  const qc = useQueryClient();
  const [period, setPeriod] = useState<'custom' | 'today' | 'last7' | 'month' | 'all'>('month');
  const initialRange = computePeriodRange('month');
  const [from, setFrom] = useState(initialRange.from);
  const [to, setTo] = useState(initialRange.to);
  const [userId, setUserId] = useState('0');
  const [saleType, setSaleType] = useState<string>(lockedSaleType);
  const [status, setStatus] = useState<string>(initialTab === 'held' ? 'held' : 'completed');
  const [paymentStatus, setPaymentStatus] = useState('');
  const [showMoreFilters, setShowMoreFilters] = useState(false);
  const [tableSearch, setTableSearch] = useState('');
  const [pageSize, setPageSize] = useState(25);
  const [currentPage, setCurrentPage] = useState(1);
  const [detailId, setDetailId] = useState<number | null>(null);
  const [waFeedback, setWaFeedback] = useState<{ type: 'success' | 'error'; message: string; waUrl?: string; pdfDownloadUrl?: string } | null>(null);
  const [waSendingId, setWaSendingId] = useState<number | null>(null);

  useEffect(() => {
    setSaleType(lockedSaleType);
    setStatus(initialTab === 'held' ? 'held' : 'completed');
  }, [lockedSaleType, initialTab]);

  const handlePeriodChange = (next: 'custom' | 'today' | 'last7' | 'month' | 'all') => {
    setPeriod(next);
    if (next !== 'custom') {
      const r = computePeriodRange(next);
      setFrom(r.from);
      setTo(r.to);
    }
  };

  const { data, isLoading } = useQuery({
    queryKey: ['sales', saleType, status, paymentStatus, from, to, userId],
    queryFn: () => {
      const params = new URLSearchParams();
      if (saleType) params.set('sale_type', saleType);
      params.set('status', status);
      if (paymentStatus) params.set('payment_status', paymentStatus);
      if (from) params.set('from', from);
      if (to) params.set('to', to);
      if (userId && userId !== '0') params.set('user_id', userId);
      return api.get<{
        ok: boolean;
        data: {
          sales: SaleRow[];
          summary: { total: number; received: number; balance: number; points: number; count: number };
          redeemed_value: number;
          held: SaleRow[];
          users: Array<{ id: number; name: string }>;
          shop_name: string;
          permissions: { create: boolean; edit: boolean; delete: boolean; print: boolean; whatsapp?: boolean };
        };
      }>(`/api/v1/sales?${params.toString()}`);
    },
  });

  const { data: detailRes } = useQuery({
    queryKey: ['sales', 'detail', detailId],
    queryFn: () =>
      api.get<{
        ok: boolean;
        data: {
          sale: SaleRow & { subtotal?: number; discount_amount?: number; notes?: string };
          items: Array<{ id: number; product_name?: string; quantity: number; unit_price: number; total: number }>;
          payments: Array<{ id: number; payment_method: string; amount: number }>;
        };
      }>(`/api/v1/sales/${detailId}`),
    enabled: detailId !== null,
  });

  const deleteMut = useMutation({
    mutationFn: (id: number) =>
      api.post(`/api/v1/sales/${id}/delete`, { reason: 'Deleted from sales list' }),
    onSuccess: () => void qc.invalidateQueries({ queryKey: ['sales'] }),
  });

  const discardMut = useMutation({
    mutationFn: (id: number) => api.post(`/api/v1/sales/${id}/discard-hold`),
    onSuccess: () => void qc.invalidateQueries({ queryKey: ['sales'] }),
  });

  const whatsappMut = useMutation({
    mutationFn: (id: number) => {
      setWaSendingId(id);
      setWaFeedback(null);
      return api.post<{ ok: boolean; mode?: 'cloud' | 'web'; wa_url?: string; pdf_download_url?: string; message?: string }>(
        `/api/v1/sales/${id}/whatsapp`
      );
    },
    onSuccess: (res) => {
      setWaSendingId(null);
      if (res.mode === 'web' && res.wa_url) {
        window.open(res.wa_url, '_blank', 'noopener,noreferrer');
      }
      setWaFeedback({
        type: res.ok ? 'success' : 'error',
        message: res.message || 'WhatsApp bill ready.',
        waUrl: res.mode === 'web' ? res.wa_url : undefined,
        pdfDownloadUrl: res.pdf_download_url,
      });
    },
    onError: (err) => {
      setWaSendingId(null);
      setWaFeedback({
        type: 'error',
        message: err instanceof ApiError ? err.message : 'Could not send WhatsApp bill.',
      });
    },
  });

  const d = data?.data;
  const rows = d?.sales ?? [];
  const summary = d?.summary ?? { total: 0, received: 0, balance: 0, points: 0, count: 0 };
  const perms = d?.permissions ?? { create: false, edit: false, delete: false, print: true, whatsapp: false };

  const filteredRows = useMemo(() => {
    const q = tableSearch.trim().toLowerCase();
    if (!q) return rows;
    return rows.filter(
      (r) =>
        r.invoice_no.toLowerCase().includes(q) ||
        (r.customer_name ?? 'Cash Sale').toLowerCase().includes(q) ||
        (r.customer_phone ?? '').toLowerCase().includes(q) ||
        (r.payment_type ?? '').toLowerCase().includes(q)
    );
  }, [rows, tableSearch]);

  const totalEntries = filteredRows.length;
  const totalPages = Math.max(1, Math.ceil(totalEntries / pageSize));
  const safePage = Math.min(currentPage, totalPages);
  const startIndex = (safePage - 1) * pageSize;
  const paginatedRows = filteredRows.slice(startIndex, startIndex + pageSize);
  const showingFrom = totalEntries === 0 ? 0 : startIndex + 1;
  const showingTo = Math.min(startIndex + pageSize, totalEntries);

  useEffect(() => {
    setCurrentPage(1);
  }, [tableSearch, pageSize, saleType, status, paymentStatus, from, to, userId]);

  const exportCsv = () => {
    const header = ['Date', 'Invoice no.', 'Party Name', 'Transaction', 'Payment Type', 'Amount', 'Balance', 'Status'];
    const lines = [
      header.map((h) => `"${h}"`).join(','),
      ...filteredRows.map((r) =>
        [
          formatDateDmy(r.sale_date),
          r.invoice_no,
          r.customer_name || 'Cash Sale',
          'Sale',
          r.payment_type || '-',
          rsMoney(r.total),
          rsMoney(r.balance ?? 0),
          r.payment_status,
        ]
          .map((v) => `"${String(v).replace(/"/g, '""')}"`)
          .join(',')
      ),
    ];
    const blob = new Blob(['\ufeff' + lines.join('\r\n')], { type: 'text/csv;charset=utf-8' });
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = 'sales-history.csv';
    a.click();
    URL.revokeObjectURL(url);
  };

  const paymentBadge = (ps: string) => {
    const p = ps.toLowerCase();
    if (p === 'paid') return 'bg-[#198754] text-white';
    if (p === 'unpaid') return 'bg-[#ffc107] text-gray-900';
    if (p === 'partial') return 'bg-orange-500 text-white';
    return 'bg-[#6c757d] text-white';
  };

  return (
    <div className="space-y-4">
      {/* Header Row (1:1 with resources/views/sales/index.php) */}
      <div className="flex flex-wrap items-center justify-between gap-2">
        <div>
          <h4 className="text-xl font-bold text-gray-900 dark:text-white leading-tight">
            {initialTab === 'held' ? 'Hold Bills' : 'Sale Invoices'}
          </h4>
          <div className="text-xs text-gray-500 dark:text-gray-400">
            Completed invoices, reward points and payment status in one place.
          </div>
        </div>
        {perms.create && (
          <Link
            to="/pos"
            className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md bg-[#0d6efd] hover:bg-[#0b5ed7] text-white text-xs font-semibold shadow-xs"
          >
            <Plus className="w-3.5 h-3.5" /> Add sale
          </Link>
        )}
      </div>

      {/* Filter Card */}
      <div className="bg-white dark:bg-gray-800 rounded-[14px] p-4 border border-[#e6e8ee] dark:border-gray-700 shadow-[0_8px_24px_rgba(15,23,42,0.07)] space-y-3">
        <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-2.5 items-end text-xs">
          <div className="lg:col-span-2">
            <label className="block font-medium text-gray-600 dark:text-gray-300 mb-1">Filter by</label>
            <select
              value={period}
              onChange={(e) => handlePeriodChange(e.target.value as typeof period)}
              className="w-full h-8 px-2 rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
            >
              <option value="custom">Custom</option>
              <option value="today">Today</option>
              <option value="last7">Last 7 days</option>
              <option value="month">This month</option>
              <option value="all">All dates</option>
            </select>
          </div>
          <div className="lg:col-span-2">
            <label className="block font-medium text-gray-600 dark:text-gray-300 mb-1">From</label>
            <input
              type="date"
              value={from}
              onChange={(e) => { setPeriod('custom'); setFrom(e.target.value); }}
              className="w-full h-8 px-2 rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
            />
          </div>
          <div className="lg:col-span-2">
            <label className="block font-medium text-gray-600 dark:text-gray-300 mb-1">To</label>
            <input
              type="date"
              value={to}
              onChange={(e) => { setPeriod('custom'); setTo(e.target.value); }}
              className="w-full h-8 px-2 rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
            />
          </div>
          <div className="lg:col-span-3">
            <label className="block font-medium text-gray-600 dark:text-gray-300 mb-1">Shop</label>
            <select
              disabled
              className="w-full h-8 px-2 rounded-md border border-[#d1d5db] dark:border-gray-600 bg-gray-100 dark:bg-gray-700/60 text-gray-600 dark:text-gray-300"
            >
              <option>{d?.shop_name || 'Sri Raani Dry Fruits Traders'}</option>
            </select>
          </div>
          <div className="lg:col-span-2">
            <label className="block font-medium text-gray-600 dark:text-gray-300 mb-1">User</label>
            <select
              value={userId}
              onChange={(e) => setUserId(e.target.value)}
              className="w-full h-8 px-2 rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
            >
              <option value="0">All Users</option>
              {(d?.users ?? []).map((u) => (
                <option key={u.id} value={String(u.id)}>{u.name}</option>
              ))}
            </select>
          </div>
          <div className="lg:col-span-1">
            <button
              type="button"
              onClick={() => void qc.invalidateQueries({ queryKey: ['sales'] })}
              className="w-full h-8 px-2.5 rounded-md bg-[#0d6efd] hover:bg-[#0b5ed7] text-white font-semibold inline-flex items-center justify-center gap-1 cursor-pointer"
            >
              <Search className="w-3.5 h-3.5" /> Apply
            </button>
          </div>
        </div>

        {/* Collapsible More filters */}
        <div className="pt-1 border-t border-[#e6e8ee] dark:border-gray-700">
          <button
            type="button"
            onClick={() => setShowMoreFilters((v) => !v)}
            className="inline-flex items-center gap-1 text-xs font-semibold text-gray-600 dark:text-gray-300 cursor-pointer"
          >
            {showMoreFilters ? <ChevronDown className="w-3.5 h-3.5" /> : <ChevronRight className="w-3.5 h-3.5" />}
            More filters
          </button>
          {showMoreFilters && (
            <div className="grid grid-cols-1 sm:grid-cols-3 gap-2.5 mt-2 text-xs">
              {lockedSaleType === '' && (
                <div>
                  <label className="block font-medium text-gray-600 dark:text-gray-300 mb-1">Sale type</label>
                  <select
                    value={saleType}
                    onChange={(e) => setSaleType(e.target.value)}
                    className="w-full h-8 px-2 rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
                  >
                    <option value="">All types</option>
                    <option value="retail">Retail</option>
                    <option value="wholesale">Wholesale</option>
                  </select>
                </div>
              )}
              <div>
                <label className="block font-medium text-gray-600 dark:text-gray-300 mb-1">Status</label>
                <select
                  value={status}
                  onChange={(e) => setStatus(e.target.value)}
                  className="w-full h-8 px-2 rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
                >
                  <option value="completed">Completed</option>
                  <option value="cancelled">Cancelled</option>
                  <option value="held">Held</option>
                  <option value="">All</option>
                </select>
              </div>
              <div>
                <label className="block font-medium text-gray-600 dark:text-gray-300 mb-1">Payment</label>
                <select
                  value={paymentStatus}
                  onChange={(e) => setPaymentStatus(e.target.value)}
                  className="w-full h-8 px-2 rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
                >
                  <option value="">All payments</option>
                  <option value="credit">Pay later (unpaid/partial)</option>
                  <option value="paid">Paid</option>
                  <option value="unpaid">Unpaid</option>
                  <option value="partial">Partial</option>
                </select>
              </div>
            </div>
          )}
        </div>
      </div>

      {/* 2 Large Tinted Stat Cards (1:1 with .sales-stat-sales & .sales-stat-reward) */}
      <div className="grid grid-cols-1 lg:grid-cols-2 gap-4">
        <div
          className="rounded-[14px] p-5 border shadow-xs min-h-[118px]"
          style={{
            background: 'linear-gradient(135deg, #fcf8ff 0%, #f5edff 100%)',
            borderColor: '#e8dbf6',
          }}
        >
          <div className="text-[13.5px] font-semibold text-[#6b7280]">Total Sales Amount</div>
          <div className="text-[28px] font-bold leading-tight my-1.5 text-[#3c2457]">
            {rsMoney(summary.total)}
          </div>
          <div className="flex flex-wrap items-center gap-2 text-[13.5px] text-[#6b7280]">
            <span>
              Received: <strong className="text-gray-900">{rsMoney(summary.received)}</strong>
            </span>
            <span className="text-[#c9c2d3]">|</span>
            <span>
              Balance: <strong className="text-gray-900">{rsMoney(summary.balance)}</strong>
            </span>
          </div>
        </div>

        <div
          className="rounded-[14px] p-5 border shadow-xs min-h-[118px]"
          style={{
            background: 'linear-gradient(135deg, #fff9f4 0%, #ffeedf 100%)',
            borderColor: '#f5ddc8',
          }}
        >
          <div className="text-[13.5px] font-semibold text-[#6b7280]">Total Loyalty Points Rewarded</div>
          <div className="text-[28px] font-bold leading-tight my-1.5 text-[#8a4b18]">
            {Number(summary.points ?? 0).toFixed(2)}
          </div>
          <div className="text-[13.5px] text-[#6b7280]">
            Total Discount Redeemed:{' '}
            <strong className="text-gray-900">{rsMoney(d?.redeemed_value ?? 0)}</strong>
          </div>
        </div>
      </div>

      {/* Transactions Card */}
      {waFeedback && (
        <div
          className={`px-4 py-2.5 rounded-xl border text-xs font-medium flex items-center justify-between gap-2 ${
            waFeedback.type === 'success'
              ? 'bg-emerald-50 dark:bg-emerald-900/20 border-emerald-200 dark:border-emerald-800 text-emerald-800 dark:text-emerald-300'
              : 'bg-red-50 dark:bg-red-900/20 border-red-200 dark:border-red-800 text-red-700 dark:text-red-300'
          }`}
        >
          <span>{waFeedback.message}</span>
          <div className="flex items-center gap-2 shrink-0">
            {waFeedback.pdfDownloadUrl && (
              <a
                href={waFeedback.pdfDownloadUrl}
                className="inline-flex items-center gap-1 px-2.5 py-1 rounded border border-emerald-600 text-emerald-700 dark:text-emerald-300 hover:bg-emerald-100 dark:hover:bg-emerald-900/40 font-semibold"
              >
                <Download className="w-3 h-3" /> Download PDF
              </a>
            )}
            {waFeedback.waUrl && (
              <a
                href={waFeedback.waUrl}
                target="_blank"
                rel="noreferrer"
                className="inline-flex items-center gap-1 px-2.5 py-1 rounded bg-emerald-600 hover:bg-emerald-700 text-white font-semibold"
              >
                <MessageCircle className="w-3 h-3" /> Open WhatsApp
              </a>
            )}
            <button type="button" onClick={() => setWaFeedback(null)} className="cursor-pointer opacity-70 hover:opacity-100">
              <X className="w-3.5 h-3.5" />
            </button>
          </div>
        </div>
      )}
      <div className="bg-white dark:bg-gray-800 rounded-[14px] border border-[#e6e8ee] dark:border-gray-700 shadow-[0_8px_24px_rgba(15,23,42,0.07)] overflow-hidden">
        <div className="px-4 py-3.5 border-b border-[#e6e8ee] dark:border-gray-700 flex flex-wrap items-center justify-between gap-2">
          <div>
            <h5 className="text-[16.5px] font-bold text-gray-900 dark:text-white leading-tight">
              Transactions
            </h5>
            <div className="text-xs text-gray-500">
              {summary.count} invoice{summary.count === 1 ? '' : 's'} in the selected period
            </div>
          </div>
          <div className="flex flex-wrap items-center gap-2">
            <button
              type="button"
              onClick={exportCsv}
              className="h-8 px-2.5 rounded-md border border-[#d1d5db] dark:border-gray-600 hover:bg-gray-50 dark:hover:bg-gray-700 text-xs font-medium inline-flex items-center gap-1 cursor-pointer"
            >
              <Download className="w-3.5 h-3.5" /> Export CSV
            </button>
            <button
              type="button"
              onClick={() => window.print()}
              className="h-8 px-2.5 rounded-md border border-[#d1d5db] dark:border-gray-600 hover:bg-gray-50 dark:hover:bg-gray-700 text-xs font-medium inline-flex items-center gap-1 cursor-pointer"
            >
              <Printer className="w-3.5 h-3.5" /> Print
            </button>
          </div>
        </div>

        <TableToolbar pageSize={pageSize} onPageSize={setPageSize} search={tableSearch} onSearch={setTableSearch} />

        <div className="overflow-x-auto">
          <table className="w-full text-xs sm:text-sm">
            <thead className="bg-gray-50 dark:bg-gray-700/40 text-xs text-gray-500 dark:text-gray-400 border-b border-[#e6e8ee] dark:border-gray-700">
              <tr>
                <th className="text-center px-3 py-2.5 text-[11px] uppercase tracking-wide font-semibold text-gray-500 dark:text-gray-400 w-12">S.No</th>
                <th className="text-left px-3.5 py-2.5 font-semibold">Date</th>
                <th className="text-left px-3 py-2.5 font-semibold">Invoice no.</th>
                <th className="text-left px-3 py-2.5 font-semibold">Party Name</th>
                <th className="text-left px-3 py-2.5 font-semibold">Transaction</th>
                <th className="text-left px-3 py-2.5 font-semibold">Payment Type</th>
                <th className="text-right px-3 py-2.5 font-semibold">Amount</th>
                <th className="text-right px-3 py-2.5 font-semibold">Balance</th>
                <th className="text-left px-3 py-2.5 font-semibold">Status</th>
                <th className="text-right px-3.5 py-2.5 font-semibold">Actions</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-[#e6e8ee] dark:divide-gray-700">
              {isLoading ? (
                <tr>
                  <td colSpan={10} className="px-4 py-8 text-center text-gray-400">Loading sales...</td>
                </tr>
              ) : paginatedRows.length === 0 ? (
                <tr>
                  <td colSpan={10} className="px-4 py-8 text-center text-gray-400">
                    No sales found for the selected filters.
                  </td>
                </tr>
              ) : (
                paginatedRows.map((row, idx) => {
                  const isCredit = row.payment_status === 'unpaid' || row.payment_status === 'partial';
                  return (
                    <tr
                      key={row.id}
                      className={isCredit ? 'bg-amber-50/80 dark:bg-amber-950/20' : 'hover:bg-gray-50 dark:hover:bg-gray-700/30'}
                    >
                      <td className="px-3 py-2.5 text-center text-xs font-semibold text-gray-500 dark:text-gray-400 tabular-nums whitespace-nowrap">{startIndex + idx + 1}</td>
                      <td className="px-3.5 py-2.5 whitespace-nowrap">{formatDateDmy(row.sale_date)}</td>
                      <td className="px-3 py-2.5 font-semibold whitespace-nowrap">{row.invoice_no}</td>
                      <td className="px-3 py-2.5">
                        <div>{row.customer_name || 'Cash Sale'}</div>
                        <div className="text-[11px] text-gray-500 capitalize">
                          {row.sale_type}
                          {row.customer_phone ? ` · ${row.customer_phone}` : ''}
                        </div>
                      </td>
                      <td className="px-3 py-2.5">
                        <span className="inline-block px-2 py-0.5 rounded bg-gray-100 dark:bg-gray-700 border border-gray-300 dark:border-gray-600 text-[11px] font-semibold">
                          Sale
                        </span>
                      </td>
                      <td className="px-3 py-2.5 text-xs">{row.payment_type || '-'}</td>
                      <td className="px-3 py-2.5 text-right font-semibold whitespace-nowrap">{rsMoney(row.total)}</td>
                      <td className="px-3 py-2.5 text-right whitespace-nowrap">{rsMoney(row.balance ?? 0)}</td>
                      <td className="px-3 py-2.5">
                        <span className={`inline-block px-2 py-0.5 rounded text-[11px] font-semibold capitalize ${paymentBadge(row.payment_status)}`}>
                          {row.payment_status}
                        </span>
                        {row.status !== 'completed' && (
                          <div className="mt-1">
                            <span className="inline-block px-1.5 py-0.5 rounded bg-gray-500 text-white text-[10px] capitalize">
                              {row.status}
                            </span>
                          </div>
                        )}
                      </td>
                      <td className="px-3.5 py-2.5 text-right whitespace-nowrap">
                        <div className="inline-flex items-center gap-1">
                          <button
                            onClick={() => setDetailId(row.id)}
                            className="p-1.5 rounded border border-blue-300 text-blue-600 hover:bg-blue-50 cursor-pointer"
                            title="View"
                          >
                            <Eye className="w-3.5 h-3.5" />
                          </button>
                          {perms.print && (
                            <a
                              href={`${LEGACY_ORIGIN}/sales/${row.id}/print`}
                              target="_blank"
                              rel="noreferrer"
                              className="p-1.5 rounded border border-gray-300 dark:border-gray-600 text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-700"
                              title="Print"
                            >
                              <Printer className="w-3.5 h-3.5" />
                            </a>
                          )}
                          {row.status === 'held' ? (
                            <Link
                              to={`/pos?resume=${row.id}`}
                              className="p-1.5 rounded border border-amber-300 dark:border-amber-700 text-amber-700 dark:text-amber-300 hover:bg-amber-50 dark:hover:bg-amber-900/30"
                              title="Resume / Edit Held Bill"
                            >
                              <PenSquare className="w-3.5 h-3.5" />
                            </Link>
                          ) : (
                            perms.edit &&
                            row.status === 'completed' && (
                              <Link
                                to={`/sales/${row.id}/edit`}
                                className="p-1.5 rounded border border-amber-300 dark:border-amber-700 text-amber-700 dark:text-amber-300 hover:bg-amber-50 dark:hover:bg-amber-900/30"
                                title="Edit Sale"
                              >
                                <PenSquare className="w-3.5 h-3.5" />
                              </Link>
                            )
                          )}
                          {perms.whatsapp && row.status !== 'cancelled' && (
                            <button
                              type="button"
                              disabled={waSendingId === row.id}
                              onClick={() => whatsappMut.mutate(row.id)}
                              className="p-1.5 rounded border border-emerald-300 dark:border-emerald-700 text-emerald-600 dark:text-emerald-400 hover:bg-emerald-50 dark:hover:bg-emerald-900/30 disabled:opacity-50 cursor-pointer"
                              title="Send via WhatsApp"
                            >
                              <MessageCircle className="w-3.5 h-3.5" />
                            </button>
                          )}
                          {row.status === 'held' ? (
                            <button
                              onClick={() => {
                                if (window.confirm('Discard this held bill?')) discardMut.mutate(row.id);
                              }}
                              className="p-1.5 rounded border border-red-300 text-red-600 hover:bg-red-50 cursor-pointer"
                              title="Discard held bill"
                            >
                              <Trash2 className="w-3.5 h-3.5" />
                            </button>
                          ) : (
                            perms.delete && (
                              <button
                                onClick={() => {
                                  if (window.confirm('Delete this sale bill? It will be hidden from normal screens.')) {
                                    deleteMut.mutate(row.id);
                                  }
                                }}
                                className="p-1.5 rounded border border-red-300 text-red-600 hover:bg-red-50 cursor-pointer"
                                title="Delete"
                              >
                                <Trash2 className="w-3.5 h-3.5" />
                              </button>
                            )
                          )}
                        </div>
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

      {/* Invoice Detail Modal */}
      {detailId !== null && detailRes?.data && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
          <div className="w-full max-w-2xl bg-white dark:bg-gray-800 rounded-xl shadow-2xl border border-[#e6e8ee] dark:border-gray-700 overflow-hidden">
            <div className="px-5 py-3.5 border-b border-[#e6e8ee] dark:border-gray-700 flex justify-between items-center">
              <h3 className="font-bold text-sm">{detailRes.data.sale.invoice_no}</h3>
              <button onClick={() => setDetailId(null)} className="cursor-pointer"><X className="w-4 h-4" /></button>
            </div>
            <div className="p-5 space-y-3 text-xs">
              <div className="grid grid-cols-3 gap-2">
                <div><span className="text-gray-500">Customer:</span> {detailRes.data.sale.customer_name || 'Cash Sales'}</div>
                <div><span className="text-gray-500">Date:</span> {detailRes.data.sale.sale_date}</div>
                <div className="text-right"><span className="text-gray-500">Total:</span> <strong>{rsMoney(detailRes.data.sale.total)}</strong></div>
              </div>
              <table className="w-full border border-[#e6e8ee] dark:border-gray-700">
                <thead className="bg-gray-50 dark:bg-gray-700/50">
                  <tr>
                    <th className="text-center px-3 py-2 text-[11px] uppercase tracking-wide font-semibold text-gray-500 dark:text-gray-400 w-12">S.No</th>
                    <th className="text-left px-3 py-2">Item</th>
                    <th className="text-right px-2 py-2">Qty</th>
                    <th className="text-right px-2 py-2">Price</th>
                    <th className="text-right px-3 py-2">Total</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-[#e6e8ee] dark:divide-gray-700">
                  {detailRes.data.items.map((it, idx) => (
                    <tr key={it.id}>
                      <td className="px-3 py-2 text-center text-xs font-semibold text-gray-500 dark:text-gray-400 tabular-nums whitespace-nowrap">{idx + 1}</td>
                      <td className="px-3 py-2 font-medium">{it.product_name || 'Product'}</td>
                      <td className="px-2 py-2 text-right">{it.quantity}</td>
                      <td className="px-2 py-2 text-right">{rsMoney(it.unit_price)}</td>
                      <td className="px-3 py-2 text-right font-semibold">{rsMoney(it.total)}</td>
                    </tr>
                  ))}
                </tbody>
              </table>
              <div className="flex justify-end gap-2 pt-2">
                {perms.edit && detailRes.data.sale.status === 'completed' && (
                  <Link
                    to={`/sales/${detailRes.data.sale.id}/edit`}
                    onClick={() => setDetailId(null)}
                    className="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-lg border border-amber-300 dark:border-amber-700 text-amber-700 dark:text-amber-300 hover:bg-amber-50 dark:hover:bg-amber-900/30 font-semibold"
                  >
                    <PenSquare className="w-3.5 h-3.5" /> Edit Sale
                  </Link>
                )}
                {perms.whatsapp && detailRes.data.sale.status !== 'cancelled' && (
                  <button
                    type="button"
                    disabled={waSendingId === detailRes.data.sale.id}
                    onClick={() => whatsappMut.mutate(detailRes.data.sale.id)}
                    className="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white font-semibold disabled:opacity-50 cursor-pointer"
                  >
                    <MessageCircle className="w-3.5 h-3.5" /> WhatsApp PDF
                  </button>
                )}
                <a
                  href={`${LEGACY_ORIGIN}/sales/${detailRes.data.sale.id}/pdf?download=1`}
                  className="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-lg border border-gray-300 dark:border-gray-600 text-gray-700 dark:text-gray-200 hover:bg-gray-100 dark:hover:bg-gray-700 font-semibold"
                >
                  <Download className="w-3.5 h-3.5" /> PDF
                </a>
                <a
                  href={`${LEGACY_ORIGIN}/sales/${detailRes.data.sale.id}/print`}
                  target="_blank"
                  rel="noreferrer"
                  className="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-lg bg-[#8a4b18] text-white font-semibold"
                >
                  <Printer className="w-3.5 h-3.5" /> Print Invoice
                </a>
              </div>
            </div>
          </div>
        </div>
      )}
    </div>
  );
}
