import { useEffect, useState, type FormEvent } from 'react';
import { Link } from 'react-router-dom';
import { request } from '../api';
import { daftarGalat, pesanGalat } from '../errors';
import { tanggal } from '../format';
import { useJudul } from '../hooks';
import { Gambar } from '../kartu';
import { ErrorBox, ErrorList, Loading } from '../ui';

type ItemProduk = {
  order: { id: string; number: string };
  variant_id: string;
  product: { name: string; slug: string | null; image_url: string | null };
  variant_name: string;
  quantity: number;
  review_until: string | null;
};
type ItemToko = { order: { id: string; number: string }; store: { id: string | null; name: string | null }; review_until: string | null };
type Pending = { products: ItemProduk[]; stores: ItemToko[] };

function Bintang({ nilai, onUbah }: { nilai: number; onUbah: (n: number) => void }) {
  return (
    <div className="bintang-input" role="radiogroup" aria-label="Rating">
      {[1, 2, 3, 4, 5].map((n) => (
        <button key={n} type="button" className={n <= nilai ? 'on' : ''} onClick={() => onUbah(n)} aria-label={n + ' bintang'}>
          {'\u2605'}
        </button>
      ))}
    </div>
  );
}

function FormProduk({ it, onSelesai }: { it: ItemProduk; onSelesai: () => void }) {
  const [rating, setRating] = useState(5);
  const [komentar, setKomentar] = useState('');
  const [anonim, setAnonim] = useState(false);
  const [foto, setFoto] = useState<File[]>([]);
  const [busy, setBusy] = useState(false);
  const [errs, setErrs] = useState<string[]>([]);

  const pilihFoto = (fs: FileList | null) => {
    const d = Array.from(fs ?? []);
    if (d.length > 5) return setErrs(['Maksimal 5 foto.']);
    for (const f of d) {
      if (!['image/jpeg', 'image/png', 'image/webp'].includes(f.type)) return setErrs(['Foto harus berformat JPG, PNG, atau WEBP.']);
      if (f.size > 5 * 1024 * 1024) return setErrs(['Ukuran tiap foto maksimal 5 MB.']);
    }
    setErrs([]);
    setFoto(d);
  };

  const kirim = async (e: FormEvent) => {
    e.preventDefault();
    setBusy(true);
    setErrs([]);
    try {
      const form = new FormData();
      form.append('variant_id', it.variant_id);
      form.append('rating', String(rating));
      if (komentar.trim() !== '') form.append('comment', komentar.trim());
      form.append('is_anonymous', anonim ? '1' : '0');
      foto.forEach((f) => form.append('photos[]', f));
      await request('POST', '/orders/' + it.order.id + '/reviews', { form });
      onSelesai();
    } catch (x) {
      setErrs(daftarGalat(x));
    } finally {
      setBusy(false);
    }
  };

  return (
    <form className="card pad stack" onSubmit={kirim}>
      <div className="row" style={{ flexWrap: 'nowrap' }}>
        <Gambar src={it.product.image_url} nama={it.product.name} kelas="item-img" />
        <div className="grow">
          <div>{it.product.slug ? <Link to={'/produk/' + it.product.slug}>{it.product.name}</Link> : it.product.name}</div>
          <div className="muted">
            {it.variant_name} | pesanan {it.order.number}
          </div>
          {it.review_until && <div className="muted">Bisa diulas sampai {tanggal(it.review_until)}</div>}
        </div>
      </div>
      <ErrorList items={errs} />
      <Bintang nilai={rating} onUbah={setRating} />
      <textarea rows={3} placeholder="Ceritakan pengalaman Anda dengan produk ini (opsional)" value={komentar} onChange={(e) => setKomentar(e.target.value)} maxLength={1000} />
      <input type="file" accept="image/jpeg,image/png,image/webp" multiple onChange={(e) => pilihFoto(e.target.files)} />
      <label className="check">
        <input type="checkbox" checked={anonim} onChange={(e) => setAnonim(e.target.checked)} />
        Tampilkan sebagai anonim
      </label>
      <div>
        <button className="btn primary" type="submit" disabled={busy}>
          {busy ? 'Mengirim...' : 'Kirim ulasan'}
        </button>
      </div>
    </form>
  );
}

function FormToko({ it, onSelesai }: { it: ItemToko; onSelesai: () => void }) {
  const [rating, setRating] = useState(5);
  const [komentar, setKomentar] = useState('');
  const [busy, setBusy] = useState(false);
  const [errs, setErrs] = useState<string[]>([]);

  const kirim = async (e: FormEvent) => {
    e.preventDefault();
    setBusy(true);
    setErrs([]);
    try {
      await request('POST', '/orders/' + it.order.id + '/store-review', { body: { rating, comment: komentar.trim() || undefined } });
      onSelesai();
    } catch (x) {
      setErrs(daftarGalat(x));
    } finally {
      setBusy(false);
    }
  };

  return (
    <form className="card pad stack" onSubmit={kirim}>
      <div>
        <strong>{it.store.name}</strong> <span className="muted">| pesanan {it.order.number}</span>
        {it.review_until && <div className="muted">Bisa diulas sampai {tanggal(it.review_until)}</div>}
      </div>
      <ErrorList items={errs} />
      <Bintang nilai={rating} onUbah={setRating} />
      <textarea rows={2} placeholder="Bagaimana pelayanan toko ini? (opsional)" value={komentar} onChange={(e) => setKomentar(e.target.value)} maxLength={1000} />
      <div>
        <button className="btn primary" type="submit" disabled={busy}>
          {busy ? 'Mengirim...' : 'Kirim ulasan toko'}
        </button>
      </div>
    </form>
  );
}

export default function MyReviews() {
  useJudul('Ulasan saya');
  const [d, setD] = useState<Pending | null>(null);
  const [err, setErr] = useState<string | null>(null);
  const [tick, setTick] = useState(0);

  useEffect(() => {
    let batal = false;
    request('GET', '/reviews/pending')
      .then((j) => {
        if (!batal) {
          setD(j.data as Pending);
          setErr(null);
        }
      })
      .catch((e) => {
        if (!batal) setErr(pesanGalat(e));
      });
    return () => {
      batal = true;
    };
  }, [tick]);

  const muat = () => setTick((t) => t + 1);

  if (err) return <ErrorBox message={err} onRetry={muat} />;
  if (!d) return <Loading />;

  return (
    <div className="stack">
      <h1>Ulasan saya</h1>
      <div className="muted">Pesanan yang sudah selesai bisa diulas dalam 30 hari.</div>
      {d.products.length === 0 && d.stores.length === 0 && (
        <div className="card pad">
          Tidak ada yang perlu diulas. <Link to="/pesanan">Lihat pesanan</Link>
        </div>
      )}
      {d.products.length > 0 && <h2>Produk</h2>}
      {d.products.map((it) => (
        <FormProduk key={it.order.id + it.variant_id} it={it} onSelesai={muat} />
      ))}
      {d.stores.length > 0 && <h2>Toko</h2>}
      {d.stores.map((it) => (
        <FormToko key={it.order.id} it={it} onSelesai={muat} />
      ))}
    </div>
  );
}