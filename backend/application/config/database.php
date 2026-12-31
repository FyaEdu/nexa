<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/*
| Database NEXA.
| - Lokal: SQLite (satu file), dibuat otomatis saat migrate: backend/writable/nexa.db
|   Buka dengan DB Browser for SQLite untuk melihat isinya.
| - Online (Supabase): isi environment variable DATABASE_URL, lihat PANDUAN-DEPLOY.md.
|   postgresql://USER:PASSWORD@HOST:5432/postgres   (karakter khusus di password ditulis %XX)
*/
$active_group  = 'default';
$query_builder = TRUE;

$db['default'] = array(
	'dsn'          => '',
	'hostname'     => '',
	'username'     => '',
	'password'     => '',
	'database'     => FCPATH . 'writable/nexa.db',
	'dbdriver'     => 'sqlite3',
	'dbprefix'     => '',
	'pconnect'     => FALSE,
	'db_debug'     => (ENVIRONMENT !== 'production'),
	'cache_on'     => FALSE,
	'cachedir'     => '',
	'char_set'     => 'utf8',
	'dbcollat'     => 'utf8_general_ci',
	'swap_pre'     => '',
	'encrypt'      => FALSE,
	'compress'     => FALSE,
	'stricton'     => FALSE,
	'failover'     => array(),
	'save_queries' => TRUE
);

$database_url = (string) getenv('DATABASE_URL');
if ($database_url !== '')
{
	$u = parse_url($database_url);
	if ( ! isset($u['host'], $u['user'], $u['pass'], $u['path']))
	{
		throw new RuntimeException('DATABASE_URL tidak lengkap. Format: postgresql://USER:PASSWORD@HOST:5432/postgres');
	}
	parse_str(isset($u['query']) ? $u['query'] : '', $opt);
	$db['default'] = array_merge($db['default'], array(
		'dsn'      => 'pgsql:host=' . $u['host'] . ';port=' . (isset($u['port']) ? $u['port'] : 5432)
			. ';dbname=' . ltrim($u['path'], '/') . ';sslmode=' . (isset($opt['sslmode']) ? $opt['sslmode'] : 'require'),
		'username' => rawurldecode($u['user']),
		'password' => rawurldecode($u['pass']),
		'database' => ltrim($u['path'], '/'),
		// PDO (bukan driver "postgre") supaya kolom angka tetap bertipe angka di JSON, sama seperti SQLite
		'dbdriver' => 'pdo',
	));
}
elseif (ENVIRONMENT === 'production')
{
	// tanpa ini data akan tertulis ke SQLite di dalam container lalu hilang
	throw new RuntimeException('DATABASE_URL belum diisi.');
}
