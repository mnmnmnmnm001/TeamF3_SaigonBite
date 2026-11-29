<?php
declare(strict_types=1);

namespace SaigonBite\Service;

/** Stand-in for the payment service, used by the web demo and the tests. */
final class FakePaymentGateway implements PaymentGateway
{
    public array $calls = [];

    public function __construct(public string $outcome = 'AUTHORIZED', public bool $refundOk = true)
    {
    }

    public function charge(int $orderId, float $amount, string $method): array
    {
        $this->calls[] = ['charge', $orderId, $amount, $method];
        return [$this->outcome, $this->outcome === 'AUTHORIZED' ? "GW-$orderId" : null];
    }

    public function refund(?string $reference, float $amount): bool
    {
        $this->calls[] = ['refund', $reference, $amount];
        return $this->refundOk;
    }
}
