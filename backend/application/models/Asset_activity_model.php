<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Event lifecycle motor (Asset Timeline). Setiap perubahan pada motor
 * WAJIB dicatat lewat log() agar timeline lengkap.
 *
 * type: masuk | status | edit | inspeksi | biaya | sparepart | dokumen | booking | terjual | batal
 * $status diisi kalau event ini mengubah status motor (dipakai jalur status di detail motor).
 */
class Asset_activity_model extends CI_Model
{
	public function log($motor_id, $type, $title, $detail = '', $user_id = NULL, $date = NULL, $status = NULL, $ref_id = NULL)
	{
		$this->db->insert('asset_activities', array(
			'motor_id'      => (int) $motor_id,
			'activity_date' => $date ? $date : date('Y-m-d'),
			'type'          => $type,
			'status'        => $status,
			'ref_id'        => $ref_id,
			'title'         => $title,
			'detail'        => $detail,
			'created_by'    => $user_id,
			'created_at'    => date('Y-m-d H:i:s'),
		));
	}

	/**
	 * Aktivitas yang dibuat oleh satu data biaya/inspeksi.
	 * Data lama belum punya ref_id: dicocokkan lewat motor + tanggal + judul.
	 */
	public function find_ref($type, $ref_id, $motor_id, $date, $title)
	{
		$row = $this->db->get_where('asset_activities', array('type' => $type, 'ref_id' => (int) $ref_id))->row_array();
		if ( ! $row) {
			$row = $this->db->limit(1)->get_where('asset_activities', array(
				'type' => $type, 'ref_id' => NULL, 'motor_id' => (int) $motor_id, 'activity_date' => $date, 'title' => $title,
			))->row_array();
		}

		return $row;
	}

	/** Perubahan terakhir ke status tertentu (di luar catatan motor masuk) */
	public function last_status($motor_id, $status)
	{
		return $this->db->order_by('id', 'DESC')->limit(1)->get_where('asset_activities', array(
			'motor_id' => (int) $motor_id, 'status' => $status, 'type !=' => 'masuk',
		))->row_array();
	}

	public function update($id, $data)
	{
		$this->db->where('id', (int) $id)->update('asset_activities', $data);
	}

	public function delete($id)
	{
		$this->db->where('id', (int) $id)->delete('asset_activities');
	}

	/** Aktivitas terbaru lintas motor (untuk dashboard). */
	public function recent($limit = 8)
	{
		return $this->db
			->select('a.*, m.code AS motor_code, m.brand, m.model, u.name AS created_by_name')
			->from('asset_activities a')
			->join('motors m', 'm.id = a.motor_id')
			->join('users u', 'u.id = a.created_by', 'left')
			->order_by('a.activity_date', 'DESC')
			->order_by('a.id', 'DESC')
			->limit((int) $limit)
			->get()->result_array();
	}

	/** Timeline satu motor, urut kronologis (lama ke baru). */
	public function for_motor($motor_id)
	{
		return $this->db
			->select('a.*, u.name AS created_by_name')
			->from('asset_activities a')
			->join('users u', 'u.id = a.created_by', 'left')
			->where('a.motor_id', (int) $motor_id)
			->order_by('a.activity_date', 'ASC')
			->order_by('a.id', 'ASC')
			->get()->result_array();
	}
}
