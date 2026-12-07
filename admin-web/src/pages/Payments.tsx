import { useState } from 'react';
import { Info, ListState, Modal, Pagination } from '../components';
import { Json, Tabs, Tag } from '../components2';
import { rupiah, waktu } from '../format';
import { useDebounced, useFetch, useList } from '../hooks';
import { ErrorBox, Loading, PageTitle } from '../ui';

type Payment = {
  id: string;
  midtrans_order_id: string;
  attempt: number;
  status: string;
  transaction_status: string | null;
  payment_type: string | null;
  bank: string | null;
  gross_amount: number;
  expires_at: string | null;
  paid_at: string | null;
  created_at: string;
  checkout: {
    number: string;
    status: string;
    service_fee: number;
    grand_total: number;
    buyer: { id: string; name: string; email: string } | null;
  } | null;
};
type Webhook = {
  id: number;
  provider: string;
  event: string;
  external_id: string | null;
  is_valid: boolean;
  processing_status: string;
  error: string | null;
  ip_address: string | null;
  processed_at: string | null;
  created_at: string;
};
type WebhookFull = Webhook & { payload: unknown };

const labelBayar: Record<string, string> = {
  pending: 'Menunggu',
  paid: 'Dibayar',
  expired: 'Kedaluwarsa',
  cancelled: 'Dibatalkan',
  denied: 'Ditolak',
  failed: 'Gagal',
};
const labelHook: Record<string, string> = { received: 'Diterima', processed: 'Diproses', ignored: 'Diabaikan', failed: 'Gagal' };

