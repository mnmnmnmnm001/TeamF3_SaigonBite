<h1>Saved addresses</h1><p class="sub">Delivery addresses of your account.</p>
<div class="layout">
  <div class="grid">
    <?php foreach ($addresses as $a): ?>
      <div class="card"><div class="row"><b><?= $h($a->addressType) ?></b>
        <span><a class="btn small alt" href="index.php?page=addresses&edit=<?= $a->addressId ?>">Edit</a></span></div>
        <div><?= $h($a->recipient) ?></div><div class="muted"><?= $h($a->street) ?>, <?= $h($a->city) ?></div>
        <form method="post" action="index.php?page=addresses" onsubmit="return confirm('Delete this address?')" style="margin-top:8px"><?= \SaigonBite\View\View::csrf($csrf) ?>
          <input type="hidden" name="do" value="delete_address"><input type="hidden" name="address_id" value="<?= $a->addressId ?>">
          <button class="btn small alt">Delete</button></form></div>
    <?php endforeach; ?>
    <?php if (!$addresses): ?><div class="card muted">No saved address yet.</div><?php endif; ?>
  </div>
  <form method="post" action="index.php?page=addresses" class="card"><?= \SaigonBite\View\View::csrf($csrf) ?>
    <h2><?= $editId ? 'Edit address' : 'Add a new address' ?></h2>
    <input type="hidden" name="do" value="<?= $editId ? 'update_address' : 'add_address' ?>"><input type="hidden" name="address_id" value="<?= (int) $editId ?>">
    <label>Recipient name</label><input name="recipient" value="<?= $h($old['recipient'] ?? '') ?>" required>
    <label>Type</label><select name="address_type"><?php foreach (['HOME' => 'Home', 'OFFICE' => 'Office', 'HOTEL' => 'Hotel'] as $k => $v): ?>
      <option value="<?= $k ?>" <?= ($old['address_type'] ?? 'HOME') === $k ? 'selected' : '' ?>><?= $v ?></option><?php endforeach; ?></select>
    <label>Street, ward, district</label><input name="street" value="<?= $h($old['street'] ?? '') ?>" required>
    <label>City</label><input name="city" value="<?= $h($old['city'] ?? 'Ho Chi Minh City') ?>">
    <div class="grid g2"><div><label>Latitude</label><input name="latitude" value="<?= $h($old['latitude'] ?? '10.7769') ?>" required></div>
      <div><label>Longitude</label><input name="longitude" value="<?= $h($old['longitude'] ?? '106.7009') ?>" required></div></div>
    <p class="muted">Coordinates are used to measure the distance to the hub (no map in this version).</p>
    <p><button class="btn"><?= $editId ? 'Save changes' : 'Save address' ?></button> <?php if ($editId): ?><a class="btn alt" href="index.php?page=addresses">Cancel</a><?php endif; ?></p>
  </form>
</div>
