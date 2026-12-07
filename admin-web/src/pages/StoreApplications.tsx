import { useEffect, useState } from 'react';
import { request, tokenStore } from '../api';
import { ConfirmDialog, Info, ListState, Modal, Pagination, ReasonDialog } from '../components';
import { Tag } from '../components2';
import { waktu } from '../format';
import { useFetch, useList } from '../hooks';
import { ErrorBox, Loading, PageTitle } from '../ui';

type App = {
  id: string;
  status: string;
  store_name: string;
  description: string | null;
  phone: string;
  province: string;
  city: string;
  district: string;
  village: string | null;
  postal_code: string;
  street: string;
  id_holder_name: string;
  has_selfie: boolean;
  rejection_reason: string | null;
  reviewed_at: string | null;
  created_at: string;
  store: { id: string; name: string; slug: string } | null;
  applicant: { id: string; name: string; email: string; phone: string | null } | null;
  id_number?: string | null;
  nik?: string | null;
};

const label: Record<string, string> = { pending: 'Menunggu', approved: 'Disetujui', rejected: 'Ditolak' };
const BASE: string = (import.meta.env.VITE_API_URL as string | undefined) ?? 'http://127.0.0.1:8000/api/v1';

/** Foto identitas ada di penyimpanan privat: diambil dengan token, lalu ditampilkan lewat blob. */
function Foto({ id, type, judul }: { id: string; type: 'id' | 'selfie'; judul: string }) {
  const [url, setUrl] = useState<string | null>(null);
  const [err, setErr] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const [mulai, setMulai] = useState(false);

  useEffect(() => {
    if (!mulai) return;
    let batal = false;
    let objek: string | null = null;
    setBusy(true);
    setErr(null);
    fetch(BASE.replace(/\/$/, '') + '/admin/store-applications/' + id + '/photos/' + type, {
      headers: { Authorization: 'Bearer ' + (tokenStore.get() ?? ''), Accept: 'image/*' },
    })
      .then(async (r) => {
        if (!r.ok) throw new Error(r.status === 404 ? 'Foto tidak ditemukan.' : 'Gagal memuat foto (HTTP ' + r.status + ').');
        return r.blob();
      })
      .then((b) => {
        if (batal) return;
        objek = URL.createObjectURL(b);
        setUrl(objek);
      })
      .catch((e: unknown) => {
        if (!batal) setErr(e instanceof Error ? e.message : 'Gagal memuat foto.');
      })
      .finally(() => {
        if (!batal) setBusy(false);
      });
    return () => {
      batal = true;
      if (objek) URL.revokeObjectURL(objek);
    };
  }, [mulai, id, type]);

  return (
    <div style={{ marginBottom: 12 }}>
      <div className="section-title">{judul}</div>
      {!mulai && (
        <button className="btn" onClick={() => setMulai(true)}>
          Tampilkan foto
        </button>
      )}
      {busy && <Loading />}
      {err && <div className="error-box">{err}</div>}
      {url && (
        <a href={url} target="_blank" rel="noreferrer">
          <img src={url} alt={judul} style={{ maxWidth: '100%', maxHeight: 360, borderRadius: 8, border: '1px solid #e2e8f0' }} />
        </a>
      )}
    </div>
  );
}

