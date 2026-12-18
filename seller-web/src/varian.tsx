import { dariInputJakarta, keInputJakarta } from './format';
import { Field } from './ui';

/** Semua isian varian disimpan sebagai teks, lalu diubah ke angka saat dikirim. */
export type VarianIsian = {
  name: string;
  sku: string;
  options: string;
  price: string;
  discount_price: string;
  discount_starts_at: string;
  discount_ends_at: string;
  weight_gram: string;
  length_cm: string;
  width_cm: string;
  height_cm: string;
  stock: string;
  is_active: boolean;
};

export function varianKosong(): VarianIsian {
  return {
    name: '',
    sku: '',
    options: '',
    price: '',
    discount_price: '',
    discount_starts_at: '',
    discount_ends_at: '',
    weight_gram: '',
    length_cm: '',
    width_cm: '',
    height_cm: '',
    stock: '0',
    is_active: true,
  };
}

// eslint-disable-next-line @typescript-eslint/no-explicit-any
type VarianApi = Record<string, any>;

function teks(v: unknown): string {
  return v === null || v === undefined ? '' : String(v);
}

export function opsiKeTeks(o: unknown): string {
  if (o && typeof o === 'object' && !Array.isArray(o)) {
    return Object.entries(o as Record<string, unknown>)
      .map(([k, v]) => k + '=' + String(v))
      .join(', ');
  }
  return '';
}

export function teksKeOpsi(s: string): Record<string, string> {
  const hasil: Record<string, string> = {};
  for (const bagian of s.split(',')) {
    const i = bagian.indexOf('=');
    if (i < 1) continue;
    const k = bagian.slice(0, i).trim();
    const v = bagian.slice(i + 1).trim();
    if (k && v) hasil[k] = v;
  }
  return hasil;
}

export function dariVarianApi(v: VarianApi): VarianIsian {
  return {
    name: teks(v.name),
    sku: teks(v.sku),
    options: opsiKeTeks(v.options),
    price: teks(v.price),
    discount_price: teks(v.discount_price),
    discount_starts_at: keInputJakarta(v.discount_starts_at),
    discount_ends_at: keInputJakarta(v.discount_ends_at),
    weight_gram: teks(v.weight_gram),
    length_cm: teks(v.length_cm),
    width_cm: teks(v.width_cm),
    height_cm: teks(v.height_cm),
    stock: teks(v.stock),
    is_active: v.is_active !== false,
  };
}

function angka(s: string): number | null {
  const t = s.trim();
  if (t === '') return null;
  const n = Number(t);
  return Number.isFinite(n) ? n : null;
}

/** buat: kolom kosong tidak dikirim. ubah: kolom kosong dikirim null agar terhapus. */
export function payloadVarian(f: VarianIsian, mode: 'buat' | 'ubah'): Record<string, unknown> {
  const opsi = teksKeOpsi(f.options);
  const p: Record<string, unknown> = {
    price: angka(f.price),
    weight_gram: angka(f.weight_gram),
  };
  if (f.name.trim() !== '') p.name = f.name.trim();

  const pilihan: [string, unknown][] = [
    ['sku', f.sku.trim() === '' ? null : f.sku.trim()],
    ['options', Object.keys(opsi).length === 0 ? null : opsi],
    ['discount_price', angka(f.discount_price)],
    ['discount_starts_at', dariInputJakarta(f.discount_starts_at)],
    ['discount_ends_at', dariInputJakarta(f.discount_ends_at)],
    ['length_cm', angka(f.length_cm)],
    ['width_cm', angka(f.width_cm)],
    ['height_cm', angka(f.height_cm)],
  ];
  for (const [k, v] of pilihan) {
    if (mode === 'ubah' || v !== null) p[k] = v;
  }

  if (mode === 'buat') {
    p.stock = angka(f.stock) ?? 0;
  } else {
    p.is_active = f.is_active;
  }
  return p;
}

export function VarianFields({
  nilai,
  onChange,
  mode,
  galat,
}: {
  nilai: VarianIsian;
  onChange: (n: VarianIsian) => void;
  mode: 'buat' | 'ubah';
  galat?: Record<string, string>;
}) {
  const set = <K extends keyof VarianIsian>(k: K, v: VarianIsian[K]) => onChange({ ...nilai, [k]: v });
  const e = galat ?? {};
  return (
    <div className="form-grid">
      <Field label="Nama varian" hint="Contoh: Merah / L. Boleh kosong bila hanya satu varian." error={e.name}>
        <input value={nilai.name} onChange={(x) => set('name', x.target.value)} maxLength={100} />
      </Field>
      <Field label="SKU (opsional)" error={e.sku}>
        <input value={nilai.sku} onChange={(x) => set('sku', x.target.value)} maxLength={64} />
      </Field>
      <Field label="Harga (Rp)" error={e.price}>
        <input inputMode="numeric" value={nilai.price} onChange={(x) => set('price', x.target.value.replace(/\D/g, ''))} required />
      </Field>
      <Field label="Berat (gram)" error={e.weight_gram}>
        <input inputMode="numeric" value={nilai.weight_gram} onChange={(x) => set('weight_gram', x.target.value.replace(/\D/g, ''))} required />
      </Field>
      {mode === 'buat' && (
        <Field label="Stok awal" error={e.stock}>
          <input inputMode="numeric" value={nilai.stock} onChange={(x) => set('stock', x.target.value.replace(/\D/g, ''))} />
        </Field>
      )}
      <Field label="Pilihan (opsional)" hint="Format: Warna=Merah, Ukuran=L" error={e.options}>
        <input value={nilai.options} onChange={(x) => set('options', x.target.value)} />
      </Field>
      <Field label="Harga diskon (opsional)" error={e.discount_price}>
        <input inputMode="numeric" value={nilai.discount_price} onChange={(x) => set('discount_price', x.target.value.replace(/\D/g, ''))} />
      </Field>
      <Field label="Diskon mulai (opsional)" error={e.discount_starts_at}>
        <input type="datetime-local" value={nilai.discount_starts_at} onChange={(x) => set('discount_starts_at', x.target.value)} />
      </Field>
      <Field label="Diskon berakhir (opsional)" error={e.discount_ends_at}>
        <input type="datetime-local" value={nilai.discount_ends_at} onChange={(x) => set('discount_ends_at', x.target.value)} />
      </Field>
      <Field label="Panjang (cm)" hint="Panjang, lebar, tinggi diisi semua atau dikosongkan semua." error={e.length_cm}>
        <input inputMode="numeric" value={nilai.length_cm} onChange={(x) => set('length_cm', x.target.value.replace(/\D/g, ''))} />
      </Field>
      <Field label="Lebar (cm)" error={e.width_cm}>
        <input inputMode="numeric" value={nilai.width_cm} onChange={(x) => set('width_cm', x.target.value.replace(/\D/g, ''))} />
      </Field>
      <Field label="Tinggi (cm)" error={e.height_cm}>
        <input inputMode="numeric" value={nilai.height_cm} onChange={(x) => set('height_cm', x.target.value.replace(/\D/g, ''))} />
      </Field>
      {mode === 'ubah' && (
        <label className="check">
          <input type="checkbox" checked={nilai.is_active} onChange={(x) => set('is_active', x.target.checked)} />
          Varian aktif (bisa dibeli)
        </label>
      )}
    </div>
  );
}