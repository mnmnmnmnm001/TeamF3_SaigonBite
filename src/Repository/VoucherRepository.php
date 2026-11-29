<?php
declare(strict_types=1);

namespace SaigonBite\Repository;

use DateTimeImmutable;
use PDO;
use SaigonBite\Domain\Voucher;

final class VoucherRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    private function one(string $where, string|int $arg): ?Voucher
    {
        $st = $this->pdo->prepare("SELECT * FROM Voucher WHERE $where");
        $st->execute([$arg]);
        $r = $st->fetch();
        return $r ? new Voucher((int) $r['voucher_id'], $r['code'], $r['discount_type'], (float) $r['discount_value'],
            $r['max_discount'] === null ? null : (float) $r['max_discount'], (float) $r['min_order_amount'],
            new DateTimeImmutable($r['valid_from']), new DateTimeImmutable($r['valid_to']), $r['status']) : null;
    }

    public function findByCode(string $code): ?Voucher
    {
        return $this->one('code = ?', $code);
    }

    public function findById(int $id): ?Voucher
    {
        return $this->one('voucher_id = ?', $id);
    }
}
