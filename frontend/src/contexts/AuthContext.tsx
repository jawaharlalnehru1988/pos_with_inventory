import React, { createContext, useContext, useEffect, useState } from 'react';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { api, setCsrfToken } from '@/lib/api';

export interface AuthUser {
  id: number;
  name: string;
  username: string;
  role_id: number;
  role_name: string;
  is_hub: boolean;
  location_name: string;
  support_branch: Record<string, unknown> | null;
}

export interface AuthBootstrap {
  ok: boolean;
  installed: boolean;
  authenticated: boolean;
  csrf_token: string;
  user?: AuthUser;
  permissions?: string[];
  shop?: {
    shop_name?: string;
    gstin?: string;
    phone?: string;
    address?: string;
    logo_path?: string | null;
  };
  alerts?: {
    low_stock: number;
    negative_stock: number;
    best_before: number;
    total: number;
    credit_sales: number;
  };
  retail_hike_percent?: number;
}

interface AuthContextValue {
  loading: boolean;
  authenticated: boolean;
  user: AuthUser | null;
  permissions: string[];
  shop: AuthBootstrap['shop'];
  alerts: AuthBootstrap['alerts'];
  retailHikePercent: number;
  theme: 'light' | 'dark';
  toggleTheme: () => void;
  hasPermission: (perm: string) => boolean;
  login: (username: string, password: string) => Promise<void>;
  logout: () => Promise<void>;
  refreshAuth: () => Promise<void>;
}

const AuthContext = createContext<AuthContextValue | null>(null);

export function AuthProvider({ children }: { children: React.ReactNode }) {
  const queryClient = useQueryClient();
  const [theme, setTheme] = useState<'light' | 'dark'>(() => {
    const saved = localStorage.getItem('dfp_theme');
    return saved === 'dark' ? 'dark' : 'light';
  });

  useEffect(() => {
    const root = document.documentElement;
    if (theme === 'dark') {
      root.classList.add('dark');
    } else {
      root.classList.remove('dark');
    }
    localStorage.setItem('dfp_theme', theme);
  }, [theme]);

  const { data, isLoading, refetch } = useQuery<AuthBootstrap>({
    queryKey: ['auth', 'me'],
    queryFn: async () => {
      const res = await api.get<AuthBootstrap>('/api/v1/auth/me');
      if (res.csrf_token) setCsrfToken(res.csrf_token);
      return res;
    },
    staleTime: 30_000,
    retry: false,
  });

  const permissions = data?.permissions ?? [];

  const login = async (username: string, password: string) => {
    await api.post('/api/v1/auth/login', { username, password });
    await queryClient.invalidateQueries({ queryKey: ['auth', 'me'] });
    await refetch();
  };

  const logout = async () => {
    await api.post('/api/v1/auth/logout');
    queryClient.clear();
    await refetch();
  };

  const hasPermission = (perm: string) => permissions.includes(perm);

  const toggleTheme = () => setTheme((prev) => (prev === 'dark' ? 'light' : 'dark'));

  const refreshAuth = async () => {
    await refetch();
  };

  return (
    <AuthContext.Provider
      value={{
        loading: isLoading,
        authenticated: Boolean(data?.authenticated),
        user: data?.user ?? null,
        permissions,
        shop: data?.shop,
        alerts: data?.alerts,
        retailHikePercent: data?.retail_hike_percent ?? 25,
        theme,
        toggleTheme,
        hasPermission,
        login,
        logout,
        refreshAuth,
      }}
    >
      {children}
    </AuthContext.Provider>
  );
}

export function useAuth() {
  const ctx = useContext(AuthContext);
  if (!ctx) throw new Error('useAuth must be used inside AuthProvider');
  return ctx;
}
