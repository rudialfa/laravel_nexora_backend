import { useState, type ChangeEvent, type FormEvent } from 'react';
import { request } from '../api';
import { daftarGalat } from '../errors';
import { kelasStatusKomplain, labelStatusKomplain, rupiah, waktu } from '../format';
import { useDebounced, useFetch, useList } from '../hooks';
import { Badge, ErrorBox, ErrorList, Field, Info, Loading, Modal, PageTitle, Pagination } from '../ui';

type Ringkas = {
  id: string;
  status: string;
  reason_code: string;
  requested_amount: number | null;
  order: { number: string | null; grand_total: number };
  can_respond: boolean;
  created_at: string | null;
};

type Detail = Ringkas & {
  description: string;
  approved_amount: number | null;
  buyer?: { name: string | null };
  seller_response: { decision: string; text: string; responded_at: string | null } | null;
  seller_respond_until: string | null;
  admin_note: string | null;
  evidences: { url: string; by: string | null; created_at: string | null }[];
  refunds: { id: string; amount: number; status: string }[];
  seller_charged?: number;
};

const MAKS = 5 * 1024 * 1024;

export default function Disputes() {
  const [status, setStatus] = useState('');
  const [q, setQ] = useState('');
  const cari = useDebounced(q.trim());
  const [terbuka, setTerbuka] = useState<string | null>(null);
  const { items, meta, loading, error, setPage, reload } = useList<Ringkas>('/seller/disputes', { status: status || undefined, q: cari || undefined });

  return (
    <div>
      <PageTitle title="Komplain pembeli">
        <button className="btn" onClick={reload}>
          Muat ulang
        </button>
      </PageTitle>
      <p className="muted">Tanggapi komplain maksimal 3 hari sejak diajukan. Keputusan akhir ada pada admin Nexora.</p>
      <div className="card pad">
        <div className="filters">
          <input placeholder="Cari nomor pesanan..." value={q} onChange={(e) => setQ(e.target.value)} />
          <select value={status} onChange={(e) => setStatus(e.target.value)}>
            <option value="">Semua status</option>
            {Object.entries(labelStatusKomplain).map(([k, v]) => (
              <option key={k} value={k}>
                {v}
              </option>
            ))}
          </select>
        </div>
        {error && <ErrorBox message={error} onRetry={reload} />}
        {loading && items.length === 0 && <Loading />}
        {!loading && !error && items.length === 0 && <p className="muted pad">Belum ada komplain.</p>}
        {items.length > 0 && (
          <div className="table-wrap">
            <table className="table">
              <thead>
                <tr>
                  <th>Pesanan</th>
                  <th>Alasan</th>
                  <th>Diminta</th>
                  <th>Status</th>
                  <th>Diajukan</th>
                </tr>
              </thead>
              <tbody>
                {items.map((d) => (
                  <tr key={d.id} className="klik" onClick={() => setTerbuka(d.id)}>
                    <td>
                      <b>{d.order.number}</b>
                    </td>
                    <td>{d.reason_code}</td>
                    <td>{d.requested_amount === null ? rupiah(d.order.grand_total) : rupiah(d.requested_amount)}</td>
                    <td>
                      <Badge kelas={kelasStatusKomplain[d.status] ?? 'info'} label={labelStatusKomplain[d.status] ?? d.status} />
                      {d.can_respond && <div className="muted">Menunggu tanggapan Anda</div>}
                    </td>
                    <td>{waktu(d.created_at)}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
        <Pagination meta={meta} onPage={setPage} />
      </div>
      {terbuka && <DetailKomplain id={terbuka} onClose={() => setTerbuka(null)} onChanged={reload} />}
    </div>
  );
}

function DetailKomplain({ id, onClose, onChanged }: { id: string; onClose: () => void; onChanged: () => void }) {
  const [tick, setTick] = useState(0);
  const { data: d, loading, error } = useFetch<Detail>('/seller/disputes/' + id, tick);

  return (
    <Modal title={d ? 'Komplain ' + (d.order.number ?? '') : 'Komplain'} onClose={onClose} wide>
      {loading && !d && <Loading />}
      {error && <ErrorBox message={error} onRetry={() => setTick((t) => t + 1)} />}
      {d && (
        <div className="stack">
          <div className="row">
            <Badge kelas={kelasStatusKomplain[d.status] ?? 'info'} label={labelStatusKomplain[d.status] ?? d.status} />
          </div>
          <Info
            rows={[
              ['Pembeli', d.buyer?.name ?? '-'],
              ['Alasan', d.reason_code],
              ['Total pesanan', rupiah(d.order.grand_total)],
              ['Dana diminta', d.requested_amount === null ? 'Seluruh pesanan' : rupiah(d.requested_amount)],
              ['Dana disetujui', d.approved_amount === null ? '-' : rupiah(d.approved_amount)],
              ['Diajukan', waktu(d.created_at)],
            ]}
          />
          <div>
            <b>Keluhan pembeli</b>
            <p className="pre">{d.description}</p>
          </div>
          {d.evidences.length > 0 && (
            <div>
              <b>Foto bukti</b>
              <div className="galeri">
                {d.evidences.map((e, i) => (
                  <a key={i} href={e.url} target="_blank" rel="noreferrer" className="foto">
                    <img src={e.url} alt="" />
                    <small className="muted">{e.by === 'seller' ? 'Dari toko' : 'Dari pembeli'}</small>
                  </a>
                ))}
              </div>
            </div>
          )}
          {d.seller_response && (
            <div>
              <b>Tanggapan toko ({d.seller_response.decision === 'agree' ? 'setuju' : 'menolak'})</b>
              <p className="pre">{d.seller_response.text}</p>
              <small className="muted">{waktu(d.seller_response.responded_at)}</small>
            </div>
          )}
          {d.admin_note && (
            <div>
              <b>Catatan admin</b>
              <p className="pre">{d.admin_note}</p>
            </div>
          )}
          {typeof d.seller_charged === 'number' && d.seller_charged > 0 && <p className="muted">Dipotong dari saldo toko: {rupiah(d.seller_charged)}</p>}
          {d.can_respond && (
            <FormTanggapan
              id={id}
              batas={d.seller_respond_until}
              onDone={() => {
                setTick((t) => t + 1);
                onChanged();
              }}
            />
          )}
        </div>
      )}
    </Modal>
  );
}

function FormTanggapan({ id, batas, onDone }: { id: string; batas: string | null; onDone: () => void }) {
  const [keputusan, setKeputusan] = useState<'agree' | 'reject'>('agree');
  const [teks, setTeks] = useState('');
  const [foto, setFoto] = useState<File[]>([]);
  const [busy, setBusy] = useState(false);
  const [galat, setGalat] = useState<string[]>([]);

  function pilih(e: ChangeEvent<HTMLInputElement>) {
    const baru = Array.from(e.target.files ?? []);
    e.target.value = '';
    const semua = [...foto, ...baru];
    if (semua.length > 3) {
      setGalat(['Maksimal 3 foto.']);
      return;
    }
    for (const f of baru) {
      if (!['image/jpeg', 'image/png', 'image/webp'].includes(f.type)) {
        setGalat(['Foto harus berformat JPG, PNG, atau WEBP.']);
        return;
      }
      if (f.size > MAKS) {
        setGalat(['Ukuran foto maksimal 5 MB.']);
        return;
      }
    }
    setGalat([]);
    setFoto(semua);
  }

  async function kirim(e: FormEvent) {
    e.preventDefault();
    setBusy(true);
    setGalat([]);
    try {
      const form = new FormData();
      form.append('decision', keputusan);
      form.append('response', teks.trim());
      foto.forEach((f) => form.append('photos[]', f));
      await request('POST', '/seller/disputes/' + id + '/respond', { form });
      onDone();
    } catch (err) {
      setGalat(daftarGalat(err));
      setBusy(false);
    }
  }

  return (
    <form className="card pad stack" onSubmit={kirim}>
      <h3>Tanggapi komplain</h3>
      {batas && <small className="muted">Batas menanggapi: {waktu(batas)}. Tanggapan hanya bisa dikirim satu kali.</small>}
      <div className="row">
        <label className="check">
          <input type="radio" checked={keputusan === 'agree'} onChange={() => setKeputusan('agree')} /> Setuju dengan komplain
        </label>
        <label className="check">
          <input type="radio" checked={keputusan === 'reject'} onChange={() => setKeputusan('reject')} /> Tolak komplain
        </label>
      </div>
      <Field label="Penjelasan" hint="5 sampai 1.000 karakter.">
        <textarea rows={4} value={teks} onChange={(e) => setTeks(e.target.value)} minLength={5} maxLength={1000} required />
      </Field>
      <div className="stack">
        <div className="row">
          <label className="btn">
            Tambah foto bukti (maks 3)
            <input type="file" accept="image/jpeg,image/png,image/webp" multiple hidden onChange={pilih} />
          </label>
          {foto.map((f, i) => (
            <span key={i} className="chip">
              {f.name}{' '}
              <button type="button" className="btn sm" onClick={() => setFoto((x) => x.filter((_, j) => j !== i))}>
                x
              </button>
            </span>
          ))}
        </div>
      </div>
      <ErrorList items={galat} />
      <div className="actions">
        <button className="btn primary" type="submit" disabled={busy || teks.trim().length < 5}>
          {busy ? 'Mengirim...' : 'Kirim tanggapan'}
        </button>
      </div>
    </form>
  );
}