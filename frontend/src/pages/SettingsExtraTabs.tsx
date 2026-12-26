import React, { useEffect, useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Edit2, Plus, Save, X } from 'lucide-react';
import { api, ApiError } from '@/lib/api';
import { statusBadgeClass } from '@/components/DataTableControls';

const SYMBOLOGIES: Array<[string, string]> = [
  ['C128', 'Code 128 (recommended)'],
  ['C39', 'Code 39'],
  ['EAN13', 'EAN-13'],
  ['EAN8', 'EAN-8'],
  ['UPCA', 'UPC-A'],
];

const inputCls =
  'w-full px-3 py-2 text-sm rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 disabled:opacity-60';
const btnPrimary =
  'inline-flex items-center gap-1.5 px-4 py-2 rounded-md bg-[#0d6efd] hover:bg-[#0b5ed7] disabled:opacity-60 text-white text-sm font-medium cursor-pointer';

function StatusBanner({ message, error }: { message: string; error: string }) {
  return (
    <>
      {message && (
        <div className="p-3 rounded-lg bg-emerald-50 dark:bg-emerald-900/20 border border-emerald-200 dark:border-emerald-800 text-emerald-700 dark:text-emerald-300 text-sm">
          {message}
        </div>
      )}
      {error && (
        <div className="p-3 rounded-lg bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-800 text-red-700 dark:text-red-300 text-sm">
          {error}
        </div>
      )}
    </>
  );
}

// -----------------------------------------------------------------------------
// 6. BARCODE SETTINGS
// -----------------------------------------------------------------------------
export function BarcodeSettingsTab() {
  const qc = useQueryClient();
  const [msg, setMsg] = useState('');
  const [err, setErr] = useState('');
  const [form, setForm] = useState({
    barcode_prefix: '890',
    barcode_symbology: 'C128',
    barcode_label_size: '50x25',
    barcode_label_copies: '1',
    barcode_show_name: true,
    barcode_show_price: true,
  });

  const { data, isLoading } = useQuery({
    queryKey: ['settings'],
    queryFn: () =>
      api.get<{
        ok: boolean;
        data: {
          can_edit: boolean;
          barcode?: {
            barcode_prefix: string;
            barcode_symbology: string;
            barcode_label_size: string;
            barcode_label_copies: string;
            barcode_show_name: boolean;
            barcode_show_price: boolean;
          };
        };
      }>('/api/v1/settings'),
  });

  useEffect(() => {
    const b = data?.data.barcode;
    if (b) {
      setForm({
        barcode_prefix: b.barcode_prefix || '890',
        barcode_symbology: b.barcode_symbology || 'C128',
        barcode_label_size: b.barcode_label_size || '50x25',
        barcode_label_copies: String(b.barcode_label_copies || '1'),
        barcode_show_name: Boolean(b.barcode_show_name),
        barcode_show_price: Boolean(b.barcode_show_price),
      });
    }
  }, [data]);

  const saveMut = useMutation({
    mutationFn: () => api.post<{ ok: boolean; message: string }>('/api/v1/settings/barcode', form),
    onSuccess: (res) => {
      qc.invalidateQueries({ queryKey: ['settings'] });
      setErr('');
      setMsg(res.message);
    },
    onError: (e) => {
      setMsg('');
      setErr(e instanceof ApiError ? e.message : 'Failed to save barcode settings.');
    },
  });

  const canEdit = data?.data.can_edit ?? false;
  if (isLoading) return <div className="p-8 text-center text-gray-400 text-sm">Loading barcode settings...</div>;

  return (
    <form
      onSubmit={(e) => {
        e.preventDefault();
        saveMut.mutate();
      }}
      className="space-y-4"
    >
      <StatusBanner message={msg} error={err} />
      <div className="grid grid-cols-1 lg:grid-cols-2 gap-4 items-start">
        <div className="bg-white dark:bg-gray-800 rounded-xl border border-[#e6e8ee] dark:border-gray-700 shadow-xs overflow-hidden">
          <div className="px-4 py-3 border-b border-[#e6e8ee] dark:border-gray-700 font-bold text-sm">Barcode generation</div>
          <div className="p-4 space-y-4">
            <div>
              <label className="block text-xs font-semibold mb-1">Country prefix for auto barcodes *</label>
              <input
                required
                maxLength={3}
                pattern="[0-9]{3}"
                disabled={!canEdit}
                value={form.barcode_prefix}
                onChange={(e) => setForm({ ...form, barcode_prefix: e.target.value })}
                className={inputCls}
              />
              <p className="text-xs text-gray-500 mt-1">
                Exactly three digits. Auto barcodes use this prefix, a 9-digit sequence and an EAN-13 check digit.
              </p>
            </div>
            <div>
              <label className="block text-xs font-semibold mb-1">Default symbology</label>
              <select
                disabled={!canEdit}
                value={form.barcode_symbology}
                onChange={(e) => setForm({ ...form, barcode_symbology: e.target.value })}
                className={inputCls}
              >
                {SYMBOLOGIES.map(([k, label]) => (
                  <option key={k} value={k}>{label}</option>
                ))}
              </select>
            </div>
          </div>
        </div>

        <div className="bg-white dark:bg-gray-800 rounded-xl border border-[#e6e8ee] dark:border-gray-700 shadow-xs overflow-hidden">
          <div className="px-4 py-3 border-b border-[#e6e8ee] dark:border-gray-700 font-bold text-sm">Label printing</div>
          <div className="p-4 space-y-4">
            <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
              <div>
                <label className="block text-xs font-semibold mb-1">Label size (mm) *</label>
                <input
                  required
                  maxLength={10}
                  pattern="[0-9]{2,3}x[0-9]{2,3}"
                  disabled={!canEdit}
                  value={form.barcode_label_size}
                  onChange={(e) => setForm({ ...form, barcode_label_size: e.target.value })}
                  className={inputCls}
                />
              </div>
              <div>
                <label className="block text-xs font-semibold mb-1">Copies per barcode *</label>
                <input
                  type="number"
                  required
                  min={1}
                  max={10}
                  disabled={!canEdit}
                  value={form.barcode_label_copies}
                  onChange={(e) => setForm({ ...form, barcode_label_copies: e.target.value })}
                  className={inputCls}
                />
              </div>
            </div>
            <div className="space-y-2 text-xs">
              <label className="flex items-center gap-2 cursor-pointer">
                <input
                  type="checkbox"
                  disabled={!canEdit}
                  checked={form.barcode_show_name}
                  onChange={(e) => setForm({ ...form, barcode_show_name: e.target.checked })}
                />
                Print item name with gram / pack size
              </label>
              <label className="flex items-center gap-2 cursor-pointer">
                <input
                  type="checkbox"
                  disabled={!canEdit}
                  checked={form.barcode_show_price}
                  onChange={(e) => setForm({ ...form, barcode_show_price: e.target.checked })}
                />
                Print sale price, discount and offer price
              </label>
            </div>
          </div>
        </div>
      </div>
      {canEdit && (
        <button type="submit" disabled={saveMut.isPending} className={btnPrimary}>
          <Save className="w-4 h-4" /> {saveMut.isPending ? 'Saving...' : 'Save Barcode Settings'}
        </button>
      )}
    </form>
  );
}

