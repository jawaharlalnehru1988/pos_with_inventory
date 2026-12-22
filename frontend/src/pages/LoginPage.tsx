import React, { useEffect, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { Eye, EyeOff, Lock, LogIn, Sprout, User } from 'lucide-react';
import { useAuth } from '@/contexts/AuthContext';
import { ApiError } from '@/lib/api';

const LEGACY_ORIGIN = import.meta.env.DEV ? 'http://localhost:8088' : '';

export function LoginPage() {
  const { login, shop } = useAuth();
  const navigate = useNavigate();
  const [username, setUsername] = useState('');
  const [password, setPassword] = useState('');
  const [showPassword, setShowPassword] = useState(false);
  const [logoBroken, setLogoBroken] = useState(false);
  const [error, setError] = useState('');
  const [submitting, setSubmitting] = useState(false);

  useEffect(() => {
    setLogoBroken(false);
  }, [shop?.logo_path]);

  const rawLogoPath = (shop?.logo_path ?? '').trim().replace(/^\/+/, '');
  const shopLogoUrl = rawLogoPath
    ? /^https?:\/\//i.test(rawLogoPath)
      ? rawLogoPath
      : rawLogoPath.startsWith('assets/')
      ? `${LEGACY_ORIGIN}/${rawLogoPath}`
      : `${LEGACY_ORIGIN}/assets/${rawLogoPath}`
    : '';

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    setError('');
    setSubmitting(true);
    try {
      await login(username.trim(), password);
      navigate('/dashboard', { replace: true });
    } catch (err) {
      setError(err instanceof ApiError ? err.message : 'Login failed. Please try again.');
    } finally {
      setSubmitting(false);
    }
  };

  return (
    <div className="min-h-screen flex items-center justify-center p-4 bg-gradient-to-br from-[#4b260d] via-[#693813] to-[#2a1508]">
      <div className="w-full max-w-md bg-white dark:bg-gray-800 rounded-2xl shadow-2xl p-7 sm:p-8 border border-white/10">
        <div className="flex items-center gap-3.5 mb-6">
          {shopLogoUrl && !logoBroken ? (
            <div className="w-12 h-12 rounded-xl bg-white p-1 flex items-center justify-center shadow-md shrink-0 overflow-hidden border border-gray-100">
              <img
                src={shopLogoUrl}
                alt={shop?.shop_name || 'Shop logo'}
                onError={() => setLogoBroken(true)}
                className="w-full h-full object-contain"
              />
            </div>
          ) : (
            <div className="w-12 h-12 rounded-xl brand-mark-gradient text-[#3b1f0a] flex items-center justify-center shadow-md shrink-0">
              <Sprout className="w-6 h-6" />
            </div>
          )}
          <div>
            <h1 className="text-lg font-extrabold text-[#4b260d] dark:text-[#f6d365] leading-tight">
              {shop?.shop_name || 'Sri Raani Dry Fruits Traders'}
            </h1>
            <p className="text-[11px] uppercase tracking-wider text-gray-500 dark:text-gray-400">
              Local Business Management System
            </p>
          </div>
        </div>

        <h2 className="text-xl font-bold text-gray-900 dark:text-white mb-4">Staff login</h2>

        {error && (
          <div className="mb-4 px-3.5 py-2.5 rounded-lg bg-red-50 dark:bg-red-900/30 border border-red-200 dark:border-red-800 text-red-700 dark:text-red-300 text-sm">
            {error}
          </div>
        )}

        <form onSubmit={handleSubmit} className="space-y-4">
          <div>
            <label className="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">
              Username
            </label>
            <div className="relative">
              <User className="w-4 h-4 text-gray-400 absolute left-3 top-1/2 -translate-y-1/2" />
              <input
                type="text"
                required
                autoFocus
                value={username}
                onChange={(e) => setUsername(e.target.value)}
                className="w-full pl-9 pr-3 py-2.5 rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-white text-sm focus:outline-none focus:ring-2 focus:ring-[#c47a2c] focus:border-[#8a4b18]"
                placeholder="Enter username"
              />
            </div>
          </div>

          <div>
            <label className="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">
              Password
            </label>
            <div className="relative">
              <Lock className="w-4 h-4 text-gray-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" />
              <input
                type={showPassword ? 'text' : 'password'}
                required
                value={password}
                onChange={(e) => setPassword(e.target.value)}
                className="w-full pl-9 pr-10 py-2.5 rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-white text-sm focus:outline-none focus:ring-2 focus:ring-[#c47a2c] focus:border-[#8a4b18]"
                placeholder="Enter password"
              />
              <button
                type="button"
                onClick={() => setShowPassword((prev) => !prev)}
                aria-label={showPassword ? 'Hide password' : 'Show password'}
                title={showPassword ? 'Hide password' : 'Show password'}
                className="absolute right-2.5 top-1/2 -translate-y-1/2 p-1 text-gray-400 hover:text-gray-600 dark:hover:text-gray-200 cursor-pointer"
              >
                {showPassword ? <EyeOff className="w-4 h-4" /> : <Eye className="w-4 h-4" />}
              </button>
            </div>
          </div>

          <button
            type="submit"
            disabled={submitting}
            className="w-full py-2.5 px-4 rounded-lg bg-[#8a4b18] hover:bg-[#693813] disabled:opacity-60 text-white font-semibold text-sm flex items-center justify-center gap-2 shadow-sm transition-colors cursor-pointer"
          >
            <LogIn className="w-4 h-4" />
            {submitting ? 'Signing in...' : 'Log in'}
          </button>
        </form>
      </div>
    </div>
  );
}
