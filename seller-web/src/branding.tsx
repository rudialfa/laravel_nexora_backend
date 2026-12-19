import { useEffect, useState } from 'react';

export type Merek = {
  name: string;
  logo: string | null;
  colors: { primary: string; secondary: string; neutral: string; border: string; error: string };
};

const KUNCI = 'nexora_merek_v1';
const BASE: string = (import.meta.env.VITE_API_URL as string | undefined) ?? '/api/v1';
const BAWAAN_NAMA = 'Nexora';
let sekarang: Merek | null = null;
let judulAsli: string | null = null;

const HEX = /^#[0-9a-fA-F]{6}$/;

function rgb(h: string): [number, number, number] {
  return [parseInt(h.slice(1, 3), 16), parseInt(h.slice(3, 5), 16), parseInt(h.slice(5, 7), 16)];
}

function ke(h: number, s: number, l: number): string {
  const a = s * Math.min(l, 1 - l);
  const f = (n: number) => {
    const k = (n + h / 30) % 12;
    const c = l - a * Math.max(-1, Math.min(k - 3, Math.min(9 - k, 1)));
    return Math.round(c * 255).toString(16).padStart(2, '0');
  };
  return '#' + f(0) + f(8) + f(4);
}

function hsl(hex: string): [number, number, number] {
  const [r0, g0, b0] = rgb(hex).map((v) => v / 255) as [number, number, number];
  const mx = Math.max(r0, g0, b0);
  const mn = Math.min(r0, g0, b0);
  const l = (mx + mn) / 2;
  const d = mx - mn;
  if (d === 0) return [0, 0, l];
  const s = d / (1 - Math.abs(2 * l - 1));
  let h = mx === r0 ? ((g0 - b0) / d) % 6 : mx === g0 ? (b0 - r0) / d + 2 : (r0 - g0) / d + 4;
  h *= 60;
  if (h < 0) h += 360;
  return [h, s, l];
}

function terang(hex: string): number {
  const [r, g, b] = rgb(hex).map((v) => {
    const c = v / 255;
    return c <= 0.03928 ? c / 12.92 : Math.pow((c + 0.055) / 1.055, 2.4);
  }) as [number, number, number];
  return 0.2126 * r + 0.7152 * g + 0.0722 * b;
}

function bacaMerek(d: unknown): Merek | null {
  if (typeof d !== 'object' || d === null) return null;
  const o = d as { app?: { name?: unknown }; branding?: { logo_url?: unknown; colors?: Record<string, unknown> } };
  const w = o.branding?.colors ?? {};
  const c = (k: string): string => (typeof w[k] === 'string' && HEX.test(w[k] as string) ? (w[k] as string) : '');
  if (c('primary') === '') return null;
  return {
    name: typeof o.app?.name === 'string' && o.app.name.trim() !== '' ? o.app.name.trim() : BAWAAN_NAMA,
    logo: typeof o.branding?.logo_url === 'string' && o.branding.logo_url !== '' ? o.branding.logo_url : null,
    colors: { primary: c('primary'), secondary: c('secondary'), neutral: c('neutral'), border: c('border'), error: c('error') },
  };
}

function terapkan(m: Merek): void {
  sekarang = m;
  const root = document.documentElement.style;
  const p = m.colors.primary;
  const [h, s, l] = hsl(p);
  const gelap = ke(h, s, Math.max(0.12, l * 0.75));
  const sisi = ke(h, Math.min(s, 0.55), 0.14);
  const set = (k: string, v: string) => v && root.setProperty(k, v);
  // admin
  set('--primary', p);
  set('--muted', m.colors.neutral);
  set('--line', m.colors.border);
  set('--red', m.colors.error);
  // seller dan pelanggan
  set('--pri', p);
  set('--pri-d', gelap);
  set('--mut', m.colors.neutral);
  set('--bad', m.colors.error);
  set('--info', m.colors.secondary);
  set('--secondary', m.colors.secondary);
  set('--pri-on', terang(p) > 0.5 ? '#111827' : '#ffffff');
  set('--pri-lembut', ke(h, Math.min(s, 0.6), 0.94));
  set('--side', sisi);
  set('--side-tx', ke(h, Math.min(s, 0.4), 0.9));
  set('--side-mut', ke(h, Math.min(s, 0.3), 0.7));
  set('--side-mut2', ke(h, Math.min(s, 0.3), 0.6));

  document.querySelector('meta[name="theme-color"]')?.setAttribute('content', p);

  if (m.logo) {
    let ln = document.querySelector<HTMLLinkElement>('link[rel="icon"]');
    if (!ln) {
      ln = document.createElement('link');
      ln.rel = 'icon';
      document.head.appendChild(ln);
    }
    ln.type = 'image/png';
    ln.href = m.logo;
  }

  if (judulAsli === null) judulAsli = document.title;
  if (m.name !== BAWAAN_NAMA) document.title = document.title.split(BAWAAN_NAMA).join(m.name);
  window.dispatchEvent(new Event('nexora-merek'));
}

/** Panggil sekali sebelum render: pakai merek tersimpan agar tidak berkedip, lalu segarkan dari server. */
export function mulaiMerek(): void {
  try {
    const t = localStorage.getItem(KUNCI);
    const m = t ? bacaMerek({ app: { name: JSON.parse(t).name }, branding: { logo_url: JSON.parse(t).logo, colors: JSON.parse(t).colors } }) : null;
    if (m) terapkan(m);
  } catch {
    /* abaikan */
  }
  fetch(BASE + '/app-config', { headers: { Accept: 'application/json' }, cache: 'no-store' })
    .then((r) => (r.ok ? r.json() : null))
    .then((j) => {
      const m = bacaMerek(j?.data);
      if (!m) return;
      terapkan(m);
      try {
        localStorage.setItem(KUNCI, JSON.stringify(m));
      } catch {
        /* abaikan */
      }
    })
    .catch(() => undefined);
}

export function namaMerek(): string {
  return sekarang?.name ?? BAWAAN_NAMA;
}

export function useMerek(): Merek | null {
  const [m, setM] = useState<Merek | null>(sekarang);
  useEffect(() => {
    const f = () => setM(sekarang);
    window.addEventListener('nexora-merek', f);
    f();
    return () => window.removeEventListener('nexora-merek', f);
  }, []);
  return m;
}

/** Logo (jika ada) diikuti nama merek dan akhiran, misalnya "Admin". */
export function LogoMerek({ akhiran, tinggi = 28 }: { akhiran?: string; tinggi?: number }) {
  const m = useMerek();
  const nama = (m?.name ?? BAWAAN_NAMA) + (akhiran ? ' ' + akhiran : '');
  return (
    <span style={{ display: 'inline-flex', alignItems: 'center', gap: 8 }}>
      {m?.logo && <img src={m.logo} alt="" style={{ height: tinggi, width: 'auto', maxWidth: 120, objectFit: 'contain', borderRadius: 4 }} />}
      <span>{nama}</span>
    </span>
  );
}
