import { useEffect, useState, type ChangeEvent, type FormEvent } from 'react';
import { request } from '../api';
import { daftarGalat, pesanGalat } from '../errors';
import { useFetch } from '../hooks';
import { ErrorBox, ErrorList, Field, Loading, PageTitle } from '../ui';

type Toko = {
  name: string;
  description: string | null;
  logo_url: string | null;
  banner_url: string | null;
  phone: string;
  province: string;
  city: string;
  district: string;
  village: string | null;
  postal_code: string;
  street: string;
  timezone: string;
  status: string;
  is_open: boolean;
  closed_note: string | null;
};

const MAKS: Record<string, number> = { logo: 2 * 1024 * 1024, banner: 4 * 1024 * 1024 };

export default function StoreProfile() {
  const [tick, setTick] = useState(0);
  const { data: t, loading, error } = useFetch<Toko>('/seller/store', tick);
  const [f, setF] = useState<Toko | null>(null);
  const [busy, setBusy] = useState(false);
  const [galat, setGalat] = useState<string[]>([]);
  const [info, setInfo] = useState<string | null>(null);
  const [gambarGalat, setGambarGalat] = useState<string | null>(null);
  const [mengunggah, setMengunggah] = useState<string | null>(null);

  useEffect(() => {
    if (t) setF(t);
  }, [t]);

  if (loading && !t) return <Loading />;
  if (error) return <ErrorBox message={error} onRetry={() => setTick((x) => x + 1)} />;
  if (!t || !f) return null;

  const set = <K extends keyof Toko>(k: K, v: Toko[K]) => setF((x) => (x ? { ...x, [k]: v } : x));
  const aktif = t.status === 'active';

  async function simpan(e: FormEvent) {
    e.preventDefault();
    if (!f) return;
    setBusy(true);
    setGalat([]);
    setInfo(null);
    try {
      await request('PATCH', '/seller/store', {
        body: {
          name: f.name.trim(),
          description: (f.description ?? '').trim() === '' ? null : (f.description ?? '').trim(),
          phone: f.phone.trim(),
          province: f.province.trim(),
          city: f.city.trim(),
          district: f.district.trim(),
          village: (f.village ?? '').trim() === '' ? null : (f.village ?? '').trim(),
          postal_code: f.postal_code.trim(),
          street: f.street.trim(),
          timezone: f.timezone,
          is_open: f.is_open,
          closed_note: f.is_open || (f.closed_note ?? '').trim() === '' ? null : (f.closed_note ?? '').trim(),
        },
      });
      setInfo('Profil toko disimpan.');
      setTick((x) => x + 1);
    } catch (err) {
      setGalat(daftarGalat(err));
    } finally {
      setBusy(false);
    }
  }

  async function unggah(jenis: 'logo' | 'banner', e: ChangeEvent<HTMLInputElement>) {
    const berkas = e.target.files?.[0];
    e.target.value = '';
    if (!berkas) return;
    setGambarGalat(null);
    if (!['image/jpeg', 'image/png', 'image/webp'].includes(berkas.type)) {
      setGambarGalat('Gambar harus berformat JPG, PNG, atau WEBP.');
      return;
    }
    if (berkas.size > MAKS[jenis]) {
      setGambarGalat(jenis === 'logo' ? 'Ukuran logo maksimal 2 MB.' : 'Ukuran banner maksimal 4 MB.');
      return;
    }
    setMengunggah(jenis);
    try {
      const form = new FormData();
      form.append('image', berkas);
      await request('POST', '/seller/store/images/' + jenis, { form });
      setTick((x) => x + 1);
    } catch (err) {
      setGambarGalat(pesanGalat(err));
    } finally {
      setMengunggah(null);
    }
  }

  return (
    <div>
      <PageTitle title="Profil toko" />
      {!aktif && <div className="error-box">Toko sedang tidak aktif ({t.status}), perubahan tidak bisa disimpan.</div>}

      <div className="card pad stack">
        <h2>Logo dan banner</h2>
        {gambarGalat && <ErrorBox message={gambarGalat} />}
        <div className="row" style={{ alignItems: 'flex-start', gap: 24 }}>
          <div className="stack">
            {t.logo_url ? <img className="logo-toko" src={t.logo_url} alt="Logo toko" /> : <div className="logo-toko kosong" />}
            <label className={'btn' + (mengunggah ? ' disabled' : '')}>
              {mengunggah === 'logo' ? 'Mengunggah...' : 'Ganti logo'}
              <input type="file" accept="image/jpeg,image/png,image/webp" hidden disabled={!!mengunggah || !aktif} onChange={(e) => void unggah('logo', e)} />
            </label>
            <small className="muted">Maks 2 MB</small>
          </div>
          <div className="stack" style={{ flex: 1, minWidth: 220 }}>
            {t.banner_url ? <img className="banner-toko" src={t.banner_url} alt="Banner toko" /> : <div className="banner-toko kosong" />}
            <label className={'btn' + (mengunggah ? ' disabled' : '')}>
              {mengunggah === 'banner' ? 'Mengunggah...' : 'Ganti banner'}
              <input type="file" accept="image/jpeg,image/png,image/webp" hidden disabled={!!mengunggah || !aktif} onChange={(e) => void unggah('banner', e)} />
            </label>
            <small className="muted">Maks 4 MB</small>
          </div>
        </div>
      </div>

      <form className="card pad stack" onSubmit={simpan}>
        <h2>Data toko</h2>
        <div className="form-grid">
          <Field label="Nama toko">
            <input value={f.name} onChange={(e) => set('name', e.target.value)} minLength={3} maxLength={100} required />
          </Field>
          <Field label="Nomor telepon">
            <input inputMode="tel" value={f.phone} onChange={(e) => set('phone', e.target.value)} required />
          </Field>
          <Field label="Zona waktu">
            <select value={f.timezone} onChange={(e) => set('timezone', e.target.value)}>
              <option value="Asia/Jakarta">WIB (Asia/Jakarta)</option>
              <option value="Asia/Makassar">WITA (Asia/Makassar)</option>
              <option value="Asia/Jayapura">WIT (Asia/Jayapura)</option>
            </select>
          </Field>
        </div>
        <Field label="Deskripsi">
          <textarea rows={3} value={f.description ?? ''} onChange={(e) => set('description', e.target.value)} maxLength={2000} />
        </Field>
        <div className="form-grid">
          <Field label="Provinsi">
            <input value={f.province} onChange={(e) => set('province', e.target.value)} required />
          </Field>
          <Field label="Kota/kabupaten">
            <input value={f.city} onChange={(e) => set('city', e.target.value)} required />
          </Field>
          <Field label="Kecamatan">
            <input value={f.district} onChange={(e) => set('district', e.target.value)} required />
          </Field>
          <Field label="Kelurahan/desa">
            <input value={f.village ?? ''} onChange={(e) => set('village', e.target.value)} />
          </Field>
          <Field label="Kode pos">
            <input inputMode="numeric" value={f.postal_code} onChange={(e) => set('postal_code', e.target.value.replace(/\D/g, '').slice(0, 5))} required />
          </Field>
        </div>
        <Field label="Alamat lengkap">
          <textarea rows={2} value={f.street} onChange={(e) => set('street', e.target.value)} minLength={5} maxLength={500} required />
        </Field>
        <label className="check">
          <input type="checkbox" checked={f.is_open} onChange={(e) => set('is_open', e.target.checked)} />
          Toko buka (menerima pesanan)
        </label>
        {!f.is_open && (
          <Field label="Keterangan tutup (opsional)">
            <input value={f.closed_note ?? ''} onChange={(e) => set('closed_note', e.target.value)} maxLength={255} />
          </Field>
        )}
        <ErrorList items={galat} />
        {info && <div className="info-box">{info}</div>}
        <div className="actions">
          <button className="btn primary" type="submit" disabled={busy || !aktif}>
            {busy ? 'Menyimpan...' : 'Simpan perubahan'}
          </button>
        </div>
        <p className="muted">Jam operasional, kurir, dan rekening bank menyusul di pembaruan berikutnya.</p>
      </form>
    </div>
  );
}