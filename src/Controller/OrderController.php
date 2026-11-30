<?php
declare(strict_types=1);

namespace SaigonBite\Controller;

use DateTimeImmutable;
use PDO;
use SaigonBite\Database;
use SaigonBite\Domain\Address;
use SaigonBite\Domain\Hub;
use SaigonBite\Domain\Order;
use SaigonBite\Domain\OrderLine;
use SaigonBite\Domain\PriceCalculator;
use SaigonBite\Error\AuthorizationError;
use SaigonBite\Error\BusinessRuleError;
use SaigonBite\Error\CapacityError;
use SaigonBite\Error\ValidationError;
use SaigonBite\Money;
use SaigonBite\Repository\AddressRepository;
use SaigonBite\Repository\CustomerAccountRepository;
use SaigonBite\Repository\DeliveryRepository;
use SaigonBite\Repository\HubRepository;
use SaigonBite\Repository\MenuItemRepository;
use SaigonBite\Repository\OrderRepository;
use SaigonBite\Repository\PaymentRepository;
use SaigonBite\Repository\VoucherRepository;
use SaigonBite\Result;
use SaigonBite\Service\Notifier;
use SaigonBite\Service\PaymentGateway;

/** Place (UC2), cancel / edit (UC3), confirm / reject (UC4), prepare and mark ready: the design class OrderController. */
final class OrderController extends BaseController
{
    protected array $actions = [
        'quote' => 'quoteOrder', 'place' => 'placeOrder', 'retry_payment' => 'retryPayment',
        'cancel' => 'cancelOrder', 'edit' => 'editOrder',
        'list_pending' => 'listPendingOrders', 'confirm' => 'confirmOrder', 'reject' => 'rejectOrder',
        'flag_overdue' => 'flagOverdue',
        'list_in_kitchen' => 'listInKitchen', 'start_preparing' => 'startPreparing', 'mark_ready' => 'markReady',
    ];
    /** @var callable */
    private $clock;
    private PriceCalculator $pricing;

    public function __construct(Database $db, array $config, private PaymentGateway $gateway,
                                private Notifier $notifier, ?callable $clock = null)
    {
        parent::__construct($db, $config);
        $this->clock = $clock ?? fn () => $this->db->now();
        $this->pricing = new PriceCalculator($config);
    }

    private function now(): DateTimeImmutable
    {
        return ($this->clock)();
    }

    // ------------------------------------------------------------- shared pricing / validation
    /** UC2 steps 4-6 and UC3 step 5: availability, distance, voucher, itemised price. Returns a priced, unsaved Order. */
    private function buildOrder(PDO $pdo, int $customerId, Hub $hub, Address $address, array $items,
                                ?string $voucherCode, DateTimeImmutable $now): Order
    {
        if (!$items) {
            throw new ValidationError(['select at least one item']);
        }
        $wanted = [];
        foreach ($items as $it) {
            $qty = (int) ($it['quantity'] ?? 0);
            if ($qty <= 0) {
                throw new ValidationError(['quantity must be at least 1']);
            }
            $id = (int) ($it['item_id'] ?? 0);
            $wanted[$id] = ($wanted[$id] ?? 0) + $qty;
        }
        $found = (new MenuItemRepository($pdo))->findOrderable(array_keys($wanted));
        $missing = array_diff(array_keys($wanted), array_keys($found));
        if ($missing) {
            $names = (new MenuItemRepository($pdo))->namesOf($missing);
            throw new BusinessRuleError('item(s) not available: ' . implode(', ', array_map(fn ($id) => $names[$id] ?? "#$id", $missing)));
        }
        $distance = $hub->distanceKm($address, (float) $this->config['detour_factor']);
        if ($distance > $hub->maxDeliveryKm) {                                              // FR6
            throw new BusinessRuleError("the address is $distance km away; the maximum for this hub is {$hub->maxDeliveryKm} km");
        }
        $voucher = null;
        if ($voucherCode !== null && trim($voucherCode) !== '') {
            $voucher = (new VoucherRepository($pdo))->findByCode(trim($voucherCode));
            if ($voucher === null) {
                throw new BusinessRuleError('unknown voucher code');
            }
        }
        $lines = [];
        foreach ($wanted as $id => $qty) {
            $lines[] = new OrderLine($id, $qty, (float) $found[$id]['price']);
        }
        $p = $this->pricing->price($lines, $distance, $voucher, $now);
        return new Order(null, $customerId, $hub->hubId, $address->addressId, $voucher?->voucherId, 'PENDING_REVIEW',
            $distance, $p['subtotal'], $p['delivery_fee'], $p['surcharge'], $p['discount'], $p['total'], $p['load_units'],
            null, $lines);
    }

