<?php

declare(strict_types=1);

use App\Http\Controllers\Admin\AdminCatalogController;
use App\Http\Controllers\Admin\AdminOrderController;
use App\Http\Controllers\Admin\AdminStatsController;
use App\Http\Controllers\Admin\AdminUserController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\LogoutController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\B2c\PurchaseRequestController;
use App\Http\Controllers\Catalog\AreaController;
use App\Http\Controllers\Catalog\LobsterSpeciesController;
use App\Http\Controllers\Catalog\SizeGradeController;
use App\Http\Controllers\Farm\FarmController;
use App\Http\Controllers\Map\PublicMapAreaController;
use App\Http\Controllers\Notification\NotificationController;
use App\Http\Controllers\Order\OrderController;
use App\Http\Controllers\Order\OrderPaymentController;
use App\Http\Controllers\Order\OrderSettlementController;
use App\Http\Controllers\Raft\RaftController;
use App\Http\Controllers\Rfq\AdminRfqController;
use App\Http\Controllers\Rfq\QuotationController;
use App\Http\Controllers\Rfq\RfqController;
use App\Http\Controllers\Stats\PublicStatsController;
use App\Http\Controllers\Supply\AdminSupplyListingController;
use App\Http\Controllers\Supply\PublicSupplyListingController;
use App\Http\Controllers\Supply\SupplyImageController;
use App\Http\Controllers\Supply\SupplyListingController;
use App\Http\Controllers\User\ProfileController;
use App\Http\Controllers\Verification\AdminVerificationController;
use App\Http\Controllers\Verification\FarmerVerificationController;
use App\Http\Controllers\Verification\VerificationDocumentController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    Route::get('/areas', AreaController::class);
    Route::get('/lobster-species', LobsterSpeciesController::class);
    Route::get('/size-grades', SizeGradeController::class);
    Route::get('/supply-listings', [PublicSupplyListingController::class, 'index']);
    Route::get('/supply-listings/{listing}', [PublicSupplyListingController::class, 'show']);
    Route::get('/map/areas', PublicMapAreaController::class);
    Route::get('/public/stats', PublicStatsController::class)
        ->middleware('throttle:public-stats');
});

Route::prefix('v1/auth')->middleware('throttle:registration')->group(function (): void {
    Route::post('/register', RegisterController::class);
});

Route::post('/v1/auth/login', LoginController::class)
    ->middleware('throttle:login');

Route::post('/v1/auth/logout', LogoutController::class)
    ->middleware(['auth:sanctum', 'active']);

Route::middleware(['auth:sanctum', 'active'])->group(function (): void {
    Route::get('/v1/me', [ProfileController::class, 'show']);
    Route::patch('/v1/me', [ProfileController::class, 'update']);
});

Route::prefix('v1/farmer')
    ->middleware(['auth:sanctum', 'active', 'role:FARMER'])
    ->group(function (): void {
        Route::get('/farm', [FarmController::class, 'show']);
        Route::post('/farm', [FarmController::class, 'store']);
        Route::patch('/farm', [FarmController::class, 'update']);

        Route::get('/rafts', [RaftController::class, 'index']);
        Route::post('/rafts', [RaftController::class, 'store']);
        Route::get('/rafts/{raft}', [RaftController::class, 'show']);
        Route::patch('/rafts/{raft}', [RaftController::class, 'update']);
        Route::post('/rafts/{raft}/deactivate', [RaftController::class, 'deactivate']);
        Route::post('/rafts/{raft}/activate', [RaftController::class, 'activate']);

        Route::get('/verification', [FarmerVerificationController::class, 'show']);
        Route::post('/verification-requests', [FarmerVerificationController::class, 'store'])
            ->middleware('throttle:verification-upload');

        Route::get('/supply-listings', [SupplyListingController::class, 'index']);
        Route::post('/supply-listings', [SupplyListingController::class, 'store']);
        Route::get('/supply-listings/{listing}', [SupplyListingController::class, 'show']);
        Route::patch('/supply-listings/{listing}', [SupplyListingController::class, 'update']);
        Route::delete('/supply-listings/{listing}', [SupplyListingController::class, 'destroy']);
        Route::patch('/supply-listings/{listing}/quantity', [SupplyListingController::class, 'updateQuantity']);
        Route::post('/supply-listings/{listing}/submit', [SupplyListingController::class, 'submit']);
        Route::post('/supply-listings/{listing}/mark-sold-out', [SupplyListingController::class, 'markSoldOut']);
        Route::post('/supply-listings/{listing}/reopen', [SupplyListingController::class, 'reopen']);
        Route::post('/supply-listings/{listing}/close', [SupplyListingController::class, 'close']);

        Route::post('/supply-listings/{listing}/images', [SupplyImageController::class, 'store'])
            ->middleware('throttle:supply-image-upload');
        Route::patch('/supply-listings/{listing}/images/{image}', [SupplyImageController::class, 'update']);
        Route::delete('/supply-listings/{listing}/images/{image}', [SupplyImageController::class, 'destroy']);
    });

