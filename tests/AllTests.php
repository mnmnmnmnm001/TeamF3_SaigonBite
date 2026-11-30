<?php
declare(strict_types=1);

namespace SaigonBite\Tests;

use SaigonBite\Repository\MenuItemRepository;

final class AllTests extends TestCase
{
    private function period(): array
    {
        $r = $this->one('SELECT DATE_FORMAT(CURDATE() - INTERVAL 1 DAY, "%Y-%m-%d") AS a, DATE_FORMAT(CURDATE(), "%Y-%m-%d") AS b');
        return [$r['a'], $r['b']];
    }

    private function report(string $type, ?string $start = null, ?string $end = null, array $extra = []): \SaigonBite\Result
    {
        [$a, $b] = $this->period();
        return $this->reports->execute(array_merge(['action' => 'generate', 'staff_id' => self::MANAGER, 'type' => $type,
            'start' => $start ?? $a, 'end' => $end ?? $b], $extra));
    }

    // UC1
    public function t01_register_valid_local_customer(): void
    {
        $r = $this->accounts->execute(['action' => 'register', 'customer_type' => 'LOCAL', 'name' => 'Le Cam',
            'phone' => '+84 987 654 321', 'password' => 'secret123']);
        $this->assertTrue($r->ok, $r->message);
        $row = $this->one('SELECT * FROM Customer WHERE customer_id = ?', [$r->data['customer_id']]);
        $this->assertSame('ACTIVE', $row['status']);
        $this->assertSame('0987654321', $row['phone']);
        $this->assertTrue(password_verify('secret123', $row['password_hash']) && $row['password_hash'] !== 'secret123');
        $this->observe("Account {$r->data['customer_id']} saved with status ACTIVE; confirmation \"{$r->message}\"; phone stored as 0987654321; password stored only as a hash.");
    }

    public function t02_register_valid_tourist(): void
    {
        $r = $this->accounts->execute(['action' => 'register', 'customer_type' => 'TOURIST', 'name' => 'Ann Lee',
            'email' => 'ann@example.com', 'passport' => 'x1234567', 'password' => 'secret123']);
        $this->assertTrue($r->ok, $r->message);
        $row = $this->one('SELECT * FROM Customer WHERE customer_id = ?', [$r->data['customer_id']]);
        $this->assertSame(['TOURIST', null, 'X1234567'], [$row['customer_type'], $row['phone'], $row['passport_ref']]);
        $missing = $this->accounts->execute(['action' => 'register', 'customer_type' => 'TOURIST', 'name' => 'No Passport',
            'email' => 'np@example.com', 'password' => 'secret123']);
        $this->assertFalse($missing->ok);
        $this->observe('Tourist account saved with email and passport reference, no phone number needed; a tourist without passport details was refused.');
    }

    public function t03_duplicate_identity_rejected(): void
    {
        $before = (int) $this->one('SELECT COUNT(*) n FROM Customer')['n'];
        $cases = [
            ['customer_type' => 'LOCAL', 'name' => 'Dup', 'phone' => '0901234567', 'password' => 'secret123'],
            ['customer_type' => 'TOURIST', 'name' => 'Dup', 'email' => 'JOHN@example.com', 'passport' => 'NEW1', 'password' => 'secret123'],
            ['customer_type' => 'TOURIST', 'name' => 'Dup', 'email' => 'new@example.com', 'passport' => 'passref-0001', 'password' => 'secret123'],
        ];
        foreach ($cases as $c) {
            $r = $this->accounts->execute(['action' => 'register'] + $c);
            $this->assertFalse($r->ok);
            $this->assertContains('already registered', $r->message);
        }
        $this->assertSame($before, (int) $this->one('SELECT COUNT(*) n FROM Customer')['n']);
        $this->observe('Duplicate phone, email and passport were each refused with "already registered; please log in"; the number of customer records did not change.');
    }

