<?php
declare(strict_types=1);

function kasir_top(string $title, string $active): void
{
    $u = current_user();
    $nav = [
        'dashboard.php' => 'Dashboard',
        'stok.php'      => 'Stok Parfum',
        'transaksi.php' => 'Kasir',
        'riwayat.php'   => 'Riwayat',
    ];
    ?><!doctype html><html lang="id"><head><meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1"><title><?= e($title) ?> · <?= e(APP_NAME) ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@600;700&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= e(asset('css/kasir.css')) ?>"></head><body>
<header class="bar"><div class="bar-in">
  <a class="brand" href="dashboard.php">
    <span class="brand-frame"><img src="<?= e(asset('img/logo-manis.jpg')) ?>" alt="Logo Manis Perfumery"></span>
    <span class="brand-text"><b>MANIS</b><small>PERFUMERY</small></span>
  </a>
  <nav>
  <?php foreach ($nav as $href => $label): ?>
    <a href="<?= $href ?>"<?= $active === $href ? ' class="on"' : '' ?>><?= $label ?></a>
  <?php endforeach; ?>
  </nav>
  <div class="who">
    <span><b><?= e($u['nama']) ?></b><small><?= e($u['cabang']) ?></small></span>
    <a class="btn ghost-dark sm" href="<?= e(url('logout.php')) ?>">Keluar</a>
  </div>
</div></header><main class="wrap">
<?php
}

function kasir_bottom(): void
{
    echo '</main><footer class="foot"><div class="foot-in">&copy; ' . date('Y') . ' <b>' . e(APP_NAME) . '</b> · Sistem Informasi POS &amp; Inventaris</div></footer></body></html>';
}
