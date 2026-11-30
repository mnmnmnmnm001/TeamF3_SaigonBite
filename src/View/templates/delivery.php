<div class="row"><div><h1>Deliveries</h1><p class="sub"><?= $h($staff['name']) ?> · shipper</p></div>
  <a class="btn alt" href="index.php?page=delivery">Refresh</a></div>
<div class="layout"><div class="grid">
  <div class="card"><h2>On the way (<?= count($mine) ?>)</h2>
  <?php if (!$mine): ?><p class="muted">You are not carrying any order. Pick one up from the list on the right.</p><?php endif; ?>
  <?php foreach ($mine as $d): $cash = $d['payment_method'] === 'CASH'; ?>
    <div class="ticket"><div class="row"><b>Order #<?= (int) $d['order_id'] ?></b><span class="muted">from <?= $h($d['hub_name']) ?> · picked up <?= $h(substr((string) $d['picked_up_at'], 11, 5)) ?></span></div>
      <p style="margin:6px 0"><b><?= $h($d['recipient']) ?></b> · <?= $h($d['address_type']) ?><br><?= $h($d['street']) ?>, <?= $h($d['city']) ?> (<?= $h($d['distance_km']) ?> km)
        <?php if ($d['phone']): ?><br>Phone: <a href="tel:<?= $h($d['phone']) ?>"><?= $h($d['phone']) ?></a><?php endif; ?></p>
      <p class="muted" style="margin:0 0 8px"><?= $h($d['items']) ?></p>
      <?php if ($cash): ?><div class="flash err" style="margin-bottom:8px">Collect <b><?= $vnd($d['total']) ?></b> in cash</div>
      <?php else: ?><div class="flash ok" style="margin-bottom:8px">Paid online – nothing to collect</div><?php endif; ?>
      <div class="grid g2">
        <form method="post" action="index.php?page=delivery"><?= \SaigonBite\View\View::csrf($csrf) ?><input type="hidden" name="order_id" value="<?= (int) $d['order_id'] ?>">
          <?php if ($cash): ?><label class="inline" style="color:inherit"><input type="checkbox" name="cash_collected" value="1" required> I collected <?= $vnd($d['total']) ?></label><?php endif; ?>
          <p><button class="btn green" name="do" value="deliver">Confirm delivery</button></p></form>
        <form method="post" action="index.php?page=delivery" onsubmit="return confirm('Report this delivery as failed?')"><?= \SaigonBite\View\View::csrf($csrf) ?><input type="hidden" name="order_id" value="<?= (int) $d['order_id'] ?>">
          <label>Problem</label><select name="reason" required><option value="">Choose…</option><?php foreach ($reasons as $k => $v): ?><option value="<?= $k ?>"><?= $h($v) ?></option><?php endforeach; ?></select>
          <label>Note</label><input name="note" placeholder="optional, required for Other">
          <p><button class="btn small danger" name="do" value="report_failure">Report failed delivery</button></p></form>
      </div></div>
  <?php endforeach; ?></div>
  <div class="card"><h2>My recent deliveries</h2>
  <?php if (!$history): ?><p class="muted">No finished delivery yet.</p><?php else: ?><table>
    <tr><th>Order</th><th>Result</th><th>Time</th><th class="num">Total</th><th>Payment</th></tr>
    <?php foreach ($history as $x): ?><tr><td>#<?= (int) $x['order_id'] ?></td>
      <td><span class="badge <?= $x['status'] === 'FAILED' ? 'bad' : '' ?>"><?= $h($x['status']) ?></span><?php if ($x['failure_reason']): ?><div class="muted"><?= $h($x['failure_reason']) ?></div><?php endif; ?></td>
      <td class="muted"><?= $h($x['delivered_at'] ?? $x['picked_up_at']) ?></td><td class="num"><?= $vnd($x['total']) ?></td>
      <td><?= $h(str_replace('_', ' ', (string) $x['payment_method'])) ?> · <?= $h(str_replace('_', ' ', (string) $x['payment_status'])) ?></td></tr><?php endforeach; ?></table><?php endif; ?></div>
</div>
<aside class="card"><h2>Ready for pick-up (<?= count($ready) ?>)</h2>
  <?php if (!$ready): ?><p class="muted">No order is ready for pick-up at the moment.</p><?php endif; ?>
  <?php foreach ($ready as $r): ?>
    <div class="ticket"><div class="row"><b>#<?= (int) $r['order_id'] ?></b><span class="muted"><?= $h($r['distance_km']) ?> km</span></div>
      <div class="muted"><?= $h($r['hub_name']) ?> · <?= $h($r['hub_location']) ?></div><div><?= $h($r['items']) ?></div>
      <div class="muted"><?= $r['payment_method'] === 'CASH' ? 'Cash ' . $vnd($r['total']) . ' to collect' : 'Paid online' ?></div>
      <form method="post" action="index.php?page=delivery" style="margin-top:8px"><?= \SaigonBite\View\View::csrf($csrf) ?><input type="hidden" name="order_id" value="<?= (int) $r['order_id'] ?>">
        <button class="btn small" name="do" value="pick_up">Pick up</button></form></div>
  <?php endforeach; ?>
  <p class="muted">The delivery address and phone number are shown only after you pick an order up.</p></aside></div>
