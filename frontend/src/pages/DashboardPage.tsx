import React, { useEffect, useState } from 'react';
import { useQuery } from '@tanstack/react-query';
import { Link } from 'react-router-dom';
import {
  AlertCircle,
  AlertTriangle,
  Building2,
  Calendar,
  CreditCard,
  HandCoins,
  Landmark,
  MinusCircle,
  Receipt,
  ShoppingBag,
  Smartphone,
  TrendingUp,
  Truck,
  Users,
  Wallet,
  X,
} from 'lucide-react';
import {
  Area,
  AreaChart,
  CartesianGrid,
  Cell,
  Legend,
  Pie,
  PieChart,
  ResponsiveContainer,
  Tooltip,
  XAxis,
  YAxis,
} from 'recharts';
import { api } from '@/lib/api';
import { rsMoney } from '@/components/DataTableControls';

interface DashboardData {
  daily_only: boolean;
  stats: Record<string, number | string>;
  weekly: Array<{ day?: string; label?: string; amount?: number; total?: number }>;
  mix: { retail?: number; wholesale?: number } | Array<{ sale_type?: string; label?: string; total?: number; amount?: number }>;
  top_products: Array<{ product_name?: string; name?: string; qty?: number | string; amount?: number | string }>;
  recent_sales: Array<{
    invoice_no: string;
    sale_date: string;
    sale_type: string;
    total?: number | string;
    status?: string;
  }>;
  recent_purchases: Array<{
    purchase_no: string;
    purchase_date: string;
    total: number | string;
    status: string;
  }>;
  low_stock: Array<{ name: string; stock_qty: number | string; min_stock: number | string }>;
  negative_stock: Array<{ name: string; sku?: string; stock_qty: number | string; min_stock?: number | string }>;
  expiring: Array<{
    product_name: string;
    batch_no: string;
    expiry_date: string;
    days_left?: number;
    status?: string;
  }>;
  best_before_settings?: { enabled?: boolean; days?: number; message?: string };
  best_before_summary?: { total?: number; expired?: number };
}

const PIE_COLORS = ['#8a4b18', '#c47a2c'];

