import { useState, type FormEvent } from 'react';
import { useNavigate } from 'react-router-dom';
import { request } from '../api';
import { daftarGalat } from '../errors';
import { BrandPicker, KategoriSelect } from '../katalog';
import { ErrorList, Field, PageTitle } from '../ui';
import { payloadVarian, varianKosong, VarianFields, type VarianIsian } from '../varian';

export default function ProductNew() {
  const navigate = useNavigate();
  const [name, setName] = useState('');
  const [description, setDescription] = useState('');
  const [kategori, setKategori] = useState('');
  const [brand, setBrand] = useState({ id: '', nama: '' });
  const [varian, setVarian] = useState<VarianIsian[]>([varianKosong()]);
  const [busy, setBusy] = useState(false);
  const [galat, setGalat] = useState<string[]>([]);

  function ubahVarian(i: number, n: VarianIsian) {
    setVarian((v) => v.map((x, j) => (j === i ? n : x)));
  }

  async function kirim(e: FormEvent) {
    e.preventDefault();
    if (busy) return;
    setBusy(true);
    setGalat([]);
    try {
      const body: Record<string, unknown> = {
        name: name.trim(),
        category_id: kategori,
        variants: varian.map((v) => payloadVarian(v, 'buat')),
      };
      if (description.trim() !== '') body.description = description.trim();
      if (brand.id) body.brand_id = brand.id;
      const json = await request('POST', '/seller/products', { body });
      navigate('/produk/' + (json.data.id as string), { replace: true });
    } catch (err) {
      setGalat(daftarGalat(err));
      setBusy(false);
    }
  }

  return (
    <form onSubmit={kirim}>
      <PageTitle title="Tambah produk">
        <button type="button" className="btn" onClick={() => navigate('/produk')}>
          Batal
        </button>
      </PageTitle>
      <div className="card pad stack">
        <h2>Data produk</h2>
        <Field label="Nama produk">
          <input value={name} onChange={(e) => setName(e.target.value)} minLength={3} maxLength={150} required />
        </Field>
        <KategoriSelect value={kategori} onChange={setKategori} />
        <BrandPicker value={brand.id} nama={brand.nama} onChange={(id, nama) => setBrand({ id, nama })} />
        <Field label="Deskripsi (opsional)">
          <textarea rows={5} value={description} onChange={(e) => setDescription(e.target.value)} maxLength={5000} />
        </Field>
      </div>
      {varian.map((v, i) => (
        <div key={i} className="card pad stack">
          <div className="row between">
            <h2>Varian {i + 1}</h2>
            {varian.length > 1 && (
              <button type="button" className="btn sm danger" onClick={() => setVarian((x) => x.filter((_, j) => j !== i))}>
                Hapus varian
              </button>
            )}
          </div>
          <VarianFields nilai={v} onChange={(n) => ubahVarian(i, n)} mode="buat" />
        </div>
      ))}
      <div className="row">
        <button type="button" className="btn" onClick={() => setVarian((v) => [...v, varianKosong()])}>
          Tambah varian
        </button>
      </div>
      <ErrorList items={galat} />
      <div className="actions">
        <button className="btn primary" type="submit" disabled={busy || !kategori}>
          {busy ? 'Menyimpan...' : 'Simpan sebagai draf'}
        </button>
      </div>
      <p className="muted">Produk disimpan sebagai draf. Setelah itu Anda bisa menambah foto lalu menayangkannya.</p>
    </form>
  );
}