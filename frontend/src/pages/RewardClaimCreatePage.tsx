import React, { useMemo, useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Link, useNavigate } from 'react-router-dom';
import { ArrowLeft, Send } from 'lucide-react';
import { api, ApiError } from '@/lib/api';

function rsMoney(value: number | string | null | undefined): string {
  const num = Number(value ?? 0);
  if (!Number.isFinite(num)) return 'Rs 0.00';
  return 'Rs ' + num.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

export function RewardClaimCreatePage() {
  const qc = useQueryClient();
  const navigate = useNavigate();

  const [customerId, setCustomerId] = useState('0');
  const [points, setPoints] = useState('1');
  const [claimDate, setClaimDate] = useState(new Date().toISOString().slice(0, 10));
  const [notes, setNotes] = useState('');
  const [error, setError] = useState('');

  const { data } = useQuery({
    queryKey: ['reward-claims', ''],
    queryFn: () =>
      api.get<{
        ok: boolean;
        data: {
          customers: Array<{ id: number; name: string; phone?: string | null; reward_points: number }>;
          settings: { rate?: number | string; value?: number | string; expiry_days?: number | string };
        };
      }>('/api/v1/reward-claims'),
  });

  const customers = data?.data.customers ?? [];
  const settings = data?.data.settings ?? {};
  const selectedCustomer = useMemo(
    () => customers.find((c) => String(c.id) === customerId) ?? null,
    [customers, customerId]
  );
  const availablePoints = selectedCustomer ? Number(selectedCustomer.reward_points || 0) : 0;

  const saveMut = useMutation({
    mutationFn: () =>
      api.post<{ ok: boolean; message: string; id: number }>('/api/v1/reward-claims', {
        customer_id: Number(customerId),
        points,
        claim_date: claimDate,
        notes,
      }),
    onSuccess: () => {
      void qc.invalidateQueries({ queryKey: ['reward-claims'] });
      void qc.invalidateQueries({ queryKey: ['customers'] });
      navigate('/reward-claims');
    },
    onError: (e) => setError(e instanceof ApiError ? e.message : 'Reward claim could not be saved.'),
  });

  return (
    <div className="space-y-4">
      {/* Header Row (1:1 with resources/views/reward_claims/form.php) */}
      <div className="flex flex-wrap items-center justify-between gap-2">
        <div>
          <h4 className="text-xl font-bold text-gray-900 dark:text-white leading-tight">New Reward Claim</h4>
          <div className="text-xs text-gray-500 dark:text-gray-400">
            Claims are submitted for Manager or Administrator approval.
          </div>
        </div>
        <Link
          to="/reward-claims"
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

      <form
        onSubmit={(e) => {
          e.preventDefault();
          setError('');
          saveMut.mutate();
        }}
        className="space-y-4"
      >
        <div className="grid grid-cols-1 lg:grid-cols-12 gap-4 items-start">
          {/* Left 7 columns: Claim details */}
          <div className="lg:col-span-7">
            <div className="bg-white dark:bg-gray-800 rounded-[14px] border border-[#e6e8ee] dark:border-gray-700 shadow-[0_8px_24px_rgba(15,23,42,0.07)] overflow-hidden">
              <div className="px-4 py-3 border-b border-[#e6e8ee] dark:border-gray-700">
                <h6 className="text-sm font-bold text-gray-900 dark:text-white">Claim details</h6>
              </div>
              <div className="p-4 space-y-3 text-sm">
                <div>
                  <label className="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">
                    Customer <span className="text-red-600">*</span>
                  </label>
                  <select
                    required
                    value={customerId}
                    onChange={(e) => setCustomerId(e.target.value)}
                    className="w-full h-9 px-3 text-sm rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
                  >
                    <option value="0">Select customer</option>
                    {customers.map((c) => (
                      <option key={c.id} value={String(c.id)}>
                        {c.name}
                        {c.phone ? ` - ${c.phone}` : ''} ({Number(c.reward_points || 0)} pts)
                      </option>
                    ))}
                  </select>
                  <div className="text-xs text-gray-500 dark:text-gray-400 mt-1">
                    {selectedCustomer
                      ? `Eligible points: ${availablePoints}`
                      : 'Eligible points appear beside each customer.'}
                  </div>
                </div>

                <div className="grid grid-cols-1 md:grid-cols-2 gap-3">
                  <div>
                    <label className="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">
                      Points to claim <span className="text-red-600">*</span>
                    </label>
                    <input
                      type="number"
                      step="1"
                      min="1"
                      max={Math.max(1, availablePoints)}
                      required
                      value={points}
                      onChange={(e) => setPoints(e.target.value)}
                      className="w-full h-9 px-3 text-sm rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
                    />
                  </div>
                  <div>
                    <label className="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">
                      Claim date
                    </label>
                    <input
                      type="date"
                      required
                      value={claimDate}
                      onChange={(e) => setClaimDate(e.target.value)}
                      className="w-full h-9 px-2.5 text-sm rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
                    />
                  </div>
                </div>

                <div>
                  <label className="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">
                    Notes
                  </label>
                  <textarea
                    rows={3}
                    maxLength={500}
                    value={notes}
                    onChange={(e) => setNotes(e.target.value)}
                    placeholder="Optional note for the approver"
                    className="w-full p-2.5 text-sm rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
                  />
                </div>
              </div>
            </div>
          </div>

          {/* Right 5 columns: Rule summary */}
          <div className="lg:col-span-5">
            <div className="bg-white dark:bg-gray-800 rounded-[14px] border border-[#e6e8ee] dark:border-gray-700 shadow-[0_8px_24px_rgba(15,23,42,0.07)] overflow-hidden">
              <div className="px-4 py-3 border-b border-[#e6e8ee] dark:border-gray-700">
                <h6 className="text-sm font-bold text-gray-900 dark:text-white">Rule summary</h6>
              </div>
              <div className="p-4 text-xs text-gray-500 dark:text-gray-400 space-y-2">
                <div className="flex justify-between">
                  <span>Rupees per point</span>
                  <strong className="text-gray-900 dark:text-white">{String(settings.rate ?? '100')}</strong>
                </div>
                <div className="flex justify-between">
                  <span>Value per point</span>
                  <strong className="text-gray-900 dark:text-white">{rsMoney(settings.value ?? 0)}</strong>
                </div>
                <div className="flex justify-between">
                  <span>Points expire after</span>
                  <strong className="text-gray-900 dark:text-white">{Number(settings.expiry_days ?? 365)} days</strong>
                </div>
                <hr className="border-[#e6e8ee] dark:border-gray-700 my-2" />
                <ul className="list-disc pl-4 space-y-1">
                  <li>Only unexpired, unclaimed points can be requested.</li>
                  <li>Pending claims reserve their points until approved or rejected.</li>
                  <li>Approval is restricted to Manager and Administrator.</li>
                </ul>
              </div>
            </div>
          </div>
        </div>

        {/* Bottom Submit Card */}
        <div className="bg-white dark:bg-gray-800 rounded-[14px] border border-[#e6e8ee] dark:border-gray-700 shadow-[0_8px_24px_rgba(15,23,42,0.07)] px-4 py-3">
          <button
            type="submit"
            disabled={saveMut.isPending}
            className="inline-flex items-center gap-1.5 px-4 py-2 rounded-md bg-[#0d6efd] hover:bg-[#0b5ed7] disabled:opacity-60 text-white text-sm font-semibold cursor-pointer"
          >
            <Send className="w-4 h-4" />
            {saveMut.isPending ? 'Submitting...' : 'Submit Claim'}
          </button>
        </div>
      </form>
    </div>
  );
}
