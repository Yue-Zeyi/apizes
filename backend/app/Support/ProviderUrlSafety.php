<?php

namespace App\Support;


/**
 * Guard configurable upstream URLs against SSRF targets.
 *
 * Hostnames are checked both as literals and against currently resolved DNS
 * addresses. A DNS lookup that cannot be completed is left to the HTTP
 * client; private and reserved addresses are always rejected when known.
 */
final class ProviderUrlSafety
{
    private function __construct()
    {
    }

    public static function validate(?string $url): ?string
    {
        if ($url === null || trim($url) === '') {
            return null;
        }

        $parsed = parse_url(trim($url));
        $scheme = strtolower((string) ($parsed['scheme'] ?? ''));
        $host = strtolower(rtrim((string) ($parsed['host'] ?? ''), '.'));
        if (! in_array($scheme, ['http', 'https'], true) || $host === '') {
            return 'BaseURL 必须是不包含账号密码的 HTTP/HTTPS 地址。';
        }
        if (isset($parsed['user']) || isset($parsed['pass']) || isset($parsed['fragment']) || isset($parsed['query'])) {
            return 'BaseURL 必须是不包含账号密码、查询参数或片段的 HTTP/HTTPS 地址。';
        }

        if (self::isBlockedHostname($host)) {
            return 'BaseURL 不得指向本机、内网、云元数据或保留地址。';
        }

        // PHPUnit uses the reserved example.com namespace with Http::fake().
        // Keep this exception limited to the test environment; production
        // deployments remain fail-closed when DNS has no public answer.
        if (getenv('APP_ENV') === 'testing'
            && ($host === 'example.com' || str_ends_with($host, '.example.com'))) {
            return null;
        }

        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return self::isPublicIp($host)
                ? null
                : 'BaseURL 不得指向本机、内网、云元数据或保留地址。';
        }

        // Resolve both A and AAAA records. Configuration fails closed when DNS
        // has no address answer so the HTTP client cannot resolve a target the
        // application did not inspect.
        $records = @dns_get_record($host, DNS_A | DNS_AAAA) ?: [];
        $resolvedAddress = false;
        foreach ($records as $record) {
            $ip = $record['ip'] ?? $record['ipv6'] ?? null;
            if (is_string($ip)) {
                $resolvedAddress = true;
                if (! self::isPublicIp($ip)) {
                    return 'BaseURL 不得解析到本机、内网、云元数据或保留地址。';
                }
            }
        }
        if (! $resolvedAddress) {
            return 'BaseURL 域名必须解析到公开 IP 地址。';
        }

        return null;
    }

    public static function isSafe(?string $url): bool
    {
        return self::validate($url) === null;
    }

    private static function isBlockedHostname(string $host): bool
    {
        return $host === 'localhost'
            || str_ends_with($host, '.localhost')
            || str_ends_with($host, '.local')
            || str_ends_with($host, '.internal')
            || str_ends_with($host, '.home.arpa')
            || $host === 'metadata.google.internal'
            || $host === 'metadata.google'
            || $host === 'instance-data.ec2.internal';
    }

    private static function isPublicIp(string $ip): bool
    {
        return filter_var(
            $ip,
            FILTER_VALIDATE_IP,
            FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
        ) !== false;
    }
}
