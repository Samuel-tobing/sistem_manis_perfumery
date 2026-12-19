<?php
declare(strict_types=1);

const ROLES = ['admin', 'kasir'];

function current_user(): ?array { return $_SESSION['user'] ?? null; }

function dashboard_path(string $role): string
{
    return $role === 'admin' ? 'admin/dashboard.php' : 'kasir/dashboard.php';
}

/** Simpan data pengguna + role ke sesi setelah password terverifikasi. */
function login_user(array $u): void
{
    session_regenerate_id(true);
    $_SESSION['user'] = [
        'id'          => (int)$u['id_user'],
        'username'    => $u['username'],
        'email'       => $u['email'],
        'nama'        => $u['nama_lengkap'],
        'role'        => $u['role'],
        'id_cabang'   => $u['id_cabang'] !== null ? (int)$u['id_cabang'] : null,
        'cabang'      => $u['nama_cabang'] ?? 'Semua Cabang',
        'kode_cabang' => $u['kode_cabang'] ?? '',
    ];
    $_SESSION['role']    = $u['role'];
    $_SESSION['user_id'] = (int)$u['id_user'];
}

function logout_user(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'] ?? '', (bool)$p['secure'], (bool)$p['httponly']);
    }
    session_destroy();
}

/**
 * Gerbang otorisasi untuk setiap halaman internal.
 *  - tamu            -> redirect ke login
 *  - akun nonaktif   -> sesi dihapus, redirect ke login
 *  - role tidak cocok -> HTTP 403 "Akses ditolak"
 */
function require_role(string $role): array
{
    $u = current_user();
    if (!$u) redirect('login.php?msg=login');

    // Verifikasi ulang ke database: akun yang dinonaktifkan / diubah role-nya langsung kehilangan akses.
    $st = db()->prepare('SELECT u.role, u.status_aktif, c.status_aktif AS cabang_aktif
        FROM users u LEFT JOIN cabang c ON c.id_cabang = u.id_cabang WHERE u.id_user = ?');
    $st->execute([$u['id']]);
    $row = $st->fetch();
    if (!$row || !$row['status_aktif'] || ($row['cabang_aktif'] !== null && !$row['cabang_aktif'])) {
        logout_user();
        session_start();
        redirect('login.php?msg=nonaktif');
    }
    if ($row['role'] !== $u['role']) {
        logout_user();
        session_start();
        redirect('login.php?msg=login');
    }

    if ($u['role'] !== $role) deny_access($u);
    return $u;
}

function deny_access(array $u): never
{
    http_response_code(403);
    ?><!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Akses ditolak · <?= e(APP_NAME) ?></title>
<link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@600;700&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= e(asset('css/kasir.css')) ?>"></head>
<body class="login">
<div class="login-card" style="text-align:center">
  <h1 class="serif-title">Akses ditolak</h1>
  <p class="muted">Akun <b><?= e($u['username']) ?></b> (<?= e($u['role']) ?>) tidak memiliki izin untuk membuka halaman ini.</p>
  <a class="btn block" href="<?= e(url(dashboard_path($u['role']))) ?>">Kembali ke dashboard saya</a>
  <a class="btn ghost block" href="<?= e(url('logout.php')) ?>">Keluar</a>
</div></body></html>
<?php
    exit;
}
