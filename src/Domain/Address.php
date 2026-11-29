<?php
declare(strict_types=1);

namespace SaigonBite\Domain;

final class Address
{
    public function __construct(
        public ?int $addressId = null,
        public ?int $customerId = null,
        public string $recipient = '',
        public string $addressType = 'HOME',
        public string $street = '',
        public string $city = 'Ho Chi Minh City',
        public mixed $latitude = null,
        public mixed $longitude = null,
        public string $status = 'ACTIVE'
    ) {
    }

    public function validate(): array
    {
        $errors = [];
        if (trim($this->recipient) === '') {
            $errors[] = 'recipient is required';
        }
        if (trim($this->street) === '') {
            $errors[] = 'street is required';
        }
        if (!in_array($this->addressType, ['HOME', 'OFFICE', 'HOTEL'], true)) {
            $errors[] = 'address type must be HOME, OFFICE or HOTEL';
        }
        if (!is_numeric($this->latitude) || !is_numeric($this->longitude)) {
            $errors[] = 'coordinates are required';
        } elseif (abs((float) $this->latitude) > 90 || abs((float) $this->longitude) > 180) {
            $errors[] = 'coordinates are out of range';
        }
        return $errors;
    }
}
