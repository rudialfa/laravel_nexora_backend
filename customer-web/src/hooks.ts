import { useEffect, useState } from 'react';
import { request, toPage, type Meta } from './api';
import { namaMerek } from './branding';
import { pesanGalat } from './errors';

type Params = Record<string, string | number | boolean | undefined>;

/** Mengambil daftar berhalaman. Halaman kembali ke 1 otomatis saat filter berubah. */
export function useList<T>(path: string, params: Params, perPage = 15) {
  const key = JSON.stringify(params);
  const [pg, setPg] = useState({ key: '', page: 1 });
  const page = pg.key === key ? pg.page : 1;
  const [items, setItems] = useState<T[]>([]);
  const [meta, setMeta] = useState<Meta | null>(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);
  const [tick, setTick] = useState(0);

  useEffect(() => {
    let batal = false;
    setLoading(true);
    setError(null);
    request('GET', path, { query: { ...params, page, per_page: perPage } })
      .then((json) => {
        if (batal) return;
        const p = toPage<T>(json);
        setItems(p.items);
        setMeta(p.meta);
      })
      .catch((e) => {
        if (!batal) setError(pesanGalat(e));
      })
      .finally(() => {
        if (!batal) setLoading(false);
      });
    return () => {
      batal = true;
    };
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [path, key, page, perPage, tick]);

  return {
    items,
    meta,
    loading,
    error,
    setPage: (p: number) => setPg({ key, page: p }),
    reload: () => setTick((t) => t + 1),
  };
}

/** Mengambil satu data (detail). path null = tidak mengambil apa-apa. */
export function useFetch<T>(path: string | null, tick = 0) {
  const [data, setData] = useState<T | null>(null);
  const [loading, setLoading] = useState(path !== null);
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    if (path === null) {
      setData(null);
      setLoading(false);
      return;
    }
    let batal = false;
    setLoading(true);
    setError(null);
    request('GET', path)
      .then((json) => {
        if (!batal) setData(json.data as T);
      })
      .catch((e) => {
        if (!batal) setError(pesanGalat(e));
      })
      .finally(() => {
        if (!batal) setLoading(false);
      });
    return () => {
      batal = true;
    };
  }, [path, tick]);

  return { data, loading, error };
}

export function useDebounced<T>(value: T, ms = 300): T {
  const [v, setV] = useState(value);
  useEffect(() => {
    const t = setTimeout(() => setV(value), ms);
    return () => clearTimeout(t);
  }, [value, ms]);
  return v;
}

export function useJudul(judul: string): void {
  useEffect(() => {
    document.title = (judul ? judul + ' | ' : '') + namaMerek();
  }, [judul]);
}