<?php
declare(strict_types=1);

namespace SaigonBite\View;

final class PlaceOrderView extends View
{
    /** FormData of the checkout form. $bag = ['hub_id'=>int,'items'=>[item_id=>qty]]. */
    public function collectInput(array $post, array $bag, int $customerId, string $action): array
    {
        $items = [];
        foreach ($bag['items'] ?? [] as $id => $qty) {
            $items[] = ['item_id' => (int) $id, 'quantity' => (int) $qty];
        }
        return ['action' => $action, 'customer_id' => $customerId, 'hub_id' => $bag['hub_id'] ?? 0,
            'address_id' => (int) ($post['address_id'] ?? 0), 'items' => $items,
            'voucher_code' => trim((string) ($post['voucher_code'] ?? '')), 'payment_method' => $post['payment_method'] ?? 'CASH'];
    }

    public function home(array $hubs, array $items, array $brands, array $bag, ?int $brandId, ?array $customer, string $csrf): string
    {
        return $this->render('home', compact('hubs', 'items', 'brands', 'bag', 'brandId', 'customer', 'csrf'));
    }

    public function checkout(array $lines, array $hub, array $addresses, array $old, ?array $quote, array $alternatives,
                             string $customerType, string $csrf): string
    {
        return $this->render('checkout', compact('lines', 'hub', 'addresses', 'old', 'quote', 'alternatives', 'customerType', 'csrf'));
    }
}
