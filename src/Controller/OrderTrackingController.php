<?php
declare(strict_types=1);

namespace SaigonBite\Controller;

use PDO;
use SaigonBite\Database;
use SaigonBite\Error\AuthorizationError;
use SaigonBite\Error\BusinessRuleError;
use SaigonBite\Error\ValidationError;
use SaigonBite\Repository\AddressRepository;
use SaigonBite\Repository\AuditLogRepository;
use SaigonBite\Repository\ComplaintRepository;
use SaigonBite\Repository\DeliveryRepository;
use SaigonBite\Repository\OrderRepository;
use SaigonBite\Repository\PaymentRepository;
use SaigonBite\Repository\RatingRepository;
use SaigonBite\Result;
use SaigonBite\Service\Notifier;

/** Track an order, receive a receipt and rate the food and the delivery (customer). */
final class OrderTrackingController extends BaseController
{
    /** Payment states in which money was received, so a receipt can be issued. */
    public const PAID = ['AUTHORIZED', 'COLLECTED', 'REFUND_PENDING', 'REFUNDED', 'REFUND_FAILED'];

    private const LABELS = [
        'CONFIRM' => 'The kitchen accepted your order', 'REJECT' => 'The kitchen rejected your order',
        'CANCEL' => 'You cancelled the order', 'EDIT' => 'You changed the order',
        'PREPARE' => 'The kitchen started cooking', 'READY' => 'Ready, waiting for a shipper',
        'PICK_UP' => 'Picked up by the shipper, on the way', 'DELIVER' => 'Delivered',
        'DELIVERY_FAIL' => 'Delivery failed',
    ];

    protected array $actions = ['track' => 'track', 'receipt' => 'receipt', 'rate' => 'rate'];

    public function __construct(Database $db, array $config, private Notifier $notifier)
    {
        parent::__construct($db, $config);
    }

    private function ownOrder(PDO $pdo, array $d): array
    {
        $order = (new OrderRepository($pdo))->detail((int) ($d['order_id'] ?? 0));
        if (!$order || (int) $order['customer_id'] !== (int) ($d['customer_id'] ?? 0)) {
            throw new AuthorizationError('order not found for this customer');
        }
        return $order;
    }

    /** Everything the order page shows after placing: progress, timeline, delivery, receipt, rating and complaint. */
    public function track(array $data): Result
    {
        $out = $this->db->transaction(function (PDO $pdo) use ($data) {
            $order = $this->ownOrder($pdo, $data);
            $id = (int) $order['order_id'];
            $payment = (new PaymentRepository($pdo))->findByOrder($id);
            $delivery = (new DeliveryRepository($pdo))->findByOrder($id);
            $rating = (new RatingRepository($pdo))->findByOrder($id);
            $complaint = (new ComplaintRepository($pdo))->findByOrder($id);
            $timeline = [['at' => $order['created_at'], 'label' => 'Order placed']];
            $seen = [];
            foreach ((new AuditLogRepository($pdo))->forEntity('CustomerOrder', $id) as $a) {
                if (isset(self::LABELS[$a['action']])) {
                    $timeline[] = ['at' => $a['changed_at'], 'label' => self::LABELS[$a['action']]];
                    $seen[$a['action']] = true;
                }
            }
            if ($delivery && $delivery['picked_up_at'] && empty($seen['PICK_UP'])) {      // sample data without audit rows
                $timeline[] = ['at' => $delivery['picked_up_at'], 'label' => self::LABELS['PICK_UP']];
            }
            if ($delivery && $delivery['delivered_at'] && empty($seen['DELIVER'])) {
                $timeline[] = ['at' => $delivery['delivered_at'], 'label' => self::LABELS['DELIVER']];
            }
            if ($rating) {
                $timeline[] = ['at' => $rating['created_at'], 'label' => 'You rated the order'];
            }
            if ($complaint) {
                $timeline[] = ['at' => $complaint['created_at'], 'label' => 'You sent a complaint'];
                if ($complaint['decided_at']) {
                    $timeline[] = ['at' => $complaint['decided_at'], 'label' => 'Your complaint was answered'];
                }
            }
            usort($timeline, fn ($a, $b) => strcmp((string) $a['at'], (string) $b['at']));
            return [
                'order' => $order, 'payment' => $payment, 'delivery' => $delivery, 'rating' => $rating, 'complaint' => $complaint,
                'timeline' => $timeline,
                'can_rate' => $order['status'] === 'DELIVERED' && $rating === null,
                'can_complain' => $complaint === null && $this->complaintOpenFor($order, $delivery),
                'has_receipt' => $payment !== null && in_array($payment['status'], self::PAID, true),
            ];
        });
        return new Result(true, 'Order ' . $out['order']['status'], $out);
    }

