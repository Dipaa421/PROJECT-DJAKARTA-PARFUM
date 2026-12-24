<?php
require_once '../includes/session.php';
require_once '../includes/db.php';
require_once '../includes/functions.php';
require_once '../includes/dp_account.php';
$user = dpRequireUser($pdo); $uid = (int)$user['id_user'];
$tab = ($_GET['tab'] ?? '') === 'password' ? 'password' : 'info';
$errors = []; $ok = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hcCsrfCheck((string)($_POST['csrf'] ?? ''))) $errors[] = 'Sesi formulir kedaluwarsa. Muat ulang halaman.';
    elseif (isset($_POST['update_profile'])) {
        $tab = 'info';
        $nama = trim((string)($_POST['nama'] ?? '')); $un = trim((string)($_POST['username'] ?? '')); $email = trim((string)($_POST['email'] ?? ''));
        $hp = preg_replace('/[\s\-\.\(\)]+/', '', (string)($_POST['no_hp'] ?? '')); if (preg_match('/^(\+62|62)(8\d+)$/', $hp, $m)) $hp = '0' . $m[2];
        if (mb_strlen($nama) < 2 || mb_strlen($nama) > 100) $errors[] = 'Nama lengkap wajib diisi (2–100 karakter).';
        if (!preg_match('/^[A-Za-z0-9_.]{4,25}$/', $un)) $errors[] = 'Username 4–25 karakter: huruf, angka, titik, atau garis bawah.';
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Format email tidak valid.';
        if (!preg_match('/^0[0-9]{8,14}$/', $hp)) $errors[] = 'Nomor HP tidak valid.';
        if (!$errors) {
            $d = $pdo->prepare("SELECT username, email, no_hp FROM user WHERE id_user <> ? AND (username = ? OR (? <> '' AND email = ?) OR no_hp = ?) LIMIT 1");
            $d->execute([$uid, $un, $email, $email, $hp]);
            if ($x = $d->fetch()) $errors[] = strcasecmp((string)$x['username'], $un) === 0 ? 'Username sudah dipakai akun lain.' : ($email !== '' && strcasecmp((string)$x['email'], $email) === 0 ? 'Email sudah dipakai akun lain.' : 'Nomor HP sudah dipakai akun lain.');
        }
        if (!$errors) {
            $pdo->prepare('UPDATE user SET nama=?, username=?, email=?, no_hp=? WHERE id_user=?')->execute([$nama, $un, $email !== '' ? $email : null, $hp, $uid]);
            $_SESSION['user_nama'] = $nama; $_SESSION['user_username'] = $un; $ok = 'Profil berhasil diperbarui.';
            $user = array_merge($user, ['nama' => $nama, 'username' => $un, 'email' => $email, 'no_hp' => $hp]);
        }
    } elseif (isset($_POST['change_password'])) {
        $tab = 'password';
        $cur = (string)($_POST['current_password'] ?? ''); $new = (string)($_POST['new_password'] ?? ''); $cf = (string)($_POST['confirm_password'] ?? '');
        if (!password_verify($cur, (string)$user['password'])) $errors[] = 'Password saat ini salah.';
        elseif (strlen($new) < 8 || !preg_match('/[A-Z]/', $new) || !preg_match('/[a-z]/', $new) || !preg_match('/[0-9]/', $new)) $errors[] = 'Password baru minimal 8 karakter dengan huruf besar, huruf kecil, dan angka.';
        elseif ($new !== $cf) $errors[] = 'Konfirmasi password tidak cocok.';
        elseif (password_verify($new, (string)$user['password'])) $errors[] = 'Password baru tidak boleh sama dengan yang lama.';
        else { $pdo->prepare('UPDATE user SET password = ? WHERE id_user = ?')->execute([password_hash($new, PASSWORD_DEFAULT), $uid]); session_regenerate_id(true); $ok = 'Password berhasil diubah.'; }
    }
}
$stat = $pdo->prepare("SELECT COUNT(*) n, SUM(status='Selesai') selesai, COALESCE(SUM(CASE WHEN status='Selesai' THEN total_bayar END),0) belanja FROM orders WHERE id_user = ?");
$stat->execute([$uid]); $stat = $stat->fetch();
$favN = (int)$pdo->query('SELECT COUNT(*) FROM wishlist WHERE id_user = ' . $uid)->fetchColumn();
$last = $pdo->prepare('SELECT id_order, kode_pesanan, status, total_bayar, created_at FROM orders WHERE id_user = ? ORDER BY id_order DESC LIMIT 3'); $last->execute([$uid]); $last = $last->fetchAll();
dpAccountStart($pdo, $user, $tab === 'password' ? 'password' : 'profil', 'Profil Saya');
?>
<h1>Halo, <?= e(explode(' ', (string)$user['nama'])[0]) ?></h1>
<div class="dp-info" style="margin-bottom:20px">
  <div><h3><?= (int)$stat['n'] ?></h3><p>Total pesanan</p></div><div><h3><?= (int)$stat['selesai'] ?></h3><p>Pesanan selesai · <?= e(formatRupiah($stat['belanja'])) ?></p></div><div><h3><?= $favN ?></h3><p><a href="favorit.php">Produk favorit</a></p></div>
