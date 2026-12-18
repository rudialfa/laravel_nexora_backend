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

/** ISO -> nilai untuk input datetime-local (waktu Jakarta). */
export function keInputJakarta(iso: string | null | undefined): string {
  if (!iso) return '';
  const d = new Date(iso);
  if (Number.isNaN(d.getTime())) return '';
  const p = new Intl.DateTimeFormat('en-CA', {
    timeZone: 'Asia/Jakarta',
    year: 'numeric',
    month: '2-digit',
    day: '2-digit',
    hour: '2-digit',
    minute: '2-digit',
    hourCycle: 'h23',
  }).formatToParts(d);
  const g = (t: string) => p.find((x) => x.type === t)?.value ?? '00';
  return g('year') + '-' + g('month') + '-' + g('day') + 'T' + g('hour') + ':' + g('minute');
}

/** Nilai input datetime-local (waktu Jakarta) -> teks tanggal untuk API. */
export function dariInputJakarta(v: string): string | null {
  const t = v.trim();
  if (t === '') return null;
  return t.length === 16 ? t + ':00+07:00' : t;
}

export type Kelas = 'ok' | 'bad' | 'warn' | 'info';

export const labelStatusPesanan: Record<string, string> = {
  pending_payment: 'Menunggu bayar',
  paid: 'Perlu diproses',
  processing: 'Perlu dikemas',
  packed: 'Siap dikirim',
  shipped: 'Dikirim',
  in_transit: 'Dalam perjalanan',
  delivered: 'Tiba',
  completed: 'Selesai',
  cancelled: 'Dibatalkan',
  refunded: 'Dikembalikan',
};

export const kelasStatusPesanan: Record<string, Kelas> = {
  paid: 'warn',
  processing: 'warn',
  packed: 'warn',
  shipped: 'info',
  in_transit: 'info',
  delivered: 'info',
  completed: 'ok',
  cancelled: 'bad',
  refunded: 'bad',
};

export const labelStatusProduk: Record<string, string> = {
  draft: 'Draf',
  active: 'Tayang',
  inactive: 'Tidak tayang',
  suspended: 'Ditangguhkan',
};

export const kelasStatusProduk: Record<string, Kelas> = {
  active: 'ok',
  draft: 'info',
  inactive: 'warn',
  suspended: 'bad',
};

export const labelStatusPengajuan: Record<string, string> = {
  pending: 'Sedang diperiksa',
  approved: 'Disetujui',
  rejected: 'Ditolak',
};

export const kelasStatusPengajuan: Record<string, Kelas> = {
  pending: 'warn',
  approved: 'ok',
  rejected: 'bad',
};

export const labelStatusKomplain: Record<string, string> = {
  open: 'Perlu ditanggapi',
  under_review: 'Ditinjau admin',
  approved: 'Disetujui',
  rejected: 'Ditolak',
  resolved: 'Selesai',
};

export const kelasStatusKomplain: Record<string, Kelas> = {
  open: 'warn',
  under_review: 'info',
  approved: 'bad',
  rejected: 'ok',
  resolved: 'ok',
};