<?php
declare(strict_types=1);

// Cadangan bila ekstensi mbstring tidak aktif di server.
if (!function_exists('mb_substr'))      { function mb_substr(string $s, int $a, ?int $l = null): string { return $l === null ? substr($s, $a) : substr($s, $a, $l); } }
if (!function_exists('mb_strlen'))      { function mb_strlen(string $s): int { return strlen($s); } }
if (!function_exists('mb_strtoupper'))  { function mb_strtoupper(string $s): string { return strtoupper($s); } }

function e($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function rp($n): string { return 'Rp ' . number_format((float)$n, 0, ',', '.'); }

/** Awalan URL aplikasi (otomatis dari lokasi folder, atau BASE_URL jika diisi). */
function base_url(): string
{
    static $base = null;
    if ($base !== null) return $base;
    if (BASE_URL !== '') return $base = rtrim(BASE_URL, '/');
    $root = realpath((string)($_SERVER['DOCUMENT_ROOT'] ?? ''));
    $app  = realpath(__DIR__ . '/..');
    if ($root && $app && strpos($app, $root) === 0) {
        return $base = str_replace('\\', '/', substr($app, strlen($root)));
    }
    return $base = '';
}
function url(string $path = ''): string { return base_url() . '/' . ltrim($path, '/'); }
function asset(string $path): string { return url('assets/' . ltrim($path, '/')); }

function redirect(string $path): never
{
    header('Location: ' . url($path));
    exit;
}

/* ---------- CSRF ---------- */
function csrf(): string { return $_SESSION['csrf'] ??= bin2hex(random_bytes(16)); }
function csrf_field(): string { return '<input type="hidden" name="csrf" value="' . e(csrf()) . '">'; }
function csrf_ok(): bool
{
    return isset($_POST['csrf']) && is_string($_POST['csrf']) && hash_equals($_SESSION['csrf'] ?? '', $_POST['csrf']);
}

/* ---------- Flash message ---------- */
function flash_set(string $type, string $msg): void { $_SESSION['flash'] = [$type, $msg]; }
function flash_get(): ?array
{
    $f = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $f;
}
function flash_html(): string
{
    $f = flash_get();
    if (!$f) return '';
    return '<div class="alert ' . ($f[0] === 'ok' ? 'success' : '') . '">' . e($f[1]) . '</div>';
}

/* ---------- Input helpers ---------- */
function post_str(string $key, int $max = 255): string
{
    $v = $_POST[$key] ?? '';
    return is_string($v) ? mb_substr(trim($v), 0, $max) : '';
}
function post_int(string $key): int { return (int)($_POST[$key] ?? 0); }
function get_int(string $key): int { return (int)($_GET[$key] ?? 0); }

/** Tanggal Y-m-d yang valid atau $default. */
function valid_date($v, string $default): string
{
    if (!is_string($v)) return $default;
    $d = DateTime::createFromFormat('Y-m-d', $v);
    return ($d && $d->format('Y-m-d') === $v) ? $v : $default;
}

function tgl(string $dt, bool $jam = true): string
{
    $t = strtotime($dt);
    return date($jam ? 'd M Y, H:i' : 'd M Y', $t ?: 0);
}

function stok_status(int $jumlah, int $min): string
{
    return $jumlah <= 0 ? 'habis' : ($jumlah <= $min ? 'menipis' : 'aman');
}

/** Cabang aktif untuk dropdown. */
function cabang_list(): array
{
    return db()->query('SELECT id_cabang, kode_cabang, nama_cabang FROM cabang WHERE status_aktif = 1 ORDER BY nama_cabang')->fetchAll();
}

/** Isi struk (dipakai halaman struk admin & kasir). */
function render_struk(array $t, array $items): void
{
    ?>
<div class="receipt card">
  <div class="receipt-brand">
    <div class="logo-medallion sm"><img src="<?= e(asset('img/logo-manis.jpg')) ?>" alt="Manis Perfumery"></div>
    <h3 class="serif-title">Manis Perfumery</h3>
    <small class="muted"><?= e($t['nama_cabang']) ?></small>
  </div>
  <p class="muted"><?= e($t['no_transaksi']) ?> · <?= e(tgl($t['tanggal_waktu'])) ?><br>Kasir: <?= e($t['nama_lengkap']) ?></p>
  <?php if (($t['status'] ?? 'selesai') === 'batal'): ?>
  <div class="alert"><b>TRANSAKSI DIBATALKAN</b><br><small><?= e(tgl((string)$t['dibatalkan_at'])) ?> · <?= e($t['alasan_batal'] ?? '') ?></small></div>
  <?php endif; ?>
  <table>
  <?php foreach ($items as $d): ?>
    <tr><td><?= e($d['nama_produk']) ?><br><small class="muted"><?= (int)$d['jumlah'] ?> × <?= rp($d['harga_satuan']) ?></small></td><td class="r"><?= rp($d['jumlah'] * $d['harga_satuan']) ?></td></tr>
  <?php endforeach; ?>
  </table>
  <div class="sum"><span>Total</span><b><?= rp($t['total_harga']) ?></b></div>
  <div class="sum"><span>Bayar (<?= e(strtoupper($t['metode_pembayaran'])) ?>)</span><span><?= rp($t['bayar']) ?></span></div>
  <div class="sum"><span>Kembalian</span><b><?= rp($t['bayar'] - $t['total_harga']) ?></b></div>
  <p class="receipt-thanks">Terima kasih telah berbelanja di <b>Manis Perfumery</b>!</p>
</div>
<?php
}

/** Ambil transaksi + item. $where tambahan harus memakai placeholder & $params. */
function fetch_struk(int $id, string $extraWhere = '', array $params = []): ?array
{
    $st = db()->prepare('SELECT t.*, u.nama_lengkap, c.nama_cabang FROM transaksi t
        JOIN users u ON u.id_user = t.id_user
        JOIN cabang c ON c.id_cabang = t.id_cabang
        WHERE t.id_transaksi = ? ' . $extraWhere);
    $st->execute(array_merge([$id], $params));
    $t = $st->fetch();
    if (!$t) return null;
    $ds = db()->prepare('SELECT d.*, p.nama_produk FROM detail_transaksi d JOIN produk p ON p.id_produk = d.id_produk WHERE d.id_transaksi = ?');
    $ds->execute([$id]);
    return [$t, $ds->fetchAll()];
}
