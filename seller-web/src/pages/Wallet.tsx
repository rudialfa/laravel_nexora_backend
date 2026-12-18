import { useState, type FormEvent } from 'react';
import { request } from '../api';
import { daftarGalat } from '../errors';
import { bilangan, rupiah, waktu, type Kelas } from '../format';
import { useFetch, useList } from '../hooks';
import { Badge, ErrorBox, ErrorList, Field, Loading, Modal, PageTitle, Pagination, Stat } from '../ui';

type Ringkasan = {
  available: number;
  pending: number;
  total: number;
  min_withdrawal: number;
  withdrawals_pending_count: number;
  withdrawals_pending_amount: number;
  max_pending_withdrawals: number;
};

type Mutasi = {
  id: number;
  type: string;
  bucket: string;
  amount: number;
  balance_after: number;
  description: string | null;
  reference: { type: string; number?: string } | null;
  created_at: string | null;
};

// eslint-disable-next-line @typescript-eslint/no-explicit-any
type Longgar = Record<string, any>;

const LABEL_TARIK: Record<string, string> = { pending: 'Menunggu', approved: 'Disetujui', paid: 'Sudah ditransfer', rejected: 'Ditolak' };
const KELAS_TARIK: Record<string, Kelas> = { pending: 'warn', approved: 'info', paid: 'ok', rejected: 'bad' };

function namaRekening(r: Longgar): string {
  const bank = r.bank_name ?? r.bank_code ?? r.bank ?? '';
  const no = r.account_number ?? r.account_number_masked ?? r.number_masked ?? r.account_no ?? '';
  const nama = r.account_name ?? r.holder_name ?? '';
  return [bank, no, nama ? 'a.n. ' + nama : ''].filter((x) => String(x).trim() !== '').join(' - ') || 'Rekening';
}

export default function Wallet() {
  const [tick, setTick] = useState(0);
  const { data: s, loading, error } = useFetch<Ringkasan>('/seller/wallet', tick);
  const [tarik, setTarik] = useState(false);
  const [tab, setTab] = useState<'mutasi' | 'penarikan'>('mutasi');
  const reloadSemua = () => setTick((t) => t + 1);

  return (
    <div>
      <PageTitle title="Saldo dan penarikan">
        <button className="btn" onClick={reloadSemua}>
          Muat ulang
        </button>
        <button className="btn primary" disabled={!s} onClick={() => setTarik(true)}>
          Tarik dana
        </button>
      </PageTitle>
      {error && <ErrorBox message={error} onRetry={reloadSemua} />}
      {loading && !s && <Loading />}
      {s && (
        <div className="grid">
          <Stat label="Saldo tersedia" value={rupiah(s.available)} hint="Bisa ditarik" />
          <Stat label="Saldo tertahan" value={rupiah(s.pending)} hint="Cair setelah pesanan selesai" />
          <Stat label="Total" value={rupiah(s.total)} />
          <Stat
            label="Penarikan menunggu"
            value={bilangan(s.withdrawals_pending_count)}
            hint={rupiah(s.withdrawals_pending_amount) + ' (maks ' + s.max_pending_withdrawals + ' pengajuan)'}
          />
        </div>
      )}
      <div className="card pad">
        <div className="row" style={{ marginBottom: 12 }}>
          <button className={'btn' + (tab === 'mutasi' ? ' primary' : '')} onClick={() => setTab('mutasi')}>
            Mutasi saldo
          </button>
          <button className={'btn' + (tab === 'penarikan' ? ' primary' : '')} onClick={() => setTab('penarikan')}>
            Riwayat penarikan
          </button>
        </div>
        {tab === 'mutasi' ? <DaftarMutasi tick={tick} /> : <DaftarPenarikan tick={tick} />}
      </div>
      {tarik && s && (
        <TarikDialog
          ringkas={s}
          onClose={() => setTarik(false)}
          onDone={() => {
            setTarik(false);
            setTab('penarikan');
            reloadSemua();
          }}
        />
      )}
    </div>
  );
}

