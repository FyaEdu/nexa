<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Notifikasi "perlu ditindaklanjuti" (dipakai /api/notifications dan dashboard).
 * Disaring per role sesuai hak akses: $can = callable(permission) => bool.
 */
class Notification_model extends CI_Model
{
	public function all($can)
	{
		$out = array();

		if ($can('inv.view')) {
			$rows = $this->db->query('SELECT id, code, name, stock, min_stock, unit FROM inventory_items WHERE stock <= min_stock ORDER BY name')->result_array();
			foreach ($rows as $r) {
				$out[] = array('type' => 'stok', 'tone' => 'bad', 'icon' => 'bi-box-seam',
					'title' => 'Stok ' . $r['name'] . ' di batas minimum',
					'detail' => 'Sisa ' . $r['stock'] . ' ' . $r['unit'] . ', minimum ' . $r['min_stock'] . '.',
					'link' => '/inventaris');
			}
		}

		if ($can('motor.view') && $can('inspect')) {
			$rows = $this->db->query("SELECT id, code, brand, model FROM motors m WHERE status = 'inspeksi'
				AND NOT EXISTS (SELECT 1 FROM inspections i WHERE i.motor_id = m.id)")->result_array();
			foreach ($rows as $r) {
				$out[] = array('type' => 'inspeksi', 'tone' => 'warn', 'icon' => 'bi-clipboard-check',
					'title' => $r['code'] . ' ' . $r['brand'] . ' ' . $r['model'] . ' menunggu inspeksi',
					'detail' => 'Belum ada hasil inspeksi.', 'link' => '/inspeksi/baru/' . $r['id']);
			}
		}

		if ($can('motor.view')) {
			$rows = $this->db->query("SELECT id, code, brand, model, health_score FROM motors
				WHERE health_score IS NOT NULL AND health_score < 60 AND status <> 'terjual'")->result_array();
			foreach ($rows as $r) {
				$out[] = array('type' => 'health', 'tone' => 'bad', 'icon' => 'bi-heart-pulse',
					'title' => 'Health Score ' . $r['code'] . ' kritis (' . $r['health_score'] . ')',
					'detail' => $r['brand'] . ' ' . $r['model'] . ' perlu perbaikan.', 'link' => '/kendaraan/' . $r['id']);
			}
		}

		if ($can('sale.view')) {
			$rows = $this->db->query("SELECT s.id, s.motor_id, s.price, s.dp, s.payment_status, m.code, m.model, c.name AS customer
				FROM sales s JOIN motors m ON m.id = s.motor_id JOIN customers c ON c.id = s.customer_id
				WHERE s.payment_status IN ('Booking', 'Belum lunas') ORDER BY s.id")->result_array();
			foreach ($rows as $r) {
				$booking = $r['payment_status'] === 'Booking';
				$out[] = array('type' => $booking ? 'booking' : 'piutang', 'tone' => $booking ? 'violet' : 'warn', 'icon' => 'bi-tag',
					'title' => ($booking ? 'Booking menunggu pelunasan: ' : 'Pembayaran belum lunas: ') . $r['code'] . ' ' . $r['model'],
					'detail' => $r['customer'] . ', sisa Rp ' . number_format((int) $r['price'] - (int) $r['dp'], 0, ',', '.') . '.',
					'link' => '/kendaraan/' . $r['motor_id'] . '/penjualan');
			}
		}

		return $out;
	}
}
