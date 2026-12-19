<?php
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/kasir_layout.php';
$u = require_role('kasir');

$dari   = valid_date($_GET['dari']   ?? '', date('Y-m-d', strtotime('-6 days')));
$sampai = valid_date($_GET['sampai'] ?? '', date('Y-m-d'));
if ($dari > $sampai) [$dari, $sampai] = [$sampai, $dari];

// Hanya transaksi milik kasir yang login (id_user dari sesi, bukan dari input).
$st = db()->prepare('SELECT * FROM transaksi
    WHERE id_user = ? AND tanggal_waktu >= ? AND tanggal_waktu < ?
    ORDER BY tanggal_waktu DESC, id_transaksi DESC LIMIT 300');
$st->execute([$u['id'], "$dari 00:00:00", date('Y-m-d 00:00:00', strtotime("$sampai +1 day"))]);
$rows = $st->fetchAll();
$selesai = array_filter($rows, fn($r) => $r['status'] === 'selesai');   // transaksi batal tidak dihitung
$total = array_sum(array_column($selesai, 'total_harga'));

kasir_top('Riwayat Transaksi', 'riwayat.php');
?>
<div class="head">
  <div><h1 class="serif-title">Riwayat transaksi saya</h1><p class="muted"><?= count($selesai) ?> transaksi · total <?= rp($total) ?></p></div>
</div>
<section class="card">
  <form class="filters" method="get">
    <label style="margin:0">Dari<input type="date" name="dari" value="<?= e($dari) ?>"></label>
    <label style="margin:0">Sampai<input type="date" name="sampai" value="<?= e($sampai) ?>"></label>
    <button class="btn" style="align-self:flex-end">Tampilkan</button>
  </form>
  <div class="tbl"><table>
    <thead><tr><th>No. transaksi</th><th>Waktu</th><th>Metode</th><th class="r">Total</th><th class="r">Struk</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
      <tr>
        <td><code><?= e($r['no_transaksi']) ?></code><?php if ($r['status'] === 'batal'): ?> <span class="pill habis">Batal</span><?php endif; ?></td>
        <td><?= e(tgl($r['tanggal_waktu'])) ?></td>
        <td><?= e(strtoupper($r['metode_pembayaran'])) ?></td>
        <td class="r"><b<?= $r['status'] === 'batal' ? ' style="text-decoration:line-through;opacity:.6"' : '' ?>><?= rp($r['total_harga']) ?></b></td>
        <td class="r"><a class="btn ghost sm" href="struk.php?id=<?= (int)$r['id_transaksi'] ?>">Lihat / cetak</a></td>
      </tr>
    <?php endforeach; if (!$rows): ?><tr><td colspan="5" class="empty">Tidak ada transaksi pada rentang tanggal ini.</td></tr><?php endif; ?>
    </tbody>
  </table></div>
</section>
<?php kasir_bottom();
