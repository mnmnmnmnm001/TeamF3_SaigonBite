<?php $selHub = $bag['hub_id'] ?? null; ?>
<div class="hero"><h1>Big flavors.<br>A little closer to home.</h1>
  <p class="sub">Cloud-kitchen food from SaigonBite hubs, cooked fresh and delivered to your home, office or hotel.</p></div>
<h2>1. Choose a hub</h2>
<div class="grid g3" style="margin-bottom:20px">
<?php foreach ($hubs as $hb): $pct = (int) round(100 * $hb->currentLoad / $hb->capacityLimit); ?>
  <div class="card" style="<?= $selHub === $hb->hubId ? 'border-color:var(--green);border-width:2px' : '' ?>">
    <div class="row"><b><?= $h($hb->hubName) ?></b>
      <span class="badge <?= $hb->loadStatus === 'OPEN' ? '' : 'busy' ?>"><?= $hb->loadStatus === 'OPEN' ? 'Accepting orders' : ($hb->loadStatus === 'BUSY' ? 'Busy – not taking orders' : 'Closed') ?></span></div>
    <div class="muted"><?= $h($hb->hubName === '' ? '' : '') ?>Kitchen load <?= $hb->currentLoad ?>/<?= $hb->capacityLimit ?> · delivers up to <?= $h($hb->maxDeliveryKm) ?> km</div>
    <div class="bar" style="margin:8px 0"><i style="width:<?= $pct ?>%"></i></div>
    <?php if ($hb->loadStatus === 'OPEN'): ?>
      <form method="post" action="index.php?page=bag"><?= \SaigonBite\View\View::csrf($csrf) ?><input type="hidden" name="do" value="hub"><input type="hidden" name="hub_id" value="<?= $hb->hubId ?>">
        <button class="btn small <?= $selHub === $hb->hubId ? 'green' : 'alt' ?>"><?= $selHub === $hb->hubId ? 'Selected' : 'Order from this hub' ?></button></form>
    <?php else: ?><span class="muted">Try a quieter hub.</span><?php endif; ?>
  </div>
<?php endforeach; ?></div>
<div class="layout"><div>
  <h2>2. What are you craving?</h2>
  <p><a class="chip <?= $brandId === null ? 'on' : '' ?>" href="index.php">All kitchens</a>
  <?php foreach ($brands as $b): ?><a class="chip <?= $brandId === (int) $b['brand_id'] ? 'on' : '' ?>" href="index.php?brand=<?= (int) $b['brand_id'] ?>"><?= $h($b['brand_name']) ?></a><?php endforeach; ?></p>
  <div class="grid g3">
  <?php foreach ($items as $it): ?>
    <div class="card item"><div><div class="brand"><?= $h($it['brand_name']) ?></div><b><?= $h($it['item_name']) ?></b></div>
      <div class="row" style="margin-top:12px"><span class="price"><?= $vnd($it['price']) ?></span>
        <form method="post" action="index.php?page=bag"><?= \SaigonBite\View\View::csrf($csrf) ?><input type="hidden" name="do" value="add">
          <input type="hidden" name="item_id" value="<?= (int) $it['item_id'] ?>"><button class="btn small" title="Add to bag">+ Add</button></form></div></div>
  <?php endforeach; ?></div>
</div>
<aside class="card"><h2>Your bag</h2>
  <?php if (empty($bag['lines'])): ?><p class="muted">Your bag is empty. Choose a hub, then add dishes.</p>
  <?php else: ?>
    <p class="muted">From <b><?= $h($bag['hub_name'] ?? 'no hub chosen') ?></b></p>
    <table><?php foreach ($bag['lines'] as $l): ?><tr><td><?= $h($l['name']) ?> × <?= (int) $l['qty'] ?></td><td class="num"><?= $vnd($l['price'] * $l['qty']) ?></td>
      <td><form method="post" action="index.php?page=bag"><?= \SaigonBite\View\View::csrf($csrf) ?><input type="hidden" name="do" value="remove"><input type="hidden" name="item_id" value="<?= (int) $l['item_id'] ?>"><button class="btn small alt">−</button></form></td></tr><?php endforeach; ?>
    <tr class="total"><td>Subtotal</td><td class="num"><?= $vnd($bag['subtotal']) ?></td><td></td></tr></table>
    <p class="muted">Delivery fee and discount are shown at checkout.</p>
    <a class="btn" href="index.php?page=checkout">Checkout</a>
    <form method="post" action="index.php?page=bag" style="display:inline"><?= \SaigonBite\View\View::csrf($csrf) ?><input type="hidden" name="do" value="clear"><button class="btn alt">Clear</button></form>
  <?php endif; ?></aside></div>
