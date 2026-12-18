import { useState, type FormEvent } from 'react';
import { request } from '../api';
import { daftarGalat, pesanGalat } from '../errors';
import { waktu } from '../format';
import { useFetch } from '../hooks';
import { Badge, ConfirmDialog, ErrorBox, ErrorList, Field, Loading, Modal, PageTitle } from '../ui';

type Rek = {
  id: string;
  bank_code: string;
  bank_name: string;
  account_name: string;
  account_number_masked: string;
  is_default: boolean;
  created_at: string | null;
};

const BANK: [string, string][] = [
  ['bca', 'BCA'],
  ['bni', 'BNI'],
  ['bri', 'BRI'],
  ['mandiri', 'Mandiri'],
  ['bsi', 'BSI'],
  ['cimb', 'CIMB Niaga'],
  ['permata', 'Permata'],
  ['danamon', 'Danamon'],
];

export default function BankAccounts() {
  const [tick, setTick] = useState(0);
  const { data, loading, error } = useFetch<Rek[]>('/seller/store/bank-accounts', tick);
  const [tambah, setTambah] = useState(false);
  const [hapus, setHapus] = useState<Rek | null>(null);
  const [aksiGalat, setAksiGalat] = useState<string | null>(null);
  const reload = () => setTick((t) => t + 1);

  async function jadikanUtama(r: Rek) {
    setAksiGalat(null);
    try {
      await request('POST', '/seller/store/bank-accounts/' + r.id + '/default');
      reload();
    } catch (e) {
      setAksiGalat(pesanGalat(e));
    }
  }

  return (
    <div>
      <PageTitle title="Rekening bank">
        <button className="btn primary" onClick={() => setTambah(true)}>
          Tambah rekening
        </button>
      </PageTitle>
      <p className="muted">Rekening ini dipakai sebagai tujuan penarikan dana. Nomor rekening hanya ditampilkan 4 digit terakhir.</p>
      {error && <ErrorBox message={error} onRetry={reload} />}
      {aksiGalat && <ErrorBox message={aksiGalat} />}
      {loading && !data && <Loading />}
      {data && data.length === 0 && <div className="card pad muted">Belum ada rekening.</div>}
      {data && data.length > 0 && (
        <div className="card pad">
          <div className="table-wrap">
            <table className="table">
              <thead>
                <tr>
                  <th>Bank</th>
                  <th>Nomor</th>
                  <th>Atas nama</th>
                  <th />
                </tr>
              </thead>
              <tbody>
                {data.map((r) => (
                  <tr key={r.id}>
                    <td>
                      <b>{r.bank_name}</b>
                      <div className="muted">Ditambahkan {waktu(r.created_at)}</div>
                    </td>
                    <td>{r.account_number_masked}</td>
                    <td>
                      {r.account_name} {r.is_default && <Badge kelas="ok" label="Utama" />}
                    </td>
                    <td>
                      <div className="row">
                        {!r.is_default && (
                          <button className="btn sm" onClick={() => void jadikanUtama(r)}>
                            Jadikan utama
                          </button>
                        )}
                        <button className="btn sm danger" onClick={() => setHapus(r)}>
                          Hapus
                        </button>
                      </div>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </div>
      )}
      {tambah && (
        <TambahDialog
          pertama={!data || data.length === 0}
          onClose={() => setTambah(false)}
          onSaved={() => {
            setTambah(false);
            reload();
          }}
        />
      )}
      {hapus && (
        <ConfirmDialog
          title="Hapus rekening"
          danger
          confirmLabel="Hapus rekening"
          message={<>Hapus rekening <b>{hapus.bank_name} {hapus.account_number_masked}</b>?</>}
          onConfirm={async () => {
            await request('DELETE', '/seller/store/bank-accounts/' + hapus.id);
            reload();
          }}
          onClose={() => setHapus(null)}
        />
      )}
    </div>
  );
}

function TambahDialog({ pertama, onClose, onSaved }: { pertama: boolean; onClose: () => void; onSaved: () => void }) {
  const [kode, setKode] = useState('bca');
  const [namaBank, setNamaBank] = useState('BCA');
  const [namaAkun, setNamaAkun] = useState('');
  const [nomor, setNomor] = useState('');
  const [utama, setUtama] = useState(pertama);
  const [busy, setBusy] = useState(false);
  const [galat, setGalat] = useState<string[]>([]);

  function pilihBank(k: string) {
    setKode(k);
    const b = BANK.find((x) => x[0] === k);
    if (b) setNamaBank(b[1]);
  }

  async function kirim(e: FormEvent) {
    e.preventDefault();
    setBusy(true);
    setGalat([]);
    try {
      await request('POST', '/seller/store/bank-accounts', {
        body: { bank_code: kode.trim().toLowerCase(), bank_name: namaBank.trim(), account_name: namaAkun.trim(), account_number: nomor.trim(), is_default: utama },
      });
      onSaved();
    } catch (err) {
      setGalat(daftarGalat(err));
      setBusy(false);
    }
  }

  return (
    <Modal title="Tambah rekening" onClose={() => !busy && onClose()}>
      <form className="stack" onSubmit={kirim}>
        <Field label="Bank">
          <select value={BANK.some((b) => b[0] === kode) ? kode : ''} onChange={(e) => pilihBank(e.target.value)}>
            {BANK.map((b) => (
              <option key={b[0]} value={b[0]}>
                {b[1]}
              </option>
            ))}
            <option value="">Bank lain (isi manual)</option>
          </select>
        </Field>
        <div className="form-grid">
          <Field label="Kode bank" hint="Huruf kecil, mis. bca">
            <input value={kode} onChange={(e) => setKode(e.target.value)} required />
          </Field>
          <Field label="Nama bank">
            <input value={namaBank} onChange={(e) => setNamaBank(e.target.value)} required />
          </Field>
        </div>
        <Field label="Nama pemilik rekening" hint="Sesuai buku tabungan.">
          <input value={namaAkun} onChange={(e) => setNamaAkun(e.target.value)} required />
        </Field>
        <Field label="Nomor rekening">
          <input inputMode="numeric" value={nomor} onChange={(e) => setNomor(e.target.value.replace(/[^\d]/g, '').slice(0, 20))} required />
        </Field>
        <label className="check">
          <input type="checkbox" checked={utama} onChange={(e) => setUtama(e.target.checked)} /> Jadikan rekening utama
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