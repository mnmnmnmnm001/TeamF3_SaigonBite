<?php /** @var string $title @var string $body @var string $page @var ?array $customer @var ?array $staff @var array $flash */ ?>
<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= $h($title) ?> · SaigonBite</title><link rel="stylesheet" href="assets/style.css"></head>
<body>
<header class="top"><div class="in">
  <a class="logo" href="index.php">saigonbite<b>*</b></a>
  <nav>
  <?php if ($staff): ?>
    <?php if ($staff['role'] === 'KITCHEN_STAFF'): ?><a class="<?= $page === 'kitchen' ? 'on' : '' ?>" href="index.php?page=kitchen">Kitchen orders</a><?php endif; ?>
    <?php if ($staff['role'] === 'SHIPPER'): ?><a class="<?= $page === 'delivery' ? 'on' : '' ?>" href="index.php?page=delivery">Deliveries</a><?php endif; ?>
    <?php if ($staff['role'] === 'OFFICE_STAFF'): ?><a class="<?= $page === 'complaints' ? 'on' : '' ?>" href="index.php?page=complaints">Complaints &amp; refunds</a><?php endif; ?>
    <?php if ($staff['role'] === 'ADMIN'): ?><a class="<?= $page === 'admin' ? 'on' : '' ?>" href="index.php?page=admin">Menu &amp; brands</a><?php endif; ?>
    <?php if ($staff['role'] === 'MANAGER'): ?><a class="<?= $page === 'reports' ? 'on' : '' ?>" href="index.php?page=reports">Reports</a><?php endif; ?>
  <?php else: ?>
    <a class="<?= $page === 'home' ? 'on' : '' ?>" href="index.php">Discover</a>
    <a class="<?= in_array($page, ['orders', 'order'], true) ? 'on' : '' ?>" href="index.php?page=orders">My orders</a>
    <a class="<?= $page === 'addresses' ? 'on' : '' ?>" href="index.php?page=addresses">Saved addresses</a>
  <?php endif; ?>
  </nav>
  <span class="who">
  <?php if ($staff): ?><?= $h($staff['name']) ?> (<?= $h(strtolower(str_replace('_', ' ', $staff['role']))) ?>) · <a href="index.php?page=logout">Log out</a>
  <?php elseif ($customer): ?>Hello, <?= $h($customer['name']) ?> · <a href="index.php?page=logout">Log out</a>
  <?php else: ?><a href="index.php?page=login">Log in</a> · <a class="btn small" href="index.php?page=register">Create account</a><?php endif; ?>
  </span>
</div></header>
<main>
  <?php foreach ($flash as $f): ?>
    <div class="flash <?= $f['ok'] ? 'ok' : 'err' ?>"><?= $h($f['message']) ?>
      <?php if (!empty($f['errors'])): ?><ul><?php foreach ($f['errors'] as $e): ?><li><?= $h($e) ?></li><?php endforeach; ?></ul><?php endif; ?>
    </div>
  <?php endforeach; ?>
  <?= $body ?>
</main></body></html>
