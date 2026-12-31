<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/** Di production, error dikirim ke log server (stderr) supaya terlihat di Vercel > Logs. File log di container tidak permanen. */
class MY_Log extends CI_Log
{
	public function write_log($level, $msg)
	{
		if (ENVIRONMENT !== 'production') {
			return parent::write_log($level, $msg);
		}

		return strtoupper($level) === 'ERROR' ? error_log('[NEXA] ' . $msg) : TRUE;
	}
}