export function DashboardPage({ dailyOnly = false }: { dailyOnly?: boolean }) {
  const [alertModalDismissed, setAlertModalDismissed] = useState(false);

  const { data, isLoading, isError } = useQuery({
    queryKey: ['dashboard', dailyOnly ? 'daily' : 'overview'],
    queryFn: () =>
      api.get<{ ok: boolean; data: DashboardData }>(
        `/api/v1/dashboard${dailyOnly ? '?mode=daily' : ''}`
      ),
  });

  useEffect(() => {
    setAlertModalDismissed(false);
  }, [dailyOnly]);

  const d = data?.data;
  const stats = d?.stats ?? {};
  const bbSettings = d?.best_before_settings ?? { enabled: false, days: 30, message: '' };
  const bbSummary = d?.best_before_summary ?? { total: 0, expired: 0 };

  const weeklyData = Array.isArray(d?.weekly)
    ? d.weekly.map((row) => ({
        day: row.label || row.day || '',
        total: Number(row.amount ?? row.total ?? 0),
      }))
    : [];

  const mixData = (() => {
    if (!d?.mix) return [];
    if (Array.isArray(d.mix)) {
      return d.mix.map((row) => ({
        name: row.sale_type || row.label || 'Other',
        value: Number(row.total ?? row.amount ?? 0),
      }));
    }
    return [
      { name: 'Retail', value: Number(d.mix.retail ?? 0) },
      { name: 'Wholesale', value: Number(d.mix.wholesale ?? 0) },
    ];
  })();

  if (isLoading) {
    return (
      <div className="grid grid-cols-2 lg:grid-cols-4 gap-4">
        {[1, 2, 3, 4, 5, 6, 7, 8].map((n) => (
          <div
            key={n}
            className="h-24 rounded-[14px] bg-white dark:bg-gray-800 border border-[#e6e8ee] dark:border-gray-700 animate-pulse"
          />
        ))}
      </div>
    );
  }

  if (isError || !d) {
    return (
      <div className="p-6 rounded-xl bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-800 text-red-700 dark:text-red-300">
        Failed to load dashboard data.
      </div>
    );
  }

  const bbTitle = bbSettings.enabled
    ? `Best Before Alerts (${Number(bbSettings.days ?? 30)}d)`
    : 'Best Before Alerts';
  const bbTotal = Number(bbSummary.total ?? stats.expiring_batches ?? 0);
  const bbExpired = Number(bbSummary.expired ?? stats.expired_batches ?? 0);
  const bbValue = bbExpired > 0 ? `${bbTotal} / ${bbExpired} expired` : String(bbTotal);

  const cards = [
    { label: 'Today Sales', value: rsMoney(stats.today_sales ?? 0), icon: CreditCard, bg: 'bg-[#198754] text-white' },
    { label: 'Today Purchase', value: rsMoney(stats.today_purchase ?? 0), icon: ShoppingBag, bg: 'bg-[#0d6efd] text-white' },
    { label: 'Today Expenses', value: rsMoney(stats.today_expenses ?? 0), icon: Receipt, bg: 'bg-[#dc3545] text-white' },
    { label: 'Gross Profit', value: rsMoney(stats.gross_profit ?? 0), icon: TrendingUp, bg: 'bg-[#198754] text-white' },
    { label: 'Net Profit', value: rsMoney(stats.net_profit ?? 0), icon: Wallet, bg: 'bg-[#0d6efd] text-white' },
    { label: 'Total Customers', value: String(Number(stats.total_customers ?? 0)), icon: Users, bg: 'bg-[#0dcaf0] text-gray-900' },
    { label: 'Total Suppliers', value: String(Number(stats.total_suppliers ?? 0)), icon: Truck, bg: 'bg-[#0dcaf0] text-gray-900' },
    { label: 'Low Stock Items', value: String(Number(stats.low_stock ?? d.low_stock.length)), icon: AlertTriangle, bg: 'bg-[#ffc107] text-gray-900' },
    { label: 'Negative Stock Items', value: String(Number(stats.negative_stock ?? 0)), icon: MinusCircle, bg: 'bg-[#dc3545] text-white' },
  ];

  if (!dailyOnly) {
    cards.push(
      { label: 'UPI Today', value: rsMoney(stats.upi_today ?? 0), icon: Smartphone, bg: 'bg-[#198754] text-white' },
      { label: 'Account Balance', value: rsMoney(stats.account_balance ?? 0), icon: Landmark, bg: 'bg-[#0d6efd] text-white' },
      { label: 'Customer Outstanding', value: rsMoney(stats.customer_outstanding ?? 0), icon: HandCoins, bg: 'bg-[#dc3545] text-white' },
      { label: bbTitle, value: bbValue, icon: Calendar, bg: 'bg-[#ffc107] text-gray-900' }
    );
  }

  const hasHomeAlerts = (d.negative_stock?.length ?? 0) > 0 || (d.expiring?.length ?? 0) > 0;
  const showHomeModal = hasHomeAlerts && !alertModalDismissed;

  return (
    <div className="space-y-4">
      {/* Header Row (1:1 with resources/views/dashboard/index.php) */}
      <div className="flex items-center justify-between gap-3">
        <div>
          <h4 className="text-xl font-bold text-gray-900 dark:text-white leading-tight">
            {dailyOnly ? 'Daily Summary' : 'Business Overview'}
          </h4>
          <div className="text-xs text-gray-500 dark:text-gray-400">
            Live figures from MySQL - no demo values
          </div>
        </div>
        <div className="inline-flex rounded-md border border-gray-400 dark:border-gray-600 overflow-hidden text-xs font-medium">
          <Link
            to="/dashboard"
            className={`px-3 py-1.5 transition-colors ${
              !dailyOnly
                ? 'bg-[#6c757d] text-white'
                : 'bg-white dark:bg-gray-800 text-gray-700 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-700'
            }`}
          >
            Overview
          </Link>
          <Link
            to="/dashboard/daily"
            className={`px-3 py-1.5 border-l border-gray-400 dark:border-gray-600 transition-colors ${
              dailyOnly
                ? 'bg-[#6c757d] text-white'
                : 'bg-white dark:bg-gray-800 text-gray-700 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-700'
            }`}
          >
            Daily
          </Link>
        </div>
      </div>

      {/* Stat Cards Grid (4 per row on desktop, 2 on mobile) */}
      <div className="grid grid-cols-2 lg:grid-cols-4 gap-4">
        {cards.map((card) => (
          <div
            key={card.label}
            className="bg-white dark:bg-gray-800 rounded-[14px] p-4 border border-[#e6e8ee] dark:border-gray-700 shadow-[0_8px_24px_rgba(15,23,42,0.07)] flex items-start justify-between gap-3"
          >
            <div className="min-w-0">
              <div className="text-[12px] font-semibold tracking-[0.3px] uppercase text-[#6b7280] dark:text-gray-400">
                {card.label}
              </div>
              <div className="mt-1.5 text-[22px] font-bold tracking-tight text-gray-900 dark:text-white leading-snug">
                {card.value}
              </div>
            </div>
            <span className={`w-[38px] h-[38px] rounded-[11px] inline-flex items-center justify-center shrink-0 ${card.bg}`}>
              <card.icon className="w-4 h-4" />
            </span>
          </div>
        ))}
      </div>

      {/* Row 2: Charts (8 / 4 split) */}
      <div className="grid grid-cols-1 lg:grid-cols-12 gap-4">
        <div className="lg:col-span-8 bg-white dark:bg-gray-800 rounded-[14px] border border-[#e6e8ee] dark:border-gray-700 shadow-[0_8px_24px_rgba(15,23,42,0.07)] overflow-hidden">
          <div className="px-4 py-3 border-b border-[#e6e8ee] dark:border-gray-700">
            <h6 className="text-sm font-bold text-gray-900 dark:text-white">Last 7 days sales</h6>
          </div>
          <div className="p-4 h-64">
            {weeklyData.length > 0 ? (
              <ResponsiveContainer width="100%" height="100%">
                <AreaChart data={weeklyData}>
                  <defs>
                    <linearGradient id="salesFill" x1="0" y1="0" x2="0" y2="1">
                      <stop offset="5%" stopColor="#c47a2c" stopOpacity={0.28} />
                      <stop offset="95%" stopColor="#c47a2c" stopOpacity={0.02} />
                    </linearGradient>
                  </defs>
                  <CartesianGrid strokeDasharray="3 3" stroke="#e5e7eb" opacity={0.5} />
                  <XAxis dataKey="day" tick={{ fontSize: 11 }} />
                  <YAxis tick={{ fontSize: 11 }} tickFormatter={(v) => `Rs ${v}`} />
                  <Tooltip formatter={(val) => rsMoney(Number(val))} />
                  <Area type="monotone" dataKey="total" stroke="#8a4b18" strokeWidth={2.5} fill="url(#salesFill)" />
                </AreaChart>
              </ResponsiveContainer>
            ) : (
              <div className="h-full flex items-center justify-center text-sm text-gray-400">
                No sales recorded in the past 7 days yet.
              </div>
            )}
          </div>
        </div>

        <div className="lg:col-span-4 bg-white dark:bg-gray-800 rounded-[14px] border border-[#e6e8ee] dark:border-gray-700 shadow-[0_8px_24px_rgba(15,23,42,0.07)] overflow-hidden">
          <div className="px-4 py-3 border-b border-[#e6e8ee] dark:border-gray-700">
            <h6 className="text-sm font-bold text-gray-900 dark:text-white">
              Retail vs Wholesale (this month)
            </h6>
          </div>
          <div className="p-4 h-64">
            {mixData.some((m) => m.value > 0) ? (
              <ResponsiveContainer width="100%" height="100%">
                <PieChart>
                  <Pie
                    data={mixData}
                    dataKey="value"
                    nameKey="name"
                    cx="50%"
                    cy="55%"
                    innerRadius={52}
                    outerRadius={82}
                    paddingAngle={2}
                  >
                    {mixData.map((_, i) => (
                      <Cell key={i} fill={PIE_COLORS[i % PIE_COLORS.length]} />
                    ))}
                  </Pie>
                  <Tooltip formatter={(val) => rsMoney(Number(val))} />
                  <Legend verticalAlign="top" height={28} />
                </PieChart>
              </ResponsiveContainer>
            ) : (
              <div className="h-full flex items-center justify-center text-sm text-gray-400">
                No monthly sales yet.
              </div>
            )}
          </div>
        </div>
      </div>

      {/* Row 3: Recent Sales & Recent Purchases (6 / 6 split, 1:1 with PHP) */}
      <div className="grid grid-cols-1 lg:grid-cols-2 gap-4">
        <div className="bg-white dark:bg-gray-800 rounded-[14px] border border-[#e6e8ee] dark:border-gray-700 shadow-[0_8px_24px_rgba(15,23,42,0.07)] overflow-hidden">
          <div className="px-4 py-3 border-b border-[#e6e8ee] dark:border-gray-700">
            <h6 className="text-sm font-bold text-gray-900 dark:text-white">Recent sales</h6>
          </div>
          <div className="overflow-x-auto">
            <table className="w-full text-xs sm:text-sm">
              <thead className="bg-gray-50 dark:bg-gray-700/40 text-xs text-gray-500 dark:text-gray-400 border-b border-[#e6e8ee] dark:border-gray-700">
                <tr>
                  <th className="text-center px-3 py-2.5 text-[11px] uppercase tracking-wide font-semibold text-gray-500 dark:text-gray-400 w-12">S.No</th>
                  <th className="text-left px-3.5 py-2.5 font-semibold">Invoice</th>
                  <th className="text-left px-3 py-2.5 font-semibold">Date</th>
                  <th className="text-left px-3 py-2.5 font-semibold">Type</th>
                  <th className="text-right px-3 py-2.5 font-semibold">Total</th>
                  <th className="text-left px-3.5 py-2.5 font-semibold">Status</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-[#e6e8ee] dark:divide-gray-700">
                {d.recent_sales.length === 0 ? (
                  <tr>
                    <td colSpan={6} className="px-4 py-6 text-center text-gray-400">No sales yet.</td>
                  </tr>
                ) : (
                  d.recent_sales.map((r, idx) => (
                    <tr key={r.invoice_no || idx}>
                      <td className="px-3 py-2 text-center text-xs font-semibold text-gray-500 dark:text-gray-400 tabular-nums whitespace-nowrap">{idx + 1}</td>
                      <td className="px-3.5 py-2 font-bold text-gray-900 dark:text-white">{r.invoice_no}</td>
                      <td className="px-3 py-2 text-xs text-gray-600 dark:text-gray-300 whitespace-nowrap">{r.sale_date}</td>
                      <td className="px-3 py-2 capitalize">{r.sale_type}</td>
                      <td className="px-3 py-2 text-right whitespace-nowrap">{rsMoney(r.total ?? 0)}</td>
                      <td className="px-3.5 py-2">
                        <span
                          className={`inline-block px-2 py-0.5 rounded text-[11px] font-semibold ${
                            r.status === 'completed'
                              ? 'bg-[#198754] text-white'
                              : 'bg-[#6c757d] text-white'
                          }`}
                        >
                          {r.status || 'completed'}
                        </span>
                      </td>
                    </tr>
                  ))
                )}
              </tbody>
            </table>
          </div>
        </div>

        <div className="bg-white dark:bg-gray-800 rounded-[14px] border border-[#e6e8ee] dark:border-gray-700 shadow-[0_8px_24px_rgba(15,23,42,0.07)] overflow-hidden">
          <div className="px-4 py-3 border-b border-[#e6e8ee] dark:border-gray-700">
            <h6 className="text-sm font-bold text-gray-900 dark:text-white">Recent purchases</h6>
          </div>
          <div className="overflow-x-auto">
            <table className="w-full text-xs sm:text-sm">
              <thead className="bg-gray-50 dark:bg-gray-700/40 text-xs text-gray-500 dark:text-gray-400 border-b border-[#e6e8ee] dark:border-gray-700">
                <tr>
                  <th className="text-center px-3 py-2.5 text-[11px] uppercase tracking-wide font-semibold text-gray-500 dark:text-gray-400 w-12">S.No</th>
                  <th className="text-left px-3.5 py-2.5 font-semibold">Purchase</th>
                  <th className="text-left px-3 py-2.5 font-semibold">Date</th>
                  <th className="text-right px-3 py-2.5 font-semibold">Total</th>
                  <th className="text-left px-3.5 py-2.5 font-semibold">Status</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-[#e6e8ee] dark:divide-gray-700">
                {(d.recent_purchases ?? []).length === 0 ? (
                  <tr>
                    <td colSpan={5} className="px-4 py-6 text-center text-gray-400">No purchases yet.</td>
                  </tr>
                ) : (
                  d.recent_purchases.map((r, idx) => (
                    <tr key={r.purchase_no || idx}>
                      <td className="px-3 py-2 text-center text-xs font-semibold text-gray-500 dark:text-gray-400 tabular-nums whitespace-nowrap">{idx + 1}</td>
                      <td className="px-3.5 py-2 font-bold text-gray-900 dark:text-white">{r.purchase_no}</td>
                      <td className="px-3 py-2 text-xs text-gray-600 dark:text-gray-300 whitespace-nowrap">{r.purchase_date}</td>
                      <td className="px-3 py-2 text-right whitespace-nowrap">{rsMoney(r.total)}</td>
                      <td className="px-3.5 py-2">
                        <span className="inline-block px-2 py-0.5 rounded text-[11px] font-semibold bg-[#6c757d] text-white">
                          {r.status}
                        </span>
                      </td>
                    </tr>
                  ))
                )}
              </tbody>
            </table>
          </div>
        </div>
      </div>

      {/* Row 4: Top Selling Items, Low Stock, Best Before Alerts (4 / 4 / 4 split, 1:1 with PHP) */}
      <div className="grid grid-cols-1 lg:grid-cols-3 gap-4">
        <div className="bg-white dark:bg-gray-800 rounded-[14px] border border-[#e6e8ee] dark:border-gray-700 shadow-[0_8px_24px_rgba(15,23,42,0.07)] overflow-hidden">
          <div className="px-4 py-3 border-b border-[#e6e8ee] dark:border-gray-700">
            <h6 className="text-sm font-bold text-gray-900 dark:text-white">Top selling items</h6>
          </div>
          <ul className="divide-y divide-[#e6e8ee] dark:divide-gray-700 text-sm">
            {(d.top_products ?? []).length === 0 ? (
              <li className="px-4 py-3 text-gray-400 text-xs">No sales recorded.</li>
            ) : (
              d.top_products.map((p, idx) => (
                <li key={idx} className="px-4 py-2.5 flex items-center justify-between">
                  <span>{p.product_name || p.name}</span>
                  <strong className="text-gray-900 dark:text-white">{rsMoney(p.amount ?? 0)}</strong>
                </li>
              ))
            )}
          </ul>
        </div>

        <div className="bg-white dark:bg-gray-800 rounded-[14px] border border-[#e6e8ee] dark:border-gray-700 shadow-[0_8px_24px_rgba(15,23,42,0.07)] overflow-hidden">
          <div className="px-4 py-3 border-b border-[#e6e8ee] dark:border-gray-700">
            <h6 className="text-sm font-bold text-gray-900 dark:text-white">Low stock</h6>
          </div>
          <ul className="divide-y divide-[#e6e8ee] dark:divide-gray-700 text-sm">
            {d.low_stock.length === 0 ? (
              <li className="px-4 py-3 text-gray-400 text-xs">All products above minimum stock.</li>
            ) : (
              d.low_stock.map((p, idx) => (
                <li key={idx} className="px-4 py-2.5 flex items-center justify-between">
                  <span>{p.name}</span>
                  <span className="text-red-600 dark:text-red-400 text-xs font-medium">
                    {String(p.stock_qty)} / {String(p.min_stock)}
                  </span>
                </li>
              ))
            )}
          </ul>
        </div>

        <div className="bg-white dark:bg-gray-800 rounded-[14px] border border-[#e6e8ee] dark:border-gray-700 shadow-[0_8px_24px_rgba(15,23,42,0.07)] overflow-hidden">
          <div className="px-4 py-3 border-b border-[#e6e8ee] dark:border-gray-700">
            <h6 className="text-sm font-bold text-gray-900 dark:text-white">
              Best Before alerts{bbSettings.enabled ? ` (${Number(bbSettings.days ?? 30)} days)` : ''}
            </h6>
          </div>
          {bbSettings.enabled && bbSettings.message && (
            <div className="px-3.5 py-2 bg-amber-50 dark:bg-amber-900/30 text-amber-800 dark:text-amber-200 text-xs flex items-center gap-1.5 border-b border-amber-200 dark:border-amber-800">
              <AlertCircle className="w-3.5 h-3.5 shrink-0" />
              <span>{bbSettings.message}</span>
            </div>
          )}
          <ul className="divide-y divide-[#e6e8ee] dark:divide-gray-700 text-sm">
            {d.expiring.length === 0 ? (
              <li className="px-4 py-3 text-gray-400 text-xs">No best-before alerts right now.</li>
            ) : (
              d.expiring.map((b, idx) => {
                const cls =
                  b.status === 'expired'
                    ? 'text-red-600'
                    : b.status === 'critical'
                    ? 'text-amber-600'
                    : 'text-gray-500';
                return (
                  <li key={idx} className="px-4 py-2.5 flex items-center justify-between gap-2">
                    <span>
                      {b.product_name}{' '}
                      <small className="text-gray-400">{b.batch_no}</small>
                    </span>
                    <span className={`text-xs whitespace-nowrap ${cls}`}>
                      {b.expiry_date}
                      {b.days_left !== undefined && (
                        <small className="ml-1">
                          ({b.days_left < 0 ? `${Math.abs(b.days_left)}d overdue` : `${b.days_left}d`})
                        </small>
                      )}
                    </span>
                  </li>
                );
              })
            )}
          </ul>
        </div>
      </div>

      {/* Home Alert Modal (1:1 with PHP #homeAlertModal) */}
      {showHomeModal && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
          <div className="w-full max-w-2xl bg-white dark:bg-gray-800 rounded-xl shadow-2xl border border-[#e6e8ee] dark:border-gray-700 overflow-hidden">
            <div className="px-5 py-3.5 bg-amber-50 dark:bg-amber-900/30 border-b border-amber-200 dark:border-amber-800 flex items-start justify-between">
              <div>
                <h5 className="text-base font-bold text-gray-900 dark:text-white flex items-center gap-2">
                  <AlertTriangle className="w-4 h-4 text-amber-600" />
                  Stock and Best Before alerts
                </h5>
                <div className="text-xs text-gray-600 dark:text-gray-300">
                  Review these alerts before you start billing.
                </div>
              </div>
              <button
                type="button"
                onClick={() => setAlertModalDismissed(true)}
                className="p-1 text-gray-500 hover:text-gray-800 cursor-pointer"
              >
                <X className="w-4 h-4" />
              </button>
            </div>

            <div className="p-5 space-y-4 max-h-[65vh] overflow-y-auto text-sm">
              {d.negative_stock.length > 0 && (
                <div className="space-y-2">
                  <div className="p-2.5 rounded-lg bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-800 text-red-700 dark:text-red-300 text-xs">
                    <strong>Negative stock:</strong> {d.negative_stock.length} item(s) were sold beyond available stock.{' '}
                    <Link to="/stock/low-stock" className="underline font-semibold">Review stock</Link>
                  </div>
                  <table className="w-full text-xs">
                    <thead className="bg-gray-50 dark:bg-gray-700/40">
                      <tr>
                        <th className="text-center px-2 py-2 text-[11px] uppercase tracking-wide font-semibold text-gray-500 dark:text-gray-400 w-12">S.No</th>
                        <th className="text-left px-3 py-2">Product</th>
                        <th className="text-left px-2 py-2">SKU</th>
                        <th className="text-right px-2 py-2">Stock</th>
                        <th className="text-right px-3 py-2">Minimum</th>
                      </tr>
                    </thead>
                    <tbody className="divide-y divide-[#e6e8ee] dark:divide-gray-700">
                      {d.negative_stock.map((n, idx) => (
                        <tr key={idx}>
                          <td className="px-2 py-1.5 text-center text-xs font-semibold text-gray-500 dark:text-gray-400 tabular-nums whitespace-nowrap">{idx + 1}</td>
                          <td className="px-3 py-1.5 font-medium">{n.name}</td>
                          <td className="px-2 py-1.5 font-mono">{n.sku || ''}</td>
                          <td className="px-2 py-1.5 text-right text-red-600 font-bold">{String(n.stock_qty)}</td>
                          <td className="px-3 py-1.5 text-right">{String(n.min_stock ?? 0)}</td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div>
              )}

              {d.expiring.length > 0 && (
                <div className="space-y-2">
                  <div className="p-2.5 rounded-lg bg-amber-50 dark:bg-amber-900/20 border border-amber-200 dark:border-amber-800 text-amber-800 dark:text-amber-300 text-xs">
                    <strong>Best Before alerts:</strong> {d.expiring.length} item(s) need attention.{' '}
                    {bbSettings.message ? <span>{bbSettings.message} </span> : null}
                    <Link to="/stock/expiry" className="underline font-semibold">Review batches</Link>
                  </div>
                  <ul className="divide-y divide-[#e6e8ee] dark:divide-gray-700 text-xs">
                    {d.expiring.map((b, idx) => {
                      const cls =
                        b.status === 'expired'
                          ? 'text-red-600'
                          : b.status === 'critical'
                          ? 'text-amber-600'
                          : 'text-gray-500';
                      return (
                        <li key={idx} className="py-2 flex justify-between gap-2">
                          <span>{b.product_name} <small className="text-gray-400">{b.batch_no}</small></span>
                          <span className={`font-semibold whitespace-nowrap ${cls}`}>
                            {b.expiry_date}
                            {b.days_left !== undefined && (
                              <small className="ml-1">
                                ({b.days_left < 0 ? `${Math.abs(b.days_left)}d overdue` : `${b.days_left}d`})
                              </small>
                            )}
                          </span>
                        </li>
                      );
                    })}
                  </ul>
                </div>
              )}
            </div>

            <div className="px-5 py-3 border-t border-[#e6e8ee] dark:border-gray-700 flex justify-end gap-2">
              <button
                type="button"
                onClick={() => setAlertModalDismissed(true)}
                className="px-3.5 py-1.5 rounded-lg border border-gray-300 dark:border-gray-600 text-xs font-semibold cursor-pointer"
              >
                Close
              </button>
              <Link
                to="/stock/expiry"
                className="px-3.5 py-1.5 rounded-lg bg-[#0d6efd] hover:bg-[#0b5ed7] text-white text-xs font-semibold"
              >
                Open Expiry Management
              </Link>
            </div>
          </div>
        </div>
      )}
    </div>
  );
}
