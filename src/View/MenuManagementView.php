<?php
declare(strict_types=1);

namespace SaigonBite\View;

final class MenuManagementView extends View
{
    public function collectInput(array $post, int $staffId): array
    {
        $d = ['action' => $post['do'] ?? '', 'staff_id' => $staffId];
        foreach (['brand_id', 'item_id'] as $k) {
            if (isset($post[$k])) {
                $d[$k] = (int) $post[$k];
            }
        }
        foreach (['name', 'price', 'status'] as $k) {
            if (isset($post[$k])) {
                $d[$k] = $post[$k];
            }
        }
        if (in_array($d['action'], ['create_item', 'update_item'], true)) {
            $d['availability'] = !empty($post['availability']);
        }
        return $d;
    }

    public function display(array $brands, array $items, ?array $edit, ?int $brandId, string $csrf): string
    {
        return $this->render('admin', compact('brands', 'items', 'edit', 'brandId', 'csrf'));
    }
}
