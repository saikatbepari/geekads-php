<?php

declare(strict_types=1);

namespace GeekAds;

use GeekAds\Exceptions\InvalidSignatureException;

/**
 * Verifies an incoming GeekAds webhook and returns the event.
 *
 *   $event = Webhook::verify(file_get_contents('php://input'), $_SERVER['HTTP_X_GEEKADS_SIGNATURE'] ?? '', $secret);
 *   if ($event['event'] === 'message.received') { ... $event['data']['from'], $event['data']['body'] ... }
 */
final class Webhook
{
    /**
     * @param  string  $payload  the raw request body, exactly as received
     * @return array{id: string, event: string, created_at: string, data: array<string, mixed>}
     *
     * @throws InvalidSignatureException
     */
    public static function verify(string $payload, string $signatureHeader, string $secret, int $toleranceSeconds = 300, ?int $now = null): array
    {
        $parts = [];
        foreach (explode(',', $signatureHeader) as $part) {
            [$key, $value] = array_pad(explode('=', trim($part), 2), 2, '');
            $parts[$key] = $value;
        }

        $timestamp = isset($parts['t']) && ctype_digit($parts['t']) ? (int) $parts['t'] : 0;

        if ($secret === '' || $timestamp === 0 || ! isset($parts['v1'])) {
            throw new InvalidSignatureException('Missing or malformed X-GeekAds-Signature header.');
        }

        if (abs(($now ?? time()) - $timestamp) > $toleranceSeconds) {
            throw new InvalidSignatureException('Webhook timestamp is too old (possible replay).');
        }

        if (! hash_equals(hash_hmac('sha256', $timestamp.'.'.$payload, $secret), $parts['v1'])) {
            throw new InvalidSignatureException('Webhook signature does not match.');
        }

        $event = json_decode($payload, true);

        if (! is_array($event) || ! isset($event['event'], $event['data'])) {
            throw new InvalidSignatureException('Webhook body is not a GeekAds event.');
        }

        /** @var array{id: string, event: string, created_at: string, data: array<string, mixed>} */
        return $event;
    }
}
