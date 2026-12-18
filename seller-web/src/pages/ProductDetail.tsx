import { useState, type ChangeEvent, type FormEvent } from 'react';
import { useNavigate, useParams } from 'react-router-dom';
import { request } from '../api';
import { useAuth } from '../auth';
import { daftarGalat, pesanGalat } from '../errors';
import { bilangan, kelasStatusProduk, labelStatusProduk, rupiah } from '../format';
import { useFetch } from '../hooks';
import { BrandPicker, KategoriSelect } from '../katalog';
import { Badge, ConfirmDialog, ErrorBox, ErrorList, Field, Loading, Modal, PageTitle } from '../ui';
import { dariVarianApi, opsiKeTeks, payloadVarian, varianKosong, VarianFields, type VarianIsian } from '../varian';

type Varian = {
  id: string;
  name: string | null;
  sku: string | null;
  options: unknown;
  price: number;
  discount_price: number | null;
  weight_gram: number;
  stock?: number;
  is_active?: boolean;
  // eslint-disable-next-line @typescript-eslint/no-explicit-any
  [k: string]: any;
};
type Gambar = { id: string; url: string };
type Detail = {
  id: string;
  name: string;
  description: string | null;
  status: string;
  category?: { id: string; name: string } | null;
  brand?: { id: string; name: string } | null;
  images?: Gambar[];
  variants?: Varian[];
  total_stock?: number;
  sold_count: number;
};

const MAKS_FOTO = 5 * 1024 * 1024;

