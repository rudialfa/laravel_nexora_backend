<?php

use App\Http\Controllers\Api\Admin\BrandController as AdminBrandController;
use App\Http\Controllers\Api\Admin\CategoryController as AdminCategoryController;
use App\Http\Controllers\Api\Admin\StoreApplicationController as AdminStoreApplicationController;
use App\Http\Controllers\Api\AddressController;
use App\Http\Controllers\Api\MapsController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\BrandController;
use App\Http\Controllers\Api\BiteshipWebhookController;
use App\Http\Controllers\Api\AdminWithdrawalController;
use App\Http\Controllers\Api\AdminDisputeController;
use App\Http\Controllers\Api\AdminModerationController;
use App\Http\Controllers\Api\CartController;
use App\Http\Controllers\Api\SellerReportController;
use App\Http\Controllers\Api\SellerStaffController;
use App\Http\Controllers\Api\NotificationController;
use Illuminate\Support\Facades\Broadcast;
use App\Http\Controllers\Api\ChatController;
use App\Http\Controllers\Api\DisputeController;
use App\Http\Controllers\Api\SellerDisputeController;
use App\Http\Controllers\Api\FollowController;
use App\Http\Controllers\Api\WishlistController;
use App\Http\Controllers\Api\QuestionController;
use App\Http\Controllers\Api\ReviewController;
use App\Http\Controllers\Api\SellerFeedbackController;
use App\Http\Controllers\Api\SellerFinanceController;
use App\Http\Controllers\Api\TrackingController;
use App\Http\Controllers\Api\OrderController;
use App\Http\Controllers\Api\SellerOrderController;
use App\Http\Controllers\Api\PaymentController;
use App\Http\Controllers\Api\PaymentWebhookController;
use App\Http\Controllers\Api\CheckoutController;
use App\Http\Controllers\Api\AdminVoucherController;
use App\Http\Controllers\Api\SellerVoucherController;
use App\Http\Controllers\Api\ShippingController;
use App\Http\Controllers\Api\VoucherController;
use App\Http\Controllers\Api\CategoryController;
use App\Http\Controllers\Api\EmailVerificationController;
use App\Http\Controllers\Api\HomeController;
use App\Http\Controllers\Api\PasswordController;
use App\Http\Controllers\Api\ProductController;
use App\Http\Controllers\Api\ProfileController;
use App\Http\Controllers\Api\PublicStoreController;
use App\Http\Controllers\Api\Seller\BankAccountController as SellerBankAccountController;
use App\Http\Controllers\Api\Seller\ProductController as SellerProductController;
use App\Http\Controllers\Api\Seller\ProductVariantController as SellerProductVariantController;
use App\Http\Controllers\Api\Seller\StoreController as SellerStoreController;
use App\Http\Controllers\Api\StoreApplicationController;
use App\Support\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes Nexora
|--------------------------------------------------------------------------
| Semua route di file ini otomatis berawalan /api, lalu kita tambah /v1.
| Contoh alamat lengkap: http://127.0.0.1:8000/api/v1/ping
*/

