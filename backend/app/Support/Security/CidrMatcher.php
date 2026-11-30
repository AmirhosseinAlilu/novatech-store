<?php

namespace App\Support\Security;

final class CidrMatcher
{
    /**
     * Check if a given client IP matches any entry in the allowlist.
     * Entries can be individual IPs ('192.168.1.1', '::1') or CIDR ranges ('192.168.1.0/24', '2001:db8::/32').
     *
     * @param  string  $clientIp
     * @param  list<string>|array<string>  $allowlist
     */
    public static function match(string $clientIp, array $allowlist): bool
    {
        if (empty($allowlist)) {
            return true;
        }

        $clientIp = trim($clientIp);
        if ($clientIp === '') {
            return false;
        }

        foreach ($allowlist as $entry) {
            $entry = trim((string) $entry);
            if ($entry === '') {
                continue;
            }

            if (self::matchesEntry($clientIp, $entry)) {
                return true;
            }
        }

        return false;
    }

    private static function matchesEntry(string $ip, string $range): bool
    {
        if ($ip === $range) {
            return true;
        }

        if (! str_contains($range, '/')) {
            return $ip === $range;
        }

        [$subnet, $mask] = explode('/', $range, 2);
        $mask = (int) $mask;

        // Determine if IPv4 or IPv6
        $isClientIpv6 = filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false;
        $isSubnetIpv6 = filter_var($subnet, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false;

        if ($isClientIpv6 !== $isSubnetIpv6) {
            return false;
        }

        if (! $isClientIpv6) {
            // IPv4
            if ($mask < 0 || $mask > 32) {
                return false;
            }

            $ipLong = ip2long($ip);
            $subnetLong = ip2long($subnet);

            if ($ipLong === false || $subnetLong === false) {
                return false;
            }

            if ($mask === 0) {
                return true;
            }

            $netmask = ~((1 << (32 - $mask)) - 1);

            return ($ipLong & $netmask) === ($subnetLong & $netmask);
        }

        // IPv6
        if ($mask < 0 || $mask > 128) {
            return false;
        }

        $ipBin = inet_pton($ip);
        $subnetBin = inet_pton($subnet);

        if ($ipBin === false || $subnetBin === false) {
            return false;
        }

        $bytes = (int) floor($mask / 8);
        $bits = $mask % 8;

        if ($bytes > 0 && substr($ipBin, 0, $bytes) !== substr($subnetBin, 0, $bytes)) {
            return false;
        }

        if ($bits > 0) {
            $ipChar = ord($ipBin[$bytes]);
            $subnetChar = ord($subnetBin[$bytes]);
            $maskByte = ~(0xFF >> $bits) & 0xFF;

            if (($ipChar & $maskByte) !== ($subnetChar & $maskByte)) {
                return false;
            }
        }

        return true;
    }
}
