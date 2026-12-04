<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Tahap 5: penjualan.
 * GET  /api/sales
 * POST /api/sales                 {motor_id, customer_id | customer{name,phone,email,address}, price, dp, date, mode: booking|lunas|belum}
 * POST /api/sales/{id}/complete   {price, sale_date, payment_status: Lunas|Belum lunas}
 * POST /api/sales/{id}/paid
 * POST /api/sales/{id}/cancel
 */
class Sales extends Api_Controller
{
	public function __construct()
	{
		parent::__construct();
		$this->load->model(array('motor_model', 'sale_model', 'customer_model', 'asset_activity_model'));
	}

	private function rp($n)
	{
		return 'Rp ' . number_format((int) $n, 0, ',', '.');
	}

	public function index()
	{
		if ( ! $this->guard('sale.view')) {
			return;
		}
		$sales = $this->sale_model->all();
		$ready = $this->motor_model->all('', 'siap');
		$this->respond(array('sales' => $sales, 'ready' => $ready));
	}

	public function create()
	{
		if ( ! $this->only('post') || ! $this->guard('sale.edit')) {
			return;
		}
		$in     = $this->input_data();
		$errors = array();
		$motor  = $this->motor_model->find(isset($in['motor_id']) ? (int) $in['motor_id'] : 0);
		$mode   = $this->str($in, 'mode', 'booking');
		$price  = isset($in['price']) ? $in['price'] : '';
		$dp     = isset($in['dp']) && $in['dp'] !== '' ? $in['dp'] : 0;
		$date   = $this->str($in, 'date', date('Y-m-d'));

		if ( ! $motor) {
			$errors['motor_id'] = 'Pilih motor.';
		} elseif ($motor['status'] !== 'siap') {
			$errors['motor_id'] = 'Hanya motor berstatus Siap dijual yang bisa dibooking atau dijual.';
		}
		if ( ! in_array($mode, array('booking', 'lunas', 'belum'), TRUE)) {
			$errors['mode'] = 'Pilih jenis transaksi.';
		}
		if ( ! $this->valid_int($price, 1)) {
			$errors['price'] = 'Harga harus angka bulat lebih dari 0.';
		}
		if ( ! $this->valid_int($dp, 0)) {
			$errors['dp'] = 'DP harus angka bulat, minimal 0.';
		} elseif ($this->valid_int($price, 1) && (int) $dp > (int) $price) {
			$errors['dp'] = 'DP tidak boleh melebihi harga.';
		}
		if ( ! $this->valid_date($date)) {
			$errors['date'] = 'Tanggal tidak valid.';
		}

		$customer_id = isset($in['customer_id']) ? (int) $in['customer_id'] : 0;
		$new_cust    = isset($in['customer']) && is_array($in['customer']) ? $in['customer'] : NULL;
		if ($customer_id) {
			if ( ! $this->customer_model->find($customer_id)) {
				$errors['customer_id'] = 'Customer tidak ditemukan.';
			}
		} elseif ($new_cust) {
			$errors = array_merge($errors, $this->customer_model->validate($new_cust, 'customer.'));
		} else {
			$errors['customer_id'] = 'Pilih customer atau isi data customer baru.';
		}
		if ($this->fail_if_errors($errors)) {
			return;
		}

		$price = (int) $price;
		$dp    = $mode === 'lunas' ? $price : (int) $dp;
		$label = $motor['code'] . ' ' . $motor['brand'] . ' ' . $motor['model'];

		$this->db->trans_start();
		if ( ! $customer_id) {
			$customer_id = $this->customer_model->insert($new_cust);
		}
		$customer = $this->customer_model->find($customer_id);
		$sale = array(
			'motor_id'       => $motor['id'],
			'customer_id'    => $customer_id,
			'booking_date'   => $date,
			'price'          => $price,
			'dp'             => $dp,
			'payment_status' => 'Booking',
			'created_by'     => $this->user_id(),
		);
		if ($mode === 'booking') {
			$id = $this->sale_model->insert($sale);
			$this->motor_model->update($motor['id'], array('status' => 'booking'));
			$this->asset_activity_model->log($motor['id'], 'booking', 'Booking oleh ' . $customer['name'],
				'Harga ' . $this->rp($price) . ', DP ' . $this->rp($dp), $this->user_id(), $date, 'booking');
		} else {
			$sale['sale_date']      = $date;
			$sale['payment_status'] = $mode === 'lunas' ? 'Lunas' : 'Belum lunas';
			$id = $this->sale_model->insert($sale);
			$this->motor_model->update($motor['id'], array('status' => 'terjual'));
			$this->asset_activity_model->log($motor['id'], 'terjual', 'Terjual ke ' . $customer['name'],
				$this->rp($price) . ', ' . $sale['payment_status'], $this->user_id(), $date, 'terjual');
		}
		$this->db->trans_complete();
		if ( ! $this->db->trans_status()) {
			return $this->fail('Gagal menyimpan transaksi ' . $label . '.', 500);
		}

		$this->respond($this->sale_model->find($id), 201);
	}