Route::prefix('v1')->group(function () {
    // Ulasan dan tanya jawab publik: tanpa login, maksimal 120 permintaan per menit per IP
    Route::middleware('throttle:120,1,public-feedback')->group(function () {
        Route::get('/products/{slug}/reviews', [ReviewController::class, 'productReviews']);
        Route::get('/products/{slug}/questions', [QuestionController::class, 'index']);
        Route::get('/stores/{slug}/reviews', [ReviewController::class, 'storeReviews']);
    });
    // Webhook Biteship: tanpa login (keamanan dari token rahasia), maksimal 120 permintaan per menit per IP
    Route::post('/webhooks/biteship', [BiteshipWebhookController::class, 'handle'])->middleware('throttle:120,1,biteship-webhook');
    // Notifikasi Midtrans: tanpa login (keamanan dari signature), maksimal 120 permintaan per menit per IP
    Route::post('/webhooks/midtrans', [PaymentWebhookController::class, 'midtrans'])->middleware('throttle:120,1,midtrans-webhook');


    // Route publik: untuk mengecek API hidup.
    Route::get('/ping', function () {
        return ApiResponse::success([
            'app'  => config('app.name'),
            'time' => now()->toIso8601String(),
        ], 'Nexora API berjalan');
    });

    // ---- Katalog publik (tanpa login), maksimal 120 permintaan per menit per alamat IP ----
    Route::middleware('throttle:120,1,catalog')->group(function () {
        Route::get('/home', [HomeController::class, 'index']);
    Route::get('/home/sections', [\App\Http\Controllers\Api\PublicContentController::class, 'sections']);
    Route::get('/pages', [\App\Http\Controllers\Api\PublicContentController::class, 'pages']);
    Route::get('/pages/{slug}', [\App\Http\Controllers\Api\PublicContentController::class, 'page'])->where('slug', '[a-z0-9\-]+');
    Route::get('/ecosystem-apps', [\App\Http\Controllers\Api\PublicContentController::class, 'apps']);
    Route::get('/ecosystem-apps/{slug}', [\App\Http\Controllers\Api\PublicContentController::class, 'app'])->where('slug', '[a-z0-9\-]+');
    Route::get('/settings/public', [\App\Http\Controllers\Api\PublicContentController::class, 'settings']);

        Route::get('/categories', [CategoryController::class, 'index']);
        Route::get('/categories/{slug}', [CategoryController::class, 'show'])->where('slug', '[a-z0-9\-]+');
        Route::get('/brands', [BrandController::class, 'index']);

        Route::get('/products', [ProductController::class, 'index']);
        Route::get('/products/{slug}', [ProductController::class, 'show'])->where('slug', '[a-z0-9\-]+');
        Route::get('/products/{slug}/related', [ProductController::class, 'related'])->where('slug', '[a-z0-9\-]+');

        Route::get('/stores/{slug}', [PublicStoreController::class, 'show'])->where('slug', '[a-z0-9\-]+');
    });

    // ---- Autentikasi ----
    Route::prefix('auth')->group(function () {
        Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:register');
        Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login');

        // Lupa dan reset password (publik, dibatasi).
        Route::post('/forgot-password', [PasswordController::class, 'forgot'])->middleware('throttle:password');
        Route::post('/reset-password', [PasswordController::class, 'reset'])->middleware('throttle:password');

        // Verifikasi email. Tautan di email bertanda tangan digital (middleware "signed").
        Route::get('/email/verify/{id}/{hash}', [EmailVerificationController::class, 'verify'])
            ->whereUuid('id')
            ->where('hash', '[a-f0-9]{40}')
            ->middleware('signed')
            ->name('verification.verify');

        Route::post('/email/verification-notification', [EmailVerificationController::class, 'send'])
            ->middleware(['auth:sanctum', 'active', 'throttle:verification']);

        // Logout boleh dilakukan siapa pun yang tokennya valid, termasuk akun yang sedang diblokir.
        Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth:sanctum');
    });

    // ---- Route yang wajib login DAN akun aktif ----
    Route::middleware(['auth:sanctum', 'active'])->group(function () {

        // Profil
        Route::get('/me', [AuthController::class, 'me']);
        Route::patch('/me', [ProfileController::class, 'update']);
        Route::put('/me/password', [ProfileController::class, 'password'])
            ->middleware('throttle:5,1,password-change');
        Route::post('/me/avatar', [ProfileController::class, 'avatar']);
        Route::delete('/me/avatar', [ProfileController::class, 'destroyAvatar']);

        // Alamat pengiriman (hanya milik pengguna yang login)
        Route::get('/addresses', [AddressController::class, 'index']);
        Route::post('/addresses', [AddressController::class, 'store']);
        Route::get('/addresses/{address}', [AddressController::class, 'show'])->whereUuid('address');
        Route::patch('/addresses/{address}', [AddressController::class, 'update'])->whereUuid('address');
        Route::delete('/addresses/{address}', [AddressController::class, 'destroy'])->whereUuid('address');
        Route::post('/addresses/{address}/default', [AddressController::class, 'makeDefault'])->whereUuid('address');

        // Cek ongkos kirim (Biteship): maksimal 20 permintaan per menit per pengguna
        Route::prefix('shipping')->middleware('throttle:20,1,shipping-rates')->group(function () {
            Route::post('/rates', [ShippingController::class, 'rates']);
        });

        // Peta alamat (Google): pencarian dan alamat dari titik, maksimal 40 permintaan per menit per pengguna
        Route::prefix('maps')->middleware('throttle:40,1,maps')->group(function () {
            Route::get('/config', [MapsController::class, 'konfigurasi']);
            Route::get('/cari', [MapsController::class, 'cari']);
            Route::get('/titik', [MapsController::class, 'titik']);
        });

        // Pencarian area pengiriman (Biteship): maksimal 30 permintaan per menit per pengguna
        Route::prefix('shipping')->middleware('throttle:30,1,shipping')->group(function () {
            Route::get('/areas', [ShippingController::class, 'areas']);
        });

        // Validasi voucher oleh pembeli: maksimal 20 permintaan per menit per pengguna
        Route::post('/vouchers/validate', [VoucherController::class, 'check'])->middleware('throttle:20,1,voucher-check');

        // Voucher toko (seller): hanya milik toko sendiri
        Route::prefix('seller/vouchers')->middleware('seller.member')->group(function () {
            Route::get('/', [SellerVoucherController::class, 'index'])->middleware('seller.store:vouchers.manage');
            Route::get('/{voucher}', [SellerVoucherController::class, 'show'])->whereUuid('voucher')->middleware('seller.store:vouchers.manage');

            Route::middleware(['seller.store:editable,vouchers.manage', 'throttle:60,1,seller-vouchers'])->group(function () {
                Route::post('/', [SellerVoucherController::class, 'store']);
                Route::patch('/{voucher}', [SellerVoucherController::class, 'update'])->whereUuid('voucher');
                Route::delete('/{voucher}', [SellerVoucherController::class, 'destroy'])->whereUuid('voucher');
            });
        });

        // Voucher platform (admin)
        Route::prefix('admin/vouchers')->middleware(['role:admin|super_admin', 'throttle:60,1,admin-vouchers'])->group(function () {
            Route::get('/', [AdminVoucherController::class, 'index']);
            Route::post('/', [AdminVoucherController::class, 'store']);
            Route::get('/{voucher}', [AdminVoucherController::class, 'show'])->whereUuid('voucher');
            Route::patch('/{voucher}', [AdminVoucherController::class, 'update'])->whereUuid('voucher');
            Route::delete('/{voucher}', [AdminVoucherController::class, 'destroy'])->whereUuid('voucher');
        });

        // Checkout: pratinjau, pembuatan pesanan, dan tampilan checkout sendiri
        Route::prefix('checkout')->group(function () {
            Route::post('/preview', [CheckoutController::class, 'preview'])->middleware('throttle:20,1,checkout-preview');
            Route::post('/', [CheckoutController::class, 'store'])->middleware('throttle:10,1,checkout');
            Route::get('/{group}', [CheckoutController::class, 'show'])->whereUuid('group')->middleware('throttle:60,1,checkout-show');
        });

        // Pembayaran checkout (Midtrans): virtual account bank atau QRIS
        Route::post('/checkout/{group}/pay', [PaymentController::class, 'pay'])->whereUuid('group')->middleware('throttle:10,1,payment-create');
        Route::get('/checkout/{group}/payment', [PaymentController::class, 'show'])->whereUuid('group')->middleware('throttle:60,1,payment-show');

        // Pesanan pembeli: daftar, detail, faktur, batal (sebelum dibayar), dan konfirmasi terima
        Route::prefix('orders')->middleware('throttle:60,1,orders')->group(function () {
            Route::get('/', [OrderController::class, 'index']);
            Route::get('/{order}', [OrderController::class, 'show'])->whereUuid('order');
            Route::get('/{order}/invoice', [OrderController::class, 'invoice'])->whereUuid('order');
            Route::post('/{order}/cancel', [OrderController::class, 'cancel'])->whereUuid('order')->middleware('throttle:10,1,order-actions');
            Route::post('/{order}/complete', [OrderController::class, 'complete'])->whereUuid('order')->middleware('throttle:10,1,order-actions');
        });

        // Pesanan toko (seller): hanya pesanan yang sudah dibayar milik toko sendiri
        Route::prefix('seller/orders')->middleware('seller.member')->group(function () {
            Route::get('/', [SellerOrderController::class, 'index'])->middleware('seller.store:orders.manage');
            Route::get('/{order}', [SellerOrderController::class, 'show'])->whereUuid('order')->middleware('seller.store:orders.manage');

            Route::middleware(['seller.store:editable,orders.manage', 'throttle:60,1,seller-orders'])->group(function () {
                Route::post('/{order}/process', [SellerOrderController::class, 'process'])->whereUuid('order');
                Route::post('/{order}/pack', [SellerOrderController::class, 'pack'])->whereUuid('order');
                Route::post('/{order}/cancel', [SellerOrderController::class, 'cancel'])->whereUuid('order');
            });
        });

        // Pengiriman: seller meminta kurir, pembeli dan seller melihat pelacakan
        Route::post('/seller/orders/{order}/ship', [SellerOrderController::class, 'ship'])->whereUuid('order')->middleware(['seller.member', 'seller.store:editable,orders.manage', 'throttle:10,1,seller-ship']);
        Route::get('/seller/orders/{order}/tracking', [TrackingController::class, 'seller'])->whereUuid('order')->middleware(['seller.member', 'seller.store:orders.manage', 'throttle:60,1,tracking']);
        Route::get('/orders/{order}/tracking', [TrackingController::class, 'buyer'])->whereUuid('order')->middleware('throttle:60,1,tracking');

        // Keuangan seller: saldo, mutasi, penghasilan per pesanan, dan penarikan dana
        Route::prefix('seller')->middleware(['role:seller', 'throttle:120,1,seller-finance'])->group(function () {
            Route::get('/wallet', [SellerFinanceController::class, 'wallet'])->middleware('seller.store');
            Route::get('/wallet/transactions', [SellerFinanceController::class, 'transactions'])->middleware('seller.store');
            Route::get('/orders/{order}/earnings', [SellerFinanceController::class, 'earnings'])->whereUuid('order')->middleware('seller.store');
            Route::get('/withdrawals', [SellerFinanceController::class, 'withdrawals'])->middleware('seller.store');
            Route::get('/withdrawals/{withdrawal}', [SellerFinanceController::class, 'showWithdrawal'])->whereUuid('withdrawal')->middleware('seller.store');
            Route::post('/withdrawals', [SellerFinanceController::class, 'requestWithdrawal'])->middleware(['seller.store:editable', 'throttle:5,1,seller-withdrawals']);
        });

        // Peninjauan penarikan dana (admin)
        Route::prefix('admin/withdrawals')->middleware(['role:admin|super_admin', 'throttle:60,1,admin-withdrawals'])->group(function () {
            Route::get('/', [AdminWithdrawalController::class, 'index']);
            Route::get('/{withdrawal}', [AdminWithdrawalController::class, 'show'])->whereUuid('withdrawal');
            Route::post('/{withdrawal}/approve', [AdminWithdrawalController::class, 'approve'])->whereUuid('withdrawal');
            Route::post('/{withdrawal}/pay', [AdminWithdrawalController::class, 'pay'])->whereUuid('withdrawal');
            Route::post('/{withdrawal}/reject', [AdminWithdrawalController::class, 'reject'])->whereUuid('withdrawal');
        });

        // Ulasan dan pertanyaan (pembeli)
        Route::get('/reviews/pending', [ReviewController::class, 'pending'])->middleware('throttle:60,1,review-pending');
        Route::post('/orders/{order}/reviews', [ReviewController::class, 'storeProduct'])->whereUuid('order')->middleware('throttle:10,1,review-create');
        Route::post('/orders/{order}/store-review', [ReviewController::class, 'storeStore'])->whereUuid('order')->middleware('throttle:10,1,review-create');
        Route::post('/products/{slug}/questions', [QuestionController::class, 'ask'])->middleware('throttle:10,1,question-create');

        // Ulasan dan pertanyaan pada produk toko (seller)
        Route::prefix('seller')->middleware(['seller.member', 'throttle:60,1,seller-feedback'])->group(function () {
            Route::get('/reviews', [SellerFeedbackController::class, 'reviews'])->middleware('seller.store:chat.reply');
            Route::post('/reviews/{review}/reply', [SellerFeedbackController::class, 'reply'])->whereUuid('review')->middleware('seller.store:editable,chat.reply');
            Route::get('/questions', [SellerFeedbackController::class, 'questions'])->middleware('seller.store:chat.reply');
            Route::post('/questions/{question}/answer', [SellerFeedbackController::class, 'answer'])->whereUuid('question')->middleware('seller.store:editable,chat.reply');
        });

        // Wishlist pembeli
        Route::prefix('wishlist')->middleware('throttle:120,1,wishlist')->group(function () {
            Route::get('/', [WishlistController::class, 'index']);
            Route::get('/check', [WishlistController::class, 'check']);
            Route::post('/', [WishlistController::class, 'store'])->middleware('throttle:30,1,wishlist-write');
            Route::delete('/{product}', [WishlistController::class, 'destroy'])->whereUuid('product')->middleware('throttle:30,1,wishlist-write');
        });

        // Mengikuti toko: pembeli mengikuti dan melihat daftar, seller melihat pengikutnya
        Route::post('/stores/{slug}/follow', [FollowController::class, 'follow'])->middleware('throttle:30,1,follow-write');
        Route::delete('/stores/{slug}/follow', [FollowController::class, 'unfollow'])->middleware('throttle:30,1,follow-write');
        Route::get('/following', [FollowController::class, 'following'])->middleware('throttle:60,1,following');
        Route::get('/seller/followers', [FollowController::class, 'followers'])->middleware(['seller.member', 'seller.store:reports.view', 'throttle:60,1,seller-followers']);

        // Komplain pembeli
        Route::post('/orders/{order}/dispute', [DisputeController::class, 'store'])->whereUuid('order')->middleware('throttle:5,1,dispute-create');
        Route::get('/disputes', [DisputeController::class, 'index'])->middleware('throttle:60,1,disputes');
        Route::get('/disputes/{dispute}', [DisputeController::class, 'show'])->whereUuid('dispute')->middleware('throttle:60,1,disputes');

        // Komplain pada pesanan toko (seller)
        Route::prefix('seller/disputes')->middleware(['seller.member', 'throttle:60,1,seller-disputes'])->group(function () {
            Route::get('/', [SellerDisputeController::class, 'index'])->middleware('seller.store:orders.manage');
            Route::get('/{dispute}', [SellerDisputeController::class, 'show'])->whereUuid('dispute')->middleware('seller.store:orders.manage');
            Route::post('/{dispute}/respond', [SellerDisputeController::class, 'respond'])->whereUuid('dispute')->middleware('seller.store:editable,orders.manage');
        });

        // Keputusan komplain dan pengembalian dana (admin)
        Route::prefix('admin')->middleware(['role:admin|super_admin', 'throttle:60,1,admin-disputes'])->group(function () {
            Route::get('/disputes', [AdminDisputeController::class, 'index']);
            Route::get('/disputes/{dispute}', [AdminDisputeController::class, 'show'])->whereUuid('dispute');
            Route::post('/disputes/{dispute}/review', [AdminDisputeController::class, 'review'])->whereUuid('dispute');
            Route::post('/disputes/{dispute}/approve', [AdminDisputeController::class, 'approve'])->whereUuid('dispute');
            Route::post('/disputes/{dispute}/reject', [AdminDisputeController::class, 'reject'])->whereUuid('dispute');
            Route::post('/disputes/{dispute}/refund', [AdminDisputeController::class, 'retryRefund'])->whereUuid('dispute');
            Route::get('/refunds', [AdminDisputeController::class, 'refunds']);
            Route::post('/refunds/{refund}/complete', [AdminDisputeController::class, 'completeRefund'])->whereUuid('refund');
            Route::post('/refunds/{refund}/fail', [AdminDisputeController::class, 'failRefund'])->whereUuid('refund');
        });

        // Chat pembeli dan seller (API polling; siaran real-time menyusul sebagai lapisan terpisah)
        Route::post('/stores/{slug}/conversation', [ChatController::class, 'start'])->middleware('throttle:20,1,chat-start');
        Route::get('/conversations', [ChatController::class, 'buyerIndex'])->middleware('throttle:120,1,chat-poll');
        Route::get('/conversations/{conversation}', [ChatController::class, 'show'])->whereUuid('conversation')->middleware('throttle:120,1,chat-poll');
        Route::get('/conversations/{conversation}/messages', [ChatController::class, 'messages'])->whereUuid('conversation')->middleware('throttle:120,1,chat-poll');
        Route::post('/conversations/{conversation}/messages', [ChatController::class, 'send'])->whereUuid('conversation')->middleware('throttle:30,1,chat-send');
        Route::post('/conversations/{conversation}/read', [ChatController::class, 'read'])->whereUuid('conversation')->middleware('throttle:120,1,chat-poll');
        Route::get('/conversations/{conversation}/messages/{message}/image', [ChatController::class, 'image'])->whereUuid(['conversation', 'message'])->middleware('throttle:120,1,chat-poll');
        Route::get('/chat/unread-count', [ChatController::class, 'unread'])->middleware('throttle:120,1,chat-poll');
        Route::get('/seller/conversations', [ChatController::class, 'sellerIndex'])->middleware(['seller.member', 'seller.store:chat.reply', 'throttle:120,1,chat-poll']);

        // Siaran real-time chat: autentikasi kanal privat (token Sanctum) dan informasi koneksi untuk aplikasi
        Broadcast::routes(['middleware' => ['throttle:60,1,broadcast-auth']]);
        Route::get('/chat/realtime', [ChatController::class, 'realtime'])->middleware('throttle:60,1,chat-realtime');

        // Notifikasi dalam aplikasi, pengaturan push per kategori, dan perangkat
        Route::prefix('notifications')->middleware('throttle:120,1,notifications')->group(function () {
            Route::get('/', [NotificationController::class, 'index']);
            Route::get('/unread-count', [NotificationController::class, 'unreadCount']);
            Route::post('/read-all', [NotificationController::class, 'readAll']);
            Route::post('/{notification}/read', [NotificationController::class, 'read'])->whereUuid('notification');
            Route::delete('/{notification}', [NotificationController::class, 'destroy'])->whereUuid('notification');
        });
        Route::get('/notification-settings', [NotificationController::class, 'settings'])->middleware('throttle:60,1,notification-settings');
        Route::put('/notification-settings', [NotificationController::class, 'updateSettings'])->middleware('throttle:30,1,notification-settings-write');
        Route::post('/devices', [NotificationController::class, 'registerDevice'])->middleware('throttle:30,1,devices');
        Route::delete('/devices', [NotificationController::class, 'removeDevice'])->middleware('throttle:30,1,devices');

        // Dashboard dan laporan seller
        Route::prefix('seller')->middleware(['seller.member', 'seller.store:reports.view'])->group(function () {
            Route::get('/dashboard', [SellerReportController::class, 'dashboard'])->middleware('throttle:60,1,seller-dashboard');

            Route::prefix('reports')->middleware('throttle:30,1,seller-reports')->group(function () {
                Route::get('/sales', [SellerReportController::class, 'sales']);
                Route::get('/products', [SellerReportController::class, 'products']);
                Route::get('/orders', [SellerReportController::class, 'orders']);
                Route::get('/low-stock', [SellerReportController::class, 'lowStock']);
            });
        });

        // Moderasi admin: pengguna, toko, produk, dan log audit
        Route::prefix('admin')->middleware(['role:admin|super_admin'])->group(function () {
            Route::middleware('throttle:60,1,admin-moderation-read')->group(function () {
                Route::get('/users', [AdminModerationController::class, 'users']);
                Route::get('/users/{user}', [AdminModerationController::class, 'showUser'])->whereUuid('user');
                Route::get('/stores', [AdminModerationController::class, 'stores']);
                Route::get('/stores/{store}', [AdminModerationController::class, 'showStore'])->whereUuid('store');
                Route::get('/products', [AdminModerationController::class, 'products']);
                Route::get('/products/{product}', [AdminModerationController::class, 'showProduct'])->whereUuid('product');
                Route::get('/audit-logs', [AdminModerationController::class, 'logs']);
            });

            Route::middleware('throttle:30,1,admin-moderation-write')->group(function () {
                Route::post('/users/{user}/suspend', [AdminModerationController::class, 'suspendUser'])->whereUuid('user');
                Route::post('/users/{user}/restore', [AdminModerationController::class, 'restoreUser'])->whereUuid('user');
                Route::post('/stores/{store}/suspend', [AdminModerationController::class, 'suspendStore'])->whereUuid('store');
                Route::post('/stores/{store}/close', [AdminModerationController::class, 'closeStore'])->whereUuid('store');
                Route::post('/stores/{store}/restore', [AdminModerationController::class, 'restoreStore'])->whereUuid('store');
                Route::patch('/stores/{store}/commission', [AdminModerationController::class, 'setCommission'])->whereUuid('store');
                Route::post('/products/{product}/feature', [AdminModerationController::class, 'featureProduct'])->whereUuid('product');
                Route::post('/products/{product}/unfeature', [AdminModerationController::class, 'unfeatureProduct'])->whereUuid('product');
                Route::post('/products/{product}/suspend', [AdminModerationController::class, 'suspendProduct'])->whereUuid('product');
                Route::post('/products/{product}/restore', [AdminModerationController::class, 'restoreProduct'])->whereUuid('product');
            });
        });

        // Admin: pesanan, pembayaran, log webhook, dan laporan platform
Route::middleware(['auth:sanctum', 'active', 'role:admin|super_admin'])->prefix('admin')->group(function () {
    Route::middleware('throttle:60,1,admin-trx-baca')->group(function () {
        Route::get('/orders', [\App\Http\Controllers\Api\AdminOrderController::class, 'index']);
        Route::get('/orders/{uuid}', [\App\Http\Controllers\Api\AdminOrderController::class, 'show'])->whereUuid('uuid');
        Route::get('/payments', [\App\Http\Controllers\Api\AdminPaymentController::class, 'payments']);
        Route::get('/webhook-logs', [\App\Http\Controllers\Api\AdminPaymentController::class, 'webhookLogs']);
        Route::get('/webhook-logs/{id}', [\App\Http\Controllers\Api\AdminPaymentController::class, 'webhookLog'])->whereNumber('id');
        Route::get('/reports/platform', [\App\Http\Controllers\Api\AdminReportController::class, 'platform']);
    });

    Route::post('/orders/{uuid}/cancel', [\App\Http\Controllers\Api\AdminOrderController::class, 'cancel'])
        ->whereUuid('uuid')
        ->middleware('throttle:30,1,admin-trx-tulis');
});
// Admin: banner, bagian beranda, halaman statis, dan aplikasi ekosistem
Route::middleware(['auth:sanctum', 'active', 'role:admin|super_admin'])->prefix('admin')->group(function () {
    $c = \App\Http\Controllers\Api\AdminContentController::class;

    Route::middleware('throttle:60,1,admin-konten-baca')->group(function () use ($c) {
        Route::get('/banners', [$c, 'banners']);
        Route::get('/home-sections', [$c, 'sections']);
        Route::get('/pages', [$c, 'pages']);
        Route::get('/pages/{slug}', [$c, 'page'])->where('slug', '[a-z0-9\-]+');
        Route::get('/ecosystem-apps', [$c, 'apps']);
        Route::get('/ecosystem-apps/{slug}', [$c, 'app'])->where('slug', '[a-z0-9\-]+');
    });

    Route::middleware('throttle:30,1,admin-konten-tulis')->group(function () use ($c) {
        Route::post('/banners', [$c, 'createBanner']);
        Route::post('/banners/reorder', [$c, 'reorderBanners']);
        Route::patch('/banners/{id}', [$c, 'updateBanner'])->whereNumber('id');
        Route::delete('/banners/{id}', [$c, 'deleteBanner'])->whereNumber('id');

        Route::post('/home-sections', [$c, 'createSection']);
        Route::post('/home-sections/reorder', [$c, 'reorderSections']);
        Route::patch('/home-sections/{id}', [$c, 'updateSection'])->whereNumber('id');
        Route::delete('/home-sections/{id}', [$c, 'deleteSection'])->whereNumber('id');

        Route::post('/pages', [$c, 'createPage']);
        Route::patch('/pages/{slug}', [$c, 'updatePage'])->where('slug', '[a-z0-9\-]+');
        Route::delete('/pages/{slug}', [$c, 'deletePage'])->where('slug', '[a-z0-9\-]+');

        Route::post('/ecosystem-apps', [$c, 'createApp']);
        Route::patch('/ecosystem-apps/{slug}', [$c, 'updateApp'])->where('slug', '[a-z0-9\-]+');
        Route::delete('/ecosystem-apps/{slug}', [$c, 'deleteApp'])->where('slug', '[a-z0-9\-]+');
    });

    Route::middleware('throttle:20,1,admin-konten-gambar')->group(function () use ($c) {
        Route::post('/banners/{id}/image', [$c, 'bannerImage'])->whereNumber('id');
        Route::post('/ecosystem-apps/{slug}/image/{type}', [$c, 'appImage'])->where('slug', '[a-z0-9\-]+')->where('type', 'icon|banner');
    });
});
// Admin: pengaturan marketplace
Route::middleware(['auth:sanctum', 'active', 'role:admin|super_admin'])->prefix('admin')->group(function () {
    Route::get('/settings', [\App\Http\Controllers\Api\AdminSettingController::class, 'index'])
        ->middleware('throttle:60,1,admin-setting-baca');

    Route::put('/settings/{name}', [\App\Http\Controllers\Api\AdminSettingController::class, 'update'])
        ->where('name', '[a-z0-9_.]+')
        ->middleware('throttle:30,1,admin-setting-tulis');
});

// Keranjang belanja: hanya milik pengguna yang login, maksimal 120 permintaan per menit
        Route::prefix('cart')->middleware('throttle:120,1,cart')->group(function () {
            Route::get('/', [CartController::class, 'index']);
            Route::delete('/', [CartController::class, 'clear']);
            Route::post('/items', [CartController::class, 'store']);
            Route::patch('/items/{variant}', [CartController::class, 'update'])->whereUuid('variant');
            Route::delete('/items/{variant}', [CartController::class, 'destroy'])->whereUuid('variant');
            Route::post('/select', [CartController::class, 'select']);
        });

        // Pengajuan toko (pembeli): maksimal 5 permintaan per jam per pengguna
        Route::get('/store-applications', [StoreApplicationController::class, 'index']);
        Route::post('/store-applications', [StoreApplicationController::class, 'store'])
            ->middleware('throttle:5,60,store-application');

        // ---- Hapus akun sendiri (butuh password; ditolak bila masih ada transaksi berjalan) ----
    Route::delete('/me', [ProfileController::class, 'destroy'])->middleware('throttle:5,1,account-delete');

    // ---- Staf toko: kelola hanya oleh pemilik; /seller/me untuk pemilik dan staf ----
    Route::prefix('seller/staff')->middleware(['role:seller', 'throttle:30,1,seller-staff'])->group(function () {
        Route::get('/', [SellerStaffController::class, 'index'])->middleware('seller.store');
        Route::post('/', [SellerStaffController::class, 'store'])->middleware('seller.store:editable');
        Route::patch('/{uuid}', [SellerStaffController::class, 'update'])->whereUuid('uuid')->middleware('seller.store:editable');
        Route::delete('/{uuid}', [SellerStaffController::class, 'destroy'])->whereUuid('uuid')->middleware('seller.store:editable');
    });
    Route::get('/seller/me', [SellerStaffController::class, 'me'])->middleware(['seller.member', 'seller.store:member', 'throttle:60,1,seller-me']);

    // ---- Khusus seller: hanya menyentuh toko milik sendiri ----
        // seller.store          : boleh melihat walau toko ditangguhkan/ditutup
        // seller.store:editable : hanya jika toko berstatus aktif (semua perubahan)
        Route::prefix('seller/store')->middleware('role:seller')->group(function () {
            Route::get('/', [SellerStoreController::class, 'show'])->middleware('seller.store');
            Route::patch('/', [SellerStoreController::class, 'update'])->middleware('seller.store:editable');

            Route::post('/images/{type}', [SellerStoreController::class, 'uploadImage'])
                ->where('type', 'logo|banner')
                ->middleware(['seller.store:editable', 'throttle:10,1,store-image']);
            Route::delete('/images/{type}', [SellerStoreController::class, 'removeImage'])
                ->where('type', 'logo|banner')
                ->middleware('seller.store:editable');

            Route::put('/operating-hours', [SellerStoreController::class, 'updateHours'])->middleware('seller.store:editable');
            Route::put('/couriers', [SellerStoreController::class, 'updateCouriers'])->middleware('seller.store:editable');

            Route::get('/bank-accounts', [SellerBankAccountController::class, 'index'])->middleware('seller.store');
            Route::post('/bank-accounts', [SellerBankAccountController::class, 'store'])->middleware('seller.store:editable');
            Route::delete('/bank-accounts/{account}', [SellerBankAccountController::class, 'destroy'])
                ->whereUuid('account')->middleware('seller.store:editable');
            Route::post('/bank-accounts/{account}/default', [SellerBankAccountController::class, 'makeDefault'])
                ->whereUuid('account')->middleware('seller.store:editable');
        });

        // ---- Khusus seller: produk milik tokonya sendiri ----
        Route::prefix('seller/products')->middleware('seller.member')->group(function () {
            Route::get('/', [SellerProductController::class, 'index'])->middleware('seller.store:products.manage');
            Route::get('/{product}', [SellerProductController::class, 'show'])
                ->whereUuid('product')->middleware('seller.store:products.manage');

            // Semua perubahan: toko harus aktif, maksimal 60 permintaan per menit per pengguna
            Route::middleware(['seller.store:editable,products.manage', 'throttle:60,1,seller-catalog'])->group(function () {
                Route::post('/', [SellerProductController::class, 'store']);
                Route::patch('/{product}', [SellerProductController::class, 'update'])->whereUuid('product');
                Route::delete('/{product}', [SellerProductController::class, 'destroy'])->whereUuid('product');
                Route::post('/{product}/publish', [SellerProductController::class, 'publish'])->whereUuid('product');
                Route::post('/{product}/unpublish', [SellerProductController::class, 'unpublish'])->whereUuid('product');

                Route::post('/{product}/images', [SellerProductController::class, 'uploadImage'])
                    ->whereUuid('product')
                    ->middleware('throttle:20,1,product-image');
                Route::delete('/{product}/images/{image}', [SellerProductController::class, 'destroyImage'])
                    ->whereUuid(['product', 'image']);

                Route::post('/{product}/variants', [SellerProductVariantController::class, 'store'])
                    ->whereUuid('product');
                Route::patch('/{product}/variants/{variant}', [SellerProductVariantController::class, 'update'])
                    ->whereUuid(['product', 'variant']);
                Route::delete('/{product}/variants/{variant}', [SellerProductVariantController::class, 'destroy'])
                    ->whereUuid(['product', 'variant']);
                Route::post('/{product}/variants/{variant}/stock', [SellerProductVariantController::class, 'adjustStock'])
                    ->whereUuid(['product', 'variant']);
            });
        });

        // ---- Khusus admin ----
        Route::prefix('admin')->middleware('role:admin|super_admin')->group(function () {

            // Pengajuan toko
            Route::get('/store-applications', [AdminStoreApplicationController::class, 'index']);
            Route::get('/store-applications/{application}', [AdminStoreApplicationController::class, 'show'])
                ->whereUuid('application');
            Route::get('/store-applications/{application}/photos/{type}', [AdminStoreApplicationController::class, 'photo'])
                ->whereUuid('application')
                ->where('type', 'id|selfie');
            Route::post('/store-applications/{application}/approve', [AdminStoreApplicationController::class, 'approve'])
                ->whereUuid('application');
            Route::post('/store-applications/{application}/reject', [AdminStoreApplicationController::class, 'reject'])
                ->whereUuid('application');

            // Kategori
            Route::get('/categories', [AdminCategoryController::class, 'index']);
            Route::post('/categories', [AdminCategoryController::class, 'store']);
            Route::patch('/categories/{category}', [AdminCategoryController::class, 'update'])->whereUuid('category');
            Route::delete('/categories/{category}', [AdminCategoryController::class, 'destroy'])->whereUuid('category');
            Route::post('/categories/{category}/images/{type}', [AdminCategoryController::class, 'uploadImage'])
                ->whereUuid('category')
                ->where('type', 'icon|image')
                ->middleware('throttle:20,1,catalog-image');
            Route::delete('/categories/{category}/images/{type}', [AdminCategoryController::class, 'removeImage'])
                ->whereUuid('category')
                ->where('type', 'icon|image');

            // Brand
            Route::get('/brands', [AdminBrandController::class, 'index']);
            Route::post('/brands', [AdminBrandController::class, 'store']);
            Route::patch('/brands/{brand}', [AdminBrandController::class, 'update'])->whereUuid('brand');
            Route::delete('/brands/{brand}', [AdminBrandController::class, 'destroy'])->whereUuid('brand');
            Route::post('/brands/{brand}/logo', [AdminBrandController::class, 'uploadLogo'])
                ->whereUuid('brand')
                ->middleware('throttle:20,1,catalog-image');
            Route::delete('/brands/{brand}/logo', [AdminBrandController::class, 'removeLogo'])->whereUuid('brand');
        });
    });

    // ---- Route khusus pengujian, tidak aktif di production ----
    if (! app()->environment('production')) {

        Route::post('/uji-validasi', function (Request $request) {
            $request->validate([
                'name' => ['required', 'string', 'min:3'],
            ]);

            return ApiResponse::success(null, 'Validasi lolos.');
        });

        Route::get('/uji-error', function () {
            throw new RuntimeException('Ini error uji coba.');
        });
    }
});

