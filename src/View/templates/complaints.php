<h1>Complaints &amp; refunds</h1><p class="sub">Decide on each complaint: no refund, a partial refund or a full refund of what the customer paid.</p>
<div class="layout"><div class="grid">
<?php if (!$open): ?><div class="card muted">No open complaint.</div><?php endif; ?>
<?php foreach ($open as $c): $max = \SaigonBite\Controller\ComplaintController::refundable($c['payment_status'] === null ? null
    : ['status' => $c['payment_status'], 'amount' => $c['paid_amount'], 'refund_amount' => $c['refunded_so_far']]); ?>
  <div class="card" id="c<?= (int) $c['complaint_id'] ?>" style="<?= $selectedId === (int) $c['complaint_id'] ? 'border-color:var(--orange);border-width:2px' : '' ?>">
    <div class="row"><b>Complaint #<?= (int) $c['complaint_id'] ?> · order #<?= (int) $c['order_id'] ?></b><span class="badge warn"><?= $h($reasons[$c['reason']] ?? $c['reason']) ?></span></div>
    <p class="muted" style="margin:4px 0"><?= $h($c['customer_name']) ?> · <?= $h($c['hub_name']) ?> · sent <?= $h($c['created_at']) ?></p>
    <blockquote><?= $h($c['description']) ?></blockquote>
    <table>
      <tr><td class="muted">Items</td><td><?= $h($c['items']) ?></td></tr>
      <tr><td class="muted">Order</td><td><?= $h(str_replace('_', ' ', $c['order_status'])) ?> · placed <?= $h($c['ordered_at']) ?><?php if ($c['delivered_at']): ?> · delivered <?= $h($c['delivered_at']) ?><?php endif; ?>
        <?php if ($c['failure_reason']): ?><div class="muted">Delivery problem: <?= $h($c['failure_reason']) ?></div><?php endif; ?></td></tr>
      <tr><td class="muted">Payment</td><td><?= $h(str_replace('_', ' ', (string) $c['payment_method'])) ?> · <?= $h(str_replace('_', ' ', (string) $c['payment_status'])) ?> · <?= $vnd($c['paid_amount'] ?? 0) ?></td></tr>
      <tr class="total"><td>Refundable</td><td><?= $vnd($max) ?></td></tr></table>
    <form method="post" action="index.php?page=complaints"><?= \SaigonBite\View\View::csrf($csrf) ?><input type="hidden" name="complaint_id" value="<?= (int) $c['complaint_id'] ?>">
      <div class="grid g2"><div><label>Decision</label><select name="decision" required>
        <?php foreach ($decisions as $k => $v): if ($k !== 'NO_REFUND' && $max <= 0) { continue; } ?><option value="<?= $k ?>"><?= $h($v) ?><?= $k === 'FULL' ? ' (' . $vnd($max) . ')' : '' ?></option><?php endforeach; ?></select></div>
        <div><label>Partial amount (VND)</label><input name="amount" placeholder="only for a partial refund" <?= $max <= 0 ? 'disabled' : '' ?>></div></div>
      <label>Note to the customer</label><input name="note" required placeholder="e.g. Sorry for the delay, we refund the delivery fee">
      <p><button class="btn">Close complaint</button></p>
      <?php if ($max <= 0): ?><p class="muted">Nothing was paid for this order (cash not collected), so no refund is possible.</p><?php endif; ?></form>
  </div>
<?php endforeach; ?></div>
<aside class="card"><h2>Recently decided</h2>
  <?php if (!$resolved): ?><p class="muted">No decision yet.</p><?php endif; ?>
  <?php foreach ($resolved as $c): ?><div class="ticket"><div class="row"><b>#<?= (int) $c['complaint_id'] ?> · order #<?= (int) $c['order_id'] ?></b>
    <span class="badge <?= $c['decision'] === 'NO_REFUND' ? 'bad' : '' ?>"><?= $h($decisions[$c['decision']] ?? $c['decision']) ?></span></div>
    <div class="muted"><?= $vnd($c['refund_amount']) ?> · <?= $h($c['decided_by_name']) ?> · <?= $h($c['decided_at']) ?></div><div><?= $h($c['decision_note']) ?></div></div><?php endforeach; ?></aside></div>
