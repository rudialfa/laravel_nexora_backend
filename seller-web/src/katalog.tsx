import { useMemo, useState } from 'react';
import { useDebounced, useFetch } from './hooks';
import { Field } from './ui';

type KategoriNode = { id: string; name: string; children?: KategoriNode[] };
type Opsi = { id: string; label: string };

function ratakan(node: KategoriNode[], awalan: string, hasil: Opsi[]): Opsi[] {
  for (const n of node) {
    const label = awalan ? awalan + ' > ' + n.name : n.name;
    hasil.push({ id: n.id, label });
    if (n.children && n.children.length > 0) ratakan(n.children, label, hasil);
  }
  return hasil;
}

export function KategoriSelect({ value, onChange, error }: { value: string; onChange: (id: string) => void; error?: string }) {
  const { data, loading, error: galat } = useFetch<KategoriNode[]>('/categories');
  const opsi = useMemo(() => ratakan(data ?? [], '', []), [data]);
  return (
    <Field label="Kategori" error={error ?? galat ?? undefined}>
      <select value={value} onChange={(e) => onChange(e.target.value)} disabled={loading}>
        <option value="">{loading ? 'Memuat kategori...' : 'Pilih kategori'}</option>
        {opsi.map((o) => (
          <option key={o.id} value={o.id}>
            {o.label}
          </option>
        ))}
      </select>
    </Field>
  );
}

type BrandItem = { id: string; name: string };

/** Brand opsional: ketik minimal 2 huruf untuk mencari, lalu pilih dari hasilnya. */
export function BrandPicker({
  value,
  nama,
  onChange,
}: {
  value: string;
  nama: string;
  onChange: (id: string, nama: string) => void;
}) {
  const [q, setQ] = useState('');
  const cari = useDebounced(q.trim(), 350);
  const path = cari.length >= 2 ? '/brands?q=' + encodeURIComponent(cari) + '&per_page=10' : null;
  const { data, loading } = useFetch<BrandItem[]>(path);

  if (value) {
    return (
      <Field label="Brand (opsional)">
        <div className="row">
          <span className="chip">{nama || 'Brand terpilih'}</span>
          <button type="button" className="btn sm" onClick={() => onChange('', '')}>
            Hapus brand
          </button>
        </div>
      </Field>
    );
  }

  return (
    <Field label="Brand (opsional)" hint="Ketik minimal 2 huruf untuk mencari brand.">
      <input value={q} onChange={(e) => setQ(e.target.value)} placeholder="Cari brand..." />
      {path && loading && <small className="muted">Mencari...</small>}
      {data && data.length > 0 && (
        <div className="pilihan">
          {data.map((b) => (
            <button
              type="button"
              key={b.id}
              className="btn sm"
              onClick={() => {
                onChange(b.id, b.name);
                setQ('');
              }}
            >
              {b.name}
            </button>
          ))}
        </div>
      )}
      {data && data.length === 0 && path && !loading && <small className="muted">Brand tidak ditemukan.</small>}
    </Field>
  );
}