    /** @return array{0:\SaigonBite\Domain\Customer,1:Hub,2:Address} */
    private function context(PDO $pdo, array $d): array
    {
        $customer = (new CustomerAccountRepository($pdo))->findById((int) ($d['customer_id'] ?? 0));
        if (!$customer || $customer->status !== 'ACTIVE') {
            throw new AuthorizationError('customer is not registered');
        }
        $hub = (new HubRepository($pdo))->findById((int) ($d['hub_id'] ?? 0));
        $address = (new AddressRepository($pdo))->findById((int) ($d['address_id'] ?? 0));
        if ($hub === null) {
            throw new BusinessRuleError('hub not found');
        }
        if ($address === null || $address->customerId !== $customer->customerId || $address->status !== 'ACTIVE') {
            throw new BusinessRuleError('choose one of your saved delivery addresses');
        }
        return [$customer, $hub, $address];
    }

    private function refuseIfBusy(PDO $pdo, Hub $hub): void
    {
        if (!$hub->isOpen()) {                                                              // FR7
            $alt = (new HubRepository($pdo))->findQuieter($hub->hubId);
            throw new CapacityError("{$hub->hubName} is too busy to take new orders; try a quieter hub", $alt);
        }
    }

    // ------------------------------------------------------------- UC2 (524k0034)
    /** Shows the full price before the customer confirms (UC2 step 6). */
    public function quoteOrder(array $data): Result
    {
        $now = $this->now();
        $o = $this->db->transaction(function (PDO $pdo) use ($data, $now) {
            [$customer, $hub, $address] = $this->context($pdo, $data);
            $this->refuseIfBusy($pdo, $hub);
            return $this->buildOrder($pdo, $customer->customerId, $hub, $address, $data['items'] ?? [], $data['voucher_code'] ?? null, $now);
        });
        return new Result(true, 'Price calculated', [
            'distance_km' => $o->distanceKm, 'subtotal' => $o->subtotal, 'delivery_fee' => $o->deliveryFee,
            'surcharge' => $o->surcharge, 'discount' => $o->discount, 'total' => $o->total, 'load_units' => $o->loadUnits,
        ]);
    }