function Detail({ id, onClose, onChanged }: { id: string; onClose: () => void; onChanged: () => void }) {
  const [tick, setTick] = useState(0);
  const [dialog, setDialog] = useState<'approve' | 'reject' | null>(null);
  const { data: d, loading, error } = useFetch<App>('/admin/store-applications/' + id, tick);

  async function kirim(jalur: string, body?: unknown) {
    await request('POST', '/admin/store-applications/' + id + '/' + jalur, { body });
    setTick((t) => t + 1);
    onChanged();
  }

  const nik = d ? (d.id_number ?? d.nik ?? null) : null;
  const alamat = d ? [d.street, d.village, d.district, d.city, d.province, d.postal_code].filter(Boolean).join(', ') : '';

  return (
    <Modal title="Detail pengajuan toko" onClose={onClose} wide>
      {loading && !d && <Loading />}
      {error && <ErrorBox message={error} />}
      {d && (
        <>
          <Info
            rows={[
              ['Nama toko', d.store_name],
              ['Status', <Tag key="s" status={d.status} label={label[d.status]} />],
              ['Deskripsi', d.description || '-'],
              ['Telepon toko', d.phone],
              ['Alamat', alamat],
              ['Pemohon', d.applicant ? d.applicant.name + ' (' + d.applicant.email + ')' : '-'],
              ['Telepon pemohon', d.applicant?.phone ?? '-'],
              ['Nama sesuai identitas', d.id_holder_name],
              ['NIK', nik ?? '(tidak dikirim server)'],
              ['Diajukan', waktu(d.created_at)],
              ['Ditinjau', waktu(d.reviewed_at)],
              ['Alasan ditolak', d.rejection_reason ?? '-'],
              ['Toko dibuat', d.store ? d.store.name + ' (' + d.store.slug + ')' : '-'],
            ]}
          />
          <small className="muted">Membuka detail dan foto identitas tercatat di log audit.</small>

          <Foto id={d.id} type="id" judul="Foto identitas (KTP)" />
          {d.has_selfie ? <Foto id={d.id} type="selfie" judul="Selfie" /> : <p className="muted">Pemohon tidak mengunggah selfie.</p>}

          {d.status === 'pending' && (
            <div className="actions">
              <button className="btn danger" onClick={() => setDialog('reject')}>
                Tolak
              </button>
              <button className="btn primary" onClick={() => setDialog('approve')}>
                Setujui
              </button>
            </div>
          )}
          {dialog === 'approve' && (
            <ConfirmDialog
              title="Setujui pengajuan"
              message={
                'Toko "' + d.store_name + '" akan dibuat (aktif dan terverifikasi) beserta dompetnya, dan ' + (d.applicant?.name ?? 'pemohon') + ' menjadi penjual. Lanjutkan?'
              }
              confirmLabel="Setujui dan buat toko"
              onConfirm={() => kirim('approve')}
              onClose={() => setDialog(null)}
            />
          )}
          {dialog === 'reject' && (
            <ReasonDialog
              title="Tolak pengajuan"
              hint="Alasan ini dilihat pemohon. NIK yang sama bisa dipakai lagi untuk mengajukan ulang."
              min={5}
              max={1000}
              confirmLabel="Tolak pengajuan"
              onConfirm={(reason) => kirim('reject', { reason })}
              onClose={() => setDialog(null)}
            />
          )}
        </>
      )}
    </Modal>
  );
}

export default function StoreApplications() {
  const [status, setStatus] = useState('pending');
  const list = useList<App>('/admin/store-applications', { status });
  const [selected, setSelected] = useState<string | null>(null);

  return (
    <div>
      <PageTitle title="Pengajuan toko" />
      <div className="card toolbar">
        <label>
          Status
          <select value={status} onChange={(e) => setStatus(e.target.value)}>
            <option value="">Semua</option>
            {Object.entries(label).map(([k, v]) => (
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
                  <th>Nama toko</th>
                  <th>Pemohon</th>
                  <th>Kota</th>
                  <th>Status</th>
                  <th>Diajukan</th>
                </tr>
              </thead>
              <tbody>
                {list.items.map((a) => (
                  <tr key={a.id} className="click" onClick={() => setSelected(a.id)}>
                    <td>{a.store_name}</td>
                    <td>
                      {a.applicant?.name ?? '-'}
                      <div className="muted">{a.applicant?.email}</div>
                    </td>
                    <td>{a.city}</td>
                    <td>
                      <Tag status={a.status} label={label[a.status]} />
                    </td>
                    <td>{waktu(a.created_at)}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
        <Pagination meta={list.meta} onPage={list.setPage} />
      </div>
      {selected && <Detail id={selected} onClose={() => setSelected(null)} onChanged={list.reload} />}
    </div>
  );
}