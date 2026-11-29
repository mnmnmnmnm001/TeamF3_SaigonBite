<?php /** @var array $order @var array $lines @var array $payment @var ?\SaigonBite\Domain\Address $address @var array $customer */
$paidAt = $payment['method'] === 'CASH' ? ($delivery['delivered_at'] ?? $payment['updated_at']) : $payment['created_at']; ?>
<p class="noprint"><a href="index.php?page=order&id=<?= (int) $order['order_id'] ?>">← Back to order #<?= (int) $order['order_id'] ?></a>
  <button class="btn small alt" onclick="window.print()">Print / save as PDF</button></p>
<div class="card receipt">
  <div class="row"><div><div class="logo">saigonbite<b>*</b></div><div class="muted">SaigonBite cloud kitchens · Ho Chi Minh City</div></div>
    <div style="text-align:right"><h2 style="margin:0">Receipt</h2><div><b><?= $h($receipt_no) ?></b></div><div class="muted"><?= $h($paidAt) ?></div></div></div>
  <hr>
  <div class="grid g2">
    <div><div class="muted">Customer</div><b><?= $h($customer['full_name']) ?></b><div class="muted"><?= $customer['customer_type'] === 'TOURIST' ? 'Visitor' : 'Local customer' ?></div></div>
    <div><div class="muted">Delivered to</div><?php if ($address): ?><b><?= $h($address->recipient) ?></b><div class="muted"><?= $h($address->addressType) ?> · <?= $h($address->street) ?>, <?= $h($address->city) ?></div><?php endif; ?></div>
  </div>
  <p class="muted">Order #<?= (int) $order['order_id'] ?> · cooked by <?= $h($order['hub_name']) ?> · placed <?= $h($order['created_at']) ?> · status <?= $h(str_replace('_', ' ', $order['status'])) ?></p>
  <table><tr><th>Item</th><th class="num">Qty</th><th class="num">Unit price</th><th class="num">Amount</th></tr>
    <?php foreach ($lines as $l): ?><tr><td><?= $h($l['item_name']) ?></td><td class="num"><?= (int) $l['quantity'] ?></td><td class="num"><?= $vnd($l['unit_price']) ?></td><td class="num"><?= $vnd($l['unit_price'] * $l['quantity']) ?></td></tr><?php endforeach; ?>
    <tr><td colspan="3" class="num muted">Subtotal</td><td class="num"><?= $vnd($order['subtotal']) ?></td></tr>
    <tr><td colspan="3" class="num muted">Delivery fee (<?= $h($order['distance_km']) ?> km)</td><td class="num"><?= $vnd($order['delivery_fee']) ?></td></tr>
    <?php if ((float) $order['surcharge'] > 0): ?><tr><td colspan="3" class="num muted">Surcharge</td><td class="num"><?= $vnd($order['surcharge']) ?></td></tr><?php endif; ?>
    <?php if ((float) $order['discount'] > 0): ?><tr><td colspan="3" class="num muted">Discount<?= $voucher ? ' (' . $h($voucher) . ')' : '' ?></td><td class="num">− <?= $vnd($order['discount']) ?></td></tr><?php endif; ?>
    <tr class="total"><td colspan="3" class="num">Total paid</td><td class="num"><?= $vnd($payment['amount']) ?></td></tr>
    <?php if ((float) $payment['refund_amount'] > 0): ?>
      <tr><td colspan="3" class="num muted">Refunded (<?= $h(str_replace('_', ' ', $payment['status'])) ?>)</td><td class="num">− <?= $vnd($payment['refund_amount']) ?></td></tr>
      <tr class="total"><td colspan="3" class="num">Net amount</td><td class="num"><?= $vnd((float) $payment['amount'] - (float) $payment['refund_amount']) ?></td></tr>
    <?php endif; ?></table>
  <p>Paid by <b><?= $h(['CASH' => 'cash on delivery', 'ONLINE_LOCAL' => 'domestic card / bank payment', 'ONLINE_TOURIST' => 'foreign card'][$payment['method']] ?? $payment['method']) ?></b>
    <?php if ($payment['gateway_ref']): ?><span class="muted">· reference <?= $h($payment['gateway_ref']) ?></span><?php endif; ?></p>
  <p class="muted">Amounts in Vietnamese dong (VND). Thank you for ordering with SaigonBite.</p>
</div>
