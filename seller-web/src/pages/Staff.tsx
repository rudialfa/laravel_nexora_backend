import { useState, type FormEvent } from 'react';
import { request } from '../api';
import { daftarGalat } from '../errors';
import { useFetch } from '../hooks';
import { ConfirmDialog, ErrorBox, ErrorList, Field, Loading, Modal, PageTitle } from '../ui';

// eslint-disable-next-line @typescript-eslint/no-explicit-any
type Longgar = Record<string, any>;

const IZIN: [string, string][] = [
  ['products.manage', 'Kelola produk'],
  ['orders.manage', 'Kelola pesanan'],
  ['chat.reply', 'Balas chat'],
  ['vouchers.manage', 'Kelola voucher'],
  ['reports.view', 'Lihat laporan'],
];

function idStaf(s: Longgar): string {
  return String(s.user_id ?? s.id ?? s.uuid ?? '');
}

function namaStaf(s: Longgar): string {
  const u = (s.user ?? s) as Longgar;
  return String(u.name ?? s.name ?? '-');
}

function emailStaf(s: Longgar): string {
  const u = (s.user ?? s) as Longgar;
  return String(u.email ?? s.email ?? '');
}

export default function Staff() {
  const [tick, setTick] = useState(0);
  const { data, loading, error } = useFetch<Longgar[] | { items: Longgar[] }>('/seller/staff', tick);
  const daftar: Longgar[] = Array.isArray(data) ? data : data && 'items' in data ? data.items : [];
  const [dialog, setDialog] = useState<{ s: Longgar | null } | null>(null);
  const [hapus, setHapus] = useState<Longgar | null>(null);
  const reload = () => setTick((t) => t + 1);

  return (
    <div>
      <PageTitle title="Staf toko">
        <button className="btn primary" onClick={() => setDialog({ s: null })}>
          Tambah staf
        </button>
      </PageTitle>
      <p className="muted">Staf harus sudah punya akun Nexora. Masukkan email akunnya, lalu pilih izin yang diberikan.</p>
      {error && <ErrorBox message={error} onRetry={reload} />}
      {loading && !data && <Loading />}
      {data && daftar.length === 0 && <div className="card pad muted">Belum ada staf.</div>}
      {daftar.length > 0 && (
        <div className="card pad">
          <div className="table-wrap">
            <table className="table">
              <thead>
                <tr>
                  <th>Staf</th>
                  <th>Izin</th>
                  <th />
                </tr>
              </thead>
              <tbody>
                {daftar.map((s) => {
                  const izin: string[] = Array.isArray(s.permissions) ? s.permissions : [];
                  return (
                    <tr key={idStaf(s)}>
                      <td>
                        <b>{namaStaf(s)}</b>
                        <div className="muted">{emailStaf(s)}</div>
                      </td>
                      <td>{izin.map((p) => IZIN.find((i) => i[0] === p)?.[1] ?? p).join(', ') || '-'}</td>
                      <td>
                        <div className="row">
                          <button className="btn sm" onClick={() => setDialog({ s })}>
                            Ubah izin
                          </button>
                          <button className="btn sm danger" onClick={() => setHapus(s)}>
                            Cabut
                          </button>
                        </div>
                      </td>
                    </tr>
                  );
                })}
              </tbody>
            </table>
          </div>
        </div>
      )}
      {dialog && (
        <StafDialog
          s={dialog.s}
          onClose={() => setDialog(null)}
          onSaved={() => {
            setDialog(null);
            reload();
          }}
        />
      )}
      {hapus && (
        <ConfirmDialog
          title="Cabut akses staf"
          danger
          confirmLabel="Cabut akses"
          message={<>Cabut akses <b>{namaStaf(hapus)}</b> dari toko ini?</>}
          onConfirm={async () => {
            await request('DELETE', '/seller/staff/' + idStaf(hapus));
            reload();
          }}
          onClose={() => setHapus(null)}
        />
      )}
    </div>
  );
}

function StafDialog({ s, onClose, onSaved }: { s: Longgar | null; onClose: () => void; onSaved: () => void }) {
  const [email, setEmail] = useState('');
  const [izin, setIzin] = useState<string[]>(s && Array.isArray(s.permissions) ? [...s.permissions] : []);
  const [busy, setBusy] = useState(false);
  const [galat, setGalat] = useState<string[]>([]);

  const ganti = (p: string) => setIzin((x) => (x.includes(p) ? x.filter((y) => y !== p) : [...x, p]));

  async function kirim(e: FormEvent) {
    e.preventDefault();
    if (izin.length === 0) {
      setGalat(['Pilih minimal satu izin.']);
      return;
    }
    setBusy(true);
    setGalat([]);
    try {
      if (s) await request('PATCH', '/seller/staff/' + idStaf(s), { body: { permissions: izin } });
      else await request('POST', '/seller/staff', { body: { email: email.trim(), permissions: izin } });
      onSaved();
    } catch (err) {
      setGalat(daftarGalat(err));
      setBusy(false);
    }
  }

  return (
    <Modal title={s ? 'Ubah izin: ' + namaStaf(s) : 'Tambah staf'} onClose={() => !busy && onClose()}>
      <form className="stack" onSubmit={kirim}>
        {!s && (
          <Field label="Email akun staf">
            <input type="email" value={email} onChange={(e) => setEmail(e.target.value)} required />
          </Field>
        )}
        <div className="stack">
          <span className="field-label">Izin</span>
          {IZIN.map(([k, label]) => (
            <label key={k} className="check">
              <input type="checkbox" checked={izin.includes(k)} onChange={() => ganti(k)} />
              {label}
            </label>
          ))}
        </div>
        <ErrorList items={galat} />
        <div className="actions">
          <button type="button" className="btn" onClick={onClose} disabled={busy}>
            Batal
          </button>
          <button className="btn primary" type="submit" disabled={busy}>
            {busy ? 'Menyimpan...' : 'Simpan'}
          </button>
        </div>
      </form>
    </Modal>
  );
}