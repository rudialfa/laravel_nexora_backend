import { useState, type ReactNode } from 'react';
import type { Meta } from './api';
import { pesanGalat } from './errors';
import type { Kelas } from './format';

export function Loading({ text = 'Memuat...' }: { text?: string }) {
  return <div className="muted pad">{text}</div>;
}

export function ErrorBox({ message, onRetry }: { message: string; onRetry?: () => void }) {
  return (
    <div className="error-box">
      <span>{message}</span>
      {onRetry && (
        <button className="btn" onClick={onRetry}>
          Coba lagi
        </button>
      )}
    </div>
  );
}

export function ErrorList({ items }: { items: string[] }) {
  if (items.length === 0) return null;
  return (
    <div className="error-box col">
      {items.map((m) => (
        <span key={m}>{m}</span>
      ))}
    </div>
  );
}

export function Stat({ label, value, hint }: { label: string; value: ReactNode; hint?: string }) {
  return (
    <div className="card stat">
      <div className="stat-label">{label}</div>
      <div className="stat-value">{value}</div>
      {hint && <div className="stat-hint">{hint}</div>}
    </div>
  );
}

export function PageTitle({ title, children }: { title: string; children?: ReactNode }) {
  return (
    <div className="page-title">
      <h1>{title}</h1>
      <div className="row">{children}</div>
    </div>
  );
}

export function Badge({ kelas, label }: { kelas: Kelas; label: string }) {
  return <span className={'badge ' + kelas}>{label}</span>;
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
  return (
    <div className="overlay" onMouseDown={(e) => e.target === e.currentTarget && onClose()}>
      <div className={'modal' + (wide ? ' wide' : '')} role="dialog" aria-modal="true">
        <div className="modal-head">
          <h2>{title}</h2>
          <button className="btn sm" onClick={onClose} aria-label="Tutup">
            Tutup
          </button>
        </div>
        <div className="modal-body">{children}</div>
      </div>
    </div>
  );
}

export function Pagination({ meta, onPage }: { meta: Meta | null; onPage: (p: number) => void }) {
  if (!meta || meta.last_page <= 1) return null;
  return (
    <div className="pager">
      <button className="btn sm" disabled={meta.current_page <= 1} onClick={() => onPage(meta.current_page - 1)}>
        Sebelumnya
      </button>
      <span className="muted">
        Halaman {meta.current_page} dari {meta.last_page} ({meta.total} data)
      </span>
      <button className="btn sm" disabled={meta.current_page >= meta.last_page} onClick={() => onPage(meta.current_page + 1)}>
        Berikutnya
      </button>
    </div>
  );
}

export function Field({ label, hint, error, children }: { label: string; hint?: string; error?: string; children: ReactNode }) {
  return (
    <label className="field">
      <span className="field-label">{label}</span>
      {children}
      {hint && <small className="muted">{hint}</small>}
      {error && <small className="field-error">{error}</small>}
    </label>
  );
}

export function Info({ rows }: { rows: [string, ReactNode][] }) {
  return (
    <dl className="info">
      {rows.map(([k, v]) => (
        <div key={k} className="info-row">
          <dt>{k}</dt>
          <dd>{v === null || v === undefined || v === '' ? '-' : v}</dd>
        </div>
      ))}
    </dl>
  );
}

/** Dialog konfirmasi. onConfirm yang gagal menampilkan pesan dan dialog tetap terbuka. */
export function ConfirmDialog({
  title,
  message,
  confirmLabel = 'Ya, lanjutkan',
  danger,
  onConfirm,
  onClose,
}: {
  title: string;
  message: ReactNode;
  confirmLabel?: string;
  danger?: boolean;
  onConfirm: () => Promise<void>;
  onClose: () => void;
}) {
  const [busy, setBusy] = useState(false);
  const [galat, setGalat] = useState<string | null>(null);
  async function jalan() {
    setBusy(true);
    setGalat(null);
    try {
      await onConfirm();
      onClose();
    } catch (e) {
      setGalat(pesanGalat(e));
      setBusy(false);
    }
  }
  return (
    <Modal title={title} onClose={() => !busy && onClose()}>
      <div className="stack">
        <div>{message}</div>
        {galat && <ErrorBox message={galat} />}
        <div className="actions">
          <button className="btn" disabled={busy} onClick={onClose}>
            Batal
          </button>
          <button className={'btn ' + (danger ? 'danger' : 'primary')} disabled={busy} onClick={() => void jalan()}>
            {busy ? 'Memproses...' : confirmLabel}
          </button>
        </div>
      </div>
    </Modal>
  );
}

export function BarChart({ data, format }: { data: { label: string; value: number }[]; format: (n: number) => string }) {
  const maks = Math.max(1, ...data.map((d) => d.value));
  return (
    <div>
      <div className="bars">
        {data.map((d) => (
          <div key={d.label} className="bar-col" title={d.label + ': ' + format(d.value)}>
            <div className="bar" style={{ height: Math.max(d.value > 0 ? 2 : 0, (d.value / maks) * 100) + '%' }} />
          </div>
        ))}
      </div>
      <div className="bar-axis">
        <span>{data[0]?.label ?? ''}</span>
        <span>{data[data.length - 1]?.label ?? ''}</span>
      </div>
    </div>
  );
}