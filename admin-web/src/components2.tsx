import { useState, type ReactNode } from 'react';
import { Modal } from './components';
import { pesanGalat } from './errors';
import './components2.css';

const ok = ['approved', 'paid', 'completed', 'resolved', 'processed', 'delivered', 'active'];
const bad = ['rejected', 'failed', 'cancelled', 'expired', 'denied', 'closed', 'suspended'];

/** Lencana status dengan label sendiri. */
export function Tag({ status, label }: { status: string; label?: string }) {
  const kelas = ok.includes(status) ? 'ok' : bad.includes(status) ? 'bad' : 'warn';
  return <span className={'badge ' + kelas}>{label ?? status}</span>;
}

export function Json({ value }: { value: unknown }) {
  return <pre className="code">{JSON.stringify(value, null, 2)}</pre>;
}

export function Tabs<T extends string>({
  value,
  items,
  onChange,
}: {
  value: T;
  items: [T, string][];
  onChange: (v: T) => void;
}) {
  return (
    <div className="tabs">
      {items.map(([k, l]) => (
        <button key={k} className={'btn' + (k === value ? ' primary' : '')} onClick={() => onChange(k)}>
          {l}
        </button>
      ))}
    </div>
  );
}

export async function salin(teks: string): Promise<void> {
  try {
    await navigator.clipboard.writeText(teks);
  } catch {
    /* abaikan */
  }
}

/** Dialog satu isian (nomor referensi, alasan singkat) dengan ringkasan di atasnya. */
export function InputDialog({
  title,
  summary,
  label,
  min,
  max,
  confirmLabel,
  danger,
  onConfirm,
  onClose,
}: {
  title: string;
  summary?: ReactNode;
  label: string;
  min: number;
  max: number;
  confirmLabel: string;
  danger?: boolean;
  onConfirm: (nilai: string) => Promise<void>;
  onClose: () => void;
}) {
  const [teks, setTeks] = useState('');
  const [busy, setBusy] = useState(false);
  const [err, setErr] = useState<string | null>(null);
  const len = teks.trim().length;
  const valid = len >= min && len <= max;

  async function kirim() {
    if (!valid || busy) return;
    setBusy(true);
    setErr(null);
    try {
      await onConfirm(teks.trim());
      onClose();
    } catch (e) {
      setErr(pesanGalat(e));
      setBusy(false);
    }
  }

  return (
    <Modal title={title} onClose={onClose}>
      {summary && <div className="card pad">{summary}</div>}
      {err && <div className="error-box">{err}</div>}
      <label>
        {label}
        <input type="text" value={teks} maxLength={max} onChange={(e) => setTeks(e.target.value)} />
      </label>
      <small className="muted">
        {len}/{max} karakter (minimal {min})
      </small>
      <div className="actions">
        <button className="btn" onClick={onClose}>
          Batal
        </button>
        <button className={'btn ' + (danger ? 'danger' : 'primary')} disabled={!valid || busy} onClick={() => void kirim()}>
          {busy ? 'Memproses...' : confirmLabel}
        </button>
      </div>
    </Modal>
  );
}