// -----------------------------------------------------------------------------
// 7. BEST BEFORE ALERTS
// -----------------------------------------------------------------------------
export function BestBeforeSettingsTab() {
  const qc = useQueryClient();
  const [msg, setMsg] = useState('');
  const [err, setErr] = useState('');
  const [form, setForm] = useState({
    best_before_alert_enabled: true,
    best_before_alert_days: '30',
    best_before_critical_days: '7',
    best_before_alert_pos: true,
    best_before_include_expired: true,
    best_before_alert_message: '',
  });

  const { data, isLoading } = useQuery({
    queryKey: ['settings', 'best-before'],
    queryFn: () =>
      api.get<{
        ok: boolean;
        data: {
          values: typeof form;
          summary: { expired?: number; critical?: number; upcoming?: number; total?: number };
          can_edit: boolean;
        };
      }>('/api/v1/settings/best-before'),
  });

  useEffect(() => {
    if (data?.data.values) setForm(data.data.values);
  }, [data]);

  const saveMut = useMutation({
    mutationFn: () => api.post<{ ok: boolean; message: string }>('/api/v1/settings/best-before', form),
    onSuccess: (res) => {
      qc.invalidateQueries({ queryKey: ['settings', 'best-before'] });
      setErr('');
      setMsg(res.message);
    },
    onError: (e) => {
      setMsg('');
      setErr(e instanceof ApiError ? e.message : 'Failed to save Best Before settings.');
    },
  });

  if (isLoading) return <div className="p-8 text-center text-gray-400 text-sm">Loading Best Before alerts...</div>;
  const canEdit = data?.data.can_edit ?? false;
  const summary = data?.data.summary ?? {};

  return (
    <div className="space-y-4">
      <StatusBanner message={msg} error={err} />
      <div className="grid grid-cols-1 sm:grid-cols-3 gap-3">
        <div className="bg-white dark:bg-gray-800 rounded-xl border border-[#e6e8ee] dark:border-gray-700 p-4">
          <div className="text-xs text-gray-500">Expired Batches</div>
          <div className="text-xl font-bold text-red-600 mt-1">{summary.expired ?? 0}</div>
        </div>
        <div className="bg-white dark:bg-gray-800 rounded-xl border border-[#e6e8ee] dark:border-gray-700 p-4">
          <div className="text-xs text-gray-500">Critical Window</div>
          <div className="text-xl font-bold text-amber-600 mt-1">{summary.critical ?? 0}</div>
        </div>
        <div className="bg-white dark:bg-gray-800 rounded-xl border border-[#e6e8ee] dark:border-gray-700 p-4">
          <div className="text-xs text-gray-500">Upcoming Alerts</div>
          <div className="text-xl font-bold text-[#0d6efd] mt-1">{summary.upcoming ?? 0}</div>
        </div>
      </div>

      <form
        onSubmit={(e) => {
          e.preventDefault();
          saveMut.mutate();
        }}
        className="bg-white dark:bg-gray-800 rounded-xl border border-[#e6e8ee] dark:border-gray-700 p-5 space-y-4 shadow-xs max-w-3xl"
      >
        <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
          <div>
            <label className="block text-xs font-semibold mb-1">Alert Window (days, 1–365)</label>
            <input
              type="number"
              min={1}
              max={365}
              disabled={!canEdit}
              value={form.best_before_alert_days}
              onChange={(e) => setForm({ ...form, best_before_alert_days: e.target.value })}
              className={inputCls}
            />
          </div>
          <div>
            <label className="block text-xs font-semibold mb-1">Critical Days (0–365)</label>
            <input
              type="number"
              min={0}
              max={365}
              disabled={!canEdit}
              value={form.best_before_critical_days}
              onChange={(e) => setForm({ ...form, best_before_critical_days: e.target.value })}
              className={inputCls}
            />
          </div>
          <div className="sm:col-span-2">
            <label className="block text-xs font-semibold mb-1">Custom Alert Message</label>
            <input
              maxLength={255}
              disabled={!canEdit}
              value={form.best_before_alert_message}
              onChange={(e) => setForm({ ...form, best_before_alert_message: e.target.value })}
              className={inputCls}
            />
          </div>
        </div>
        <div className="flex flex-wrap gap-5 text-xs">
          <label className="inline-flex items-center gap-2 cursor-pointer">
            <input
              type="checkbox"
              disabled={!canEdit}
              checked={form.best_before_alert_enabled}
              onChange={(e) => setForm({ ...form, best_before_alert_enabled: e.target.checked })}
            />
            Enable Best Before Alerts
          </label>
          <label className="inline-flex items-center gap-2 cursor-pointer">
            <input
              type="checkbox"
              disabled={!canEdit}
              checked={form.best_before_alert_pos}
              onChange={(e) => setForm({ ...form, best_before_alert_pos: e.target.checked })}
            />
            Warn on POS billing
          </label>
          <label className="inline-flex items-center gap-2 cursor-pointer">
            <input
              type="checkbox"
              disabled={!canEdit}
              checked={form.best_before_include_expired}
              onChange={(e) => setForm({ ...form, best_before_include_expired: e.target.checked })}
            />
            Include expired batches
          </label>
        </div>
        {canEdit && (
          <button type="submit" disabled={saveMut.isPending} className={btnPrimary}>
            <Save className="w-4 h-4" /> {saveMut.isPending ? 'Saving...' : 'Save Alert Settings'}
          </button>
        )}
      </form>
    </div>
  );
}

