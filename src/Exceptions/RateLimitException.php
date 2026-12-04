<?php

declare(strict_types=1);

namespace GeekAds\Exceptions;

/** Too many requests, OTP sends or verification attempts. The SDK already retried API rate limits. */
class RateLimitException extends ApiException {}
