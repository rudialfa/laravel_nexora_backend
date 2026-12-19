import { useCallback, useEffect, useRef, useState } from 'react';
import { request } from './api';
import { pesanGalat } from './errors';
import { useDebounced } from './hooks';

export type HasilTitik = {
  lat: number;
  lng: number;
  alamat: string;
  jalan: string;
  provinsi: string;
  kota: string;
  kecamatan: string;
  kelurahan: string;
  kodepos: string;
  area: { id: string; name?: string | null; province?: string | null; city?: string | null; district?: string | null; postal_code?: string | null } | null;
};

type Tempat = { label: string; lat: number; lng: number };
type Konfig = { aktif: boolean; browser_key: string | null };

// eslint-disable-next-line @typescript-eslint/no-explicit-any
type Gmaps = any;

let janji: Promise<Gmaps> | null = null;

function muatGoogle(kunci: string): Promise<Gmaps> {
  const w = window as unknown as { google?: { maps?: unknown } };
  if (w.google?.maps) return Promise.resolve(w.google);
  if (janji) return janji;
  janji = new Promise((ok, gagal) => {
    const s = document.createElement('script');
    s.src = 'https://maps.googleapis.com/maps/api/js?key=' + encodeURIComponent(kunci) + '&language=id&region=ID';
    s.async = true;
    s.onload = () => ok((window as unknown as { google: Gmaps }).google);
    s.onerror = () => {
      janji = null;
      gagal(new Error('Peta gagal dimuat.'));
    };
    document.head.appendChild(s);
  });
  return janji;
}

const JAKARTA = { lat: -6.2088, lng: 106.8456 };

export function PetaPilih({ awal, onPilih }: { awal: { lat: number; lng: number } | null; onPilih: (h: HasilTitik) => void }) {
  const [aktif, setAktif] = useState<boolean | null>(null);
  const [err, setErr] = useState<string | null>(null);
  const [memuat, setMemuat] = useState(false);
  const [q, setQ] = useState('');
  const kata = useDebounced(q.trim(), 600);
  const [hasil, setHasil] = useState<Tempat[]>([]);
  const wadah = useRef<HTMLDivElement | null>(null);
  const peta = useRef<Gmaps>(null);
  const pin = useRef<Gmaps>(null);
  const timer = useRef<number | undefined>(undefined);
  const onPilihRef = useRef(onPilih);
  onPilihRef.current = onPilih;

  const ambil = useCallback((lat: number, lng: number) => {
    window.clearTimeout(timer.current);
    timer.current = window.setTimeout(() => {
      setMemuat(true);
      setErr(null);
      request('GET', '/maps/titik', { query: { lat: lat.toFixed(7), lng: lng.toFixed(7) } })
        .then((j) => onPilihRef.current({ ...(j.data as Omit<HasilTitik, 'lat' | 'lng'>), lat, lng }))
        .catch((e) => setErr(pesanGalat(e)))
        .finally(() => setMemuat(false));
    }, 500);
  }, []);

  const taruh = useCallback(
    (lat: number, lng: number, ambilAlamat: boolean) => {
      if (!peta.current || !pin.current) return;
      pin.current.setPosition({ lat, lng });
      peta.current.panTo({ lat, lng });
      if (ambilAlamat) ambil(lat, lng);
    },
    [ambil],
  );

  useEffect(() => {
    let batal = false;
    request('GET', '/maps/config')
      .then(async (j) => {
        const k = j.data as Konfig;
        if (batal) return;
        if (!k.aktif || !k.browser_key) {
          setAktif(false);
          return;
        }
        const g = await muatGoogle(k.browser_key);
        if (batal || !wadah.current) return;
        const mula = awal ?? JAKARTA;
        peta.current = new g.maps.Map(wadah.current, {
          center: mula,
          zoom: awal ? 17 : 12,
          disableDefaultUI: true,
          zoomControl: true,
          gestureHandling: 'greedy',
        });
        pin.current = new g.maps.Marker({ position: mula, map: peta.current, draggable: true });
        pin.current.addListener('dragend', () => {
          const p = pin.current.getPosition();
          ambil(p.lat(), p.lng());
        });
        peta.current.addListener('click', (e: { latLng: { lat: () => number; lng: () => number } }) => taruh(e.latLng.lat(), e.latLng.lng(), true));
        setAktif(true);
      })
      .catch((e) => {
        if (!batal) {
          setErr(pesanGalat(e));
          setAktif(false);
        }
      });
    return () => {
      batal = true;
      window.clearTimeout(timer.current);
    };
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, []);

  useEffect(() => {
    if (kata.length < 3 || !aktif) {
      setHasil([]);
      return;
    }
    let batal = false;
    request('GET', '/maps/cari', { query: { q: kata } })
      .then((j) => {
        if (!batal) setHasil(Array.isArray(j.data) ? (j.data as Tempat[]) : []);
      })
      .catch(() => {
        if (!batal) setHasil([]);
      });
    return () => {
      batal = true;
    };
  }, [kata, aktif]);

  const lokasiSaya = () => {
    if (!navigator.geolocation) {
      setErr('Peramban ini tidak mendukung lokasi.');
      return;
    }
    navigator.geolocation.getCurrentPosition(
      (p) => {
        peta.current?.setZoom(17);
        taruh(p.coords.latitude, p.coords.longitude, true);
      },
      () => setErr('Lokasi tidak bisa diambil. Izinkan akses lokasi di peramban, atau cari manual.'),
      { enableHighAccuracy: true, timeout: 10000 },
    );
  };

  if (aktif === false) return err ? <div className="galat-teks">{err}</div> : null;

  return (
    <div className="stack">
      <div className="peta-cari">
        <input value={q} onChange={(e) => setQ(e.target.value)} placeholder="Cari nama tempat atau jalan di peta" />
        <button type="button" className="btn" onClick={lokasiSaya}>
          Lokasi saya
        </button>
      </div>
      {hasil.length > 0 && (
        <ul className="area-daftar">
          {hasil.map((t, i) => (
            <li key={i}>
              <button
                type="button"
                className="btn sm"
                onClick={() => {
                  peta.current?.setZoom(17);
                  taruh(t.lat, t.lng, true);
                  setQ('');
                  setHasil([]);
                }}
              >
                {t.label}
              </button>
            </li>
          ))}
        </ul>
      )}
      <div ref={wadah} className="peta-kotak">
        {aktif === null && <div className="muted" style={{ padding: 12 }}>Memuat peta...</div>}
      </div>
      <div className="muted">{memuat ? 'Mengambil alamat dari titik...' : 'Geser pin atau ketuk peta untuk menentukan lokasi pengiriman.'}</div>
      {err && <div className="galat-teks">{err}</div>}
    </div>
  );
}
