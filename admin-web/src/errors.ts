import { ApiError } from './api';

/** Pesan galat yang ramah: utamakan pesan validasi per kolom bila ada. */
export function pesanGalat(e: unknown): string {
  if (e instanceof ApiError) {
    const f = e.errors ? Object.values(e.errors)[0]?.[0] : undefined;
    return f ?? e.message;
  }
  return e instanceof Error ? e.message : 'Terjadi kesalahan.';
}