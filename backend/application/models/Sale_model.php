<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Transaksi penjualan. payment_status: Booking | Lunas | Belum lunas | Batal
 * Laba = harga jual - total modal motor (Motor_model::MODAL_SQL).
 */
class Sale_model extends CI_Model
{
	private function select()
	{
		return 'SELECT s.*, c.name AS customer_name, c.phone AS customer_phone, c.email AS customer_email,
			m.code AS motor_code, m.brand, m.model, m.year, m.plate_number, m.status AS motor_status,
			' . Motor_model::MODAL_SQL . ' AS total_modal
			FROM sales s JOIN customers c ON c.id = s.customer_id JOIN motors m ON m.id = s.motor_id';
	}

	private function decorate($r)
	{
		foreach (array('id', 'motor_id', 'customer_id', 'price', 'dp', 'total_modal') as $k) {
			$r[$k] = (int) $r[$k];
		}
		$r['profit'] = $r['price'] - $r['total_modal'];

		return $r;
	}

	/** $from/$to YYYY-MM-DD (boleh kosong), filter tanggal terjual (atau booking kalau belum terjual) */
	public function all($from = '', $to = '')
	{
		$sql  = $this->select() . ' WHERE 1 = 1';
		$bind = array();
		if ($from !== '') {
			$sql   .= ' AND COALESCE(s.sale_date, s.booking_date) >= ?';
			$bind[] = $from;
		}
		if ($to !== '') {
			$sql   .= ' AND COALESCE(s.sale_date, s.booking_date) <= ?';
			$bind[] = $to;
		}
		$sql .= ' ORDER BY COALESCE(s.sale_date, s.booking_date) DESC, s.id DESC';

		return array_map(array($this, 'decorate'), $this->db->query($sql, $bind)->result_array());
	}

	public function find($id)
	{
		$r = $this->db->query($this->select() . ' WHERE s.id = ?', array((int) $id))->row_array();

		return $r ? $this->decorate($r) : NULL;
	}

	public function insert($data)
	{
		$now = date('Y-m-d H:i:s');
		$data['created_at'] = $now;
		$data['updated_at'] = $now;
		$this->db->insert('sales', $data);

		return (int) $this->db->insert_id();
	}

	public function update($id, $data)
	{
		$data['updated_at'] = date('Y-m-d H:i:s');
		$this->db->where('id', (int) $id)->update('sales', $data);
	}
}
