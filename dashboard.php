<?php
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/kasir_layout.php';
$u   = require_role('kasir');
$cab = (int)$u['id_cabang'];

$all = db()->prepare('SELECT p.id_produk, COALESCE(s.jumlah,0) j, COALESCE(s.stok_minimum,0) m FROM produk p
    LEFT JOIN stok s ON s.id_produk=p.id_produk AND s.id_cabang=? WHERE p.status_aktif=1');
$all->execute([$cab]);
$produkList = $all->fetchAll();
$totalProduk = count($produkList);
$perluRestok = 0;
foreach ($produkList as $r) { if ($r['j'] <= $r['m']) $perluRestok++; }

$today = db()->prepare('SELECT COUNT(*) n, COALESCE(SUM(total_harga),0) t FROM transaksi WHERE status = \'selesai\' AND id_cabang=? AND tanggal_waktu >= ? AND tanggal_waktu < ?');
$today->execute([$cab, date('Y-m-d 00:00:00'), date('Y-m-d 00:00:00', strtotime('+1 day'))]);
$td = $today->fetch();

kasir_top('Dashboard', 'dashboard.php');
?>
<section class="hero-welcome">
  <div class="hero-ornament"></div>
  <div class="hero-content">
    <div class="hero-logo-box">
      <img src="<?= e(asset('img/logo-manis.jpg')) ?>" alt="Logo Resmi Manis Perfumery">
    </div>
    <div class="hero-badge"><?= e($u['cabang']) ?> · <?= date('d M Y') ?></div>
    <h1 class="hero-title">Selamat Datang di Sistem Informasi POS &amp; Inventaris<br><span>Manis Perfumery</span></h1>
    <p class="hero-sub">Halo, <b><?= e($u['nama']) ?></b>! Cek ketersediaan aroma eksklusif dan layani transaksi pelanggan dengan cepat, rapi, dan akurat.</p>

    <div class="action-grid">
      <a href="stok.php" class="action-card">
        <div class="action-icon">
          <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/><polyline points="3.27 6.96 12 12.01 20.73 6.96"/><line x1="12" y1="22.08" x2="12" y2="12"/></svg>
        </div>
        <div class="action-body">
          <h3>Stok Parfum</h3>
          <p>Pantau jumlah persediaan dan cek status stok menipis di cabang Anda.</p>
          <span class="action-cta">Buka Daftar Stok &rarr;</span>
        </div>
      </a>

      <a href="transaksi.php" class="action-card primary-action">
        <div class="action-icon">
          <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="3" width="20" height="14" rx="2" ry="2"/><line x1="8" y1="21" x2="16" y2="21"/><line x1="12" y1="17" x2="12" y2="21"/><path d="M6 8h.01M10 8h8M6 12h4M14 12h4"/></svg>
        </div>
        <div class="action-body">
          <h3>Kasir / Transaksi</h3>
          <p>Input penjualan parfum, hitung pembayaran otomatis, dan cetak struk transaksi pelanggan.</p>
          <span class="action-cta">Mulai Transaksi Kasir &rarr;</span>
        </div>
      </a>
    </div>
  </div>
</section>

<section class="mini-summary">
  <div class="summary-card"><small>Total Varian Aktif</small><strong><?= $totalProduk ?> <span class="unit">Produk</span></strong></div>
  <div class="summary-card"><small>Perlu Restok (Menipis / Habis)</small><strong class="<?= $perluRestok > 0 ? 'warn' : '' ?>"><?= $perluRestok ?> <span class="unit">Item</span></strong></div>
  <div class="summary-card"><small>Transaksi Hari Ini</small><strong><?= (int)$td['n'] ?> <span class="unit">Struk</span></strong></div>
  <div class="summary-card"><small>Omzet Hari Ini</small><strong class="gold-text"><?= rp($td['t']) ?></strong></div>
</section>
<?php kasir_bottom();
