import { useState } from 'react';
import { request } from '../api';
import { Badge, ConfirmDialog, Info, ListState, Modal, ModerationLog, Pagination, ReasonDialog, type Moderation } from '../components';
import { pesanGalat } from '../errors';
import { bilangan, rupiah, waktu } from '../format';
import { useDebounced, useFetch, useList } from '../hooks';
import { ErrorBox, Loading, PageTitle } from '../ui';

type StoreRow = {
  id: string;
  name: string;
  slug: string;
  status: string;
  city: string | null;
  owner: { id: string; name: string; email: string; phone?: string | null } | null;
  commission_rate: number | null;
  effective_commission_rate: number;
  products_count: number;
  rating_avg: number;
  rating_count: number;
  followers_count: number;
  created_at: string;
};
type StoreFull = StoreRow & { orders_count: number; wallet: { available: number; pending: number } | null; moderation: Moderation[] };

function CommissionDialog({
  current,
  umum,
  onSave,
  onClose,
}: {
  current: number | null;
  umum: number;
  onSave: (v: number | null) => Promise<void>;
  onClose: () => void;
}) {
  const [teks, setTeks] = useState(current === null ? '' : String(current));
  const [busy, setBusy] = useState(false);
  const [err, setErr] = useState<string | null>(null);
  const nilai = teks.trim() === '' ? null : Number(teks.replace(',', '.'));
  const valid = nilai === null || (!Number.isNaN(nilai) && nilai >= 0 && nilai <= 30);

  async function simpan() {
    if (!valid || busy) return;
    setBusy(true);
    setErr(null);
    try {
      await onSave(nilai);
      onClose();
    } catch (e) {
      setErr(pesanGalat(e));
      setBusy(false);
    }
  }

  return (
    <Modal title="Atur komisi toko" onClose={onClose}>
      {err && <div className="error-box">{err}</div>}
      <p className="muted">Kosongkan untuk memakai tarif umum marketplace ({umum}%). Rentang 0 sampai 30 persen.</p>
      <label>
        Komisi (%)
        <input type="text" inputMode="decimal" value={teks} onChange={(e) => setTeks(e.target.value)} placeholder="Tarif umum" />
      </label>
      {!valid && <small className="field-error">Isi angka antara 0 dan 30.</small>}
      <div className="actions">
        <button className="btn" onClick={onClose}>
          Batal
        </button>
        <button className="btn primary" disabled={!valid || busy} onClick={() => void simpan()}>
          {busy ? 'Menyimpan...' : 'Simpan'}
        </button>
      </div>
    </Modal>
  );
}

