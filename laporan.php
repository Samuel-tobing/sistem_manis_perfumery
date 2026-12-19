<?php
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/admin_layout.php';
require_role('admin');
$pdo = db();

$dari   = valid_date($_GET['dari']   ?? '', date('Y-m-01'));
$sampai = valid_date($_GET['sampai'] ?? '', date('Y-m-d'));
if ($dari > $sampai) [$dari, $sampai] = [$sampai, $dari];
$cab   = get_int('cab');     // 0 = semua cabang
$kasir = get_int('kasir');   // 0 = semua kasir

// Klausa WHERE dibangun dari potongan tetap; semua nilai lewat placeholder.
$where  = 't.tanggal_waktu >= ? AND t.tanggal_waktu < ?';
$params = ["$dari 00:00:00", date('Y-m-d 00:00:00', strtotime("$sampai +1 day"))];
if ($cab)   { $where .= ' AND t.id_cabang = ?'; $params[] = $cab; }
if ($kasir) { $where .= ' AND t.id_user = ?';   $params[] = $kasir; }

$q = function (string $sql) use ($pdo, $where, $params): array {
    // {WHERE} = hanya transaksi selesai (untuk angka & agregasi); {WHERE_ALL} = termasuk yang dibatalkan.
    $st = $pdo->prepare(str_replace(['{WHERE_ALL}', '{WHERE}'], [$where, $where . " AND t.status = 'selesai'"], $sql));
    $st->execute($params);
    return $st->fetchAll();
};

// ---- Ekspor CSV ----
if (($_GET['export'] ?? '') === 'csv') {
    $rows = $q('SELECT t.no_transaksi, t.tanggal_waktu, c.nama_cabang, u.nama_lengkap, t.metode_pembayaran, t.total_harga, t.bayar, t.status
        FROM transaksi t JOIN cabang c ON c.id_cabang = t.id_cabang JOIN users u ON u.id_user = t.id_user
        WHERE {WHERE_ALL} ORDER BY t.tanggal_waktu');
    header('Content-Type: text/csv; charset=utf-8');
    header("Content-Disposition: attachment; filename=laporan-penjualan_{$dari}_{$sampai}.csv");
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['No transaksi', 'Waktu', 'Cabang', 'Kasir', 'Metode', 'Total', 'Bayar', 'Status']);
    foreach ($rows as $r) {
        // Cegah formula injection di Excel.
        $r = array_map(fn($v) => (is_string($v) && preg_match('/^[=+\-@]/', $v)) ? "'" . $v : $v, array_values($r));
        fputcsv($out, $r);
    }
    exit;
}

$ring  = $q('SELECT COUNT(*) n, COALESCE(SUM(t.total_harga),0) total FROM transaksi t WHERE {WHERE}')[0];
$item  = (int)$q('SELECT COALESCE(SUM(d.jumlah),0) j FROM detail_transaksi d JOIN transaksi t ON t.id_transaksi = d.id_transaksi WHERE {WHERE}')[0]['j'];
$rata  = $ring['n'] ? (int)round($ring['total'] / $ring['n']) : 0;

