<?php
/**
 * Integrated scenario of report section 4.3.6 (UC1 -> UC2 -> UC4 -> UC3 -> UC5 -> UC6) run against the real code and
 * the sample data. WARNING: re-creates the database saigonbitef3 (like tests/run.php).
 *   php tests/integration.php
 */
declare(strict_types=1);

require dirname(__DIR__) . '/src/autoload.php';
require __DIR__ . '/TestCase.php';

use SaigonBite\Controller\{CustomerAccountController, ManagementReportController, MenuItemController, OrderController};
use SaigonBite\Database;
use SaigonBite\Service\{FakePaymentGateway, Notifier};
use SaigonBite\Tests\TestCase;

$config = require dirname(__DIR__) . '/config.php';
date_default_timezone_set($config['timezone']);
TestCase::resetDatabase($config);
$db = Database::fromConfig($config);
$notifier = new Notifier();
$accounts = new CustomerAccountController($db, $config);
$orders = new OrderController($db, $config, new FakePaymentGateway('AUTHORIZED'), $notifier);
$menus = new MenuItemController($db, $config);
$reports = new ManagementReportController($db, $config);
$q = fn (string $sql) => $db->pdo()->query($sql)->fetchAll();
$val = fn (string $sql) => $db->pdo()->query($sql)->fetchColumn();
$msg = fn ($r) => $r->message . ($r->errors ? ' (' . implode('; ', $r->errors) . ')' : '');
$step = function (string $n, string $uc, string $text) { printf("%-3s %-14s %s\n", $n, $uc, $text); };
$load = fn (int $hub) => (int) $val("SELECT current_load FROM Hub WHERE hub_id = $hub");
$customersBefore = (int) $val('SELECT COUNT(*) FROM Customer');

// 1 UC1
$r = $accounts->execute(['action' => 'register', 'customer_type' => 'LOCAL', 'name' => 'Le Thi Cam', 'phone' => '0911222333', 'password' => 'password1']);
$cust = $r->data['customer_id'];
$a = $accounts->execute(['action' => 'add_address', 'customer_id' => $cust, 'recipient' => 'Le Thi Cam', 'address_type' => 'HOME',
    'street' => '10 Pasteur, District 1', 'city' => '', 'latitude' => '10.775', 'longitude' => '106.700']);
$step('1', 'UC1', "register: {$msg($r)}; customer $cust status " . $val("SELECT status FROM Customer WHERE customer_id = $cust")
    . "; address {$a->data['address_id']} saved");

// 2 UC1 alternate
$d = $accounts->execute(['action' => 'register', 'customer_type' => 'LOCAL', 'name' => 'Other', 'phone' => '0911222333', 'password' => 'password1']);
$t = $accounts->execute(['action' => 'register', 'customer_type' => 'TOURIST', 'name' => 'Tom', 'email' => 'tom@example.com', 'password' => 'password1']);
$step('2', 'UC1 alternate', "duplicate phone: {$msg($d)}; tourist without passport: {$msg($t)}; customers " . $val('SELECT COUNT(*) FROM Customer') . ' (was ' . ($customersBefore + 1) . ')');

// 3 UC2
$before = $load(1);
$A = $orders->execute(['action' => 'place', 'customer_id' => $cust, 'hub_id' => 1, 'address_id' => $a->data['address_id'],
    'items' => [['item_id' => 1, 'quantity' => 2], ['item_id' => 4, 'quantity' => 1]], 'voucher_code' => 'WELCOME10', 'payment_method' => 'CASH']);
$o = $q('SELECT * FROM CustomerOrder WHERE order_id = ' . $A->data['order_id'])[0];
$step('3', 'UC2', "cash order A: id {$o['order_id']} {$o['status']}, subtotal " . number_format((float) $o['subtotal']) . ' + delivery ' . number_format((float) $o['delivery_fee'])
    . ' - discount ' . number_format((float) $o['discount']) . ' = total ' . number_format((float) $o['total']) . "; hub load $before to " . $load(1));

