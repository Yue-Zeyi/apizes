<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class StrongPassword implements ValidationRule
{
    /**
     * @param  array<int, string|null>  $accountIdentifiers
     */
    public function __construct(private readonly array $accountIdentifiers = [])
    {
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value)) {
            $fail('密码格式不正确。');

            return;
        }

        $minimum = max(12, (int) config('apizes.security.password.min_length', 12));
        $maximum = max($minimum, (int) config('apizes.security.password.max_length', 128));
        $valid = mb_strlen($value) >= $minimum
            && mb_strlen($value) <= $maximum
            && preg_match('/[a-z]/', $value) === 1
            && preg_match('/[A-Z]/', $value) === 1
            && preg_match('/[0-9]/', $value) === 1
            && preg_match('/[^A-Za-z0-9\s]/', $value) === 1
            && preg_match('/\s/u', $value) !== 1;

        if (! $valid) {
            $fail("密码必须为 {$minimum} 至 {$maximum} 位，并同时包含大写字母、小写字母、数字和符号，且不能包含空格。");

            return;
        }

        $normalizedPassword = mb_strtolower($value);
        foreach ($this->normalizedIdentifiers() as $identifier) {
            if (mb_strpos($normalizedPassword, $identifier) !== false) {
                $fail('密码不能包含用户名、邮箱、手机号等账户标识。');

                return;
            }
        }
    }

    /** @return array<int, string> */
    private function normalizedIdentifiers(): array
    {
        $identifiers = [];
        foreach ($this->accountIdentifiers as $identifier) {
            if (! is_string($identifier)) {
                continue;
            }
            $normalized = mb_strtolower(trim($identifier));
            if (mb_strlen($normalized) >= 3) {
                $identifiers[] = $normalized;
            }
            if (str_contains($normalized, '@')) {
                $localPart = strstr($normalized, '@', true);
                if (is_string($localPart) && mb_strlen($localPart) >= 3) {
                    $identifiers[] = $localPart;
                }
            }
        }

        return array_values(array_unique($identifiers));
    }
}
