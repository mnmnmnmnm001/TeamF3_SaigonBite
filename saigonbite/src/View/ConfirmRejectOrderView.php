<?php
declare(strict_types=1);

namespace SaigonBite\View;
final class ConfirmRejectOrderView extends View
{
    public function collectInput(array $post, int $staffId): array
    {
        return ['action' => $post['do'] ?? '', 'staff_id' => $staffId, 'order_id' => (int) ($post['order_id'] ?? 0),
            'reason' => $post['reason'] ?? ''];
    }

    /** $inKitchen: accepted, preparing and ready orders (prepare an order and mark it ready). */
    public function display(array $orders, ?array $selected, array $hub, string $csrf, int $overdueMinutes, array $inKitchen = []): string
    {
        return $this->render('kitchen', compact('orders', 'selected', 'hub', 'csrf', 'overdueMinutes', 'inKitchen'));
    }
}
