<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\GatewayController;
use App\Http\Controllers\ConsoleController;
use App\Http\Controllers\AdminController;
use App\Http\Controllers\PayoutController;
use App\Http\Controllers\HealthController;
use App\Http\Controllers\AdminAccessController;
use App\Http\Controllers\AdminArchiveController;
use App\Http\Controllers\PaymentCallbackController;
use App\Http\Controllers\NativePaymentNotificationController;
use App\Http\Controllers\NativeRefundNotificationController;
use App\Http\Controllers\AccountController;
use App\Http\Controllers\AdminSettingsController;
use Illuminate\Support\Facades\Route;

Route::prefix('auth')->group(function () {
    Route::get('security-policy', [AuthController::class, 'securityPolicy']);
    Route::post('verification-codes', [AuthController::class, 'sendVerificationCode']);
    Route::post('register', [AuthController::class, 'register']);
    Route::post('login', [AuthController::class, 'login']);
    Route::post('forgot-password', [AuthController::class, 'forgotPassword']);
    Route::post('reset-password', [AuthController::class, 'resetPassword']);
});

Route::middleware(['auth:sanctum', 'active'])->group(function () {
    Route::get('me', [AuthController::class, 'me']);
    Route::post('auth/logout', [AuthController::class, 'logout']);
    Route::prefix('account')->controller(AccountController::class)->group(function () {
        Route::get('/', 'show');
        Route::get('security', 'security');
        Route::put('profile', 'updateProfile');
        Route::put('password', 'updatePassword');
        Route::post('identity', 'submitIdentity');
        Route::delete('sessions/{session}', 'revokeSession')
            ->where('session', '(session|token)_[A-Za-z0-9]+');
        Route::post('sessions/revoke-others', 'revokeOtherSessions');
    });

    Route::prefix('console/v1')->controller(ConsoleController::class)->group(function () {
        Route::get('dashboard', 'dashboard');
        Route::get('market/categories', 'marketCategories');
        Route::get('payment-capabilities', 'paymentCapabilities');
        Route::get('products', 'products');
        Route::get('products/{product}', 'productDetail');
        Route::post('products/{product}/debug', 'debugProduct');
        Route::get('products/{product}/debug-history', 'debugHistory');
        Route::get('packages', 'packages');
        Route::get('user-packages', 'userPackages');
        Route::get('package-orders', 'packageOrders');
        Route::post('package-orders', 'purchasePackage');
        Route::post('package-orders/external', 'createExternalPackageOrder');
        Route::get('wallet', 'wallet');
        Route::get('recharges', 'rechargeOrders');
        Route::post('recharges/external', 'createExternalRecharge');
        Route::post('recharges', 'recharge');
        Route::get('payments/{payment}', 'payment');
        Route::get('api-keys', 'apiKeys');
        Route::post('api-keys', 'createApiKey');
        Route::put('api-keys/{apiKey}', 'updateApiKey');
        Route::delete('api-keys/{apiKey}', 'revokeApiKey');
        Route::get('calls', 'calls');
        Route::get('calls/{call}', 'callDetail');
        Route::get('referral', 'referral');
    });
    Route::get('console/v1/payout-requests', [PayoutController::class, 'index']);
    Route::post('console/v1/payout-requests', [PayoutController::class, 'store']);
});

