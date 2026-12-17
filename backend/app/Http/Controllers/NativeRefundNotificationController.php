<?php

namespace App\Http\Controllers;

use App\Models\PaymentRefund;
use App\Services\Payments\PaymentGatewayException;
use App\Services\Payments\PaymentManager;
use App\Services\Payments\PaymentRefundService;
use Illuminate\Http\Request;
use RuntimeException;
use Throwable;

class NativeRefundNotificationController extends Controller
{
    public function __invoke(Request $request, string $channel, PaymentManager $payments, PaymentRefundService $refunds)
    {
        try {
            $result = $payments->gateway($channel)->parseRefundNotification($request);
            $refund = PaymentRefund::query()->where('refund_no', $result->outRefundNo)->firstOrFail();
            if ($refund->paymentAttempt?->channel !== $channel) {
                throw new RuntimeException('PAYMENT_CHANNEL_MISMATCH');
            }
            if ($result->status === 'succeeded') {
                $refunds->confirmSucceeded($refund, $result);
            } elseif (in_array($result->status, ['failed', 'closed'], true)) {
                $refunds->markFailed($refund, 'PAYMENT_REFUND_FAILED', '支付渠道退款失败', $result);
            } else {
                $refunds->markProcessing($refund, $result);
            }
            return $channel === 'alipay'
                ? response('success', 200)->header('Content-Type', 'text/plain; charset=UTF-8')
                : response()->json(['code' => 'SUCCESS', 'message' => '成功']);
        } catch (PaymentGatewayException|RuntimeException $exception) {
            report($exception);
            return $channel === 'alipay'
                ? response('failure', 400)->header('Content-Type', 'text/plain; charset=UTF-8')
                : response()->json(['code' => 'FAIL', 'message' => $exception->getMessage()], 400);
        } catch (Throwable $exception) {
            report($exception);
            return $channel === 'alipay'
                ? response('failure', 500)->header('Content-Type', 'text/plain; charset=UTF-8')
                : response()->json(['code' => 'FAIL', 'message' => '退款通知处理失败'], 500);
        }
    }
}
