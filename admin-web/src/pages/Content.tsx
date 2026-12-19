import { useState } from 'react';
import { request } from '../api';
import { ConfirmDialog, Modal } from '../components';
import { Tabs, Tag } from '../components2';
import { pesanGalat } from '../errors';
import { useFetch } from '../hooks';
import { ErrorBox, Loading, PageTitle } from '../ui';

// ---------------------------------------------------------------- umum
function keInput(iso: string | null | undefined): string {
  if (!iso) return '';
  const t = new Date(iso).getTime();
  if (Number.isNaN(t)) return '';
  return new Date(t + 7 * 3600 * 1000).toISOString().slice(0, 16);
}
function keServer(v: string): string | null {
  return v ? v + ':00+07:00' : null;
}

function GambarBox({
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
  onRemove?: () => Promise<void>;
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
        <img src={url} alt={judul} style={{ maxWidth: 240, maxHeight: 140, borderRadius: 8, border: '1px solid #e2e8f0', display: 'block', marginBottom: 8 }} />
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
        {url && onRemove && (
          <button className="btn danger" disabled={busy} onClick={() => void jalan(onRemove)}>
            Hapus gambar
          </button>
        )}
      </div>
      <small className="muted">JPG/PNG/WEBP, maksimal {maksKb / 1024} MB.</small>
    </div>
  );
}

function Daftar<T extends { id: string | number }>({ path, tick, children }: { path: string; tick: number; children: (items: T[], reload: () => void) => React.ReactNode }) {
  const [t2, setT2] = useState(0);
  const { data, loading, error } = useFetch<T[]>(path, tick + t2);
  if (loading && !data) return <Loading />;
  if (error) return <ErrorBox message={error} onRetry={() => setT2((x) => x + 1)} />;
  return <>{children(data ?? [], () => setT2((x) => x + 1))}</>;
}

function geser<T extends { id: number }>(items: T[], i: number, arah: -1 | 1): number[] | null {
  const j = i + arah;
  if (j < 0 || j >= items.length) return null;
  const ids = items.map((x) => x.id);
  [ids[i], ids[j]] = [ids[j], ids[i]];
  return ids;
}

// ---------------------------------------------------------------- banner
type Banner = {
  id: number;
  title: string;
  image_url: string | null;
  link_type?: string;
  link_value?: string | null;
  position?: string;
  sort_order?: number;
  is_active?: boolean;
  starts_at?: string | null;
  ends_at?: string | null;
  status?: string;
};
const labelLink: Record<string, string> = { none: 'Tanpa tautan', product: 'Produk', store: 'Toko', category: 'Kategori', url: 'URL' };
const labelBanner: Record<string, string> = { live: 'Tayang', scheduled: 'Terjadwal', expired: 'Berakhir', inactive: 'Nonaktif' };

