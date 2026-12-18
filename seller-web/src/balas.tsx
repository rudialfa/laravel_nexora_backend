import { useState, type FormEvent } from 'react';
import { request } from './api';
import { daftarGalat } from './errors';
import { ErrorList } from './ui';

/** Kotak balasan satu kali (ulasan atau pertanyaan). */
export function KotakBalas({
  path,
  kolom,
  minimal,
  maksimal,
  label,
  onDone,
}: {
  path: string;
  kolom: 'reply' | 'answer';
  minimal: number;
  maksimal: number;
  label: string;
  onDone: () => void;
}) {
  const [teks, setTeks] = useState('');
  const [busy, setBusy] = useState(false);
  const [galat, setGalat] = useState<string[]>([]);

  async function kirim(e: FormEvent) {
    e.preventDefault();
    setBusy(true);
    setGalat([]);
    try {
      await request('POST', path, { body: { [kolom]: teks.trim() } });
      onDone();
    } catch (err) {
      setGalat(daftarGalat(err));
      setBusy(false);
    }
  }

  return (
    <form className="stack" onSubmit={kirim}>
      <textarea rows={3} value={teks} onChange={(e) => setTeks(e.target.value)} minLength={minimal} maxLength={maksimal} placeholder={label} required />
      <small className="muted">Hanya bisa dikirim satu kali dan tidak bisa diubah. Maksimal {maksimal} karakter.</small>
      <ErrorList items={galat} />
      <div className="actions">
        <button className="btn primary" type="submit" disabled={busy || teks.trim().length < minimal}>
          {busy ? 'Mengirim...' : 'Kirim'}
        </button>
      </div>
    </form>
  );
}