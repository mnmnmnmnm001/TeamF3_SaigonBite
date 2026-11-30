<?php
declare(strict_types=1);

namespace SaigonBite\Controller;

use PDO;
use SaigonBite\Database;
use SaigonBite\Error\AuthorizationError;
use SaigonBite\Error\BusinessRuleError;
use SaigonBite\Error\ValidationError;
use SaigonBite\Money;
use SaigonBite\Repository\ComplaintRepository;
use SaigonBite\Repository\DeliveryRepository;
use SaigonBite\Repository\OrderRepository;
use SaigonBite\Repository\PaymentRepository;
use SaigonBite\Result;
use SaigonBite\Service\Notifier;
use SaigonBite\Service\PaymentGateway;

/** Complain about a wrong, late or failed order (customer) and handle the complaint with a refund decision (office staff). */
final class ComplaintController extends BaseController
{
    public const REASONS = [
        'WRONG_ITEM' => 'Wrong dish delivered', 'MISSING_ITEM' => 'A dish was missing', 'LATE' => 'The order arrived late',
        'QUALITY' => 'Food quality problem', 'NOT_DELIVERED' => 'The order was not delivered', 'OTHER' => 'Other problem',
    ];
    public const DECISIONS = ['NO_REFUND' => 'No refund', 'PARTIAL' => 'Partial refund', 'FULL' => 'Full refund'];

    protected array $actions = ['file' => 'fileComplaint', 'list' => 'listComplaints', 'decide' => 'decide'];

    public function __construct(Database $db, array $config, private PaymentGateway $gateway, private Notifier $notifier)
    {
        parent::__construct($db, $config);
    }

    /** Amount that can still be refunded: only money actually received (online authorized or cash collected). */
    public static function refundable(?array $payment): float
    {
        if ($payment === null || !in_array($payment['status'], ['AUTHORIZED', 'COLLECTED'], true)) {
            return 0.0;
        }
        return round((float) $payment['amount'] - (float) $payment['refund_amount'], 2);
    }

    // ------------------------------------------------------------- customer
    public function fileComplaint(array $data): Result
    {
        $reason = (string) ($data['reason'] ?? '');
        $text = trim((string) ($data['description'] ?? ''));
        $errors = [];
        if (!isset(self::REASONS[$reason])) {
            $errors[] = 'choose what went wrong';
        }
        if (mb_strlen($text) < 10) {
            $errors[] = 'describe the problem in a few words (at least 10 characters)';
        } elseif (mb_strlen($text) > 500) {
            $errors[] = 'the description can have at most 500 characters';
        }
        if ($errors) {
            throw new ValidationError($errors);
        }
        $order = $this->db->transaction(function (PDO $pdo) use ($data, $reason, $text) {
            $order = (new OrderRepository($pdo))->detail((int) ($data['order_id'] ?? 0));
            if (!$order || (int) $order['customer_id'] !== (int) ($data['customer_id'] ?? 0)) {
                throw new AuthorizationError('order not found for this customer');
            }
            $complaints = new ComplaintRepository($pdo);
            if ($complaints->findByOrder((int) $order['order_id'])) {
                throw new BusinessRuleError('you have already sent a complaint about this order');
            }
            $tracking = new OrderTrackingController($this->db, $this->config, $this->notifier);
            if (!$tracking->complaintOpenFor($order, (new DeliveryRepository($pdo))->findByOrder((int) $order['order_id']))) {
                throw new BusinessRuleError('a complaint can be sent only for a delivered or failed order, within '
                    . (int) ($this->config['complaint_window_hours'] ?? 48) . ' hours');
            }
            $cid = $complaints->insert((int) $order['order_id'], (int) $order['customer_id'], $reason, $text);
            $this->audit($pdo, 'CUSTOMER', (int) $order['customer_id'], 'Complaint', $cid, 'COMPLAIN', "order {$order['order_id']}: $reason");
            return $order;
        });
        $this->notifier->notify('office', "new complaint about order {$order['order_id']}");
        return new Result(true, 'Your complaint was sent; our office staff will answer soon', ['order_id' => (int) $order['order_id']]);
    }

