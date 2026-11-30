<?php
declare(strict_types=1);

namespace SaigonBite\Controller;

use PDO;
use SaigonBite\Domain\MenuItem;
use SaigonBite\Error\BusinessRuleError;
use SaigonBite\Error\ValidationError;
use SaigonBite\Repository\MenuItemRepository;
use SaigonBite\Result;

/** UC5 Manage brands and menu items - author 524k0005. */
final class MenuItemController extends BaseController
{
    protected array $actions = [
        'list' => 'listCatalogue', 'create_brand' => 'createBrand', 'update_brand' => 'updateBrand',
        'delete_brand' => 'deleteBrand', 'create_item' => 'createItem', 'update_item' => 'updateItem',
        'delete_item' => 'deleteItem',
    ];

    public function validate(array $data): array
    {
        $errors = [];
        if (array_key_exists('name', $data) && trim((string) $data['name']) === '') {
            $errors[] = 'name is required';
        }
        if (array_key_exists('price', $data)) {
            $errors = array_merge($errors, (new MenuItem(null, null, 'x', $data['price']))->validate());
        }
        return $errors;
    }

    public function listCatalogue(array $data): Result
    {
        return $this->db->transaction(function (PDO $pdo) use ($data) {
            $this->requireStaff($pdo, $data['staff_id'] ?? null, 'ADMIN');
            $repo = new MenuItemRepository($pdo);
            $brandId = !empty($data['brand_id']) ? (int) $data['brand_id'] : null;
            return new Result(true, 'catalogue', ['brands' => $repo->listBrands(), 'items' => $repo->listItems($brandId)]);
        });
    }

    public function createBrand(array $data): Result
    {
        $name = trim((string) ($data['name'] ?? ''));
        if ($name === '') {
            throw new ValidationError(['name is required']);
        }
        if (mb_strlen($name) > 120) {
            throw new ValidationError(['name can have at most 120 characters']);
        }
        $id = $this->db->transaction(function (PDO $pdo) use ($data, $name) {
            $staff = $this->requireStaff($pdo, $data['staff_id'] ?? null, 'ADMIN');
            $repo = new MenuItemRepository($pdo);
            if ($repo->findBrandByName($name)) {
                throw new BusinessRuleError('a brand with this name already exists');
            }
            $id = $repo->insertBrand($name);
            $this->audit($pdo, 'STAFF', (int) $staff['staff_id'], 'Brand', $id, 'CREATE');
            return $id;
        });
        return new Result(true, 'Brand created', ['brand_id' => $id]);
    }

    public function updateBrand(array $data): Result
    {
        $name = trim((string) ($data['name'] ?? ''));
        if ($name === '') {
            throw new ValidationError(['name is required']);
        }
        if (mb_strlen($name) > 120) {
            throw new ValidationError(['name can have at most 120 characters']);
        }
        $this->db->transaction(function (PDO $pdo) use ($data, $name) {
            $staff = $this->requireStaff($pdo, $data['staff_id'] ?? null, 'ADMIN');
            $repo = new MenuItemRepository($pdo);
            $brand = $repo->findBrand((int) ($data['brand_id'] ?? 0));
            if (!$brand) {
                throw new BusinessRuleError('brand not found');
            }
            $same = $repo->findBrandByName($name);
            if ($same && (int) $same['brand_id'] !== (int) $brand['brand_id']) {
                throw new BusinessRuleError('a brand with this name already exists');
            }
            $status = $data['status'] ?? $brand['status'];
            if (!in_array($status, ['ACTIVE', 'ARCHIVED'], true)) {
                throw new ValidationError(['status must be ACTIVE or ARCHIVED']);
            }
            $repo->updateBrand((int) $brand['brand_id'], $name, $status);
            $this->audit($pdo, 'STAFF', (int) $staff['staff_id'], 'Brand', (int) $brand['brand_id'], 'UPDATE');
        });
        return new Result(true, 'Brand updated');
    }

