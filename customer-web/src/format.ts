const rp = new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', maximumFractionDigits: 0 });
const angka = new Intl.NumberFormat('id-ID');

export function rupiah(n: number | null | undefined): string {
  return rp.format(n ?? 0);
}

export function bilangan(n: number | null | undefined): string {
  return angka.format(n ?? 0);
}

export function waktu(iso: string | null | undefined): string {
  if (!iso) return '-';
  const d = new Date(iso);
  if (Number.isNaN(d.getTime())) return '-';
  return d.toLocaleString('id-ID', {
    timeZone: 'Asia/Jakarta',
    day: '2-digit',
    month: 'short',
    year: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
  });
}

export function tanggal(iso: string | null | undefined): string {
  if (!iso) return '-';
  const d = new Date(iso);
  if (Number.isNaN(d.getTime())) return '-';
  return d.toLocaleDateString('id-ID', { timeZone: 'Asia/Jakarta', day: '2-digit', month: 'long', year: 'numeric' });
}

export const namaHari = ['', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu'];

export function bintang(n: number): string {
  const r = Math.max(0, Math.min(5, Math.round(n)));
  return '\u2605'.repeat(r) + '\u2606'.repeat(5 - r);
}

export type Kelas = 'ok' | 'bad' | 'warn' | 'info';