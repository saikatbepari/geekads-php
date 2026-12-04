<?php

declare(strict_types=1);

namespace GeekAds\Resources;

use GeekAds\Exceptions\ApiException;
use GeekAds\Transport;

/**
 * WhatsApp one-time codes. GeekAds generates, sends and checks the code; you never store it.
 *
 *   $otp = $geekads->otp()->send('919876543210', 'login_otp');
 *   if ($geekads->otp()->verify($otp['otp_id'], $codeTheUserTyped)) { ... }
 */
final class Otp
{
    /** @internal */
    public function __construct(private readonly Transport $transport) {}

    /**
     * @param  string  $template  an approved AUTHENTICATION template with a "copy code" button
     * @return array{otp_id: string, to: string, expires_at: string, message_id: int}
     */
    public function send(string $to, string $template, string $language = 'en_US', int $length = 6, int $ttlMinutes = 10): array
    {
        /** @var array{otp_id: string, to: string, expires_at: string, message_id: int} */
        return $this->transport->request('POST', 'otp/send', [
            'to' => $to,
            'template' => $template,
            'language' => $language,
            'length' => $length,
            'ttl_minutes' => $ttlMinutes,
        ])['data'];
    }

    /**
     * True when the code is right. False for a wrong or expired code.
     * Throws RateLimitException after too many wrong attempts (ask the user to request a new code).
     */
    public function verify(string $otpId, string $code): bool
    {
        return $this->check(['otp_id' => $otpId, 'code' => $code]);
    }

    /** Checks the latest code sent to this number. */
    public function verifyForNumber(string $to, string $code): bool
    {
        return $this->check(['to' => $to, 'code' => $code]);
    }

    /** @param  array<string, string>  $payload */
    private function check(array $payload): bool
    {
        try {
            return (bool) ($this->transport->request('POST', 'otp/verify', $payload)['data']['verified'] ?? false);
        } catch (ApiException $e) {
            if (in_array($e->errorCode, ['otp_invalid', 'otp_expired'], true)) {
                return false;
            }

            throw $e;
        }
    }
}
