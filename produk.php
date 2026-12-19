<?php
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/admin_layout.php';
$adm = require_role('admin');
$pdo = db();
$err = '';

// ---- Cabang yang sedang dikelola (divalidasi terhadap daftar cabang aktif) ----
$cabangs = cabang_list();
$cabIds  = array_map('intval', array_column($cabangs, 'id_cabang'));
$cab     = (int)($_POST['cab'] ?? $_GET['cab'] ?? 0);
if (!in_array($cab, $cabIds, true)) $cab = $cabIds[0] ?? 0;
$cabNama = '';
foreach ($cabangs as $c) if ((int)$c['id_cabang'] === $cab) $cabNama = $c['nama_cabang'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!csrf_ok()) throw new Exception('Sesi tidak valid, silakan muat ulang halaman.');
        if (!$cab) throw new Exception('Belum ada cabang aktif.');
        $act = post_str('act', 20);

        if ($act === 'tambah' || $act === 'edit') {
            $id     = post_int('id_produk');
            $kode   = strtoupper(post_str('kode_produk', 20));
            $nama   = post_str('nama_produk', 100);
            $jenis  = post_str('jenis', 50);
            $satuan = post_str('satuan', 20) ?: 'botol';
            $harga  = post_int('harga_jual');
            $jumlah = max(0, post_int('jumlah'));
            $min    = max(0, post_int('stok_minimum'));

            if (!preg_match('/^[A-Z0-9_-]{2,20}$/', $kode)) throw new Exception('Kode produk 2–20 karakter: huruf, angka, strip.');
            if ($nama === '' || $jenis === '') throw new Exception('Nama dan jenis produk wajib diisi.');
            if ($harga < 500 || $harga > 100000000) throw new Exception('Harga jual tidak valid (minimal Rp 500).');
            if ($jumlah > 1000000 || $min > 1000000) throw new Exception('Jumlah stok terlalu besar.');

            $pdo->beginTransaction();
            if ($act === 'tambah') {
                $pdo->prepare('INSERT INTO produk (kode_produk,nama_produk,jenis,satuan,harga_jual,status_aktif) VALUES (?,?,?,?,?,1)')
                    ->execute([$kode, $nama, $jenis, $satuan, $harga]);
                $newId = (int)$pdo->lastInsertId();
                // Baris stok untuk semua cabang aktif; stok awal hanya di cabang yang sedang dipilih.
                $ins = $pdo->prepare('INSERT INTO stok (id_produk,id_cabang,jumlah,stok_minimum) VALUES (?,?,?,?)');
                foreach ($cabIds as $cid) $ins->execute([$newId, $cid, $cid === $cab ? $jumlah : 0, $min]);
                if ($jumlah > 0) stok_catat($pdo, $newId, $cab, (int)$adm['id'], 'awal', 0, $jumlah, 'Stok awal produk baru');
                $m = 'Produk baru ditambahkan.';
            } else {
                if ($id <= 0) throw new Exception('Produk tidak valid.');
                $pdo->prepare('UPDATE produk SET kode_produk=?, nama_produk=?, jenis=?, satuan=?, harga_jual=? WHERE id_produk=?')
                    ->execute([$kode, $nama, $jenis, $satuan, $harga, $id]);
                $sebelum = stok_jumlah_kunci($pdo, $id, $cab);   // kunci baris, simpan nilai lama untuk riwayat
                $pdo->prepare('INSERT INTO stok (id_produk,id_cabang,jumlah,stok_minimum) VALUES (?,?,?,?)
                    ON DUPLICATE KEY UPDATE jumlah=VALUES(jumlah), stok_minimum=VALUES(stok_minimum)')
                    ->execute([$id, $cab, $jumlah, $min]);
                stok_catat($pdo, $id, $cab, (int)$adm['id'], 'penyesuaian', $sebelum, $jumlah, 'Koreksi stok lewat edit produk');
                $m = "Produk dan stok $cabNama diperbarui.";
            }
            $pdo->commit();
            flash_set('ok', $m);
            redirect('admin/produk.php?cab=' . $cab);
        }

        if ($act === 'hapus') {
            $id = post_int('id_produk');
            if ($id <= 0) throw new Exception('Produk tidak valid.');
            // Soft delete: riwayat transaksi lama tetap utuh.
            $pdo->prepare('UPDATE produk SET status_aktif = 0 WHERE id_produk = ?')->execute([$id]);
            flash_set('ok', 'Produk dihapus dari daftar aktif.');
            redirect('admin/produk.php?cab=' . $cab);
        }
        throw new Exception('Aksi tidak dikenali.');
    } catch (PDOException $pe) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $err = $pe->getCode() === '23000' ? 'Kode produk sudah digunakan, gunakan kode lain.' : 'Terjadi kesalahan database.';
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $err = $ex->getMessage();
    }
}

