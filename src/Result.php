<?php
declare(strict_types=1);

namespace SaigonBite;

/** What a controller returns to its view (the "Result" of the design class diagrams). */
final class Result
{
    public function __construct(
        public bool $ok,
        public string $message = '',
        public array $data = [],
        public array $errors = []
    ) {
    }
}