// -----------------------------------------------------------------------------
// 8. REWARD POINTS
// -----------------------------------------------------------------------------
export function RewardSettingsTab() {
  const qc = useQueryClient();
  const [msg, setMsg] = useState('');
  const [err, setErr] = useState('');
  const [form, setForm] = useState({
    reward_points_enabled: true,
    reward_points_rate: '100',
    reward_point_value: '1',
    reward_points_expiry_days: '365',
    reward_claim_prefix: 'RCL',
  });

  const { data, isLoading } = useQuery({
    queryKey: ['settings', 'rewards'],
    queryFn: () => api.get<{ ok: boolean; data: { values: typeof form; can_edit: boolean } }>('/api/v1/settings/rewards'),
  });

  useEffect(() => {
    if (data?.data.values) setForm(data.data.values);
  }, [data]);

  const saveMut = useMutation({
    mutationFn: () => api.post<{ ok: boolean; message: string }>('/api/v1/settings/rewards', form),
    onSuccess: (res) => {
      qc.invalidateQueries({ queryKey: ['settings', 'rewards'] });
      setErr('');
      setMsg(res.message);
    },
    onError: (e) => {
      setMsg('');
      setErr(e instanceof ApiError ? e.message : 'Failed to save reward settings.');
    },
  });

  if (isLoading) return <div className="p-8 text-center text-gray-400 text-sm">Loading reward settings...</div>;
  const canEdit = data?.data.can_edit ?? false;

  return (
    <form
      onSubmit={(e) => {
        e.preventDefault();
        saveMut.mutate();
      }}
      className="bg-white dark:bg-gray-800 rounded-xl border border-[#e6e8ee] dark:border-gray-700 p-5 space-y-4 shadow-xs max-w-3xl"
    >
      <StatusBanner message={msg} error={err} />
      <label className="inline-flex items-center gap-2 text-sm font-medium cursor-pointer">
        <input
          type="checkbox"
          disabled={!canEdit}
          checked={form.reward_points_enabled}
          onChange={(e) => setForm({ ...form, reward_points_enabled: e.target.checked })}
        />
        Enable Customer Reward Points
      </label>
      <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
        <div>
          <label className="block text-xs font-semibold mb-1">Rupees per 1 Point *</label>
          <input
            type="number"
            step="0.01"
            min="0.01"
            disabled={!canEdit}
            value={form.reward_points_rate}
            onChange={(e) => setForm({ ...form, reward_points_rate: e.target.value })}
            className={inputCls}
          />
        </div>
        <div>
          <label className="block text-xs font-semibold mb-1">Redemption Value per Point (Rs) *</label>
          <input
            type="number"
            step="0.01"
            min="0"
            disabled={!canEdit}
            value={form.reward_point_value}
            onChange={(e) => setForm({ ...form, reward_point_value: e.target.value })}
            className={inputCls}
          />
        </div>
        <div>
          <label className="block text-xs font-semibold mb-1">Expiry Period (days, 1–3650) *</label>
          <input
            type="number"
            min="1"
            max="3650"
            disabled={!canEdit}
            value={form.reward_points_expiry_days}
            onChange={(e) => setForm({ ...form, reward_points_expiry_days: e.target.value })}
            className={inputCls}
          />
        </div>
        <div>
          <label className="block text-xs font-semibold mb-1">Claim Prefix (2–10 alphanumeric) *</label>
          <input
            maxLength={10}
            disabled={!canEdit}
            value={form.reward_claim_prefix}
            onChange={(e) => setForm({ ...form, reward_claim_prefix: e.target.value.toUpperCase() })}
            className={`${inputCls} font-mono uppercase`}
          />
        </div>
      </div>
      {canEdit && (
        <button type="submit" disabled={saveMut.isPending} className={btnPrimary}>
          <Save className="w-4 h-4" /> {saveMut.isPending ? 'Saving...' : 'Save Reward Settings'}
        </button>
      )}
    </form>
  );
}

