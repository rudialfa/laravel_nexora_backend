import { useEffect, useState, type FormEvent } from 'react';
import { useSearchParams } from 'react-router-dom';
import { useFetch, useJudul, useList } from '../hooks';
import { GridProduk, ratakan } from '../kartu';
import { ErrorBox, Loading, Pagination } from '../ui';
import type { Brand, Kategori, Produk } from '../types';

const URUTAN: [string, string][] = [
  ['newest', 'Terbaru'],
  ['best_selling', 'Terlaris'],
  ['price_asc', 'Harga terendah'],
  ['price_desc', 'Harga tertinggi'],
  ['rating', 'Rating tertinggi'],
];

export default function Search() {
  const [sp, setSp] = useSearchParams();
  const q = sp.get('q') ?? '';
  const category = sp.get('category') ?? '';
  const brand = sp.get('brand') ?? '';
  const minP = sp.get('min_price') ?? '';
  const maxP = sp.get('max_price') ?? '';
  const stok = sp.get('in_stock') === '1';
  const sort = sp.get('sort') ?? '';
  const store = sp.get('store') ?? '';

  const { data: kategori } = useFetch<Kategori[]>('/categories');
  const { data: brands } = useFetch<Brand[]>('/brands');
  const semua = kategori ? ratakan(kategori) : [];
  const namaKat = semua.find((k) => k.slug === category)?.label.trim();
  useJudul(q ? 'Cari: ' + q : namaKat ?? 'Semua produk');

  const [harga, setHarga] = useState({ min: minP, max: maxP });
  useEffect(() => setHarga({ min: minP, max: maxP }), [minP, maxP]);

  const ubah = (k: string, v: string) => {
    const n = new URLSearchParams(sp);
    if (v === '') n.delete(k);
    else n.set(k, v);
    setSp(n, { replace: true });
  };

  const terapkanHarga = (e: FormEvent) => {
    e.preventDefault();
    const n = new URLSearchParams(sp);
    for (const [k, v] of [['min_price', harga.min], ['max_price', harga.max]] as const) {
      const bersih = v.replace(/\D/g, '');
      if (bersih === '') n.delete(k);
      else n.set(k, bersih);
    }
    setSp(n, { replace: true });
  };

  const { items, meta, loading, error, setPage, reload } = useList<Produk>(
    '/products',
    { q: q || undefined, category: category || undefined, brand: brand || undefined, store: store || undefined, min_price: minP || undefined, max_price: maxP || undefined, in_stock: stok ? 1 : undefined, sort: sort || undefined },
    20,
  );

  return (
    <div className="cari-tata">
      <aside className="card pad filter">
        <h2>Filter</h2>
        <label className="field">
          <span className="field-label">Kategori</span>
          <select value={category} onChange={(e) => ubah('category', e.target.value)}>
            <option value="">Semua kategori</option>
            {semua.map((k) => (
              <option key={k.slug} value={k.slug}>
                {k.label}
              </option>
            ))}
          </select>
        </label>
        <label className="field">
          <span className="field-label">Brand</span>
          <select value={brand} onChange={(e) => ubah('brand', e.target.value)}>
            <option value="">Semua brand</option>
            {(brands ?? []).map((b) => (
              <option key={b.id} value={b.slug}>
                {b.name}
              </option>
            ))}
          </select>
        </label>
        <form className="stack" onSubmit={terapkanHarga}>
          <span className="field-label">Harga (Rp)</span>
          <div className="row">
            <input inputMode="numeric" placeholder="Minimum" value={harga.min} onChange={(e) => setHarga((s) => ({ ...s, min: e.target.value }))} />
            <input inputMode="numeric" placeholder="Maksimum" value={harga.max} onChange={(e) => setHarga((s) => ({ ...s, max: e.target.value }))} />
          </div>
          <button className="btn sm" type="submit">
            Terapkan harga
          </button>
        </form>
        <label className="check">
          <input type="checkbox" checked={stok} onChange={(e) => ubah('in_stock', e.target.checked ? '1' : '')} />
          Hanya yang tersedia
        </label>
        <button className="btn sm" onClick={() => setSp({}, { replace: true })}>
          Hapus semua filter
        </button>
      </aside>
      <section>
        <div className="row between bagian-judul">
          <h1>{q ? 'Hasil untuk "' + q + '"' : namaKat ?? 'Semua produk'}</h1>
          <label className="row">
            <span className="muted">Urutkan</span>
            <select className="auto" value={sort} onChange={(e) => ubah('sort', e.target.value)}>
              <option value="">Paling sesuai</option>
              {URUTAN.map(([v, l]) => (
                <option key={v} value={v}>
                  {l}
                </option>
              ))}
            </select>
          </label>
        </div>
        {store && <div className="chip row between">Hanya dari toko: {store}<button className="btn sm" onClick={() => ubah('store', '')}>Lepas</button></div>}
        {error && <ErrorBox message={error} onRetry={reload} />}
        {loading && items.length === 0 && <Loading />}
        {!loading && !error && items.length === 0 && <div className="card pad muted">Tidak ada produk yang cocok. Coba kata kunci atau filter lain.</div>}
        <GridProduk items={items} />
        <Pagination meta={meta} onPage={(p) => { setPage(p); window.scrollTo({ top: 0 }); }} />
      </section>
    </div>
  );
}