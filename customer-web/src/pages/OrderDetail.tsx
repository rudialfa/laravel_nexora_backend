import { useCallback, useEffect, useState, type FormEvent } from 'react';
import { Link, useNavigate, useParams } from 'react-router-dom';
import { request } from '../api';
import { daftarGalat, pesanGalat } from '../errors';
import { kelasStatusPesanan, labelAlasan, labelKirim, labelStatusPesanan, rupiah, waktu } from '../format';
import { useJudul } from '../hooks';
import { Gambar } from '../kartu';
import { ErrorBox, ErrorList, Field, Info, Loading, Modal } from '../ui';
import type { DetailPesanan, Komplain, Pelacakan } from '../types';

// eslint-disable-next-line @typescript-eslint/no-explicit-any
type Faktur = Record<string, any>;

function FormKomplain({ order, onSelesai, onTutup }: { order: DetailPesanan; onSelesai: (k: Komplain) => void; onTutup: () => void }) {
  const [alasan, setAlasan] = useState('not_received');
  const [uraian, setUraian] = useState('');
  const [jumlah, setJumlah] = useState('');
  const [foto, setFoto] = useState<File[]>([]);
  const [busy, setBusy] = useState(false);
  const [errs, setErrs] = useState<string[]>([]);

  const pilihFoto = (fs: FileList | null) => {
    const daftar = Array.from(fs ?? []);
    if (daftar.length > 5) return setErrs(['Maksimal 5 foto bukti.']);
    for (const f of daftar) {
      if (!['image/jpeg', 'image/png', 'image/webp'].includes(f.type)) return setErrs(['Foto harus berformat JPG, PNG, atau WEBP.']);
      if (f.size > 5 * 1024 * 1024) return setErrs(['Ukuran tiap foto maksimal 5 MB.']);
    }
    setErrs([]);
    setFoto(daftar);
  };

  const kirim = async (e: FormEvent) => {
    e.preventDefault();
    setBusy(true);
    setErrs([]);
    try {
      const form = new FormData();
      form.append('reason_code', alasan);
      form.append('description', uraian.trim());
      const n = jumlah.replace(/\D/g, '');
      if (n !== '') form.append('requested_amount', n);
      foto.forEach((f) => form.append('photos[]', f));
      const j = await request('POST', '/orders/' + order.id + '/dispute', { form });
      onSelesai(j.data as Komplain);
    } catch (x) {
      setErrs(daftarGalat(x));
    } finally {
      setBusy(false);
    }
  };

  return (
    <Modal title={'Ajukan komplain ' + order.number} onClose={onTutup}>
      <form className="stack" onSubmit={kirim}>
        <ErrorList items={errs} />
        <div className="muted">Komplain hanya bisa diajukan satu kali per pesanan, paling lambat 7 hari setelah pesanan sampai.</div>
        <Field label="Alasan">
          <select value={alasan} onChange={(e) => setAlasan(e.target.value)}>
            {Object.entries(labelAlasan).map(([v, l]) => (
              <option key={v} value={v}>
                {l}
              </option>
            ))}
          </select>
        </Field>
        <Field label="Ceritakan masalahnya" hint="Minimal 10 karakter.">
          <textarea rows={4} value={uraian} onChange={(e) => setUraian(e.target.value)} maxLength={1000} required />
        </Field>
        <Field label="Jumlah dana yang diminta (opsional)" hint={'Maksimal ' + rupiah(order.grand_total) + '. Kosongkan bila ingin penuh.'}>
          <input inputMode="numeric" value={jumlah} onChange={(e) => setJumlah(e.target.value)} />
        </Field>
        <Field label="Foto bukti (maksimal 5)">
          <input type="file" accept="image/jpeg,image/png,image/webp" multiple onChange={(e) => pilihFoto(e.target.files)} />
        </Field>
        <div className="actions">
          <button type="button" className="btn" onClick={onTutup}>
            Batal
          </button>
          <button className="btn primary" type="submit" disabled={busy}>
            {busy ? 'Mengirim...' : 'Kirim komplain'}
          </button>
        </div>
      </form>
    </Modal>
  );
}

