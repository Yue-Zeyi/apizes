<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('api_products')->where('code', 'esy')->update([
            'tags' => json_encode(['二要素验证', '实名认证', '身份证核验'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'usage_guide' => implode("\n", [
                '请求方式：POST',
                '请求地址：/api/v1/eys',
                '请求头：Authorization: Bearer {API_KEY}、Content-Type: application/json、Idempotency-Key: {唯一值}',
                '请求参数：realName（姓名）、cardNo（18 位身份证号）',
                '返回判断：先判断 error_code=0；通讯成功后再读取 data.isok，true 表示匹配，false 表示不匹配。',
                '计费说明：当前商品为余额计费，只有 error_code=0 的有效核验结果计费；上游错误码（例如 206501）不计费。',
                '安全说明：姓名和身份证号不会以明文写入平台调用日志。',
            ]),
            'updated_at' => now(),
        ]);

        $route = DB::table('api_product_providers as routes')
            ->join('providers', 'providers.id', '=', 'routes.provider_id')
            ->where('routes.product_id', DB::table('api_products')->where('code', 'esy')->value('id'))
            ->where('providers.code', 'hemo')
            ->select('routes.id', 'routes.config')
            ->first();
        if ($route) {
            $config = is_string($route->config) ? json_decode($route->config, true) : (array) $route->config;
            $config = is_array($config) ? $config : [];
            $config['content_type'] = 'application/json';
            DB::table('api_product_providers')->where('id', $route->id)->update([
                'config' => json_encode($config, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        // Documentation changes are intentionally not reverted to the raw
        // supplier document because that text contains unsafe comment syntax.
    }
};
