<?php
// Login pelanggan Djakarta Parfum. Login admin TERPISAH di admin/login.php.
require_once '../includes/session.php';
require_once '../includes/db.php';
require_once '../includes/functions.php';
require_once '../includes/dp_layout.php';

/** Tujuan setelah login: hanya halaman PHP di dalam aplikasi (hasil relatif terhadap folder user/). */
function resolveRedirect($raw): string
{
    $raw = trim((string)$raw);
    $def = 'profil.php';
    if ($raw === '' || preg_match('#^(?:[a-z][a-z0-9+.-]*:)?//#i', $raw) || str_starts_with($raw, '\\') || str_contains($raw, '..') || preg_match('/[\r\n\0]/', $raw)) return $def;
    if (str_starts_with($raw, '/')) {
        $b = appBasePath();
        if ($b !== '' && str_starts_with($raw, $b . '/')) $raw = substr($raw, strlen($b) + 1); else return $def;
    }
    if (str_starts_with($raw, 'admin/')) return $def;
    if (!preg_match('#^[A-Za-z0-9_./-]+\.php(?:\?[A-Za-z0-9_=&%.+\[\]-]*)?$#', $raw)) return $def;
    return str_starts_with($raw, 'user/') ? substr($raw, 5) : '../' . $raw;
}
$redirect = resolveRedirect($_GET['redirect'] ?? $_POST['redirect'] ?? '');
$redirectRaw = (string)($_GET['redirect'] ?? $_POST['redirect'] ?? '');
if (empty($_SESSION['login_csrf'])) $_SESSION['login_csrf'] = bin2hex(random_bytes(24));
if (isUserLoggedIn()) { header('Location: ' . $redirect); exit; }

$error = ''; $notice = $_GET['registered'] ?? '' ? 'Akun berhasil dibuat. Silakan masuk.' : '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim((string)($_POST['username'] ?? ''));
    $password = (string)($_POST['password'] ?? '');
    if (!hash_equals((string)$_SESSION['login_csrf'], (string)($_POST['csrf'] ?? ''))) {
        $error = 'Sesi formulir kedaluwarsa. Muat ulang halaman lalu coba lagi.';
    } elseif ((int)($_SESSION['user_fail_until'] ?? 0) > time()) {
        $error = 'Terlalu banyak percobaan. Coba lagi beberapa menit lagi.';
    } elseif ($username === '' || $password === '') {
        $error = 'Isi username/email/nomor HP dan password.';
    } else {
        // Login dengan username, email, atau nomor HP; pesan galat selalu generik (tidak membocorkan akun terdaftar).
        $st = $pdo->prepare('SELECT * FROM user WHERE username = ? OR (email IS NOT NULL AND email <> \'\' AND email = ?) OR (no_hp IS NOT NULL AND no_hp <> \'\' AND no_hp = ?) LIMIT 1');
        $st->execute([$username, $username, $username]);
        $user = $st->fetch();
        $ok = $user && password_verify($password, (string)$user['password']);
        if ($ok && ($user['status'] ?? 'aktif') === 'aktif') {
            session_regenerate_id(true);
            try { $pdo->prepare('UPDATE user SET last_login_at = NOW() WHERE id_user = ?')->execute([$user['id_user']]); } catch (Throwable $e) {}
            $_SESSION['login_csrf'] = bin2hex(random_bytes(24));
            unset($_SESSION['user_fail'], $_SESSION['user_fail_until']);
            $_SESSION['user_id'] = (int)$user['id_user'];
            $_SESSION['user_username'] = $user['username'];
            $_SESSION['user_nama'] = $user['nama'];
            cartMergeGuest(); // keranjang tamu ikut terbawa ke akun
            header('Location: ' . $redirect); exit;
        }
        $_SESSION['user_fail'] = (int)($_SESSION['user_fail'] ?? 0) + 1;
        if ($_SESSION['user_fail'] >= 8) { $_SESSION['user_fail_until'] = time() + 300; $_SESSION['user_fail'] = 0; }
        $error = ($ok && ($user['status'] ?? 'aktif') !== 'aktif') ? 'Akun dinonaktifkan. Hubungi kami melalui halaman Kontak.' : 'Username atau password salah.';
    }
}
dpPageStart($pdo, ['title' => 'Masuk', 'base' => '../', 'active' => '']);
?>
<div class="dp-authwrap"><div class="dp-auth">
  <div class="dp-auth-art" style="background-image:url('<?= e(dpImageUrl('dp-hero-1.jpg', '../')) ?>')"><div>More Than a Fragrance,<br>It’s a Lifestyle.</div></div>
  <div class="dp-auth-form">
    <h1>Masuk ke Akun</h1><p class="sub">Selamat datang kembali!</p>
    <?php if ($error): ?><div class="dp-alert err" role="alert"><?= e($error) ?></div><?php endif; ?>
    <?php if ($notice && !$error): ?><div class="dp-alert ok"><?= e($notice) ?></div><?php endif; ?>
    <form method="post" autocomplete="on" novalidate>
      <input type="hidden" name="csrf" value="<?= e($_SESSION['login_csrf']) ?>"><input type="hidden" name="redirect" value="<?= e($redirectRaw) ?>">
      <div class="dp-field"><label for="u">Username / Email / No. HP</label><input class="dp-input" id="u" name="username" required autofocus maxlength="120" autocomplete="username" value="<?= e($_POST['username'] ?? '') ?>"></div>
      <div class="dp-field"><label for="p">Password</label><input class="dp-input" id="p" name="password" type="password" required autocomplete="current-password"></div>
      <button class="dp-btn dp-btn-dark dp-btn-block" type="submit">Masuk</button>
    </form>
    <div class="alt">Belum punya akun? <a href="daftar.php<?= $redirectRaw !== '' ? '?redirect=' . urlencode($redirectRaw) : '' ?>">Daftar Akun Baru</a><br><small>Lupa password? Hubungi kami melalui halaman <a href="kontakkami.php">Kontak</a>.</small></div>
  </div>
</div></div>
<?php dpPageEnd($pdo, ['base' => '../']); ?>
