<?php
declare(strict_types=1);

namespace SaigonBite\View;

final class RegisterCustomerView extends View
{
    /** FormData of the registration form. */
    public function collectInput(array $post): array
    {
        return ['action' => 'register', 'customer_type' => $post['customer_type'] ?? 'LOCAL', 'name' => $post['name'] ?? '',
            'phone' => $post['phone'] ?? '', 'email' => $post['email'] ?? '', 'passport' => $post['passport'] ?? '',
            'password' => $post['password'] ?? ''];
    }

    public function collectAddress(array $post, int $customerId): array
    {
        return ['customer_id' => $customerId, 'address_id' => $post['address_id'] ?? null, 'recipient' => $post['recipient'] ?? '',
            'address_type' => $post['address_type'] ?? 'HOME', 'street' => $post['street'] ?? '', 'city' => $post['city'] ?? '',
            'latitude' => $post['latitude'] ?? '', 'longitude' => $post['longitude'] ?? ''];
    }

    public function display(array $old = [], string $csrf = ''): string
    {
        return $this->render('register', ['old' => $old, 'csrf' => $csrf]);
    }

    public function addresses(array $addresses, array $old, string $csrf, ?int $editId): string
    {
        return $this->render('addresses', compact('addresses', 'old', 'csrf', 'editId'));
    }
}