// -----------------------------------------------------------------------------
// 9. PRINTER SETTINGS
// -----------------------------------------------------------------------------
export function PrinterSettingsTab() {
  const qc = useQueryClient();
  const [msg, setMsg] = useState('');
  const [err, setErr] = useState('');
  const [form, setForm] = useState({
    thermal_paper_size: '80mm',
    invoice_print_format: 'thermal',
    invoice_print_copies: '1',
    invoice_show_logo: true,
    invoice_right_margin_mm: '5',
  });

  const { data, isLoading } = useQuery({
    queryKey: ['settings', 'printer'],
    queryFn: () => api.get<{ ok: boolean; data: { values: typeof form; can_edit: boolean } }>('/api/v1/settings/printer'),
  });

  useEffect(() => {
    if (data?.data.values) setForm(data.data.values);
  }, [data]);

  const saveMut = useMutation({
    mutationFn: () => api.post<{ ok: boolean; message: string }>('/api/v1/settings/printer', form),
    onSuccess: (res) => {
      qc.invalidateQueries({ queryKey: ['settings', 'printer'] });
      setErr('');
      setMsg(res.message);
    },
    onError: (e) => {
      setMsg('');
      setErr(e instanceof ApiError ? e.message : 'Failed to save printer settings.');
    },
  });

  if (isLoading) return <div className="p-8 text-center text-gray-400 text-sm">Loading printer settings...</div>;
  const canEdit = data?.data.can_edit ?? false;

  return (
    <form
      onSubmit={(e) => {
        e.preventDefault();
        saveMut.mutate();
      }}
      className="bg-white dark:bg-gray-800 rounded-xl border border-[#e6e8ee] dark:border-gray-700 p-5 space-y-4 shadow-xs max-w-3xl"
    >
      <StatusBanner message={msg} error={err} />
      <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
        <div>
          <label className="block text-xs font-semibold mb-1">Thermal Paper Size</label>
          <select
            disabled={!canEdit}
            value={form.thermal_paper_size}
            onChange={(e) => setForm({ ...form, thermal_paper_size: e.target.value })}
            className={inputCls}
          >
            <option value="58mm">58mm Thermal</option>
            <option value="80mm">80mm Thermal</option>
            <option value="a4">A4 Sheet</option>
          </select>
        </div>
        <div>
          <label className="block text-xs font-semibold mb-1">Default Invoice Format</label>
          <select
            disabled={!canEdit}
            value={form.invoice_print_format}
            onChange={(e) => setForm({ ...form, invoice_print_format: e.target.value })}
            className={inputCls}
          >
            <option value="thermal">Thermal Receipt</option>
            <option value="a4">A4 Tax Invoice</option>
          </select>
        </div>
        <div>
          <label className="block text-xs font-semibold mb-1">Invoice Copies (1–3)</label>
          <input
            type="number"
            min={1}
            max={3}
            disabled={!canEdit}
            value={form.invoice_print_copies}
            onChange={(e) => setForm({ ...form, invoice_print_copies: e.target.value })}
            className={inputCls}
          />
        </div>
        <div>
          <label className="block text-xs font-semibold mb-1">Right Margin (mm, 0–20)</label>
          <input
            type="number"
            step="0.5"
            min={0}
            max={20}
            disabled={!canEdit}
            value={form.invoice_right_margin_mm}
            onChange={(e) => setForm({ ...form, invoice_right_margin_mm: e.target.value })}
            className={inputCls}
          />
        </div>
      </div>
      <label className="inline-flex items-center gap-2 text-xs cursor-pointer">
        <input
          type="checkbox"
          disabled={!canEdit}
          checked={form.invoice_show_logo}
          onChange={(e) => setForm({ ...form, invoice_show_logo: e.target.checked })}
        />
        Show shop logo on printed invoices
      </label>
      {canEdit && (
        <div>
          <button type="submit" disabled={saveMut.isPending} className={btnPrimary}>
            <Save className="w-4 h-4" /> {saveMut.isPending ? 'Saving...' : 'Save Printer Settings'}
          </button>
        </div>
      )}
    </form>
  );
}

