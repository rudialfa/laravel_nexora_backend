import { useCallback, useEffect, useRef, useState, type ChangeEvent, type FormEvent } from 'react';
import { ambilBlob, request, toPage } from '../api';
import { daftarGalat, pesanGalat } from '../errors';
import { waktu } from '../format';
import { useList } from '../hooks';
import { ErrorBox, Loading, PageTitle } from '../ui';

// eslint-disable-next-line @typescript-eslint/no-explicit-any
type Longgar = Record<string, any>;

type Pesan = {
  id: string;
  side: string;
  mine: boolean;
  type: string;
  body: string | null;
  image: { url: string; size_bytes: number } | null;
  sent_at: string | null;
  read_at: string | null;
};

function namaLawan(c: Longgar): string {
  const l = (c.counterpart ?? c.other ?? c.buyer ?? c.participant ?? c.lawan ?? {}) as Longgar;
  return String(l.name ?? c.buyer_name ?? c.name ?? 'Pembeli');
}

function belumDibaca(c: Longgar): number {
  return Number(c.unread_count ?? c.unread ?? 0);
}

function cuplikan(c: Longgar): string {
  const m = (c.last_message ?? c.latest_message ?? {}) as Longgar;
  if (m.image && !m.body) return '[Foto]';
  return String(m.body ?? c.last_message_preview ?? '');
}

function waktuTerakhir(c: Longgar): string | null {
  const m = (c.last_message ?? c.latest_message ?? {}) as Longgar;
  return (m.sent_at ?? c.last_message_at ?? null) as string | null;
}

export default function Chat() {
  const [pilih, setPilih] = useState<{ id: string; nama: string } | null>(null);
  const [belum, setBelum] = useState(false);
  const { items, loading, error, reload } = useList<Longgar>('/seller/conversations', { unread: belum ? '1' : undefined });

  const reloadRef = useRef(reload);
  reloadRef.current = reload;
  useEffect(() => {
    const t = setInterval(() => {
      if (!document.hidden) reloadRef.current();
    }, 20000);
    return () => clearInterval(t);
  }, []);

  return (
    <div>
      <PageTitle title="Chat pembeli">
        <label className="check">
          <input type="checkbox" checked={belum} onChange={(e) => setBelum(e.target.checked)} /> Hanya belum dibaca
        </label>
        <button className="btn" onClick={reload}>
          Muat ulang
        </button>
      </PageTitle>
      <div className="chat-wrap">
        <div className={'card chat-daftar' + (pilih ? ' sembunyi-kecil' : '')}>
          {error && <ErrorBox message={error} onRetry={reload} />}
          {loading && items.length === 0 && <Loading />}
          {!loading && !error && items.length === 0 && <p className="muted pad">Belum ada percakapan.</p>}
          {items.map((c) => {
            const id = String(c.id);
            const n = belumDibaca(c);
            return (
              <button key={id} className={'chat-baris' + (pilih?.id === id ? ' aktif' : '')} onClick={() => setPilih({ id, nama: namaLawan(c) })}>
                <div className="row between">
                  <b>{namaLawan(c)}</b>
                  {n > 0 && <span className="badge warn">{n}</span>}
                </div>
                <div className="muted potong">{cuplikan(c) || '-'}</div>
                <small className="muted">{waktu(waktuTerakhir(c))}</small>
              </button>
            );
          })}
        </div>
        <div className={'card chat-utas' + (pilih ? '' : ' sembunyi-kecil')}>
          {pilih ? <Utas key={pilih.id} id={pilih.id} nama={pilih.nama} onBack={() => setPilih(null)} onChanged={reload} /> : <p className="muted pad">Pilih percakapan di sebelah kiri.</p>}
        </div>
      </div>
    </div>
  );
}

function FotoChat({ url }: { url: string }) {
  const [src, setSrc] = useState<string | null>(null);
  const [gagal, setGagal] = useState(false);
  useEffect(() => {
    let batal = false;
    let objek: string | null = null;
    ambilBlob(url)
      .then((b) => {
        if (batal) return;
        objek = URL.createObjectURL(b);
        setSrc(objek);
      })
      .catch(() => {
        if (!batal) setGagal(true);
      });
    return () => {
      batal = true;
      if (objek) URL.revokeObjectURL(objek);
    };
  }, [url]);
  if (gagal) return <small className="muted">[Foto tidak dapat dimuat]</small>;
  if (!src) return <small className="muted">Memuat foto...</small>;
  return <img className="foto-chat" src={src} alt="Foto dari chat" onClick={() => window.open(src, '_blank')} />;
}

