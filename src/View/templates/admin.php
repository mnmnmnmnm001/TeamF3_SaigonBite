<h1>Menu items &amp; brands</h1>
<div class="layout"><div>
  <div class="card" style="margin-bottom:16px"><h2>Menu items</h2>
    <p><a class="chip <?= $brandId === null ? 'on' : '' ?>" href="index.php?page=admin">All brands</a>
    <?php foreach ($brands as $b): ?><a class="chip <?= $brandId === (int) $b['brand_id'] ? 'on' : '' ?>" href="index.php?page=admin&brand=<?= (int) $b['brand_id'] ?>"><?= $h($b['brand_name']) ?></a><?php endforeach; ?></p>
    <table><tr><th>Item</th><th>Brand</th><th class="num">Price</th><th>Status</th><th></th></tr>
    <?php foreach ($items as $m): ?><tr><td><?= $h($m['item_name']) ?></td><td><?= $h($m['brand_name']) ?></td><td class="num"><?= $vnd($m['price']) ?></td>
      <td><?php if ($m['status'] === 'ARCHIVED'): ?><span class="badge bad">Archived</span><?php elseif (!$m['is_available']): ?><span class="badge warn">Unavailable</span><?php else: ?><span class="badge">Available</span><?php endif; ?></td>
      <td><a class="btn small alt" href="index.php?page=admin&item=<?= (int) $m['item_id'] ?>">Edit</a></td></tr><?php endforeach; ?></table></div>
  <div class="card"><h2>Brands</h2><table>
    <?php foreach ($brands as $b): ?><tr><td><form method="post" action="index.php?page=admin" class="inline"><?= \SaigonBite\View\View::csrf($csrf) ?><input type="hidden" name="brand_id" value="<?= (int) $b['brand_id'] ?>">
      <input name="name" value="<?= $h($b['brand_name']) ?>"><select name="status"><option value="ACTIVE" <?= $b['status'] === 'ACTIVE' ? 'selected' : '' ?>>Active</option><option value="ARCHIVED" <?= $b['status'] === 'ARCHIVED' ? 'selected' : '' ?>>Archived</option></select><button class="btn small alt" name="do" value="update_brand">Save</button></form></td>
      <td><span class="badge <?= $b['status'] === 'ACTIVE' ? '' : 'bad' ?>"><?= $h($b['status'] === 'ACTIVE' ? 'Active' : 'Archived') ?></span></td>
      <td><form method="post" action="index.php?page=admin" onsubmit="return confirm('Archive or delete this brand?')"><?= \SaigonBite\View\View::csrf($csrf) ?><input type="hidden" name="brand_id" value="<?= (int) $b['brand_id'] ?>"><button class="btn small danger" name="do" value="delete_brand">Archive</button></form></td></tr><?php endforeach; ?></table>
    <form method="post" action="index.php?page=admin" class="inline" style="margin-top:12px"><?= \SaigonBite\View\View::csrf($csrf) ?><input name="name" placeholder="New brand name" required><button class="btn small" name="do" value="create_brand">New brand</button></form></div>
</div>
<aside class="card"><?php if ($edit): ?><h2>Edit menu item</h2>
  <form method="post" action="index.php?page=admin"><?= \SaigonBite\View\View::csrf($csrf) ?><input type="hidden" name="item_id" value="<?= (int) $edit['item_id'] ?>">
    <label>Item name</label><input name="name" value="<?= $h($edit['item_name']) ?>" required>
    <label>Price (VND)</label><input name="price" value="<?= $h((int) $edit['price']) ?>" required>
    <label class="inline" style="color:inherit"><input type="checkbox" name="availability" value="1" <?= $edit['is_available'] ? 'checked' : '' ?>> Available today</label>
    <label>Status</label><select name="status"><option value="ACTIVE" <?= $edit['status'] === 'ACTIVE' ? 'selected' : '' ?>>Active</option><option value="ARCHIVED" <?= $edit['status'] === 'ARCHIVED' ? 'selected' : '' ?>>Archived</option></select>
    <p><button class="btn" name="do" value="update_item">Save changes</button>
       <button class="btn small danger" name="do" value="delete_item" onclick="return confirm('Delete this item? Items used in past orders are archived instead.')">Delete / archive</button></p></form>
<?php else: ?><h2>New menu item</h2>
  <form method="post" action="index.php?page=admin"><?= \SaigonBite\View\View::csrf($csrf) ?>
    <label>Brand</label><select name="brand_id"><?php foreach ($brands as $b): if ($b['status'] === 'ACTIVE'): ?><option value="<?= (int) $b['brand_id'] ?>"><?= $h($b['brand_name']) ?></option><?php endif; endforeach; ?></select>
    <label>Item name</label><input name="name" required><label>Price (VND)</label><input name="price" required>
    <label class="inline" style="color:inherit"><input type="checkbox" name="availability" value="1" checked> Available today</label>
    <p><button class="btn" name="do" value="create_item">Create item</button></p></form><?php endif; ?></aside></div>
