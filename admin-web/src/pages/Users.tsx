import { useState } from 'react';
import { request } from '../api';
import { Badge, ConfirmDialog, Info, ListState, Modal, ModerationLog, Pagination, ReasonDialog, type Moderation } from '../components';
import { waktu } from '../format';
import { useDebounced, useFetch, useList } from '../hooks';
import { ErrorBox, Loading, PageTitle } from '../ui';

type UserRow = {
  id: string;
  name: string;
  email: string;
  phone: string | null;
  status: string;
  roles: string[];
  email_verified: boolean;
  last_login_at: string | null;
  created_at: string;
};
type UserFull = UserRow & { orders_count: number; store: { name?: string; status?: string } | null; moderation: Moderation[] };

const labelPeran: Record<string, string> = {
  customer: 'Pembeli',
  seller: 'Penjual',
  admin: 'Admin',
  super_admin: 'Superadmin',
};

function UserDetail({ id, onClose, onChanged }: { id: string; onClose: () => void; onChanged: () => void }) {
  const [tick, setTick] = useState(0);
  const [dialog, setDialog] = useState<'suspend' | 'restore' | null>(null);
  const { data: d, loading, error } = useFetch<UserFull>('/admin/users/' + id, tick);

  async function aksi(jalur: string, body?: unknown) {
    await request('POST', '/admin/users/' + id + '/' + jalur, { body });
    setTick((t) => t + 1);
    onChanged();
  }

  return (
    <Modal title="Detail pengguna" onClose={onClose} wide>
      {loading && !d && <Loading />}
      {error && <ErrorBox message={error} />}
      {d && (
        <>
          <Info
            rows={[
              ['Nama', d.name],
              ['Email', d.email],
              ['Telepon', d.phone],
              ['Status', <Badge key="s" status={d.status} />],
              ['Peran', d.roles.map((r) => labelPeran[r] ?? r).join(', ')],
              ['Email terverifikasi', d.email_verified ? 'Ya' : 'Belum'],
              ['Login terakhir', waktu(d.last_login_at)],
              ['Terdaftar', waktu(d.created_at)],
              ['Jumlah pesanan', String(d.orders_count)],
              ['Toko', d.store?.name ?? '-'],
            ]}
          />
          <div className="section-title">Riwayat moderasi</div>
          <ModerationLog items={d.moderation ?? []} />
          <div className="actions">
            {d.status === 'suspended' ? (
              <button className="btn primary" onClick={() => setDialog('restore')}>
                Pulihkan akun
              </button>
            ) : (
              <button className="btn danger" onClick={() => setDialog('suspend')}>
                Tangguhkan akun
              </button>
            )}
          </div>
        </>
      )}
      {dialog === 'suspend' && (
        <ReasonDialog
          title="Tangguhkan akun"
          hint="Pengguna tidak bisa masuk selama ditangguhkan. Alasan dicatat di log audit."
          min={5}
          max={250}
          confirmLabel="Tangguhkan"
          onConfirm={(reason) => aksi('suspend', { reason })}
          onClose={() => setDialog(null)}
        />
      )}
      {dialog === 'restore' && (
        <ConfirmDialog
          title="Pulihkan akun"
          message="Akun ini akan aktif kembali dan bisa masuk."
          confirmLabel="Pulihkan"
          onConfirm={() => aksi('restore')}
          onClose={() => setDialog(null)}
        />
      )}
    </Modal>
  );
}

export default function Users() {
  const [q, setQ] = useState('');
  const [role, setRole] = useState('');
  const [status, setStatus] = useState('');
  const dq = useDebounced(q);
  const list = useList<UserRow>('/admin/users', { q: dq, role, status });
  const [selected, setSelected] = useState<string | null>(null);

  return (
    <div>
      <PageTitle title="Pengguna" />
      <div className="card toolbar">
        <label>
          Cari
          <input type="search" placeholder="Nama atau email" value={q} onChange={(e) => setQ(e.target.value)} />
        </label>
        <label>
          Peran
          <select value={role} onChange={(e) => setRole(e.target.value)}>
            <option value="">Semua</option>
            {Object.entries(labelPeran).map(([k, v]) => (
              <option key={k} value={k}>
                {v}
              </option>
            ))}
          </select>
        </label>
        <label>
          Status
          <select value={status} onChange={(e) => setStatus(e.target.value)}>
            <option value="">Semua</option>
            <option value="active">Aktif</option>
            <option value="suspended">Ditangguhkan</option>
            <option value="inactive">Nonaktif</option>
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
                  <th>Nama</th>
                  <th>Email</th>
                  <th>Peran</th>
                  <th>Status</th>
                  <th>Login terakhir</th>
                  <th>Terdaftar</th>
                </tr>
              </thead>
              <tbody>
                {list.items.map((u) => (
                  <tr key={u.id} className="click" onClick={() => setSelected(u.id)}>
                    <td>{u.name}</td>
                    <td>{u.email}</td>
                    <td>{u.roles.map((r) => labelPeran[r] ?? r).join(', ')}</td>
                    <td>
                      <Badge status={u.status} />
                    </td>
                    <td>{waktu(u.last_login_at)}</td>
                    <td>{waktu(u.created_at)}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
        <Pagination meta={list.meta} onPage={list.setPage} />
      </div>

      {selected && <UserDetail id={selected} onClose={() => setSelected(null)} onChanged={list.reload} />}
    </div>
  );
}