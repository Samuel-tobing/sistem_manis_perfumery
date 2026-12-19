<?php
declare(strict_types=1);

function admin_icon(string $name): string
{
    $paths = [
        'home'   => '<path d="M3 10.5 12 3l9 7.5V20a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1z"/>',
        'box'    => '<path d="M21 16V8l-9-5-9 5v8l9 5z"/><path d="M3.3 7.6 12 12.5l8.7-4.9M12 22V12.5"/>',
        'users'  => '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c.6-3.4 3.2-5.5 6.5-5.5s5.9 2.1 6.5 5.5"/><path d="M16 4.6a3.5 3.5 0 0 1 0 6.8M18.5 14.9c1.6.7 2.7 2.2 3 4.1"/>',
        'chart'  => '<path d="M4 20V10M10 20V4M16 20v-7M22 20H2"/>',
        'logout' => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9"/>',
        'menu'   => '<path d="M4 6h16M4 12h16M4 18h16"/>',
    ];
    return '<svg class="ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . ($paths[$name] ?? '') . '</svg>';
}

function admin_top(string $title, string $active): void
{
    $u = current_user();
    $groups = [
        ['', [['dashboard.php', 'Dashboard', 'home']]],
        ['Data master', [['produk.php', 'Produk & stok', 'box'], ['stok.php', 'Mutasi stok', 'box'], ['users.php', 'Pengguna & kasir', 'users']]],
        ['Laporan', [['laporan.php', 'Laporan penjualan', 'chart']]],
    ];
    $initial = mb_strtoupper(mb_substr($u['nama'], 0, 1));
    ?><!doctype html><html lang="id"><head><meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1"><title><?= e($title) ?> · Admin · <?= e(APP_NAME) ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@600;700&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= e(asset('css/admin.css')) ?>"></head>
<body>
<input type="checkbox" id="navtoggle" class="navtoggle" aria-label="Buka menu">
<aside class="side">
  <a class="side-brand" href="dashboard.php">
    <span class="side-logo"><img src="<?= e(asset('img/logo-manis.jpg')) ?>" alt="Logo Manis Perfumery"></span>
    <span class="side-name">Manis<small>Perfumery</small></span>
  </a>
  <nav class="side-nav">
  <?php foreach ($groups as [$label, $items]): ?>
    <?php if ($label !== ''): ?><div class="side-group"><?= e($label) ?></div><?php endif; ?>
    <?php foreach ($items as [$href, $text, $icon]): ?>
      <a href="<?= $href ?>"<?= $active === $href ? ' class="on"' : '' ?>><?= admin_icon($icon) ?><span><?= e($text) ?></span></a>
    <?php endforeach; ?>
  <?php endforeach; ?>
  </nav>
  <a class="side-out" href="<?= e(url('logout.php')) ?>"><?= admin_icon('logout') ?><span>Keluar</span></a>
</aside>
<label for="navtoggle" class="scrim"></label>

<div class="main">
  <header class="topbar">
    <label for="navtoggle" class="burger"><?= admin_icon('menu') ?></label>
    <div class="topbar-title"><b><?= e($title) ?></b><small><?= e(date('l, d F Y')) ?></small></div>
    <div class="topbar-user">
      <span class="avatar"><?= e($initial) ?></span>
      <span class="who"><b><?= e($u['nama']) ?></b><small>Admin · <?= e($u['username']) ?></small></span>
    </div>
  </header>
  <main class="content">
<?php
}

function admin_bottom(): void
{
    echo '</main></div></body></html>';
}