$q = trim((string)($_GET['q'] ?? ''));
$fs = $_GET['f'] ?? '';
$like = '%' . addcslashes($q, '%_\\') . '%';
$st = $pdo->prepare('SELECT p.*, COALESCE(s.jumlah,0) jumlah, COALESCE(s.stok_minimum,5) minimum
    FROM produk p LEFT JOIN stok s ON s.id_produk = p.id_produk AND s.id_cabang = ?
    WHERE p.status_aktif = 1 AND (p.nama_produk LIKE ? OR p.kode_produk LIKE ? OR p.jenis LIKE ?)
    ORDER BY p.jenis, p.nama_produk');
$st->execute([$cab, $like, $like, $like]);
$rows = $st->fetchAll();

// Hitung ringkasan status dari seluruh produk aktif di cabang ini.
$st = $pdo->prepare('SELECT COALESCE(s.jumlah,0) j, COALESCE(s.stok_minimum,5) m FROM produk p
    LEFT JOIN stok s ON s.id_produk = p.id_produk AND s.id_cabang = ? WHERE p.status_aktif = 1');
$st->execute([$cab]);
$tot = ['aman' => 0, 'menipis' => 0, 'habis' => 0];
foreach ($st->fetchAll() as $r) $tot[stok_status((int)$r['j'], (int)$r['m'])]++;

if (in_array($fs, ['aman', 'menipis', 'habis'], true)) {
    $rows = array_filter($rows, fn($r) => stok_status((int)$r['jumlah'], (int)$r['minimum']) === $fs);
}

$edit = null;
if (isset($_GET['edit'])) {
    $st = $pdo->prepare('SELECT p.*, COALESCE(s.jumlah,0) jumlah, COALESCE(s.stok_minimum,5) minimum
        FROM produk p LEFT JOIN stok s ON s.id_produk = p.id_produk AND s.id_cabang = ? WHERE p.id_produk = ? AND p.status_aktif = 1');
    $st->execute([$cab, get_int('edit')]);
    $edit = $st->fetch() ?: null;
}
$showForm = $edit || isset($_GET['baru']) || ($err && $_SERVER['REQUEST_METHOD'] === 'POST');
if ($err && $_SERVER['REQUEST_METHOD'] === 'POST') {
    // Pertahankan isian saat gagal simpan.
    $edit = ['id_produk' => post_int('id_produk'), 'kode_produk' => post_str('kode_produk', 20), 'nama_produk' => post_str('nama_produk', 100),
             'jenis' => post_str('jenis', 50), 'satuan' => post_str('satuan', 20), 'harga_jual' => post_int('harga_jual'),
             'jumlah' => post_int('jumlah'), 'minimum' => post_int('stok_minimum')];
    $isEdit = post_str('act', 20) === 'edit';
} else {
    $isEdit = (bool)$edit;
}

admin_top('Produk & stok', 'produk.php');
?>
<div class="page-head">
  <div><h1>Produk &amp; stok</h1><p class="muted">Data master produk dan stok per cabang.</p></div>
  <div class="row">
    <form method="get" class="row"><label style="margin:0">Cabang
      <select name="cab" onchange="this.form.submit()"><?php foreach ($cabangs as $c): ?><option value="<?= (int)$c['id_cabang'] ?>" <?= (int)$c['id_cabang'] === $cab ? 'selected' : '' ?>><?= e($c['nama_cabang']) ?></option><?php endforeach; ?></select></label></form>
    <a class="btn" href="produk.php?cab=<?= $cab ?>&baru=1" style="align-self:flex-end">+ Tambah produk</a>
  </div>
</div>

<?= flash_html() ?>
<?php if ($err): ?><div class="alert"><?= e($err) ?></div><?php endif; ?>

<section class="grid-3">
  <div class="card stat"><span class="label">Stok aman</span><strong style="color:var(--ok)"><?= $tot['aman'] ?></strong></div>
  <div class="card stat"><span class="label">Stok menipis</span><strong style="color:var(--warn)"><?= $tot['menipis'] ?></strong></div>
  <div class="card stat"><span class="label">Stok habis</span><strong style="color:var(--bad)"><?= $tot['habis'] ?></strong></div>
</section>

<?php if ($showForm): ?>
<section class="card">
  <div class="card-head"><h2><?= $isEdit ? 'Edit produk' : 'Tambah produk baru' ?> <small>· stok untuk <?= e($cabNama) ?></small></h2><a class="btn line sm" href="produk.php?cab=<?= $cab ?>">Tutup</a></div>
  <form method="post" class="form-grid">
    <?= csrf_field() ?><input type="hidden" name="cab" value="<?= $cab ?>">
    <input type="hidden" name="act" value="<?= $isEdit ? 'edit' : 'tambah' ?>">
    <?php if ($isEdit): ?><input type="hidden" name="id_produk" value="<?= (int)$edit['id_produk'] ?>"><?php endif; ?>
    <label>Kode produk<input name="kode_produk" required maxlength="20" placeholder="PRF-006" value="<?= e($edit['kode_produk'] ?? '') ?>"></label>
    <label>Nama produk<input name="nama_produk" required maxlength="100" value="<?= e($edit['nama_produk'] ?? '') ?>"></label>
    <label>Jenis
      <input name="jenis" required maxlength="50" list="jenisList" value="<?= e($edit['jenis'] ?? '') ?>">
      <datalist id="jenisList"><option value="Parfum Refill"><option value="Bibit Parfum"><option value="Botol"></datalist>
    </label>
    <label>Satuan<input name="satuan" required maxlength="20" value="<?= e($edit['satuan'] ?? 'botol') ?>"></label>
    <label>Harga jual (Rp)<input type="number" name="harga_jual" min="500" step="500" required value="<?= e($edit['harga_jual'] ?? '') ?>"></label>
    <label>Jumlah stok<input type="number" name="jumlah" min="0" required value="<?= e($edit['jumlah'] ?? '10') ?>"></label>
    <label>Stok minimum<input type="number" name="stok_minimum" min="0" required value="<?= e($edit['minimum'] ?? '5') ?>"></label>
    <div><button class="btn" style="width:100%"><?= $isEdit ? 'Simpan perubahan' : 'Simpan produk' ?></button></div>
  </form>
</section>
<?php endif; ?>

<section class="card">
  <form class="filters" method="get">
    <input type="hidden" name="cab" value="<?= $cab ?>">
    <label class="grow">Cari<input name="q" value="<?= e($q) ?>" placeholder="Nama, kode, atau jenis"></label>
    <label>Status
      <select name="f" onchange="this.form.submit()">
        <option value="">Semua status</option>
        <?php foreach (['aman' => 'Aman', 'menipis' => 'Menipis', 'habis' => 'Habis'] as $k => $v): ?><option value="<?= $k ?>" <?= $fs === $k ? 'selected' : '' ?>><?= $v ?></option><?php endforeach; ?>
      </select>
    </label>
    <button class="btn">Cari</button>
    <?php if ($q !== '' || $fs !== ''): ?><a class="btn line" href="produk.php?cab=<?= $cab ?>">Reset</a><?php endif; ?>
  </form>
  <div class="tbl"><table>
    <thead><tr><th>Kode</th><th>Produk</th><th>Jenis</th><th class="r">Harga</th><th class="r">Stok</th><th>Status</th><th class="r">Aksi</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): $s = stok_status((int)$r['jumlah'], (int)$r['minimum']); ?>
      <tr>
        <td><code><?= e($r['kode_produk']) ?></code></td>
        <td><b><?= e($r['nama_produk']) ?></b></td>
        <td><?= e($r['jenis']) ?></td>
        <td class="r"><?= rp($r['harga_jual']) ?></td>
        <td class="r"><b><?= (int)$r['jumlah'] ?></b> <small><?= e($r['satuan']) ?></small></td>
        <td><span class="pill <?= $s ?>"><?= ucfirst($s) ?></span></td>
        <td class="r nowrap">
          <a class="btn ghost sm" href="produk.php?cab=<?= $cab ?>&edit=<?= (int)$r['id_produk'] ?>">Edit</a>
          <form method="post" style="display:inline" onsubmit="return confirm('Hapus produk <?= e(addslashes($r['nama_produk'])) ?> dari daftar aktif?')">
            <?= csrf_field() ?><input type="hidden" name="cab" value="<?= $cab ?>"><input type="hidden" name="act" value="hapus"><input type="hidden" name="id_produk" value="<?= (int)$r['id_produk'] ?>">
            <button class="btn danger sm">Hapus</button>
          </form>
        </td>
      </tr>
    <?php endforeach; if (!$rows): ?><tr><td colspan="7" class="empty">Produk tidak ditemukan.</td></tr><?php endif; ?>
    </tbody>
  </table></div>
</section>
<?php admin_bottom();
