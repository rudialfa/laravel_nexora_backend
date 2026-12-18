import { ApiError } from './api';

/** Pesan galat yang ramah: utamakan pesan validasi per kolom bila ada. */
export function pesanGalat(e: unknown): string {
  if (e instanceof ApiError) {
    const f = e.errors ? Object.values(e.errors)[0]?.[0] : undefined;
    return f ?? e.message;
  }
  return e instanceof Error ? e.message : 'Terjadi kesalahan.';
}

/** Semua pesan galat validasi (tanpa pengulangan), untuk formulir yang panjang. */
export function daftarGalat(e: unknown): string[] {
  if (e instanceof ApiError && e.errors) {
    const semua = Object.values(e.errors).flat();
    return Array.from(new Set(semua));
  }
  return [pesanGalat(e)];
}