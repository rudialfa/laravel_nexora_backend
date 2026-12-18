import { createContext, useCallback, useContext, useEffect, useMemo, useState, type ReactNode } from 'react';
import { request, tokenStore } from './api';

export type Pengguna = {
  id: string;
  name: string;
  email: string;
  email_verified: boolean;
  phone: string | null;
  phone_verified?: boolean;
  birth_date?: string | null;
  gender?: string | null;
  avatar_url: string | null;
  roles: string[];
  created_at?: string | null;
};

export type DataDaftar = {
  name: string;
  email: string;
  phone: string;
  password: string;
  password_confirmation: string;
};

type Ctx = {
  user: Pengguna | null;
  ready: boolean;
  login: (email: string, password: string) => Promise<void>;
  daftar: (d: DataDaftar) => Promise<void>;
  logout: () => Promise<void>;
  muatUlang: () => Promise<void>;
};

const AuthCtx = createContext<Ctx | null>(null);

export function AuthProvider({ children }: { children: ReactNode }) {
  const [user, setUser] = useState<Pengguna | null>(null);
  const [ready, setReady] = useState(false);

  const muatUlang = useCallback(async () => {
    if (!tokenStore.get()) {
      setUser(null);
      return;
    }
    try {
      const j = await request('GET', '/me');
      setUser(j.data as Pengguna);
    } catch {
      setUser(null);
    }
  }, []);

  useEffect(() => {
    muatUlang().finally(() => setReady(true));
    const onOut = () => setUser(null);
    window.addEventListener('nexora-customer-unauthorized', onOut);
    return () => window.removeEventListener('nexora-customer-unauthorized', onOut);
  }, [muatUlang]);

  const simpan = (j: { data: { token: string; user: Pengguna } }) => {
    tokenStore.set(j.data.token);
    setUser(j.data.user);
  };

  const login = useCallback(async (email: string, password: string) => {
    const j = await request('POST', '/auth/login', { body: { email: email.trim(), password, device_name: 'web-customer' } });
    simpan(j);
  }, []);

  const daftar = useCallback(async (d: DataDaftar) => {
    const body: Record<string, string> = {
      name: d.name.trim(),
      email: d.email.trim(),
      password: d.password,
      password_confirmation: d.password_confirmation,
      device_name: 'web-customer',
    };
    if (d.phone.trim() !== '') body.phone = d.phone.trim();
    const j = await request('POST', '/auth/register', { body });
    simpan(j);
  }, []);

  const logout = useCallback(async () => {
    try {
      await request('POST', '/auth/logout');
    } catch {
      /* token sudah tidak berlaku: tetap keluar */
    }
    tokenStore.clear();
    setUser(null);
  }, []);

  const value = useMemo(() => ({ user, ready, login, daftar, logout, muatUlang }), [user, ready, login, daftar, logout, muatUlang]);
  return <AuthCtx.Provider value={value}>{children}</AuthCtx.Provider>;
}

export function useAuth(): Ctx {
  const c = useContext(AuthCtx);
  if (!c) throw new Error('AuthProvider belum dipasang');
  return c;
}