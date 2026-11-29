<?php
declare(strict_types=1);

namespace SaigonBite\Repository;

use PDO;

/** Delivery of an order by a shipper (pick up, deliver, report failure). */
final class DeliveryRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    public function findByOrder(int $orderId, bool $lock = false): ?array
    {
        $st = $this->pdo->prepare('SELECT d.*, s.full_name AS shipper_name FROM Delivery d LEFT JOIN StaffAccount s ON s.staff_id = d.shipper_id
                                   WHERE d.order_id = ?' . ($lock ? ' FOR UPDATE' : ''));
        $st->execute([$orderId]);
        return $st->fetch() ?: null;
    }

    /** Called when the kitchen marks an order ready: the delivery waits for a shipper. */
    public function createForOrder(int $orderId): void
    {
        $this->pdo->prepare("INSERT INTO Delivery (order_id, shipper_id, status) VALUES (?, NULL, 'ASSIGNED')
                             ON DUPLICATE KEY UPDATE status = 'ASSIGNED', shipper_id = NULL")
            ->execute([$orderId]);
    }

    /** Guarded: only a delivery that is still waiting (or already assigned to this shipper) can be picked up. */
    public function pickUp(int $orderId, int $shipperId): bool
    {
        $st = $this->pdo->prepare("UPDATE Delivery SET shipper_id = ?, status = 'PICKED_UP', picked_up_at = NOW()
                                   WHERE order_id = ? AND status = 'ASSIGNED' AND (shipper_id IS NULL OR shipper_id = ?)");
        $st->execute([$shipperId, $orderId, $shipperId]);
        return $st->rowCount() === 1;
    }

    public function markDelivered(int $orderId, int $shipperId): bool
    {
        $st = $this->pdo->prepare("UPDATE Delivery SET status = 'DELIVERED', delivered_at = GREATEST(NOW(), picked_up_at)
                                   WHERE order_id = ? AND shipper_id = ? AND status = 'PICKED_UP'");
        $st->execute([$orderId, $shipperId]);
        return $st->rowCount() === 1;
    }

    public function markFailed(int $orderId, int $shipperId, string $reason): bool
    {
        $st = $this->pdo->prepare("UPDATE Delivery SET status = 'FAILED', failure_reason = ?
                                   WHERE order_id = ? AND shipper_id = ? AND status = 'PICKED_UP'");
        $st->execute([$reason, $orderId, $shipperId]);
        return $st->rowCount() === 1;
    }

    /** Ready orders waiting for a shipper; no customer data before pick-up (NFR4). $hubId null = all hubs. */
    public function listReady(?int $hubId): array
    {
        $st = $this->pdo->prepare("SELECT o.order_id, o.total, o.distance_km, o.load_units, o.updated_at AS ready_since, h.hub_name, h.location AS hub_location,
                   p.method AS payment_method, p.status AS payment_status,
                   GROUP_CONCAT(CONCAT(m.item_name, ' x', l.quantity) ORDER BY l.order_line_id SEPARATOR ', ') AS items
            FROM Delivery d JOIN CustomerOrder o ON o.order_id = d.order_id JOIN Hub h ON h.hub_id = o.hub_id
                 LEFT JOIN Payment p ON p.order_id = o.order_id
                 JOIN OrderLine l ON l.order_id = o.order_id JOIN MenuItem m ON m.item_id = l.item_id
            WHERE d.status = 'ASSIGNED' AND d.shipper_id IS NULL AND o.status = 'READY' AND (? IS NULL OR o.hub_id = ?)
            GROUP BY o.order_id, o.total, o.distance_km, o.load_units, o.updated_at, h.hub_name, h.location, p.method, p.status
            ORDER BY o.updated_at");
        $st->execute([$hubId, $hubId]);
        return $st->fetchAll();
    }

    /** Deliveries the shipper is carrying now, with the address and contact needed to hand them over. */
    public function listActiveForShipper(int $shipperId): array
    {
        $st = $this->pdo->prepare("SELECT o.order_id, o.total, o.distance_km, d.picked_up_at, h.hub_name,
                   a.recipient, a.address_type, a.street, a.city, c.phone,
                   p.method AS payment_method, p.status AS payment_status,
                   GROUP_CONCAT(CONCAT(m.item_name, ' x', l.quantity) ORDER BY l.order_line_id SEPARATOR ', ') AS items
            FROM Delivery d JOIN CustomerOrder o ON o.order_id = d.order_id JOIN Hub h ON h.hub_id = o.hub_id
                 JOIN Address a ON a.address_id = o.address_id JOIN Customer c ON c.customer_id = o.customer_id
                 LEFT JOIN Payment p ON p.order_id = o.order_id
                 JOIN OrderLine l ON l.order_id = o.order_id JOIN MenuItem m ON m.item_id = l.item_id
            WHERE d.shipper_id = ? AND d.status = 'PICKED_UP'
            GROUP BY o.order_id, o.total, o.distance_km, d.picked_up_at, h.hub_name, a.recipient, a.address_type, a.street, a.city,
                     c.phone, p.method, p.status
            ORDER BY d.picked_up_at");
        $st->execute([$shipperId]);
        return $st->fetchAll();
    }

    /** Finished deliveries of the shipper, newest first (no address any more: NFR4). */
    public function listHistoryForShipper(int $shipperId, int $limit = 10): array
    {
        $st = $this->pdo->prepare("SELECT d.order_id, d.status, d.picked_up_at, d.delivered_at, d.failure_reason, o.total,
                   p.method AS payment_method, p.status AS payment_status
            FROM Delivery d JOIN CustomerOrder o ON o.order_id = d.order_id LEFT JOIN Payment p ON p.order_id = o.order_id
            WHERE d.shipper_id = ? AND d.status IN ('DELIVERED','FAILED')
            ORDER BY COALESCE(d.delivered_at, d.picked_up_at) DESC LIMIT " . max(1, $limit));
        $st->execute([$shipperId]);
        return $st->fetchAll();
    }
}
