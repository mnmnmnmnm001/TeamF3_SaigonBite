<?php
declare(strict_types=1);

namespace SaigonBite\Domain;

final class MenuItem
{
    public function __construct(
        public ?int $itemId = null,
        public ?int $brandId = null,
        public string $name = '',
        public mixed $price = null,
        public bool $availability = true,
        public string $status = 'ACTIVE'
    ) {
    }

    public function validate(): array
    {
        $errors = [];
        if (trim($this->name) === '') {
            $errors[] = 'name is required';
        }
        if (!is_numeric($this->price)) {
            $errors[] = 'price must be a number';
        } elseif ((float) $this->price <= 0) {
            $errors[] = 'price must be greater than 0';
        }
        if (!in_array($this->status, ['ACTIVE', 'ARCHIVED'], true)) {
            $errors[] = 'status must be ACTIVE or ARCHIVED';
        }
        return $errors;
    }
}