    /** UC2 steps 7-10 - author 524k0034. Capacity is reserved and the order saved in one transaction
     *  (a failure leaves nothing behind); the external payment call is made after the commit. */
    public function placeOrder(array $data): Result
    {
        $now = $this->now();
        $method = $data['payment_method'] ?? '';
        if (!in_array($method, ['CASH', 'ONLINE'], true)) {
            throw new ValidationError(['payment method must be CASH or ONLINE']);
        }
        $online = $method === 'ONLINE';
        [$order, $payMethod] = $this->db->transaction(function (PDO $pdo) use ($data, $now, $online) {
            [$customer, $hub, $address] = $this->context($pdo, $data);
            $this->refuseIfBusy($pdo, $hub);
            $order = $this->buildOrder($pdo, $customer->customerId, $hub, $address,
                $data['items'] ?? [], $data['voucher_code'] ?? null, $now);
            $hubs = new HubRepository($pdo);
            if (!$hubs->reserveCapacity($hub->hubId, $order->loadUnits)) {                  // NFR2
                throw new CapacityError("the hub cannot take {$order->loadUnits} more dish(es) right now",
                    $hubs->findQuieter($hub->hubId));
            }
            $order->status = $online ? 'PENDING_PAYMENT' : 'PENDING_REVIEW';
            (new OrderRepository($pdo))->insert($order);
            $payMethod = $online ? $customer->onlinePaymentMethod($this->config['online_option']) : 'CASH';
            (new PaymentRepository($pdo))->insert($order->orderId, $payMethod, Money::dec($order->total),
                $online ? 'PENDING' : 'CASH_DUE');
            $this->audit($pdo, 'CUSTOMER', $customer->customerId, 'CustomerOrder', $order->orderId,
                'PLACE', $payMethod);
            return [$order, $payMethod];
        });
        $status = 'CASH_DUE';
        if ($online) {
            [$status, $reference] = $this->gateway->charge($order->orderId, $order->total, $payMethod);
            $this->db->transaction(function (PDO $pdo) use ($order, $status, $reference) {
                // DECLINED / TIMEOUT: the customer may retry or pay cash
                $to = $status === 'AUTHORIZED' ? 'PENDING_REVIEW' : 'PAYMENT_FAILED';
                (new OrderRepository($pdo))->updateStatusIf($order->orderId, ['PENDING_PAYMENT'], $to);
                (new PaymentRepository($pdo))->update($order->orderId,
                    ['status' => $status, 'gateway_ref' => $reference]);
                $order->status = $to;
            });
        }
        $this->notifier->notify('kitchen:' . $order->hubId, 'new order ' . $order->orderId);
        $ok = $order->status === 'PENDING_REVIEW';
        $message = $ok ? 'Order placed' : 'Payment ' . strtolower($status) . '; you can retry online or pay cash';
        return new Result($ok, $message,
            ['order_id' => $order->orderId, 'status' => $order->status, 'total' => $order->total]);
    }

    /** UC2 state diagram: from "Payment failed" the customer retries online or chooses cash. */
    public function retryPayment(array $data): Result
    {
        $cash = ($data['payment_method'] ?? '') === 'CASH';
        [$order, $method] = $this->db->transaction(function (PDO $pdo) use ($data, $cash) {
            $order = (new OrderRepository($pdo))->findById((int) ($data['order_id'] ?? 0), true);
            if (!$order || $order->customerId !== (int) ($data['customer_id'] ?? 0)) {
                throw new AuthorizationError('order not found for this customer');
            }
            if ($order->status !== 'PAYMENT_FAILED') {
                throw new BusinessRuleError('only an order with a failed payment can be retried');
            }
            $pays = new PaymentRepository($pdo);
            $pay = $pays->findByOrder($order->orderId);
            if ($cash) {
                $pays->update($order->orderId, ['method' => 'CASH', 'status' => 'CASH_DUE', 'gateway_ref' => null]);
                (new OrderRepository($pdo))->updateStatusIf($order->orderId, ['PAYMENT_FAILED'], 'PENDING_REVIEW');
            }
            return [$order, $pay['method']];
        });
        if ($cash) {
            return new Result(true, 'Switched to cash on delivery', ['status' => 'PENDING_REVIEW']);
        }
        [$status, $reference] = $this->gateway->charge($order->orderId, $order->total, $method);
        $this->db->transaction(function (PDO $pdo) use ($order, $status, $reference) {
            if ($status === 'AUTHORIZED') {
                (new OrderRepository($pdo))->updateStatusIf($order->orderId, ['PAYMENT_FAILED'], 'PENDING_REVIEW');
            }
            (new PaymentRepository($pdo))->update($order->orderId, ['status' => $status, 'gateway_ref' => $reference]);
        });
        return new Result($status === 'AUTHORIZED', 'Payment ' . strtolower($status),
            ['status' => $status === 'AUTHORIZED' ? 'PENDING_REVIEW' : 'PAYMENT_FAILED']);
    }

    // ------------------------------------------------------------- UC3 (524k0034)
    /** UC3 pre-conditions: the customer owns the order, it is in an eligible state and inside the change
     *  window (A-02). The row is locked so a kitchen decision cannot interleave. */
    private function ownChangeableOrder(PDO $pdo, array $d, DateTimeImmutable $now, bool $forCancel = false): Order
    {
        $order = (new OrderRepository($pdo))->findById((int) ($d['order_id'] ?? 0), true);
        if (!$order || $order->customerId !== (int) ($d['customer_id'] ?? 0)) {
            throw new AuthorizationError('order not found for this customer');
        }
        $window = (int) $this->config['change_window_minutes'];
        if (!($forCancel ? $order->canBeCancelled($now, $window) : $order->canBeChanged($now, $window))) {
            throw new BusinessRuleError("this order can no longer be changed (state {$order->status} or change window over)");
        }
        return $order;
    }

