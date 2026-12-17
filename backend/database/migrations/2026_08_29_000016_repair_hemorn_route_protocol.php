<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * The bundled Hemorn product is documented as POST + JSON. This migration
     * repairs routes that were accidentally saved as GET/query by an older
     * visual editor, while preserving the encrypted credential record.
     */
    public function up(): void
    {
        DB::transaction(function (): void {
            $product = DB::table('api_products')->where('code', 'esy')->first();
            $provider = DB::table('providers')->where('code', 'hemo')->first();
            if (! $product || ! $provider) {
                return;
            }

            DB::table('api_products')->where('id', $product->id)->update([
                'http_method' => 'POST',
                'request_content_type' => 'application/json',
                'updated_at' => now(),
            ]);

            $route = DB::table('api_product_providers')
                ->where('product_id', $product->id)
                ->where('provider_id', $provider->id)
                ->first();
            if (! $route) {
                return;
            }

            $config = is_string($route->config) ? json_decode($route->config, true) : (array) $route->config;
            $config = is_array($config) ? $config : [];
            $config = array_replace($config, [
                'adapter' => 'generic_http',
                'upstream_method' => 'POST',
                'upstream_path' => '/api/sfyz/eysjs',
                'method' => 'POST',
                'path' => '/api/sfyz/eysjs',
                'content_type' => 'application/json',
                'response_mode' => 'mapped',
                'request_mappings' => [
                    ['source' => 'realName', 'target' => 'realName', 'location' => 'body'],
                    ['source' => 'cardNo', 'target' => 'cardNo', 'location' => 'body'],
                ],
                'credential_mappings' => [
                    ['credential_key' => 'key', 'target' => 'key', 'location' => 'query'],
                ],
                'response_mappings' => [
                    ['source_path' => 'result.realname', 'target' => 'realname'],
                    ['source_path' => 'result.idcard', 'target' => 'idcard'],
                    ['source_path' => 'result.isok', 'target' => 'isok'],
                    ['source_path' => 'result.IdCardInfor', 'target' => 'id_card_info'],
                ],
                'success_rule' => 'error_code=0',
                'billable_rule' => 'error_code=0',
                'business_code_path' => 'error_code',
                'message_path' => 'reason',
                'response_code_field' => 'error_code',
                'response_success_value' => '0',
                'response_message_field' => 'reason',
                'provider_order_path' => null,
            ]);

            DB::table('api_product_providers')->where('id', $route->id)->update([
                'config' => json_encode($config, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'status' => 'active',
                'updated_at' => now(),
            ]);
        });
    }

    public function down(): void
    {
        // Keep the documented protocol on rollback; restoring a broken route
        // would make the product unusable again.
    }
};
