<?php
declare(strict_types=1);

namespace SaigonBite\View;

/** Page frame shared by all screens (header, navigation by role, flash messages). */
final class Layout extends View
{
    public function wrap(string $title, string $body, string $page, ?array $customer, ?array $staff, array $flash): string
    {
        return $this->render('layout', compact('title', 'body', 'page', 'customer', 'staff', 'flash'));
    }

    public function forbidden(): string
    {
        return $this->render('forbidden');
    }
}
