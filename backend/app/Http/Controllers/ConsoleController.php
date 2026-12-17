<?php

namespace App\Http\Controllers;

use App\Http\Resources\MarketProductResource;
use App\Http\Resources\PaymentAttemptResource;
use App\Http\Resources\PaymentOrderResource;
use App\Models\ApiCategory;
use App\Models\ApiCallLog;
use App\Models\ApiKey;
use App\Models\ApiPackage;
use App\Models\ApiProduct;
use App\Models\PackageOrder;
use App\Models\PaymentAttempt;
use App\Models\RechargeOrder;
use App\Models\UserPackage;
use App\Models\WalletLedger;
use App\Services\Billing\ApiKeyService;
use App\Services\Billing\PackageOrderService;
use App\Services\Billing\WalletService;
use App\Support\ApiResponse;
use App\Services\Gateway\GatewayService;
use App\Services\Operations\PayloadArchiveService;
use App\Services\Payments\PaymentCheckoutService;
use App\Services\Payments\PaymentGatewayException;
use App\Services\Payments\PaymentSettlementService;
use App\Services\Payments\PaymentManager;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ConsoleController extends Controller
{
    public function dashboard(Request $request)
    {
        $userId = $request->user()->id;
        $today = now()->toDateString();
        $trendStart = now()->subDays(6)->toDateString();
        $daily = DB::table('api_user_daily_stats')
            ->where('user_id', $userId)->where('stat_date', $today)
            ->selectRaw('COALESCE(SUM(total_calls), 0) total_calls')
            ->selectRaw('COALESCE(SUM(success_calls), 0) success_calls')
            ->selectRaw('COALESCE(SUM(spend_amount), 0) spend_amount')
            ->first();
        $totalCalls = (int) ($daily->total_calls ?? 0);
        $successCalls = (int) ($daily->success_calls ?? 0);
        $trendRows = DB::table('api_user_daily_stats')
            ->where('user_id', $userId)
            ->whereBetween('stat_date', [$trendStart, $today])
            ->groupBy('stat_date')
            ->orderBy('stat_date')
            ->selectRaw('stat_date, COALESCE(SUM(total_calls), 0) total_calls')
            ->selectRaw('COALESCE(SUM(success_calls), 0) success_calls')
            ->selectRaw('COALESCE(SUM(spend_amount), 0) spend_amount')
            ->get()
            ->keyBy(fn ($row) => (string) $row->stat_date);
        $usageTrend = collect(range(6, 0))->map(function (int $daysAgo) use ($trendRows) {
            $date = now()->subDays($daysAgo)->toDateString();
            $row = $trendRows->get($date);

            return [
                'date' => $date,
                'total_calls' => (int) ($row->total_calls ?? 0),
                'success_calls' => (int) ($row->success_calls ?? 0),
                'spend_amount' => bcadd((string) ($row->spend_amount ?? '0'), '0', 6),
            ];
        })->values();

        return ApiResponse::success([
            'balance' => $request->user()->wallet?->balance ?? '0.000000',
            'available_quota' => (int) UserPackage::query()->where('user_id', $userId)->where('status', 'active')->sum('available_units'),
            'calls_today' => $totalCalls,
            'spend_today' => bcadd((string) ($daily->spend_amount ?? '0'), '0', 6),
            'success_rate' => $totalCalls ? round($successCalls * 100 / $totalCalls, 2) : 100,
            'recent_calls' => ApiCallLog::query()->where('user_id', $userId)->orderByDesc('id')->limit(8)->get(),
            'active_packages' => UserPackage::query()->where('user_id', $userId)->where('status', 'active')->count(),
            'active_api_keys' => ApiKey::query()
                ->where('user_id', $userId)
                ->where('status', 'active')
                ->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()))
                ->count(),
            'usage_trend' => $usageTrend,
        ]);
    }

    public function marketCategories()
    {
        $categories = ApiCategory::query()
            ->where('status', 'active')
            ->whereHas('products', fn ($query) => $query->where('status', 'active'))
            ->withCount(['products as product_count' => fn ($query) => $query->where('status', 'active')])
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get(['id', 'code', 'name', 'description', 'icon', 'color', 'sort_order', 'status']);

        return ApiResponse::success($categories);
    }

    public function paymentCapabilities(PaymentManager $payments)
    {
        return ApiResponse::success($payments->capabilities());
    }

    public function products(Request $request)
    {
        $filters = $request->validate([
            'keyword' => ['nullable', 'string', 'max:128'],
            'category_id' => ['nullable', 'integer', 'exists:api_categories,id'],
            'billing_mode' => ['nullable', Rule::in(ApiProduct::BILLING_MODES)],
            'featured' => ['nullable', 'boolean'],
        ]);
        $customerType = $request->user()->roles()->where('code', 'channel')->exists() ? 'channel' : 'retail';
        $now = now();
        $query = ApiProduct::query()
            ->where('status', 'active')
            ->with([
                'category',
                'packages' => fn ($relation) => $relation->where('status', 'active')
                    ->orderByDesc('is_recommended')->orderBy('sort_order')->orderBy('id'),
                'prices' => fn ($relation) => $relation->where('status', 'active')
                    ->whereIn('customer_type', array_unique([$customerType, 'retail']))
                    ->where('effective_from', '<=', $now)
                    ->where(fn ($effective) => $effective->whereNull('effective_to')->orWhere('effective_to', '>', $now))
                    ->orderByDesc('effective_from')->orderByDesc('id'),
            ])
            ->withCount('apiCallLogs');
        if (! empty($filters['keyword'])) {
            $keyword = addcslashes($filters['keyword'], '%_\\');
            $query->where(fn ($matching) => $matching
                ->where('name', 'like', '%'.$keyword.'%')
                ->orWhere('code', 'like', '%'.$keyword.'%')
                ->orWhere('short_description', 'like', '%'.$keyword.'%')
                // Tags are stored as a JSON array. A LIKE fallback keeps the
                // search portable across the supported MySQL-compatible
                // environments while still matching a tag label naturally.
                ->orWhere('tags', 'like', '%'.$keyword.'%'));
        }
        if (! empty($filters['category_id'])) {
            $query->where('category_id', $filters['category_id']);
        }
        if (! empty($filters['billing_mode'])) {
            $query->where('billing_mode', $filters['billing_mode']);
        }
        if (array_key_exists('featured', $filters)) {
            $query->where('is_featured', (bool) $filters['featured']);
        }

        // The market is intentionally a bounded read model. Product details
        // remain available by ID; keeping the catalog response capped avoids
        // an accidental unbounded JSON response as the catalog grows.
        $query->orderByDesc('is_featured')->orderBy('sort_order')->orderBy('id');

        // Keep the original array response for existing integrations while
        // allowing the console to opt into stable database pagination as the
        // catalog grows beyond the bounded legacy response.
        if ($request->hasAny(['page', 'page_size'])) {
            $paginator = $query->paginate($this->pageSize($request));
            $paginator->setCollection(
                $paginator->getCollection()->map(
                    fn (ApiProduct $product) => MarketProductResource::make($product)->resolve($request)
                )
            );

            return ApiResponse::success($paginator);
        }

        $products = $query->limit(200)->get();

        return ApiResponse::success(MarketProductResource::collection($products)->resolve($request));
    }

    public function productDetail(Request $request, ApiProduct $product)
    {
        abort_unless($product->status === 'active', 404);
        $customerType = $request->user()->roles()->where('code', 'channel')->exists() ? 'channel' : 'retail';
        $now = now();
        $product->load([
            'category',
            'packages' => fn ($query) => $query->where('status', 'active')
                ->orderByDesc('is_recommended')->orderBy('sort_order')->orderBy('id'),
            'prices' => fn ($query) => $query->where('status', 'active')
                ->whereIn('customer_type', array_unique([$customerType, 'retail']))
                ->where('effective_from', '<=', $now)
                ->where(fn ($effective) => $effective->whereNull('effective_to')->orWhere('effective_to', '>', $now))
                ->orderByDesc('effective_from')->orderByDesc('id'),
        ]);
        $product->loadCount('apiCallLogs');

        return ApiResponse::success(MarketProductResource::make($product)->resolve($request));
    }

    public function debugProduct(Request $request, ApiProduct $product, GatewayService $gateway)
    {
        abort_unless($product->status === 'active', 404);
        $data = $request->validate([
            'api_key_id' => ['required', 'integer', Rule::exists('api_keys', 'id')->where(fn ($query) => $query->where('user_id', $request->user()->id)->where('status', 'active'))],
            'payload' => ['nullable', 'array'],
        ]);
        $apiKey = ApiKey::query()->where('user_id', $request->user()->id)->whereKey($data['api_key_id'])->where('status', 'active')->firstOrFail();
        if ($apiKey->expires_at && $apiKey->expires_at->isPast()) {
            return ApiResponse::error('DEBUG_API_KEY_UNAVAILABLE', '所选密钥已过期，请更换密钥', 422);
        }
        $idempotencyKey = 'debug_'.Str::ulid();
        try {
            $result = $gateway->call($apiKey, $product->endpoint, $idempotencyKey, $data['payload'] ?? [], $product->http_method);
            $debugResult = [
                'request_id' => $result['call']->request_id,
                'status' => $result['call']->status,
                'result_code' => $result['call']->result_code,
                'data' => $result['data'],
                'billing_source' => $result['call']->billing_source,
                'selling_amount' => (string) $result['call']->selling_amount,
                'latency_ms' => $result['call']->latency_ms,
                'created_at' => $result['call']->created_at?->toISOString(),
                'idempotency_key' => $idempotencyKey,
                'error_message' => $result['call']->error_message,
            ];
            if ($result['call']->status !== 'success') {
                return ApiResponse::error(
                    (string) $result['call']->result_code,
                    (string) ($result['call']->error_message ?: '调用失败'),
                    $result['call']->http_status ?: 422,
                    ['idempotency_key' => $idempotencyKey, 'debug_result' => $debugResult],
                );
            }

            return ApiResponse::success($debugResult);
        } catch (\App\Services\Gateway\GatewayException $exception) {
            return ApiResponse::error($exception->errorCode, $exception->getMessage(), $exception->httpStatus, ['idempotency_key' => $idempotencyKey]);
        }
    }

    public function debugHistory(Request $request, ApiProduct $product)
    {
        abort_unless($product->status === 'active', 404);

        return ApiResponse::success(ApiCallLog::query()
            ->where('user_id', $request->user()->id)
            ->where('product_id', $product->id)
            ->where('idempotency_key', 'like', 'debug\\_%')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(20)
            ->get([
                'request_id', 'result_code', 'status', 'billing_source',
                'selling_amount', 'latency_ms', 'created_at',
            ])
            ->map(fn (ApiCallLog $call) => [
                'request_id' => $call->request_id,
                'result_code' => $call->result_code,
                'status' => $call->status,
                'billing_source' => $call->billing_source,
                'selling_amount' => (string) $call->selling_amount,
                'latency_ms' => $call->latency_ms,
                'created_at' => $call->created_at?->toISOString(),
            ])->values());
    }

    public function packages()
    {
        return ApiResponse::success(ApiPackage::query()
            ->with('product')
            ->where('status', 'active')
            ->whereHas('product', fn ($query) => $query->where('status', 'active'))
            ->orderBy('sort_order')->orderBy('id')->get());
    }

    public function userPackages(Request $request)
    {
        return ApiResponse::success(UserPackage::query()->where('user_id', $request->user()->id)->orderBy('expires_at')->paginate($this->pageSize($request)));
    }

    public function purchasePackage(Request $request, PackageOrderService $orders)
    {
        $data = $request->validate(['package_id' => ['required', 'integer'], 'quantity' => ['nullable', 'integer', 'min:1', 'max:100']]);
        $idempotency = trim((string) $request->header('Idempotency-Key'));
        if ($idempotency === '') {
            return ApiResponse::error('REQUEST_INVALID', '缺少 Idempotency-Key', 422);
        }
        if (strlen($idempotency) > 96) {
            return ApiResponse::error('REQUEST_INVALID', 'Idempotency-Key 不能超过 96 个字节', 422);
        }
        $package = ApiPackage::query()->findOrFail($data['package_id']);
        try {
            $order = $orders->purchaseWithWallet($request->user(), $package, $data['quantity'] ?? 1, $idempotency);
            return ApiResponse::success($order->load([]), 201);
        } catch (\RuntimeException $exception) {
            if ($exception->getMessage() === 'REQUEST_DUPLICATED') {
                return ApiResponse::error('REQUEST_DUPLICATED', '同一幂等键已用于其他套餐订单', 409);
            }
            $code = $exception->getMessage();
            return ApiResponse::error($code, $code === 'INSUFFICIENT_BALANCE' ? '余额不足' : '套餐无法购买', 422);
        }
    }

    public function createExternalPackageOrder(Request $request, PaymentCheckoutService $checkout, PaymentSettlementService $settlements, PackageOrderService $orders)
    {
        if (! config('apizes.payments.enabled', true)) {
            return ApiResponse::error('PAYMENT_NOT_CONFIGURED', '在线支付已关闭，请联系平台管理员', 503);
        }
        $data = $request->validate([
            'package_id' => ['required', 'integer', 'exists:api_packages,id'],
            'quantity' => ['nullable', 'integer', 'min:1', 'max:100'],
            'payment_method' => ['required', 'in:alipay,wechat'],
            'payment_product' => ['nullable', 'string', 'max:40'],
        ]);
        $idempotency = trim((string) $request->header('Idempotency-Key'));
        if ($idempotency === '') {
            return ApiResponse::error('REQUEST_INVALID', '缺少 Idempotency-Key', 422);
        }
        if (strlen($idempotency) > 96) {
            return ApiResponse::error('REQUEST_INVALID', 'Idempotency-Key 不能超过 96 个字节', 422);
        }
        $package = ApiPackage::query()->findOrFail($data['package_id']);
        try {
            // 本地/兼容桥接模式允许先建立待支付单，再由受信任的签名回调完成结算。
            if (! config("apizes.payments.{$data['payment_method']}.enabled", false)
                && config('apizes.payments.bridge_enabled', false)) {
                $order = $orders->createExternal($request->user(), $package, $data['quantity'] ?? 1, $data['payment_method'], $idempotency);
                $payment = $settlements->ensureAttemptForOrder('package', $order, $data['payment_method'], $data['payment_product'] ?? null);
                return ApiResponse::success($this->paymentCheckoutPayload($request, [
                    'order' => $order, 'payment' => $payment, 'created' => $order->wasRecentlyCreated,
                ]), $order->wasRecentlyCreated ? 201 : 200);
            }
            $result = $checkout->checkoutPackage(
                $request->user(),
                $package,
                $data['quantity'] ?? 1,
                $data['payment_method'],
                $idempotency,
                $data['payment_product'] ?? null,
            );

            return ApiResponse::success($this->paymentCheckoutPayload($request, $result), $result['created'] ? 201 : 200);
        } catch (PaymentGatewayException $exception) {
            return ApiResponse::error($exception->errorCode, $exception->getMessage(), $exception->retryable ? 503 : 422);
        } catch (\RuntimeException $exception) {
            return $this->paymentError($exception, '套餐订单创建失败');
        }
    }

    public function packageOrders(Request $request)
    {
        $orders = PackageOrder::query()
            ->where('user_id', $request->user()->id)
            ->with(['paymentAttempt.refund'])
            ->orderByDesc('id')
            ->paginate($this->pageSize($request))
            ->through(fn (PackageOrder $order) => (new PaymentOrderResource($order))->resolve($request));

        return ApiResponse::success($orders);
    }

    public function wallet(Request $request)
    {
        return ApiResponse::success([
            'wallet' => $request->user()->wallet,
            'ledger' => WalletLedger::query()->where('user_id', $request->user()->id)->orderByDesc('id')->paginate($this->pageSize($request)),
        ]);
    }

    public function recharge(Request $request, WalletService $wallets)
    {
        if (! config('apizes.payments.enabled', true) || ! config('apizes.payments.demo_enabled', false)) {
            return ApiResponse::error('PAYMENT_NOT_CONFIGURED', '充值支付渠道尚未配置，请联系平台管理员', 503);
        }
        $data = $request->validate(['amount' => ['required', 'decimal:0,6', 'min:0.01', 'max:100000']]);
        $userId = $request->user()->id;
        $idempotencyKey = trim((string) $request->header('Idempotency-Key'));
        if (strlen($idempotencyKey) > 96) {
            return ApiResponse::error('REQUEST_INVALID', 'Idempotency-Key 不能超过 96 个字节', 422);
        }
        $isReplay = $idempotencyKey !== '' && RechargeOrder::query()
            ->where('user_id', $userId)->where('idempotency_key', $idempotencyKey)->exists();
        $idempotencyKey = $idempotencyKey !== '' ? $idempotencyKey : (string) Str::ulid();
        try {
            $result = DB::transaction(function () use ($wallets, $userId, $data, $idempotencyKey) {
                $existing = RechargeOrder::query()->where('user_id', $userId)
                    ->where('idempotency_key', $idempotencyKey)->lockForUpdate()->first();
                if ($existing) {
                    if (bccomp((string) $existing->amount, (string) $data['amount'], 6) !== 0) {
                        throw new \RuntimeException('REQUEST_DUPLICATED');
                    }
                    return [$existing, $existing->status === 'paid'];
                }
                $order = RechargeOrder::query()->create([
                    'order_no' => 'RO'.now()->format('Ymd').strtoupper(Str::random(14)), 'user_id' => $userId,
                    'idempotency_key' => $idempotencyKey, 'amount' => $data['amount'], 'payment_fee' => 0,
                    'payment_method' => 'demo', 'status' => 'paid', 'external_trade_no' => 'DEMO'.Str::ulid(), 'paid_at' => now(),
                ]);
                $wallets->change($userId, $data['amount'], 'recharge', 'recharge:'.$order->id, 'recharge_order', $order->id, '本地演示充值');
                return [$order, false];
            }, 3);
        } catch (\RuntimeException $exception) {
            if ($exception->getMessage() === 'REQUEST_DUPLICATED') {
                return ApiResponse::error('REQUEST_DUPLICATED', '同一幂等键已用于其他充值金额', 409);
            }
            throw $exception;
        }
        [$order, $replay] = $result;
        $wallet = $request->user()->wallet?->fresh();
        return ApiResponse::success(['order' => $order, 'wallet' => $wallet], $replay || $isReplay ? 200 : 201);
    }

    public function createExternalRecharge(Request $request, PaymentCheckoutService $checkout, PaymentSettlementService $settlements)
    {
        if (! config('apizes.payments.enabled', true)) {
            return ApiResponse::error('PAYMENT_NOT_CONFIGURED', '在线支付已关闭，请联系平台管理员', 503);
        }
        $data = $request->validate([
            'amount' => ['required', 'decimal:0,6', 'min:0.01', 'max:100000'],
            'payment_method' => ['required', 'in:alipay,wechat'],
            'payment_product' => ['nullable', 'string', 'max:40'],
        ]);
        $idempotencyKey = trim((string) $request->header('Idempotency-Key'));
        if ($idempotencyKey === '' || strlen($idempotencyKey) > 96) {
            return ApiResponse::error('REQUEST_INVALID', '请提供有效的 Idempotency-Key', 422);
        }
        try {
            // 兼容旧版签名支付桥：仅在明确开启且原生渠道未启用时生效。
            if (! config("apizes.payments.{$data['payment_method']}.enabled", false)
                && config('apizes.payments.bridge_enabled', false)) {
                $result = DB::transaction(function () use ($data, $idempotencyKey, $request, $settlements): array {
                    $existing = RechargeOrder::query()->where('user_id', $request->user()->id)
                        ->where('idempotency_key', $idempotencyKey)->lockForUpdate()->first();
                    if ($existing) {
                        if (bccomp((string) $existing->amount, (string) $data['amount'], 6) !== 0
                            || $existing->payment_method !== $data['payment_method']) {
                            throw new \RuntimeException('PAYMENT_REQUEST_CONFLICT');
                        }
                        return [
                            'order' => $existing,
                            'payment' => $settlements->ensureAttemptForOrder('recharge', $existing, $data['payment_method'], $data['payment_product'] ?? null),
                            'created' => false,
                        ];
                    }
                    $order = RechargeOrder::query()->create([
                        'order_no' => 'RO'.now()->format('Ymd').strtoupper(Str::random(14)),
                        'user_id' => $request->user()->id,
                        'idempotency_key' => $idempotencyKey,
                        'amount' => $data['amount'],
                        'payment_fee' => '0.000000',
                        'payment_method' => $data['payment_method'],
                        'status' => 'pending',
                    ]);
                    return [
                        'order' => $order,
                        'payment' => $settlements->ensureAttemptForOrder('recharge', $order, $data['payment_method'], $data['payment_product'] ?? null),
                        'created' => true,
                    ];
                }, 3);
                return ApiResponse::success($this->paymentCheckoutPayload($request, $result), $result['created'] ? 201 : 200);
            }
            $result = $checkout->checkoutRecharge(
                $request->user(),
                (string) $data['amount'],
                $data['payment_method'],
                $idempotencyKey,
                $data['payment_product'] ?? null,
            );
        } catch (PaymentGatewayException $exception) {
            return ApiResponse::error($exception->errorCode, $exception->getMessage(), $exception->retryable ? 503 : 422);
        } catch (\RuntimeException $exception) {
            return $this->paymentError($exception, '充值订单创建失败');
        }

        return ApiResponse::success($this->paymentCheckoutPayload($request, $result), $result['created'] ? 201 : 200);
    }

    public function payment(Request $request, PaymentAttempt $payment)
    {
        abort_unless((int) $payment->user_id === (int) $request->user()->id, 404);

        return ApiResponse::success((new PaymentAttemptResource($payment))->resolve($request));
    }

    public function apiKeys(Request $request)
    {
        $keys = ApiKey::query()
            ->where('user_id', $request->user()->id)
            ->withCount('calls')
            ->orderByDesc('id')
            ->get()
            ->map(fn (ApiKey $apiKey) => $this->apiKeyResource($apiKey));
        $products = ApiProduct::query()
            ->where('status', 'active')
            ->orderBy('name')
            ->orderBy('id')
            ->get(['id', 'code', 'name', 'version', 'endpoint'])
            ->map(fn (ApiProduct $product) => [
                'key' => $product->code,
                'code' => $product->code,
                'name' => $product->name,
                'version' => $product->version,
                'endpoint' => $product->endpoint,
            ]);

        return ApiResponse::success(['keys' => $keys, 'products' => $products]);
    }

    public function createApiKey(Request $request, ApiKeyService $keys)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:128'], 'expires_at' => ['nullable', 'date', 'after:now'],
            'scope' => ['nullable', 'array'],
            'scope.*' => ['string', 'distinct', Rule::exists('api_products', 'code')->where('status', 'active')],
        ]);
        $result = $keys->create($request->user(), $data['name'], $data['expires_at'] ?? null, $data['scope'] ?? null);

        return ApiResponse::success([
            'plaintext' => $result['plaintext'],
            'key' => $this->apiKeyResource($result['key']),
        ], 201);
    }

    public function updateApiKey(Request $request, ApiKey $apiKey)
    {
        abort_unless($apiKey->user_id === $request->user()->id, 404);
        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:128'],
            'expires_at' => ['sometimes', 'nullable', 'date', 'after:now'],
            'scope' => ['sometimes', 'nullable', 'array'],
            'scope.*' => ['string', 'distinct', Rule::exists('api_products', 'code')->where('status', 'active')],
            'status' => ['sometimes', 'required', Rule::in(['active', 'disabled'])],
        ]);

        return DB::transaction(function () use ($request, $apiKey, $data) {
            $lockedApiKey = ApiKey::query()
                ->where('user_id', $request->user()->id)
                ->lockForUpdate()
                ->find($apiKey->id);
            abort_unless($lockedApiKey, 404);
            if ($lockedApiKey->status === 'revoked') {
                return ApiResponse::error('API_KEY_REVOKED', '已撤销的 Key 无法恢复或修改', 422);
            }

            $lockedApiKey->fill($data)->save();

            return ApiResponse::success($this->apiKeyResource($lockedApiKey->refresh()->loadCount('calls')));
        });
    }

    public function revokeApiKey(Request $request, ApiKey $apiKey)
    {
        abort_unless($apiKey->user_id === $request->user()->id, 404);

        return DB::transaction(function () use ($request, $apiKey) {
            $lockedApiKey = ApiKey::query()
                ->where('user_id', $request->user()->id)
                ->lockForUpdate()
                ->find($apiKey->id);
            abort_unless($lockedApiKey, 404);
            $lockedApiKey->forceFill(['status' => 'revoked'])->save();

            return ApiResponse::success($this->apiKeyResource($lockedApiKey->refresh()->loadCount('calls')));
        });
    }

    public function calls(Request $request)
    {
        $filters = $request->validate([
            'from' => ['nullable', 'string', 'max:64'], 'to' => ['nullable', 'string', 'max:64'],
            'product_id' => ['nullable', 'integer', 'exists:api_products,id'],
            'status' => ['nullable', Rule::in(['pending', 'success', 'failed', 'refunded'])],
            'request_id' => ['nullable', 'string', 'max:64'],
        ]);
        try {
            $from = ! empty($filters['from']) ? $this->parseDateInput($filters['from']) : now()->subDays(7);
            $to = ! empty($filters['to']) ? $this->parseDateInput($filters['to']) : null;
        } catch (\Throwable) {
            throw ValidationException::withMessages(['from' => ['日期格式无效']]);
        }
        if ($to && $to->lt($from)) {
            throw ValidationException::withMessages(['to' => ['结束时间必须晚于开始时间']]);
        }
        $query = ApiCallLog::query()->where('user_id', $request->user()->id)
            ->where('created_at', '>=', $from)
            ->orderByDesc('created_at')->orderByDesc('id');
        if (! empty($filters['to'])) {
            $query->where('created_at', '<', $this->isDateOnly($filters['to']) ? $to->copy()->addDay() : $to);
        }
        if (! empty($filters['product_id'])) $query->where('product_id', $filters['product_id']);
        if (! empty($filters['status'])) $query->where('status', $filters['status']);
        if (! empty($filters['request_id'])) $query->where('request_id', $filters['request_id']);
        $page = $query
            ->select([
                'id',
                'request_id',
                'product_id',
                'http_status',
                'result_code',
                'status',
                'billing_source',
                'selling_amount',
                'refund_amount',
                'latency_ms',
                'details_status',
                'error_message',
                'created_at',
                'updated_at',
            ])
            ->cursorPaginate($this->pageSize($request));
        $page->setCollection($page->getCollection()->map(fn (ApiCallLog $call) => $this->userCallResource($call)));

        return ApiResponse::success($page);
    }

    public function callDetail(Request $request, ApiCallLog $call, PayloadArchiveService $archive)
    {
        abort_unless($call->user_id === $request->user()->id, 404);
        $call->load('payload');
        $archived = $call->payload ? $archive->read($call->payload) : null;
        $payloadValue = static fn (string $key) => $call->payload?->{$key} ?? ($archived[$key] ?? null);
        return ApiResponse::success([
            // The customer can reconcile their own platform request and final
            // response, but never receives provider routing, credentials, or
            // upstream transport details from this endpoint.
            'call' => $this->userCallResource($call),
            'payload' => $call->payload ? [
                'request_snapshot' => $payloadValue('request_snapshot'),
                'response_snapshot' => $payloadValue('response_snapshot'),
                'payload_size_bytes' => $payloadValue('payload_size_bytes'),
                'is_archived_record_available' => $archived !== null,
                'archived_at' => $call->payload->archived_at?->toIso8601String(),
                'archive_path' => $call->payload->archive_path,
                'archive_line' => $call->payload->archive_line,
                'archive_checksum' => $call->payload->archive_checksum,
            ] : null,
        ]);
    }

    public function rechargeOrders(Request $request)
    {
        $orders = RechargeOrder::query()
            ->where('user_id', $request->user()->id)
            ->with(['paymentAttempt.refund'])
            ->orderByDesc('id')
            ->paginate($this->pageSize($request))
            ->through(fn (RechargeOrder $order) => (new PaymentOrderResource($order))->resolve($request));

        return ApiResponse::success($orders);
    }

    public function referral(Request $request)
    {
        $userId = $request->user()->id;
        $summary = DB::table('commission_ledger')->where('beneficiary_user_id', $userId)
            ->selectRaw("COALESCE(SUM(CASE WHEN status='frozen' THEN amount ELSE 0 END),0) frozen_amount")
            ->selectRaw("COALESCE(SUM(CASE WHEN status='available' THEN amount ELSE 0 END),0) available_amount")
            ->selectRaw("COALESCE(SUM(CASE WHEN status='applied' THEN amount ELSE 0 END),0) applied_amount")
            ->selectRaw("COALESCE(SUM(CASE WHEN status='settled' THEN amount ELSE 0 END),0) settled_amount")->first();
        $commissions = DB::table('commission_ledger')->where('beneficiary_user_id', $userId)->orderByDesc('id');
        $referredUsers = DB::table('user_referrals')->join('users', 'users.id', '=', 'user_referrals.referred_user_id')
            ->where('user_referrals.referrer_user_id', $userId)->where('user_referrals.status', 'active')
            ->orderByDesc('user_referrals.bound_at');
        $payouts = DB::table('payout_requests')->where('user_id', $userId)->orderByDesc('id');
        $usePagination = $request->hasAny(['page_size', 'commissions_page', 'referred_page', 'payouts_page']);

        return ApiResponse::success([
            'referral_code' => $request->user()->referral_code,
            'referral_count' => DB::table('user_referrals')->where('referrer_user_id', $userId)->where('status', 'active')->count(),
            'summary' => $summary,
            'commissions' => $usePagination
                ? $commissions->paginate($this->pageSize($request), ['*'], 'commissions_page')
                : $commissions->limit(100)->get(),
            'referred_users' => $usePagination
                ? $referredUsers->paginate($this->pageSize($request), [
                    'users.id', 'users.username', 'users.created_at', 'user_referrals.bound_at',
                ], 'referred_page')
                : $referredUsers->limit(100)->get([
                    'users.id', 'users.username', 'users.created_at', 'user_referrals.bound_at',
                ]),
            'payouts' => $usePagination
                ? $payouts->paginate($this->pageSize($request), ['*'], 'payouts_page')
                : $payouts->limit(50)->get(),
        ]);
    }

    private function pageSize(Request $request): int
    {
        return min(max((int) $request->input('page_size', 20), 1), 100);
    }

    /**
     * Customer-facing call representation. Keep this allowlist deliberately
     * small so internal provider, cost, credential and routing fields cannot
     * leak when the log model gains new columns later.
     */
    private function userCallResource(ApiCallLog $call): array
    {
        return [
            'id' => (int) $call->id,
            'request_id' => (string) $call->request_id,
            'product_id' => (int) $call->product_id,
            'http_status' => $call->http_status === null ? null : (int) $call->http_status,
            'result_code' => (string) $call->result_code,
            'status' => (string) $call->status,
            'billing_source' => (string) $call->billing_source,
            'selling_amount' => (string) $call->selling_amount,
            'refund_amount' => (string) $call->refund_amount,
            'latency_ms' => $call->latency_ms === null ? null : (int) $call->latency_ms,
            'details_status' => (string) $call->details_status,
            'error_message' => $call->error_message,
            'created_at' => $call->created_at?->toIso8601String(),
            'updated_at' => $call->updated_at?->toIso8601String(),
        ];
    }

    /** @param array{order: PackageOrder|RechargeOrder, payment: PaymentAttempt, created: bool} $result */
    private function paymentCheckoutPayload(Request $request, array $result): array
    {
        $order = $result['order']->toArray();

        return array_merge($order, [
            'order' => $order,
            'payment' => (new PaymentAttemptResource($result['payment']))->resolve($request),
        ]);
    }

    private function paymentError(\RuntimeException $exception, string $fallback): \Illuminate\Http\JsonResponse
    {
        $code = $exception->getMessage();
        $messages = [
            'PAYMENT_AMOUNT_INVALID' => '支付金额无效',
            'PAYMENT_AMOUNT_SCALE_INVALID' => '支付金额必须精确到分',
            'PAYMENT_CHANNEL_UNSUPPORTED' => '不支持该支付渠道',
            'PAYMENT_CHANNEL_DISABLED' => '该支付渠道尚未启用',
            'PAYMENT_PRODUCT_UNSUPPORTED' => '该支付产品暂未接入',
            'PAYMENT_PRODUCT_DISABLED' => '该支付产品尚未启用',
            'PAYMENT_PRODUCT_CHANNEL_MISMATCH' => '支付产品与支付渠道不匹配',
            'PAYMENT_REQUEST_CONFLICT' => '同一幂等键的支付参数不一致',
            'REQUEST_DUPLICATED' => '同一幂等键已用于其他订单',
            'REQUEST_INVALID' => '订单参数无效',
            'PACKAGE_INACTIVE' => '该套餐当前不可购买',
        ];
        $status = $code === 'PAYMENT_REQUEST_CONFLICT' ? 409 : 422;

        return ApiResponse::error($code, $messages[$code] ?? $fallback, $status);
    }

    private function isResponseTruncated(mixed $body, mixed $size): bool
    {
        return $body !== null && $size !== null && (int) $size > strlen((string) $body);
    }

    private function parseDateInput(mixed $value): \Illuminate\Support\Carbon
    {
        $value = (string) $value;
        if (preg_match('/^(.+T\d{2}:\d{2}:\d{2}) (\d{2}:\d{2})$/', $value, $matches)) {
            $value = $matches[1].'+'.$matches[2];
        }
        return \Illuminate\Support\Carbon::parse($value);
    }

    private function isDateOnly(string $value): bool
    {
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', trim($value)) === 1;
    }

    private function apiKeyResource(ApiKey $apiKey): array
    {
        return [
            'id' => $apiKey->id,
            'name' => $apiKey->name,
            'key_prefix' => $apiKey->key_prefix,
            'scope' => $apiKey->scope,
            'expires_at' => $apiKey->expires_at?->toISOString(),
            'last_used_at' => $apiKey->last_used_at?->toISOString(),
            'status' => $apiKey->status,
            'calls_count' => (int) ($apiKey->getAttribute('calls_count') ?? 0),
            'created_at' => $apiKey->created_at?->toISOString(),
            'updated_at' => $apiKey->updated_at?->toISOString(),
        ];
    }
}
