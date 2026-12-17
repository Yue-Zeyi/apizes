<?php

namespace Tests\Feature;

use App\Models\ApiProduct;
use App\Services\Gateway\Adapters\GenericHttpProviderAdapter;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class GenericHttpProviderTlsCompatibilityTest extends TestCase
{
    public function test_disabled_readlink_uses_the_canonical_configured_ca_bundle(): void
    {
        if (function_exists('readlink')) {
            $this->markTestSkipped('This compatibility case requires readlink to be disabled.');
        }

        $caBundle = tempnam(sys_get_temp_dir(), 'apizes-ca-');
        $caBundleLink = $caBundle.'.link';
        $this->assertNotFalse($caBundle);
        $this->assertTrue(symlink($caBundle, $caBundleLink));
        config(['apizes.providers.ca_bundle' => $caBundleLink]);
        $verify = null;

        try {
            Http::fake(function ($request, array $options) use (&$verify) {
                $this->assertSame('https://upstream.example.com/status', $request->url());
                $verify = $options['verify'];

                return Http::response(['code' => '0', 'data' => ['available' => true]]);
            });

            $result = app(GenericHttpProviderAdapter::class)->invoke(
                new ApiProduct(['endpoint' => '/status']),
                (object) [
                    'base_url' => 'https://upstream.example.com',
                    'config' => ['method' => 'POST', 'path' => '/status'],
                    'credential_id' => null,
                    'default_headers' => [],
                    'default_content_type' => 'application/json',
                    'timeout_ms' => 1000,
                    'default_timeout_ms' => 1000,
                ],
                ['reference' => 'tls-compatibility-check'],
            );

            $this->assertSame('success', $result->status);
            $this->assertSame(['available' => true], $result->data);
            $this->assertSame($caBundle, $verify);
        } finally {
            @unlink($caBundleLink);
            @unlink($caBundle);
        }
    }
}
