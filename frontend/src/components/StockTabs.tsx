import React from 'react';
import { Link } from 'react-router-dom';

export type StockTabKey =
  | 'summary'
  | 'opening'
  | 'adjustments'
  | 'packing'
  | 'wastage'
  | 'transfers'
  | 'batches'
  | 'movements';

const TABS: Array<{ key: StockTabKey; label: string; to: string }> = [
  { key: 'summary', label: 'Summary', to: '/stock' },
  { key: 'opening', label: 'Opening', to: '/stock/opening' },
  { key: 'adjustments', label: 'Adjustments', to: '/stock/adjustments' },
  { key: 'packing', label: 'Packing', to: '/stock/packing' },
  { key: 'wastage', label: 'Wastage', to: '/stock/wastage' },
  { key: 'transfers', label: 'Transfers', to: '/stock/transfers' },
  { key: 'batches', label: 'Batches', to: '/stock/batches' },
  { key: 'movements', label: 'Movements', to: '/stock/movements' },
];

export function StockTabs({ active }: { active: StockTabKey }) {
  return (
    <nav aria-label="Stock sections" className="grid grid-cols-2 sm:grid-cols-4 lg:grid-cols-8 gap-1 text-sm">
      {TABS.map((t) => {
        const isActive = active === t.key;
        return (
          <Link
            key={t.key}
            to={t.to}
            className={`px-3 py-2 rounded-md font-medium text-center transition-colors ${
              isActive
                ? 'bg-[#0d6efd] text-white'
                : 'text-[#0d6efd] dark:text-blue-400 hover:bg-[#0d6efd]/10'
            }`}
          >
            {t.label}
          </Link>
        );
      })}
    </nav>
  );
}