    // ------------------------------------------------------------- office staff
    public function listComplaints(array $data): Result
    {
        $lists = $this->db->transaction(function (PDO $pdo) use ($data) {
            $this->requireStaff($pdo, $data['staff_id'] ?? null, 'OFFICE_STAFF');
            $repo = new ComplaintRepository($pdo);
            return ['open' => $repo->listOpen(), 'resolved' => $repo->listResolved()];
        });
        return new Result(true, count($lists['open']) . ' open complaint(s)', $lists);
    }

    /** Decide: no refund, partial or full refund of what was paid. Online refunds go through the payment service;
     *  cash refunds are paid out by the office (A-13). The complaint is closed in the same transaction. */
    public function decide(array $data): Result
    {
        $decision = (string) ($data['decision'] ?? '');
        $note = trim((string) ($data['note'] ?? ''));
        if (!isset(self::DECISIONS[$decision])) {
            throw new ValidationError(['choose a decision']);
        }
        if ($note === '') {
            throw new ValidationError(['write a short note for the customer']);
        }
        [$complaint, $amount, $message] = $this->db->transaction(function (PDO $pdo) use ($data, $decision, $note) {
            $staff = $this->requireStaff($pdo, $data['staff_id'] ?? null, 'OFFICE_STAFF');
            $complaints = new ComplaintRepository($pdo);
            $complaint = $complaints->findById((int) ($data['complaint_id'] ?? 0), true);
            if ($complaint === null) {
                throw new BusinessRuleError('complaint not found');
            }
            if ($complaint['status'] !== 'OPEN') {
                throw new BusinessRuleError('this complaint has already been decided');
            }
            $orderId = (int) $complaint['order_id'];
            $pays = new PaymentRepository($pdo);
            $pay = $pays->findByOrder($orderId);
            $max = self::refundable($pay);
            $amount = 0.0;
            if ($decision === 'FULL') {
                $amount = $max;
            } elseif ($decision === 'PARTIAL') {
                $raw = preg_replace('/[\s,]/', '', (string) ($data['amount'] ?? ''));
                if (!preg_match('/^\d+(\.0+)?$/', $raw) || (int) $raw <= 0) {
                    throw new ValidationError(['enter the partial refund amount in VND']);
                }
                $amount = (float) $raw;
                if ($amount >= $max) {
                    throw new ValidationError(['a partial refund must be less than ' . Money::vnd($max) . ' VND; choose a full refund instead']);
                }
            }
            if ($decision !== 'NO_REFUND' && $max <= 0) {
                throw new BusinessRuleError('nothing was paid for this order, so there is nothing to refund');
            }
            $message = 'no refund';
            if ($amount > 0) {
                $refunded = Money::dec((float) $pay['refund_amount'] + $amount);
                if ($pay['method'] === 'CASH') {
                    $pays->update($orderId, ['status' => 'REFUNDED', 'refund_amount' => $refunded]);
                    $message = 'refund of ' . Money::vnd($amount) . ' VND to be paid out by the office';
                } else {
                    $pays->update($orderId, ['status' => 'REFUND_PENDING', 'refund_amount' => $refunded]);
                    if ($this->gateway->refund($pay['gateway_ref'], $amount)) {
                        $pays->update($orderId, ['status' => 'REFUNDED']);
                        $message = 'refund of ' . Money::vnd($amount) . ' VND completed';
                    } else {
                        $message = 'refund of ' . Money::vnd($amount) . ' VND requested and still pending';
                    }
                }
            }
            if (!$complaints->resolve((int) $complaint['complaint_id'], $decision, Money::dec($amount), mb_substr($note, 0, 255), (int) $staff['staff_id'])) {
                throw new BusinessRuleError('this complaint has already been decided');
            }
            $this->audit($pdo, 'STAFF', (int) $staff['staff_id'], 'Complaint', (int) $complaint['complaint_id'], 'DECIDE_REFUND',
                $decision . ' ' . Money::dec($amount));
            return [$complaint, $amount, $message];
        });
        $this->notifier->notify('customer:' . $complaint['customer_id'],
            "your complaint about order {$complaint['order_id']} was answered: " . strtolower(self::DECISIONS[$decision]));
        return new Result(true, 'Complaint closed; ' . $message, ['decision' => $decision, 'refund_amount' => $amount]);
    }
}
