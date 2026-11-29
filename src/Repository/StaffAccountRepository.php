<?php
declare(strict_types=1);

namespace SaigonBite\Repository;

use PDO;

final class StaffAccountRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    public function findById(int $id): ?array
    {
        $st = $this->pdo->prepare('SELECT staff_id, full_name, role, hub_id, status FROM StaffAccount WHERE staff_id = ?');
        $st->execute([$id]);
        return $st->fetch() ?: null;
    }

    public function findLogin(string $email): ?array
    {
        $st = $this->pdo->prepare('SELECT staff_id, full_name, role, hub_id, status, password_hash FROM StaffAccount WHERE email = ?');
        $st->execute([$email]);
        return $st->fetch() ?: null;
    }
}
