<?php
declare(strict_types=1);

namespace SaigonBite\Domain;

use DateTimeImmutable;
use SaigonBite\Error\BusinessRuleError;

/** Order and its state machine (state diagrams of UC2, UC3, UC4 and of the fulfilment flow:
 *  ACCEPTED -> PREPARING -> READY -> PICKED_UP -> DELIVERED | DELIVERY_FAILED). */
final class Order
{
    public const TRANSITIONS = [
        'PENDING_PAYMENT' => ['PENDING_REVIEW', 'PAYMENT_FAILED', 'CANCELLED'],
        'PAYMENT_FAILED'  => ['PENDING_REVIEW', 'CANCELLED'],
        'PENDING_REVIEW'  => ['ACCEPTED', 'REJECTED', 'CANCELLED', 'OVERDUE'],
        'OVERDUE'         => ['ACCEPTED', 'REJECTED', 'CANCELLED'],
        'ACCEPTED'        => ['PREPARING', 'CANCELLED'],
        'PREPARING'       => ['READY'],
        'READY'           => ['PICKED_UP'],
        'PICKED_UP'       => ['DELIVERED', 'DELIVERY_FAILED'],
    ];
    public const CHANGEABLE = ['PENDING_PAYMENT', 'PAYMENT_FAILED', 'PENDING_REVIEW', 'OVERDUE', 'ACCEPTED'];   // UC3
    public const AWAITING_KITCHEN = ['PENDING_REVIEW', 'OVERDUE'];                                               // UC4
    public const IN_KITCHEN = ['ACCEPTED', 'PREPARING', 'READY'];                     // prepare an order and mark it ready
    public const ACTIVE = ['PENDING_PAYMENT', 'PAYMENT_FAILED', 'PENDING_REVIEW', 'OVERDUE', 'ACCEPTED', 'PREPARING', 'READY', 'PICKED_UP'];
    public const FINISHED = ['DELIVERED', 'DELIVERY_FAILED'];                         // a complaint may follow

    /** @param OrderLine[] $lines */
    public function __construct(
        public ?int $orderId = null,
        public ?int $customerId = null,
        public ?int $hubId = null,
        public ?int $addressId = null,
        public ?int $voucherId = null,
        public string $status = 'PENDING_REVIEW',
        public float $distanceKm = 0.0,
        public float $subtotal = 0.0,
        public float $deliveryFee = 0.0,
        public float $surcharge = 0.0,
        public float $discount = 0.0,
        public float $total = 0.0,
        public int $loadUnits = 1,
        public ?DateTimeImmutable $createdAt = null,
        public array $lines = []
    ) {
    }

    public function updateState(string $newState): void
    {
        if (!in_array($newState, self::TRANSITIONS[$this->status] ?? [], true)) {
            throw new BusinessRuleError("an order cannot move from {$this->status} to {$newState}");
        }
        $this->status = $newState;
    }

    /** UC3 pre-condition (A-02): eligible state and inside the change window. */
    public function canBeChanged(DateTimeImmutable $now, int $windowMinutes): bool
    {
        if (!in_array($this->status, self::CHANGEABLE, true) || $this->createdAt === null) {
            return false;
        }
        return ($now->getTimestamp() - $this->createdAt->getTimestamp()) <= $windowMinutes * 60;
    }

    /** UC3 cancel: inside the change window, or at any time while the kitchen has not answered in time
     *  (OVERDUE, FR15). An overdue order is by definition older than the window, so without this rule the
     *  customer could never cancel the very order the kitchen is ignoring. Editing stays limited to the window. */
    public function canBeCancelled(DateTimeImmutable $now, int $windowMinutes): bool
    {
        return $this->status === 'OVERDUE' || $this->canBeChanged($now, $windowMinutes);
    }
}
