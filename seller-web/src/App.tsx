import { Navigate, Route, Routes, useLocation } from 'react-router-dom';
import { useAuth } from './auth';
import Layout from './Layout';
import Apply from './pages/Apply';
import Dashboard from './pages/Dashboard';
import Login from './pages/Login';
import Chat from './pages/Chat';
import Disputes from './pages/Disputes';
import Questions from './pages/Questions';
import Reviews from './pages/Reviews';
import Orders from './pages/Orders';
import ProductDetail from './pages/ProductDetail';
import ProductNew from './pages/ProductNew';
import Products from './pages/Products';
import BankAccounts from './pages/BankAccounts';
import Reports from './pages/Reports';
import Staff from './pages/Staff';
import StoreProfile from './pages/StoreProfile';
import Vouchers from './pages/Vouchers';
import Wallet from './pages/Wallet';
import { Loading } from './ui';

function Guard() {
  const { user, ready } = useAuth();
  const loc = useLocation();
  if (!ready) return <Loading text="Memuat toko..." />;
  if (!user) return <Navigate to="/login" replace state={{ from: loc.pathname }} />;
  return <Layout />;
}

/** Akun tanpa toko hanya melihat formulir pengajuan. */
function TanpaToko() {
  return (
    <Routes>
      <Route element={<Guard />}>
        <Route path="ajukan" element={<Apply />} />
        <Route path="*" element={<Navigate to="/ajukan" replace />} />
      </Route>
    </Routes>
  );
}

function Izin({ izin, children }: { izin: string; children: JSX.Element }) {
  const { can } = useAuth();
  if (!can(izin)) {
    return <div className="error-box">Akun Anda tidak punya izin untuk halaman ini. Hubungi pemilik toko.</div>;
  }
  return children;
}

export default function App() {
  const { user, me, ready } = useAuth();
  if (user && ready && !me) return <TanpaToko />;
  return (
    <Routes>
      <Route path="/login" element={user ? <Navigate to="/" replace /> : <Login />} />
      <Route element={<Guard />}>
        <Route index element={<Dashboard />} />
        <Route path="pesanan" element={<Izin izin="orders.manage"><Orders /></Izin>} />
        <Route path="produk" element={<Izin izin="products.manage"><Products /></Izin>} />
        <Route path="produk/baru" element={<Izin izin="products.manage"><ProductNew /></Izin>} />
        <Route path="toko" element={<Izin izin="pemilik"><StoreProfile /></Izin>} />
        <Route path="staf" element={<Izin izin="pemilik"><Staff /></Izin>} />
        <Route path="rekening" element={<Izin izin="pemilik"><BankAccounts /></Izin>} />
        <Route path="komplain" element={<Izin izin="orders.manage"><Disputes /></Izin>} />
        <Route path="chat" element={<Izin izin="chat.reply"><Chat /></Izin>} />
        <Route path="ulasan" element={<Izin izin="chat.reply"><Reviews /></Izin>} />
        <Route path="pertanyaan" element={<Izin izin="chat.reply"><Questions /></Izin>} />
        <Route path="voucher" element={<Izin izin="vouchers.manage"><Vouchers /></Izin>} />
        <Route path="saldo" element={<Izin izin="pemilik"><Wallet /></Izin>} />
        <Route path="laporan" element={<Izin izin="reports.view"><Reports /></Izin>} />
        <Route path="produk/:id" element={<Izin izin="products.manage"><ProductDetail /></Izin>} />
      </Route>
      <Route path="*" element={<Navigate to="/" replace />} />
    </Routes>
  );
}