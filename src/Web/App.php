<?php
declare(strict_types=1);

namespace SaigonBite\Web;

use PDO;
use SaigonBite\Controller\AuthController;
use SaigonBite\Controller\ComplaintController;
use SaigonBite\Controller\CustomerAccountController;
use SaigonBite\Controller\DeliveryController;
use SaigonBite\Controller\ManagementReportController;
use SaigonBite\Controller\MenuItemController;
use SaigonBite\Controller\OrderController;
use SaigonBite\Controller\OrderTrackingController;
use SaigonBite\Database;
use SaigonBite\Domain\Order;
use SaigonBite\Repository\AddressRepository;
use SaigonBite\Repository\AuditLogRepository;
use SaigonBite\Repository\HubRepository;
use SaigonBite\Repository\MenuItemRepository;
use SaigonBite\Repository\OrderRepository;
use SaigonBite\Repository\PaymentRepository;
use SaigonBite\Repository\VoucherRepository;
use SaigonBite\Result;
use SaigonBite\Service\FakePaymentGateway;
use SaigonBite\Service\Notifier;
use SaigonBite\View\CancelEditOrderView;
use SaigonBite\View\ComplaintView;
use SaigonBite\View\ConfirmRejectOrderView;
use SaigonBite\View\DeliverOrderView;
use SaigonBite\View\Layout;
use SaigonBite\View\ManagementReportView;
use SaigonBite\View\MenuManagementView;
use SaigonBite\View\PlaceOrderView;
use SaigonBite\View\RegisterCustomerView;
use SaigonBite\View\TrackOrderView;

/** Front controller: routes a page request to a controller and a view, keeps the session and checks roles. */
final class App
{
    private PDO $pdo;
    private AuthController $auth;
    private CustomerAccountController $accounts;
    private OrderController $orders;
    private MenuItemController $menus;
    private ManagementReportController $reports;
    private DeliveryController $deliveries;
    private OrderTrackingController $tracking;
    private ComplaintController $complaints;
    private Layout $layout;

    public function __construct(private array $config, private Database $db)
    {
        $this->pdo = $db->pdo();
        $notifier = new Notifier();
        $gateway = new FakePaymentGateway($config['payment_demo_outcome'] ?? 'AUTHORIZED');
        $this->auth = new AuthController($db, $config);
        $this->accounts = new CustomerAccountController($db, $config);
        $this->orders = new OrderController($db, $config, $gateway, $notifier);
        $this->menus = new MenuItemController($db, $config);
        $this->reports = new ManagementReportController($db, $config);
        $this->deliveries = new DeliveryController($db, $config, $notifier);
        $this->tracking = new OrderTrackingController($db, $config, $notifier);
        $this->complaints = new ComplaintController($db, $config, $gateway, $notifier);
        $this->layout = new Layout();
    }

    //plumbing
    private function customer(): ?array
    {
        return $_SESSION['customer'] ?? null;
    }

    private function staff(): ?array
    {
        return $_SESSION['staff'] ?? null;
    }

    private function csrf(): string
    {
        return $_SESSION['csrf'] ??= bin2hex(random_bytes(16));
    }

    private function flash(Result|array $r): void
    {
        $_SESSION['flash'][] = $r instanceof Result ? ['ok' => $r->ok, 'message' => $r->message, 'errors' => $r->errors]
                                                    : $r + ['errors' => []];
    }

    private function redirect(string $to): never
    {
        header('Location: ' . $to);
        exit;
    }

    private function show(string $title, string $body, string $page): void
    {
        $flash = $_SESSION['flash'] ?? [];
        unset($_SESSION['flash']);
        echo $this->layout->wrap($title, $body, $page, $this->customer(), $this->staff(), $flash);
    }

    private function checkCsrf(): void
    {
        if (!hash_equals($this->csrf(), (string) ($_POST['csrf'] ?? ''))) {
            http_response_code(400);
            exit('Invalid or missing form token. Go back and reload the page.');
        }
    }

    private function requireCustomer(): array
    {
        if (!$this->customer()) {
            $this->flash(['ok' => false, 'message' => 'Please log in first.']);
            $this->redirect('index.php?page=login');
        }
        return $this->customer();
    }

