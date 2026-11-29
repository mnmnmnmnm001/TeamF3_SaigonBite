<div class="row"><div><h1>Kitchen orders</h1><p class="sub"><?= $h($hub['hub_name']) ?> · load <?= (int) $hub['current_load'] ?>/<?= (int) $hub['capacity_limit'] ?>
  <span class="badge <?= $hub['load_status'] === 'OPEN' ? '' : 'busy' ?>"><?= $h($hub['load_status'] === 'OPEN' ? 'Accepting orders' : $hub['load_status']) ?></span></p></div>
  <a class="btn alt" href="index.php?page=kitchen">Refresh</a></div>
<div class="layout"><div class="card"><h2>Incoming (<?= count($orders) ?>)</h2>
  <?php if (!$orders): ?><p class="muted">No order is waiting for a decision.</p><?php endif; ?>
  <table><?php foreach ($orders as $o): ?>
    <tr><td><b>#<?= (int) $o['order_id'] ?></b><div class="muted"><?= $h($o['created_at']) ?></div></td><td><?= $h($o['items']) ?></td>
      <td class="num"><?= $vnd($o['total']) ?><div><span class="badge <?= $o['status'] === 'OVERDUE' ? 'bad' : 'warn' ?>"><?= $o['status'] === 'OVERDUE' ? 'Overdue (&gt; ' . (int) $overdueMinutes . ' min)' : 'Awaiting' ?></span></div></td>
      <td><a class="btn small alt" href="index.php?page=kitchen&order=<?= (int) $o['order_id'] ?>">Open</a></td></tr><?php endforeach; ?></table></div>
<aside class="card"><?php if ($selected): ?><h2>Order #<?= (int) $selected['order_id'] ?></h2><p><?= $h($selected['items']) ?></p>
  <p class="muted">Kitchen units: <?= (int) $selected['load_units'] ?> · Total <?= $vnd($selected['total']) ?></p>
  <form method="post" action="index.php?page=kitchen"><?= \SaigonBite\View\View::csrf($csrf) ?><input type="hidden" name="order_id" value="<?= (int) $selected['order_id'] ?>">
    <label>Reject reason (required to reject)</label><input name="reason" placeholder="e.g. ingredient sold out">
    <p><button class="btn" name="do" value="reject" style="background:#a63a24">Reject order</button>
       <button class="btn green" name="do" value="confirm">Confirm order →</button></p></form>
  <p class="muted">Rejecting releases the reserved capacity and refunds a paid order. Customer data is not shown to the kitchen.</p>
<?php else: ?><h2>Select an order</h2><p class="muted">Open an order on the left to confirm or reject it.</p><?php endif; ?></aside></div>

<?php $cols = ['ACCEPTED' => ['Accepted – to cook', 'start_preparing', 'Start preparing'], 'PREPARING' => ['Preparing', 'mark_ready', 'Mark ready ✓'], 'READY' => ['Ready – waiting for a shipper', null, null]]; ?>
<h2 style="margin-top:26px">In the kitchen (<?= count($inKitchen) ?>)</h2>
<div class="grid g3">
<?php foreach ($cols as $state => [$title, $do, $label]): $list = array_values(array_filter($inKitchen, fn ($o) => $o['status'] === $state)); ?>
  <div class="card"><h2 style="font-size:17px"><?= $h($title) ?> <span class="muted">(<?= count($list) ?>)</span></h2>
  <?php if (!$list): ?><p class="muted">Nothing here.</p><?php endif; ?>
  <?php foreach ($list as $o): ?>
    <div class="ticket"><div class="row"><b>#<?= (int) $o['order_id'] ?></b><span class="muted"><?= $h(substr((string) $o['created_at'], 11, 5)) ?></span></div>
      <div><?= $h($o['items']) ?></div>
      <?php if ($do): ?><form method="post" action="index.php?page=kitchen" style="margin-top:8px"><?= \SaigonBite\View\View::csrf($csrf) ?>
        <input type="hidden" name="order_id" value="<?= (int) $o['order_id'] ?>"><button class="btn small <?= $state === 'PREPARING' ? 'green' : '' ?>" name="do" value="<?= $do ?>"><?= $h($label) ?></button></form>
      <?php else: ?><span class="badge">Shippers notified</span><?php endif; ?></div>
  <?php endforeach; ?></div>
<?php endforeach; ?></div>
<p class="muted">Once cooking starts the customer can no longer cancel or edit. The kitchen capacity is freed when the shipper picks the order up.</p>
