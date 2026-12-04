<?php

declare(strict_types=1);

namespace GeekAds\Exceptions;

/**
 * The API answered with an error. `$errorCode` is the stable machine code from the API
 * (e.g. "invalid_template", "no_sender", "meta_rejected"); see docs/api-v1.md.
 */
class ApiException extends GeekAdsException
{
    /**
     * @param  array<string, mixed>  $details  everything else in the error object (fields, meta_code, attempts_left, ...)
     */
    public function __construct(
        string $message,
        public readonly int $status,
        public readonly string $errorCode,
        public readonly array $details = [],
    ) {
        parent::__construct($message, $status);
    }

    /**
     * @param  array<string, mixed>  $body
     */
    public static function fromResponse(int $status, array $body): self
    {
        $error = is_array($body['error'] ?? null) ? $body['error'] : [];
        $code = (string) ($error['code'] ?? 'http_'.$status);
        $message = (string) ($error['message'] ?? "GeekAds answered HTTP {$status}.");
        unset($error['code'], $error['message']);

        return match (true) {
            $status === 401 => new AuthenticationException($message, $status, $code, $error),
            $status === 429 => new RateLimitException($message, $status, $code, $error),
            $code === 'validation_failed' => new ValidationException($message, $status, $code, $error),
            default => new self($message, $status, $code, $error),
        };
    }
}