function FormBanner({ awal, onClose, onSaved }: { awal: Banner | null; onClose: () => void; onSaved: () => void }) {
  const edit = awal !== null;
  const [title, setTitle] = useState(awal?.title ?? '');
  const [file, setFile] = useState<File | null>(null);
  const [linkType, setLinkType] = useState(awal?.link_type ?? 'none');
  const [linkValue, setLinkValue] = useState(awal?.link_value ?? '');
  const [position, setPosition] = useState(awal?.position ?? '');
  const [urut, setUrut] = useState(String(awal?.sort_order ?? 0));
  const [aktif, setAktif] = useState(awal?.is_active ?? true);
  const [mulai, setMulai] = useState(keInput(awal?.starts_at));
  const [akhir, setAkhir] = useState(keInput(awal?.ends_at));
  const [url, setUrl] = useState(awal?.image_url ?? null);
  const [busy, setBusy] = useState(false);
  const [err, setErr] = useState<string | null>(null);

  const u = Number(urut);
  const salah: string[] = [];
  if (!title.trim() || title.trim().length > 100) salah.push('Judul wajib, maksimal 100 karakter.');
  if (!edit && !file) salah.push('Gambar wajib dipilih.');
  if (position && !/^[a-z][a-z_]{2,19}$/.test(position)) salah.push('Posisi: huruf kecil/garis bawah, 3-20 karakter.');
  if (linkType !== 'none' && !linkValue.trim()) salah.push('Tujuan tautan wajib diisi.');
  if (urut === '' || !Number.isInteger(u) || u < 0 || u > 65535) salah.push('Urutan 0-65535.');
  if (mulai && akhir && akhir <= mulai) salah.push('Waktu selesai harus setelah waktu mulai.');
  const valid = salah.length === 0;

  async function simpan() {
    if (!valid || busy) return;
    setBusy(true);
    setErr(null);
    try {
      if (edit) {
        await request('PATCH', '/admin/banners/' + awal.id, {
          body: {
            title: title.trim(),
            link_type: linkType,
            link_value: linkType === 'none' ? null : linkValue.trim(),
            ...(position ? { position } : {}),
            sort_order: u,
            is_active: aktif,
            starts_at: keServer(mulai),
            ends_at: keServer(akhir),
          },
        });
      } else {
        const f = new FormData();
        f.append('title', title.trim());
        if (file) f.append('image', file);
        f.append('link_type', linkType);
        if (linkType !== 'none') f.append('link_value', linkValue.trim());
        if (position) f.append('position', position);
        f.append('sort_order', String(u));
        f.append('is_active', aktif ? '1' : '0');
        if (mulai) f.append('starts_at', keServer(mulai) ?? '');
        if (akhir) f.append('ends_at', keServer(akhir) ?? '');
        await request('POST', '/admin/banners', { form: f });
      }
      onSaved();
      onClose();
    } catch (e) {
      setErr(pesanGalat(e));
      setBusy(false);
    }
  }

  return (
    <Modal title={edit ? 'Ubah banner' : 'Banner baru'} onClose={onClose} wide>
      {err && <div className="error-box">{err}</div>}
      <label>
        Judul
        <input type="text" value={title} maxLength={100} onChange={(e) => setTitle(e.target.value)} />
      </label>
      {!edit && (
        <label>
          Gambar (JPG/PNG/WEBP, maksimal 3 MB)
          <input type="file" accept="image/jpeg,image/png,image/webp" onChange={(e) => setFile(e.target.files?.[0] ?? null)} />
        </label>
      )}
      <div className="toolbar" style={{ padding: 0 }}>
        <label>
          Jenis tautan
          <select value={linkType} onChange={(e) => setLinkType(e.target.value)}>
            {Object.entries(labelLink).map(([k, v]) => (
              <option key={k} value={k}>
                {v}
              </option>
            ))}
          </select>
        </label>
        {linkType !== 'none' && (
          <label>
            Tujuan ({linkType === 'url' ? 'alamat URL' : 'ID atau slug'})
            <input type="text" value={linkValue} maxLength={255} onChange={(e) => setLinkValue(e.target.value)} />
          </label>
        )}
      </div>
      <div className="toolbar" style={{ padding: 0 }}>
        <label>
          Posisi (opsional)
          <input type="text" value={position} placeholder="bawaan server" onChange={(e) => setPosition(e.target.value)} />
        </label>
        <label>
          Urutan
          <input type="text" inputMode="numeric" value={urut} onChange={(e) => setUrut(e.target.value.replace(/[^0-9]/g, ''))} />
        </label>
      </div>
      <div className="toolbar" style={{ padding: 0 }}>
        <label>
          Mulai tayang (WIB, opsional)
          <input type="datetime-local" value={mulai} onChange={(e) => setMulai(e.target.value)} />
        </label>
        <label>
          Selesai (WIB, opsional)
          <input type="datetime-local" value={akhir} onChange={(e) => setAkhir(e.target.value)} />
        </label>
      </div>
      <label style={{ flexDirection: 'row', alignItems: 'center', gap: 8 }}>
        <input type="checkbox" checked={aktif} onChange={(e) => setAktif(e.target.checked)} />
        Banner aktif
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
          {busy ? 'Menyimpan...' : edit ? 'Simpan perubahan' : 'Buat banner'}
        </button>
      </div>
      {edit && (
        <GambarBox
          judul="Gambar banner"
          url={url}
          maksKb={3072}
          onUpload={async (f) => {
            const form = new FormData();
            form.append('image', f);
            const j = await request('POST', '/admin/banners/' + awal.id + '/image', { form });
            setUrl(j.data?.image_url ?? null);
            onSaved();
          }}
        />
      )}
    </Modal>
  );
}