export default function OrderDetail() {
  const { id = '' } = useParams();
  useJudul('Detail pesanan');
  const nav = useNavigate();
  const [o, setO] = useState<DetailPesanan | null>(null);
  const [lacak, setLacak] = useState<Pelacakan | null>(null);
  const [err, setErr] = useState<string | null>(null);
  const [aksiErr, setAksiErr] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const [faktur, setFaktur] = useState<Faktur | null>(null);
  const [formK, setFormK] = useState(false);

  const muat = useCallback(async () => {
    try {
      const j = await request('GET', '/orders/' + id);
      const d = j.data as DetailPesanan;
      setO(d);
      setErr(null);
      if (d.shipment) {
        try {
          const l = await request('GET', '/orders/' + id + '/tracking');
          setLacak(l.data as Pelacakan);
        } catch {
          setLacak(null);
        }
      }
    } catch (e) {
      setErr(pesanGalat(e));
    }
  }, [id]);

  useEffect(() => {
    void muat();
  }, [muat]);

  const aksi = async (jalan: () => Promise<unknown>) => {
    setBusy(true);
    setAksiErr(null);
    try {
      await jalan();
      await muat();
    } catch (e) {
      setAksiErr(pesanGalat(e));
    } finally {
      setBusy(false);
    }
  };

  const bukaFaktur = () =>
    aksi(async () => {
      const j = await request('GET', '/orders/' + id + '/invoice');
      setFaktur(j.data as Faktur);
    });

  const chatToko = () =>
    aksi(async () => {
      if (!o?.store.slug) return;
      const j = await request('POST', '/stores/' + o.store.slug + '/conversation');
      nav('/chat/' + (j.data as { id: string }).id);
    });

  if (err && !o) return <ErrorBox message={err} onRetry={() => void muat()} />;
  if (!o) return <Loading />;

  const a = o.shipping_address;
  const bisaKomplain = o.status === 'delivered' || o.status === 'completed';

  return (
    <div className="stack">
      <div className="row between">
        <h1>Pesanan {o.number}</h1>
        <span className={'badge ' + (kelasStatusPesanan[o.status] ?? 'info')}>{labelStatusPesanan[o.status] ?? o.status}</span>
      </div>
      <Link to="/pesanan">Kembali ke daftar pesanan</Link>
      {aksiErr && <ErrorBox message={aksiErr} />}

      {o.status === 'pending_payment' && o.checkout_id && (
        <div className="info-box">
          Pesanan ini belum dibayar. <Link to={'/bayar/' + o.checkout_id}>Bayar sekarang</Link>
        </div>
      )}
      {o.status === 'delivered' && o.auto_complete_at && <div className="info-box">Jika tidak dikonfirmasi, pesanan selesai otomatis pada {waktu(o.auto_complete_at)}.</div>}

      <div className="card pad row">
        {o.actions.complete && (
          <button
            className="btn primary"
            disabled={busy}
            onClick={() => {
              if (window.confirm('Konfirmasi bahwa pesanan sudah Anda terima dengan baik? Dana akan diteruskan ke penjual.')) void aksi(() => request('POST', '/orders/' + id + '/complete'));
            }}
          >
            Pesanan sudah diterima
          </button>
        )}
        {o.actions.cancel && (
          <button
            className="btn danger"
            disabled={busy}
            onClick={() => {
              if (window.confirm('Batalkan checkout ini? Seluruh pesanan dalam checkout yang sama ikut dibatalkan.')) void aksi(() => request('POST', '/orders/' + id + '/cancel'));
            }}
          >
            Batalkan pesanan
          </button>
        )}
        {o.status === 'completed' && (
          <Link className="btn" to="/ulasan">
            Beri ulasan
          </Link>
        )}
        {bisaKomplain && (
          <button className="btn" disabled={busy} onClick={() => setFormK(true)}>
            Ajukan komplain
          </button>
        )}
        {o.paid_at && (
          <button className="btn" disabled={busy} onClick={() => void bukaFaktur()}>
            Faktur
          </button>
        )}
        <button className="btn" disabled={busy || !o.store.slug} onClick={() => void chatToko()}>
          Chat penjual
        </button>
      </div>

      <div className="card pad stack">
        <h2>
          {o.store.slug ? <Link to={'/toko/' + o.store.slug}>{o.store.name}</Link> : o.store.name}
        </h2>
        {o.items.map((i, n) => (
          <div key={n} className="row" style={{ flexWrap: 'nowrap' }}>
            <Gambar src={i.image_url} nama={i.product_name} kelas="item-img" />
            <div className="grow">
              <div>{i.product_name}</div>
              <div className="muted">
                {i.variant_name} | {rupiah(i.unit_price)} x {i.quantity}
              </div>
            </div>
            <strong>{rupiah(i.subtotal)}</strong>
          </div>
        ))}
        <div className="row between"><span className="muted">Subtotal</span><span>{rupiah(o.subtotal)}</span></div>
        <div className="row between"><span className="muted">Ongkos kirim</span><span>{rupiah(o.shipping_cost)}</span></div>
        {o.discount_total > 0 && <div className="row between"><span className="muted">Diskon</span><span>-{rupiah(o.discount_total)}</span></div>}
        <div className="row between total-baris"><strong>Total pesanan</strong><strong>{rupiah(o.grand_total)}</strong></div>
        {o.buyer_note && <div className="muted">Catatan Anda: {o.buyer_note}</div>}
      </div>

      <div className="card pad stack">
        <h2>Pengiriman</h2>
        <Info
          rows={[
            ['Kurir', [o.courier_company, o.courier_type].filter(Boolean).join(' ').toUpperCase()],
            ['Estimasi', o.shipping_etd],
            ['Penerima', a.recipient_name + (a.phone ? ' | ' + a.phone : '')],
            ['Alamat', [a.street, a.village, a.district, a.city, a.province, a.postal_code].filter(Boolean).join(', ')],
            ['No. resi', o.shipment?.waybill_id ?? lacak?.shipment?.waybill_id],
          ]}
        />
        {lacak?.shipment && (
          <>
            <div className="row between">
              <strong>Status: {labelKirim[lacak.shipment.status] ?? lacak.shipment.status}</strong>
              <button className="btn sm" onClick={() => void muat()}>
                Segarkan
              </button>
            </div>
            {lacak.shipment.driver?.name && (
              <div className="muted">
                Kurir: {lacak.shipment.driver.name}
                {lacak.shipment.driver.plate_number ? ' | ' + lacak.shipment.driver.plate_number : ''}
                {lacak.shipment.driver.link && (
                  <>
                    {' | '}
                    <a href={lacak.shipment.driver.link} target="_blank" rel="noopener noreferrer">
                      Lacak di kurir
                    </a>
                  </>
                )}
              </div>
            )}
            <ul className="riwayat">
              {[...lacak.shipment.history].reverse().map((h, n) => (
                <li key={n}>
                  <strong>{labelKirim[h.status] ?? h.status}</strong> <span className="muted">{waktu(h.created_at)}</span>
                  {h.note && <div className="muted">{h.note}</div>}
                </li>
              ))}
            </ul>
          </>
        )}
        {!o.shipment && <div className="muted">Resi akan muncul setelah penjual menyerahkan paket ke kurir.</div>}
      </div>

      <div className="card pad stack">
        <h2>Riwayat pesanan</h2>
        <ul className="riwayat">
          {[...o.timeline].reverse().map((t, n) => (
            <li key={n}>
              <strong>{labelStatusPesanan[t.to_status] ?? t.to_status}</strong> <span className="muted">{waktu(t.created_at)}</span>
              {t.note && <div className="muted">{t.note}</div>}
            </li>
          ))}
        </ul>
      </div>

      {formK && (
        <FormKomplain
          order={o}
          onTutup={() => setFormK(false)}
          onSelesai={(k) => {
            setFormK(false);
            nav('/komplain/' + k.id);
          }}
        />
      )}
      {faktur && (
        <Modal title={String(faktur.invoice_number)} onClose={() => setFaktur(null)} wide>
          <div className="cetak stack">
            <Info
              rows={[
                ['Nomor pesanan', faktur.order_number],
                ['Nomor checkout', faktur.checkout_number],
                ['Tanggal', waktu(faktur.issued_at)],
                ['Penjual', faktur.seller?.name],
                ['Pembeli', faktur.buyer?.name],
                ['Pembayaran', faktur.payment ? [faktur.payment.method, faktur.payment.bank].filter(Boolean).join(' ').toUpperCase() + ' | ' + waktu(faktur.payment.paid_at) : '-'],
              ]}
            />
            <table className="table">
              <tbody>
                {(faktur.items as { product_name: string; variant_name: string; quantity: number; unit_price: number; subtotal: number }[]).map((i, n) => (
                  <tr key={n}>
                    <td>
                      {i.product_name} ({i.variant_name}) x{i.quantity}
                    </td>
                    <td>{rupiah(i.subtotal)}</td>
                  </tr>
                ))}
              </tbody>
            </table>
            <div className="row between"><span>Subtotal</span><span>{rupiah(faktur.totals?.subtotal)}</span></div>
            <div className="row between"><span>Ongkos kirim</span><span>{rupiah(faktur.totals?.shipping)}</span></div>
            <div className="row between"><span>Diskon</span><span>-{rupiah(faktur.totals?.discount)}</span></div>
            <div className="row between total-baris"><strong>Total pesanan</strong><strong>{rupiah(faktur.totals?.order_total)}</strong></div>
            <div className="muted">Biaya layanan {rupiah(faktur.checkout?.service_fee)} dibayar sekali per checkout. Total checkout {rupiah(faktur.checkout?.grand_total)}.</div>
          </div>
          <div className="actions">
            <button className="btn primary" onClick={() => window.print()}>
              Cetak
            </button>
          </div>
        </Modal>
      )}
    </div>
  );
}