    /** Shared by UC3 cancel and UC4 reject (A-04): online paid orders are refunded in full, cash and unpaid orders
     *  are voided. A refund that fails stays REFUND_PENDING. Returns a message. */
    private function settlePayment(PDO $pdo, Order $order): string
    {
        $pays = new PaymentRepository($pdo);
        $pay = $pays->findByOrder($order->orderId);
        if ($pay === null) {
            return 'no payment to settle';
        }
        if ($pay['method'] === 'CASH' || in_array($pay['status'], ['PENDING', 'DECLINED', 'TIMEOUT'], true)) {
            $pays->update($order->orderId, ['status' => 'VOIDED']);
            return 'payment voided';
        }
        $pays->update($order->orderId, ['status' => 'REFUND_PENDING', 'refund_amount' => $pay['amount']]);
        if ($this->gateway->refund($pay['gateway_ref'], (float) $pay['amount'])) {
            $pays->update($order->orderId, ['status' => 'REFUNDED']);
            return 'refund of ' . Money::vnd($pay['amount']) . ' completed';
        }
        return 'refund of ' . Money::vnd($pay['amount']) . ' requested and still pending';
    }

    /** UC3 flow 4a - author 524k0034. */
    public function cancelOrder(array $data): Result
    {
        $now = $this->now();
        [$order, $refund] = $this->db->transaction(function (PDO $pdo) use ($data, $now) {
            $order = $this->ownChangeableOrder($pdo, $data, $now, true);
            $orders = new OrderRepository($pdo);
            if (!$orders->updateStatusIf($order->orderId, Order::CHANGEABLE, 'CANCELLED', 'cancel_reason',
                    mb_substr(trim((string) ($data['reason'] ?? '')), 0, 255) ?: 'customer request')) {
                throw new BusinessRuleError('this order can no longer be cancelled');
            }
            (new HubRepository($pdo))->releaseCapacity($order->hubId, $order->loadUnits);          // FR11
            $refund = $this->settlePayment($pdo, $order);
            $this->audit($pdo, 'CUSTOMER', $order->customerId, 'CustomerOrder', $order->orderId,
                'CANCEL');
            return [$order, $refund];
        });
        $this->notifier->notify('kitchen:' . $order->hubId, "order {$order->orderId} cancelled");
        return new Result(true, 'Order cancelled; ' . $refund, ['status' => 'CANCELLED']);
    }

    /** UC3 flow 4b-6 - author 524k0034. Revalidate and reprice; on any failure the transaction rolls back
     *  and the original order stays unchanged. */
    public function editOrder(array $data): Result
    {
        $now = $this->now();
        [$old, $new] = $this->db->transaction(function (PDO $pdo) use ($data, $now) {
            $old = $this->ownChangeableOrder($pdo, $data, $now);
            $hubs = new HubRepository($pdo);
            $hub = $hubs->findById($old->hubId, true);
            $address = (new AddressRepository($pdo))->findById((int) (($data['address_id'] ?? 0) ?: $old->addressId));
            if ($address === null || $address->customerId !== $old->customerId || $address->status !== 'ACTIVE') {
                throw new BusinessRuleError('choose one of your saved delivery addresses');
            }
            if (array_key_exists('voucher_code', $data)) {
                $code = $data['voucher_code'];
            } else {
                $code = $old->voucherId ? (new VoucherRepository($pdo))->findById($old->voucherId)?->code : null;
            }
            $items = $data['items'] ?? array_map(fn (OrderLine $l) => ['item_id' => $l->itemId, 'quantity' => $l->quantity], $old->lines);
            $new = $this->buildOrder($pdo, $old->customerId, $hub, $address, $items, $code, $now);
            $delta = $new->loadUnits - $old->loadUnits;
            if ($delta > 0) {
                $this->refuseIfBusy($pdo, $hub);
                if (!$hubs->reserveCapacity($hub->hubId, $delta)) {
                    throw new CapacityError("the hub cannot take $delta more dish(es)");
                }
            } elseif ($delta < 0) {
                $hubs->releaseCapacity($hub->hubId, -$delta);
            }
            $pays = new PaymentRepository($pdo);
            $pay = $pays->findByOrder($old->orderId);
            if ($pay && $pay['status'] === 'AUTHORIZED' && Money::dec($new->total) !== Money::dec($old->total)) {
                throw new BusinessRuleError('the order is already paid online; the total cannot change. Cancel it and place a new order');
            }
            $new->orderId = $old->orderId;
            $orders = new OrderRepository($pdo);
            $orders->update($new);
            $orders->replaceLines($new->orderId, $new->lines);
            if ($pay && $pay['status'] !== 'AUTHORIZED') {
                $pays->update($new->orderId, ['amount' => Money::dec($new->total)]);
            }
            $this->audit($pdo, 'CUSTOMER', $old->customerId, 'CustomerOrder', $old->orderId, 'EDIT');
            return [$old, $new];
        });
        $this->notifier->notify('kitchen:' . $old->hubId, "order {$old->orderId} was edited");
        return new Result(true, 'Order updated', ['total' => $new->total, 'load_units' => $new->loadUnits]);
    }

