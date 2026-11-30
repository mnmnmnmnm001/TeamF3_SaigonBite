<?php
declare(strict_types=1);

namespace SaigonBite\Domain;

use SaigonBite\Error\BusinessRuleError;

/** Customer with its 2 kinds, LOCAL (phone) and TOURIST (email + passport) - author 524k0012. */
final class Customer
{
    public function __construct(
        public ?int $customerId = null,
        public string $customerType = 'LOCAL',
        public string $fullName = '',
        public ?string $phone = null,
        public ?string $email = null,
        public ?string $passportRef = null,
        public string $status = 'ACTIVE'
    ) {
    }

    /** Mandatory fields per customer type (FR1, FR2). Returns the list of errors. */
    public function validateRegistration(?string $password): array
    {
        $errors = [];
        if (!in_array($this->customerType, ['LOCAL', 'TOURIST'], true)) {
            $errors[] = 'customer type must be LOCAL or TOURIST';
        }
        if (trim($this->fullName) === '') {
            $errors[] = 'name is required';
        } elseif (mb_strlen($this->fullName) > 150) {
            $errors[] = 'name can have at most 150 characters';
        }
        if ($password === null || strlen($password) < 8) {
            $errors[] = 'password must have at least 8 characters';
        } elseif (strlen($password) > 72) {
            $errors[] = 'password can have at most 72 characters';      // bcrypt ignores everything after 72 bytes
        }
        if ($this->customerType === 'LOCAL') {
            if ($this->phone === null || !preg_match('/^(0|\+84)[35789]\d{8}$/', $this->phone)) {
                $errors[] = 'a Vietnamese mobile number is required';
            }
        } elseif ($this->customerType === 'TOURIST') {
            if ($this->email === null || !filter_var($this->email, FILTER_VALIDATE_EMAIL)) {
                $errors[] = 'a valid email address is required';
            }
            if ($this->passportRef === null) {
                $errors[] = 'passport details are required';
            } elseif (mb_strlen($this->passportRef) > 80) {
                $errors[] = 'passport number can have at most 80 characters';
            }
            // a tourist does not need a phone number; if one is given it must look like one (any country)
            if ($this->phone !== null && !preg_match('/^\+?\d{7,15}$/', $this->phone)) {
                $errors[] = 'the phone number is not valid (digits only, optional + prefix)';
            }
        }
        if ($this->email !== null && !filter_var($this->email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'email address is not valid';
        } elseif ($this->email !== null && mb_strlen($this->email) > 254) {
            $errors[] = 'email address can have at most 254 characters';
        }
        return array_values(array_unique($errors));
    }

    public function updateState(string $newState): void
    {
        if (!in_array($newState, ['ACTIVE', 'INACTIVE'], true)) {
            throw new BusinessRuleError('unknown customer state ' . $newState);
        }
        $this->status = $newState;
    }

    public function onlinePaymentMethod(array $map): string
    {
        return $map[$this->customerType];
    }
}