Route::get('/v1/verification-documents/{document}/download', [VerificationDocumentController::class, 'download'])
    ->middleware(['auth:sanctum', 'active', 'role:FARMER,ADMIN']);

Route::get('/v1/rfqs', [RfqController::class, 'index'])
    ->middleware(['auth:sanctum', 'active', 'role:TRADER,FARMER', 'throttle:rfq-read']);
Route::get('/v1/rfqs/{rfq}', [RfqController::class, 'show'])
    ->middleware(['auth:sanctum', 'active', 'role:TRADER,FARMER', 'throttle:rfq-read']);
Route::get('/v1/rfqs/{rfq}/contact', [RfqController::class, 'contact'])
    ->middleware(['auth:sanctum', 'active', 'role:TRADER,FARMER', 'throttle:rfq-read']);

Route::post('/v1/rfqs', [RfqController::class, 'store'])
    ->middleware(['auth:sanctum', 'active', 'role:TRADER', 'throttle:rfq-create']);
Route::post('/v1/rfqs/{rfq}/reject', [RfqController::class, 'reject'])
    ->middleware(['auth:sanctum', 'active', 'role:FARMER', 'throttle:rfq-action']);
Route::post('/v1/rfqs/{rfq}/cancel', [RfqController::class, 'cancel'])
    ->middleware(['auth:sanctum', 'active', 'role:TRADER', 'throttle:rfq-action']);
Route::post('/v1/rfqs/{rfq}/quotations', [QuotationController::class, 'store'])
    ->middleware(['auth:sanctum', 'active', 'role:FARMER', 'throttle:rfq-negotiate']);
Route::post('/v1/quotations/{quotation}/counter', [QuotationController::class, 'counter'])
    ->middleware(['auth:sanctum', 'active', 'role:TRADER,FARMER', 'throttle:rfq-negotiate']);
Route::post('/v1/quotations/{quotation}/reject', [QuotationController::class, 'reject'])
    ->middleware(['auth:sanctum', 'active', 'role:TRADER,FARMER', 'throttle:rfq-action']);
Route::post('/v1/quotations/{quotation}/confirm', [QuotationController::class, 'confirm'])
    ->middleware(['auth:sanctum', 'active', 'role:TRADER,FARMER', 'throttle:rfq-action']);

Route::get('/v1/orders', [OrderController::class, 'index'])
    ->middleware(['auth:sanctum', 'active', 'role:TRADER,FARMER', 'throttle:order-read']);
Route::get('/v1/orders/{order}', [OrderController::class, 'show'])
    ->middleware(['auth:sanctum', 'active', 'role:TRADER,FARMER', 'throttle:order-read']);
Route::post('/v1/orders', [OrderController::class, 'store'])
    ->middleware(['auth:sanctum', 'active', 'role:TRADER,FARMER', 'throttle:order-write']);
Route::post('/v1/orders/{order}/confirm', [OrderController::class, 'confirm'])
    ->middleware(['auth:sanctum', 'active', 'role:FARMER', 'throttle:order-write']);
Route::post('/v1/orders/{order}/start', [OrderController::class, 'start'])
    ->middleware(['auth:sanctum', 'active', 'role:FARMER', 'throttle:order-write']);
