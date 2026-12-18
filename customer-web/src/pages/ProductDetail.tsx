import { useEffect, useState } from 'react';
import { Link, useLocation, useNavigate, useParams } from 'react-router-dom';
import { useAuth } from '../auth';
import { useCart } from '../cart';
import { pesanGalat } from '../errors';
import { request } from '../api';
import { bilangan, bintang, rupiah, tanggal } from '../format';
import { useFetch, useJudul, useList } from '../hooks';
import { Gambar, GridProduk } from '../kartu';
import { ErrorBox, Loading, Pagination } from '../ui';
import type { DetailProduk, Produk, Varian } from '../types';

function teks(x: unknown): string {
  if (typeof x === 'string') return x;
  if (x && typeof x === 'object') {
    const o = x as Record<string, unknown>;
    for (const k of ['text', 'body', 'answer', 'name']) if (typeof o[k] === 'string') return o[k] as string;
  }
  return '';
}

function opsi(o: unknown): string {
  if (Array.isArray(o)) return o.map(String).join(' / ');
  if (o && typeof o === 'object') return Object.values(o as Record<string, unknown>).map(String).join(' / ');
  return typeof o === 'string' ? o : '';
}

type Ulasan = {
  id?: string;
  rating: number;
  comment?: string | null;
  author?: unknown;
  variant_name?: string | null;
  images?: unknown[];
  seller_reply?: unknown;
  created_at?: string | null;
};

function DaftarUlasan({ slug }: { slug: string }) {
  const { items, meta, loading, error, setPage, reload } = useList<Ulasan>('/products/' + encodeURIComponent(slug) + '/reviews', {}, 10);
  if (error) return <ErrorBox message={error} onRetry={reload} />;
  if (loading && items.length === 0) return <Loading />;
  if (items.length === 0) return <div className="muted">Belum ada ulasan.</div>;
  return (
    <div className="stack">
      {items.map((u, i) => {
        const penulis = teks(u.author) || 'Pembeli';
        const foto = (u.images ?? []).map((g) => (typeof g === 'string' ? g : teks((g as { url?: unknown }).url))).filter((s) => s !== '');
        const balasan = teks(u.seller_reply);
        return (
          <div key={u.id ?? i} className="ulasan">
            <div className="row between">
              <strong>{penulis}</strong>
              <span className="bintang" aria-label={'Rating ' + u.rating + ' dari 5'}>{bintang(u.rating)}</span>
            </div>
            <div className="muted">{[u.variant_name, u.created_at ? tanggal(u.created_at) : ''].filter(Boolean).join(' | ')}</div>
            {u.comment && <div className="pre">{u.comment}</div>}
            {foto.length > 0 && (
              <div className="row">
                {foto.map((f) => (
                  <a key={f} href={f} target="_blank" rel="noopener noreferrer">
                    <img className="thumb-besar" src={f} alt="Foto ulasan" loading="lazy" />
                  </a>
                ))}
              </div>
            )}
            {balasan && (
              <div className="balasan">
                <strong>Balasan penjual</strong>
                <div className="pre">{balasan}</div>
              </div>
            )}
          </div>
        );
      })}
      <Pagination meta={meta} onPage={setPage} />
    </div>
  );
}

type Tanya = { id?: string; question?: unknown; body?: unknown; text?: unknown; answer?: unknown; created_at?: string | null };

function DaftarTanya({ slug }: { slug: string }) {
  const { items, meta, loading, error, setPage, reload } = useList<Tanya>('/products/' + encodeURIComponent(slug) + '/questions', {}, 10);
  if (error) return <ErrorBox message={error} onRetry={reload} />;
  if (loading && items.length === 0) return <Loading />;
  if (items.length === 0) return <div className="muted">Belum ada pertanyaan.</div>;
  return (
    <div className="stack">
      {items.map((t, i) => {
        const jawab = teks(t.answer);
        return (
          <div key={t.id ?? i} className="ulasan">
            <div><strong>Tanya:</strong> {teks(t.question) || teks(t.body) || teks(t.text)}</div>
            {jawab ? <div className="balasan"><strong>Jawaban penjual</strong><div className="pre">{jawab}</div></div> : <div className="muted">Belum dijawab.</div>}
          </div>
        );
      })}
      <Pagination meta={meta} onPage={setPage} />
    </div>
  );
}

function pilihAwal(v: Varian[]): number {
  const i = v.findIndex((x) => x.stock > 0);
  return i >= 0 ? i : 0;
}

