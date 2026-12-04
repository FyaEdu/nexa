<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Tahap 5: GET /api/reports/{jenis}?from=YYYY-MM-DD&to=YYYY-MM-DD&format=json|xlsx|pdf
 * from/to boleh kosong (semua periode). Masukan dosen 3 Des 2026: semua laporan memakai rentang tanggal.
 * jenis: motor | stok | pemakaian | penjualan
 */
class Reports extends Api_Controller
{
	private static $titles = array(
		'motor'     => 'Laporan biaya & keuntungan per motor',
		'stok'      => 'Laporan stok gudang & nilai inventaris',
		'pemakaian' => 'Laporan pemakaian sparepart',
		'penjualan' => 'Laporan rekap penjualan',
	);

	public function show($type = '')
	{
		if ( ! $this->guard('report.view')) {
			return;
		}
		if ( ! isset(self::$titles[$type])) {
			return $this->fail('Jenis laporan tidak dikenal.', 404);
		}
		$from   = (string) $this->input->get('from');
		$to     = (string) $this->input->get('to');
		$format = (string) $this->input->get('format') ?: 'json';
		foreach (array('from' => $from, 'to' => $to) as $k => $d) {
			if ($d !== '' && ! $this->valid_date($d)) {
				return $this->fail('', 422, array($k => 'Tanggal harus berformat YYYY-MM-DD.'));
			}
		}
		if ($from !== '' && $to !== '' && $from > $to) {
			return $this->fail('', 422, array('to' => 'Tanggal akhir tidak boleh sebelum tanggal awal.'));
		}
		if ( ! in_array($format, array('json', 'xlsx', 'pdf'), TRUE)) {
			return $this->fail('', 422, array('format' => 'Format harus json, xlsx, atau pdf.'));
		}

		$report = $this->$type($from, $to);
		$report['type']     = $type;
		$report['title']    = self::$titles[$type];
		$report['subtitle'] = $this->period($from, $to);
		$report['filename'] = 'nexa-laporan-' . $type . ($from !== '' || $to !== '' ? '_' . ($from ?: 'awal') . '_sd_' . ($to ?: 'sekarang') : '');

		if ($format === 'json') {
			return $this->respond($report);
		}
		if ( ! class_exists('\Dompdf\Dompdf') || ! class_exists('\PhpOffice\PhpSpreadsheet\Spreadsheet')) {
			return $this->fail('Pustaka laporan belum terpasang. Jalankan "composer install" di folder backend.', 500);
		}
		$this->load->library('report_builder');
		$this->report_builder->$format($report);
	}

	private function period($from, $to)
	{
		$fmt = function ($d) {
			return date('d/m/Y', strtotime($d));
		};
		if ($from === '' && $to === '') {
			return 'Semua periode';
		}
		if ($to === '') {
			return 'Periode ' . $fmt($from) . ' s.d. sekarang';
		}

		return 'Periode ' . ($from !== '' ? $fmt($from) : 'awal') . ' s.d. ' . $fmt($to);
	}

	/** Tanggal $d (YYYY-MM-DD, boleh kosong) masuk rentang? */
	private function in_range($d, $from, $to)
	{
		$d = substr((string) $d, 0, 10);

		return ($from === '' || $d >= $from) && ($to === '' || $d <= $to);
	}

	private function sum($rows, $keys)
	{
		$out = array();
		foreach ($keys as $k) {
			$out[$k] = array_sum(array_column($rows, $k));
		}

		return $out;
	}

	private function motor($from, $to)
	{
		$this->load->model('motor_model');
		$rows = array();
		foreach ($this->motor_model->all() as $m) {
			if ( ! $this->in_range($m['purchase_date'], $from, $to)) {
				continue;
			}
			$s = $this->motor_model->summary($m);
			$rows[] = array(
				'code' => $m['code'], 'motor' => $m['brand'] . ' ' . $m['model'] . ' ' . $m['year'],
				'status' => $this->status_label($m['status']), 'purchase_price' => $m['purchase_price'],
				'costs' => $s['costs_total'], 'parts' => $s['parts_total'], 'total_modal' => $m['total_modal'],
				'price' => $m['price'], 'profit' => $m['status'] === 'terjual' ? $m['profit'] : NULL,
			);
		}

		return array(
			'columns' => array(
				array('key' => 'code', 'label' => 'Kode', 'type' => 'text'),
				array('key' => 'motor', 'label' => 'Motor', 'type' => 'text'),
				array('key' => 'status', 'label' => 'Status', 'type' => 'text'),
				array('key' => 'purchase_price', 'label' => 'Harga beli', 'type' => 'money'),
				array('key' => 'costs', 'label' => 'Biaya', 'type' => 'money'),
				array('key' => 'parts', 'label' => 'Sparepart', 'type' => 'money'),
				array('key' => 'total_modal', 'label' => 'Total modal', 'type' => 'money'),
				array('key' => 'price', 'label' => 'Harga jual/target', 'type' => 'money'),
				array('key' => 'profit', 'label' => 'Laba (terjual)', 'type' => 'money'),
			),
			'rows'   => $rows,
			'totals' => $this->sum($rows, array('purchase_price', 'costs', 'parts', 'total_modal', 'profit')),
		);
	}

