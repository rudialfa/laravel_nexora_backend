import { useState } from 'react';
import { request } from '../api';
import { ConfirmDialog, ListState, Modal, Pagination } from '../components';
import { Tabs, Tag } from '../components2';
import { pesanGalat } from '../errors';
import { useDebounced, useFetch, useList } from '../hooks';
import { ErrorBox, Loading, PageTitle } from '../ui';

type Cat = {
  id: string;
  name: string;
  slug: string;
  icon_url: string | null;
  image_url: string | null;
  sort_order: number;
  is_active: boolean;
  products_count: number;
  children: Cat[];
};
type Row = Cat & { depth: number; parentId: string | null };
type Brand = { id: string; name: string; slug: string; logo_url: string | null; is_active: boolean; products_count: number };

const SLUG = /^[a-z0-9]+(?:-[a-z0-9]+)*$/;

function ratakan(items: Cat[], depth = 0, parentId: string | null = null): Row[] {
  const out: Row[] = [];
  for (const c of items) {
    out.push({ ...c, depth, parentId });
    out.push(...ratakan(c.children ?? [], depth + 1, c.id));
  }
  return out;
}
function turunan(c: Cat): string[] {
  return (c.children ?? []).flatMap((x) => [x.id, ...turunan(x)]);
}

/** Pratinjau + unggah + hapus satu gambar. */
function KotakGambar({
  judul,
  url,
  maksKb,
  onUpload,
  onRemove,
}: {
  judul: string;
  url: string | null;
  maksKb: number;
  onUpload: (f: File) => Promise<void>;
  onRemove: () => Promise<void>;
}) {
  const [busy, setBusy] = useState(false);
  const [err, setErr] = useState<string | null>(null);

  async function jalan(fn: () => Promise<void>) {
    setBusy(true);
    setErr(null);
    try {
      await fn();
    } catch (e) {
      setErr(pesanGalat(e));
    } finally {
      setBusy(false);
    }
  }
  function pilih(f: File | undefined) {
    if (!f) return;
    if (!/^image\/(jpeg|png|webp)$/.test(f.type)) return setErr('Format harus JPG, PNG, atau WEBP.');
    if (f.size > maksKb * 1024) return setErr('Ukuran maksimal ' + maksKb / 1024 + ' MB.');
    void jalan(() => onUpload(f));
  }

  return (
    <div style={{ marginBottom: 12 }}>
      <div className="section-title">{judul}</div>
      {url ? (
        <img src={url} alt={judul} style={{ maxWidth: 160, maxHeight: 120, borderRadius: 8, border: '1px solid #e2e8f0', display: 'block', marginBottom: 8 }} />
      ) : (
        <p className="muted">Belum ada gambar.</p>
      )}
      {err && <div className="error-box">{err}</div>}
      <div className="actions" style={{ justifyContent: 'flex-start' }}>
        <label className="btn" style={{ cursor: busy ? 'default' : 'pointer' }}>
          {busy ? 'Memproses...' : url ? 'Ganti' : 'Unggah'}
          <input
            type="file"
            accept="image/jpeg,image/png,image/webp"
            disabled={busy}
            style={{ display: 'none' }}
            onChange={(e) => {
              pilih(e.target.files?.[0]);
              e.target.value = '';
            }}
          />
        </label>
        {url && (
          <button className="btn danger" disabled={busy} onClick={() => void jalan(onRemove)}>
            Hapus gambar
          </button>
        )}
      </div>
      <small className="muted">JPG/PNG/WEBP, maksimal {maksKb / 1024} MB, sisi maksimal 4096 px.</small>
    </div>
  );
}

