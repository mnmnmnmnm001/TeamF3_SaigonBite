<?php
declare(strict_types=1);

namespace SaigonBite\View;
final class CancelEditOrderView extends View
{
    public function collectInput(array $post, int $customerId, int $orderId): array
    {
        $data = ['action' => $post['do'] ?? '', 'customer_id' => $customerId, 'order_id' => $orderId,
            'reason' => $post['reason'] ?? '', 'payment_method' => $post['payment_method'] ?? 'ONLINE'];
        if (($post['do'] ?? '') === 'edit') {
            $data['items'] = [];
            foreach ($post['qty'] ?? [] as $itemId => $qty) {
                if ((int) $qty > 0) {
                    $data['items'][] = ['item_id' => (int) $itemId, 'quantity' => (int) $qty];
                }
            }
            $data['voucher_code'] = trim((string) ($post['voucher_code'] ?? ''));
            $data['address_id'] = (int) ($post['address_id'] ?? 0);
        }
        return $data;
    }

    public function orders(array $orders): string
    {
        return $this->render('orders', compact('orders'));
    }

    /** $tracking: result of OrderTrackingController::track (timeline, delivery, rating, complaint, receipt). */
    public function detail(array $order, array $lines, ?array $payment, array $addresses, ?string $voucherCode,
                           bool $changeable, string $csrf, array $tracking = [], ?bool $cancellable = null): string
    {
        $cancellable ??= $changeable;       // an overdue order can be cancelled after the change window (see Order::canBeCancelled)
        return $this->render('order', compact('order', 'lines', 'payment', 'addresses', 'voucherCode', 'changeable', 'cancellable', 'csrf', 'tracking'));
    }
}
