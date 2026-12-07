import { useState } from 'react';
import { request } from '../api';
import { Badge, Info, ListState, Modal, Pagination, ReasonDialog } from '../components';
import { labelStatusPesanan, rupiah, waktu } from '../format';
import { useDebounced, useFetch, useList } from '../hooks';
import { ErrorBox, Loading, PageTitle } from '../ui';

type OrderRow = {
  id: string;
  number: string;
  status: string;
  store: { id: string; name: string; slug: string } | null;
  buyer: { id: string; name: string; email: string } | null;
  subtotal: number;
  shipping_cost: number;
  discount_total: number;
  grand_total: number;
  commission_rate: number;
  commission_amount: number;
  created_at: string;
  paid_at: string | null;
  completed_at: string | null;
  cancelled_at: string | null;
  can_cancel: boolean;
};
type OrderItem = {
  product_name: string;
  variant_name: string | null;
  image_url: string | null;
  unit_price: number;
  quantity: number;
  subtotal: number;
};
type Timeline = { from_status: string | null; to_status: string; actor_type: string; note: string | null; created_at: string };
type Payment = {
  id: string;
  midtrans_order_id: string;
  status: string;
  transaction_status: string | null;
  payment_type: string | null;
  bank: string | null;
  gross_amount: number;
  paid_at: string | null;
};
type Address = {
  recipient_name?: string;
  phone?: string;
  street?: string;
  village?: string;
  district?: string;
  city?: string;
  province?: string;
  postal_code?: string;
  label?: string;
};
type OrderFull = OrderRow & {
  shipping_address: Address | null;
  courier_company: string | null;
  courier_type: string | null;
  shipping_etd: string | null;
  total_weight_gram: number | null;
  buyer_note: string | null;
  delivered_at: string | null;
  items: OrderItem[];
  timeline: Timeline[];
  shipment: { status: string; waybill_id: string | null } | null;
  checkout: { number: string; status: string; service_fee: number; grand_total: number; payments: Payment[] } | null;
  refunds: { id: string; amount?: number; status?: string }[];
  disputes: { id: string; status: string }[];
};

function alamat(a: Address | null): string {
  if (!a) return '-';
  return [a.recipient_name, a.phone, a.street, a.village, a.district, a.city, a.province, a.postal_code].filter(Boolean).join(', ');
}

