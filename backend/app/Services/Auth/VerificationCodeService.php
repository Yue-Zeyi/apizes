<?php

namespace App\Services\Auth;

use App\Exceptions\VerificationCodeException;
use App\Exceptions\SmsException;
use App\Models\AuthVerificationCode;
use App\Notifications\VerificationCodeNotification;
use App\Services\Auth\Sms\SmsService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Throwable;

class VerificationCodeService
{
    public const PURPOSE_REGISTER = 'register';

    /**
     * Normalize and validate a verification channel.
     */
    public function normalizeChannel(?string $channel): string
    {
        $value = strtolower(trim((string) $channel));
        if (! in_array($value, ['email', 'phone'], true)) {
            throw new VerificationCodeException('VERIFICATION_CHANNEL_INVALID', '验证码渠道不正确，请选择邮箱或手机号', 422);
        }

        return $value;
    }

    /**
     * Normalize a channel target without retaining it in the verification table.
     */
    public function normalizeTarget(string $channel, ?string $target): string
    {
        $value = trim((string) $target);
        if ($channel === 'email') {
            $value = Str::lower($value);
            if (! filter_var($value, FILTER_VALIDATE_EMAIL) || mb_strlen($value) > 128) {
                throw new VerificationCodeException('VERIFICATION_TARGET_INVALID', '请输入有效的邮箱地址', 422);
            }
        } else {
            $value = preg_replace('/[\s\-()]/', '', $value) ?? $value;
            if (! preg_match('/^1[3-9]\d{9}$/', $value)) {
                throw new VerificationCodeException('VERIFICATION_TARGET_INVALID', '请输入有效的中国大陆手机号', 422);
            }
        }

        return $value;
    }

    /**
     * @return array{channel:string,target_masked:string,expires_in:int,cooldown_seconds:int}
     */
    public function send(string $channel, string $target, string $purpose, ?string $ip = null, ?SmsService $sms = null): array
    {
        $channel = $this->normalizeChannel($channel);
        $target = $this->normalizeTarget($channel, $target);
        if ($purpose !== self::PURPOSE_REGISTER) {
            throw new VerificationCodeException('VERIFICATION_PURPOSE_INVALID', '验证码用途不正确', 422);
        }

        // Validate delivery configuration before persisting a code. A code
        // must never become usable when the selected transport cannot deliver
        // it. The actual send occurs after the record is committed below so a
        // provider failure can safely invalidate that record.
        if ($channel === 'phone') {
            $sms = $sms ?? app(SmsService::class);
            if (! $sms->configured()) {
                throw new VerificationCodeException(
                    'SMS_NOT_CONFIGURED',
                    '短信验证码服务尚未配置完整，请先在系统配置中完成短信服务商设置',
                    503,
                    ['errors' => $sms->configErrors()],
                );
            }
        } else {
            $this->assertMailConfigured();
        }

        $ttl = (int) config('apizes.security.verification_code_ttl_seconds', 600);
        $cooldown = (int) config('apizes.security.verification_code_cooldown_seconds', 60);
        $targetHash = $this->targetHash($channel, $target, $purpose);
        $now = now();
        $code = (string) random_int(100000, 999999);

        /** @var AuthVerificationCode $record */
        $record = DB::transaction(function () use ($channel, $code, $cooldown, $ip, $now, $purpose, $target, $targetHash, $ttl): AuthVerificationCode {
            $latest = AuthVerificationCode::query()
                ->where('channel', $channel)
                ->where('purpose', $purpose)
                ->where('target_hash', $targetHash)
                ->orderByDesc('id')
                ->lockForUpdate()
                ->first();

            if ($latest && $latest->created_at && $latest->created_at->gt($now->copy()->subSeconds($cooldown))) {
                $retryAfter = max(1, $cooldown - $now->diffInSeconds($latest->created_at));
                throw new VerificationCodeException(
                    'VERIFICATION_CODE_COOLDOWN',
                    '验证码发送过于频繁，请稍后再试',
                    429,
                    ['retry_after' => $retryAfter]
                );
            }

            // A newly issued code invalidates all older active codes for the
            // same target and purpose. This makes replay and race behaviour
            // deterministic while keeping an audit trail.
            AuthVerificationCode::query()
                ->where('channel', $channel)
                ->where('purpose', $purpose)
                ->where('target_hash', $targetHash)
                ->whereNull('consumed_at')
                ->update(['consumed_at' => $now]);

            return AuthVerificationCode::query()->create([
                'channel' => $channel,
                'purpose' => $purpose,
                'target_hash' => $targetHash,
                'target_masked' => $this->maskTarget($channel, $target),
                'code_hash' => $this->codeHash($code),
                'attempts' => 0,
                'expires_at' => $now->copy()->addSeconds($ttl),
                'request_ip' => $ip,
            ]);
        });

        try {
            if ($channel === 'phone') {
                ($sms ?? app(SmsService::class))->sendVerificationCode($target, $code, $ttl, $purpose);
            } else {
                Notification::route('mail', $target)->notify(new VerificationCodeNotification($code, $ttl));
            }
        } catch (Throwable $exception) {
            // Never leave a code that cannot be delivered usable.
            $record->forceFill(['consumed_at' => now()])->save();
            if ($exception instanceof VerificationCodeException) {
                throw $exception;
            }
            if ($exception instanceof SmsException) {
                // Provider exceptions may carry a previous HTTP exception
                // containing credentials or request payloads. Convert them
                // to the public verification exception without reporting the
                // nested exception or exposing unsafe details.
                $details = [];
                if (isset($exception->details['errors']) && is_array($exception->details['errors'])) {
                    $details['errors'] = $exception->details['errors'];
                }
                throw new VerificationCodeException(
                    $exception->errorCode,
                    $exception->getMessage(),
                    $exception->status,
                    $details,
                );
            }
            report($exception);
            $message = $channel === 'phone' ? '验证码短信发送失败，请稍后重试' : '验证码邮件发送失败，请稍后重试';
            throw new VerificationCodeException('VERIFICATION_DELIVERY_FAILED', $message, 503);
        }

        return [
            'channel' => $channel,
            'target_masked' => $record->target_masked,
            'expires_in' => max(1, $ttl),
            // `cooldown` is the compact field used by the web registration
            // form; retain `cooldown_seconds` for API clients that prefer an
            // explicit unit in the field name.
            'cooldown' => max(1, $cooldown),
            'cooldown_seconds' => max(1, $cooldown),
        ];
    }

