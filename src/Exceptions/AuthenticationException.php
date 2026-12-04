<?php

declare(strict_types=1);

namespace GeekAds\Exceptions;

/** Missing, wrong or revoked API key (or partner credentials). */
class AuthenticationException extends ApiException {}
