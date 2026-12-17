<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Restore the documented protocol for the bundled Hemorn two-factor
     * product. Admin edits made before the visual route editor was updated
     * could leave this route as GET/query, which silently dropped the JSON
     * body expected by the supplier.
     */
    public function up(): void
    {
        $providerId = null;
        DB::transaction(function () use (&$providerId): void {
            $product = DB::table('api_products')->where('code', 'esy')->first();
            $provider = DB::table('providers')->where('code', 'hemo')->first();

            if (! $product || ! $provider) {
                return;
            }

            $providerId = (int) $provider->id;

            DB::table('api_products')->where('id', $product->id)->update([
                'http_method' => 'POST',
                'request_content_type' => 'application/json',
                'updated_at' => now(),
            ]);

            $route = DB::table('api_product_providers')
                ->where('product_id', $product->id)
                ->where('provider_id', $provider->id)
                ->first();

            if ($route) {
                $config = is_string($route->config) ? json_decode($route->config, true) : (array) $route->config;
                $config = is_array($config) ? $config : [];
                $config = array_replace($config, [
                    'adapter' => 'generic_http',
                    'upstream_method' => 'POST',
                    'upstream_path' => '/api/sfyz/eysjs',
                    'content_type' => 'application/json',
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
                    'business_code_path' => 'error_code',
                    'message_path' => 'reason',
                    // Keep aliases for older route preview clients.
                    'method' => 'POST',
                    'path' => '/api/sfyz/eysjs',
                    'response_code_field' => 'error_code',
                    'response_success_value' => '0',
                    'response_message_field' => 'reason',
                ]);

                DB::table('api_product_providers')->where('id', $route->id)->update([
                    'config' => json_encode($config, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    'status' => 'active',
                    'updated_at' => now(),
                ]);
            }

            // A stale persisted unhealthy flag would reject every request
            // before the corrected route gets a chance to probe the supplier.
            DB::table('providers')->where('id', $provider->id)->update([
                'health_status' => 'unknown',
                'updated_at' => now(),
            ]);
        });

        if ($providerId) {
            Cache::forget('apizes:circuit:provider:'.$providerId.':open');
            Cache::forget('apizes:circuit:provider:'.$providerId.':open:probe');
            Cache::forget('apizes:circuit:provider:'.$providerId.':failures');
        }
    }

    public function down(): void
    {
        // Do not restore the broken GET/query configuration on rollback.
    }
};