    /** A complaint is possible on a delivered or failed order, within the complaint window (A-15). */
    public function complaintOpenFor(array $order, ?array $delivery): bool
    {
        if (!in_array($order['status'], ['DELIVERED', 'DELIVERY_FAILED'], true)) {
            return false;
        }
        $end = ($delivery['delivered_at'] ?? null) ?: $order['updated_at'];
        $hours = (int) ($this->config['complaint_window_hours'] ?? 48);
        return ($this->db->now()->getTimestamp() - strtotime((string) $end)) <= $hours * 3600;
    }

    /** Receipt of a paid order (online payment authorized or cash collected), with any refund. */
    public function receipt(array $data): Result
    {
        $out = $this->db->transaction(function (PDO $pdo) use ($data) {
            $order = $this->ownOrder($pdo, $data);
            $id = (int) $order['order_id'];
            $payment = (new PaymentRepository($pdo))->findByOrder($id);
            if ($payment === null || !in_array($payment['status'], self::PAID, true)) {
                throw new BusinessRuleError('a receipt is issued once the order is paid (online, or cash at delivery)');
            }
            $address = (new AddressRepository($pdo))->findById((int) $order['address_id']);
            $st = $pdo->prepare('SELECT full_name, customer_type FROM Customer WHERE customer_id = ?');
            $st->execute([(int) $order['customer_id']]);
            $customer = $st->fetch();
            $st = $pdo->prepare('SELECT code FROM Voucher WHERE voucher_id = ?');
            $st->execute([(int) ($order['voucher_id'] ?? 0)]);
            return ['order' => $order, 'lines' => (new OrderRepository($pdo))->linesWithNames($id), 'payment' => $payment,
                'address' => $address, 'customer' => $customer, 'voucher' => $st->fetchColumn() ?: null,
                'delivery' => (new DeliveryRepository($pdo))->findByOrder($id),
                'receipt_no' => sprintf('SB-%06d', $id)];
        });
        return new Result(true, 'Receipt ' . $out['receipt_no'], $out);
    }

    /** Rate a delivered order once: food and delivery from 1 to 5 stars, optional comment. */
    public function rate(array $data): Result
    {
        $food = filter_var($data['food_rating'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 5]]);
        $del = filter_var($data['delivery_rating'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 5]]);
        $comment = trim((string) ($data['comment'] ?? ''));
        $errors = [];
        if ($food === false) {
            $errors[] = 'rate the food from 1 to 5 stars';
        }
        if ($del === false) {
            $errors[] = 'rate the delivery from 1 to 5 stars';
        }
        if (mb_strlen($comment) > 500) {
            $errors[] = 'the comment can have at most 500 characters';
        }
        if ($errors) {
            throw new ValidationError($errors);
        }
        $order = $this->db->transaction(function (PDO $pdo) use ($data, $food, $del, $comment) {
            $order = $this->ownOrder($pdo, $data);
            if ($order['status'] !== 'DELIVERED') {
                throw new BusinessRuleError('only a delivered order can be rated');
            }
            $ratings = new RatingRepository($pdo);
            if ($ratings->findByOrder((int) $order['order_id'])) {
                throw new BusinessRuleError('you have already rated this order');
            }
            $rid = $ratings->insert((int) $order['order_id'], (int) $order['customer_id'], $food, $del, $comment === '' ? null : $comment);
            $this->audit($pdo, 'CUSTOMER', (int) $order['customer_id'], 'Rating', $rid, 'RATE', "order {$order['order_id']}: food $food, delivery $del");
            return $order;
        });
        $this->notifier->notify('kitchen:' . $order['hub_id'], "order {$order['order_id']} was rated: food $food/5, delivery $del/5");
        return new Result(true, 'Thank you for rating your order', ['food_rating' => $food, 'delivery_rating' => $del]);
    }
}