// 4 UC2 alternate
$n0 = (int) $val('SELECT COUNT(*) FROM CustomerOrder');
$e = $orders->execute(['action' => 'place', 'customer_id' => $cust, 'hub_id' => 1, 'address_id' => $a->data['address_id'], 'items' => [['item_id' => 1, 'quantity' => 2]], 'voucher_code' => 'SUMMER5', 'payment_method' => 'CASH']);
$s = $orders->execute(['action' => 'place', 'customer_id' => $cust, 'hub_id' => 1, 'address_id' => $a->data['address_id'], 'items' => [['item_id' => 10, 'quantity' => 1]], 'voucher_code' => '', 'payment_method' => 'CASH']);
$step('4', 'UC2 alternate', "expired voucher: {$msg($e)}; sold-out item: {$msg($s)}; orders unchanged: " . ($n0 === (int) $val('SELECT COUNT(*) FROM CustomerOrder') ? 'yes' : 'NO'));

// 5 UC2 online
$b4 = $load(1);
$B = $orders->execute(['action' => 'place', 'customer_id' => $cust, 'hub_id' => 1, 'address_id' => $a->data['address_id'], 'items' => [['item_id' => 2, 'quantity' => 2]], 'voucher_code' => '', 'payment_method' => 'ONLINE']);
$pay = $q('SELECT method, status FROM Payment WHERE order_id = ' . $B->data['order_id'])[0];
$step('5', 'UC2', "online order B: id {$B->data['order_id']} {$B->data['status']}, total " . number_format($B->data['total']) . "; payment {$pay['method']} {$pay['status']}; hub load $b4 to " . $load(1));

// 6 hub rule
$seen = [];
foreach ([16, 12, 10] as $l) {
    $db->pdo()->exec("UPDATE Hub SET current_load = $l WHERE hub_id = 3");
    $seen[] = "$l -> " . $val('SELECT load_status FROM Hub WHERE hub_id = 3');
}
$step('6', 'Hub rule S1/S2', 'Hub Thu Duc (thresholds 16 and 10): ' . implode(', ', $seen));
$db->pdo()->exec('UPDATE Hub SET current_load = 0 WHERE hub_id = 3');

// 7 capacity CHECK
try {
    $db->pdo()->exec('UPDATE Hub SET current_load = 21 WHERE hub_id = 3');
    $step('7', 'UC2 alternate', 'load 21 on capacity 20: ACCEPTED (unexpected)');
} catch (PDOException $ex) {
    $step('7', 'UC2 alternate', 'load 21 on capacity 20: rejected by the CHECK constraint (error ' . ($ex->errorInfo[1] ?? '?') . ')');
}

// 8 UC4 confirm A
$c = $orders->execute(['action' => 'confirm', 'staff_id' => 1, 'order_id' => $A->data['order_id']]);
$step('8', 'UC4', "{$msg($c)}; status " . $val('SELECT status FROM CustomerOrder WHERE order_id = ' . $A->data['order_id'])
    . '; customer notified: ' . (in_array(['customer:' . $cust, "your order {$A->data['order_id']} was accepted"], $notifier->messages, true) ? 'yes' : 'NO'));

// 9 UC3 cancel B
$b4 = $load(1);
$x = $orders->execute(['action' => 'cancel', 'customer_id' => $cust, 'order_id' => $B->data['order_id']]);
$p = $q('SELECT status, refund_amount FROM Payment WHERE order_id = ' . $B->data['order_id'])[0];
$step('9', 'UC3', "{$msg($x)}; status " . $val('SELECT status FROM CustomerOrder WHERE order_id = ' . $B->data['order_id']) . "; hub load $b4 to " . $load(1) . "; payment {$p['status']}, refund " . number_format((float) $p['refund_amount']));

// 10 UC4 alternate
$k = $orders->execute(['action' => 'confirm', 'staff_id' => 1, 'order_id' => $B->data['order_id']]);
$j = $orders->execute(['action' => 'reject', 'staff_id' => 1, 'order_id' => 1, 'reason' => '']);
$step('10', 'UC4 alternate', "confirm cancelled B: {$msg($k)}, state " . $val('SELECT status FROM CustomerOrder WHERE order_id = ' . $B->data['order_id']) . "; reject order 1 without reason: {$msg($j)}");

