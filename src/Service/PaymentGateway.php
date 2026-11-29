<?php
declare(strict_types=1);

namespace SaigonBite\Service;

/** Interface of the external payment service (A-10). */
interface PaymentGateway
{
    /** @return array{0:string,1:?string} [status AUTHORIZED|DECLINED|TIMEOUT, gateway reference] */
    public function charge(int $orderId, float $amount, string $method): array;

    /** True when the refund request is accepted, false when it stays pending. */
    public function refund(?string $reference, float $amount): bool;
}