    /** A brand that still has menu items is archived with them (A-05); an empty brand is deleted. */
    public function deleteBrand(array $data): Result
    {
        $outcome = $this->db->transaction(function (PDO $pdo) use ($data) {
            $staff = $this->requireStaff($pdo, $data['staff_id'] ?? null, 'ADMIN');
            $repo = new MenuItemRepository($pdo);
            $id = (int) ($data['brand_id'] ?? 0);
            if (!$repo->findBrand($id)) {
                throw new BusinessRuleError('brand not found');
            }
            if ($repo->countItems($id)) {
                $repo->archiveBrand($id);
                $outcome = 'archived';
            } else {
                $repo->deleteBrand($id);
                $outcome = 'deleted';
            }
            $this->audit($pdo, 'STAFF', (int) $staff['staff_id'], 'Brand', $id, strtoupper($outcome));
            return $outcome;
        });
        return new Result(true, 'Brand ' . $outcome, ['outcome' => $outcome]);
    }

    private function itemFrom(array $d, ?MenuItem $base = null): MenuItem
    {
        $m = $base ?? new MenuItem();
        if (array_key_exists('brand_id', $d)) {
            $m->brandId = (int) $d['brand_id'];
        }
        if (array_key_exists('name', $d)) {
            $m->name = trim((string) $d['name']);
        }
        if (array_key_exists('price', $d)) {
            $m->price = $d['price'];
        }
        if (array_key_exists('availability', $d)) {
            $m->availability = (bool) $d['availability'];
        }
        if (array_key_exists('status', $d)) {
            $m->status = (string) $d['status'];
        }
        $errors = $m->validate();
        if ($errors) {
            throw new ValidationError($errors);
        }
        return $m;
    }

    public function createItem(array $data): Result
    {
        $m = $this->itemFrom($data);
        $this->db->transaction(function (PDO $pdo) use ($data, $m) {
            $staff = $this->requireStaff($pdo, $data['staff_id'] ?? null, 'ADMIN');
            $repo = new MenuItemRepository($pdo);
            $brand = $repo->findBrand((int) $m->brandId);
            if (!$brand || $brand['status'] !== 'ACTIVE') {
                throw new BusinessRuleError('the brand does not exist or is archived');
            }
            if ($repo->findByName($m->brandId, $m->name)) {
                throw new BusinessRuleError('this brand already has an item with this name');
            }
            $repo->insert($m);
            $this->audit($pdo, 'STAFF', (int) $staff['staff_id'], 'MenuItem', $m->itemId, 'CREATE');
        });
        return new Result(true, 'Menu item created', ['item_id' => $m->itemId]);
    }

    /** Also the way item availability is switched (A-11, event S3). */
    public function updateItem(array $data): Result
    {
        $this->db->transaction(function (PDO $pdo) use ($data) {
            $staff = $this->requireStaff($pdo, $data['staff_id'] ?? null, 'ADMIN');
            $repo = new MenuItemRepository($pdo);
            $current = $repo->findById((int) ($data['item_id'] ?? 0));
            if (!$current) {
                throw new BusinessRuleError('menu item not found');
            }
            $m = $this->itemFrom($data, $current);
            $clash = $repo->findByName($m->brandId, $m->name);
            if ($clash && (int) $clash['item_id'] !== $m->itemId) {
                throw new BusinessRuleError('this brand already has an item with this name');
            }
            $repo->update($m);
            $this->audit($pdo, 'STAFF', (int) $staff['staff_id'], 'MenuItem', $m->itemId, 'UPDATE');
        });
        return new Result(true, 'Menu item updated');
    }

    /** Delete when no order refers to the item, otherwise archive it (A-05). */
    public function deleteItem(array $data): Result
    {
        $outcome = $this->db->transaction(function (PDO $pdo) use ($data) {
            $staff = $this->requireStaff($pdo, $data['staff_id'] ?? null, 'ADMIN');
            $repo = new MenuItemRepository($pdo);
            $id = (int) ($data['item_id'] ?? 0);
            if (!$repo->findById($id)) {
                throw new BusinessRuleError('menu item not found');
            }
            if ($repo->isReferenced($id)) {
                $repo->archive($id);
                $outcome = 'archived';
            } else {
                $repo->delete($id);
                $outcome = 'deleted';
            }
            $this->audit($pdo, 'STAFF', (int) $staff['staff_id'], 'MenuItem', $id,
                strtoupper($outcome));
            return $outcome;
        });
        return new Result(true, 'Menu item ' . $outcome, ['outcome' => $outcome]);
    }
}
