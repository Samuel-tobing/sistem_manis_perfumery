<?php
declare(strict_types=1);
/**
 * Titik masuk bersama. Setiap halaman cukup: require __DIR__ . '/../includes/bootstrap.php';
 */
require __DIR__ . '/../config/config.php';

ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');
session_set_cookie_params([
    'lifetime' => 0,
    'path'     => '/',
    'secure'   => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_start();

require __DIR__ . '/database.php';
require __DIR__ . '/functions.php';
require __DIR__ . '/ratelimit.php';
require __DIR__ . '/stok.php';
require __DIR__ . '/auth.php';