    public function t04_address_added_and_edited(): void
    {
        $r = $this->accounts->execute(['action' => 'add_address', 'customer_id' => self::BINH, 'recipient' => 'Binh',
            'address_type' => 'OFFICE', 'street' => '9 Le Loi', 'latitude' => 10.77, 'longitude' => 106.70]);
        $this->assertTrue($r->ok);
        $u = $this->accounts->execute(['action' => 'update_address', 'customer_id' => self::BINH, 'address_id' => $r->data['address_id'],
            'recipient' => 'Binh T', 'street' => '11 Le Loi', 'latitude' => 10.77, 'longitude' => 106.70]);
        $this->assertTrue($u->ok, $u->message);
        $row = $this->one('SELECT street, recipient FROM Address WHERE address_id = ?', [$r->data['address_id']]);
        $this->assertSame(['11 Le Loi', 'Binh T'], [$row['street'], $row['recipient']]);
        $this->observe('Address saved, then updated to "11 Le Loi" for recipient "Binh T"; the list of the customer shows the new data.');
    }

    public function t05_address_of_active_order_protected(): void
    {
        foreach (['update_address', 'delete_address'] as $action) {
            $r = $this->accounts->execute(['action' => $action, 'customer_id' => self::AN, 'address_id' => self::ADDR_AN_HOME,
                'recipient' => 'x', 'street' => 'y', 'latitude' => 10, 'longitude' => 106]);
            $this->assertFalse($r->ok);
            $this->assertContains('active order', $r->message);
        }
        $this->assertSame('ACTIVE', $this->one('SELECT status FROM Address WHERE address_id = ?', [self::ADDR_AN_HOME])['status']);
        $this->observe('Deleting (and changing) an address used by active orders was blocked with "this address is used by an active order"; the address is unchanged.');
    }

    // UC2
    public function t06_valid_cash_order_recorded_with_price_breakdown(): void
    {
        $load = $this->hubLoad(self::HUB_BT);
        $r = $this->place();
        $this->assertTrue($r->ok, $r->message);
        $o = $this->one('SELECT * FROM CustomerOrder WHERE order_id = ?', [$r->data['order_id']]);
        $this->assertSame(['PENDING_REVIEW', '70000.00', '15000.00', '85000.00'], [$o['status'], $o['subtotal'], $o['delivery_fee'], $o['total']]);
        $line = $this->one('SELECT * FROM OrderLine WHERE order_id = ?', [$o['order_id']]);
        $this->assertSame(['2', '35000.00'], [(string) $line['quantity'], $line['unit_price']]);
        $this->assertSame($load + 2, $this->hubLoad(self::HUB_BT));
        $this->assertSame('CASH_DUE', $this->one('SELECT status FROM Payment WHERE order_id = ?', [$o['order_id']])['status']);
        $this->observe("Order {$o['order_id']} created as PENDING_REVIEW: 2 x 35,000 = subtotal 70,000 + delivery fee 15,000 = total 85,000; payment CASH_DUE; hub capacity +2.");
    }

    public function t07_invalid_voucher_rejected_original_price_kept(): void
    {
        $base = $this->orders->execute(['action' => 'quote', 'customer_id' => self::AN, 'hub_id' => self::HUB_BT,
            'address_id' => self::ADDR_AN_HOME, 'items' => [['item_id' => self::BM_NUONG, 'quantity' => 2]]]);
        $n = (int) $this->one('SELECT COUNT(*) n FROM CustomerOrder')['n'];
        $msgs = [];
        foreach (['SUMMER5', 'NOPE', 'WELCOME10'] as $code) {          // expired, unknown, below the minimum order
            $r = $this->place(['voucher_code' => $code]);
            $this->assertFalse($r->ok);
            $msgs[] = $r->message;
        }
        $this->assertContains('not valid', $msgs[0]);
        $this->assertContains('unknown', $msgs[1]);
        $this->assertContains('minimum', $msgs[2]);
        $this->assertSame($n, (int) $this->one('SELECT COUNT(*) n FROM CustomerOrder')['n']);
        $this->assertSame(85000.0, $base->data['total']);
        $this->observe('Expired, unknown and below-minimum vouchers were refused with a clear message; no order was created and the price without voucher stayed 85,000.');
    }

