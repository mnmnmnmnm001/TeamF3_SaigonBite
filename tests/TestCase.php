<?php
declare(strict_types=1);

namespace SaigonBite\Tests;

use PDO;
use SaigonBite\Controller\ComplaintController;
use SaigonBite\Controller\CustomerAccountController;
use SaigonBite\Controller\DeliveryController;
use SaigonBite\Controller\ManagementReportController;
use SaigonBite\Controller\MenuItemController;
use SaigonBite\Controller\OrderController;
use SaigonBite\Controller\OrderTrackingController;
use SaigonBite\Database;
use SaigonBite\Service\FakePaymentGateway;
use SaigonBite\Service\Notifier;

final class AssertionFailed extends \Exception
{
}
abstract class TestCase
{
    // ids of the sample data
    protected const HUB_D1 = 1, HUB_BT = 2, HUB_TD = 3;
    protected const AN = 1, BINH = 2, JOHN = 3;                       // customers
    protected const ADDR_AN_HOME = 1, ADDR_AN_OFFICE = 2, ADDR_BINH = 3, ADDR_JOHN = 4;
    protected const PHO_BO = 1, PHO_GA = 2, QUAY = 3, BM_NUONG = 4, BM_OPLA = 5, BM_CHALUA = 6, BM_PATE = 7,
        CAESAR = 8, PAPAYA = 9, QUINOA = 10;
    protected const KITCHEN_D1 = 1, KITCHEN_BT = 2, SHIPPER = 3, ADMIN = 4, MANAGER = 5, SHIPPER_D1 = 6, OFFICE = 7;
    // sample orders of the fulfilment flow: 9 PREPARING, 10 READY (paid online), 11 PICKED_UP by SHIPPER (cash); complaint 1 on order 5

    protected array $config;
    protected Database $db;
    protected FakePaymentGateway $gateway;
    protected Notifier $notifier;
    protected CustomerAccountController $accounts;
    protected OrderController $orders;
    protected MenuItemController $menus;
    protected ManagementReportController $reports;
    protected DeliveryController $deliveries;
    protected OrderTrackingController $tracking;
    protected ComplaintController $complaints;
    private string $observed = '';

    public function __construct()
    {
        $this->config = require dirname(__DIR__) . '/config.php';
    }

    /** Re-creates the test database, schema and sample data. */
    public static function resetDatabase(array $config): void
    {
        $c = $config['db'];
        $dsn = $c['socket'] !== '' ? "mysql:unix_socket={$c['socket']};charset=utf8mb4"
                                   : "mysql:host={$c['host']};port={$c['port']};charset=utf8mb4";
        $pdo = new PDO($dsn, $c['user'], $c['pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => true]);
        $database = '`' . str_replace('`', '``', $c['name']) . '`';
        $pdo->exec("DROP DATABASE IF EXISTS {$database}");
        $pdo->exec("CREATE DATABASE {$database} CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        $pdo->exec("USE {$database}");
        $pdo->exec(file_get_contents(dirname(__DIR__) . '/database/SaigonBiteF3.sql'));
    }

    public function setUp(): void
    {
        self::resetDatabase($this->config);
        $this->db = Database::fromConfig($this->config);
        $this->gateway = new FakePaymentGateway('AUTHORIZED');
        $this->notifier = new Notifier();
        $this->accounts = new CustomerAccountController($this->db, $this->config);
        $this->orders = new OrderController($this->db, $this->config, $this->gateway, $this->notifier);
        $this->menus = new MenuItemController($this->db, $this->config);
        $this->reports = new ManagementReportController($this->db, $this->config);
        $this->deliveries = new DeliveryController($this->db, $this->config, $this->notifier);
        $this->tracking = new OrderTrackingController($this->db, $this->config, $this->notifier);
        $this->complaints = new ComplaintController($this->db, $this->config, $this->gateway, $this->notifier);
        $this->observed = '';
    }

    // ---- helpers
    protected function q(string $sql, array $args = []): array
    {
        $st = $this->db->pdo()->prepare($sql);
        $st->execute($args);
        return $st->fetchAll();
    }

    protected function one(string $sql, array $args = []): array
    {
        return $this->q($sql, $args)[0];
    }

    protected function x(string $sql, array $args = []): void
    {
        $this->db->pdo()->prepare($sql)->execute($args);
    }

    protected function place(array $over = []): \SaigonBite\Result
    {
        return $this->orders->execute(array_merge([
            'action' => 'place', 'customer_id' => self::AN, 'hub_id' => self::HUB_BT, 'address_id' => self::ADDR_AN_HOME,
            'items' => [['item_id' => self::BM_NUONG, 'quantity' => 2]], 'voucher_code' => '', 'payment_method' => 'CASH',
        ], $over));
    }

    protected function hubLoad(int $hubId): int
    {
        return (int) $this->one('SELECT current_load FROM Hub WHERE hub_id = ?', [$hubId])['current_load'];
    }

    protected function status(int $orderId): string
    {
        return $this->one('SELECT status FROM CustomerOrder WHERE order_id = ?', [$orderId])['status'];
    }

    // ---- assertions
    protected function assertTrue(mixed $cond, string $msg = 'expected true'): void
    {
        if (!$cond) {
            throw new AssertionFailed($msg);
        }
    }

    protected function assertFalse(mixed $cond, string $msg = 'expected false'): void
    {
        $this->assertTrue(!$cond, $msg);
    }

    protected function assertSame(mixed $expected, mixed $actual, string $msg = ''): void
    {
        if ($expected !== $actual) {
            throw new AssertionFailed(($msg ? "$msg: " : '') . 'expected ' . var_export($expected, true) . ', got ' . var_export($actual, true));
        }
    }

    protected function assertContains(string $needle, string $haystack, string $msg = ''): void
    {
        $this->assertTrue(str_contains($haystack, $needle), ($msg ? "$msg: " : '') . "'$haystack' does not contain '$needle'");
    }

    /** Short text of what was observed; copied to "Actual result" of Section V. */
    protected function observe(string $text): void
    {
        $this->observed = $text;
    }

    public function observed(): string
    {
        return $this->observed;
    }
}
