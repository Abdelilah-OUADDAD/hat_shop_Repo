<?php

namespace App\Support;

final class InvalidStatusTransitionException extends BusinessRuleViolation
{
    public function __construct(string $entity, string $from, string $to)
    {
        parent::__construct("{$entity}: transition {$from} -> {$to} is not allowed");
    }

    public function userMessageKey(): string
    {
        return 'shop.errors.invalid_status_transition';
    }
}
