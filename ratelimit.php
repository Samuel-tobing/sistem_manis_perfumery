<?php
declare(strict_types=1);

/**
 * Pembatasan percobaan login berbasis DATABASE (tabel login_gagal).
 * Berbeda dengan versi sebelumnya yang memakai sesi, penghitung ini tidak bisa
 * dilewati dengan menghapus cookie atau membuka sesi baru.
 *
 *  - Kunci 1: kombinasi (akun, IP)  -> MAX_LOGIN_ATTEMPTS kali gagal dalam jendela waktu
 *  - Kunci 2: IP saja               -> MAX_LOGIN_PER_IP kali gagal (menahan tebak banyak akun)
 * Penguncian berlangsung LOGIN_LOCK_SECONDS sejak kegagalan terakhir.
 * Kunci akun dikombinasikan dengan IP agar orang lain tidak bisa mengunci akun korban
 * hanya dengan sengaja salah memasukkan kata sandi dari alamat yang berbeda.
 */

/** Alamat IP klien. Hanya REMOTE_ADDR yang dipercaya (header X-Forwarded-For mudah dipalsukan). */
function client_ip(): string
{
    $ip = (string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
    return mb_substr($ip, 0, 45);
}

function login_ident_key(string $ident): string
{
    return mb_substr(strtolower(trim($ident)), 0, 100);
}

/** Sisa detik penguncian (0 = tidak terkunci). */
function login_locked_seconds(string $ident): int
{
    $key = login_ident_key($ident);
    $ip  = client_ip();
    $since = date('Y-m-d H:i:s', time() - LOGIN_WINDOW_SECONDS);

    $st = db()->prepare('SELECT COUNT(*) n, MAX(waktu) last FROM login_gagal WHERE identifier = ? AND ip = ? AND waktu >= ?');
    $st->execute([$key, $ip, $since]);
    $a = $st->fetch();

    $st = db()->prepare('SELECT COUNT(*) n, MAX(waktu) last FROM login_gagal WHERE ip = ? AND waktu >= ?');
    $st->execute([$ip, $since]);
    $b = $st->fetch();

    $wait = 0;
    foreach ([[(int)$a['n'], $a['last'], MAX_LOGIN_ATTEMPTS], [(int)$b['n'], $b['last'], MAX_LOGIN_PER_IP]] as [$n, $last, $max]) {
        if ($n >= $max && $last) {
            $wait = max($wait, strtotime((string)$last) + LOGIN_LOCK_SECONDS - time());
        }
    }
    return max(0, $wait);
}

function login_record_failure(string $ident): void
{
    db()->prepare('INSERT INTO login_gagal (identifier, ip, waktu) VALUES (?, ?, NOW())')
        ->execute([login_ident_key($ident), client_ip()]);
    // Bersih-bersih sesekali agar tabel tidak membengkak.
    if (random_int(1, 50) === 1) {
        db()->exec('DELETE FROM login_gagal WHERE waktu < DATE_SUB(NOW(), INTERVAL 1 DAY)');
    }
}

/** Login berhasil: hapus catatan gagal untuk akun + IP tersebut. */
function login_clear(string $ident): void
{
    db()->prepare('DELETE FROM login_gagal WHERE identifier = ? AND ip = ?')
        ->execute([login_ident_key($ident), client_ip()]);
}
