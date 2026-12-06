<?php

namespace App\Support;

use RuntimeException;

/**
 * Base class for expected business-rule failures (not bugs). Carries a translation key that is safe to
 * show to customers; technical details stay in $message for logs.
 */
abstract class BusinessRuleViolation extends RuntimeException
{
    /** Translation key (defined in the lang directory) that is safe to display to the user. */
    abstract public function userMessageKey(): string;

    /** @return array<string, mixed> replacement values for the translation. */
    public function userMessageParams(): array
    {
        return [];
    }
}
