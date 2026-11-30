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
        } elseif (mb_strlen($this->recipient) > 255) {
            $errors[] = 'recipient can have at most 255 characters';
        }
        if (trim($this->street) === '') {
            $errors[] = 'street is required';
        } elseif (mb_strlen($this->street) > 255) {
            $errors[] = 'street can have at most 255 characters';
        }
        if (mb_strlen($this->city) > 255) {
            $errors[] = 'city can have at most 255 characters';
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
