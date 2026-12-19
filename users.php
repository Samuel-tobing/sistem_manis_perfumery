<?php
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/admin_layout.php';
$me  = require_role('admin');
$pdo = db();
$err = '';

/** Jumlah admin aktif selain $exceptId (mencegah sistem tanpa admin). */
function other_active_admins(PDO $pdo, int $exceptId): int
{
    $st = $pdo->prepare("SELECT COUNT(*) FROM users WHERE role = 'admin' AND status_aktif = 1 AND id_user <> ?");
    $st->execute([$exceptId]);
    return (int)$st->fetchColumn();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!csrf_ok()) throw new Exception('Sesi tidak valid, silakan muat ulang halaman.');
        $act = post_str('act', 20);

        if ($act === 'tambah' || $act === 'edit') {
            $id       = post_int('id_user');
            $nama     = post_str('nama_lengkap', 100);
            $username = strtolower(post_str('username', 30));
            $email    = strtolower(post_str('email', 100));
            $role     = post_str('role', 10);
            $idCabang = post_int('id_cabang');
            $pass     = is_string($_POST['password'] ?? null) ? substr($_POST['password'], 0, 200) : '';

            // ---- Validasi input ----
            if (mb_strlen($nama) < 2) throw new Exception('Nama lengkap minimal 2 karakter.');
            if (!preg_match('/^[a-z0-9_.]{3,30}$/', $username)) throw new Exception('Username 3–30 karakter: huruf kecil, angka, titik, atau garis bawah.');
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) throw new Exception('Format email tidak valid.');
            if (!in_array($role, ROLES, true)) throw new Exception('Role tidak valid.');
            if ($role === 'kasir') {
                $c = $pdo->prepare('SELECT COUNT(*) FROM cabang WHERE id_cabang = ? AND status_aktif = 1');
                $c->execute([$idCabang]);
                if (!$c->fetchColumn()) throw new Exception('Kasir wajib dipilihkan cabang yang aktif.');
            } else {
                $idCabang = null;   // admin melihat semua cabang
            }
            if ($act === 'tambah' && strlen($pass) < MIN_PASSWORD) throw new Exception('Kata sandi minimal ' . MIN_PASSWORD . ' karakter.');
            if ($act === 'edit' && $pass !== '' && strlen($pass) < MIN_PASSWORD) throw new Exception('Kata sandi baru minimal ' . MIN_PASSWORD . ' karakter.');

            if ($act === 'tambah') {
                $pdo->prepare('INSERT INTO users (id_cabang,username,email,password_hash,nama_lengkap,role) VALUES (?,?,?,?,?,?)')
                    ->execute([$idCabang, $username, $email, password_hash($pass, PASSWORD_DEFAULT), $nama, $role]);
                flash_set('ok', "Akun $username berhasil dibuat.");
            } else {
                $st = $pdo->prepare('SELECT * FROM users WHERE id_user = ?');
                $st->execute([$id]);
                $cur = $st->fetch();
                if (!$cur) throw new Exception('Pengguna tidak ditemukan.');
                if ($id === $me['id'] && $role !== 'admin') throw new Exception('Anda tidak dapat mengubah role akun Anda sendiri.');
                if ($cur['role'] === 'admin' && $role !== 'admin' && other_active_admins($pdo, $id) < 1) {
                    throw new Exception('Minimal harus ada satu admin aktif.');
                }
                $pdo->prepare('UPDATE users SET id_cabang=?, username=?, email=?, nama_lengkap=?, role=? WHERE id_user=?')
                    ->execute([$idCabang, $username, $email, $nama, $role, $id]);
                if ($pass !== '') {
                    $pdo->prepare('UPDATE users SET password_hash=? WHERE id_user=?')->execute([password_hash($pass, PASSWORD_DEFAULT), $id]);
                }
                flash_set('ok', "Data akun $username diperbarui" . ($pass !== '' ? ' (kata sandi diganti).' : '.'));
            }
            redirect('admin/users.php');
        }

        if ($act === 'toggle') {
            $id = post_int('id_user');
            $st = $pdo->prepare('SELECT * FROM users WHERE id_user = ?');
            $st->execute([$id]);
            $cur = $st->fetch();
            if (!$cur) throw new Exception('Pengguna tidak ditemukan.');
            $new = $cur['status_aktif'] ? 0 : 1;
            if (!$new) {
                if ($id === $me['id']) throw new Exception('Anda tidak dapat menonaktifkan akun Anda sendiri.');
                if ($cur['role'] === 'admin' && other_active_admins($pdo, $id) < 1) throw new Exception('Minimal harus ada satu admin aktif.');
            }
            $pdo->prepare('UPDATE users SET status_aktif = ? WHERE id_user = ?')->execute([$new, $id]);
            flash_set('ok', 'Akun ' . $cur['username'] . ($new ? ' diaktifkan.' : ' dinonaktifkan.'));
            redirect('admin/users.php');
        }
        throw new Exception('Aksi tidak dikenali.');
    } catch (PDOException $pe) {
        $err = $pe->getCode() === '23000' ? 'Username atau email sudah dipakai akun lain.' : 'Terjadi kesalahan database.';
    } catch (Throwable $ex) {
        $err = $ex->getMessage();
    }
}

