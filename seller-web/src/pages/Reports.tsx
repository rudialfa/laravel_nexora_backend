import { useState } from 'react';
import { unduh } from '../api';
import { pesanGalat } from '../errors';
import { bilangan, kelasStatusPesanan, labelStatusPesanan, rupiah, waktu } from '../format';
import { useFetch, useList } from '../hooks';
import { Badge, BarChart, ErrorBox, Loading, PageTitle, Pagination, Stat } from '../ui';

type Seri = { period: string; orders: number; gross_sales: number; net_income: number; commission: number };
type Sales = {
  period: { from: string; to: string; group: string };
  totals: { orders: number; units: number; gross_sales: number; store_voucher_discount: number; commission: number; net_income: number; shipping_charge: number; cancelled: number; refunded: number; average_order_value: number };
  series: Seri[];
};
type TopProduk = { product: { id: string | null; name: string | null }; units: number; revenue: number; orders: number };
type BarisPesanan = { id: string; number: string; status: string; paid_at: string; units: number; subtotal: number; commission: number; net_income: number };
type Menipis = { id: string; name: string | null; sku: string | null; stock: number; product: { name: string | null } };

function tgl(tambah: number): string {
  return new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Jakarta', year: 'numeric', month: '2-digit', day: '2-digit' }).format(new Date(Date.now() + tambah * 86400000));
}

function qs(o: Record<string, string>): string {
  return Object.entries(o)
    .filter(([, v]) => v !== '')
    .map(([k, v]) => k + '=' + encodeURIComponent(v))
    .join('&');
}

