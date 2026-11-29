<?php
declare(strict_types=1);

namespace SaigonBite\Repository;

use DateTimeImmutable;
use PDO;
use SaigonBite\Domain\Order;
use SaigonBite\Domain\OrderLine;
use SaigonBite\Money;

/** Authors: 524k0034 (UC2, UC3) and 524k0012 (UC4 queries). */
final class OrderRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    public function findById(int $id, bool $lock = false): ?Order
    {
        $st = $this->pdo->prepare('SELECT * FROM CustomerOrder WHERE order_id = ?' . ($lock ? ' FOR UPDATE' : ''));
        $st->execute([$id]);
        $r = $st->fetch();
        if (!$r) {
            return null;
        }
        $order = new Order((int) $r['order_id'], (int) $r['customer_id'], (int) $r['hub_id'], (int) $r['address_id'],
            $r['voucher_id'] === null ? null : (int) $r['voucher_id'], $r['status'], (float) $r['distance_km'],
            (float) $r['subtotal'], (float) $r['delivery_fee'], (float) $r['surcharge'], (float) $r['discount'],
            (float) $r['total'], (int) $r['load_units'], new DateTimeImmutable($r['created_at']));
        $order->lines = $this->lines($id);
        return $order;
    }

    /** @return OrderLine[] */
    public function lines(int $orderId): array
    {
        $st = $this->pdo->prepare('SELECT item_id, quantity, unit_price FROM OrderLine WHERE order_id = ? ORDER BY order_line_id');
        $st->execute([$orderId]);
        return array_map(fn ($l) => new OrderLine((int) $l['item_id'], (int) $l['quantity'], (float) $l['unit_price']), $st->fetchAll());
    }

    public function insert(Order $o): Order
    {
        $this->pdo->prepare('INSERT INTO CustomerOrder (customer_id, hub_id, address_id, voucher_id, status, distance_km, subtotal,
                             delivery_fee, surcharge, discount, total, load_units) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)')
            ->execute([$o->customerId, $o->hubId, $o->addressId, $o->voucherId, $o->status, Money::dec($o->distanceKm),
                Money::dec($o->subtotal), Money::dec($o->deliveryFee), Money::dec($o->surcharge), Money::dec($o->discount),
                Money::dec($o->total), $o->loadUnits]);
        $o->orderId = (int) $this->pdo->lastInsertId();
        $this->insertLines($o->orderId, $o->lines);
        $st = $this->pdo->prepare('SELECT created_at FROM CustomerOrder WHERE order_id = ?');
        $st->execute([$o->orderId]);
        $o->createdAt = new DateTimeImmutable((string) $st->fetchColumn());
        return $o;
    }

    /** @param OrderLine[] $lines */
    public function insertLines(int $orderId, array $lines): void
    {
        $st = $this->pdo->prepare('INSERT INTO OrderLine (order_id, item_id, quantity, unit_price) VALUES (?, ?, ?, ?)');
        foreach ($lines as $l) {
            $st->execute([$orderId, $l->itemId, $l->quantity, Money::dec($l->unitPrice)]);
        }
    }

    /** @param OrderLine[] $lines */
    public function replaceLines(int $orderId, array $lines): void
    {
        $this->pdo->prepare('DELETE FROM OrderLine WHERE order_id = ?')->execute([$orderId]);
        $this->insertLines($orderId, $lines);
    }

    /** Used by the UC3 edit: the whole priced order is saved or nothing is. */
    public function update(Order $o): void
    {
        $this->pdo->prepare('UPDATE CustomerOrder SET address_id = ?, voucher_id = ?, distance_km = ?, subtotal = ?, delivery_fee = ?,
                             surcharge = ?, discount = ?, total = ?, load_units = ?, updated_at = NOW() WHERE order_id = ?')
            ->execute([$o->addressId, $o->voucherId, Money::dec($o->distanceKm), Money::dec($o->subtotal),
                Money::dec($o->deliveryFee), Money::dec($o->surcharge), Money::dec($o->discount), Money::dec($o->total),
                $o->loadUnits, $o->orderId]);
    }

    /**
     * Guarded state change: false when the order is no longer in one of $from, so a cancelled order
     * can never be confirmed (UC4 alternate flow).
     * @param string[] $from
     */
    public function updateStatusIf(int $orderId, array $from, string $new,
                                   ?string $reasonColumn = null, ?string $reason = null): bool
    {
        $in = implode(',', array_fill(0, count($from), '?'));
        $extra = $reasonColumn ? ", $reasonColumn = ?" : '';          // column names come from code only
        $args = array_merge([$new], $reasonColumn ? [$reason] : [], [$orderId], $from);
        $st = $this->pdo->prepare("UPDATE CustomerOrder SET status = ?, updated_at = NOW()$extra
                                   WHERE order_id = ? AND status IN ($in)");
        $st->execute($args);
        return $st->rowCount() === 1;
    }

    /** UC4 step 1: pending orders of one hub, oldest first, without personal data (NFR4). */
    public function listForHub(int $hubId, array $states): array
    {
        $in = implode(',', array_fill(0, count($states), '?'));
        $st = $this->pdo->prepare("SELECT o.order_id, o.status, o.total, o.load_units, o.created_at,
                GROUP_CONCAT(CONCAT(m.item_name, ' x', l.quantity) ORDER BY l.order_line_id SEPARATOR ', ') AS items
            FROM CustomerOrder o JOIN OrderLine l ON l.order_id = o.order_id JOIN MenuItem m ON m.item_id = l.item_id
            WHERE o.hub_id = ? AND o.status IN ($in) GROUP BY o.order_id, o.status, o.total, o.load_units, o.created_at
            ORDER BY o.created_at");
        $st->execute([$hubId, ...$states]);
        return $st->fetchAll();
    }

    /** Orders of one customer with their payment status (customer's "My orders" page). */
    public function listForCustomer(int $customerId): array
    {
        $st = $this->pdo->prepare("SELECT o.order_id, o.status, o.total, o.created_at, h.hub_name, p.status AS payment_status,
                GROUP_CONCAT(CONCAT(m.item_name, ' x', l.quantity) ORDER BY l.order_line_id SEPARATOR ', ') AS items
            FROM CustomerOrder o JOIN Hub h ON h.hub_id = o.hub_id LEFT JOIN Payment p ON p.order_id = o.order_id
                 JOIN OrderLine l ON l.order_id = o.order_id JOIN MenuItem m ON m.item_id = l.item_id
            WHERE o.customer_id = ? GROUP BY o.order_id, o.status, o.total, o.created_at, h.hub_name, p.status
            ORDER BY o.created_at DESC");
        $st->execute([$customerId]);
        return $st->fetchAll();
    }

    /** Temporal event T1 (A-06, FR15): returns [order_id, hub_id] of the orders flagged overdue. */
    public function flagOverdue(int $minutes): array
    {
        $st = $this->pdo->prepare("SELECT order_id, hub_id FROM CustomerOrder
                                   WHERE status = 'PENDING_REVIEW' AND created_at < NOW() - INTERVAL ? MINUTE FOR UPDATE");
        $st->execute([$minutes]);
        $rows = $st->fetchAll();
        $upd = $this->pdo->prepare("UPDATE CustomerOrder SET status = 'OVERDUE', updated_at = NOW() WHERE order_id = ? AND status = 'PENDING_REVIEW'");
        foreach ($rows as $r) {
            $upd->execute([$r['order_id']]);
        }
        return $rows;
    }

    /** One order with its hub name, for the customer's tracking page. */
    public function detail(int $orderId): ?array
    {
        $st = $this->pdo->prepare('SELECT o.*, h.hub_name FROM CustomerOrder o JOIN Hub h ON h.hub_id = o.hub_id WHERE o.order_id = ?');
        $st->execute([$orderId]);
        return $st->fetch() ?: null;
    }

    public function linesWithNames(int $orderId): array
    {
        $st = $this->pdo->prepare('SELECT l.item_id, m.item_name, l.quantity, l.unit_price FROM OrderLine l
                                   JOIN MenuItem m ON m.item_id = l.item_id WHERE l.order_id = ? ORDER BY l.order_line_id');
        $st->execute([$orderId]);
        return $st->fetchAll();
    }

    /** One pending order of a hub with its items, for the kitchen detail panel. */
    public function pendingOfHub(int $hubId, int $orderId): ?array
    {
        foreach ($this->listForHub($hubId, Order::AWAITING_KITCHEN) as $r) {
            if ((int) $r['order_id'] === $orderId) {
                return $r;
            }
        }
        return null;
    }
}
