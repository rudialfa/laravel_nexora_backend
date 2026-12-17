import { useEffect, useMemo, useState } from 'react';
import { request } from '../api';
import { ConfirmDialog, ListState, Pagination } from '../components';
import { Tabs } from '../components2';
import { pesanGalat } from '../errors';
import { bilangan, rupiah, waktu } from '../format';
import { useFetch, useList } from '../hooks';
import { ErrorBox, Loading, Stat } from '../ui';

type SubTab = 'massal' | 'excel' | 'riwayat';
const SUB: [SubTab, string][] = [
  ['massal', 'Atur massal'],
  ['excel', 'Unggah Excel'],
  ['riwayat', 'Riwayat'],
];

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

type TingkatApi = { min_base: number; flat: number; percent: number; step: number };
type AturanApi = { fee_percent: number; tiers: TingkatApi[] };
type Tingkat = { min_base: string; flat: string; percent: string; step: string };
type AturanForm = { fee_percent: string; tiers: Tingkat[] };

function keForm(a: AturanApi): AturanForm {
  return {
    fee_percent: String(a.fee_percent),
    tiers: a.tiers.map((t) => ({ min_base: String(t.min_base), flat: String(t.flat), percent: String(t.percent), step: String(t.step) })),
  };
}

function angka(s: string): number {
  return Number(s.trim().replace(',', '.'));
}

function keApi(a: AturanForm): AturanApi {
  return {
    fee_percent: angka(a.fee_percent),
    tiers: a.tiers.map((t) => ({ min_base: angka(t.min_base), flat: angka(t.flat), percent: angka(t.percent), step: angka(t.step) })),
  };
}

// ------------------------------------------------------------ editor aturan

