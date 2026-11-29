<?php
declare(strict_types=1);

namespace SaigonBite\Controller;

use PDO;
use SaigonBite\Domain\Address;
use SaigonBite\Domain\Customer;
use SaigonBite\Error\AuthorizationError;
use SaigonBite\Error\BusinessRuleError;
use SaigonBite\Error\ValidationError;
use SaigonBite\Repository\AddressRepository;
use SaigonBite\Repository\CustomerAccountRepository;
use SaigonBite\Result;

/** UC1 Register customer and manage addresses - author 524k0012. */
final class CustomerAccountController extends BaseController
{
    protected array $actions = [
        'register' => 'register', 'list_addresses' => 'listAddresses', 'add_address' => 'addAddress',
        'update_address' => 'updateAddress', 'delete_address' => 'deleteAddress',
    ];

    private function customerFrom(array $d): Customer
    {
        $phone = preg_replace('/\s+/', '', trim((string) ($d['phone'] ?? ''))) ?: null;
        if ($phone !== null && str_starts_with($phone, '+84')) {
            $phone = '0' . substr($phone, 3);
        }
        $passport = strtoupper(trim((string) ($d['passport'] ?? ''))) ?: null;
        return new Customer(null, (string) ($d['customer_type'] ?? ''), trim((string) ($d['name'] ?? '')), $phone,
            trim((string) ($d['email'] ?? '')) ?: null, $passport);
    }

    public function validate(array $data): array
    {
        return $this->customerFrom($data)->validateRegistration($data['password'] ?? null);
    }

    /** Flow 1-3: validate mandatory fields and uniqueness, create 1 active account. */
    public function register(array $data): Result
    {
        $errors = $this->validate($data);
        if ($errors) {
            throw new ValidationError($errors);
        }
        $customer = $this->customerFrom($data);
        $this->db->transaction(function (PDO $pdo) use ($customer, $data) {
            $repo = new CustomerAccountRepository($pdo);
            if ($customer->phone && $repo->findByPhone($customer->phone)) {
                throw new BusinessRuleError('this phone number is already registered; please log in');
            }
            if ($customer->email && $repo->findByEmail($customer->email)) {
                throw new BusinessRuleError('this email address is already registered; please log in');
            }
            if ($customer->passportRef && $repo->findByPassport($customer->passportRef)) {
                throw new BusinessRuleError('this passport is already registered; please log in');
            }
            $repo->insert($customer, password_hash($data['password'], PASSWORD_DEFAULT));
            $this->audit($pdo, 'CUSTOMER', $customer->customerId, 'Customer', $customer->customerId,
                'REGISTER', $customer->customerType);                  // no personal data in logs
        });
        return new Result(true, 'Account created',
            ['customer_id' => $customer->customerId, 'status' => $customer->status]);
    }

    // ---- address management (flow 4-6)
    private function addressFrom(array $d, int $customerId): Address
    {
        $a = new Address(null, $customerId, trim((string) ($d['recipient'] ?? '')), (string) ($d['address_type'] ?? 'HOME'),
            trim((string) ($d['street'] ?? '')), trim((string) ($d['city'] ?? '')) ?: 'Ho Chi Minh City',
            $d['latitude'] ?? null, $d['longitude'] ?? null);
        $errors = $a->validate();
        if ($errors) {
            throw new ValidationError($errors);
        }
        return $a;
    }

    private function ownedAddress(PDO $pdo, array $d): Address
    {
        $a = (new AddressRepository($pdo))->findById((int) ($d['address_id'] ?? 0));
        if (!$a || $a->customerId !== (int) ($d['customer_id'] ?? 0) || $a->status !== 'ACTIVE') {
            throw new AuthorizationError('address not found for this customer');
        }
        return $a;
    }

    public function listAddresses(array $data): Result
    {
        $rows = $this->db->transaction(fn (PDO $pdo) => (new AddressRepository($pdo))->listForCustomer((int) $data['customer_id']));
        return new Result(true, count($rows) . ' address(es)', ['addresses' => $rows]);
    }

    public function addAddress(array $data): Result
    {
        $a = $this->addressFrom($data, (int) $data['customer_id']);
        $this->db->transaction(function (PDO $pdo) use ($a) {
            if (!(new CustomerAccountRepository($pdo))->findById($a->customerId)) {
                throw new AuthorizationError('customer not found');
            }
            (new AddressRepository($pdo))->insert($a);
        });
        return new Result(true, 'Address saved', ['address_id' => $a->addressId]);
    }

    public function updateAddress(array $data): Result
    {
        $id = $this->db->transaction(function (PDO $pdo) use ($data) {
            $old = $this->ownedAddress($pdo, $data);
            $repo = new AddressRepository($pdo);
            if ($repo->countOrders($old->addressId, true)) {
                throw new BusinessRuleError('this address is used by an active order and cannot be changed');
            }
            $new = $this->addressFrom($data, $old->customerId);
            $new->addressId = $old->addressId;
            $repo->update($new);
            return $new->addressId;
        });
        return new Result(true, 'Address updated', ['address_id' => $id]);
    }

    /** An address of an active order is kept; one used only by finished orders is archived so the order
     *  history stays readable; an unused address is deleted. */
    public function deleteAddress(array $data): Result
    {
        $outcome = $this->db->transaction(function (PDO $pdo) use ($data) {
            $a = $this->ownedAddress($pdo, $data);
            $repo = new AddressRepository($pdo);
            if ($repo->countOrders($a->addressId, true)) {
                throw new BusinessRuleError('this address is used by an active order and cannot be deleted');
            }
            if ($repo->countOrders($a->addressId, false)) {
                $repo->archive($a->addressId);
                return 'archived';
            }
            $repo->delete($a->addressId);
            return 'deleted';
        });
        return new Result(true, 'Address ' . $outcome, ['outcome' => $outcome]);
    }
}
