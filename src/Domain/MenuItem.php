<?php
declare(strict_types=1);

namespace SaigonBite\Domain;

final class MenuItem
{
    /** Upper bound of a menu price in VND (the column is DECIMAL(12,2); a larger value is a typing error). */
    public const MAX_PRICE = 10000000;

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
        } elseif (mb_strlen($this->name) > 150) {
            $errors[] = 'name can have at most 150 characters';
        }
        if (!is_numeric($this->price)) {
            $errors[] = 'price must be a number';
        } elseif ((float) $this->price <= 0) {
            $errors[] = 'price must be greater than 0';
        } elseif ((float) $this->price > self::MAX_PRICE) {
            $errors[] = 'price must not exceed ' . number_format(self::MAX_PRICE, 0) . ' VND';
        }
        if (!in_array($this->status, ['ACTIVE', 'ARCHIVED'], true)) {
            $errors[] = 'status must be ACTIVE or ARCHIVED';
        }
        return $errors;
    }
}