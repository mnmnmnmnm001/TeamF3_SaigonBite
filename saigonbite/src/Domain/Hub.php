<?php
declare(strict_types=1);

namespace SaigonBite\Domain;

final class Hub
{
    public function __construct(
        public int $hubId,
        public string $hubName,
        public float $latitude,
        public float $longitude,
        public int $capacityLimit,
        public int $busyThreshold,
        public int $reopeningThreshold,
        public int $currentLoad,
        public string $loadStatus,
        public float $maxDeliveryKm
    ) {
    }

    public function isOpen(): bool
    {
        return $this->loadStatus === 'OPEN';
    }

    /** Road distance estimate (A-01): haversine x detour factor. */
    public function distanceKm(Address $a, float $detour): float
    {
        $r = 6371.0;
        $p1 = deg2rad($this->latitude);
        $p2 = deg2rad((float) $a->latitude);
        $dp = $p2 - $p1;
        $dl = deg2rad((float) $a->longitude - $this->longitude);
        $h = sin($dp / 2) ** 2 + cos($p1) * cos($p2) * sin($dl / 2) ** 2;
        return round(2 * $r * asin(sqrt($h)) * $detour, 2);
    }
}