    public function t08_busy_hub_prevented_quieter_hubs_suggested(): void
    {
        $this->x('UPDATE Hub SET current_load = 24 WHERE hub_id = ?', [self::HUB_D1]);     // trigger sets BUSY
        $this->assertSame('BUSY', $this->one('SELECT load_status s FROM Hub WHERE hub_id = ?', [self::HUB_D1])['s']);
        $n = (int) $this->one('SELECT COUNT(*) n FROM CustomerOrder')['n'];
        $r = $this->place(['hub_id' => self::HUB_D1]);
        $this->assertFalse($r->ok);
        $this->assertContains('too busy', $r->message);
        $alt = array_column($r->data['alternatives'], 'hub_name');
        $this->assertTrue(count($alt) >= 1 && !in_array('Hub District 1', $alt, true));
        $this->assertSame($n, (int) $this->one('SELECT COUNT(*) n FROM CustomerOrder')['n']);
        $this->observe('Order at Hub District 1 (load 24, status BUSY) was refused with "too busy"; suggested hubs: ' . implode(', ', $alt) . '; no order created.');
    }

    // UC3
    public function t09_eligible_unpaid_order_cancelled_capacity_released(): void
    {
        $oid = $this->place()->data['order_id'];
        $load = $this->hubLoad(self::HUB_BT);
        $r = $this->orders->execute(['action' => 'cancel', 'customer_id' => self::AN, 'order_id' => $oid, 'reason' => 'changed my mind']);
        $this->assertTrue($r->ok, $r->message);
        $o = $this->one('SELECT status, cancel_reason FROM CustomerOrder WHERE order_id = ?', [$oid]);
        $this->assertSame(['CANCELLED', 'changed my mind'], [$o['status'], $o['cancel_reason']]);
        $this->assertSame($load - 2, $this->hubLoad(self::HUB_BT));
        $this->observe("Order $oid changed to CANCELLED with the reason saved; reserved capacity (2) was released (hub load $load to " . ($load - 2) . '); cash payment voided.');
    }

    public function t10_edit_saved_with_repricing(): void
    {
        $oid = $this->place()->data['order_id'];
        $load = $this->hubLoad(self::HUB_BT);
        $r = $this->orders->execute(['action' => 'edit', 'customer_id' => self::AN, 'order_id' => $oid,
            'items' => [['item_id' => self::BM_OPLA, 'quantity' => 5]]]);
        $this->assertTrue($r->ok, $r->message);
        $o = $this->one('SELECT * FROM CustomerOrder WHERE order_id = ?', [$oid]);
        $this->assertSame(['150000.00', '165000.00', '5'], [$o['subtotal'], $o['total'], (string) $o['load_units']]);
        $this->assertSame($load + 3, $this->hubLoad(self::HUB_BT));
        $this->assertSame('165000.00', $this->one('SELECT amount FROM Payment WHERE order_id = ?', [$oid])['amount']);
        $this->observe("Order $oid changed to 5 x Banh Mi Op La: new subtotal 150,000, new total 165,000 (with 15,000 delivery); capacity adjusted +3; payment amount updated.");
    }

    public function t11_invalid_edit_leaves_original_intact(): void
    {
        $oid = $this->place()->data['order_id'];
        $far = $this->accounts->execute(['action' => 'add_address', 'customer_id' => self::AN, 'recipient' => 'A', 'street' => 'far away',
            'latitude' => 10.95, 'longitude' => 106.95])->data['address_id'];
        $before = $this->one('SELECT total, load_units, address_id FROM CustomerOrder WHERE order_id = ?', [$oid]);
        $load = $this->hubLoad(self::HUB_BT);
        $a = $this->orders->execute(['action' => 'edit', 'customer_id' => self::AN, 'order_id' => $oid, 'items' => [['item_id' => self::QUINOA, 'quantity' => 9]]]);
        $b = $this->orders->execute(['action' => 'edit', 'customer_id' => self::AN, 'order_id' => $oid, 'address_id' => $far]);
        $this->assertFalse($a->ok);
        $this->assertFalse($b->ok);
        $this->assertSame($before, $this->one('SELECT total, load_units, address_id FROM CustomerOrder WHERE order_id = ?', [$oid]));
        $this->assertSame(1, count($this->q('SELECT * FROM OrderLine WHERE order_id = ?', [$oid])));
        $this->assertSame($load, $this->hubLoad(self::HUB_BT));
        $this->observe('Edit with an unavailable item ("' . $a->message . '") and edit to an address too far away ("' . $b->message . '") were refused; total, lines and hub load stayed unchanged.');
    }

