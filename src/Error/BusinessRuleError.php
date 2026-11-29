<?php
declare(strict_types=1);

namespace SaigonBite\Error;

/** A rule of the use case was violated; the controller turns it into a failed Result. */
class BusinessRuleError extends \RuntimeException
{
}