// ---- Konfigurasi aplikasi (merek, warna, bagian beranda) ----
Route::prefix('v1')->group(function () {
    Route::get('/app-config', [\App\Http\Controllers\Api\AppConfigController::class, 'show'])
        ->middleware('throttle:60,1,app-config');

    Route::middleware(['auth:sanctum', 'active', 'role:admin|super_admin'])->prefix('admin')->group(function () {
        Route::post('/branding/logo', [\App\Http\Controllers\Api\AdminBrandingController::class, 'logo'])
            ->middleware('throttle:10,1,admin-branding');
        Route::delete('/branding/logo', [\App\Http\Controllers\Api\AdminBrandingController::class, 'destroyLogo'])
            ->middleware('throttle:10,1,admin-branding');
    });
});

// ---- Layanan digital (PPOB): pulsa, data, PLN, e-wallet ----
Route::prefix('v1')->group(function () {
    // Callback IAK: tanpa login (keamanan dari signature).
    Route::post('/webhooks/iak', \App\Http\Controllers\Api\IakWebhookController::class)->middleware('throttle:120,1,iak-webhook');

    Route::middleware(['auth:sanctum', 'active'])->prefix('ppob')->group(function () {
        $c = \App\Http\Controllers\Api\PpobController::class;

        Route::middleware('throttle:120,1,ppob-katalog')->group(function () use ($c) {
            Route::get('/products', [$c, 'products']);
            Route::get('/brands', [$c, 'brands']);
        });

        Route::middleware('throttle:60,1,ppob-pesanan')->group(function () use ($c) {
            Route::get('/orders', [$c, 'index']);
            Route::get('/orders/{order}', [$c, 'show'])->whereUuid('order');
        });

        Route::post('/orders', [$c, 'store'])->middleware('throttle:10,1,ppob-buat');
        Route::post('/orders/{order}/cancel', [$c, 'cancel'])->whereUuid('order')->middleware('throttle:10,1,ppob-batal');

        $p = \App\Http\Controllers\Api\PpobPascaController::class;
        Route::get('/pasca/products', [$p, 'products'])->middleware('throttle:120,1,ppob-pasca-katalog');
        Route::post('/pasca/inquiry', [$p, 'inquiry'])->middleware('throttle:20,1,ppob-pasca-cek');
        Route::post('/pasca/orders', [$p, 'store'])->middleware('throttle:10,1,ppob-pasca-buat');
    });
});
// ---- Admin: layanan digital (PPOB) ----
Route::prefix('v1/admin/ppob')->middleware(['auth:sanctum', 'active', 'role:admin|super_admin'])->group(function () {
    $c = \App\Http\Controllers\Api\AdminPpobController::class;

    Route::middleware('throttle:60,1,admin-ppob-baca')->group(function () use ($c) {
        Route::get('/summary', [$c, 'summary']);
        Route::get('/orders', [$c, 'orders']);
        Route::get('/orders/{uuid}', [$c, 'order'])->whereUuid('uuid');
        Route::get('/products', [$c, 'products']);
    });

    Route::middleware('throttle:30,1,admin-ppob-tulis')->group(function () use ($c) {
        Route::post('/orders/{uuid}/recheck', [$c, 'recheck'])->whereUuid('uuid');
        Route::post('/orders/{uuid}/refund/complete', [$c, 'completeRefund'])->whereUuid('uuid');
        Route::post('/orders/{uuid}/refund/retry', [$c, 'retryRefund'])->whereUuid('uuid');
        Route::post('/orders/{uuid}/refund/fail', [$c, 'failRefund'])->whereUuid('uuid');
        Route::patch('/products/{uuid}', [$c, 'updateProduct'])->whereUuid('uuid');
    });
});
// ---- Admin: pengaturan harga jual layanan digital (massal, Excel, riwayat) ----
Route::prefix('v1/admin/ppob/harga')->middleware(['auth:sanctum', 'active', 'role:admin|super_admin'])->group(function () {
    $c = \App\Http\Controllers\Api\AdminPpobPriceController::class;

    Route::middleware('throttle:60,1,admin-ppob-baca')->group(function () use ($c) {
        Route::get('/aturan', [$c, 'aturan']);
        Route::get('/riwayat', [$c, 'riwayat']);
    });

    Route::middleware('throttle:30,1,admin-ppob-tulis')->group(function () use ($c) {
        Route::post('/pratinjau', [$c, 'pratinjau']);
        Route::post('/terapkan', [$c, 'terapkan']);
        Route::post('/excel/pratinjau', [$c, 'excelPratinjau']);
        Route::post('/excel/terapkan', [$c, 'excelTerapkan']);
        Route::post('/riwayat/{batch}/kembalikan', [$c, 'kembalikan'])->whereUuid('batch');
    });
});
