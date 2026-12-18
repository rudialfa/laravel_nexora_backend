import { useState } from 'react';
import { request } from '../api';
import { Info, ListState, Modal, Pagination } from '../components';
import { InputDialog, Json, Tabs } from '../components2';
import { pesanGalat } from '../errors';
import { bilangan, rupiah, waktu } from '../format';
import { useDebounced, useFetch, useList } from '../hooks';
import { ErrorBox, Loading, PageTitle, Stat } from '../ui';
import PpobHarga from './PpobHarga';

type Tab = 'ringkasan' | 'pesanan' | 'refund' | 'produk' | 'harga';
type Kelas = 'ok' | 'bad' | 'warn';

type RingkasanData = {
  orders_by_status: Record<string, number>;
  refund_pending: { count: number; amount: number };
  stuck_processing: number;
  iak_balance: { balance: number; checked_at: string | null; threshold: number; low: boolean } | null;
  success: { count: number; sales: number; margin: number };
  products: { sellable: number; active_without_price: number; price_not_above_cost: number };
};

type Pesanan = {
  id: string;
  number: string;
  status: string;
  payment_status: string | null;
  product: { code: string; name: string; type: string; brand: string };
  customer_id: string;
  base_price: number;
  price: number;
  service_fee: number;
  gross_amount: number;
  margin: number;
  buyer: { id: string | null; name: string | null; email: string | null };
  refund: { status: string; amount: number } | null;
  minutes_processing: number | null;
  created_at: string | null;
  paid_at: string | null;
  completed_at: string | null;
};

type PesananFull = Pesanan & {
  ref_id: string | null;
  sn: string | null;
  failure_reason: string | null;
  payment: { method: string | null; bank: string | null; va_number: string | null; midtrans_order_id: string | null; expires_at: string | null };
  iak: Record<string, unknown>;
  topup_attempted_at: string | null;
  last_checked_at: string | null;
  refund_detail: { status: string; amount: number; reference: string | null; refunded_at: string | null; processed_by: string | null; failure_reason: string | null };
};

type Produk = {
  id: string;
  code: string;
  type: string;
  brand: string;
  name: string;
  base_price: number;
  price: number | null;
  margin: number | null;
  status: string;
  is_visible: boolean;
  sellable: boolean;
  synced_at: string | null;
};

const labelStatus: Record<string, string> = {
  pending_payment: 'Menunggu bayar',
  paid: 'Dibayar',
  processing: 'Diproses',
  success: 'Berhasil',
  failed: 'Gagal',
  expired: 'Kedaluwarsa',
  cancelled: 'Dibatalkan',
};
const kelasStatus: Record<string, Kelas> = { success: 'ok', failed: 'bad', expired: 'bad', cancelled: 'bad' };
const labelRefund: Record<string, string> = { pending: 'Menunggu', completed: 'Selesai', failed: 'Gagal' };
const kelasRefund: Record<string, Kelas> = { completed: 'ok', failed: 'bad' };
const labelJenis: Record<string, string> = {
  pulsa: 'Pulsa',
  data: 'Paket data',
  pln: 'Token PLN',
  etoll: 'E-toll',
  game: 'Game, voucher, streaming',
  voucher: 'Voucher',
  pgn: 'PGN',
  emeterai: 'E-Meterai',
};

function Lencana({ kelas, label }: { kelas: Kelas; label: string }) {
  return <span className={'badge ' + kelas}>{label}</span>;
}
function StatusPesanan({ s }: { s: string }) {
  return <Lencana kelas={kelasStatus[s] ?? 'warn'} label={labelStatus[s] ?? s} />;
}
function StatusRefund({ s }: { s: string }) {
  return <Lencana kelas={kelasRefund[s] ?? 'warn'} label={labelRefund[s] ?? s} />;
}

