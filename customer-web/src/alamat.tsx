import { useEffect, useRef, useState, type FormEvent } from 'react';
import { request } from './api';
import { daftarGalat, pesanGalat } from './errors';
import { useDebounced } from './hooks';
import { ErrorBox, ErrorList, Field, Modal } from './ui';
import { PetaPilih, type HasilTitik } from './peta';
import type { Alamat } from './types';

type Area = { id: string; label: string; provinsi: string; kota: string; kecamatan: string; kodepos: string };

function bacaArea(a: Record<string, unknown>): Area {
  const s = (k: string): string => (typeof a[k] === 'string' ? (a[k] as string) : typeof a[k] === 'number' ? String(a[k]) : '');
  return {
    id: s('id') || s('area_id'),
    label: s('name') || s('label') || s('full_name') || [s('district'), s('city'), s('province')].filter(Boolean).join(', '),
    provinsi: s('administrative_division_level_1_name') || s('province'),
    kota: s('administrative_division_level_2_name') || s('city'),
    kecamatan: s('administrative_division_level_3_name') || s('district'),
    kodepos: s('postal_code') || s('postal'),
  };
}

function CariArea({ onPilih }: { onPilih: (a: Area) => void }) {
  const [q, setQ] = useState('');
  const kata = useDebounced(q.trim(), 500);
  const [hasil, setHasil] = useState<Area[]>([]);
  const [memuat, setMemuat] = useState(false);
  const [err, setErr] = useState<string | null>(null);

  useEffect(() => {
    if (kata.length < 3) {
      setHasil([]);
      return;
    }
    let batal = false;
    setMemuat(true);
    setErr(null);
    request('GET', '/shipping/areas', { query: { q: kata } })
      .then((j) => {
        if (batal) return;
        const d = j.data;
        const daftar: unknown[] = Array.isArray(d) ? d : Array.isArray(d?.areas) ? d.areas : [];
        setHasil(daftar.map((x) => bacaArea(x as Record<string, unknown>)).filter((a) => a.id !== ''));
      })
      .catch((e) => {
        if (!batal) setErr(pesanGalat(e));
      })
      .finally(() => {
        if (!batal) setMemuat(false);
      });
    return () => {
      batal = true;
    };
  }, [kata]);

  return (
    <div className="stack">
      <Field label="Cari kecamatan / kelurahan / kode pos" hint="Ketik minimal 3 huruf, lalu pilih dari hasil. Ini dipakai untuk menghitung ongkos kirim.">
        <input value={q} onChange={(e) => setQ(e.target.value)} placeholder="Contoh: Cengkareng" />
      </Field>
      {err && <ErrorBox message={err} />}
      {memuat && <div className="muted">Mencari...</div>}
      {hasil.length > 0 && (
        <ul className="area-daftar">
          {hasil.map((a) => (
            <li key={a.id}>
              <button
                type="button"
                className="btn sm"
                onClick={() => {
                  onPilih(a);
                  setQ('');
                  setHasil([]);
                }}
              >
                {a.label}
              </button>
            </li>
          ))}
        </ul>
      )}
    </div>
  );
}

