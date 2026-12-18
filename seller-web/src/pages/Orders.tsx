import { useEffect, useState, type FormEvent } from 'react';
import { useSearchParams } from 'react-router-dom';
import { request } from '../api';
import { daftarGalat } from '../errors';
import { kelasStatusPesanan, labelStatusPesanan, rupiah, waktu } from '../format';
import { useDebounced, useFetch, useList } from '../hooks';
import { Badge, ConfirmDialog, ErrorBox, ErrorList, Field, Loading, Modal, PageTitle, Pagination } from '../ui';

type Ringkas = {
  id: string;
  number: string;
  status: string;
  items_count: number;
  first_item?: { product_name: string; variant_name: string | null; image_url: string | null } | null;
  grand_total: number;
  created_at: string;
  paid_at: string | null;
};

type Detail = {
  id: string;
  number: string;
  status: string;
  // eslint-disable-next-line @typescript-eslint/no-explicit-any
  shipping_address?: Record<string, any> | null;
  courier_company?: string | null;
  courier_type?: string | null;
  shipping_etd?: string | null;
  total_weight_gram?: number;
  subtotal: number;
  shipping_cost: number;
  discount_total: number;
  grand_total: number;
  buyer_note?: string | null;
  items: {
    product_name: string;
    variant_name: string | null;
    image_url?: string | null;
    unit_price?: number;
    price?: number;
    quantity: number;
    subtotal: number;
  }[];
  timeline?: { to_status: string; note: string | null; created_at: string }[];
  shipment?: { status: string; courier_company: string | null; courier_type: string | null; waybill_id: string | null; tracking_id: string | null } | null;
  actions?: { process?: boolean; pack?: boolean; cancel?: boolean };
};

const FILTER = ['', 'paid', 'processing', 'packed', 'shipped', 'in_transit', 'delivered', 'completed', 'cancelled'];

function alamatTeks(a: Record<string, unknown> | null | undefined): string {
  if (!a) return '-';
  const kunci = ['recipient_name', 'name', 'phone', 'address', 'detail', 'street', 'district', 'city', 'province', 'postal_code'];
  const bagian = kunci.map((k) => a[k]).filter((x) => typeof x === 'string' && x.trim() !== '') as string[];
  return bagian.length > 0 ? bagian.join(', ') : '-';
}

