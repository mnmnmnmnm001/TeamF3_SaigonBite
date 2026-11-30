<?php
declare(strict_types=1);

namespace SaigonBite\Repository;

use DateTimeImmutable;
use PDO;

/** Aggregations for the three management reports */
final class ManagementReportRepository
{
    /** Orders that bring no sale: cancelled, rejected, not paid (yet) or never delivered. */
    private const NOT_SOLD = "('CANCELLED','REJECTED','PAYMENT_FAILED','PENDING_PAYMENT','DELIVERY_FAILED')";

    public function __construct(private PDO $pdo)
    {
    }

    /** $start and $end are dates (Y-m-d); the period is [start, end + 1 day). */
    public function aggregate(string $type, string $start, string $end, ?int $hubId = null): array
    {
        $to = (new DateTimeImmutable($end))->modify('+1 day')->format('Y-m-d');
        $args = [$start, $to, $hubId, $hubId];
        if ($type === 'sales') {
            $sql = 'SELECT b.brand_name AS label, COUNT(DISTINCT o.order_id) AS orders, SUM(l.quantity) AS items_sold,
                           SUM(l.line_total) AS sales_vnd
                    FROM OrderLine l JOIN CustomerOrder o ON o.order_id = l.order_id
                         JOIN MenuItem m ON m.item_id = l.item_id JOIN Brand b ON b.brand_id = m.brand_id
                    WHERE o.status NOT IN ' . self::NOT_SOLD . ' AND o.created_at >= ? AND o.created_at < ?
                      AND (? IS NULL OR o.hub_id = ?)
                    GROUP BY b.brand_name ORDER BY sales_vnd DESC';
        } elseif ($type === 'hub_workload') {
            $sql = "SELECT h.hub_name AS label, h.current_load, h.capacity_limit,
                           ROUND(100 * h.current_load / h.capacity_limit, 1) AS load_pct, h.load_status,
                           COUNT(o.order_id) AS orders,
                           SUM(CASE WHEN o.status = 'REJECTED'  THEN 1 ELSE 0 END) AS rejected,
                           SUM(CASE WHEN o.status = 'CANCELLED' THEN 1 ELSE 0 END) AS cancelled
                    FROM Hub h LEFT JOIN CustomerOrder o ON o.hub_id = h.hub_id AND o.created_at >= ? AND o.created_at < ?
                    WHERE (? IS NULL OR h.hub_id = ?)
                    GROUP BY h.hub_id, h.hub_name, h.current_load, h.capacity_limit, h.load_status ORDER BY h.hub_id";
        } else {
            $sql = "SELECT h.hub_name AS label,
                           SUM(CASE WHEN d.status = 'DELIVERED' AND d.delivered_at IS NOT NULL AND d.picked_up_at IS NOT NULL THEN 1 ELSE 0 END) AS delivered,
                           SUM(CASE WHEN d.status = 'FAILED' THEN 1 ELSE 0 END) AS failed,
                           SUM(CASE WHEN d.status = 'DELIVERED' AND (d.delivered_at IS NULL OR d.picked_up_at IS NULL) THEN 1 ELSE 0 END) AS incomplete,
                           ROUND(AVG(CASE WHEN d.status = 'DELIVERED' AND d.delivered_at IS NOT NULL
                                          THEN TIMESTAMPDIFF(SECOND, o.created_at, d.delivered_at) END) / 60, 1) AS avg_minutes
                    FROM Delivery d JOIN CustomerOrder o ON o.order_id = d.order_id JOIN Hub h ON h.hub_id = o.hub_id
                    WHERE o.created_at >= ? AND o.created_at < ? AND (? IS NULL OR h.hub_id = ?)
                    GROUP BY h.hub_id, h.hub_name ORDER BY h.hub_id";
        }
        $st = $this->pdo->prepare($sql);
        $st->execute($args);
        return array_map([$this, 'numeric'], $st->fetchAll());
    }

    /** Number of different orders behind the sales report: an order with dishes of several brands is one order,
     *  although it appears in each of its brand rows. */
    public function countSoldOrders(string $start, string $end, ?int $hubId = null): int
    {
        $to = (new DateTimeImmutable($end))->modify('+1 day')->format('Y-m-d');
        $st = $this->pdo->prepare('SELECT COUNT(*) FROM CustomerOrder o WHERE o.status NOT IN ' . self::NOT_SOLD
            . ' AND o.created_at >= ? AND o.created_at < ? AND (? IS NULL OR o.hub_id = ?)');
        $st->execute([$start, $to, $hubId, $hubId]);
        return (int) $st->fetchColumn();
    }

    /** MySQL returns SUM/COUNT as strings: convert the metrics to numbers. */
    private function numeric(array $row): array
    {
        foreach ($row as $k => $v) {
            if ($k !== 'label' && $k !== 'load_status' && is_numeric($v)) {
                $row[$k] = str_contains((string) $v, '.') ? (float) $v : (int) $v;
            }
        }
        return $row;
    }
}
