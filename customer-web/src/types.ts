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