function Utas({ id, nama, onBack, onChanged }: { id: string; nama: string; onBack: () => void; onChanged: () => void }) {
  const [pesan, setPesan] = useState<Pesan[]>([]);
  const [adaLama, setAdaLama] = useState(false);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);
  const [teks, setTeks] = useState('');
  const [foto, setFoto] = useState<File | null>(null);
  const [kirimGalat, setKirimGalat] = useState<string[]>([]);
  const [mengirim, setMengirim] = useState(false);
  const bawah = useRef<HTMLDivElement | null>(null);
  const turun = useRef(true);

  const cb = useRef(onChanged);
  cb.current = onChanged;
  const tandaiBaca = useCallback(() => {
    request('POST', '/conversations/' + id + '/read')
      .then(() => cb.current())
      .catch(() => undefined);
  }, [id]);

  const gabung = useCallback((baru: Pesan[]) => {
    setPesan((lama) => {
      const ada = new Set(lama.map((p) => p.id));
      const tambah = baru.filter((p) => !ada.has(p.id));
      return tambah.length === 0 ? lama : [...lama, ...tambah];
    });
  }, []);

  useEffect(() => {
    let batal = false;
    request('GET', '/conversations/' + id + '/messages', { query: { limit: 30 } })
      .then((json) => {
        if (batal) return;
        const p = toPage<Pesan>(json);
        setPesan(p.items);
        setAdaLama(Boolean((json.meta as Longgar | undefined)?.has_more));
        if (Number((json.meta as Longgar | undefined)?.unread_count ?? 0) > 0) tandaiBaca();
      })
      .catch((e) => {
        if (!batal) setError(pesanGalat(e));
      })
      .finally(() => {
        if (!batal) setLoading(false);
      });
    return () => {
      batal = true;
    };
  }, [id, tandaiBaca]);

  const terakhirId = pesan.length > 0 ? pesan[pesan.length - 1].id : null;

  useEffect(() => {
    if (!terakhirId) return;
    const t = setInterval(() => {
      if (document.hidden) return;
      request('GET', '/conversations/' + id + '/messages', { query: { after: terakhirId, limit: 50 } })
        .then((json) => {
          const baru = toPage<Pesan>(json).items;
          if (baru.length > 0) {
            turun.current = true;
            gabung(baru);
            if (baru.some((p) => !p.mine)) tandaiBaca();
          }
        })
        .catch(() => undefined);
    }, 8000);
    return () => clearInterval(t);
  }, [id, terakhirId, gabung, tandaiBaca]);

  useEffect(() => {
    if (turun.current) bawah.current?.scrollIntoView({ block: 'end' });
  }, [pesan]);

  async function muatLama() {
    if (pesan.length === 0) return;
    try {
      const json = await request('GET', '/conversations/' + id + '/messages', { query: { before: pesan[0].id, limit: 30 } });
      turun.current = false;
      const lama = toPage<Pesan>(json).items;
      setPesan((x) => [...lama, ...x]);
      setAdaLama(Boolean((json.meta as Longgar | undefined)?.has_more));
    } catch (e) {
      setError(pesanGalat(e));
    }
  }

  function pilihFoto(e: ChangeEvent<HTMLInputElement>) {
    const f = e.target.files?.[0] ?? null;
    e.target.value = '';
    if (!f) return;
    if (!['image/jpeg', 'image/png', 'image/webp'].includes(f.type)) {
      setKirimGalat(['Foto harus berformat JPG, PNG, atau WEBP.']);
      return;
    }
    if (f.size > 5 * 1024 * 1024) {
      setKirimGalat(['Ukuran foto maksimal 5 MB.']);
      return;
    }
    setKirimGalat([]);
    setFoto(f);
  }

  async function kirim(e: FormEvent) {
    e.preventDefault();
    if (mengirim || (teks.trim() === '' && !foto)) return;
    setMengirim(true);
    setKirimGalat([]);
    try {
      let json;
      if (foto) {
        const form = new FormData();
        if (teks.trim() !== '') form.append('body', teks.trim());
        form.append('photo', foto);
        json = await request('POST', '/conversations/' + id + '/messages', { form });
      } else {
        json = await request('POST', '/conversations/' + id + '/messages', { body: { body: teks.trim() } });
      }
      turun.current = true;
      gabung([json.data as Pesan]);
      setTeks('');
      setFoto(null);
      onChanged();
    } catch (err) {
      setKirimGalat(daftarGalat(err));
    } finally {
      setMengirim(false);
    }
  }

  return (
    <div className="utas">
      <div className="utas-kepala row">
        <button className="btn sm tombol-kembali" onClick={onBack}>
          Kembali
        </button>
        <b>{nama}</b>
      </div>
      <div className="utas-isi">
        {loading && <Loading />}
        {error && <ErrorBox message={error} />}
        {adaLama && (
          <button className="btn sm" onClick={() => void muatLama()}>
            Muat pesan lebih lama
          </button>
        )}
        {pesan.map((p) => (
          <div key={p.id} className={'gelembung ' + (p.mine ? 'saya' : 'lawan')}>
            {p.image && <FotoChat url={p.image.url} />}
            {p.body && <div className="pre">{p.body}</div>}
            <small className="muted">
              {waktu(p.sent_at)}
              {p.mine && p.read_at ? ' - dibaca' : ''}
            </small>
          </div>
        ))}
        <div ref={bawah} />
      </div>
      <form className="utas-kirim" onSubmit={kirim}>
        {kirimGalat.length > 0 && <div className="error-box col">{kirimGalat.map((m) => <span key={m}>{m}</span>)}</div>}
        {foto && (
          <div className="row">
            <span className="chip">{foto.name}</span>
            <button type="button" className="btn sm" onClick={() => setFoto(null)}>
              Batal foto
            </button>
          </div>
        )}
        <div className="row" style={{ flexWrap: 'nowrap' }}>
          <label className="btn">
            Foto
            <input type="file" accept="image/jpeg,image/png,image/webp" hidden onChange={pilihFoto} />
          </label>
          <input value={teks} onChange={(e) => setTeks(e.target.value)} maxLength={2000} placeholder="Tulis pesan..." />
          <button className="btn primary" type="submit" disabled={mengirim || (teks.trim() === '' && !foto)}>
            {mengirim ? '...' : 'Kirim'}
          </button>
        </div>
      </form>
    </div>
  );
}