// -----------------------------------------------------------------------------
// 10. PAYMENT METHODS
// -----------------------------------------------------------------------------
interface PaymentMethodRow {
  id: number;
  code: string;
  name: string;
  requires_reference: number | string;
  is_active: number | string;
}

export function PaymentMethodsTab() {
  const qc = useQueryClient();
  const [modalOpen, setModalOpen] = useState(false);
  const [editing, setEditing] = useState<PaymentMethodRow | null>(null);
  const [err, setErr] = useState('');
  const [form, setForm] = useState({ code: '', name: '', requires_reference: false, is_active: true });

  const { data, isLoading } = useQuery({
    queryKey: ['settings', 'payment-methods'],
    queryFn: () =>
      api.get<{ ok: boolean; data: { rows: PaymentMethodRow[]; can_edit: boolean } }>('/api/v1/settings/payment-methods'),
  });

  const saveMut = useMutation({
    mutationFn: (payload: typeof form & { id?: number }) => {
      const { id, ...body } = payload;
      return id
        ? api.post<{ ok: boolean; message: string }>(`/api/v1/settings/payment-methods/${id}`, body)
        : api.post<{ ok: boolean; message: string }>('/api/v1/settings/payment-methods', body);
    },
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: ['settings', 'payment-methods'] });
      setModalOpen(false);
    },
    onError: (e) => setErr(e instanceof ApiError ? e.message : 'Failed to save payment method.'),
  });

  const rows = data?.data.rows ?? [];
  const canEdit = data?.data.can_edit ?? false;

  return (
    <div className="space-y-4">
      {canEdit && (
        <div className="flex justify-end">
          <button
            type="button"
            onClick={() => {
              setEditing(null);
              setErr('');
              setForm({ code: '', name: '', requires_reference: false, is_active: true });
              setModalOpen(true);
            }}
            className={btnPrimary}
          >
            <Plus className="w-4 h-4" /> New Payment Method
          </button>
        </div>
      )}

      <div className="bg-white dark:bg-gray-800 rounded-xl border border-[#e6e8ee] dark:border-gray-700 shadow-xs overflow-hidden">
        <table className="w-full text-sm">
          <thead className="bg-gray-50 dark:bg-gray-700/50 text-[11px] uppercase tracking-wide text-gray-500">
            <tr>
              <th className="text-center px-3 py-2.5 text-[11px] uppercase tracking-wide font-semibold text-gray-500 dark:text-gray-400 w-12">S.No</th>
              <th className="px-4 py-2.5 text-left font-semibold">Code</th>
              <th className="px-4 py-2.5 text-left font-semibold">Name</th>
              <th className="px-4 py-2.5 text-left font-semibold">Reference Required</th>
              <th className="px-4 py-2.5 text-left font-semibold">Status</th>
              <th className="px-4 py-2.5 text-right font-semibold">Actions</th>
            </tr>
          </thead>
          <tbody className="divide-y divide-[#e6e8ee] dark:divide-gray-700">
            {isLoading ? (
              <tr>
                <td colSpan={6} className="px-4 py-8 text-center text-gray-400">Loading payment methods...</td>
              </tr>
            ) : (
              rows.map((r, idx) => (
                <tr key={r.id}>
                  <td className="px-3 py-2.5 text-center text-xs font-semibold text-gray-500 dark:text-gray-400 tabular-nums whitespace-nowrap">{idx + 1}</td>
                  <td className="px-4 py-2.5 font-mono text-xs">{r.code}</td>
                  <td className="px-4 py-2.5 font-semibold">{r.name}</td>
                  <td className="px-4 py-2.5">{Number(r.requires_reference) === 1 ? 'Yes' : 'No'}</td>
                  <td className="px-4 py-2.5">
                    <span className={`inline-block px-2 py-0.5 rounded-full text-[11px] font-semibold ${statusBadgeClass(Number(r.is_active) === 1 ? 'active' : 'inactive')}`}>
                      {Number(r.is_active) === 1 ? 'Active' : 'Inactive'}
                    </span>
                  </td>
                  <td className="px-4 py-2.5 text-right">
                    {canEdit && (
                      <button
                        type="button"
                        onClick={() => {
                          setEditing(r);
                          setErr('');
                          setForm({
                            code: r.code,
                            name: r.name,
                            requires_reference: Number(r.requires_reference) === 1,
                            is_active: Number(r.is_active) === 1,
                          });
                          setModalOpen(true);
                        }}
                        className="p-1.5 rounded border border-gray-300 dark:border-gray-600 text-gray-600 hover:bg-gray-100 cursor-pointer"
                      >
                        <Edit2 className="w-3.5 h-3.5" />
                      </button>
                    )}
                  </td>
                </tr>
              ))
            )}
          </tbody>
        </table>
      </div>

      {modalOpen && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
          <div className="bg-white dark:bg-gray-800 rounded-xl border border-[#e6e8ee] dark:border-gray-700 w-full max-w-md shadow-xl overflow-hidden">
            <div className="flex items-center justify-between px-5 py-3.5 border-b border-[#e6e8ee] dark:border-gray-700">
              <h2 className="text-base font-bold">{editing ? 'Edit Payment Method' : 'New Payment Method'}</h2>
              <button type="button" onClick={() => setModalOpen(false)} className="text-gray-400 cursor-pointer">
                <X className="w-5 h-5" />
              </button>
            </div>
            <form
              onSubmit={(e) => {
                e.preventDefault();
                setErr('');
                saveMut.mutate(editing ? { ...form, id: editing.id } : form);
              }}
              className="p-5 space-y-4"
            >
              {err && <div className="p-3 rounded-lg bg-red-50 border border-red-200 text-red-700 text-xs">{err}</div>}
              <div>
                <label className="block text-xs font-semibold mb-1">Code (lowercase alphanumeric) *</label>
                <input
                  required
                  value={form.code}
                  onChange={(e) => setForm({ ...form, code: e.target.value.toLowerCase() })}
                  className={`${inputCls} font-mono`}
                />
              </div>
              <div>
                <label className="block text-xs font-semibold mb-1">Name *</label>
                <input
                  required
                  value={form.name}
                  onChange={(e) => setForm({ ...form, name: e.target.value })}
                  className={inputCls}
                />
              </div>
              <div className="flex gap-5 text-xs">
                <label className="inline-flex items-center gap-2 cursor-pointer">
                  <input
                    type="checkbox"
                    checked={form.requires_reference}
                    onChange={(e) => setForm({ ...form, requires_reference: e.target.checked })}
                  />
                  Requires reference number
                </label>
                <label className="inline-flex items-center gap-2 cursor-pointer">
                  <input
                    type="checkbox"
                    checked={form.is_active}
                    onChange={(e) => setForm({ ...form, is_active: e.target.checked })}
                  />
                  Active
                </label>
              </div>
              <div className="flex justify-end gap-2 pt-2 border-t border-[#e6e8ee] dark:border-gray-700">
                <button type="button" onClick={() => setModalOpen(false)} className="px-4 py-2 rounded-md border border-gray-300 text-sm cursor-pointer">
                  Cancel
                </button>
                <button type="submit" disabled={saveMut.isPending} className={btnPrimary}>
                  {saveMut.isPending ? 'Saving...' : 'Save'}
                </button>
              </div>
            </form>
          </div>
        </div>
      )}
    </div>
  );
}

