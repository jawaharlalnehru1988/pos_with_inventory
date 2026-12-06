import React, { useMemo, useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Link, useNavigate, useSearchParams } from 'react-router-dom';
import { ArrowLeft, IndianRupee } from 'lucide-react';
import { api, ApiError } from '@/lib/api';

function rsMoney(value: number | string | null | undefined): string {
  const num = Number(value ?? 0);
  if (!Number.isFinite(num)) return 'Rs 0.00';
  return 'Rs ' + num.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

export function SupplierPaymentCreatePage() {
  const qc = useQueryClient();
  const navigate = useNavigate();
  const [searchParams] = useSearchParams();

  const [purchaseId, setPurchaseId] = useState(searchParams.get('purchase_id') || '');
  const [paymentDate, setPaymentDate] = useState(new Date().toISOString().slice(0, 10));
  const [paymentMethod, setPaymentMethod] = useState('cash');
  const [amount, setAmount] = useState('0');
  const [accountId, setAccountId] = useState(searchParams.get('account_id') || '0');
  const [referenceNo, setReferenceNo] = useState('');
  const [error, setError] = useState('');

  const { data } = useQuery({
    queryKey: ['supplier-payments'],
    queryFn: () =>
      api.get<{
        ok: boolean;
        data: {
          purchases: Array<{
            id: number;
            purchase_no: string;
            total: number;
            balance: number;
            supplier_name?: string | null;
          }>;
          accounts: Array<{ id: number; name: string }>;
          methods: Array<{ code: string; name: string }>;
        };
      }>('/api/v1/supplier-payments'),
  });

  const purchases = data?.data.purchases ?? [];
  const accounts = data?.data.accounts ?? [];
  const methods = data?.data.methods ?? [{ code: 'cash', name: 'Cash' }];

  const selectedBalance = useMemo(() => {
    const p = purchases.find((x) => String(x.id) === purchaseId);
    return p ? Number(p.balance || 0) : 0;
  }, [purchases, purchaseId]);

  const saveMut = useMutation({
    mutationFn: () =>
      api.post<{ ok: boolean; message: string }>('/api/v1/supplier-payments', {
        purchase_id: Number(purchaseId),
        payment_date: paymentDate,
        payment_method: paymentMethod,
        amount,
        account_id: Number(accountId || 0),
        reference_no: referenceNo,
      }),
    onSuccess: () => {
      void qc.invalidateQueries({ queryKey: ['supplier-payments'] });
      void qc.invalidateQueries({ queryKey: ['purchases'] });
      void qc.invalidateQueries({ queryKey: ['suppliers'] });
      void qc.invalidateQueries({ queryKey: ['finance'] });
      navigate('/supplier-payments');
    },
    onError: (e) => setError(e instanceof ApiError ? e.message : 'Payment could not be saved.'),
  });

  return (
    <div className="space-y-4">
      {/* Header Row (1:1 with resources/views/supplier_payments/form.php) */}
      <div className="flex flex-wrap items-center justify-between gap-2">
        <div>
          <h4 className="text-xl font-bold text-gray-900 dark:text-white leading-tight">
            Record Supplier Payment
          </h4>
          <div className="text-xs text-gray-500 dark:text-gray-400">
            Payments reduce the outstanding bill balance and the supplier ledger balance.
          </div>
        </div>
        <Link
          to="/supplier-payments"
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
        className="grid grid-cols-1 lg:grid-cols-12 gap-4 items-start"
      >
        {/* Left 7 columns: Payment details */}
        <div className="lg:col-span-7">
          <div className="bg-white dark:bg-gray-800 rounded-[14px] border border-[#e6e8ee] dark:border-gray-700 shadow-[0_8px_24px_rgba(15,23,42,0.07)] overflow-hidden">
            <div className="px-4 py-3 border-b border-[#e6e8ee] dark:border-gray-700">
              <h6 className="text-sm font-bold text-gray-900 dark:text-white">Payment details</h6>
            </div>
            <div className="p-4 space-y-3 text-sm">
              <div>
                <label className="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">
                  Purchase bill
                </label>
                <select
                  required
                  value={purchaseId}
                  onChange={(e) => setPurchaseId(e.target.value)}
                  className="w-full h-9 px-3 text-sm rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
                >
                  <option value="">Select bill with outstanding balance</option>
                  {purchases.map((p) => (
                    <option key={p.id} value={String(p.id)}>
                      {p.purchase_no} · {p.supplier_name || 'Walk-in Supplier'} · Due {rsMoney(p.balance)}
                    </option>
                  ))}
                </select>
              </div>

              <div className="grid grid-cols-1 md:grid-cols-2 gap-3">
                <div>
                  <label className="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">
                    Payment date
                  </label>
                  <input
                    type="date"
                    required
                    value={paymentDate}
                    onChange={(e) => setPaymentDate(e.target.value)}
                    className="w-full h-9 px-2.5 text-sm rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
                  />
                </div>

                <div>
                  <label className="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">
                    Payment method
                  </label>
                  <select
                    value={paymentMethod}
                    onChange={(e) => setPaymentMethod(e.target.value)}
                    className="w-full h-9 px-3 text-sm rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
                  >
                    {methods.map((m) => (
                      <option key={m.code} value={m.code}>
                        {m.name}
                      </option>
                    ))}
                  </select>
                </div>
              </div>

              <div className="grid grid-cols-1 md:grid-cols-2 gap-3">
                <div>
                  <label className="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">
                    Amount
                  </label>
                  <input
                    type="number"
                    step="0.01"
                    min="0.01"
                    max={selectedBalance > 0 ? selectedBalance.toFixed(2) : undefined}
                    required
                    value={amount}
                    onChange={(e) => setAmount(e.target.value)}
                    className="w-full h-9 px-3 text-sm rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
                  />
                </div>

                <div>
                  <label className="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">
                    Account (optional)
                  </label>
                  <select
                    value={accountId}
                    onChange={(e) => setAccountId(e.target.value)}
                    className="w-full h-9 px-3 text-sm rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
                  >
                    <option value="0">No account</option>
                    {accounts.map((a) => (
                      <option key={a.id} value={String(a.id)}>
                        {a.name}
                      </option>
                    ))}
                  </select>
                </div>
              </div>

              <div>
                <label className="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">
                  Reference (optional)
                </label>
                <input
                  type="text"
                  maxLength={100}
                  value={referenceNo}
                  onChange={(e) => setReferenceNo(e.target.value)}
                  className="w-full h-9 px-3 text-sm rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
                />
              </div>
            </div>
          </div>
        </div>

        {/* Right 5 columns: Outstanding balance */}
        <div className="lg:col-span-5">
          <div className="bg-white dark:bg-gray-800 rounded-[14px] border border-[#e6e8ee] dark:border-gray-700 shadow-[0_8px_24px_rgba(15,23,42,0.07)] overflow-hidden">
            <div className="px-4 py-3 border-b border-[#e6e8ee] dark:border-gray-700">
              <h6 className="text-sm font-bold text-gray-900 dark:text-white">Outstanding balance</h6>
            </div>
            <div className="p-4 space-y-3">
              <div className="text-3xl font-bold text-gray-900 dark:text-white">
                Rs {selectedBalance.toFixed(2)}
              </div>
              <div className="text-xs text-gray-500 dark:text-gray-400">
                The amount cannot exceed the outstanding balance of the selected bill.
              </div>
              <button
                type="submit"
                disabled={saveMut.isPending}
                className="w-full py-2.5 px-4 rounded-md bg-[#0d6efd] hover:bg-[#0b5ed7] disabled:opacity-60 text-white text-sm font-semibold inline-flex items-center justify-center gap-1.5 cursor-pointer"
              >
                <IndianRupee className="w-4 h-4" />
                {saveMut.isPending ? 'Saving...' : 'Save Payment'}
              </button>
            </div>
          </div>
        </div>
      </form>
    </div>
  );
}
