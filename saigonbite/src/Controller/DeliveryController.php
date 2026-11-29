<?php
declare(strict_types=1);

namespace SaigonBite\Controller;

use PDO;
use SaigonBite\Database;
use SaigonBite\Error\AuthorizationError;
use SaigonBite\Error\BusinessRuleError;
use SaigonBite\Error\ValidationError;
use SaigonBite\Money;
use SaigonBite\Repository\DeliveryRepository;
use SaigonBite\Repository\HubRepository;
use SaigonBite\Repository\OrderRepository;
use SaigonBite\Repository\PaymentRepository;
use SaigonBite\Result;
use SaigonBite\Service\Notifier;

/** Deliver an order (shipper): pick up a ready order, deliver it and confirm the cash, or report a failed delivery. */
final class DeliveryController extends BaseController
{
    public const FAILURE_REASONS = [
        'NO_ANSWER'       => 'Customer did not answer the phone or the door',
        'ADDRESS_UNFOUND' => 'Address could not be found',
        'REFUSED'         => 'Customer refused the order',
        'CANNOT_PAY'      => 'Customer could not pay cash',
        'OTHER'           => 'Other problem',
    ];

    protected array $actions = [
        'list' => 'listDeliveries', 'pick_up' => 'pickUp', 'deliver' => 'deliver', 'report_failure' => 'reportFailure',
    ];

    public function __construct(Database $db, array $config, private Notifier $notifier)
    {
        parent::__construct($db, $config);
    }

    /** Shipper + locked order + delivery; a shipper linked to a hub only handles that hub's orders (A-08). */
    private function context(PDO $pdo, array $d): array
    {
        $shipper = $this->requireStaff($pdo, $d['staff_id'] ?? null, 'SHIPPER');
        $order = (new OrderRepository($pdo))->findById((int) ($d['order_id'] ?? 0), true);
        if ($order === null || ($shipper['hub_id'] !== null && $order->hubId !== (int) $shipper['hub_id'])) {
            throw new AuthorizationError('this order does not belong to your hub');
        }
        $delivery = (new DeliveryRepository($pdo))->findByOrder($order->orderId, true);
        return [$shipper, $order, $delivery];
    }

    /** Ready orders to pick up, deliveries in progress and the shipper's recent history. */
    public function listDeliveries(array $data): Result
    {
        $lists = $this->db->transaction(function (PDO $pdo) use ($data) {
            $shipper = $this->requireStaff($pdo, $data['staff_id'] ?? null, 'SHIPPER');
            $repo = new DeliveryRepository($pdo);
            $hubId = $shipper['hub_id'] === null ? null : (int) $shipper['hub_id'];
            return ['ready' => $repo->listReady($hubId), 'mine' => $repo->listActiveForShipper((int) $shipper['staff_id']),
                'history' => $repo->listHistoryForShipper((int) $shipper['staff_id'])];
        });
        return new Result(true, count($lists['ready']) . ' order(s) ready for pick-up', $lists);
    }

    /** READY -> PICKED_UP: the order leaves the kitchen, so its kitchen capacity is released. */
    public function pickUp(array $data): Result
    {
        $order = $this->db->transaction(function (PDO $pdo) use ($data) {
            [$shipper, $order, $delivery] = $this->context($pdo, $data);
            $sid = (int) $shipper['staff_id'];
            if ($delivery === null || $order->status !== 'READY') {
                throw new BusinessRuleError('this order is not ready for pick-up');
            }
            if (!(new DeliveryRepository($pdo))->pickUp($order->orderId, $sid)) {
                throw new BusinessRuleError('another shipper has already picked up this order');
            }
            (new OrderRepository($pdo))->updateStatusIf($order->orderId, ['READY'], 'PICKED_UP');
            (new HubRepository($pdo))->releaseCapacity($order->hubId, $order->loadUnits);
            $this->audit($pdo, 'STAFF', $sid, 'CustomerOrder', $order->orderId, 'PICK_UP');
            return $order;
        });
        $this->notifier->notify('customer:' . $order->customerId, "your order {$order->orderId} is on the way");
        return new Result(true, "Order {$order->orderId} picked up; it is now on the way", ['status' => 'PICKED_UP']);
    }

