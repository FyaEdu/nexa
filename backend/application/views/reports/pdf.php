<?php defined('BASEPATH') OR exit('No direct script access allowed'); ?>
<!doctype html>
<html>
<head>
<meta charset="utf-8">
<style>
	body { font-family: 'DejaVu Sans', sans-serif; font-size: 10px; color: #1f2937; }
	h1 { font-size: 16px; margin: 0 0 2px; }
	.sub { color: #6b7280; margin-bottom: 12px; }
	table { width: 100%; border-collapse: collapse; }
	th { background: #e8eef7; text-align: left; }
	th, td { border: 1px solid #d1d5db; padding: 4px 6px; }
	.num { text-align: right; white-space: nowrap; }
	tfoot td { font-weight: bold; background: #f3f4f6; }
	.foot { margin-top: 10px; color: #6b7280; font-size: 9px; }
</style>
</head>
<body>
	<h1><?php echo htmlspecialchars($report['title']); ?></h1>
	<div class="sub">NEXA &middot; <?php echo htmlspecialchars($report['subtitle']); ?></div>
	<table>
		<thead><tr>
		<?php foreach ($report['columns'] as $c): ?>
			<th class="<?php echo $c['type'] === 'text' ? '' : 'num'; ?>"><?php echo htmlspecialchars($c['label']); ?></th>
		<?php endforeach; ?>
		</tr></thead>
		<tbody>
		<?php foreach ($report['rows'] as $row): ?>
			<tr>
			<?php foreach ($report['columns'] as $c): ?>
				<td class="<?php echo $c['type'] === 'text' ? '' : 'num'; ?>"><?php echo call_user_func($fmt, $row[$c['key']], $c['type']); ?></td>
			<?php endforeach; ?>
			</tr>
		<?php endforeach; ?>
		</tbody>
		<?php if ( ! empty($report['totals'])): ?>
		<tfoot><tr>
		<?php foreach ($report['columns'] as $i => $c): ?>
			<td class="<?php echo $c['type'] === 'text' ? '' : 'num'; ?>"><?php
				echo isset($report['totals'][$c['key']]) ? call_user_func($fmt, $report['totals'][$c['key']], $c['type']) : ($i === 0 ? 'Total' : '');
			?></td>
		<?php endforeach; ?>
		</tr></tfoot>
		<?php endif; ?>
	</table>
	<div class="foot">Dicetak <?php echo date('d-m-Y H:i'); ?> &middot; <?php echo count($report['rows']); ?> baris</div>
</body>
</html>
