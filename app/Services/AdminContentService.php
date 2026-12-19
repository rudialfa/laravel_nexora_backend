<?php

namespace App\Services;

use App\Models\Banner;
use App\Models\EcosystemApp;
use App\Models\HomeSection;
use App\Models\Page;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/** Konten yang dikelola admin: banner, bagian beranda, halaman statis, aplikasi ekosistem. */
class AdminContentService
{
    private const DISK = 'public';

    // ----------------------------------------------------------------- BANNER

    /** @return array<int, array<string, mixed>> */
    public function listBanners(): array
    {
        return Banner::query()->orderBy('position')->orderBy('sort_order')->orderBy('id')->get()
            ->map(fn(Banner $b) => $this->banner($b))->all();
    }

    /** @return array<string, mixed> */
    public function createBanner(array $d, UploadedFile $gambar): array
    {
        $isi = $this->isiBanner($d + ['link_type' => Banner::LINK_NONE]);
        $isi += ['position' => 'home_top', 'is_active' => true, 'sort_order' => (int) Banner::query()->max('sort_order') + 1];
        $this->periksaBanner($isi);

        $path = $gambar->store('banners', self::DISK);

        try {
            $b = Banner::query()->create($isi + ['image_path' => $path]);
        } catch (Throwable $e) {
            Storage::disk(self::DISK)->delete($path);

            throw $e;
        }

        return $this->banner($b);
    }

    /** @return array<string, mixed> */
    public function updateBanner(int $id, array $d): array
    {
        $b    = Banner::query()->findOrFail($id);
        $isi  = $this->isiBanner($d);
        $akhir = array_merge($b->only(['link_type', 'link_value', 'starts_at', 'ends_at']), $isi);

        if ($akhir['link_type'] === Banner::LINK_NONE) {
            $isi['link_value']   = null;
            $akhir['link_value'] = null;
        }

        $this->periksaBanner($akhir);
        $b->fill($isi)->save();

        return $this->banner($b->fresh());
    }

    /** @return array<string, mixed> */
    public function replaceBannerImage(int $id, UploadedFile $gambar): array
    {
        $b    = Banner::query()->findOrFail($id);
        $lama = $b->image_path;

        $b->forceFill(['image_path' => $gambar->store('banners', self::DISK)])->save();
        $this->hapusBerkas($lama);

        return $this->banner($b->fresh());
    }

    public function deleteBanner(int $id): void
    {
        $b    = Banner::query()->findOrFail($id);
        $path = $b->image_path;

        $b->delete();
        $this->hapusBerkas($path);
    }

    /** @param array<int, int|string> $ids */
    public function reorderBanners(array $ids): array
    {
        $this->urutkan(Banner::class, $ids);

        return $this->listBanners();
    }

    // ---------------------------------------------------------- BAGIAN BERANDA

    /** @return array<int, array<string, mixed>> */
    public function listSections(): array
    {
        return HomeSection::query()->orderBy('sort_order')->orderBy('id')->get()
            ->map(fn(HomeSection $s) => $this->section($s))->all();
    }

    /** @return array<string, mixed> */
    public function createSection(array $d): array
    {
        $s = HomeSection::query()->create([
            'code'       => $d['code'],
            'title'      => strip_tags(trim($d['title'])),
            'type'       => $d['type'],
            'config'     => $this->configSection($d['config'] ?? null),
            'sort_order' => $d['sort_order'] ?? ((int) HomeSection::query()->max('sort_order') + 1),
            'is_active'  => $d['is_active'] ?? true,
        ]);

        return $this->section($s);
    }

    /** @return array<string, mixed> */
    public function updateSection(int $id, array $d): array
    {
        $s    = HomeSection::query()->findOrFail($id);
        $isi  = Arr::only($d, ['title', 'type', 'config', 'sort_order', 'is_active']);

        if (isset($isi['title'])) {
            $isi['title'] = strip_tags(trim($isi['title']));
        }

        if (array_key_exists('config', $isi)) {
            $isi['config'] = $this->configSection($isi['config']);
        }

        $s->fill($isi)->save();

        return $this->section($s->fresh());
    }

    public function deleteSection(int $id): void
    {
        HomeSection::query()->findOrFail($id)->delete();
    }

    /** @param array<int, int|string> $ids */
    public function reorderSections(array $ids): array
    {
        $this->urutkan(HomeSection::class, $ids);

        return $this->listSections();
    }

    // ---------------------------------------------------------- HALAMAN STATIS

    /** @return array<int, array<string, mixed>> */
    public function listPages(): array
    {
        return Page::query()->orderBy('title')->get()->map(fn(Page $p) => $this->halaman($p, false))->all();
    }

    /** @return array<string, mixed> */
    public function page(string $slug): array
    {
        return $this->halaman(Page::query()->where('slug', $slug)->firstOrFail(), true);
    }

