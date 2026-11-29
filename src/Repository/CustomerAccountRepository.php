<?php
declare(strict_types=1);

namespace SaigonBite\Repository;

use PDO;
use SaigonBite\Domain\Customer;

final class CustomerAccountRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    private function one(string $where, array $args): ?Customer
    {
        $st = $this->pdo->prepare("SELECT * FROM Customer WHERE $where");
        $st->execute($args);
        $r = $st->fetch();
        return $r ? $this->map($r) : null;
    }

    private function map(array $r): Customer
    {
        return new Customer((int) $r['customer_id'], $r['customer_type'], $r['full_name'], $r['phone'],
            $r['email'], $r['passport_ref'], $r['status']);
    }

    public function findById(int $id): ?Customer
    {
        return $this->one('customer_id = ?', [$id]);
    }

    public function findByEmail(string $email): ?Customer
    {
        return $this->one('email = ?', [$email]);              // collation utf8mb4_unicode_ci: case-insensitive
    }

    public function findByPhone(string $phone): ?Customer
    {
        return $this->one('phone = ?', [$phone]);
    }

    public function findByPassport(string $passport): ?Customer
    {
        return $this->one('passport_ref = ?', [$passport]);
    }

    /** Returns the customer with its new id and the stored password hash (for login). */
    public function findLogin(string $identifier): ?array
    {
        $st = $this->pdo->prepare('SELECT customer_id, full_name, status, password_hash FROM Customer WHERE phone = ? OR email = ?');
        $st->execute([$identifier, $identifier]);
        return $st->fetch() ?: null;
    }

    public function insert(Customer $c, string $passwordHash): Customer
    {
        $st = $this->pdo->prepare('INSERT INTO Customer (customer_type, full_name, phone, email, passport_ref, password_hash)
                                   VALUES (?, ?, ?, ?, ?, ?)');
        $st->execute([$c->customerType, $c->fullName, $c->phone, $c->email, $c->passportRef, $passwordHash]);
        $c->customerId = (int) $this->pdo->lastInsertId();
        return $c;
    }

    public function update(Customer $c): void
    {
        $this->pdo->prepare('UPDATE Customer SET full_name = ?, status = ? WHERE customer_id = ?')
            ->execute([$c->fullName, $c->status, $c->customerId]);
    }
}
