<?php
// Register pelanggan. Akun dari halaman ini SELALU berupa pelanggan (tabel `user`); tidak ada input role,
// dan akun admin berada di tabel terpisah (admin) yang tidak dapat dibuat dari form publik.
require_once '../includes/session.php';
require_once '../includes/db.php';
require_once '../includes/functions.php';
require_once '../includes/dp_layout.php';
if (isUserLoggedIn()) { header('Location: profil.php'); exit; }
if (empty($_SESSION['reg_csrf'])) $_SESSION['reg_csrf'] = bin2hex(random_bytes(24));
$redirectRaw = (string)($_GET['redirect'] ?? $_POST['redirect'] ?? '');

$errors = []; $v = ['nama' => '', 'username' => '', 'email' => '', 'no_hp' => '', 'alamat' => ''];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach ($v as $k => $_) $v[$k] = trim((string)($_POST[$k] ?? ''));
    $password = (string)($_POST['password'] ?? ''); $confirm = (string)($_POST['confirm_password'] ?? '');
    $hp = preg_replace('/[\s\-\.\(\)]+/', '', $v['no_hp']);
    if (preg_match('/^(\+62|62)(8\d+)$/', $hp, $m)) $hp = '0' . $m[2];
    if (!hash_equals((string)$_SESSION['reg_csrf'], (string)($_POST['csrf'] ?? ''))) $errors[] = 'Sesi formulir kedaluwarsa. Muat ulang halaman lalu coba lagi.';
    if (mb_strlen($v['nama']) < 2 || mb_strlen($v['nama']) > 100) $errors['nama'] = 'Nama lengkap wajib diisi (2–100 karakter).';
    if (!preg_match('/^[A-Za-z0-9_.]{4,25}$/', $v['username'])) $errors['username'] = 'Username 4–25 karakter: huruf, angka, titik, atau garis bawah.';
    if (!filter_var($v['email'], FILTER_VALIDATE_EMAIL) || mb_strlen($v['email']) > 120) $errors['email'] = 'Email/Gmail wajib diisi dengan format yang valid (contoh: nama@gmail.com).';
    if ($hp === '' || !preg_match('/^0[0-9]{8,14}$/', $hp)) $errors['no_hp'] = 'Nomor HP tidak valid. Contoh: 081234567890.';
    if (mb_strlen($v['alamat']) > 255) $errors['alamat'] = 'Alamat terlalu panjang (maks. 255 karakter).';
    if (strlen($password) < 8 || !preg_match('/[A-Z]/', $password) || !preg_match('/[a-z]/', $password) || !preg_match('/[0-9]/', $password)) $errors['password'] = 'Password minimal 8 karakter dengan huruf besar, huruf kecil, dan angka.';
    elseif ($password !== $confirm) $errors['confirm'] = 'Konfirmasi password tidak sama.';
    if (!$errors) {
        $d = $pdo->prepare("SELECT username, email, no_hp FROM user WHERE username = ? OR (? <> '' AND email = ?) OR no_hp = ? LIMIT 1");
        $d->execute([$v['username'], $v['email'], $v['email'], $hp]);
        if ($dup = $d->fetch()) {
            if (strcasecmp((string)$dup['username'], $v['username']) === 0) $errors['username'] = 'Username sudah digunakan.';
            elseif ($v['email'] !== '' && strcasecmp((string)$dup['email'], $v['email']) === 0) $errors['email'] = 'Email sudah terdaftar.';
            else $errors['no_hp'] = 'Nomor HP sudah terdaftar.';
        }
    }
    if (!$errors) {
        try {
            $pdo->prepare("INSERT INTO user (username, nama, alamat, password, email, no_hp, status, created_at) VALUES (?,?,?,?,?,?,'aktif',NOW())")
                ->execute([$v['username'], $v['nama'], $v['alamat'], password_hash($password, PASSWORD_DEFAULT), $v['email'] !== '' ? $v['email'] : null, $hp]);
            $_SESSION['reg_csrf'] = bin2hex(random_bytes(24));
            header('Location: loginUser.php?registered=1' . ($redirectRaw !== '' ? '&redirect=' . urlencode($redirectRaw) : '')); exit;
        } catch (PDOException $e) {
            error_log('Register gagal: ' . $e->getMessage());
            $errors[] = 'Pendaftaran belum berhasil. Username/email/nomor HP mungkin sudah dipakai atau terjadi gangguan sistem.';
        }
    }
}
$fe = fn($k) => isset($errors[$k]) ? '<div class="hint" style="color:#B3261E" role="alert">' . e($errors[$k]) . '</div>' : '';
dpPageStart($pdo, ['title' => 'Daftar Akun', 'base' => '../']);
?>
<div class="dp-authwrap"><div class="dp-auth">
  <div class="dp-auth-art" style="background-image:url('<?= e(dpImageUrl('dp-hero-2.jpg', '../')) ?>')"><div>Temukan aroma terbaikmu.</div></div>
  <div class="dp-auth-form">
    <h1>Daftar Akun</h1><p class="sub">Belanja, lacak pesanan, dan simpan favorit.</p>
    <?php foreach ($errors as $k => $m) if (is_int($k)): ?><div class="dp-alert err" role="alert"><?= e($m) ?></div><?php endif; ?>
    <form method="post" novalidate>
      <input type="hidden" name="csrf" value="<?= e($_SESSION['reg_csrf']) ?>"><input type="hidden" name="redirect" value="<?= e($redirectRaw) ?>">
      <div class="dp-field"><label for="nama">Nama Lengkap</label><input class="dp-input" id="nama" name="nama" value="<?= e($v['nama']) ?>" required maxlength="100" autocomplete="name"><?= $fe('nama') ?></div>
      <div class="dp-field"><label for="username">Username</label><input class="dp-input" id="username" name="username" value="<?= e($v['username']) ?>" required maxlength="25" autocomplete="username"><?= $fe('username') ?></div>
      <div class="dp-field"><label for="no_hp">Nomor HP</label><input class="dp-input" id="no_hp" name="no_hp" value="<?= e($v['no_hp']) ?>" required inputmode="tel" maxlength="20" autocomplete="tel"><?= $fe('no_hp') ?></div>
      <div class="dp-field"><label for="email">Email / Gmail</label><input class="dp-input" id="email" type="email" name="email" required value="<?= e($v['email']) ?>" maxlength="120" autocomplete="email"><?= $fe('email') ?></div>
      <div class="dp-field"><label for="alamat">Alamat <small>(opsional, dapat diisi saat checkout)</small></label><input class="dp-input" id="alamat" name="alamat" value="<?= e($v['alamat']) ?>" maxlength="255" autocomplete="street-address"><?= $fe('alamat') ?></div>
      <div class="dp-field"><label for="password">Password</label><input class="dp-input" id="password" type="password" name="password" required autocomplete="new-password"><div class="hint">Minimal 8 karakter, kombinasi huruf besar, kecil, dan angka.</div><?= $fe('password') ?></div>
      <div class="dp-field"><label for="cp">Konfirmasi Password</label><input class="dp-input" id="cp" type="password" name="confirm_password" required autocomplete="new-password"><?= $fe('confirm') ?></div>
      <button class="dp-btn dp-btn-dark dp-btn-block" type="submit">Daftar</button>
    </form>
    <div class="alt">Sudah punya akun? <a href="loginUser.php<?= $redirectRaw !== '' ? '?redirect=' . urlencode($redirectRaw) : '' ?>">Masuk</a></div>
  </div>
</div></div>
<?php dpPageEnd($pdo, ['base' => '../']); ?>