function TabBanner() {
  const [tick, setTick] = useState(0);
  const [form, setForm] = useState<Banner | 'baru' | null>(null);
  const [hapus, setHapus] = useState<Banner | null>(null);
  const [err, setErr] = useState<string | null>(null);

  async function urutkan(ids: number[] | null, reload: () => void) {
    if (!ids) return;
    setErr(null);
    try {
      await request('POST', '/admin/banners/reorder', { body: { ids } });
      reload();
    } catch (e) {
      setErr(pesanGalat(e));
    }
  }

  return (
    <>
      <div className="card toolbar">
        <div className="actions">
          <button className="btn primary" onClick={() => setForm('baru')}>
            Banner baru
          </button>
        </div>
      </div>
      {err && <div className="error-box">{err}</div>}
      <div className="card">
        <Daftar<Banner> path="/admin/banners" tick={tick}>
          {(items, reload) =>
            items.length === 0 ? (
              <div className="muted pad">Belum ada banner.</div>
            ) : (
              <div className="table-wrap">
                <table className="table">
                  <thead>
                    <tr>
                      <th>Gambar</th>
                      <th>Judul</th>
                      <th>Tautan</th>
                      <th>Status</th>
                      <th>Urutan</th>
                      <th></th>
                    </tr>
                  </thead>
                  <tbody>
                    {items.map((b, i) => (
                      <tr key={b.id}>
                        <td>{b.image_url ? <img src={b.image_url} alt="" style={{ height: 40, borderRadius: 4 }} /> : '-'}</td>
                        <td>{b.title}</td>
                        <td>
                          {labelLink[b.link_type ?? 'none'] ?? b.link_type}
                          {b.link_value ? <div className="muted">{b.link_value}</div> : null}
                        </td>
                        <td>
                          <Tag status={b.status ?? (b.is_active ? 'active' : 'inactive')} label={labelBanner[b.status ?? ''] ?? b.status ?? (b.is_active ? 'Aktif' : 'Nonaktif')} />
                        </td>
                        <td>
                          <div className="actions">
                            <button className="btn" disabled={i === 0} onClick={() => void urutkan(geser(items, i, -1), () => { reload(); setTick((t) => t + 1); })}>
                              Naik
                            </button>
                            <button className="btn" disabled={i === items.length - 1} onClick={() => void urutkan(geser(items, i, 1), () => { reload(); setTick((t) => t + 1); })}>
                              Turun
                            </button>
                          </div>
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
            )
          }
        </Daftar>
      </div>
      {form && <FormBanner awal={form === 'baru' ? null : form} onClose={() => setForm(null)} onSaved={() => setTick((t) => t + 1)} />}
      {hapus && (
        <ConfirmDialog
          title="Hapus banner"
          message={'Hapus banner "' + hapus.title + '"?'}
          confirmLabel="Hapus"
          onConfirm={async () => {
            await request('DELETE', '/admin/banners/' + hapus.id);
            setTick((t) => t + 1);
          }}
          onClose={() => setHapus(null)}
        />
      )}
    </>
  );
}

// ---------------------------------------------------------------- bagian beranda
type Section = { id: number; code: string; title: string; type: string; config: { limit?: number } | null; sort_order: number; is_active: boolean };
const labelJenis: Record<string, string> = {
  banner_slider: 'Slider banner',
  category_grid: 'Grid kategori',
  featured_products: 'Produk unggulan',
  new_products: 'Produk terbaru',
  best_sellers: 'Terlaris',
  discounted_products: 'Produk diskon',
};
const tanpaLimit = ['banner_slider', 'category_grid'];

function FormSection({ awal, onClose, onSaved }: { awal: Section | null; onClose: () => void; onSaved: () => void }) {
  const edit = awal !== null;
  const [code, setCode] = useState(awal?.code ?? '');
  const [title, setTitle] = useState(awal?.title ?? '');
  const [type, setType] = useState(awal?.type ?? 'new_products');
  const [limit, setLimit] = useState(awal?.config?.limit != null ? String(awal.config.limit) : '');
  const [urut, setUrut] = useState(String(awal?.sort_order ?? 0));
  const [aktif, setAktif] = useState(awal?.is_active ?? true);
  const [busy, setBusy] = useState(false);
  const [err, setErr] = useState<string | null>(null);

  const u = Number(urut);
  const l = limit === '' ? null : Number(limit);
  const salah: string[] = [];
  if (!edit && !/^[a-z0-9_]{3,40}$/.test(code)) salah.push('Kode 3-40 karakter: huruf kecil, angka, garis bawah.');
  if (!title.trim() || title.trim().length > 100) salah.push('Judul wajib, maksimal 100 karakter.');
  if (!tanpaLimit.includes(type) && l !== null && (!Number.isInteger(l) || l < 1 || l > 30)) salah.push('Batas jumlah 1-30.');
  if (urut === '' || !Number.isInteger(u) || u < 0 || u > 65535) salah.push('Urutan 0-65535.');
  const valid = salah.length === 0;

  async function simpan() {
    if (!valid || busy) return;
    const body: Record<string, unknown> = {
      title: title.trim(),
      type,
      config: tanpaLimit.includes(type) || l === null ? {} : { limit: l },
      sort_order: u,
      is_active: aktif,
    };
    if (!edit) body.code = code;
    setBusy(true);
    setErr(null);
    try {
      if (edit) await request('PATCH', '/admin/home-sections/' + awal.id, { body });
      else await request('POST', '/admin/home-sections', { body });
      onSaved();
      onClose();
    } catch (e) {
      setErr(pesanGalat(e));
      setBusy(false);
    }
  }

  return (
    <Modal title={edit ? 'Ubah bagian beranda' : 'Bagian beranda baru'} onClose={onClose}>
      {err && <div className="error-box">{err}</div>}
      <label>
        Kode {edit && <span className="muted">(tidak dapat diubah)</span>}
        <input type="text" value={code} disabled={edit} maxLength={40} onChange={(e) => setCode(e.target.value.toLowerCase())} />
      </label>
      <label>
        Judul
        <input type="text" value={title} maxLength={100} onChange={(e) => setTitle(e.target.value)} />
      </label>
      <label>
        Jenis
        <select value={type} onChange={(e) => setType(e.target.value)}>
          {Object.entries(labelJenis).map(([k, v]) => (
            <option key={k} value={k}>
              {v}
            </option>
          ))}
        </select>
      </label>
      {!tanpaLimit.includes(type) && (
        <label>
          Batas jumlah produk (1-30, opsional)
          <input type="text" inputMode="numeric" value={limit} onChange={(e) => setLimit(e.target.value.replace(/[^0-9]/g, ''))} />
        </label>
      )}
      <label>
        Urutan
        <input type="text" inputMode="numeric" value={urut} onChange={(e) => setUrut(e.target.value.replace(/[^0-9]/g, ''))} />
      </label>
      <label style={{ flexDirection: 'row', alignItems: 'center', gap: 8 }}>
        <input type="checkbox" checked={aktif} onChange={(e) => setAktif(e.target.checked)} />
        Tampil di beranda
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
          {busy ? 'Menyimpan...' : edit ? 'Simpan perubahan' : 'Buat bagian'}
        </button>
      </div>
    </Modal>
  );
}

function TabSection() {
  const [tick, setTick] = useState(0);
  const [form, setForm] = useState<Section | 'baru' | null>(null);
  const [hapus, setHapus] = useState<Section | null>(null);
  const [err, setErr] = useState<string | null>(null);
  const muat = () => setTick((t) => t + 1);

  async function urutkan(ids: number[] | null) {
    if (!ids) return;
    setErr(null);
    try {
      await request('POST', '/admin/home-sections/reorder', { body: { ids } });
      muat();
    } catch (e) {
      setErr(pesanGalat(e));
    }
  }

  return (
    <>
      <div className="card toolbar">
        <div className="actions">
          <button className="btn primary" onClick={() => setForm('baru')}>
            Bagian baru
          </button>
        </div>
      </div>
      {err && <div className="error-box">{err}</div>}
      <div className="card">
        <Daftar<Section> path="/admin/home-sections" tick={tick}>
          {(items) =>
            items.length === 0 ? (
              <div className="muted pad">Belum ada bagian beranda.</div>
            ) : (
              <div className="table-wrap">
                <table className="table">
                  <thead>
                    <tr>
                      <th>Judul</th>
                      <th>Kode</th>
                      <th>Jenis</th>
                      <th>Batas</th>
                      <th>Status</th>
                      <th>Urutan</th>
                      <th></th>
                    </tr>
                  </thead>
                  <tbody>
                    {items.map((s, i) => (
                      <tr key={s.id}>
                        <td>{s.title}</td>
                        <td>{s.code}</td>
                        <td>{labelJenis[s.type] ?? s.type}</td>
                        <td>{s.config?.limit ?? '-'}</td>
                        <td>
                          <Tag status={s.is_active ? 'active' : 'inactive'} label={s.is_active ? 'Tampil' : 'Disembunyikan'} />
                        </td>
                        <td>
                          <div className="actions">
                            <button className="btn" disabled={i === 0} onClick={() => void urutkan(geser(items, i, -1))}>
                              Naik
                            </button>
                            <button className="btn" disabled={i === items.length - 1} onClick={() => void urutkan(geser(items, i, 1))}>
                              Turun
                            </button>
                          </div>
                        </td>
                        <td className="num">
                          <div className="actions">
                            <button className="btn" onClick={() => setForm(s)}>
                              Ubah
                            </button>
                            <button className="btn danger" onClick={() => setHapus(s)}>
                              Hapus
                            </button>
                          </div>
                        </td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            )
          }
        </Daftar>
      </div>
      {form && <FormSection awal={form === 'baru' ? null : form} onClose={() => setForm(null)} onSaved={muat} />}
      {hapus && (
        <ConfirmDialog
          title="Hapus bagian beranda"
          message={'Hapus bagian "' + hapus.title + '" dari beranda?'}
          confirmLabel="Hapus"
          onConfirm={async () => {
            await request('DELETE', '/admin/home-sections/' + hapus.id);
            muat();
          }}
          onClose={() => setHapus(null)}
        />
      )}
    </>
  );
}

// ---------------------------------------------------------------- halaman statis
type Page = { slug: string; title: string; content?: string; is_published: boolean; updated_at?: string };

function FormPage({ slug, onClose, onSaved }: { slug: string | null; onClose: () => void; onSaved: () => void }) {
  const edit = slug !== null;
  const { data, loading, error } = useFetch<Page>(edit ? '/admin/pages/' + slug : null);
  if (edit && loading) return <Modal title="Ubah halaman" onClose={onClose}><Loading /></Modal>;
  if (edit && error) return <Modal title="Ubah halaman" onClose={onClose}><ErrorBox message={error} /></Modal>;
  return <FormPageIsi awal={data} onClose={onClose} onSaved={onSaved} />;
}

function FormPageIsi({ awal, onClose, onSaved }: { awal: Page | null; onClose: () => void; onSaved: () => void }) {
  const edit = awal !== null;
  const [slug, setSlug] = useState(awal?.slug ?? '');
  const [title, setTitle] = useState(awal?.title ?? '');
  const [content, setContent] = useState(awal?.content ?? '');
  const [pub, setPub] = useState(awal?.is_published ?? true);
  const [busy, setBusy] = useState(false);
  const [err, setErr] = useState<string | null>(null);

  const salah: string[] = [];
  if (!edit && !/^[a-z0-9]+(-[a-z0-9]+)*$/.test(slug)) salah.push('Slug: huruf kecil, angka, tanda hubung (maks 100).');
  if (!title.trim() || title.trim().length > 150) salah.push('Judul wajib, maksimal 150 karakter.');
  if (!content.trim()) salah.push('Isi wajib diisi.');
  if (content.length > 100000) salah.push('Isi maksimal 100.000 karakter.');
  const valid = salah.length === 0;

  async function simpan() {
    if (!valid || busy) return;
    const body: Record<string, unknown> = { title: title.trim(), content, is_published: pub };
    setBusy(true);
    setErr(null);
    try {
      if (edit) await request('PATCH', '/admin/pages/' + awal.slug, { body });
      else await request('POST', '/admin/pages', { body: { ...body, slug } });
      onSaved();
      onClose();
    } catch (e) {
      setErr(pesanGalat(e));
      setBusy(false);
    }
  }

  return (
    <Modal title={edit ? 'Ubah halaman' : 'Halaman baru'} onClose={onClose} wide>
      {err && <div className="error-box">{err}</div>}
      <label>
        Slug {edit && <span className="muted">(tidak dapat diubah)</span>}
        <input type="text" value={slug} disabled={edit} maxLength={100} onChange={(e) => setSlug(e.target.value.toLowerCase().trim())} />
      </label>
      <label>
        Judul
        <input type="text" value={title} maxLength={150} onChange={(e) => setTitle(e.target.value)} />
      </label>
      <label>
        Isi (teks biasa; tag HTML dibersihkan server)
        <textarea rows={12} value={content} onChange={(e) => setContent(e.target.value)} />
      </label>
      <small className="muted">{content.length}/100000 karakter</small>
      <label style={{ flexDirection: 'row', alignItems: 'center', gap: 8 }}>
        <input type="checkbox" checked={pub} onChange={(e) => setPub(e.target.checked)} />
        Diterbitkan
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
          {busy ? 'Menyimpan...' : edit ? 'Simpan perubahan' : 'Buat halaman'}
        </button>
      </div>
    </Modal>
  );
}

function TabPage() {
  const [tick, setTick] = useState(0);
  const [form, setForm] = useState<string | 'baru' | null>(null);
  const [hapus, setHapus] = useState<Page | null>(null);
  const muat = () => setTick((t) => t + 1);

  return (
    <>
      <div className="card toolbar">
        <div className="actions">
          <button className="btn primary" onClick={() => setForm('baru')}>
            Halaman baru
          </button>
        </div>
      </div>
      <div className="card">
        <Daftar<Page & { id: string }> path="/admin/pages" tick={tick}>
          {(items) =>
            items.length === 0 ? (
              <div className="muted pad">Belum ada halaman statis.</div>
            ) : (
              <div className="table-wrap">
                <table className="table">
                  <thead>
                    <tr>
                      <th>Judul</th>
                      <th>Slug</th>
                      <th>Status</th>
                      <th></th>
                    </tr>
                  </thead>
                  <tbody>
                    {items.map((p) => (
                      <tr key={p.slug}>
                        <td>{p.title}</td>
                        <td>{p.slug}</td>
                        <td>
                          <Tag status={p.is_published ? 'active' : 'inactive'} label={p.is_published ? 'Terbit' : 'Draf'} />
                        </td>
                        <td className="num">
                          <div className="actions">
                            <button className="btn" onClick={() => setForm(p.slug)}>
                              Ubah
                            </button>
                            <button className="btn danger" onClick={() => setHapus(p)}>
                              Hapus
                            </button>
                          </div>
                        </td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            )
          }
        </Daftar>
      </div>
      {form && <FormPage slug={form === 'baru' ? null : form} onClose={() => setForm(null)} onSaved={muat} />}
      {hapus && (
        <ConfirmDialog
          title="Hapus halaman"
          message={'Hapus halaman "' + hapus.title + '" (' + hapus.slug + ')?'}
          confirmLabel="Hapus"
          onConfirm={async () => {
            await request('DELETE', '/admin/pages/' + hapus.slug);
            muat();
          }}
          onClose={() => setHapus(null)}
        />
      )}
    </>
  );
}

// ---------------------------------------------------------------- aplikasi ekosistem
type App = {
  id: string;
  name: string;
  slug: string;
  tagline: string | null;
  description: string | null;
  icon_url: string | null;
  banner_url: string | null;
  play_store_url: string | null;
  available: boolean;
  sort_order: number;
  is_active: boolean;
};
const PLAY = /^https:\/\/play\.google\.com\/store\/apps\/details\?id=[A-Za-z0-9._]+(&[^\s]*)?$/;

function FormApp({ awal, onClose, onSaved }: { awal: App | null; onClose: () => void; onSaved: () => void }) {
  const [cur, setCur] = useState<App | null>(awal);
  const edit = cur !== null;
  const [slug, setSlug] = useState(awal?.slug ?? '');
  const [name, setName] = useState(awal?.name ?? '');
  const [tagline, setTagline] = useState(awal?.tagline ?? '');
  const [desc, setDesc] = useState(awal?.description ?? '');
  const [play, setPlay] = useState(awal?.play_store_url ?? '');
  const [urut, setUrut] = useState(awal ? String(awal.sort_order) : '0');
  const [aktif, setAktif] = useState(awal?.is_active ?? true);
  const [icon, setIcon] = useState(awal?.icon_url ?? null);
  const [banner, setBanner] = useState(awal?.banner_url ?? null);
  const [busy, setBusy] = useState(false);
  const [err, setErr] = useState<string | null>(null);
  const [info, setInfo] = useState<string | null>(null);

  const u = Number(urut);
  const salah: string[] = [];
  if (!edit && !/^[a-z0-9]+(-[a-z0-9]+)*$/.test(slug)) salah.push('Slug: huruf kecil, angka, tanda hubung (maks 100).');
  if (!name.trim() || name.trim().length > 100) salah.push('Nama wajib, maksimal 100 karakter.');
  if (play && !PLAY.test(play.trim())) salah.push('Tautan harus alamat Play Store: https://play.google.com/store/apps/details?id=...');
  if (urut === '' || !Number.isInteger(u) || u < 0 || u > 65535) salah.push('Urutan 0-65535.');
  const valid = salah.length === 0;

  async function simpan() {
    if (!valid || busy) return;
    setBusy(true);
    setErr(null);
    setInfo(null);
    const body = {
      name: name.trim(),
      tagline: tagline.trim() || null,
      description: desc.trim() || null,
      play_store_url: play.trim() || null,
      sort_order: u,
      is_active: aktif,
    };
    try {
      if (cur) {
        await request('PATCH', '/admin/ecosystem-apps/' + cur.slug, { body });
        onSaved();
        onClose();
      } else {
        const j = await request('POST', '/admin/ecosystem-apps', { body: { ...body, slug } });
        setCur(j.data as App);
        setInfo('Aplikasi dibuat. Sekarang Anda bisa mengunggah ikon dan banner di bawah.');
        onSaved();
        setBusy(false);
      }
    } catch (e) {
      setErr(pesanGalat(e));
      setBusy(false);
    }
  }

  async function unggah(type: 'icon' | 'banner', f: File) {
    if (!cur) return;
    const form = new FormData();
    form.append('image', f);
    const j = await request('POST', '/admin/ecosystem-apps/' + cur.slug + '/image/' + type, { form });
    if (type === 'icon') setIcon(j.data?.icon_url ?? null);
    else setBanner(j.data?.banner_url ?? null);
    onSaved();
  }

  return (
    <Modal title={cur ? 'Ubah ' + cur.name : 'Aplikasi baru'} onClose={onClose} wide>
      {err && <div className="error-box">{err}</div>}
      {info && (
        <div style={{ background: '#ecfdf5', border: '1px solid #a7f3d0', color: '#065f46', padding: '10px 12px', borderRadius: 8, marginBottom: 12 }}>{info}</div>
      )}
      <label>
        Slug {edit && <span className="muted">(tidak dapat diubah)</span>}
        <input type="text" value={slug} disabled={edit} maxLength={100} onChange={(e) => setSlug(e.target.value.toLowerCase().trim())} />
      </label>
      <label>
        Nama
        <input type="text" value={name} maxLength={100} onChange={(e) => setName(e.target.value)} />
      </label>
      <label>
        Tagline (opsional)
        <input type="text" value={tagline} maxLength={150} onChange={(e) => setTagline(e.target.value)} />
      </label>
      <label>
        Deskripsi (opsional)
        <textarea rows={4} maxLength={2000} value={desc} onChange={(e) => setDesc(e.target.value)} />
      </label>
      <label>
        Tautan Play Store (opsional; kosong = belum tersedia)
        <input type="text" value={play} maxLength={255} placeholder="https://play.google.com/store/apps/details?id=..." onChange={(e) => setPlay(e.target.value)} />
      </label>
      <label>
        Urutan
        <input type="text" inputMode="numeric" value={urut} onChange={(e) => setUrut(e.target.value.replace(/[^0-9]/g, ''))} />
      </label>
      <label style={{ flexDirection: 'row', alignItems: 'center', gap: 8 }}>
        <input type="checkbox" checked={aktif} onChange={(e) => setAktif(e.target.checked)} />
        Tampil di aplikasi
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
          {cur && info ? 'Selesai' : 'Batal'}
        </button>
        <button className="btn primary" disabled={!valid || busy} onClick={() => void simpan()}>
          {busy ? 'Menyimpan...' : cur ? 'Simpan perubahan' : 'Buat aplikasi'}
        </button>
      </div>
      {cur ? (
        <>
          <GambarBox judul="Ikon" url={icon} maksKb={3072} onUpload={(f) => unggah('icon', f)} />
          <GambarBox judul="Banner" url={banner} maksKb={3072} onUpload={(f) => unggah('banner', f)} />
        </>
      ) : (
        <small className="muted">Ikon dan banner bisa diunggah setelah aplikasi dibuat.</small>
      )}
    </Modal>
  );
}

function TabApp() {
  const [tick, setTick] = useState(0);
  const [form, setForm] = useState<App | 'baru' | null>(null);
  const [hapus, setHapus] = useState<App | null>(null);
  const muat = () => setTick((t) => t + 1);
  return (
    <>
      <div className="card toolbar">
        <div className="actions">
          <button className="btn primary" onClick={() => setForm('baru')}>
            Aplikasi baru
          </button>
        </div>
      </div>
      <div className="card">
        <Daftar<App> path="/admin/ecosystem-apps" tick={tick}>
          {(items) =>
            items.length === 0 ? (
              <div className="muted pad">Belum ada aplikasi ekosistem.</div>
            ) : (
              <div className="table-wrap">
                <table className="table">
                  <thead>
                    <tr>
                      <th>Ikon</th>
                      <th>Nama</th>
                      <th>Tagline</th>
                      <th>Play Store</th>
                      <th>Status</th>
                      <th className="num">Urutan</th>
                      <th></th>
                    </tr>
                  </thead>
                  <tbody>
                    {items.map((a) => (
                      <tr key={a.id}>
                        <td>{a.icon_url ? <img src={a.icon_url} alt="" style={{ height: 32, borderRadius: 6 }} /> : '-'}</td>
                        <td>
                          {a.name}
                          <div className="muted">{a.slug}</div>
                        </td>
                        <td>{a.tagline ?? '-'}</td>
                        <td>{a.available ? 'Tersedia' : 'Belum tersedia'}</td>
                        <td>
                          <Tag status={a.is_active ? 'active' : 'inactive'} label={a.is_active ? 'Tampil' : 'Disembunyikan'} />
                        </td>
                        <td className="num">{a.sort_order}</td>
                        <td className="num">
                          <div className="actions">
                            <button className="btn" onClick={() => setForm(a)}>
                              Ubah
                            </button>
                            <button className="btn danger" onClick={() => setHapus(a)}>
                              Hapus
                            </button>
                          </div>
                        </td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            )
          }
        </Daftar>
      </div>
      {form && <FormApp awal={form === 'baru' ? null : form} onClose={() => setForm(null)} onSaved={muat} />}
      {hapus && (
        <ConfirmDialog
          title="Hapus aplikasi"
          message={'Hapus aplikasi "' + hapus.name + '" (' + hapus.slug + ')? Ikon dan banner ikut terhapus.'}
          confirmLabel="Hapus"
          onConfirm={async () => {
            await request('DELETE', '/admin/ecosystem-apps/' + hapus.slug);
            muat();
          }}
          onClose={() => setHapus(null)}
        />
      )}
    </>
  );
}

// ---------------------------------------------------------------- halaman utama
export default function Content() {
  const [tab, setTab] = useState<'banner' | 'beranda' | 'halaman' | 'aplikasi'>('banner');
  return (
    <div>
      <PageTitle title="Konten" />
      <Tabs
        value={tab}
        items={[
          ['banner', 'Banner'],
          ['beranda', 'Bagian beranda'],
          ['halaman', 'Halaman statis'],
          ['aplikasi', 'Aplikasi ekosistem'],
        ]}
        onChange={setTab}
      />
      {tab === 'banner' && <TabBanner />}
      {tab === 'beranda' && <TabSection />}
      {tab === 'halaman' && <TabPage />}
      {tab === 'aplikasi' && <TabApp />}
    </div>
  );
}