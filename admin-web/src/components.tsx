import { useEffect, useState, type ReactNode } from 'react';
import type { Meta } from './api';
import { pesanGalat } from './errors';
import { labelStatusPesanan, waktu } from './format';
import { ErrorBox, Loading } from './ui';
import './tables.css';

const labelUmum: Record<string, string> = {
  active: 'Aktif',
  suspended: 'Ditangguhkan',
  inactive: 'Nonaktif',
  closed: 'Ditutup',
  draft: 'Draf',
  paid: 'Dibayar',
  pending: 'Menunggu',
  expired: 'Kedaluwarsa',
  failed: 'Gagal',
};
const baik = ['active', 'completed', 'paid', 'approved', 'delivered', 'resolved'];
const buruk = ['suspended', 'closed', 'cancelled', 'rejected', 'failed', 'refunded', 'expired'];

export function Badge({ status }: { status: string }) {
  const kelas = baik.includes(status) ? 'ok' : buruk.includes(status) ? 'bad' : 'warn';
  return <span className={'badge ' + kelas}>{labelUmum[status] ?? labelStatusPesanan[status] ?? status}</span>;
}

export function Modal({
  title,
  onClose,
  children,
  wide,
}: {
  title: string;
  onClose: () => void;
  children: ReactNode;
  wide?: boolean;
}) {
  useEffect(() => {
    const h = (e: KeyboardEvent) => {
      if (e.key === 'Escape') onClose();
    };
    window.addEventListener('keydown', h);
    return () => window.removeEventListener('keydown', h);
  }, [onClose]);

  return (
    <div
      className="overlay"
      onMouseDown={(e) => {
        if (e.target === e.currentTarget) onClose();
      }}
    >
      <div className={'modal' + (wide ? ' wide' : '')}>
        <div className="modal-head">
          <h2>{title}</h2>
          <button className="btn" onClick={onClose}>
            Tutup
          </button>
        </div>
        <div className="modal-body">{children}</div>
      </div>
    </div>
  );
}

export function Pagination({ meta, onPage }: { meta: Meta | null; onPage: (p: number) => void }) {
  if (!meta) return null;
  return (
    <div className="pager">
      <span className="muted">
        Halaman {meta.current_page} dari {meta.last_page} ({meta.total} data)
      </span>
      <div>
        <button className="btn" disabled={meta.current_page <= 1} onClick={() => onPage(meta.current_page - 1)}>
          Sebelumnya
        </button>
        <button className="btn" disabled={meta.current_page >= meta.last_page} onClick={() => onPage(meta.current_page + 1)}>
          Berikutnya
        </button>
      </div>
    </div>
  );
}

export function ListState({
  loading,
  error,
  count,
  onRetry,
}: {
  loading: boolean;
  error: string | null;
  count: number;
  onRetry: () => void;
}) {
  if (error) return <ErrorBox message={error} onRetry={onRetry} />;
  if (loading && count === 0) return <Loading />;
  if (!loading && count === 0) return <div className="muted pad">Tidak ada data.</div>;
  return null;
}

export function Info({ rows }: { rows: [string, ReactNode][] }) {
  return (
    <dl className="info">
      {rows.map(([k, v]) => (
        <div key={k} className="info-row">
          <dt>{k}</dt>
          <dd>{v ?? '-'}</dd>
        </div>
      ))}
    </dl>
  );
}

export type Moderation = { action: string; reason: string | null; by: string | null; at: string };

export function ModerationLog({ items }: { items: Moderation[] }) {
  if (items.length === 0) return <p className="muted">Belum ada riwayat moderasi.</p>;
  return (
    <div className="table-wrap">
      <table className="table small">
        <thead>
          <tr>
            <th>Aksi</th>
            <th>Alasan</th>
            <th>Oleh</th>
            <th>Waktu</th>
          </tr>
        </thead>
        <tbody>
          {items.map((m, i) => (
            <tr key={i}>
              <td>{m.action}</td>
              <td>{m.reason ?? '-'}</td>
              <td>{m.by ?? '-'}</td>
              <td>{waktu(m.at)}</td>
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  );
}

export function ReasonDialog({
  title,
  hint,
  min,
  max,
  confirmLabel,
  onConfirm,
  onClose,
}: {
  title: string;
  hint?: string;
  min: number;
  max: number;
  confirmLabel: string;
  onConfirm: (reason: string) => Promise<void>;
  onClose: () => void;
}) {
  const [reason, setReason] = useState('');
  const [busy, setBusy] = useState(false);
  const [err, setErr] = useState<string | null>(null);
  const len = reason.trim().length;
  const ok = len >= min && len <= max;

  async function kirim() {
    if (!ok || busy) return;
    setBusy(true);
    setErr(null);
    try {
      await onConfirm(reason.trim());
      onClose();
    } catch (e) {
      setErr(pesanGalat(e));
      setBusy(false);
    }
  }

  return (
    <Modal title={title} onClose={onClose}>
      {hint && <p className="muted">{hint}</p>}
      {err && <div className="error-box">{err}</div>}
      <label>
        Alasan
        <textarea rows={4} value={reason} maxLength={max} onChange={(e) => setReason(e.target.value)} />
      </label>
      <small className="muted">
        {len}/{max} karakter (minimal {min})
      </small>
      <div className="actions">
        <button className="btn" onClick={onClose}>
          Batal
        </button>
        <button className="btn danger" disabled={!ok || busy} onClick={() => void kirim()}>
          {busy ? 'Memproses...' : confirmLabel}
        </button>
      </div>
    </Modal>
  );
}

export function ConfirmDialog({
  title,
  message,
  confirmLabel,
  onConfirm,
  onClose,
}: {
  title: string;
  message: string;
  confirmLabel: string;
  onConfirm: () => Promise<void>;
  onClose: () => void;
}) {
  const [busy, setBusy] = useState(false);
  const [err, setErr] = useState<string | null>(null);

  async function kirim() {
    if (busy) return;
    setBusy(true);
    setErr(null);
    try {
      await onConfirm();
      onClose();
    } catch (e) {
      setErr(pesanGalat(e));
      setBusy(false);
    }
  }

  return (
    <Modal title={title} onClose={onClose}>
      {err && <div className="error-box">{err}</div>}
      <p>{message}</p>
      <div className="actions">
        <button className="btn" onClick={onClose}>
          Batal
        </button>
        <button className="btn primary" disabled={busy} onClick={() => void kirim()}>
          {busy ? 'Memproses...' : confirmLabel}
        </button>
      </div>
    </Modal>
  );
}