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
  operating_hours?: { day_of_week: number; is_closed: boolean; open_time: string | null; close_time: string | null }[];
  couriers?: { code: string; is_active: boolean }[];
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
      </form>
      <JamBuka awal={t.operating_hours ?? []} aktif={aktif} onSaved={() => setTick((x) => x + 1)} />
      <Kurir awal={t.couriers ?? []} aktif={aktif} onSaved={() => setTick((x) => x + 1)} />
    </div>
  );
}

const HARI = ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu'];

type Jam = { day_of_week: number; is_closed: boolean; open_time: string; close_time: string };

function JamBuka({ awal, aktif, onSaved }: { awal: NonNullable<Toko['operating_hours']>; aktif: boolean; onSaved: () => void }) {
  const [jam, setJam] = useState<Jam[]>(() =>
    HARI.map((_, i) => {
      const a = awal.find((x) => x.day_of_week === i + 1);
      return { day_of_week: i + 1, is_closed: a ? a.is_closed : false, open_time: a?.open_time ?? '08:00', close_time: a?.close_time ?? '17:00' };
    }),
  );
  const [busy, setBusy] = useState(false);
  const [galat, setGalat] = useState<string[]>([]);
  const [info, setInfo] = useState<string | null>(null);
  const ubah = (i: number, p: Partial<Jam>) => setJam((x) => x.map((j, k) => (k === i ? { ...j, ...p } : j)));

  async function simpan() {
    setBusy(true);
    setGalat([]);
    setInfo(null);
    try {
      await request('PUT', '/seller/store/operating-hours', {
        body: {
          hours: jam.map((j) => ({
            day_of_week: j.day_of_week,
            is_closed: j.is_closed,
            open_time: j.is_closed ? null : j.open_time,
            close_time: j.is_closed ? null : j.close_time,
          })),
        },
      });
      setInfo('Jam operasional disimpan.');
      onSaved();
    } catch (err) {
      setGalat(daftarGalat(err));
    } finally {
      setBusy(false);
    }
  }

  return (
    <div className="card pad stack">
      <h2>Jam operasional</h2>
      {jam.map((j, i) => (
        <div key={j.day_of_week} className="row">
          <span style={{ width: 70 }}>{HARI[i]}</span>
          <label className="check">
            <input type="checkbox" checked={!j.is_closed} onChange={(e) => ubah(i, { is_closed: !e.target.checked })} /> Buka
          </label>
          {!j.is_closed && (
            <>
              <input type="time" style={{ width: 130 }} value={j.open_time} onChange={(e) => ubah(i, { open_time: e.target.value })} />
              <span>sampai</span>
              <input type="time" style={{ width: 130 }} value={j.close_time} onChange={(e) => ubah(i, { close_time: e.target.value })} />
            </>
          )}
        </div>
      ))}
      <ErrorList items={galat} />
      {info && <div className="info-box">{info}</div>}
      <div className="actions">
        <button className="btn primary" disabled={busy || !aktif} onClick={() => void simpan()}>
          {busy ? 'Menyimpan...' : 'Simpan jam operasional'}
        </button>
      </div>
    </div>
  );
}

const KURIR_UMUM = ['jne', 'jnt', 'sicepat', 'anteraja', 'pos', 'tiki', 'ninja', 'lion', 'idexpress', 'gojek', 'grab'];

function Kurir({ awal, aktif, onSaved }: { awal: NonNullable<Toko['couriers']>; aktif: boolean; onSaved: () => void }) {
  const [daftar, setDaftar] = useState(awal);
  const [baru, setBaru] = useState('');
  const [busy, setBusy] = useState(false);
  const [galat, setGalat] = useState<string[]>([]);
  const [info, setInfo] = useState<string | null>(null);

  function tambah() {
    const kode = baru.trim().toLowerCase();
    if (kode === '' || daftar.some((k) => k.code === kode)) return;
    setDaftar((x) => [...x, { code: kode, is_active: true }]);
    setBaru('');
  }

  async function simpan() {
    setBusy(true);
    setGalat([]);
    setInfo(null);
    try {
      await request('PUT', '/seller/store/couriers', { body: { couriers: daftar.map((k) => ({ code: k.code, is_active: k.is_active })) } });
      setInfo('Pengaturan kurir disimpan.');
      onSaved();
    } catch (err) {
      setGalat(daftarGalat(err));
    } finally {
      setBusy(false);
    }
  }

  return (
    <div className="card pad stack">
      <h2>Kurir pengiriman</h2>
      {daftar.length === 0 && <p className="muted">Belum ada kurir. Tambahkan minimal satu agar pembeli bisa memilih pengiriman.</p>}
      {daftar.map((k) => (
        <div key={k.code} className="row between">
          <label className="check">
            <input
              type="checkbox"
              checked={k.is_active}
              onChange={(e) => setDaftar((x) => x.map((y) => (y.code === k.code ? { ...y, is_active: e.target.checked } : y)))}
            />
            <b>{k.code.toUpperCase()}</b>
          </label>
          <button className="btn sm danger" onClick={() => setDaftar((x) => x.filter((y) => y.code !== k.code))}>
            Hapus
          </button>
        </div>
      ))}
      <div className="row">
        <input style={{ maxWidth: 220 }} list="kurir-umum" placeholder="Kode kurir, mis. jne" value={baru} onChange={(e) => setBaru(e.target.value)} />
        <datalist id="kurir-umum">
          {KURIR_UMUM.map((k) => (
            <option key={k} value={k} />
          ))}
        </datalist>
        <button className="btn" onClick={tambah}>
          Tambah kurir
        </button>
      </div>
      <ErrorList items={galat} />
      {info && <div className="info-box">{info}</div>}
      <div className="actions">
        <button className="btn primary" disabled={busy || !aktif} onClick={() => void simpan()}>
          {busy ? 'Menyimpan...' : 'Simpan kurir'}
        </button>
      </div>
    </div>
  );
}