<?php

namespace App\Http\Controllers;

use App\Models\ApiCategory;
use App\Models\ApiPackage;
use App\Models\ApiProduct;
use App\Models\Provider;
use App\Models\ProviderCredential;
use App\Models\ApiCallLog;
use App\Models\ApiProductProvider;
use App\Models\ApiProductPrice;
use App\Models\AuditLog;
use App\Models\PackageOrder;
use App\Models\PackageQuotaLedger;
use App\Models\PaymentAttempt;
use App\Models\PayoutRequest;
use App\Models\RechargeOrder;
use App\Models\Role;
use App\Models\User;
use App\Models\UserIdentityVerification;
use App\Models\Wallet;
use App\Models\WalletLedger;
use App\Services\Audit\AuditService;
use App\Services\Billing\PackageOrderService;
use App\Services\Billing\PackageQuotaService;
use App\Services\Billing\CallRefundService;
use App\Services\Billing\WalletService;
use App\Services\Payments\PaymentRefundService;
use App\Services\Payments\PaymentSettlementService;
use App\Services\Payments\PaymentResult;
use App\Services\Gateway\RouteConfigurationService;
use App\Services\Operations\PayloadArchiveService;
use App\Support\ApiResponse;
use App\Support\ProviderUrlSafety;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AdminController extends Controller
{
    public function dashboard(Request $request)
    {
        $validated = $request->validate([
            'range' => ['sometimes', 'integer', Rule::in([7, 30])],
        ]);
        $range = (int) ($validated['range'] ?? 7);
        $startDate = now()->startOfDay()->subDays($range - 1);
        $rows = DB::table('api_call_daily_stats')
            ->whereBetween('stat_date', [$startDate->toDateString(), now()->toDateString()])
            ->selectRaw('stat_date, SUM(total_calls) total_calls, SUM(success_calls) success_calls, SUM(failed_calls) failed_calls')
            ->selectRaw('SUM(selling_amount) revenue, SUM(provider_cost) provider_cost, SUM(platform_profit) profit')
            ->selectRaw('MAX(p95_latency_ms) p95_latency_ms')
            ->selectRaw('MAX(updated_at) updated_at')
            ->groupBy('stat_date')
            ->orderBy('stat_date')
            ->get()
            ->keyBy(fn ($row) => (string) $row->stat_date);
        $trend = [];
        for ($offset = 0; $offset < $range; $offset++) {
            $date = $startDate->copy()->addDays($offset)->toDateString();
            $row = $rows->get($date);
            $totalCalls = (int) ($row->total_calls ?? 0);
            $successCalls = (int) ($row->success_calls ?? 0);
            $trend[] = [
                'date' => $date,
                'total_calls' => $totalCalls,
                'success_calls' => $successCalls,
                'failed_calls' => (int) ($row->failed_calls ?? 0),
                'success_rate' => $totalCalls > 0 ? round($successCalls * 100 / $totalCalls, 2) : 0,
                'revenue' => $this->decimal6($row->revenue ?? '0'),
                'provider_cost' => $this->decimal6($row->provider_cost ?? '0'),
                'profit' => $this->decimal6($row->profit ?? '0'),
                'p95_latency_ms' => (int) ($row->p95_latency_ms ?? 0),
            ];
        }
        $today = $trend[array_key_last($trend)];
        $providerStats = DB::table('api_provider_daily_stats')
            ->whereBetween('stat_date', [$startDate->toDateString(), now()->toDateString()])
            ->selectRaw('provider_id, SUM(total_calls) total_calls, SUM(success_calls) success_calls, SUM(provider_cost) provider_cost, MAX(p95_latency_ms) p95_latency_ms')
            ->groupBy('provider_id')->get()->keyBy('provider_id');
        $packageStats = DB::table('api_package_daily_stats as stats')
            ->join('api_packages as packages', 'packages.id', '=', 'stats.package_id')
            ->whereBetween('stats.stat_date', [$startDate->toDateString(), now()->toDateString()])
            ->selectRaw('stats.package_id, packages.name, SUM(stats.sold_orders) sold_orders, SUM(stats.sold_units) sold_units, SUM(stats.consumed_units) consumed_units, SUM(stats.expired_units) expired_units, SUM(stats.refunded_orders) refunded_orders, SUM(stats.allocated_revenue) allocated_revenue, SUM(stats.breakage_revenue) breakage_revenue')
            ->groupBy('stats.package_id', 'packages.name')->orderByDesc('sold_orders')->limit(20)->get();
        $providers = Provider::query()
            ->select('providers.*')
            ->selectSub(
                DB::table('api_product_providers')
                    ->selectRaw('COUNT(*)')
                    ->whereColumn('api_product_providers.provider_id', 'providers.id'),
                'route_count'
            )
            ->orderBy('name')
            ->get()
            ->map(fn (Provider $provider) => [
                'id' => $provider->id,
                'code' => $provider->code,
                'name' => $provider->name,
                'status' => $provider->status,
                'health_status' => $provider->health_status,
                'route_count' => (int) $provider->route_count,
                'metrics' => [
                    'total_calls' => (int) ($providerStats->get($provider->id)?->total_calls ?? 0),
                    'success_rate' => ($providerStats->get($provider->id)?->total_calls ?? 0) > 0
                        ? round(($providerStats->get($provider->id)?->success_calls ?? 0) * 100 / $providerStats->get($provider->id)->total_calls, 2) : 0,
                    'provider_cost' => $this->decimal6($providerStats->get($provider->id)?->provider_cost ?? 0),
                    'p95_latency_ms' => (int) ($providerStats->get($provider->id)?->p95_latency_ms ?? 0),
                ],
                'updated_at' => $provider->updated_at,
            ])->values();
        $recentFailures = DB::table('api_call_logs as calls')
            ->join('api_products as products', 'products.id', '=', 'calls.product_id')
            ->leftJoin('providers', 'providers.id', '=', 'calls.provider_id')
            ->where('calls.status', 'failed')
            ->where('calls.created_at', '>=', $startDate)
            ->orderByDesc('calls.created_at')
            ->orderByDesc('calls.id')
            ->limit(8)
            ->get([
                'calls.id', 'calls.request_id', 'calls.status', 'calls.result_code', 'calls.error_message',
                'calls.latency_ms', 'calls.created_at', 'products.name as product_name', 'providers.name as provider_name',
            ]);

        return ApiResponse::success([
            'metrics' => [
                'calls_today' => $today['total_calls'],
                'revenue_today' => $today['revenue'],
                'profit_today' => $today['profit'],
                'success_rate_today' => $today['success_rate'],
                'pending_payouts' => PayoutRequest::query()->where('status', 'pending')->count(),
                'unhealthy_providers' => Provider::query()->where('status', 'active')->where('health_status', 'unhealthy')->count(),
                'package_sold_orders' => (int) $packageStats->sum('sold_orders'),
                'package_consumed_units' => (int) $packageStats->sum('consumed_units'),
                'package_breakage_revenue' => $this->decimal6($packageStats->sum('breakage_revenue')),
            ],
            'trend' => $trend,
            'providers' => $providers,
            'recent_failures' => $recentFailures,
            'packages' => $packageStats->map(fn ($row) => [
                'package_id' => (int) $row->package_id,
                'name' => $row->name,
                'sold_orders' => (int) $row->sold_orders,
                'sold_units' => (int) $row->sold_units,
                'consumed_units' => (int) $row->consumed_units,
                'expired_units' => (int) $row->expired_units,
                'refunded_orders' => (int) $row->refunded_orders,
                'allocated_revenue' => $this->decimal6($row->allocated_revenue),
                'breakage_revenue' => $this->decimal6($row->breakage_revenue),
            ])->values(),
            'stats_updated_at' => $rows->max('updated_at'),
        ]);
    }

    public function products(Request $request)
    {
        $filters = $request->validate([
            'keyword' => ['nullable', 'string', 'max:128'],
            'category_id' => ['nullable', 'integer', 'exists:api_categories,id'],
            'status' => ['nullable', Rule::in(['draft', 'active', 'inactive'])],
        ]);
        $query = ApiProduct::query()->with('category');
        if (! empty($filters['keyword'])) {
            $keyword = addcslashes($filters['keyword'], '%_\\');
            $query->where(fn ($matching) => $matching
                ->where('name', 'like', '%'.$keyword.'%')
                ->orWhere('code', 'like', '%'.$keyword.'%')
                ->orWhere('short_description', 'like', '%'.$keyword.'%'));
        }
        if (! empty($filters['category_id'])) {
            $query->where('category_id', $filters['category_id']);
        }
        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        return ApiResponse::success($query->orderByDesc('id')->paginate($this->pageSize($request)));
    }

    public function productDetail(ApiProduct $product)
    {
        $product->load([
            'category',
            'packages' => fn ($query) => $query->orderBy('sort_order')->orderBy('id'),
            'prices' => fn ($query) => $query->orderByDesc('effective_from')->orderByDesc('id'),
            'providerRoutes' => fn ($query) => $query->with([
                'provider:id,code,name,status,health_status',
                'credential:id,provider_id,name,status',
            ])->orderBy('priority')->orderBy('id'),
        ]);

        return ApiResponse::success([
            'product' => $product,
            'packages' => $product->packages,
            'prices' => $product->prices,
            'routes' => $product->providerRoutes,
        ]);
    }

    public function productOptions()
    {
        return ApiResponse::success([
            'categories' => ApiCategory::query()->orderBy('sort_order')->orderBy('id')
                ->get(['id', 'code', 'name', 'description', 'icon', 'color', 'sort_order', 'status']),
            'products' => ApiProduct::query()->orderBy('name')->orderBy('id')
                ->get(['id', 'category_id', 'code', 'name', 'version', 'status']),
        ]);
    }

    public function categories(Request $request)
    {
        return ApiResponse::success(ApiCategory::query()
            ->withCount('products')
            ->orderBy('sort_order')->orderBy('id')
            ->paginate($this->pageSize($request)));
    }

    public function storeCategory(Request $request, AuditService $audit)
    {
        $category = ApiCategory::query()->create($this->validateCategory($request));
        $audit->record('api.category.create', 'api_category', $category);

        return ApiResponse::success($category, 201);
    }

    public function updateCategory(Request $request, ApiCategory $category, AuditService $audit)
    {
        $before = $category->toArray();
        $category->update($this->validateCategory($request, $category->id));
        $audit->record('api.category.update', 'api_category', $category, $before);

        return ApiResponse::success($category);
    }

    public function storeProduct(Request $request, AuditService $audit)
    {
        $data = $this->validateProduct($request);
        $channelPrice = $data['channel_price'] ?? null;
        unset($data['channel_price']);
        $product = DB::transaction(function () use ($data, $channelPrice) {
            $product = ApiProduct::query()->create($data);
            $this->syncChannelPrice($product, $channelPrice);
            return $product;
        });
        $audit->record('api.product.create', 'api_product', $product);
        return ApiResponse::success($product->load('category'), 201);
    }

    public function updateProduct(Request $request, ApiProduct $product, AuditService $audit)
    {
        $before = $product->toArray();
        $data = $this->validateProduct($request, $product->id);
        $channelPrice = array_key_exists('channel_price', $data) ? $data['channel_price'] : null;
        $hasChannelPrice = array_key_exists('channel_price', $data);
        unset($data['channel_price']);
        DB::transaction(function () use ($product, $data, $channelPrice, $hasChannelPrice) {
            $product->update($data);
            if ($hasChannelPrice) {
                $this->syncChannelPrice($product, $channelPrice);
            }
        });
        $audit->record('api.product.update', 'api_product', $product, $before);
        return ApiResponse::success($product->load('category'));
    }

    public function packages(Request $request)
    {
        return ApiResponse::success(ApiPackage::query()->with('product')->orderByDesc('id')->paginate($this->pageSize($request)));
    }

    public function storePackage(Request $request, AuditService $audit)
    {
        $package = ApiPackage::query()->create($this->validatePackage($request));
        $audit->record('api.package.create', 'api_package', $package);
        return ApiResponse::success($package, 201);
    }

    public function updatePackage(Request $request, ApiPackage $package, AuditService $audit)
    {
        $before = $package->toArray();
        $package->update($this->validatePackage($request, $package->id));
        $audit->record('api.package.update', 'api_package', $package, $before);
        return ApiResponse::success($package);
    }

    public function providers(Request $request)
    {
        return ApiResponse::success(Provider::query()->orderByDesc('id')->paginate($this->pageSize($request)));
    }

    public function storeProvider(Request $request, AuditService $audit)
    {
        $provider = Provider::query()->create($this->validateProvider($request) + ['health_status' => 'unknown']);
        $audit->record('api.provider.create', 'provider', $provider);
        return ApiResponse::success($provider, 201);
    }

    public function updateProvider(Request $request, Provider $provider, AuditService $audit)
    {
        $before = $provider->toArray();
        $provider->update($this->validateProvider($request, $provider));
        $audit->record('api.provider.update', 'provider', $provider, $before);
        return ApiResponse::success($provider);
    }

    public function providerCredentials(Request $request)
    {
        $query = ProviderCredential::query()->orderByDesc('id');
        if ($request->filled('provider_id')) {
            $query->where('provider_id', $request->integer('provider_id'));
        }

        return ApiResponse::success($query->paginate($this->pageSize($request))->through(fn (ProviderCredential $credential) => $this->credentialResource($credential)));
    }

    public function providerOptions()
    {
        return ApiResponse::success([
            'products' => ApiProduct::query()->orderBy('name')->get(['id', 'code', 'name', 'status']),
            'providers' => Provider::query()->orderBy('name')->get([
                'id', 'code', 'name', 'description', 'adapter', 'base_url', 'default_content_type',
                'default_headers', 'timeout_ms', 'status', 'health_status',
            ]),
            'credentials' => ProviderCredential::query()->orderBy('provider_id')->orderBy('name')->get()
                ->map(fn (ProviderCredential $credential) => $this->credentialResource($credential))->values(),
        ]);
    }

    public function storeProviderCredential(Request $request, AuditService $audit)
    {
        $data = $this->validateCredential($request);
        $credentials = $data['credentials'];
        unset($data['credentials']);
        $credential = ProviderCredential::query()->create($data + [
            'credentials_encrypted' => $this->encryptCredentials($credentials),
        ]);
        $audit->record('api.provider.credential.create', 'provider_credential', $credential);

        return ApiResponse::success($this->credentialResource($credential), 201);
    }

    public function updateProviderCredential(Request $request, ProviderCredential $credential, AuditService $audit)
    {
        $data = $this->validateCredential($request, true);
        $before = $credential->toArray();
        if (isset($data['credentials'])) {
            $data['credentials_encrypted'] = $this->encryptCredentials($data['credentials']);
            unset($data['credentials']);
        }
        $credential->update($data);
        $audit->record('api.provider.credential.update', 'provider_credential', $credential, $before);

        return ApiResponse::success($this->credentialResource($credential));
    }

    public function destroyProviderCredential(ProviderCredential $credential, AuditService $audit)
    {
        $before = $credential->toArray();
        $credential->delete();
        $audit->record('api.provider.credential.delete', 'provider_credential', null, $before);

        return ApiResponse::success(['deleted' => true]);
    }

    public function routes(Request $request)
    {
        $filters = $request->validate([
            'product_id' => ['nullable', 'integer', 'exists:api_products,id'],
        ]);
        $query = ApiProductProvider::query()->with([
            'product:id,code,name,status',
            'provider:id,code,name,status,health_status',
            'credential:id,provider_id,name,status',
        ]);
        if (! empty($filters['product_id'])) {
            $query->where('product_id', $filters['product_id']);
        }

        return ApiResponse::success($query->orderBy('product_id')->orderBy('priority')->paginate($this->pageSize($request)));
    }

    public function storeRoute(Request $request, AuditService $audit, RouteConfigurationService $configuration)
    {
        $route = ApiProductProvider::query()->create($this->validateRoute($request, null, $configuration));
        $audit->record('api.route.create', 'api_product_provider', $route);
        return ApiResponse::success($route, 201);
    }

    public function updateRoute(
        Request $request,
        ApiProductProvider $route,
        AuditService $audit,
        RouteConfigurationService $configuration,
    )
    {
        $before = $route->toArray();
        $route->update($this->validateRoute($request, $route, $configuration));
        $audit->record('api.route.update', 'api_product_provider', $route, $before);
        return ApiResponse::success($route);
    }

    public function validateRouteConfiguration(Request $request, RouteConfigurationService $configuration)
    {
        $data = $this->validateRoute($request, null, $configuration, true);
        $sampleRequest = $request->validate([
            'sample_request' => ['sometimes', 'array', $this->boundedJsonRule()],
        ])['sample_request'] ?? [];
        $provider = Provider::query()->findOrFail($data['provider_id']);

        return ApiResponse::success([
            'valid' => true,
            'normalized_config' => $data['config'],
            'preview' => $configuration->preview($provider, $data['config'], $sampleRequest),
        ]);
    }

    public function roles(Request $request)
    {
        $actorPermissions = collect($request->user()->permissionCodes());
        $canAssignAnyRole = $actorPermissions->contains('access.system_role.assign');

        return ApiResponse::success(Role::query()->with('permissions:id,code,status')->orderBy('id')->get()->map(fn (Role $role) => [
            'code' => $role->code,
            'name' => $role->name,
            'description' => $role->description,
            'assignable' => $canAssignAnyRole || $role->permissions
                ->where('status', 'active')->pluck('code')->diff($actorPermissions)->isEmpty(),
        ])->values());
    }

    public function users(Request $request)
    {
        $filters = $request->validate([
            'keyword' => ['nullable', 'string', 'max:128'],
            'status' => ['nullable', Rule::in(['active', 'frozen', 'closed'])],
            'role' => ['nullable', 'string', 'exists:roles,code'],
        ]);
        $query = User::query()
            ->with(['roles', 'wallet', 'identityVerification'])
            ->withCount('apiKeys')
            ->withCount(['apiCallLogs as calls_total'])
            ->withCount(['apiCallLogs as calls_success' => fn ($builder) => $builder->where('status', 'success')])
            ->withSum('apiCallLogs as spend_amount', 'selling_amount')
            ->withCount(['userPackages as active_package_count' => fn ($builder) => $builder
                ->where('status', 'active')->where('available_units', '>', 0)])
            ->addSelect([
                'last_operation_at' => AuditLog::query()
                    ->select('created_at')
                    ->where(function ($builder) {
                        $builder->where(function ($target) {
                            $target->where('target_type', 'user')->whereColumn('target_id', 'users.id');
                        })->orWhere(function ($wallet) {
                            $wallet->where('target_type', 'wallet')->whereIn('target_id', function ($query) {
                                $query->select('id')->from('wallets')->whereColumn('user_id', 'users.id');
                            });
                        })->orWhereColumn('operator_user_id', 'users.id');
                    })
                    ->latest('id')
                    ->limit(1),
            ])
            ->orderByDesc('id');
        if (! empty($filters['keyword'])) {
            $keyword = trim($filters['keyword']);
            $query->where(function ($builder) use ($keyword) {
                $builder->where('username', 'like', "%{$keyword}%")
                    ->orWhere('email', 'like', "%{$keyword}%")
                    ->orWhere('phone', 'like', "%{$keyword}%");
            });
        }
        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }
        if (! empty($filters['role'])) {
            $query->whereHas('roles', fn ($builder) => $builder->where('code', $filters['role']));
        }

        return ApiResponse::success($query->paginate($this->pageSize($request))->through(fn (User $user) => $this->userResource($user)));
    }

    public function userDetail(User $user)
    {
        $user->load(['roles.permissions', 'wallet', 'identityVerification']);
        $user->loadCount(['apiKeys', 'apiCallLogs as calls_total', 'apiCallLogs as calls_success' => fn ($builder) => $builder->where('status', 'success')]);
        $user->loadSum('apiCallLogs as spend_amount', 'selling_amount');
        $user->loadCount(['userPackages as active_package_count' => fn ($builder) => $builder
            ->where('status', 'active')->where('available_units', '>', 0)]);

        return ApiResponse::success([
            'user' => $this->userResource($user),
            'permission_codes' => $user->roles->flatMap(fn (Role $role) => $role->permissions
                ->where('status', 'active')->pluck('code'))->unique()->sort()->values(),
            'wallet_ledger' => WalletLedger::query()->where('user_id', $user->id)
                ->orderByDesc('id')->limit(20)->get(),
            'audits' => AuditLog::query()->where(function ($query) use ($user) {
                $query->where(function ($target) use ($user) {
                    $target->where('target_type', 'user')->where('target_id', $user->id);
                })->orWhere(function ($wallet) use ($user) {
                    $wallet->where('target_type', 'wallet')->whereIn('target_id', function ($query) use ($user) {
                        $query->select('id')->from('wallets')->where('user_id', $user->id);
                    });
                })->orWhere('operator_user_id', $user->id);
            })->orderByDesc('id')->limit(20)->get(),
        ]);
    }

    public function adjustUserWallet(Request $request, User $user, WalletService $wallets, AuditService $audit)
    {
        $data = $request->validate([
            'amount' => ['required', 'string', 'regex:/^-?(?:0|[1-9]\d{0,13})(?:\.\d{1,6})?$/'],
            'reason' => ['required', 'string', 'min:2', 'max:500'],
        ]);
        $amount = bcadd($data['amount'], '0', 6);
        if (bccomp($amount, '0.000000', 6) === 0) {
            throw ValidationException::withMessages(['amount' => ['调整金额不能为 0']]);
        }
        $idempotencyKey = trim((string) $request->header('Idempotency-Key'));
        if ($idempotencyKey === '' || strlen($idempotencyKey) > 128) {
            throw ValidationException::withMessages(['Idempotency-Key' => ['请提供 1-128 位幂等键']]);
        }

        try {
            return DB::transaction(function () use ($audit, $amount, $data, $idempotencyKey, $user, $wallets) {
                $beforeWallet = Wallet::query()->where('user_id', $user->id)->lockForUpdate()->first();
                if (! $beforeWallet) {
                    throw new \RuntimeException('WALLET_NOT_FOUND');
                }
                $result = $wallets->adjust($user->id, $amount, $idempotencyKey, $data['reason']);
                if (! $result['replay']) {
                    $audit->record('wallet.adjust', 'wallet', $result['wallet'], $beforeWallet->toArray(), $data['reason']);
                }

                return ApiResponse::success([
                    'user_id' => $user->id,
                    'wallet' => $result['wallet'],
                    'amount' => $amount,
                    'balance_before' => $result['balance_before'],
                    'balance_after' => $result['balance_after'],
                    'replay' => $result['replay'],
                ]);
            }, 3);
        } catch (\RuntimeException $exception) {
            $messages = [
                'WALLET_NOT_FOUND' => '用户钱包不存在',
                'WALLET_INACTIVE' => '用户钱包已停用',
                'WALLET_ADJUSTMENT_BELOW_FROZEN' => '扣款后余额不能低于冻结余额',
                'IDEMPOTENCY_KEY_REUSED' => '幂等键已用于其他用户，请更换后重试',
            ];
            if (! array_key_exists($exception->getMessage(), $messages)) {
                throw $exception;
            }
            return ApiResponse::error($exception->getMessage(), $messages[$exception->getMessage()] ?? '余额调整失败', 422);
        }
    }

    public function identityVerifications(Request $request)
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::in(['pending', 'approved', 'rejected'])],
            'keyword' => ['nullable', 'string', 'max:64'],
        ]);
        $query = UserIdentityVerification::query()->with('user:id,username,email,phone')->orderByDesc('id');
        if (! empty($filters['status'])) $query->where('status', $filters['status']);
        if (! empty($filters['keyword'])) {
            $keyword = trim($filters['keyword']);
            $query->whereHas('user', fn ($builder) => $builder
                ->where('username', 'like', "%{$keyword}%")
                ->orWhere('email', 'like', "%{$keyword}%")
                ->orWhere('phone', 'like', "%{$keyword}%"));
        }
        return ApiResponse::success($query->paginate($this->pageSize($request))->through(fn (UserIdentityVerification $row) => $this->identityVerificationResource($row)));
    }

    public function reviewIdentity(Request $request, UserIdentityVerification $verification, AuditService $audit)
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(['approved', 'rejected'])],
            'reject_reason' => ['nullable', 'string', 'max:500', 'required_if:status,rejected'],
        ]);

        return DB::transaction(function () use ($audit, $data, $request, $verification) {
            $lockedVerification = UserIdentityVerification::query()
                ->lockForUpdate()
                ->findOrFail($verification->id);
            if ($lockedVerification->status !== 'pending') {
                return ApiResponse::error('IDENTITY_REVIEWED', '该实名认证记录已审核，不能重复处理', 422);
            }
            $before = $this->identityVerificationResource($lockedVerification);
            $lockedVerification->forceFill([
                'status' => $data['status'],
                'reject_reason' => $data['status'] === 'rejected' ? ($data['reject_reason'] ?? null) : null,
                'reviewed_at' => now(),
                'reviewer_user_id' => $request->user()->id,
            ])->save();
            $audit->record(
                'account.identity.review',
                'identity_verification',
                $lockedVerification,
                $before,
                $data['status'] === 'approved' ? '实名认证通过' : '实名认证驳回'
            );

            return ApiResponse::success(
                $this->identityVerificationResource($lockedVerification->fresh('user'))
            );
        }, 3);
    }

    public function updateUser(Request $request, User $user, AuditService $audit)
    {
        $data = $request->validate([
            'status' => ['sometimes', Rule::in(['active', 'frozen', 'closed'])],
            'roles' => ['sometimes', 'array', 'min:1'], 'roles.*' => ['string', 'distinct', 'exists:roles,code'],
        ]);
        $actor = $request->user();

        return DB::transaction(function () use ($actor, $audit, $data, $user) {
            $userIds = collect([$actor->id, $user->id])->unique()->sort()->values()->all();
            $lockedUsers = User::query()->whereIn('id', $userIds)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $lockedActor = $lockedUsers->get($actor->id);
            $lockedUser = $lockedUsers->get($user->id);
            abort_unless($lockedActor && $lockedUser, 404);

            $actorPermissions = collect($lockedActor->permissionCodes());
            $canAssignAnyRole = $actorPermissions->contains('access.system_role.assign');
            $before = ['status' => $lockedUser->status, 'roles' => $lockedUser->roles()->pluck('code')->all()];
            $targetPermissions = collect($lockedUser->permissionCodes());
            $targetHasOutOfScopePermissions = ! $lockedActor->is($lockedUser)
                && $targetPermissions->diff($actorPermissions)->isNotEmpty();
            if ($targetHasOutOfScopePermissions && isset($data['status'])) {
                return ApiResponse::error('USER_SCOPE_FORBIDDEN', '不能修改权限范围高于当前账户的用户', 403);
            }
            if (isset($data['status']) && $lockedActor->is($lockedUser) && $data['status'] !== 'active') {
                return ApiResponse::error('SELF_STATUS_CHANGE_FORBIDDEN', '不能冻结或关闭当前登录账户', 422);
            }
            $requestedRoles = null;
            if (isset($data['roles'])) {
                $requestedRoles = Role::query()
                    ->whereIn('code', $data['roles'])
                    ->with(['permissions' => fn ($query) => $query->where('status', 'active')])
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get();
                $forbiddenRoles = $canAssignAnyRole ? collect() : $requestedRoles
                    ->filter(fn (Role $role) => $role->permissions->pluck('code')->diff($actorPermissions)->isNotEmpty())
                    ->pluck('code')->values();
                if ($forbiddenRoles->isNotEmpty()) {
                    return ApiResponse::error(
                        'ROLE_ASSIGNMENT_FORBIDDEN',
                        '不能授予包含当前账户未持有权限的角色',
                        403,
                        ['roles' => $forbiddenRoles->all()]
                    );
                }
                if ($targetHasOutOfScopePermissions && ! $canAssignAnyRole) {
                    $requestedPermissionCodes = $requestedRoles
                        ->flatMap(fn (Role $role) => $role->permissions->pluck('code'))
                        ->unique();
                    if ($targetPermissions->diff($requestedPermissionCodes)->isNotEmpty()) {
                        return ApiResponse::error('USER_SCOPE_FORBIDDEN', '不能修改权限范围高于当前账户的用户', 403);
                    }
                }
                $protectedRoleCodes = Role::query()
                    ->whereHas('permissions', fn ($query) => $query->where('permissions.code', 'access.system_role.assign'))
                    ->orderBy('code')->pluck('code')->all();
                $hadProtectedRoles = collect($before['roles'])->intersect($protectedRoleCodes)->sort()->values();
                $willHaveProtectedRoles = collect($data['roles'])->intersect($protectedRoleCodes)->sort()->values();
                if ($lockedActor->is($lockedUser) && $hadProtectedRoles->isNotEmpty() && $willHaveProtectedRoles->isEmpty()) {
                    return ApiResponse::error('SELF_PROTECTED_ROLE_REMOVAL_FORBIDDEN', '不能移除当前账户的高权限角色', 422);
                }
            }
            if (isset($data['status'])) {
                $lockedUser->update(['status' => $data['status']]);
            }
            if (isset($data['roles'])) {
                $lockedUser->roles()->syncWithPivotValues($requestedRoles->pluck('id'), ['created_at' => now()]);
            }
            $audit->record('user.update', 'user', $lockedUser, $before);

            return ApiResponse::success($this->userResource($lockedUser->load('roles')));
        }, 3);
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
        $query = ApiCallLog::query()->where('created_at', '>=', $from);
        if ($to) {
            $query->where('created_at', '<', $this->isDateOnly($filters['to']) ? $to->copy()->addDay() : $to);
        }
        if (! empty($filters['product_id'])) {
            $query->where('product_id', $filters['product_id']);
        }
        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }
        if (! empty($filters['request_id'])) {
            $query->where('request_id', $filters['request_id']);
        }
        return ApiResponse::success($query->orderByDesc('created_at')->orderByDesc('id')->cursorPaginate($this->pageSize($request)));
    }

    public function callDetail(ApiCallLog $call, PayloadArchiveService $archive)
    {
        $call->load(['payload', 'provider:id,code,name']);
        $archived = $call->payload ? $archive->read($call->payload) : null;
        $payloadValue = static fn (string $key) => $call->payload?->{$key} ?? ($archived[$key] ?? null);
        return ApiResponse::success([
            'call' => $call,
            'payload' => $call->payload ? [
                'request_snapshot' => $payloadValue('request_snapshot'),
                'response_snapshot' => $payloadValue('response_snapshot'),
                'upstream_request_snapshot' => $payloadValue('upstream_request_snapshot'),
                'upstream_http_status' => $payloadValue('upstream_http_status'),
                'upstream_response_headers' => $payloadValue('upstream_response_headers'),
                'upstream_response_body' => $payloadValue('upstream_response_body'),
                'upstream_response_size_bytes' => $payloadValue('upstream_response_size_bytes'),
                'upstream_response_truncated' => $this->isResponseTruncated($payloadValue('upstream_response_body'), $payloadValue('upstream_response_size_bytes')),
                'upstream_response_is_json' => $payloadValue('upstream_response_is_json'),
                'upstream_transport_error' => $payloadValue('upstream_transport_error'),
                'payload_size_bytes' => $payloadValue('payload_size_bytes'),
                'is_archived_record_available' => $archived !== null,
                'archived_at' => $call->payload->archived_at?->toIso8601String(),
                'archive_path' => $call->payload->archive_path,
                'archive_line' => $call->payload->archive_line,
                'archive_checksum' => $call->payload->archive_checksum,
            ] : null,
        ]);
    }

    public function refundCall(Request $request, ApiCallLog $call, CallRefundService $refunds, AuditService $audit)
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:2', 'max:500']]);
        $before = $call->toArray();
        try {
            $refunded = $refunds->refund($call, $data['reason']);
        } catch (\RuntimeException $exception) {
            return ApiResponse::error($exception->getMessage(), '仅成功且尚未退款的调用可退款', 422);
        }
        $audit->record('api.call.refund', 'api_call', $refunded, $before, $data['reason']);

        return ApiResponse::success($refunded);
    }

    public function packageOrders(Request $request)
    {
        return ApiResponse::success(PackageOrder::query()->orderByDesc('id')->paginate($this->pageSize($request)));
    }

    public function userPackages(Request $request)
    {
        $query = \App\Models\UserPackage::query()->orderByDesc('id');
        foreach (['user_id', 'product_id', 'package_id'] as $field) {
            if ($request->filled($field)) {
                $query->where($field, $request->integer($field));
            }
        }
        if ($request->filled('status')) {
            $query->where('status', $request->string('status'));
        }

        return ApiResponse::success($query->paginate($this->pageSize($request)));
    }

    public function quotaLedger(Request $request)
    {
        $query = PackageQuotaLedger::query()->orderByDesc('id');
        foreach (['user_package_id', 'user_id', 'product_id', 'order_id'] as $field) {
            if ($request->filled($field)) {
                $query->where($field, $request->integer($field));
            }
        }

        return ApiResponse::success($query->paginate($this->pageSize($request)));
    }

    public function confirmPackageOrder(Request $request, PackageOrder $order, PackageOrderService $orders, AuditService $audit, PaymentSettlementService $settlements)
    {
        if (! config('apizes.payments.enabled', true) || ! config('apizes.payments.demo_enabled', false)) {
            return ApiResponse::error('PAYMENT_CALLBACK_REQUIRED', '生产环境必须通过支付渠道回调确认订单', 403);
        }
        $data = $request->validate([
            'external_trade_no' => ['required', 'string', 'max:128'],
            'payment_fee' => ['nullable', 'decimal:0,6', 'min:0'],
            'paid_amount' => ['nullable', 'decimal:0,6', 'min:0'],
        ]);
        $before = $order->toArray();
        try {
            $attempt = PaymentAttempt::query()->where('business_type', 'package')->where('business_order_id', $order->id)->first();
            if ($attempt) {
                $settlements->settle($attempt, new PaymentResult(
                    status: 'paid', outTradeNo: $order->order_no,
                    amount: (string) ($data['paid_amount'] ?? $order->total_amount),
                    providerTradeNo: $data['external_trade_no'],
                    summary: ['payment_fee' => (string) ($data['payment_fee'] ?? '0.000000')],
                    channel: $attempt->channel,
                ), (string) ($data['payment_fee'] ?? '0.000000'));
                $confirmed = $order->fresh();
            } else {
                $confirmed = $orders->confirmExternalPayment($order, $data['external_trade_no'], $data['payment_fee'] ?? '0.000000', $data['paid_amount'] ?? null);
            }
        } catch (\RuntimeException $exception) {
            return ApiResponse::error($exception->getMessage(), '订单状态不允许确认支付', 422);
        }
        $audit->record('api.package.order.confirm', 'package_order', $confirmed, $before);

        return ApiResponse::success($confirmed);
    }

    public function refundPackageOrder(Request $request, PackageOrder $order, PackageOrderService $orders, AuditService $audit, PaymentSettlementService $settlements, PaymentRefundService $refunds)
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:2', 'max:500']]);
        $before = $order->toArray();
        if ($order->payment_method !== 'wallet') {
            try {
                $attempt = PaymentAttempt::query()->where('business_type', 'package')->where('business_order_id', $order->id)->first()
                    ?? $settlements->ensureAttemptForOrder('package', $order, $order->payment_method);
                $refund = $refunds->request($attempt, $request->user()->id, $data['reason']);
            } catch (\RuntimeException $exception) {
                return ApiResponse::error($exception->getMessage(), '外部支付退款无法提交', 422);
            }
            $audit->record('api.package.order.refund.request', 'package_order', $refund, $before, $data['reason']);
            return ApiResponse::success($refund, 202);
        }
        try {
            $refunded = $orders->refundUnused($order, $request->user()->id, $data['reason']);
        } catch (\RuntimeException $exception) {
            return ApiResponse::error($exception->getMessage(), '仅未使用且未调整的套餐可整单退款', 422);
        }
        $audit->record('api.package.order.refund', 'package_order', $refunded, $before, $data['reason']);

        return ApiResponse::success($refunded);
    }

    public function adjustUserPackage(Request $request, \App\Models\UserPackage $userPackage, PackageQuotaService $quotas, AuditService $audit)
    {
        $data = $request->validate([
            'units' => ['required', 'integer', 'not_in:0'],
            'reason' => ['required', 'string', 'min:2', 'max:500'],
        ]);
        $before = $userPackage->toArray();
        $idempotencyKey = 'package_adjust:'.$userPackage->id.':'.($request->header('Idempotency-Key') ?: Str::ulid());
        try {
            $adjusted = $quotas->adjust($userPackage->id, $data['units'], $request->user()->id, $data['reason'], $idempotencyKey);
        } catch (\RuntimeException $exception) {
            return ApiResponse::error($exception->getMessage(), '套餐额度调整失败', 422);
        }
        $audit->record('api.package.adjust', 'user_package', $adjusted, $before, $data['reason']);

        return ApiResponse::success($adjusted);
    }

    public function commissions(Request $request)
    {
        return ApiResponse::success(DB::table('commission_ledger')->orderByDesc('id')->paginate($this->pageSize($request)));
    }

    public function payouts(Request $request)
    {
        return ApiResponse::success(PayoutRequest::query()->orderByDesc('id')->paginate($this->pageSize($request)));
    }

    public function rechargeOrders(Request $request)
    {
        return ApiResponse::success(RechargeOrder::query()->orderByDesc('id')->paginate($this->pageSize($request)));
    }

    public function refundRecharge(Request $request, RechargeOrder $order, WalletService $wallets, AuditService $audit, PaymentSettlementService $settlements, PaymentRefundService $refunds)
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:2', 'max:500']]);
        $before = $order->toArray();
        if ($order->payment_method !== 'demo') {
            try {
                $attempt = PaymentAttempt::query()->where('business_type', 'recharge')->where('business_order_id', $order->id)->first()
                    ?? $settlements->ensureAttemptForOrder('recharge', $order, $order->payment_method);
                $refund = $refunds->request($attempt, $request->user()->id, $data['reason']);
            } catch (\RuntimeException $exception) {
                return ApiResponse::error($exception->getMessage(), '外部支付退款无法提交', 422);
            }
            $audit->record('wallet.recharge.refund.request', 'recharge_order', $refund, $before, $data['reason']);
            return ApiResponse::success($refund, 202);
        }
        try {
            $refunded = DB::transaction(function () use ($order, $wallets, $data) {
                $locked = RechargeOrder::query()->lockForUpdate()->findOrFail($order->id);
                if ($locked->status !== 'paid') {
                    throw new \RuntimeException('RECHARGE_STATE_INVALID');
                }
                $wallets->change($locked->user_id, bcsub('0.000000', (string) $locked->amount, 6), 'refund', 'recharge_refund:'.$locked->id, 'recharge_order', $locked->id, $data['reason']);
                $locked->forceFill(['status' => 'refunded', 'updated_at' => now()])->save();
                return $locked;
            }, 3);
        } catch (\RuntimeException $exception) {
            return ApiResponse::error($exception->getMessage(), '仅已支付充值订单可退款', 422);
        }
        $audit->record('wallet.recharge.refund', 'recharge_order', $refunded, $before, $data['reason']);
        return ApiResponse::success($refunded);
    }

    public function audits(Request $request, AuditService $audit)
    {
        $logs = AuditLog::query()->orderByDesc('id')->paginate($this->pageSize($request));

        return ApiResponse::success($logs->through(function (AuditLog $log) use ($audit) {
            $resource = $log->toArray();
            $resource['before_snapshot'] = $audit->sanitizeSnapshot($log->before_snapshot);
            $resource['after_snapshot'] = $audit->sanitizeSnapshot($log->after_snapshot);

            return $resource;
        }));
    }

    private function validateProduct(Request $request, ?int $id = null): array
    {
        return $request->validate([
            'category_id' => ['nullable', 'integer', 'exists:api_categories,id'],
            'code' => ['required', 'regex:/^[A-Za-z0-9._-]+$/', 'max:96', Rule::unique('api_products', 'code')->where(fn ($query) => $query->where('version', $request->input('version')))->ignore($id)], 'name' => ['required', 'string', 'max:128'],
            'version' => ['required', 'string', 'max:32'],
            'endpoint' => ['required', 'string', 'max:255', 'starts_with:/', Rule::unique('api_products', 'endpoint')->ignore($id)],
            'http_method' => ['sometimes', Rule::in(['GET', 'POST', 'PUT', 'PATCH', 'DELETE'])],
            'request_content_type' => ['sometimes', Rule::in([
                'application/json', 'application/x-www-form-urlencoded', 'multipart/form-data', 'query',
            ])],
            'short_description' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:65535'],
            'tags' => ['nullable', 'array', 'max:10'], 'tags.*' => ['string', 'max:32', 'distinct'],
            'usage_guide' => ['nullable', 'string', 'max:65535'],
            'request_schema' => ['nullable', 'array', $this->boundedJsonRule()],
            'response_schema' => ['nullable', 'array', $this->boundedJsonRule()],
            'request_example' => ['nullable', 'array', $this->boundedJsonRule()],
            'response_example' => ['nullable', 'array', $this->boundedJsonRule()],
            'default_retail_price' => ['required', 'decimal:0,6', 'min:0'],
            'channel_price' => ['sometimes', 'nullable', 'decimal:0,6', 'min:0'],
            'billing_mode' => ['required', Rule::in(ApiProduct::BILLING_MODES)],
            'is_featured' => ['sometimes', 'boolean'],
            'sort_order' => ['sometimes', 'integer', 'min:-100000', 'max:100000'],
            'status' => ['required', Rule::in(['draft', 'active', 'inactive'])],
        ]);
    }

    private function syncChannelPrice(ApiProduct $product, mixed $channelPrice): void
    {
        ApiProductPrice::query()->where('product_id', $product->id)->where('customer_type', 'channel')
            ->where('status', 'active')->update(['status' => 'inactive', 'effective_to' => now()]);
        if ($channelPrice === null || $channelPrice === '') {
            return;
        }
        ApiProductPrice::query()->create([
            'product_id' => $product->id, 'customer_type' => 'channel',
            'unit_price' => $this->decimal6($channelPrice), 'effective_from' => now(), 'status' => 'active',
        ]);
    }

    private function validateCategory(Request $request, ?int $id = null): array
    {
        return $request->validate([
            'code' => ['required', 'alpha_dash', 'max:64', Rule::unique('api_categories', 'code')->ignore($id)],
            'name' => ['required', 'string', 'max:128'],
            'description' => ['nullable', 'string', 'max:1000'],
            'icon' => ['required', Rule::in([
                'icon-apps', 'icon-safe', 'icon-cloud', 'icon-robot', 'icon-storage',
                'icon-location', 'icon-code', 'icon-building', 'icon-user-group', 'icon-public',
            ])],
            'color' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'sort_order' => ['required', 'integer', 'min:-100000', 'max:100000'],
            'status' => ['required', Rule::in(['active', 'inactive'])],
        ]);
    }

    private function validatePackage(Request $request, ?int $id = null): array
    {
        return $request->validate([
            'code' => ['required', 'alpha_dash', 'max:64', Rule::unique('api_packages', 'code')->ignore($id)],
            'product_id' => ['required', 'exists:api_products,id'], 'name' => ['required', 'string', 'max:128'],
            'description' => ['nullable', 'string'], 'sale_price' => ['required', 'decimal:0,6', 'min:0'],
            'total_units' => ['required', 'integer', 'min:1'], 'validity_days' => ['required', 'integer', 'min:1'],
            'badge' => ['nullable', 'string', 'max:32'], 'is_recommended' => ['sometimes', 'boolean'],
            'sort_order' => ['nullable', 'integer'], 'status' => ['required', Rule::in(['draft', 'active', 'inactive'])],
        ]);
    }

    private function boundedJsonRule(): \Closure
    {
        return static function (string $attribute, mixed $value, \Closure $fail): void {
            if (strlen(json_encode($value, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)) > 65535) {
                $fail('JSON 内容不能超过 64 KiB。');
            }
        };
    }

    private function validateCredential(Request $request, bool $updating = false): array
    {
        return $request->validate([
            'provider_id' => [$updating ? 'prohibited' : 'required', 'integer', 'exists:providers,id'],
            'name' => [$updating ? 'sometimes' : 'required', 'string', 'max:128'],
            'credentials' => [$updating ? 'sometimes' : 'required', 'array', 'min:1'],
            'credentials.*' => ['required', 'string', 'max:4096'],
            'status' => [$updating ? 'sometimes' : 'required', Rule::in(['active', 'inactive'])],
        ]);
    }

    private function validateProvider(Request $request, ?Provider $provider = null): array
    {
        $updating = $provider !== null;
        $data = $request->validate([
            'code' => [$updating ? 'prohibited' : 'required', 'alpha_dash', 'max:64', Rule::unique('providers', 'code')],
            'name' => [$updating ? 'sometimes' : 'required', 'string', 'max:128'],
            'description' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'adapter' => ['sometimes', Rule::in(['mock', 'generic_http'])],
            'base_url' => ['sometimes', 'nullable', 'url', 'max:500', function (string $attribute, mixed $value, \Closure $fail): void {
                if ($value === null || trim((string) $value) === '') {
                    return;
                }
                $parsed = parse_url((string) $value);
                $scheme = strtolower((string) ($parsed['scheme'] ?? ''));
                if (! in_array($scheme, ['http', 'https'], true) || empty($parsed['host']) || isset($parsed['user']) || isset($parsed['pass'])) {
                    $fail('BaseURL 必须是不包含账号密码的 HTTP/HTTPS 地址。');
                    return;
                }
                if ($message = ProviderUrlSafety::validate((string) $value)) {
                    $fail($message);
                }
            }],
            'default_content_type' => ['sometimes', Rule::in([
                'application/json', 'application/x-www-form-urlencoded', 'multipart/form-data', 'query',
            ])],
            'default_headers' => ['sometimes', 'nullable', 'array', 'max:30'],
            'default_headers.*' => ['nullable', 'string', 'max:2000'],
            'timeout_ms' => ['sometimes', 'integer', 'min:100', 'max:60000'],
            'status' => [$updating ? 'sometimes' : 'required', Rule::in(['active', 'inactive'])],
        ]);
        foreach (($data['default_headers'] ?? []) as $header => $_value) {
            if (preg_match('/^(authorization|proxy-authorization|cookie|set-cookie|x-api-key|api-key)$/i', (string) $header)) {
                throw ValidationException::withMessages([
                    'default_headers.'.$header => ['密钥型请求头必须配置在加密凭证中'],
                ]);
            }
        }

        // A configurable HTTP adapter cannot construct an upstream URL without a base URL.
        $effectiveAdapter = $data['adapter'] ?? $provider?->adapter ?? 'generic_http';
        $effectiveBaseUrl = array_key_exists('base_url', $data)
            ? $data['base_url']
            : $provider?->base_url;
        if ($effectiveAdapter === 'generic_http' && trim((string) $effectiveBaseUrl) === '') {
            throw ValidationException::withMessages([
                'base_url' => ['配置型 HTTP 供应商必须填写 BaseURL'],
            ]);
        }

        return $data;
    }

    private function validateRoute(
        Request $request,
        ?ApiProductProvider $route = null,
        ?RouteConfigurationService $configuration = null,
        bool $requireVisualFields = false,
    ): array
    {
        $updating = $route !== null;
        $data = $request->validate([
            'product_id' => [$updating ? 'prohibited' : 'required', 'integer', 'exists:api_products,id'],
            'provider_id' => [$updating ? 'prohibited' : 'required', 'integer', 'exists:providers,id'],
            'credential_id' => ['sometimes', 'nullable', 'integer', 'exists:provider_credentials,id'],
            'priority' => [$updating ? 'sometimes' : 'required', 'integer', 'min:1'],
            'cost_price' => [$updating ? 'sometimes' : 'required', 'decimal:0,6', 'min:0'],
            'timeout_ms' => [$updating ? 'sometimes' : 'required', 'integer', 'min:100', 'max:60000'],
            'retry_limit' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:3'],
            'config' => ['sometimes', 'nullable', 'array'],
            'status' => [$updating ? 'sometimes' : 'required', Rule::in(['active', 'inactive'])],
        ]);
        $providerId = $route?->provider_id ?? $data['provider_id'];
        if (array_key_exists('credential_id', $data) && $data['credential_id'] !== null) {
            $belongsToProvider = ProviderCredential::query()
                ->whereKey($data['credential_id'])
                ->where('provider_id', $providerId)
                ->exists();
            if (! $belongsToProvider) {
                throw ValidationException::withMessages([
                    'credential_id' => ['所选凭证不属于当前供应商'],
                ]);
            }
        }
        if ($configuration && ($requireVisualFields || (array_key_exists('config', $data) && is_array($data['config'])))) {
            $data['config'] = $configuration->normalize((array) ($data['config'] ?? []), $requireVisualFields);
        }

        return $data;
    }

    private function encryptCredentials(array $credentials): array
    {
        ksort($credentials);

        return [
            'ciphertext' => Crypt::encryptString(json_encode($credentials, JSON_THROW_ON_ERROR)),
            'keys' => array_keys($credentials),
        ];
    }

    private function credentialResource(ProviderCredential $credential): array
    {
        return [
            'id' => $credential->id,
            'provider_id' => $credential->provider_id,
            'name' => $credential->name,
            'credential_keys' => $credential->credentials_encrypted['keys'] ?? [],
            'status' => $credential->status,
            'last_checked_at' => $credential->last_checked_at,
            'created_at' => $credential->created_at,
            'updated_at' => $credential->updated_at,
        ];
    }

    private function userResource(User $user): array
    {
        $wallet = $user->relationLoaded('wallet') ? $user->wallet : null;
        $identity = $user->relationLoaded('identityVerification') ? $user->identityVerification : null;
        return [
            'id' => $user->id,
            'username' => $user->username,
            'email' => $user->email,
            'phone' => $user->phone,
            'status' => $user->status,
            'referral_code' => $user->referral_code,
            'wallet' => $wallet ? [
                'balance' => $this->decimal6($wallet->balance),
                'frozen_balance' => $this->decimal6($wallet->frozen_balance),
                'currency' => $wallet->currency,
                'status' => $wallet->status,
            ] : null,
            'stats' => [
                'api_key_count' => (int) ($user->api_keys_count ?? 0),
                'calls_total' => (int) ($user->calls_total ?? 0),
                'calls_success' => (int) ($user->calls_success ?? 0),
                'spend_amount' => $this->decimal6($user->spend_amount ?? 0),
                'active_package_count' => (int) ($user->active_package_count ?? 0),
            ],
            'identity_status' => $identity?->status,
            'last_login_at' => $user->last_login_at,
            'last_operation_at' => $user->last_operation_at,
            'roles' => $user->roles->map(fn (Role $role) => [
                'code' => $role->code,
                'name' => $role->name,
            ])->values(),
            'created_at' => $user->created_at,
            'updated_at' => $user->updated_at,
        ];
    }

    private function identityVerificationResource(UserIdentityVerification $verification): array
    {
        return [
            'id' => $verification->id,
            'user_id' => $verification->user_id,
            'username' => $verification->user?->username,
            'email' => $verification->user?->email,
            'phone' => $verification->user?->phone,
            'id_number_masked' => $verification->id_number_masked,
            'mobile_masked' => $verification->mobile_masked,
            'status' => $verification->status,
            'reject_reason' => $verification->reject_reason,
            'submitted_at' => $verification->submitted_at?->toISOString(),
            'reviewed_at' => $verification->reviewed_at?->toISOString(),
            'reviewer_user_id' => $verification->reviewer_user_id,
        ];
    }

    private function decimal6(mixed $value): string
    {
        return bcadd((string) $value, '0', 6);
    }

    private function pageSize(Request $request): int
    {
        return min(max((int) $request->input('page_size', 20), 1), 100);
    }

    private function isResponseTruncated(mixed $body, mixed $size): bool
    {
        return $body !== null && $size !== null && (int) $size > strlen((string) $body);
    }

    private function isDateOnly(string $value): bool
    {
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', trim($value)) === 1;
    }
}
