import { createContext, useCallback, useContext, useEffect, useMemo, useState, type ReactNode } from 'react';
import { ApiError, request, tokenStore } from './api';

export type AdminUser = { id: string; name: string; email: string; roles: string[] };

type AuthCtx = {
  user: AdminUser | null;
  login: (email: string, password: string) => Promise<void>;
  logout: () => Promise<void>;
};

const USER_KEY = 'nexora_admin_user';
const Ctx = createContext<AuthCtx | null>(null);

function bacaUser(): AdminUser | null {
  try {
    const s = localStorage.getItem(USER_KEY);
    return s ? (JSON.parse(s) as AdminUser) : null;
  } catch {
    return null;
  }
}

function simpanUser(u: AdminUser | null): void {
  try {
    if (u) localStorage.setItem(USER_KEY, JSON.stringify(u));
    else localStorage.removeItem(USER_KEY);
  } catch {
    /* abaikan */
  }
}

export function AuthProvider({ children }: { children: ReactNode }) {
  const [user, setUser] = useState<AdminUser | null>(() => (tokenStore.get() ? bacaUser() : null));

  useEffect(() => {
    const onUnauthorized = () => {
      simpanUser(null);
      setUser(null);
    };
    window.addEventListener('nexora-unauthorized', onUnauthorized);
    return () => window.removeEventListener('nexora-unauthorized', onUnauthorized);
  }, []);

  const login = useCallback(async (email: string, password: string) => {
    const json = await request('POST', '/auth/login', {
      body: { email: email.trim(), password, device_name: 'web-admin' },
    });
    const token = json.data.token as string;
    const u = json.data.user as AdminUser;
    const roles = Array.isArray(u.roles) ? u.roles : [];
    tokenStore.set(token);
    if (!roles.includes('admin') && !roles.includes('super_admin')) {
      try {
        await request('POST', '/auth/logout');
      } catch {
        /* abaikan */
      }
      tokenStore.clear();
      throw new ApiError('Akun ini bukan admin. Gunakan aplikasi Nexora.', 403);
    }
    const bersih: AdminUser = { id: u.id, name: u.name, email: u.email, roles };
    simpanUser(bersih);
    setUser(bersih);
  }, []);

  const logout = useCallback(async () => {
    try {
      await request('POST', '/auth/logout');
    } catch {
      /* tetap keluar walau gagal */
    }
    tokenStore.clear();
    simpanUser(null);
    setUser(null);
  }, []);

  const nilai = useMemo(() => ({ user, login, logout }), [user, login, logout]);
  return <Ctx.Provider value={nilai}>{children}</Ctx.Provider>;
}

export function useAuth(): AuthCtx {
  const c = useContext(Ctx);
  if (!c) throw new Error('useAuth harus di dalam AuthProvider');
  return c;
}