// -----------------------------------------------------------------------------
// 11. WHATSAPP CLOUD API
// -----------------------------------------------------------------------------
export function WhatsAppSettingsTab() {
  const qc = useQueryClient();
  const [msg, setMsg] = useState('');
  const [err, setErr] = useState('');
  const [clearToken, setClearToken] = useState(false);
  const [form, setForm] = useState({
    whatsapp_enabled: '0',
    whatsapp_phone_number_id: '',
    whatsapp_business_account_id: '',
    whatsapp_api_version: 'v24.0',
    whatsapp_webhook_verify_token: '',
    whatsapp_app_secret: '',
    whatsapp_access_token: '',
    whatsapp_sale_template: '',
    whatsapp_purchase_template: '',
    whatsapp_offer_template: '',
    whatsapp_language_code: 'en',
    whatsapp_require_opt_in: '1',
    whatsapp_auto_send_sale: '0',
    whatsapp_auto_send_purchase: '0',
  });

  const { data, isLoading } = useQuery({
    queryKey: ['settings', 'whatsapp'],
    queryFn: () =>
      api.get<{ ok: boolean; data: { values: typeof form; configured: boolean } }>('/api/v1/whatsapp/settings'),
  });

  useEffect(() => {
    if (data?.data.values) setForm({ ...form, ...data.data.values });
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [data]);

  const saveMut = useMutation({
    mutationFn: () =>
      api.post<{ ok: boolean; message: string }>('/api/v1/whatsapp/settings', {
        ...form,
        clear_whatsapp_token: clearToken ? 1 : 0,
      }),
    onSuccess: (res) => {
      qc.invalidateQueries({ queryKey: ['settings', 'whatsapp'] });
      setClearToken(false);
      setErr('');
      setMsg(res.message);
    },
    onError: (e) => {
      setMsg('');
      setErr(e instanceof ApiError ? e.message : 'Failed to save WhatsApp settings.');
    },
  });

  if (isLoading) return <div className="p-8 text-center text-gray-400 text-sm">Loading WhatsApp settings...</div>;

  return (
    <form
      onSubmit={(e) => {
        e.preventDefault();
        saveMut.mutate();
      }}
      className="bg-white dark:bg-gray-800 rounded-xl border border-[#e6e8ee] dark:border-gray-700 p-5 space-y-4 shadow-xs max-w-4xl"
    >
      <div className="flex items-center justify-between">
        <h2 className="text-sm font-bold">Meta WhatsApp Cloud API Configuration</h2>
        <span
          className={`px-2.5 py-0.5 rounded-full text-xs font-semibold ${
            data?.data.configured ? 'bg-emerald-100 text-emerald-800' : 'bg-gray-200 text-gray-700'
          }`}
        >
          {data?.data.configured ? 'Configured' : 'Not configured'}
        </span>
      </div>
      <StatusBanner message={msg} error={err} />
      <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
        <div>
          <label className="block text-xs font-semibold mb-1">Phone Number ID</label>
          <input
            value={form.whatsapp_phone_number_id}
            onChange={(e) => setForm({ ...form, whatsapp_phone_number_id: e.target.value })}
            className={inputCls}
          />
        </div>
        <div>
          <label className="block text-xs font-semibold mb-1">Business Account ID</label>
          <input
            value={form.whatsapp_business_account_id}
            onChange={(e) => setForm({ ...form, whatsapp_business_account_id: e.target.value })}
            className={inputCls}
          />
        </div>
        <div>
          <label className="block text-xs font-semibold mb-1">Graph API Version</label>
          <input
            value={form.whatsapp_api_version}
            onChange={(e) => setForm({ ...form, whatsapp_api_version: e.target.value })}
            placeholder="v24.0"
            className={inputCls}
          />
        </div>
        <div>
          <label className="block text-xs font-semibold mb-1">Language Code</label>
          <input
            value={form.whatsapp_language_code}
            onChange={(e) => setForm({ ...form, whatsapp_language_code: e.target.value })}
            placeholder="en"
            className={inputCls}
          />
        </div>
        <div className="sm:col-span-2">
          <label className="block text-xs font-semibold mb-1">Access Token</label>
          <input
            value={form.whatsapp_access_token}
            onChange={(e) => setForm({ ...form, whatsapp_access_token: e.target.value })}
            className={`${inputCls} font-mono`}
          />
          <label className="inline-flex items-center gap-1.5 text-xs text-gray-500 mt-1 cursor-pointer">
            <input type="checkbox" checked={clearToken} onChange={(e) => setClearToken(e.target.checked)} />
            Clear stored access token
          </label>
        </div>
        <div>
          <label className="block text-xs font-semibold mb-1">Sale Bill Template</label>
          <input
            value={form.whatsapp_sale_template}
            onChange={(e) => setForm({ ...form, whatsapp_sale_template: e.target.value })}
            className={inputCls}
          />
        </div>
        <div>
          <label className="block text-xs font-semibold mb-1">Purchase Bill Template</label>
          <input
            value={form.whatsapp_purchase_template}
            onChange={(e) => setForm({ ...form, whatsapp_purchase_template: e.target.value })}
            className={inputCls}
          />
        </div>
        <div>
          <label className="block text-xs font-semibold mb-1">Offer / Test Template</label>
          <input
            value={form.whatsapp_offer_template}
            onChange={(e) => setForm({ ...form, whatsapp_offer_template: e.target.value })}
            className={inputCls}
          />
        </div>
        <div>
          <label className="block text-xs font-semibold mb-1">Webhook Verify Token</label>
          <input
            value={form.whatsapp_webhook_verify_token}
            onChange={(e) => setForm({ ...form, whatsapp_webhook_verify_token: e.target.value })}
            className={inputCls}
          />
        </div>
      </div>

      <div className="flex flex-wrap gap-5 text-xs pt-1">
        <label className="inline-flex items-center gap-2 cursor-pointer">
          <input
            type="checkbox"
            checked={form.whatsapp_enabled === '1'}
            onChange={(e) => setForm({ ...form, whatsapp_enabled: e.target.checked ? '1' : '0' })}
          />
          Enable WhatsApp Cloud API
        </label>
        <label className="inline-flex items-center gap-2 cursor-pointer">
          <input
            type="checkbox"
            checked={form.whatsapp_require_opt_in === '1'}
            onChange={(e) => setForm({ ...form, whatsapp_require_opt_in: e.target.checked ? '1' : '0' })}
          />
          Require Customer Opt-In
        </label>
        <label className="inline-flex items-center gap-2 cursor-pointer">
          <input
            type="checkbox"
            checked={form.whatsapp_auto_send_sale === '1'}
            onChange={(e) => setForm({ ...form, whatsapp_auto_send_sale: e.target.checked ? '1' : '0' })}
          />
          Auto-send Sale Invoices
        </label>
        <label className="inline-flex items-center gap-2 cursor-pointer">
          <input
            type="checkbox"
            checked={form.whatsapp_auto_send_purchase === '1'}
            onChange={(e) => setForm({ ...form, whatsapp_auto_send_purchase: e.target.checked ? '1' : '0' })}
          />
          Auto-send Purchase Orders
        </label>
      </div>

      <button type="submit" disabled={saveMut.isPending} className={btnPrimary}>
        <Save className="w-4 h-4" /> {saveMut.isPending ? 'Saving...' : 'Save WhatsApp Settings'}
      </button>
    </form>
  );
}
