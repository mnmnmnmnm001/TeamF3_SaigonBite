<?php
declare(strict_types=1);

namespace SaigonBite\View;

use SaigonBite\Money;

abstract class View
{
    protected function render(string $template, array $vars = []): string
    {
        $h = fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        $vnd = fn ($v) => Money::vnd($v) . ' ₫';
        extract($vars, EXTR_SKIP);
        ob_start();
        require __DIR__ . '/templates/' . $template . '.php';
        return (string) ob_get_clean();
    }

    /** Hidden CSRF field and action of a form. */
    public static function csrf(string $token): string
    {
        return '<input type="hidden" name="csrf" value="' . htmlspecialchars($token, ENT_QUOTES) . '">';
    }
}
