import { useCallback, useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import { request } from '../api';
import { AlamatForm } from '../alamat';
import { pesanGalat } from '../errors';
import { useJudul } from '../hooks';
import { ErrorBox, Loading } from '../ui';
import type { Alamat } from '../types';

export default function Addresses() {
  useJudul('Alamat saya');
  const [daftar, setDaftar] = useState<Alamat[] | null>(null);
  const [err, setErr] = useState<string | null>(null);
  const [form, setForm] = useState<{ awal: Alamat | null } | null>(null);

  const muat = useCallback(async () => {
    try {
      const j = await request('GET', '/addresses');
      setDaftar(j.data as Alamat[]);
      setErr(null);
    } catch (e) {
      setErr(pesanGalat(e));
    }
  }, []);

  useEffect(() => {
    void muat();
  }, [muat]);

  const aksi = async (fn: () => Promise<unknown>) => {
    try {
      await fn();
      await muat();
    } catch (e) {
      setErr(pesanGalat(e));
    }
  };

  return (
    <div>
      <div className="row between bagian-judul">
        <h1>Alamat saya</h1>
        <div className="row">
          <Link to="/akun">Kembali ke akun</Link>
          <button className="btn primary" onClick={() => setForm({ awal: null })}>
            Tambah alamat
          </button>
        </div>
      </div>
      {err && <ErrorBox message={err} onRetry={() => void muat()} />}
      {!daftar && !err && <Loading />}
      {daftar && daftar.length === 0 && <div className="card pad muted">Belum ada alamat. Tambahkan alamat untuk mulai berbelanja.</div>}
      {daftar?.map((a) => (
        <div key={a.id} className="card pad">
          <div className="row between">
            <strong>
              {a.label} {a.is_default && <span className="badge ok">Utama</span>}
            </strong>
            <div className="row">
              {!a.is_default && (
                <button className="btn sm" onClick={() => void aksi(() => request('POST', '/addresses/' + a.id + '/default'))}>
                  Jadikan utama
                </button>
              )}
              <button className="btn sm" onClick={() => setForm({ awal: a })}>
                Ubah
              </button>
              <button
                className="btn sm danger"
                onClick={() => {
                  if (window.confirm('Hapus alamat ini?')) void aksi(() => request('DELETE', '/addresses/' + a.id));
                }}
              >
                Hapus
              </button>
            </div>
          </div>
          <div>
            {a.recipient_name} | {a.phone}
          </div>
          <div className="muted">
            {a.street}, {[a.village, a.district, a.city, a.province].filter(Boolean).join(', ')} {a.postal_code}
          </div>
          {!a.biteship_area_id && <div className="galat-teks">Alamat ini belum punya area pengiriman. Ubah alamat dan pilih area.</div>}
        </div>
      ))}
      {form && (
        <AlamatForm
          awal={form.awal}
          onTutup={() => setForm(null)}
          onSimpan={() => {
            setForm(null);
            void muat();
          }}
        />
      )}
    </div>
  );
}