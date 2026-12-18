export type NavItem = { path: string; label: string; group: string; izin?: string };

/** izin: izin staf yang dibutuhkan. Pemilik toko selalu boleh.
 *  'pemilik' bukan izin staf, jadi menu itu hanya muncul untuk pemilik toko. */
export const NAV: NavItem[] = [
  { path: '/', label: 'Ringkasan', group: 'Toko' },
  { path: '/pesanan', label: 'Pesanan', group: 'Jualan', izin: 'orders.manage' },
  { path: '/produk', label: 'Produk', group: 'Jualan', izin: 'products.manage' },
  { path: '/komplain', label: 'Komplain', group: 'Jualan', izin: 'orders.manage' },
  { path: '/chat', label: 'Chat pembeli', group: 'Interaksi', izin: 'chat.reply' },
  { path: '/ulasan', label: 'Ulasan', group: 'Interaksi', izin: 'chat.reply' },
  { path: '/pertanyaan', label: 'Tanya jawab produk', group: 'Interaksi', izin: 'chat.reply' },
  { path: '/voucher', label: 'Voucher toko', group: 'Jualan', izin: 'vouchers.manage' },
  { path: '/toko', label: 'Profil toko', group: 'Pengaturan', izin: 'pemilik' },
  { path: '/staf', label: 'Staf toko', group: 'Pengaturan', izin: 'pemilik' },
  { path: '/saldo', label: 'Saldo dan penarikan', group: 'Keuangan', izin: 'pemilik' },
  { path: '/rekening', label: 'Rekening bank', group: 'Keuangan', izin: 'pemilik' },
  { path: '/laporan', label: 'Laporan penjualan', group: 'Keuangan', izin: 'reports.view' },
];