    /** Role check of a page; a refused attempt is audited (T-23) */
    private function requireStaff(string $role): array
    {
        $staff = $this->staff();
        if (!$staff || $staff['role'] !== $role) {
            $this->db->transaction(function (PDO $pdo) use ($staff) {
                (new AuditLogRepository($pdo))->record($staff ? 'STAFF' : 'CUSTOMER',
                    $staff['id'] ?? ($this->customer()['id'] ?? null), 'Access', null, 'ACCESS_DENIED', substr((string) ($_GET['page'] ?? ''), 0, 40));
            });
            http_response_code(403);
            $this->show('Access denied', $this->layout->forbidden(), 'forbidden');
            exit;
        }
        return $staff;
    }

    public function handle(): void
    {
        $page = (string) ($_GET['page'] ?? 'home');
        $post = $_SERVER['REQUEST_METHOD'] === 'POST';
        if ($post) {
            $this->checkCsrf();
        }
        if ($this->staff() && $page === 'home') {
            $page = ['KITCHEN_STAFF' => 'kitchen', 'SHIPPER' => 'delivery', 'OFFICE_STAFF' => 'complaints', 'ADMIN' => 'admin', 'MANAGER' => 'reports'][$this->staff()['role']] ?? 'logout';
        }
        $method = 'page' . str_replace(' ', '', ucwords(str_replace('_', ' ', $page)));
        if (!method_exists($this, $method) || $page === 'handle') {
            http_response_code(404);
            $this->show('Not found', '<div class="card"><h1>Page not found</h1></div>', '404');
            return;
        }
        $this->$method($post);
        if (!$post) {
            $_SESSION['last_page'] = $page;
        }
    }

    // UC1
    private function pageRegister(bool $post): void
    {
        $view = new RegisterCustomerView();
        $old = [];
        if ($post) {
            $data = $view->collectInput($_POST);
            $r = $this->accounts->execute($data);
            $this->flash($r);
            if ($r->ok) {
                session_regenerate_id(true);                                  // new session id once the visitor is authenticated
                $_SESSION['customer'] = ['id' => $r->data['customer_id'], 'name' => $data['name'], 'type' => $data['customer_type']];
                $this->redirect('index.php?page=addresses');
            }
            $old = $data;
        }
        $this->show('Create account', $view->display($old, $this->csrf()), 'register');
    }

    private function pageLogin(bool $post): void
    {
        if ($post) {
            $who = ($_POST['who'] ?? '') === 'staff' ? 'login_staff' : 'login_customer';
            $r = $this->auth->execute(['action' => $who, 'identifier' => $_POST['identifier'] ?? '', 'password' => $_POST['password'] ?? '']);
            if ($r->ok) {
                session_regenerate_id(true);                                  // prevents session fixation
                unset($_SESSION['customer'], $_SESSION['staff']);
                if ($who === 'login_staff') {
                    $_SESSION['staff'] = ['id' => $r->data['staff_id'], 'name' => $r->data['name'], 'role' => $r->data['role'], 'hub_id' => $r->data['hub_id']];
                    $this->redirect('index.php');
                }
                $type = $this->pdo->query('SELECT customer_type FROM Customer WHERE customer_id = ' . (int) $r->data['customer_id'])->fetchColumn();
                $_SESSION['customer'] = ['id' => $r->data['customer_id'], 'name' => $r->data['name'], 'type' => $type];
                $this->redirect('index.php');
            }
            $this->flash($r);
        }
        ob_start();
        $csrf = $this->csrf();
        $h = fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        require dirname(__DIR__) . '/View/templates/login.php';
        $this->show('Log in', (string) ob_get_clean(), 'login');
    }

    private function pageLogout(bool $post): void
    {
        $_SESSION = [];
        session_regenerate_id(true);
        $this->redirect('index.php');
    }

