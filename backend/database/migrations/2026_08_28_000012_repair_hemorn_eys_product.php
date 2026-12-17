<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function (): void {
            $product = DB::table('api_products')->where('code', 'esy')->first();
            $provider = DB::table('providers')->where('code', 'hemo')->first();

            if (! $product || ! $provider) {
                return;
            }

            $existingRoute = DB::table('api_product_providers')
                ->where('product_id', $product->id)
                ->where('provider_id', $provider->id)
                ->first();
            $credentialId = $existingRoute?->credential_id
                ?? DB::table('provider_credentials')
                    ->where('provider_id', $provider->id)
                    ->where('status', 'active')
                    ->orderBy('id')
                    ->value('id');

            DB::table('api_products')->where('id', $product->id)->update([
                'http_method' => 'POST',
                'request_content_type' => 'application/json',
                'short_description' => '校验姓名与身份证号码是否匹配，返回脱敏信息和身份证归属地',
                'description' => '对接禾墨姓名身份证二要素核验接口。error_code=0 代表上游通讯成功，最终是否匹配请以 result.isok 判断。姓名和身份证号仅用于本次请求，调用日志按平台规则脱敏保存。',
                'request_schema' => json_encode([
                    'type' => 'object',
                    'required' => ['realName', 'cardNo'],
                    'properties' => [
                        'realName' => ['type' => 'string', 'title' => '姓名', 'description' => '身份证件上的真实姓名', 'example' => '张三'],
                        'cardNo' => ['type' => 'string', 'title' => '身份证号', 'description' => '18 位居民身份证号码', 'example' => '110101200109239570'],
                    ],
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'response_schema' => json_encode([
                    'type' => 'object',
                    'properties' => [
                        'realname' => ['type' => 'string', 'title' => '脱敏姓名'],
                        'idcard' => ['type' => 'string', 'title' => '脱敏身份证号'],
                        'isok' => ['type' => 'boolean', 'title' => '是否匹配'],
                        'id_card_info' => ['type' => 'object', 'title' => '身份证归属信息'],
                    ],
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'request_example' => json_encode(['realName' => '张三', 'cardNo' => '110101200109239570'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'response_example' => json_encode([
                    'error_code' => 0,
                    'reason' => 'Success',
                    'result' => [
                        'realname' => '张*',
                        'idcard' => '110101***********',
                        'isok' => false,
                        'IdCardInfor' => ['province' => '浙江省', 'city' => '杭州市', 'district' => 'xx县', 'area' => '浙江省杭州市区xx县', 'sex' => '男', 'birthday' => '1965-3-10'],
                    ],
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'updated_at' => now(),
            ]);

            $config = [
                'adapter' => 'generic_http',
                'upstream_method' => 'POST',
                'upstream_path' => '/api/sfyz/eysjs',
                'response_mode' => 'mapped',
                'request_mappings' => [
                    ['source' => 'credential.key', 'target' => 'key', 'location' => 'query'],
                    ['source' => 'realName', 'target' => 'realName', 'location' => 'body'],
                    ['source' => 'cardNo', 'target' => 'cardNo', 'location' => 'body'],
                ],
                'response_mappings' => [
                    ['source_path' => 'result.realname', 'target' => 'realname'],
                    ['source_path' => 'result.idcard', 'target' => 'idcard'],
                    ['source_path' => 'result.isok', 'target' => 'isok'],
                    ['source_path' => 'result.IdCardInfor', 'target' => 'id_card_info'],
                ],
                'success_rule' => 'error_code=0',
                'billable_rule' => 'error_code=0',
                'provider_order_path' => null,
                'business_code_path' => 'error_code',
                'message_path' => 'reason',
                // Legacy aliases are retained for older route preview clients.
                'method' => 'POST',
                'path' => '/api/sfyz/eysjs',
                'response_code_field' => 'error_code',
                'response_success_value' => '0',
                'response_message_field' => 'reason',
            ];

            DB::table('api_product_providers')->updateOrInsert(
                ['product_id' => $product->id, 'provider_id' => $provider->id],
                [
                    'priority' => 1,
                    'credential_id' => $credentialId,
                    'cost_price' => '0.030000',
                    'timeout_ms' => 5000,
                    'retry_limit' => 0,
                    'config' => json_encode($config, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    'status' => 'active',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]
            );
        });
    }

    public function down(): void
    {
        // Keep the repaired catalog configuration on rollback. Removing or
        // restoring encrypted provider settings would be unsafe and lossy.
    }
};