function StoreDetail({ id, onClose, onChanged }: { id: string; onClose: () => void; onChanged: () => void }) {
  const [tick, setTick] = useState(0);
  const [dialog, setDialog] = useState<'suspend' | 'close' | 'restore' | 'commission' | null>(null);
  const { data: d, loading, error } = useFetch<StoreFull>('/admin/stores/' + id, tick);

  async function kirim(method: string, jalur: string, body?: unknown) {
    await request(method, '/admin/stores/' + id + '/' + jalur, { body });
    setTick((t) => t + 1);
    onChanged();
  }

  return (
    <Modal title="Detail toko" onClose={onClose} wide>
      {loading && !d && <Loading />}
      {error && <ErrorBox message={error} />}
      {d && (
        <>
          <Info
            rows={[
              ['Nama toko', d.name],
              ['Slug', d.slug],
              ['Status', <Badge key="s" status={d.status} />],
              ['Kota', d.city],
              ['Pemilik', d.owner ? d.owner.name + ' (' + d.owner.email + ')' : '-'],
              ['Komisi khusus', d.commission_rate === null ? 'Tidak ada (pakai tarif umum)' : d.commission_rate + '%'],
              ['Komisi berlaku', d.effective_commission_rate + '%'],
              ['Produk', bilangan(d.products_count)],
              ['Pesanan', bilangan(d.orders_count)],
              ['Pengikut', bilangan(d.followers_count)],
              ['Rating', d.rating_avg + ' (' + d.rating_count + ' ulasan)'],
              ['Saldo tersedia', d.wallet ? rupiah(d.wallet.available) : '-'],
              ['Saldo tertahan', d.wallet ? rupiah(d.wallet.pending) : '-'],
              ['Dibuat', waktu(d.created_at)],
            ]}
          />
          <div className="section-title">Riwayat moderasi</div>
          <ModerationLog items={d.moderation ?? []} />
          <div className="actions">
            <button className="btn" onClick={() => setDialog('commission')}>
              Atur komisi
            </button>
            {d.status === 'active' && (
              <button className="btn danger" onClick={() => setDialog('suspend')}>
                Tangguhkan
              </button>
            )}
            {d.status !== 'closed' && (
              <button className="btn danger" onClick={() => setDialog('close')}>
                Tutup toko
              </button>
            )}
            {d.status !== 'active' && (
              <button className="btn primary" onClick={() => setDialog('restore')}>
                Pulihkan
              </button>
            )}
          </div>
          {dialog === 'commission' && (
            <CommissionDialog
              current={d.commission_rate}
              umum={d.effective_commission_rate}
              onSave={(v) => kirim('PATCH', 'commission', { commission_rate: v })}
              onClose={() => setDialog(null)}
            />
          )}
        </>
      )}
      {dialog === 'suspend' && (
        <ReasonDialog
          title="Tangguhkan toko"
          hint="Produk toko tidak tampil dan toko tidak bisa berjualan selama ditangguhkan."
          min={5}
          max={250}
          confirmLabel="Tangguhkan"
          onConfirm={(reason) => kirim('POST', 'suspend', { reason })}
          onClose={() => setDialog(null)}
        />
      )}
      {dialog === 'close' && (
        <ReasonDialog
          title="Tutup toko"
          hint="Penutupan toko bersifat serius. Alasan dicatat di log audit."
          min={5}
          max={250}
          confirmLabel="Tutup toko"
          onConfirm={(reason) => kirim('POST', 'close', { reason })}
          onClose={() => setDialog(null)}
        />
      )}
      {dialog === 'restore' && (
        <ConfirmDialog
          title="Pulihkan toko"
          message="Toko akan aktif kembali."
          confirmLabel="Pulihkan"
          onConfirm={() => kirim('POST', 'restore')}
          onClose={() => setDialog(null)}
        />
      )}
    </Modal>
  );
}

export default function Stores() {
  const [q, setQ] = useState('');
  const [status, setStatus] = useState('');
  const dq = useDebounced(q);
  const list = useList<StoreRow>('/admin/stores', { q: dq, status });
  const [selected, setSelected] = useState<string | null>(null);

  return (
    <div>
      <PageTitle title="Toko" />
      <div className="card toolbar">
        <label>
          Cari
          <input type="search" placeholder="Nama toko" value={q} onChange={(e) => setQ(e.target.value)} />
        </label>
        <label>
          Status
          <select value={status} onChange={(e) => setStatus(e.target.value)}>
            <option value="">Semua</option>
            <option value="active">Aktif</option>
            <option value="suspended">Ditangguhkan</option>
            <option value="closed">Ditutup</option>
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
                  <th>Pemilik</th>
                  <th>Kota</th>
                  <th>Status</th>
                  <th className="num">Komisi</th>
                  <th className="num">Produk</th>
                  <th>Dibuat</th>
                </tr>
              </thead>
              <tbody>
                {list.items.map((s) => (
                  <tr key={s.id} className="click" onClick={() => setSelected(s.id)}>
                    <td>{s.name}</td>
                    <td>{s.owner?.name ?? '-'}</td>
                    <td>{s.city ?? '-'}</td>
                    <td>
                      <Badge status={s.status} />
                    </td>
                    <td className="num">
                      {s.effective_commission_rate}%{s.commission_rate !== null ? ' (khusus)' : ''}
                    </td>
                    <td className="num">{bilangan(s.products_count)}</td>
                    <td>{waktu(s.created_at)}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
        <Pagination meta={list.meta} onPage={list.setPage} />
      </div>

      {selected && <StoreDetail id={selected} onClose={() => setSelected(null)} onChanged={list.reload} />}
    </div>
  );
}