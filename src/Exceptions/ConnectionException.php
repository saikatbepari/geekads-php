<?php

declare(strict_types=1);

namespace GeekAds\Exceptions;

/** GeekAds could not be reached (DNS, timeout, TLS). Safe to retry with the same idempotency key. */
class ConnectionException extends GeekAdsException {}