function Ringkasan({ onRefund }: { onRefund: () => void }) {
  const [tick, setTick] = useState(0);
  const { data: d, loading, error } = useFetch<RingkasanData>('/admin/ppob/summary', tick);
  return (
    <div>
      {error && <ErrorBox message={error} onRetry={() => setTick((t) => t + 1)} />}
      {loading && !d && <Loading />}
      {d && (
        <>
          {d.refund_pending.count > 0 && (
            <div className="error-box">
              <span>
                {d.refund_pending.count} pengembalian dana menunggu diproses ({rupiah(d.refund_pending.amount)}).
              </span>
              <button className="btn" onClick={onRefund}>
                Buka antrean refund
              </button>
            </div>
          )}
          {d.iak_balance?.low && (
            <div className="error-box">
              <span>
                Saldo deposit IAK menipis: {rupiah(d.iak_balance.balance)} (batas {rupiah(d.iak_balance.threshold)}). Segera isi saldo supaya pesanan tidak gagal.
              </span>
            </div>
          )}
          {d.stuck_processing > 0 && (
            <div className="error-box">
              <span>{d.stuck_processing} pesanan macet lebih dari 15 menit di IAK. Cek di tab Pesanan lalu periksa ulang.</span>
            </div>
          )}
          <div className="grid">
            <Stat label="Pesanan berhasil" value={bilangan(d.success.count)} hint={'Penjualan ' + rupiah(d.success.sales)} />
            <Stat label="Margin penjualan" value={rupiah(d.success.margin)} hint="Harga jual dikurangi modal, belum termasuk biaya layanan" />
            <Stat label="Refund menunggu" value={bilangan(d.refund_pending.count)} hint={rupiah(d.refund_pending.amount)} />
            <Stat label="Pesanan macet" value={bilangan(d.stuck_processing)} hint="Diproses lebih dari 15 menit" />
            {d.iak_balance && (
              <Stat
                label="Saldo deposit IAK"
                value={rupiah(d.iak_balance.balance)}
                hint={d.iak_balance.low ? 'Menipis, segera isi saldo' : 'Dicek ' + waktu(d.iak_balance.checked_at)}
              />
            )}
            <Stat label="Produk siap dijual" value={bilangan(d.products.sellable)} />
            <Stat label="Aktif tanpa harga" value={bilangan(d.products.active_without_price)} />
            <Stat label="Harga di bawah modal" value={bilangan(d.products.price_not_above_cost)} />
          </div>
          <div className="card pad">
            <h2>Pesanan menurut status</h2>
            <div className="chips">
              {Object.entries(d.orders_by_status).map(([k, v]) => (
                <span key={k} className="chip">
                  {labelStatus[k] ?? k}: {bilangan(v)}
                </span>
              ))}
              {Object.keys(d.orders_by_status).length === 0 && <span className="muted">Belum ada pesanan.</span>}
            </div>
          </div>
        </>
      )}
    </div>
  );
}
function DetailPesanan({ id, onClose, onChanged }: { id: string; onClose: () => void; onChanged: () => void }) {
  const [tick, setTick] = useState(0);
  const [galat, setGalat] = useState<string | null>(null);
  const [sibuk, setSibuk] = useState(false);
  const [aksi, setAksi] = useState<'complete' | 'fail' | null>(null);
  const { data: d, loading, error } = useFetch<PesananFull>('/admin/ppob/orders/' + id, tick);

  function segarkan() {
    setTick((t) => t + 1);
    onChanged();
  }
  async function periksaUlang() {
    setSibuk(true);
    setGalat(null);
    try {
      await request('POST', '/admin/ppob/orders/' + id + '/recheck');
      segarkan();
    } catch (e) {
      setGalat(pesanGalat(e));
    } finally {
      setSibuk(false);
    }
  }
  async function refundSelesai(reference: string) {
    await request('POST', '/admin/ppob/orders/' + id + '/refund/complete', { body: { reference } });
    segarkan();
  }
  async function refundGagal(reason: string) {
    await request('POST', '/admin/ppob/orders/' + id + '/refund/fail', { body: { reason } });
    segarkan();
  }

  async function cobaRefundUlang() {
    setSibuk(true);
    setGalat(null);
    try {
      await request('POST', '/admin/ppob/orders/' + id + '/refund/retry');
      segarkan();
    } catch (e) {
      setGalat(pesanGalat(e));
    } finally {
      setSibuk(false);
    }
  }

  const rf = d?.refund_detail;
  return (
    <Modal title="Detail pesanan digital" onClose={onClose} wide>
      {loading && !d && <Loading />}
      {error && <ErrorBox message={error} />}
      {galat && <ErrorBox message={galat} />}
      {d && (
        <>
          <Info
            rows={[
              ['Nomor', d.number],
              ['Status', <StatusPesanan s={d.status} />],
              ['Produk', d.product.brand + ' ' + d.product.name + ' (' + d.product.code + ')'],
              ['Jenis', labelJenis[d.product.type] ?? d.product.type],
              ['Nomor tujuan', d.customer_id],
              ['Pembeli', d.buyer.name ? d.buyer.name + ' (' + (d.buyer.email ?? '-') + ')' : '-'],
              ['Harga modal', rupiah(d.base_price)],
              ['Harga jual', rupiah(d.price)],
              ['Biaya layanan', rupiah(d.service_fee)],
              ['Total dibayar', rupiah(d.gross_amount)],
              ['Margin', rupiah(d.margin)],
              ['Dibuat', waktu(d.created_at)],
              ['Dibayar', waktu(d.paid_at)],
              ['Selesai', waktu(d.completed_at)],
              ['Metode bayar', [d.payment.method, d.payment.bank].filter(Boolean).join(' ') || '-'],
              ['Nomor VA', d.payment.va_number],
              ['Batas bayar', waktu(d.payment.expires_at)],
              ['Order ID Midtrans', d.payment.midtrans_order_id],
              ['Ref IAK', d.ref_id],
              ['Serial/token (SN)', d.sn],
              ['Top-up dicoba', waktu(d.topup_attempted_at)],
              ['Terakhir dicek', waktu(d.last_checked_at)],
              ['Alasan gagal', d.failure_reason],
            ]}
          />

          {(d.status === 'processing' || d.status === 'paid') && (
            <div className="actions">
              <button className="btn primary" disabled={sibuk} onClick={() => void periksaUlang()}>
                {sibuk ? 'Memeriksa...' : 'Periksa ulang ke IAK'}
              </button>
            </div>
          )}

          <div className="section-title">Jawaban IAK (ringkas)</div>
          <Json value={d.iak} />

          {rf && rf.status !== 'none' && (
            <>
              <div className="section-title">Pengembalian dana</div>
              <Info
                rows={[
                  ['Status', <StatusRefund s={rf.status} />],
                  ['Jumlah', rupiah(rf.amount)],
                  ['Referensi', rf.reference],
                  ['Waktu', waktu(rf.refunded_at)],
                  ['Diproses oleh', rf.processed_by],
                  ['Alasan gagal', rf.failure_reason],
                ]}
              />
              {(rf.status === 'pending' || rf.status === 'failed') && (
                <div className="actions">
                  {rf.status === 'pending' && (
                    <button className="btn" onClick={() => setAksi('fail')}>
                      Tandai gagal
                    </button>
                  )}
                  <button className="btn" disabled={sibuk} onClick={() => void cobaRefundUlang()}>
                    {sibuk ? 'Mencoba...' : 'Coba refund ulang'}
                  </button>
                  <button className="btn primary" onClick={() => setAksi('complete')}>
                    Tandai selesai
                  </button>
                </div>
              )}
            </>
          )}
        </>
      )}

      {d && aksi === 'complete' && (
        <InputDialog
          title="Tandai refund selesai"
          summary={
            <>
              Pastikan uang <b>{rupiah(d.refund_detail.amount)}</b> sudah dikembalikan ke <b>{d.buyer.name ?? 'pembeli'}</b> untuk pesanan {d.number}.
            </>
          }
          label="Nomor referensi pengembalian"
          min={3}
          max={100}
          confirmLabel="Tandai selesai"
          onConfirm={refundSelesai}
          onClose={() => setAksi(null)}
        />
      )}
      {d && aksi === 'fail' && (
        <InputDialog
          title="Tandai refund gagal"
          summary={
            <>
              Refund <b>{rupiah(d.refund_detail.amount)}</b> untuk pesanan {d.number} akan ditandai gagal.
            </>
          }
          label="Alasan kegagalan"
          min={5}
          max={250}
          confirmLabel="Tandai gagal"
          danger
          onConfirm={refundGagal}
          onClose={() => setAksi(null)}
        />
      )}
    </Modal>
  );
}

