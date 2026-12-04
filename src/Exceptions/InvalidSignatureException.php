<?php

declare(strict_types=1);

namespace GeekAds\Exceptions;

/** A webhook delivery whose signature or timestamp does not check out. Reject it (HTTP 400). */
class InvalidSignatureException extends GeekAdsException {}
