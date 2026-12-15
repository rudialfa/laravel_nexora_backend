export type NavItem = { path: string; label: string; group: string };

export const NAV: NavItem[] = [
  { path: '/', label: 'Dashboard', group: 'Ringkasan' },
  { path: '/pengajuan-toko', label: 'Pengajuan toko', group: 'Moderasi' },
  { path: '/pengguna', label: 'Pengguna', group: 'Moderasi' },
  { path: '/toko', label: 'Toko', group: 'Moderasi' },
  { path: '/produk', label: 'Produk', group: 'Moderasi' },
  { path: '/pesanan', label: 'Pesanan', group: 'Transaksi' },
  { path: '/pembayaran', label: 'Pembayaran', group: 'Transaksi' },
  { path: '/komplain', label: 'Komplain', group: 'Transaksi' },
  { path: '/refund', label: 'Refund', group: 'Transaksi' },
  { path: '/penarikan', label: 'Penarikan dana', group: 'Transaksi' },
  { path: '/layanan-digital', label: 'Layanan digital', group: 'Transaksi' },
  { path: '/voucher', label: 'Voucher', group: 'Konten dan katalog' },
  { path: '/katalog', label: 'Katalog', group: 'Konten dan katalog' },
  { path: '/konten', label: 'Konten', group: 'Konten dan katalog' },
  { path: '/pengaturan', label: 'Pengaturan', group: 'Sistem' },
  { path: '/log-audit', label: 'Log audit', group: 'Sistem' },
];