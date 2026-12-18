export type Produk = {
  id: string;
  name: string;
  slug: string;
  image_url: string | null;
  price_min: number;
  price_max: number;
  rating_avg: number;
  rating_count: number;
  sold_count: number;
  category: { name: string; slug: string };
  store: { name: string; slug: string; city: string | null };
};

export type Kategori = {
  id: string;
  name: string;
  slug: string;
  icon_url: string | null;
  image_url: string | null;
  children?: Kategori[];
};

export type Brand = { id: string; name: string; slug: string; logo_url: string | null };

export type Banner = { title: string; image_url: string; link_type: string | null; link_value: string | null };

export type Beranda = {
  banners: Banner[];
  categories: Kategori[];
  featured: Produk[];
  new_arrivals: Produk[];
  best_sellers: Produk[];
};

export type Varian = {
  id: string;
  name: string;
  options: unknown;
  price: number;
  final_price: number;
  discount_active: boolean;
  discount_ends_at: string | null;
  stock: number;
  weight_gram: number;
};

export type DetailProduk = {
  id: string;
  name: string;
  slug: string;
  description: string | null;
  category?: { id: string; name: string; slug: string };
  brand?: { id: string; name: string; slug: string } | null;
  images?: { id: string; url: string; sort_order: number }[];
  variants?: Varian[];
  price_min: number;
  price_max: number;
  rating_avg: number;
  rating_count: number;
  sold_count: number;
  store?: {
    id: string;
    name: string;
    slug: string;
    city: string | null;
    province: string | null;
    logo_url: string | null;
    is_open: boolean;
    closed_note: string | null;
    rating_avg: number;
    rating_count: number;
  };
  published_at: string | null;
};

export type Toko = {
  id: string;
  name: string;
  slug: string;
  description: string | null;
  logo_url: string | null;
  banner_url: string | null;
  city: string | null;
  province: string | null;
  is_open: boolean;
  closed_note: string | null;
  rating_avg: number;
  rating_count: number;
  followers_count: number;
  products_count: number;
  operating_hours: { day_of_week: number; is_closed: boolean; open_time: string | null; close_time: string | null }[];
  joined_at: string | null;
};

export type ItemKeranjang = {
  variant_id: string;
  product: { id: string; name: string; slug: string; image_url: string | null };
  variant: { name: string; options: unknown; weight_gram: number };
  price: number;
  final_price: number;
  discount_active: boolean;
  quantity: number;
  stock: number;
  line_total: number;
  is_selected: boolean;
  status: 'available' | 'out_of_stock' | 'insufficient_stock' | 'unavailable' | string;
  reason: string | null;
};

export type GrupKeranjang = {
  store: { id: string; name: string; slug: string; city: string | null; is_open: boolean };
  items: ItemKeranjang[];
  selected_count: number;
  subtotal: number;
};

export type Keranjang = {
  groups: GrupKeranjang[];
  summary: {
    lines: number;
    quantity_total: number;
    selected_count: number;
    selected_quantity: number;
    subtotal: number;
    total_weight_gram: number;
    has_issues: boolean;
  };
};

export type Alamat = {
  id: string;
  label: string;
  recipient_name: string;
  phone: string;
  province: string;
  city: string;
  district: string;
  village: string | null;
  postal_code: string;
  street: string;
  biteship_area_id: string | null;
  is_default: boolean;
};

export type OpsiKirim = {
  courier_code: string;
  courier_name?: string;
  service_code: string;
  service_name?: string;
  description?: string;
  duration?: string;
  price: number;
};

export type PratinjauCheckout = {
  stores: {
    store: { id: string; name: string };
    summary: { items: number; quantity: number; weight_gram: number; subtotal: number };
    shipping: Partial<OpsiKirim>;
    store_voucher: { code: string; discount: number } | null;
    discount_total: number;
    grand_total: number;
  }[];
  platform_voucher: { code: string; discount: number } | null;
  totals: { subtotal: number; shipping_total: number; discount_total: number; service_fee: number; grand_total: number };
};

export type Tagihan = {
  id: string;
  number: string;
  status: string;
  subtotal: number;
  shipping_total: number;
  discount_total: number;
  service_fee: number;
  grand_total: number;
  payment_expires_at: string | null;
  expires_in_seconds: number;
  orders: {
    id: string;
    number: string;
    status: string;
    store: { id: string | null; name: string | null };
    shipping_cost: number;
    grand_total: number;
    items: { product_name: string; variant_name: string; image_url: string | null; unit_price: number; quantity: number; subtotal: number }[];
  }[];
};

export type Pembayaran = {
  id: string;
  attempt: number;
  method: string;
  bank: string | null;
  va_number: string | null;
  qr_string: string | null;
  qr_url: string | null;
  gross_amount: number;
  status: string;
  expires_at: string | null;
  expires_in_seconds: number;
  paid_at: string | null;
};