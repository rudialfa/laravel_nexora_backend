import { Navigate, Route, Routes, useLocation } from 'react-router-dom';
import { useAuth } from './auth';
import Layout from './Layout';
import Dashboard from './pages/Dashboard';
import Login from './pages/Login';
import Orders from './pages/Orders';
import ProductDetail from './pages/ProductDetail';
import ProductNew from './pages/ProductNew';
import Products from './pages/Products';
import Reports from './pages/Reports';
import Wallet from './pages/Wallet';
import { Loading } from './ui';

function Guard() {
  const { user, ready } = useAuth();
  const loc = useLocation();
  if (!ready) return <Loading text="Memuat toko..." />;
  if (!user) return <Navigate to="/login" replace state={{ from: loc.pathname }} />;
  return <Layout />;
}

function Izin({ izin, children }: { izin: string; children: JSX.Element }) {
  const { can } = useAuth();
  if (!can(izin)) {
    return <div className="error-box">Akun Anda tidak punya izin untuk halaman ini. Hubungi pemilik toko.</div>;
  }
  return children;
}

export default function App() {
  const { user } = useAuth();
  return (
    <Routes>
      <Route path="/login" element={user ? <Navigate to="/" replace /> : <Login />} />
      <Route element={<Guard />}>
        <Route index element={<Dashboard />} />
        <Route path="pesanan" element={<Izin izin="orders.manage"><Orders /></Izin>} />
        <Route path="produk" element={<Izin izin="products.manage"><Products /></Izin>} />
        <Route path="produk/baru" element={<Izin izin="products.manage"><ProductNew /></Izin>} />
        <Route path="saldo" element={<Izin izin="pemilik"><Wallet /></Izin>} />
        <Route path="laporan" element={<Izin izin="reports.view"><Reports /></Izin>} />
        <Route path="produk/:id" element={<Izin izin="products.manage"><ProductDetail /></Izin>} />
      </Route>
      <Route path="*" element={<Navigate to="/" replace />} />
    </Routes>
  );
}