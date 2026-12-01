<?php

use App\Http\Controllers\Api\V1\Admin\AuditLogController;
use App\Http\Controllers\Api\V1\Admin\CommissionRuleController;
use App\Http\Controllers\Api\V1\Admin\DisputeController;
use App\Http\Controllers\Api\V1\Admin\PaymentMethodAvailabilityController;
use App\Http\Controllers\Api\V1\Admin\ReportController;
use App\Http\Controllers\Api\V1\Admin\RefundController;
use App\Http\Controllers\Api\V1\Admin\SettlementController;
use App\Http\Controllers\Api\V1\Admin\SupplierController as AdminSupplierController;
use App\Http\Controllers\Api\V1\Admin\TransactionController as AdminTransactionController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\OrderController;
use App\Http\Controllers\Api\V1\PaymentController;
use App\Http\Controllers\Api\V1\PaymentMethodController;
use App\Http\Controllers\Api\V1\SupplierController;
use App\Http\Controllers\Api\V1\TransactionController;
use App\Http\Controllers\Api\V1\WebhookController;
use App\Http\Controllers\Api\V1\SupplierPortalController;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\V1\NotificationController;

Route::prefix('v1')->group(function () {
    Route::get('/health', function () {
        return response()->json([
            'status' => 'ok',
            'time' => now()->toIso8601String(),
        ]);
    });

    // Coordonnées du support (publiques : utiles avant même la connexion).
    Route::get('/support', function () {
        return response()->json([
            'data' => [
                'company_name' => config('receipts.company_name'),
                'support_email' => config('receipts.support_email'),
                'support_phone' => config('receipts.support_phone'),
            ],
        ]);
    });

    // Événements du prestataire : pas de jeton, l'authenticité repose sur la signature.
    Route::post('/webhooks/{provider}', [WebhookController::class, 'handle'])
        ->where('provider', '[a-z0-9_]+')
        ->middleware('throttle:120,1');

    Route::prefix('auth')->group(function () {
        Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:10,1');
        Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:5,1');

        Route::middleware(['auth:sanctum', 'role:client,supplier,admin,finance'])->group(function () {
            Route::get('/me', [AuthController::class, 'me']);
            Route::post('/logout', [AuthController::class, 'logout']);
        });
    });

    // Portail fournisseur : chaque fournisseur ne voit que ses propres transactions et reversements.
    Route::middleware(['auth:sanctum', 'role:supplier'])->prefix('supplier')->group(function () {
        Route::get('/profile', [SupplierPortalController::class, 'profile']);
        Route::get('/transactions', [SupplierPortalController::class, 'transactions']);
        Route::get('/settlements', [SupplierPortalController::class, 'settlements']);
    });

    Route::middleware(['auth:sanctum', 'role:client,supplier,admin,finance'])->group(function () {
        Route::get('/suppliers', [SupplierController::class, 'index']);
        Route::get('/suppliers/{supplier}', [SupplierController::class, 'show']);
        Route::get('/payment-methods', [PaymentMethodController::class, 'index']);
    });

    // Commandes et paiements : réservés aux clients, chacun ne voit que les siens.
    Route::middleware(['auth:sanctum', 'role:client'])->group(function () {
        Route::post('/orders', [OrderController::class, 'store']);
        Route::get('/orders/{order}', [OrderController::class, 'show']);
        Route::post('/orders/{order}/payment-intent', [PaymentController::class, 'intent'])->middleware('throttle:20,1');
        Route::get('/payments/{payment}', [PaymentController::class, 'show']);
    });

    // Historique et reçus du client.
    Route::middleware(['auth:sanctum', 'role:client'])->prefix('me')->group(function () {
        Route::get('/transactions', [TransactionController::class, 'index']);
        Route::get('/transactions/{payment}', [TransactionController::class, 'show']);
        Route::get('/transactions/{payment}/receipt', [TransactionController::class, 'receipt']);
        Route::get('/receipts/{receipt}/download', [TransactionController::class, 'download']);
    });

    // Notifications in-app : clients et fournisseurs, chacun ne voit que les siennes.
    Route::middleware(['auth:sanctum', 'role:client,supplier'])->prefix('me')->group(function () {
        Route::get('/notifications', [NotificationController::class, 'index']);
        Route::post('/notifications/read-all', [NotificationController::class, 'readAll']);
        Route::post('/notifications/{notification}/read', [NotificationController::class, 'markRead']);
    });

    // Consultation des règles de commission, rapport de rapprochement, historique centralisé
    // et reversements : administrateur et responsable financier.
    Route::middleware(['auth:sanctum', 'role:admin,finance'])->prefix('admin')->group(function () {
        Route::get('/commission-rules', [CommissionRuleController::class, 'index']);
        Route::get('/reports/settlements', [ReportController::class, 'settlements']);
        Route::get('/transactions', [AdminTransactionController::class, 'index']);
        Route::get('/settlements', [SettlementController::class, 'index']);
        Route::post('/settlements/{settlement}/confirm', [SettlementController::class, 'confirm']);
    });

    Route::middleware(['auth:sanctum', 'role:admin'])->prefix('admin')->group(function () {
        Route::get('/ping', fn () => response()->json(['message' => 'admin ok']));

        Route::get('/suppliers', [AdminSupplierController::class, 'index']);
        Route::post('/suppliers', [AdminSupplierController::class, 'store']);
        Route::patch('/suppliers/{supplier}', [AdminSupplierController::class, 'update']);
        Route::post('/suppliers/{supplier}/approve', [AdminSupplierController::class, 'approve']);
        Route::post('/suppliers/{supplier}/suspend', [AdminSupplierController::class, 'suspend']);

        Route::post('/commission-rules', [CommissionRuleController::class, 'store']);
        Route::post('/commission-rules/{commissionRule}/retire', [CommissionRuleController::class, 'retire']);

        Route::post('/refunds', [RefundController::class, 'store']);

        Route::post('/payments/{payment}/dispute', [DisputeController::class, 'open']);
        Route::post('/payments/{payment}/resolve-dispute', [DisputeController::class, 'resolve']);

        Route::get('/audit-logs', [AuditLogController::class, 'index']);

        Route::get('/payment-methods', [PaymentMethodAvailabilityController::class, 'index']);
        Route::patch('/payment-methods/{country}/{method}', [PaymentMethodAvailabilityController::class, 'update']);
    });
});
