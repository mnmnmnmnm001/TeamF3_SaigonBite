<?php
declare(strict_types=1);

namespace SaigonBite\Domain;

final class OrderLine
{
    public function __construct(public int $itemId, public int $quantity, public float $unitPrice)
    {
    }

    public function lineTotal(): float
    {
        return round($this->unitPrice * $this->quantity, 2);
    }
}
