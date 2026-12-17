<?php

namespace App\Support;

final class StoragePrefix
{
    public static function isSafe(string $prefix): bool
    {
        $prefix = trim($prefix, '/');
        if ($prefix === '') {
            return true;
        }

        return preg_match('/[\x00-\x1F\x7F\\\\]/', $prefix) !== 1
            && preg_match('#(^|/)\.\.?(/|$)#', $prefix) !== 1;
    }
}
