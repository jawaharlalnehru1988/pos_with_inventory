import React, { useState } from 'react';
import { useQuery } from '@tanstack/react-query';
import { api } from '@/lib/api';
import { formatMoney } from '@/lib/pricing';

type Tab = 'attendance' | 'salaries' | 'roles' | 'whatsapp' | 'backups';

export function HrAndSystemPage() {
  const [tab, setTab] = useState<Tab>('roles');

  const { data: hrRes } = useQuery({
    queryKey: ['hr'],
    queryFn: () =>
      api.get<{
        ok: boolean;
        data: {
          attendance: Array<{ id: number; employee_name?: string; attendance_date?: string; status?: string }>;
          salaries: Array<{ id: number; employee_name?: string; month_year?: string; net_salary?: number; status?: string }>;
          roles: Array<{ id: number; name: string; description?: string; is_system?: number }>;
        };
      }>('/api/v1/hr'),
  });

  const { data: sysRes } = useQuery({
    queryKey: ['system'],
    queryFn: () =>
      api.get<{
        ok: boolean;
        data: {
          whatsapp_logs: Array<{ id: number; recipient_phone?: string; template_name?: string; status?: string; created_at?: string }>;
          backups: Array<{ id: number; filename?: string; file_size?: number; status?: string; created_at?: string }>;
        };
      }>('/api/v1/system'),
  });

  const hr = hrRes?.data;
  const sys = sysRes?.data;

  return (
    <div className="space-y-4">
      <div className="flex flex-wrap gap-2">
        {(
          [
            ['roles', `Roles (${hr?.roles.length ?? 0})`],
            ['attendance', `Attendance (${hr?.attendance.length ?? 0})`],
            ['salaries', `Salaries (${hr?.salaries.length ?? 0})`],
            ['whatsapp', `WhatsApp Logs (${sys?.whatsapp_logs.length ?? 0})`],
            ['backups', `Backups (${sys?.backups.length ?? 0})`],
          ] as Array<[Tab, string]>
        ).map(([id, label]) => (
          <button
            key={id}
            onClick={() => setTab(id)}
            className={`px-3.5 py-2 rounded-lg text-xs font-bold cursor-pointer ${
              tab === id ? 'bg-[#8a4b18] text-white' : 'bg-white dark:bg-gray-800 border border-[#e6e8ee] dark:border-gray-700'
            }`}
          >
            {label}
          </button>
        ))}
      </div>

      <div className="bg-white dark:bg-gray-800 rounded-xl border border-[#e6e8ee] dark:border-gray-700 overflow-hidden shadow-xs">
        <div className="overflow-x-auto">
          {tab === 'roles' ? (
            <table className="w-full text-sm">
              <thead className="bg-gray-50 dark:bg-gray-700/50 text-xs text-gray-500 uppercase">
                <tr>
                  <th className="text-center px-3 py-3 text-[11px] uppercase tracking-wide font-semibold text-gray-500 dark:text-gray-400 w-12">S.No</th>
                  <th className="text-left px-4 py-3 font-semibold">Role</th>
                  <th className="text-left px-4 py-3 font-semibold">Description</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-[#e6e8ee] dark:divide-gray-700">
                {(hr?.roles ?? []).map((r, idx) => (
                  <tr key={r.id}>
                    <td className="px-3 py-2.5 text-center text-xs font-semibold text-gray-500 dark:text-gray-400 tabular-nums whitespace-nowrap">{idx + 1}</td>
                    <td className="px-4 py-2.5 font-semibold text-[#8a4b18] dark:text-[#f6d365]">{r.name}</td>
                    <td className="px-4 py-2.5 text-xs text-gray-600 dark:text-gray-300">{r.description || '—'}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          ) : tab === 'attendance' ? (
            <table className="w-full text-sm">
              <thead className="bg-gray-50 dark:bg-gray-700/50 text-xs text-gray-500 uppercase">
                <tr>
                  <th className="text-center px-3 py-3 text-[11px] uppercase tracking-wide font-semibold text-gray-500 dark:text-gray-400 w-12">S.No</th>
                  <th className="text-left px-4 py-3 font-semibold">Date</th>
                  <th className="text-left px-4 py-3 font-semibold">Employee</th>
                  <th className="text-center px-4 py-3 font-semibold">Status</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-[#e6e8ee] dark:divide-gray-700">
                {(hr?.attendance ?? []).length === 0 ? (
                  <tr><td colSpan={4} className="px-4 py-8 text-center text-gray-400">No attendance records yet.</td></tr>
                ) : (
                  hr!.attendance.map((a, idx) => (
                    <tr key={a.id}>
                      <td className="px-3 py-2.5 text-center text-xs font-semibold text-gray-500 dark:text-gray-400 tabular-nums whitespace-nowrap">{idx + 1}</td>
                      <td className="px-4 py-2.5 text-xs">{a.attendance_date}</td>
                      <td className="px-4 py-2.5 font-semibold">{a.employee_name || '—'}</td>
                      <td className="px-4 py-2.5 text-center capitalize text-xs">{a.status}</td>
                    </tr>
                  ))
                )}
              </tbody>
            </table>
          ) : tab === 'salaries' ? (
            <table className="w-full text-sm">
              <thead className="bg-gray-50 dark:bg-gray-700/50 text-xs text-gray-500 uppercase">
                <tr>
                  <th className="text-center px-3 py-3 text-[11px] uppercase tracking-wide font-semibold text-gray-500 dark:text-gray-400 w-12">S.No</th>
                  <th className="text-left px-4 py-3 font-semibold">Month</th>
                  <th className="text-left px-4 py-3 font-semibold">Employee</th>
                  <th className="text-right px-4 py-3 font-semibold">Net Salary</th>
                  <th className="text-center px-4 py-3 font-semibold">Status</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-[#e6e8ee] dark:divide-gray-700">
                {(hr?.salaries ?? []).length === 0 ? (
                  <tr><td colSpan={5} className="px-4 py-8 text-center text-gray-400">No salary records yet.</td></tr>
                ) : (
                  hr!.salaries.map((s, idx) => (
                    <tr key={s.id}>
                      <td className="px-3 py-2.5 text-center text-xs font-semibold text-gray-500 dark:text-gray-400 tabular-nums whitespace-nowrap">{idx + 1}</td>
                      <td className="px-4 py-2.5 text-xs">{s.month_year}</td>
                      <td className="px-4 py-2.5 font-semibold">{s.employee_name || '—'}</td>
                      <td className="px-4 py-2.5 text-right font-bold">{formatMoney(s.net_salary ?? 0)}</td>
                      <td className="px-4 py-2.5 text-center capitalize text-xs">{s.status}</td>
                    </tr>
                  ))
                )}
              </tbody>
            </table>
          ) : tab === 'whatsapp' ? (
            <table className="w-full text-sm">
              <thead className="bg-gray-50 dark:bg-gray-700/50 text-xs text-gray-500 uppercase">
                <tr>
                  <th className="text-center px-3 py-3 text-[11px] uppercase tracking-wide font-semibold text-gray-500 dark:text-gray-400 w-12">S.No</th>
                  <th className="text-left px-4 py-3 font-semibold">Time</th>
                  <th className="text-left px-4 py-3 font-semibold">Recipient</th>
                  <th className="text-left px-4 py-3 font-semibold">Template</th>
                  <th className="text-center px-4 py-3 font-semibold">Status</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-[#e6e8ee] dark:divide-gray-700">
                {(sys?.whatsapp_logs ?? []).length === 0 ? (
                  <tr><td colSpan={5} className="px-4 py-8 text-center text-gray-400">No WhatsApp messages logged yet.</td></tr>
                ) : (
                  sys!.whatsapp_logs.map((w, idx) => (
                    <tr key={w.id}>
                      <td className="px-3 py-2.5 text-center text-xs font-semibold text-gray-500 dark:text-gray-400 tabular-nums whitespace-nowrap">{idx + 1}</td>
                      <td className="px-4 py-2.5 text-xs">{w.created_at}</td>
                      <td className="px-4 py-2.5 font-mono text-xs">{w.recipient_phone || '—'}</td>
                      <td className="px-4 py-2.5 text-xs">{w.template_name || '—'}</td>
                      <td className="px-4 py-2.5 text-center capitalize text-xs">{w.status}</td>
                    </tr>
                  ))
                )}
              </tbody>
            </table>
          ) : (
            <table className="w-full text-sm">
              <thead className="bg-gray-50 dark:bg-gray-700/50 text-xs text-gray-500 uppercase">
                <tr>
                  <th className="text-center px-3 py-3 text-[11px] uppercase tracking-wide font-semibold text-gray-500 dark:text-gray-400 w-12">S.No</th>
                  <th className="text-left px-4 py-3 font-semibold">Created</th>
                  <th className="text-left px-4 py-3 font-semibold">Backup File</th>
                  <th className="text-center px-4 py-3 font-semibold">Status</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-[#e6e8ee] dark:divide-gray-700">
                {(sys?.backups ?? []).length === 0 ? (
                  <tr><td colSpan={4} className="px-4 py-8 text-center text-gray-400">No database backups recorded yet.</td></tr>
                ) : (
                  sys!.backups.map((b, idx) => (
                    <tr key={b.id}>
                      <td className="px-3 py-2.5 text-center text-xs font-semibold text-gray-500 dark:text-gray-400 tabular-nums whitespace-nowrap">{idx + 1}</td>
                      <td className="px-4 py-2.5 text-xs">{b.created_at}</td>
                      <td className="px-4 py-2.5 font-mono text-xs">{b.filename || '—'}</td>
                      <td className="px-4 py-2.5 text-center capitalize text-xs">{b.status}</td>
                    </tr>
                  ))
                )}
              </tbody>
            </table>
          )}
        </div>
      </div>
    </div>
  );
}