    /** PICKED_UP -> DELIVERED. A cash order is only delivered when the shipper confirms the cash collected. */
    public function deliver(array $data): Result
    {
        [$order, $cash] = $this->db->transaction(function (PDO $pdo) use ($data) {
            [$shipper, $order, $delivery] = $this->context($pdo, $data);
            $sid = (int) $shipper['staff_id'];
            if ($order->status !== 'PICKED_UP' || $delivery === null || (int) $delivery['shipper_id'] !== $sid) {
                throw new BusinessRuleError('you are not carrying this order');
            }
            $pays = new PaymentRepository($pdo);
            $pay = $pays->findByOrder($order->orderId);
            $cash = $pay !== null && $pay['method'] === 'CASH';
            if ($cash && empty($data['cash_collected'])) {
                throw new ValidationError(['confirm that you collected ' . Money::vnd($pay['amount']) . ' VND in cash']);
            }
            if (!$cash && ($pay === null || $pay['status'] !== 'AUTHORIZED')) {
                throw new BusinessRuleError('the online payment of this order is not confirmed; contact the office');
            }
            (new DeliveryRepository($pdo))->markDelivered($order->orderId, $sid);
            (new OrderRepository($pdo))->updateStatusIf($order->orderId, ['PICKED_UP'], 'DELIVERED');
            if ($cash) {
                $pays->update($order->orderId, ['status' => 'COLLECTED']);
            }
            $this->audit($pdo, 'STAFF', $sid, 'CustomerOrder', $order->orderId, 'DELIVER', $cash ? 'cash collected' : 'paid online');
            return [$order, $cash];
        });
        $this->notifier->notify('customer:' . $order->customerId, "your order {$order->orderId} was delivered. Enjoy your meal and rate it!");
        return new Result(true, "Order {$order->orderId} delivered" . ($cash ? ' and cash collected' : ''), ['status' => 'DELIVERED']);
    }

    /** PICKED_UP -> DELIVERY_FAILED with a reason. Unpaid cash is voided; an online payment stays with the office,
     *  which decides on a refund if the customer complains (A-14). */
    public function reportFailure(array $data): Result
    {
        $code = (string) ($data['reason'] ?? '');
        if (!isset(self::FAILURE_REASONS[$code])) {
            throw new ValidationError(['choose why the delivery failed']);
        }
        $note = trim((string) ($data['note'] ?? ''));
        if ($code === 'OTHER' && $note === '') {
            throw new ValidationError(['describe the problem']);
        }
        $reason = substr(self::FAILURE_REASONS[$code] . ($note !== '' ? ': ' . $note : ''), 0, 255);
        $order = $this->db->transaction(function (PDO $pdo) use ($data, $reason) {
            [$shipper, $order, $delivery] = $this->context($pdo, $data);
            $sid = (int) $shipper['staff_id'];
            if ($order->status !== 'PICKED_UP' || $delivery === null || (int) $delivery['shipper_id'] !== $sid) {
                throw new BusinessRuleError('you are not carrying this order');
            }
            (new DeliveryRepository($pdo))->markFailed($order->orderId, $sid, $reason);
            (new OrderRepository($pdo))->updateStatusIf($order->orderId, ['PICKED_UP'], 'DELIVERY_FAILED');
            $pays = new PaymentRepository($pdo);
            $pay = $pays->findByOrder($order->orderId);
            if ($pay !== null && $pay['method'] === 'CASH' && $pay['status'] === 'CASH_DUE') {
                $pays->update($order->orderId, ['status' => 'VOIDED']);
            }
            $this->audit($pdo, 'STAFF', $sid, 'CustomerOrder', $order->orderId, 'DELIVERY_FAIL', substr($reason, 0, 200));
            return $order;
        });
        $this->notifier->notify('customer:' . $order->customerId, "the delivery of your order {$order->orderId} failed: $reason");
        $this->notifier->notify('office', "delivery of order {$order->orderId} failed");
        return new Result(true, "Failed delivery of order {$order->orderId} reported", ['status' => 'DELIVERY_FAILED']);
    }
}
