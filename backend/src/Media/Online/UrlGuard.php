<?php

declare(strict_types=1);

namespace App\Media\Online;

use InvalidArgumentException;

/**
 * Blocks SSRF attempts when MCast has to download audio from a URL.
 *
 * Rules: http(s) only, no credentials in the URL, hostname must not resolve to
 * a private/reserved address and an optional host allowlist can be enforced.
 */
final readonly class UrlGuard
{
    private const array BLOCKED_HOST_SUFFIXES = [
        'localhost',
        'local',
        'internal',
        'lan',
        'home.arpa',
        'metadata.google.internal',
    ];

    /**
     * @param list<string> $allowHostSuffixes
     * @param null|callable(string):list<string> $resolver
     */
    public function assertSafe(
        string $url,
        array $allowHostSuffixes = [],
        ?callable $resolver = null
    ): string {
        $url = trim($url);

        if ('' === $url || strlen($url) > 2048) {
            throw new InvalidArgumentException('invalid_url');
        }

        $parts = parse_url($url);
        if (!is_array($parts) || !isset($parts['scheme'], $parts['host'])) {
            throw new InvalidArgumentException('invalid_url');
        }

        $scheme = strtolower((string)$parts['scheme']);
        if (!in_array($scheme, ['http', 'https'], true)) {
            throw new InvalidArgumentException('invalid_scheme');
        }

        if (isset($parts['user']) || isset($parts['pass'])) {
            throw new InvalidArgumentException('invalid_credentials');
        }

        $host = strtolower(rtrim((string)$parts['host'], '.'));
        if (str_starts_with($host, '[') && str_ends_with($host, ']')) {
            $host = substr($host, 1, -1);
        }
        $this->assertHostName($host);
        $this->assertAllowlist($host, $allowHostSuffixes);

        foreach ($this->resolve($host, $resolver) as $ip) {
            $this->assertPublicIp($ip);
        }

        $isIpv6 = false !== filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6);
        $rebuilt = $scheme . '://' . ($isIpv6 ? '[' . $host . ']' : $host);
        if (isset($parts['port']) && is_int($parts['port'])) {
            $rebuilt .= ':' . $parts['port'];
        }

        $rebuilt .= $parts['path'] ?? '/';
        if (isset($parts['query'])) {
            $rebuilt .= '?' . $parts['query'];
        }

        return $rebuilt;
    }

    /**
     * Resolve a hostname and validate every address, so the caller can pin the
     * connection to these IPs (CURLOPT_RESOLVE) and close the DNS-rebinding gap.
     *
     * @return list<string>
     */
    public function resolveValidatedIps(string $host): array
    {
        $ips = $this->resolve($host, null);

        foreach ($ips as $ip) {
            $this->assertPublicIp($ip);
        }

        return $ips;
    }

    private function assertHostName(string $host): void
    {
        if ('' === $host || strlen($host) > 253) {
            throw new InvalidArgumentException('invalid_host');
        }

        if (1 === preg_match('/[\s\/\\\\]/', $host) || str_contains($host, '..')) {
            throw new InvalidArgumentException('invalid_host');
        }

        foreach (self::BLOCKED_HOST_SUFFIXES as $suffix) {
            if ($host === $suffix || str_ends_with($host, '.' . $suffix)) {
                throw new InvalidArgumentException('blocked_host');
            }
        }
    }

    /**
     * @param list<string> $allowHostSuffixes
     */
    private function assertAllowlist(string $host, array $allowHostSuffixes): void
    {
        if ([] === $allowHostSuffixes) {
            return;
        }

        foreach ($allowHostSuffixes as $suffix) {
            $suffix = strtolower($suffix);
            if ($host === $suffix || str_ends_with($host, '.' . $suffix)) {
                return;
            }
        }

        throw new InvalidArgumentException('host_not_allowed');
    }

    /**
     * @param null|callable(string):list<string> $resolver
     *
     * @return list<string>
     */
    private function resolve(string $host, ?callable $resolver): array
    {
        if (false !== filter_var($host, FILTER_VALIDATE_IP)) {
            return [$host];
        }

        if (null !== $resolver) {
            $ips = array_values(array_filter(
                $resolver($host),
                static fn(mixed $ip): bool => is_string($ip) && false !== filter_var($ip, FILTER_VALIDATE_IP)
            ));

            if ([] === $ips) {
                throw new InvalidArgumentException('unresolved_host');
            }

            return $ips;
        }

        $ips = [];

        $v4 = gethostbynamel($host);
        if (is_array($v4)) {
            $ips = $v4;
        }

        if ([] === $ips) {
            $v6 = @dns_get_record($host, DNS_AAAA);
            if (is_array($v6)) {
                foreach ($v6 as $record) {
                    if (is_array($record) && is_string($record['ipv6'] ?? null)) {
                        $ips[] = $record['ipv6'];
                    }
                }
            }
        }

        if ([] === $ips) {
            throw new InvalidArgumentException('unresolved_host');
        }

        return $ips;
    }

    private function assertPublicIp(string $ip): void
    {
        // IPv4-mapped IPv6 (::ffff:127.0.0.1) must be checked as IPv4.
        if (str_starts_with(strtolower($ip), '::ffff:')) {
            $ip = substr($ip, 7);
        }

        if (in_array($ip, ['0.0.0.0', '::', '::1'], true)) {
            throw new InvalidArgumentException('blocked_ip');
        }

        if (false === filter_var(
            $ip,
            FILTER_VALIDATE_IP,
            FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
        )) {
            throw new InvalidArgumentException('blocked_ip');
        }

        // CGNAT (100.64.0.0/10) and benchmarking (198.18.0.0/15) are not covered
        // by FILTER_FLAG_NO_RES_RANGE on every PHP build.
        if (false !== ($packed = inet_pton($ip))) {
            if (4 === strlen($packed)) {
                $first = ord($packed[0]);
                $second = ord($packed[1]);

                if (100 === $first && $second >= 64 && $second <= 127) {
                    throw new InvalidArgumentException('blocked_ip');
                }

                if (198 === $first && $second >= 18 && $second <= 19) {
                    throw new InvalidArgumentException('blocked_ip');
                }
            }
        }
    }
}
