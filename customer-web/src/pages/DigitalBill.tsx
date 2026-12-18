import { useState, type FormEvent } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import { request } from '../api';
import { Hitung, KATEGORI_TAGIHAN, PilihBayar, type Bayar } from '../digital';
import { daftarGalat } from '../errors';
import { rupiah } from '../format';
import { useDebounced, useJudul, useList } from '../hooks';
import { ErrorBox, ErrorList, Field, Info, Loading } from '../ui';

type Layanan = { code: string; name: string; category: string };

type Cek = {
  id: string;
  product: { code: string; name: string; category: string };
  customer_id: string;
  detail: { customer_name?: string; period?: string; bill?: number; admin_fee?: number; service_fee?: number; total?: number; info?: Record<string, string | number>; bills?: Record<string, string | number>[] };
  total: number;
  expires_at: string | null;
};

const NAMA_BULAN = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];

export default function DigitalBill() {
  useJudul('Tagihan');
  const nav = useNavigate();
  const [kategori, setKategori] = useState('pln');
  const [cari, setCari] = useState('');
  const kata = useDebounced(cari.trim(), 400);
  const daftar = useList<Layanan>('/ppob/pasca/products', { category: kategori, q: kata || undefined }, 100);
  const [layanan, setLayanan] = useState<Layanan | null>(null);
  const [nomor, setNomor] = useState('');
  const [bulan, setBulan] = useState(new Date().getMonth() + 1);
  const [tahun, setTahun] = useState(new Date().getFullYear());
  const [cek, setCek] = useState<Cek | null>(null);
  const [bayar, setBayar] = useState<Bayar>({ method: 'qris', bank: '' });
  const [busy, setBusy] = useState(false);
  const [errs, setErrs] = useState<string[]>([]);

  const cekTagihan = async (e: FormEvent) => {
    e.preventDefault();
    if (!layanan) return setErrs(['Pilih layanan dulu.']);
    setBusy(true);
    setErrs([]);
    setCek(null);
    try {
      const body: Record<string, unknown> = { product: layanan.code, customer_id: nomor.trim() };
      if (layanan.category === 'bpjs') body.month = bulan;
      if (layanan.category === 'pbb') body.year = tahun;
      const j = await request('POST', '/ppob/pasca/inquiry', { body });
      setCek(j.data as Cek);
    } catch (x) {
      setErrs(daftarGalat(x));
    } finally {
      setBusy(false);
    }
  };

  const buatPesanan = async () => {
    if (!cek) return;
    if (!window.confirm('Bayar tagihan ' + cek.product.name + ' atas nama ' + (cek.detail.customer_name || cek.customer_id) + ' sebesar ' + rupiah(cek.total) + '? Setelah pembayaran diterima, tagihan akan dibayarkan otomatis dan tidak bisa dibatalkan.')) return;
    setBusy(true);
    setErrs([]);
    try {
      const j = await request('POST', '/ppob/pasca/orders', { body: { inquiry: cek.id, method: bayar.method, bank: bayar.bank || undefined } });
      nav('/digital/pesanan/' + (j.data as { id: string }).id);
    } catch (x) {
      setErrs(daftarGalat(x));
    } finally {
      setBusy(false);
    }
  };

  const d = cek?.detail;

  return (
    <div className="stack">
      <div className="row between">
        <h1>Tagihan</h1>
        <Link to="/digital">Semua layanan</Link>
      </div>
      <div className="row">
        {KATEGORI_TAGIHAN.map(([k, l]) => (
          <button
            key={k}
            className={'btn' + (kategori === k ? ' primary' : '')}
            onClick={() => {
              setKategori(k);
              setLayanan(null);
              setCek(null);
              setCari('');
            }}
          >
            {l}
          </button>
        ))}
      </div>

      <form className="card pad stack" onSubmit={cekTagihan}>
        <ErrorList items={errs} />
        {(daftar.items.length > 12 || kata !== '') && <input placeholder="Cari layanan" value={cari} onChange={(e) => setCari(e.target.value)} />}
        {daftar.error && <ErrorBox message={daftar.error} onRetry={daftar.reload} />}
        {daftar.loading && daftar.items.length === 0 && <Loading />}
        {!daftar.loading && !daftar.error && daftar.items.length === 0 && <div className="muted">Belum ada layanan di kategori ini.</div>}
        <div className="grid-produk-digital">
          {daftar.items.map((p) => (
            <button
              type="button"
              key={p.code}
              className={'pilih-produk' + (layanan?.code === p.code ? ' on' : '')}
              onClick={() => {
                setLayanan(p);
                setCek(null);
              }}
            >
              <strong>{p.name}</strong>
            </button>
          ))}
        </div>
        {layanan && (
          <>
            <Field label="Nomor pelanggan" hint="ID pelanggan atau nomor yang tertera di tagihan">
              <input value={nomor} onChange={(e) => setNomor(e.target.value)} maxLength={40} autoComplete="off" />
            </Field>
            {layanan.category === 'bpjs' && (
              <Field label="Bayar untuk berapa bulan ke depan (periode)">
                <select value={bulan} onChange={(e) => setBulan(Number(e.target.value))}>
                  {NAMA_BULAN.map((n, i) => (
                    <option key={n} value={i + 1}>
                      {n}
                    </option>
                  ))}
                </select>
              </Field>
            )}
            {layanan.category === 'pbb' && (
              <Field label="Tahun pajak">
                <input type="number" min={2020} max={2100} value={tahun} onChange={(e) => setTahun(Number(e.target.value))} />
              </Field>
            )}
            <div>
              <button className="btn primary" type="submit" disabled={busy || nomor.trim() === ''}>
                {busy && !cek ? 'Mengecek...' : 'Cek tagihan'}
              </button>
            </div>
          </>
        )}
      </form>

      {cek && d && (
        <div className="card pad stack">
          <h2>Rincian tagihan</h2>
          <Info
            rows={[
              ['Layanan', cek.product.name],
              ['Nomor pelanggan', cek.customer_id],
              ['Nama', d.customer_name],
              ['Periode', d.period],
              ['Tagihan', rupiah(d.bill ?? 0)],
              ['Biaya admin', rupiah(d.admin_fee ?? 0)],
              ['Biaya layanan', rupiah(d.service_fee ?? 0)],
            ]}
          />
          {d.info && Object.keys(d.info).length > 0 && (
            <details>
              <summary>Informasi lain</summary>
              <Info rows={Object.entries(d.info).map(([k, v]): [string, string] => [k.replace(/_/g, ' '), String(v)])} />
            </details>
          )}
          <div className="row between total-baris">
            <strong>Total bayar</strong>
            <strong>{rupiah(cek.total)}</strong>
          </div>
          <div className="muted">
            Hasil cek berlaku sampai <Hitung sampai={cek.expires_at} />. Setelah itu cek ulang.
          </div>
          <PilihBayar nilai={bayar} onUbah={setBayar} />
          <div>
            <button className="btn primary" disabled={busy} onClick={() => void buatPesanan()}>
              {busy ? 'Memproses...' : 'Lanjut bayar'}
            </button>
          </div>
        </div>
      )}
    </div>
  );
}