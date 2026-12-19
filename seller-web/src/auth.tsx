import { createContext, useCallback, useContext, useEffect, useMemo, useState, type ReactNode } from 'react';
import { ApiError, request, tokenStore } from './api';

export type SellerUser = { id: string; name: string; email: string; roles: string[] };
export type SellerMe = {
  role: 'owner' | 'staff';
  permissions: string[];
  store: { uuid: string; name: string; slug: string; status: string };
};

type AuthCtx = {
  user: SellerUser | null;
  me: SellerMe | null;
  ready: boolean;
  login: (email: string, password: string) => Promise<void>;
  logout: () => Promise<void>;
  can: (izin: string) => boolean;
};

const USER_KEY = 'nexora_seller_user';
const Ctx = createContext<AuthCtx | null>(null);

function bacaUser(): SellerUser | null {
  try {
    const s = localStorage.getItem(USER_KEY);
    return s ? (JSON.parse(s) as SellerUser) : null;
  } catch {
    return null;
  }
}

function simpanUser(u: SellerUser | null): void {
  try {
    if (u) localStorage.setItem(USER_KEY, JSON.stringify(u));
    else localStorage.removeItem(USER_KEY);
  } catch {
    /* abaikan */
  }
}

const ADA_TOKO = ['seller', 'seller_staff'];

function tokenPelanggan(): string | null {
  try {
    return localStorage.getItem('nexora_customer_token');
  } catch {
    return null;
  }
}

function punyaPeranToko(u: SellerUser | null): boolean {
  return !!u && u.roles.some((r) => ADA_TOKO.includes(r));
}

export function AuthProvider({ children }: { children: ReactNode }) {
  const [user, setUser] = useState<SellerUser | null>(() => (tokenStore.get() ? bacaUser() : null));
  const [me, setMe] = useState<SellerMe | null>(null);
  const [ready, setReady] = useState(() => !tokenStore.get() && !tokenPelanggan());

  const bersihkan = useCallback(() => {
    tokenStore.clear();
    simpanUser(null);
    setUser(null);
    setMe(null);
  }, []);

  // Saat halaman dibuka: pakai sesi seller yang ada, atau ikuti sesi web pelanggan (satu akun, tanpa masuk dua kali).
  // Lalu pastikan token masih berlaku dan ambil izin toko.
  useEffect(() => {
    let batal = false;
    (async () => {
      if (!tokenStore.get()) {
        const tp = tokenPelanggan();
        if (!tp) return;
        tokenStore.set(tp);
        try {
          const d = (await request('GET', '/me')).data as SellerUser;
          const bersih: SellerUser = { id: d.id, name: d.name, email: d.email, roles: Array.isArray(d.roles) ? d.roles : [] };
          simpanUser(bersih);
          if (!batal) setUser(bersih);
        } catch {
          tokenStore.clear();
          simpanUser(null);
          if (!batal) {
            setUser(null);
            setReady(true);
          }
          return;
        }
      }
      try {
        // Akun tanpa toko: cukup pastikan token masih berlaku (untuk formulir ajukan toko).
        if (punyaPeranToko(bacaUser())) {
          const json = await request('GET', '/seller/me');
          if (!batal) setMe(json.data as SellerMe);
        } else {
          await request('GET', '/store-applications');
        }
      } catch {
        if (!batal) bersihkan();
      } finally {
        if (!batal) setReady(true);
      }
    })();
    return () => {
      batal = true;
    };
  }, [bersihkan]);

  useEffect(() => {
    const onUnauthorized = () => {
      simpanUser(null);
      setUser(null);
      setMe(null);
    };
    window.addEventListener('nexora-seller-unauthorized', onUnauthorized);
    return () => window.removeEventListener('nexora-seller-unauthorized', onUnauthorized);
  }, []);

  const login = useCallback(
    async (email: string, password: string) => {
      const json = await request('POST', '/auth/login', {
        body: { email: email.trim(), password, device_name: 'web-seller' },
      });
      const token = json.data.token as string;
      const u = json.data.user as SellerUser;
      const roles = Array.isArray(u.roles) ? u.roles : [];
      tokenStore.set(token);

      const keluar = async (pesan: string, status: number): Promise<never> => {
        try {
          await request('POST', '/auth/logout');
        } catch {
          /* abaikan */
        }
        bersihkan();
        throw new ApiError(pesan, status);
      };

      if (!roles.some((r) => ADA_TOKO.includes(r))) {
        // Belum punya toko: boleh masuk, tetapi hanya untuk mengajukan toko.
        const tanpaToko: SellerUser = { id: u.id, name: u.name, email: u.email, roles };
        simpanUser(tanpaToko);
        setUser(tanpaToko);
        setMe(null);
        setReady(true);
        return;
      }

      let ringkas: SellerMe;
      try {
        ringkas = (await request('GET', '/seller/me')).data as SellerMe;
      } catch (e) {
        const pesan = e instanceof ApiError ? e.message : 'Toko tidak dapat dimuat.';
        return keluar(pesan, e instanceof ApiError ? e.status : 500);
      }

      const bersih: SellerUser = { id: u.id, name: u.name, email: u.email, roles };
      simpanUser(bersih);
      setUser(bersih);
      setMe(ringkas);
      setReady(true);
    },
    [bersihkan],
  );

  const logout = useCallback(async () => {
    try {
      await request('POST', '/auth/logout');
    } catch {
      /* tetap keluar walau gagal */
    }
    bersihkan();
  }, [bersihkan]);

  const can = useCallback((izin: string) => !!me && (me.role === 'owner' || me.permissions.includes(izin)), [me]);

  const nilai = useMemo(() => ({ user, me, ready, login, logout, can }), [user, me, ready, login, logout, can]);
  return <Ctx.Provider value={nilai}>{children}</Ctx.Provider>;
}

export function useAuth(): AuthCtx {
  const c = useContext(Ctx);
  if (!c) throw new Error('useAuth harus di dalam AuthProvider');
  return c;
}