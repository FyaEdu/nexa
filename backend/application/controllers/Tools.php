<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Perintah CLI NEXA (hanya bisa dijalankan dari terminal, bukan browser).
 * Jalankan dari folder backend:
 *
 *   php index.php tools migrate   buat/upgrade tabel database
 *   php index.php tools seed      kosongkan tabel lalu isi data dummy
 *   php index.php tools reset     hapus semua tabel, buat ulang, isi data dummy
 *   php index.php tools impor     salin isi writable/nexa.db (SQLite) ke Postgres di DATABASE_URL
 *
 * Di Postgres, seed/reset/impor hanya mau jalan selama tabel users masih kosong, supaya data online tidak terhapus.
 */
class Tools extends CI_Controller
{
	public function __construct()
	{
		parent::__construct();
		if ( ! is_cli()) {
			show_404();
		}
	}

	public function index()
	{
		echo "Perintah: php index.php tools migrate | seed | reset | impor\n";
	}

	public function migrate()
	{
		$this->load->library('migration');
		if ($this->migration->latest() === FALSE) {
			echo 'Migration gagal: ' . $this->migration->error_string() . "\n";
			exit(1);
		}
		echo "Migration selesai. Database: " . $this->db->database . "\n";
	}

	private function is_pg()
	{
		return $this->db->platform() === 'pdo';
	}

	private function refuse_if_online_data()
	{
		if ($this->is_pg() && $this->db->table_exists('users') && $this->db->count_all('users') > 0) {
			echo "Dibatalkan: database online sudah berisi data.\n";
			exit(1);
		}
	}

	/** Setelah insert dengan id eksplisit, lanjutkan nomor id otomatis Postgres dari id terbesar */
	private function sync_ids($tables)
	{
		if ($this->is_pg()) {
			foreach ($tables as $t) {
				$this->db->query("SELECT setval(pg_get_serial_sequence('{$t}', 'id'), COALESCE(MAX(id), 0) + 1, false) FROM {$t}");
			}
		}
	}

	/** Pindahkan data SQLite lokal ke Postgres. Token login tidak ikut. */
	public function impor()
	{
		if ( ! $this->is_pg()) {
			echo "Isi DATABASE_URL dulu, tujuan impor harus Postgres.\n";
			exit(1);
		}
		$this->refuse_if_online_data();
		$file = FCPATH . 'writable/nexa.db';
		if ( ! is_file($file)) {
			echo "File tidak ditemukan: {$file}\n";
			exit(1);
		}
		$json   = json_decode((string) file_get_contents(APPPATH . 'database/dummy.json'), TRUE);
		$tables = $json['order'];
		$src    = new SQLite3($file, SQLITE3_OPEN_READONLY);

		$this->db->trans_start();
		foreach ($tables as $t) {
			$rows = array();
			$res  = $src->query("SELECT * FROM {$t} ORDER BY id");
			while ($row = $res->fetchArray(SQLITE3_ASSOC)) {
				$rows[] = $row;
			}
			if ($rows) {
				$this->db->insert_batch($t, $rows, NULL, 50);
			}
			echo str_pad($t, 26) . count($rows) . " baris\n";
		}
		$this->sync_ids($tables);
		$this->db->trans_complete();
		if ($this->db->trans_status() === FALSE) {
			echo "Impor gagal, tidak ada data yang disimpan.\n";
			exit(1);
		}
		echo "Impor selesai.\n";
	}

	public function seed()
	{
		$this->refuse_if_online_data();
		$file = APPPATH . 'database/dummy.json';
		$json = json_decode((string) file_get_contents($file), TRUE);
		if ( ! is_array($json) || ! isset($json['order'], $json['tables'])) {
			echo "File data dummy tidak valid: {$file}\n";
			exit(1);
		}
		$order = $json['order'];

		$this->db->trans_start();
		$this->db->empty_table('api_tokens');
		foreach (array_reverse($order) as $table) {
			$this->db->empty_table($table);
		}
		foreach ($order as $table) {
			$rows = isset($json['tables'][$table]) ? $json['tables'][$table] : array();
			if (empty($rows)) {
				continue;
			}
			if ($table === 'users') {
				foreach ($rows as $i => $row) {
					$rows[$i]['password_hash'] = password_hash($row['password'], PASSWORD_DEFAULT);
					unset($rows[$i]['password']);
				}
			}
			$this->db->insert_batch($table, $rows, NULL, 50);
		}
		$this->sync_ids($order);
		$this->db->trans_complete();

		if ($this->db->trans_status() === FALSE) {
			echo "Gagal mengisi data dummy.\n";
			exit(1);
		}
		echo "Data dummy NEXA berhasil dimasukkan.\n";
		echo "Login: admin/admin123, pemilik/pemilik123, operasional/ops123, penjualan/sales123\n";
	}

	public function reset()
	{
		$this->refuse_if_online_data();
		$this->load->library('migration');
		if ($this->migration->version(0) === FALSE || $this->migration->latest() === FALSE) {
			echo 'Reset gagal: ' . $this->migration->error_string() . "\n";
			exit(1);
		}
		echo "Tabel dibuat ulang.\n";
		$this->seed();
	}
}
