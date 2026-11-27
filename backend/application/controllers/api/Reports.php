<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Tahap 5: GET /api/reports/{jenis}?month=YYYY-MM&format=json|xlsx|pdf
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
		$month  = (string) $this->input->get('month');
		$format = (string) $this->input->get('format') ?: 'json';
		if ($month !== '' && ! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {
			return $this->fail('', 422, array('month' => 'Bulan harus berformat YYYY-MM.'));
		}
		if ( ! in_array($format, array('json', 'xlsx', 'pdf'), TRUE)) {
			return $this->fail('', 422, array('format' => 'Format harus json, xlsx, atau pdf.'));
		}

		$report = $this->$type($month);
		$report['type']     = $type;
		$report['title']    = self::$titles[$type];
		$report['subtitle'] = $month !== '' ? 'Periode ' . $month : 'Semua periode';
		$report['filename'] = 'nexa-laporan-' . $type . ($month !== '' ? '-' . $month : '');

		if ($format === 'json') {
			return $this->respond($report);
		}
		if ( ! class_exists('\Dompdf\Dompdf') || ! class_exists('\PhpOffice\PhpSpreadsheet\Spreadsheet')) {
			return $this->fail('Pustaka laporan belum terpasang. Jalankan "composer install" di folder backend.', 500);
		}
		$this->load->library('report_builder');
		$this->report_builder->$format($report);
	}

	private function sum($rows, $keys)
	{
		$out = array();
		foreach ($keys as $k) {
			$out[$k] = array_sum(array_column($rows, $k));
		}

		return $out;
	}

	private function motor($month)
	{
		$this->load->model('motor_model');
		$rows = array();
		foreach ($this->motor_model->all() as $m) {
			if ($month !== '' && substr($m['purchase_date'], 0, 7) !== $month) {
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

	private function stok($month)
	{
		$this->load->model('inventory_model');
		$labels = array('bad' => 'Di batas minimum', 'warn' => 'Menipis', 'good' => 'Aman');
		$rows   = array();
		foreach ($this->inventory_model->items() as $i) {
			$rows[] = array('code' => $i['code'], 'name' => $i['name'], 'stock' => $i['stock'], 'unit' => $i['unit'],
				'min_stock' => $i['min_stock'], 'unit_price' => $i['unit_price'], 'value' => $i['value'], 'level' => $labels[$i['level']]);
		}

		return array(
			'columns' => array(
				array('key' => 'code', 'label' => 'Kode', 'type' => 'text'),
				array('key' => 'name', 'label' => 'Barang', 'type' => 'text'),
				array('key' => 'stock', 'label' => 'Stok', 'type' => 'int'),
				array('key' => 'unit', 'label' => 'Satuan', 'type' => 'text'),
				array('key' => 'min_stock', 'label' => 'Minimum', 'type' => 'int'),
				array('key' => 'unit_price', 'label' => 'Harga satuan', 'type' => 'money'),
				array('key' => 'value', 'label' => 'Nilai stok', 'type' => 'money'),
				array('key' => 'level', 'label' => 'Kondisi', 'type' => 'text'),
			),
			'rows'   => $rows,
			'totals' => $this->sum($rows, array('value')),
		);
	}

	private function pemakaian($month)
	{
		$sql  = "SELECT u.usage_date, m.code AS motor, i.name AS item, u.qty, i.unit, u.unit_price, u.total
			FROM sparepart_usage u JOIN inventory_items i ON i.id = u.item_id JOIN motors m ON m.id = u.motor_id";
		$bind = array();
		if ($month !== '') {
			$sql   .= " WHERE strftime('%Y-%m', u.usage_date) = ?";
			$bind[] = $month;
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

	private function penjualan($month)
	{
		$this->load->model(array('motor_model', 'sale_model'));
		$rows = array();
		foreach ($this->sale_model->all($month) as $s) {
			if ($s['payment_status'] === 'Batal') {
				continue;
			}
			$sold   = $s['sale_date'] !== NULL;
			$rows[] = array(
				'date' => $sold ? $s['sale_date'] : $s['booking_date'], 'motor' => $s['motor_code'] . ' ' . $s['brand'] . ' ' . $s['model'],
				'customer' => $s['customer_name'], 'payment_status' => $s['payment_status'], 'price' => $s['price'], 'dp' => $s['payment_status'] === 'Lunas' ? $s['price'] : $s['dp'],
				'total_modal' => $s['total_modal'], 'profit' => $sold ? $s['profit'] : NULL,
			);
		}

		return array(
			'columns' => array(
				array('key' => 'date', 'label' => 'Tanggal', 'type' => 'text'),
				array('key' => 'motor', 'label' => 'Motor', 'type' => 'text'),
				array('key' => 'customer', 'label' => 'Customer', 'type' => 'text'),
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
