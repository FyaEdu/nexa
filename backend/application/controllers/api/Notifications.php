<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/** Tahap 5: GET /api/notifications (isi disaring sesuai hak akses role) */
class Notifications extends Api_Controller
{
	public function index()
	{
		if ( ! $this->guard()) {
			return;
		}
		$this->load->model('notification_model');
		$self = $this;
		$this->respond(array('notifications' => $this->notification_model->all(function ($p) use ($self) {
			return $self->can($p);
		})));
	}
}
