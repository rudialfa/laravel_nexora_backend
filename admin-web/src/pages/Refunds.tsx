import { useState } from 'react';
import { request } from '../api';
import { ListState, Pagination } from '../components';
import { InputDialog, Tag } from '../components2';
import { rupiah, waktu } from '../format';
import { useList } from '../hooks';
import { PageTitle } from '../ui';

type RefundRow = {
  id: string;
  amount: number;
  status: string;
  reason: string | null;
  reference: string | null;
  processed_at: string | null;
  created_at: string;
  failure_reason: string | null;
  order: { id: string; number: string } | null;
  store: { name: string } | null;
  buyer: { name: string } | null;
  dispute_id: string | null;
};

const labelRefund: Record<string, string> = { pending: 'Menunggu', completed: 'Selesai', failed: 'Gagal' };

export default function Refunds() {
  const [status, setStatus] = useState('');
  const list = useList<RefundRow>('/admin/refunds', { status });
  const [aksi, setAksi] = useState<{ jenis: 'complete' | 'fail'; r: RefundRow } | null>(null);

  async function selesai(r: RefundRow, reference: string) {
    await request('POST', '/admin/refunds/' + r.id + '/complete', { body: { reference } });
    list.reload();
  }
  async function gagal(r: RefundRow, reason: string) {
    await request('POST', '/admin/refunds/' + r.id + '/fail', { body: { reason } });
    list.reload();
  }

  return (
    <div>
      <PageTitle title="Refund" />
      <div className="card toolbar">
        <label>
          Status
          <select value={status} onChange={(e) => setStatus(e.target.value)}>
            <option value="">Semua</option>
            {Object.entries(labelRefund).map(([k, v]) => (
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
                  <th className="num">Jumlah</th>
                  <th>Status</th>
                  <th>Alasan / referensi</th>
                  <th>Dibuat</th>
                  <th></th>
                </tr>
              </thead>
              <tbody>
                {list.items.map((r) => (
                  <tr key={r.id}>
                    <td>{r.order?.number ?? '-'}</td>
                    <td>{r.store?.name ?? '-'}</td>
                    <td>{r.buyer?.name ?? '-'}</td>
                    <td className="num">{rupiah(r.amount)}</td>
                    <td>
                      <Tag status={r.status} label={labelRefund[r.status]} />
                    </td>
                    <td>
                      {r.reason ?? '-'}
                      {r.reference ? <div className="muted">Ref: {r.reference}</div> : null}
                      {r.failure_reason ? <div className="muted">Gagal: {r.failure_reason}</div> : null}
                    </td>
                    <td>{waktu(r.created_at)}</td>
                    <td className="num">
                      {r.status === 'pending' && (
                        <div className="actions">
                          <button className="btn" onClick={() => setAksi({ jenis: 'fail', r })}>
                            Gagal
                          </button>
                          <button className="btn primary" onClick={() => setAksi({ jenis: 'complete', r })}>
                            Selesai
                          </button>
                        </div>
                      )}
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
        <Pagination meta={list.meta} onPage={list.setPage} />
      </div>

      {aksi?.jenis === 'complete' && (
        <InputDialog
          title="Tandai refund selesai"
          summary={
            <>
              Pastikan uang <b>{rupiah(aksi.r.amount)}</b> sudah dikembalikan ke <b>{aksi.r.buyer?.name ?? 'pembeli'}</b> untuk pesanan {aksi.r.order?.number ?? '-'}.
            </>
          }
          label="Nomor referensi pengembalian"
          min={3}
          max={100}
          confirmLabel="Tandai selesai"
          onConfirm={(v) => selesai(aksi.r, v)}
          onClose={() => setAksi(null)}
        />
      )}
      {aksi?.jenis === 'fail' && (
        <InputDialog
          title="Tandai refund gagal"
          summary={
            <>
              Refund <b>{rupiah(aksi.r.amount)}</b> untuk pesanan {aksi.r.order?.number ?? '-'} akan ditandai gagal.
            </>
          }
          label="Alasan kegagalan"
          min={5}
          max={250}
          confirmLabel="Tandai gagal"
          danger
          onConfirm={(v) => gagal(aksi.r, v)}
          onClose={() => setAksi(null)}
        />
      )}
    </div>
  );
}