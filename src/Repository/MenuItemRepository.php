<?php
declare(strict_types=1);

namespace SaigonBite\Repository;

use PDO;
use SaigonBite\Domain\MenuItem;

/** Brands and menu items */
final class MenuItemRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    // ---- brands
    public function findBrand(int $id): ?array
    {
        $st = $this->pdo->prepare('SELECT * FROM Brand WHERE brand_id = ?');
        $st->execute([$id]);
        return $st->fetch() ?: null;
    }

    public function findBrandByName(string $name): ?array
    {
        $st = $this->pdo->prepare('SELECT * FROM Brand WHERE brand_name = ?');
        $st->execute([$name]);
        return $st->fetch() ?: null;
    }

    public function listBrands(): array
    {
        return $this->pdo->query('SELECT * FROM Brand ORDER BY brand_name')->fetchAll();
    }

    public function insertBrand(string $name): int
    {
        $this->pdo->prepare('INSERT INTO Brand (brand_name) VALUES (?)')->execute([$name]);
        return (int) $this->pdo->lastInsertId();
    }

    public function updateBrand(int $id, string $name, string $status): void
    {
        $this->pdo->prepare('UPDATE Brand SET brand_name = ?, status = ? WHERE brand_id = ?')->execute([$name, $status, $id]);
    }

    public function deleteBrand(int $id): void
    {
        $this->pdo->prepare('DELETE FROM Brand WHERE brand_id = ?')->execute([$id]);
    }

    /** Archive the brand and its items (A-05). */
    public function archiveBrand(int $id): void
    {
        $this->pdo->prepare("UPDATE Brand SET status = 'ARCHIVED' WHERE brand_id = ?")->execute([$id]);
        $this->pdo->prepare("UPDATE MenuItem SET status = 'ARCHIVED', is_available = 0 WHERE brand_id = ?")->execute([$id]);
    }

    public function countItems(int $brandId): int
    {
        $st = $this->pdo->prepare('SELECT COUNT(*) FROM MenuItem WHERE brand_id = ?');
        $st->execute([$brandId]);
        return (int) $st->fetchColumn();
    }

    // ---- menu items
    public function findById(int $id): ?MenuItem
    {
        $st = $this->pdo->prepare('SELECT * FROM MenuItem WHERE item_id = ?');
        $st->execute([$id]);
        $r = $st->fetch();
        return $r ? new MenuItem((int) $r['item_id'], (int) $r['brand_id'], $r['item_name'], $r['price'], (bool) $r['is_available'], $r['status']) : null;
    }

    public function findByName(int $brandId, string $name): ?array
    {
        $st = $this->pdo->prepare('SELECT item_id FROM MenuItem WHERE brand_id = ? AND item_name = ?');
        $st->execute([$brandId, $name]);
        return $st->fetch() ?: null;
    }

    public function listItems(?int $brandId = null): array
    {
        $st = $this->pdo->prepare('SELECT m.item_id, m.brand_id, b.brand_name, m.item_name, m.price, m.is_available, m.status
                                   FROM MenuItem m JOIN Brand b ON b.brand_id = m.brand_id
                                   WHERE (? IS NULL OR m.brand_id = ?) ORDER BY b.brand_name, m.item_name');
        $st->execute([$brandId, $brandId]);
        return $st->fetchAll();
    }

    /** What customers see: active, available items of active brands (UC2 step 2-4). */
    public function listOrderable(): array
    {
        return $this->pdo->query("SELECT m.item_id, m.brand_id, b.brand_name, m.item_name, m.price
                                  FROM MenuItem m JOIN Brand b ON b.brand_id = m.brand_id
                                  WHERE m.status = 'ACTIVE' AND m.is_available = 1 AND b.status = 'ACTIVE'
                                  ORDER BY b.brand_name, m.item_name")->fetchAll();
    }

    /** Items an order may contain: active, available, of an active brand (UC2 step 4). @return array<int,array> */
    public function findOrderable(array $ids): array
    {
        if (!$ids) {
            return [];
        }
        $in = implode(',', array_fill(0, count($ids), '?'));
        $st = $this->pdo->prepare("SELECT m.item_id, m.item_name, m.price FROM MenuItem m JOIN Brand b ON b.brand_id = m.brand_id
                                   WHERE m.item_id IN ($in) AND m.status = 'ACTIVE' AND m.is_available = 1 AND b.status = 'ACTIVE'");
        $st->execute(array_values($ids));
        $out = [];
        foreach ($st->fetchAll() as $r) {
            $out[(int) $r['item_id']] = $r;
        }
        return $out;
    }

    /** Names of items by id, for readable error messages. @return array<int,string> */
    public function namesOf(array $ids): array
    {
        if (!$ids) {
            return [];
        }
        $st = $this->pdo->prepare('SELECT item_id, item_name FROM MenuItem WHERE item_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')');
        $st->execute(array_values($ids));
        $out = [];
        foreach ($st->fetchAll() as $r) {
            $out[(int) $r['item_id']] = (string) $r['item_name'];
        }
        return $out;
    }

    public function insert(MenuItem $m): MenuItem
    {
        $this->pdo->prepare('INSERT INTO MenuItem (brand_id, item_name, price, is_available) VALUES (?, ?, ?, ?)')
            ->execute([$m->brandId, $m->name, number_format((float) $m->price, 2, '.', ''), (int) $m->availability]);
        $m->itemId = (int) $this->pdo->lastInsertId();
        return $m;
    }

    public function update(MenuItem $m): void
    {
        $this->pdo->prepare('UPDATE MenuItem SET item_name = ?, price = ?, is_available = ?, status = ? WHERE item_id = ?')
            ->execute([$m->name, number_format((float) $m->price, 2, '.', ''), (int) $m->availability, $m->status, $m->itemId]);
    }

    public function isReferenced(int $itemId): bool
    {
        $st = $this->pdo->prepare('SELECT COUNT(*) FROM OrderLine WHERE item_id = ?');
        $st->execute([$itemId]);
        return (int) $st->fetchColumn() > 0;
    }

    public function delete(int $id): void
    {
        $this->pdo->prepare('DELETE FROM MenuItem WHERE item_id = ?')->execute([$id]);
    }

    public function archive(int $id): void
    {
        $this->pdo->prepare("UPDATE MenuItem SET status = 'ARCHIVED', is_available = 0 WHERE item_id = ?")->execute([$id]);
    }
}
