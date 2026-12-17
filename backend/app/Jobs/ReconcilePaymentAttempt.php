<?php

namespace App\Jobs;

use App\Models\PaymentAttempt;
use App\Services\Payments\PaymentReconciliationService;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ReconcilePaymentAttempt implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 60;

    public int $uniqueFor = 120;

    public function __construct(public readonly int $paymentAttemptId)
    {
    }

    public function uniqueId(): string
    {
        return (string) $this->paymentAttemptId;
    }

    public function handle(PaymentReconciliationService $reconciliation): void
    {
        $attempt = PaymentAttempt::query()->find($this->paymentAttemptId);
        if ($attempt) {
            $reconciliation->reconcile($attempt);
        }
    }
}