export default function Reports() {
  const [dari, setDari] = useState(tgl(-29));
  const [sampai, setSampai] = useState(tgl(0));
  const [kelompok, setKelompok] = useState<'day' | 'month'>('day');
  const [status, setStatus] = useState('');
  const [urut, setUrut] = useState<'units' | 'revenue'>('units');
  const [unduhGalat, setUnduhGalat] = useState<string | null>(null);
  const [mengunduh, setMengunduh] = useState(false);

  const rentang = { from: dari, to: sampai };
  const sales = useFetch<Sales>('/seller/reports/sales?' + qs({ ...rentang, group: kelompok }));
  const produk = useFetch<TopProduk[]>('/seller/reports/products?' + qs({ ...rentang, sort: urut }));
  const stok = useFetch<Menipis[]>('/seller/reports/low-stock');
  const pesanan = useList<BarisPesanan>('/seller/reports/orders', { ...rentang, status: status || undefined });

  async function unduhCsv() {
    setUnduhGalat(null);
    setMengunduh(true);
    try {
      await unduh('/seller/reports/orders', { ...rentang, status: status || undefined, format: 'csv' }, 'penjualan-' + dari + '-' + sampai + '.csv');
    } catch (e) {
      setUnduhGalat(pesanGalat(e));
    } finally {
      setMengunduh(false);
    }
  }

  const t = sales.data?.totals;

  return (
    <div>
      <PageTitle title="Laporan penjualan" />
      <div className="card pad">
        <div className="filters">
          <label className="field">
            <span className="field-label">Dari</span>
            <input type="date" value={dari} max={sampai} onChange={(e) => setDari(e.target.value)} />
          </label>
          <label className="field">
            <span className="field-label">Sampai</span>
            <input type="date" value={sampai} min={dari} max={tgl(0)} onChange={(e) => setSampai(e.target.value)} />
          </label>
          <label className="field">
            <span className="field-label">Kelompok</span>
            <select value={kelompok} onChange={(e) => setKelompok(e.target.value as 'day' | 'month')}>
              <option value="day">Per hari (maks 92 hari)</option>
              <option value="month">Per bulan (maks 24 bulan)</option>
            </select>
          </label>
        </div>
      </div>

      {sales.error && <ErrorBox message={sales.error} />}
      {sales.loading && !sales.data && <Loading />}
      {t && sales.data && (
        <>
          <div className="grid">
            <Stat label="Penjualan kotor" value={rupiah(t.gross_sales)} hint={bilangan(t.orders) + ' pesanan, ' + bilangan(t.units) + ' barang'} />
            <Stat label="Penghasilan bersih" value={rupiah(t.net_income)} hint={'Komisi ' + rupiah(t.commission)} />
            <Stat label="Rata-rata pesanan" value={rupiah(t.average_order_value)} />
            <Stat label="Dibatalkan / dikembalikan" value={bilangan(t.cancelled) + ' / ' + bilangan(t.refunded)} />
          </div>
          <div className="card pad">
            <h2>Penjualan kotor per {kelompok === 'month' ? 'bulan' : 'hari'}</h2>
            <BarChart data={sales.data.series.map((s) => ({ label: s.period, value: s.gross_sales }))} format={rupiah} />
          </div>
        </>
      )}

      <div className="card pad">
        <div className="row between">
          <h2>Produk terlaris</h2>
          <select style={{ width: 'auto' }} value={urut} onChange={(e) => setUrut(e.target.value as 'units' | 'revenue')}>
            <option value="units">Urut jumlah terjual</option>
            <option value="revenue">Urut pendapatan</option>
          </select>
        </div>
        {produk.error && <ErrorBox message={produk.error} />}
        {produk.loading && !produk.data && <Loading />}
        {produk.data && produk.data.length === 0 && <p className="muted">Belum ada penjualan pada rentang ini.</p>}
        {produk.data && produk.data.length > 0 && (
          <div className="table-wrap">
            <table className="table">
              <thead>
                <tr>
                  <th>Produk</th>
                  <th>Terjual</th>
                  <th>Pendapatan</th>
                  <th>Pesanan</th>
                </tr>
              </thead>
              <tbody>
                {produk.data.map((p, i) => (
                  <tr key={p.product.id ?? i}>
                    <td>{p.product.name ?? '(produk dihapus)'}</td>
                    <td>{bilangan(p.units)}</td>
                    <td>{rupiah(p.revenue)}</td>
                    <td>{bilangan(p.orders)}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </div>

      <div className="card pad">
        <div className="row between">
          <h2>Penghasilan per pesanan</h2>
          <div className="row">
            <select style={{ width: 'auto' }} value={status} onChange={(e) => setStatus(e.target.value)}>
              <option value="">Semua status</option>
              {['paid', 'processing', 'packed', 'shipped', 'in_transit', 'delivered', 'completed', 'cancelled', 'refunded'].map((s) => (
                <option key={s} value={s}>
                  {labelStatusPesanan[s] ?? s}
                </option>
              ))}
            </select>
            <button className="btn" disabled={mengunduh} onClick={() => void unduhCsv()}>
              {mengunduh ? 'Menyiapkan...' : 'Unduh CSV'}
            </button>
          </div>
        </div>
        {unduhGalat && <ErrorBox message={unduhGalat} />}
        {pesanan.error && <ErrorBox message={pesanan.error} onRetry={pesanan.reload} />}
        {pesanan.loading && pesanan.items.length === 0 && <Loading />}
        {!pesanan.loading && !pesanan.error && pesanan.items.length === 0 && <p className="muted">Tidak ada pesanan pada rentang ini.</p>}
        {pesanan.items.length > 0 && (
          <div className="table-wrap">
            <table className="table">
              <thead>
                <tr>
                  <th>Pesanan</th>
                  <th>Dibayar</th>
                  <th>Status</th>
                  <th>Subtotal</th>
                  <th>Komisi</th>
                  <th>Bersih</th>
                </tr>
              </thead>
              <tbody>
                {pesanan.items.map((o) => (
                  <tr key={o.id}>
                    <td>
                      <b>{o.number}</b>
                      <div className="muted">{bilangan(o.units)} barang</div>
                    </td>
                    <td>{waktu(o.paid_at)}</td>
                    <td>
                      <Badge kelas={kelasStatusPesanan[o.status] ?? 'info'} label={labelStatusPesanan[o.status] ?? o.status} />
                    </td>
                    <td>{rupiah(o.subtotal)}</td>
                    <td>{rupiah(o.commission)}</td>
                    <td>{rupiah(o.net_income)}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
        <Pagination meta={pesanan.meta} onPage={pesanan.setPage} />
      </div>

      <div className="card pad">
        <h2>Stok menipis (5 atau kurang)</h2>
        {stok.error && <ErrorBox message={stok.error} />}
        {stok.loading && !stok.data && <Loading />}
        {stok.data && stok.data.length === 0 && <p className="muted">Semua stok aman.</p>}
        {stok.data && stok.data.length > 0 && (
          <ul className="perhatian">
            {stok.data.map((v) => (
              <li key={v.id}>
                <b>{v.product.name}</b>
                {v.name ? ' - ' + v.name : ''}: sisa {bilangan(v.stock)}
              </li>
            ))}
          </ul>
        )}
      </div>
    </div>
  );
}