<?php

namespace App\Http\Controllers;

use App\Services\Gateway\GatewayException;
use App\Services\Gateway\GatewayService;
use App\Support\ApiResponse;
use Illuminate\Http\Request;

class GatewayController extends Controller
{
    public function __invoke(Request $request, string $path, GatewayService $gateway)
    {
        try {
            $result = $gateway->call(
                $request->attributes->get('api_key'),
                '/api/v1/'.$path,
                (string) $request->header('Idempotency-Key'),
                $request->all(),
                $request->method(),
            );
            if ($result['call']->status !== 'success') {
                $message = match ((string) $result['call']->result_code) {
                    'UPSTREAM_TIMEOUT' => '上游结果未知，正在补偿确认',
                    'UPSTREAM_UNAVAILABLE' => '上游服务不可用',
                    'UPSTREAM_CREDENTIAL_INVALID' => '供应商凭证不可用，请在供应渠道中检查密钥配置',
                    default => (string) ($result['call']->error_message ?: '调用失败'),
                };
                return ApiResponse::error(
                    $result['call']->result_code,
                    $message,
                    $result['call']->http_status ?: 500,
                    ['idempotent_replay' => $result['replay']],
                );
            }
            return ApiResponse::success($result['data'], 200, [
                'billing_source' => $result['call']->billing_source,
                'customer_type' => $result['call']->customer_type,
                'selling_amount' => (string) $result['call']->selling_amount,
                'idempotent_replay' => $result['replay'],
            ]);
        } catch (GatewayException $exception) {
            return ApiResponse::error($exception->errorCode, $exception->getMessage(), $exception->httpStatus);
        }
    }
}
