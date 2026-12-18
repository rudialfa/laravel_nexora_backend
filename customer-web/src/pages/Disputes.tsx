import { useEffect, useState } from 'react';
import { Link, useParams } from 'react-router-dom';
import { request } from '../api';
import { pesanGalat } from '../errors';
import { kelasStatusKomplain, labelAlasan, labelStatusKomplain, rupiah, waktu } from '../format';
import { useJudul, useList } from '../hooks';
import { ErrorBox, Info, Loading, Pagination } from '../ui';
import type { Komplain } from '../types';

export function DaftarKomplain() {
  useJudul('Komplain saya');
  const { items, meta, loading, error, setPage, reload } = useList<Komplain>('/disputes', {}, 10);
  return (
    <div>
      <div className="row between bagian-judul">
        <h1>Komplain saya</h1>
        <Link to="/pesanan">Ke pesanan saya</Link>
      </div>
      {error && <ErrorBox message={error} onRetry={reload} />}
      {loading && items.length === 0 && <Loading />}
      {!loading && !error && items.length === 0 && <div className="card pad muted">Belum ada komplain. Komplain diajukan dari halaman detail pesanan yang sudah sampai.</div>}
      {items.map((k) => (
        <Link key={k.id} to={'/komplain/' + k.id} className="card pad pesanan-kartu">
          <div className="row between">
            <strong>{k.order.number}</strong>
            <span className={'badge ' + (kelasStatusKomplain[k.status] ?? 'info')}>{labelStatusKomplain[k.status] ?? k.status}</span>
          </div>
          <div>{labelAlasan[k.reason_code] ?? k.reason_code}</div>
          <div className="muted">
            {k.store.name} | {waktu(k.created_at)}
          </div>
        </Link>
      ))}
      <Pagination meta={meta} onPage={setPage} />
    </div>
  );
}

export function DetailKomplain() {
  const { id = '' } = useParams();
  useJudul('Detail komplain');
  const [k, setK] = useState<Komplain | null>(null);
  const [err, setErr] = useState<string | null>(null);

  useEffect(() => {
    let batal = false;
    request('GET', '/disputes/' + id)
      .then((j) => {
        if (!batal) setK(j.data as Komplain);
      })
      .catch((e) => {
        if (!batal) setErr(pesanGalat(e));
      });
    return () => {
      batal = true;
    };
  }, [id]);

  if (err) return <ErrorBox message={err} />;
  if (!k) return <Loading />;

  return (
    <div className="stack">
      <div className="row between">
        <h1>Komplain {k.order.number}</h1>
        <span className={'badge ' + (kelasStatusKomplain[k.status] ?? 'info')}>{labelStatusKomplain[k.status] ?? k.status}</span>
      </div>
      <Link to="/komplain">Kembali ke daftar komplain</Link>
      <div className="card pad stack">
        <Info
          rows={[
            ['Pesanan', k.order.id ? <Link to={'/pesanan/' + k.order.id}>{k.order.number}</Link> : k.order.number],
            ['Toko', k.store.name],
            ['Alasan', labelAlasan[k.reason_code] ?? k.reason_code],
            ['Diajukan', waktu(k.created_at)],
            ['Dana diminta', k.requested_amount ? rupiah(k.requested_amount) : 'Penuh'],
            ['Dana disetujui', k.approved_amount ? rupiah(k.approved_amount) : null],
          ]}
        />
        <div className="pre">{k.description}</div>
        {k.evidences.filter((e) => e.by === 'buyer').length > 0 && (
          <div className="row">
            {k.evidences
              .filter((e) => e.by === 'buyer')
              .map((e) => (
                <a key={e.url} href={e.url} target="_blank" rel="noopener noreferrer">
                  <img className="thumb-besar" src={e.url} alt="Bukti" loading="lazy" />
                </a>
              ))}
          </div>
        )}
      </div>
      <div className="card pad stack">
        <h2>Tanggapan penjual</h2>
        {k.seller_response ? (
          <>
            <div>
              <strong>{k.seller_response.decision === 'agree' ? 'Penjual setuju' : 'Penjual menolak'}</strong> <span className="muted">{waktu(k.seller_response.responded_at)}</span>
            </div>
            <div className="pre">{k.seller_response.text}</div>
            <div className="row">
              {k.evidences
                .filter((e) => e.by === 'seller')
                .map((e) => (
                  <a key={e.url} href={e.url} target="_blank" rel="noopener noreferrer">
                    <img className="thumb-besar" src={e.url} alt="Bukti penjual" loading="lazy" />
                  </a>
                ))}
            </div>
          </>
        ) : (
          <div className="muted">Penjual belum menanggapi{k.seller_respond_until ? ' (batas ' + waktu(k.seller_respond_until) + ')' : ''}.</div>
        )}
      </div>
      {(k.admin_note || k.refunds.length > 0) && (
        <div className="card pad stack">
          <h2>Keputusan</h2>
          {k.admin_note && <div className="pre">{k.admin_note}</div>}
          {k.refunds.map((r) => (
            <div key={r.id} className="row between">
              <span>
                Pengembalian dana {rupiah(r.amount)} <span className="muted">({r.status === 'completed' ? 'selesai' : r.status === 'failed' ? 'gagal' : 'diproses'})</span>
              </span>
              <span className="muted">{waktu(r.created_at)}</span>
            </div>
          ))}
        </div>
      )}
    </div>
  );
}