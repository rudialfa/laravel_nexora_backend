import { useState } from 'react';
import { request } from '../api';
import { Tag } from '../components2';
import { pesanGalat } from '../errors';
import { waktu } from '../format';
import { useFetch } from '../hooks';
import { ErrorBox, Loading, PageTitle } from '../ui';

type Item = {
  name: string;
  value: unknown;
  type: 'string' | 'int' | 'float' | 'bool' | 'json' | string;
  section: string;
  description: string | null;
  is_public: boolean;
  updated_at: string | null;
};
type Data = { sections: Record<string, Item[]> };

const labelSeksi: Record<string, string> = {
  app: 'Aplikasi',
  branding: 'Tampilan merek',
  marketplace: 'Marketplace',
  order: 'Pesanan',
  payment: 'Pembayaran',
  shipping: 'Pengiriman',
};

function awalDraft(it: Item): string {
  if (it.type === 'json') return JSON.stringify(it.value ?? null, null, 2);
  if (it.type === 'bool') return it.value ? '1' : '0';
  return it.value === null || it.value === undefined ? '' : String(it.value);
}

/** Mengubah isian menjadi nilai bertipe; mengembalikan teks galat bila tidak valid. */
function ubah(it: Item, draft: string): { ok: true; value: unknown } | { ok: false; msg: string } {
  switch (it.type) {
    case 'bool':
      return { ok: true, value: draft === '1' };
    case 'int': {
      const n = Number(draft);
      return draft.trim() !== '' && Number.isInteger(n) ? { ok: true, value: n } : { ok: false, msg: 'Harus bilangan bulat.' };
    }
    case 'float': {
      const n = Number(draft);
      return draft.trim() !== '' && Number.isFinite(n) ? { ok: true, value: n } : { ok: false, msg: 'Harus berupa angka.' };
    }
    case 'json':
      try {
        return { ok: true, value: JSON.parse(draft) };
      } catch {
        return { ok: false, msg: 'Format JSON tidak valid.' };
      }
    default:
      return { ok: true, value: draft };
  }
}

function Baris({ it, onSaved }: { it: Item; onSaved: () => void }) {
  const awal = awalDraft(it);
  const [draft, setDraft] = useState(awal);
  const [busy, setBusy] = useState(false);
  const [err, setErr] = useState<string | null>(null);
  const [ok, setOk] = useState(false);
  const berubah = draft !== awal;
  const warna = it.type === 'string' && it.name.endsWith('_color');

  async function simpan() {
    const h = ubah(it, draft);
    if (!h.ok) return setErr(h.msg);
    setBusy(true);
    setErr(null);
    setOk(false);
    try {
      await request('PUT', '/admin/settings/' + it.name, { body: { value: h.value } });
      setOk(true);
      onSaved();
    } catch (e) {
      setErr(pesanGalat(e));
    } finally {
      setBusy(false);
    }
  }

  return (
    <div className="card pad" style={{ marginBottom: 8 }}>
      <div style={{ display: 'flex', gap: 8, alignItems: 'center', flexWrap: 'wrap' }}>
        <b>{it.description ?? it.name}</b>
        <Tag status={it.is_public ? 'active' : 'inactive'} label={it.is_public ? 'Publik' : 'Internal'} />
      </div>
      <div className="muted">
        {it.name} ({it.type}), diubah {waktu(it.updated_at)}
      </div>
      {err && <div className="error-box">{err}</div>}
      {ok && !berubah && <small className="muted">Tersimpan.</small>}
      <div style={{ display: 'flex', gap: 8, alignItems: 'flex-start', marginTop: 8, flexWrap: 'wrap' }}>
        {it.type === 'bool' ? (
          <select value={draft} onChange={(e) => setDraft(e.target.value)}>
            <option value="1">Aktif</option>
            <option value="0">Nonaktif</option>
          </select>
        ) : it.type === 'json' ? (
          <textarea rows={4} style={{ minWidth: 320, fontFamily: 'monospace' }} value={draft} onChange={(e) => setDraft(e.target.value)} />
        ) : (
          <>
            {warna && /^#[0-9A-Fa-f]{6}$/.test(draft) && (
              <input type="color" value={draft} onChange={(e) => setDraft(e.target.value.toUpperCase())} />
            )}
            <input
              type="text"
              style={{ minWidth: 240 }}
              value={draft}
              inputMode={it.type === 'int' || it.type === 'float' ? 'decimal' : undefined}
              onChange={(e) => setDraft(e.target.value)}
            />
          </>
        )}
        <button className="btn primary" disabled={!berubah || busy} onClick={() => void simpan()}>
          {busy ? 'Menyimpan...' : 'Simpan'}
        </button>
        {berubah && (
          <button className="btn" disabled={busy} onClick={() => setDraft(awal)}>
            Batal
          </button>
        )}
      </div>
    </div>
  );
}