function PaymentsTab() {
  const [q, setQ] = useState('');
  const [status, setStatus] = useState('');
  const [from, setFrom] = useState('');
  const [to, setTo] = useState('');
  const dq = useDebounced(q);
  const list = useList<Payment>('/admin/payments', { q: dq, status, from, to });

  return (
    <>
      <div className="card toolbar">
        <label>
          Cari
          <input type="search" placeholder="Order ID atau pembeli" value={q} onChange={(e) => setQ(e.target.value)} />
        </label>
        <label>
          Status
          <select value={status} onChange={(e) => setStatus(e.target.value)}>
            <option value="">Semua</option>
            {Object.entries(labelBayar).map(([k, v]) => (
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
                  <th>Order ID</th>
                  <th>Pembeli</th>
                  <th>Metode</th>
                  <th>Status</th>
                  <th className="num">Jumlah</th>
                  <th>Dibuat</th>
                  <th>Dibayar</th>
                </tr>
              </thead>
              <tbody>
                {list.items.map((p) => (
                  <tr key={p.id}>
                    <td>
                      {p.midtrans_order_id}
                      <div className="muted">Percobaan ke-{p.attempt}</div>
                    </td>
                    <td>{p.checkout?.buyer?.name ?? '-'}</td>
                    <td>{[p.payment_type, p.bank].filter(Boolean).join(' / ') || '-'}</td>
                    <td>
                      <Tag status={p.status} label={labelBayar[p.status]} />
                    </td>
                    <td className="num">{rupiah(p.gross_amount)}</td>
                    <td>{waktu(p.created_at)}</td>
                    <td>{waktu(p.paid_at)}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
        <Pagination meta={list.meta} onPage={list.setPage} />
      </div>
    </>
  );
}

function WebhookDetail({ id, onClose }: { id: number; onClose: () => void }) {
  const { data: d, loading, error } = useFetch<WebhookFull>('/admin/webhook-logs/' + id);
  return (
    <Modal title="Detail log webhook" onClose={onClose} wide>
      {loading && !d && <Loading />}
      {error && <ErrorBox message={error} />}
      {d && (
        <>
          <Info
            rows={[
              ['Penyedia', d.provider],
              ['Kejadian', d.event],
              ['ID eksternal', d.external_id],
              ['Tanda tangan valid', d.is_valid ? 'Ya' : 'Tidak'],
              ['Status', <Tag key="s" status={d.processing_status} label={labelHook[d.processing_status]} />],
              ['Galat', d.error],
              ['IP', d.ip_address],
              ['Diterima', waktu(d.created_at)],
              ['Diproses', waktu(d.processed_at)],
            ]}
          />
          <div className="section-title">Payload</div>
          <Json value={d.payload} />
        </>
      )}
    </Modal>
  );
}

function WebhookTab() {
  const [q, setQ] = useState('');
  const [provider, setProvider] = useState('');
  const [status, setStatus] = useState('');
  const [valid, setValid] = useState('');
  const [perhatian, setPerhatian] = useState('');
  const dq = useDebounced(q);
  const list = useList<Webhook>('/admin/webhook-logs', { q: dq, provider, status, valid, needs_attention: perhatian });
  const [selected, setSelected] = useState<number | null>(null);

  return (
    <>
      <div className="card toolbar">
        <label>
          Cari
          <input type="search" placeholder="ID eksternal" value={q} onChange={(e) => setQ(e.target.value)} />
        </label>
        <label>
          Penyedia
          <select value={provider} onChange={(e) => setProvider(e.target.value)}>
            <option value="">Semua</option>
            <option value="midtrans">Midtrans</option>
            <option value="biteship">Biteship</option>
          </select>
        </label>
        <label>
          Status
          <select value={status} onChange={(e) => setStatus(e.target.value)}>
            <option value="">Semua</option>
            {Object.entries(labelHook).map(([k, v]) => (
              <option key={k} value={k}>
                {v}
              </option>
            ))}
          </select>
        </label>
        <label>
          Tanda tangan
          <select value={valid} onChange={(e) => setValid(e.target.value)}>
            <option value="">Semua</option>
            <option value="1">Valid</option>
            <option value="0">Tidak valid</option>
          </select>
        </label>
        <label>
          Perlu perhatian
          <select value={perhatian} onChange={(e) => setPerhatian(e.target.value)}>
            <option value="">Semua</option>
            <option value="1">Ya</option>
            <option value="0">Tidak</option>
          </select>
        </label>
      </div>
      <div className="card">
        <ListState loading={list.loading} error={list.error} count={list.items.length} onRetry={list.reload} />
        {list.items.length > 0 && (
          <div className="table-wrap">
            <table className="table">
              <thead>
                <tr>
                  <th>Penyedia</th>
                  <th>Kejadian</th>
                  <th>ID eksternal</th>
                  <th>Valid</th>
                  <th>Status</th>
                  <th>Diterima</th>
                </tr>
              </thead>
              <tbody>
                {list.items.map((w) => (
                  <tr key={w.id} className="click" onClick={() => setSelected(w.id)}>
                    <td>{w.provider}</td>
                    <td>{w.event}</td>
                    <td>{w.external_id ?? '-'}</td>
                    <td>{w.is_valid ? 'Ya' : 'Tidak'}</td>
                    <td>
                      <Tag status={w.processing_status} label={labelHook[w.processing_status]} />
                      {w.error ? <div className="muted">{w.error}</div> : null}
                    </td>
                    <td>{waktu(w.created_at)}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
        <Pagination meta={list.meta} onPage={list.setPage} />
      </div>
      {selected !== null && <WebhookDetail id={selected} onClose={() => setSelected(null)} />}
    </>
  );
}

export default function Payments() {
  const [tab, setTab] = useState<'pembayaran' | 'webhook'>('pembayaran');
  return (
    <div>
      <PageTitle title="Pembayaran" />
      <Tabs
        value={tab}
        items={[
          ['pembayaran', 'Pembayaran'],
          ['webhook', 'Log webhook'],
        ]}
        onChange={setTab}
      />
      {tab === 'pembayaran' ? <PaymentsTab /> : <WebhookTab />}
    </div>
  );
}