export function AlamatForm({ awal, onSimpan, onTutup }: { awal: Alamat | null; onSimpan: (a: Alamat) => void; onTutup: () => void }) {
  const [f, setF] = useState({
    label: awal?.label ?? 'Rumah',
    recipient_name: awal?.recipient_name ?? '',
    phone: awal?.phone ?? '',
    province: awal?.province ?? '',
    city: awal?.city ?? '',
    district: awal?.district ?? '',
    village: awal?.village ?? '',
    postal_code: awal?.postal_code ?? '',
    street: awal?.street ?? '',
    biteship_area_id: awal?.biteship_area_id ?? '',
    is_default: awal?.is_default ?? false,
  });
  const [koordinat, setKoordinat] = useState<{ lat: number; lng: number } | null>(
    awal && awal.latitude != null && awal.longitude != null ? { lat: awal.latitude, lng: awal.longitude } : null,
  );
  const [infoPeta, setInfoPeta] = useState<string | null>(null);
  const [areaLabel, setAreaLabel] = useState(awal?.biteship_area_id ? 'Area tersimpan (cari lagi untuk mengganti)' : '');
  const [busy, setBusy] = useState(false);
  const [errs, setErrs] = useState<string[]>([]);

  const ultimaJalan = useRef('');
  const ubah = (k: keyof typeof f, v: string | boolean) => setF((s) => ({ ...s, [k]: v }));

  const pilihArea = (a: Area) => {
    setAreaLabel(a.label);
    setF((s) => ({
      ...s,
      biteship_area_id: a.id,
      province: a.provinsi || s.province,
      city: a.kota || s.city,
      district: a.kecamatan || s.district,
      postal_code: a.kodepos || s.postal_code,
    }));
  };

  const pilihTitik = (h: HasilTitik) => {
    setKoordinat({ lat: h.lat, lng: h.lng });
    setF((s) => ({
      ...s,
      province: h.area?.province || h.provinsi || s.province,
      city: h.area?.city || h.kota || s.city,
      district: h.area?.district || h.kecamatan || s.district,
      village: h.kelurahan || s.village,
      postal_code: h.area?.postal_code || h.kodepos || s.postal_code,
      street: s.street.trim() === '' || s.street === ultimaJalan.current ? h.jalan || h.alamat || s.street : s.street,
      biteship_area_id: h.area ? h.area.id : '',
    }));
    ultimaJalan.current = h.jalan || h.alamat;
    if (h.area) {
      setAreaLabel(h.area.name || [h.area.district, h.area.city].filter(Boolean).join(', '));
      setInfoPeta(null);
    } else {
      setAreaLabel('');
      setInfoPeta('Area pengiriman belum cocok otomatis. Cari kecamatan di kolom pencarian di bawah peta.');
    }
  };

  const kirim = async (e: FormEvent) => {
    e.preventDefault();
    setErrs([]);
    if (f.biteship_area_id === '') {
      setErrs(['Pilih area pengiriman dari hasil pencarian terlebih dahulu.']);
      return;
    }
    setBusy(true);
    try {
      const body = { ...f, latitude: koordinat?.lat ?? null, longitude: koordinat?.lng ?? null, village: f.village.trim() === '' ? null : f.village.trim() };
      const j = awal ? await request('PATCH', '/addresses/' + awal.id, { body }) : await request('POST', '/addresses', { body });
      onSimpan(j.data as Alamat);
    } catch (x) {
      setErrs(daftarGalat(x));
    } finally {
      setBusy(false);
    }
  };

  return (
    <Modal title={awal ? 'Ubah alamat' : 'Tambah alamat'} onClose={onTutup} wide>
      <form className="stack" onSubmit={kirim}>
        <ErrorList items={errs} />
        <PetaPilih awal={koordinat} onPilih={pilihTitik} />
        {infoPeta && <div className="galat-teks">{infoPeta}</div>}
        <CariArea onPilih={pilihArea} />
        {areaLabel && <div className="ok-box">Area dipilih: {areaLabel}</div>}
        <div className="form-grid">
          <Field label="Label">
            <input value={f.label} onChange={(e) => ubah('label', e.target.value)} maxLength={50} required />
          </Field>
          <Field label="Nama penerima">
            <input value={f.recipient_name} onChange={(e) => ubah('recipient_name', e.target.value)} maxLength={100} required />
          </Field>
          <Field label="Nomor HP penerima" hint="Contoh: 081234567890">
            <input value={f.phone} onChange={(e) => ubah('phone', e.target.value)} inputMode="tel" required />
          </Field>
          <Field label="Provinsi">
            <input value={f.province} onChange={(e) => ubah('province', e.target.value)} maxLength={100} required />
          </Field>
          <Field label="Kota / kabupaten">
            <input value={f.city} onChange={(e) => ubah('city', e.target.value)} maxLength={100} required />
          </Field>
          <Field label="Kecamatan">
            <input value={f.district} onChange={(e) => ubah('district', e.target.value)} maxLength={100} required />
          </Field>
          <Field label="Kelurahan (opsional)">
            <input value={f.village} onChange={(e) => ubah('village', e.target.value)} maxLength={100} />
          </Field>
          <Field label="Kode pos">
            <input value={f.postal_code} onChange={(e) => ubah('postal_code', e.target.value)} inputMode="numeric" maxLength={5} required />
          </Field>
        </div>
        <Field label="Alamat lengkap" hint="Nama jalan, nomor rumah, RT/RW, patokan.">
          <textarea value={f.street} onChange={(e) => ubah('street', e.target.value)} rows={3} maxLength={500} required />
        </Field>
        <label className="check">
          <input type="checkbox" checked={f.is_default} onChange={(e) => ubah('is_default', e.target.checked)} />
          Jadikan alamat utama
        </label>
        <div className="actions">
          <button type="button" className="btn" onClick={onTutup}>
            Batal
          </button>
          <button type="submit" className="btn primary" disabled={busy}>
            {busy ? 'Menyimpan...' : 'Simpan alamat'}
          </button>
        </div>
      </form>
    </Modal>
  );
}