function EditorAturan({ nilai, onChange, onReset }: { nilai: AturanForm; onChange: (a: AturanForm) => void; onReset: () => void }) {
  function ubah(i: number, k: keyof Tingkat, v: string) {
    onChange({ ...nilai, tiers: nilai.tiers.map((t, j) => (j === i ? { ...t, [k]: v } : t)) });
  }
  function hapus(i: number) {
    onChange({ ...nilai, tiers: nilai.tiers.filter((_, j) => j !== i) });
  }
  function tambah() {
    onChange({ ...nilai, tiers: [...nilai.tiers, { min_base: '', flat: '0', percent: '0', step: '100' }] });
  }

  return (
    <div className="card pad">
      <h2>Aturan harga bertingkat</h2>
      <p className="muted">
        Harga jual = (modal + untung) dibagi (1 dikurangi biaya QRIS), dibulatkan ke atas. Untung = yang lebih besar antara untung tetap dan persen dari modal pada
        tingkatnya.
      </p>
      <label>
        Biaya QRIS (% dari harga jual, sudah termasuk PPN)
        <input type="text" inputMode="decimal" value={nilai.fee_percent} onChange={(e) => onChange({ ...nilai, fee_percent: e.target.value })} />
      </label>
      <div className="table-wrap">
        <table className="table small">
          <thead>
            <tr>
              <th>Modal mulai dari (Rp)</th>
              <th>Untung tetap (Rp)</th>
              <th>Untung % modal</th>
              <th>Pembulatan (Rp)</th>
              <th></th>
            </tr>
          </thead>
          <tbody>
            {nilai.tiers.map((t, i) => (
              <tr key={i}>
                <td>
                  <input type="text" inputMode="numeric" value={t.min_base} onChange={(e) => ubah(i, 'min_base', e.target.value)} />
                </td>
                <td>
                  <input type="text" inputMode="numeric" value={t.flat} onChange={(e) => ubah(i, 'flat', e.target.value)} />
                </td>
                <td>
                  <input type="text" inputMode="decimal" value={t.percent} onChange={(e) => ubah(i, 'percent', e.target.value)} />
                </td>
                <td>
                  <input type="text" inputMode="numeric" value={t.step} onChange={(e) => ubah(i, 'step', e.target.value)} />
                </td>
                <td>
                  {nilai.tiers.length > 1 && (
                    <button className="btn" onClick={() => hapus(i)}>
                      Hapus
                    </button>
                  )}
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>
      <div className="actions">
        <button className="btn" onClick={tambah}>
          Tambah tingkat
        </button>
        <button className="btn" onClick={onReset}>
          Kembalikan ke bawaan
        </button>
      </div>
    </div>
  );
}

// ------------------------------------------------------------ atur massal

type Contoh = {
  code: string;
  name: string;
  brand: string | null;
  type: string;
  base_price: number;
  old_price: number | null;
  new_price: number;
  net_old: number | null;
  net_new: number | null;
  limited: boolean;
};
type HasilMassal = { changed: number; loss_after: number; sample: Contoh[]; applied: boolean; batch: string | null };

function Massal({ aturan, onNotice }: { aturan: AturanForm; onNotice: (s: string) => void }) {
  const [mode, setMode] = useState<'aturan' | 'naik_turun'>('aturan');
  const [jenis, setJenis] = useState('');
  const [brand, setBrand] = useState('');
  const [q, setQ] = useState('');
  const [status, setStatus] = useState('active');
  const [scope, setScope] = useState('semua');
  const [arah, setArah] = useState<'naik' | 'turun'>('naik');
  const [satuan, setSatuan] = useState<'rupiah' | 'persen'>('rupiah');
  const [nilai, setNilai] = useState('');
  const [bulatkan, setBulatkan] = useState('100');
  const [rugi, setRugi] = useState(false);

  const [hasil, setHasil] = useState<HasilMassal | null>(null);
  const [sibuk, setSibuk] = useState(false);
  const [galat, setGalat] = useState<string | null>(null);
  const [konfirmasi, setKonfirmasi] = useState(false);

  const payload = useMemo(() => {
    const p: Record<string, unknown> = {
      mode,
      type: jenis || undefined,
      brand: brand.trim() || undefined,
      q: q.trim() || undefined,
      status,
      scope,
      bulatkan: angka(bulatkan),
      aturan: keApi(aturan),
    };
    if (mode === 'naik_turun') {
      p.arah = arah;
      p.satuan = satuan;
      p.nilai = angka(nilai);
      p.izinkan_rugi = rugi;
    }
    return p;
  }, [mode, jenis, brand, q, status, scope, arah, satuan, nilai, bulatkan, rugi, aturan]);
  const kunci = JSON.stringify(payload);

  useEffect(() => {
    setHasil(null);
  }, [kunci]);

  async function buatPratinjau() {
    setSibuk(true);
    setGalat(null);
    try {
      const j = await request('POST', '/admin/ppob/harga/pratinjau', { body: payload });
      setHasil(j.data as HasilMassal);
    } catch (e) {
      setGalat(pesanGalat(e));
    } finally {
      setSibuk(false);
    }
  }

  async function terapkan() {
    if (!hasil) return;
    const j = await request('POST', '/admin/ppob/harga/terapkan', { body: { ...payload, expected_count: hasil.changed } });
    const h = j.data as HasilMassal;
    onNotice(bilangan(h.changed) + ' produk diperbarui. Batch: ' + (h.batch ?? '-') + '. Bisa dikembalikan dari tab Riwayat.');
    setHasil(null);
  }

  return (
    <div>
      <div className="card pad">
        <h2>Cara mengatur</h2>
        <div className="toolbar">
          <label>
            Cara
            <select value={mode} onChange={(e) => setMode(e.target.value as 'aturan' | 'naik_turun')}>
              <option value="aturan">Hitung dari modal dengan aturan bertingkat</option>
              <option value="naik_turun">Naikkan atau turunkan harga jual sekarang</option>
            </select>
          </label>
          {mode === 'naik_turun' && (
            <>
              <label>
                Arah
                <select value={arah} onChange={(e) => setArah(e.target.value as 'naik' | 'turun')}>
                  <option value="naik">Naik</option>
                  <option value="turun">Turun</option>
                </select>
              </label>
              <label>
                Satuan
                <select value={satuan} onChange={(e) => setSatuan(e.target.value as 'rupiah' | 'persen')}>
                  <option value="rupiah">Rupiah</option>
                  <option value="persen">Persen</option>
                </select>
              </label>
              <label>
                Nilai
                <input type="text" inputMode="decimal" value={nilai} onChange={(e) => setNilai(e.target.value)} placeholder="mis. 100" />
              </label>
              <label>
                Bulatkan ke (Rp)
                <input type="text" inputMode="numeric" value={bulatkan} onChange={(e) => setBulatkan(e.target.value)} />
              </label>
              <label>
                Boleh sampai rugi
                <input type="checkbox" checked={rugi} onChange={(e) => setRugi(e.target.checked)} />
              </label>
            </>
          )}
        </div>
        <h2>Produk yang dipilih</h2>
        <div className="toolbar">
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
            Merek (persis, mis. Telkomsel)
            <input type="text" value={brand} onChange={(e) => setBrand(e.target.value)} />
          </label>
          <label>
            Cari nama atau kode
            <input type="search" value={q} onChange={(e) => setQ(e.target.value)} />
          </label>
          <label>
            Status produk
            <select value={status} onChange={(e) => setStatus(e.target.value)}>
              <option value="active">Aktif</option>
              <option value="inactive">Nonaktif</option>
              <option value="semua">Semua</option>
            </select>
          </label>
          <label>
            Hanya yang
            <select value={scope} onChange={(e) => setScope(e.target.value)}>
              <option value="semua">Semua produk terpilih</option>
              <option value="perlu_perhatian">Perlu perhatian (belum ada harga, di bawah modal, atau rugi)</option>
            </select>
          </label>
        </div>
        <div className="actions">
          <button className="btn primary" disabled={sibuk} onClick={() => void buatPratinjau()}>
            {sibuk ? 'Menghitung...' : 'Buat pratinjau'}
          </button>
        </div>
      </div>

      {galat && <ErrorBox message={galat} />}

      {hasil && (
        <div className="card pad">
          <div className="grid">
            <Stat label="Produk akan berubah" value={bilangan(hasil.changed)} />
            <Stat label="Untung bersih negatif" value={bilangan(hasil.loss_after)} hint="Setelah biaya QRIS" />
          </div>
          {hasil.changed === 0 ? (
            <p className="muted">Tidak ada produk yang berubah dengan pengaturan ini.</p>
          ) : (
            <>
              <p className="muted">
                Menampilkan {Math.min(100, hasil.sample.length)} dari {bilangan(hasil.changed)} produk. Untung bersih = harga jual dikurangi modal dan biaya QRIS.
              </p>
              <div className="table-wrap">
                <table className="table small">
                  <thead>
                    <tr>
                      <th>Produk</th>
                      <th className="num">Modal</th>
                      <th className="num">Harga lama</th>
                      <th className="num">Harga baru</th>
                      <th className="num">Untung bersih lama</th>
                      <th className="num">Untung bersih baru</th>
                    </tr>
                  </thead>
                  <tbody>
                    {hasil.sample.map((c) => (
                      <tr key={c.code}>
                        <td>
                          {c.brand} {c.name}
                          <div className="muted">
                            {c.code} {c.limited ? '(dibatasi agar tidak rugi)' : ''}
                          </div>
                        </td>
                        <td className="num">{rupiah(c.base_price)}</td>
                        <td className="num">{c.old_price === null ? '-' : rupiah(c.old_price)}</td>
                        <td className="num">
                          <b>{rupiah(c.new_price)}</b>
                        </td>
                        <td className="num">{c.net_old === null ? '-' : rupiah(c.net_old)}</td>
                        <td className="num">{c.net_new === null ? '-' : rupiah(c.net_new)}</td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
              <div className="actions">
                <button className="btn primary" onClick={() => setKonfirmasi(true)}>
                  Terapkan {bilangan(hasil.changed)} perubahan
                </button>
              </div>
            </>
          )}
        </div>
      )}

      {konfirmasi && hasil && (
        <ConfirmDialog
          title="Terapkan perubahan harga"
          message={
            'Harga jual ' + bilangan(hasil.changed) + ' produk akan diubah. Perubahan dicatat di Riwayat dan bisa dikembalikan selama produknya belum diubah lagi.'
          }
          confirmLabel="Ya, terapkan"
          onConfirm={terapkan}
          onClose={() => setKonfirmasi(false)}
        />
      )}
    </div>
  );
}

// ------------------------------------------------------------------ excel

type ContohExcel = {
  code: string;
  name: string;
  brand: string | null;
  type: string;
  old_base_price: number;
  base_price: number;
  old_price: number | null;
  new_price: number | null;
  net_new: number | null;
  status: string;
};
type HasilExcel = {
  token: string;
  changed: number;
  loss_after: number;
  rows_read: number;
  matched: number;
  not_in_nexora: number;
  base_changed: number;
  status_changed: number;
  has_sell_price: boolean;
  price_policy: string;
  sheets: string[];
  sample: ContohExcel[];
};

const labelPolicy: Record<string, string> = {
  otomatis: 'Otomatis (pakai kolom Harga Jual kalau ada, kalau tidak hitung yang perlu saja)',
  dari_file: 'Pakai kolom Harga Jual di file',
  perlu: 'Hitung dengan aturan hanya yang perlu (belum ada harga, di bawah modal, atau rugi)',
  aturan: 'Hitung semua dengan aturan bertingkat',
  tetap: 'Jangan ubah harga jual (hanya modal dan status)',
};

function Excel({ aturan, onNotice }: { aturan: AturanForm; onNotice: (s: string) => void }) {
  const [file, setFile] = useState<File | null>(null);
  const [modal, setModal] = useState(true);
  const [status, setStatus] = useState(true);
  const [harga, setHarga] = useState('otomatis');
  const [hasil, setHasil] = useState<HasilExcel | null>(null);
  const [sibuk, setSibuk] = useState(false);
  const [galat, setGalat] = useState<string | null>(null);
  const [konfirmasi, setKonfirmasi] = useState(false);

  const kunci = JSON.stringify([file?.name, file?.size, modal, status, harga, aturan]);
  useEffect(() => {
    setHasil(null);
  }, [kunci]);

  async function buatPratinjau() {
    if (!file) {
      setGalat('Pilih file Excel (.xlsx) dulu.');
      return;
    }
    const a = keApi(aturan);
    const f = new FormData();
    f.append('file', file);
    f.append('perbarui_modal', modal ? '1' : '0');
    f.append('perbarui_status', status ? '1' : '0');
    if (harga !== 'otomatis') f.append('harga', harga);
    f.append('aturan[fee_percent]', String(a.fee_percent));
    a.tiers.forEach((t, i) => {
      f.append('aturan[tiers][' + i + '][min_base]', String(t.min_base));
      f.append('aturan[tiers][' + i + '][flat]', String(t.flat));
      f.append('aturan[tiers][' + i + '][percent]', String(t.percent));
      f.append('aturan[tiers][' + i + '][step]', String(t.step));
    });

    setSibuk(true);
    setGalat(null);
    try {
      const j = await request('POST', '/admin/ppob/harga/excel/pratinjau', { form: f });
      setHasil(j.data as HasilExcel);
    } catch (e) {
      setGalat(pesanGalat(e));
    } finally {
      setSibuk(false);
    }
  }

  async function terapkan() {
    if (!hasil) return;
    const j = await request('POST', '/admin/ppob/harga/excel/terapkan', {
      body: {
        token: hasil.token,
        expected_count: hasil.changed,
        perbarui_modal: modal,
        perbarui_status: status,
        harga: hasil.price_policy,
        aturan: keApi(aturan),
      },
    });
    const h = j.data as { changed: number; batch: string | null };
    onNotice(bilangan(h.changed) + ' produk diperbarui dari Excel. Batch: ' + (h.batch ?? '-') + '. Bisa dikembalikan dari tab Riwayat.');
    setHasil(null);
    setFile(null);
  }

  return (
    <div>
      <div className="card pad">
        <h2>Unggah Excel</h2>
        <p className="muted">
          Bisa pricelist IAK terbaru (kolom Product Code, Price, Status) atau file usulan Nexora (kolom Kode Produk, Modal IAK, Harga Jual). Kode produk yang tidak
          ada di Nexora dilewati.
        </p>
        <div className="toolbar">
          <label>
            File (.xlsx, maksimal 2 MB)
            <input
              type="file"
              accept=".xlsx"
              onChange={(e) => {
                setFile(e.target.files?.[0] ?? null);
                setGalat(null);
              }}
            />
          </label>
          <label>
            Perbarui harga modal dari file
            <input type="checkbox" checked={modal} onChange={(e) => setModal(e.target.checked)} />
          </label>
          <label>
            Perbarui status Aktif/Offline dari file
            <input type="checkbox" checked={status} onChange={(e) => setStatus(e.target.checked)} />
          </label>
          <label>
            Harga jual
            <select value={harga} onChange={(e) => setHarga(e.target.value)}>
              {Object.entries(labelPolicy).map(([k, v]) => (
                <option key={k} value={k}>
                  {v}
                </option>
              ))}
            </select>
          </label>
        </div>
        <div className="actions">
          <button className="btn primary" disabled={sibuk || !file} onClick={() => void buatPratinjau()}>
            {sibuk ? 'Membaca file...' : 'Buat pratinjau'}
          </button>
        </div>
      </div>

      {galat && <ErrorBox message={galat} />}

      {hasil && (
        <div className="card pad">
          <div className="grid">
            <Stat label="Baris produk di file" value={bilangan(hasil.rows_read)} hint={hasil.sheets.length + ' lembar terbaca'} />
            <Stat label="Cocok dengan Nexora" value={bilangan(hasil.matched)} hint={bilangan(hasil.not_in_nexora) + ' dilewati (tidak ada di Nexora)'} />
            <Stat label="Produk akan berubah" value={bilangan(hasil.changed)} />
            <Stat label="Modal berubah" value={bilangan(hasil.base_changed)} />
            <Stat label="Status berubah" value={bilangan(hasil.status_changed)} />
            <Stat label="Untung bersih negatif" value={bilangan(hasil.loss_after)} hint="Setelah biaya QRIS" />
          </div>
          <p className="muted">Harga jual: {labelPolicy[hasil.price_policy] ?? hasil.price_policy}.</p>
          {hasil.changed === 0 ? (
            <p className="muted">Tidak ada perbedaan antara file dan data Nexora.</p>
          ) : (
            <>
              <div className="table-wrap">
                <table className="table small">
                  <thead>
                    <tr>
                      <th>Produk</th>
                      <th className="num">Modal lama</th>
                      <th className="num">Modal baru</th>
                      <th className="num">Harga lama</th>
                      <th className="num">Harga baru</th>
                      <th className="num">Untung bersih</th>
                      <th>Status</th>
                    </tr>
                  </thead>
                  <tbody>
                    {hasil.sample.map((c) => (
                      <tr key={c.code}>
                        <td>
                          {c.brand} {c.name}
                          <div className="muted">{c.code}</div>
                        </td>
                        <td className="num">{rupiah(c.old_base_price)}</td>
                        <td className="num">{rupiah(c.base_price)}</td>
                        <td className="num">{c.old_price === null ? '-' : rupiah(c.old_price)}</td>
                        <td className="num">
                          <b>{c.new_price === null ? '-' : rupiah(c.new_price)}</b>
                        </td>
                        <td className="num">{c.net_new === null ? '-' : rupiah(c.net_new)}</td>
                        <td>{c.status === 'active' ? 'Aktif' : 'Nonaktif'}</td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
              {hasil.changed > hasil.sample.length && <p className="muted">Menampilkan {hasil.sample.length} dari {bilangan(hasil.changed)} produk.</p>}
              <div className="actions">
                <button className="btn primary" onClick={() => setKonfirmasi(true)}>
                  Terapkan {bilangan(hasil.changed)} perubahan
                </button>
              </div>
            </>
          )}
        </div>
      )}

      {konfirmasi && hasil && (
        <ConfirmDialog
          title="Terapkan data Excel"
          message={
            bilangan(hasil.changed) + ' produk akan diperbarui (modal, status, dan harga jual sesuai pilihan). Perubahan dicatat di Riwayat dan bisa dikembalikan.'
          }
          confirmLabel="Ya, terapkan"
          onConfirm={terapkan}
          onClose={() => setKonfirmasi(false)}
        />
      )}
    </div>
  );
}

// ---------------------------------------------------------------- riwayat

type Batch = { batch: string; source: string; count: number; at: string | null; admin: string | null; reverted: boolean };
const labelSumber: Record<string, string> = {
  aturan: 'Aturan bertingkat',
  naik_turun: 'Naik/turun massal',
  excel: 'Unggah Excel',
  kembali: 'Pengembalian',
};

function Riwayat({ onNotice }: { onNotice: (s: string) => void }) {
  const list = useList<Batch>('/admin/ppob/harga/riwayat', {}, 20);
  const [pilih, setPilih] = useState<Batch | null>(null);

  async function kembalikan(b: Batch) {
    const j = await request('POST', '/admin/ppob/harga/riwayat/' + b.batch + '/kembalikan');
    const h = j.data as { restored: number; skipped: number };
    onNotice(bilangan(h.restored) + ' produk dikembalikan, ' + bilangan(h.skipped) + ' dilewati karena sudah diubah lagi.');
    list.reload();
  }

  return (
    <div className="card">
      <ListState loading={list.loading} error={list.error} count={list.items.length} onRetry={list.reload} />
      {list.items.length > 0 && (
        <div className="table-wrap">
          <table className="table">
            <thead>
              <tr>
                <th>Waktu</th>
                <th>Jenis</th>
                <th className="num">Produk</th>
                <th>Oleh</th>
                <th>Status</th>
                <th></th>
              </tr>
            </thead>
            <tbody>
              {list.items.map((b) => (
                <tr key={b.batch}>
                  <td>{waktu(b.at)}</td>
                  <td>{labelSumber[b.source] ?? b.source}</td>
                  <td className="num">{bilangan(b.count)}</td>
                  <td>{b.admin ?? '-'}</td>
                  <td>{b.reverted ? <span className="badge warn">Dikembalikan</span> : <span className="badge ok">Berlaku</span>}</td>
                  <td className="num">
                    {b.source !== 'kembali' && !b.reverted && (
                      <button className="btn" onClick={() => setPilih(b)}>
                        Kembalikan
                      </button>
                    )}
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}
      <Pagination meta={list.meta} onPage={list.setPage} />
      {pilih && (
        <ConfirmDialog
          title="Kembalikan perubahan"
          message={
            'Harga ' + bilangan(pilih.count) + ' produk dari perubahan ' + waktu(pilih.at) + ' dikembalikan ke nilai sebelumnya. Produk yang sudah diubah lagi sesudahnya dilewati.'
          }
          confirmLabel="Ya, kembalikan"
          onConfirm={() => kembalikan(pilih)}
          onClose={() => setPilih(null)}
        />
      )}
    </div>
  );
}

// ------------------------------------------------------------------ halaman

export default function PpobHarga() {
  const [tab, setTab] = useState<SubTab>('massal');
  const [notice, setNotice] = useState<string | null>(null);
  const { data, loading, error } = useFetch<AturanApi>('/admin/ppob/harga/aturan');
  const [aturan, setAturan] = useState<AturanForm | null>(null);

  useEffect(() => {
    if (data && aturan === null) setAturan(keForm(data));
  }, [data, aturan]);

  if (error) return <ErrorBox message={error} />;
  if (loading || !aturan || !data) return <Loading />;

  return (
    <div>
      {notice && (
        <div className="card pad">
          <span>{notice}</span>{' '}
          <button className="btn" onClick={() => setNotice(null)}>
            Tutup
          </button>
        </div>
      )}
      <Tabs value={tab} items={SUB} onChange={setTab} />
      {tab !== 'riwayat' && <EditorAturan nilai={aturan} onChange={setAturan} onReset={() => setAturan(keForm(data))} />}
      {tab === 'massal' && <Massal aturan={aturan} onNotice={setNotice} />}
      {tab === 'excel' && <Excel aturan={aturan} onNotice={setNotice} />}
      {tab === 'riwayat' && <Riwayat onNotice={setNotice} />}
    </div>
  );
}
