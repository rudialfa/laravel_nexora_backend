import { useParams } from 'react-router-dom';
import { useState } from 'react';
import { useFetch, useJudul, useList } from '../hooks';
import { Gambar, GridProduk } from '../kartu';
import { bilangan, bintang, namaHari } from '../format';
import { ErrorBox, Loading, Pagination } from '../ui';
import { TombolChat, TombolIkuti } from '../sosial';
import type { Produk, Toko } from '../types';

export default function Store() {
  const { slug = '' } = useParams();
  const { data: t, loading, error } = useFetch<Toko>('/stores/' + encodeURIComponent(slug));
  const [sort, setSort] = useState('');
  const [tab, setTab] = useState<'produk' | 'ulasan'>('produk');
  const [pengikut, setPengikut] = useState<number | null>(null);
  const daftar = useList<Produk>('/products', { store: slug, sort: sort || undefined }, 20);
  useJudul(t?.name ?? 'Toko');

  if (loading) return <Loading />;
  if (error) return <ErrorBox message={error} />;
  if (!t) return null;

  return (
    <div>
      <div className="card toko-kop">
        {t.banner_url && <img className="toko-banner" src={t.banner_url} alt="" />}
        <div className="pad row toko-info">
          <Gambar src={t.logo_url} nama={t.name} kelas="toko-logo" />
          <div className="grow">
            <h1>{t.name}</h1>
            <div className="muted">
              {[t.city, t.province].filter(Boolean).join(', ')}
              {t.rating_count > 0 ? ' | \u2605 ' + t.rating_avg.toFixed(1) + ' (' + bilangan(t.rating_count) + ' ulasan)' : ''}
              {' | ' + bilangan(t.products_count) + ' produk | ' + bilangan(pengikut ?? t.followers_count) + ' pengikut'}
            </div>
            <div>
              <span className={'badge ' + (t.is_open ? 'ok' : 'bad')}>{t.is_open ? 'Buka' : 'Tutup'}</span>
              {!t.is_open && t.closed_note && <span className="muted"> {t.closed_note}</span>}
            </div>
            <div className="row" style={{ marginTop: 8 }}>
              <TombolIkuti slug={t.slug} onUbah={setPengikut} />
              <TombolChat slug={t.slug} label="Chat toko" />
            </div>
          </div>
        </div>
        {t.description && <div className="pad pre">{t.description}</div>}
        {t.operating_hours.length > 0 && (
          <details className="pad">
            <summary>Jam operasional</summary>
            <table className="table">
              <tbody>
                {t.operating_hours.map((h) => (
                  <tr key={h.day_of_week}>
                    <td>{namaHari[h.day_of_week] ?? h.day_of_week}</td>
                    <td>{h.is_closed ? 'Tutup' : (h.open_time ?? '-') + ' - ' + (h.close_time ?? '-')}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </details>
        )}
      </div>
      <div className="tabs">
        <button className={tab === 'produk' ? 'on' : ''} onClick={() => setTab('produk')}>
          Produk
        </button>
        <button className={tab === 'ulasan' ? 'on' : ''} onClick={() => setTab('ulasan')}>
          Ulasan toko
        </button>
      </div>
      {tab === 'ulasan' && (
        <div className="card pad">
          <StoreReviews slug={slug} />
        </div>
      )}
      {tab === 'produk' && <>
      <div className="row between bagian-judul">
        <h2>Produk toko</h2>
        <select className="auto" value={sort} onChange={(e) => setSort(e.target.value)}>
          <option value="">Paling sesuai</option>
          <option value="newest">Terbaru</option>
          <option value="best_selling">Terlaris</option>
          <option value="price_asc">Harga terendah</option>
          <option value="price_desc">Harga tertinggi</option>
          <option value="rating">Rating tertinggi</option>
        </select>
      </div>
      {daftar.error && <ErrorBox message={daftar.error} onRetry={daftar.reload} />}
      {daftar.loading && daftar.items.length === 0 && <Loading />}
      {!daftar.loading && !daftar.error && daftar.items.length === 0 && <div className="card pad muted">Toko ini belum punya produk.</div>}
      <GridProduk items={daftar.items} />
      <Pagination meta={daftar.meta} onPage={daftar.setPage} />
      </>}
    </div>
  );
}

type UlasanToko = { id: string; rating: number; comment: string | null; author: string | null; created_at: string | null };

function StoreReviews({ slug }: { slug: string }) {
  const { items, meta, loading, error, setPage } = useList<UlasanToko>('/stores/' + encodeURIComponent(slug) + '/reviews', {}, 10);
  return (
    <div className="stack">
      {error && <ErrorBox message={error} />}
      {loading && items.length === 0 && <Loading />}
      {!loading && !error && items.length === 0 && <div className="muted">Belum ada ulasan toko.</div>}
      {items.map((u) => (
        <div key={u.id} className="ulasan">
          <div className="row between">
            <strong>{u.author || 'Pembeli'}</strong>
            <span className="bintang">{bintang(u.rating)}</span>
          </div>
          {u.comment && <div className="pre">{u.comment}</div>}
        </div>
      ))}
      <Pagination meta={meta} onPage={setPage} />
    </div>
  );
}