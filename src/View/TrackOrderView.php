<?php
declare(strict_types=1);

namespace SaigonBite\View;

/** Customer after placing an order: rating and complaint forms of the order page, and the receipt. */
final class TrackOrderView extends View
{
    public function collectRating(array $post, int $customerId, int $orderId): array
    {
        return ['action' => 'rate', 'customer_id' => $customerId, 'order_id' => $orderId,
            'food_rating' => $post['food_rating'] ?? null, 'delivery_rating' => $post['delivery_rating'] ?? null,
            'comment' => $post['comment'] ?? ''];
    }

    public function collectComplaint(array $post, int $customerId, int $orderId): array
    {
        return ['action' => 'file', 'customer_id' => $customerId, 'order_id' => $orderId,
            'reason' => $post['reason'] ?? '', 'description' => $post['description'] ?? ''];
    }

    public function receipt(array $r): string
    {
        return $this->render('receipt', $r);
    }
}