</div>
<?php foreach ($errors as $m): ?><div class="dp-alert err" role="alert"><?= e($m) ?></div><?php endforeach; ?><?php if ($ok): ?><div class="dp-alert ok"><?= e($ok) ?></div><?php endif; ?>
<?php if ($tab === 'info'): ?>
<form class="dp-box" method="post"><h3>Informasi Akun</h3><input type="hidden" name="csrf" value="<?= e(hcCsrfToken()) ?>"><input type="hidden" name="update_profile" value="1">
  <div class="dp-field"><label for="nama">Nama lengkap</label><input class="dp-input" id="nama" name="nama" required maxlength="100" value="<?= e($user['nama']) ?>"></div>
  <div class="dp-field"><label for="username">Username</label><input class="dp-input" id="username" name="username" required maxlength="25" value="<?= e($user['username']) ?>"></div>
  <div class="dp-field"><label for="no_hp">Nomor HP</label><input class="dp-input" id="no_hp" name="no_hp" required maxlength="20" value="<?= e($user['no_hp'] ?? '') ?>"></div>
  <div class="dp-field"><label for="email">Email</label><input class="dp-input" id="email" type="email" name="email" maxlength="120" value="<?= e($user['email'] ?? '') ?>"></div>
  <p class="dp-card-meta">Alamat pengiriman dikelola di <a href="alamat.php" style="color:var(--dp-gold-d)">Buku Alamat</a>.</p>
  <button class="dp-btn dp-btn-dark" type="submit">Simpan Perubahan</button></form>
<?php else: ?>
<form class="dp-box" method="post" autocomplete="off"><h3>Ubah Password</h3><input type="hidden" name="csrf" value="<?= e(hcCsrfToken()) ?>"><input type="hidden" name="change_password" value="1">
  <div class="dp-field"><label for="cp">Password saat ini</label><input class="dp-input" id="cp" type="password" name="current_password" required autocomplete="current-password"></div>
  <div class="dp-field"><label for="np">Password baru</label><input class="dp-input" id="np" type="password" name="new_password" required autocomplete="new-password"><div class="hint">Minimal 8 karakter: huruf besar, kecil, dan angka.</div></div>
  <div class="dp-field"><label for="cf">Konfirmasi password baru</label><input class="dp-input" id="cf" type="password" name="confirm_password" required autocomplete="new-password"></div>
  <button class="dp-btn dp-btn-dark" type="submit">Ubah Password</button></form>
<?php endif; ?>
<?php if ($last): ?><h3 style="margin-top:26px">Pesanan Terakhir</h3><div class="dp-box"><div class="dp-scroll"><table class="dp-table"><tbody><?php foreach ($last as $o): ?>
  <tr><td><a href="pesanan_detail.php?id=<?= (int)$o['id_order'] ?>"><b><?= e($o['kode_pesanan']) ?></b></a><br><small><?= e(dpDateId($o['created_at'])) ?></small></td><td><?= dpBadge($o['status']) ?></td><td style="text-align:right"><?= e(formatRupiah($o['total_bayar'])) ?></td></tr><?php endforeach; ?></tbody></table></div></div><?php endif; ?>
<?php dpAccountEnd($pdo); ?>