export default function Orders() {
  const [params, setParams] = useSearchParams();
  const status = params.get('status') ?? '';
  const [q, setQ] = useState('');
  const cari = useDebounced(q.trim());
  const [terbuka, setTerbuka] = useState<string | null>(null);
  const { items, meta, loading, error, setPage, reload } = useList<Ringkas>('/seller/orders', { status, q: cari || undefined });

  return (
    <div>
      <PageTitle title="Pesanan">
        <button className="btn" onClick={reload}>
          Muat ulang
        </button>
      </PageTitle>
      <div className="card pad">
        <div className="filters">
          <input placeholder="Cari nomor pesanan..." value={q} onChange={(e) => setQ(e.target.value)} />
          <select value={status} onChange={(e) => setParams(e.target.value ? { status: e.target.value } : {})}>
            {FILTER.map((s) => (
              <option key={s} value={s}>
                {s === '' ? 'Semua status' : labelStatusPesanan[s] ?? s}
              </option>
            ))}
          </select>
        </div>
        {error && <ErrorBox message={error} onRetry={reload} />}
        {loading && items.length === 0 && <Loading />}
        {!loading && !error && items.length === 0 && <p className="muted pad">Belum ada pesanan.</p>}
        {items.length > 0 && (
          <div className="table-wrap">
            <table className="table">
              <thead>
                <tr>
                  <th>Pesanan</th>
                  <th>Barang</th>
                  <th>Total</th>
                  <th>Status</th>
                  <th>Dibayar</th>
                </tr>
              </thead>
              <tbody>
                {items.map((o) => (
                  <tr key={o.id} className="klik" onClick={() => setTerbuka(o.id)}>
                    <td>
                      <b>{o.number}</b>
                    </td>
                    <td>
                      <div className="row">
                        {o.first_item?.image_url ? <img className="thumb" src={o.first_item.image_url} alt="" /> : <span className="thumb kosong" />}
                        <div>
                          {o.first_item?.product_name ?? '-'}
                          {o.items_count > 1 && <div className="muted">+{o.items_count - 1} barang lain</div>}
                        </div>
                      </div>
                    </td>
                    <td>{rupiah(o.grand_total)}</td>
                    <td>
                      <Badge kelas={kelasStatusPesanan[o.status] ?? 'info'} label={labelStatusPesanan[o.status] ?? o.status} />
                    </td>
                    <td>{waktu(o.paid_at)}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
        <Pagination meta={meta} onPage={setPage} />
      </div>
      {terbuka && <DetailPesanan id={terbuka} onClose={() => setTerbuka(null)} onChanged={reload} />}
    </div>
  );
}

type Dialog = null | 'process' | 'pack' | 'ship' | 'cancel';

function DetailPesanan({ id, onClose, onChanged }: { id: string; onClose: () => void; onChanged: () => void }) {
  const [tick, setTick] = useState(0);
  const { data: o, loading, error } = useFetch<Detail>('/seller/orders/' + id, tick);
  const [dialog, setDialog] = useState<Dialog>(null);

  useEffect(() => {
    // tutup dengan Escape bila tidak sedang ada dialog aksi
    const h = (e: KeyboardEvent) => {
      if (e.key === 'Escape' && dialog === null) onClose();
    };
    window.addEventListener('keydown', h);
    return () => window.removeEventListener('keydown', h);
  }, [dialog, onClose]);

  const selesai = () => {
    setTick((t) => t + 1);
    onChanged();
  };

  return (
    <Modal title={o ? 'Pesanan ' + o.number : 'Pesanan'} onClose={onClose} wide>
      {loading && !o && <Loading />}
      {error && <ErrorBox message={error} onRetry={() => setTick((t) => t + 1)} />}
      {o && (
        <div className="stack">
          <div className="row between">
            <Badge kelas={kelasStatusPesanan[o.status] ?? 'info'} label={labelStatusPesanan[o.status] ?? o.status} />
            <div className="row">
              {o.actions?.process && (
                <button className="btn primary" onClick={() => setDialog('process')}>
                  Proses pesanan
                </button>
              )}
              {o.actions?.pack && (
                <button className="btn primary" onClick={() => setDialog('pack')}>
                  Tandai dikemas
                </button>
              )}
              {o.status === 'packed' && (
                <button className="btn primary" onClick={() => setDialog('ship')}>
                  Minta kurir jemput
                </button>
              )}
              {o.actions?.cancel && (
                <button className="btn danger" onClick={() => setDialog('cancel')}>
                  Batalkan
                </button>
              )}
            </div>
          </div>

          <h3>Barang</h3>
          <div className="table-wrap">
            <table className="table">
              <tbody>
                {o.items.map((it, i) => (
                  <tr key={i}>
                    <td>
                      <div className="row">
                        {it.image_url ? <img className="thumb" src={it.image_url} alt="" /> : <span className="thumb kosong" />}
                        <div>
                          <b>{it.product_name}</b>
                          {it.variant_name && <div className="muted">{it.variant_name}</div>}
                        </div>
                      </div>
                    </td>
                    <td>
                      {it.quantity} x {rupiah(it.unit_price ?? it.price)}
                    </td>
                    <td>{rupiah(it.subtotal)}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
          <dl className="info">
            <div className="info-row">
              <dt>Subtotal</dt>
              <dd>{rupiah(o.subtotal)}</dd>
            </div>
            <div className="info-row">
              <dt>Ongkir</dt>
              <dd>{rupiah(o.shipping_cost)}</dd>
            </div>
            {o.discount_total > 0 && (
              <div className="info-row">
                <dt>Diskon</dt>
                <dd>-{rupiah(o.discount_total)}</dd>
              </div>
            )}
            <div className="info-row">
              <dt>Total</dt>
              <dd>
                <b>{rupiah(o.grand_total)}</b>
              </dd>
            </div>
          </dl>

          <h3>Pengiriman</h3>
          <dl className="info">
            <div className="info-row">
              <dt>Alamat</dt>
              <dd>{alamatTeks(o.shipping_address)}</dd>
            </div>
            <div className="info-row">
              <dt>Kurir</dt>
              <dd>{[o.courier_company, o.courier_type].filter(Boolean).join(' ').toUpperCase() || '-'}</dd>
            </div>
            <div className="info-row">
              <dt>Berat</dt>
              <dd>{o.total_weight_gram ? o.total_weight_gram + ' g' : '-'}</dd>
            </div>
            <div className="info-row">
              <dt>No. resi</dt>
              <dd>{o.shipment?.waybill_id ?? '-'}</dd>
            </div>
            <div className="info-row">
              <dt>Catatan pembeli</dt>
              <dd>{o.buyer_note || '-'}</dd>
            </div>
          </dl>

          {o.timeline && o.timeline.length > 0 && (
            <>
              <h3>Riwayat</h3>
              <ul className="riwayat">
                {o.timeline.map((t, i) => (
                  <li key={i}>
                    <b>{labelStatusPesanan[t.to_status] ?? t.to_status}</b> <span className="muted">{waktu(t.created_at)}</span>
                    {t.note && <div className="muted">{t.note}</div>}
                  </li>
                ))}
              </ul>
            </>
          )}
        </div>
      )}

      {o && dialog === 'process' && (
        <ConfirmDialog
          title="Proses pesanan"
          message="Pesanan akan masuk tahap kemas. Pastikan stok barang tersedia."
          onConfirm={async () => {
            await request('POST', '/seller/orders/' + id + '/process');
            selesai();
          }}
          onClose={() => setDialog(null)}
        />
      )}
      {o && dialog === 'pack' && (
        <ConfirmDialog
          title="Tandai dikemas"
          message="Pesanan sudah dikemas dan siap dikirim?"
          onConfirm={async () => {
            await request('POST', '/seller/orders/' + id + '/pack');
            selesai();
          }}
          onClose={() => setDialog(null)}
        />
      )}
      {o && dialog === 'ship' && <KirimDialog id={id} onClose={() => setDialog(null)} onDone={selesai} />}
      {o && dialog === 'cancel' && <BatalDialog id={id} onClose={() => setDialog(null)} onDone={selesai} />}
    </Modal>
  );
}

function tanggalLokal(tambahHari: number): string {
  const d = new Date(Date.now() + tambahHari * 86400000);
  return new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Jakarta', year: 'numeric', month: '2-digit', day: '2-digit' }).format(d);
}

function KirimDialog({ id, onClose, onDone }: { id: string; onClose: () => void; onDone: () => void }) {
  const [jenis, setJenis] = useState<'now' | 'scheduled'>('now');
  const [tanggal, setTanggal] = useState(tanggalLokal(1));
  const [jam, setJam] = useState('10:00');
  const [catatan, setCatatan] = useState('');
  const [busy, setBusy] = useState(false);
  const [galat, setGalat] = useState<string[]>([]);

  async function kirim(e: FormEvent) {
    e.preventDefault();
    setBusy(true);
    setGalat([]);
    try {
      const body: Record<string, unknown> = { delivery_type: jenis };
      if (jenis === 'scheduled') {
        body.delivery_date = tanggal;
        body.delivery_time = jam;
      }
      if (catatan.trim() !== '') body.note = catatan.trim();
      await request('POST', '/seller/orders/' + id + '/ship', { body });
      onDone();
      onClose();
    } catch (err) {
      setGalat(daftarGalat(err));
      setBusy(false);
    }
  }

  return (
    <Modal title="Minta kurir jemput" onClose={() => !busy && onClose()}>
      <form className="stack" onSubmit={kirim}>
        <div className="row">
          <label className="check">
            <input type="radio" checked={jenis === 'now'} onChange={() => setJenis('now')} /> Jemput secepatnya
          </label>
          <label className="check">
            <input type="radio" checked={jenis === 'scheduled'} onChange={() => setJenis('scheduled')} /> Jadwalkan
          </label>
        </div>
        {jenis === 'scheduled' && (
          <div className="form-grid">
            <Field label="Tanggal" hint="Maksimal 14 hari ke depan.">
              <input type="date" value={tanggal} min={tanggalLokal(0)} max={tanggalLokal(14)} onChange={(e) => setTanggal(e.target.value)} required />
            </Field>
            <Field label="Jam">
              <input type="time" value={jam} onChange={(e) => setJam(e.target.value)} required />
            </Field>
          </div>
        )}
        <Field label="Catatan untuk kurir (opsional)">
          <input value={catatan} onChange={(e) => setCatatan(e.target.value)} maxLength={200} />
        </Field>
        <ErrorList items={galat} />
        <div className="actions">
          <button type="button" className="btn" onClick={onClose} disabled={busy}>
            Batal
          </button>
          <button className="btn primary" type="submit" disabled={busy}>
            {busy ? 'Memproses...' : 'Kirim permintaan'}
          </button>
        </div>
      </form>
    </Modal>
  );
}

function BatalDialog({ id, onClose, onDone }: { id: string; onClose: () => void; onDone: () => void }) {
  const [alasan, setAlasan] = useState('');
  const [busy, setBusy] = useState(false);
  const [galat, setGalat] = useState<string[]>([]);

  async function kirim(e: FormEvent) {
    e.preventDefault();
    setBusy(true);
    setGalat([]);
    try {
      await request('POST', '/seller/orders/' + id + '/cancel', { body: { reason: alasan.trim() } });
      onDone();
      onClose();
    } catch (err) {
      setGalat(daftarGalat(err));
      setBusy(false);
    }
  }

  return (
    <Modal title="Batalkan pesanan" onClose={() => !busy && onClose()}>
      <form className="stack" onSubmit={kirim}>
        <p>Pembeli akan dikembalikan dananya. Tindakan ini tidak bisa dibatalkan.</p>
        <Field label="Alasan pembatalan" hint="5 sampai 200 karakter.">
          <textarea rows={3} value={alasan} onChange={(e) => setAlasan(e.target.value)} minLength={5} maxLength={200} required />
        </Field>
        <ErrorList items={galat} />
        <div className="actions">
          <button type="button" className="btn" onClick={onClose} disabled={busy}>
            Kembali
          </button>
          <button className="btn danger" type="submit" disabled={busy || alasan.trim().length < 5}>
            {busy ? 'Memproses...' : 'Batalkan pesanan'}
          </button>
        </div>
      </form>
    </Modal>
  );
}