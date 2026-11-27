<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Tahap 5: manajemen pengguna (admin).
 * GET  /api/users                 -> {users, roles, permissions}
 * POST /api/users                 {name, username, email, role, password}
 * PUT  /api/users/{id}            {name, username, email, role, password?}
 * POST /api/users/{id}/toggle     aktif <-> nonaktif
 */
class Users extends Api_Controller
{
	public function __construct()
	{
		parent::__construct();
		$this->load->model('user_model');
	}

	private function find($id)
	{
		$u = $this->db->select('users.*, roles.code AS role, roles.name AS role_name')
			->from('users')->join('roles', 'roles.id = users.role_id')
			->where('users.id', (int) $id)->get()->row_array();

		return $u ? User_model::public_data($u) : NULL;
	}

	public function index()
	{
		if ( ! $this->guard('user.manage')) {
			return;
		}
		$rows = $this->db->select('users.*, roles.code AS role, roles.name AS role_name')
			->from('users')->join('roles', 'roles.id = users.role_id')->order_by('users.id')->get()->result_array();
		$this->respond(array(
			'users'       => array_map(array('User_model', 'public_data'), $rows),
			'roles'       => $this->db->order_by('id')->get('roles')->result_array(),
			'permissions' => $this->config->item('permissions'),
		));
	}

	/** Validasi & susun data kolom users. $id NULL = tambah baru (password wajib). */
	private function read_form($in, $id, &$errors)
	{
		$name     = $this->str($in, 'name');
		$username = strtolower($this->str($in, 'username'));
		$email    = $this->str($in, 'email');
		$password = isset($in['password']) ? (string) $in['password'] : '';
		$role     = $this->db->get_where('roles', array('code' => $this->str($in, 'role')))->row_array();

		if ($name === '') {
			$errors['name'] = 'Nama wajib diisi.';
		}
		if ( ! preg_match('/^[a-z0-9_.]{3,50}$/', $username)) {
			$errors['username'] = 'Username 3–50 karakter: huruf kecil, angka, titik, atau garis bawah.';
		} else {
			$this->db->where('LOWER(username)', $username);
			if ($id) {
				$this->db->where('id <>', (int) $id);
			}
			if ($this->db->count_all_results('users') > 0) {
				$errors['username'] = 'Username sudah dipakai.';
			}
		}
		if ($email !== '' && ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
			$errors['email'] = 'Format email tidak valid.';
		}
		if ( ! $role) {
			$errors['role'] = 'Pilih role.';
		}
		if (($id === NULL || $password !== '') && strlen($password) < 6) {
			$errors['password'] = 'Password minimal 6 karakter.';
		}

		$data = array('name' => $name, 'username' => $username, 'email' => $email ?: NULL,
			'role_id' => $role ? (int) $role['id'] : NULL, 'updated_at' => date('Y-m-d H:i:s'));
		if ($password !== '') {
			$data['password_hash'] = password_hash($password, PASSWORD_DEFAULT);
		}

		return $data;
	}

	public function create()
	{
		if ( ! $this->only('post') || ! $this->guard('user.manage')) {
			return;
		}
		$errors = array();
		$data   = $this->read_form($this->input_data(), NULL, $errors);
		if ($this->fail_if_errors($errors)) {
			return;
		}
		$data['is_active']  = 1;
		$data['created_at'] = $data['updated_at'];
		$this->db->insert('users', $data);

		$this->respond($this->find($this->db->insert_id()), 201);
	}

	public function update($id)
	{
		if ( ! $this->only('put') || ! $this->guard('user.manage')) {
			return;
		}
		if ( ! $this->find($id)) {
			return $this->fail('Pengguna tidak ditemukan.', 404);
		}
		$errors = array();
		$data   = $this->read_form($this->input_data(), (int) $id, $errors);
		if ((int) $id === $this->user_id() && $data['role_id'] && $data['role_id'] !== (int) $this->user['role_id']) {
			$errors['role'] = 'Anda tidak bisa mengubah role akun sendiri.';
		}
		if ($this->fail_if_errors($errors)) {
			return;
		}
		$this->db->where('id', (int) $id)->update('users', $data);

		$this->respond($this->find($id));
	}

	public function toggle($id)
	{
		if ( ! $this->only('post') || ! $this->guard('user.manage')) {
			return;
		}
		$u = $this->find($id);
		if ( ! $u) {
			return $this->fail('Pengguna tidak ditemukan.', 404);
		}
		if ($u['id'] === $this->user_id()) {
			return $this->fail('Anda tidak bisa menonaktifkan akun sendiri.', 422);
		}
		$active = $u['is_active'] ? 0 : 1;
		$this->db->trans_start();
		$this->db->where('id', $u['id'])->update('users', array('is_active' => $active, 'updated_at' => date('Y-m-d H:i:s')));
		if ( ! $active) {
			$this->db->where('user_id', $u['id'])->delete('api_tokens');
		}
		$this->db->trans_complete();

		$this->respond($this->find($id));
	}
}
