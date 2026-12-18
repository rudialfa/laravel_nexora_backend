import { useState, type FormEvent } from 'react';
import { Link, Navigate, useLocation, useNavigate } from 'react-router-dom';
import { useAuth } from '../auth';
import { pesanGalat } from '../errors';
import { useJudul } from '../hooks';
import { ErrorBox, Field } from '../ui';

export default function Login() {
  useJudul('Masuk');
  const { user, login } = useAuth();
  const nav = useNavigate();
  const loc = useLocation();
  const dari = (loc.state as { dari?: string } | null)?.dari ?? '/';
  const [email, setEmail] = useState('');
  const [password, setPassword] = useState('');
  const [busy, setBusy] = useState(false);
  const [err, setErr] = useState<string | null>(null);

  if (user) return <Navigate to={dari} replace />;

  const kirim = async (e: FormEvent) => {
    e.preventDefault();
    setBusy(true);
    setErr(null);
    try {
      await login(email, password);
      nav(dari, { replace: true });
    } catch (x) {
      setErr(pesanGalat(x));
    } finally {
      setBusy(false);
    }
  };

  return (
    <form className="card pad form-sempit" onSubmit={kirim}>
      <h1>Masuk</h1>
      {err && <ErrorBox message={err} />}
      <Field label="Email">
        <input type="email" value={email} onChange={(e) => setEmail(e.target.value)} autoComplete="email" required />
      </Field>
      <Field label="Kata sandi">
        <input type="password" value={password} onChange={(e) => setPassword(e.target.value)} autoComplete="current-password" required />
      </Field>
      <button className="btn primary" type="submit" disabled={busy}>
        {busy ? 'Memproses...' : 'Masuk'}
      </button>
      <div className="muted">
        Belum punya akun? <Link to="/daftar" state={{ dari }}>Daftar</Link>
      </div>
    </form>
  );
}