    // ------------------------------------------------------------- UC4 (524k0012)
    /** @return array{0:array,1:?Order} */
    private function kitchenStaffOf(PDO $pdo, mixed $staffId, ?int $orderId = null): array
    {
        $staff = $this->requireStaff($pdo, $staffId, 'KITCHEN_STAFF');
        if ($orderId === null) {
            return [$staff, null];
        }
        $order = (new OrderRepository($pdo))->findById($orderId, true);
        if ($order === null || $order->hubId !== (int) $staff['hub_id']) {                           // A-08, NFR4
            throw new AuthorizationError('this order does not belong to your hub');
        }
        return [$staff, $order];
    }

    /** UC4 flow 1 - author 524k0012. */
    public function listPendingOrders(array $data): Result
    {
        $rows = $this->db->transaction(function (PDO $pdo) use ($data) {
            [$staff] = $this->kitchenStaffOf($pdo, $data['staff_id'] ?? null);
            return (new OrderRepository($pdo))->listForHub((int) $staff['hub_id'], Order::AWAITING_KITCHEN);
        });
        return new Result(true, count($rows) . ' pending order(s)', ['orders' => $rows]);
    }

    /** UC4 flow 4-5a - author 524k0012. */
    public function confirmOrder(array $data): Result
    {
        $order = $this->db->transaction(function (PDO $pdo) use ($data) {
            [$staff, $order] = $this->kitchenStaffOf($pdo, $data['staff_id'] ?? null, (int) ($data['order_id'] ?? 0));
            if (!(new OrderRepository($pdo))->updateStatusIf($order->orderId, Order::AWAITING_KITCHEN, 'ACCEPTED')) {
                throw new BusinessRuleError('the order is no longer pending (it was cancelled or already decided)');
            }
            $this->audit($pdo, 'STAFF', (int) $staff['staff_id'], 'CustomerOrder', $order->orderId, 'CONFIRM');
            return $order;
        });
        $this->notifier->notify('customer:' . $order->customerId, "your order {$order->orderId} was accepted");
        return new Result(true, 'Order confirmed', ['status' => 'ACCEPTED']);
    }

