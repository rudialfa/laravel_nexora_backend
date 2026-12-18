import { useState, type FormEvent } from 'react';
import { Link, Navigate, useLocation, useNavigate } from 'react-router-dom';
import { useAuth } from '../auth';
import { daftarGalat } from '../errors';
import { useJudul } from '../hooks';
import { ErrorList, Field } from '../ui';

export default function Register() {
  useJudul('Daftar');
  const { user, daftar } = useAuth();
  const nav = useNavigate();
  const loc = useLocation();
  const dari = (loc.state as { dari?: string } | null)?.dari ?? '/';
  const [f, setF] = useState({ name: '', email: '', phone: '', password: '', password_confirmation: '' });
  const [busy, setBusy] = useState(false);
  const [errs, setErrs] = useState<string[]>([]);

  if (user) return <Navigate to={dari} replace />;

  const ubah = (k: keyof typeof f, v: string) => setF((s) => ({ ...s, [k]: v }));

  const kirim = async (e: FormEvent) => {
    e.preventDefault();
    setErrs([]);
    if (f.password !== f.password_confirmation) {
      setErrs(['Konfirmasi kata sandi tidak cocok.']);
      return;
    }
    setBusy(true);
    try {
      await daftar(f);
      nav(dari, { replace: true });
    } catch (x) {
      setErrs(daftarGalat(x));
    } finally {
      setBusy(false);
    }
  };

  return (
    <form className="card pad form-sempit" onSubmit={kirim}>
      <h1>Daftar akun</h1>
      <ErrorList items={errs} />
      <Field label="Nama lengkap">
        <input value={f.name} onChange={(e) => ubah('name', e.target.value)} minLength={2} maxLength={100} autoComplete="name" required />
      </Field>
      <Field label="Email">
        <input type="email" value={f.email} onChange={(e) => ubah('email', e.target.value)} autoComplete="email" required />
      </Field>
      <Field label="Nomor HP (opsional)" hint="Contoh: 081234567890">
        <input value={f.phone} onChange={(e) => ubah('phone', e.target.value)} inputMode="tel" autoComplete="tel" />
      </Field>
      <Field label="Kata sandi" hint="Minimal 8 karakter, berisi huruf dan angka.">
        <input type="password" value={f.password} onChange={(e) => ubah('password', e.target.value)} minLength={8} maxLength={72} autoComplete="new-password" required />
      </Field>
      <Field label="Ulangi kata sandi">
        <input type="password" value={f.password_confirmation} onChange={(e) => ubah('password_confirmation', e.target.value)} maxLength={72} autoComplete="new-password" required />
      </Field>
      <button className="btn primary" type="submit" disabled={busy}>
        {busy ? 'Memproses...' : 'Daftar'}
      </button>
      <div className="muted">
        Sudah punya akun? <Link to="/masuk" state={{ dari }}>Masuk</Link>
      </div>
    </form>
  );
}