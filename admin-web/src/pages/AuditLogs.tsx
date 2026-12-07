import { useState } from 'react';
import { Info, ListState, Modal, Pagination } from '../components';
import { Json } from '../components2';
import { waktu } from '../format';
import { useDebounced, useList } from '../hooks';
import { PageTitle } from '../ui';

type Log = {
  id: number;
  action: string;
  actor: { id: string; name: string } | null;
  subject: { type: string; id: string; name: string | null } | null;
  properties: unknown;
  ip_address: string | null;
  created_at: string;
};

const UUID = /^[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}$/;
const AKSI = /^[A-Za-z0-9_.]+$/;

function Detail({ log, onClose }: { log: Log; onClose: () => void }) {
  return (
    <Modal title={'Log #' + log.id} onClose={onClose} wide>
      <Info
        rows={[
          ['Aksi', log.action],
          ['Pelaku', log.actor ? log.actor.name + ' (' + log.actor.id + ')' : '-'],
          ['Objek', log.subject ? log.subject.type + ': ' + (log.subject.name ?? '-') + ' (' + log.subject.id + ')' : '-'],
          ['Alamat IP', log.ip_address],
          ['Waktu', waktu(log.created_at)],
        ]}
      />
      <div className="section-title">Properti</div>
      {log.properties ? <Json value={log.properties} /> : <p className="muted">Tidak ada.</p>}
    </Modal>
  );
}

export default function AuditLogs() {
  const [aksi, setAksi] = useState('');
  const [user, setUser] = useState('');
  const [from, setFrom] = useState('');
  const [to, setTo] = useState('');
  const dAksi = useDebounced(aksi.trim());
  const dUser = useDebounced(user.trim());

  const aksiSalah = dAksi !== '' && !AKSI.test(dAksi);
  const userSalah = dUser !== '' && !UUID.test(dUser);
  const rentangSalah = from !== '' && to !== '' && to < from;
  const params = {
    action: aksiSalah ? '' : dAksi,
    user: userSalah ? '' : dUser,
    from,
    to: rentangSalah ? '' : to,
  };
  const list = useList<Log>('/admin/audit-logs', params);
  const [pilih, setPilih] = useState<Log | null>(null);

  return (
    <div>
      <PageTitle title="Log audit" />
      <div className="card toolbar">
        <label>
          Aksi
          <input type="search" placeholder="mis. admin.store_application" value={aksi} onChange={(e) => setAksi(e.target.value)} />
        </label>
        <label>
          ID pengguna (UUID)
          <input type="search" value={user} onChange={(e) => setUser(e.target.value)} />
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
      {aksiSalah && <div className="error-box">Aksi hanya boleh huruf, angka, titik, dan garis bawah. Filter ini diabaikan.</div>}
      {userSalah && <div className="error-box">ID pengguna harus berupa UUID. Filter ini diabaikan.</div>}
      {rentangSalah && <div className="error-box">Tanggal akhir tidak boleh sebelum tanggal awal. Filter akhir diabaikan.</div>}

      <div className="card">
        <ListState loading={list.loading} error={list.error} count={list.items.length} onRetry={list.reload} />
        {list.items.length > 0 && (
          <div className="table-wrap">
            <table className="table">
              <thead>
                <tr>
                  <th>Waktu</th>
                  <th>Aksi</th>
                  <th>Pelaku</th>
                  <th>Objek</th>
                  <th>IP</th>
                </tr>
              </thead>
              <tbody>
                {list.items.map((l) => (
                  <tr key={l.id} className="click" onClick={() => setPilih(l)}>
                    <td>{waktu(l.created_at)}</td>
                    <td>{l.action}</td>
                    <td>{l.actor?.name ?? '-'}</td>
                    <td>{l.subject ? l.subject.type + (l.subject.name ? ': ' + l.subject.name : '') : '-'}</td>
                    <td>{l.ip_address ?? '-'}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
        <Pagination meta={list.meta} onPage={list.setPage} />
      </div>
      {pilih && <Detail log={pilih} onClose={() => setPilih(null)} />}
    </div>
  );
}