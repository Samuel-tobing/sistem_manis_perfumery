<?php
// Pintu masuk: arahkan ke dashboard sesuai role, atau ke login jika belum masuk.
require __DIR__ . '/includes/bootstrap.php';
$u = current_user();
redirect($u ? dashboard_path($u['role']) : 'login.php');