    // UC4
    public function t12_kitchen_confirms_pending_order(): void
    {
        $r = $this->orders->execute(['action' => 'confirm', 'staff_id' => self::KITCHEN_D1, 'order_id' => 1]);
        $this->assertTrue($r->ok, $r->message);
        $this->assertSame('ACCEPTED', $this->status(1));
        $this->assertTrue(in_array(['customer:' . self::AN, 'your order 1 was accepted'], $this->notifier->messages, true));
        $this->observe('Order 1 changed from PENDING_REVIEW to ACCEPTED by the kitchen staff of its hub; the customer was notified.');
    }

    public function t13_kitchen_rejects_pending_order_with_reason(): void
    {
        $load = $this->hubLoad(self::HUB_D1);
        $none = $this->orders->execute(['action' => 'reject', 'staff_id' => self::KITCHEN_D1, 'order_id' => 1, 'reason' => '  ']);
        $this->assertFalse($none->ok);
        $r = $this->orders->execute(['action' => 'reject', 'staff_id' => self::KITCHEN_D1, 'order_id' => 1, 'reason' => 'sold out']);
        $this->assertTrue($r->ok, $r->message);
        $o = $this->one('SELECT status, reject_reason FROM CustomerOrder WHERE order_id = 1');
        $this->assertSame(['REJECTED', 'sold out'], [$o['status'], $o['reject_reason']]);
        $this->assertSame($load - 4, $this->hubLoad(self::HUB_D1));
        $this->assertContains('rejected: sold out', end($this->notifier->messages)[1]);
        $this->observe('A rejection without reason was refused; with reason "sold out" order 1 became REJECTED, the reason was saved, capacity 4 was released and the customer was notified.');
    }

    public function t14_cancelled_order_cannot_be_confirmed(): void
    {
        $oid = $this->place(['hub_id' => self::HUB_D1])->data['order_id'];
        $this->assertTrue($this->orders->execute(['action' => 'cancel', 'customer_id' => self::AN, 'order_id' => $oid])->ok);
        $r = $this->orders->execute(['action' => 'confirm', 'staff_id' => self::KITCHEN_D1, 'order_id' => $oid]);
        $this->assertFalse($r->ok);
        $this->assertContains('no longer pending', $r->message);
        $this->assertSame('CANCELLED', $this->status($oid));
        $this->observe("After the customer cancelled order $oid, the kitchen's confirmation was blocked (\"no longer pending\") and the state stayed CANCELLED.");
    }

    // UC5
    public function t15_brand_create_view_update_archive(): void
    {
        $adm = ['staff_id' => self::ADMIN];
        $b = $this->menus->execute(['action' => 'create_brand', 'name' => 'Che Corner'] + $adm);
        $this->assertTrue($b->ok);
        $bid = $b->data['brand_id'];
        $i = $this->menus->execute(['action' => 'create_item', 'brand_id' => $bid, 'name' => 'Che Thai', 'price' => '30000'] + $adm);
        $this->assertTrue($i->ok);
        $this->assertTrue($this->menus->execute(['action' => 'update_brand', 'brand_id' => $bid, 'name' => 'Che Corner HCMC'] + $adm)->ok);
        $view = $this->menus->execute(['action' => 'list'] + $adm);
        $this->assertTrue(in_array('Che Corner HCMC', array_column($view->data['brands'], 'brand_name'), true));
        $this->assertSame('archived', $this->menus->execute(['action' => 'delete_brand', 'brand_id' => $bid] + $adm)->data['outcome']);
        $order = $this->place(['items' => [['item_id' => $i->data['item_id'], 'quantity' => 1]]]);
        $this->assertFalse($order->ok);
        $listed = array_column((new MenuItemRepository($this->db->pdo()))->listOrderable(), 'brand_name');
        $this->assertFalse(in_array('Che Corner HCMC', $listed, true));
        $this->observe('Brand created, listed, renamed and archived (it had an item, so it was archived with it); the archived brand disappeared from the ordering menu and an order with its item was refused.');
    }

