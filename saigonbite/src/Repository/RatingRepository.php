<?php
declare(strict_types=1);

namespace SaigonBite\Repository;

use PDO;

/** Rating of a delivered order (food and delivery, 1 to 5 stars). */
final class RatingRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    public function findByOrder(int $orderId): ?array
    {
        $st = $this->pdo->prepare('SELECT * FROM Rating WHERE order_id = ?');
        $st->execute([$orderId]);
        return $st->fetch() ?: null;
    }

    public function insert(int $orderId, int $customerId, int $food, int $delivery, ?string $comment): int
    {
        $this->pdo->prepare('INSERT INTO Rating (order_id, customer_id, food_rating, delivery_rating, comment) VALUES (?, ?, ?, ?, ?)')
            ->execute([$orderId, $customerId, $food, $delivery, $comment]);
        return (int) $this->pdo->lastInsertId();
    }
}