    private function pageAddresses(bool $post): void
    {
        $c = $this->requireCustomer();
        $view = new RegisterCustomerView();
        $old = [];
        if ($post) {
            $data = $view->collectAddress($_POST, (int) $c['id']);
            $data['action'] = (string) ($_POST['do'] ?? '');
            $r = $this->accounts->execute($data);
            $this->flash($r);
            if ($r->ok) {
                $this->redirect('index.php?page=addresses');
            }
            $old = $data;
        }
        $editId = isset($_GET['edit']) ? (int) $_GET['edit'] : null;
        $list = $this->accounts->execute(['action' => 'list_addresses', 'customer_id' => $c['id']])->data['addresses'];
        if ($editId && !$old) {
            foreach ($list as $a) {
                if ($a->addressId === $editId) {
                    $old = ['recipient' => $a->recipient, 'address_type' => $a->addressType, 'street' => $a->street, 'city' => $a->city,
                        'latitude' => $a->latitude, 'longitude' => $a->longitude];
                }
            }
        }
        $this->show('Saved addresses', $view->addresses($list, $old, $this->csrf(), $editId), 'addresses');
    }

    // UC2
    /** @return array{hub_id:?int,hub_name:?string,lines:array,subtotal:float} */
    private function bagView(): array
    {
        $bag = $_SESSION['bag'] ?? ['hub_id' => null, 'items' => []];
        $repo = new MenuItemRepository($this->pdo);
        $lines = [];
        $sub = 0.0;
        foreach ($bag['items'] as $id => $qty) {
            $m = $repo->findById((int) $id);
            if ($m) {
                $lines[] = ['item_id' => $m->itemId, 'name' => $m->name, 'price' => (float) $m->price, 'qty' => (int) $qty];
                $sub += (float) $m->price * $qty;
            }
        }
        $hub = $bag['hub_id'] ? (new HubRepository($this->pdo))->findById((int) $bag['hub_id']) : null;
        return ['hub_id' => $bag['hub_id'], 'hub_name' => $hub?->hubName, 'lines' => $lines, 'subtotal' => $sub];
    }

    private function pageHome(bool $post): void
    {
        $brandId = isset($_GET['brand']) ? (int) $_GET['brand'] : null;
        $menus = new MenuItemRepository($this->pdo);
        $items = array_values(array_filter($menus->listOrderable(), fn ($i) => $brandId === null || (int) $i['brand_id'] === $brandId));
        $brands = array_values(array_filter($menus->listBrands(), fn ($b) => $b['status'] === 'ACTIVE'));
        $view = new PlaceOrderView();
        $this->show('Discover', $view->home((new HubRepository($this->pdo))->listAll(), $items, $brands, $this->bagView(), $brandId,
            $this->customer(), $this->csrf()), 'home');
    }

    private function pageBag(bool $post): void
    {
        $bag = $_SESSION['bag'] ?? ['hub_id' => null, 'items' => []];
        $id = (int) ($_POST['item_id'] ?? 0);
        switch ($_POST['do'] ?? '') {
            case 'hub':
                $bag['hub_id'] = (int) $_POST['hub_id'];
                break;
            case 'add':
                if (!$bag['hub_id']) {
                    $this->flash(['ok' => false, 'message' => 'Choose a hub first, then add dishes.']);
                } else {
                    $bag['items'][$id] = ($bag['items'][$id] ?? 0) + 1;
                }
                break;
            case 'remove':
                if (isset($bag['items'][$id]) && --$bag['items'][$id] <= 0) {
                    unset($bag['items'][$id]);
                }
                break;
            case 'clear':
                $bag = ['hub_id' => $bag['hub_id'], 'items' => []];
                break;
        }
        $_SESSION['bag'] = $bag;
        $this->redirect(($_SESSION['last_page'] ?? '') === 'checkout' ? 'index.php?page=checkout' : 'index.php');
    }

