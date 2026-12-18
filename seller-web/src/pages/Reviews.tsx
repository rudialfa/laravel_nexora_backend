import { useSearchParams } from 'react-router-dom';
import { KotakBalas } from '../balas';
import { waktu } from '../format';
import { useList } from '../hooks';
import { ErrorBox, Loading, PageTitle, Pagination } from '../ui';

type Ulasan = {
  id: string;
  rating: number;
  comment: string | null;
  author: string | null;
  variant_name: string | null;
  images: string[];
  seller_reply: { text: string; replied_at: string | null } | null;
  created_at: string | null;
  product?: { name: string | null };
};

function bintang(n: number): string {
  return '*'.repeat(Math.max(0, Math.min(5, n))) + ' (' + n + '/5)';
}

export default function Reviews() {
  const [params, setParams] = useSearchParams();
  const replied = params.get('replied') ?? '';
  const rating = params.get('rating') ?? '';
  const ubah = (k: string, v: string) => {
    const p = new URLSearchParams(params);
    if (v) p.set(k, v);
    else p.delete(k);
    setParams(p);
  };
  const { items, meta, loading, error, setPage, reload } = useList<Ulasan>('/seller/reviews', { replied: replied || undefined, rating: rating || undefined });

  return (
    <div>
      <PageTitle title="Ulasan produk">
        <button className="btn" onClick={reload}>
          Muat ulang
        </button>
      </PageTitle>
      <div className="card pad">
        <div className="filters">
          <select value={replied} onChange={(e) => ubah('replied', e.target.value)}>
            <option value="">Semua ulasan</option>
            <option value="0">Belum dibalas</option>
            <option value="1">Sudah dibalas</option>
          </select>
          <select value={rating} onChange={(e) => ubah('rating', e.target.value)}>
            <option value="">Semua bintang</option>
            {[5, 4, 3, 2, 1].map((n) => (
              <option key={n} value={String(n)}>
                Bintang {n}
              </option>
            ))}
          </select>
        </div>
        {error && <ErrorBox message={error} onRetry={reload} />}
        {loading && items.length === 0 && <Loading />}
        {!loading && !error && items.length === 0 && <p className="muted pad">Tidak ada ulasan.</p>}
        <div className="stack">
          {items.map((u) => (
            <div key={u.id} className="card pad stack" style={{ marginBottom: 0 }}>
              <div className="row between">
                <b>{u.product?.name ?? 'Produk'}</b>
                <span className="muted">{waktu(u.created_at)}</span>
              </div>
              <div>
                <b>{bintang(u.rating)}</b> <span className="muted">oleh {u.author ?? '-'}{u.variant_name ? ' - ' + u.variant_name : ''}</span>
              </div>
              {u.comment && <p className="pre" style={{ margin: 0 }}>{u.comment}</p>}
              {u.images.length > 0 && (
                <div className="galeri">
                  {u.images.map((src, i) => (
                    <a key={i} href={src} target="_blank" rel="noreferrer">
                      <img className="thumb" style={{ width: 72, height: 72 }} src={src} alt="" />
                    </a>
                  ))}
                </div>
              )}
              {u.seller_reply ? (
                <div className="info-box">
                  <b>Balasan toko</b> <span className="muted">{waktu(u.seller_reply.replied_at)}</span>
                  <div className="pre">{u.seller_reply.text}</div>
                </div>
              ) : (
                <KotakBalas path={'/seller/reviews/' + u.id + '/reply'} kolom="reply" minimal={2} maksimal={500} label="Tulis balasan untuk pembeli..." onDone={reload} />
              )}
            </div>
          ))}
        </div>
        <Pagination meta={meta} onPage={setPage} />
      </div>
    </div>
  );
}