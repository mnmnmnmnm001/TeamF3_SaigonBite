<?php
$flow = ['PENDING_REVIEW' => 'Awaiting kitchen', 'ACCEPTED' => 'Accepted', 'PREPARING' => 'Preparing', 'READY' => 'Ready', 'PICKED_UP' => 'On the way', 'DELIVERED' => 'Delivered'];
$stopped = in_array($order['status'], ['REJECTED', 'CANCELLED', 'PAYMENT_FAILED', 'DELIVERY_FAILED', 'PENDING_PAYMENT'], true);
$keys = array_keys($flow); $pos = array_search($order['status'] === 'OVERDUE' ? 'PENDING_REVIEW' : $order['status'], $keys, true);
?>
<h1>Order #<?= (int) $order['order_id'] ?></h1>
<p class="sub"><?= $h($order['hub_name']) ?> · placed <?= $h($order['created_at']) ?> · <span class="badge <?= $stopped ? 'bad' : '' ?>"><?= $h(str_replace('_', ' ', $order['status'])) ?></span></p>
<?php if ($stopped): ?><div class="steps"><div class="off"><?= $h(str_replace('_', ' ', $order['status'])) ?></div></div>
<?php else: ?><div class="steps"><?php foreach ($flow as $k => $label): ?><div class="<?= $pos !== false && array_search($k, $keys, true) <= $pos ? 'on' : '' ?>"><?= $h($label) ?></div><?php endforeach; ?></div><?php endif; ?>
<?php if ($order['status'] === 'OVERDUE'): ?><div class="flash err">The kitchen has not answered yet; you can still wait or cancel.</div><?php endif; ?>
<?php if ($order['status'] === 'DELIVERY_FAILED' && !empty($tracking['delivery']['failure_reason'])): ?><div class="flash err">The delivery failed: <?= $h($tracking['delivery']['failure_reason']) ?>. You can send a complaint below.</div><?php endif; ?>
<?php if ($order['status'] === 'PICKED_UP'): ?><div class="flash ok">Your order is on the way<?= !empty($tracking['delivery']['shipper_name']) ? ' with ' . $h($tracking['delivery']['shipper_name']) : '' ?>.<?= ($payment['method'] ?? '') === 'CASH' ? ' Please have ' . $vnd($order['total']) . ' ready in cash.' : '' ?></div><?php endif; ?>
<?php if ($order['reject_reason']): ?><div class="flash err">Rejected by the kitchen: <?= $h($order['reject_reason']) ?></div><?php endif; ?>
<div class="layout"><div class="card">
<?php if ($changeable): ?>
  <form method="post" action="index.php?page=order&id=<?= (int) $order['order_id'] ?>"><?= \SaigonBite\View\View::csrf($csrf) ?><input type="hidden" name="do" value="edit">
  <h2>Your order</h2><p class="muted">Edit quantities (0 removes a dish). Changes are checked and priced again.</p>
  <table><?php foreach ($lines as $l): ?><tr><td><?= $h($l['item_name']) ?></td><td><?= $vnd($l['unit_price']) ?></td>
    <td><input type="number" min="0" name="qty[<?= (int) $l['item_id'] ?>]" value="<?= (int) $l['quantity'] ?>" style="width:80px"></td></tr><?php endforeach; ?></table>
  <label>Delivery address</label><select name="address_id"><?php foreach ($addresses as $a): ?><option value="<?= $a->addressId ?>" <?= $a->addressId === (int) $order['address_id'] ? 'selected' : '' ?>><?= $h($a->addressType) ?> · <?= $h($a->street) ?></option><?php endforeach; ?></select>
  <label>Voucher code</label><input name="voucher_code" value="<?= $h($voucherCode ?? '') ?>">
  <p><button class="btn">Review changes &amp; update price</button></p></form>
<?php else: ?>
  <h2>Your order</h2><table><?php foreach ($lines as $l): ?><tr><td><?= $h($l['item_name']) ?> × <?= (int) $l['quantity'] ?></td><td class="num"><?= $vnd($l['unit_price'] * $l['quantity']) ?></td></tr><?php endforeach; ?></table>
  <p class="muted">This order can no longer be changed (it is past the change window or already in the kitchen/on the way).</p>
  <?php if ($cancellable): ?><p class="muted">The kitchen has not answered in time, so you can still cancel it.</p><?php endif; ?>
<?php endif; ?></div>
<aside class="card"><h2>Order summary</h2><table>
  <tr><td class="muted">Subtotal</td><td class="num"><?= $vnd($order['subtotal']) ?></td></tr>
  <tr><td class="muted">Delivery fee</td><td class="num"><?= $vnd($order['delivery_fee']) ?></td></tr>
  <tr><td class="muted">Discount</td><td class="num">− <?= $vnd($order['discount']) ?></td></tr>
  <tr class="total"><td>Total</td><td class="num"><?= $vnd($order['total']) ?></td></tr></table>
  <?php if ($payment): ?><p>Payment: <b><?= $h(str_replace('_', ' ', $payment['method'])) ?></b> · <?= $h(str_replace('_', ' ', $payment['status'])) ?>
    <?php if ((float) $payment['refund_amount'] > 0): ?><br>Refund: <b><?= $vnd($payment['refund_amount']) ?></b><?php endif; ?></p><?php endif; ?>
  <?php if (!empty($tracking['has_receipt'])): ?><p><a class="btn small alt" href="index.php?page=receipt&id=<?= (int) $order['order_id'] ?>">View receipt</a></p><?php endif; ?>
  <?php if ($order['status'] === 'PAYMENT_FAILED'): ?>
    <form method="post" action="index.php?page=order&id=<?= (int) $order['order_id'] ?>" style="display:inline"><?= \SaigonBite\View\View::csrf($csrf) ?><input type="hidden" name="do" value="retry_payment"><input type="hidden" name="payment_method" value="ONLINE"><button class="btn small">Retry online payment</button></form>
    <form method="post" action="index.php?page=order&id=<?= (int) $order['order_id'] ?>" style="display:inline"><?= \SaigonBite\View\View::csrf($csrf) ?><input type="hidden" name="do" value="retry_payment"><input type="hidden" name="payment_method" value="CASH"><button class="btn small alt">Pay cash instead</button></form>
  <?php endif; ?>
  <?php if ($cancellable): ?>
    <form method="post" action="index.php?page=order&id=<?= (int) $order['order_id'] ?>" onsubmit="return confirm('Cancel this order?')"><?= \SaigonBite\View\View::csrf($csrf) ?><input type="hidden" name="do" value="cancel">
      <label>Reason (optional)</label><input name="reason"><p><button class="btn danger">Cancel order</button></p></form>
  <?php endif; ?></aside></div>
