import { Navigate, Route, Routes, useLocation } from 'react-router-dom';
import type { ReactNode } from 'react';
import { useAuth } from './auth';
import Layout from './Layout';
import { Loading } from './ui';
import Account from './pages/Account';
import Addresses from './pages/Addresses';
import Cart from './pages/Cart';
import Checkout from './pages/Checkout';
import Pay from './pages/Pay';
import Home from './pages/Home';
import Login from './pages/Login';
import ProductDetail from './pages/ProductDetail';
import Register from './pages/Register';
import Search from './pages/Search';
import Store from './pages/Store';

export function WajibMasuk({ children }: { children: ReactNode }) {
  const { user, ready } = useAuth();
  const loc = useLocation();
  if (!ready) return <Loading />;
  if (!user) return <Navigate to="/masuk" replace state={{ dari: loc.pathname + loc.search }} />;
  return <>{children}</>;
}

export default function App() {
  return (
    <Routes>
      <Route element={<Layout />}>
        <Route index element={<Home />} />
        <Route path="cari" element={<Search />} />
        <Route path="produk/:slug" element={<ProductDetail />} />
        <Route path="toko/:slug" element={<Store />} />
        <Route path="masuk" element={<Login />} />
        <Route path="daftar" element={<Register />} />
        <Route
          path="akun"
          element={
            <WajibMasuk>
              <Account />
            </WajibMasuk>
          }
        />
        <Route path="akun/alamat" element={<WajibMasuk><Addresses /></WajibMasuk>} />
        <Route path="keranjang" element={<WajibMasuk><Cart /></WajibMasuk>} />
        <Route path="checkout" element={<WajibMasuk><Checkout /></WajibMasuk>} />
        <Route path="bayar/:id" element={<WajibMasuk><Pay /></WajibMasuk>} />
        <Route path="*" element={<div className="card pad">Halaman tidak ditemukan.</div>} />
      </Route>
    </Routes>
  );
}