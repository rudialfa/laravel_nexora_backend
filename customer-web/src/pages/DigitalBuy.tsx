import { useMemo, useState, type FormEvent } from 'react';
import { Link, useNavigate, useParams } from 'react-router-dom';
import { request } from '../api';
import { adalahMobileLegends, JENIS, PilihBayar, type Bayar, type MerekDigital, type ProdukDigital } from '../digital';
import { daftarGalat } from '../errors';
import { rupiah } from '../format';
import { useDebounced, useFetch, useJudul, useList } from '../hooks';
import { ErrorBox, ErrorList, Field, Loading } from '../ui';

function labelTujuan(jenis: string): { label: string; hint?: string } {
  switch (jenis) {
    case 'pulsa':
    case 'data':
      return { label: 'Nomor HP', hint: 'Contoh: 081234567890' };
    case 'pln':
      return { label: 'Nomor meter atau ID pelanggan', hint: '11 atau 12 digit angka' };
    case 'etoll':
      return { label: 'Nomor tujuan', hint: 'Nomor HP e-wallet atau nomor kartu' };
    case 'game':
      return { label: 'ID pemain' };
    default:
      return { label: 'ID akun atau nomor tujuan' };
  }
}

export default function DigitalBuy() {
  const { jenis = '' } = useParams();
  const nav = useNavigate();
  const meta = JENIS.find((j) => j.kode === jenis);
  useJudul(meta?.nama ?? 'Isi ulang');

  const merek = useFetch<MerekDigital[]>('/ppob/brands?type=' + encodeURIComponent(jenis));
  const [pilihMerek, setPilihMerek] = useState<string | null>(null);
  const [cari, setCari] = useState('');
  const kata = useDebounced(cari.trim(), 400);
  const [produk, setProduk] = useState<ProdukDigital | null>(null);
  const [tujuan, setTujuan] = useState('');
  const [zona, setZona] = useState('');
  const [bayar, setBayar] = useState<Bayar>({ method: 'qris', bank: '' });
  const [busy, setBusy] = useState(false);
  const [errs, setErrs] = useState<string[]>([]);

  const daftarMerek = useMemo(() => merek.data ?? [], [merek.data]);
  const aktif = pilihMerek ?? (daftarMerek.length === 1 ? daftarMerek[0].brand : null);

  const katalog = useList<ProdukDigital>(
    '/ppob/products',
    aktif === null ? { type: '__none__' } : { type: jenis, brand: aktif ?? undefined, q: kata || undefined },
    100,
  );

  const ml = adalahMobileLegends(aktif) && jenis === 'game';
  const t = labelTujuan(jenis);

  const kirim = async (e: FormEvent) => {
    e.preventDefault();
    if (!produk) return setErrs(['Pilih nominal atau produk dulu.']);
    let id = tujuan.trim();
    if (ml) {
      if (!/^\d{4,15}$/.test(id) || !/^\d{1,6}$/.test(zona.trim())) return setErrs(['Isi User ID dan Zone ID dengan angka.']);
      id = id + '|' + zona.trim();
    }
    if (id === '') return setErrs([t.label + ' wajib diisi.']);
    if (!window.confirm('Beli ' + produk.name + ' untuk ' + id.replace('|', ' (zone ') + (ml ? ')' : '') + ' seharga ' + rupiah(produk.price) + '? Pastikan tujuan sudah benar, transaksi tidak bisa dibatalkan setelah dibayar.')) return;
    setBusy(true);
    setErrs([]);
    try {
      const j = await request('POST', '/ppob/orders', { body: { product: produk.id, customer_id: id, method: bayar.method, bank: bayar.bank || undefined } });
      nav('/digital/pesanan/' + (j.data as { id: string }).id);
    } catch (x) {
      setErrs(daftarGalat(x));
    } finally {
      setBusy(false);
    }
  };

  if (!meta) return <div className="card pad">Layanan tidak dikenal. <Link to="/digital">Kembali</Link></div>;
  if (merek.loading) return <Loading />;
  if (merek.error) return <ErrorBox message={merek.error} />;

  return (
    <div className="stack">
      <div className="row between">
        <h1>{meta.nama}</h1>
        <Link to="/digital">Semua layanan</Link>
      </div>

      {daftarMerek.length === 0 && <div className="card pad muted">Belum ada produk untuk layanan ini.</div>}

      {daftarMerek.length > 1 && (
        <div className="row">
          {daftarMerek.map((m) => (
            <button
              key={(m.brand ?? '') + (m.category ?? '')}
              className={'btn' + (aktif === m.brand ? ' primary' : '')}
              onClick={() => {
                setPilihMerek(m.brand);
                setProduk(null);
                setCari('');
              }}
            >
              {m.brand}
            </button>
          ))}
        </div>
      )}

      {aktif !== null && (
        <form className="card pad stack" onSubmit={kirim}>
          <ErrorList items={errs} />
          {ml ? (
            <div className="row">
              <Field label="User ID">
                <input inputMode="numeric" value={tujuan} onChange={(e) => setTujuan(e.target.value)} maxLength={15} />
              </Field>
              <Field label="Zone ID" hint="Angka di dalam kurung setelah User ID">
                <input inputMode="numeric" value={zona} onChange={(e) => setZona(e.target.value)} maxLength={6} />
              </Field>
            </div>
          ) : (
            <Field label={t.label} hint={t.hint}>
              <input value={tujuan} onChange={(e) => setTujuan(e.target.value)} maxLength={50} autoComplete="off" />
            </Field>
          )}

          {(katalog.items.length > 12 || kata !== '') && <input placeholder="Cari produk" value={cari} onChange={(e) => setCari(e.target.value)} />}
          {katalog.error && <ErrorBox message={katalog.error} onRetry={katalog.reload} />}
          {katalog.loading && katalog.items.length === 0 && <Loading />}
          {!katalog.loading && !katalog.error && katalog.items.length === 0 && <div className="muted">Produk tidak ditemukan.</div>}
          <div className="grid-produk-digital">
            {katalog.items.map((p) => (
              <button type="button" key={p.id} className={'pilih-produk' + (produk?.id === p.id ? ' on' : '')} onClick={() => setProduk(p)}>
                <strong>{p.name}</strong>
                {p.description && <span className="muted potong">{p.description}</span>}
                <span>{rupiah(p.price)}</span>
              </button>
            ))}
          </div>

          <PilihBayar nilai={bayar} onUbah={setBayar} />
          <div className="row between total-baris">
            <strong>Total</strong>
            <strong>{produk ? rupiah(produk.price) : '-'}</strong>
          </div>
          <div>
            <button className="btn primary" type="submit" disabled={busy || !produk}>
              {busy ? 'Memproses...' : 'Beli sekarang'}
            </button>
          </div>
        </form>
      )}
    </div>
  );
}