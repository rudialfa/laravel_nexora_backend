import { useState, type ChangeEvent, type FormEvent } from 'react';
import { useEffect } from 'react';
import { request } from '../api';
import { useAuth } from '../auth';
import { daftarGalat } from '../errors';
import { waktu } from '../format';
import { useFetch, useJudul } from '../hooks';
import { Badge, ErrorBox, ErrorList, Field, Loading, PageTitle } from '../ui';

const labelStatusPengajuan: Record<string, string> = { pending: 'Sedang diperiksa', approved: 'Disetujui', rejected: 'Ditolak' };
const kelasStatusPengajuan: Record<string, 'ok' | 'bad' | 'warn' | 'info'> = { pending: 'warn', approved: 'ok', rejected: 'bad' };

type Pengajuan = {
  id: string;
  status: string;
  store_name: string;
  rejection_reason: string | null;
  created_at: string | null;
  reviewed_at: string | null;
};

const MAKS = 5 * 1024 * 1024;
const TIPE = ['image/jpeg', 'image/png', 'image/webp'];

type Isian = {
  store_name: string;
  description: string;
  phone: string;
  province: string;
  city: string;
  district: string;
  village: string;
  postal_code: string;
  street: string;
  id_holder_name: string;
  id_number: string;
};

const KOSONG: Isian = {
  store_name: '',
  description: '',
  phone: '',
  province: '',
  city: '',
  district: '',
  village: '',
  postal_code: '',
  street: '',
  id_holder_name: '',
  id_number: '',
};

