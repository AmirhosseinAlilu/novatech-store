<?php

namespace App\Services\Integrations;

use App\Support\Security\CidrMatcher;
use InvalidArgumentException;

final class WebhookUrlGuard
{
    private const FORBIDDEN_IPV4_RANGES = [
        '0.0.0.0/8',
        '10.0.0.0/8',
        '100.64.0.0/10',
        '127.0.0.0/8',
        '169.254.0.0/16',
        '172.16.0.0/12',
        '192.168.0.0/16',
        '224.0.0.0/4',
        '240.0.0.0/4',
    ];

    private const FORBIDDEN_IPV6_RANGES = [
        '::1/128',
        'fc00::/7',
        'fe80::/10',
        'ff00::/8',
        '::ffff:0:0/96',
    ];

    /**
     * @var (callable(string): list<string>)|null
     */
    private static $customResolver = null;

    /**
     * Set a custom DNS resolver (for testing DNS rebinding or mocking host resolution).
     *
     * @param (callable(string): list<string>)|null $resolver
     */
    public static function setResolver(?callable $resolver): void
    {
        self::$customResolver = $resolver;
    }

    /**
     * Validate an outbound webhook URL against SSRF attack vectors.
     *
     * @return array{valid: bool, resolved_ip: ?string, port: int, host: string, error: ?string}
     */
    public static function validate(string $url): array
    {
        $parts = parse_url($url);
        if (! $parts || empty($parts['host'])) {
            return ['valid' => false, 'resolved_ip' => null, 'port' => 0, 'host' => '', 'error' => 'Invalid URL structure.'];
        }

        $scheme = strtolower($parts['scheme'] ?? '');
        $host = $parts['host'];
        $port = $parts['port'] ?? ($scheme === 'https' ? 443 : 80);

        // Disallow userinfo (e.g. https://user:pass@example.com)
        if (isset($parts['user']) || isset($parts['pass'])) {
            return ['valid' => false, 'resolved_ip' => null, 'port' => $port, 'host' => $host, 'error' => 'Userinfo is not allowed in webhook URLs.'];
        }

        // Scheme validation
        $allowedPrivateHosts = (array) config('integrations.webhooks.allowed_private_hosts', []);
        $isPrivateAllowed = (! app()->environment('production')) && in_array($host, $allowedPrivateHosts, true);

        if ($scheme !== 'https') {
            if (! ($scheme === 'http' && $isPrivateAllowed)) {
                return ['valid' => false, 'resolved_ip' => null, 'port' => $port, 'host' => $host, 'error' => 'Webhook URL must use HTTPS scheme.'];
            }
        }

        // Check if host is direct decimal/octal/hex integer representation
        if (self::isObfuscatedIp($host)) {
            return ['valid' => false, 'resolved_ip' => null, 'port' => $port, 'host' => $host, 'error' => 'Obfuscated or non-standard IP formats are forbidden.'];
        }

        // Resolve DNS A and AAAA records
        $resolvedIps = self::resolveHost($host);
        if (empty($resolvedIps)) {
            return ['valid' => false, 'resolved_ip' => null, 'port' => $port, 'host' => $host, 'error' => "Host '{$host}' could not be resolved."];
        }

        $pinnedIp = $resolvedIps[0];

        // If host is explicitly in allowed_private_hosts during dev/testing, permit
        if ($isPrivateAllowed) {
            return ['valid' => true, 'resolved_ip' => $pinnedIp, 'port' => $port, 'host' => $host, 'error' => null];
        }

        // Verify every resolved IP against forbidden ranges
        foreach ($resolvedIps as $ip) {
            if (self::isForbiddenIp($ip)) {
                return ['valid' => false, 'resolved_ip' => null, 'port' => $port, 'host' => $host, 'error' => "Resolved IP address '{$ip}' falls within a forbidden or private network range."];
            }
        }

        return [
            'valid' => true,
            'resolved_ip' => $pinnedIp,
            'port' => $port,
            'host' => $host,
            'error' => null,
        ];
    }

    public static function isForbiddenIp(string $ip): bool
    {
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            return CidrMatcher::match($ip, self::FORBIDDEN_IPV4_RANGES);
        }

        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
            return CidrMatcher::match($ip, self::FORBIDDEN_IPV6_RANGES);
        }

        return true;
    }

    public static function isObfuscatedIp(string $host): bool
    {
        // Pure decimal integer (e.g. 2130706433 = 127.0.0.1)
        if (preg_match('/^\d+$/', $host)) {
            return true;
        }

        // Hexadecimal representation (e.g. 0x7f.1)
        if (preg_match('/^0x/i', $host) || str_contains($host, '.0x')) {
            return true;
        }

        // Octal with leading zero in dot components (e.g. 0177.0.0.1)
        if (preg_match('/(^|\.)0\d+/', $host)) {
            return true;
        }

        return false;
    }

    /**
     * @return list<string>
     */
    private static function resolveHost(string $host): array
    {
        if (self::$customResolver !== null) {
            return (self::$customResolver)($host);
        }

        // Direct IP address
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return [$host];
        }

        $ips = [];

        // IPv4 resolution
        $ipv4List = gethostbynamel($host);
        if ($ipv4List !== false) {
            $ips = array_merge($ips, $ipv4List);
        }

        // IPv6 resolution
        if (function_exists('dns_get_record')) {
            $records = @dns_get_record($host, DNS_AAAA);
            if ($records !== false) {
                foreach ($records as $r) {
                    if (! empty($r['ipv6'])) {
                        $ips[] = $r['ipv6'];
                    }
                }
            }
        }

        return array_values(array_unique($ips));
    }
}
