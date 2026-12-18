import { useEffect, useState } from 'react';
import type { Kelas } from './format';

export type JenisMeta = { kode: string; nama: string; ikon: string; ket: string };

export const JENIS: JenisMeta[] = [
  { kode: 'pulsa', nama: 'Pulsa', ikon: '\u260E', ket: 'Pulsa semua operator' },
  { kode: 'data', nama: 'Paket Data', ikon: '\u25A4', ket: 'Kuota internet' },
  { kode: 'pln', nama: 'Token PLN', ikon: '\u26A1', ket: 'Listrik prabayar' },
  { kode: 'etoll', nama: 'E-Wallet & E-Toll', ikon: '\u25CE', ket: 'Saldo dompet digital' },
  { kode: 'game', nama: 'Top Up Game', ikon: '\u265F', ket: 'Diamond dan voucher game' },
  { kode: 'voucher', nama: 'Voucher', ikon: '\u2756', ket: 'Voucher digital' },
  { kode: 'pgn', nama: 'Gas PGN', ikon: '\u2668', ket: 'Gas pelanggan PGN' },
  { kode: 'emeterai', nama: 'E-Meterai', ikon: '\u270E', ket: 'Meterai elektronik' },
];

export const KATEGORI_TAGIHAN: [string, string][] = [
  ['pln', 'PLN Pascabayar'],
  ['pdam', 'PDAM'],
  ['bpjs', 'BPJS Kesehatan'],
  ['internet', 'Internet'],
  ['tv', 'TV Berlangganan'],
  ['hp', 'HP Pascabayar'],
  ['finance', 'Cicilan'],
  ['gas', 'Gas'],
  ['pbb', 'PBB'],
  ['asuransi', 'Asuransi'],
];

export const labelStatusDigital: Record<string, string> = {
  pending_payment: 'Menunggu pembayaran',
  paid: 'Dibayar',
  processing: 'Sedang diproses',
  success: 'Berhasil',
  failed: 'Gagal',
  expired: 'Kedaluwarsa',
  cancelled: 'Dibatalkan',
};

export const kelasStatusDigital: Record<string, Kelas> = {
  pending_payment: 'warn',
  paid: 'info',
  processing: 'info',
  success: 'ok',
  failed: 'bad',
  expired: 'bad',
  cancelled: 'bad',
};

export type Bayar = { method: 'qris' | 'bank_transfer'; bank: string };

export type ProdukDigital = {
  id: string;
  type: string;
  brand: string | null;
  name: string;
  description: string | null;
  price: number;
  category: string | null;
  icon: string | null;
};

export type MerekDigital = { type: string; brand: string | null; category: string | null; icon: string | null; total: number; min_price: number };

export type PesananDigital = {
  id: string;
  number: string;
  status: string;
  payment_status: string | null;
  message: string;
  product: { name: string; type: string; brand: string | null };
  customer_id: string;
  bill: { customer_name?: string; period?: string; bill?: number; admin_fee?: number; service_fee?: number; total?: number; info?: Record<string, string | number>; bills?: Record<string, string | number>[] } | null;
  price: number;
  service_fee: number;
  gross_amount: number;
  payment: {
    method: string | null;
    bank: string | null;
    va_number: string | null;
    qr_string: string | null;
    qr_url: string | null;
    biller_code: string | null;
    redirect_url: string | null;
    expires_at: string | null;
    expires_in_seconds: number;
  };
  sn: string | null;
  refund: { status: string; amount: number } | null;
  actions: { cancel: boolean };
  created_at: string | null;
  paid_at: string | null;
  completed_at: string | null;
};

export function adalahMobileLegends(merek: string | null | undefined): boolean {
  return /mobile\s*legends?/i.test(merek ?? '');
}

export async function salin(teks: string): Promise<boolean> {
  try {
    await navigator.clipboard.writeText(teks);
    return true;
  } catch {
    return false;
  }
}

export function Hitung({ sampai }: { sampai: string | null }) {
  const [now, setNow] = useState(Date.now());
  useEffect(() => {
    const t = setInterval(() => setNow(Date.now()), 1000);
    return () => clearInterval(t);
  }, []);
  if (!sampai) return null;
  const sisa = Math.max(0, Math.floor((new Date(sampai).getTime() - now) / 1000));
  const dua = (n: number) => String(n).padStart(2, '0');
  return <strong>{dua(Math.floor(sisa / 3600)) + ':' + dua(Math.floor((sisa % 3600) / 60)) + ':' + dua(sisa % 60)}</strong>;
}

const OPSI: [string, Bayar][] = [
  ['QRIS (semua e-wallet dan m-banking)', { method: 'qris', bank: '' }],
  ['Virtual account BNI', { method: 'bank_transfer', bank: 'bni' }],
  ['Virtual account BRI', { method: 'bank_transfer', bank: 'bri' }],
  ['Virtual account Permata', { method: 'bank_transfer', bank: 'permata' }],
  ['Mandiri Bill Payment', { method: 'bank_transfer', bank: 'mandiri' }],
];

export function PilihBayar({ nilai, onUbah }: { nilai: Bayar; onUbah: (b: Bayar) => void }) {
  return (
    <div className="stack">
      <div className="field-label">Metode pembayaran</div>
      {OPSI.map(([label, b]) => (
        <label key={label} className="check">
          <input type="radio" name="metode-digital" checked={nilai.method === b.method && nilai.bank === b.bank} onChange={() => onUbah(b)} />
          {label}
        </label>
      ))}
    </div>
  );
}