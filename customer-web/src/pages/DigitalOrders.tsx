import { useCallback, useEffect, useRef, useState } from 'react';
import { Link, useParams } from 'react-router-dom';
import { request } from '../api';
import { Hitung, kelasStatusDigital, labelStatusDigital, salin, type PesananDigital } from '../digital';
import { pesanGalat } from '../errors';
import { rupiah, waktu } from '../format';
import { useJudul, useList } from '../hooks';
import { ErrorBox, Info, Loading, Pagination } from '../ui';

const STATUS: [string, string][] = [['', 'Semua status'], ...Object.entries(labelStatusDigital)];

export function DaftarDigital() {
  useJudul('Riwayat transaksi digital');
  const [status, setStatus] = useState('');
  const { items, meta, loading, error, setPage, reload } = useList<PesananDigital>('/ppob/orders', { status: status || undefined }, 15);
  return (
    <div>
      <div className="row between bagian-judul">
        <h1>Transaksi digital</h1>
        <Link to="/digital">Isi ulang baru</Link>
      </div>
      <div className="bagian-judul">
        <select className="auto" value={status} onChange={(e) => setStatus(e.target.value)} aria-label="Filter status">
          {STATUS.map(([v, l]) => (
            <option key={v} value={v}>
              {l}
            </option>
          ))}
        </select>
      </div>
      {error && <ErrorBox message={error} onRetry={reload} />}
      {loading && items.length === 0 && <Loading />}
      {!loading && !error && items.length === 0 && <div className="card pad muted">Belum ada transaksi.</div>}
      {items.map((o) => (
        <Link key={o.id} to={'/digital/pesanan/' + o.id} className="card pad pesanan-kartu">
          <div className="row between">
            <strong>{o.product.name}</strong>
            <span className={'badge ' + (kelasStatusDigital[o.status] ?? 'info')}>{labelStatusDigital[o.status] ?? o.status}</span>
          </div>
          <div className="muted">
            {o.customer_id.replace('|', ' / ')} | {waktu(o.created_at)}
          </div>
          <div className="row between">
            <span className="muted">{o.number}</span>
            <strong>{rupiah(o.gross_amount)}</strong>
          </div>
        </Link>
      ))}
      <Pagination meta={meta} onPage={setPage} />
    </div>
  );
}

const AKTIF = ['pending_payment', 'paid', 'processing'];

