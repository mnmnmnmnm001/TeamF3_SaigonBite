<?php
declare(strict_types=1);

namespace SaigonBite\Domain;

use DateTimeImmutable;

/** Prices an order the same way for UC2 (new order) and UC3 (edit) - FR8, NFR1. */
final class PriceCalculator
{
    public function __construct(private array $config)
    {
    }

    public function deliveryFee(float $distanceKm): float
    {
        foreach ($this->config['fee_bands'] as [$upTo, $fee]) {
            if ($distanceKm <= $upTo) {
                return (float) $fee;
            }
        }
        return (float) end($this->config['fee_bands'])[1];
    }

    /** @param OrderLine[] $lines */
    public function price(array $lines, float $distanceKm, ?Voucher $voucher, DateTimeImmutable $now): array
    {
        $subtotal = round(array_sum(array_map(fn (OrderLine $l) => $l->lineTotal(), $lines)), 2);
        $fee = $this->deliveryFee($distanceKm);
        $discount = $voucher ? $voucher->discountFor($subtotal, $now) : 0.0;
        $surcharge = (float) $this->config['surcharge'];
        return [
            'subtotal' => $subtotal, 'delivery_fee' => $fee, 'surcharge' => $surcharge, 'discount' => $discount,
            'total' => round($subtotal + $fee + $surcharge - $discount, 2),
            'load_units' => array_sum(array_map(fn (OrderLine $l) => $l->quantity, $lines)),
        ];
    }
}
