<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Masukan dosen (3 Des 2026): customer punya email untuk kirim penawaran/promosi/kartu garansi.
 */
class Migration_Tambah_email_customer extends CI_Migration
{
	public function up()
	{
		$this->db->query('ALTER TABLE customers ADD COLUMN email VARCHAR(100)');
	}

	public function down()
	{
		// sengaja kosong: SQLite lama tidak bisa DROP COLUMN, dan down() migration sebelumnya menghapus tabel customers
	}
}
