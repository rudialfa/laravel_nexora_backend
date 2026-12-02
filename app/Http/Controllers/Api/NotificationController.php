<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Notification\ListNotificationsRequest;
use App\Http\Requests\Notification\RegisterDeviceRequest;
use App\Http\Requests\Notification\RemoveDeviceRequest;
use App\Http\Requests\Notification\UpdateNotificationSettingsRequest;
use App\Models\NotificationSetting;
use App\Services\NotificationService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Notifikasi, pengaturan, dan perangkat milik pengguna yang login. */
class NotificationController extends Controller
{
    public function __construct(private readonly NotificationService $notifications) {}

    /** GET /api/v1/notifications */
    public function index(ListNotificationsRequest $request): JsonResponse
    {
        $hasil = $this->notifications->list($request->user(), $request->validated());

        return response()->json([
            'success' => true,
            'message' => 'Daftar notifikasi berhasil diambil.',
            'data'    => $hasil['items'],
            'meta'    => $hasil['meta'],
        ]);
    }

    /** GET /api/v1/notifications/unread-count */
    public function unreadCount(Request $request): JsonResponse
    {
        return ApiResponse::success($this->notifications->unreadCount($request->user()));
    }

    /** POST /api/v1/notifications/{notification}/read */
    public function read(Request $request, string $notification): JsonResponse
    {
        return ApiResponse::success($this->notifications->markRead($request->user(), $notification), 'Notifikasi ditandai sudah dibaca.');
    }

    /** POST /api/v1/notifications/read-all */
    public function readAll(Request $request): JsonResponse
    {
        $data = $request->validate(['category' => ['nullable', Rule::in(NotificationSetting::CATEGORIES)]]);

        return ApiResponse::success($this->notifications->markAllRead($request->user(), $data['category'] ?? null), 'Semua notifikasi ditandai sudah dibaca.');
    }

    /** DELETE /api/v1/notifications/{notification} */
    public function destroy(Request $request, string $notification): JsonResponse
    {
        $this->notifications->delete($request->user(), $notification);

        return ApiResponse::success([], 'Notifikasi dihapus.');
    }

    /** GET /api/v1/notification-settings */
    public function settings(Request $request): JsonResponse
    {
        return ApiResponse::success($this->notifications->settings($request->user()));
    }

    /** PUT /api/v1/notification-settings */
    public function updateSettings(UpdateNotificationSettingsRequest $request): JsonResponse
    {
        return ApiResponse::success($this->notifications->updateSettings($request->user(), $request->validated('settings')), 'Pengaturan notifikasi disimpan.');
    }

    /** POST /api/v1/devices */
    public function registerDevice(RegisterDeviceRequest $request): JsonResponse
    {
        $hasil = $this->notifications->registerDevice($request->user(), $request->validated());
        $data  = ['registered' => true, 'devices' => $hasil['devices']];

        return $hasil['created']
            ? ApiResponse::success($data, 'Perangkat terdaftar.', 201)
            : ApiResponse::success($data, 'Perangkat diperbarui.');
    }

    /** DELETE /api/v1/devices */
    public function removeDevice(RemoveDeviceRequest $request): JsonResponse
    {
        $this->notifications->removeDevice($request->user(), $request->validated('token'));

        return ApiResponse::success([], 'Perangkat dilepas.');
    }
}
