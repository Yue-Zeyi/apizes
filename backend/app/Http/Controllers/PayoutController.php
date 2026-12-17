<?php

namespace App\Http\Controllers;

use App\Models\PayoutRequest;
use App\Services\Audit\AuditService;
use App\Services\Commission\PayoutService;
use App\Support\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PayoutController extends Controller
{
    public function index(Request $request)
    {
        $data = $request->validate([
            'page_size' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);
        $pageSize = (int) ($data['page_size'] ?? 20);

        return ApiResponse::success(PayoutRequest::query()
            ->where('user_id', $request->user()->id)
            ->orderByDesc('id')
            ->paginate($pageSize));
    }

    public function store(Request $request, PayoutService $payouts, AuditService $audit)
    {
        $data = $request->validate([
            'amount' => ['required', 'decimal:0,6', 'min:0.000001'],
            'payout_method' => ['required', Rule::in(['alipay', 'wechat', 'bank'])],
            'payout_account' => ['required', 'string', 'max:255'],
        ]);
        try {
            $payout = $payouts->request($request->user(), $data['amount'], $data['payout_method'], $data['payout_account']);
            $audit->record('commission.payout.request', 'payout_request', $payout);
            return ApiResponse::success($payout, 201);
        } catch (\RuntimeException) {
            return ApiResponse::error('PAYOUT_AMOUNT_INVALID', '提现金额必须等于当前全部可提现佣金', 422);
        }
    }

    public function review(Request $request, PayoutRequest $payout, PayoutService $payouts, AuditService $audit)
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(['approved', 'rejected', 'paid'])],
            'external_trade_no' => ['nullable', 'string', 'max:128'], 'remark' => ['nullable', 'string', 'max:500'],
        ]);
        if ($data['action'] === 'paid' && empty($data['external_trade_no'])) {
            return ApiResponse::error('REQUEST_INVALID', '标记已打款时必须填写交易号', 422);
        }
        $before = $payout->toArray();
        try {
            $reviewed = $payouts->review($payout, $request->user(), $data['action'], $data['external_trade_no'] ?? null, $data['remark'] ?? null);
        } catch (\RuntimeException $exception) {
            return ApiResponse::error($exception->getMessage(), '提现状态或交易号不允许当前操作', 422);
        }
        $audit->record('commission.payout.'.$data['action'], 'payout_request', $reviewed, $before, $data['remark'] ?? null);
        return ApiResponse::success($reviewed);
    }
}
