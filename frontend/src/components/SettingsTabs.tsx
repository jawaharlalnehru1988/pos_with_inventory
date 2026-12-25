import React from 'react';
import { Link } from 'react-router-dom';
import {
  Barcode,
  Calendar,
  CalendarClock,
  CreditCard,
  FileText,
  Mail,
  MessageCircle,
  Percent,
  Printer,
  Sparkles,
  Star,
  Store,
} from 'lucide-react';

export type SettingsTabKey =
  | 'shop'
  | 'financial-year'
  | 'email'
  | 'invoice'
  | 'gst'
  | 'barcode'
  | 'best-before'
  | 'rewards'
  | 'printer'
  | 'payment-methods'
  | 'ai'
  | 'whatsapp';

const TABS: Array<{ key: SettingsTabKey; label: string; to: string; icon: React.ComponentType<{ className?: string }> }> = [
  { key: 'shop', label: 'Shop Profile', to: '/settings/shop', icon: Store },
  { key: 'financial-year', label: 'Financial Year', to: '/settings/financial-year', icon: Calendar },
  { key: 'email', label: 'Email Settings', to: '/settings/email', icon: Mail },
  { key: 'invoice', label: 'Invoice Settings', to: '/settings/invoice', icon: FileText },
  { key: 'gst', label: 'GST Settings', to: '/settings/gst', icon: Percent },
  { key: 'barcode', label: 'Barcode Settings', to: '/settings/barcode', icon: Barcode },
  { key: 'best-before', label: 'Best Before Alerts', to: '/settings/best-before', icon: CalendarClock },
  { key: 'rewards', label: 'Reward Points', to: '/settings/rewards', icon: Star },
  { key: 'printer', label: 'Printer Settings', to: '/settings/printer', icon: Printer },
  { key: 'payment-methods', label: 'Payment Methods', to: '/settings/payment-methods', icon: CreditCard },
  { key: 'ai', label: 'AI Bill Reader', to: '/settings/ai', icon: Sparkles },
  { key: 'whatsapp', label: 'WhatsApp Cloud API', to: '/whatsapp/settings', icon: MessageCircle },
];

export function SettingsTabs({ active }: { active: SettingsTabKey }) {
  return (
    <div className="border-b border-[#e6e8ee] dark:border-gray-700 flex flex-wrap gap-1">
      {TABS.map((t) => {
        const Icon = t.icon;
        const isActive = active === t.key;
        return (
          <Link
            key={t.key}
            to={t.to}
            className={`inline-flex items-center gap-1.5 px-3 py-2 text-xs font-semibold rounded-t-lg border-x border-t -mb-px transition-colors ${
              isActive
                ? 'bg-white dark:bg-gray-800 border-[#e6e8ee] dark:border-gray-700 text-[#0d6efd]'
                : 'border-transparent text-gray-600 dark:text-gray-400 hover:text-gray-900 dark:hover:text-white'
            }`}
          >
            <Icon className="w-3.5 h-3.5 shrink-0" />
            <span>{t.label}</span>
          </Link>
        );
      })}
    </div>
  );
}
