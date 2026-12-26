import React, { useState } from 'react';
import { useQuery } from '@tanstack/react-query';
import { Building2, ShieldCheck, Users } from 'lucide-react';
import { api } from '@/lib/api';

type AdminTab = 'users' | 'employees' | 'branches' | 'audit';

interface AdminOverview {
  employees: Array<{ id: number; employee_code?: string; name: string; designation?: string; phone?: string; status?: string }>;
  users: Array<{ id: number; name: string; username: string; role_name?: string; location?: string; status: number }>;
  branches: Array<{ id: number; name: string; code?: string; type?: string; status?: number }>;
  audit_logs: Array<{ id: number; action: string; module: string; details: string; created_at: string; username?: string }>;
}

export function AdminPage({ initialTab = 'users' }: { initialTab?: AdminTab }) {
  const [tab, setTab] = useState<AdminTab>(initialTab);

  const { data, isLoading } = useQuery({
    queryKey: ['admin', 'overview'],
    queryFn: () => api.get<{ ok: boolean; data: AdminOverview }>('/api/v1/admin/overview'),
  });

  const d = data?.data;

  return (
    <div className="space-y-4">
      <div className="flex flex-wrap gap-2">
        {(
          [
            ['users', `Users (${d?.users.length ?? 0})`],
            ['employees', `Employees (${d?.employees.length ?? 0})`],
            ['branches', `Branches (${d?.branches.length ?? 0})`],
            ['audit', `Audit Logs (${d?.audit_logs.length ?? 0})`],
          ] as Array<[AdminTab, string]>
        ).map(([id, label]) => (
          <button
            key={id}
            onClick={() => setTab(id)}
            className={`px-3.5 py-2 rounded-lg text-xs font-bold cursor-pointer ${
              tab === id
                ? 'bg-[#8a4b18] text-white'
                : 'bg-white dark:bg-gray-800 border border-[#e6e8ee] dark:border-gray-700'
            }`}
          >
            {label}
          </button>
        ))}
      </div>

      <div className="bg-white dark:bg-gray-800 rounded-xl border border-[#e6e8ee] dark:border-gray-700 overflow-hidden shadow-xs">
        <div className="overflow-x-auto">
          {isLoading ? (
            <div className="p-10 text-center text-gray-400 text-sm">Loading...</div>
          ) : tab === 'users' ? (
            <table className="w-full text-sm">
              <thead className="bg-gray-50 dark:bg-gray-700/50 text-xs text-gray-500 uppercase">
                <tr>
                  <th className="text-center px-3 py-3 text-[11px] uppercase tracking-wide font-semibold text-gray-500 dark:text-gray-400 w-12">S.No</th>
                  <th className="text-left px-4 py-3 font-semibold">Name</th>
                  <th className="text-left px-4 py-3 font-semibold">Username</th>
                  <th className="text-left px-4 py-3 font-semibold">Role</th>
                  <th className="text-left px-4 py-3 font-semibold">Location</th>
                  <th className="text-center px-4 py-3 font-semibold">Status</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-[#e6e8ee] dark:divide-gray-700">
                {(d?.users ?? []).map((u, idx) => (
                  <tr key={u.id}>
                    <td className="px-3 py-2.5 text-center text-xs font-semibold text-gray-500 dark:text-gray-400 tabular-nums whitespace-nowrap">{idx + 1}</td>
                    <td className="px-4 py-2.5 font-semibold">{u.name}</td>
                    <td className="px-4 py-2.5 font-mono text-xs">{u.username}</td>
                    <td className="px-4 py-2.5 text-xs">{u.role_name || '—'}</td>
                    <td className="px-4 py-2.5 text-xs">{u.location || 'Hub'}</td>
                    <td className="px-4 py-2.5 text-center">
                      <span className={`px-2 py-0.5 rounded-full text-[11px] font-semibold ${Number(u.status) === 1 ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-900/40 dark:text-emerald-300' : 'bg-gray-200 text-gray-600'}`}>
                        {Number(u.status) === 1 ? 'Active' : 'Inactive'}
                      </span>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          ) : tab === 'employees' ? (
            <table className="w-full text-sm">
              <thead className="bg-gray-50 dark:bg-gray-700/50 text-xs text-gray-500 uppercase">
                <tr>
                  <th className="text-center px-3 py-3 text-[11px] uppercase tracking-wide font-semibold text-gray-500 dark:text-gray-400 w-12">S.No</th>
                  <th className="text-left px-4 py-3 font-semibold">Code</th>
                  <th className="text-left px-4 py-3 font-semibold">Name</th>
                  <th className="text-left px-4 py-3 font-semibold">Designation</th>
                  <th className="text-left px-4 py-3 font-semibold">Phone</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-[#e6e8ee] dark:divide-gray-700">
                {(d?.employees ?? []).length === 0 ? (
                  <tr>
                    <td colSpan={5} className="px-4 py-8 text-center text-gray-400">
                      <Users className="w-7 h-7 mx-auto mb-1 opacity-40" /> No employees recorded yet.
                    </td>
                  </tr>
                ) : (
                  d!.employees.map((e, idx) => (
                    <tr key={e.id}>
                      <td className="px-3 py-2.5 text-center text-xs font-semibold text-gray-500 dark:text-gray-400 tabular-nums whitespace-nowrap">{idx + 1}</td>
                      <td className="px-4 py-2.5 font-mono text-xs">{e.employee_code || '—'}</td>
                      <td className="px-4 py-2.5 font-semibold">{e.name}</td>
                      <td className="px-4 py-2.5 text-xs">{e.designation || '—'}</td>
                      <td className="px-4 py-2.5 text-xs">{e.phone || '—'}</td>
                    </tr>
                  ))
                )}
              </tbody>
            </table>
          ) : tab === 'branches' ? (
            <table className="w-full text-sm">
              <thead className="bg-gray-50 dark:bg-gray-700/50 text-xs text-gray-500 uppercase">
                <tr>
                  <th className="text-center px-3 py-3 text-[11px] uppercase tracking-wide font-semibold text-gray-500 dark:text-gray-400 w-12">S.No</th>
                  <th className="text-left px-4 py-3 font-semibold">Branch / Location</th>
                  <th className="text-left px-4 py-3 font-semibold">Code</th>
                  <th className="text-left px-4 py-3 font-semibold">Type</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-[#e6e8ee] dark:divide-gray-700">
                {(d?.branches ?? []).length === 0 ? (
                  <tr>
                    <td colSpan={4} className="px-4 py-8 text-center text-gray-400">
                      <Building2 className="w-7 h-7 mx-auto mb-1 opacity-40" /> No branch locations found.
                    </td>
                  </tr>
                ) : (
                  d!.branches.map((b, idx) => (
                    <tr key={b.id}>
                      <td className="px-3 py-2.5 text-center text-xs font-semibold text-gray-500 dark:text-gray-400 tabular-nums whitespace-nowrap">{idx + 1}</td>
                      <td className="px-4 py-2.5 font-semibold">{b.name}</td>
                      <td className="px-4 py-2.5 font-mono text-xs">{b.code || '—'}</td>
                      <td className="px-4 py-2.5 capitalize text-xs">{b.type || 'branch'}</td>
                    </tr>
                  ))
                )}
              </tbody>
            </table>
          ) : (
            <table className="w-full text-xs">
              <thead className="bg-gray-50 dark:bg-gray-700/50 text-gray-500 uppercase">
                <tr>
                  <th className="text-center px-3 py-3 text-[11px] uppercase tracking-wide font-semibold text-gray-500 dark:text-gray-400 w-12">S.No</th>
                  <th className="text-left px-4 py-3 font-semibold">Time</th>
                  <th className="text-left px-4 py-3 font-semibold">Module</th>
                  <th className="text-left px-4 py-3 font-semibold">Action</th>
                  <th className="text-left px-4 py-3 font-semibold">Details</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-[#e6e8ee] dark:divide-gray-700">
                {(d?.audit_logs ?? []).length === 0 ? (
                  <tr>
                    <td colSpan={5} className="px-4 py-8 text-center text-gray-400">
                      <ShieldCheck className="w-7 h-7 mx-auto mb-1 opacity-40" /> No audit logs.
                    </td>
                  </tr>
                ) : (
                  d!.audit_logs.map((a, idx) => (
                    <tr key={a.id}>
                      <td className="px-3 py-2 text-center text-xs font-semibold text-gray-500 dark:text-gray-400 tabular-nums whitespace-nowrap">{idx + 1}</td>
                      <td className="px-4 py-2 text-gray-500 whitespace-nowrap">{a.created_at}</td>
                      <td className="px-4 py-2 font-semibold capitalize">{a.module}</td>
                      <td className="px-4 py-2 font-mono">{a.action}</td>
                      <td className="px-4 py-2 text-gray-700 dark:text-gray-300">{a.details}</td>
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
