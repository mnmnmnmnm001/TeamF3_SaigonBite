<?php
declare(strict_types=1);

namespace SaigonBite\Domain;

use DateTimeImmutable;
use SaigonBite\Error\ValidationError;

/** Management report*/
final class ManagementReport
{
    public const TYPES = ['sales', 'hub_workload', 'delivery_performance'];

    public array $rows = [];
    public array $totals = [];
    public array $notes = [];
    public ?DateTimeImmutable $generatedAt = null;

    public function __construct(
        public string $type,
        public string $start,
        public string $end,
        public ?int $hubId = null
    ) {
    }

    public static function validateRequest(?string $type, ?string $start, ?string $end): void
    {
        $errors = [];
        if (!in_array($type, self::TYPES, true)) {
            $errors[] = 'report type must be one of ' . implode(', ', self::TYPES);
        }
        $s = $start ? DateTimeImmutable::createFromFormat('!Y-m-d', $start) : false;
        $e = $end ? DateTimeImmutable::createFromFormat('!Y-m-d', $end) : false;
        if (!$s || !$e || $s > $e) {
            $errors[] = 'the start date must not be after the end date';
        } elseif ($s->diff($e)->days > 366) {
            $errors[] = 'the period must not exceed one year';
        }
        if ($errors) {
            throw new ValidationError($errors);
        }
    }

    /** @param ?int $distinctOrders sales report: number of different orders (an order of several brands is one) */
    public function build(array $dataset, DateTimeImmutable $now, ?int $distinctOrders = null): self
    {
        $this->rows = $dataset;
        $this->generatedAt = $now;
        if ($this->type === 'sales') {
            $perBrand = array_sum(array_column($dataset, 'orders'));
            $this->totals = [
                'orders'     => $distinctOrders ?? $perBrand,
                'items_sold' => array_sum(array_column($dataset, 'items_sold')),
                'sales_vnd'  => round(array_sum(array_column($dataset, 'sales_vnd')), 2),
            ];
            if ($distinctOrders !== null && $perBrand > $distinctOrders) {
                $this->notes[] = 'an order with dishes of several brands is counted once in the Orders total but in each of its brand rows';
            }
        } elseif ($this->type === 'hub_workload') {
            $this->totals = [
                'orders'    => array_sum(array_column($dataset, 'orders')),
                'rejected'  => array_sum(array_column($dataset, 'rejected')),
                'cancelled' => array_sum(array_column($dataset, 'cancelled')),
            ];
        } else {
            $done = array_sum(array_column($dataset, 'delivered'));
            $weighted = 0.0;
            foreach ($dataset as $r) {
                $weighted += ((float) ($r['avg_minutes'] ?? 0)) * $r['delivered'];
            }
            $this->totals = [
                'delivered'   => $done,
                'failed'      => array_sum(array_column($dataset, 'failed')),
                'avg_minutes' => $done ? round($weighted / $done, 1) : null,
            ];
            $skipped = array_sum(array_column($dataset, 'incomplete'));
            if ($skipped) {
                $this->notes[] = "$skipped delivery(ies) without complete timestamps were left out";
            }
        }
        if ($this->isEmpty()) {
            $this->notes[] = 'no data for the selected period';
        }
        return $this;
    }

    /** No rows, or (hub workload lists every hub, also an idle one) no order in any hub. */
    public function isEmpty(): bool
    {
        if ($this->type === 'hub_workload') {
            return array_sum(array_column($this->rows, 'orders')) === 0;
        }
        return !$this->rows;
    }
}
