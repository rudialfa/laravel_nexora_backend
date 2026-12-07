import { useState } from 'react';
import { request } from '../api';
import { ConfirmDialog, Info, ListState, Modal, Pagination, ReasonDialog } from '../components';
import { Tag } from '../components2';
import { pesanGalat } from '../errors';
import { rupiah, waktu } from '../format';
import { useDebounced, useFetch, useList } from '../hooks';
import { ErrorBox, Loading, PageTitle } from '../ui';

type Refund = {
  id: string;
  amount: number;
  status: string;
  reason?: string | null;
  reference?: string | null;
  failure_reason?: string | null;
  created_at?: string;
};
type Dispute = {
  id: string;
  status: string;
  reason_code: string;
  description: string | null;
  requested_amount: number | null;
  approved_amount: number | null;
  order: { id: string; number: string; status: string; grand_total: number } | null;
  store: { id: string; name: string } | null;
  seller_response: { decision?: string; text?: string; responded_at?: string } | null;
  seller_respond_until: string | null;
  can_respond: boolean;
  admin_note: string | null;
  evidences: unknown[];
  refunds: Refund[];
  created_at: string;
  reviewed_at: string | null;
  resolved_at: string | null;
  buyer: { name: string } | null;
  bearer: string | null;
  seller_charged: number;
  shortfall: number;
  service_fee_refunded: number;
};

export const labelKomplain: Record<string, string> = {
  open: 'Terbuka',
  under_review: 'Ditinjau',
  approved: 'Disetujui',
  rejected: 'Ditolak',
  resolved: 'Selesai',
};
const labelAlasan: Record<string, string> = {
  not_as_described: 'Tidak sesuai deskripsi',
  damaged: 'Barang rusak',
  not_received: 'Barang tidak diterima',
  wrong_item: 'Barang salah',
};
const labelBearer: Record<string, string> = { seller: 'Penjual', platform: 'Platform' };

function Bukti({ e }: { e: unknown }) {
  if (typeof e === 'string') {
    return (
      <a href={e} target="_blank" rel="noreferrer">
        Lihat bukti
      </a>
    );
  }
  if (e && typeof e === 'object') {
    const o = e as Record<string, unknown>;
    const url = [o.url, o.photo_url, o.image_url, o.path].find((x): x is string => typeof x === 'string');
    if (url) {
      return (
        <a href={url} target="_blank" rel="noreferrer">
          Lihat bukti
        </a>
      );
    }
    return <code>{JSON.stringify(o)}</code>;
  }
  return null;
}

function ApproveDialog({ d, onSubmit, onClose }: { d: Dispute; onSubmit: (body: Record<string, unknown>) => Promise<void>; onClose: () => void }) {
  const [amount, setAmount] = useState('');
  const [bearer, setBearer] = useState('');
  const [fee, setFee] = useState(false);
  const [note, setNote] = useState('');
  const [busy, setBusy] = useState(false);
  const [err, setErr] = useState<string | null>(null);
  const nilai = amount.trim() === '' ? null : Number(amount.trim());
  const valid = nilai === null || (Number.isInteger(nilai) && nilai >= 1);

  async function kirim() {
    if (!valid || busy) return;
    const body: Record<string, unknown> = {};
    if (nilai !== null) body.amount = nilai;
    if (bearer) body.bearer = bearer;
    if (fee) body.include_service_fee = true;
    if (note.trim()) body.note = note.trim();
    setBusy(true);
    setErr(null);
    try {
      await onSubmit(body);
      onClose();
    } catch (e) {
      setErr(pesanGalat(e));
      setBusy(false);
    }
  }

  return (
    <Modal title="Setujui komplain" onClose={onClose}>
      <div className="card pad">
        Pesanan {d.order?.number ?? '-'}: total {rupiah(d.order?.grand_total)}. Diminta pembeli: {d.requested_amount === null ? 'tidak ditentukan' : rupiah(d.requested_amount)}.
      </div>
      {err && <div className="error-box">{err}</div>}
      <label>
        Jumlah pengembalian (Rp, kosongkan untuk jumlah bawaan sistem)
        <input type="text" inputMode="numeric" value={amount} onChange={(e) => setAmount(e.target.value.replace(/[^0-9]/g, ''))} />
      </label>
      <label>
        Penanggung biaya
        <select value={bearer} onChange={(e) => setBearer(e.target.value)}>
          <option value="">Bawaan sistem</option>
          <option value="seller">Penjual</option>
          <option value="platform">Platform</option>
        </select>
      </label>
      <label style={{ flexDirection: 'row', alignItems: 'center', gap: 8 }}>
        <input type="checkbox" checked={fee} onChange={(e) => setFee(e.target.checked)} />
        Ikut kembalikan biaya layanan
      </label>
      <label>
        Catatan (opsional)
        <textarea rows={3} maxLength={500} value={note} onChange={(e) => setNote(e.target.value)} />
      </label>
      {!valid && <small className="field-error">Jumlah harus bilangan bulat minimal 1.</small>}
      <div className="actions">
        <button className="btn" onClick={onClose}>
          Batal
        </button>
        <button className="btn primary" disabled={!valid || busy} onClick={() => void kirim()}>
          {busy ? 'Memproses...' : 'Setujui dan buat refund'}
        </button>
      </div>
    </Modal>
  );
}

