import React, { useMemo, useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Check, Edit2, Plus, X } from 'lucide-react';
import { api } from '@/lib/api';
import {
  SortDir,
  SortTh,
  TablePagination,
  TableToolbar,
  compareValues,
  rsMoney,
  statusBadgeClass,
} from '@/components/DataTableControls';

interface SalaryRow {
  id: number;
  employee_id: number;
  employee_name: string;
  employee_code?: string;
  month_year: string;
  basic: number | string;
  allowance: number | string;
  deduction: number | string;
  net_salary: number | string;
  payment_date?: string | null;
  payment_method?: string | null;
  status: string;
}

interface EmployeeOption {
  id: number;
  employee_code: string;
  name: string;
  salary_monthly?: number | string;
}

interface SalariesResponse {
  ok: boolean;
  data: {
    rows: SalaryRow[];
    employees: EmployeeOption[];
    can_create: boolean;
  };
}

type SortKey = 'month_year' | 'employee_name' | 'basic' | 'allowance' | 'deduction' | 'net_salary' | 'payment_date' | 'status';

export function SalaryPage() {
  const qc = useQueryClient();
  const [draftFilters, setDraftFilters] = useState({ employee_id: '', status: '', from: '', to: '' });
  const [filters, setFilters] = useState({ employee_id: '', status: '', from: '', to: '' });

  const [search, setSearch] = useState('');
  const [perPage, setPerPage] = useState(25);
  const [page, setPage] = useState(1);
  const [sortKey, setSortKey] = useState<SortKey>('month_year');
  const [sortDir, setSortDir] = useState<SortDir>('desc');

  const [modalOpen, setModalOpen] = useState(false);
  const [editing, setEditing] = useState<SalaryRow | null>(null);
  const [formError, setFormError] = useState('');
  const [form, setForm] = useState({
    employee_id: '',
    month_year: new Date().toISOString().slice(0, 7),
    basic: '0.00',
    allowance: '0.00',
    deduction: '0.00',
    status: 'pending',
    payment_date: new Date().toISOString().slice(0, 10),
    payment_method: 'Cash',
  });

  const [payModal, setPayModal] = useState<SalaryRow | null>(null);
  const [payForm, setPayForm] = useState({
    payment_date: new Date().toISOString().slice(0, 10),
    payment_method: 'Cash',
  });
  const [payError, setPayError] = useState('');

  const qs = useMemo(() => {
    const p = new URLSearchParams();
    if (filters.employee_id) p.set('employee_id', filters.employee_id);
    if (filters.status) p.set('status', filters.status);
    if (filters.from) p.set('from', filters.from);
    if (filters.to) p.set('to', filters.to);
    return p.toString();
  }, [filters]);

  const { data, isLoading } = useQuery({
    queryKey: ['staff', 'salaries', qs],
    queryFn: () => api.get<SalariesResponse>(`/api/v1/staff/salaries${qs ? `?${qs}` : ''}`),
  });

  const rows = data?.data.rows ?? [];
  const employees = data?.data.employees ?? [];
  const canCreate = data?.data.can_create ?? false;

  const saveMutation = useMutation({
    mutationFn: (payload: typeof form & { id?: number }) => {
      const { id, ...body } = payload;
      const bodyPayload = {
        ...body,
        employee_id: Number(body.employee_id || 0),
        basic: Number(body.basic || 0),
        allowance: Number(body.allowance || 0),
        deduction: Number(body.deduction || 0),
      };
      return id
        ? api.post<{ ok: boolean; message: string }>(`/api/v1/salaries/${id}`, bodyPayload)
        : api.post<{ ok: boolean; message: string }>('/api/v1/salaries', bodyPayload);
    },
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: ['staff', 'salaries'] });
      setModalOpen(false);
    },
    onError: (err: Error) => setFormError(err.message || 'Failed to save salary record.'),
  });

  const markPaidMutation = useMutation({
    mutationFn: ({ id, payment_date, payment_method }: { id: number; payment_date: string; payment_method: string }) =>
      api.post<{ ok: boolean; message: string }>(`/api/v1/salaries/${id}/mark-paid`, { payment_date, payment_method }),
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: ['staff', 'salaries'] });
      setPayModal(null);
    },
    onError: (err: Error) => setPayError(err.message || 'Failed to mark salary as paid.'),
  });

  const openCreate = () => {
    setEditing(null);
    setFormError('');
    setForm({
      employee_id: '',
      month_year: new Date().toISOString().slice(0, 7),
      basic: '0.00',
      allowance: '0.00',
      deduction: '0.00',
      status: 'pending',
      payment_date: new Date().toISOString().slice(0, 10),
      payment_method: 'Cash',
    });
    setModalOpen(true);
  };

  const openEdit = (r: SalaryRow) => {
    setEditing(r);
    setFormError('');
    setForm({
      employee_id: String(r.employee_id),
      month_year: (r.month_year || '').slice(0, 7),
      basic: String(r.basic ?? '0.00'),
      allowance: String(r.allowance ?? '0.00'),
      deduction: String(r.deduction ?? '0.00'),
      status: r.status || 'pending',
      payment_date: r.payment_date || '',
      payment_method: r.payment_method || 'Cash',
    });
    setModalOpen(true);
  };

  const handleSort = (key: string) => {
    const k = key as SortKey;
    if (sortKey === k) setSortDir((d) => (d === 'asc' ? 'desc' : 'asc'));
    else {
      setSortKey(k);
      setSortDir('asc');
    }
    setPage(1);
  };

  const filtered = useMemo(() => {
    const q = search.trim().toLowerCase();
    const list = q
      ? rows.filter((r) =>
          [r.month_year, r.employee_name, r.employee_code, r.status, r.payment_method]
            .filter(Boolean)
            .join(' ')
            .toLowerCase()
            .includes(q)
        )
      : rows;
    return [...list].sort((a, b) => compareValues(a[sortKey] ?? '', b[sortKey] ?? '', sortDir));
  }, [rows, search, sortKey, sortDir]);

  const totalPages = Math.max(1, Math.ceil(filtered.length / perPage));
  const safePage = Math.min(page, totalPages);
  const pageRows = filtered.slice((safePage - 1) * perPage, safePage * perPage);

  const computedNet = Math.max(
    0,
    Number(form.basic || 0) + Number(form.allowance || 0) - Number(form.deduction || 0)
  );

  return (
    <div className="space-y-4">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <h1 className="text-2xl font-bold text-gray-900 dark:text-white">Salary</h1>
        {canCreate && (
          <button
            type="button"
            onClick={openCreate}
            className="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-md bg-[#0d6efd] hover:bg-[#0b5ed7] text-white text-sm font-medium shadow-xs cursor-pointer"
          >
            <Plus className="w-4 h-4" /> New Salary Record
          </button>
        )}
      </div>

      {/* Filter card */}
      <form
        onSubmit={(e) => {
          e.preventDefault();
          setFilters(draftFilters);
          setPage(1);
        }}
        className="bg-white dark:bg-gray-800 rounded-xl border border-[#e6e8ee] dark:border-gray-700 p-4 shadow-xs"
      >
        <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3 items-end">
          <div>
            <label className="block text-xs font-semibold text-gray-600 dark:text-gray-300 mb-1">Employee</label>
            <select
              value={draftFilters.employee_id}
              onChange={(e) => setDraftFilters({ ...draftFilters, employee_id: e.target.value })}
              className="w-full px-3 py-1.5 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-sm"
            >
              <option value="">All employees</option>
              {employees.map((e) => (
                <option key={e.id} value={e.id}>
                  {e.employee_code} - {e.name}
                </option>
              ))}
            </select>
          </div>
          <div>
            <label className="block text-xs font-semibold text-gray-600 dark:text-gray-300 mb-1">Status</label>
            <select
              value={draftFilters.status}
              onChange={(e) => setDraftFilters({ ...draftFilters, status: e.target.value })}
              className="w-full px-3 py-1.5 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-sm"
            >
              <option value="">All statuses</option>
              <option value="pending">Pending</option>
              <option value="paid">Paid</option>
            </select>
          </div>
          <div>
            <label className="block text-xs font-semibold text-gray-600 dark:text-gray-300 mb-1">Month from</label>
            <input
              type="month"
              value={draftFilters.from}
              onChange={(e) => setDraftFilters({ ...draftFilters, from: e.target.value })}
              className="w-full px-3 py-1.5 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-sm"
            />
          </div>
          <div>
            <label className="block text-xs font-semibold text-gray-600 dark:text-gray-300 mb-1">Month to</label>
            <input
              type="month"
              value={draftFilters.to}
              onChange={(e) => setDraftFilters({ ...draftFilters, to: e.target.value })}
              className="w-full px-3 py-1.5 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-sm"
            />
          </div>
          <div className="flex gap-2">
            <button
              type="submit"
              className="px-4 py-1.5 rounded-md bg-[#0d6efd] hover:bg-[#0b5ed7] text-white text-sm font-medium cursor-pointer"
            >
              Filter
            </button>
            <button
              type="button"
              onClick={() => {
                const empty = { employee_id: '', status: '', from: '', to: '' };
                setDraftFilters(empty);
                setFilters(empty);
                setPage(1);
              }}
              className="px-4 py-1.5 rounded-md border border-gray-300 dark:border-gray-600 text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700 text-sm font-medium cursor-pointer"
            >
              Reset
            </button>
          </div>
        </div>
      </form>

      <div className="bg-white dark:bg-gray-800 rounded-xl border border-[#e6e8ee] dark:border-gray-700 shadow-xs overflow-hidden">
        <TableToolbar
          pageSize={perPage}
          onPageSize={(n) => {
            setPerPage(n);
            setPage(1);
          }}
          search={search}
          onSearch={(v) => {
            setSearch(v);
            setPage(1);
          }}
        />
        <div className="overflow-x-auto">
          <table className="w-full text-sm">
            <thead className="bg-gray-50 dark:bg-gray-700/50 border-y border-[#e6e8ee] dark:border-gray-700">
              <tr>
                <th className="text-center px-3 py-3 text-[11px] uppercase tracking-wide font-semibold text-gray-500 dark:text-gray-400 w-12">S.No</th>
                <SortTh label="Month" sortKey="month_year" activeKey={sortKey} dir={sortDir} onSort={handleSort} />
                <SortTh label="Employee" sortKey="employee_name" activeKey={sortKey} dir={sortDir} onSort={handleSort} />
                <SortTh label="Basic" sortKey="basic" activeKey={sortKey} dir={sortDir} onSort={handleSort} align="right" />
                <SortTh label="Allowance" sortKey="allowance" activeKey={sortKey} dir={sortDir} onSort={handleSort} align="right" />
                <SortTh label="Deduction" sortKey="deduction" activeKey={sortKey} dir={sortDir} onSort={handleSort} align="right" />
                <SortTh label="Net" sortKey="net_salary" activeKey={sortKey} dir={sortDir} onSort={handleSort} align="right" />
                <SortTh label="Paid on" sortKey="payment_date" activeKey={sortKey} dir={sortDir} onSort={handleSort} />
                <SortTh label="Status" sortKey="status" activeKey={sortKey} dir={sortDir} onSort={handleSort} />
                <th className="px-4 py-3 text-right text-[11px] uppercase tracking-wide font-semibold text-gray-500">Actions</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-[#e6e8ee] dark:divide-gray-700">
              {isLoading ? (
                <tr>
                  <td colSpan={10} className="px-4 py-10 text-center text-gray-400">Loading salary records...</td>
                </tr>
              ) : pageRows.length === 0 ? (
                <tr>
                  <td colSpan={10} className="px-4 py-10 text-center text-gray-400">No salary records found.</td>
                </tr>
              ) : (
                pageRows.map((r, idx) => (
                  <tr key={r.id} className="hover:bg-gray-50/70 dark:hover:bg-gray-700/30">
                    <td className="px-3 py-2.5 text-center text-xs font-semibold text-gray-500 dark:text-gray-400 tabular-nums whitespace-nowrap">{(safePage - 1) * perPage + idx + 1}</td>
                    <td className="px-4 py-2.5 whitespace-nowrap font-medium text-gray-700 dark:text-gray-200">
                      {(r.month_year || '').slice(0, 7)}
                    </td>
                    <td className="px-4 py-2.5">
                      <div className="font-semibold text-gray-900 dark:text-white">{r.employee_name}</div>
                      {r.employee_code && <div className="text-xs text-gray-500">{r.employee_code}</div>}
                    </td>
                    <td className="px-4 py-2.5 text-right">{rsMoney(Number(r.basic || 0))}</td>
                    <td className="px-4 py-2.5 text-right">{rsMoney(Number(r.allowance || 0))}</td>
                    <td className="px-4 py-2.5 text-right">{rsMoney(Number(r.deduction || 0))}</td>
                    <td className="px-4 py-2.5 text-right font-bold text-gray-900 dark:text-white">
                      {rsMoney(Number(r.net_salary || 0))}
                    </td>
                    <td className="px-4 py-2.5">
                      <div>{r.payment_date || '—'}</div>
                      {r.payment_method && <div className="text-xs text-gray-500">{r.payment_method}</div>}
                    </td>
                    <td className="px-4 py-2.5">
                      <span className={`inline-block px-2 py-0.5 rounded-full text-[11px] font-semibold capitalize ${statusBadgeClass(r.status)}`}>
                        {r.status}
                      </span>
                    </td>
                    <td className="px-4 py-2.5 text-right whitespace-nowrap">
                      {canCreate && (
                        <div className="inline-flex items-center gap-1.5">
                          <button
                            type="button"
                            onClick={() => openEdit(r)}
                            title="Edit"
                            className="p-1.5 rounded border border-gray-300 dark:border-gray-600 text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-700 cursor-pointer"
                          >
                            <Edit2 className="w-3.5 h-3.5" />
                          </button>
                          {r.status !== 'paid' && (
                            <button
                              type="button"
                              onClick={() => {
                                setPayError('');
                                setPayForm({
                                  payment_date: new Date().toISOString().slice(0, 10),
                                  payment_method: r.payment_method || 'Cash',
                                });
                                setPayModal(r);
                              }}
                              title="Mark paid"
                              className="p-1.5 rounded border border-emerald-500 text-emerald-600 hover:bg-emerald-50 dark:hover:bg-emerald-900/30 cursor-pointer"
                            >
                              <Check className="w-3.5 h-3.5" />
                            </button>
                          )}
                        </div>
                      )}
                    </td>
                  </tr>
                ))
              )}
            </tbody>
          </table>
        </div>
        <TablePagination
          showingFrom={filtered.length === 0 ? 0 : (safePage - 1) * perPage + 1}
          showingTo={Math.min(safePage * perPage, filtered.length)}
          totalEntries={filtered.length}
          safePage={safePage}
          totalPages={totalPages}
          onPage={setPage}
        />
      </div>

      {/* Create / Edit Modal */}
      {modalOpen && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
          <div className="bg-white dark:bg-gray-800 rounded-xl border border-[#e6e8ee] dark:border-gray-700 w-full max-w-xl shadow-xl overflow-hidden">
            <div className="flex items-center justify-between px-5 py-3.5 border-b border-[#e6e8ee] dark:border-gray-700">
              <h2 className="text-base font-bold text-gray-900 dark:text-white">
                {editing ? 'Edit Salary' : 'New Salary Record'}
              </h2>
              <button type="button" onClick={() => setModalOpen(false)} className="text-gray-400 hover:text-gray-600 cursor-pointer">
                <X className="w-5 h-5" />
              </button>
            </div>
            <form
              onSubmit={(e) => {
                e.preventDefault();
                setFormError('');
                saveMutation.mutate(editing ? { ...form, id: editing.id } : form);
              }}
              className="p-5 space-y-4"
            >
              {formError && (
                <div className="p-3 rounded-lg bg-red-50 dark:bg-red-900/30 border border-red-200 dark:border-red-800 text-red-700 dark:text-red-300 text-xs">
                  {formError}
                </div>
              )}
              <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                  <label className="block text-xs font-semibold text-gray-600 dark:text-gray-300 mb-1">Employee *</label>
                  <select
                    required
                    value={form.employee_id}
                    onChange={(e) => {
                      const id = e.target.value;
                      const emp = employees.find((x) => String(x.id) === id);
                      setForm({
                        ...form,
                        employee_id: id,
                        basic: !editing && emp?.salary_monthly ? String(emp.salary_monthly) : form.basic,
                      });
                    }}
                    className="w-full px-3 py-2 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-sm"
                  >
                    <option value="">Select employee</option>
                    {employees.map((e) => (
                      <option key={e.id} value={e.id}>
                        {e.employee_code} - {e.name}
                      </option>
                    ))}
                  </select>
                </div>
                <div>
                  <label className="block text-xs font-semibold text-gray-600 dark:text-gray-300 mb-1">Salary Month *</label>
                  <input
                    required
                    type="month"
                    value={form.month_year}
                    onChange={(e) => setForm({ ...form, month_year: e.target.value })}
                    className="w-full px-3 py-2 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-sm"
                  />
                </div>
                <div>
                  <label className="block text-xs font-semibold text-gray-600 dark:text-gray-300 mb-1">Basic Salary</label>
                  <input
                    type="number"
                    step="0.01"
                    min="0"
                    value={form.basic}
                    onChange={(e) => setForm({ ...form, basic: e.target.value })}
                    className="w-full px-3 py-2 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-sm"
                  />
                </div>
                <div>
                  <label className="block text-xs font-semibold text-gray-600 dark:text-gray-300 mb-1">Allowance</label>
                  <input
                    type="number"
                    step="0.01"
                    min="0"
                    value={form.allowance}
                    onChange={(e) => setForm({ ...form, allowance: e.target.value })}
                    className="w-full px-3 py-2 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-sm"
                  />
                </div>
                <div>
                  <label className="block text-xs font-semibold text-gray-600 dark:text-gray-300 mb-1">Deduction</label>
                  <input
                    type="number"
                    step="0.01"
                    min="0"
                    value={form.deduction}
                    onChange={(e) => setForm({ ...form, deduction: e.target.value })}
                    className="w-full px-3 py-2 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-sm"
                  />
                </div>
                <div>
                  <label className="block text-xs font-semibold text-gray-600 dark:text-gray-300 mb-1">Net Salary</label>
                  <div className="px-3 py-2 rounded-md bg-gray-50 dark:bg-gray-700/60 border border-gray-200 dark:border-gray-600 text-sm font-bold text-gray-900 dark:text-white">
                    {rsMoney(computedNet)}
                  </div>
                </div>
                <div>
                  <label className="block text-xs font-semibold text-gray-600 dark:text-gray-300 mb-1">Status</label>
                  <select
                    value={form.status}
                    onChange={(e) => setForm({ ...form, status: e.target.value })}
                    className="w-full px-3 py-2 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-sm"
                  >
                    <option value="pending">Pending</option>
                    <option value="paid">Paid</option>
                  </select>
                </div>
                <div>
                  <label className="block text-xs font-semibold text-gray-600 dark:text-gray-300 mb-1">Payment Date</label>
                  <input
                    type="date"
                    value={form.payment_date}
                    onChange={(e) => setForm({ ...form, payment_date: e.target.value })}
                    className="w-full px-3 py-2 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-sm"
                  />
                </div>
                <div className="sm:col-span-2">
                  <label className="block text-xs font-semibold text-gray-600 dark:text-gray-300 mb-1">Payment Method</label>
                  <input
                    maxLength={30}
                    value={form.payment_method}
                    onChange={(e) => setForm({ ...form, payment_method: e.target.value })}
                    placeholder="Cash / Bank Transfer / UPI"
                    className="w-full px-3 py-2 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-sm"
                  />
                </div>
              </div>
              <div className="flex justify-end gap-2 pt-2 border-t border-[#e6e8ee] dark:border-gray-700">
                <button
                  type="button"
                  onClick={() => setModalOpen(false)}
                  className="px-4 py-2 rounded-md border border-gray-300 dark:border-gray-600 text-sm font-medium text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700 cursor-pointer"
                >
                  Cancel
                </button>
                <button
                  type="submit"
                  disabled={saveMutation.isPending}
                  className="px-4 py-2 rounded-md bg-[#0d6efd] hover:bg-[#0b5ed7] text-white text-sm font-medium disabled:opacity-50 cursor-pointer"
                >
                  {saveMutation.isPending ? 'Saving...' : 'Save Salary'}
                </button>
              </div>
            </form>
          </div>
        </div>
      )}

      {/* Mark Paid Modal */}
      {payModal && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
          <div className="bg-white dark:bg-gray-800 rounded-xl border border-[#e6e8ee] dark:border-gray-700 w-full max-w-md shadow-xl overflow-hidden">
            <div className="flex items-center justify-between px-5 py-3.5 border-b border-[#e6e8ee] dark:border-gray-700">
              <h2 className="text-base font-bold text-gray-900 dark:text-white">Mark Salary as Paid</h2>
              <button type="button" onClick={() => setPayModal(null)} className="text-gray-400 hover:text-gray-600 cursor-pointer">
                <X className="w-5 h-5" />
              </button>
            </div>
            <form
              onSubmit={(e) => {
                e.preventDefault();
                setPayError('');
                markPaidMutation.mutate({ id: payModal.id, ...payForm });
              }}
              className="p-5 space-y-4"
            >
              {payError && (
                <div className="p-3 rounded-lg bg-red-50 border border-red-200 text-red-700 text-xs">{payError}</div>
              )}
              <div className="text-sm text-gray-600 dark:text-gray-300">
                Mark <span className="font-semibold text-gray-900 dark:text-white">{payModal.employee_name}</span> ({(payModal.month_year || '').slice(0, 7)}) net salary{' '}
                <span className="font-bold">{rsMoney(Number(payModal.net_salary || 0))}</span> as paid.
              </div>
              <div>
                <label className="block text-xs font-semibold text-gray-600 dark:text-gray-300 mb-1">Payment Date *</label>
                <input
                  required
                  type="date"
                  value={payForm.payment_date}
                  onChange={(e) => setPayForm({ ...payForm, payment_date: e.target.value })}
                  className="w-full px-3 py-2 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-sm"
                />
              </div>
              <div>
                <label className="block text-xs font-semibold text-gray-600 dark:text-gray-300 mb-1">Payment Method *</label>
                <input
                  required
                  maxLength={30}
                  value={payForm.payment_method}
                  onChange={(e) => setPayForm({ ...payForm, payment_method: e.target.value })}
                  className="w-full px-3 py-2 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-sm"
                />
              </div>
              <div className="flex justify-end gap-2 pt-2 border-t border-[#e6e8ee] dark:border-gray-700">
                <button
                  type="button"
                  onClick={() => setPayModal(null)}
                  className="px-4 py-2 rounded-md border border-gray-300 dark:border-gray-600 text-sm font-medium cursor-pointer"
                >
                  Cancel
                </button>
                <button
                  type="submit"
                  disabled={markPaidMutation.isPending}
                  className="px-4 py-2 rounded-md bg-emerald-600 hover:bg-emerald-700 text-white text-sm font-medium disabled:opacity-50 cursor-pointer"
                >
                  {markPaidMutation.isPending ? 'Saving...' : 'Confirm Paid'}
                </button>
              </div>
            </form>
          </div>
        </div>
      )}
    </div>
  );
}
