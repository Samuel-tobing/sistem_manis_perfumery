<?php
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/kasir_layout.php';
$u   = require_role('kasir');
$cab = (int)$u['id_cabang'];
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!csrf_ok()) throw new Exception('Sesi tidak valid, muat ulang halaman.');
        $items  = json_decode($_POST['items'] ?? '[]', true);
        $metode = $_POST['metode'] ?? 'tunai';
        if (!is_array($items) || !$items) throw new Exception('Keranjang masih kosong.');
        if (!in_array($metode, ['tunai', 'qris', 'ewallet', 'debit'], true)) throw new Exception('Metode pembayaran tidak valid.');

        // Urutkan berdasarkan id produk: semua kasir mengunci baris dalam urutan yang sama
        // sehingga dua transaksi bersamaan tidak saling menunggu (deadlock).
        usort($items, fn($x, $y) => (int)($x['id'] ?? 0) <=> (int)($y['id'] ?? 0));

        $pdo = db();
        $pdo->beginTransaction();
        $lines = []; $total = 0; $seen = [];
        foreach ($items as $it) {
            if (!is_array($it)) throw new Exception('Data item tidak valid.');
            $id  = (int)($it['id'] ?? 0);
            $qty = (int)($it['qty'] ?? 0);
            if ($id <= 0 || $qty <= 0 || $qty > 1000) throw new Exception('Data item tidak valid.');
            if (isset($seen[$id])) throw new Exception('Item duplikat di keranjang.');
            $seen[$id] = true;
            // Harga & stok selalu diambil dari database (bukan dari browser), stok cabang kasir sendiri.
            // FOR UPDATE mengunci baris sampai commit agar tidak ada penjualan ganda atas stok yang sama.
            $st = $pdo->prepare('SELECT p.nama_produk, p.harga_jual, COALESCE(s.jumlah,0) jumlah
                FROM produk p LEFT JOIN stok s ON s.id_produk = p.id_produk AND s.id_cabang = ?
                WHERE p.id_produk = ? AND p.status_aktif = 1 FOR UPDATE');
            $st->execute([$cab, $id]);
            $p = $st->fetch();
            if (!$p) throw new Exception('Produk tidak ditemukan.');
            if ($p['jumlah'] < $qty) throw new Exception("Stok {$p['nama_produk']} tidak cukup (sisa {$p['jumlah']}).");
            $lines[] = [$id, (int)$p['harga_jual'], $qty, (int)$p['jumlah']];
            $total  += $p['harga_jual'] * $qty;
        }
        $bayar = $metode === 'tunai' ? (int)($_POST['bayar'] ?? 0) : $total;
        if ($bayar < $total) throw new Exception('Uang bayar kurang dari total.');

        // Nomor transaksi dari penghitung atomik (bukan COUNT(*)+1), aman untuk akses bersamaan.
        $no = nomor_transaksi($pdo, $cab, (string)$u['kode_cabang']);

        $pdo->prepare('INSERT INTO transaksi (id_cabang,id_user,no_transaksi,tanggal_waktu,total_harga,metode_pembayaran,bayar) VALUES (?,?,?,?,?,?,?)')
            ->execute([$cab, $u['id'], $no, date('Y-m-d H:i:s'), $total, $metode, $bayar]);
        $tid = (int)$pdo->lastInsertId();
        $d = $pdo->prepare('INSERT INTO detail_transaksi (id_transaksi,id_produk,harga_satuan,jumlah) VALUES (?,?,?,?)');
        // Pengurangan stok dijaga "AND jumlah >= ?": bila entah mengapa stok tidak cukup, tidak ada baris
        // yang berubah dan transaksi dibatalkan (pagar kedua selain pemeriksaan di atas & CHECK di tabel).
        $s = $pdo->prepare('UPDATE stok SET jumlah = jumlah - ? WHERE id_produk = ? AND id_cabang = ? AND jumlah >= ?');
        foreach ($lines as [$id, $harga, $qty, $sebelum]) {
            $d->execute([$tid, $id, $harga, $qty]);
            $s->execute([$qty, $id, $cab, $qty]);
            if ($s->rowCount() !== 1) throw new Exception('Stok berubah saat diproses, silakan coba lagi.');
            stok_catat($pdo, $id, $cab, (int)$u['id'], 'penjualan', $sebelum, $sebelum - $qty, 'Penjualan ' . $no, $tid);
        }
        $pdo->commit();
        redirect('kasir/struk.php?baru=1&id=' . $tid);
    } catch (Throwable $ex) {
        if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
        $error = $ex instanceof PDOException ? 'Gagal menyimpan transaksi, coba lagi.' : $ex->getMessage();
    }
}

