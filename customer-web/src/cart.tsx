import { createContext, useCallback, useContext, useEffect, useMemo, useState, type ReactNode } from 'react';
import { request } from './api';
import { useAuth } from './auth';
import type { Keranjang } from './types';

type Ctx = {
  cart: Keranjang | null;
  jumlah: number;
  muat: () => Promise<void>;
  tambah: (variantId: string, qty: number) => Promise<void>;
  ubahJumlah: (variantId: string, qty: number) => Promise<void>;
  pilih: (variantIds: string[], dipilih: boolean) => Promise<void>;
  hapus: (variantId: string) => Promise<void>;
  kosongkan: () => Promise<void>;
};

const CartCtx = createContext<Ctx | null>(null);

export function CartProvider({ children }: { children: ReactNode }) {
  const { user } = useAuth();
  const [cart, setCart] = useState<Keranjang | null>(null);
  const uid = user?.id ?? null;

  const muat = useCallback(async () => {
    try {
      const j = await request('GET', '/cart');
      setCart(j.data as Keranjang);
    } catch {
      /* biarkan data lama */
    }
  }, []);

  useEffect(() => {
    if (uid) void muat();
    else setCart(null);
  }, [uid, muat]);

  const terapkan = (j: { data: unknown }) => setCart(j.data as Keranjang);

  const value = useMemo<Ctx>(
    () => ({
      cart,
      jumlah: cart?.summary.lines ?? 0,
      muat,
      tambah: async (variantId, qty) => terapkan(await request('POST', '/cart/items', { body: { variant_id: variantId, quantity: qty } })),
      ubahJumlah: async (variantId, qty) => terapkan(await request('PATCH', '/cart/items/' + variantId, { body: { quantity: qty } })),
      pilih: async (variantIds, dipilih) => terapkan(await request('POST', '/cart/select', { body: { variant_ids: variantIds, selected: dipilih } })),
      hapus: async (variantId) => terapkan(await request('DELETE', '/cart/items/' + variantId)),
      kosongkan: async () => terapkan(await request('DELETE', '/cart')),
    }),
    [cart, muat],
  );

  return <CartCtx.Provider value={value}>{children}</CartCtx.Provider>;
}

export function useCart(): Ctx {
  const c = useContext(CartCtx);
  if (!c) throw new Error('CartProvider belum dipasang');
  return c;
}