    /** UC4 flow 4-5b - author 524k0012: reason required, capacity released, refund if paid. */
    public function rejectOrder(array $data): Result
    {
        $reason = trim((string) ($data['reason'] ?? ''));
        if ($reason === '') {
            throw new ValidationError(['a reason is required to reject an order']);
        }
        if (mb_strlen($reason) > 255) {
            throw new ValidationError(['the reason can have at most 255 characters']);
        }
        [$order, $refund] = $this->db->transaction(function (PDO $pdo) use ($data, $reason) {
            [$staff, $order] = $this->kitchenStaffOf($pdo, $data['staff_id'] ?? null,
                (int) ($data['order_id'] ?? 0));
            if (!(new OrderRepository($pdo))->updateStatusIf($order->orderId, Order::AWAITING_KITCHEN,
                    'REJECTED', 'reject_reason', $reason)) {
                throw new BusinessRuleError('the order is no longer pending '
                    . '(it was cancelled or already decided)');
            }
            (new HubRepository($pdo))->releaseCapacity($order->hubId, $order->loadUnits);
            $refund = $this->settlePayment($pdo, $order);
            $this->audit($pdo, 'STAFF', (int) $staff['staff_id'], 'CustomerOrder', $order->orderId,
                'REJECT', mb_substr($reason, 0, 200));
            return [$order, $refund];
        });
        $this->notifier->notify('customer:' . $order->customerId,
            "your order {$order->orderId} was rejected: $reason");
        return new Result(true, 'Order rejected; ' . $refund, ['status' => 'REJECTED']);
    }

    /** Temporal event T1 (FR15, A-06): run by a scheduler every minute (the kitchen page also calls it). */
    public function flagOverdue(array $data = []): Result
    {
        $rows = $this->db->transaction(fn (PDO $pdo) => (new OrderRepository($pdo))->flagOverdue((int) $this->config['overdue_after_minutes']));
        foreach ($rows as $r) {
            $this->notifier->notify('kitchen:' . $r['hub_id'], "order {$r['order_id']} is overdue");
        }
        return new Result(true, count($rows) . ' order(s) flagged overdue', ['order_ids' => array_map('intval', array_column($rows, 'order_id'))]);
    }

    // ------------------------------------------------------------- prepare an order and mark it ready (kitchen staff)
    /** Orders of the hub that were accepted and have not left the kitchen yet, oldest first. */
    public function listInKitchen(array $data): Result
    {
        $rows = $this->db->transaction(function (PDO $pdo) use ($data) {
            [$staff] = $this->kitchenStaffOf($pdo, $data['staff_id'] ?? null);
            return (new OrderRepository($pdo))->listForHub((int) $staff['hub_id'], Order::IN_KITCHEN);
        });
        return new Result(true, count($rows) . ' order(s) in the kitchen', ['orders' => $rows]);
    }

    /** ACCEPTED -> PREPARING. From now on the customer can no longer cancel or edit the order. */
    public function startPreparing(array $data): Result
    {
        $order = $this->db->transaction(function (PDO $pdo) use ($data) {
            [$staff, $order] = $this->kitchenStaffOf($pdo, $data['staff_id'] ?? null, (int) ($data['order_id'] ?? 0));
            if (!(new OrderRepository($pdo))->updateStatusIf($order->orderId, ['ACCEPTED'], 'PREPARING')) {
                throw new BusinessRuleError('only an accepted order can be started (it may have been cancelled)');
            }
            $this->audit($pdo, 'STAFF', (int) $staff['staff_id'], 'CustomerOrder', $order->orderId, 'PREPARE');
            return $order;
        });
        $this->notifier->notify('customer:' . $order->customerId, "your order {$order->orderId} is being prepared");
        return new Result(true, "Order {$order->orderId} is being prepared", ['status' => 'PREPARING']);
    }

    /** PREPARING -> READY: a delivery is opened and all shippers are told the order can be picked up. */
    public function markReady(array $data): Result
    {
        $order = $this->db->transaction(function (PDO $pdo) use ($data) {
            [$staff, $order] = $this->kitchenStaffOf($pdo, $data['staff_id'] ?? null, (int) ($data['order_id'] ?? 0));
            if (!(new OrderRepository($pdo))->updateStatusIf($order->orderId, ['PREPARING'], 'READY')) {
                throw new BusinessRuleError('only an order that is being prepared can be marked ready');
            }
            (new DeliveryRepository($pdo))->createForOrder($order->orderId);
            $this->audit($pdo, 'STAFF', (int) $staff['staff_id'], 'CustomerOrder', $order->orderId, 'READY');
            return $order;
        });
        $this->notifier->notify('shippers', "order {$order->orderId} is ready for pick-up");
        $this->notifier->notify('customer:' . $order->customerId, "your order {$order->orderId} is ready and waits for a shipper");
        return new Result(true, "Order {$order->orderId} is ready for pick-up", ['status' => 'READY']);
    }
}
