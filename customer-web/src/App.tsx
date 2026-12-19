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
import Orders from './pages/Orders';
import OrderDetail from './pages/OrderDetail';
import { DaftarKomplain, DetailKomplain } from './pages/Disputes';
import MyReviews from './pages/MyReviews';
import Wishlist from './pages/Wishlist';
import ChatPage from './pages/ChatPage';
import Digital from './pages/Digital';
import OpenStore from './pages/OpenStore';
import DigitalBuy from './pages/DigitalBuy';
import DigitalBill from './pages/DigitalBill';
import { DaftarDigital, DetailDigital } from './pages/DigitalOrders';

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
        <Route path="pesanan" element={<WajibMasuk><Orders /></WajibMasuk>} />
        <Route path="pesanan/:id" element={<WajibMasuk><OrderDetail /></WajibMasuk>} />
        <Route path="komplain" element={<WajibMasuk><DaftarKomplain /></WajibMasuk>} />
        <Route path="komplain/:id" element={<WajibMasuk><DetailKomplain /></WajibMasuk>} />
        <Route path="ulasan" element={<WajibMasuk><MyReviews /></WajibMasuk>} />
        <Route path="wishlist" element={<WajibMasuk><Wishlist /></WajibMasuk>} />
        <Route path="chat" element={<WajibMasuk><ChatPage /></WajibMasuk>} />
        <Route path="chat/:id" element={<WajibMasuk><ChatPage /></WajibMasuk>} />
        <Route path="digital" element={<WajibMasuk><Digital /></WajibMasuk>} />
        <Route path="digital/beli/:jenis" element={<WajibMasuk><DigitalBuy /></WajibMasuk>} />
        <Route path="digital/tagihan" element={<WajibMasuk><DigitalBill /></WajibMasuk>} />
        <Route path="digital/pesanan" element={<WajibMasuk><DaftarDigital /></WajibMasuk>} />
        <Route path="digital/pesanan/:id" element={<WajibMasuk><DetailDigital /></WajibMasuk>} />
        <Route path="buka-toko" element={<WajibMasuk><OpenStore /></WajibMasuk>} />
        <Route path="*" element={<div className="card pad">Halaman tidak ditemukan.</div>} />
      </Route>
    </Routes>
  );
}