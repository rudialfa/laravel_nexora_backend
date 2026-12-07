import { PageTitle } from '../ui';

export default function Placeholder({ title }: { title: string }) {
  return (
    <div>
      <PageTitle title={title} />
      <div className="card pad muted">Halaman ini dibuat di tahap berikutnya.</div>
    </div>
  );
}