export default function ProductDetail() {
  const { id = '' } = useParams();
  const navigate = useNavigate();
  const { me } = useAuth();
  const [tick, setTick] = useState(0);
  const { data: p, loading, error } = useFetch<Detail>('/seller/products/' + id, tick);
  const reload = () => setTick((t) => t + 1);
  const bisaUbah = me?.store.status === 'active';

  const [edit, setEdit] = useState(false);
  const [varianForm, setVarianForm] = useState<{ v: Varian | null } | null>(null);
  const [stokUntuk, setStokUntuk] = useState<Varian | null>(null);
  const [hapusVarian, setHapusVarian] = useState<Varian | null>(null);
  const [hapusProduk, setHapusProduk] = useState(false);
  const [hapusFoto, setHapusFoto] = useState<Gambar | null>(null);
  const [aksiGalat, setAksiGalat] = useState<string | null>(null);
  const [mengunggah, setMengunggah] = useState(false);

  if (loading && !p) return <Loading />;
  if (error) return <ErrorBox message={error} onRetry={reload} />;
  if (!p) return null;

  const varian = p.variants ?? [];
  const foto = p.images ?? [];

  async function ubahStatus(aksi: 'publish' | 'unpublish') {
    setAksiGalat(null);
    try {
      await request('POST', '/seller/products/' + id + '/' + aksi);
      reload();
    } catch (e) {
      setAksiGalat(pesanGalat(e));
    }
  }

  async function unggah(e: ChangeEvent<HTMLInputElement>) {
    const berkas = e.target.files?.[0];
    e.target.value = '';
    if (!berkas) return;
    setAksiGalat(null);
    if (!['image/jpeg', 'image/png', 'image/webp'].includes(berkas.type)) {
      setAksiGalat('Foto harus berformat JPG, PNG, atau WEBP.');
      return;
    }
    if (berkas.size > MAKS_FOTO) {
      setAksiGalat('Ukuran foto maksimal 5 MB.');
      return;
    }
    setMengunggah(true);
    try {
      const form = new FormData();
      form.append('image', berkas);
      await request('POST', '/seller/products/' + id + '/images', { form });
      reload();
    } catch (err) {
      setAksiGalat(pesanGalat(err));
    } finally {
      setMengunggah(false);
    }
  }

  return (
    <div>
      <PageTitle title={p.name}>
        <button className="btn" onClick={() => navigate('/produk')}>
          Kembali
        </button>
      </PageTitle>
      {!bisaUbah && <div className="error-box">Toko sedang tidak aktif, perubahan produk dinonaktifkan.</div>}
      {aksiGalat && <ErrorBox message={aksiGalat} />}

      <div className="card pad stack">
        <div className="row between">
          <div className="row">
            <Badge kelas={kelasStatusProduk[p.status] ?? 'info'} label={labelStatusProduk[p.status] ?? p.status} />
            <span className="muted">
              Terjual {bilangan(p.sold_count)} - Stok {p.total_stock === undefined ? '-' : bilangan(p.total_stock)}
            </span>
          </div>
          {bisaUbah && (
            <div className="row">
              <button className="btn" onClick={() => setEdit(true)}>
                Ubah data
              </button>
              {p.status === 'active' ? (
                <button className="btn" onClick={() => void ubahStatus('unpublish')}>
                  Sembunyikan
                </button>
              ) : (
                p.status !== 'suspended' && (
                  <button className="btn primary" onClick={() => void ubahStatus('publish')}>
                    Tayangkan
                  </button>
                )
              )}
              <button className="btn danger" onClick={() => setHapusProduk(true)}>
                Hapus
              </button>
            </div>
          )}
        </div>
        {p.status === 'draft' && foto.length === 0 && <p className="muted">Tambahkan minimal satu foto sebelum menayangkan produk.</p>}
        <dl className="info">
          <div className="info-row">
            <dt>Kategori</dt>
            <dd>{p.category?.name ?? '-'}</dd>
          </div>
          <div className="info-row">
            <dt>Brand</dt>
            <dd>{p.brand?.name ?? '-'}</dd>
          </div>
          <div className="info-row">
            <dt>Deskripsi</dt>
            <dd className="pre">{p.description || '-'}</dd>
          </div>
        </dl>
      </div>

      <div className="card pad stack">
        <div className="row between">
          <h2>Foto produk</h2>
          {bisaUbah && (
            <label className={'btn' + (mengunggah ? ' disabled' : '')}>
              {mengunggah ? 'Mengunggah...' : 'Tambah foto'}
              <input type="file" accept="image/jpeg,image/png,image/webp" hidden disabled={mengunggah} onChange={(e) => void unggah(e)} />
            </label>
          )}
        </div>
        {foto.length === 0 ? (
          <p className="muted">Belum ada foto. JPG, PNG, atau WEBP, maksimal 5 MB.</p>
        ) : (
          <div className="galeri">
            {foto.map((g) => (
              <div key={g.id} className="foto">
                <img src={g.url} alt="" />
                {bisaUbah && (
                  <button className="btn sm danger" onClick={() => setHapusFoto(g)}>
                    Hapus
                  </button>
                )}
              </div>
            ))}
          </div>
        )}
      </div>

      <div className="card pad stack">
        <div className="row between">
          <h2>Varian dan stok</h2>
          {bisaUbah && (
            <button className="btn" onClick={() => setVarianForm({ v: null })}>
              Tambah varian
            </button>
          )}
        </div>
        <div className="table-wrap">
          <table className="table">
            <thead>
              <tr>
                <th>Varian</th>
                <th>Harga</th>
                <th>Berat</th>
                <th>Stok</th>
                <th>Status</th>
                <th />
              </tr>
            </thead>
            <tbody>
              {varian.map((v) => (
                <tr key={v.id}>
                  <td>
                    <b>{v.name || '(tanpa nama)'}</b>
                    {v.sku && <div className="muted">SKU {v.sku}</div>}
                    {opsiKeTeks(v.options) && <div className="muted">{opsiKeTeks(v.options)}</div>}
                  </td>
                  <td>
                    {v.discount_price ? (
                      <>
                        <s className="muted">{rupiah(v.price)}</s> {rupiah(v.discount_price)}
                      </>
                    ) : (
                      rupiah(v.price)
                    )}
                  </td>
                  <td>{bilangan(v.weight_gram)} g</td>
                  <td>{v.stock === undefined ? '-' : bilangan(v.stock)}</td>
                  <td>{v.is_active === false ? 'Nonaktif' : 'Aktif'}</td>
                  <td>
                    {bisaUbah && (
                      <div className="row">
                        <button className="btn sm" onClick={() => setStokUntuk(v)}>
                          Stok
                        </button>
                        <button className="btn sm" onClick={() => setVarianForm({ v })}>
                          Ubah
                        </button>
                        {varian.length > 1 && (
                          <button className="btn sm danger" onClick={() => setHapusVarian(v)}>
                            Hapus
                          </button>
                        )}
                      </div>
                    )}
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      </div>

      {edit && <EditProduk p={p} onClose={() => setEdit(false)} onSaved={() => { setEdit(false); reload(); }} />}
      {varianForm && (
        <VarianDialog
          produkId={id}
          v={varianForm.v}
          onClose={() => setVarianForm(null)}
          onSaved={() => { setVarianForm(null); reload(); }}
        />
      )}
      {stokUntuk && (
        <StokDialog
          produkId={id}
          v={stokUntuk}
          onClose={() => setStokUntuk(null)}
          onSaved={() => { setStokUntuk(null); reload(); }}
        />
      )}
      {hapusVarian && (
        <ConfirmDialog
          title="Hapus varian"
          danger
          confirmLabel="Hapus varian"
          message={<>Hapus varian <b>{hapusVarian.name || '(tanpa nama)'}</b>? Tindakan ini tidak bisa dibatalkan.</>}
          onConfirm={async () => {
            await request('DELETE', '/seller/products/' + id + '/variants/' + hapusVarian.id);
            reload();
          }}
          onClose={() => setHapusVarian(null)}
        />
      )}
      {hapusFoto && (
        <ConfirmDialog
          title="Hapus foto"
          danger
          confirmLabel="Hapus foto"
          message="Foto ini akan dihapus dari produk."
          onConfirm={async () => {
            await request('DELETE', '/seller/products/' + id + '/images/' + hapusFoto.id);
            reload();
          }}
          onClose={() => setHapusFoto(null)}
        />
      )}
      {hapusProduk && (
        <ConfirmDialog
          title="Hapus produk"
          danger
          confirmLabel="Hapus produk"
          message={<>Hapus produk <b>{p.name}</b>? Tindakan ini tidak bisa dibatalkan.</>}
          onConfirm={async () => {
            await request('DELETE', '/seller/products/' + id);
            navigate('/produk', { replace: true });
          }}
          onClose={() => setHapusProduk(false)}
        />
      )}
    </div>
  );
}

function EditProduk({ p, onClose, onSaved }: { p: Detail; onClose: () => void; onSaved: () => void }) {
  const [name, setName] = useState(p.name);
  const [description, setDescription] = useState(p.description ?? '');
  const [kategori, setKategori] = useState(p.category?.id ?? '');
  const [brand, setBrand] = useState({ id: p.brand?.id ?? '', nama: p.brand?.name ?? '' });
  const [busy, setBusy] = useState(false);
  const [galat, setGalat] = useState<string[]>([]);

  async function kirim(e: FormEvent) {
    e.preventDefault();
    setBusy(true);
    setGalat([]);
    try {
      await request('PATCH', '/seller/products/' + p.id, {
        body: {
          name: name.trim(),
          description: description.trim() === '' ? null : description.trim(),
          category_id: kategori,
          brand_id: brand.id === '' ? null : brand.id,
        },
      });
      onSaved();
    } catch (err) {
      setGalat(daftarGalat(err));
      setBusy(false);
    }
  }

  return (
    <Modal title="Ubah data produk" onClose={() => !busy && onClose()}>
      <form className="stack" onSubmit={kirim}>
        <Field label="Nama produk">
          <input value={name} onChange={(e) => setName(e.target.value)} minLength={3} maxLength={150} required />
        </Field>
        <KategoriSelect value={kategori} onChange={setKategori} />
        <BrandPicker value={brand.id} nama={brand.nama} onChange={(id, nama) => setBrand({ id, nama })} />
        <Field label="Deskripsi">
          <textarea rows={5} value={description} onChange={(e) => setDescription(e.target.value)} maxLength={5000} />
        </Field>
        <ErrorList items={galat} />
        <div className="actions">
          <button type="button" className="btn" onClick={onClose} disabled={busy}>
            Batal
          </button>
          <button className="btn primary" type="submit" disabled={busy || !kategori}>
            {busy ? 'Menyimpan...' : 'Simpan'}
          </button>
        </div>
      </form>
    </Modal>
  );
}

function VarianDialog({ produkId, v, onClose, onSaved }: { produkId: string; v: Varian | null; onClose: () => void; onSaved: () => void }) {
  const [nilai, setNilai] = useState<VarianIsian>(v ? dariVarianApi(v) : varianKosong());
  const [busy, setBusy] = useState(false);
  const [galat, setGalat] = useState<string[]>([]);
  const mode = v ? 'ubah' : 'buat';

  async function kirim(e: FormEvent) {
    e.preventDefault();
    setBusy(true);
    setGalat([]);
    try {
      const body = payloadVarian(nilai, mode);
      if (v) await request('PATCH', '/seller/products/' + produkId + '/variants/' + v.id, { body });
      else await request('POST', '/seller/products/' + produkId + '/variants', { body });
      onSaved();
    } catch (err) {
      setGalat(daftarGalat(err));
      setBusy(false);
    }
  }

  return (
    <Modal title={v ? 'Ubah varian' : 'Tambah varian'} onClose={() => !busy && onClose()} wide>
      <form className="stack" onSubmit={kirim}>
        <VarianFields nilai={nilai} onChange={setNilai} mode={mode} />
        <ErrorList items={galat} />
        <div className="actions">
          <button type="button" className="btn" onClick={onClose} disabled={busy}>
            Batal
          </button>
          <button className="btn primary" type="submit" disabled={busy}>
            {busy ? 'Menyimpan...' : 'Simpan'}
          </button>
        </div>
      </form>
    </Modal>
  );
}

function StokDialog({ produkId, v, onClose, onSaved }: { produkId: string; v: Varian; onClose: () => void; onSaved: () => void }) {
  const [arah, setArah] = useState<'tambah' | 'kurang'>('tambah');
  const [jumlah, setJumlah] = useState('');
  const [catatan, setCatatan] = useState('');
  const [busy, setBusy] = useState(false);
  const [galat, setGalat] = useState<string[]>([]);

  async function kirim(e: FormEvent) {
    e.preventDefault();
    const n = Number(jumlah);
    if (!Number.isInteger(n) || n < 1) {
      setGalat(['Jumlah harus bilangan bulat minimal 1.']);
      return;
    }
    setBusy(true);
    setGalat([]);
    try {
      const body: Record<string, unknown> = { delta: arah === 'tambah' ? n : -n };
      if (catatan.trim() !== '') body.note = catatan.trim();
      await request('POST', '/seller/products/' + produkId + '/variants/' + v.id + '/stock', { body });
      onSaved();
    } catch (err) {
      setGalat(daftarGalat(err));
      setBusy(false);
    }
  }

  return (
    <Modal title={'Atur stok: ' + (v.name || 'varian')} onClose={() => !busy && onClose()}>
      <form className="stack" onSubmit={kirim}>
        <p className="muted">Stok saat ini: {v.stock === undefined ? '-' : bilangan(v.stock)}</p>
        <div className="row">
          <label className="check">
            <input type="radio" checked={arah === 'tambah'} onChange={() => setArah('tambah')} /> Tambah
          </label>
          <label className="check">
            <input type="radio" checked={arah === 'kurang'} onChange={() => setArah('kurang')} /> Kurangi
          </label>
        </div>
        <Field label="Jumlah">
          <input inputMode="numeric" value={jumlah} onChange={(e) => setJumlah(e.target.value.replace(/\D/g, ''))} required />
        </Field>
        <Field label="Catatan (opsional)">
          <input value={catatan} onChange={(e) => setCatatan(e.target.value)} maxLength={200} />
        </Field>
        <ErrorList items={galat} />
        <div className="actions">
          <button type="button" className="btn" onClick={onClose} disabled={busy}>
            Batal
          </button>
          <button className="btn primary" type="submit" disabled={busy}>
            {busy ? 'Menyimpan...' : 'Simpan stok'}
          </button>
        </div>
      </form>
    </Modal>
  );
}