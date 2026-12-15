import type { ReactElement } from 'react';
import { Navigate, Route, Routes, useLocation } from 'react-router-dom';
import { useAuth } from './auth';
import Layout from './Layout';
import { NAV } from './nav';
import AuditLogs from './pages/AuditLogs';
import Catalog from './pages/Catalog';
import Content from './pages/Content';
import Dashboard from './pages/Dashboard';
import Disputes from './pages/Disputes';
import Login from './pages/Login';
import Orders from './pages/Orders';
import Payments from './pages/Payments';
import Placeholder from './pages/Placeholder';
import Ppob from './pages/Ppob';
import Products from './pages/Products';
import Refunds from './pages/Refunds';
import Settings from './pages/Settings';
import Stores from './pages/Stores';
import StoreApplications from './pages/StoreApplications';
import Users from './pages/Users';
import Vouchers from './pages/Vouchers';
import Withdrawals from './pages/Withdrawals';

const HALAMAN: Record<string, ReactElement> = {
  '/pengajuan-toko': <StoreApplications />,
  '/pengguna': <Users />,
  '/toko': <Stores />,
  '/produk': <Products />,
  '/pesanan': <Orders />,
  '/pembayaran': <Payments />,
  '/komplain': <Disputes />,
  '/refund': <Refunds />,
  '/penarikan': <Withdrawals />,
  '/layanan-digital': <Ppob />,
  '/voucher': <Vouchers />,
  '/katalog': <Catalog />,
  '/konten': <Content />,
  '/pengaturan': <Settings />,
  '/log-audit': <AuditLogs />,
};

function Guard() {
  const { user } = useAuth();
  const loc = useLocation();
  if (!user) return <Navigate to="/login" replace state={{ from: loc.pathname }} />;
  return <Layout />;
}

export default function App() {
  const { user } = useAuth();
  return (
    <Routes>
      <Route path="/login" element={user ? <Navigate to="/" replace /> : <Login />} />
      <Route element={<Guard />}>
        <Route index element={<Dashboard />} />
        {NAV.filter((n) => n.path !== '/').map((n) => (
          <Route key={n.path} path={n.path} element={HALAMAN[n.path] ?? <Placeholder title={n.label} />} />
        ))}
      </Route>
      <Route path="*" element={<Navigate to="/" replace />} />
    </Routes>
  );
}