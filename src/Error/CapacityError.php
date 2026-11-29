<?php
declare(strict_types=1);

namespace SaigonBite\Error;

final class CapacityError extends BusinessRuleError
{
    public function __construct(string $message, public array $alternatives = [])
    {
        parent::__construct($message);
    }
}