    /** @return array<string, mixed> */
    public function createPage(array $d): array
    {
        $p = Page::query()->create([
            'slug'         => $d['slug'],
            'title'        => $this->bersihkan($d['title']),
            'content'      => $this->bersihkan($d['content']),
            'is_published' => $d['is_published'] ?? true,
        ]);

        return $this->halaman($p, true);
    }

    /** @return array<string, mixed> */
    public function updatePage(string $slug, array $d): array
    {
        $p   = Page::query()->where('slug', $slug)->firstOrFail();
        $isi = Arr::only($d, ['title', 'content', 'is_published']);

        foreach (['title', 'content'] as $kolom) {
            if (isset($isi[$kolom])) {
                $isi[$kolom] = $this->bersihkan($isi[$kolom]);
            }
        }

        $p->fill($isi)->save();

        return $this->halaman($p->fresh(), true);
    }

    public function deletePage(string $slug): void
    {
        Page::query()->where('slug', $slug)->firstOrFail()->delete();
    }

    // ------------------------------------------------------ APLIKASI EKOSISTEM

    /** @return array<int, array<string, mixed>> */
    public function listApps(): array
    {
        return EcosystemApp::query()->orderBy('sort_order')->orderBy('id')->get()
            ->map(fn(EcosystemApp $a) => $this->aplikasi($a))->all();
    }

    /** @return array<string, mixed> */
    public function app(string $slug): array
    {
        return $this->aplikasi(EcosystemApp::query()->where('slug', $slug)->firstOrFail());
    }

    /** @return array<string, mixed> */
    public function createApp(array $d): array
    {
        $play = trim((string) ($d['play_store_url'] ?? ''));

        $a = EcosystemApp::query()->create([
            'name'           => $this->bersihkan($d['name']),
            'slug'           => $d['slug'],
            'tagline'        => isset($d['tagline']) ? ($this->bersihkan($d['tagline']) ?: null) : null,
            'description'    => isset($d['description']) ? ($this->bersihkan($d['description']) ?: null) : null,
            'play_store_url' => $play === '' ? null : $play,
            'sort_order'     => (int) ($d['sort_order'] ?? ((int) EcosystemApp::query()->max('sort_order') + 1)),
            'is_active'      => (bool) ($d['is_active'] ?? true),
        ]);

        return $this->aplikasi($a->fresh());
    }

    public function deleteApp(string $slug): void
    {
        $a = EcosystemApp::query()->where('slug', $slug)->firstOrFail();
        $ikon = $a->icon_path;
        $banner = $a->banner_path;

        $a->delete();

        $this->hapusBerkas($ikon);
        $this->hapusBerkas($banner);
    }

    /** @return array<string, mixed> */
    public function updateApp(string $slug, array $d): array
    {
        $a   = EcosystemApp::query()->where('slug', $slug)->firstOrFail();
        $isi = Arr::only($d, ['name', 'tagline', 'description', 'play_store_url', 'sort_order', 'is_active']);

        foreach (['name', 'tagline', 'description'] as $kolom) {
            if (isset($isi[$kolom])) {
                $isi[$kolom] = $this->bersihkan($isi[$kolom]);
            }
        }

        if (array_key_exists('play_store_url', $isi) && trim((string) $isi['play_store_url']) === '') {
            $isi['play_store_url'] = null;
        }

        $a->fill($isi)->save();

        return $this->aplikasi($a->fresh());
    }

    /** @return array<string, mixed> */
    public function appImage(string $slug, string $jenis, UploadedFile $gambar): array
    {
        $a      = EcosystemApp::query()->where('slug', $slug)->firstOrFail();
        $kolom  = $jenis === 'icon' ? 'icon_path' : 'banner_path';
        $lama   = $a->{$kolom};

        $a->forceFill([$kolom => $gambar->store('ecosystem', self::DISK)])->save();
        $this->hapusBerkas($lama);

        return $this->aplikasi($a->fresh());
    }

    // ----------------------------------------------------------------- PRIVAT

    /** @return array<string, mixed> */
    private function isiBanner(array $d): array
    {
        $isi = Arr::only($d, ['title', 'link_type', 'link_value', 'position', 'sort_order', 'is_active', 'starts_at', 'ends_at']);

        if (isset($isi['title'])) {
            $isi['title'] = strip_tags(trim($isi['title']));
        }

        if (($isi['link_type'] ?? null) === Banner::LINK_NONE) {
            $isi['link_value'] = null;
        }

        return $isi;
    }