export default function OpenStore() {
  useJudul('Buka toko');
  const { user, muatUlang } = useAuth();
  const [tick, setTick] = useState(0);
  const { data, loading, error } = useFetch<Pengajuan[]>('/store-applications', tick);
  const riwayat = data ?? [];
  const terbaru = riwayat[0];
  const sudahSeller = !!user && (user.roles.includes('seller') || user.roles.includes('seller_staff'));

  useEffect(() => {
    if (terbaru?.status === 'approved' && !sudahSeller) void muatUlang();
  }, [terbaru?.status]); // eslint-disable-line react-hooks/exhaustive-deps

  const [f, setF] = useState<Isian>(KOSONG);
  const [idFoto, setIdFoto] = useState<File | null>(null);
  const [selfie, setSelfie] = useState<File | null>(null);
  const [busy, setBusy] = useState(false);
  const [galat, setGalat] = useState<string[]>([]);
  const set = (k: keyof Isian, v: string) => setF((x) => ({ ...x, [k]: v }));

  function pilih(e: ChangeEvent<HTMLInputElement>, simpan: (f: File | null) => void) {
    const berkas = e.target.files?.[0] ?? null;
    e.target.value = '';
    if (!berkas) return;
    if (!TIPE.includes(berkas.type)) {
      setGalat(['Foto harus berformat JPG, PNG, atau WEBP.']);
      return;
    }
    if (berkas.size > MAKS) {
      setGalat(['Ukuran foto maksimal 5 MB.']);
      return;
    }
    setGalat([]);
    simpan(berkas);
  }

  async function kirim(e: FormEvent) {
    e.preventDefault();
    if (busy) return;
    if (!idFoto) {
      setGalat(['Foto identitas (KTP) wajib diunggah.']);
      return;
    }
    setBusy(true);
    setGalat([]);
    try {
      const form = new FormData();
      (Object.keys(f) as (keyof Isian)[]).forEach((k) => {
        const v = f[k].trim();
        if (v !== '') form.append(k, v);
      });
      form.append('id_photo', idFoto);
      if (selfie) form.append('selfie', selfie);
      await request('POST', '/store-applications', { form });
      setF(KOSONG);
      setIdFoto(null);
      setSelfie(null);
      setTick((t) => t + 1);
    } catch (err) {
      setGalat(daftarGalat(err));
    } finally {
      setBusy(false);
    }
  }

  const bolehAjukan = !sudahSeller && (!terbaru || terbaru.status === 'rejected');

  return (
    <div>
      <PageTitle title="Ajukan buka toko" />
      {error && <ErrorBox message={error} onRetry={() => setTick((t) => t + 1)} />}
      {loading && !data && <Loading />}

      {sudahSeller && !terbaru && (
        <div className="card pad stack">
          <p>Anda sudah terdaftar sebagai penjual.</p>
          <div>
            <a className="btn primary" href="/seller/">
              Buka dashboard seller
            </a>
          </div>
        </div>
      )}

      {terbaru && (
        <div className="card pad stack">
          <div className="row between">
            <h2>Pengajuan terakhir: {terbaru.store_name}</h2>
            <Badge kelas={kelasStatusPengajuan[terbaru.status] ?? 'info'} label={labelStatusPengajuan[terbaru.status] ?? terbaru.status} />
          </div>
          <p className="muted">Dikirim {waktu(terbaru.created_at)}</p>
          {terbaru.status === 'pending' && <p>Pengajuan Anda sedang diperiksa tim Nexora. Mohon menunggu, Setelah disetujui, tombol dashboard seller akan muncul di halaman ini.</p>}
          {terbaru.status === 'approved' && (
            <>
              <p>Selamat, toko Anda sudah disetujui. Anda sekarang bisa mengelola toko dan menambah produk.</p>
              <div>
                <a className="btn primary" href="/seller/">
                  Buka dashboard seller
                </a>
              </div>
            </>
          )}
          {terbaru.status === 'rejected' && (
            <div className="error-box">Pengajuan ditolak. Alasan: {terbaru.rejection_reason ?? '-'}. Perbaiki data lalu ajukan ulang di bawah.</div>
          )}
        </div>
      )}

      {bolehAjukan && !loading && (
        <form className="card pad stack" onSubmit={kirim}>
          <h2>Data toko</h2>
          <div className="form-grid">
            <Field label="Nama toko">
              <input value={f.store_name} onChange={(e) => set('store_name', e.target.value)} maxLength={100} required />
            </Field>
            <Field label="Nomor telepon toko" hint="Contoh: 081234567890">
              <input inputMode="tel" value={f.phone} onChange={(e) => set('phone', e.target.value)} required />
            </Field>
          </div>
          <Field label="Deskripsi toko (opsional)">
            <textarea rows={3} value={f.description} onChange={(e) => set('description', e.target.value)} maxLength={2000} />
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
            <Field label="Kelurahan/desa (opsional)">
              <input value={f.village} onChange={(e) => set('village', e.target.value)} />
            </Field>
            <Field label="Kode pos">
              <input inputMode="numeric" value={f.postal_code} onChange={(e) => set('postal_code', e.target.value.replace(/\D/g, '').slice(0, 5))} required />
            </Field>
          </div>
          <Field label="Alamat lengkap">
            <textarea rows={2} value={f.street} onChange={(e) => set('street', e.target.value)} maxLength={500} required />
          </Field>

          <h2>Identitas pemilik</h2>
          <div className="form-grid">
            <Field label="Nama sesuai KTP">
              <input value={f.id_holder_name} onChange={(e) => set('id_holder_name', e.target.value)} required />
            </Field>
            <Field label="NIK (16 digit)">
              <input inputMode="numeric" value={f.id_number} onChange={(e) => set('id_number', e.target.value.replace(/\D/g, '').slice(0, 16))} required />
            </Field>
          </div>
          <div className="form-grid">
            <Field label="Foto KTP" hint="JPG, PNG, atau WEBP, maksimal 5 MB.">
              <label className="btn">
                {idFoto ? 'Ganti foto KTP' : 'Pilih foto KTP'}
                <input type="file" accept="image/jpeg,image/png,image/webp" hidden onChange={(e) => pilih(e, setIdFoto)} />
              </label>
              {idFoto && <small className="muted">{idFoto.name}</small>}
            </Field>
            <Field label="Foto selfie dengan KTP (opsional)" hint="JPG, PNG, atau WEBP, maksimal 5 MB.">
              <label className="btn">
                {selfie ? 'Ganti selfie' : 'Pilih selfie'}
                <input type="file" accept="image/jpeg,image/png,image/webp" hidden onChange={(e) => pilih(e, setSelfie)} />
              </label>
              {selfie && <small className="muted">{selfie.name}</small>}
            </Field>
          </div>
          <p className="muted">Data identitas hanya dipakai untuk verifikasi dan disimpan terenkripsi.</p>
          <ErrorList items={galat} />
          <div className="actions">
            <button className="btn primary" type="submit" disabled={busy}>
              {busy ? 'Mengirim...' : 'Kirim pengajuan'}
            </button>
          </div>
        </form>
      )}
    </div>
  );
}