function DaftarMutasi({ tick }: { tick: number }) {
  const { items, meta, loading, error, setPage, reload } = useList<Mutasi>('/seller/wallet/transactions', { t: tick });
  return (
    <>
      {error && <ErrorBox message={error} onRetry={reload} />}
      {loading && items.length === 0 && <Loading />}
      {!loading && !error && items.length === 0 && <p className="muted pad">Belum ada mutasi saldo.</p>}
      {items.length > 0 && (
        <div className="table-wrap">
          <table className="table">
            <thead>
              <tr>
                <th>Waktu</th>
                <th>Keterangan</th>
                <th>Jumlah</th>
                <th>Saldo setelah</th>
              </tr>
            </thead>
            <tbody>
              {items.map((m) => (
                <tr key={m.id}>
                  <td>{waktu(m.created_at)}</td>
                  <td>
                    {m.description || m.type}
                    <div className="muted">
                      {m.bucket === 'pending' ? 'Saldo tertahan' : 'Saldo tersedia'}
                      {m.reference?.number ? ' - ' + m.reference.number : ''}
                    </div>
                  </td>
                  <td>{rupiah(m.amount)}</td>
                  <td>{rupiah(m.balance_after)}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}
      <Pagination meta={meta} onPage={setPage} />
    </>
  );
}

function DaftarPenarikan({ tick }: { tick: number }) {
  const { items, meta, loading, error, setPage, reload } = useList<Longgar>('/seller/withdrawals', { t: tick });
  return (
    <>
      {error && <ErrorBox message={error} onRetry={reload} />}
      {loading && items.length === 0 && <Loading />}
      {!loading && !error && items.length === 0 && <p className="muted pad">Belum ada pengajuan penarikan.</p>}
      {items.length > 0 && (
        <div className="table-wrap">
          <table className="table">
            <thead>
              <tr>
                <th>Diajukan</th>
                <th>Jumlah</th>
                <th>Tujuan</th>
                <th>Status</th>
              </tr>
            </thead>
            <tbody>
              {items.map((w, i) => {
                const st = String(w.status ?? '');
                const rek = (w.bank_account ?? w.bank ?? w) as Longgar;
                return (
                  <tr key={String(w.id ?? i)}>
                    <td>{waktu(w.created_at ?? w.requested_at)}</td>
                    <td>{rupiah(Number(w.amount ?? 0))}</td>
                    <td>{namaRekening(rek)}</td>
                    <td>
                      <Badge kelas={KELAS_TARIK[st] ?? 'info'} label={LABEL_TARIK[st] ?? st} />
                      {st === 'rejected' && (w.reject_reason || w.rejection_reason || w.reason) && (
                        <div className="muted">{String(w.reject_reason ?? w.rejection_reason ?? w.reason)}</div>
                      )}
                      {st === 'paid' && w.transfer_reference && <div className="muted">Ref: {String(w.transfer_reference)}</div>}
                    </td>
                  </tr>
                );
              })}
            </tbody>
          </table>
        </div>
      )}
      <Pagination meta={meta} onPage={setPage} />
    </>
  );
}

function TarikDialog({ ringkas, onClose, onDone }: { ringkas: Ringkasan; onClose: () => void; onDone: () => void }) {
  const { data, loading, error } = useFetch<Longgar[] | { items: Longgar[] }>('/seller/store/bank-accounts');
  const rekening: Longgar[] = Array.isArray(data) ? data : data && 'items' in data ? data.items : [];
  const [pilih, setPilih] = useState('');
  const [jumlah, setJumlah] = useState('');
  const [busy, setBusy] = useState(false);
  const [galat, setGalat] = useState<string[]>([]);
  const terpilih = pilih || String(rekening.find((r) => r.is_default)?.id ?? rekening[0]?.id ?? '');
  const n = Number(jumlah || 0);

  async function kirim(e: FormEvent) {
    e.preventDefault();
    if (!terpilih) return;
    setBusy(true);
    setGalat([]);
    try {
      await request('POST', '/seller/withdrawals', { body: { bank_account_id: terpilih, amount: n } });
      onDone();
    } catch (err) {
      setGalat(daftarGalat(err));
      setBusy(false);
    }
  }

  return (
    <Modal title="Tarik dana" onClose={() => !busy && onClose()}>
      <form className="stack" onSubmit={kirim}>
        <p className="muted">
          Saldo tersedia {rupiah(ringkas.available)}. Minimal penarikan {rupiah(ringkas.min_withdrawal)}. Dana ditransfer manual oleh tim Nexora setelah disetujui.
        </p>
        {loading && <Loading text="Memuat rekening..." />}
        {error && <ErrorBox message={error} />}
        {!loading && !error && rekening.length === 0 && (
          <div className="error-box">Belum ada rekening bank. Tambahkan rekening di pengaturan toko (aplikasi Nexora) terlebih dahulu.</div>
        )}
        {rekening.length > 0 && (
          <Field label="Rekening tujuan">
            <select value={terpilih} onChange={(e) => setPilih(e.target.value)}>
              {rekening.map((r) => (
                <option key={String(r.id)} value={String(r.id)}>
                  {namaRekening(r)}
                </option>
              ))}
            </select>
          </Field>
        )}
        <Field label="Jumlah (Rp)">
          <input inputMode="numeric" value={jumlah} onChange={(e) => setJumlah(e.target.value.replace(/\D/g, ''))} required />
        </Field>
        <ErrorList items={galat} />
        <div className="actions">
          <button type="button" className="btn" onClick={onClose} disabled={busy}>
            Batal
          </button>
          <button
            className="btn primary"
            type="submit"
            disabled={busy || !terpilih || n < ringkas.min_withdrawal || n > ringkas.available}
          >
            {busy ? 'Mengajukan...' : 'Ajukan penarikan'}
          </button>
        </div>
      </form>
    </Modal>
  );
}