function FormKategori({ awal, semua, induk, onClose, onSaved }: { awal: Row | null; semua: Row[]; induk: string | null; onClose: () => void; onSaved: () => void }) {
  const edit = awal !== null;
  const [name, setName] = useState(awal?.name ?? '');
  const [slug, setSlug] = useState(awal?.slug ?? '');
  const [parent, setParent] = useState(awal ? (awal.parentId ?? '') : (induk ?? ''));
  const [urut, setUrut] = useState(awal ? String(awal.sort_order) : '0');
  const [aktif, setAktif] = useState(awal?.is_active ?? true);
  const [icon, setIcon] = useState(awal?.icon_url ?? null);
  const [gambar, setGambar] = useState(awal?.image_url ?? null);
  const [busy, setBusy] = useState(false);
  const [err, setErr] = useState<string | null>(null);

  const terlarang = new Set<string>(awal ? [awal.id, ...turunan(awal)] : []);
  const pilihanInduk = semua.filter((r) => !terlarang.has(r.id));
  const u = Number(urut);
  const salah: string[] = [];
  if (name.trim().length < 2) salah.push('Nama minimal 2 karakter.');
  if (slug && !SLUG.test(slug)) salah.push('Slug hanya huruf kecil, angka, dan tanda hubung.');
  if (urut === '' || !Number.isInteger(u) || u < 0 || u > 65535) salah.push('Urutan 0-65535.');
  const valid = salah.length === 0;

  async function simpan() {
    if (!valid || busy) return;
    const body: Record<string, unknown> = { name: name.trim(), sort_order: u, is_active: aktif };
    if (slug) body.slug = slug;
    if (!edit) {
      if (parent) body.parent_id = parent;
    } else if (parent !== (awal.parentId ?? '')) {
      body.parent_id = parent || null;
    }
    setBusy(true);
    setErr(null);
    try {
      if (edit) await request('PATCH', '/admin/categories/' + awal.id, { body });
      else await request('POST', '/admin/categories', { body });
      onSaved();
      onClose();
    } catch (e) {
      setErr(pesanGalat(e));
      setBusy(false);
    }
  }

  async function unggah(type: 'icon' | 'image', f: File) {
    if (!awal) return;
    const form = new FormData();
    form.append('image', f);
    const j = await request('POST', '/admin/categories/' + awal.id + '/images/' + type, { form });
    if (type === 'icon') setIcon(j.data?.icon_url ?? null);
    else setGambar(j.data?.image_url ?? null);
    onSaved();
  }
  async function hapusGambar(type: 'icon' | 'image') {
    if (!awal) return;
    await request('DELETE', '/admin/categories/' + awal.id + '/images/' + type);
    if (type === 'icon') setIcon(null);
    else setGambar(null);
    onSaved();
  }

  return (
    <Modal title={edit ? 'Ubah kategori' : induk ? 'Subkategori baru' : 'Kategori baru'} onClose={onClose} wide>
      {err && <div className="error-box">{err}</div>}
      <label>
        Nama
        <input type="text" value={name} maxLength={100} onChange={(e) => setName(e.target.value)} />
      </label>
      <label>
        Slug {edit ? '' : '(kosongkan agar dibuat otomatis)'}
        <input type="text" value={slug} maxLength={120} onChange={(e) => setSlug(e.target.value.toLowerCase().trim())} />
      </label>
      <label>
        Kategori induk
        <select value={parent} onChange={(e) => setParent(e.target.value)}>
          <option value="">(Tanpa induk, kategori utama)</option>
          {pilihanInduk.map((r) => (
            <option key={r.id} value={r.id}>
              {'\u00a0\u00a0'.repeat(r.depth) + r.name}
            </option>
          ))}
        </select>
      </label>
      <label>
        Urutan tampil
        <input type="text" inputMode="numeric" value={urut} onChange={(e) => setUrut(e.target.value.replace(/[^0-9]/g, ''))} />
      </label>
      <label style={{ flexDirection: 'row', alignItems: 'center', gap: 8 }}>
        <input type="checkbox" checked={aktif} onChange={(e) => setAktif(e.target.checked)} />
        Kategori aktif
      </label>
      {!valid && (
        <ul className="list-plain field-error">
          {salah.map((s) => (
            <li key={s}>{s}</li>
          ))}
        </ul>
      )}
      <div className="actions">
        <button className="btn" onClick={onClose}>
          Batal
        </button>
        <button className="btn primary" disabled={!valid || busy} onClick={() => void simpan()}>
          {busy ? 'Menyimpan...' : edit ? 'Simpan perubahan' : 'Buat kategori'}
        </button>
      </div>

      {edit ? (
        <>
          <KotakGambar judul="Ikon" url={icon} maksKb={1024} onUpload={(f) => unggah('icon', f)} onRemove={() => hapusGambar('icon')} />
          <KotakGambar judul="Gambar" url={gambar} maksKb={2048} onUpload={(f) => unggah('image', f)} onRemove={() => hapusGambar('image')} />
        </>
      ) : (
        <p className="muted">Ikon dan gambar bisa diunggah setelah kategori dibuat (buka lagi lewat tombol Ubah).</p>
      )}
    </Modal>
  );
}