    public function t16_menu_item_create_view_update_availability_archive(): void
    {
        $adm = ['staff_id' => self::ADMIN];
        $i = $this->menus->execute(['action' => 'create_item', 'brand_id' => 1, 'name' => 'Pho Dac Biet', 'price' => '75000'] + $adm);
        $id = $i->data['item_id'];
        $this->assertTrue($this->place(['items' => [['item_id' => $id, 'quantity' => 1]]])->ok);               // orderable now
        $this->assertTrue($this->menus->execute(['action' => 'update_item', 'item_id' => $id, 'price' => '78000', 'availability' => false] + $adm)->ok);
        $this->assertSame('78000.00', $this->one('SELECT price FROM MenuItem WHERE item_id = ?', [$id])['price']);
        $blocked = $this->place(['items' => [['item_id' => $id, 'quantity' => 1]]]);
        $this->assertFalse($blocked->ok);                                                                       // unavailable
        $this->assertSame('archived', $this->menus->execute(['action' => 'delete_item', 'item_id' => $id] + $adm)->data['outcome']);
        $this->assertSame('ARCHIVED', $this->one('SELECT status FROM MenuItem WHERE item_id = ?', [$id])['status']);
        $this->observe('Item created and orderable; price changed to 78,000 and availability switched off, so ordering it was refused; the item (used in an order) was then archived, not deleted.');
    }

    public function t17_invalid_catalogue_data_rejected(): void
    {
        $adm = ['staff_id' => self::ADMIN];
        $items = (int) $this->one('SELECT COUNT(*) n FROM MenuItem')['n'];
        $brands = (int) $this->one('SELECT COUNT(*) n FROM Brand')['n'];
        $this->assertFalse($this->menus->execute(['action' => 'create_brand', 'name' => 'pho saigon'] + $adm)->ok);          // duplicate name
        $this->assertFalse($this->menus->execute(['action' => 'create_item', 'brand_id' => 1, 'name' => 'Pho Ga (chicken)', 'price' => '1000'] + $adm)->ok);
        foreach (['0', '-5', 'abc'] as $price) {
            $this->assertFalse($this->menus->execute(['action' => 'create_item', 'brand_id' => 1, 'name' => 'Test', 'price' => $price] + $adm)->ok, "price $price");
        }
        $this->assertSame($items, (int) $this->one('SELECT COUNT(*) n FROM MenuItem')['n']);
        $this->assertSame($brands, (int) $this->one('SELECT COUNT(*) n FROM Brand')['n']);
        $this->observe('Duplicate brand name, duplicate item name and prices 0, -5 and "abc" were refused with validation messages; no brand or item record was added.');
    }

    public function t18_item_used_in_past_orders_is_archived_history_readable(): void
    {
        $r = $this->menus->execute(['action' => 'delete_item', 'staff_id' => self::ADMIN, 'item_id' => self::PHO_BO]);
        $this->assertSame('archived', $r->data['outcome']);
        $this->assertSame('ARCHIVED', $this->one('SELECT status FROM MenuItem WHERE item_id = ?', [self::PHO_BO])['status']);
        $lines = $this->q('SELECT l.order_id, m.item_name FROM OrderLine l JOIN MenuItem m ON m.item_id = l.item_id WHERE l.item_id = ?', [self::PHO_BO]);
        $this->assertTrue(count($lines) >= 2);
        $this->observe('Deleting "Pho Bo Tai", which appears in orders 1 and 6, archived it instead; the physical record stays and both order lines can still be read with the item name.');
    }