<?php if ($tracking): $t = $tracking; ?>
<div class="layout" style="margin-top:18px"><div class="grid">
<?php if ($t['can_rate']): ?>
  <form method="post" action="index.php?page=order&id=<?= (int) $order['order_id'] ?>" class="card"><?= \SaigonBite\View\View::csrf($csrf) ?><input type="hidden" name="do" value="rate">
    <h2>How was it?</h2><p class="muted">Rate the food and the delivery (1 = poor, 5 = excellent).</p>
    <?php foreach (['food_rating' => 'Food', 'delivery_rating' => 'Delivery'] as $field => $title): ?>
      <label><?= $title ?></label><div class="stars"><?php for ($i = 5; $i >= 1; $i--): ?><input type="radio" id="<?= $field . $i ?>" name="<?= $field ?>" value="<?= $i ?>" required><label for="<?= $field . $i ?>" title="<?= $i ?> star(s)">★</label><?php endfor; ?></div>
    <?php endforeach; ?>
    <label>Comment (optional)</label><textarea name="comment" rows="2" maxlength="500"></textarea>
    <p><button class="btn">Send rating</button></p></form>
<?php elseif ($t['rating']): $r = $t['rating']; ?>
  <div class="card"><h2>Your rating</h2>
    <p>Food <span class="gold"><?= str_repeat('★', (int) $r['food_rating']) ?></span><span class="muted"><?= str_repeat('★', 5 - (int) $r['food_rating']) ?></span>
       · Delivery <span class="gold"><?= str_repeat('★', (int) $r['delivery_rating']) ?></span><span class="muted"><?= str_repeat('★', 5 - (int) $r['delivery_rating']) ?></span></p>
    <?php if ($r['comment']): ?><blockquote><?= $h($r['comment']) ?></blockquote><?php endif; ?><p class="muted">Thank you for your feedback.</p></div>
<?php endif; ?>
<?php if ($t['complaint']): $c = $t['complaint']; ?>
  <div class="card"><h2>Your complaint</h2>
    <p><span class="badge <?= $c['status'] === 'OPEN' ? 'warn' : '' ?>"><?= $c['status'] === 'OPEN' ? 'Waiting for our office' : 'Answered' ?></span>
      <?= $h(\SaigonBite\Controller\ComplaintController::REASONS[$c['reason']] ?? $c['reason']) ?></p>
    <blockquote><?= $h($c['description']) ?></blockquote>
    <?php if ($c['status'] === 'RESOLVED'): ?><p><b><?= $h(\SaigonBite\Controller\ComplaintController::DECISIONS[$c['decision']] ?? $c['decision']) ?></b><?= (float) $c['refund_amount'] > 0 ? ': ' . $vnd($c['refund_amount']) : '' ?></p>
      <p class="muted"><?= $h($c['decision_note']) ?></p><?php endif; ?></div>
<?php elseif ($t['can_complain']): ?>
  <details class="card"><summary><b>Something wrong with this order?</b> Send a complaint</summary>
    <form method="post" action="index.php?page=order&id=<?= (int) $order['order_id'] ?>"><?= \SaigonBite\View\View::csrf($csrf) ?><input type="hidden" name="do" value="complain">
      <label>What went wrong?</label><select name="reason" required><option value="">Choose…</option>
        <?php foreach (\SaigonBite\Controller\ComplaintController::REASONS as $k => $v): ?><option value="<?= $k ?>"><?= $h($v) ?></option><?php endforeach; ?></select>
      <label>Tell us more</label><textarea name="description" rows="3" minlength="10" maxlength="500" required></textarea>
      <p><button class="btn">Send complaint</button></p><p class="muted">Our office staff review every complaint and decide on a refund.</p></form></details>
<?php endif; ?>
</div>
<aside class="card"><h2>Order progress</h2><ol class="timeline">
  <?php foreach ($t['timeline'] as $e): ?><li><span class="muted"><?= $h(substr((string) $e['at'], 5, 11)) ?></span> <?= $h($e['label']) ?></li><?php endforeach; ?></ol>
  <?php if (!empty($t['delivery']['shipper_name'])): ?><p class="muted">Shipper: <?= $h($t['delivery']['shipper_name']) ?></p><?php endif; ?>
  <?php if (in_array($order['status'], ['PENDING_REVIEW', 'OVERDUE', 'ACCEPTED', 'PREPARING', 'READY', 'PICKED_UP'], true) && !$cancellable): ?>
    <p class="muted">This page refreshes by itself every 30 seconds.</p><script>setTimeout(function(){location.reload();},30000);</script><?php endif; ?></aside></div>
<?php endif; ?>
