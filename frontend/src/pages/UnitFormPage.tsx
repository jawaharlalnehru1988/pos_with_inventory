import React, { useEffect, useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Link, useNavigate, useParams } from 'react-router-dom';
import { ArrowLeft, Save } from 'lucide-react';
import { api, ApiError } from '@/lib/api';

interface UnitItem {
  id: number;
  name: string;
  symbol: string;
  conversion_to_base: number | string;
  description?: string | null;
  status: number;
}

export function UnitFormPage() {
  const qc = useQueryClient();
  const navigate = useNavigate();
  const { id } = useParams<{ id: string }>();
  const editId = id ? Number(id) : 0;
  const isEdit = editId > 0;

  const [name, setName] = useState('');
  const [symbol, setSymbol] = useState('');
  const [conversionToBase, setConversionToBase] = useState('1');
  const [description, setDescription] = useState('');
  const [status, setStatus] = useState('1');
  const [loadedEditId, setLoadedEditId] = useState(0);
  const [error, setError] = useState('');

  const { data } = useQuery({
    queryKey: ['master-data'],
    queryFn: () =>
      api.get<{
        ok: boolean;
        data: { units: UnitItem[] };
      }>('/api/v1/master-data'),
    enabled: isEdit,
  });

  const units = data?.data.units ?? [];

  useEffect(() => {
    if (!isEdit || units.length === 0 || loadedEditId === editId) return;
    const found = units.find((u) => u.id === editId);
    if (!found) return;
    setName(found.name ?? '');
    setSymbol(found.symbol ?? '');
    setConversionToBase(String(found.conversion_to_base ?? '1'));
    setDescription(found.description ?? '');
    setStatus(String(found.status ?? 1));
    setLoadedEditId(editId);
  }, [isEdit, editId, units, loadedEditId]);

  const saveMut = useMutation({
    mutationFn: () => {
      const url = isEdit ? `/api/v1/units/${editId}` : '/api/v1/units';
      return api.post<{ ok: boolean; message: string }>(url, {
        name,
        symbol,
        conversion_to_base: Number(conversionToBase || 1),
        description,
        status: Number(status),
      });
    },
    onSuccess: () => {
      void qc.invalidateQueries({ queryKey: ['master-data'] });
      void qc.invalidateQueries({ queryKey: ['products'] });
      navigate('/units');
    },
    onError: (e) => setError(e instanceof ApiError ? e.message : 'Unit could not be saved.'),
  });

  return (
    <div className="space-y-4">
      {/* Header Row (1:1 with resources/views/units/form.php) */}
      <div className="flex flex-wrap items-center justify-between gap-2">
        <h4 className="text-xl font-bold text-gray-900 dark:text-white leading-tight">
          {isEdit ? 'Edit Unit' : 'New Unit'}
        </h4>
        <Link
          to="/units"
          className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 hover:bg-gray-50 dark:hover:bg-gray-700 text-xs font-medium text-gray-700 dark:text-gray-200"
        >
          <ArrowLeft className="w-3.5 h-3.5" /> Back
        </Link>
      </div>

      {error && (
        <div className="p-3 rounded-lg bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-800 text-red-700 dark:text-red-300 text-xs">
          {error}
        </div>
      )}

      <div className="bg-white dark:bg-gray-800 rounded-[14px] border border-[#e6e8ee] dark:border-gray-700 shadow-[0_8px_24px_rgba(15,23,42,0.07)] overflow-hidden">
        <form
          onSubmit={(e) => {
            e.preventDefault();
            setError('');
            saveMut.mutate();
          }}
        >
          <div className="p-5">
            <div className="grid grid-cols-1 md:grid-cols-12 gap-4 text-sm">
              <div className="md:col-span-4">
                <label className="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">
                  Unit name <span className="text-red-600">*</span>
                </label>
                <input
                  type="text"
                  required
                  maxLength={60}
                  placeholder="500 Gram"
                  value={name}
                  onChange={(e) => setName(e.target.value)}
                  className="w-full h-9 px-3 text-sm rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
                />
              </div>

              <div className="md:col-span-4">
                <label className="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">
                  Symbol <span className="text-red-600">*</span>
                </label>
                <input
                  type="text"
                  required
                  maxLength={20}
                  placeholder="500g"
                  value={symbol}
                  onChange={(e) => setSymbol(e.target.value)}
                  className="w-full h-9 px-3 text-sm rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
                />
              </div>

              <div className="md:col-span-4">
                <label className="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">
                  Conversion to base <span className="text-red-600">*</span>
                </label>
                <input
                  type="number"
                  step="0.000001"
                  min="0.000001"
                  required
                  value={conversionToBase}
                  onChange={(e) => setConversionToBase(e.target.value)}
                  className="w-full h-9 px-3 text-sm rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
                />
              </div>

              <div className="md:col-span-8">
                <label className="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">
                  Description
                </label>
                <input
                  type="text"
                  maxLength={255}
                  value={description}
                  onChange={(e) => setDescription(e.target.value)}
                  className="w-full h-9 px-3 text-sm rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
                />
              </div>

              <div className="md:col-span-4">
                <label className="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">
                  Status
                </label>
                <select
                  value={status}
                  onChange={(e) => setStatus(e.target.value)}
                  className="w-full h-9 px-3 text-sm rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
                >
                  <option value="1">Active</option>
                  <option value="0">Inactive</option>
                </select>
              </div>
            </div>
          </div>

          <div className="px-5 py-3 border-t border-[#e6e8ee] dark:border-gray-700 bg-gray-50/40 dark:bg-gray-800/50">
            <button
              type="submit"
              disabled={saveMut.isPending}
              className="inline-flex items-center gap-1.5 px-4 py-2 rounded-md bg-[#0d6efd] hover:bg-[#0b5ed7] disabled:opacity-60 text-white text-sm font-semibold cursor-pointer"
            >
              <Save className="w-4 h-4" />
              {saveMut.isPending ? 'Saving...' : isEdit ? 'Update Unit' : 'Save Unit'}
            </button>
          </div>
        </form>
      </div>
    </div>
  );
}
