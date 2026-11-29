<?php
declare(strict_types=1);

namespace SaigonBite\Error;

final class ValidationError extends BusinessRuleError
{
    /** @param string[] $errors */
    public function __construct(public array $errors)
    {
        parent::__construct(implode('; ', $errors));
    }
}