// 11 UC3 alternate (30 minutes later)
$db->pdo()->exec('UPDATE CustomerOrder SET created_at = NOW() - INTERVAL 30 MINUTE WHERE order_id = ' . $A->data['order_id']);
$l = $orders->execute(['action' => 'cancel', 'customer_id' => $cust, 'order_id' => $A->data['order_id']]);
$step('11', 'UC3 alternate', "cancel A 30 minutes later: {$msg($l)}; state " . $val('SELECT status FROM CustomerOrder WHERE order_id = ' . $A->data['order_id']));

// 12 UC5
$br = $menus->execute(['action' => 'create_brand', 'staff_id' => 4, 'name' => 'Che Dessert']);
$it = $menus->execute(['action' => 'create_item', 'staff_id' => 4, 'brand_id' => $br->data['brand_id'], 'name' => 'Che Ba Mau', 'price' => '25000', 'availability' => true]);
$dup = $menus->execute(['action' => 'create_brand', 'staff_id' => 4, 'name' => 'Che Dessert']);
$zero = $menus->execute(['action' => 'create_item', 'staff_id' => 4, 'brand_id' => $br->data['brand_id'], 'name' => 'Free', 'price' => '0']);
$step('12', 'UC5', "brand {$br->data['brand_id']} and item {$it->data['item_id']} created; duplicate brand: {$msg($dup)}; price 0: {$msg($zero)}");

// 13 UC5 archive
$del = $menus->execute(['action' => 'delete_item', 'staff_id' => 4, 'item_id' => 1]);
$lines = (int) $val('SELECT COUNT(*) FROM OrderLine l JOIN MenuItem m ON m.item_id = l.item_id WHERE m.item_id = 1');
$re = $orders->execute(['action' => 'quote', 'customer_id' => $cust, 'hub_id' => 1, 'address_id' => $a->data['address_id'], 'items' => [['item_id' => 1, 'quantity' => 1]]]);
$step('13', 'UC5', "delete Pho Bo Tai: outcome {$del->data['outcome']} ($lines order lines still readable); ordering it now: {$msg($re)}");

// 14 UC6
$from = date('Y-m-d', strtotime('-1 day'));
$to = date('Y-m-d');
$rep = fn (string $t, string $f = null, string $e = null) => $reports->execute(['action' => 'generate', 'staff_id' => 5, 'type' => $t, 'start' => $f ?? $from, 'end' => $e ?? $to])->data['report'];
$sales = $rep('sales');
$parts = implode('; ', array_map(fn ($r) => $r['label'] . ' ' . number_format($r['sales_vnd']), $sales->rows));
$wl = $rep('hub_workload');
$d1 = array_values(array_filter($wl->rows, fn ($r) => $r['label'] === 'Hub District 1'))[0];
$dp = $rep('delivery_performance');
$empty = $rep('sales', '2020-01-01', '2020-01-31');
$step('14', 'UC6', "Sales: $parts (total " . number_format($sales->totals['sales_vnd']) . ', ' . $sales->totals['orders'] . ' orders). Hub District 1: ' . $d1['orders'] . " orders, load {$d1['current_load']}/{$d1['capacity_limit']}; "
    . 'all hubs listed: ' . implode(', ', array_column($wl->rows, 'label')) . ". Delivery: {$dp->totals['delivered']} delivered, average {$dp->totals['avg_minutes']} min. Empty period: " . ($empty->isEmpty() ? 'no data for the selected period' : 'NOT EMPTY'));

// 15 audit
$audit = $q('SELECT action, COUNT(*) n FROM AuditLog WHERE audit_id > 1 GROUP BY action ORDER BY action');
$step('15', 'Audit', implode(', ', array_map(fn ($r) => "{$r['action']} {$r['n']}", $audit)));