	/** Barang masuk/keluar dalam periode, stok & nilai per akhir periode (stok sekarang dikurangi mutasi setelah $to) */
	private function stok($from, $to)
	{
		$this->load->model('inventory_model');
		$labels = array('bad' => 'Di batas minimum', 'warn' => 'Menipis', 'good' => 'Aman');
		$mut    = array();
		foreach ($this->db->select('item_id, type, qty, trx_date')->get('inventory_transactions')->result_array() as $t) {
			$id = (int) $t['item_id'];
			if ( ! isset($mut[$id])) {
				$mut[$id] = array('in' => 0, 'out' => 0, 'after' => 0);
			}
			$sign = $t['type'] === 'in' ? 1 : -1;
			if ($to !== '' && $t['trx_date'] > $to) {
				$mut[$id]['after'] += $sign * (int) $t['qty'];
			} elseif ($this->in_range($t['trx_date'], $from, $to)) {
				$mut[$id][$t['type'] === 'in' ? 'in' : 'out'] += (int) $t['qty'];
			}
		}
		$rows = array();
		foreach ($this->inventory_model->items() as $i) {
			$m     = isset($mut[$i['id']]) ? $mut[$i['id']] : array('in' => 0, 'out' => 0, 'after' => 0);
			$stock = $i['stock'] - $m['after'];
			$rows[] = array('code' => $i['code'], 'name' => $i['name'], 'in' => $m['in'], 'out' => $m['out'], 'stock' => $stock, 'unit' => $i['unit'],
				'min_stock' => $i['min_stock'], 'unit_price' => $i['unit_price'], 'value' => $stock * $i['unit_price'],
				'level' => $labels[Inventory_model::level($stock, $i['min_stock'])]);
		}

		return array(
			'columns' => array(
				array('key' => 'code', 'label' => 'Kode', 'type' => 'text'),
				array('key' => 'name', 'label' => 'Barang', 'type' => 'text'),
				array('key' => 'in', 'label' => 'Masuk', 'type' => 'int'),
				array('key' => 'out', 'label' => 'Keluar', 'type' => 'int'),
				array('key' => 'stock', 'label' => 'Stok akhir', 'type' => 'int'),
				array('key' => 'unit', 'label' => 'Satuan', 'type' => 'text'),
				array('key' => 'min_stock', 'label' => 'Minimum', 'type' => 'int'),
				array('key' => 'unit_price', 'label' => 'Harga satuan', 'type' => 'money'),
				array('key' => 'value', 'label' => 'Nilai stok', 'type' => 'money'),
				array('key' => 'level', 'label' => 'Kondisi', 'type' => 'text'),
			),
			'rows'   => $rows,
			'totals' => $this->sum($rows, array('in', 'out', 'value')),
		);
	}

	private function pemakaian($from, $to)
	{
		$sql  = "SELECT u.usage_date, m.code AS motor, i.name AS item, u.qty, i.unit, u.unit_price, u.total
			FROM sparepart_usage u JOIN inventory_items i ON i.id = u.item_id JOIN motors m ON m.id = u.motor_id";
		$sql .= ' WHERE 1 = 1';
		$bind = array();
		if ($from !== '') {
			$sql   .= ' AND u.usage_date >= ?';
			$bind[] = $from;
		}
		if ($to !== '') {
			$sql   .= ' AND u.usage_date <= ?';
			$bind[] = $to;
		}
		$rows = $this->db->query($sql . ' ORDER BY u.usage_date, u.id', $bind)->result_array();
		foreach ($rows as $k => $r) {
			foreach (array('qty', 'unit_price', 'total') as $f) {
				$rows[$k][$f] = (int) $r[$f];
			}
		}

		return array(
			'columns' => array(
				array('key' => 'usage_date', 'label' => 'Tanggal', 'type' => 'text'),
				array('key' => 'motor', 'label' => 'Motor', 'type' => 'text'),
				array('key' => 'item', 'label' => 'Sparepart', 'type' => 'text'),
				array('key' => 'qty', 'label' => 'Jumlah', 'type' => 'int'),
				array('key' => 'unit', 'label' => 'Satuan', 'type' => 'text'),
				array('key' => 'unit_price', 'label' => 'Harga satuan', 'type' => 'money'),
				array('key' => 'total', 'label' => 'Total', 'type' => 'money'),
			),
			'rows'   => $rows,
			'totals' => $this->sum($rows, array('qty', 'total')),
		);
	}

	private function penjualan($from, $to)
	{
		$this->load->model(array('motor_model', 'sale_model'));
		$rows = array();
		foreach ($this->sale_model->all($from, $to) as $s) {
			if ($s['payment_status'] === 'Batal') {
				continue;
			}
			$sold   = $s['sale_date'] !== NULL;
			$rows[] = array(
				'date' => $sold ? $s['sale_date'] : $s['booking_date'], 'motor' => $s['motor_code'] . ' ' . $s['brand'] . ' ' . $s['model'],
				'customer' => $s['customer_name'], 'email' => $s['customer_email'], 'payment_status' => $s['payment_status'], 'price' => $s['price'], 'dp' => $s['payment_status'] === 'Lunas' ? $s['price'] : $s['dp'],
				'total_modal' => $s['total_modal'], 'profit' => $sold ? $s['profit'] : NULL,
			);
		}

		return array(
			'columns' => array(
				array('key' => 'date', 'label' => 'Tanggal', 'type' => 'text'),
				array('key' => 'motor', 'label' => 'Motor', 'type' => 'text'),
				array('key' => 'customer', 'label' => 'Customer', 'type' => 'text'),
				array('key' => 'email', 'label' => 'Email', 'type' => 'text'),
				array('key' => 'payment_status', 'label' => 'Status', 'type' => 'text'),
				array('key' => 'price', 'label' => 'Harga', 'type' => 'money'),
				array('key' => 'dp', 'label' => 'Dibayar', 'type' => 'money'),
				array('key' => 'total_modal', 'label' => 'Modal', 'type' => 'money'),
				array('key' => 'profit', 'label' => 'Laba', 'type' => 'money'),
			),
			'rows'   => $rows,
			'totals' => $this->sum($rows, array('price', 'dp', 'profit')),
		);
	}
}
