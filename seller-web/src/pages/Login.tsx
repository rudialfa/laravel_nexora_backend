import { useState, type FormEvent } from 'react';
import { useNavigate } from 'react-router-dom';
import { ApiError } from '../api';
import { useAuth } from '../auth';
import { LogoMerek } from '../branding';

export default function Login() {
  const { login } = useAuth();
  const navigate = useNavigate();
  const [email, setEmail] = useState('');
  const [password, setPassword] = useState('');
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [fieldErrors, setFieldErrors] = useState<Record<string, string[]>>({});

  async function kirim(e: FormEvent) {
    e.preventDefault();
    if (busy) return;
    setBusy(true);
    setError(null);
    setFieldErrors({});
    try {
      await login(email, password);
      navigate('/', { replace: true });
    } catch (err) {
      if (err instanceof ApiError) {
        setError(err.message);
        setFieldErrors(err.errors ?? {});
      } else {
        setError('Terjadi kesalahan tak terduga.');
      }
    } finally {
      setBusy(false);
    }
  }

  return (
    <div className="login-wrap">
      <form className="card login-card" onSubmit={kirim}>
        <h1><LogoMerek akhiran="Seller" tinggi={36} /></h1>
        <p className="muted">Masuk dengan akun Nexora Anda. Setelah masuk, Anda bisa mengajukan buka toko.</p>
        {error && <div className="error-box">{error}</div>}
        <label className="field">
          <span className="field-label">Email</span>
          <input type="email" value={email} onChange={(e) => setEmail(e.target.value)} autoComplete="username" required />
          {fieldErrors.email && <small className="field-error">{fieldErrors.email[0]}</small>}
        </label>
        <label className="field">
          <span className="field-label">Password</span>
          <input
            type="password"
            value={password}
            onChange={(e) => setPassword(e.target.value)}
            autoComplete="current-password"
            required
          />
          {fieldErrors.password && <small className="field-error">{fieldErrors.password[0]}</small>}
        </label>
        <button className="btn primary" type="submit" disabled={busy}>
          {busy ? 'Memproses...' : 'Masuk'}
        </button>
        <p className="muted">
          Belum punya akun? <a href="/daftar">Daftar akun Nexora</a>, lalu kembali ke sini untuk mengajukan buka toko.
        </p>
      </form>
    </div>
  );
}