<?php

declare(strict_types=1);

namespace GeekAds\Partner;

/**
 * Partner request signature (same canonical form as the 3Geeks Paygate):
 *   METHOD \n PATH_WITH_QUERY \n TIMESTAMP \n NONCE \n hex(sha256(raw body)), signed "sha256=" . HMAC-SHA256.
 * PATH is relative to /api/partner.
 */
final class Signature
{
    public static function canonical(string $method, string $path, string $timestamp, string $nonce, string $rawBody): string
    {
        return implode("\n", [strtoupper($method), $path, $timestamp, $nonce, hash('sha256', $rawBody)]);
    }

    public static function sign(string $canonical, string $secret): string
    {
        return 'sha256='.hash_hmac('sha256', $canonical, $secret);
    }
}