    private function pageCheckout(bool $post): void
    {
        $c = $this->requireCustomer();
        $bag = $this->bagView();
        if (!$bag['hub_id'] || !$bag['lines']) {
            $this->flash(['ok' => false, 'message' => 'Your bag is empty. Choose a hub and add dishes.']);
            $this->redirect('index.php');
        }
        $view = new PlaceOrderView();
        $quote = null;
        $alternatives = [];
        $old = ['payment_method' => 'CASH'];
        if ($post) {
            $do = ($_POST['do'] ?? '') === 'place' ? 'place' : 'quote';
            $data = $view->collectInput($_POST, $_SESSION['bag'], (int) $c['id'], $do);
            $r = $this->orders->execute($data);
            $old = $data;
            $alternatives = $r->data['alternatives'] ?? [];
            if ($r->ok && $do === 'place') {
                $_SESSION['bag']['items'] = [];
                $this->flash($r);
                $this->redirect('index.php?page=order&id=' . (int) $r->data['order_id']);
            }
            if ($do === 'place' && !$r->ok && isset($r->data['order_id'])) {          // order saved but payment failed
                $_SESSION['bag']['items'] = [];
                $this->flash($r);
                $this->redirect('index.php?page=order&id=' . (int) $r->data['order_id']);
            }
            if ($r->ok) {
                $quote = $r->data;
            } else {
                $this->flash($r);
            }
        }
        $hub = ['hub_name' => $bag['hub_name']];
        $addresses = (new AddressRepository($this->pdo))->listForCustomer((int) $c['id']);
        $this->show('Checkout', $view->checkout($bag['lines'], $hub, $addresses, $old, $quote, $alternatives, (string) ($c['type'] ?? 'LOCAL'), $this->csrf()), 'checkout');
    }

    //my orders (UC3)
    private function pageOrders(bool $post): void
    {
        $c = $this->requireCustomer();
        $rows = (new OrderRepository($this->pdo))->listForCustomer((int) $c['id']);
        $this->show('My orders', (new CancelEditOrderView())->orders($rows), 'orders');
    }

    private function pageOrder(bool $post): void
    {
        $c = $this->requireCustomer();
        $id = (int) ($_GET['id'] ?? 0);
        $view = new CancelEditOrderView();
        if ($post) {
            $track = new TrackOrderView();
            $r = match ((string) ($_POST['do'] ?? '')) {
                'rate'     => $this->tracking->execute($track->collectRating($_POST, (int) $c['id'], $id)),
                'complain' => $this->complaints->execute($track->collectComplaint($_POST, (int) $c['id'], $id)),
                default    => $this->orders->execute($view->collectInput($_POST, (int) $c['id'], $id)),
            };
            $this->flash($r);
            $this->redirect('index.php?page=order&id=' . $id);
        }
        $orders = new OrderRepository($this->pdo);
        $order = $orders->detail($id);
        if (!$order || (int) $order['customer_id'] !== (int) $c['id']) {
            http_response_code(404);
            $this->show('Not found', '<div class="card"><h1>Order not found</h1></div>', '404');
            return;
        }
        $domain = $orders->findById($id);
        $now = $this->db->now();
        $changeable = $domain->canBeChanged($now, (int) $this->config['change_window_minutes']);
        $cancellable = $domain->canBeCancelled($now, (int) $this->config['change_window_minutes']);
        $voucher = $order['voucher_id'] ? (new VoucherRepository($this->pdo))->findById((int) $order['voucher_id'])?->code : null;
        $this->show('Order #' . $id, $view->detail($order, $orders->linesWithNames($id), (new PaymentRepository($this->pdo))->findByOrder($id),
            (new AddressRepository($this->pdo))->listForCustomer((int) $c['id']), $voucher, $changeable, $this->csrf(),
            $this->tracking->execute(['action' => 'track', 'customer_id' => $c['id'], 'order_id' => $id])->data, $cancellable), 'order');
    }

    /** Receipt of a paid order (printable). */
    private function pageReceipt(bool $post): void
    {
        $c = $this->requireCustomer();
        $id = (int) ($_GET['id'] ?? 0);
        $r = $this->tracking->execute(['action' => 'receipt', 'customer_id' => $c['id'], 'order_id' => $id]);
        if (!$r->ok) {
            $this->flash($r);
            $this->redirect($id ? 'index.php?page=order&id=' . $id : 'index.php?page=orders');
        }
        $this->show('Receipt ' . $r->data['receipt_no'], (new TrackOrderView())->receipt($r->data), 'order');
    }

