<?php

namespace Tests\Unit;

use App\Support\ProviderUrlSafety;
use PHPUnit\Framework\TestCase;

class ProviderUrlSafetyTest extends TestCase
{
    public function test_private_addresses_are_rejected(): void
    {
        $this->assertSame(
            'BaseURL 不得指向本机、内网、云元数据或保留地址。',
            ProviderUrlSafety::validate('http://10.20.30.40')
        );
    }

    public function test_hostnames_without_public_dns_answers_are_rejected(): void
    {
        $this->assertSame(
            'BaseURL 域名必须解析到公开 IP 地址。',
            ProviderUrlSafety::validate('https://provider-resolution-test.invalid')
        );
    }
}
