<h1>Reports</h1>
<form method="get" action="index.php" class="card inline" style="margin-bottom:16px;flex-wrap:wrap"><input type="hidden" name="page" value="reports">
  <div><label>Report</label><select name="type"><?php foreach (['sales' => 'Sales by brand', 'hub_workload' => 'Hub workload', 'delivery_performance' => 'Delivery performance'] as $k => $v): ?>
    <option value="<?= $k ?>" <?= ($form['type'] ?? '') === $k ? 'selected' : '' ?>><?= $v ?></option><?php endforeach; ?></select></div>
  <div><label>From</label><input type="date" name="start" value="<?= $h($form['start'] ?? '') ?>" required></div>
  <div><label>To</label><input type="date" name="end" value="<?= $h($form['end'] ?? '') ?>" required></div>
  <div><label>Hub</label><select name="hub_id"><option value="">All hubs</option><?php foreach ($hubs as $hb): ?><option value="<?= $hb->hubId ?>" <?= (string) ($form['hub_id'] ?? '') === (string) $hb->hubId ? 'selected' : '' ?>><?= $h($hb->hubName) ?></option><?php endforeach; ?></select></div>
  <div><label>&nbsp;</label><button class="btn">Generate report</button></div></form>
<?php foreach ($errors as $e): ?><div class="flash err"><?= $h($e) ?></div><?php endforeach; ?>
<?php if ($report): ?>
  <?php if ($report->isEmpty()): ?><div class="card"><b>No data for this period.</b><p class="muted">Try a longer period or another hub.</p></div>
  <?php else: ?>
    <div class="grid g3" style="margin-bottom:16px">
    <?php if ($report->type === 'sales'): ?>
      <div class="kpi"><b><?= $vnd($report->totals['sales_vnd']) ?></b><span>Sales</span></div><div class="kpi"><b><?= (int) $report->totals['orders'] ?></b><span>Orders</span></div><div class="kpi"><b><?= (int) $report->totals['items_sold'] ?></b><span>Items sold</span></div>
    <?php elseif ($report->type === 'hub_workload'): ?>
      <div class="kpi"><b><?= (int) $report->totals['orders'] ?></b><span>Orders</span></div><div class="kpi"><b><?= (int) $report->totals['rejected'] ?></b><span>Rejected by kitchens</span></div><div class="kpi"><b><?= (int) $report->totals['cancelled'] ?></b><span>Cancelled</span></div>
    <?php else: ?>
      <div class="kpi"><b><?= (int) $report->totals['delivered'] ?></b><span>Delivered</span></div><div class="kpi"><b><?= $report->totals['avg_minutes'] === null ? '–' : $h($report->totals['avg_minutes']) . ' min' ?></b><span>Average order-to-door time</span></div><div class="kpi"><b><?= (int) $report->totals['failed'] ?></b><span>Failed deliveries</span></div>
    <?php endif; ?></div>
    <div class="card"><table>
    <?php if ($report->type === 'sales'): $max = max(array_column($report->rows, 'sales_vnd')); ?>
      <tr><th>Brand</th><th class="num">Orders</th><th class="num">Items</th><th class="num">Sales</th><th style="width:30%"></th></tr>
      <?php foreach ($report->rows as $r): ?><tr><td><?= $h($r['label']) ?></td><td class="num"><?= (int) $r['orders'] ?></td><td class="num"><?= (int) $r['items_sold'] ?></td><td class="num"><?= $vnd($r['sales_vnd']) ?></td>
        <td><div class="bar"><i style="width:<?= $max > 0 ? (int) round(100 * $r['sales_vnd'] / $max) : 0 ?>%"></i></div></td></tr><?php endforeach; ?>
    <?php elseif ($report->type === 'hub_workload'): ?>
      <tr><th>Hub</th><th class="num">Orders</th><th class="num">Rejected</th><th class="num">Cancelled</th><th class="num">Load now</th><th style="width:20%"></th></tr>
      <?php foreach ($report->rows as $r): ?><tr><td><?= $h($r['label']) ?></td><td class="num"><?= (int) $r['orders'] ?></td><td class="num"><?= (int) $r['rejected'] ?></td><td class="num"><?= (int) $r['cancelled'] ?></td>
        <td class="num"><?= (int) $r['current_load'] ?>/<?= (int) $r['capacity_limit'] ?> (<?= $h($r['load_pct']) ?>%)</td><td><div class="bar"><i style="width:<?= (int) round($r['load_pct']) ?>%"></i></div></td></tr><?php endforeach; ?>
    <?php else: ?>
      <tr><th>Hub</th><th class="num">Delivered</th><th class="num">Failed</th><th class="num">Avg minutes</th></tr>
      <?php foreach ($report->rows as $r): ?><tr><td><?= $h($r['label']) ?></td><td class="num"><?= (int) $r['delivered'] ?></td><td class="num"><?= (int) $r['failed'] ?></td><td class="num"><?= $r['avg_minutes'] === null ? '–' : $h($r['avg_minutes']) ?></td></tr><?php endforeach; ?>
    <?php endif; ?></table>
    <?php foreach ($report->notes as $n): ?><p class="muted">Note: <?= $h($n) ?></p><?php endforeach; ?>
    <p class="muted">Generated at <?= $h($report->generatedAt->format('Y-m-d H:i')) ?>.</p></div>
  <?php endif; ?>
<?php endif; ?>
