<?php

namespace Tests\Unit;

use App\Services\Gateway\GatewayException;
use App\Services\Gateway\RequestSchemaValidator;
use Tests\TestCase;

class RequestSchemaValidatorTest extends TestCase
{
    public function test_rejects_payloads_that_exceed_the_configured_byte_limit(): void
    {
        config()->set('apizes.payload_limits.bytes', 32);

        $this->expectException(GatewayException::class);
        $this->expectExceptionMessage('请求体超过大小限制');

        app(RequestSchemaValidator::class)->validate(['value' => str_repeat('x', 64)], null);
    }

    public function test_rejects_payloads_that_exceed_nested_complexity_limits(): void
    {
        config()->set('apizes.payload_limits.depth', 2);

        $this->expectException(GatewayException::class);
        $this->expectExceptionMessage('请求体嵌套层级过深');

        app(RequestSchemaValidator::class)->validate(['one' => ['two' => ['three' => true]]], null);
    }

    public function test_rejects_payloads_that_exceed_field_and_array_limits(): void
    {
        config()->set('apizes.payload_limits.fields', 2);
        $this->expectExceptionMessage('请求体字段数量超过限制');
        app(RequestSchemaValidator::class)->validate(['one' => 1, 'two' => 2, 'three' => 3], null);
    }
}
