<?php
declare(strict_types=1);

namespace SaigonBite\Repository;

use PDO;
use SaigonBite\Domain\Address;
final class AddressRepository
{
    private const ACTIVE_ORDER = "o.status NOT IN ('CANCELLED','REJECTED','DELIVERED','DELIVERY_FAILED')";

    public function __construct(private PDO $pdo)
    {
    }

    private function map(array $r): Address
    {
        return new Address((int) $r['address_id'], (int) $r['customer_id'], $r['recipient'], $r['address_type'],
            $r['street'], $r['city'], $r['latitude'], $r['longitude'], $r['status']);
    }

    public function findById(int $id): ?Address
    {
        $st = $this->pdo->prepare('SELECT * FROM Address WHERE address_id = ?');
        $st->execute([$id]);
        $r = $st->fetch();
        return $r ? $this->map($r) : null;
    }

    /** @return Address[] */
    public function listForCustomer(int $customerId): array
    {
        $st = $this->pdo->prepare("SELECT * FROM Address WHERE customer_id = ? AND status = 'ACTIVE' ORDER BY address_id");
        $st->execute([$customerId]);
        return array_map([$this, 'map'], $st->fetchAll());
    }

    public function insert(Address $a): Address
    {
        $this->pdo->prepare('INSERT INTO Address (customer_id, recipient, address_type, street, city, latitude, longitude)
                             VALUES (?, ?, ?, ?, ?, ?, ?)')
            ->execute([$a->customerId, $a->recipient, $a->addressType, $a->street, $a->city, $a->latitude, $a->longitude]);
        $a->addressId = (int) $this->pdo->lastInsertId();
        return $a;
    }

    public function update(Address $a): void
    {
        $this->pdo->prepare('UPDATE Address SET recipient = ?, address_type = ?, street = ?, city = ?, latitude = ?, longitude = ?
                             WHERE address_id = ?')
            ->execute([$a->recipient, $a->addressType, $a->street, $a->city, $a->latitude, $a->longitude, $a->addressId]);
    }

    public function countOrders(int $addressId, bool $activeOnly): int
    {
        $sql = 'SELECT COUNT(*) FROM CustomerOrder o WHERE o.address_id = ?' . ($activeOnly ? ' AND ' . self::ACTIVE_ORDER : '');
        $st = $this->pdo->prepare($sql);
        $st->execute([$addressId]);
        return (int) $st->fetchColumn();
    }

    public function archive(int $id): void
    {
        $this->pdo->prepare("UPDATE Address SET status = 'ARCHIVED' WHERE address_id = ?")->execute([$id]);
    }

    public function delete(int $id): void
    {
        $this->pdo->prepare('DELETE FROM Address WHERE address_id = ?')->execute([$id]);
    }
}
