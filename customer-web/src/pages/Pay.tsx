import { useCallback, useEffect, useRef, useState } from 'react';
import { Link, useParams } from 'react-router-dom';
import { ApiError, request } from '../api';
import { pesanGalat } from '../errors';
import { rupiah, waktu } from '../format';
import { useJudul } from '../hooks';
import { bayarTersimpan } from '../lanjut';
import { ErrorBox, Loading } from '../ui';
import type { Pembayaran, Tagihan } from '../types';

const BANK: [string, string][] = [
  ['bca', 'BCA'],
  ['bni', 'BNI'],
  ['bri', 'BRI'],
  ['permata', 'Permata'],
];

function Hitung({ sampai }: { sampai: string | null }) {
  const [now, setNow] = useState(Date.now());
  useEffect(() => {
    const t = setInterval(() => setNow(Date.now()), 1000);
    return () => clearInterval(t);
  }, []);
  if (!sampai) return null;
  const sisa = Math.max(0, Math.floor((new Date(sampai).getTime() - now) / 1000));
  const j = Math.floor(sisa / 3600);
  const m = Math.floor((sisa % 3600) / 60);
  const d = sisa % 60;
  const dua = (n: number) => String(n).padStart(2, '0');
  return <strong>{dua(j) + ':' + dua(m) + ':' + dua(d)}</strong>;
}

async function salin(teks: string): Promise<boolean> {
  try {
    await navigator.clipboard.writeText(teks);
    return true;
  } catch {
    return false;
  }
}