    /**
     * Consume the newest usable code exactly once.
     */
    public function consume(string $channel, string $target, string $purpose, string $code): void
    {
        $channel = $this->normalizeChannel($channel);
        $target = $this->normalizeTarget($channel, $target);
        if ($purpose !== self::PURPOSE_REGISTER) {
            throw new VerificationCodeException('VERIFICATION_PURPOSE_INVALID', '验证码用途不正确', 422);
        }
        if (! preg_match('/^\d{6}$/', trim($code))) {
            throw new VerificationCodeException('VERIFICATION_CODE_INVALID', '验证码不正确或已过期', 422);
        }

        $targetHash = $this->targetHash($channel, $target, $purpose);
        $maxAttempts = (int) config('apizes.security.verification_code_max_attempts', 5);
        $result = DB::transaction(function () use ($channel, $code, $maxAttempts, $purpose, $targetHash): bool {
            $record = AuthVerificationCode::query()
                ->where('channel', $channel)
                ->where('purpose', $purpose)
                ->where('target_hash', $targetHash)
                ->whereNull('consumed_at')
                ->orderByDesc('id')
                ->lockForUpdate()
                ->first();

            if (! $record || ! $record->expires_at || $record->expires_at->lte(now())) {
                return false;
            }

            if (! hash_equals($record->code_hash, $this->codeHash(trim($code)))) {
                $record->attempts = (int) $record->attempts + 1;
                if ($record->attempts >= $maxAttempts) {
                    $record->consumed_at = now();
                }
                $record->save();
                return false;
            }

            $record->consumed_at = now();
            $record->save();
            return true;
        });

        if (! $result) {
            throw new VerificationCodeException('VERIFICATION_CODE_INVALID', '验证码不正确或已过期', 422);
        }
    }

    public function targetHash(string $channel, string $target, string $purpose): string
    {
        $key = (string) config('app.key', 'apizes-verification-key');
        return hash_hmac('sha256', $channel.'|'.$purpose.'|'.$target, $key);
    }

    public function codeHash(string $code): string
    {
        $key = (string) config('app.key', 'apizes-verification-key');
        return hash_hmac('sha256', $code, $key);
    }

    public function maskTarget(string $channel, string $target): string
    {
        if ($channel === 'email') {
            [$local, $domain] = array_pad(explode('@', $target, 2), 2, '');
            $visible = mb_substr($local, 0, 1);
            return $visible.'***@'.$domain;
        }

        return mb_substr($target, 0, 3).'****'.mb_substr($target, -4);
    }

    private function assertMailConfigured(): void
    {
        $mailer = strtolower((string) config('mail.default', 'log'));
        $testing = (string) config('app.env', 'production') === 'testing';
        $nonDeliveryAllowed = (bool) config('apizes.security.allow_non_delivery_mail', false);
        if (in_array($mailer, ['log', 'array'], true) && ! $testing && ! $nonDeliveryAllowed) {
            throw new VerificationCodeException('MAIL_NOT_CONFIGURED', '邮件服务尚未配置，请先配置 SMTP 发件服务', 503);
        }
        if ($mailer === 'smtp') {
            $host = trim((string) config('mail.mailers.smtp.host', ''));
            $port = (int) config('mail.mailers.smtp.port', 0);
            $from = trim((string) config('mail.from.address', ''));
            if ($host === '' || $port < 1 || $from === '' || ! filter_var($from, FILTER_VALIDATE_EMAIL)) {
                throw new VerificationCodeException('MAIL_NOT_CONFIGURED', '邮件服务尚未配置完整，请检查 SMTP 主机、端口和发件邮箱', 503);
            }
        }
    }
}
