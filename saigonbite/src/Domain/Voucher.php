<?php
declare(strict_types=1);

namespace SaigonBite\Domain;

use DateTimeImmutable;
use SaigonBite\Error\BusinessRuleError;

final class Voucher
{
    public function __construct(
        public int $voucherId,
        public string $code,
        public string $discountType,
        public float $discountValue,
        public ?float $maxDiscount,
        public float $minOrderAmount,
        public DateTimeImmutable $validFrom,
        public DateTimeImmutable $validTo,
        public string $status
    ) {
    }

    /** Discount of this voucher on a subtotal (FR8: at most one voucher per order). */
    public function discountFor(float $subtotal, DateTimeImmutable $now): float
    {
        if ($this->status !== 'ACTIVE') {
            throw new BusinessRuleError("voucher {$this->code} is not active");
        }
        if ($now < $this->validFrom || $now > $this->validTo) {
            throw new BusinessRuleError("voucher {$this->code} is not valid at this time");
        }
        if ($subtotal < $this->minOrderAmount) {
            throw new BusinessRuleError("voucher {$this->code} needs a minimum order of " . number_format($this->minOrderAmount, 0));
        }
        if ($this->discountType === 'PERCENT') {
            $d = $subtotal * $this->discountValue / 100;
            if ($this->maxDiscount !== null) {
                $d = min($d, $this->maxDiscount);
            }
        } else {
            $d = $this->discountValue;
        }
        return round(min($d, $subtotal), 2);
    }
}