function DaftarPesanan({ mode }: { mode: 'semua' | 'refund' }) {
  const refundMode = mode === 'refund';
  const [q, setQ] = useState('');
  const qd = useDebounced(q);
  const [status, setStatus] = useState('');
  const [refundStatus, setRefundStatus] = useState('pending');
  const [macet, setMacet] = useState(false);
  const [buka, setBuka] = useState<string | null>(null);
  const [aksi, setAksi] = useState<{ jenis: 'complete' | 'fail'; o: Pesanan } | null>(null);

  const list = useList<Pesanan>('/admin/ppob/orders', {
    q: qd,
    status: refundMode ? '' : status,
    refund_status: refundMode ? refundStatus : '',
    stuck: !refundMode && macet ? true : undefined,
  });

  async function selesai(o: Pesanan, reference: string) {
    await request('POST', '/admin/ppob/orders/' + o.id + '/refund/complete', { body: { reference } });
    list.reload();
  }
  async function gagal(o: Pesanan, reason: string) {
    await request('POST', '/admin/ppob/orders/' + o.id + '/refund/fail', { body: { reason } });
    list.reload();
  }

  return (
    <div>
      <div className="card toolbar">
        <label>
          Cari
          <input type="search" placeholder="Nomor pesanan, tujuan, pembeli" value={q} onChange={(e) => setQ(e.target.value)} />
        </label>
        {refundMode ? (
          <label>
            Status refund
            <select value={refundStatus} onChange={(e) => setRefundStatus(e.target.value)}>
              <option value="pending">Menunggu</option>
              <option value="failed">Gagal</option>
              <option value="completed">Selesai</option>
            </select>
          </label>
        ) : (
          <>
            <label>
              Status
              <select value={status} onChange={(e) => setStatus(e.target.value)}>
                <option value="">Semua</option>
                {Object.entries(labelStatus).map(([k, v]) => (
                  <option key={k} value={k}>
                    {v}
                  </option>
                ))}
              </select>
            </label>
            <label>
              Macet (lebih dari 15 menit)
              <input type="checkbox" checked={macet} onChange={(e) => setMacet(e.target.checked)} />
            </label>
          </>
        )}
      </div>

      <div className="card">
        <ListState loading={list.loading} error={list.error} count={list.items.length} onRetry={list.reload} />
        {list.items.length > 0 && (
          <div className="table-wrap">
            <table className="table">
              <thead>
                <tr>
                  <th>Pesanan</th>
                  <th>Produk</th>
                  <th>Tujuan</th>
                  <th>Pembeli</th>
                  <th className="num">Total</th>
                  <th>Status</th>
                  <th>Refund</th>
                  <th>Dibuat</th>
                  {refundMode && <th></th>}
                </tr>
              </thead>
              <tbody>
                {list.items.map((o) => (
                  <tr key={o.id} className="click" onClick={() => setBuka(o.id)}>
                    <td>{o.number}</td>
                    <td>
                      {o.product.brand} {o.product.name}
                      <div className="muted">{labelJenis[o.product.type] ?? o.product.type}</div>
                    </td>
                    <td>{o.customer_id}</td>
                    <td>{o.buyer.name ?? '-'}</td>
                    <td className="num">{rupiah(o.gross_amount)}</td>
                    <td>
                      <StatusPesanan s={o.status} />
                      {o.minutes_processing !== null && <div className="muted">{o.minutes_processing} mnt</div>}
                    </td>
                    <td>
                      {o.refund ? (
                        <>
                          <StatusRefund s={o.refund.status} />
                          <div className="muted">{rupiah(o.refund.amount)}</div>
                        </>
                      ) : (
                        '-'
                      )}
                    </td>
                    <td>{waktu(o.created_at)}</td>
                    {refundMode && (
                      <td className="num" onClick={(e) => e.stopPropagation()}>
                        <div className="actions">
                          {o.refund?.status === 'pending' && (
                            <button className="btn" onClick={() => setAksi({ jenis: 'fail', o })}>
                              Gagal
                            </button>
                          )}
                          {(o.refund?.status === 'pending' || o.refund?.status === 'failed') && (
                            <button className="btn primary" onClick={() => setAksi({ jenis: 'complete', o })}>
                              Selesai
                            </button>
                          )}
                        </div>
                      </td>
                    )}
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
        <Pagination meta={list.meta} onPage={list.setPage} />
      </div>

      {buka && <DetailPesanan id={buka} onClose={() => setBuka(null)} onChanged={list.reload} />}

      {aksi?.jenis === 'complete' && (
        <InputDialog
          title="Tandai refund selesai"
          summary={
            <>
              Pastikan uang <b>{rupiah(aksi.o.refund?.amount ?? 0)}</b> sudah dikembalikan ke <b>{aksi.o.buyer.name ?? 'pembeli'}</b> untuk pesanan {aksi.o.number}.
            </>
          }
          label="Nomor referensi pengembalian"
          min={3}
          max={100}
          confirmLabel="Tandai selesai"
          onConfirm={(v) => selesai(aksi.o, v)}
          onClose={() => setAksi(null)}
        />
      )}
      {aksi?.jenis === 'fail' && (
        <InputDialog
          title="Tandai refund gagal"
          summary={
            <>
              Refund <b>{rupiah(aksi.o.refund?.amount ?? 0)}</b> untuk pesanan {aksi.o.number} akan ditandai gagal.
            </>
          }
          label="Alasan kegagalan"
          min={5}
          max={250}
          confirmLabel="Tandai gagal"
          danger
          onConfirm={(v) => gagal(aksi.o, v)}
          onClose={() => setAksi(null)}
        />
      )}
    </div>
  );
}
function DaftarProduk() {
  const [q, setQ] = useState('');
  const qd = useDebounced(q);
  const [jenis, setJenis] = useState('');
  const [status, setStatus] = useState('');
  const [hargaState, setHargaState] = useState('');
  const [tampil, setTampil] = useState('');
  const [galat, setGalat] = useState<string | null>(null);
  const [ubah, setUbah] = useState<Produk | null>(null);

  const list = useList<Produk>(
    '/admin/ppob/products',
    { q: qd, type: jenis, status, price_state: hargaState, visible: tampil },
    30,
  );

  async function simpanHarga(p: Produk, nilai: string) {
    const n = Number(nilai.replace(/[.\s]/g, ''));
    if (!Number.isInteger(n) || n <= 0) throw new Error('Harga harus berupa angka bulat.');
    await request('PATCH', '/admin/ppob/products/' + p.id, { body: { price: n } });
    list.reload();
  }

  async function aturTampil(p: Produk, nilai: boolean) {
    setGalat(null);
    try {
      await request('PATCH', '/admin/ppob/products/' + p.id, { body: { is_visible: nilai } });
      list.reload();
    } catch (e) {
      setGalat(pesanGalat(e));
    }
  }

  return (
    <div>
      <div className="card toolbar">
        <label>
          Cari
          <input type="search" placeholder="Nama, merek, atau kode" value={q} onChange={(e) => setQ(e.target.value)} />
        </label>
        <label>
          Jenis
          <select value={jenis} onChange={(e) => setJenis(e.target.value)}>
            <option value="">Semua</option>
            {Object.entries(labelJenis).map(([k, v]) => (
              <option key={k} value={k}>
                {v}
              </option>
            ))}
          </select>
        </label>
        <label>
          Status
          <select value={status} onChange={(e) => setStatus(e.target.value)}>
            <option value="">Semua</option>
            <option value="active">Aktif</option>
            <option value="inactive">Nonaktif</option>
          </select>
        </label>
        <label>
          Harga
          <select value={hargaState} onChange={(e) => setHargaState(e.target.value)}>
            <option value="">Semua</option>
            <option value="ok">Di atas modal</option>
            <option value="below">Tidak di atas modal</option>
            <option value="none">Belum ada harga</option>
          </select>
        </label>
        <label>
          Tampil
          <select value={tampil} onChange={(e) => setTampil(e.target.value)}>
            <option value="">Semua</option>
            <option value="1">Tampil</option>
            <option value="0">Disembunyikan</option>
          </select>
        </label>
      </div>

      {galat && <ErrorBox message={galat} />}

      <div className="card">
        <ListState loading={list.loading} error={list.error} count={list.items.length} onRetry={list.reload} />
        {list.items.length > 0 && (
          <div className="table-wrap">
            <table className="table">
              <thead>
                <tr>
                  <th>Produk</th>
                  <th>Kode</th>
                  <th className="num">Modal</th>
                  <th className="num">Harga jual</th>
                  <th className="num">Margin</th>
                  <th>Status</th>
                  <th></th>
                </tr>
              </thead>
              <tbody>
                {list.items.map((p) => (
                  <tr key={p.id}>
                    <td>
                      {p.brand} {p.name}
                      <div className="muted">{labelJenis[p.type] ?? p.type}</div>
                    </td>
                    <td>{p.code}</td>
                    <td className="num">{rupiah(p.base_price)}</td>
                    <td className="num">{p.price === null ? '-' : rupiah(p.price)}</td>
                    <td className="num">{p.margin === null ? '-' : rupiah(p.margin)}</td>
                    <td>
                      <Lencana kelas={p.sellable ? 'ok' : 'warn'} label={p.sellable ? 'Dijual' : p.status !== 'active' ? 'Nonaktif' : !p.is_visible ? 'Disembunyikan' : 'Harga belum valid'} />
                    </td>
                    <td className="num">
                      <div className="actions">
                        <button className="btn" onClick={() => void aturTampil(p, !p.is_visible)}>
                          {p.is_visible ? 'Sembunyikan' : 'Tampilkan'}
                        </button>
                        <button className="btn primary" onClick={() => setUbah(p)}>
                          Ubah harga
                        </button>
                      </div>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
        <Pagination meta={list.meta} onPage={list.setPage} />
      </div>

      {ubah && (
        <InputDialog
          title={'Ubah harga: ' + ubah.brand + ' ' + ubah.name}
          summary={
            <>
              Harga modal <b>{rupiah(ubah.base_price)}</b>. Harga jual saat ini <b>{ubah.price === null ? 'belum ada' : rupiah(ubah.price)}</b>. Harga baru harus di atas modal.
            </>
          }
          label="Harga jual baru (rupiah, angka saja)"
          min={1}
          max={9}
          confirmLabel="Simpan harga"
          onConfirm={(v) => simpanHarga(ubah, v)}
          onClose={() => setUbah(null)}
        />
      )}
    </div>
  );
}

const TAB: [Tab, string][] = [
  ['ringkasan', 'Ringkasan'],
  ['pesanan', 'Pesanan'],
  ['refund', 'Antrean refund'],
  ['produk', 'Produk'],
  ['harga', 'Harga'],
];

export default function Ppob() {
  const [tab, setTab] = useState<Tab>('ringkasan');
  return (
    <div>
      <PageTitle title="Layanan digital" />
      <Tabs value={tab} items={TAB} onChange={setTab} />
      {tab === 'ringkasan' && <Ringkasan onRefund={() => setTab('refund')} />}
      {tab === 'pesanan' && <DaftarPesanan mode="semua" />}
      {tab === 'refund' && <DaftarPesanan mode="refund" />}
      {tab === 'produk' && <DaftarProduk />}
      {tab === 'harga' && <PpobHarga />}
    </div>
  );
}