export default function ProductDetail() {
  const { slug = '' } = useParams();
  const { data: p, loading, error } = useFetch<DetailProduk>('/products/' + encodeURIComponent(slug));
  const [vi, setVi] = useState(0);
  const [gi, setGi] = useState(0);
  const [qty, setQty] = useState(1);
  const [tab, setTab] = useState<'deskripsi' | 'ulasan' | 'tanya'>('deskripsi');
  const [terkait, setTerkait] = useState<Produk[]>([]);
  useJudul(p?.name ?? 'Produk');
  const { user } = useAuth();
  const { tambah } = useCart();
  const nav = useNavigate();
  const loc = useLocation();
  const [sibuk, setSibuk] = useState(false);
  const [info, setInfo] = useState<string | null>(null);
  const [galat, setGalat] = useState<string | null>(null);

  useEffect(() => {
    setGi(0);
    setQty(1);
    setTab('deskripsi');
    setVi(p?.variants ? pilihAwal(p.variants) : 0);
  }, [p?.id]); // eslint-disable-line react-hooks/exhaustive-deps

  useEffect(() => {
    let batal = false;
    setTerkait([]);
    if (slug) {
      request('GET', '/products/' + encodeURIComponent(slug) + '/related')
        .then((j) => {
          if (!batal && Array.isArray(j.data)) setTerkait(j.data as Produk[]);
        })
        .catch(() => undefined);
    }
    return () => {
      batal = true;
    };
  }, [slug]);

  if (loading) return <Loading />;
  if (error) return <ErrorBox message={error} />;
  if (!p) return null;

  const masukKeranjang = async (langsung: boolean) => {
    const target = varian[vi];
    if (!target) return;
    if (!user) {
      nav('/masuk', { state: { dari: loc.pathname + loc.search } });
      return;
    }
    setSibuk(true);
    setInfo(null);
    setGalat(null);
    try {
      await tambah(target.id, qty);
      if (langsung) nav('/keranjang');
      else setInfo('Produk ditambahkan ke keranjang.');
    } catch (e) {
      setGalat(pesanGalat(e));
    } finally {
      setSibuk(false);
    }
  };

  const varian = p.variants ?? [];
  const v: Varian | undefined = varian[vi];
  const gambar = p.images ?? [];
  const foto = gambar[gi]?.url ?? null;
  const maks = v ? Math.max(1, Math.min(v.stock, 99)) : 1;
  const habis = !v || v.stock <= 0;

  return (
    <div>
      <div className="remah muted">
        <Link to="/">Beranda</Link>
        {p.category && <> / <Link to={'/cari?category=' + p.category.slug}>{p.category.name}</Link></>}
      </div>
      <div className="card pad detail">
        <div>
          <Gambar src={foto} nama={p.name} kelas="detail-img" />
          {gambar.length > 1 && (
            <div className="row mini">
              {gambar.map((g, n) => (
                <button key={g.id} className={'mini-btn' + (n === gi ? ' on' : '')} onClick={() => setGi(n)} aria-label={'Foto ' + (n + 1)}>
                  <img src={g.url} alt="" loading="lazy" />
                </button>
              ))}
            </div>
          )}
        </div>
        <div className="stack">
          <h1>{p.name}</h1>
          <div className="muted">
            {p.rating_count > 0 ? '\u2605 ' + p.rating_avg.toFixed(1) + ' (' + bilangan(p.rating_count) + ' ulasan) | ' : ''}Terjual {bilangan(p.sold_count)}
            {p.brand ? ' | ' + p.brand.name : ''}
          </div>
          <div className="harga-besar">
            {v ? rupiah(v.final_price) : p.price_min === p.price_max ? rupiah(p.price_min) : rupiah(p.price_min) + ' - ' + rupiah(p.price_max)}
            {v?.discount_active && <span className="coret">{rupiah(v.price)}</span>}
          </div>
          {varian.length > 0 && (
            <div>
              <div className="field-label">Pilih varian</div>
              <div className="pilihan">
                {varian.map((x, n) => (
                  <button key={x.id} className={'btn' + (n === vi ? ' primary' : '')} disabled={x.stock <= 0} onClick={() => { setVi(n); setQty(1); }} title={opsi(x.options)}>
                    {x.name}
                  </button>
                ))}
              </div>
              {v && opsi(v.options) && <div className="muted">{opsi(v.options)}</div>}
            </div>
          )}
          {v && <div className={v.stock <= 0 ? 'galat-teks' : 'muted'}>{v.stock <= 0 ? 'Stok habis' : v.stock <= 5 ? 'Sisa ' + v.stock + ' buah' : 'Stok tersedia: ' + bilangan(v.stock)}</div>}
          <div className="row">
            <span className="field-label">Jumlah</span>
            <input className="qty" type="number" min={1} max={maks} value={qty} disabled={habis} onChange={(e) => setQty(Math.max(1, Math.min(maks, Number(e.target.value) || 1)))} />
          </div>
          {galat && <div className="galat-teks">{galat}</div>}
          {info && <div className="ok-box">{info} <Link to="/keranjang">Lihat keranjang</Link></div>}
          <div className="row">
            <button className="btn" disabled={habis || sibuk} onClick={() => void masukKeranjang(false)}>
              Tambah ke keranjang
            </button>
            <button className="btn primary" disabled={habis || sibuk} onClick={() => void masukKeranjang(true)}>
              Beli sekarang
            </button>
          </div>
          {p.store && (
            <Link to={'/toko/' + p.store.slug} className="toko-mini">
              <Gambar src={p.store.logo_url} nama={p.store.name} kelas="toko-logo kecil" />
              <div>
                <strong>{p.store.name}</strong>
                <div className="muted">
                  {[p.store.city, p.store.province].filter(Boolean).join(', ')} | {p.store.is_open ? 'Buka' : 'Tutup'}
                </div>
              </div>
            </Link>
          )}
        </div>
      </div>
      <div className="card pad">
        <div className="tabs">
          {([['deskripsi', 'Deskripsi'], ['ulasan', 'Ulasan (' + bilangan(p.rating_count) + ')'], ['tanya', 'Tanya jawab']] as const).map(([k, l]) => (
            <button key={k} className={tab === k ? 'on' : ''} onClick={() => setTab(k)}>
              {l}
            </button>
          ))}
        </div>
        {tab === 'deskripsi' && <div className="pre">{p.description || 'Penjual belum menulis deskripsi.'}</div>}
        {tab === 'ulasan' && <DaftarUlasan slug={p.slug} />}
        {tab === 'tanya' && <DaftarTanya slug={p.slug} />}
      </div>
      {terkait.length > 0 && (
        <section className="bagian">
          <h2>Produk terkait</h2>
          <GridProduk items={terkait} />
        </section>
      )}
    </div>
  );
}