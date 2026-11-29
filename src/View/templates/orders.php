<h1>My orders</h1><p class="sub">Follow, change or cancel your orders.</p>
<?php if (!$orders): ?><div class="card muted">You have not ordered yet. <a href="index.php">Browse the menu</a>.</div><?php endif; ?>
<div class="grid">
<?php foreach ($orders as $o): ?>
  <div class="card row"><div><b>Order #<?= (int) $o['order_id'] ?></b> · <?= $h($o['hub_name']) ?> · <span class="muted"><?= $h($o['created_at']) ?></span>
    <div class="muted"><?= $h($o['items']) ?></div></div>
    <div style="text-align:right"><span class="badge <?= in_array($o['status'], ['REJECTED', 'CANCELLED', 'PAYMENT_FAILED', 'DELIVERY_FAILED'], true) ? 'bad' : (in_array($o['status'], ['OVERDUE', 'PENDING_PAYMENT'], true) ? 'warn' : '') ?>"><?= $h(str_replace('_', ' ', $o['status'])) ?></span>
      <div><b><?= $vnd($o['total']) ?></b></div><a class="btn small alt" href="index.php?page=order&id=<?= (int) $o['order_id'] ?>">Open</a></div></div>
<?php endforeach; ?></div>
