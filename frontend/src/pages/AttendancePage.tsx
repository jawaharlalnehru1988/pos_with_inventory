import React, { useMemo, useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Edit2, Plus, Trash2, X } from 'lucide-react';
import { api } from '@/lib/api';
import {
  SortDir,
  SortTh,
  TablePagination,
  TableToolbar,
  compareValues,
  fmtNum,
  statusBadgeClass,
} from '@/components/DataTableControls';

interface AttendanceRow {
  id: number;
  employee_id: number;
  employee_name: string;
  employee_code?: string;
  attendance_date: string;
  status: string;
  check_in?: string | null;
  check_out?: string | null;
  overtime_hours?: number | string;
  notes?: string | null;
}

interface EmployeeOption {
  id: number;
  employee_code: string;
  name: string;
}

interface AttendanceResponse {
  ok: boolean;
  data: {
    rows: AttendanceRow[];
    employees: EmployeeOption[];
    can_create: boolean;
  };
}

type SortKey = 'attendance_date' | 'employee_name' | 'status' | 'check_in' | 'check_out' | 'overtime_hours' | 'notes';

export function AttendancePage() {
  const qc = useQueryClient();
  const [draftFilters, setDraftFilters] = useState({ employee_id: '', status: '', from: '', to: '' });
  const [filters, setFilters] = useState({ employee_id: '', status: '', from: '', to: '' });

  const [search, setSearch] = useState('');
  const [perPage, setPerPage] = useState(25);
  const [page, setPage] = useState(1);
  const [sortKey, setSortKey] = useState<SortKey>('attendance_date');
  const [sortDir, setSortDir] = useState<SortDir>('desc');

  const [modalOpen, setModalOpen] = useState(false);
  const [editing, setEditing] = useState<AttendanceRow | null>(null);
  const [formError, setFormError] = useState('');
  const [form, setForm] = useState({
    employee_id: '',
    attendance_date: new Date().toISOString().slice(0, 10),
    status: 'present',
    check_in: '',
    check_out: '',
    overtime_hours: '0.00',
    notes: '',
  });

  const qs = useMemo(() => {
    const p = new URLSearchParams();
    if (filters.employee_id) p.set('employee_id', filters.employee_id);
    if (filters.status) p.set('status', filters.status);
    if (filters.from) p.set('from', filters.from);
    if (filters.to) p.set('to', filters.to);
    return p.toString();
  }, [filters]);

  const { data, isLoading } = useQuery({
    queryKey: ['staff', 'attendance', qs],
    queryFn: () => api.get<AttendanceResponse>(`/api/v1/staff/attendance${qs ? `?${qs}` : ''}`),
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
        overtime_hours: Number(body.overtime_hours || 0),
      };
      return id
        ? api.post<{ ok: boolean; message: string }>(`/api/v1/attendance/${id}`, bodyPayload)
        : api.post<{ ok: boolean; message: string }>('/api/v1/attendance', bodyPayload);
    },
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: ['staff', 'attendance'] });
      setModalOpen(false);
    },
    onError: (err: Error) => setFormError(err.message || 'Failed to save attendance.'),
  });

  const deleteMutation = useMutation({
    mutationFn: (id: number) =>
      api.post<{ ok: boolean; message: string }>(`/api/v1/attendance/${id}/delete`, {}),
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: ['staff', 'attendance'] });
    },
    onError: (err: Error) => window.alert(err.message || 'Failed to delete attendance.'),
  });

  const openCreate = () => {
    setEditing(null);
    setFormError('');
    setForm({
      employee_id: '',
      attendance_date: new Date().toISOString().slice(0, 10),
      status: 'present',
      check_in: '',
      check_out: '',
      overtime_hours: '0.00',
      notes: '',
    });
    setModalOpen(true);
  };

  const openEdit = (r: AttendanceRow) => {
    setEditing(r);
    setFormError('');
    setForm({
      employee_id: String(r.employee_id),
      attendance_date: r.attendance_date || '',
      status: r.status || 'present',
      check_in: (r.check_in || '').slice(0, 5),
      check_out: (r.check_out || '').slice(0, 5),
      overtime_hours: String(r.overtime_hours ?? '0.00'),
      notes: r.notes || '',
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
          [r.attendance_date, r.employee_name, r.employee_code, r.status, r.notes]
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

  return (
    <div className="space-y-4">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <h1 className="text-2xl font-bold text-gray-900 dark:text-white">Attendance</h1>
        {canCreate && (
          <button
            type="button"
            onClick={openCreate}
            className="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-md bg-[#0d6efd] hover:bg-[#0b5ed7] text-white text-sm font-medium shadow-xs cursor-pointer"
          >
            <Plus className="w-4 h-4" /> Record Attendance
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
              <option value="present">Present</option>
              <option value="absent">Absent</option>
              <option value="leave">Leave</option>
              <option value="half_day">Half day</option>
            </select>
          </div>
          <div>
            <label className="block text-xs font-semibold text-gray-600 dark:text-gray-300 mb-1">From</label>
            <input
              type="date"
              value={draftFilters.from}
              onChange={(e) => setDraftFilters({ ...draftFilters, from: e.target.value })}
              className="w-full px-3 py-1.5 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-sm"
            />
          </div>
          <div>
            <label className="block text-xs font-semibold text-gray-600 dark:text-gray-300 mb-1">To</label>
            <input
              type="date"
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
                <th className="text-center px-3 py-2.5 text-[11px] uppercase tracking-wide font-semibold text-gray-500 dark:text-gray-400 w-12">S.No</th>
                <SortTh label="Date" sortKey="attendance_date" activeKey={sortKey} dir={sortDir} onSort={handleSort} />
                <SortTh label="Employee" sortKey="employee_name" activeKey={sortKey} dir={sortDir} onSort={handleSort} />
                <SortTh label="Status" sortKey="status" activeKey={sortKey} dir={sortDir} onSort={handleSort} />
                <SortTh label="Check in" sortKey="check_in" activeKey={sortKey} dir={sortDir} onSort={handleSort} />
                <SortTh label="Check out" sortKey="check_out" activeKey={sortKey} dir={sortDir} onSort={handleSort} />
                <SortTh label="Overtime" sortKey="overtime_hours" activeKey={sortKey} dir={sortDir} onSort={handleSort} align="right" />
                <SortTh label="Notes" sortKey="notes" activeKey={sortKey} dir={sortDir} onSort={handleSort} />
                <th className="px-4 py-3 text-right text-[11px] uppercase tracking-wide font-semibold text-gray-500">Actions</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-[#e6e8ee] dark:divide-gray-700">
              {isLoading ? (
                <tr>
                  <td colSpan={9} className="px-4 py-10 text-center text-gray-400">Loading attendance...</td>
                </tr>
              ) : pageRows.length === 0 ? (
                <tr>
                  <td colSpan={9} className="px-4 py-10 text-center text-gray-400">No attendance records found.</td>
                </tr>
              ) : (
                pageRows.map((r, idx) => (
                  <tr key={r.id} className="hover:bg-gray-50/70 dark:hover:bg-gray-700/30">
                    <td className="px-3 py-2.5 text-center text-xs font-semibold text-gray-500 dark:text-gray-400 tabular-nums whitespace-nowrap">{(safePage - 1) * perPage + idx + 1}</td>
                    <td className="px-4 py-2.5 whitespace-nowrap text-gray-700 dark:text-gray-200">{r.attendance_date}</td>
                    <td className="px-4 py-2.5">
                      <div className="font-semibold text-gray-900 dark:text-white">{r.employee_name}</div>
                      {r.employee_code && <div className="text-xs text-gray-500">{r.employee_code}</div>}
                    </td>
                    <td className="px-4 py-2.5">
                      <span className={`inline-block px-2 py-0.5 rounded-full text-[11px] font-semibold capitalize ${statusBadgeClass(r.status)}`}>
                        {(r.status || '').replace('_', ' ')}
                      </span>
                    </td>
                    <td className="px-4 py-2.5 text-gray-700 dark:text-gray-300">{r.check_in ? r.check_in.slice(0, 5) : '—'}</td>
                    <td className="px-4 py-2.5 text-gray-700 dark:text-gray-300">{r.check_out ? r.check_out.slice(0, 5) : '—'}</td>
                    <td className="px-4 py-2.5 text-right text-gray-700 dark:text-gray-200">{fmtNum(Number(r.overtime_hours || 0), 2)}</td>
                    <td className="px-4 py-2.5 text-gray-600 dark:text-gray-300">{r.notes || '—'}</td>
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
                          <button
                            type="button"
                            disabled={deleteMutation.isPending}
                            onClick={() => {
                              if (
                                window.confirm(
                                  `Delete attendance record for ${r.employee_name} on ${r.attendance_date}?`
                                )
                              ) {
                                deleteMutation.mutate(r.id);
                              }
                            }}
                            title="Delete"
                            aria-label="Delete"
                            className="p-1.5 rounded border border-red-200 dark:border-red-800/60 text-red-600 dark:text-red-400 hover:bg-red-50 dark:hover:bg-red-900/30 cursor-pointer disabled:opacity-50"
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
        <TablePagination
          showingFrom={filtered.length === 0 ? 0 : (safePage - 1) * perPage + 1}
          showingTo={Math.min(safePage * perPage, filtered.length)}
          totalEntries={filtered.length}
          safePage={safePage}
          totalPages={totalPages}
          onPage={setPage}
        />
      </div>

      {modalOpen && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
          <div className="bg-white dark:bg-gray-800 rounded-xl border border-[#e6e8ee] dark:border-gray-700 w-full max-w-xl shadow-xl overflow-hidden">
            <div className="flex items-center justify-between px-5 py-3.5 border-b border-[#e6e8ee] dark:border-gray-700">
              <h2 className="text-base font-bold text-gray-900 dark:text-white">
                {editing ? 'Edit Attendance' : 'Record Attendance'}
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
                <div className="sm:col-span-2">
                  <label className="block text-xs font-semibold text-gray-600 dark:text-gray-300 mb-1">Employee *</label>
                  <select
                    required
                    value={form.employee_id}
                    onChange={(e) => setForm({ ...form, employee_id: e.target.value })}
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
                  <label className="block text-xs font-semibold text-gray-600 dark:text-gray-300 mb-1">Attendance Date *</label>
                  <input
                    required
                    type="date"
                    value={form.attendance_date}
                    onChange={(e) => setForm({ ...form, attendance_date: e.target.value })}
                    className="w-full px-3 py-2 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-sm"
                  />
                </div>
                <div>
                  <label className="block text-xs font-semibold text-gray-600 dark:text-gray-300 mb-1">Status *</label>
                  <select
                    value={form.status}
                    onChange={(e) => setForm({ ...form, status: e.target.value })}
                    className="w-full px-3 py-2 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-sm"
                  >
                    <option value="present">Present</option>
                    <option value="absent">Absent</option>
                    <option value="leave">Leave</option>
                    <option value="half_day">Half day</option>
                  </select>
                </div>
                <div>
                  <label className="block text-xs font-semibold text-gray-600 dark:text-gray-300 mb-1">Check In</label>
                  <input
                    type="time"
                    value={form.check_in}
                    onChange={(e) => setForm({ ...form, check_in: e.target.value })}
                    className="w-full px-3 py-2 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-sm"
                  />
                </div>
                <div>
                  <label className="block text-xs font-semibold text-gray-600 dark:text-gray-300 mb-1">Check Out</label>
                  <input
                    type="time"
                    value={form.check_out}
                    onChange={(e) => setForm({ ...form, check_out: e.target.value })}
                    className="w-full px-3 py-2 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-sm"
                  />
                </div>
                <div>
                  <label className="block text-xs font-semibold text-gray-600 dark:text-gray-300 mb-1">Overtime Hours</label>
                  <input
                    type="number"
                    step="0.25"
                    min="0"
                    value={form.overtime_hours}
                    onChange={(e) => setForm({ ...form, overtime_hours: e.target.value })}
                    className="w-full px-3 py-2 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-sm"
                  />
                </div>
                <div className="sm:col-span-2">
                  <label className="block text-xs font-semibold text-gray-600 dark:text-gray-300 mb-1">Notes</label>
                  <input
                    maxLength={255}
                    value={form.notes}
                    onChange={(e) => setForm({ ...form, notes: e.target.value })}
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
                  {saveMutation.isPending ? 'Saving...' : 'Save Attendance'}
                </button>
              </div>
            </form>
          </div>
        </div>
      )}
    </div>
  );
}
