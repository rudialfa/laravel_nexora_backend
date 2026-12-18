import { useEffect, useMemo, useRef, useState } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import { ApiError, request } from '../api';
import { AlamatForm } from '../alamat';
import { useCart } from '../cart';
import { daftarGalat, pesanGalat } from '../errors';
import { rupiah } from '../format';
import { useJudul } from '../hooks';
import { bayarTersimpan, uuidBaru } from '../lanjut';
import { ErrorBox, ErrorList, Loading } from '../ui';
import type { Alamat, OpsiKirim, PratinjauCheckout, Tagihan } from '../types';

type StatusOngkir = { memuat: boolean; opsi: OpsiKirim[]; galat: string | null };

const kunciOpsi = (o: OpsiKirim) => o.courier_code + '|' + o.service_code;

export default function Checkout() {
  useJudul('Checkout');
  const nav = useNavigate();
  const { cart, muat } = useCart();
  const [alamat, setAlamat] = useState<Alamat[] | null>(null);
  const [alamatId, setAlamatId] = useState('');
  const [formBaru, setFormBaru] = useState(false);
  const [errMuat, setErrMuat] = useState<string | null>(null);

  const [ongkir, setOngkir] = useState<Record<string, StatusOngkir>>({});
  const [pilih, setPilih] = useState<Record<string, string>>({});
  const [catatan, setCatatan] = useState<Record<string, string>>({});
  const cache = useRef<Record<string, OpsiKirim[]>>({});

  const [inputP, setInputP] = useState('');
  const [vP, setVP] = useState('');
  const [errP, setErrP] = useState<string | null>(null);
  const [inputT, setInputT] = useState<Record<string, string>>({});
  const [vT, setVT] = useState<Record<string, string>>({});
  const [errT, setErrT] = useState<Record<string, string>>({});

  const [pratinjau, setPratinjau] = useState<PratinjauCheckout | null>(null);
  const [memuatP, setMemuatP] = useState(false);
  const [errPratinjau, setErrPratinjau] = useState<string[]>([]);
  const nomorP = useRef(0);

  const [busy, setBusy] = useState(false);
  const [errBuat, setErrBuat] = useState<string[]>([]);
  const kunciIdem = useRef<string | null>(null);

  useEffect(() => {
    void muat();
    let batal = false;
    request('GET', '/addresses')
      .then((j) => {
        if (batal) return;
        const d = j.data as Alamat[];
        setAlamat(d);
        setAlamatId((d.find((a) => a.is_default) ?? d[0])?.id ?? '');
      })
      .catch((e) => {
        if (!batal) setErrMuat(pesanGalat(e));
      });
    return () => {
      batal = true;
    };
  }, [muat]);

  const grup = useMemo(
    () =>
      (cart?.groups ?? [])
        .map((g) => ({ ...g, dipilih: g.items.filter((i) => i.is_selected && i.status === 'available') }))
        .filter((g) => g.dipilih.length > 0),
    [cart],
  );
  const kunciToko = grup.map((g) => g.store.id + (g.store.is_open ? '1' : '0')).join(',');

  // Ongkos kirim per toko untuk alamat terpilih.
  useEffect(() => {
    if (!alamatId) return;
    let batal = false;
    const terima = (id: string, opsi: OpsiKirim[]) => {
      setOngkir((s) => ({ ...s, [id]: { memuat: false, opsi, galat: opsi.length === 0 ? 'Tidak ada layanan pengiriman untuk tujuan ini.' : null } }));
      setPilih((p) => {
        const ada = p[id] && opsi.some((o) => kunciOpsi(o) === p[id]);
        if (ada || opsi.length === 0) return p;
        return { ...p, [id]: kunciOpsi(opsi[0]) };
      });
    };
    for (const g of grup) {
      const id = g.store.id;
      if (!g.store.is_open) {
        setOngkir((s) => ({ ...s, [id]: { memuat: false, opsi: [], galat: 'Toko sedang tutup. Hapus centang produk toko ini atau tunggu sampai buka.' } }));
        continue;
      }
      const kunci = alamatId + '|' + id;
      if (cache.current[kunci]) {
        terima(id, cache.current[kunci]);
        continue;
      }
      setOngkir((s) => ({ ...s, [id]: { memuat: true, opsi: [], galat: null } }));
      request('POST', '/shipping/rates', { body: { store_id: id, address_id: alamatId } })
        .then((j) => {
          const opsi = (j.data?.options ?? []) as OpsiKirim[];
          cache.current[kunci] = opsi;
          if (!batal) terima(id, opsi);
        })
        .catch((e) => {
          if (!batal) setOngkir((s) => ({ ...s, [id]: { memuat: false, opsi: [], galat: pesanGalat(e) } }));
        });
    }
    return () => {
      batal = true;
    };
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [alamatId, kunciToko]);

  const siap = grup.length > 0 && alamatId !== '' && grup.every((g) => {
    const o = ongkir[g.store.id];
    return o && !o.memuat && pilih[g.store.id] && o.opsi.some((x) => kunciOpsi(x) === pilih[g.store.id]);
  });

  const badan = () => ({
    address_id: alamatId,
    voucher_code: vP || undefined,
    stores: grup.map((g) => {
      const [kurir, layanan] = (pilih[g.store.id] ?? '|').split('|');
      return {
        store_id: g.store.id,
        courier_code: kurir,
        service_code: layanan,
        voucher_code: vT[g.store.id] || undefined,
        note: (catatan[g.store.id] ?? '').trim() || undefined,
      };
    }),
  });

  // Pratinjau rincian dari server (harga, ongkir, voucher, biaya layanan).
  const kunciPratinjau = JSON.stringify({ a: alamatId, p: pilih, vp: vP, vt: vT, s: kunciToko, siap });
  useEffect(() => {
    if (!siap) {
      setPratinjau(null);
      return;
    }
    const no = ++nomorP.current;
    const t = setTimeout(() => {
      setMemuatP(true);
      request('POST', '/checkout/preview', { body: badan() })
        .then((j) => {
          if (no !== nomorP.current) return;
          setPratinjau(j.data as PratinjauCheckout);
          setErrPratinjau([]);
          setErrP(null);
          setErrT({});
        })
        .catch((e) => {
          if (no !== nomorP.current) return;
          setPratinjau(null);
          let ditangani = false;
          if (e instanceof ApiError && e.errors) {
            for (const [k, v] of Object.entries(e.errors)) {
              const pesan = v[0] ?? e.message;
              const m = /^stores\.(\d+)\.voucher_code$/.exec(k);
              if (k === 'voucher_code') {
                setErrP(pesan);
                setVP('');
                ditangani = true;
              } else if (m) {
                const id = grup[Number(m[1])]?.store.id;
                if (id) {
                  setErrT((s) => ({ ...s, [id]: pesan }));
                  setVT((s) => ({ ...s, [id]: '' }));
                  ditangani = true;
                }
              }
            }
          }
          if (!ditangani) setErrPratinjau(daftarGalat(e));
        })
        .finally(() => {
          if (no === nomorP.current) setMemuatP(false);
        });
    }, 500);
    return () => clearTimeout(t);
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [kunciPratinjau]);

  const buat = async () => {
    setBusy(true);
    setErrBuat([]);
    if (!kunciIdem.current) kunciIdem.current = uuidBaru();
    try {
      const j = await request('POST', '/checkout', { body: { ...badan(), idempotency_key: kunciIdem.current } });
      const t = j.data as Tagihan;
      bayarTersimpan.set(t.id);
      void muat();
      nav('/bayar/' + t.id, { replace: true });
    } catch (e) {
      setErrBuat(daftarGalat(e));
      // Kegagalan validasi berarti belum ada pesanan dibuat: pakai kunci baru pada percobaan berikutnya.
      if (!(e instanceof ApiError) || e.status !== 0) kunciIdem.current = null;
      void muat();
    } finally {
      setBusy(false);
    }
  };

  if (!cart || alamat === null) return errMuat ? <ErrorBox message={errMuat} /> : <Loading />;

  if (grup.length === 0) {
    return (
      <div className="card pad">
        Belum ada produk yang dipilih. <Link to="/keranjang">Kembali ke keranjang</Link>
      </div>
    );
  }

  return (
    <div>
      <h1 className="bagian-judul">Checkout</h1>
      <div className="keranjang-tata">
        <div>
          <div className="card pad stack">
            <div className="row between">
              <h2>Alamat pengiriman</h2>
              <button className="btn sm" onClick={() => setFormBaru(true)}>
                Tambah alamat
              </button>
            </div>
            {alamat.length === 0 && <div className="muted">Belum ada alamat. Tambahkan alamat pengiriman.</div>}
            {alamat.map((a) => (
              <label key={a.id} className={'pilih-alamat' + (a.id === alamatId ? ' on' : '')}>
                <input type="radio" name="alamat" checked={a.id === alamatId} onChange={() => setAlamatId(a.id)} />
                <div>
                  <strong>{a.label}</strong> {a.is_default && <span className="badge ok">Utama</span>}
                  <div>
                    {a.recipient_name} | {a.phone}
                  </div>
                  <div className="muted">
                    {a.street}, {[a.district, a.city, a.province].filter(Boolean).join(', ')} {a.postal_code}
                  </div>
                  {!a.biteship_area_id && <div className="galat-teks">Belum ada area pengiriman. Ubah alamat ini di menu Akun - Alamat.</div>}
                </div>
              </label>
            ))}
          </div>

          {grup.map((g, n) => {
            const o = ongkir[g.store.id];
            const p = pratinjau?.stores[n];
            return (
              <div key={g.store.id} className="card pad stack">
                <h2>{g.store.name}</h2>
                {g.dipilih.map((i) => (
                  <div key={i.variant_id} className="row between">
                    <span>
                      {i.product.name} <span className="muted">({i.variant.name}) x{i.quantity}</span>
                    </span>
                    <span>{rupiah(i.line_total)}</span>
                  </div>
                ))}
                <div>
                  <div className="field-label">Pengiriman</div>
                  {!alamatId && <div className="muted">Pilih alamat dulu.</div>}
                  {o?.memuat && <div className="muted">Menghitung ongkos kirim...</div>}
                  {o?.galat && <div className="galat-teks">{o.galat}</div>}
                  {o && o.opsi.length > 0 && (
                    <select value={pilih[g.store.id] ?? ''} onChange={(e) => setPilih((s) => ({ ...s, [g.store.id]: e.target.value }))}>
                      {o.opsi.map((x) => (
                        <option key={kunciOpsi(x)} value={kunciOpsi(x)}>
                          {(x.courier_name ?? x.courier_code.toUpperCase()) + ' ' + (x.service_name ?? x.service_code)} - {rupiah(x.price)}
                          {x.duration ? ' (' + x.duration + ')' : ''}
                        </option>
                      ))}
                    </select>
                  )}
                </div>
                <div>
                  <div className="field-label">Voucher toko</div>
                  {vT[g.store.id] ? (
                    <div className="row">
                      <span className="badge ok">{vT[g.store.id]}</span>
                      {p?.store_voucher && <span>Hemat {rupiah(p.store_voucher.discount)}</span>}
                      <button className="btn sm" onClick={() => setVT((s) => ({ ...s, [g.store.id]: '' }))}>
                        Lepas
                      </button>
                    </div>
                  ) : (
                    <div className="row">
                      <input className="auto-lebar" placeholder="Kode voucher toko" value={inputT[g.store.id] ?? ''} onChange={(e) => setInputT((s) => ({ ...s, [g.store.id]: e.target.value }))} maxLength={40} />
                      <button
                        className="btn sm"
                        disabled={!(inputT[g.store.id] ?? '').trim()}
                        onClick={() => {
                          setErrT((s) => ({ ...s, [g.store.id]: '' }));
                          setVT((s) => ({ ...s, [g.store.id]: (inputT[g.store.id] ?? '').trim().toUpperCase() }));
                          setInputT((s) => ({ ...s, [g.store.id]: '' }));
                        }}
                      >
                        Terapkan
                      </button>
                    </div>
                  )}
                  {errT[g.store.id] && <div className="galat-teks">{errT[g.store.id]}</div>}
                </div>
                <label className="field">
                  <span className="field-label">Catatan untuk penjual (opsional)</span>
                  <textarea rows={2} maxLength={500} value={catatan[g.store.id] ?? ''} onChange={(e) => setCatatan((s) => ({ ...s, [g.store.id]: e.target.value }))} />
                </label>
                {p && (
                  <div className="row between">
                    <span className="muted">Total toko ini</span>
                    <strong>{rupiah(p.grand_total)}</strong>
                  </div>
                )}
              </div>
            );
          })}

          <div className="card pad stack">
            <h2>Voucher Nexora</h2>
            {vP ? (
              <div className="row">
                <span className="badge ok">{vP}</span>
                {pratinjau?.platform_voucher && <span>Hemat {rupiah(pratinjau.platform_voucher.discount)}</span>}
                <button className="btn sm" onClick={() => setVP('')}>
                  Lepas
                </button>
              </div>
            ) : (
              <div className="row">
                <input className="auto-lebar" placeholder="Kode voucher Nexora" value={inputP} onChange={(e) => setInputP(e.target.value)} maxLength={40} />
                <button
                  className="btn sm"
                  disabled={!inputP.trim()}
                  onClick={() => {
                    setErrP(null);
                    setVP(inputP.trim().toUpperCase());
                    setInputP('');
                  }}
                >
                  Terapkan
                </button>
              </div>
            )}
            {errP && <div className="galat-teks">{errP}</div>}
          </div>
        </div>

        <aside className="card pad ringkasan">
          <h2>Ringkasan pembayaran</h2>
          {memuatP && <div className="muted">Menghitung...</div>}
          <ErrorList items={errPratinjau} />
          {pratinjau && (
            <>
              <div className="row between"><span className="muted">Subtotal</span><span>{rupiah(pratinjau.totals.subtotal)}</span></div>
              <div className="row between"><span className="muted">Ongkos kirim</span><span>{rupiah(pratinjau.totals.shipping_total)}</span></div>
              {pratinjau.totals.discount_total > 0 && <div className="row between"><span className="muted">Diskon</span><span>-{rupiah(pratinjau.totals.discount_total)}</span></div>}
              {pratinjau.totals.service_fee > 0 && <div className="row between"><span className="muted">Biaya layanan</span><span>{rupiah(pratinjau.totals.service_fee)}</span></div>}
              <div className="row between total-baris"><strong>Total bayar</strong><strong>{rupiah(pratinjau.totals.grand_total)}</strong></div>
            </>
          )}
          <ErrorList items={errBuat} />
          <button className="btn primary" disabled={!pratinjau || memuatP || busy} onClick={() => void buat()}>
            {busy ? 'Membuat pesanan...' : 'Buat pesanan dan bayar'}
          </button>
          <div className="muted">Harga, ongkir, dan voucher dihitung ulang oleh server saat pesanan dibuat. Stok ditahan sampai batas waktu pembayaran.</div>
        </aside>
      </div>
      {formBaru && (
        <AlamatForm
          awal={null}
          onTutup={() => setFormBaru(false)}
          onSimpan={(a) => {
            setFormBaru(false);
            setAlamat((s) => [a, ...(s ?? []).map((x) => (a.is_default ? { ...x, is_default: false } : x))]);
            setAlamatId(a.id);
          }}
        />
      )}
    </div>
  );
}