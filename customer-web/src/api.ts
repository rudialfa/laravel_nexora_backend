export type Meta = { current_page: number; per_page: number; total: number; last_page: number };
export type Page<T> = { items: T[]; meta: Meta | null };

const BASE: string = (import.meta.env.VITE_API_URL as string | undefined) ?? '/api/v1';
const KEY = 'nexora_customer_token';

export const tokenStore = {
  get(): string | null {
    try {
      return localStorage.getItem(KEY);
    } catch {
      return null;
    }
  },
  set(t: string): void {
    try {
      localStorage.setItem(KEY, t);
    } catch {
      /* abaikan */
    }
  },
  clear(): void {
    try {
      localStorage.removeItem(KEY);
    } catch {
      /* abaikan */
    }
  },
};

export class ApiError extends Error {
  status: number;
  errors?: Record<string, string[]>;
  constructor(message: string, status: number, errors?: Record<string, string[]>) {
    super(message);
    this.status = status;
    this.errors = errors;
  }
}

type Query = Record<string, string | number | boolean | null | undefined>;
type Options = { query?: Query; body?: unknown; form?: FormData };

function buildUrl(path: string, query?: Query): string {
  const u = new URL(BASE.replace(/\/$/, '') + path, window.location.origin);
  for (const [k, v] of Object.entries(query ?? {})) {
    if (v === undefined || v === null || v === '') continue;
    u.searchParams.set(k, typeof v === 'boolean' ? (v ? '1' : '0') : String(v));
  }
  return u.toString();
}

// eslint-disable-next-line @typescript-eslint/no-explicit-any
export async function request(method: string, path: string, opt: Options = {}): Promise<any> {
  const headers: Record<string, string> = { Accept: 'application/json' };
  const t = tokenStore.get();
  if (t) headers.Authorization = 'Bearer ' + t;

  let body: BodyInit | undefined;
  if (opt.form) {
    body = opt.form;
  } else if (opt.body !== undefined) {
    headers['Content-Type'] = 'application/json';
    body = JSON.stringify(opt.body);
  }

  let res: Response;
  try {
    res = await fetch(buildUrl(path, opt.query), { method, headers, body });
  } catch {
    throw new ApiError('Tidak dapat terhubung ke server. Periksa sambungan internet Anda.', 0);
  }

  // eslint-disable-next-line @typescript-eslint/no-explicit-any
  let json: any = null;
  try {
    json = await res.json();
  } catch {
    json = null;
  }

  if (!res.ok || (json && json.success === false)) {
    if (res.status === 401 && t) {
      tokenStore.clear();
      window.dispatchEvent(new Event('nexora-customer-unauthorized'));
    }
    throw new ApiError(json?.message ?? 'Terjadi kesalahan (' + res.status + ').', res.status, json?.errors);
  }
  return json;
}

/** Menyeragamkan dua bentuk daftar: data berupa array (meta di luar) atau data.items. */
// eslint-disable-next-line @typescript-eslint/no-explicit-any
export function toPage<T>(json: any): Page<T> {
  const d = json?.data;
  if (Array.isArray(d)) return { items: d as T[], meta: json.meta ?? null };
  if (d && Array.isArray(d.items)) return { items: d.items as T[], meta: d.meta ?? json.meta ?? null };
  return { items: [], meta: null };
}

/** Mengunduh berkas (misalnya CSV) dengan token, lalu menyimpannya lewat browser. */
export async function unduh(path: string, query: Query, namaBerkas: string): Promise<void> {
  const headers: Record<string, string> = {};
  const t = tokenStore.get();
  if (t) headers.Authorization = 'Bearer ' + t;
  let res: Response;
  try {
    res = await fetch(buildUrl(path, query), { headers });
  } catch {
    throw new ApiError('Tidak dapat terhubung ke server.', 0);
  }
  if (!res.ok) {
    let pesan = 'Gagal mengunduh (' + res.status + ').';
    try {
      const j = await res.json();
      pesan = (j?.errors && Object.values(j.errors as Record<string, string[]>)[0]?.[0]) || j?.message || pesan;
    } catch {
      /* abaikan */
    }
    throw new ApiError(pesan, res.status);
  }
  const url = URL.createObjectURL(await res.blob());
  const a = document.createElement('a');
  a.href = url;
  a.download = namaBerkas;
  document.body.appendChild(a);
  a.click();
  a.remove();
  setTimeout(() => URL.revokeObjectURL(url), 2000);
}

/** Mengambil gambar yang butuh token (foto chat). Hanya jalur di server yang sama yang dipakai. */
export async function ambilBlob(urlAtauJalur: string): Promise<Blob> {
  const u = new URL(urlAtauJalur, window.location.origin);
  const headers: Record<string, string> = {};
  const t = tokenStore.get();
  if (t) headers.Authorization = 'Bearer ' + t;
  const res = await fetch(u.pathname + u.search, { headers });
  if (!res.ok) throw new ApiError('Gambar tidak dapat dimuat.', res.status);
  return res.blob();
}