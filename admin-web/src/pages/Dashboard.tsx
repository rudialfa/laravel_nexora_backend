import { useCallback, useEffect, useState } from 'react';
import { request } from '../api';
import { bilangan, labelStatusPesanan, rupiah } from '../format';
import { BarChart, ErrorBox, Loading, PageTitle, Stat } from '../ui';

type Report = {
  range: { from: string; to: string; group_by: string; timezone: string };
  totals: {
    orders_paid: number;
    gmv: number;
    average_order_value: number;
    cancelled_after_payment: { orders: number; amount: number };
    orders_completed: number;
    commission: number;
    service_fee: number;
    platform_revenue: number;
    new_users: number;
  };
  orders_by_status: Record<string, number>;
  series: { period: string; orders: number; gmv: number; commission: number; service_fee: number; new_users: number }[];
};

type Metrik = 'gmv' | 'orders' | 'commission' | 'new_users';

const metrikLabel: Record<Metrik, string> = {
  gmv: 'GMV (nilai transaksi)',
  orders: 'Jumlah pesanan dibayar',
  commission: 'Komisi',
  new_users: 'Pengguna baru',
};

export default function Dashboard() {
  const [from, setFrom] = useState('');
  const [to, setTo] = useState('');
  const [groupBy, setGroupBy] = useState<'day' | 'month'>('day');
  const [metrik, setMetrik] = useState<Metrik>('gmv');
  const [data, setData] = useState<Report | null>(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);

  const muat = useCallback(async (f: string, t: string, g: string) => {
    setLoading(true);
    setError(null);
    try {
      const json = await request('GET', '/admin/reports/platform', {
        query: { from: f, to: t, group_by: g },
      });
      const r = json.data as Report;
      setData(r);
      setFrom(r.range.from);
      setTo(r.range.to);
      setGroupBy(r.range.group_by === 'month' ? 'month' : 'day');
    } catch (e) {
      setError(e instanceof Error ? e.message : 'Gagal memuat laporan.');
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => {
    void muat('', '', 'day');
  }, [muat]);

  function terapkan() {
    if (from && to && to < from) {
      setError('Tanggal akhir tidak boleh sebelum tanggal awal.');
      return;
    }
    void muat(from, to, groupBy);
  }

  const fmt = metrik === 'gmv' || metrik === 'commission' ? rupiah : bilangan;

  return (
    <div>
      <PageTitle title="Dashboard" />

      <div className="card filters">
        <label>
          Dari
          <input type="date" value={from} onChange={(e) => setFrom(e.target.value)} />
        </label>
        <label>
          Sampai
          <input type="date" value={to} onChange={(e) => setTo(e.target.value)} />
        </label>
        <label>
          Kelompok
          <select value={groupBy} onChange={(e) => setGroupBy(e.target.value === 'month' ? 'month' : 'day')}>
            <option value="day">Harian</option>
            <option value="month">Bulanan</option>
          </select>
        </label>
        <button className="btn primary" onClick={terapkan} disabled={loading}>
          Terapkan
        </button>
      </div>

      {error && <ErrorBox message={error} onRetry={() => void muat(from, to, groupBy)} />}
      {loading && !data && <Loading />}

      {data && (
        <>
          <p className="muted">
            Periode {data.range.from} s/d {data.range.to} ({data.range.timezone})
            {loading ? ' - memuat...' : ''}
          </p>

          <div className="grid">
            <Stat label="GMV" value={rupiah(data.totals.gmv)} hint={bilangan(data.totals.orders_paid) + ' pesanan dibayar'} />
            <Stat label="Pendapatan platform" value={rupiah(data.totals.platform_revenue)} hint="Komisi + biaya layanan" />
            <Stat label="Komisi" value={rupiah(data.totals.commission)} />
            <Stat label="Biaya layanan" value={rupiah(data.totals.service_fee)} />
            <Stat label="Rata-rata nilai pesanan" value={rupiah(data.totals.average_order_value)} />
            <Stat label="Pesanan selesai" value={bilangan(data.totals.orders_completed)} />
            <Stat
              label="Batal setelah dibayar"
              value={bilangan(data.totals.cancelled_after_payment.orders)}
              hint={rupiah(data.totals.cancelled_after_payment.amount)}
            />
            <Stat label="Pengguna baru" value={bilangan(data.totals.new_users)} />
          </div>

          <div className="card pad">
            <div className="row-between">
              <h2>Tren</h2>
              <select value={metrik} onChange={(e) => setMetrik(e.target.value as Metrik)}>
                {(Object.keys(metrikLabel) as Metrik[]).map((k) => (
                  <option key={k} value={k}>
                    {metrikLabel[k]}
                  </option>
                ))}
              </select>
            </div>
            <BarChart data={data.series.map((s) => ({ label: s.period, value: s[metrik] }))} format={fmt} />
          </div>

          <div className="card pad">
            <h2>Pesanan menurut status</h2>
            <div className="chips">
              {Object.entries(data.orders_by_status).map(([k, v]) => (
                <span key={k} className="chip">
                  {labelStatusPesanan[k] ?? k}: <b>{bilangan(v)}</b>
                </span>
              ))}
            </div>
          </div>
        </>
      )}
    </div>
  );
}