<?php

namespace App\Http\Controllers;

use App\Models\PaymentAttempt;
use App\Services\Payments\PaymentGatewayException;
use App\Services\Payments\PaymentManager;
use App\Services\Payments\PaymentSettlementService;
use Illuminate\Http\Request;
use RuntimeException;
use Throwable;

class NativePaymentNotificationController extends Controller
{
    public function __invoke(
        Request $request,
        string $channel,
        PaymentManager $payments,
        PaymentSettlementService $settlements,
    ) {
        try {
            $result = $payments->gateway($channel)->parsePaymentNotification($request);
            $attempt = PaymentAttempt::query()
                ->where('business_order_no', $result->outTradeNo)
                ->where('channel', $channel)
                ->firstOrFail();
            $settlements->settle($attempt, $result);

            return $this->success($channel);
        } catch (PaymentGatewayException|RuntimeException $exception) {
            report($exception);

            return $this->failure($channel, $exception->getMessage(), 400);
        } catch (Throwable $exception) {
            report($exception);

            return $this->failure($channel, '支付通知处理失败', 500);
        }
    }

    private function success(string $channel)
    {
        return $channel === 'alipay'
            ? response('success', 200)->header('Content-Type', 'text/plain; charset=UTF-8')
            : response()->json(['code' => 'SUCCESS', 'message' => '成功']);
    }

    private function failure(string $channel, string $message, int $status)
    {
        if ($channel === 'alipay') {
            return response('failure', $status)->header('Content-Type', 'text/plain; charset=UTF-8');
        }

        return response()->json(['code' => 'FAIL', 'message' => $message], $status);
    }
}