function Logo({ terpasang, onChanged }: { terpasang: boolean; onChanged: () => void }) {
  const [busy, setBusy] = useState(false);
  const [err, setErr] = useState<string | null>(null);
  const [pesan, setPesan] = useState<string | null>(null);

  async function jalan(fn: () => Promise<void>, ok: string) {
    setBusy(true);
    setErr(null);
    setPesan(null);
    try {
      await fn();
      setPesan(ok);
      onChanged();
    } catch (e) {
      setErr(pesanGalat(e));
    } finally {
      setBusy(false);
    }
  }
  function pilih(f: File | undefined) {
    if (!f) return;
    if (!/^image\/(jpeg|png|webp)$/.test(f.type)) return setErr('Format harus PNG, JPG, atau WEBP.');
    if (f.size > 2048 * 1024) return setErr('Ukuran maksimal 2 MB.');
    const form = new FormData();
    form.append('logo', f);
    void jalan(async () => {
      await request('POST', '/admin/branding/logo', { form });
    }, 'Logo diperbarui.');
  }

  return (
    <div className="card pad" style={{ marginBottom: 16 }}>
      <b>Logo marketplace</b>
      <div className="muted">Status: {terpasang ? 'Logo terpasang' : 'Belum ada logo'}. PNG/JPG/WEBP, maksimal 2 MB, sisi 64-2000 px.</div>
      {err && <div className="error-box">{err}</div>}
      {pesan && <small className="muted">{pesan}</small>}
      <div className="actions" style={{ justifyContent: 'flex-start', marginTop: 8 }}>
        <label className="btn" style={{ cursor: busy ? 'default' : 'pointer' }}>
          {busy ? 'Memproses...' : terpasang ? 'Ganti logo' : 'Unggah logo'}
          <input
            type="file"
            accept="image/png,image/jpeg,image/webp"
            disabled={busy}
            style={{ display: 'none' }}
            onChange={(e) => {
              pilih(e.target.files?.[0]);
              e.target.value = '';
            }}
          />
        </label>
        {terpasang && (
          <button
            className="btn danger"
            disabled={busy}
            onClick={() =>
              void jalan(async () => {
                await request('DELETE', '/admin/branding/logo');
              }, 'Logo dihapus.')
            }
          >
            Hapus logo
          </button>
        )}
      </div>
    </div>
  );
}

export default function Settings() {
  const [tick, setTick] = useState(0);
  const { data, loading, error } = useFetch<Data>('/admin/settings', tick);
  const muat = () => setTick((t) => t + 1);
  const seksi = data?.sections ?? {};
  const logoItem = (seksi.branding ?? []).find((i) => i.name === 'branding.logo_path');

  return (
    <div>
      <PageTitle title="Pengaturan" />
      {loading && !data && <Loading />}
      {error && <ErrorBox message={error} onRetry={muat} />}
      {Object.entries(seksi).map(([nama, items]) => (
        <div key={nama} style={{ marginBottom: 24 }}>
          <div className="section-title">{labelSeksi[nama] ?? nama}</div>
          {nama === 'branding' && <Logo terpasang={!!logoItem?.value} onChanged={muat} />}
          {items
            .filter((i) => i.name !== 'branding.logo_path')
            .map((i) => (
              <Baris key={i.name + '|' + i.updated_at + '|' + String(i.value)} it={i} onSaved={muat} />
            ))}
        </div>
      ))}
    </div>
  );
}