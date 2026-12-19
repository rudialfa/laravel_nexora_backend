<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ReorderItems;
use App\Http\Requests\Admin\SaveBanner;
use App\Http\Requests\Admin\SaveHomeSection;
use App\Http\Requests\Admin\SavePage;
use App\Http\Requests\Admin\UpdateEcosystemApp;
use App\Http\Requests\Admin\UploadImage;
use App\Services\AdminContentService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

class AdminContentController extends Controller
{
    public function __construct(private readonly AdminContentService $s) {}

    // Banner
    public function banners(): JsonResponse
    {
        return ApiResponse::success($this->s->listBanners(), 'Daftar banner berhasil dimuat.');
    }

    public function createBanner(SaveBanner $r): JsonResponse
    {
        return ApiResponse::success($this->s->createBanner($r->validated(), $r->file('image')), 'Banner dibuat.', 201);
    }

    public function updateBanner(SaveBanner $r, int $id): JsonResponse
    {
        return ApiResponse::success($this->s->updateBanner($id, $r->validated()), 'Banner diperbarui.');
    }

    public function bannerImage(UploadImage $r, int $id): JsonResponse
    {
        return ApiResponse::success($this->s->replaceBannerImage($id, $r->file('image')), 'Gambar banner diganti.');
    }

    public function deleteBanner(int $id): JsonResponse
    {
        $this->s->deleteBanner($id);

        return ApiResponse::success(null, 'Banner dihapus.');
    }

    public function reorderBanners(ReorderItems $r): JsonResponse
    {
        return ApiResponse::success($this->s->reorderBanners($r->validated('ids')), 'Urutan banner disimpan.');
    }

    // Bagian beranda
    public function sections(): JsonResponse
    {
        return ApiResponse::success($this->s->listSections(), 'Daftar bagian beranda berhasil dimuat.');
    }

    public function createSection(SaveHomeSection $r): JsonResponse
    {
        return ApiResponse::success($this->s->createSection($r->validated()), 'Bagian beranda dibuat.', 201);
    }

    public function updateSection(SaveHomeSection $r, int $id): JsonResponse
    {
        return ApiResponse::success($this->s->updateSection($id, $r->validated()), 'Bagian beranda diperbarui.');
    }

    public function deleteSection(int $id): JsonResponse
    {
        $this->s->deleteSection($id);

        return ApiResponse::success(null, 'Bagian beranda dihapus.');
    }

    public function reorderSections(ReorderItems $r): JsonResponse
    {
        return ApiResponse::success($this->s->reorderSections($r->validated('ids')), 'Urutan bagian beranda disimpan.');
    }

    // Halaman statis
    public function pages(): JsonResponse
    {
        return ApiResponse::success($this->s->listPages(), 'Daftar halaman berhasil dimuat.');
    }

    public function page(string $slug): JsonResponse
    {
        return ApiResponse::success($this->s->page($slug), 'Halaman berhasil dimuat.');
    }

    public function createPage(SavePage $r): JsonResponse
    {
        return ApiResponse::success($this->s->createPage($r->validated()), 'Halaman dibuat.', 201);
    }

    public function updatePage(SavePage $r, string $slug): JsonResponse
    {
        return ApiResponse::success($this->s->updatePage($slug, $r->validated()), 'Halaman diperbarui.');
    }

    public function deletePage(string $slug): JsonResponse
    {
        $this->s->deletePage($slug);

        return ApiResponse::success(null, 'Halaman dihapus.');
    }

    // Aplikasi ekosistem
    public function apps(): JsonResponse
    {
        return ApiResponse::success($this->s->listApps(), 'Daftar aplikasi ekosistem berhasil dimuat.');
    }

    public function app(string $slug): JsonResponse
    {
        return ApiResponse::success($this->s->app($slug), 'Aplikasi ekosistem berhasil dimuat.');
    }

    public function createApp(UpdateEcosystemApp $r): JsonResponse
    {
        return ApiResponse::success($this->s->createApp($r->validated()), 'Aplikasi ekosistem dibuat.', 201);
    }

    public function deleteApp(string $slug): JsonResponse
    {
        $this->s->deleteApp($slug);

        return ApiResponse::success(null, 'Aplikasi ekosistem dihapus.');
    }

    public function updateApp(UpdateEcosystemApp $r, string $slug): JsonResponse
    {
        return ApiResponse::success($this->s->updateApp($slug, $r->validated()), 'Aplikasi ekosistem diperbarui.');
    }

    public function appImage(UploadImage $r, string $slug, string $type): JsonResponse
    {
        return ApiResponse::success($this->s->appImage($slug, $type, $r->file('image')), 'Gambar aplikasi diganti.');
    }
}
