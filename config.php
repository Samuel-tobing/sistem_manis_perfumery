<?php
declare(strict_types=1);

date_default_timezone_set('Asia/Jakarta');

// Koneksi database. Bisa ditimpa lewat environment variable (DB_HOST, DB_NAME, DB_USER, DB_PASS).
define('DB_HOST', getenv('DB_HOST') ?: 'localhost');
define('DB_NAME', getenv('DB_NAME') ?: 'sim_parfum');
define('DB_USER', getenv('DB_USER') ?: 'root');
define('DB_PASS', getenv('DB_PASS') !== false ? getenv('DB_PASS') : '');

// Awalan URL aplikasi. Kosongkan ('') agar dideteksi otomatis dari lokasi folder.
// Isi manual bila deteksi salah, contoh: '/manis-perfumery'
define('BASE_URL', '');

define('APP_NAME', 'Manis Perfumery');
define('MIN_PASSWORD', 8);
// Pembatasan login (disimpan di database, tabel login_gagal - bukan di sesi).
define('MAX_LOGIN_ATTEMPTS', 5);    // gagal untuk kombinasi akun + alamat IP yang sama
define('MAX_LOGIN_PER_IP', 20);     // gagal dari satu alamat IP untuk akun mana pun
define('LOGIN_WINDOW_SECONDS', 900);// jendela waktu penghitungan (15 menit)
define('LOGIN_LOCK_SECONDS', 300);  // lama penguncian sejak kegagalan terakhir (5 menit)
