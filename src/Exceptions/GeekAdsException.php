<?php

declare(strict_types=1);

namespace GeekAds\Exceptions;

use RuntimeException;

/** Base class for every error the SDK throws. Catch this to handle them all. */
class GeekAdsException extends RuntimeException {}