function DisputeDetail({ id, onClose, onChanged }: { id: string; onClose: () => void; onChanged: () => void }) {
  const [tick, setTick] = useState(0);
  const [dialog, setDialog] = useState<'review' | 'approve' | 'reject' | 'retry' | null>(null);
  const { data: d, loading, error } = useFetch<Dispute>('/admin/disputes/' + id, tick);

  async function kirim(jalur: string, body?: unknown) {
    await request('POST', '/admin/disputes/' + id + '/' + jalur, { body });
    setTick((t) => t + 1);
    onChanged();
  }

  const bisaPutus = d !== null && (d.status === 'open' || d.status === 'under_review');
  const adaRefundGagal = d !== null && d.refunds.some((r) => r.status === 'failed');

  return (
    <Modal title="Detail komplain" onClose={onClose} wide>
      {loading && !d && <Loading />}
      {error && <ErrorBox message={error} />}
      {d && (
        <>
          <Info
            rows={[
              ['Pesanan', d.order?.number ?? '-'],
              ['Status', <Tag key="s" status={d.status} label={labelKomplain[d.status]} />],
              ['Toko', d.store?.name ?? '-'],
              ['Pembeli', d.buyer?.name ?? '-'],
              ['Alasan', labelAlasan[d.reason_code] ?? d.reason_code],
              ['Total pesanan', rupiah(d.order?.grand_total)],
              ['Diminta pembeli', d.requested_amount === null ? '-' : rupiah(d.requested_amount)],
              ['Disetujui', d.approved_amount === null ? '-' : rupiah(d.approved_amount)],
              ['Penanggung', d.bearer ? (labelBearer[d.bearer] ?? d.bearer) : '-'],
              ['Dibebankan ke penjual', rupiah(d.seller_charged)],
              ['Kekurangan saldo penjual', rupiah(d.shortfall)],
              ['Biaya layanan dikembalikan', rupiah(d.service_fee_refunded)],
              ['Diajukan', waktu(d.created_at)],
              ['Ditinjau', waktu(d.reviewed_at)],
              ['Selesai', waktu(d.resolved_at)],
              ['Batas tanggapan penjual', waktu(d.seller_respond_until)],
            ]}
          />
          <div className="section-title">Keluhan pembeli</div>
          <p>{d.description || '-'}</p>

          <div className="section-title">Tanggapan penjual</div>
          {d.seller_response ? (
            <p>
              <b>{d.seller_response.decision === 'reject' ? 'Menolak' : d.seller_response.decision === 'accept' ? 'Menerima' : (d.seller_response.decision ?? '-')}</b>
              {': '}
              {d.seller_response.text ?? '-'}
              <span className="muted"> ({waktu(d.seller_response.responded_at)})</span>
            </p>
          ) : (
            <p className="muted">Belum ada tanggapan.</p>
          )}

          <div className="section-title">Bukti</div>
          {d.evidences.length === 0 ? (
            <p className="muted">Tidak ada bukti.</p>
          ) : (
            <ul className="list-plain">
              {d.evidences.map((e, i) => (
                <li key={i}>
                  <Bukti e={e} />
                </li>
              ))}
            </ul>
          )}

          <div className="section-title">Refund</div>
          {d.refunds.length === 0 ? (
            <p className="muted">Belum ada refund.</p>
          ) : (
            <div className="table-wrap">
              <table className="table small">
                <thead>
                  <tr>
                    <th>Jumlah</th>
                    <th>Status</th>
                    <th>Referensi</th>
                    <th>Keterangan</th>
                  </tr>
                </thead>
                <tbody>
                  {d.refunds.map((r) => (
                    <tr key={r.id}>
                      <td>{rupiah(r.amount)}</td>
                      <td>
                        <Tag status={r.status} />
                      </td>
                      <td>{r.reference ?? '-'}</td>
                      <td>{r.failure_reason ?? r.reason ?? '-'}</td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          )}

          {d.admin_note && (
            <>
              <div className="section-title">Catatan admin</div>
              <p>{d.admin_note}</p>
            </>
          )}

          <div className="actions">
            {d.status === 'open' && (
              <button className="btn" onClick={() => setDialog('review')}>
                Mulai tinjau
              </button>
            )}
            {adaRefundGagal && (
              <button className="btn" onClick={() => setDialog('retry')}>
                Buat ulang refund
              </button>
            )}
            {bisaPutus && (
              <>
                <button className="btn danger" onClick={() => setDialog('reject')}>
                  Tolak
                </button>
                <button className="btn primary" onClick={() => setDialog('approve')}>
                  Setujui
                </button>
              </>
            )}
          </div>

          {dialog === 'approve' && <ApproveDialog d={d} onSubmit={(body) => kirim('approve', body)} onClose={() => setDialog(null)} />}
        </>
      )}
      {dialog === 'review' && (
        <ConfirmDialog
          title="Mulai tinjau"
          message="Komplain ditandai sedang ditinjau admin."
          confirmLabel="Mulai tinjau"
          onConfirm={() => kirim('review')}
          onClose={() => setDialog(null)}
        />
      )}
      {dialog === 'retry' && (
        <ConfirmDialog
          title="Buat ulang refund"
          message="Refund baru akan dibuat untuk komplain ini karena refund sebelumnya gagal."
          confirmLabel="Buat ulang"
          onConfirm={() => kirim('refund')}
          onClose={() => setDialog(null)}
        />
      )}
      {dialog === 'reject' && (
        <ReasonDialog
          title="Tolak komplain"
          hint="Alasan ini dilihat pembeli dan penjual."
          min={5}
          max={500}
          confirmLabel="Tolak komplain"
          onConfirm={(reason) => kirim('reject', { reason })}
          onClose={() => setDialog(null)}
        />
      )}
    </Modal>
  );
}

export default function Disputes() {
  const [q, setQ] = useState('');
  const [status, setStatus] = useState('');
  const dq = useDebounced(q);
  const list = useList<Dispute>('/admin/disputes', { q: dq, status });
  const [selected, setSelected] = useState<string | null>(null);

  return (
    <div>
      <PageTitle title="Komplain" />
      <div className="card toolbar">
        <label>
          Cari
          <input type="search" placeholder="Nomor pesanan atau pembeli" value={q} onChange={(e) => setQ(e.target.value)} />
        </label>
        <label>
          Status
          <select value={status} onChange={(e) => setStatus(e.target.value)}>
            <option value="">Semua</option>
            {Object.entries(labelKomplain).map(([k, v]) => (
              <option key={k} value={k}>
                {v}
              </option>
            ))}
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
                  <th>Pesanan</th>
                  <th>Toko</th>
                  <th>Pembeli</th>
                  <th>Alasan</th>
                  <th>Status</th>
                  <th>Tanggapan penjual</th>
                  <th>Diajukan</th>
                </tr>
              </thead>
              <tbody>
                {list.items.map((x) => (
                  <tr key={x.id} className="click" onClick={() => setSelected(x.id)}>
                    <td>{x.order?.number ?? '-'}</td>
                    <td>{x.store?.name ?? '-'}</td>
                    <td>{x.buyer?.name ?? '-'}</td>
                    <td>{labelAlasan[x.reason_code] ?? x.reason_code}</td>
                    <td>
                      <Tag status={x.status} label={labelKomplain[x.status]} />
                    </td>
                    <td>{x.seller_response ? (x.seller_response.decision === 'reject' ? 'Menolak' : 'Menerima') : 'Belum'}</td>
                    <td>{waktu(x.created_at)}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
        <Pagination meta={list.meta} onPage={list.setPage} />
      </div>

      {selected && <DisputeDetail id={selected} onClose={() => setSelected(null)} onChanged={list.reload} />}
    </div>
  );
}