$cabangs = cabang_list();
$users = $pdo->query('SELECT u.*, c.nama_cabang FROM users u LEFT JOIN cabang c ON c.id_cabang = u.id_cabang
    ORDER BY u.role, u.status_aktif DESC, u.nama_lengkap')->fetchAll();

$edit = null;
if (isset($_GET['edit'])) {
    $st = $pdo->prepare('SELECT * FROM users WHERE id_user = ?');
    $st->execute([get_int('edit')]);
    $edit = $st->fetch() ?: null;
}
if (!$edit && $err && $_SERVER['REQUEST_METHOD'] === 'POST' && post_str('act', 20) === 'edit') {
    $st = $pdo->prepare('SELECT * FROM users WHERE id_user = ?');
    $st->execute([post_int('id_user')]);
    $edit = $st->fetch() ?: null;
}
$showForm = $edit || isset($_GET['baru']) || ($err && $_SERVER['REQUEST_METHOD'] === 'POST');
// Saat form gagal disimpan, pertahankan isian pengguna.
$f = fn(string $k, $def = '') => $_SERVER['REQUEST_METHOD'] === 'POST' && $err ? (string)($_POST[$k] ?? $def) : (string)($edit[$k] ?? $def);

admin_top('Pengguna & kasir', 'users.php');
?>
<div class="page-head">
  <div><h1>Pengguna &amp; kasir</h1><p class="muted">Kelola akun admin dan kasir, atur cabang, serta aktifkan atau nonaktifkan akses.</p></div>
  <div class="row"><a class="btn" href="users.php?baru=1">+ Tambah akun</a></div>
</div>

<?= flash_html() ?>
<?php if ($err): ?><div class="alert"><?= e($err) ?></div><?php endif; ?>

<?php if ($showForm): ?>
<section class="card" id="form">
  <div class="card-head"><h2><?= $edit ? 'Edit akun ' . e($edit['username']) : 'Tambah akun baru' ?></h2><a class="btn line sm" href="users.php">Tutup</a></div>
  <form method="post" class="form-grid" autocomplete="off">
    <?= csrf_field() ?>
    <input type="hidden" name="act" value="<?= $edit ? 'edit' : 'tambah' ?>">
    <?php if ($edit): ?><input type="hidden" name="id_user" value="<?= (int)$edit['id_user'] ?>"><?php endif; ?>
    <label>Nama lengkap<input name="nama_lengkap" required maxlength="100" value="<?= e($f('nama_lengkap')) ?>"></label>
    <label>Username<input name="username" required maxlength="30" pattern="[a-z0-9_.]{3,30}" value="<?= e($f('username')) ?>"><span class="hint">Huruf kecil, angka, titik, garis bawah.</span></label>
    <label>Email<input type="email" name="email" required maxlength="100" value="<?= e($f('email')) ?>"></label>
    <label>Role
      <select name="role" id="role" <?= $edit && (int)$edit['id_user'] === $me['id'] ? 'data-self="1"' : '' ?>>
        <?php foreach (ROLES as $r): ?><option value="<?= $r ?>" <?= $f('role', 'kasir') === $r ? 'selected' : '' ?>><?= ucfirst($r) ?></option><?php endforeach; ?>
      </select>
    </label>
    <label id="cabangWrap">Cabang
      <select name="id_cabang">
        <option value="0">Pilih cabang</option>
        <?php foreach ($cabangs as $c): ?><option value="<?= (int)$c['id_cabang'] ?>" <?= (int)$f('id_cabang') === (int)$c['id_cabang'] ? 'selected' : '' ?>><?= e($c['nama_cabang']) ?></option><?php endforeach; ?>
      </select>
      <span class="hint">Wajib untuk kasir. Admin melihat semua cabang.</span>
    </label>
    <label><?= $edit ? 'Kata sandi baru' : 'Kata sandi' ?>
      <input type="password" name="password" minlength="<?= MIN_PASSWORD ?>" maxlength="200" autocomplete="new-password" <?= $edit ? '' : 'required' ?>>
      <span class="hint"><?= $edit ? 'Kosongkan jika tidak diganti. ' : '' ?>Minimal <?= MIN_PASSWORD ?> karakter.</span>
    </label>
    <div><button class="btn" style="width:100%"><?= $edit ? 'Simpan perubahan' : 'Buat akun' ?></button></div>
  </form>
</section>
<script>
const role = document.getElementById('role'), wrap = document.getElementById('cabangWrap');
function syncRole() { wrap.style.display = role.value === 'kasir' ? '' : 'none'; }
role.addEventListener('change', syncRole); syncRole();
</script>
<?php endif; ?>

<section class="card">
  <div class="tbl"><table>
    <thead><tr><th>Nama</th><th>Username / email</th><th>Role</th><th>Cabang</th><th>Status</th><th class="r">Aksi</th></tr></thead>
    <tbody>
    <?php foreach ($users as $r): $self = (int)$r['id_user'] === $me['id']; ?>
      <tr>
        <td><b><?= e($r['nama_lengkap']) ?></b><?= $self ? ' <small>(Anda)</small>' : '' ?></td>
        <td><code><?= e($r['username']) ?></code><br><small><?= e($r['email']) ?></small></td>
        <td><span class="pill <?= e($r['role']) ?>"><?= ucfirst(e($r['role'])) ?></span></td>
        <td><?= e($r['nama_cabang'] ?? 'Semua cabang') ?></td>
        <td><span class="pill <?= $r['status_aktif'] ? 'aktif' : 'nonaktif' ?>"><?= $r['status_aktif'] ? 'Aktif' : 'Nonaktif' ?></span></td>
        <td class="r nowrap">
          <a class="btn ghost sm" href="users.php?edit=<?= (int)$r['id_user'] ?>">Edit</a>
          <?php if (!$self): ?>
          <form method="post" style="display:inline" onsubmit="return confirm('<?= $r['status_aktif'] ? 'Nonaktifkan' : 'Aktifkan' ?> akun <?= e($r['username']) ?>?')">
            <?= csrf_field() ?><input type="hidden" name="act" value="toggle"><input type="hidden" name="id_user" value="<?= (int)$r['id_user'] ?>">
            <button class="btn <?= $r['status_aktif'] ? 'danger' : 'line' ?> sm"><?= $r['status_aktif'] ? 'Nonaktifkan' : 'Aktifkan' ?></button>
          </form>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
</section>
<?php admin_bottom();
