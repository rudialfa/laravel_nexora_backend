import { Link } from 'react-router-dom';
import { JENIS, type MerekDigital } from '../digital';
import { rupiah } from '../format';
import { useFetch, useJudul } from '../hooks';
import { ErrorBox, Loading } from '../ui';

export default function Digital() {
  useJudul('Isi ulang dan tagihan');
  const { data, loading, error } = useFetch<MerekDigital[]>('/ppob/brands');

  if (loading) return <Loading />;
  if (error) return <ErrorBox message={error} />;

  const tersedia = new Map<string, number>();
  for (const m of data ?? []) {
    const lama = tersedia.get(m.type);
    tersedia.set(m.type, lama === undefined ? m.min_price : Math.min(lama, m.min_price));
  }

  return (
    <div className="stack">
      <h1>Isi ulang dan tagihan</h1>
      <div className="grid-tile">
        {JENIS.filter((j) => tersedia.has(j.kode)).map((j) => (
          <Link key={j.kode} to={'/digital/beli/' + j.kode} className="card pad tile-digital">
            <span className="tile-ikon">{j.ikon}</span>
            <strong>{j.nama}</strong>
            <span className="muted">
              {j.ket}
              {tersedia.get(j.kode) ? ' | mulai ' + rupiah(tersedia.get(j.kode) as number) : ''}
            </span>
          </Link>
        ))}
        <Link to="/digital/tagihan" className="card pad tile-digital">
          <span className="tile-ikon">{'\u2709'}</span>
          <strong>Tagihan</strong>
          <span className="muted">PLN, PDAM, BPJS, internet, dan lainnya</span>
        </Link>
      </div>
      <div>
        <Link className="btn" to="/digital/pesanan">
          Riwayat transaksi digital
        </Link>
      </div>
    </div>
  );
}