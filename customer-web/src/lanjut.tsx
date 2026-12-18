import { Link } from 'react-router-dom';

const KEY = 'nexora_customer_last_checkout';

export const bayarTersimpan = {
  get(): string | null {
    try {
      return localStorage.getItem(KEY);
    } catch {
      return null;
    }
  },
  set(id: string): void {
    try {
      localStorage.setItem(KEY, id);
    } catch {
      /* abaikan */
    }
  },
  clear(): void {
    try {
      localStorage.removeItem(KEY);
    } catch {
      /* abaikan */
    }
  },
};

export function LanjutBayar() {
  const id = bayarTersimpan.get();
  if (!id) return null;
  return (
    <div className="info-box">
      Ada pembayaran yang belum selesai. <Link to={'/bayar/' + id}>Lanjutkan pembayaran</Link>
    </div>
  );
}

export function uuidBaru(): string {
  if (typeof crypto !== 'undefined' && typeof crypto.randomUUID === 'function') return crypto.randomUUID();
  const h = '0123456789abcdef';
  let s = '';
  for (let i = 0; i < 36; i++) {
    if (i === 8 || i === 13 || i === 18 || i === 23) s += '-';
    else if (i === 14) s += '4';
    else if (i === 19) s += h[8 + Math.floor(Math.random() * 4)];
    else s += h[Math.floor(Math.random() * 16)];
  }
  return s;
}