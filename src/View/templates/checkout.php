<h1>Almost at your doorstep</h1><p class="sub">Ordering from <b><?= $h($hub['hub_name']) ?></b></p>
<?php if ($alternatives): ?><div class="flash err">Quieter hubs: <?php foreach ($alternatives as $a): ?>
  <form method="post" action="index.php?page=bag" style="display:inline"><?= \SaigonBite\View\View::csrf($csrf) ?><input type="hidden" name="do" value="hub"><input type="hidden" name="hub_id" value="<?= (int) $a['hub_id'] ?>">
  <button class="btn small alt"><?= $h($a['hub_name']) ?> (<?= (int) $a['current_load'] ?>/<?= (int) $a['capacity_limit'] ?>)</button></form> <?php endforeach; ?></div><?php endif; ?>
<form method="post" action="index.php?page=checkout"><?= \SaigonBite\View\View::csrf($csrf) ?>
<div class="layout"><div class="grid">
  <div class="card"><h2>Delivery address</h2>
    <?php if (!$addresses): ?><p>You have no saved address. <a href="index.php?page=addresses">Add one</a>.</p><?php endif; ?>
    <?php foreach ($addresses as $a): ?><label class="inline" style="color:inherit"><input type="radio" name="address_id" value="<?= $a->addressId ?>" <?= (int) ($old['address_id'] ?? 0) === $a->addressId || (!isset($old['address_id']) && $a === $addresses[0]) ? 'checked' : '' ?>>
      <span><b><?= $h($a->addressType) ?></b> · <?= $h($a->recipient) ?> · <?= $h($a->street) ?></span></label><?php endforeach; ?></div>
  <div class="card"><h2>How would you like to pay?</h2>
    <label class="inline" style="color:inherit"><input type="radio" name="payment_method" value="CASH" <?= ($old['payment_method'] ?? 'CASH') === 'CASH' ? 'checked' : '' ?>> Cash on delivery</label>
    <label class="inline" style="color:inherit"><input type="radio" name="payment_method" value="ONLINE" <?= ($old['payment_method'] ?? '') === 'ONLINE' ? 'checked' : '' ?>>
      <?= $customerType === 'TOURIST' ? 'Foreign card (online)' : 'Domestic card / bank payment (online)' ?></label>
    <label>Voucher code (one per order)</label><input name="voucher_code" value="<?= $h($old['voucher_code'] ?? '') ?>" placeholder="e.g. WELCOME10"></div>
</div>
<aside class="card"><h2>Your bag</h2>
  <table><?php foreach ($lines as $l): ?><tr><td><?= $h($l['name']) ?> × <?= (int) $l['qty'] ?></td><td class="num"><?= $vnd($l['price'] * $l['qty']) ?></td></tr><?php endforeach; ?>
  <?php if ($quote): ?>
    <tr><td class="muted">Subtotal</td><td class="num"><?= $vnd($quote['subtotal']) ?></td></tr>
    <tr><td class="muted">Delivery (<?= $h($quote['distance_km']) ?> km)</td><td class="num"><?= $vnd($quote['delivery_fee']) ?></td></tr>
    <?php if ($quote['surcharge'] > 0): ?><tr><td class="muted">Surcharge</td><td class="num"><?= $vnd($quote['surcharge']) ?></td></tr><?php endif; ?>
    <tr><td class="muted">Discount</td><td class="num">− <?= $vnd($quote['discount']) ?></td></tr>
    <tr class="total"><td>Total</td><td class="num"><?= $vnd($quote['total']) ?></td></tr>
  <?php endif; ?></table>
  <p><button class="btn alt" name="do" value="quote">Review price</button>
     <button class="btn" name="do" value="place">Place order<?= $quote ? ' · ' . $vnd($quote['total']) : '' ?></button></p>
  <p class="muted">The full price is shown before you confirm.</p></aside></div></form>