export function DetailDigital() {
  const { id = '' } = useParams();
  useJudul('Transaksi digital');
  const [o, setO] = useState<PesananDigital | null>(null);
  const [err, setErr] = useState<string | null>(null);
  const [aksiErr, setAksiErr] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const [tersalin, setTersalin] = useState('');
  const statusRef = useRef('');

  const muat = useCallback(async () => {
    try {
      const j = await request('GET', '/ppob/orders/' + id);
      const d = j.data as PesananDigital;
      statusRef.current = d.status;
      setO(d);
      setErr(null);
    } catch (e) {
      setErr(pesanGalat(e));
    }
  }, [id]);

  useEffect(() => {
    void muat();
    const t = setInterval(() => {
      if (!document.hidden && (statusRef.current === '' || AKTIF.includes(statusRef.current))) void muat();
    }, 6000);
    return () => clearInterval(t);
  }, [muat]);

  const batalkan = async () => {
    if (!window.confirm('Batalkan pesanan ini?')) return;
    setBusy(true);
    setAksiErr(null);
    try {
      await request('POST', '/ppob/orders/' + id + '/cancel');
      await muat();
    } catch (e) {
      setAksiErr(pesanGalat(e));
    } finally {
      setBusy(false);
    }
  };

  const tombolSalin = (teks: string, kunci: string) => (
    <button
      className="btn sm"
      onClick={() =>
        void salin(teks).then((ok) => {
          if (ok) {
            setTersalin(kunci);
            setTimeout(() => setTersalin(''), 2000);
          }
        })
      }
    >
      {tersalin === kunci ? 'Tersalin' : 'Salin'}
    </button>
  );

  if (err && !o) return <ErrorBox message={err} onRetry={() => void muat()} />;
  if (!o) return <Loading />;

  const p = o.payment;
  const menunggu = o.status === 'pending_payment';
  const mandiri = p.bank === 'mandiri';
  const d = o.bill;

  return (
    <div className="stack">
      <div className="row between">
        <h1>{o.product.name}</h1>
        <span className={'badge ' + (kelasStatusDigital[o.status] ?? 'info')}>{labelStatusDigital[o.status] ?? o.status}</span>
      </div>
      <Link to="/digital/pesanan">Kembali ke riwayat</Link>
      {aksiErr && <ErrorBox message={aksiErr} />}
      <div className={o.status === 'success' ? 'ok-box' : 'info-box'}>{o.message}</div>

      {menunggu && (
        <div className="card pad stack">
          <div className="row between">
            <h2>Selesaikan pembayaran</h2>
            <span>
              Sisa waktu <Hitung sampai={p.expires_at} />
            </span>
          </div>
          <div className="harga-besar">{rupiah(o.gross_amount)}</div>
          {p.redirect_url && (
            <a className="btn primary" href={p.redirect_url} target="_blank" rel="noopener noreferrer">
              Pilih metode dan bayar
            </a>
          )}
          {p.va_number && (
            <div className="stack">
              {mandiri ? (
                <>
                  <div>Mandiri Bill Payment</div>
                  <div className="row">
                    <span>Kode perusahaan: <strong>{p.biller_code}</strong></span>
                    {p.biller_code && tombolSalin(p.biller_code, 'biller')}
                  </div>
                  <div className="row">
                    <span>Kode pembayaran: <strong>{p.va_number}</strong></span>
                    {tombolSalin(p.va_number, 'va')}
                  </div>
                </>
              ) : (
                <div className="row">
                  <span>
                    Virtual account {(p.bank ?? '').toUpperCase()}: <strong>{p.va_number}</strong>
                  </span>
                  {tombolSalin(p.va_number, 'va')}
                </div>
              )}
            </div>
          )}
          {(p.qr_url || p.qr_string) && (
            <div className="stack">
              {p.qr_url ? <img className="qris" src={p.qr_url} alt="Kode QRIS" /> : <div className="pre">{p.qr_string}</div>}
              <div className="muted">Scan dengan e-wallet atau m-banking yang mendukung QRIS. Status berubah otomatis setelah dibayar.</div>
            </div>
          )}
          {o.actions.cancel && (
            <div>
              <button className="btn danger" disabled={busy} onClick={() => void batalkan()}>
                Batalkan pesanan
              </button>
            </div>
          )}
        </div>
      )}

      {o.status === 'success' && o.sn && (
        <div className="card pad stack">
          <h2>Bukti transaksi</h2>
          <div className="row">
            <span>
              {o.product.type === 'pln' ? 'Token / nomor referensi' : 'Nomor seri (SN)'}: <strong className="pre">{o.sn}</strong>
            </span>
            {tombolSalin(o.sn, 'sn')}
          </div>
        </div>
      )}

      {o.refund && (
        <div className="info-box">
          {o.refund.status === 'completed'
            ? 'Dana ' + rupiah(o.refund.amount) + ' sudah dikembalikan.'
            : o.refund.status === 'failed'
              ? 'Pengembalian dana ' + rupiah(o.refund.amount) + ' sedang ditangani admin.'
              : 'Dana ' + rupiah(o.refund.amount) + ' sedang diproses untuk dikembalikan.'}
        </div>
      )}

      <div className="card pad stack">
        <h2>Rincian</h2>
        <Info
          rows={[
            ['Nomor pesanan', o.number],
            ['Produk', o.product.name],
            ['Tujuan', o.customer_id.replace('|', ' / zone ')],
            ['Nama pelanggan', d?.customer_name],
            ['Periode', d?.period],
            ['Harga', rupiah(o.price)],
            ['Biaya layanan', o.service_fee > 0 ? rupiah(o.service_fee) : null],
            ['Total', rupiah(o.gross_amount)],
            ['Dibuat', waktu(o.created_at)],
            ['Dibayar', waktu(o.paid_at)],
            ['Selesai', waktu(o.completed_at)],
          ]}
        />
      </div>
    </div>
  );
}