import type { ReactNode } from 'react';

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
      <div>{children}</div>
    </div>
  );
}

export function BarChart({
  data,
  format,
}: {
  data: { label: string; value: number }[];
  format: (n: number) => string;
}) {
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