export default function Pay() {
  const { id = '' } = useParams();
  useJudul('Pembayaran');
  const [t, setT] = useState<Tagihan | null>(null);
  const [p, setP] = useState<Pembayaran | null>(null);
  const [err, setErr] = useState<string | null>(null);
  const [aksiErr, setAksiErr] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const [metode, setMetode] = useState<'bank_transfer' | 'qris'>('bank_transfer');
  const [bank, setBank] = useState('bca');
  const [tersalin, setTersalin] = useState(false);
  const berhenti = useRef(false);

  const muat = useCallback(async () => {
    try {
      const j = await request('GET', '/checkout/' + id);
      setT(j.data as Tagihan);
      setErr(null);
      try {
        const k = await request('GET', '/checkout/' + id + '/payment');
        setP(k.data as Pembayaran);
      } catch (e) {
        if (!(e instanceof ApiError && e.status === 404)) throw e;
        setP(null);
      }
    } catch (e) {
      setErr(pesanGalat(e));
    }
  }, [id]);

  useEffect(() => {
    berhenti.current = false;
    void muat();
    const iv = setInterval(() => {
      if (!berhenti.current && !document.hidden) void muat();
    }, 6000);
    return () => {
      berhenti.current = true;
      clearInterval(iv);
    };
  }, [muat]);

  useEffect(() => {
    if (t && t.status !== 'pending_payment') bayarTersimpan.clear();
  }, [t]);

  const bayar = async () => {
    setBusy(true);
    setAksiErr(null);
    try {
      const body = metode === 'bank_transfer' ? { method: metode, bank } : { method: metode };
      const j = await request('POST', '/checkout/' + id + '/pay', { body });
      setP(j.data as Pembayaran);
    } catch (e) {
      setAksiErr(pesanGalat(e));
    } finally {
      setBusy(false);
    }
  };

  if (err && !t) return <ErrorBox message={err} onRetry={() => void muat()} />;
  if (!t) return <Loading />;

  const lunas = t.status === 'paid';
  const menunggu = t.status === 'pending_payment';
  const aktif = menunggu && p && p.status === 'pending' && p.expires_at && new Date(p.expires_at).getTime() > Date.now();

  return (
    <div className="stack">
      <h1>Pembayaran {t.number}</h1>
      {err && <ErrorBox message={err} onRetry={() => void muat()} />}

      {lunas && (
        <div className="ok-box">
          <strong>Pembayaran diterima.</strong> Terima kasih! Pesanan Anda akan segera diproses penjual.
          <div className="row" style={{ marginTop: 8 }}>
            <Link className="btn primary" to="/cari">Lanjut belanja</Link>
          </div>
        </div>
      )}
      {!lunas && !menunggu && (
        <div className="error-box">
          <span>Checkout ini sudah ditutup ({t.status}). Stok dikembalikan; silakan belanja ulang dari keranjang.</span>
          <Link className="btn" to="/keranjang">Ke keranjang</Link>
        </div>
      )}

      {menunggu && (
        <div className="card pad stack">
          <div className="row between">
            <span>Bayar sebelum</span>
            <span>{waktu(t.payment_expires_at)} (sisa <Hitung sampai={t.payment_expires_at} />)</span>
          </div>
          <div className="row between">
            <span className="muted">Total tagihan</span>
            <span className="harga-besar">{rupiah(t.grand_total)}</span>
          </div>
        </div>
      )}

      {menunggu && aktif && p && (
        <div className="card pad stack">
          {p.method === 'bank_transfer' ? (
            <>
              <h2>Transfer virtual account {(p.bank ?? '').toUpperCase()}</h2>
              <div className="va-kotak">
                <span className="va-nomor">{p.va_number}</span>
                <button
                  className="btn sm"
                  onClick={() =>
                    void salin(p.va_number ?? '').then((ok) => {
                      setTersalin(ok);
                      setTimeout(() => setTersalin(false), 2000);
                    })
                  }
                >
                  {tersalin ? 'Tersalin' : 'Salin'}
                </button>
              </div>
              <div className="muted">Transfer tepat {rupiah(p.gross_amount)} lewat ATM, m-banking, atau internet banking. Status akan berubah otomatis setelah pembayaran diterima.</div>
            </>
          ) : (
            <>
              <h2>Bayar dengan QRIS</h2>
              {p.qr_url ? <img className="qris" src={p.qr_url} alt="Kode QRIS" /> : <div className="pre">{p.qr_string}</div>}
              <div className="muted">Scan dengan aplikasi e-wallet atau m-banking yang mendukung QRIS. Nominal {rupiah(p.gross_amount)}. Status berubah otomatis setelah dibayar.</div>
            </>
          )}
          <div className="muted">Halaman ini memeriksa status pembayaran otomatis. Jangan tutup sebelum selesai, atau kembali lewat tautan "Lanjutkan pembayaran" di keranjang dan akun.</div>
        </div>
      )}

      {menunggu && !aktif && (
        <div className="card pad stack">
          <h2>Pilih metode pembayaran</h2>
          {p && p.status !== 'pending' && <div className="muted">Tagihan sebelumnya tidak aktif lagi. Pilih metode untuk membuat tagihan baru.</div>}
          <label className="check">
            <input type="radio" checked={metode === 'bank_transfer'} onChange={() => setMetode('bank_transfer')} />
            Transfer bank (virtual account)
          </label>
          {metode === 'bank_transfer' && (
            <select value={bank} onChange={(e) => setBank(e.target.value)} aria-label="Pilih bank">
              {BANK.map(([v, l]) => (
                <option key={v} value={v}>
                  {l}
                </option>
              ))}
            </select>
          )}
          <label className="check">
            <input type="radio" checked={metode === 'qris'} onChange={() => setMetode('qris')} />
            QRIS
          </label>
          {aksiErr && <ErrorBox message={aksiErr} />}
          <div>
            <button className="btn primary" disabled={busy} onClick={() => void bayar()}>
              {busy ? 'Membuat tagihan...' : 'Bayar ' + rupiah(t.grand_total)}
            </button>
          </div>
        </div>
      )}

      <div className="card pad stack">
        <h2>Rincian pesanan</h2>
        {t.orders.map((o) => (
          <div key={o.id} className="stack">
            <strong>{o.store.name}</strong>
            {o.items.map((i, n) => (
              <div key={n} className="row between">
                <span>
                  {i.product_name} <span className="muted">({i.variant_name}) x{i.quantity}</span>
                </span>
                <span>{rupiah(i.subtotal)}</span>
              </div>
            ))}
            <div className="row between muted"><span>Ongkos kirim</span><span>{rupiah(o.shipping_cost)}</span></div>
          </div>
        ))}
        <div className="row between"><span className="muted">Subtotal</span><span>{rupiah(t.subtotal)}</span></div>
        <div className="row between"><span className="muted">Ongkos kirim</span><span>{rupiah(t.shipping_total)}</span></div>
        {t.discount_total > 0 && <div className="row between"><span className="muted">Diskon</span><span>-{rupiah(t.discount_total)}</span></div>}
        {t.service_fee > 0 && <div className="row between"><span className="muted">Biaya layanan</span><span>{rupiah(t.service_fee)}</span></div>}
        <div className="row between total-baris"><strong>Total</strong><strong>{rupiah(t.grand_total)}</strong></div>
      </div>
    </div>
  );
}