Route::post('/v1/orders/{order}/deliver', [OrderController::class, 'deliver'])
    ->middleware(['auth:sanctum', 'active', 'role:TRADER,FARMER', 'throttle:order-write']);
Route::post('/v1/orders/{order}/complete', [OrderController::class, 'complete'])
    ->middleware(['auth:sanctum', 'active', 'role:TRADER,FARMER', 'throttle:order-write']);
Route::post('/v1/orders/{order}/cancel', [OrderController::class, 'cancel'])
    ->middleware(['auth:sanctum', 'active', 'role:TRADER,FARMER', 'throttle:order-write']);
Route::get('/v1/orders/{order}/settlement', [OrderSettlementController::class, 'show'])
    ->middleware(['auth:sanctum', 'active', 'role:TRADER,FARMER', 'throttle:order-read']);
Route::put('/v1/orders/{order}/settlement', [OrderSettlementController::class, 'upsert'])
    ->middleware(['auth:sanctum', 'active', 'role:TRADER,FARMER', 'throttle:order-write']);
Route::post('/v1/orders/{order}/settlement/confirm', [OrderSettlementController::class, 'confirm'])
    ->middleware(['auth:sanctum', 'active', 'role:TRADER,FARMER', 'throttle:order-write']);
Route::post('/v1/orders/{order}/settlement/dispute', [OrderSettlementController::class, 'dispute'])
    ->middleware(['auth:sanctum', 'active', 'role:TRADER,FARMER', 'throttle:order-write']);
Route::get('/v1/orders/{order}/settlement/revisions', [OrderSettlementController::class, 'revisions'])
    ->middleware(['auth:sanctum', 'active', 'role:TRADER,FARMER', 'throttle:order-read']);
Route::get('/v1/orders/{order}/payments', [OrderPaymentController::class, 'index'])
    ->middleware(['auth:sanctum', 'active', 'role:TRADER,FARMER', 'throttle:order-read']);
Route::post('/v1/orders/{order}/payments', [OrderPaymentController::class, 'store'])
    ->middleware(['auth:sanctum', 'active', 'role:TRADER,FARMER', 'throttle:order-write']);
Route::post('/v1/orders/{order}/payments/{payment}/confirm', [OrderPaymentController::class, 'confirm'])
    ->middleware(['auth:sanctum', 'active', 'role:TRADER,FARMER', 'throttle:order-write']);
Route::post('/v1/orders/{order}/payments/{payment}/dispute', [OrderPaymentController::class, 'dispute'])
    ->middleware(['auth:sanctum', 'active', 'role:TRADER,FARMER', 'throttle:order-write']);
Route::get('/v1/orders/{order}/events', [OrderController::class, 'events'])
    ->middleware(['auth:sanctum', 'active', 'role:TRADER,FARMER', 'throttle:order-read']);

Route::get('/v1/purchase-requests', [PurchaseRequestController::class, 'index'])
    ->middleware(['auth:sanctum', 'active', 'role:CUSTOMER,FARMER', 'throttle:order-read']);
Route::post('/v1/purchase-requests', [PurchaseRequestController::class, 'store'])
    ->middleware(['auth:sanctum', 'active', 'role:CUSTOMER', 'throttle:order-write']);
Route::get('/v1/purchase-requests/{purchaseRequest}', [PurchaseRequestController::class, 'show'])
    ->middleware(['auth:sanctum', 'active', 'role:CUSTOMER,FARMER', 'throttle:order-read']);
Route::post('/v1/purchase-requests/{purchaseRequest}/cancel', [PurchaseRequestController::class, 'cancel'])
    ->middleware(['auth:sanctum', 'active', 'role:CUSTOMER', 'throttle:order-write']);
Route::post('/v1/purchase-requests/{purchaseRequest}/view', [PurchaseRequestController::class, 'view'])
    ->middleware(['auth:sanctum', 'active', 'role:FARMER', 'throttle:order-write']);
Route::post('/v1/purchase-requests/{purchaseRequest}/respond', [PurchaseRequestController::class, 'respond'])
    ->middleware(['auth:sanctum', 'active', 'role:FARMER', 'throttle:order-write']);
