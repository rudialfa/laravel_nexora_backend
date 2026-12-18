import { useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import { useFetch, useJudul } from '../hooks';
import { GridProduk, Gambar } from '../kartu';
import { ErrorBox, Loading } from '../ui';
import type { Banner, Beranda, Produk } from '../types';

function tujuanBanner(b: Banner): { to?: string; href?: string } | null {
  const v = b.link_value;
  if (!v) return null;
  if (b.link_type === 'product') return { to: '/produk/' + v };
  if (b.link_type === 'category') return { to: '/cari?category=' + encodeURIComponent(v) };
  if (b.link_type === 'store') return { to: '/toko/' + v };
  if (/^https:\/\//i.test(v)) return { href: v };
  return null;
}

function Spanduk({ items }: { items: Banner[] }) {
  const [i, setI] = useState(0);
  useEffect(() => {
    if (items.length < 2) return;
    const t = setInterval(() => setI((x) => (x + 1) % items.length), 5000);
    return () => clearInterval(t);
  }, [items.length]);
  if (items.length === 0) return null;
  const b = items[i % items.length];
  const tujuan = tujuanBanner(b);
  const gambar = <img className="spanduk-img" src={b.image_url} alt={b.title} />;
  return (
    <div className="spanduk">
      {tujuan?.to ? <Link to={tujuan.to}>{gambar}</Link> : tujuan?.href ? <a href={tujuan.href} rel="noopener noreferrer">{gambar}</a> : gambar}
      {items.length > 1 && (
        <div className="titik">
          {items.map((_, n) => (
            <button key={n} className={n === i % items.length ? 'on' : ''} onClick={() => setI(n)} aria-label={'Banner ' + (n + 1)} />
          ))}
        </div>
      )}
    </div>
  );
}

function Bagian({ judul, items, ke }: { judul: string; items: Produk[]; ke: string }) {
  if (items.length === 0) return null;
  return (
    <section className="bagian">
      <div className="row between">
        <h2>{judul}</h2>
        <Link to={ke}>Lihat semua</Link>
      </div>
      <GridProduk items={items} />
    </section>
  );
}

export default function Home() {
  useJudul('');
  const { data, loading, error } = useFetch<Beranda>('/home');
  if (loading) return <Loading />;
  if (error) return <ErrorBox message={error} />;
  if (!data) return null;
  return (
    <div>
      <Spanduk items={data.banners} />
      {data.categories.length > 0 && (
        <section className="bagian">
          <h2>Kategori</h2>
          <div className="kat-grid">
            {data.categories.map((k) => (
              <Link key={k.id} to={'/cari?category=' + k.slug} className="kat-kartu">
                <Gambar src={k.icon_url ?? k.image_url} nama={k.name} kelas="kat-img" />
                <span>{k.name}</span>
              </Link>
            ))}
          </div>
        </section>
      )}
      <Bagian judul="Pilihan Nexora" items={data.featured} ke="/cari" />
      <Bagian judul="Terlaris" items={data.best_sellers} ke="/cari?sort=best_selling" />
      <Bagian judul="Terbaru" items={data.new_arrivals} ke="/cari?sort=newest" />
    </div>
  );
}