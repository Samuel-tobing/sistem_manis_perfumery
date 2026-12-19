<?php
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/kasir_layout.php';
$u   = require_role('kasir');
$cab = (int)$u['id_cabang'];
$q = trim((string)($_GET['q'] ?? ''));
$f = $_GET['f'] ?? '';

$st = db()->prepare('SELECT p.*, COALESCE(s.jumlah,0) AS jumlah, COALESCE(s.stok_minimum,5) AS minimum
    FROM produk p LEFT JOIN stok s ON s.id_produk = p.id_produk AND s.id_cabang = ?
    WHERE p.status_aktif = 1 AND (p.nama_produk LIKE ? OR p.kode_produk LIKE ? OR p.jenis LIKE ?)
    ORDER BY p.jenis, p.nama_produk');
$like = '%' . addcslashes($q, '%_\\') . '%';
$st->execute([$cab, $like, $like, $like]);
$rows = $st->fetchAll();

$all = db()->prepare('SELECT COALESCE(s.jumlah,0) j, COALESCE(s.stok_minimum,5) m FROM produk p
    LEFT JOIN stok s ON s.id_produk=p.id_produk AND s.id_cabang=? WHERE p.status_aktif=1');
$all->execute([$cab]);
$tot = ['aman' => 0, 'menipis' => 0, 'habis' => 0];
foreach ($all->fetchAll() as $r) $tot[stok_status((int)$r['j'], (int)$r['m'])]++;

$today = db()->prepare('SELECT COUNT(*) n, COALESCE(SUM(total_harga),0) t FROM transaksi WHERE id_cabang=? AND tanggal_waktu >= ? AND tanggal_waktu < ?');
$today->execute([$cab, date('Y-m-d 00:00:00'), date('Y-m-d 00:00:00', strtotime('+1 day'))]);
$td = $today->fetch();

if (in_array($f, ['aman', 'menipis', 'habis'], true)) {
    $rows = array_filter($rows, fn($r) => stok_status((int)$r['jumlah'], (int)$r['minimum']) === $f);
}

kasir_top('Manajemen Stok Parfum', 'stok.php');
?>
<div class="head">
  <div>
    <h1 class="serif-title">Manajemen Stok Parfum</h1>
    <p class="muted"><?= e($u['cabang']) ?> · <?= date('d M Y') ?></p>
  </div>
  <div class="head-actions">
    <a class="btn" href="transaksi.php">Buka Kasir &rarr;</a>
  </div>
</div>

<section class="stats">
  <div class="card"><small>Penjualan Hari Ini</small><strong class="gold-text"><?= rp($td['t']) ?></strong></div>
  <div class="card"><small>Transaksi Hari Ini</small><strong><?= (int)$td['n'] ?></strong></div>
  <div class="card"><small>Stok Aman</small><strong class="ok-text"><?= $tot['aman'] ?></strong></div>
  <div class="card"><small>Stok Menipis</small><strong class="warn"><?= $tot['menipis'] ?></strong></div>
  <div class="card"><small>Stok Habis</small><strong class="bad"><?= $tot['habis'] ?></strong></div>
</section>

<section class="card">
  <form class="filters" method="get">
    <input name="q" value="<?= e($q) ?>" placeholder="Cari nama, kode, atau jenis parfum…">
    <select name="f" onchange="this.form.submit()">
      <option value="">Semua status stok</option>
      <?php foreach (['aman' => 'Aman', 'menipis' => 'Menipis', 'habis' => 'Habis'] as $k => $v): ?>
        <option value="<?= $k ?>" <?= $f === $k ? 'selected' : '' ?>><?= $v ?></option>
      <?php endforeach; ?>
    </select>
    <button class="btn">Cari</button>
    <?php if ($q !== '' || $f !== ''): ?><a class="btn ghost" href="stok.php">Reset</a><?php endif; ?>
  </form>
  <div class="tbl"><table>
    <thead>
      <tr><th>Kode</th><th>Produk</th><th>Jenis</th><th class="r">Harga</th><th class="r">Stok</th><th>Status</th></tr>
    </thead>
    <tbody>
    <?php foreach ($rows as $r): $s = stok_status((int)$r['jumlah'], (int)$r['minimum']); ?>
      <tr>
        <td class="muted"><code><?= e($r['kode_produk']) ?></code></td>
        <td><b><?= e($r['nama_produk']) ?></b></td>
        <td><?= e($r['jenis']) ?></td>
        <td class="r"><?= rp($r['harga_jual']) ?></td>
        <td class="r"><b><?= (int)$r['jumlah'] ?></b> <small class="muted"><?= e($r['satuan']) ?></small></td>
        <td><span class="pill <?= $s ?>"><?= ucfirst($s) ?></span></td>
      </tr>
    <?php endforeach; if (!$rows): ?><tr><td colspan="6" class="empty">Produk parfum tidak ditemukan.</td></tr><?php endif; ?>
    </tbody>
  </table></div>
</section>
<?php kasir_bottom();
