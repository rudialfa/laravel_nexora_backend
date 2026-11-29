<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Chat\ListConversationsRequest;
use App\Http\Requests\Chat\ListMessagesRequest;
use App\Http\Requests\Chat\SendMessageRequest;
use App\Models\Store;
use App\Services\ChatService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Chat antara pembeli dan seller. Orang asing dijawab 404. */
class ChatController extends Controller
{
    public function __construct(private readonly ChatService $chat) {}

    /** POST /api/v1/stores/{slug}/conversation */
    public function start(Request $request, string $slug): JsonResponse
    {
        $hasil = $this->chat->start($request->user(), $slug);
        $data  = $this->chat->detail($request->user(), $hasil['conversation']->uuid);

        return $hasil['created']
            ? ApiResponse::success($data, 'Percakapan dibuat.', 201)
            : ApiResponse::success($data, 'Percakapan dibuka.');
    }

    /** GET /api/v1/conversations */
    public function buyerIndex(ListConversationsRequest $request): JsonResponse
    {
        return $this->daftar($this->chat->listForBuyer($request->user(), $request->validated()));
    }

    /** GET /api/v1/seller/conversations */
    public function sellerIndex(ListConversationsRequest $request): JsonResponse
    {
        $toko = Store::query()->where('owner_id', $request->user()->id)->firstOrFail();

        return $this->daftar($this->chat->listForStore($toko, $request->validated()));
    }

    /** GET /api/v1/conversations/{conversation} */
    public function show(Request $request, string $conversation): JsonResponse
    {
        return ApiResponse::success($this->chat->detail($request->user(), $conversation));
    }

    /** GET /api/v1/conversations/{conversation}/messages */
    public function messages(ListMessagesRequest $request, string $conversation): JsonResponse
    {
        $hasil = $this->chat->messages($request->user(), $conversation, $request->validated());

        return response()->json([
            'success' => true,
            'message' => 'Pesan berhasil diambil.',
            'data'    => $hasil['items'],
            'meta'    => $hasil['meta'],
        ]);
    }

    /** POST /api/v1/conversations/{conversation}/messages */
    public function send(SendMessageRequest $request, string $conversation): JsonResponse
    {
        $foto = $request->file('photo');

        $pesan = $this->chat->send(
            $request->user(),
            $conversation,
            $request->validated('body'),
            $foto instanceof UploadedFile ? $foto : null
        );

        return ApiResponse::success($pesan, 'Pesan terkirim.', 201);
    }

    /** POST /api/v1/conversations/{conversation}/read */
    public function read(Request $request, string $conversation): JsonResponse
    {
        return ApiResponse::success($this->chat->markRead($request->user(), $conversation), 'Pesan ditandai sudah dibaca.');
    }

    /** GET /api/v1/conversations/{conversation}/messages/{message}/image */
    public function image(Request $request, string $conversation, string $message): StreamedResponse
    {
        return $this->chat->imageResponse($request->user(), $conversation, $message);
    }

    /** GET /api/v1/chat/realtime */
    public function realtime(Request $request): JsonResponse
    {
        return ApiResponse::success($this->chat->realtime($request->user()));
    }

    /** GET /api/v1/chat/unread-count */
    public function unread(Request $request): JsonResponse
    {
        return ApiResponse::success($this->chat->unreadCount($request->user()));
    }

    /** @param  array{items: array<int, array<string, mixed>>, meta: array<string, int>}  $hasil */
    private function daftar(array $hasil): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Daftar percakapan berhasil diambil.',
            'data'    => $hasil['items'],
            'meta'    => $hasil['meta'],
        ]);
    }
}
