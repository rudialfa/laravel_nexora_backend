import { useState } from 'react';
import { request } from '../api';
import { ConfirmDialog, ListState, Modal, Pagination } from '../components';
import { Tag } from '../components2';
import { pesanGalat } from '../errors';
import { bilangan, rupiah, waktu } from '../format';
import { useDebounced, useList } from '../hooks';
import { PageTitle } from '../ui';

type Voucher = {
  id: string;
  code: string;
  name: string;
  description: string | null;
  discount_type: 'percentage' | 'fixed';
  discount_value: number;
  max_discount: number | null;
  min_purchase: number;
  quota: number | null;
  used_count: number;
  per_user_limit: number;
  starts_at: string | null;
  ends_at: string | null;
  is_active: boolean;
  status: string;
  scope: string;
};

const labelStatus: Record<string, string> = {
  active: 'Aktif',
  inactive: 'Nonaktif',
  scheduled: 'Terjadwal',
  expired: 'Kedaluwarsa',
  exhausted: 'Habis',
};

/** ISO dari server -> nilai input datetime-local (waktu Jakarta). */
function keInput(iso: string | null): string {
  if (!iso) return '';
  const t = new Date(iso).getTime();
  if (Number.isNaN(t)) return '';
  return new Date(t + 7 * 3600 * 1000).toISOString().slice(0, 16);
}
/** Nilai input datetime-local (waktu Jakarta) -> string yang dikirim ke server. */
function keServer(v: string): string | null {
  return v ? v + ':00+07:00' : null;
}
function angka(s: string): number | null {
  return s.trim() === '' ? null : Number(s);
}

