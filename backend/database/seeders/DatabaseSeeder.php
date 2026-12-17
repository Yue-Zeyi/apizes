<?php

namespace Database\Seeders;

use App\Models\User;
use App\Models\ApiCategory;
use App\Models\ApiKey;
use App\Models\ApiPackage;
use App\Models\ApiProduct;
use App\Models\Provider;
use App\Models\Role;
use App\Models\Wallet;
use App\Services\Billing\PackageOrderService;
use App\Services\Settings\SystemSettingService;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        app(SystemSettingService::class)->seedDefaults();
        foreach ([
            ['code' => 'admin.console.access', 'resource' => 'admin.console', 'operation' => 'access', 'name' => '进入运营后台', 'description' => '允许进入运营后台，具体资源仍按其他权限编码控制'],
            ['code' => 'access.role.manage', 'resource' => 'access.role', 'operation' => 'manage', 'name' => '管理角色', 'description' => '创建和维护自定义角色及其权限分配'],
            ['code' => 'access.permission.manage', 'resource' => 'access.permission', 'operation' => 'manage', 'name' => '管理权限资源', 'description' => '创建、维护、停用和删除自定义权限资源'],
            ['code' => 'access.system_role.assign', 'resource' => 'access.system_role', 'operation' => 'assign', 'name' => '授予高权限角色', 'description' => '允许授予或移除包含本权限的高权限角色'],
            ['code' => 'wallet.adjust', 'resource' => 'wallet', 'operation' => 'adjust', 'name' => '调整用户余额', 'description' => '为用户增加或扣减余额，并写入不可变流水和审计记录'],
        ] as $permission) {
            DB::table('permissions')->updateOrInsert(
                ['code' => $permission['code']],
                $permission + ['is_system' => true, 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]
            );
        }
        $consolePermissionId = DB::table('permissions')->where('code', 'admin.console.access')->value('id');
        foreach (Role::query()->whereIn('code', ['operator', 'finance', 'admin', 'super_admin'])->pluck('id') as $roleId) {
                DB::table('role_permissions')->updateOrInsert(['role_id' => $roleId, 'permission_id' => $consolePermissionId], ['created_at' => now()]);
        }
        $accessPermissionIds = DB::table('permissions')->whereIn('code', ['access.role.manage', 'access.permission.manage'])->pluck('id');
        foreach (Role::query()->whereIn('code', ['admin', 'super_admin'])->pluck('id') as $roleId) {
            foreach ($accessPermissionIds as $permissionId) {
                DB::table('role_permissions')->updateOrInsert(['role_id' => $roleId, 'permission_id' => $permissionId], ['created_at' => now()]);
            }
        }
        $systemRoleAssignmentId = DB::table('permissions')->where('code', 'access.system_role.assign')->value('id');
        $superAdminRoleId = Role::query()->where('code', 'super_admin')->value('id');
        if ($systemRoleAssignmentId && $superAdminRoleId) {
            DB::table('role_permissions')->updateOrInsert(
                ['role_id' => $superAdminRoleId, 'permission_id' => $systemRoleAssignmentId],
                ['created_at' => now()]
            );
        }
        $walletAdjustPermissionId = DB::table('permissions')->where('code', 'wallet.adjust')->value('id');
        foreach (Role::query()->whereIn('code', ['finance', 'admin', 'super_admin'])->pluck('id') as $roleId) {
            DB::table('role_permissions')->updateOrInsert(
                ['role_id' => $roleId, 'permission_id' => $walletAdjustPermissionId],
                ['created_at' => now()]
            );
        }
        if (! config('apizes.demo_seed_enabled', false)) {
            $this->command?->info('演示数据已关闭，仅维护系统配置与权限基线。');
            return;
        }

        $superAdmin = $this->user('superadmin', 'superadmin@apizes.local', 'SUPERADMIN26', 'SuperAdmin2026!', 'super_admin');
        $admin = $this->user('admin', 'admin@apizes.local', 'ADMIN2026', 'Admin123!', 'admin');
        $partner = $this->user('partner', 'partner@apizes.local', 'PARTNER26', 'Demo123!', 'distributor');
        $developer = $this->user('developer', 'developer@apizes.local', 'DEV2026', 'Demo123!', 'user');

        DB::table('user_referrals')->updateOrInsert(
            ['referred_user_id' => $developer->id],
            ['referrer_user_id' => $partner->id, 'level' => 1, 'status' => 'active', 'bound_at' => now(), 'created_at' => now(), 'updated_at' => now()]
        );

        $logistics = ApiCategory::query()->updateOrCreate(['code' => 'logistics'], [
            'name' => '物流服务',
            'description' => '快递轨迹、时效与物流状态标准化服务',
            'icon' => 'icon-location',
            'color' => '#2453A6',
            'sort_order' => 10,
            'status' => 'active',
        ]);
        $data = ApiCategory::query()->updateOrCreate(['code' => 'data'], [
            'name' => '数据验证',
            'description' => '身份、手机号及企业信息一致性验证服务',
            'icon' => 'icon-safe',
            'color' => '#D97706',
            'sort_order' => 20,
            'status' => 'active',
        ]);
        $ai = ApiCategory::query()->updateOrCreate(['code' => 'ai'], [
            'name' => 'AI 能力',
            'description' => '文本理解、内容生成与结构化处理能力',
            'icon' => 'icon-robot',
            'color' => '#2563EB',
            'sort_order' => 30,
            'status' => 'active',
        ]);

        // Keep legacy local-only catalog rows out of the customer market without
        // removing rows that may already be referenced by financial or call data.
        ApiProduct::query()
            ->where('code', 'esy')
            ->where('status', 'active')
            // A manually configured legacy product is valid even without a
            // package or price. Only hide an orphan row that has never had a
            // provider route configured.
            ->whereDoesntHave('providerRoutes')
            ->whereDoesntHave('packages')
            ->whereDoesntHave('prices')
            ->whereNotExists(fn ($query) => $query
                ->select(DB::raw(1))
                ->from('api_call_logs')
                ->whereColumn('api_call_logs.product_id', 'api_products.id'))
            ->whereNotExists(fn ($query) => $query
                ->select(DB::raw(1))
                ->from('package_orders')
                ->whereColumn('package_orders.product_id', 'api_products.id'))
            ->whereNotExists(fn ($query) => $query
                ->select(DB::raw(1))
                ->from('user_packages')
                ->whereColumn('user_packages.product_id', 'api_products.id'))
            ->update([
                'status' => 'inactive',
                'short_description' => '历史兼容商品，已停止销售',
                'description' => '该历史接口已停止销售，请使用接口市场中的标准化身份三要素验证服务。',
            ]);

        $products = [
            ApiProduct::query()->updateOrCreate(['code' => 'logistics.query', 'version' => 'v1'], [
                'category_id' => $logistics->id,
                'name' => '物流轨迹查询',
                'endpoint' => '/api/v1/logistics/query',
                'http_method' => 'POST',
                'request_content_type' => 'application/json',
                'short_description' => '查询主流快递公司的实时轨迹、签收状态与物流节点',
                'description' => '面向电商、售后和供应链系统的统一物流查询服务。平台自动屏蔽不同快递公司的字段差异，返回统一的承运商、运单状态和时间轴结构。',
                'tags' => ['实时轨迹', '统一格式', '主流快递'],
                'usage_guide' => "1. 在密钥管理中创建调用密钥。\n2. 请求头携带 Authorization: Bearer {API_KEY}。\n3. 传入运单号；已知承运商时建议同时传 carrier_code。\n4. 仅成功且可计费的调用才会扣减套餐次数或余额。",
                'request_schema' => [
                    'type' => 'object',
                    'required' => ['tracking_number'],
                    'properties' => [
                        'tracking_number' => ['type' => 'string', 'title' => '运单号', 'description' => '快递或物流运单号码', 'example' => 'SF1234567890'],
                        'carrier_code' => ['type' => 'string', 'title' => '承运商编码', 'description' => '可选，承运商标准编码；留空时尝试自动识别', 'example' => 'SF'],
                        'phone_last4' => ['type' => 'string', 'title' => '手机号后四位', 'description' => '部分承运商查询时需要', 'example' => '8000'],
                    ],
                ],
                'response_schema' => [
                    'type' => 'object',
                    'properties' => [
                        'tracking_number' => ['type' => 'string', 'title' => '运单号', 'description' => '本次查询的标准化运单号', 'example' => 'SF1234567890'],
                        'carrier_code' => ['type' => 'string', 'title' => '承运商编码', 'description' => '识别到的承运商标准编码', 'example' => 'SF'],
                        'status' => ['type' => 'string', 'title' => '物流状态', 'description' => 'in_transit/delivered/exception 等标准状态', 'example' => 'in_transit'],
                        'traces' => ['type' => 'array', 'title' => '轨迹节点', 'description' => '按时间倒序排列的物流轨迹', 'example' => [['time' => '2026-08-27 10:30:00', 'description' => '快件已到达上海转运中心']]],
                    ],
                ],
                'request_example' => ['tracking_number' => 'SF1234567890', 'carrier_code' => 'SF'],
                'response_example' => [
                    'code' => 'OK',
                    'message' => 'success',
                    'request_id' => 'req_demo_logistics_001',
                    'data' => [
                        'tracking_number' => 'SF1234567890',
                        'carrier_code' => 'SF',
                        'status' => 'in_transit',
                        'traces' => [
                            ['time' => '2026-08-27 10:30:00', 'description' => '快件已到达上海转运中心'],
                            ['time' => '2026-08-26 18:20:00', 'description' => '快件已揽收'],
                        ],
                    ],
                ],
                'default_retail_price' => '0.030000',
                'billing_mode' => 'package_first',
                'is_featured' => true,
                'sort_order' => 10,
                'status' => 'active',
            ]),
            ApiProduct::query()->updateOrCreate(['code' => 'identity.verify', 'version' => 'v1'], [
                'category_id' => $data->id,
                'name' => '身份三要素验证',
                'endpoint' => '/api/v1/identity/verify',
                'http_method' => 'POST',
                'request_content_type' => 'application/json',
                'short_description' => '校验姓名、身份证号码与手机号是否属于同一人',
                'description' => '适用于实名注册、风控审核和交易前身份核验。敏感字段仅用于本次校验，不在调用日志中保存明文。该商品仅支持次数套餐扣减。',
                'tags' => ['实名认证', '风控核验', '隐私保护'],
                'usage_guide' => "1. 先购买当前商品的次数套餐。\n2. 在密钥管理中创建调用密钥，请求头携带 Authorization: Bearer {API_KEY}。\n3. 姓名、身份证号和手机号必须同时提交。\n4. verified 仅表示三要素一致性结果，不替代人工合规审核。",
                'request_schema' => [
                    'type' => 'object',
                    'required' => ['full_name', 'id_number', 'mobile'],
                    'properties' => [
                        'full_name' => ['type' => 'string', 'title' => '姓名', 'description' => '身份证件上的真实姓名', 'example' => '张三'],
                        'id_number' => ['type' => 'string', 'title' => '身份证号', 'description' => '18 位居民身份证号码', 'example' => '310101199001011234'],
                        'mobile' => ['type' => 'string', 'title' => '手机号', 'description' => '中国大陆 11 位手机号码', 'example' => '13800138000'],
                    ],
                ],
                'response_schema' => [
                    'type' => 'object',
                    'properties' => [
                        'verified' => ['type' => 'boolean', 'title' => '核验结果', 'description' => '三要素是否一致', 'example' => true],
                        'result_code' => ['type' => 'string', 'title' => '结果码', 'description' => 'MATCH/MISMATCH/UNKNOWN', 'example' => 'MATCH'],
                        'risk_level' => ['type' => 'string', 'title' => '风险等级', 'description' => 'low/medium/high', 'example' => 'low'],
                    ],
                ],
                'request_example' => ['full_name' => '张三', 'id_number' => '310101199001011234', 'mobile' => '13800138000'],
                'response_example' => [
                    'code' => 'OK',
                    'message' => 'success',
                    'request_id' => 'req_demo_identity_001',
                    'data' => ['verified' => true, 'result_code' => 'MATCH', 'risk_level' => 'low'],
                ],
                'default_retail_price' => '0.120000',
                'billing_mode' => 'package_only',
                'is_featured' => true,
                'sort_order' => 20,
                'status' => 'active',
            ]),
            ApiProduct::query()->updateOrCreate(['code' => 'ai.extract', 'version' => 'v1'], [
                'category_id' => $ai->id,
                'name' => 'AI 结构化抽取',
                'endpoint' => '/api/v1/ai/extract',
                'http_method' => 'POST',
                'request_content_type' => 'application/json',
                'short_description' => '按指定字段从合同、简历或客服文本中抽取结构化数据',
                'description' => '通过统一 AI 接口将非结构化文本转换成 JSON 数据。调用方指定希望抽取的字段列表，平台返回字段值、置信度和本次处理用量。',
                'tags' => ['文本理解', 'JSON 输出', '字段抽取'],
                'usage_guide' => "1. 确保账户余额充足，并在密钥管理中创建调用密钥。\n2. text 传入待处理文本，fields 传入需要抽取的字段名。\n3. 单次文本建议不超过 8,000 个中文字符。\n4. AI 结果可能存在偏差，关键业务请增加人工复核。",
                'request_schema' => [
                    'type' => 'object',
                    'required' => ['text', 'fields'],
                    'properties' => [
                        'text' => ['type' => 'string', 'title' => '待抽取文本', 'description' => '需要进行结构化处理的原始文本', 'example' => '客户张三，联系电话 13800138000，希望采购 200 件商品。'],
                        'fields' => ['type' => 'array', 'title' => '目标字段', 'description' => '需要返回的字段名称数组', 'example' => ['name', 'mobile', 'quantity']],
                        'language' => ['type' => 'string', 'title' => '语言', 'description' => '可选，默认自动识别', 'example' => 'zh-CN'],
                    ],
                ],
                'response_schema' => [
                    'type' => 'object',
                    'properties' => [
                        'result' => ['type' => 'object', 'title' => '抽取结果', 'description' => '按请求字段返回的结构化对象', 'example' => ['name' => '张三', 'mobile' => '13800138000', 'quantity' => 200]],
                        'confidence' => ['type' => 'number', 'title' => '整体置信度', 'description' => '0 到 1 之间的模型置信度', 'example' => 0.96],
                        'usage_tokens' => ['type' => 'integer', 'title' => '处理用量', 'description' => '本次调用消耗的模型 Token 数', 'example' => 128],
                    ],
                ],
                'request_example' => [
                    'text' => '客户张三，联系电话 13800138000，希望采购 200 件商品。',
                    'fields' => ['name', 'mobile', 'quantity'],
                    'language' => 'zh-CN',
                ],
                'response_example' => [
                    'code' => 'OK',
                    'message' => 'success',
                    'request_id' => 'req_demo_ai_001',
                    'data' => [
                        'result' => ['name' => '张三', 'mobile' => '13800138000', 'quantity' => 200],
                        'confidence' => 0.96,
                        'usage_tokens' => 128,
                    ],
                ],
                'default_retail_price' => '0.200000',
                'billing_mode' => 'balance_only',
                'is_featured' => false,
                'sort_order' => 30,
                'status' => 'active',
            ]),
        ];
        $packages = [
            ApiPackage::query()->updateOrCreate(['code' => 'LOGISTICS_1000'], [
                'product_id' => $products[0]->id, 'name' => '物流查询 1,000 次', 'description' => '适合开发测试与小规模业务',
                'sale_price' => '19.900000', 'total_units' => 1000, 'validity_days' => 90,
                'badge' => '入门', 'is_recommended' => false, 'sort_order' => 10, 'status' => 'active',
            ]),
            ApiPackage::query()->updateOrCreate(['code' => 'LOGISTICS_10000'], [
                'product_id' => $products[0]->id, 'name' => '物流查询 10,000 次', 'description' => '适合稳定运营的电商和售后系统',
                'sale_price' => '159.000000', 'total_units' => 10000, 'validity_days' => 180,
                'badge' => '畅销', 'is_recommended' => true, 'sort_order' => 20, 'status' => 'active',
            ]),
            ApiPackage::query()->updateOrCreate(['code' => 'LOGISTICS_100000'], [
                'product_id' => $products[0]->id, 'name' => '物流查询 100,000 次', 'description' => '面向中大型业务的年度用量包',
                'sale_price' => '1299.000000', 'total_units' => 100000, 'validity_days' => 365,
                'badge' => '企业', 'is_recommended' => false, 'sort_order' => 30, 'status' => 'active',
            ]),
            ApiPackage::query()->updateOrCreate(['code' => 'IDENTITY_100'], [
                'product_id' => $products[1]->id, 'name' => '三要素验证 100 次', 'description' => '仅支持套餐次数扣减',
                'sale_price' => '9.900000', 'total_units' => 100, 'validity_days' => 30,
                'badge' => '体验', 'is_recommended' => false, 'sort_order' => 10, 'status' => 'active',
            ]),
            ApiPackage::query()->updateOrCreate(['code' => 'IDENTITY_1000'], [
                'product_id' => $products[1]->id, 'name' => '三要素验证 1,000 次', 'description' => '适合实名注册和风控场景的批量用量包',
                'sale_price' => '79.900000', 'total_units' => 1000, 'validity_days' => 180,
                'badge' => '推荐', 'is_recommended' => true, 'sort_order' => 20, 'status' => 'active',
            ]),
        ];
        $provider = Provider::query()->updateOrCreate(['code' => 'mock'], [
            'name' => 'Apizes Mock 上游',
            'description' => '本地开发与验收使用的可重复 Mock 上游通道',
            'adapter' => 'mock',
            'base_url' => 'https://mock.apizes.local',
            'default_content_type' => 'application/json',
            'default_headers' => ['X-Environment' => 'local-demo'],
            'timeout_ms' => 3000,
            'status' => 'active',
            'health_status' => 'healthy',
        ]);
        $routeConfigs = [
            [
                'adapter' => 'mock',
                'upstream_method' => 'POST',
                'upstream_path' => '/v1/logistics/query',
                'response_mode' => 'mapped',
                'request_mappings' => [
                    ['source' => 'tracking_number', 'target' => 'tracking_no', 'location' => 'body'],
                    ['source' => 'carrier_code', 'target' => 'carrier_code', 'location' => 'body'],
                    ['source' => 'phone_last4', 'target' => 'phone_last4', 'location' => 'body'],
                ],
                'response_mappings' => [
                    ['source_path' => 'data.tracking_no', 'target' => 'tracking_number'],
                    ['source_path' => 'data.carrier_code', 'target' => 'carrier_code'],
                    ['source_path' => 'data.status', 'target' => 'status'],
                    ['source_path' => 'data.traces', 'target' => 'traces'],
                ],
                'success_rule' => 'code=200',
                'billable_rule' => 'code=200',
                'provider_order_path' => 'request_id',
                'business_code_path' => 'code',
                'message_path' => 'message',
            ],
            [
                'adapter' => 'mock',
                'upstream_method' => 'POST',
                'upstream_path' => '/v1/identity/verify',
                'response_mode' => 'mapped',
                'request_mappings' => [
                    ['source' => 'full_name', 'target' => 'name', 'location' => 'body'],
                    ['source' => 'id_number', 'target' => 'id_no', 'location' => 'body'],
                    ['source' => 'mobile', 'target' => 'mobile', 'location' => 'body'],
                ],
                'response_mappings' => [
                    ['source_path' => 'data.verified', 'target' => 'verified'],
                    ['source_path' => 'data.result_code', 'target' => 'result_code'],
                    ['source_path' => 'data.risk_level', 'target' => 'risk_level'],
                ],
                'success_rule' => 'code=200',
                'billable_rule' => 'code=200',
                'provider_order_path' => 'request_id',
                'business_code_path' => 'code',
                'message_path' => 'message',
            ],
            [
                'adapter' => 'mock',
                'upstream_method' => 'POST',
                'upstream_path' => '/v1/ai/extract',
                'response_mode' => 'mapped',
                'request_mappings' => [
                    ['source' => 'text', 'target' => 'text', 'location' => 'body'],
                    ['source' => 'fields', 'target' => 'fields', 'location' => 'body'],
                    ['source' => 'language', 'target' => 'language', 'location' => 'body'],
                ],
                'response_mappings' => [
                    ['source_path' => 'data.result', 'target' => 'result'],
                    ['source_path' => 'data.confidence', 'target' => 'confidence'],
                    ['source_path' => 'data.usage_tokens', 'target' => 'usage_tokens'],
                ],
                'success_rule' => 'code=200',
                'billable_rule' => 'code=200',
                'provider_order_path' => 'request_id',
                'business_code_path' => 'code',
                'message_path' => 'message',
            ],
        ];
        foreach ($products as $index => $product) {
            DB::table('api_product_providers')->updateOrInsert(
                ['product_id' => $product->id, 'provider_id' => $provider->id],
                ['priority' => 1, 'cost_price' => ['0.008000', '0.050000', '0.080000'][$index],
                    'timeout_ms' => 3000, 'retry_limit' => 0,
                    'config' => json_encode($routeConfigs[$index], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    'status' => 'active', 'created_at' => now(), 'updated_at' => now()]
            );
        }

        $plaintext = 'ak_demo_apizes_local_2026_very_secure_example_key';
        ApiKey::query()->updateOrCreate(['key_hash' => hash('sha256', $plaintext)], [
            'user_id' => $developer->id, 'name' => '演示调用密钥', 'key_prefix' => substr($plaintext, 0, 12),
            'scope' => null, 'status' => 'active',
        ]);
        app(PackageOrderService::class)->purchaseWithWallet($developer, $packages[0], 1, 'demo-seed-package');
    }

    private function user(string $username, string $email, string $referralCode, string $password, string $role): User
    {
        $user = User::query()->updateOrCreate(['username' => $username], [
            'email' => $email, 'password' => Hash::make($password), 'referral_code' => $referralCode, 'status' => 'active',
        ]);
        $roleId = Role::query()->where('code', $role)->value('id');
        $user->roles()->syncWithoutDetaching([$roleId => ['created_at' => now()]]);
        Wallet::query()->firstOrCreate(['user_id' => $user->id], [
            'balance' => $username === 'developer' ? '100.000000' : '0.000000',
            'frozen_balance' => 0, 'currency' => 'CNY', 'status' => 'active',
        ]);
        return $user;
    }
}
