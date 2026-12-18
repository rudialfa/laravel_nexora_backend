export type NavItem = { path: string; label: string; group: string; izin?: string };

/** izin: izin staf yang dibutuhkan. Pemilik toko selalu boleh. */
export const NAV: NavItem[] = [
  { path: '/', label: 'Ringkasan', group: 'Toko' },
  { path: '/pesanan', label: 'Pesanan', group: 'Jualan', izin: 'orders.manage' },
  { path: '/produk', label: 'Produk', group: 'Jualan', izin: 'products.manage' },
];