import { useState, type FormEvent } from 'react';
import { Link, NavLink, Outlet, useNavigate } from 'react-router-dom';
import { useAuth } from './auth';
import { LogoMerek, namaMerek, useMerek } from './branding';
import { useCart } from './cart';
import { useFetch } from './hooks';
import type { Kategori } from './types';

export default function Layout() {
  useMerek();
  const { user } = useAuth();
  const { jumlah } = useCart();
  const nav = useNavigate();
  const [q, setQ] = useState('');
  const { data: kategori } = useFetch<Kategori[]>('/categories');

  const cari = (e: FormEvent) => {
    e.preventDefault();
    const t = q.trim();
    nav(t ? '/cari?q=' + encodeURIComponent(t) : '/cari');
  };

  return (
    <div className="toko">
      <header className="head">
        <div className="wrap head-baris">
          <Link to="/" className="logo">
            <LogoMerek tinggi={32} />
          </Link>
          <form className="cari" onSubmit={cari} role="search">
            <input value={q} onChange={(e) => setQ(e.target.value)} placeholder={"Cari produk di " + namaMerek()} maxLength={100} aria-label="Cari produk" />
            <button className="btn primary" type="submit">
              Cari
            </button>
          </form>
          <nav className="akun-nav">
            <NavLink to="/digital">Isi Ulang</NavLink>
            {user ? (
              <>
                <NavLink to="/pesanan">Pesanan</NavLink>
                <NavLink to="/chat">Chat</NavLink>
                <NavLink to="/keranjang">Keranjang{jumlah > 0 ? ' (' + jumlah + ')' : ''}</NavLink>
                <NavLink to="/akun">{user.name.split(' ')[0]}</NavLink>
              </>
            ) : (
              <>
                <NavLink to="/masuk">Masuk</NavLink>
                <NavLink to="/daftar" className="btn primary sm">
                  Daftar
                </NavLink>
              </>
            )}
          </nav>
        </div>
        {kategori && kategori.length > 0 && (
          <div className="kat-bar">
            <div className="wrap kat-baris">
              {kategori.map((k) => (
                <Link key={k.id} to={'/cari?category=' + k.slug}>
                  {k.name}
                </Link>
              ))}
            </div>
          </div>
        )}
      </header>
      <main className="wrap isi">
        <Outlet />
      </main>
      <footer className="foot">
        <div className="wrap row between">
          <span>{namaMerek()} - marketplace dan layanan digital</span>
          <Link to="/buka-toko">Buka toko di {namaMerek()}</Link>
        </div>
      </footer>
    </div>
  );
}