function Form({ awal, onClose, onSaved }: { awal: Voucher | null; onClose: () => void; onSaved: () => void }) {
  const edit = awal !== null;
  const [code, setCode] = useState(awal?.code ?? '');
  const [name, setName] = useState(awal?.name ?? '');
  const [desc, setDesc] = useState(awal?.description ?? '');
  const [tipe, setTipe] = useState<'percentage' | 'fixed'>(awal?.discount_type ?? 'percentage');
  const [nilai, setNilai] = useState(awal ? String(awal.discount_value) : '');
  const [maks, setMaks] = useState(awal?.max_discount != null ? String(awal.max_discount) : '');
  const [minBeli, setMinBeli] = useState(awal ? String(awal.min_purchase) : '0');
  const [kuota, setKuota] = useState(awal?.quota != null ? String(awal.quota) : '');
  const [perUser, setPerUser] = useState(awal ? String(awal.per_user_limit) : '1');
  const [mulai, setMulai] = useState(keInput(awal?.starts_at ?? null));
  const [akhir, setAkhir] = useState(keInput(awal?.ends_at ?? null));
  const [aktif, setAktif] = useState(awal?.is_active ?? true);
  const [busy, setBusy] = useState(false);
  const [err, setErr] = useState<string | null>(null);

  const n = angka(nilai);
  const batas = tipe === 'percentage' ? 100 : 1000000000;
  const salah: string[] = [];
  if (!edit && !/^[A-Z0-9_-]{4,40}$/.test(code)) salah.push('Kode 4-40 karakter: huruf besar, angka, - dan _.');
  if (name.trim().length < 3) salah.push('Nama minimal 3 karakter.');
  if (n === null || !Number.isInteger(n) || n < 1 || n > batas) salah.push('Nilai diskon 1-' + bilangan(batas) + (tipe === 'percentage' ? ' (persen).' : '.'));
  if (mulai && akhir && akhir <= mulai) salah.push('Waktu berakhir harus setelah waktu mulai.');
  const pu = angka(perUser);
  if (pu === null || !Number.isInteger(pu) || pu < 1 || pu > 100) salah.push('Batas per pengguna 1-100.');
  const valid = salah.length === 0;

  async function simpan() {
    if (!valid || busy) return;
    const body: Record<string, unknown> = {
      name: name.trim(),
      description: desc.trim() === '' ? null : desc.trim(),
      discount_type: tipe,
      discount_value: n,
      max_discount: tipe === 'percentage' ? angka(maks) : null,
      min_purchase: angka(minBeli) ?? 0,
      quota: angka(kuota),
      per_user_limit: pu,
      starts_at: keServer(mulai),
      ends_at: keServer(akhir),
      is_active: aktif,
    };
    if (!edit) {
      body.code = code;
      if (tipe === 'fixed') delete body.max_discount;
      if (body.starts_at === null) delete body.starts_at;
      if (body.ends_at === null) delete body.ends_at;
    }
    setBusy(true);
    setErr(null);
    try {
      if (edit) await request('PATCH', '/admin/vouchers/' + awal.id, { body });
      else await request('POST', '/admin/vouchers', { body });
      onSaved();
      onClose();
    } catch (e) {
      setErr(pesanGalat(e));
      setBusy(false);
    }
  }

  return (
    <Modal title={edit ? 'Ubah voucher ' + awal.code : 'Voucher platform baru'} onClose={onClose} wide>
      {err && <div className="error-box">{err}</div>}
      <label>
        Kode {edit && <span className="muted">(tidak dapat diubah)</span>}
        <input type="text" value={code} disabled={edit} maxLength={40} onChange={(e) => setCode(e.target.value.toUpperCase().replace(/\s/g, ''))} />
      </label>
      <label>
        Nama
        <input type="text" value={name} maxLength={100} onChange={(e) => setName(e.target.value)} />
      </label>
      <label>
        Deskripsi (opsional)
        <textarea rows={2} maxLength={500} value={desc} onChange={(e) => setDesc(e.target.value)} />
      </label>
      <div className="toolbar" style={{ padding: 0 }}>
        <label>
          Jenis diskon
          <select value={tipe} onChange={(e) => setTipe(e.target.value as 'percentage' | 'fixed')}>
            <option value="percentage">Persen</option>
            <option value="fixed">Potongan tetap (Rp)</option>
          </select>
        </label>
        <label>
          Nilai diskon {tipe === 'percentage' ? '(%)' : '(Rp)'}
          <input type="text" inputMode="numeric" value={nilai} onChange={(e) => setNilai(e.target.value.replace(/[^0-9]/g, ''))} />
        </label>
        {tipe === 'percentage' && (
          <label>
            Batas potongan (Rp, opsional)
            <input type="text" inputMode="numeric" value={maks} onChange={(e) => setMaks(e.target.value.replace(/[^0-9]/g, ''))} />
          </label>
        )}
      </div>
      <div className="toolbar" style={{ padding: 0 }}>
        <label>
          Minimal belanja (Rp)
          <input type="text" inputMode="numeric" value={minBeli} onChange={(e) => setMinBeli(e.target.value.replace(/[^0-9]/g, ''))} />
        </label>
        <label>
          Kuota (kosong = tanpa batas)
          <input type="text" inputMode="numeric" value={kuota} onChange={(e) => setKuota(e.target.value.replace(/[^0-9]/g, ''))} />
        </label>
        <label>
          Batas per pengguna
          <input type="text" inputMode="numeric" value={perUser} onChange={(e) => setPerUser(e.target.value.replace(/[^0-9]/g, ''))} />
        </label>
      </div>
      <div className="toolbar" style={{ padding: 0 }}>
        <label>
          Mulai berlaku (WIB, opsional)
          <input type="datetime-local" value={mulai} onChange={(e) => setMulai(e.target.value)} />
        </label>
        <label>
          Berakhir (WIB, opsional)
          <input type="datetime-local" value={akhir} onChange={(e) => setAkhir(e.target.value)} />
        </label>
      </div>
      <label style={{ flexDirection: 'row', alignItems: 'center', gap: 8 }}>
        <input type="checkbox" checked={aktif} onChange={(e) => setAktif(e.target.checked)} />
        Voucher aktif
      </label>
      {!valid && (
        <ul className="list-plain field-error">
          {salah.map((s) => (
            <li key={s}>{s}</li>
          ))}
        </ul>
      )}
      <div className="actions">
        <button className="btn" onClick={onClose}>
          Batal
        </button>
        <button className="btn primary" disabled={!valid || busy} onClick={() => void simpan()}>
          {busy ? 'Menyimpan...' : edit ? 'Simpan perubahan' : 'Buat voucher'}
        </button>
      </div>
    </Modal>
  );
}

