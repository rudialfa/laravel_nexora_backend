import { useCallback, useEffect, useState, type FormEvent } from 'react';
import { Link, useLocation } from 'react-router-dom';
import { request, toPage, type Meta } from './api';
import { useAuth } from './auth';
import { daftarGalat, pesanGalat } from './errors';
import { bilangan, bintang, tanggal } from './format';
import { ErrorBox, ErrorList, Loading, Pagination } from './ui';

function teks(x: unknown): string {
  if (typeof x === 'string') return x;
  if (x && typeof x === 'object') {
    const o = x as Record<string, unknown>;
    for (const k of ['text', 'body', 'answer', 'name']) if (typeof o[k] === 'string') return o[k] as string;
  }
  return '';
}

type Ulasan = {
  id: string;
  rating: number;
  comment: string | null;
  author: string | null;
  variant_name: string | null;
  images: string[];
  seller_reply: { text: string; replied_at: string | null } | null;
  created_at: string | null;
};

type Ringkasan = { average: number; count: number; distribution: Record<string, number> };

function useHalaman<T>(path: string, params: Record<string, string>, tick = 0) {
  const kunci = JSON.stringify(params);
  const [page, setPage] = useState(1);
  const [items, setItems] = useState<T[]>([]);
  const [meta, setMeta] = useState<Meta | null>(null);
  const [ringkasan, setRingkasan] = useState<Ringkasan | null>(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);

  useEffect(() => setPage(1), [kunci]);

  useEffect(() => {
    let batal = false;
    setLoading(true);
    request('GET', path, { query: { ...params, page, per_page: 10 } })
      .then((j) => {
        if (batal) return;
        const p = toPage<T>(j);
        setItems(p.items);
        setMeta(p.meta);
        setRingkasan((j.summary as Ringkasan | undefined) ?? null);
        setError(null);
      })
      .catch((e) => {
        if (!batal) setError(pesanGalat(e));
      })
      .finally(() => {
        if (!batal) setLoading(false);
      });
    return () => {
      batal = true;
    };
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [path, kunci, page, tick]);

  return { items, meta, ringkasan, loading, error, setPage };
}

export function DaftarUlasan({ slug }: { slug: string }) {
  const [rating, setRating] = useState('');
  const [foto, setFoto] = useState(false);
  const { items, meta, ringkasan, loading, error, setPage } = useHalaman<Ulasan>('/products/' + encodeURIComponent(slug) + '/reviews', {
    rating,
    with_photos: foto ? '1' : '',
  });

  return (
    <div className="stack">
      {ringkasan && ringkasan.count > 0 && (
        <div className="row ringkas-ulasan">
          <div>
            <div className="harga-besar">{Number(ringkasan.average).toFixed(1)}</div>
            <div className="bintang">{bintang(ringkasan.average)}</div>
            <div className="muted">{bilangan(ringkasan.count)} ulasan</div>
          </div>
          <div className="grow">
            {[5, 4, 3, 2, 1].map((n) => {
              const j = ringkasan.distribution[String(n)] ?? 0;
              return (
                <div key={n} className="row sebaran">
                  <span>{n}</span>
                  <div className="bar-latar">
                    <div className="bar-isi" style={{ width: (ringkasan.count > 0 ? (j / ringkasan.count) * 100 : 0) + '%' }} />
                  </div>
                  <span className="muted">{j}</span>
                </div>
              );
            })}
          </div>
        </div>
      )}
      <div className="row">
        <select className="auto" value={rating} onChange={(e) => setRating(e.target.value)} aria-label="Filter rating">
          <option value="">Semua rating</option>
          {[5, 4, 3, 2, 1].map((n) => (
            <option key={n} value={n}>
              {n} bintang
            </option>
          ))}
        </select>
        <label className="check">
          <input type="checkbox" checked={foto} onChange={(e) => setFoto(e.target.checked)} /> Dengan foto
        </label>
      </div>
      {error && <ErrorBox message={error} />}
      {loading && items.length === 0 && <Loading />}
      {!loading && !error && items.length === 0 && <div className="muted">Belum ada ulasan.</div>}
      {items.map((u) => (
        <div key={u.id} className="ulasan">
          <div className="row between">
            <strong>{u.author || 'Pembeli'}</strong>
            <span className="bintang" aria-label={'Rating ' + u.rating + ' dari 5'}>
              {bintang(u.rating)}
            </span>
          </div>
          <div className="muted">{[u.variant_name, u.created_at ? tanggal(u.created_at) : ''].filter(Boolean).join(' | ')}</div>
          {u.comment && <div className="pre">{u.comment}</div>}
          {u.images.length > 0 && (
            <div className="row">
              {u.images.map((f) => (
                <a key={f} href={f} target="_blank" rel="noopener noreferrer">
                  <img className="thumb-besar" src={f} alt="Foto ulasan" loading="lazy" />
                </a>
              ))}
            </div>
          )}
          {u.seller_reply && (
            <div className="balasan">
              <strong>Balasan penjual</strong>
              <div className="pre">{teks(u.seller_reply)}</div>
            </div>
          )}
        </div>
      ))}
      <Pagination meta={meta} onPage={setPage} />
    </div>
  );
}

type Tanya = { id: string; question: string; asker: string | null; created_at: string | null; answer: { text: string; answered_at: string | null; by: string | null } | null };

export function DaftarTanya({ slug }: { slug: string }) {
  const { user } = useAuth();
  const loc = useLocation();
  const [tick, setTick] = useState(0);
  const { items, meta, loading, error, setPage } = useHalaman<Tanya>('/products/' + encodeURIComponent(slug) + '/questions', {}, tick);
  const [isi, setIsi] = useState('');
  const [busy, setBusy] = useState(false);
  const [errs, setErrs] = useState<string[]>([]);
  const [ok, setOk] = useState(false);

  const kirim = useCallback(
    async (e: FormEvent) => {
      e.preventDefault();
      setBusy(true);
      setErrs([]);
      setOk(false);
      try {
        await request('POST', '/products/' + encodeURIComponent(slug) + '/questions', { body: { question: isi.trim() } });
        setIsi('');
        setOk(true);
        setTick((t) => t + 1);
      } catch (x) {
        setErrs(daftarGalat(x));
      } finally {
        setBusy(false);
      }
    },
    [slug, isi],
  );

  return (
    <div className="stack">
      {user ? (
        <form className="stack" onSubmit={kirim}>
          <ErrorList items={errs} />
          {ok && <div className="ok-box">Pertanyaan terkirim. Penjual akan menjawab di sini.</div>}
          <textarea rows={2} placeholder="Tanyakan sesuatu tentang produk ini" value={isi} onChange={(e) => setIsi(e.target.value)} maxLength={500} />
          <div>
            <button className="btn primary" type="submit" disabled={busy || isi.trim().length < 5}>
              {busy ? 'Mengirim...' : 'Kirim pertanyaan'}
            </button>
          </div>
        </form>
      ) : (
        <div className="muted">
          <Link to="/masuk" state={{ dari: loc.pathname }}>
            Masuk
          </Link>{' '}
          untuk bertanya kepada penjual.
        </div>
      )}
      {error && <ErrorBox message={error} />}
      {loading && items.length === 0 && <Loading />}
      {!loading && !error && items.length === 0 && <div className="muted">Belum ada pertanyaan.</div>}
      {items.map((t) => (
        <div key={t.id} className="ulasan">
          <div>
            <strong>{t.asker || 'Pembeli'}:</strong> {t.question}
          </div>
          {t.answer ? (
            <div className="balasan">
              <strong>Jawaban {t.answer.by ?? 'penjual'}</strong>
              <div className="pre">{t.answer.text}</div>
            </div>
          ) : (
            <div className="muted">Belum dijawab.</div>
          )}
        </div>
      ))}
      <Pagination meta={meta} onPage={setPage} />
    </div>
  );
}