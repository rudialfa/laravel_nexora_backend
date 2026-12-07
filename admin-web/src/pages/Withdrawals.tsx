import { useState } from 'react';
import { request } from '../api';
import { ConfirmDialog, Info, ListState, Modal, Pagination } from '../components';
import { InputDialog, salin, Tag } from '../components2';
import { rupiah, waktu } from '../format';
import { useDebounced, useFetch, useList } from '../hooks';
import { ErrorBox, Loading, PageTitle } from '../ui';

type Withdrawal = {
  id: string;
  amount: number;
  status: string;
  bank_code: string;
  bank_name: string;
  account_name: string;
  account_number_last4: string;
  account_number?: string;
  transfer_reference: string | null;
  rejection_reason: string | null;
  requested_at: string;
  reviewed_at: string | null;
  paid_at: string | null;
  store: { id: string; name: string } | null;
  requested_by: string | null;
  reviewed_by: string | null;
};

const labelTarik: Record<string, string> = { pending: 'Menunggu', approved: 'Disetujui', paid: 'Dibayar', rejected: 'Ditolak' };

function WithdrawalDetail({ id, onClose, onChanged }: { id: string; onClose: () => void; onChanged: () => void }) {
  const [tick, setTick] = useState(0);
  const [dialog, setDialog] = useState<'approve' | 'pay' | 'reject' | null>(null);
  const { data: d, loading, error } = useFetch<Withdrawal>('/admin/withdrawals/' + id, tick);

  async function kirim(jalur: string, body?: unknown) {
    await request('POST', '/admin/withdrawals/' + id + '/' + jalur, { body });
    setTick((t) => t + 1);
    onChanged();
  }

  const ringkas = d ? (
    <>
      <b>{rupiah(d.amount)}</b> ke {d.bank_name} <b>{d.account_number ?? '****' + d.account_number_last4}</b> a.n. {d.account_name} (toko {d.store?.name ?? '-'})
    </>
  ) : null;

  return (
    <Modal title="Detail penarikan dana" onClose={onClose} wide>
      {loading && !d && <Loading />}
      {error && <ErrorBox message={error} />}
      {d && (
        <>
          <Info
            rows={[
              ['Toko', d.store?.name ?? '-'],
              ['Jumlah', rupiah(d.amount)],
              ['Status', <Tag key="s" status={d.status} label={labelTarik[d.status]} />],
              ['Bank', d.bank_name + ' (' + d.bank_code + ')'],
              ['Atas nama', d.account_name],
              ['Nomor rekening', d.account_number ?? '****' + d.account_number_last4],
              ['Diajukan oleh', d.requested_by],
              ['Diajukan', waktu(d.requested_at)],
              ['Ditinjau oleh', d.reviewed_by],
              ['Ditinjau', waktu(d.reviewed_at)],
              ['Dibayar', waktu(d.paid_at)],
              ['Referensi transfer', d.transfer_reference],
              ['Alasan ditolak', d.rejection_reason],
            ]}
          />
          <div className="actions">
            {d.account_number && (
              <button className="btn" onClick={() => void salin(d.account_number ?? '')}>
                Salin nomor rekening
              </button>
            )}
            {(d.status === 'pending' || d.status === 'approved') && (
              <button className="btn danger" onClick={() => setDialog('reject')}>
                Tolak
              </button>
            )}
            {d.status === 'pending' && (
              <button className="btn primary" onClick={() => setDialog('approve')}>
                Setujui
              </button>
            )}
            {d.status === 'approved' && (
              <button className="btn primary" onClick={() => setDialog('pay')}>
                Tandai sudah dibayar
              </button>
            )}
          </div>
        </>
      )}
      {d && dialog === 'approve' && (
        <ConfirmDialog
          title="Setujui penarikan"
          message={'Setujui penarikan ' + rupiah(d.amount) + ' ke ' + d.bank_name + ' a.n. ' + d.account_name + '? Setelah ini Anda perlu mentransfer lalu menandai sudah dibayar.'}
          confirmLabel="Setujui"
          onConfirm={() => kirim('approve')}
          onClose={() => setDialog(null)}
        />
      )}
      {d && dialog === 'pay' && (
        <InputDialog
          title="Tandai sudah dibayar"
          summary={<>Pastikan transfer sudah dilakukan: {ringkas}</>}
          label="Nomor referensi transfer"
          min={3}
          max={100}
          confirmLabel="Tandai dibayar"
          onConfirm={(v) => kirim('pay', { transfer_reference: v })}
          onClose={() => setDialog(null)}
        />
      )}
      {d && dialog === 'reject' && (
        <InputDialog
          title="Tolak penarikan"
          summary={<>Dana akan dikembalikan ke saldo toko: {ringkas}</>}
          label="Alasan penolakan"
          min={5}
          max={250}
          confirmLabel="Tolak penarikan"
          danger
          onConfirm={(v) => kirim('reject', { reason: v })}
          onClose={() => setDialog(null)}
        />
      )}
    </Modal>
  );
}

export default function Withdrawals() {
  const [q, setQ] = useState('');
  const [status, setStatus] = useState('');
  const dq = useDebounced(q);
  const list = useList<Withdrawal>('/admin/withdrawals', { q: dq, status });
  const [selected, setSelected] = useState<string | null>(null);

  return (
    <div>
      <PageTitle title="Penarikan dana" />
      <div className="card toolbar">
        <label>
          Cari
          <input type="search" placeholder="Toko atau nama rekening" value={q} onChange={(e) => setQ(e.target.value)} />
        </label>
        <label>
          Status
          <select value={status} onChange={(e) => setStatus(e.target.value)}>
            <option value="">Semua</option>
            {Object.entries(labelTarik).map(([k, v]) => (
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
                  <th>Toko</th>
                  <th className="num">Jumlah</th>
                  <th>Rekening</th>
                  <th>Status</th>
                  <th>Diajukan</th>
                  <th>Dibayar</th>
                </tr>
              </thead>
              <tbody>
                {list.items.map((w) => (
                  <tr key={w.id} className="click" onClick={() => setSelected(w.id)}>
                    <td>{w.store?.name ?? '-'}</td>
                    <td className="num">{rupiah(w.amount)}</td>
                    <td>
                      {w.bank_name} ****{w.account_number_last4}
                      <div className="muted">{w.account_name}</div>
                    </td>
                    <td>
                      <Tag status={w.status} label={labelTarik[w.status]} />
                    </td>
                    <td>{waktu(w.requested_at)}</td>
                    <td>{waktu(w.paid_at)}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
        <Pagination meta={list.meta} onPage={list.setPage} />
      </div>

      {selected && <WithdrawalDetail id={selected} onClose={() => setSelected(null)} onChanged={list.reload} />}
    </div>
  );
}