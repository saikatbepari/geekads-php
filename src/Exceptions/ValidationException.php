<?php

declare(strict_types=1);

namespace GeekAds\Exceptions;

/** The request was malformed. `fields()` maps each field to its error messages. */
class ValidationException extends ApiException
{
    /** @return array<string, list<string>> */
    public function fields(): array
    {
        $fields = $this->details['fields'] ?? [];

        return is_array($fields) ? $fields : [];
    }
}