	/** Ambil transaksi dan pastikan statusnya $expected; kirim error kalau tidak. */
	private function sale_in($id, $expected, $message)
	{
		$sale = $this->sale_model->find($id);
		if ( ! $sale) {
			$this->fail('Transaksi tidak ditemukan.', 404);
			return NULL;
		}
		if ($sale['payment_status'] !== $expected) {
			$this->fail($message, 422);
			return NULL;
		}

		return $sale;
	}

	public function complete($id)
	{
		if ( ! $this->only('post') || ! $this->guard('sale.edit')) {
			return;
		}
		if ( ! ($sale = $this->sale_in($id, 'Booking', 'Hanya transaksi booking yang bisa diselesaikan.'))) {
			return;
		}
		$in     = $this->input_data();
		$price  = isset($in['price']) && $in['price'] !== '' ? $in['price'] : $sale['price'];
		$date   = $this->str($in, 'sale_date', date('Y-m-d'));
		$status = $this->str($in, 'payment_status', 'Lunas');
		$errors = array();
		if ( ! $this->valid_int($price, 1)) {
			$errors['price'] = 'Harga harus angka bulat lebih dari 0.';
		} elseif ((int) $price < $sale['dp']) {
			$errors['price'] = 'Harga final tidak boleh lebih kecil dari DP.';
		}
		if ( ! $this->valid_date($date)) {
			$errors['sale_date'] = 'Tanggal tidak valid.';
		}
		if ( ! in_array($status, array('Lunas', 'Belum lunas'), TRUE)) {
			$errors['payment_status'] = 'Status pembayaran harus Lunas atau Belum lunas.';
		}
		if ($this->fail_if_errors($errors)) {
			return;
		}

		$price = (int) $price;
		$this->db->trans_start();
		$this->sale_model->update($sale['id'], array(
			'price' => $price, 'sale_date' => $date, 'payment_status' => $status,
			'dp' => $status === 'Lunas' ? $price : $sale['dp'],
		));
		$this->motor_model->update($sale['motor_id'], array('status' => 'terjual'));
		$this->asset_activity_model->log($sale['motor_id'], 'terjual', 'Terjual ke ' . $sale['customer_name'],
			$this->rp($price) . ', ' . $status, $this->user_id(), $date, 'terjual');
		$this->db->trans_complete();

		$this->respond($this->sale_model->find($sale['id']));
	}

	public function mark_paid($id)
	{
		if ( ! $this->only('post') || ! $this->guard('sale.edit')) {
			return;
		}
		if ( ! ($sale = $this->sale_in($id, 'Belum lunas', 'Hanya transaksi berstatus Belum lunas yang bisa ditandai lunas.'))) {
			return;
		}
		$this->db->trans_start();
		$this->sale_model->update($sale['id'], array('payment_status' => 'Lunas', 'dp' => $sale['price']));
		$this->asset_activity_model->log($sale['motor_id'], 'terjual', 'Pembayaran lunas',
			'Sisa ' . $this->rp($sale['price'] - $sale['dp']) . ' dari ' . $sale['customer_name'], $this->user_id());
		$this->db->trans_complete();

		$this->respond($this->sale_model->find($sale['id']));
	}

	public function cancel($id)
	{
		if ( ! $this->only('post') || ! $this->guard('sale.edit')) {
			return;
		}
		if ( ! ($sale = $this->sale_in($id, 'Booking', 'Hanya transaksi booking yang bisa dibatalkan.'))) {
			return;
		}
		$this->db->trans_start();
		$this->sale_model->update($sale['id'], array('payment_status' => 'Batal'));
		$this->motor_model->update($sale['motor_id'], array('status' => 'siap'));
		$this->asset_activity_model->log($sale['motor_id'], 'batal', 'Booking dibatalkan',
			$sale['customer_name'] . ', DP ' . $this->rp($sale['dp']), $this->user_id(), NULL, 'siap');
		$this->db->trans_complete();

		$this->respond($this->sale_model->find($sale['id']));
	}
}