function OrderDetail({ id, onClose, onChanged }: { id: string; onClose: () => void; onChanged: () => void }) {
  const [tick, setTick] = useState(0);
  const [batal, setBatal] = useState(false);
  const { data: d, loading, error } = useFetch<OrderFull>('/admin/orders/' + id, tick);

  async function batalkan(reason: string) {
    await request('POST', '/admin/orders/' + id + '/cancel', { body: { reason } });
    setTick((t) => t + 1);
    onChanged();
  }

  return (
    <Modal title="Detail pesanan" onClose={onClose} wide>
      {loading && !d && <Loading />}
      {error && <ErrorBox message={error} />}
      {d && (
        <>
          <Info
            rows={[
              ['Nomor', d.number],
              ['Status', <Badge key="s" status={d.status} />],
              ['Toko', d.store?.name ?? '-'],
              ['Pembeli', d.buyer ? d.buyer.name + ' (' + d.buyer.email + ')' : '-'],
              ['Dibuat', waktu(d.created_at)],
              ['Dibayar', waktu(d.paid_at)],
              ['Tiba', waktu(d.delivered_at)],
              ['Selesai', waktu(d.completed_at)],
              ['Dibatalkan', waktu(d.cancelled_at)],
              ['Kurir', [d.courier_company, d.courier_type].filter(Boolean).join(' ') || '-'],
              ['Estimasi', d.shipping_etd],
              ['Resi', d.shipment?.waybill_id ?? '-'],
              ['Berat', d.total_weight_gram === null ? '-' : d.total_weight_gram + ' g'],
              ['Catatan pembeli', d.buyer_note],
            ]}
          />
          <div className="section-title">Alamat kirim</div>
          <p>{alamat(d.shipping_address)}</p>

          <div className="section-title">Barang</div>
          <div className="table-wrap">
            <table className="table small">
              <thead>
                <tr>
                  <th></th>
                  <th>Produk</th>
                  <th className="num">Harga</th>
                  <th className="num">Jumlah</th>
                  <th className="num">Subtotal</th>
                </tr>
              </thead>
              <tbody>
                {d.items.map((it, i) => (
                  <tr key={i}>
                    <td>{it.image_url ? <img className="thumb" src={it.image_url} alt="" /> : null}</td>
                    <td>
                      {it.product_name}
                      {it.variant_name ? <div className="muted">{it.variant_name}</div> : null}
                    </td>
                    <td className="num">{rupiah(it.unit_price)}</td>
                    <td className="num">{it.quantity}</td>
                    <td className="num">{rupiah(it.subtotal)}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>

          <Info
            rows={[
              ['Subtotal', rupiah(d.subtotal)],
              ['Ongkir', rupiah(d.shipping_cost)],
              ['Diskon', rupiah(d.discount_total)],
              ['Total', rupiah(d.grand_total)],
              ['Komisi (' + d.commission_rate + '%)', rupiah(d.commission_amount)],
            ]}
          />

          <div className="section-title">Pembayaran</div>
          {d.checkout && d.checkout.payments.length > 0 ? (
            <div className="table-wrap">
              <table className="table small">
                <thead>
                  <tr>
                    <th>Order ID</th>
                    <th>Metode</th>
                    <th>Status</th>
                    <th className="num">Jumlah</th>
                    <th>Dibayar</th>
                  </tr>
                </thead>
                <tbody>
                  {d.checkout.payments.map((p) => (
                    <tr key={p.id}>
                      <td>{p.midtrans_order_id}</td>
                      <td>{[p.payment_type, p.bank].filter(Boolean).join(' / ') || '-'}</td>
                      <td>
                        <Badge status={p.status} />
                      </td>
                      <td className="num">{rupiah(p.gross_amount)}</td>
                      <td>{waktu(p.paid_at)}</td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          ) : (
            <p className="muted">Belum ada pembayaran.</p>
          )}

          <div className="section-title">Riwayat status</div>
          <div className="table-wrap">
            <table className="table small">
              <thead>
                <tr>
                  <th>Waktu</th>
                  <th>Dari</th>
                  <th>Ke</th>
                  <th>Oleh</th>
                  <th>Catatan</th>
                </tr>
              </thead>
              <tbody>
                {d.timeline.map((t, i) => (
                  <tr key={i}>
                    <td>{waktu(t.created_at)}</td>
                    <td>{t.from_status ? (labelStatusPesanan[t.from_status] ?? t.from_status) : '-'}</td>
                    <td>{labelStatusPesanan[t.to_status] ?? t.to_status}</td>
                    <td>{t.actor_type}</td>
                    <td>{t.note ?? '-'}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>

          <Info
            rows={[
              ['Komplain', d.disputes.length === 0 ? 'Tidak ada' : d.disputes.map((x) => x.status).join(', ')],
              ['Refund', d.refunds.length === 0 ? 'Tidak ada' : d.refunds.length + ' refund'],
            ]}
          />

          {d.can_cancel && (
            <div className="actions">
              <button className="btn danger" onClick={() => setBatal(true)}>
                Batalkan pesanan
              </button>
            </div>
          )}
        </>
      )}
      {batal && (
        <ReasonDialog
          title="Batalkan pesanan"
          hint="Pesanan dibatalkan paksa dan pengembalian dana dicatat. Tindakan ini tidak bisa diulang."
          min={10}
          max={300}
          confirmLabel="Batalkan pesanan"
          onConfirm={batalkan}
          onClose={() => setBatal(false)}
        />
      )}
    </Modal>
  );
}

export default function Orders() {
  const [q, setQ] = useState('');
  const [status, setStatus] = useState('');
  const [from, setFrom] = useState('');
  const [to, setTo] = useState('');
  const dq = useDebounced(q);
  const list = useList<OrderRow>('/admin/orders', { q: dq, status, from, to });
  const [selected, setSelected] = useState<string | null>(null);

  return (
    <div>
      <PageTitle title="Pesanan" />
      <div className="card toolbar">
        <label>
          Cari
          <input type="search" placeholder="Nomor pesanan atau pembeli" value={q} onChange={(e) => setQ(e.target.value)} />
        </label>
        <label>
          Status
          <select value={status} onChange={(e) => setStatus(e.target.value)}>
            <option value="">Semua</option>
            {Object.entries(labelStatusPesanan).map(([k, v]) => (
              <option key={k} value={k}>
                {v}
              </option>
            ))}
          </select>
        </label>
        <label>
          Dari
          <input type="date" value={from} onChange={(e) => setFrom(e.target.value)} />
        </label>
        <label>
          Sampai
          <input type="date" value={to} onChange={(e) => setTo(e.target.value)} />
        </label>
      </div>

      <div className="card">
        <ListState loading={list.loading} error={list.error} count={list.items.length} onRetry={list.reload} />
        {list.items.length > 0 && (
          <div className="table-wrap">
            <table className="table">
              <thead>
                <tr>
                  <th>Nomor</th>
                  <th>Toko</th>
                  <th>Pembeli</th>
                  <th>Status</th>
                  <th className="num">Total</th>
                  <th className="num">Komisi</th>
                  <th>Dibuat</th>
                </tr>
              </thead>
              <tbody>
                {list.items.map((o) => (
                  <tr key={o.id} className="click" onClick={() => setSelected(o.id)}>
                    <td>{o.number}</td>
                    <td>{o.store?.name ?? '-'}</td>
                    <td>{o.buyer?.name ?? '-'}</td>
                    <td>
                      <Badge status={o.status} />
                    </td>
                    <td className="num">{rupiah(o.grand_total)}</td>
                    <td className="num">{rupiah(o.commission_amount)}</td>
                    <td>{waktu(o.created_at)}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
        <Pagination meta={list.meta} onPage={list.setPage} />
      </div>

      {selected && <OrderDetail id={selected} onClose={() => setSelected(null)} onChanged={list.reload} />}
    </div>
  );
}