    //kitchen (UC4)
    private function pageKitchen(bool $post): void
    {
        $s = $this->requireStaff('KITCHEN_STAFF');
        $view = new ConfirmRejectOrderView();
        if ($post) {
            $r = $this->orders->execute($view->collectInput($_POST, (int) $s['id']));
            $this->flash($r);
            $this->redirect('index.php?page=kitchen');
        }
        $this->orders->execute(['action' => 'flag_overdue']);
        $list = $this->orders->execute(['action' => 'list_pending', 'staff_id' => $s['id']])->data['orders'];
        $selected = isset($_GET['order']) ? (new OrderRepository($this->pdo))->pendingOfHub((int) $s['hub_id'], (int) $_GET['order']) : null;
        $hub = $this->pdo->query('SELECT * FROM Hub WHERE hub_id = ' . (int) $s['hub_id'])->fetch();
        $inKitchen = $this->orders->execute(['action' => 'list_in_kitchen', 'staff_id' => $s['id']])->data['orders'] ?? [];
        $this->show('Kitchen orders', $view->display($list, $selected, $hub, $this->csrf(), (int) $this->config['overdue_after_minutes'], $inKitchen), 'kitchen');
    }

    //shipper: deliver an order
    private function pageDelivery(bool $post): void
    {
        $s = $this->requireStaff('SHIPPER');
        $view = new DeliverOrderView();
        if ($post) {
            $r = $this->deliveries->execute($view->collectInput($_POST, (int) $s['id']));
            $this->flash($r);
            $this->redirect('index.php?page=delivery');
        }
        $d = $this->deliveries->execute(['action' => 'list', 'staff_id' => $s['id']])->data;
        $this->show('Deliveries', $view->display($d['ready'] ?? [], $d['mine'] ?? [], $d['history'] ?? [], $s,
            DeliveryController::FAILURE_REASONS, $this->csrf()), 'delivery');
    }

    //office staff: handle a complaint and decide on a refund
    private function pageComplaints(bool $post): void
    {
        $s = $this->requireStaff('OFFICE_STAFF');
        $view = new ComplaintView();
        if ($post) {
            $r = $this->complaints->execute($view->collectInput($_POST, (int) $s['id']));
            $this->flash($r);
            $this->redirect('index.php?page=complaints' . ($r->ok ? '' : '&c=' . (int) ($_POST['complaint_id'] ?? 0) . '#c' . (int) ($_POST['complaint_id'] ?? 0)));
        }
        $d = $this->complaints->execute(['action' => 'list', 'staff_id' => $s['id']])->data;
        $this->show('Complaints', $view->display($d['open'] ?? [], $d['resolved'] ?? [], isset($_GET['c']) ? (int) $_GET['c'] : null,
            ComplaintController::REASONS, ComplaintController::DECISIONS, $this->csrf()), 'complaints');
    }

    //administrator (UC5)
    private function pageAdmin(bool $post): void
    {
        $s = $this->requireStaff('ADMIN');
        $view = new MenuManagementView();
        if ($post) {
            $r = $this->menus->execute($view->collectInput($_POST, (int) $s['id']));
            $this->flash($r);
            $this->redirect('index.php?page=admin');
        }
        $brandId = isset($_GET['brand']) ? (int) $_GET['brand'] : null;
        $cat = $this->menus->execute(['action' => 'list', 'staff_id' => $s['id'], 'brand_id' => $brandId])->data;
        $edit = null;
        if (isset($_GET['item'])) {
            foreach ((new MenuItemRepository($this->pdo))->listItems() as $m) {
                if ((int) $m['item_id'] === (int) $_GET['item']) {
                    $edit = $m;
                }
            }
        }
        $this->show('Menu & brands', $view->display($cat['brands'], $cat['items'], $edit, $brandId, $this->csrf()), 'admin');
    }

    //manager (UC6)
    private function pageReports(bool $post): void
    {
        $s = $this->requireStaff('MANAGER');
        $view = new ManagementReportView();
        $today = date('Y-m-d');
        $form = ['type' => $_GET['type'] ?? 'sales', 'start' => $_GET['start'] ?? date('Y-m-d', strtotime('-7 days')), 'end' => $_GET['end'] ?? $today,
            'hub_id' => $_GET['hub_id'] ?? ''];
        $report = null;
        $errors = [];
        if (isset($_GET['type'])) {
            $r = $this->reports->execute($view->collectInput($form, (int) $s['id']));
            $report = $r->data['report'] ?? null;
            $errors = $r->ok ? [] : ($r->errors ?: [$r->message]);
        }
        $this->show('Reports', $view->display($form, (new HubRepository($this->pdo))->listAll(), $report, $errors, $this->csrf()), 'reports');
    }
}
