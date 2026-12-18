import { useState, type FormEvent } from 'react';
import { request } from '../api';
import { daftarGalat } from '../errors';
import { bilangan, dariInputJakarta, keInputJakarta, rupiah, waktu } from '../format';
import { useDebounced, useList } from '../hooks';
import { Badge, ConfirmDialog, ErrorBox, ErrorList, Field, Loading, Modal, PageTitle, Pagination } from '../ui';

// eslint-disable-next-line @typescript-eslint/no-explicit-any
type V = Record<string, any>;

const STATUS: [string, string][] = [
  ['active', 'Aktif'],
  ['scheduled', 'Terjadwal'],
  ['inactive', 'Nonaktif'],
  ['expired', 'Kedaluwarsa'],
  ['exhausted', 'Kuota habis'],
];

function potongan(v: V): string {
  const n = Number(v.discount_value ?? 0);
  if (v.discount_type === 'percentage') return n + '%' + (v.max_discount ? ' (maks ' + rupiah(Number(v.max_discount)) + ')' : '');
  return rupiah(n);
}

export default function Vouchers() {
  const [status, setStatus] = useState('');
  const [q, setQ] = useState('');
  const cari = useDebounced(q.trim());
  const { items, meta, loading, error, setPage, reload } = useList<V>('/seller/vouchers', { status: status || undefined, q: cari || undefined });
  const [dialog, setDialog] = useState<{ v: V | null } | null>(null);
  const [hapus, setHapus] = useState<V | null>(null);

  return (
    <div>
      <PageTitle title="Voucher toko">
        <button className="btn primary" onClick={() => setDialog({ v: null })}>
          Buat voucher
        </button>
      </PageTitle>
      <div className="card pad">
        <div className="filters">
          <input placeholder="Cari kode atau nama..." value={q} onChange={(e) => setQ(e.target.value)} />
          <select value={status} onChange={(e) => setStatus(e.target.value)}>
            <option value="">Semua status</option>
            {STATUS.map(([k, l]) => (
              <option key={k} value={k}>
                {l}
              </option>
            ))}
          </select>
        </div>
        {error && <ErrorBox message={error} onRetry={reload} />}
        {loading && items.length === 0 && <Loading />}
        {!loading && !error && items.length === 0 && <p className="muted pad">Belum ada voucher.</p>}
        {items.length > 0 && (
          <div className="table-wrap">
            <table className="table">
              <thead>
                <tr>
                  <th>Voucher</th>
                  <th>Potongan</th>
                  <th>Syarat</th>
                  <th>Pemakaian</th>
                  <th>Status</th>
                  <th />
                </tr>
              </thead>
              <tbody>
                {items.map((v) => {
                  const st = String(v.status ?? (v.is_active ? 'active' : 'inactive'));
                  const label = STATUS.find((s) => s[0] === st)?.[1] ?? st;
                  const pakai = Number(v.used_count ?? v.usage_count ?? v.used ?? 0);
                  return (
                    <tr key={String(v.id)}>
                      <td>
                        <b>{v.code}</b>
                        <div className="muted">{v.name}</div>
                      </td>
                      <td>{potongan(v)}</td>
                      <td>
                        Min. belanja {rupiah(Number(v.min_purchase ?? 0))}
                        <div className="muted">
                          {v.starts_at ? waktu(v.starts_at) : 'Langsung'} - {v.ends_at ? waktu(v.ends_at) : 'Tanpa batas'}
                        </div>
                      </td>
                      <td>
                        {bilangan(pakai)} / {v.quota ? bilangan(Number(v.quota)) : 'tak terbatas'}
                      </td>
                      <td>
                        <Badge kelas={st === 'active' ? 'ok' : st === 'scheduled' ? 'info' : 'warn'} label={label} />
                      </td>
                      <td>
                        <div className="row">
                          <button className="btn sm" onClick={() => setDialog({ v })}>
                            Ubah
                          </button>
                          <button className="btn sm danger" onClick={() => setHapus(v)}>
                            Hapus
                          </button>
                        </div>
                      </td>
                    </tr>
                  );
                })}
              </tbody>
            </table>
          </div>
        )}
        <Pagination meta={meta} onPage={setPage} />
      </div>
      {dialog && (
        <VoucherDialog
          v={dialog.v}
          onClose={() => setDialog(null)}
          onSaved={() => {
            setDialog(null);
            reload();
          }}
        />
      )}
      {hapus && (
        <ConfirmDialog
          title="Hapus voucher"
          danger
          confirmLabel="Hapus voucher"
          message={<>Hapus voucher <b>{hapus.code}</b>?</>}
          onConfirm={async () => {
            await request('DELETE', '/seller/vouchers/' + hapus.id);
            reload();
          }}
          onClose={() => setHapus(null)}
        />
      )}
    </div>
  );
}

function teks(x: unknown): string {
  return x === null || x === undefined ? '' : String(x);
}

function angka(s: string): number | null {
  const t = s.trim();
  if (t === '') return null;
  const n = Number(t);
  return Number.isFinite(n) ? n : null;
}

