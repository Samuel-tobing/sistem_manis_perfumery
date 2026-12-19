<?php
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/kasir_layout.php';
$u = require_role('kasir');

// Kasir hanya boleh melihat struk miliknya sendiri.
$data = fetch_struk(get_int('id'), 'AND t.id_user = ?', [$u['id']]);
if (!$data) { http_response_code(404); }

kasir_top('Struk', 'riwayat.php');
if (!$data): ?>
  <div class="card"><p class="empty">Struk tidak ditemukan atau bukan transaksi Anda.</p><div class="actions"><a class="btn" href="riwayat.php">Kembali ke riwayat</a></div></div>
<?php else: [$t, $items] = $data; ?>
  <?php if (isset($_GET['baru'])): ?>
  <div style="text-align:center;margin-top:1.5rem"><div class="ok">✓</div><h2>Transaksi Berhasil</h2></div>
  <?php endif; ?>
  <?php render_struk($t, $items); ?>
  <div class="actions" style="max-width:430px;margin:0 auto">
    <button class="btn ghost" onclick="print()">Cetak Struk</button>
    <a class="btn" href="transaksi.php">Transaksi Baru</a>
  </div>
<?php endif;
kasir_bottom();
