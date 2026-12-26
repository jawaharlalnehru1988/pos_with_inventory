import React, { useEffect, useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { CheckCircle2, Edit2, Eye, EyeOff, Image as ImageIcon, Plus, Save, Send, Sparkles, Trash2, X } from 'lucide-react';
import { api, ApiError, getCsrfToken } from '@/lib/api';
import { SettingsTabKey, SettingsTabs } from '@/components/SettingsTabs';
import { statusBadgeClass } from '@/components/DataTableControls';
import {
  BarcodeSettingsTab,
  BestBeforeSettingsTab,
  PaymentMethodsTab,
  PrinterSettingsTab,
  RewardSettingsTab,
  WhatsAppSettingsTab,
} from '@/pages/SettingsExtraTabs';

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

const TAB_TITLES: Record<SettingsTabKey, string> = {
  shop: 'Shop Profile',
  'financial-year': 'Financial Year',
  email: 'Email Settings',
  invoice: 'Invoice Settings',
  gst: 'GST Settings',
  barcode: 'Barcode Settings',
  'best-before': 'Best Before Alerts',
  rewards: 'Reward Points',
  printer: 'Printer Settings',
  'payment-methods': 'Payment Methods',
  ai: 'AI Bill Reader (GPT-6.1 Terra)',
  whatsapp: 'WhatsApp Cloud API',
};

export function SettingsPage({ initialTab = 'shop' }: { initialTab?: SettingsTabKey }) {
  return (
    <div className="space-y-4">
      <h1 className="text-2xl font-bold text-gray-900 dark:text-white">{TAB_TITLES[initialTab]}</h1>
      <SettingsTabs active={initialTab} />

      {initialTab === 'shop' && <ShopProfileTab />}
      {initialTab === 'financial-year' && <FinancialYearTab />}
      {initialTab === 'email' && <EmailSettingsTab />}
      {initialTab === 'invoice' && <InvoiceSettingsTab />}
      {initialTab === 'gst' && <GstSettingsTab />}
      {initialTab === 'barcode' && <BarcodeSettingsTab />}
      {initialTab === 'best-before' && <BestBeforeSettingsTab />}
      {initialTab === 'rewards' && <RewardSettingsTab />}
      {initialTab === 'printer' && <PrinterSettingsTab />}
      {initialTab === 'payment-methods' && <PaymentMethodsTab />}
      {initialTab === 'ai' && <AiBillReaderTab />}
      {initialTab === 'whatsapp' && <WhatsAppSettingsTab />}
    </div>
  );
}

// -----------------------------------------------------------------------------
// 1. SHOP PROFILE
// -----------------------------------------------------------------------------
const ASSET_ORIGIN = import.meta.env.DEV ? 'http://localhost:8088' : '';

function resolveShopLogoUrl(path: string | null | undefined): string {
  const clean = (path ?? '').trim().replace(/^\/+/, '');
  if (!clean) return '';
  if (/^https?:\/\//i.test(clean)) return clean;
  if (clean.startsWith('assets/')) return `${ASSET_ORIGIN}/${clean}`;
  return `${ASSET_ORIGIN}/assets/${clean}`;
}

function ShopProfileTab() {
  const qc = useQueryClient();
  const [msg, setMsg] = useState('');
  const [err, setErr] = useState('');
  const [logoFile, setLogoFile] = useState<File | null>(null);
  const [logoPreview, setLogoPreview] = useState<string | null>(null);
  const [existingLogoPath, setExistingLogoPath] = useState<string | null>(null);
  const [logoImgBroken, setLogoImgBroken] = useState(false);
  const [form, setForm] = useState({
    shop_name: '',
    legal_name: '',
    gstin: '',
    phone: '',
    email: '',
    address: '',
    city: '',
    state: '',
    state_code: '',
    pincode: '',
    invoice_footer: '',
    return_policy: '',
  });

  const { data, isLoading } = useQuery({
    queryKey: ['settings', 'shop'],
    queryFn: () => api.get<{ ok: boolean; data: { row: Record<string, string | null>; can_edit: boolean } }>('/api/v1/settings/shop'),
  });

  useEffect(() => {
    const r = data?.data.row;
    if (!r) return;
    setForm({
      shop_name: r.shop_name ?? '',
      legal_name: r.legal_name ?? '',
      gstin: r.gstin ?? '',
      phone: r.phone ?? '',
      email: r.email ?? '',
      address: r.address ?? '',
      city: r.city ?? '',
      state: r.state ?? '',
      state_code: r.state_code ?? '',
      pincode: r.pincode ?? '',
      invoice_footer: r.invoice_footer ?? '',
      return_policy: r.return_policy ?? '',
    });
    setExistingLogoPath(r.logo_path ?? null);
    setLogoImgBroken(false);
  }, [data]);

  useEffect(() => {
    if (!logoFile) {
      setLogoPreview(null);
      return;
    }
    const objectUrl = URL.createObjectURL(logoFile);
    setLogoPreview(objectUrl);
    return () => URL.revokeObjectURL(objectUrl);
  }, [logoFile]);

  const uploadLogoRequest = async (file: File) => {
    const fd = new FormData();
    fd.append('logo', file);
    const csrf = getCsrfToken();
    const resp = await fetch('/api/v1/settings/shop/logo', {
      method: 'POST',
      credentials: 'include',
      headers: csrf ? { 'X-CSRF-Token': csrf } : undefined,
      body: fd,
    });
    const json = (await resp.json().catch(() => null)) as { ok?: boolean; message?: string; logo_path?: string | null } | null;
    if (!resp.ok || !json?.ok) {
      throw new ApiError(json?.message || 'Logo upload failed.', resp.status);
    }
    return json;
  };

  const uploadLogoMut = useMutation({
    mutationFn: (file: File) => uploadLogoRequest(file),
    onSuccess: (res) => {
      setLogoFile(null);
      setExistingLogoPath(res.logo_path ?? null);
      setLogoImgBroken(false);
      void qc.invalidateQueries({ queryKey: ['settings', 'shop'] });
      void qc.invalidateQueries({ queryKey: ['auth', 'me'] });
      setErr('');
      setMsg(res.message || 'Shop logo uploaded successfully.');
    },
    onError: (e) => {
      setMsg('');
      setErr(e instanceof ApiError ? e.message : 'Failed to upload shop logo.');
    },
  });

  const removeLogoMut = useMutation({
    mutationFn: () => api.post<{ ok: boolean; message: string }>('/api/v1/settings/shop/logo', { remove: 1 }),
    onSuccess: (res) => {
      setLogoFile(null);
      setExistingLogoPath(null);
      void qc.invalidateQueries({ queryKey: ['settings', 'shop'] });
      void qc.invalidateQueries({ queryKey: ['auth', 'me'] });
      setErr('');
      setMsg(res.message);
    },
    onError: (e) => {
      setMsg('');
      setErr(e instanceof ApiError ? e.message : 'Failed to remove shop logo.');
    },
  });

  const saveMut = useMutation({
    mutationFn: async () => {
      const res = await api.post<{ ok: boolean; message: string }>('/api/v1/settings/shop', form);
      if (logoFile) {
        const logoRes = await uploadLogoRequest(logoFile);
        setLogoFile(null);
        setExistingLogoPath(logoRes.logo_path ?? null);
        setLogoImgBroken(false);
      }
      return res;
    },
    onSuccess: (res) => {
      void qc.invalidateQueries({ queryKey: ['settings', 'shop'] });
      void qc.invalidateQueries({ queryKey: ['auth', 'me'] });
      setErr('');
      setMsg(res.message);
    },
    onError: (e) => {
      setMsg('');
      setErr(e instanceof ApiError ? e.message : 'Failed to save shop profile.');
    },
  });

  const handleLogoSelect = (e: React.ChangeEvent<HTMLInputElement>) => {
    const file = e.target.files?.[0] ?? null;
    e.target.value = '';
    if (!file) return;
    if (file.size > 2 * 1024 * 1024) {
      setMsg('');
      setErr('Logo must be 2 MB or smaller.');
      return;
    }
    setLogoFile(file);
    uploadLogoMut.mutate(file);
  };

  if (isLoading) return <div className="p-8 text-center text-gray-400 text-sm">Loading shop profile...</div>;
  const canEdit = data?.data.can_edit ?? false;
  const currentLogoSrc = logoPreview || (!logoImgBroken ? resolveShopLogoUrl(existingLogoPath) : '');

  return (
    <form
      onSubmit={(e) => {
        e.preventDefault();
        saveMut.mutate();
      }}
      className="space-y-4 max-w-5xl"
    >
      <StatusBanner message={msg} error={err} />

      <div className="grid grid-cols-1 lg:grid-cols-3 gap-4 items-start">
        <div className="lg:col-span-2 bg-white dark:bg-gray-800 rounded-xl border border-[#e6e8ee] dark:border-gray-700 p-5 space-y-4 shadow-xs">
          <h2 className="text-sm font-bold text-gray-900 dark:text-white border-b border-gray-100 dark:border-gray-700 pb-2">
            Business details
          </h2>
          <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
              <label className="block text-xs font-semibold mb-1">Shop Name *</label>
              <input required disabled={!canEdit} value={form.shop_name} onChange={(e) => setForm({ ...form, shop_name: e.target.value })} className={inputCls} />
            </div>
            <div>
              <label className="block text-xs font-semibold mb-1">Legal Name</label>
              <input disabled={!canEdit} value={form.legal_name} onChange={(e) => setForm({ ...form, legal_name: e.target.value })} className={inputCls} />
            </div>
            <div>
              <label className="block text-xs font-semibold mb-1">GSTIN</label>
              <input disabled={!canEdit} value={form.gstin} onChange={(e) => setForm({ ...form, gstin: e.target.value.toUpperCase() })} className={`${inputCls} font-mono uppercase`} />
            </div>
            <div>
              <label className="block text-xs font-semibold mb-1">Phone</label>
              <input disabled={!canEdit} value={form.phone} onChange={(e) => setForm({ ...form, phone: e.target.value })} className={inputCls} />
            </div>
            <div>
              <label className="block text-xs font-semibold mb-1">Email</label>
              <input type="email" disabled={!canEdit} value={form.email} onChange={(e) => setForm({ ...form, email: e.target.value })} className={inputCls} />
            </div>
            <div>
              <label className="block text-xs font-semibold mb-1">City</label>
              <input disabled={!canEdit} value={form.city} onChange={(e) => setForm({ ...form, city: e.target.value })} className={inputCls} />
            </div>
            <div>
              <label className="block text-xs font-semibold mb-1">State</label>
              <input disabled={!canEdit} value={form.state} onChange={(e) => setForm({ ...form, state: e.target.value })} className={inputCls} />
            </div>
            <div className="grid grid-cols-2 gap-3">
              <div>
                <label className="block text-xs font-semibold mb-1">State Code</label>
                <input disabled={!canEdit} value={form.state_code} onChange={(e) => setForm({ ...form, state_code: e.target.value.toUpperCase() })} className={inputCls} />
              </div>
              <div>
                <label className="block text-xs font-semibold mb-1">Pincode</label>
                <input disabled={!canEdit} value={form.pincode} onChange={(e) => setForm({ ...form, pincode: e.target.value })} className={inputCls} />
              </div>
            </div>
            <div className="sm:col-span-2">
              <label className="block text-xs font-semibold mb-1">Address</label>
              <textarea rows={2} disabled={!canEdit} value={form.address} onChange={(e) => setForm({ ...form, address: e.target.value })} className={inputCls} />
            </div>
          </div>
        </div>

        <div className="space-y-4">
          <div className="bg-white dark:bg-gray-800 rounded-xl border border-[#e6e8ee] dark:border-gray-700 p-5 space-y-3 shadow-xs">
            <div className="flex items-center justify-between border-b border-gray-100 dark:border-gray-700 pb-2">
              <h2 className="text-sm font-bold text-gray-900 dark:text-white">Logo</h2>
              {canEdit && existingLogoPath && !logoImgBroken && (
                <button
                  type="button"
                  disabled={removeLogoMut.isPending}
                  onClick={() => removeLogoMut.mutate()}
                  className="text-xs text-red-600 hover:text-red-700 dark:text-red-400 font-medium inline-flex items-center gap-1 cursor-pointer"
                >
                  <Trash2 className="w-3.5 h-3.5" /> Remove
                </button>
              )}
            </div>

            <div className="flex flex-col items-center justify-center p-3 rounded-lg border border-dashed border-gray-300 dark:border-gray-600 bg-gray-50/60 dark:bg-gray-900/40 min-h-[130px]">
              {currentLogoSrc ? (
                <img
                  src={currentLogoSrc}
                  alt="Shop logo"
                  onError={() => setLogoImgBroken(true)}
                  className="max-h-28 max-w-full object-contain rounded"
                />
              ) : (
                <div className="flex flex-col items-center text-gray-400 text-xs gap-1.5">
                  <ImageIcon className="w-8 h-8 opacity-70" />
                  <span>No logo uploaded</span>
                </div>
              )}
            </div>

            {canEdit && (
              <div className="space-y-1.5">
                <input
                  type="file"
                  accept="image/jpeg,image/png,image/gif,image/webp"
                  disabled={uploadLogoMut.isPending}
                  onChange={handleLogoSelect}
                  className="block w-full text-xs text-gray-600 dark:text-gray-300 file:mr-3 file:py-1.5 file:px-3 file:rounded-md file:border file:border-gray-300 dark:file:border-gray-600 file:text-xs file:font-semibold file:bg-gray-50 dark:file:bg-gray-700 file:text-gray-700 dark:file:text-gray-200 hover:file:bg-gray-100 file:cursor-pointer cursor-pointer"
                />
                <p className="text-[11px] text-gray-500 dark:text-gray-400">
                  {uploadLogoMut.isPending
                    ? 'Uploading logo...'
                    : 'JPG, PNG, GIF or WebP up to 2 MB. Displayed in the top navigation bar and on printed sales bills.'}
                </p>
              </div>
            )}
          </div>

          {canEdit && (
            <div className="bg-white dark:bg-gray-800 rounded-xl border border-[#e6e8ee] dark:border-gray-700 p-4 shadow-xs">
              <h2 className="text-sm font-bold text-gray-900 dark:text-white mb-3">Save profile</h2>
              <button type="submit" disabled={saveMut.isPending || uploadLogoMut.isPending} className={`${btnPrimary} w-full justify-center`}>
                <Save className="w-4 h-4" /> {saveMut.isPending ? 'Saving...' : 'Save Shop Profile'}
              </button>
            </div>
          )}
        </div>
      </div>

      <div className="bg-white dark:bg-gray-800 rounded-xl border border-[#e6e8ee] dark:border-gray-700 p-5 space-y-4 shadow-xs">
        <h2 className="text-sm font-bold text-gray-900 dark:text-white border-b border-gray-100 dark:border-gray-700 pb-2">
          Invoice footer and policy
        </h2>
        <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
          <div>
            <label className="block text-xs font-semibold mb-1">Invoice Footer</label>
            <textarea rows={3} disabled={!canEdit} value={form.invoice_footer} onChange={(e) => setForm({ ...form, invoice_footer: e.target.value })} className={inputCls} />
          </div>
          <div>
            <label className="block text-xs font-semibold mb-1">Return Policy</label>
            <textarea rows={3} disabled={!canEdit} value={form.return_policy} onChange={(e) => setForm({ ...form, return_policy: e.target.value })} className={inputCls} />
          </div>
        </div>
      </div>
    </form>
  );
}

// -----------------------------------------------------------------------------
// 2. FINANCIAL YEAR
// -----------------------------------------------------------------------------
function FinancialYearTab() {
  const qc = useQueryClient();
  const [confirm, setConfirm] = useState(false);
  const [msg, setMsg] = useState('');
  const [err, setErr] = useState('');

  const { data, isLoading } = useQuery({
    queryKey: ['settings', 'financial-year'],
    queryFn: () =>
      api.get<{
        ok: boolean;
        data: {
          current: { label?: string; start_date?: string; end_date?: string; status?: string };
          next: { label?: string; start_date?: string; end_date?: string };
          preview_rows: Array<{ label?: string; name?: string; current?: string; next?: string; details?: string }>;
          years: Array<{ id: number; label: string; start_date: string; end_date: string; status: string }>;
        };
      }>('/api/v1/settings/financial-year'),
  });

  const rolloverMut = useMutation({
    mutationFn: () => api.post<{ ok: boolean; message: string }>('/api/v1/settings/financial-year/change', { confirm: confirm ? 1 : 0 }),
    onSuccess: (res) => {
      qc.invalidateQueries({ queryKey: ['settings', 'financial-year'] });
      setConfirm(false);
      setErr('');
      setMsg(res.message);
    },
    onError: (e) => {
      setMsg('');
      setErr(e instanceof ApiError ? e.message : 'Financial year change failed.');
    },
  });

  if (isLoading) return <div className="p-8 text-center text-gray-400 text-sm">Loading financial year...</div>;
  const d = data?.data;

  return (
    <div className="space-y-4">
      <StatusBanner message={msg} error={err} />
      <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
        <div className="bg-white dark:bg-gray-800 rounded-xl border border-[#e6e8ee] dark:border-gray-700 p-5">
          <div className="text-xs text-gray-500">Current Financial Year</div>
          <div className="text-2xl font-bold text-[#0d6efd] mt-1">{d?.current?.label || '—'}</div>
          <div className="text-xs text-gray-500 mt-1">
            {d?.current?.start_date} to {d?.current?.end_date} · Status: <strong className="capitalize">{d?.current?.status}</strong>
          </div>
        </div>
        <div className="bg-white dark:bg-gray-800 rounded-xl border border-[#e6e8ee] dark:border-gray-700 p-5 space-y-3">
          <div className="text-xs text-gray-500">Next Financial Year Rollover</div>
          <div className="text-lg font-bold text-gray-900 dark:text-white">{d?.next?.label || '—'}</div>
          <div className="text-xs text-gray-500">
            {d?.next?.start_date} to {d?.next?.end_date}
          </div>
          <label className="flex items-start gap-2 text-xs text-gray-700 dark:text-gray-300 cursor-pointer">
            <input type="checkbox" checked={confirm} onChange={(e) => setConfirm(e.target.checked)} className="mt-0.5" />
            I confirm starting the next financial year and carrying forward balances.
          </label>
          <button
            type="button"
            disabled={!confirm || rolloverMut.isPending}
            onClick={() => rolloverMut.mutate()}
            className={btnPrimary}
          >
            {rolloverMut.isPending ? 'Processing...' : 'Start Next Financial Year'}
          </button>
        </div>
      </div>

      <div className="bg-white dark:bg-gray-800 rounded-xl border border-[#e6e8ee] dark:border-gray-700 overflow-hidden shadow-xs">
        <div className="px-4 py-3 border-b border-[#e6e8ee] dark:border-gray-700 font-semibold text-sm">Financial Years History</div>
        <table className="w-full text-sm">
          <thead className="bg-gray-50 dark:bg-gray-700/50 text-[11px] uppercase tracking-wide text-gray-500">
            <tr>
              <th className="text-center px-3 py-2.5 text-[11px] uppercase tracking-wide font-semibold text-gray-500 dark:text-gray-400 w-12">S.No</th>
              <th className="px-4 py-2.5 text-left font-semibold">Financial Year</th>
              <th className="px-4 py-2.5 text-left font-semibold">Start Date</th>
              <th className="px-4 py-2.5 text-left font-semibold">End Date</th>
              <th className="px-4 py-2.5 text-left font-semibold">Status</th>
            </tr>
          </thead>
          <tbody className="divide-y divide-[#e6e8ee] dark:divide-gray-700">
            {(d?.years ?? []).map((y, idx) => (
              <tr key={y.id}>
                <td className="px-3 py-2.5 text-center text-xs font-semibold text-gray-500 dark:text-gray-400 tabular-nums whitespace-nowrap">{idx + 1}</td>
                <td className="px-4 py-2.5 font-semibold">{y.label}</td>
                <td className="px-4 py-2.5 text-xs">{y.start_date}</td>
                <td className="px-4 py-2.5 text-xs">{y.end_date}</td>
                <td className="px-4 py-2.5">
                  <span className={`inline-block px-2 py-0.5 rounded-full text-[11px] font-semibold capitalize ${statusBadgeClass(y.status)}`}>
                    {y.status}
                  </span>
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>
    </div>
  );
}

// -----------------------------------------------------------------------------
// 3. EMAIL SETTINGS
// -----------------------------------------------------------------------------
function EmailSettingsTab() {
  const qc = useQueryClient();
  const [msg, setMsg] = useState('');
  const [err, setErr] = useState('');
  const [testEmail, setTestEmail] = useState('');
  const [form, setForm] = useState({
    app_public_url: '',
    mail_transport: 'smtp',
    mail_from_address: '',
    mail_from_name: 'Dry Fruits POS',
    mail_smtp_host: '',
    mail_smtp_port: '587',
    mail_smtp_security: 'tls',
    mail_smtp_auth: '1',
    mail_smtp_username: '',
    mail_smtp_password: '',
    password_reset_ttl: '30',
  });

  const { data, isLoading } = useQuery({
    queryKey: ['settings', 'email'],
    queryFn: () =>
      api.get<{ ok: boolean; data: { values: Record<string, string | boolean>; can_edit: boolean } }>('/api/v1/settings/email'),
  });

  useEffect(() => {
    const v = data?.data.values;
    if (!v) return;
    setForm((prev) => ({
      ...prev,
      app_public_url: String(v.app_public_url ?? ''),
      mail_transport: String(v.mail_transport ?? 'smtp'),
      mail_from_address: String(v.mail_from_address ?? ''),
      mail_from_name: String(v.mail_from_name ?? 'Dry Fruits POS'),
      mail_smtp_host: String(v.mail_smtp_host ?? ''),
      mail_smtp_port: String(v.mail_smtp_port ?? '587'),
      mail_smtp_security: String(v.mail_smtp_security ?? 'tls'),
      mail_smtp_auth: String(v.mail_smtp_auth ?? '1'),
      mail_smtp_username: String(v.mail_smtp_username ?? ''),
      mail_smtp_password: '',
      password_reset_ttl: String(v.password_reset_ttl ?? '30'),
    }));
  }, [data]);

  const saveMut = useMutation({
    mutationFn: () => api.post<{ ok: boolean; message: string }>('/api/v1/settings/email', form),
    onSuccess: (res) => {
      qc.invalidateQueries({ queryKey: ['settings', 'email'] });
      setErr('');
      setMsg(res.message);
    },
    onError: (e) => {
      setMsg('');
      setErr(e instanceof ApiError ? e.message : 'Failed to save email settings.');
    },
  });

  const testMut = useMutation({
    mutationFn: () => api.post<{ ok: boolean; message: string }>('/api/v1/settings/email/test', { test_email: testEmail }),
    onSuccess: (res) => {
      setErr('');
      setMsg(res.message);
    },
    onError: (e) => {
      setMsg('');
      setErr(e instanceof ApiError ? e.message : 'Test email failed.');
    },
  });

  if (isLoading) return <div className="p-8 text-center text-gray-400 text-sm">Loading email settings...</div>;
  const canEdit = data?.data.can_edit ?? false;

  return (
    <div className="space-y-4 max-w-4xl">
      <StatusBanner message={msg} error={err} />
      <form
        onSubmit={(e) => {
          e.preventDefault();
          saveMut.mutate();
        }}
        className="bg-white dark:bg-gray-800 rounded-xl border border-[#e6e8ee] dark:border-gray-700 p-5 space-y-4 shadow-xs"
      >
        <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
          <div>
            <label className="block text-xs font-semibold mb-1">Transport</label>
            <select disabled={!canEdit} value={form.mail_transport} onChange={(e) => setForm({ ...form, mail_transport: e.target.value })} className={inputCls}>
              <option value="smtp">SMTP</option>
              <option value="log">Log only (testing)</option>
            </select>
          </div>
          <div>
            <label className="block text-xs font-semibold mb-1">Public Application URL</label>
            <input disabled={!canEdit} value={form.app_public_url} onChange={(e) => setForm({ ...form, app_public_url: e.target.value })} placeholder="https://pos.example.com" className={inputCls} />
          </div>
          <div>
            <label className="block text-xs font-semibold mb-1">From Address</label>
            <input type="email" disabled={!canEdit} value={form.mail_from_address} onChange={(e) => setForm({ ...form, mail_from_address: e.target.value })} className={inputCls} />
          </div>
          <div>
            <label className="block text-xs font-semibold mb-1">From Name</label>
            <input disabled={!canEdit} value={form.mail_from_name} onChange={(e) => setForm({ ...form, mail_from_name: e.target.value })} className={inputCls} />
          </div>
          <div>
            <label className="block text-xs font-semibold mb-1">SMTP Host</label>
            <input disabled={!canEdit} value={form.mail_smtp_host} onChange={(e) => setForm({ ...form, mail_smtp_host: e.target.value })} className={inputCls} />
          </div>
          <div className="grid grid-cols-2 gap-3">
            <div>
              <label className="block text-xs font-semibold mb-1">SMTP Port</label>
              <input type="number" disabled={!canEdit} value={form.mail_smtp_port} onChange={(e) => setForm({ ...form, mail_smtp_port: e.target.value })} className={inputCls} />
            </div>
            <div>
              <label className="block text-xs font-semibold mb-1">Security</label>
              <select disabled={!canEdit} value={form.mail_smtp_security} onChange={(e) => setForm({ ...form, mail_smtp_security: e.target.value })} className={inputCls}>
                <option value="tls">TLS</option>
                <option value="ssl">SSL</option>
                <option value="none">None</option>
              </select>
            </div>
          </div>
          <div>
            <label className="block text-xs font-semibold mb-1">SMTP Username</label>
            <input disabled={!canEdit} value={form.mail_smtp_username} onChange={(e) => setForm({ ...form, mail_smtp_username: e.target.value })} className={inputCls} />
          </div>
          <div>
            <label className="block text-xs font-semibold mb-1">SMTP Password (leave blank to keep)</label>
            <input type="password" disabled={!canEdit} value={form.mail_smtp_password} onChange={(e) => setForm({ ...form, mail_smtp_password: e.target.value })} className={inputCls} />
          </div>
          <div>
            <label className="block text-xs font-semibold mb-1">Password Reset Link Lifetime (minutes, 5–120)</label>
            <input type="number" min={5} max={120} disabled={!canEdit} value={form.password_reset_ttl} onChange={(e) => setForm({ ...form, password_reset_ttl: e.target.value })} className={inputCls} />
          </div>
          <div className="flex items-end pb-2">
            <label className="inline-flex items-center gap-2 text-xs cursor-pointer">
              <input type="checkbox" disabled={!canEdit} checked={form.mail_smtp_auth === '1'} onChange={(e) => setForm({ ...form, mail_smtp_auth: e.target.checked ? '1' : '0' })} />
              Use SMTP Authentication
            </label>
          </div>
        </div>
        {canEdit && (
          <button type="submit" disabled={saveMut.isPending} className={btnPrimary}>
            <Save className="w-4 h-4" /> {saveMut.isPending ? 'Saving...' : 'Save Email Settings'}
          </button>
        )}
      </form>

      {canEdit && (
        <form
          onSubmit={(e) => {
            e.preventDefault();
            testMut.mutate();
          }}
          className="bg-white dark:bg-gray-800 rounded-xl border border-[#e6e8ee] dark:border-gray-700 p-4 flex flex-wrap gap-3 items-end shadow-xs"
        >
          <div className="flex-1 min-w-[220px]">
            <label className="block text-xs font-semibold mb-1">Send Test Email To</label>
            <input type="email" required value={testEmail} onChange={(e) => setTestEmail(e.target.value)} placeholder="recipient@example.com" className={inputCls} />
          </div>
          <button type="submit" disabled={testMut.isPending} className={btnPrimary}>
            <Send className="w-4 h-4" /> {testMut.isPending ? 'Sending...' : 'Send Test Email'}
          </button>
        </form>
      )}
    </div>
  );
}

// -----------------------------------------------------------------------------
// 4. INVOICE SETTINGS
// -----------------------------------------------------------------------------
function InvoiceSettingsTab() {
  const qc = useQueryClient();
  const [msg, setMsg] = useState('');
  const [err, setErr] = useState('');
  const [form, setForm] = useState({
    invoice_prefix: 'INV',
    purchase_prefix: 'PUR',
    quotation_prefix: 'QTN',
    expense_prefix: 'EXP',
    income_prefix: 'INC',
    invoice_terms: '',
    invoice_note: '',
    show_gstin_on_invoice: true,
  });

  const { data, isLoading } = useQuery({
    queryKey: ['settings', 'invoice'],
    queryFn: () => api.get<{ ok: boolean; data: { values: Record<string, string>; can_edit: boolean } }>('/api/v1/settings/invoice'),
  });

  useEffect(() => {
    const v = data?.data.values;
    if (!v) return;
    setForm({
      invoice_prefix: v.invoice_prefix || 'INV',
      purchase_prefix: v.purchase_prefix || 'PUR',
      quotation_prefix: v.quotation_prefix || 'QTN',
      expense_prefix: v.expense_prefix || 'EXP',
      income_prefix: v.income_prefix || 'INC',
      invoice_terms: v.invoice_terms || '',
      invoice_note: v.invoice_note || '',
      show_gstin_on_invoice: v.show_gstin_on_invoice === '1',
    });
  }, [data]);

  const saveMut = useMutation({
    mutationFn: () => api.post<{ ok: boolean; message: string }>('/api/v1/settings/invoice', form),
    onSuccess: (res) => {
      qc.invalidateQueries({ queryKey: ['settings', 'invoice'] });
      setErr('');
      setMsg(res.message);
    },
    onError: (e) => {
      setMsg('');
      setErr(e instanceof ApiError ? e.message : 'Failed to save invoice settings.');
    },
  });

  if (isLoading) return <div className="p-8 text-center text-gray-400 text-sm">Loading invoice settings...</div>;
  const canEdit = data?.data.can_edit ?? false;

  return (
    <form
      onSubmit={(e) => {
        e.preventDefault();
        saveMut.mutate();
      }}
      className="bg-white dark:bg-gray-800 rounded-xl border border-[#e6e8ee] dark:border-gray-700 p-5 space-y-4 shadow-xs max-w-4xl"
    >
      <StatusBanner message={msg} error={err} />
      <div className="grid grid-cols-1 sm:grid-cols-3 gap-4">
        <div>
          <label className="block text-xs font-semibold mb-1">Invoice Prefix *</label>
          <input required disabled={!canEdit} value={form.invoice_prefix} onChange={(e) => setForm({ ...form, invoice_prefix: e.target.value.toUpperCase() })} className={`${inputCls} font-mono uppercase`} />
        </div>
        <div>
          <label className="block text-xs font-semibold mb-1">Purchase Prefix *</label>
          <input required disabled={!canEdit} value={form.purchase_prefix} onChange={(e) => setForm({ ...form, purchase_prefix: e.target.value.toUpperCase() })} className={`${inputCls} font-mono uppercase`} />
        </div>
        <div>
          <label className="block text-xs font-semibold mb-1">Quotation Prefix *</label>
          <input required disabled={!canEdit} value={form.quotation_prefix} onChange={(e) => setForm({ ...form, quotation_prefix: e.target.value.toUpperCase() })} className={`${inputCls} font-mono uppercase`} />
        </div>
        <div>
          <label className="block text-xs font-semibold mb-1">Expense Prefix *</label>
          <input required disabled={!canEdit} value={form.expense_prefix} onChange={(e) => setForm({ ...form, expense_prefix: e.target.value.toUpperCase() })} className={`${inputCls} font-mono uppercase`} />
        </div>
        <div>
          <label className="block text-xs font-semibold mb-1">Income Prefix *</label>
          <input required disabled={!canEdit} value={form.income_prefix} onChange={(e) => setForm({ ...form, income_prefix: e.target.value.toUpperCase() })} className={`${inputCls} font-mono uppercase`} />
        </div>
      </div>
      <div className="space-y-3">
        <div>
          <label className="block text-xs font-semibold mb-1">Invoice Terms</label>
          <textarea rows={2} disabled={!canEdit} value={form.invoice_terms} onChange={(e) => setForm({ ...form, invoice_terms: e.target.value })} className={inputCls} />
        </div>
        <div>
          <label className="block text-xs font-semibold mb-1">Invoice Note</label>
          <textarea rows={2} disabled={!canEdit} value={form.invoice_note} onChange={(e) => setForm({ ...form, invoice_note: e.target.value })} className={inputCls} />
        </div>
        <label className="inline-flex items-center gap-2 text-xs cursor-pointer">
          <input type="checkbox" disabled={!canEdit} checked={form.show_gstin_on_invoice} onChange={(e) => setForm({ ...form, show_gstin_on_invoice: e.target.checked })} />
          Show shop GSTIN on printed invoices
        </label>
      </div>
      {canEdit && (
        <button type="submit" disabled={saveMut.isPending} className={btnPrimary}>
          <Save className="w-4 h-4" /> {saveMut.isPending ? 'Saving...' : 'Save Invoice Settings'}
        </button>
      )}
    </form>
  );
}

// -----------------------------------------------------------------------------
// 5. GST SETTINGS & HSN TAX RATES
// -----------------------------------------------------------------------------
interface TaxRateRow {
  id: number;
  hsn_code: string;
  description?: string | null;
  gst_percent: number | string;
  cgst_percent: number | string;
  sgst_percent: number | string;
  igst_percent: number | string;
  effective_from: string;
  status: number | string;
}

function GstSettingsTab() {
  const qc = useQueryClient();
  const [msg, setMsg] = useState('');
  const [err, setErr] = useState('');
  const [clearKey, setClearKey] = useState(false);
  const [form, setForm] = useState({
    gst_enabled: true,
    gst_inclusive_pricing: false,
    retail_hike_percent: '25',
    shop_state_code: 'KA',
    gstin_lookup_enabled: false,
    gstin_lookup_url: '',
    gstin_lookup_auth_header: 'Authorization',
    gstin_lookup_auth_prefix: 'Bearer',
    gstin_lookup_api_key: '',
  });

  const [taxModal, setTaxModal] = useState(false);
  const [editingTax, setEditingTax] = useState<TaxRateRow | null>(null);
  const [taxErr, setTaxErr] = useState('');
  const [taxForm, setTaxForm] = useState({
    hsn_code: '',
    description: '',
    gst_percent: '5',
    cgst_percent: '2.5',
    sgst_percent: '2.5',
    igst_percent: '5',
    effective_from: new Date().toISOString().slice(0, 10),
    status: '1',
  });

  const { data, isLoading } = useQuery({
    queryKey: ['settings', 'gst'],
    queryFn: () =>
      api.get<{
        ok: boolean;
        data: { values: typeof form; tax_rows: TaxRateRow[]; can_edit: boolean };
      }>('/api/v1/settings/gst'),
  });

  useEffect(() => {
    if (data?.data.values) setForm(data.data.values);
  }, [data]);

  const saveGstMut = useMutation({
    mutationFn: () =>
      api.post<{ ok: boolean; message: string }>('/api/v1/settings/gst', {
        ...form,
        clear_gstin_lookup_api_key: clearKey ? 1 : 0,
      }),
    onSuccess: (res) => {
      qc.invalidateQueries({ queryKey: ['settings', 'gst'] });
      setClearKey(false);
      setErr('');
      setMsg(res.message);
    },
    onError: (e) => {
      setMsg('');
      setErr(e instanceof ApiError ? e.message : 'Failed to save GST settings.');
    },
  });

  const saveTaxMut = useMutation({
    mutationFn: (payload: typeof taxForm & { id?: number }) => {
      const { id, ...body } = payload;
      return id
        ? api.post<{ ok: boolean; message: string }>(`/api/v1/settings/tax-rates/${id}`, body)
        : api.post<{ ok: boolean; message: string }>('/api/v1/settings/tax-rates', body);
    },
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: ['settings', 'gst'] });
      setTaxModal(false);
    },
    onError: (e) => setTaxErr(e instanceof ApiError ? e.message : 'Failed to save tax rate.'),
  });

  const deleteTaxMut = useMutation({
    mutationFn: (id: number) => api.post<{ ok: boolean; message: string }>(`/api/v1/settings/tax-rates/${id}/delete`, {}),
    onSuccess: () => qc.invalidateQueries({ queryKey: ['settings', 'gst'] }),
  });

  if (isLoading) return <div className="p-8 text-center text-gray-400 text-sm">Loading GST settings...</div>;
  const canEdit = data?.data.can_edit ?? false;
  const taxRows = data?.data.tax_rows ?? [];

  return (
    <div className="space-y-4">
      <StatusBanner message={msg} error={err} />
      <form
        onSubmit={(e) => {
          e.preventDefault();
          saveGstMut.mutate();
        }}
        className="bg-white dark:bg-gray-800 rounded-xl border border-[#e6e8ee] dark:border-gray-700 p-5 space-y-4 shadow-xs"
      >
        <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
          <div>
            <label className="block text-xs font-semibold mb-1">Retail Hike % (0–1000)</label>
            <input type="number" step="0.01" min={0} max={1000} disabled={!canEdit} value={form.retail_hike_percent} onChange={(e) => setForm({ ...form, retail_hike_percent: e.target.value })} className={inputCls} />
          </div>
          <div>
            <label className="block text-xs font-semibold mb-1">Shop State Code (e.g. KA or 29)</label>
            <input maxLength={2} disabled={!canEdit} value={form.shop_state_code} onChange={(e) => setForm({ ...form, shop_state_code: e.target.value.toUpperCase() })} className={`${inputCls} uppercase`} />
          </div>
        </div>
        <div className="flex flex-wrap gap-5 text-xs">
          <label className="inline-flex items-center gap-2 cursor-pointer">
            <input type="checkbox" disabled={!canEdit} checked={form.gst_enabled} onChange={(e) => setForm({ ...form, gst_enabled: e.target.checked })} />
            GST Enabled
          </label>
          <label className="inline-flex items-center gap-2 cursor-pointer">
            <input type="checkbox" disabled={!canEdit} checked={form.gst_inclusive_pricing} onChange={(e) => setForm({ ...form, gst_inclusive_pricing: e.target.checked })} />
            GST-Inclusive Pricing
          </label>
          <label className="inline-flex items-center gap-2 cursor-pointer">
            <input type="checkbox" disabled={!canEdit} checked={form.gstin_lookup_enabled} onChange={(e) => setForm({ ...form, gstin_lookup_enabled: e.target.checked })} />
            Enable GSTIN Lookup API
          </label>
        </div>

        <div className="grid grid-cols-1 sm:grid-cols-2 gap-4 pt-2 border-t border-gray-100 dark:border-gray-700">
          <div className="sm:col-span-2">
            <label className="block text-xs font-semibold mb-1">GSTIN Lookup Provider URL (HTTPS with {'{gstin}'})</label>
            <input disabled={!canEdit} value={form.gstin_lookup_url} onChange={(e) => setForm({ ...form, gstin_lookup_url: e.target.value })} className={inputCls} />
          </div>
          <div>
            <label className="block text-xs font-semibold mb-1">Auth Header</label>
            <input disabled={!canEdit} value={form.gstin_lookup_auth_header} onChange={(e) => setForm({ ...form, gstin_lookup_auth_header: e.target.value })} className={inputCls} />
          </div>
          <div>
            <label className="block text-xs font-semibold mb-1">Auth Prefix</label>
            <input disabled={!canEdit} value={form.gstin_lookup_auth_prefix} onChange={(e) => setForm({ ...form, gstin_lookup_auth_prefix: e.target.value })} className={inputCls} />
          </div>
          <div className="sm:col-span-2">
            <label className="block text-xs font-semibold mb-1">API Key</label>
            <input disabled={!canEdit} value={form.gstin_lookup_api_key} onChange={(e) => setForm({ ...form, gstin_lookup_api_key: e.target.value })} className={`${inputCls} font-mono`} />
            <label className="inline-flex items-center gap-1.5 text-xs text-gray-500 mt-1 cursor-pointer">
              <input type="checkbox" disabled={!canEdit} checked={clearKey} onChange={(e) => setClearKey(e.target.checked)} />
              Clear stored API key
            </label>
          </div>
        </div>
        {canEdit && (
          <button type="submit" disabled={saveGstMut.isPending} className={btnPrimary}>
            <Save className="w-4 h-4" /> {saveGstMut.isPending ? 'Saving...' : 'Save GST Settings'}
          </button>
        )}
      </form>

      {/* HSN Tax Rates */}
      <div className="bg-white dark:bg-gray-800 rounded-xl border border-[#e6e8ee] dark:border-gray-700 shadow-xs overflow-hidden">
        <div className="px-4 py-3 border-b border-[#e6e8ee] dark:border-gray-700 flex items-center justify-between">
          <h2 className="text-sm font-bold">HSN Tax Rates</h2>
          {canEdit && (
            <button
              type="button"
              onClick={() => {
                setEditingTax(null);
                setTaxErr('');
                setTaxForm({
                  hsn_code: '',
                  description: '',
                  gst_percent: '5',
                  cgst_percent: '2.5',
                  sgst_percent: '2.5',
                  igst_percent: '5',
                  effective_from: new Date().toISOString().slice(0, 10),
                  status: '1',
                });
                setTaxModal(true);
              }}
              className={btnPrimary}
            >
              <Plus className="w-4 h-4" /> Add Tax Rate
            </button>
          )}
        </div>
        <div className="overflow-x-auto">
          <table className="w-full text-sm">
            <thead className="bg-gray-50 dark:bg-gray-700/50 text-[11px] uppercase tracking-wide text-gray-500">
              <tr>
                <th className="text-center px-3 py-2.5 text-[11px] uppercase tracking-wide font-semibold text-gray-500 dark:text-gray-400 w-12">S.No</th>
                <th className="px-4 py-2.5 text-left font-semibold">HSN Code</th>
                <th className="px-4 py-2.5 text-left font-semibold">Description</th>
                <th className="px-4 py-2.5 text-right font-semibold">GST %</th>
                <th className="px-4 py-2.5 text-right font-semibold">CGST %</th>
                <th className="px-4 py-2.5 text-right font-semibold">SGST %</th>
                <th className="px-4 py-2.5 text-right font-semibold">IGST %</th>
                <th className="px-4 py-2.5 text-left font-semibold">Effective</th>
                <th className="px-4 py-2.5 text-left font-semibold">Status</th>
                <th className="px-4 py-2.5 text-right font-semibold">Actions</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-[#e6e8ee] dark:divide-gray-700">
              {taxRows.length === 0 ? (
                <tr>
                  <td colSpan={10} className="px-4 py-8 text-center text-gray-400">No HSN tax rates configured.</td>
                </tr>
              ) : (
                taxRows.map((r, idx) => (
                  <tr key={r.id}>
                    <td className="px-3 py-2 text-center text-xs font-semibold text-gray-500 dark:text-gray-400 tabular-nums whitespace-nowrap">{idx + 1}</td>
                    <td className="px-4 py-2 font-mono text-xs font-semibold">{r.hsn_code}</td>
                    <td className="px-4 py-2">{r.description || '—'}</td>
                    <td className="px-4 py-2 text-right font-semibold">{r.gst_percent}%</td>
                    <td className="px-4 py-2 text-right">{r.cgst_percent}%</td>
                    <td className="px-4 py-2 text-right">{r.sgst_percent}%</td>
                    <td className="px-4 py-2 text-right">{r.igst_percent}%</td>
                    <td className="px-4 py-2 text-xs">{r.effective_from}</td>
                    <td className="px-4 py-2">
                      <span className={`inline-block px-2 py-0.5 rounded-full text-[11px] font-semibold ${statusBadgeClass(Number(r.status) === 1 ? 'active' : 'inactive')}`}>
                        {Number(r.status) === 1 ? 'Active' : 'Inactive'}
                      </span>
                    </td>
                    <td className="px-4 py-2 text-right whitespace-nowrap">
                      {canEdit && (
                        <div className="inline-flex gap-1.5">
                          <button
                            type="button"
                            onClick={() => {
                              setEditingTax(r);
                              setTaxErr('');
                              setTaxForm({
                                hsn_code: r.hsn_code,
                                description: r.description || '',
                                gst_percent: String(r.gst_percent),
                                cgst_percent: String(r.cgst_percent),
                                sgst_percent: String(r.sgst_percent),
                                igst_percent: String(r.igst_percent),
                                effective_from: r.effective_from,
                                status: Number(r.status) === 1 ? '1' : '0',
                              });
                              setTaxModal(true);
                            }}
                            className="p-1.5 rounded border border-gray-300 dark:border-gray-600 text-gray-600 hover:bg-gray-100 cursor-pointer"
                          >
                            <Edit2 className="w-3.5 h-3.5" />
                          </button>
                          <button
                            type="button"
                            onClick={() => {
                              if (window.confirm(`Delete tax rate for HSN ${r.hsn_code}?`)) {
                                deleteTaxMut.mutate(r.id);
                              }
                            }}
                            className="p-1.5 rounded border border-red-300 text-red-600 hover:bg-red-50 cursor-pointer"
                          >
                            <Trash2 className="w-3.5 h-3.5" />
                          </button>
                        </div>
                      )}
                    </td>
                  </tr>
                ))
              )}
            </tbody>
          </table>
        </div>
      </div>

      {taxModal && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
          <div className="bg-white dark:bg-gray-800 rounded-xl border border-[#e6e8ee] dark:border-gray-700 w-full max-w-lg shadow-xl overflow-hidden">
            <div className="flex items-center justify-between px-5 py-3.5 border-b border-[#e6e8ee] dark:border-gray-700">
              <h2 className="text-base font-bold">{editingTax ? 'Edit HSN Tax Rate' : 'Add HSN Tax Rate'}</h2>
              <button type="button" onClick={() => setTaxModal(false)} className="text-gray-400 cursor-pointer">
                <X className="w-5 h-5" />
              </button>
            </div>
            <form
              onSubmit={(e) => {
                e.preventDefault();
                setTaxErr('');
                saveTaxMut.mutate(editingTax ? { ...taxForm, id: editingTax.id } : taxForm);
              }}
              className="p-5 space-y-4"
            >
              {taxErr && <div className="p-3 rounded-lg bg-red-50 border border-red-200 text-red-700 text-xs">{taxErr}</div>}
              <div className="grid grid-cols-2 gap-3">
                <div>
                  <label className="block text-xs font-semibold mb-1">HSN Code *</label>
                  <input required value={taxForm.hsn_code} onChange={(e) => setTaxForm({ ...taxForm, hsn_code: e.target.value.toUpperCase() })} className={`${inputCls} font-mono uppercase`} />
                </div>
                <div>
                  <label className="block text-xs font-semibold mb-1">Effective From *</label>
                  <input type="date" required value={taxForm.effective_from} onChange={(e) => setTaxForm({ ...taxForm, effective_from: e.target.value })} className={inputCls} />
                </div>
                <div className="col-span-2">
                  <label className="block text-xs font-semibold mb-1">Description</label>
                  <input value={taxForm.description} onChange={(e) => setTaxForm({ ...taxForm, description: e.target.value })} className={inputCls} />
                </div>
                <div>
                  <label className="block text-xs font-semibold mb-1">GST % *</label>
                  <input
                    type="number"
                    step="0.01"
                    required
                    value={taxForm.gst_percent}
                    onChange={(e) => {
                      const g = Number(e.target.value || 0);
                      const half = (g / 2).toFixed(2);
                      setTaxForm({ ...taxForm, gst_percent: e.target.value, cgst_percent: half, sgst_percent: half, igst_percent: e.target.value });
                    }}
                    className={inputCls}
                  />
                </div>
                <div>
                  <label className="block text-xs font-semibold mb-1">IGST % *</label>
                  <input type="number" step="0.01" required value={taxForm.igst_percent} onChange={(e) => setTaxForm({ ...taxForm, igst_percent: e.target.value })} className={inputCls} />
                </div>
                <div>
                  <label className="block text-xs font-semibold mb-1">CGST % *</label>
                  <input type="number" step="0.01" required value={taxForm.cgst_percent} onChange={(e) => setTaxForm({ ...taxForm, cgst_percent: e.target.value })} className={inputCls} />
                </div>
                <div>
                  <label className="block text-xs font-semibold mb-1">SGST % *</label>
                  <input type="number" step="0.01" required value={taxForm.sgst_percent} onChange={(e) => setTaxForm({ ...taxForm, sgst_percent: e.target.value })} className={inputCls} />
                </div>
              </div>
              <div className="flex justify-end gap-2 pt-2 border-t border-[#e6e8ee] dark:border-gray-700">
                <button type="button" onClick={() => setTaxModal(false)} className="px-4 py-2 rounded-md border border-gray-300 text-sm cursor-pointer">
                  Cancel
                </button>
                <button type="submit" disabled={saveTaxMut.isPending} className={btnPrimary}>
                  {saveTaxMut.isPending ? 'Saving...' : 'Save Tax Rate'}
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
// 6. AI BILL READER (GPT-6.1 TERRA)
// -----------------------------------------------------------------------------
function AiBillReaderTab() {
  const qc = useQueryClient();
  const [msg, setMsg] = useState('');
  const [err, setErr] = useState('');
  const [enabled, setEnabled] = useState(true);
  const [model, setModel] = useState('gpt-6.1-terra');
  const [apiKey, setApiKey] = useState('');
  const [showKey, setShowKey] = useState(false);

  const { data, isLoading } = useQuery({
    queryKey: ['settings', 'ai'],
    queryFn: () =>
      api.get<{
        ok: boolean;
        data: {
          enabled: boolean;
          model: string;
          has_key: boolean;
          masked_key: string;
          models: Array<{ id: string; label: string }>;
          can_edit: boolean;
        };
      }>('/api/v1/settings/ai'),
  });

  useEffect(() => {
    const d = data?.data;
    if (!d) return;
    setEnabled(d.enabled);
    setModel(d.model || 'gpt-6.1-terra');
  }, [data]);

  const canEdit = data?.data.can_edit ?? true;
  const hasKey = data?.data.has_key ?? false;
  const maskedKey = data?.data.masked_key ?? '';
  const models = data?.data.models ?? [
    { id: 'gpt-6.1-terra', label: 'GPT-6.1 Terra (Recommended — Best for PDF & scanned bill tables)' },
    { id: 'gpt-6-luna', label: 'GPT-6 Luna (Economy — 10x cheaper for clean digital PDFs)' },
    { id: 'gpt-6.2-sol', label: 'GPT-6.2 Sol (General agentic tier)' },
    { id: 'gpt-6.3-astra', label: 'GPT-6.3 Astra (Flagship tier)' },
  ];

  const saveMut = useMutation({
    mutationFn: (clearKey: boolean) =>
      api.post<{ ok: boolean; message: string }>('/api/v1/settings/ai', {
        enabled: enabled ? 1 : 0,
        model,
        api_key: clearKey ? '' : apiKey,
        clear_key: clearKey ? 1 : 0,
      }),
    onSuccess: (res) => {
      setErr('');
      setMsg(res.message);
      setApiKey('');
      void qc.invalidateQueries({ queryKey: ['settings', 'ai'] });
    },
    onError: (e) => {
      setMsg('');
      setErr(e instanceof ApiError ? e.message : 'Could not save AI settings.');
    },
  });

  const testMut = useMutation({
    mutationFn: () =>
      api.post<{ ok: boolean; message: string }>('/api/v1/settings/ai/test', {
        model,
        api_key: apiKey,
      }),
    onSuccess: (res) => {
      setErr('');
      setMsg(res.message);
    },
    onError: (e) => {
      setMsg('');
      setErr(e instanceof ApiError ? e.message : 'OpenAI connection test failed.');
    },
  });

  if (isLoading) {
    return <div className="h-48 rounded-xl bg-white dark:bg-gray-800 animate-pulse" />;
  }

  return (
    <div className="space-y-4 max-w-3xl">
      <StatusBanner message={msg} error={err} />

      <div className="bg-white dark:bg-gray-800 rounded-[14px] border border-[#e6e8ee] dark:border-gray-700 shadow-[0_8px_24px_rgba(15,23,42,0.07)] overflow-hidden">
        <div className="px-5 py-4 border-b border-[#e6e8ee] dark:border-gray-700 flex items-center justify-between gap-2">
          <div className="flex items-center gap-2">
            <Sparkles className="w-5 h-5 text-[#8a4b18] dark:text-[#f6d365]" />
            <div>
              <h2 className="text-base font-bold text-gray-900 dark:text-white">
                OpenAI PDF &amp; Image Purchase Bill Reader
              </h2>
              <p className="text-xs text-gray-500 dark:text-gray-400">
                Automatically reads supplier PDF and photo bills on Purchase → New Purchase and fills Item Details.
              </p>
            </div>
          </div>
          {hasKey ? (
            <span className="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-emerald-100 dark:bg-emerald-900/30 text-emerald-800 dark:text-emerald-300 text-xs font-semibold">
              <CheckCircle2 className="w-3.5 h-3.5" /> API Key Saved
            </span>
          ) : (
            <span className="inline-flex items-center px-2.5 py-1 rounded-full bg-amber-100 dark:bg-amber-900/30 text-amber-800 dark:text-amber-300 text-xs font-semibold">
              Key Not Set
            </span>
          )}
        </div>

        <form
          onSubmit={(e) => {
            e.preventDefault();
            saveMut.mutate(false);
          }}
          className="p-5 space-y-4"
        >
          <label className="inline-flex items-center gap-2.5 cursor-pointer">
            <input
              type="checkbox"
              checked={enabled}
              disabled={!canEdit}
              onChange={(e) => setEnabled(e.target.checked)}
              className="w-4 h-4 rounded border-gray-300 text-[#0d6efd]"
            />
            <span className="text-sm font-semibold text-gray-800 dark:text-gray-200">
              Enable AI Bill Extraction on New Purchase
            </span>
          </label>

          <div>
            <label className="block text-xs font-semibold text-gray-700 dark:text-gray-300 mb-1">
              OpenAI Model
            </label>
            <select
              value={model}
              disabled={!canEdit}
              onChange={(e) => setModel(e.target.value)}
              className={inputCls}
            >
              {models.map((m) => (
                <option key={m.id} value={m.id}>
                  {m.label}
                </option>
              ))}
            </select>
            <div className="text-xs text-gray-500 mt-1">
              <strong>GPT-6.1 Terra</strong> ($1 / 1M input, $5 / 1M output — ~₹0.50 per bill) reads both digital GST PDFs and scanned/photo bills accurately.
            </div>
          </div>

          <div>
            <label className="block text-xs font-semibold text-gray-700 dark:text-gray-300 mb-1">
              OpenAI Secret API Key ({hasKey ? `Saved: ${maskedKey}` : 'starts with sk-proj-...'})
            </label>
            <div className="relative">
              <input
                type={showKey ? 'text' : 'password'}
                disabled={!canEdit}
                value={apiKey}
                onChange={(e) => setApiKey(e.target.value)}
                placeholder={hasKey ? 'Leave blank to keep existing saved key, or paste a new sk-proj-... key' : 'sk-proj-...'}
                autoComplete="off"
                className={`${inputCls} pr-10 font-mono`}
              />
              <button
                type="button"
                onClick={() => setShowKey((s) => !s)}
                className="absolute right-2.5 top-1/2 -translate-y-1/2 text-gray-400 hover:text-gray-600 dark:hover:text-gray-200 cursor-pointer"
                title={showKey ? 'Hide API key' : 'Show API key'}
              >
                {showKey ? <EyeOff className="w-4 h-4" /> : <Eye className="w-4 h-4" />}
              </button>
            </div>
            <div className="text-xs text-gray-500 mt-1">
              Encrypted at rest with AES-256 on the server and never sent back to the browser.
            </div>
          </div>

          {canEdit && (
            <div className="flex flex-wrap items-center justify-between gap-3 pt-3 border-t border-[#e6e8ee] dark:border-gray-700">
              <div className="flex flex-wrap items-center gap-2">
                <button
                  type="submit"
                  disabled={saveMut.isPending}
                  className={btnPrimary}
                >
                  <Save className="w-4 h-4" />
                  {saveMut.isPending ? 'Saving...' : 'Save AI Settings'}
                </button>
                <button
                  type="button"
                  disabled={testMut.isPending || (!hasKey && apiKey.trim() === '')}
                  onClick={() => testMut.mutate()}
                  className="inline-flex items-center gap-1.5 px-4 py-2 rounded-md border border-[#8a4b18] text-[#8a4b18] dark:text-[#f6d365] dark:border-[#f6d365] hover:bg-amber-50 dark:hover:bg-amber-950/30 disabled:opacity-50 text-sm font-medium cursor-pointer"
                >
                  <Send className="w-4 h-4" />
                  {testMut.isPending ? 'Testing OpenAI...' : 'Test AI Connection'}
                </button>
              </div>
              {hasKey && (
                <button
                  type="button"
                  disabled={saveMut.isPending}
                  onClick={() => {
                    if (window.confirm('Remove the saved OpenAI API key?')) {
                      saveMut.mutate(true);
                    }
                  }}
                  className="inline-flex items-center gap-1 px-3 py-1.5 rounded-md border border-red-300 text-red-600 hover:bg-red-50 text-xs font-medium cursor-pointer"
                >
                  <Trash2 className="w-3.5 h-3.5" /> Clear Saved Key
                </button>
              )}
            </div>
          )}
        </form>
      </div>
    </div>
  );
}
