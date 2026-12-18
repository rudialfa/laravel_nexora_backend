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

export const labelStatusPesanan: Record<string, string> = {
  pending_payment: 'Menunggu pembayaran',
  paid: 'Dibayar',
  processing: 'Diproses penjual',
  packed: 'Dikemas',
  shipped: 'Dikirim',
  in_transit: 'Dalam perjalanan',
  delivered: 'Sudah sampai',
  completed: 'Selesai',
  cancelled: 'Dibatalkan',
  refunded: 'Dana dikembalikan',
};

export const kelasStatusPesanan: Record<string, Kelas> = {
  pending_payment: 'warn',
  paid: 'info',
  processing: 'info',
  packed: 'info',
  shipped: 'info',
  in_transit: 'info',
  delivered: 'ok',
  completed: 'ok',
  cancelled: 'bad',
  refunded: 'bad',
};

export const labelAlasan: Record<string, string> = {
  not_received: 'Pesanan tidak diterima',
  damaged: 'Barang rusak',
  wrong_item: 'Barang yang diterima salah',
  not_as_described: 'Tidak sesuai deskripsi',
  other: 'Alasan lain',
};

export const labelStatusKomplain: Record<string, string> = {
  open: 'Menunggu tanggapan penjual',
  under_review: 'Ditinjau admin',
  approved: 'Disetujui',
  rejected: 'Ditolak',
  resolved: 'Selesai',
};

export const kelasStatusKomplain: Record<string, Kelas> = {
  open: 'warn',
  under_review: 'info',
  approved: 'ok',
  rejected: 'bad',
  resolved: 'ok',
};

export const labelKirim: Record<string, string> = {
  pending: 'Menunggu kurir',
  confirmed: 'Pesanan kurir dikonfirmasi',
  allocated: 'Kurir ditugaskan',
  picking_up: 'Kurir menuju penjual',
  picked: 'Paket dijemput kurir',
  in_transit: 'Dalam perjalanan',
  dropping_off: 'Kurir menuju alamat Anda',
  delivered: 'Paket sampai',
  cancelled: 'Pengiriman dibatalkan',
  rejected: 'Pengiriman ditolak',
  courier_not_found: 'Kurir belum ditemukan',
};