function VoucherDialog({ v, onClose, onSaved }: { v: V | null; onClose: () => void; onSaved: () => void }) {
  const [kode, setKode] = useState(teks(v?.code));
  const [nama, setNama] = useState(teks(v?.name));
  const [deskripsi, setDeskripsi] = useState(teks(v?.description));
  const [jenis, setJenis] = useState<string>(v?.discount_type ?? 'percentage');
  const [nilai, setNilai] = useState(teks(v?.discount_value));
  const [maks, setMaks] = useState(teks(v?.max_discount));
  const [minBelanja, setMinBelanja] = useState(teks(v?.min_purchase ?? '0'));
  const [kuota, setKuota] = useState(teks(v?.quota));
  const [batasUser, setBatasUser] = useState(teks(v?.per_user_limit ?? '1'));
  const [mulai, setMulai] = useState(keInputJakarta(v?.starts_at));
  const [selesai, setSelesai] = useState(keInputJakarta(v?.ends_at));
  const [aktif, setAktif] = useState<boolean>(v ? v.is_active !== false : true);
  const [busy, setBusy] = useState(false);
  const [galat, setGalat] = useState<string[]>([]);
  const persen = jenis === 'percentage';

  async function kirim(e: FormEvent) {
    e.preventDefault();
    setBusy(true);
    setGalat([]);
    const body: Record<string, unknown> = {
      name: nama.trim(),
      description: deskripsi.trim() === '' ? null : deskripsi.trim(),
      discount_type: jenis,
      discount_value: angka(nilai),
      max_discount: persen ? angka(maks) : null,
      min_purchase: angka(minBelanja) ?? 0,
      quota: angka(kuota),
      per_user_limit: angka(batasUser) ?? 1,
      starts_at: dariInputJakarta(mulai),
      ends_at: dariInputJakarta(selesai),
      is_active: aktif,
    };
    try {
      if (v) await request('PATCH', '/seller/vouchers/' + v.id, { body });
      else await request('POST', '/seller/vouchers', { body: { ...body, code: kode.trim().toUpperCase() } });
      onSaved();
    } catch (err) {
      setGalat(daftarGalat(err));
      setBusy(false);
    }
  }

  return (
    <Modal title={v ? 'Ubah voucher ' + v.code : 'Buat voucher'} onClose={() => !busy && onClose()} wide>
      <form className="stack" onSubmit={kirim}>
        <div className="form-grid">
          {!v && (
            <Field label="Kode voucher" hint="Huruf besar, angka, - dan _ (4-40 karakter). Tidak bisa diubah nanti.">
              <input value={kode} onChange={(e) => setKode(e.target.value.toUpperCase())} minLength={4} maxLength={40} required />
            </Field>
          )}
          <Field label="Nama voucher">
            <input value={nama} onChange={(e) => setNama(e.target.value)} minLength={3} maxLength={100} required />
          </Field>
          <Field label="Jenis diskon">
            <select value={jenis} onChange={(e) => setJenis(e.target.value)}>
              <option value="percentage">Persen (%)</option>
              <option value="fixed">Nominal (Rp)</option>
            </select>
          </Field>
          <Field label={persen ? 'Besar diskon (1-100 %)' : 'Besar diskon (Rp)'}>
            <input inputMode="numeric" value={nilai} onChange={(e) => setNilai(e.target.value.replace(/\D/g, ''))} required />
          </Field>
          {persen && (
            <Field label="Batas potongan maksimal (Rp, opsional)">
              <input inputMode="numeric" value={maks} onChange={(e) => setMaks(e.target.value.replace(/\D/g, ''))} />
            </Field>
          )}
          <Field label="Minimal belanja (Rp)">
            <input inputMode="numeric" value={minBelanja} onChange={(e) => setMinBelanja(e.target.value.replace(/\D/g, ''))} />
          </Field>
          <Field label="Kuota (kosong = tak terbatas)">
            <input inputMode="numeric" value={kuota} onChange={(e) => setKuota(e.target.value.replace(/\D/g, ''))} />
          </Field>
          <Field label="Batas pakai per pembeli (1-100)">
            <input inputMode="numeric" value={batasUser} onChange={(e) => setBatasUser(e.target.value.replace(/\D/g, ''))} />
          </Field>
          <Field label="Mulai berlaku (opsional)">
            <input type="datetime-local" value={mulai} onChange={(e) => setMulai(e.target.value)} />
          </Field>
          <Field label="Berakhir (opsional)" hint="Harus di masa depan.">
            <input type="datetime-local" value={selesai} onChange={(e) => setSelesai(e.target.value)} />
          </Field>
        </div>
        <Field label="Deskripsi (opsional)">
          <textarea rows={2} value={deskripsi} onChange={(e) => setDeskripsi(e.target.value)} maxLength={500} />
        </Field>
        <label className="check">
          <input type="checkbox" checked={aktif} onChange={(e) => setAktif(e.target.checked)} /> Voucher aktif
        </label>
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