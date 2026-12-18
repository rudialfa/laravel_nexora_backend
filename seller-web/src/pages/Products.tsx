import { useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { bilangan, kelasStatusProduk, labelStatusProduk, rupiah } from '../format';
import { useDebounced, useList } from '../hooks';
import { Badge, ErrorBox, Loading, PageTitle, Pagination } from '../ui';

type Produk = {
  id: string;
  name: string;
  status: string;
  price_min: number;
  price_max: number;
  total_stock?: number;
  sold_count: number;
  category?: { name: string };
  images?: { url: string }[];
};

export default function Products() {
  const navigate = useNavigate();
  const [status, setStatus] = useState('');
  const [q, setQ] = useState('');
  const cari = useDebounced(q.trim());
  const { items, meta, loading, error, setPage, reload } = useList<Produk>('/seller/products', { status, q: cari || undefined });

  return (
    <div>
      <PageTitle title="Produk">
        <button className="btn primary" onClick={() => navigate('/produk/baru')}>
          Tambah produk
        </button>
      </PageTitle>
      <div className="card pad">
        <div className="filters">
          <input placeholder="Cari nama produk..." value={q} onChange={(e) => setQ(e.target.value)} />
          <select value={status} onChange={(e) => setStatus(e.target.value)}>
            <option value="">Semua status</option>
            {Object.entries(labelStatusProduk).map(([k, v]) => (
              <option key={k} value={k}>
                {v}
              </option>
            ))}
          </select>
        </div>
        {error && <ErrorBox message={error} onRetry={reload} />}
        {loading && items.length === 0 && <Loading />}
        {!loading && !error && items.length === 0 && <p className="muted pad">Belum ada produk. Klik "Tambah produk" untuk mulai.</p>}
        {items.length > 0 && (
          <div className="table-wrap">
            <table className="table">
              <thead>
                <tr>
                  <th>Produk</th>
                  <th>Status</th>
                  <th>Harga</th>
                  <th>Stok</th>
                  <th>Terjual</th>
                </tr>
              </thead>
              <tbody>
                {items.map((p) => (
                  <tr key={p.id} className="klik" onClick={() => navigate('/produk/' + p.id)}>
                    <td>
                      <div className="row">
                        {p.images && p.images[0] ? <img className="thumb" src={p.images[0].url} alt="" /> : <span className="thumb kosong" />}
                        <div>
                          <b>{p.name}</b>
                          {p.category && <div className="muted">{p.category.name}</div>}
                        </div>
                      </div>
                    </td>
                    <td>
                      <Badge kelas={kelasStatusProduk[p.status] ?? 'info'} label={labelStatusProduk[p.status] ?? p.status} />
                    </td>
                    <td>{p.price_min === p.price_max ? rupiah(p.price_min) : rupiah(p.price_min) + ' - ' + rupiah(p.price_max)}</td>
                    <td>{p.total_stock === undefined ? '-' : bilangan(p.total_stock)}</td>
                    <td>{bilangan(p.sold_count)}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
        <Pagination meta={meta} onPage={setPage} />
      </div>
    </div>
  );
}