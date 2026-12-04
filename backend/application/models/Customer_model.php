<?php
defined('BASEPATH') OR exit('No direct script access allowed');

class Customer_model extends CI_Model
{
	/** Semua customer + jumlah transaksi yang tidak batal */
	public function all()
	{
		$rows = $this->db->query(
			"SELECT c.*, (SELECT COUNT(*) FROM sales s WHERE s.customer_id = c.id AND s.payment_status <> 'Batal') AS sale_count
			 FROM customers c ORDER BY c.name"
		)->result_array();
		foreach ($rows as $i => $r) {
			$rows[$i]['id']         = (int) $r['id'];
			$rows[$i]['sale_count'] = (int) $r['sale_count'];
		}

		return $rows;
	}

	public function find($id)
	{
		return $this->db->get_where('customers', array('id' => (int) $id))->row_array();
	}

	/** Validasi {name, phone, email, address}. Kunci error diberi awalan $prefix. */
	public function validate($in, $prefix = '')
	{
		$errors = array();
		if (trim(isset($in['name']) ? (string) $in['name'] : '') === '') {
			$errors[$prefix . 'name'] = 'Nama customer wajib diisi.';
		}
		$phone = trim(isset($in['phone']) ? (string) $in['phone'] : '');
		if ($phone !== '' && ! preg_match('/^[0-9+\-\s]{6,20}$/', $phone)) {
			$errors[$prefix . 'phone'] = 'Nomor telepon tidak valid.';
		}
		$email = trim(isset($in['email']) ? (string) $in['email'] : '');
		if ($email !== '' && ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
			$errors[$prefix . 'email'] = 'Email tidak valid.';
		}

		return $errors;
	}

	public function insert($in)
	{
		$this->db->insert('customers', array(
			'name'       => trim((string) $in['name']),
			'phone'      => trim(isset($in['phone']) ? (string) $in['phone'] : ''),
			'email'      => trim(isset($in['email']) ? (string) $in['email'] : ''),
			'address'    => trim(isset($in['address']) ? (string) $in['address'] : ''),
			'created_at' => date('Y-m-d H:i:s'),
		));

		return (int) $this->db->insert_id();
	}
}
