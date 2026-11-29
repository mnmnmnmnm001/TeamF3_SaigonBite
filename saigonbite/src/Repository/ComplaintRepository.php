<?php
declare(strict_types=1);

namespace SaigonBite\Repository;

use PDO;

/** Complaints about a wrong, late or failed order and the refund decision of the office staff. */
final class ComplaintRepository
{
    private const LIST_SQL = "SELECT c.*, o.status AS order_status, o.total, o.created_at AS ordered_at, h.hub_name,
               cu.full_name AS customer_name, p.method AS payment_method, p.status AS payment_status, p.amount AS paid_amount,
               p.refund_amount AS refunded_so_far, d.status AS delivery_status, d.picked_up_at, d.delivered_at, d.failure_reason,
               s.full_name AS decided_by_name,
               (SELECT GROUP_CONCAT(CONCAT(m.item_name, ' x', l.quantity) ORDER BY l.order_line_id SEPARATOR ', ')
                  FROM OrderLine l JOIN MenuItem m ON m.item_id = l.item_id WHERE l.order_id = o.order_id) AS items
        FROM Complaint c JOIN CustomerOrder o ON o.order_id = c.order_id JOIN Hub h ON h.hub_id = o.hub_id
             JOIN Customer cu ON cu.customer_id = c.customer_id LEFT JOIN Payment p ON p.order_id = o.order_id
             LEFT JOIN Delivery d ON d.order_id = o.order_id LEFT JOIN StaffAccount s ON s.staff_id = c.decided_by";

    public function __construct(private PDO $pdo)
    {
    }

    public function findByOrder(int $orderId): ?array
    {
        $st = $this->pdo->prepare('SELECT * FROM Complaint WHERE order_id = ?');
        $st->execute([$orderId]);
        return $st->fetch() ?: null;
    }

    public function findById(int $id, bool $lock = false): ?array
    {
        $st = $this->pdo->prepare('SELECT * FROM Complaint WHERE complaint_id = ?' . ($lock ? ' FOR UPDATE' : ''));
        $st->execute([$id]);
        return $st->fetch() ?: null;
    }

    public function insert(int $orderId, int $customerId, string $reason, string $description): int
    {
        $this->pdo->prepare('INSERT INTO Complaint (order_id, customer_id, reason, description) VALUES (?, ?, ?, ?)')
            ->execute([$orderId, $customerId, $reason, $description]);
        return (int) $this->pdo->lastInsertId();
    }

    public function resolve(int $complaintId, string $decision, string $refundAmount, string $note, int $staffId): bool
    {
        $st = $this->pdo->prepare("UPDATE Complaint SET status = 'RESOLVED', decision = ?, refund_amount = ?, decision_note = ?,
                                          decided_by = ?, decided_at = NOW()
                                   WHERE complaint_id = ? AND status = 'OPEN'");
        $st->execute([$decision, $refundAmount, $note, $staffId, $complaintId]);
        return $st->rowCount() === 1;
    }

    public function listOpen(): array
    {
        return $this->pdo->query(self::LIST_SQL . " WHERE c.status = 'OPEN' ORDER BY c.created_at")->fetchAll();
    }

    public function listResolved(int $limit = 10): array
    {
        return $this->pdo->query(self::LIST_SQL . " WHERE c.status = 'RESOLVED' ORDER BY c.decided_at DESC LIMIT " . max(1, $limit))->fetchAll();
    }

    public function detail(int $complaintId): ?array
    {
        $st = $this->pdo->prepare(self::LIST_SQL . ' WHERE c.complaint_id = ?');
        $st->execute([$complaintId]);
        return $st->fetch() ?: null;
    }
}
