<?php
declare(strict_types=1);

namespace SaigonBite\Controller;

use PDO;
use SaigonBite\Repository\CustomerAccountRepository;
use SaigonBite\Repository\StaffAccountRepository;
use SaigonBite\Result;

/** Login of customers and staff. Authentication is a precondition of the six use cases, not one of them. */
final class AuthController extends BaseController
{
    protected array $actions = ['login_customer' => 'loginCustomer', 'login_staff' => 'loginStaff'];

    public function loginCustomer(array $data): Result
    {
        $row = $this->db->transaction(fn (PDO $pdo) => (new CustomerAccountRepository($pdo))->findLogin(trim((string) ($data['identifier'] ?? ''))));
        if (!$row || $row['status'] !== 'ACTIVE' || !password_verify((string) ($data['password'] ?? ''), $row['password_hash'])) {
            return new Result(false, 'Wrong phone/email or password');           // same message: no account enumeration
        }
        return new Result(true, 'Welcome, ' . $row['full_name'], ['customer_id' => (int) $row['customer_id'], 'name' => $row['full_name']]);
    }

    public function loginStaff(array $data): Result
    {
        $row = $this->db->transaction(fn (PDO $pdo) => (new StaffAccountRepository($pdo))->findLogin(trim((string) ($data['identifier'] ?? ''))));
        if (!$row || $row['status'] !== 'ACTIVE' || !password_verify((string) ($data['password'] ?? ''), $row['password_hash'])) {
            return new Result(false, 'Wrong email or password');
        }
        return new Result(true, 'Welcome, ' . $row['full_name'], ['staff_id' => (int) $row['staff_id'], 'name' => $row['full_name'],
            'role' => $row['role'], 'hub_id' => $row['hub_id'] === null ? null : (int) $row['hub_id']]);
    }
}