function TabKategori() {
  const [tick, setTick] = useState(0);
  const { data, loading, error } = useFetch<Cat[]>('/admin/categories', tick);
  const [form, setForm] = useState<{ awal: Row | null; induk: string | null } | null>(null);
  const [hapus, setHapus] = useState<Row | null>(null);
  const baris = data ? ratakan(data) : [];

  return (
    <>
      <div className="card toolbar">
        <div className="actions">
          <button className="btn primary" onClick={() => setForm({ awal: null, induk: null })}>
            Kategori baru
          </button>
        </div>
      </div>
      <div className="card">
        {loading && !data && <Loading />}
        {error && <ErrorBox message={error} onRetry={() => setTick((t) => t + 1)} />}
        {data && baris.length === 0 && <div className="muted pad">Belum ada kategori.</div>}
        {baris.length > 0 && (
          <div className="table-wrap">
            <table className="table">
              <thead>
                <tr>
                  <th>Nama</th>
                  <th>Slug</th>
                  <th className="num">Urutan</th>
                  <th className="num">Produk</th>
                  <th>Gambar</th>
                  <th>Status</th>
                  <th></th>
                </tr>
              </thead>
              <tbody>
                {baris.map((r) => (
                  <tr key={r.id}>
                    <td style={{ paddingLeft: 12 + r.depth * 24 }}>
                      {r.depth > 0 ? '\u2514 ' : ''}
                      {r.name}
                    </td>
                    <td>{r.slug}</td>
                    <td className="num">{r.sort_order}</td>
                    <td className="num">{r.products_count}</td>
                    <td>{[r.icon_url ? 'ikon' : null, r.image_url ? 'gambar' : null].filter(Boolean).join(', ') || '-'}</td>
                    <td>
                      <Tag status={r.is_active ? 'active' : 'inactive'} label={r.is_active ? 'Aktif' : 'Nonaktif'} />
                    </td>
                    <td className="num">
                      <div className="actions">
                        <button className="btn" onClick={() => setForm({ awal: null, induk: r.id })}>
                          + Sub
                        </button>
                        <button className="btn" onClick={() => setForm({ awal: r, induk: null })}>
                          Ubah
                        </button>
                        <button className="btn danger" onClick={() => setHapus(r)}>
                          Hapus
                        </button>
                      </div>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </div>
      {form && <FormKategori awal={form.awal} induk={form.induk} semua={baris} onClose={() => setForm(null)} onSaved={() => setTick((t) => t + 1)} />}
      {hapus && (
        <ConfirmDialog
          title="Hapus kategori"
          message={'Hapus kategori "' + hapus.name + '"? Ditolak jika masih punya subkategori atau produk.'}
          confirmLabel="Hapus"
          onConfirm={async () => {
            await request('DELETE', '/admin/categories/' + hapus.id);
            setTick((t) => t + 1);
          }}
          onClose={() => setHapus(null)}
        />
      )}
    </>
  );
}

function FormBrand({ awal, onClose, onSaved }: { awal: Brand | null; onClose: () => void; onSaved: () => void }) {
  const edit = awal !== null;
  const [name, setName] = useState(awal?.name ?? '');
  const [slug, setSlug] = useState(awal?.slug ?? '');
  const [aktif, setAktif] = useState(awal?.is_active ?? true);
  const [logo, setLogo] = useState(awal?.logo_url ?? null);
  const [busy, setBusy] = useState(false);
  const [err, setErr] = useState<string | null>(null);

  const salah: string[] = [];
  if (name.trim().length < 2) salah.push('Nama minimal 2 karakter.');
  if (slug && !SLUG.test(slug)) salah.push('Slug hanya huruf kecil, angka, dan tanda hubung.');
  const valid = salah.length === 0;

  async function simpan() {
    if (!valid || busy) return;
    const body: Record<string, unknown> = { name: name.trim(), is_active: aktif };
    if (slug) body.slug = slug;
    setBusy(true);
    setErr(null);
    try {
      if (edit) await request('PATCH', '/admin/brands/' + awal.id, { body });
      else await request('POST', '/admin/brands', { body });
      onSaved();
      onClose();
    } catch (e) {
      setErr(pesanGalat(e));
      setBusy(false);
    }
  }

  return (
    <Modal title={edit ? 'Ubah brand' : 'Brand baru'} onClose={onClose} wide>
      {err && <div className="error-box">{err}</div>}
      <label>
        Nama
        <input type="text" value={name} maxLength={100} onChange={(e) => setName(e.target.value)} />
      </label>
      <label>
        Slug {edit ? '' : '(kosongkan agar dibuat otomatis)'}
        <input type="text" value={slug} maxLength={120} onChange={(e) => setSlug(e.target.value.toLowerCase().trim())} />
      </label>
      <label style={{ flexDirection: 'row', alignItems: 'center', gap: 8 }}>
        <input type="checkbox" checked={aktif} onChange={(e) => setAktif(e.target.checked)} />
        Brand aktif
      </label>
      {!valid && (
        <ul className="list-plain field-error">
          {salah.map((s) => (
            <li key={s}>{s}</li>
          ))}
        </ul>
      )}
      <div className="actions">
        <button className="btn" onClick={onClose}>
          Batal
        </button>
        <button className="btn primary" disabled={!valid || busy} onClick={() => void simpan()}>
          {busy ? 'Menyimpan...' : edit ? 'Simpan perubahan' : 'Buat brand'}
        </button>
      </div>
      {edit ? (
        <KotakGambar
          judul="Logo"
          url={logo}
          maksKb={1024}
          onUpload={async (f) => {
            const form = new FormData();
            form.append('image', f);
            const j = await request('POST', '/admin/brands/' + awal.id + '/logo', { form });
            setLogo(j.data?.logo_url ?? null);
            onSaved();
          }}
          onRemove={async () => {
            await request('DELETE', '/admin/brands/' + awal.id + '/logo');
            setLogo(null);
            onSaved();
          }}
        />
      ) : (
        <p className="muted">Logo bisa diunggah setelah brand dibuat (buka lagi lewat tombol Ubah).</p>
      )}
    </Modal>
  );
}

function TabBrand() {
  const [q, setQ] = useState('');
  const [aktif, setAktif] = useState('');
  const dq = useDebounced(q);
  const list = useList<Brand>('/admin/brands', { q: dq, is_active: aktif });
  const [form, setForm] = useState<Brand | 'baru' | null>(null);
  const [hapus, setHapus] = useState<Brand | null>(null);

  return (
    <>
      <div className="card toolbar">
        <label>
          Cari
          <input type="search" placeholder="Nama brand" value={q} onChange={(e) => setQ(e.target.value)} />
        </label>
        <label>
          Status
          <select value={aktif} onChange={(e) => setAktif(e.target.value)}>
            <option value="">Semua</option>
            <option value="1">Aktif</option>
            <option value="0">Nonaktif</option>
          </select>
        </label>
        <div className="actions">
          <button className="btn primary" onClick={() => setForm('baru')}>
            Brand baru
          </button>
        </div>
      </div>
      <div className="card">
        <ListState loading={list.loading} error={list.error} count={list.items.length} onRetry={list.reload} />
        {list.items.length > 0 && (
          <div className="table-wrap">
            <table className="table">
              <thead>
                <tr>
                  <th>Logo</th>
                  <th>Nama</th>
                  <th>Slug</th>
                  <th className="num">Produk</th>
                  <th>Status</th>
                  <th></th>
                </tr>
              </thead>
              <tbody>
                {list.items.map((b) => (
                  <tr key={b.id}>
                    <td>{b.logo_url ? <img src={b.logo_url} alt="" style={{ height: 32, borderRadius: 4 }} /> : '-'}</td>
                    <td>{b.name}</td>
                    <td>{b.slug}</td>
                    <td className="num">{b.products_count}</td>
                    <td>
                      <Tag status={b.is_active ? 'active' : 'inactive'} label={b.is_active ? 'Aktif' : 'Nonaktif'} />
                    </td>
                    <td className="num">
                      <div className="actions">
                        <button className="btn" onClick={() => setForm(b)}>
                          Ubah
                        </button>
                        <button className="btn danger" onClick={() => setHapus(b)}>
                          Hapus
                        </button>
                      </div>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
        <Pagination meta={list.meta} onPage={list.setPage} />
      </div>
      {form && <FormBrand awal={form === 'baru' ? null : form} onClose={() => setForm(null)} onSaved={list.reload} />}
      {hapus && (
        <ConfirmDialog
          title="Hapus brand"
          message={'Hapus brand "' + hapus.name + '"?'}
          confirmLabel="Hapus"
          onConfirm={async () => {
            await request('DELETE', '/admin/brands/' + hapus.id);
            list.reload();
          }}
          onClose={() => setHapus(null)}
        />
      )}
    </>
  );
}

export default function Catalog() {
  const [tab, setTab] = useState<'kategori' | 'brand'>('kategori');
  return (
    <div>
      <PageTitle title="Katalog" />
      <Tabs
        value={tab}
        items={[
          ['kategori', 'Kategori'],
          ['brand', 'Brand'],
        ]}
        onChange={setTab}
      />
      {tab === 'kategori' ? <TabKategori /> : <TabBrand />}
    </div>
  );
}