Route::post('/v1/purchase-requests/{purchaseRequest}/close', [PurchaseRequestController::class, 'close'])
    ->middleware(['auth:sanctum', 'active', 'role:FARMER', 'throttle:order-write']);

Route::get('/v1/notifications', [NotificationController::class, 'index'])
    ->middleware(['auth:sanctum', 'active', 'throttle:order-read']);
Route::get('/v1/notifications/unread-count', [NotificationController::class, 'unreadCount'])
    ->middleware(['auth:sanctum', 'active', 'throttle:order-read']);
Route::post('/v1/notifications/read-all', [NotificationController::class, 'markAllRead'])
    ->middleware(['auth:sanctum', 'active', 'throttle:order-write']);
Route::post('/v1/notifications/{notification}/read', [NotificationController::class, 'markRead'])
    ->middleware(['auth:sanctum', 'active', 'throttle:order-write']);

Route::prefix('v1/admin')
    ->middleware(['auth:sanctum', 'active', 'role:ADMIN'])
    ->group(function (): void {
        Route::get('/stats', [AdminStatsController::class, 'show'])->middleware('throttle:rfq-read');

        Route::get('/verification-requests', [AdminVerificationController::class, 'index']);
        Route::get('/verification-requests/{verificationRequest}', [AdminVerificationController::class, 'show']);
        Route::post('/verification-requests/{verificationRequest}/approve', [AdminVerificationController::class, 'approve']);
        Route::post('/verification-requests/{verificationRequest}/reject', [AdminVerificationController::class, 'reject']);

        Route::get('/supply-listings', [AdminSupplyListingController::class, 'index']);
        Route::get('/supply-listings/{listing}', [AdminSupplyListingController::class, 'show']);
        Route::post('/supply-listings/{listing}/approve', [AdminSupplyListingController::class, 'approve']);
        Route::post('/supply-listings/{listing}/reject', [AdminSupplyListingController::class, 'reject']);
        Route::post('/supply-listings/{listing}/hide', [AdminSupplyListingController::class, 'hide']);
        Route::post('/supply-listings/{listing}/unhide', [AdminSupplyListingController::class, 'unhide']);

        Route::get('/rfqs', [AdminRfqController::class, 'index'])->middleware('throttle:rfq-read');
        Route::get('/rfqs/{rfq}', [AdminRfqController::class, 'show'])->middleware('throttle:rfq-read');

        Route::get('/orders', [AdminOrderController::class, 'index'])->middleware('throttle:rfq-read');
        Route::get('/orders/{order}', [AdminOrderController::class, 'show'])->middleware('throttle:rfq-read');

        Route::get('/users', [AdminUserController::class, 'index'])->middleware('throttle:rfq-read');
        Route::get('/users/{user}', [AdminUserController::class, 'show'])->middleware('throttle:rfq-read');
        Route::post('/users/{user}/lock', [AdminUserController::class, 'lock'])->middleware('throttle:order-write');
        Route::post('/users/{user}/unlock', [AdminUserController::class, 'unlock'])->middleware('throttle:order-write');

        Route::get('/areas', [AdminCatalogController::class, 'indexAreas'])->middleware('throttle:rfq-read');
        Route::post('/areas', [AdminCatalogController::class, 'storeArea'])->middleware('throttle:order-write');
        Route::patch('/areas/{area}', [AdminCatalogController::class, 'updateArea'])->middleware('throttle:order-write');

        Route::get('/lobster-species', [AdminCatalogController::class, 'indexSpecies'])->middleware('throttle:rfq-read');
        Route::post('/lobster-species', [AdminCatalogController::class, 'storeSpecies'])->middleware('throttle:order-write');
        Route::patch('/lobster-species/{species}', [AdminCatalogController::class, 'updateSpecies'])->middleware('throttle:order-write');

        Route::get('/size-grades', [AdminCatalogController::class, 'indexSizeGrades'])->middleware('throttle:rfq-read');
        Route::post('/size-grades', [AdminCatalogController::class, 'storeSizeGrade'])->middleware('throttle:order-write');
        Route::patch('/size-grades/{sizeGrade}', [AdminCatalogController::class, 'updateSizeGrade'])->middleware('throttle:order-write');
    });
