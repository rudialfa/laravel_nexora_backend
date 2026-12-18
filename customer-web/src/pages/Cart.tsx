import { useState } from 'react';
import { Link } from 'react-router-dom';
import { useCart } from '../cart';
import { pesanGalat } from '../errors';
import { bilangan, rupiah } from '../format';
import { useJudul } from '../hooks';
import { Gambar } from '../kartu';
import { LanjutBayar } from '../lanjut';
import { ErrorBox, Loading } from '../ui';
import type { ItemKeranjang } from '../types';

function labelStatus(i: ItemKeranjang): string | null {
  if (i.status === 'out_of_stock') return 'Stok habis';
  if (i.status === 'insufficient_stock') return 'Stok kurang, tersisa ' + i.stock;
  if (i.status === 'unavailable') return 'Produk tidak tersedia';
  return null;
}

export default function Cart() {
  useJudul('Keranjang');
  const { cart, muat, ubahJumlah, pilih, hapus, kosongkan } = useCart();
  const [err, setErr] = useState<string | null>(null);
  const [sibuk, setSibuk] = useState(false);

  const jalan = async (fn: () => Promise<void>) => {
    setSibuk(true);
    setErr(null);
    try {
      await fn();
    } catch (e) {
      setErr(pesanGalat(e));
      void muat();
    } finally {
      setSibuk(false);
    }
  };

  if (!cart) return <Loading />;

  return (
    <div>
      <div className="row between bagian-judul">
        <h1>Keranjang belanja</h1>
        {cart.groups.length > 0 && (
          <button
            className="btn sm danger"
            disabled={sibuk}
            onClick={() => {
              if (window.confirm('Kosongkan seluruh keranjang?')) void jalan(kosongkan);
            }}
          >
            Kosongkan
          </button>
        )}
      </div>
      <LanjutBayar />
      {err && <ErrorBox message={err} />}
      {cart.groups.length === 0 && (
        <div className="card pad">
          Keranjang masih kosong. <Link to="/cari">Mulai belanja</Link>
        </div>
      )}
      <div className="keranjang-tata">
        <div>
          {cart.groups.map((g) => {
            const bisa = g.items.filter((i) => i.status === 'available');
            const semua = bisa.length > 0 && bisa.every((i) => i.is_selected);
            return (
              <div key={g.store.id} className="card">
                <div className="pad row between grup-kop">
                  <label className="check">
                    <input
                      type="checkbox"
                      checked={semua}
                      disabled={sibuk || bisa.length === 0}
                      onChange={(e) =>
                        void jalan(() =>
                          pilih(
                            bisa.map((i) => i.variant_id),
                            e.target.checked,
                          ),
                        )
                      }
                    />
                    <Link to={'/toko/' + g.store.slug}>
                      <strong>{g.store.name}</strong>
                    </Link>
                    <span className="muted">{g.store.city}</span>
                  </label>
                  {!g.store.is_open && <span className="badge bad">Toko sedang tutup</span>}
                </div>
                {g.items.map((i) => {
                  const masalah = labelStatus(i);
                  const maks = Math.max(1, Math.min(i.stock, 99));
                  return (
                    <div key={i.variant_id} className="pad item-baris">
                      <input
                        type="checkbox"
                        checked={i.is_selected && i.status === 'available'}
                        disabled={sibuk || i.status !== 'available'}
                        onChange={(e) => void jalan(() => pilih([i.variant_id], e.target.checked))}
                        aria-label={'Pilih ' + i.product.name}
                      />
                      <Link to={'/produk/' + i.product.slug}>
                        <Gambar src={i.product.image_url} nama={i.product.name} kelas="item-img" />
                      </Link>
                      <div className="grow">
                        <Link to={'/produk/' + i.product.slug}>{i.product.name}</Link>
                        <div className="muted">{i.variant.name}</div>
                        <div>
                          <strong>{rupiah(i.final_price)}</strong>
                          {i.discount_active && <span className="coret">{rupiah(i.price)}</span>}
                        </div>
                        {masalah && <div className="galat-teks">{masalah}</div>}
                      </div>
                      <div className="stack item-aksi">
                        <div className="row">
                          <button className="btn sm" disabled={sibuk || i.quantity <= 1} onClick={() => void jalan(() => ubahJumlah(i.variant_id, i.quantity - 1))}>
                            -
                          </button>
                          <span className="qty-teks">{i.quantity}</span>
                          <button className="btn sm" disabled={sibuk || i.quantity >= maks || i.status === 'unavailable' || i.stock <= 0} onClick={() => void jalan(() => ubahJumlah(i.variant_id, i.quantity + 1))}>
                            +
                          </button>
                        </div>
                        <div>{rupiah(i.line_total)}</div>
                        <button className="btn sm danger" disabled={sibuk} onClick={() => void jalan(() => hapus(i.variant_id))}>
                          Hapus
                        </button>
                      </div>
                    </div>
                  );
                })}
              </div>
            );
          })}
        </div>
        {cart.groups.length > 0 && (
          <aside className="card pad ringkasan">
            <h2>Ringkasan belanja</h2>
            <div className="row between">
              <span className="muted">Barang dipilih</span>
              <span>{bilangan(cart.summary.selected_quantity)}</span>
            </div>
            <div className="row between">
              <span className="muted">Subtotal</span>
              <strong>{rupiah(cart.summary.subtotal)}</strong>
            </div>
            <div className="muted">Ongkos kirim dan voucher dihitung di halaman berikutnya.</div>
            {cart.summary.selected_count === 0 ? (
              <button className="btn primary" disabled>
                Pilih produk dulu
              </button>
            ) : (
              <Link className="btn primary" to="/checkout">
                Lanjut ke checkout
              </Link>
            )}
          </aside>
        )}
      </div>
    </div>
  );
}