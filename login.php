<?php
require __DIR__ . '/includes/bootstrap.php';

// Sudah login -> langsung ke dashboard sesuai role.
if ($u = current_user()) redirect(dashboard_path($u['role']));

$info = [
    'logout'   => 'Anda sudah keluar.',
    'login'    => 'Silakan masuk terlebih dahulu.',
    'nonaktif' => 'Akun Anda nonaktif. Hubungi admin.',
];
$notice = $info[$_GET['msg'] ?? ''] ?? '';
$err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $ident = post_str('identifier', 100);
    $pass  = $_POST['password'] ?? '';
    $pass  = is_string($pass) ? substr($pass, 0, 200) : '';

    if (!csrf_ok()) {
        $err = 'Sesi tidak valid, muat ulang halaman.';
    } elseif (($wait = login_locked_seconds($ident)) > 0) {
        $err = 'Terlalu banyak percobaan. Coba lagi dalam ' . $wait . ' detik.';
    } elseif ($ident === '' || $pass === '') {
        $err = 'Username/email dan kata sandi wajib diisi.';
    } else {
        // Prepared statement: input tidak pernah digabung ke string SQL.
        $st = db()->prepare('SELECT u.*, c.nama_cabang, c.kode_cabang
            FROM users u LEFT JOIN cabang c ON c.id_cabang = u.id_cabang
            WHERE (u.username = ? OR u.email = ?) AND u.status_aktif = 1
              AND (u.id_cabang IS NULL OR c.status_aktif = 1)
            LIMIT 1');
        $st->execute([$ident, $ident]);
        $row = $st->fetch();

        // Selalu jalankan password_verify agar waktu respons tidak membocorkan keberadaan akun.
        $hash = $row['password_hash'] ?? '$2y$10$usesomesillystringforsalt.invalidinvalidinvalidinvalidin';
        $ok = password_verify($pass, $hash) && $row;

        if ($ok) {
            if (password_needs_rehash($row['password_hash'], PASSWORD_DEFAULT)) {
                db()->prepare('UPDATE users SET password_hash = ? WHERE id_user = ?')
                    ->execute([password_hash($pass, PASSWORD_DEFAULT), $row['id_user']]);
            }
            login_clear($ident);
            login_user($row);
            // Redirect otomatis berdasarkan kolom role.
            if ($row['role'] === 'admin')      redirect('admin/dashboard.php');
            elseif ($row['role'] === 'kasir')  redirect('kasir/dashboard.php');
            logout_user();
            $err = 'Role akun tidak dikenali.';
        } else {
            login_record_failure($ident);
            $err = 'Username/email atau kata sandi salah.';
        }
    }
}
?><!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Masuk · <?= e(APP_NAME) ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@600;700&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= e(asset('css/kasir.css')) ?>"></head>
<body class="login">
<form class="login-card" method="post" autocomplete="off">
  <div class="login-logo-wrap">
    <div class="logo-medallion"><img src="<?= e(asset('img/logo-manis.jpg')) ?>" alt="Manis Perfumery"></div>
  </div>
  <h1 class="serif-title">Manis Perfumery</h1>
  <p class="muted">Sistem Informasi POS &amp; Inventaris<br><small>Masuk sebagai admin atau kasir</small></p>
  <?php if ($notice && !$err): ?><div class="alert success"><?= e($notice) ?></div><?php endif; ?>
  <?php if ($err): ?><div class="alert"><?= e($err) ?></div><?php endif; ?>
  <?= csrf_field() ?>
  <label>Username atau email<input name="identifier" placeholder="Masukkan username atau email" maxlength="100" required autofocus value="<?= e($_POST['identifier'] ?? '') ?>"></label>
  <label>Kata sandi<input type="password" name="password" placeholder="Masukkan kata sandi" maxlength="200" required></label>
  <button class="btn block">Masuk</button>
</form>
</body></html>
