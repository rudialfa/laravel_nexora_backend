<?php

namespace App\Services;

use App\Models\EcosystemApp;
use App\Models\HomeSection;
use App\Models\Page;
use App\Models\Setting;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/** Konten yang boleh dilihat aplikasi tanpa login: hanya yang sudah aktif atau terbit. */
class PublicContentService
{
    /** @return array<int, array<string, mixed>> */
    public function pages(): array
    {
        return Page::query()->published()->orderBy('title')->get()
            ->map(fn(Page $p) => $this->halaman($p, false))->all();
    }

    /** @return array<string, mixed> */
    public function page(string $slug): array
    {
        return $this->halaman(Page::query()->published()->where('slug', $slug)->firstOrFail(), true);
    }

    /** @return array<int, array<string, mixed>> */
    public function apps(): array
    {
        return EcosystemApp::query()->visible()->get()->map(fn(EcosystemApp $a) => $this->aplikasi($a))->all();
    }

    /** @return array<string, mixed> */
    public function app(string $slug): array
    {
        return $this->aplikasi(EcosystemApp::query()->visible()->where('slug', $slug)->firstOrFail());
    }

    /** @return array<int, array<string, mixed>> */
    public function sections(): array
    {
        return HomeSection::query()->active()->get()->map(fn(HomeSection $s) => [
            'code'   => $s->code,
            'title'  => $s->title,
            'type'   => $s->type,
            'config' => $s->config ?? (object) [],
        ])->all();
    }

    /** @return array{settings: array<string, mixed>} */
    public function settings(): array
    {
        return ['settings' => Setting::publicMap()];
    }

    /** @return array<string, mixed> */
    private function halaman(Page $p, bool $denganIsi): array
    {
        return [
            'slug'       => $p->slug,
            'title'      => $p->title,
            'updated_at' => $p->updated_at === null ? null : Carbon::parse($p->updated_at)->toIso8601String(),
        ] + ($denganIsi ? ['content' => $p->content] : []);
    }

    /** @return array<string, mixed> */
    private function aplikasi(EcosystemApp $a): array
    {
        $disk = Storage::disk('public');

        return [
            'id'             => $a->uuid,
            'name'           => $a->name,
            'slug'           => $a->slug,
            'tagline'        => $a->tagline,
            'description'    => $a->description,
            'icon_url'       => $a->icon_path ? $disk->url($a->icon_path) : null,
            'banner_url'     => $a->banner_path ? $disk->url($a->banner_path) : null,
            'play_store_url' => $a->play_store_url,
            'available'      => $a->isAvailable(),
        ];
    }
}
