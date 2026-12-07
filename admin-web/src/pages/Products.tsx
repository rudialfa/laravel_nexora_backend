import { useState } from 'react';
import { request } from '../api';
import { Badge, ConfirmDialog, Info, ListState, Modal, ModerationLog, Pagination, ReasonDialog, type Moderation } from '../components';
import { bilangan, rupiah, waktu } from '../format';
import { useDebounced, useFetch, useList } from '../hooks';
import { ErrorBox, Loading, PageTitle } from '../ui';

type ProductRow = {
  id: string;
  name: string;
  slug: string;
  status: string;
  is_featured: boolean;
  price_min: number;
  price_max: number;
  sold_count: number;
  rating_avg: number;
  rating_count: number;
  store: { id: string; name: string; slug: string } | null;
  created_at: string;
};
type ProductFull = ProductRow & { description: string | null; variants_count: number; moderation: Moderation[] };

function harga(p: { price_min: number; price_max: number }): string {
  return p.price_min === p.price_max ? rupiah(p.price_min) : rupiah(p.price_min) + ' - ' + rupiah(p.price_max);
}

function ProductDetail({ id, onClose, onChanged }: { id: string; onClose: () => void; onChanged: () => void }) {
  const [tick, setTick] = useState(0);
  const [dialog, setDialog] = useState<'suspend' | 'restore' | null>(null);
  const { data: d, loading, error } = useFetch<ProductFull>('/admin/products/' + id, tick);
  const [busy, setBusy] = useState(false);
  const [err, setErr] = useState<string | null>(null);

  async function kirim(jalur: string, body?: unknown) {
    await request('POST', '/admin/products/' + id + '/' + jalur, { body });
    setTick((t) => t + 1);
    onChanged();
  }

  async function unggulan(jalur: 'feature' | 'unfeature') {
    if (busy) return;
    setBusy(true);
    setErr(null);
    try {
      await kirim(jalur);
    } catch (e) {
      setErr(e instanceof Error ? e.message : 'Gagal.');
    } finally {
      setBusy(false);
    }
  }

  return (
    <Modal title="Detail produk" onClose={onClose} wide>
      {loading && !d && <Loading />}
      {error && <ErrorBox message={error} />}
      {err && <ErrorBox message={err} />}
      {d && (
        <>
          <Info
            rows={[
              ['Nama', d.name],
              ['Slug', d.slug],
              ['Status', <Badge key="s" status={d.status} />],
              ['Unggulan', d.is_featured ? 'Ya' : 'Tidak'],
              ['Toko', d.store?.name ?? '-'],
              ['Harga', harga(d)],
              ['Varian', bilangan(d.variants_count)],
              ['Terjual', bilangan(d.sold_count)],
              ['Rating', d.rating_avg + ' (' + d.rating_count + ' ulasan)'],
              ['Dibuat', waktu(d.created_at)],
            ]}
          />
          <div className="section-title">Deskripsi</div>
          <p>{d.description || '-'}</p>
          <div className="section-title">Riwayat moderasi</div>
          <ModerationLog items={d.moderation ?? []} />
          <div className="actions">
            {d.is_featured ? (
              <button className="btn" disabled={busy} onClick={() => void unggulan('unfeature')}>
                Lepas dari unggulan
              </button>
            ) : (
              <button className="btn" disabled={busy} onClick={() => void unggulan('feature')}>
                Jadikan unggulan
              </button>
            )}
            {d.status === 'suspended' ? (
              <button className="btn primary" onClick={() => setDialog('restore')}>
                Pulihkan produk
              </button>
            ) : (
              <button className="btn danger" onClick={() => setDialog('suspend')}>
                Tangguhkan produk
              </button>
            )}
          </div>
        </>
      )}
      {dialog === 'suspend' && (
        <ReasonDialog
          title="Tangguhkan produk"
          hint="Produk tidak tampil bagi pembeli. Alasan dicatat di log audit."
          min={5}
          max={250}
          confirmLabel="Tangguhkan"
          onConfirm={(reason) => kirim('suspend', { reason })}
          onClose={() => setDialog(null)}
        />
      )}
      {dialog === 'restore' && (
        <ConfirmDialog
          title="Pulihkan produk"
          message="Produk akan kembali ke status sebelum ditangguhkan."
          confirmLabel="Pulihkan"
          onConfirm={() => kirim('restore')}
          onClose={() => setDialog(null)}
        />
      )}
    </Modal>
  );
}

export default function Products() {
  const [q, setQ] = useState('');
  const [status, setStatus] = useState('');
  const [featured, setFeatured] = useState('');
  const dq = useDebounced(q);
  const list = useList<ProductRow>('/admin/products', { q: dq, status, featured });
  const [selected, setSelected] = useState<string | null>(null);

  return (
    <div>
      <PageTitle title="Produk" />
      <div className="card toolbar">
        <label>
          Cari
          <input type="search" placeholder="Nama produk" value={q} onChange={(e) => setQ(e.target.value)} />
        </label>
        <label>
          Status
          <select value={status} onChange={(e) => setStatus(e.target.value)}>
            <option value="">Semua</option>
            <option value="active">Aktif</option>
            <option value="draft">Draf</option>
            <option value="inactive">Nonaktif</option>
            <option value="suspended">Ditangguhkan</option>
          </select>
        </label>
        <label>
          Unggulan
          <select value={featured} onChange={(e) => setFeatured(e.target.value)}>
            <option value="">Semua</option>
            <option value="1">Ya</option>
            <option value="0">Tidak</option>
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
                  <th>Produk</th>
                  <th>Toko</th>
                  <th>Status</th>
                  <th>Harga</th>
                  <th className="num">Terjual</th>
                  <th>Unggulan</th>
                </tr>
              </thead>
              <tbody>
                {list.items.map((p) => (
                  <tr key={p.id} className="click" onClick={() => setSelected(p.id)}>
                    <td>{p.name}</td>
                    <td>{p.store?.name ?? '-'}</td>
                    <td>
                      <Badge status={p.status} />
                    </td>
                    <td>{harga(p)}</td>
                    <td className="num">{bilangan(p.sold_count)}</td>
                    <td>{p.is_featured ? 'Ya' : '-'}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
        <Pagination meta={list.meta} onPage={list.setPage} />
      </div>

      {selected && <ProductDetail id={selected} onClose={() => setSelected(null)} onChanged={list.reload} />}
    </div>
  );
}