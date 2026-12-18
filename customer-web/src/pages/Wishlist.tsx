import { useState } from 'react';
import { Link } from 'react-router-dom';
import { request } from '../api';
import { pesanGalat } from '../errors';
import { bilangan } from '../format';
import { useJudul, useList } from '../hooks';
import { Gambar, hargaProduk } from '../kartu';
import { ErrorBox, Loading, Pagination } from '../ui';

type ItemWishlist = {
  id: string;
  name: string;
  slug: string;
  price_min: number;
  price_max: number;
  image_url: string | null;
  rating_avg: number;
  rating_count: number;
  sold_count: number;
  store: { id: string | null; name: string | null; slug: string | null; city: string | null };
  available: boolean;
  reason: string | null;
};

type TokoDiikuti = {
  id: string;
  name: string;
  slug: string;
  city: string | null;
  logo_url: string | null;
  is_open: boolean;
  rating_avg: number;
  rating_count: number;
  followers_count: number;
};

function Wish() {
  const { items, meta, loading, error, setPage, reload } = useList<ItemWishlist>('/wishlist', {}, 12);
  const [err, setErr] = useState<string | null>(null);
  const hapus = async (id: string) => {
    try {
      await request('DELETE', '/wishlist/' + id);
      reload();
    } catch (e) {
      setErr(pesanGalat(e));
    }
  };
  return (
    <div>
      {(error || err) && <ErrorBox message={(error ?? err) as string} onRetry={reload} />}
      {loading && items.length === 0 && <Loading />}
      {!loading && !error && items.length === 0 && (
        <div className="card pad">
          Wishlist masih kosong. <Link to="/cari">Cari produk</Link>
        </div>
      )}
      <div className="grid-produk">
        {items.map((p) => (
          <div key={p.id} className="kartu">
            <Link to={'/produk/' + p.slug}>
              <Gambar src={p.image_url} nama={p.name} kelas="kartu-img" />
            </Link>
            <div className="kartu-isi">
              <Link to={'/produk/' + p.slug} className="kartu-nama">
                {p.name}
              </Link>
              <div className="kartu-harga">{hargaProduk(p)}</div>
              <div className="kartu-meta">
                {p.rating_count > 0 ? '\u2605 ' + p.rating_avg.toFixed(1) + ' | ' : ''}Terjual {bilangan(p.sold_count)}
              </div>
              {!p.available && <div className="galat-teks">Produk tidak tersedia</div>}
              <button className="btn sm" onClick={() => void hapus(p.id)}>
                Hapus
              </button>
            </div>
          </div>
        ))}
      </div>
      <Pagination meta={meta} onPage={setPage} />
    </div>
  );
}

function Diikuti() {
  const { items, meta, loading, error, setPage, reload } = useList<TokoDiikuti>('/following', {}, 15);
  const [err, setErr] = useState<string | null>(null);
  const lepas = async (slug: string) => {
    try {
      await request('DELETE', '/stores/' + slug + '/follow');
      reload();
    } catch (e) {
      setErr(pesanGalat(e));
    }
  };
  return (
    <div>
      {(error || err) && <ErrorBox message={(error ?? err) as string} onRetry={reload} />}
      {loading && items.length === 0 && <Loading />}
      {!loading && !error && items.length === 0 && <div className="card pad muted">Belum mengikuti toko mana pun.</div>}
      {items.map((t) => (
        <div key={t.id} className="card pad row between">
          <Link to={'/toko/' + t.slug} className="row" style={{ textDecoration: 'none', color: 'inherit' }}>
            <Gambar src={t.logo_url} nama={t.name} kelas="toko-logo kecil" />
            <div>
              <strong>{t.name}</strong>
              <div className="muted">
                {t.city ? t.city + ' | ' : ''}
                {t.rating_count > 0 ? '\u2605 ' + t.rating_avg.toFixed(1) + ' | ' : ''}
                {bilangan(t.followers_count)} pengikut | {t.is_open ? 'Buka' : 'Tutup'}
              </div>
            </div>
          </Link>
          <button className="btn sm" onClick={() => void lepas(t.slug)}>
            Berhenti mengikuti
          </button>
        </div>
      ))}
      <Pagination meta={meta} onPage={setPage} />
    </div>
  );
}

export default function Wishlist() {
  useJudul('Wishlist');
  const [tab, setTab] = useState<'wish' | 'toko'>('wish');
  return (
    <div>
      <h1 className="bagian-judul">Tersimpan</h1>
      <div className="tabs">
        <button className={tab === 'wish' ? 'on' : ''} onClick={() => setTab('wish')}>
          Wishlist
        </button>
        <button className={tab === 'toko' ? 'on' : ''} onClick={() => setTab('toko')}>
          Toko diikuti
        </button>
      </div>
      {tab === 'wish' ? <Wish /> : <Diikuti />}
    </div>
  );
}