    /** @throws ValidationException */
    private function periksaBanner(array $x): void
    {
        $tipe  = $x['link_type'] ?? Banner::LINK_NONE;
        $nilai = trim((string) ($x['link_value'] ?? ''));

        if ($tipe !== Banner::LINK_NONE) {
            if ($nilai === '') {
                $this->reject('link_value', 'Tujuan tautan wajib diisi.');
            }

            $sah = match ($tipe) {
                Banner::LINK_PRODUCT                       => Str::isUuid($nilai),
                Banner::LINK_STORE, Banner::LINK_CATEGORY  => preg_match('/^[a-z0-9\-]+$/', $nilai) === 1,
                Banner::LINK_URL                           => preg_match('#^https://[^\s]+$#i', $nilai) === 1 && filter_var($nilai, FILTER_VALIDATE_URL) !== false,
                default                                    => false,
            };

            if (! $sah) {
                $this->reject('link_value', match ($tipe) {
                    Banner::LINK_PRODUCT => 'Tujuan produk harus berupa UUID produk.',
                    Banner::LINK_URL     => 'Alamat tujuan harus diawali https://.',
                    default              => 'Tujuan harus berupa slug (huruf kecil, angka, dan tanda hubung).',
                });
            }
        }

        if (! empty($x['starts_at']) && ! empty($x['ends_at']) && Carbon::parse($x['ends_at'])->lte(Carbon::parse($x['starts_at']))) {
            $this->reject('ends_at', 'Waktu selesai harus setelah waktu mulai.');
        }
    }

    /** @return array<string, int>|null */
    private function configSection(?array $c): ?array
    {
        return isset($c['limit']) ? ['limit' => (int) $c['limit']] : null;
    }

    /** @param class-string<\Illuminate\Database\Eloquent\Model> $model */
    private function urutkan(string $model, array $ids): void
    {
        $ids = array_values(array_map('intval', $ids));

        if ($model::query()->whereIn('id', $ids)->count() !== count($ids)) {
            $this->reject('ids', 'Ada ID yang tidak ditemukan.');
        }

        DB::transaction(function () use ($model, $ids) {
            foreach ($ids as $i => $id) {
                $model::query()->whereKey($id)->update(['sort_order' => $i + 1]);
            }
        });
    }

    private function bersihkan(string $teks): string
    {
        return trim(strip_tags($teks));
    }

    private function hapusBerkas(?string $path): void
    {
        if ($path !== null && $path !== '') {
            Storage::disk(self::DISK)->delete($path);
        }
    }

    private function url(?string $path): ?string
    {
        return $path ? Storage::disk(self::DISK)->url($path) : null;
    }

    private function iso(mixed $nilai): ?string
    {
        return $nilai === null ? null : Carbon::parse($nilai)->toIso8601String();
    }

    /** @return array<string, mixed> */
    private function banner(Banner $b): array
    {
        $status = match (true) {
            ! $b->is_active                                      => 'inactive',
            $b->starts_at !== null && $b->starts_at->isFuture() => 'scheduled',
            $b->ends_at !== null && $b->ends_at->isPast()       => 'expired',
            default                                              => 'live',
        };

        return [
            'id'         => $b->id,
            'title'      => $b->title,
            'image_url'  => $this->url($b->image_path),
            'link_type'  => $b->link_type,
            'link_value' => $b->link_value,
            'position'   => $b->position,
            'sort_order' => (int) $b->sort_order,
            'is_active'  => (bool) $b->is_active,
            'starts_at'  => $this->iso($b->starts_at),
            'ends_at'    => $this->iso($b->ends_at),
            'status'     => $status,
        ];
    }

    /** @return array<string, mixed> */
    private function section(HomeSection $s): array
    {
        return [
            'id'         => $s->id,
            'code'       => $s->code,
            'title'      => $s->title,
            'type'       => $s->type,
            'config'     => $s->config ?? (object) [],
            'sort_order' => (int) $s->sort_order,
            'is_active'  => (bool) $s->is_active,
        ];
    }

    /** @return array<string, mixed> */
    private function halaman(Page $p, bool $denganIsi): array
    {
        return [
            'slug'         => $p->slug,
            'title'        => $p->title,
            'is_published' => (bool) $p->is_published,
            'updated_at'   => $this->iso($p->updated_at),
        ] + ($denganIsi ? ['content' => $p->content] : []);
    }

    /** @return array<string, mixed> */
    private function aplikasi(EcosystemApp $a): array
    {
        return [
            'id'             => $a->uuid,
            'name'           => $a->name,
            'slug'           => $a->slug,
            'tagline'        => $a->tagline,
            'description'    => $a->description,
            'icon_url'       => $this->url($a->icon_path),
            'banner_url'     => $this->url($a->banner_path),
            'play_store_url' => $a->play_store_url,
            'available'      => $a->isAvailable(),
            'sort_order'     => (int) $a->sort_order,
            'is_active'      => (bool) $a->is_active,
        ];
    }

    private function reject(string $field, string $pesan): never
    {
        throw ValidationException::withMessages([$field => [$pesan]]);
    }
}
