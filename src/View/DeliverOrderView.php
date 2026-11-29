<?php
declare(strict_types=1);

namespace SaigonBite\View;

/** Shipper screen: ready orders, deliveries on the way, history. */
final class DeliverOrderView extends View
{
    public function collectInput(array $post, int $staffId): array
    {
        return ['action' => $post['do'] ?? '', 'staff_id' => $staffId, 'order_id' => (int) ($post['order_id'] ?? 0),
            'cash_collected' => !empty($post['cash_collected']), 'reason' => $post['reason'] ?? '', 'note' => $post['note'] ?? ''];
    }

    public function display(array $ready, array $mine, array $history, array $staff, array $reasons, string $csrf): string
    {
        return $this->render('delivery', compact('ready', 'mine', 'history', 'staff', 'reasons', 'csrf'));
    }
}