$perHari   = $q('SELECT DATE(t.tanggal_waktu) d, COUNT(*) n, SUM(t.total_harga) total FROM transaksi t WHERE {WHERE} GROUP BY DATE(t.tanggal_waktu) ORDER BY d DESC');
$perMetode = $q('SELECT t.metode_pembayaran m, COUNT(*) n, SUM(t.total_harga) total FROM transaksi t WHERE {WHERE} GROUP BY t.metode_pembayaran ORDER BY total DESC');
$topProduk = $q('SELECT p.nama_produk, SUM(d.jumlah) qty, SUM(d.jumlah * d.harga_satuan) total
    FROM detail_transaksi d JOIN transaksi t ON t.id_transaksi = d.id_transaksi JOIN produk p ON p.id_produk = d.id_produk
    WHERE {WHERE} GROUP BY p.id_produk, p.nama_produk ORDER BY qty DESC, total DESC LIMIT 8');
$perKasir  = $q('SELECT u.nama_lengkap, COUNT(*) n, SUM(t.total_harga) total FROM transaksi t JOIN users u ON u.id_user = t.id_user
    WHERE {WHERE} GROUP BY u.id_user, u.nama_lengkap ORDER BY total DESC');
$daftar    = $q('SELECT t.id_transaksi, t.no_transaksi, t.tanggal_waktu, t.metode_pembayaran, t.total_harga, t.status, c.nama_cabang, u.nama_lengkap
    FROM transaksi t JOIN cabang c ON c.id_cabang = t.id_cabang JOIN users u ON u.id_user = t.id_user
    WHERE {WHERE_ALL} ORDER BY t.tanggal_waktu DESC, t.id_transaksi DESC LIMIT 200');

$cabangs = cabang_list();
$kasirs  = $pdo->query("SELECT id_user, nama_lengkap FROM users WHERE role = 'kasir' ORDER BY nama_lengkap")->fetchAll();
$qs = http_build_query(['dari' => $dari, 'sampai' => $sampai, 'cab' => $cab, 'kasir' => $kasir]);

admin_top('Laporan penjualan', 'laporan.php');
?>
<div class="page-head">
  <div><h1>Laporan penjualan</h1><p class="muted"><?= e(tgl($dari, false)) ?> – <?= e(tgl($sampai, false)) ?></p></div>
  <div class="row"><a class="btn line" href="laporan.php?<?= e($qs) ?>&export=csv">Unduh CSV</a><button class="btn" onclick="print()">Cetak</button></div>
</div>

<section class="card">
  <form class="filters" method="get" style="margin:0">
    <label>Dari<input type="date" name="dari" value="<?= e($dari) ?>"></label>
    <label>Sampai<input type="date" name="sampai" value="<?= e($sampai) ?>"></label>
    <label>Cabang<select name="cab"><option value="0">Semua cabang</option><?php foreach ($cabangs as $c): ?><option value="<?= (int)$c['id_cabang'] ?>" <?= $cab === (int)$c['id_cabang'] ? 'selected' : '' ?>><?= e($c['nama_cabang']) ?></option><?php endforeach; ?></select></label>
    <label>Kasir<select name="kasir"><option value="0">Semua kasir</option><?php foreach ($kasirs as $k): ?><option value="<?= (int)$k['id_user'] ?>" <?= $kasir === (int)$k['id_user'] ? 'selected' : '' ?>><?= e($k['nama_lengkap']) ?></option><?php endforeach; ?></select></label>
    <button class="btn">Tampilkan</button>
  </form>
</section>

<section class="grid-4" style="margin-top:1.25rem">
  <div class="card stat"><span class="label">Total penjualan</span><strong><?= rp($ring['total']) ?></strong></div>
  <div class="card stat"><span class="label">Jumlah transaksi</span><strong><?= (int)$ring['n'] ?></strong></div>
  <div class="card stat"><span class="label">Item terjual</span><strong><?= $item ?></strong></div>
  <div class="card stat"><span class="label">Rata-rata per transaksi</span><strong><?= rp($rata) ?></strong></div>
</section>

<section class="split even">
  <div class="card">
    <div class="card-head"><h2>Produk terlaris</h2></div>
    <div class="tbl"><table>
      <thead><tr><th>Produk</th><th class="r">Terjual</th><th class="r">Pendapatan</th></tr></thead>
      <tbody>
      <?php foreach ($topProduk as $r): ?><tr><td><b><?= e($r['nama_produk']) ?></b></td><td class="r"><?= (int)$r['qty'] ?></td><td class="r"><?= rp($r['total']) ?></td></tr>
      <?php endforeach; if (!$topProduk): ?><tr><td colspan="3" class="empty">Tidak ada data.</td></tr><?php endif; ?>
      </tbody>
    </table></div>
  </div>
  <div class="card">
    <div class="card-head"><h2>Per kasir &amp; metode bayar</h2></div>
    <div class="tbl"><table>
      <thead><tr><th>Kasir</th><th class="r">Transaksi</th><th class="r">Total</th></tr></thead>
      <tbody>
      <?php foreach ($perKasir as $r): ?><tr><td><b><?= e($r['nama_lengkap']) ?></b></td><td class="r"><?= (int)$r['n'] ?></td><td class="r"><?= rp($r['total']) ?></td></tr>
      <?php endforeach; if (!$perKasir): ?><tr><td colspan="3" class="empty">Tidak ada data.</td></tr><?php endif; ?>
      </tbody>
    </table></div>
    <div class="tbl" style="margin-top:1rem"><table>
      <thead><tr><th>Metode</th><th class="r">Transaksi</th><th class="r">Total</th></tr></thead>
      <tbody>
      <?php foreach ($perMetode as $r): ?><tr><td><?= e(strtoupper($r['m'])) ?></td><td class="r"><?= (int)$r['n'] ?></td><td class="r"><?= rp($r['total']) ?></td></tr>
      <?php endforeach; if (!$perMetode): ?><tr><td colspan="3" class="empty">Tidak ada data.</td></tr><?php endif; ?>
      </tbody>
    </table></div>
  </div>
</section>

<section class="card">
  <div class="card-head"><h2>Rekap harian</h2></div>
  <div class="tbl"><table>
    <thead><tr><th>Tanggal</th><th class="r">Transaksi</th><th class="r">Total</th></tr></thead>
    <tbody>
    <?php foreach ($perHari as $r): ?><tr><td><?= e(tgl($r['d'], false)) ?></td><td class="r"><?= (int)$r['n'] ?></td><td class="r"><b><?= rp($r['total']) ?></b></td></tr>
    <?php endforeach; if (!$perHari): ?><tr><td colspan="3" class="empty">Tidak ada transaksi pada rentang ini.</td></tr><?php endif; ?>
    </tbody>
  </table></div>
</section>

<section class="card">
  <div class="card-head"><h2>Daftar transaksi</h2><small><?= count($daftar) === 200 ? '200 terbaru · unduh CSV untuk semuanya' : count($daftar) . ' transaksi' ?></small></div>
  <div class="tbl"><table>
    <thead><tr><th>No. transaksi</th><th>Waktu</th><th>Cabang</th><th>Kasir</th><th>Metode</th><th class="r">Total</th><th class="r">Struk</th></tr></thead>
    <tbody>
    <?php foreach ($daftar as $r): ?>
      <tr>
        <td><code><?= e($r['no_transaksi']) ?></code><?php if ($r['status'] === 'batal'): ?> <span class="pill habis">Batal</span><?php endif; ?></td><td class="nowrap"><?= e(tgl($r['tanggal_waktu'])) ?></td>
        <td><?= e($r['nama_cabang']) ?></td><td><?= e($r['nama_lengkap']) ?></td><td><?= e(strtoupper($r['metode_pembayaran'])) ?></td>
        <td class="r"><b<?= $r['status'] === 'batal' ? ' style="text-decoration:line-through;opacity:.6"' : '' ?>><?= rp($r['total_harga']) ?></b></td>
        <td class="r"><a class="btn ghost sm" href="struk.php?id=<?= (int)$r['id_transaksi'] ?>">Lihat</a></td>
      </tr>
    <?php endforeach; if (!$daftar): ?><tr><td colspan="7" class="empty">Tidak ada transaksi.</td></tr><?php endif; ?>
    </tbody>
  </table></div>
</section>
<?php admin_bottom();