Route::prefix('admin/v1')->middleware(['auth:sanctum', 'active', 'permission:admin.console.access', 'admin.session'])->controller(AdminController::class)->group(function () {
    Route::get('dashboard', 'dashboard')->middleware('permission:api.call.log.view');
    Route::get('products', 'products')->middleware('permission:api.product.view');
    Route::get('products/{product}', 'productDetail')->middleware('permission:api.product.view');
    Route::get('product-options', 'productOptions')->middleware('permission:api.product.view');
    Route::get('categories', 'categories')->middleware('permission:api.product.view');
    Route::post('categories', 'storeCategory')->middleware('permission:api.product.manage');
    Route::put('categories/{category}', 'updateCategory')->middleware('permission:api.product.manage');
    Route::post('products', 'storeProduct')->middleware('permission:api.product.manage');
    Route::put('products/{product}', 'updateProduct')->middleware('permission:api.product.manage');
    Route::get('packages', 'packages')->middleware('permission:api.package.view');
    Route::post('packages', 'storePackage')->middleware('permission:api.package.manage');
    Route::put('packages/{package}', 'updatePackage')->middleware('permission:api.package.manage');
    Route::get('providers', 'providers')->middleware('permission:api.provider.manage');
    Route::post('providers', 'storeProvider')->middleware('permission:api.provider.manage');
    Route::put('providers/{provider}', 'updateProvider')->middleware('permission:api.provider.manage');
    Route::get('provider-credentials', 'providerCredentials')->middleware('permission:api.provider.manage');
    Route::get('provider-options', 'providerOptions')->middleware('permission:api.provider.manage');
    Route::post('provider-credentials', 'storeProviderCredential')->middleware('permission:api.provider.manage');
    Route::put('provider-credentials/{credential}', 'updateProviderCredential')->middleware('permission:api.provider.manage');
    Route::delete('provider-credentials/{credential}', 'destroyProviderCredential')->middleware('permission:api.provider.manage');
    Route::get('routes', 'routes')->middleware('permission:api.provider.manage');
    Route::post('routes', 'storeRoute')->middleware('permission:api.provider.manage');
    Route::post('routes/validate', 'validateRouteConfiguration')->middleware('permission:api.provider.manage');
    Route::put('routes/{route}', 'updateRoute')->middleware('permission:api.provider.manage');
    Route::get('roles', 'roles')->middleware('permission:user.manage');
    Route::get('users', 'users')->middleware('permission:user.manage,wallet.adjust');
    Route::get('users/{user}', 'userDetail')->middleware('permission:user.manage,wallet.adjust');
    Route::put('users/{user}', 'updateUser')->middleware('permission:user.manage');
    Route::post('users/{user}/wallet-adjustments', 'adjustUserWallet')->middleware('permission:wallet.adjust');
    Route::get('identity-verifications', 'identityVerifications')->middleware('permission:user.manage');
    Route::put('identity-verifications/{verification}/review', 'reviewIdentity')->middleware('permission:user.manage');
    Route::get('calls', 'calls')->middleware('permission:api.call.log.view');
    Route::get('calls/{call}', 'callDetail')->middleware('permission:api.call.log.view');
    Route::post('calls/{call}/refund', 'refundCall')->middleware('permission:wallet.refund');
    Route::get('package-orders', 'packageOrders')->middleware('permission:api.package.order.view');
    Route::get('user-packages', 'userPackages')->middleware('permission:api.package.order.view');
    Route::get('quota-ledger', 'quotaLedger')->middleware('permission:api.package.order.view');
    Route::post('package-orders/{order}/confirm', 'confirmPackageOrder')->middleware('permission:api.package.adjust');
    Route::post('package-orders/{order}/refund', 'refundPackageOrder')->middleware('permission:wallet.refund');
    Route::post('user-packages/{userPackage}/adjust', 'adjustUserPackage')->middleware('permission:api.package.adjust');
    Route::get('commissions', 'commissions')->middleware('permission:commission.view');
    Route::get('payouts', 'payouts')->middleware('permission:commission.settle');
    Route::get('recharge-orders', 'rechargeOrders')->middleware('permission:wallet.refund');
    Route::post('recharge-orders/{order}/refund', 'refundRecharge')->middleware('permission:wallet.refund');
    Route::get('audits', 'audits')->middleware('permission:system.settings');
    Route::get('access/permissions', [AdminAccessController::class, 'permissions'])
        ->middleware('permission:access.role.manage,access.permission.manage');
    Route::post('access/permissions', [AdminAccessController::class, 'storePermission'])
        ->middleware('permission:access.permission.manage');
    Route::put('access/permissions/{permission}', [AdminAccessController::class, 'updatePermission'])
        ->middleware('permission:access.permission.manage');
    Route::delete('access/permissions/{permission}', [AdminAccessController::class, 'destroyPermission'])
        ->middleware('permission:access.permission.manage');
    Route::get('access/roles', [AdminAccessController::class, 'roles'])
        ->middleware('permission:access.role.manage,access.permission.manage');
    Route::post('access/roles', [AdminAccessController::class, 'storeRole'])
        ->middleware('permission:access.role.manage');
    Route::put('access/roles/{role}', [AdminAccessController::class, 'updateRole'])
        ->middleware('permission:access.role.manage');
    Route::delete('access/roles/{role}', [AdminAccessController::class, 'destroyRole'])
        ->middleware('permission:access.role.manage');
    Route::get('archive/status', [AdminArchiveController::class, 'status'])->middleware('permission:system.settings');
    Route::get('settings', [AdminSettingsController::class, 'index'])->middleware('permission:system.settings');
    Route::put('settings', [AdminSettingsController::class, 'batch'])->middleware('permission:system.settings');
    Route::post('settings/tests/storage', [AdminSettingsController::class, 'testStorage'])->middleware('permission:system.settings');
    Route::post('settings/tests/payment/{channel}', [AdminSettingsController::class, 'testPayment'])
        ->where('channel', 'alipay|wechat')->middleware('permission:system.settings');
    Route::post('settings/tests/sms', [AdminSettingsController::class, 'testSms'])
        ->middleware('permission:system.settings');
    Route::put('settings/{key}', [AdminSettingsController::class, 'update'])->where('key', '.*')->middleware('permission:system.settings');
});

Route::get('site-config', [AdminSettingsController::class, 'publicConfig']);

Route::put('admin/v1/payouts/{payout}/review', [PayoutController::class, 'review'])
    ->middleware(['auth:sanctum', 'active', 'permission:admin.console.access', 'admin.session', 'permission:commission.settle']);

Route::get('health', HealthController::class);

// Payment providers post a normalized, signed callback here. Authentication
// is by HMAC signature, not by a console session or API key.
Route::post('payment/callback/{channel}', PaymentCallbackController::class)
    ->where('channel', 'alipay|wechat');

Route::post('payment/notify/{channel}', NativePaymentNotificationController::class)
    ->where('channel', 'alipay|wechat');
Route::post('payment/notify/{channel}/refund', NativeRefundNotificationController::class)
    ->where('channel', 'alipay|wechat');

Route::match(['get', 'post', 'put', 'patch', 'delete'], 'v1/{path}', GatewayController::class)
    ->where('path', '.*')->middleware('api.key');
