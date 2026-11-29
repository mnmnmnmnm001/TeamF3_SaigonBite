<?php
declare(strict_types=1);

namespace SaigonBite\Repository;

use PDO;

final class PaymentRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    public function findByOrder(int $orderId): ?array
    {
        $st = $this->pdo->prepare('SELECT * FROM Payment WHERE order_id = ?');
        $st->execute([$orderId]);
        return $st->fetch() ?: null;
    }

    public function insert(int $orderId, string $method, string $amount, string $status): void
    {
        $this->pdo->prepare('INSERT INTO Payment (order_id, method, amount, status) VALUES (?, ?, ?, ?)')
            ->execute([$orderId, $method, $amount, $status]);
    }

    /** @param array<string,mixed> $fields column => value (column names come from code, never from users) */
    public function update(int $orderId, array $fields): void
    {
        $set = implode(', ', array_map(fn ($c) => "$c = ?", array_keys($fields)));
        $this->pdo->prepare("UPDATE Payment SET $set, updated_at = NOW() WHERE order_id = ?")
            ->execute([...array_values($fields), $orderId]);
    }
}
