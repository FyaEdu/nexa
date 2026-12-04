<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Tahap 5: customer.
 * GET  /api/customers
 * POST /api/customers  {name, phone, email, address}
 */
class Customers extends Api_Controller
{
	public function __construct()
	{
		parent::__construct();
		$this->load->model('customer_model');
	}

	public function index()
	{
		if ( ! $this->guard('sale.view')) {
			return;
		}
		$this->respond(array('customers' => $this->customer_model->all()));
	}

	public function create()
	{
		if ( ! $this->only('post') || ! $this->guard('sale.edit')) {
			return;
		}
		$in = $this->input_data();
		if ($this->fail_if_errors($this->customer_model->validate($in))) {
			return;
		}
		$this->respond($this->customer_model->find($this->customer_model->insert($in)), 201);
	}
}