export default function Vouchers() {
  const [q, setQ] = useState('');
  const [status, setStatus] = useState('');
  const dq = useDebounced(q);
  const list = useList<Voucher>('/admin/vouchers', { q: dq, status });
  const [form, setForm] = useState<Voucher | 'baru' | null>(null);
  const [hapus, setHapus] = useState<Voucher | null>(null);
  const [toggleErr, setToggleErr] = useState<string | null>(null);

  async function toggle(v: Voucher) {
    setToggleErr(null);
    try {
      await request('PATCH', '/admin/vouchers/' + v.id, { body: { is_active: !v.is_active } });
      list.reload();
    } catch (e) {
      setToggleErr(pesanGalat(e));
    }
  }

  const diskon = (v: Voucher) =>
    v.discount_type === 'percentage'
      ? v.discount_value + '%' + (v.max_discount ? ' (maks ' + rupiah(v.max_discount) + ')' : '')
      : rupiah(v.discount_value);

  return (
    <div>
      <PageTitle title="Voucher platform" />
      <div className="card toolbar">
        <label>
          Cari
          <input type="search" placeholder="Kode atau nama" value={q} onChange={(e) => setQ(e.target.value)} />
        </label>
        <label>
          Status
          <select value={status} onChange={(e) => setStatus(e.target.value)}>
            <option value="">Semua</option>
            {Object.entries(labelStatus).map(([k, v]) => (
              <option key={k} value={k}>
                {v}
              </option>
            ))}
          </select>
        </label>
        <div className="actions">
          <button className="btn primary" onClick={() => setForm('baru')}>
            Voucher baru
          </button>
        </div>
      </div>
      {toggleErr && <div className="error-box">{toggleErr}</div>}

      <div className="card">
        <ListState loading={list.loading} error={list.error} count={list.items.length} onRetry={list.reload} />
        {list.items.length > 0 && (
          <div className="table-wrap">
            <table className="table">
              <thead>
                <tr>
                  <th>Kode</th>
                  <th>Diskon</th>
                  <th className="num">Min. belanja</th>
                  <th>Dipakai</th>
                  <th>Periode</th>
                  <th>Status</th>
                  <th></th>
                </tr>
              </thead>
              <tbody>
                {list.items.map((v) => (
                  <tr key={v.id}>
                    <td>
                      <b>{v.code}</b>
                      <div className="muted">{v.name}</div>
                    </td>
                    <td>{diskon(v)}</td>
                    <td className="num">{rupiah(v.min_purchase)}</td>
                    <td>
                      {v.used_count}/{v.quota ?? '\u221e'}
                      <div className="muted">maks {v.per_user_limit}/pengguna</div>
                    </td>
                    <td>
                      {v.starts_at ? waktu(v.starts_at) : 'Langsung'}
                      <div className="muted">s/d {v.ends_at ? waktu(v.ends_at) : 'tanpa batas'}</div>
                    </td>
                    <td>
                      <Tag status={v.status} label={labelStatus[v.status]} />
                    </td>
                    <td className="num">
                      <div className="actions">
                        <button className="btn" onClick={() => void toggle(v)}>
                          {v.is_active ? 'Nonaktifkan' : 'Aktifkan'}
                        </button>
                        <button className="btn" onClick={() => setForm(v)}>
                          Ubah
                        </button>
                        <button className="btn danger" onClick={() => setHapus(v)}>
                          Hapus
                        </button>
                      </div>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
        <Pagination meta={list.meta} onPage={list.setPage} />
      </div>

      {form && <Form awal={form === 'baru' ? null : form} onClose={() => setForm(null)} onSaved={list.reload} />}
      {hapus && (
        <ConfirmDialog
          title="Hapus voucher"
          message={'Hapus voucher ' + hapus.code + '? Voucher yang sudah dipakai sebaiknya cukup dinonaktifkan.'}
          confirmLabel="Hapus"
          onConfirm={async () => {
            await request('DELETE', '/admin/vouchers/' + hapus.id);
            list.reload();
          }}
          onClose={() => setHapus(null)}
        />
      )}
    </div>
  );
}