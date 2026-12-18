import { useEffect, useRef } from 'react';
import { useNavigate, useParams } from 'react-router-dom';
import { Utas } from '../chat';
import { waktu } from '../format';
import { useJudul, useList } from '../hooks';
import { Gambar } from '../kartu';
import { ErrorBox, Loading } from '../ui';

type Percakapan = {
  id: string;
  counterpart: { name: string | null; slug?: string | null; logo_url?: string | null };
  unread_count: number;
  last_message: { mine: boolean; preview: string | null; has_image: boolean; sent_at: string | null } | null;
  last_message_at: string | null;
};

export default function ChatPage() {
  useJudul('Chat');
  const { id } = useParams();
  const nav = useNavigate();
  const { items, loading, error, reload } = useList<Percakapan>('/conversations', {}, 30);

  const reloadRef = useRef(reload);
  reloadRef.current = reload;
  useEffect(() => {
    const t = setInterval(() => {
      if (!document.hidden) reloadRef.current();
    }, 20000);
    return () => clearInterval(t);
  }, []);

  const dipilih = items.find((c) => c.id === id);
  const nama = dipilih?.counterpart.name ?? 'Penjual';

  return (
    <div>
      <h1 className="bagian-judul">Chat dengan penjual</h1>
      <div className="chat-wrap">
        <div className={'card chat-daftar' + (id ? ' sembunyi-kecil' : '')}>
          {error && <ErrorBox message={error} onRetry={reload} />}
          {loading && items.length === 0 && <Loading />}
          {!loading && !error && items.length === 0 && !id && <p className="muted pad">Belum ada percakapan. Mulai dari tombol "Chat penjual" di halaman produk atau toko.</p>}
          {items.map((c) => (
            <button key={c.id} className={'chat-baris' + (c.id === id ? ' aktif' : '')} onClick={() => nav('/chat/' + c.id)}>
              <div className="row between">
                <span className="row">
                  <Gambar src={c.counterpart.logo_url} nama={c.counterpart.name ?? '?'} kelas="toko-logo kecil" />
                  <b>{c.counterpart.name}</b>
                </span>
                {c.unread_count > 0 && <span className="badge bad">{c.unread_count}</span>}
              </div>
              <div className="muted potong">{c.last_message ? (c.last_message.preview ?? (c.last_message.has_image ? '[Foto]' : '')) : '-'}</div>
              <small className="muted">{waktu(c.last_message_at)}</small>
            </button>
          ))}
        </div>
        <div className={'card chat-utas' + (id ? '' : ' sembunyi-kecil')}>
          {id ? <Utas key={id} id={id} nama={nama} onBack={() => nav('/chat')} onChanged={reload} /> : <p className="muted pad">Pilih percakapan di sebelah kiri.</p>}
        </div>
      </div>
    </div>
  );
}