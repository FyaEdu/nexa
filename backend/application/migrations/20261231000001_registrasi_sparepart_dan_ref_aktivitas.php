<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * reg_code : nomor registrasi/batch sparepart pada kartu stok.
 * ref_id   : id data asal aktivitas (biaya/inspeksi, sesuai kolom type), supaya timeline ikut berubah saat data diedit.
 */
class Migration_Registrasi_sparepart_dan_ref_aktivitas extends CI_Migration
{
	public function up()
	{
		$this->db->query('ALTER TABLE inventory_transactions ADD COLUMN reg_code TEXT');
		$this->db->query('ALTER TABLE asset_activities ADD COLUMN ref_id INTEGER');
	}

	public function down()
	{
		// sengaja kosong: SQLite lama tidak bisa DROP COLUMN, dan down() migration pertama menghapus semua tabel
	}
}