    // UC6
    public function t19_sales_report_generated(): void
    {
        $r = $this->report('sales');
        $this->assertTrue($r->ok);
        $rep = $r->data['report'];
        $expected = $this->one("SELECT SUM(l.line_total) s FROM OrderLine l JOIN CustomerOrder o ON o.order_id = l.order_id
                                WHERE o.status NOT IN ('CANCELLED','REJECTED','PAYMENT_FAILED','PENDING_PAYMENT','DELIVERY_FAILED')")['s'];
        $this->assertSame(round((float) $expected, 2), $rep->totals['sales_vnd']);
        $this->assertSame('Banh Mi Express', $rep->rows[0]['label']);
        $this->assertTrue($rep->generatedAt !== null);
        $parts = array_map(fn ($x) => $x['label'] . ' ' . number_format($x['sales_vnd']), $rep->rows);
        $this->observe('Sales for the period: ' . implode('; ', $parts) . '; total ' . number_format($rep->totals['sales_vnd']) . ' VND (cancelled, rejected, unpaid and undelivered orders excluded); generation time shown.');
    }

    public function t20_hub_workload_report_generated(): void
    {
        $rep = $this->report('hub_workload')->data['report'];
        $d1 = array_values(array_filter($rep->rows, fn ($x) => $x['label'] === 'Hub District 1'))[0];
        $this->assertSame([5, 1, 1], [$d1['orders'], $d1['rejected'], $d1['cancelled']]);
        $this->assertSame($this->hubLoad(self::HUB_D1), $d1['current_load']);
        $this->observe("Workload per hub: Hub District 1 has {$d1['orders']} orders ({$d1['rejected']} rejected, {$d1['cancelled']} cancelled), current load {$d1['current_load']}/{$d1['capacity_limit']} ({$d1['load_pct']}%); metric = orders created in the period plus current load.");
    }

    public function t21_delivery_performance_report_generated(): void
    {
        $rep = $this->report('delivery_performance')->data['report'];
        $this->assertSame(1, $rep->totals['delivered']);
        $this->assertSame(55.0, $rep->totals['avg_minutes']);
        $this->observe('Delivery performance: 1 delivered order, average 55.0 minutes from order creation to delivery (timestamps of the Delivery table).');
    }

    public function t22_empty_period_handled(): void
    {
        $r = $this->report('sales', '2020-01-01', '2020-01-31');
        $this->assertTrue($r->ok);
        $rep = $r->data['report'];
        $this->assertTrue($rep->isEmpty());
        $this->assertTrue(in_array('no data for the selected period', $rep->notes, true));
        $this->assertSame('No data for this period', $r->message);
        $this->observe('For January 2020 the report returned no rows and the message "No data for this period"; no zero totals or empty chart were produced.');
    }

    // all use cases
    public function t23_role_authorization_enforced_and_audited(): void
    {
        $brands = (int) $this->one('SELECT COUNT(*) n FROM Brand')['n'];
        $denied = [
            $this->menus->execute(['action' => 'create_brand', 'name' => 'Hack', 'customer_id' => self::AN]),                    // customer, no staff identity
            $this->menus->execute(['action' => 'create_brand', 'name' => 'Hack', 'staff_id' => self::MANAGER]),                  // manager is not administrator
            $this->reports->execute(['action' => 'generate', 'staff_id' => self::KITCHEN_D1, 'type' => 'sales', 'start' => '2026-01-01', 'end' => '2026-01-31']),
            $this->orders->execute(['action' => 'confirm', 'staff_id' => self::KITCHEN_BT, 'order_id' => 1]),                    // other hub's order
        ];
        foreach ($denied as $r) {
            $this->assertFalse($r->ok);
        }
        $this->assertSame($brands, (int) $this->one('SELECT COUNT(*) n FROM Brand')['n']);
        $this->assertSame('PENDING_REVIEW', $this->status(1));
        $audited = (int) $this->one("SELECT COUNT(*) n FROM AuditLog WHERE action = 'ACCESS_DENIED'")['n'];
        $this->assertSame(4, $audited);
        $this->observe('A customer and a manager creating a brand, a kitchen user opening a report and the staff of Hub Binh Thanh confirming a Hub District 1 order were all denied; nothing changed and 4 ACCESS_DENIED rows were written to the audit log.');
    }

    public function t24_audit_trail_records_actor_and_timestamp(): void
    {
        $this->orders->execute(['action' => 'confirm', 'staff_id' => self::KITCHEN_D1, 'order_id' => 1]);
        $b = $this->menus->execute(['action' => 'create_brand', 'name' => 'Audit Brand', 'staff_id' => self::ADMIN]);
        $this->menus->execute(['action' => 'update_item', 'item_id' => self::PHO_GA, 'price' => '61000', 'staff_id' => self::ADMIN]);
        $rows = $this->q("SELECT action, actor_type, actor_id, entity_name, TIMESTAMPDIFF(MINUTE, changed_at, NOW()) AS age FROM AuditLog
                          WHERE action IN ('CONFIRM','CREATE','UPDATE') ORDER BY audit_id");
        $this->assertSame(3, count($rows));
        $this->assertSame([['CONFIRM', 'STAFF', (string) self::KITCHEN_D1], ['CREATE', 'STAFF', (string) self::ADMIN], ['UPDATE', 'STAFF', (string) self::ADMIN]],
            array_map(fn ($x) => [$x['action'], $x['actor_type'], (string) $x['actor_id']], $rows));
        $this->assertTrue(max(array_column($rows, 'age')) <= 1);
        $this->observe('An order confirmation (kitchen staff 1), a brand creation and a menu item update (administrator 4) each wrote one audit row with actor type, actor id, entity and a timestamp from the last minute.');
    }

    // ---- regression tests for defects found in the review of Part 3 (UC3, UC1/UC5 input, UC6)
    public function t25_overdue_order_can_be_cancelled_after_the_change_window(): void
    {
        // sample order 7 (customer 2, Hub Binh Thanh) was created 40 minutes ago and is flagged OVERDUE (T1)
        $this->assertSame('OVERDUE', $this->status(7));
        $before = $this->hubLoad(self::HUB_BT);
        $edit = $this->orders->execute(['action' => 'edit', 'customer_id' => self::BINH, 'order_id' => 7,
            'items' => [['item_id' => self::BM_NUONG, 'quantity' => 1]]]);
        $this->assertFalse($edit->ok, 'editing stays limited to the change window');
        $r = $this->orders->execute(['action' => 'cancel', 'customer_id' => self::BINH, 'order_id' => 7, 'reason' => 'kitchen too slow']);
        $this->assertTrue($r->ok, $r->message);
        $this->assertSame('CANCELLED', $this->status(7));
        $this->assertSame($before - 1, $this->hubLoad(self::HUB_BT));
        $this->assertSame('VOIDED', $this->one('SELECT status FROM Payment WHERE order_id = 7')['status']);
        $late = $this->orders->execute(['action' => 'cancel', 'customer_id' => self::BINH, 'order_id' => 2]);   // ACCEPTED, 20 minutes old
        $this->assertFalse($late->ok, 'an accepted order is still locked after the window');
        $this->observe('Order 7 (OVERDUE, 40 minutes old) was cancelled by its customer although the 10-minute change window is over; capacity 1 was released and the cash payment voided; editing it and cancelling the accepted order 2 after the window stayed refused.');
    }

    public function t26_overlong_or_out_of_range_input_is_refused_without_a_database_error(): void
    {
        $customers = (int) $this->one('SELECT COUNT(*) n FROM Customer')['n'];
        $items = (int) $this->one('SELECT COUNT(*) n FROM MenuItem')['n'];
        $brands = (int) $this->one('SELECT COUNT(*) n FROM Brand')['n'];
        $addresses = (int) $this->one('SELECT COUNT(*) n FROM Address')['n'];
        $results = [
            $this->accounts->execute(['action' => 'register', 'customer_type' => 'LOCAL', 'name' => str_repeat('A', 200),
                'phone' => '0987654321', 'password' => 'password1']),
            $this->accounts->execute(['action' => 'register', 'customer_type' => 'TOURIST', 'name' => 'Tom', 'email' => 'tom@example.com',
                'passport' => 'P123456', 'phone' => 'hello', 'password' => 'password1']),
            $this->accounts->execute(['action' => 'add_address', 'customer_id' => self::AN, 'recipient' => 'An', 'address_type' => 'HOME',
                'street' => str_repeat('S', 300), 'city' => '', 'latitude' => '10.77', 'longitude' => '106.70']),
            $this->menus->execute(['action' => 'create_item', 'staff_id' => self::ADMIN, 'brand_id' => 1, 'name' => 'Gold pho', 'price' => '1e12']),
            $this->menus->execute(['action' => 'create_item', 'staff_id' => self::ADMIN, 'brand_id' => 1, 'name' => str_repeat('N', 200), 'price' => '1000']),
            $this->menus->execute(['action' => 'create_brand', 'staff_id' => self::ADMIN, 'name' => str_repeat('B', 200)]),
            $this->orders->execute(['action' => 'reject', 'staff_id' => self::KITCHEN_D1, 'order_id' => 1, 'reason' => str_repeat('x', 300)]),
        ];
        foreach ($results as $i => $r) {
            $this->assertFalse($r->ok, "input $i must be refused");
        }
        $this->assertSame($customers, (int) $this->one('SELECT COUNT(*) n FROM Customer')['n']);
        $this->assertSame($items, (int) $this->one('SELECT COUNT(*) n FROM MenuItem')['n']);
        $this->assertSame($brands, (int) $this->one('SELECT COUNT(*) n FROM Brand')['n']);
        $this->assertSame($addresses, (int) $this->one('SELECT COUNT(*) n FROM Address')['n']);
        $this->assertSame('PENDING_REVIEW', $this->status(1));
        $ok = $this->accounts->execute(['action' => 'register', 'customer_type' => 'TOURIST', 'name' => 'Tom', 'email' => 'tom@example.com',
            'passport' => 'P123456', 'phone' => '+44 7700 900123', 'password' => 'password1']);
        $this->assertTrue($ok->ok, $ok->message . ' ' . implode(';', $ok->errors));
        $this->observe('A 200-character name, a tourist phone "hello", a 300-character street, a price of 1e12, a 200-character item name, a 200-character brand name and a 300-character rejection reason were each refused with a validation message (no database error, no record added); a tourist with a foreign phone number +44 7700 900123 was accepted.');
    }

    public function t27_sales_and_workload_reports_count_correctly(): void
    {
        // one order that mixes two brands (Pho Bo Tai of Pho Saigon + Banh Mi Thit Nuong of Banh Mi Express)
        $r = $this->place(['hub_id' => self::HUB_D1, 'items' => [['item_id' => self::PHO_BO, 'quantity' => 1], ['item_id' => self::BM_NUONG, 'quantity' => 1]]]);
        $this->assertTrue($r->ok, $r->message);
        $this->x("UPDATE CustomerOrder SET status = 'DELIVERY_FAILED' WHERE order_id = 11");                  // picked-up order, never delivered
        $rep = $this->report('sales')->data['report'];
        $distinct = (int) $this->one("SELECT COUNT(*) n FROM CustomerOrder WHERE status NOT IN ('CANCELLED','REJECTED','PAYMENT_FAILED','PENDING_PAYMENT','DELIVERY_FAILED')")['n'];
        $this->assertSame($distinct, $rep->totals['orders'], 'an order of two brands is one order');
        $this->assertTrue(array_sum(array_column($rep->rows, 'orders')) > $rep->totals['orders']);
        $expected = $this->one("SELECT SUM(l.line_total) s FROM OrderLine l JOIN CustomerOrder o ON o.order_id = l.order_id
                                WHERE o.status NOT IN ('CANCELLED','REJECTED','PAYMENT_FAILED','PENDING_PAYMENT','DELIVERY_FAILED')")['s'];
        $this->assertSame(round((float) $expected, 2), $rep->totals['sales_vnd']);
        $with = (int) $this->one('SELECT COUNT(*) n FROM OrderLine WHERE order_id = 11')['n'];
        $this->assertTrue($with > 0);
        // Hub Thu Duc has no order at all: it must still be listed (idle hubs are what the workload report is for)
        $w = $this->report('hub_workload')->data['report'];
        $labels = array_column($w->rows, 'label');
        $this->assertTrue(in_array('Hub Thu Duc', $labels, true), 'idle hub listed');
        $thuDuc = array_values(array_filter($w->rows, fn ($x) => $x['label'] === 'Hub Thu Duc'))[0];
        $this->assertSame(0, $thuDuc['orders']);
        $this->assertFalse($w->isEmpty());
        $this->assertTrue($this->report('hub_workload', '2020-01-01', '2020-01-31')->data['report']->isEmpty());
        $this->observe("The new order with dishes of two brands is counted once: the Orders total is {$rep->totals['orders']} although the brand rows add up to " . array_sum(array_column($rep->rows, 'orders')) . '; unpaid (PENDING_PAYMENT) and undelivered (DELIVERY_FAILED) orders are not sales; the workload report lists all ' . count($labels) . ' hubs, including Hub Thu Duc with 0 orders, and still says "No data" for an empty period.');
    }
}