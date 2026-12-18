import { useState } from 'react';
import { Link } from 'react-router-dom';
import { bilangan, kelasStatusPesanan, labelStatusPesanan, rupiah, waktu } from '../format';
import { useDebounced, useJudul, useList } from '../hooks';
import { Gambar } from '../kartu';
import { LanjutBayar } from '../lanjut';
import { ErrorBox, Loading, Pagination } from '../ui';
import type { RingkasPesanan } from '../types';

const STATUS: [string, string][] = [['', 'Semua status'], ...Object.entries(labelStatusPesanan)];

export default function Orders() {
  useJudul('Pesanan saya');
  const [status, setStatus] = useState('');
  const [q, setQ] = useState('');
  const kata = useDebounced(q.trim(), 400);
  const { items, meta, loading, error, setPage, reload } = useList<RingkasPesanan>('/orders', { status: status || undefined, q: kata || undefined }, 10);

  return (
    <div>
      <div className="row between bagian-judul">
        <h1>Pesanan saya</h1>
        <Link to="/komplain">Komplain saya</Link>
      </div>
      <LanjutBayar />
      <div className="row bagian-judul">
        <select className="auto" value={status} onChange={(e) => setStatus(e.target.value)} aria-label="Filter status">
          {STATUS.map(([v, l]) => (
            <option key={v} value={v}>
              {l}
            </option>
          ))}
        </select>
        <input className="auto-lebar" placeholder="Cari nomor pesanan" value={q} onChange={(e) => setQ(e.target.value)} maxLength={100} />
      </div>
      {error && <ErrorBox message={error} onRetry={reload} />}
      {loading && items.length === 0 && <Loading />}
      {!loading && !error && items.length === 0 && (
        <div className="card pad">
          Belum ada pesanan. <Link to="/cari">Mulai belanja</Link>
        </div>
      )}
      {items.map((o) => (
        <Link key={o.id} to={'/pesanan/' + o.id} className="card pad pesanan-kartu">
          <div className="row between">
            <strong>{o.store.name}</strong>
            <span className={'badge ' + (kelasStatusPesanan[o.status] ?? 'info')}>{labelStatusPesanan[o.status] ?? o.status}</span>
          </div>
          <div className="row" style={{ flexWrap: 'nowrap' }}>
            <Gambar src={o.first_item?.image_url} nama={o.first_item?.product_name ?? '?'} kelas="item-img" />
            <div className="grow">
              <div>{o.first_item?.product_name}</div>
              <div className="muted">
                {o.first_item?.variant_name}
                {o.items_count > 1 ? ' | total ' + bilangan(o.items_count) + ' barang' : ''}
              </div>
            </div>
            <strong>{rupiah(o.grand_total)}</strong>
          </div>
          <div className="muted">
            {o.number} | {waktu(o.created_at)}
          </div>
        </Link>
      ))}
      <Pagination meta={meta} onPage={setPage} />
    </div>
  );
}