import { useState } from 'react';
import { useAuth } from '../auth';
import { request } from '../api';
import { pesanGalat } from '../errors';
import { tanggal } from '../format';
import { useJudul } from '../hooks';
import { Link } from 'react-router-dom';
import { LanjutBayar } from '../lanjut';
import { ErrorBox, Info } from '../ui';

export default function Account() {
  useJudul('Akun saya');
  const { user, logout } = useAuth();
  const [pesan, setPesan] = useState<string | null>(null);
  const [err, setErr] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);

  if (!user) return null;

  const kirimVerifikasi = async () => {
    setBusy(true);
    setErr(null);
    setPesan(null);
    try {
      const j = await request('POST', '/auth/email/verification-notification');
      setPesan(j.message ?? 'Email verifikasi dikirim. Periksa kotak masuk Anda.');
    } catch (x) {
      setErr(pesanGalat(x));
    } finally {
      setBusy(false);
    }
  };

  return (
    <div className="card pad stack">
      <h1>Akun saya</h1>
      <LanjutBayar />
      <div className="info-box">
        {user.roles.includes('seller') || user.roles.includes('seller_staff') ? (
          <>
            Anda terdaftar sebagai penjual. <a href="/seller/">Buka dashboard seller</a>
          </>
        ) : (
          <>
            Ingin berjualan di Nexora? <Link to="/buka-toko">Buka toko Anda</Link>. Pengajuan akan diperiksa admin sebelum toko aktif.
          </>
        )}
      </div>
      {err && <ErrorBox message={err} />}
      {pesan && <div className="ok-box">{pesan}</div>}
      <Info
        rows={[
          ['Nama', user.name],
          ['Email', user.email + (user.email_verified ? ' (terverifikasi)' : ' (belum diverifikasi)')],
          ['Nomor HP', user.phone],
          ['Bergabung', tanggal(user.created_at)],
        ]}
      />
      <div className="row">
        <Link className="btn" to="/pesanan">Pesanan saya</Link>
        <Link className="btn" to="/digital/pesanan">Transaksi digital</Link>
        <Link className="btn" to="/komplain">Komplain</Link>
        <Link className="btn" to="/ulasan">Ulasan saya</Link>
        <Link className="btn" to="/wishlist">Wishlist &amp; toko diikuti</Link>
        <Link className="btn" to="/chat">Chat</Link>
        <Link className="btn" to="/akun/alamat">Alamat saya</Link>
        {!user.email_verified && (
          <button className="btn" onClick={kirimVerifikasi} disabled={busy}>
            Kirim ulang email verifikasi
          </button>
        )}
        <button className="btn danger" onClick={() => void logout()}>
          Keluar
        </button>
      </div>
    </div>
  );
}