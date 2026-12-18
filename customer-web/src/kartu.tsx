import { Link } from 'react-router-dom';
import { bilangan, rupiah } from './format';
import type { Kategori, Produk } from './types';

export function Gambar({ src, nama, kelas }: { src: string | null | undefined; nama: string; kelas?: string }) {
  if (!src) return <div className={'img-kosong ' + (kelas ?? '')}>{nama.slice(0, 1).toUpperCase()}</div>;
  return <img className={kelas} src={src} alt={nama} loading="lazy" />;
}

export function hargaProduk(p: { price_min: number; price_max: number }): string {
  return p.price_min === p.price_max ? rupiah(p.price_min) : 'Mulai ' + rupiah(p.price_min);
}

export function KartuProduk({ p }: { p: Produk }) {
  return (
    <Link to={'/produk/' + p.slug} className="kartu">
      <Gambar src={p.image_url} nama={p.name} kelas="kartu-img" />
      <div className="kartu-isi">
        <div className="kartu-nama">{p.name}</div>
        <div className="kartu-harga">{hargaProduk(p)}</div>
        <div className="kartu-meta">
          {p.rating_count > 0 ? '\u2605 ' + p.rating_avg.toFixed(1) + ' | ' : ''}
          Terjual {bilangan(p.sold_count)}
        </div>
        <div className="kartu-meta">{p.store.city ? p.store.city + ' | ' : ''}{p.store.name}</div>
      </div>
    </Link>
  );
}

export function GridProduk({ items }: { items: Produk[] }) {
  return (
    <div className="grid-produk">
      {items.map((p) => (
        <KartuProduk key={p.id} p={p} />
      ))}
    </div>
  );
}

/** Pohon kategori menjadi daftar datar dengan awalan menjorok, untuk kotak pilihan. */
export function ratakan(k: Kategori[], tingkat = 0): { slug: string; label: string }[] {
  const hasil: { slug: string; label: string }[] = [];
  for (const x of k) {
    hasil.push({ slug: x.slug, label: '\u00a0\u00a0'.repeat(tingkat) + x.name });
    if (x.children && x.children.length > 0) hasil.push(...ratakan(x.children, tingkat + 1));
  }
  return hasil;
}