$produk = db()->prepare('SELECT p.id_produk id, p.kode_produk kode, p.nama_produk nama, p.jenis, p.satuan, p.harga_jual harga, COALESCE(s.jumlah,0) stok
    FROM produk p LEFT JOIN stok s ON s.id_produk = p.id_produk AND s.id_cabang = ? WHERE p.status_aktif = 1 ORDER BY p.jenis, p.nama_produk');
$produk->execute([$cab]);
$data  = $produk->fetchAll();
$jenis = array_values(array_unique(array_column($data, 'jenis')));

kasir_top('Kasir', 'transaksi.php');
?>
<div class="head">
  <div>
    <h1 class="serif-title">Kasir Manis Perfumery</h1>
    <p class="muted">Pilih varian parfum, atur jumlah pesanan, lalu selesaikan pembayaran.</p>
  </div>
</div>
<?php if ($error): ?><div class="alert"><?= e($error) ?></div><?php endif; ?>

<div class="pos">
  <section class="card">
    <div class="filters">
      <input id="cari" placeholder="Cari nama parfum atau kode…">
      <select id="jenis"><option value="">Semua jenis</option><?php foreach ($jenis as $j): ?><option><?= e($j) ?></option><?php endforeach; ?></select>
    </div>
    <div id="grid" class="grid"></div>
  </section>

  <form class="card cart" method="post" id="form">
    <h2>Keranjang Belanja</h2>
    <div id="cart" class="cart-list"></div>
    <div class="sum big"><span>Total</span><b id="total">Rp 0</b></div>
    <label>Metode pembayaran
      <select name="metode" id="metode"><option value="tunai">Tunai</option><option value="qris">QRIS</option><option value="ewallet">E-Wallet</option><option value="debit">Debit</option></select>
    </label>
    <label id="bayarWrap">Uang diterima<input type="number" name="bayar" id="bayar" min="0" step="500" placeholder="0"></label>
    <div class="sum"><span>Kembalian</span><b id="kembali">Rp 0</b></div>
    <?= csrf_field() ?><input type="hidden" name="items" id="items">
    <button class="btn block" id="submit" disabled>Simpan &amp; Cetak Struk</button>
  </form>
</div>

<script>
const PRODUK = <?= json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
const cart = {};
const $ = s => document.querySelector(s);
const rp = n => 'Rp ' + Number(n).toLocaleString('id-ID');
const esc = s => String(s).replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));

function renderGrid() {
  const q = $('#cari').value.toLowerCase(), j = $('#jenis').value;
  $('#grid').innerHTML = PRODUK.filter(p => (!j || p.jenis === j) && (p.nama + p.kode).toLowerCase().includes(q)).map(p => `
    <button type="button" class="item" data-id="${p.id}" ${p.stok <= 0 ? 'disabled' : ''}>
      <small>${esc(p.jenis)}</small><b>${esc(p.nama)}</b>
      <span>${rp(p.harga)}</span><em class="${p.stok <= 0 ? 'bad' : ''}">${p.stok <= 0 ? 'Stok habis' : 'Stok ' + p.stok}</em>
    </button>`).join('') || '<p class="empty">Produk tidak ditemukan.</p>';
}
function renderCart() {
  let total = 0;
  const ids = Object.keys(cart);
  $('#cart').innerHTML = ids.map(id => {
    const p = PRODUK.find(x => x.id == id), q = cart[id]; total += p.harga * q;
    return `<div class="line"><div><b>${esc(p.nama)}</b><small>${rp(p.harga)}</small></div>
      <div class="qty"><button type="button" data-d="-1" data-id="${id}">−</button><span>${q}</span><button type="button" data-d="1" data-id="${id}">+</button></div>
      <div class="r">${rp(p.harga * q)}</div></div>`;
  }).join('') || '<p class="empty">Belum ada item dipilih.</p>';
  $('#total').textContent = rp(total);
  const tunai = $('#metode').value === 'tunai';
  $('#bayarWrap').style.display = tunai ? '' : 'none';
  const bayar = tunai ? Number($('#bayar').value || 0) : total;
  $('#kembali').textContent = rp(Math.max(0, bayar - total));
  $('#submit').disabled = !ids.length || bayar < total;
  $('#items').value = JSON.stringify(ids.map(id => ({id: +id, qty: cart[id]})));
}
function change(id, d) {
  const p = PRODUK.find(x => x.id == id), n = (cart[id] || 0) + d;
  if (n <= 0) delete cart[id]; else if (n <= p.stok) cart[id] = n;
  renderCart();
}
$('#grid').addEventListener('click', e => { const b = e.target.closest('.item'); if (b) change(b.dataset.id, 1); });
$('#cart').addEventListener('click', e => { const b = e.target.closest('[data-d]'); if (b) change(b.dataset.id, +b.dataset.d); });
['input', 'change'].forEach(ev => { $('#cari').addEventListener(ev, renderGrid); $('#jenis').addEventListener(ev, renderGrid); });
$('#bayar').addEventListener('input', renderCart);
$('#metode').addEventListener('change', renderCart);
renderGrid(); renderCart();
</script>
<?php kasir_bottom();
