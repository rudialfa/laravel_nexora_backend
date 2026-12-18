import { useState } from 'react';
import { KotakBalas } from '../balas';
import { waktu } from '../format';
import { useList } from '../hooks';
import { ErrorBox, Loading, PageTitle, Pagination } from '../ui';

type Tanya = {
  id: string;
  question: string;
  asker: string | null;
  created_at: string | null;
  answer: { text: string; answered_at: string | null } | null;
  product?: { name: string | null };
};

export default function Questions() {
  const [answered, setAnswered] = useState('0');
  const { items, meta, loading, error, setPage, reload } = useList<Tanya>('/seller/questions', { answered: answered || undefined });

  return (
    <div>
      <PageTitle title="Tanya jawab produk">
        <button className="btn" onClick={reload}>
          Muat ulang
        </button>
      </PageTitle>
      <div className="card pad">
        <div className="filters">
          <select value={answered} onChange={(e) => setAnswered(e.target.value)}>
            <option value="0">Belum dijawab</option>
            <option value="1">Sudah dijawab</option>
            <option value="">Semua</option>
          </select>
        </div>
        {error && <ErrorBox message={error} onRetry={reload} />}
        {loading && items.length === 0 && <Loading />}
        {!loading && !error && items.length === 0 && <p className="muted pad">Tidak ada pertanyaan.</p>}
        <div className="stack">
          {items.map((q) => (
            <div key={q.id} className="card pad stack" style={{ marginBottom: 0 }}>
              <div className="row between">
                <b>{q.product?.name ?? 'Produk'}</b>
                <span className="muted">{waktu(q.created_at)}</span>
              </div>
              <div>
                <span className="muted">{q.asker ?? 'Pembeli'} bertanya:</span>
                <p className="pre" style={{ margin: '4px 0 0' }}>{q.question}</p>
              </div>
              {q.answer ? (
                <div className="info-box">
                  <b>Jawaban toko</b> <span className="muted">{waktu(q.answer.answered_at)}</span>
                  <div className="pre">{q.answer.text}</div>
                </div>
              ) : (
                <KotakBalas path={'/seller/questions/' + q.id + '/answer'} kolom="answer" minimal={2} maksimal={1000} label="Tulis jawaban..." onDone={reload} />
              )}
            </div>
          ))}
        </div>
        <Pagination meta={meta} onPage={setPage} />
      </div>
    </div>
  );
}