<?php
declare(strict_types=1);

namespace SaigonBite\Repository;

use PDO;
use SaigonBite\Domain\Hub;

final class HubRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    private function map(array $r): Hub
    {
        return new Hub((int) $r['hub_id'], $r['hub_name'], (float) $r['latitude'], (float) $r['longitude'],
            (int) $r['capacity_limit'], (int) $r['busy_threshold'], (int) $r['reopening_threshold'],
            (int) $r['current_load'], $r['load_status'], (float) $r['max_delivery_km']);
    }

    public function findById(int $id, bool $lock = false): ?Hub
    {
        $st = $this->pdo->prepare('SELECT * FROM Hub WHERE hub_id = ?' . ($lock ? ' FOR UPDATE' : ''));
        $st->execute([$id]);
        $r = $st->fetch();
        return $r ? $this->map($r) : null;
    }

    /** @return Hub[] */
    public function listAll(): array
    {
        return array_map([$this, 'map'], $this->pdo->query('SELECT * FROM Hub ORDER BY hub_id')->fetchAll());
    }

    /** Atomic reservation (NFR2): false means the hub is busy or full. */
    public function reserveCapacity(int $hubId, int $units): bool
    {
        $st = $this->pdo->prepare("UPDATE Hub SET current_load = current_load + ?
            WHERE hub_id = ? AND load_status = 'OPEN' AND current_load + ? <= capacity_limit");
        $st->execute([$units, $hubId, $units]);
        return $st->rowCount() === 1;
    }

    public function releaseCapacity(int $hubId, int $units): void
    {
        $this->pdo->prepare('UPDATE Hub SET current_load = GREATEST(current_load - ?, 0) WHERE hub_id = ?')
            ->execute([$units, $hubId]);
    }

    /** Alternatives suggested to the customer when a hub is busy (FR7). */
    public function findQuieter(int $hubId, int $limit = 3): array
    {
        $st = $this->pdo->prepare("SELECT hub_id, hub_name, current_load, capacity_limit FROM Hub
                                   WHERE hub_id <> ? AND load_status = 'OPEN'
                                   ORDER BY current_load / capacity_limit LIMIT $limit");
        $st->execute([$hubId]);
        return $st->fetchAll();
    }
}
