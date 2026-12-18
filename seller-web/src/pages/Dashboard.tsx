import { useState } from 'react';
import { Link } from 'react-router-dom';
import { useAuth } from '../auth';
import { bilangan, rupiah } from '../format';
import { useFetch } from '../hooks';
import { ErrorBox, Loading, PageTitle, Stat } from '../ui';

type Jendela = { orders: number; gross_sales: number; net_income: number };
type Ringkasan = {
  store: { name: string; is_open: boolean; rating_avg: number; rating_count: number; followers_count: number };
  sales: { today: Jendela; yesterday: Jendela; last_7_days: Jendela; this_month: Jendela };
  attention: Record<string, number>;
  products: { total: number; active: number; draft: number };
};

const PERHATIAN: { kunci: string; label: string; ke?: string; izin?: string }[] = [
  { kunci: 'orders_to_process', label: 'pesanan baru perlu diproses', ke: '/pesanan?status=paid', izin: 'orders.manage' },
  { kunci: 'orders_to_pack', label: 'pesanan perlu dikemas', ke: '/pesanan?status=processing', izin: 'orders.manage' },
  { kunci: 'orders_to_ship', label: 'pesanan siap dikirim (minta kurir)', ke: '/pesanan?status=packed', izin: 'orders.manage' },
  { kunci: 'orders_in_delivery', label: 'pesanan dalam pengiriman', ke: '/pesanan?status=shipped', izin: 'orders.manage' },
  { kunci: 'disputes_awaiting_response', label: 'komplain menunggu tanggapan', ke: '/komplain', izin: 'orders.manage' },
  { kunci: 'questions_unanswered', label: 'pertanyaan produk belum dijawab', ke: '/pertanyaan', izin: 'chat.reply' },
  { kunci: 'reviews_unreplied', label: 'ulasan belum dibalas', ke: '/ulasan?replied=0', izin: 'chat.reply' },
  { kunci: 'unread_chats', label: 'pesan chat belum dibaca', ke: '/chat', izin: 'chat.reply' },
  { kunci: 'low_stock_variants', label: 'varian stok menipis', ke: '/produk', izin: 'products.manage' },
  { kunci: 'pending_withdrawals', label: 'penarikan dana menunggu' },
];

export default function Dashboard() {
  const { me, can } = useAuth();
  const [tick, setTick] = useState(0);
  const bolehLihat = can('reports.view');
  const { data: d, loading, error } = useFetch<Ringkasan>(bolehLihat ? '/seller/dashboard' : null, tick);

  const butuh = d ? PERHATIAN.filter((p) => (d.attention[p.kunci] ?? 0) > 0 && (!p.izin || can(p.izin))) : [];

  return (
    <div>
      <PageTitle title="Ringkasan toko">
        <button className="btn" onClick={() => setTick((t) => t + 1)}>
          Muat ulang
        </button>
      </PageTitle>
      {me && me.store.status !== 'active' && (
        <div className="error-box">Toko Anda sedang tidak aktif ({me.store.status}). Beberapa pengaturan tidak dapat diubah. Hubungi dukungan Nexora.</div>
      )}
      {!bolehLihat && <div className="card pad">Selamat datang. Akun Anda tidak punya izin melihat ringkasan penjualan, gunakan menu di samping sesuai tugas Anda.</div>}
      {error && <ErrorBox message={error} onRetry={() => setTick((t) => t + 1)} />}
      {bolehLihat && loading && !d && <Loading />}
      {d && (
        <>
          <div className="grid">
            <Stat label="Penjualan hari ini" value={rupiah(d.sales.today.gross_sales)} hint={bilangan(d.sales.today.orders) + ' pesanan'} />
            <Stat label="7 hari terakhir" value={rupiah(d.sales.last_7_days.gross_sales)} hint={bilangan(d.sales.last_7_days.orders) + ' pesanan'} />
            <Stat label="Bulan ini" value={rupiah(d.sales.this_month.gross_sales)} hint={'Bersih ' + rupiah(d.sales.this_month.net_income)} />
            <Stat label="Kemarin" value={rupiah(d.sales.yesterday.gross_sales)} hint={bilangan(d.sales.yesterday.orders) + ' pesanan'} />
            <Stat label="Produk" value={bilangan(d.products.total)} hint={bilangan(d.products.active) + ' tayang, ' + bilangan(d.products.draft) + ' draf'} />
            <Stat
              label="Rating toko"
              value={d.store.rating_count > 0 ? d.store.rating_avg.toFixed(1) : '-'}
              hint={bilangan(d.store.rating_count) + ' ulasan, ' + bilangan(d.store.followers_count) + ' pengikut'}
            />
          </div>
          <div className="card pad">
            <h2>Perlu perhatian</h2>
            {butuh.length === 0 ? (
              <p className="muted">Tidak ada yang mendesak. Semua beres.</p>
            ) : (
              <ul className="perhatian">
                {butuh.map((p) => (
                  <li key={p.kunci}>
                    <b>{bilangan(d.attention[p.kunci])}</b> {p.label}
                    {p.ke && (
                      <>
                        {' '}
                        <Link to={p.ke}>Buka</Link>
                      </>
                    )}
                  </li>
                ))}
              </ul>
            )}
          </div>
        </>
      )}
    </div>
  );
}