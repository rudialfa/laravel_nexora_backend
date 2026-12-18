import { useEffect, useState } from 'react';
import { useLocation, useNavigate } from 'react-router-dom';
import { request } from './api';
import { useAuth } from './auth';
import { pesanGalat } from './errors';

function useWajibMasuk() {
  const { user } = useAuth();
  const nav = useNavigate();
  const loc = useLocation();
  return {
    user,
    arahkan: () => nav('/masuk', { state: { dari: loc.pathname + loc.search } }),
  };
}

export function TombolWishlist({ productId }: { productId: string }) {
  const { user, arahkan } = useWajibMasuk();
  const [ada, setAda] = useState(false);
  const [busy, setBusy] = useState(false);
  const [err, setErr] = useState<string | null>(null);

  useEffect(() => {
    setAda(false);
    if (!user) return;
    let batal = false;
    request('GET', '/wishlist/check?product_ids[]=' + encodeURIComponent(productId))
      .then((j) => {
        if (!batal) setAda(Boolean((j.data as Record<string, boolean>)[productId]));
      })
      .catch(() => undefined);
    return () => {
      batal = true;
    };
  }, [productId, user]);

  const ubah = async () => {
    if (!user) return arahkan();
    setBusy(true);
    setErr(null);
    try {
      if (ada) await request('DELETE', '/wishlist/' + productId);
      else await request('POST', '/wishlist', { body: { product_id: productId } });
      setAda(!ada);
    } catch (e) {
      setErr(pesanGalat(e));
    } finally {
      setBusy(false);
    }
  };

  return (
    <>
      <button className="btn" disabled={busy} onClick={() => void ubah()} aria-pressed={ada}>
        {ada ? '\u2665 Di wishlist' : '\u2661 Wishlist'}
      </button>
      {err && <span className="galat-teks">{err}</span>}
    </>
  );
}

export function TombolChat({ slug, label = 'Chat penjual' }: { slug: string; label?: string }) {
  const { user, arahkan } = useWajibMasuk();
  const nav = useNavigate();
  const [busy, setBusy] = useState(false);
  const [err, setErr] = useState<string | null>(null);

  const buka = async () => {
    if (!user) return arahkan();
    setBusy(true);
    setErr(null);
    try {
      const j = await request('POST', '/stores/' + encodeURIComponent(slug) + '/conversation');
      nav('/chat/' + (j.data as { id: string }).id);
    } catch (e) {
      setErr(pesanGalat(e));
    } finally {
      setBusy(false);
    }
  };

  return (
    <>
      <button className="btn" disabled={busy} onClick={() => void buka()}>
        {label}
      </button>
      {err && <span className="galat-teks">{err}</span>}
    </>
  );
}

export function TombolIkuti({ slug, onUbah }: { slug: string; onUbah?: (jumlah: number) => void }) {
  const { user, arahkan } = useWajibMasuk();
  const [ikut, setIkut] = useState<boolean | null>(null);
  const [busy, setBusy] = useState(false);
  const [err, setErr] = useState<string | null>(null);

  useEffect(() => {
    setIkut(null);
    if (!user) {
      setIkut(false);
      return;
    }
    let batal = false;
    (async () => {
      try {
        for (let h = 1; h <= 5; h++) {
          const j = await request('GET', '/following', { query: { page: h, per_page: 50 } });
          const daftar = (j.data as { slug: string }[]) ?? [];
          if (daftar.some((t) => t.slug === slug)) {
            if (!batal) setIkut(true);
            return;
          }
          const m = j.meta as { last_page?: number } | undefined;
          if (!m || h >= (m.last_page ?? 1)) break;
        }
        if (!batal) setIkut(false);
      } catch {
        if (!batal) setIkut(false);
      }
    })();
    return () => {
      batal = true;
    };
  }, [slug, user]);

  const ubah = async () => {
    if (!user) return arahkan();
    setBusy(true);
    setErr(null);
    try {
      const j = await request(ikut ? 'DELETE' : 'POST', '/stores/' + encodeURIComponent(slug) + '/follow');
      setIkut(!ikut);
      const n = (j.data as { followers_count?: number } | undefined)?.followers_count;
      if (typeof n === 'number') onUbah?.(n);
    } catch (e) {
      setErr(pesanGalat(e));
    } finally {
      setBusy(false);
    }
  };

  return (
    <>
      <button className={'btn' + (ikut ? '' : ' primary')} disabled={busy || ikut === null} onClick={() => void ubah()}>
        {ikut ? 'Mengikuti' : 'Ikuti toko'}
      </button>
      {err && <span className="galat-teks">{err}</span>}
    </>
  );
}