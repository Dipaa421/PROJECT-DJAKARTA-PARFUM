<?php
// Login administrator Djakarta Parfum (RBAC, CSRF, pembatasan percobaan, riwayat login).
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/rbac.php';
header('Cache-Control: no-store, no-cache, must-revalidate');

if (isset($_SESSION['admin_id']) && rbacCurrent($pdo)) { header('Location: index.php'); exit; }
if (empty($_SESSION['admin_login_csrf'])) $_SESSION['admin_login_csrf'] = bin2hex(random_bytes(24));
$error = '';
$notice = $_SESSION['login_notice'] ?? ''; unset($_SESSION['login_notice']);

function adminLoginLog(PDO $pdo, ?int $id, string $user, bool $ok): void {
    try {
        $pdo->prepare('INSERT INTO admin_login_history (admin_id, username, sukses, ip, user_agent) VALUES (?,?,?,?,?)')
            ->execute([$id, mb_substr($user, 0, 50), $ok ? 1 : 0, adminClientIp(), mb_substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255)]);
    } catch (Throwable $e) { error_log('adminLoginLog: ' . $e->getMessage()); }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $u = trim((string)($_POST['username'] ?? '')); $p = (string)($_POST['password'] ?? '');
    if (!hash_equals((string)$_SESSION['admin_login_csrf'], (string)($_POST['csrf'] ?? ''))) {
        $error = 'Sesi formulir kedaluwarsa. Muat ulang halaman.';
    } elseif ((int)($_SESSION['admin_fail_until'] ?? 0) > time()) {
        $error = 'Terlalu banyak percobaan. Coba lagi beberapa menit lagi.';
    } elseif ($u === '' || $p === '') {
        $error = 'Isi username dan password.';
    } else {
        $st = $pdo->prepare('SELECT * FROM admin WHERE username = ?'); $st->execute([$u]); $a = $st->fetch();
        $locked = $a && !empty($a['locked_until']) && strtotime((string)$a['locked_until']) > time();
        if ($a && !$locked && ($a['status'] ?? 'aktif') === 'aktif' && password_verify($p, (string)$a['password'])) {
            session_regenerate_id(true);
            $_SESSION['admin_id'] = (int)$a['id'];
            $_SESSION['admin_username'] = $a['username'];
            $_SESSION['admin_role'] = $a['role'] ?? 'administrator';
            unset($_SESSION['admin_fail'], $_SESSION['admin_fail_until']);
            try { $pdo->prepare('UPDATE admin SET last_login_at = NOW(), failed_logins = 0, locked_until = NULL WHERE id = ?')->execute([(int)$a['id']]); } catch (Throwable $e) {}
            if (password_needs_rehash((string)$a['password'], PASSWORD_DEFAULT)) $pdo->prepare('UPDATE admin SET password = ? WHERE id = ?')->execute([password_hash($p, PASSWORD_DEFAULT), (int)$a['id']]);
            adminLoginLog($pdo, (int)$a['id'], $u, true);
            adminLog($pdo, 'auth', 'login', 'Login berhasil');
            header('Location: index.php'); exit;
        }
        adminLoginLog($pdo, $a ? (int)$a['id'] : null, $u, false);
        $_SESSION['admin_fail'] = (int)($_SESSION['admin_fail'] ?? 0) + 1;
        if ($_SESSION['admin_fail'] >= 5) { $_SESSION['admin_fail_until'] = time() + 600; $_SESSION['admin_fail'] = 0; }
        if ($a) { try { $pdo->prepare('UPDATE admin SET failed_logins = failed_logins + 1, locked_until = IF(failed_logins + 1 >= 5, DATE_ADD(NOW(), INTERVAL 10 MINUTE), locked_until) WHERE id = ?')->execute([(int)$a['id']]); } catch (Throwable $e) {} }
        $error = $locked ? 'Akun terkunci sementara. Coba lagi dalam 10 menit.' : (($a && ($a['status'] ?? 'aktif') !== 'aktif') ? 'Akun dinonaktifkan. Hubungi Super Admin.' : 'Username atau password salah.');
    }
}
?><!doctype html>
<html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title>Login Admin | Djakarta Parfum</title>
    <?php require __DIR__ . '/../includes/head_icons.php'; ?>
<style>
:root{--dark:#11100F;--panel:#1B1917;--ivory:#F5F0E8;--gold:#C9A66B;--muted:#a79d8c}
*{box-sizing:border-box}body{margin:0;min-height:100vh;display:grid;place-items:center;padding:20px;background:radial-gradient(circle at 20% 10%,#2a2520,#0b0a09);font-family:'Inter','Segoe UI',Arial,sans-serif;color:var(--ivory)}
.card{width:100%;max-width:410px;background:var(--panel);border:1px solid rgba(201,166,107,.3);border-radius:14px;padding:32px 28px;box-shadow:0 20px 50px rgba(0,0,0,.5)}
.brand{text-align:center;margin-bottom:22px}.brand img{height:62px;width:auto;margin:0 auto 8px}
.brand strong{font-family:Georgia,'Playfair Display',serif;font-size:1.25rem;display:block;color:var(--gold)}.brand span{color:var(--muted);font-size:.8rem;letter-spacing:.12em;text-transform:uppercase}
label{display:block;font-size:.85rem;margin:14px 0 6px}
input{width:100%;padding:12px 14px;border-radius:8px;border:1px solid rgba(201,166,107,.3);background:#0f0e0d;color:#fff;font-size:1rem}
input:focus{outline:2px solid var(--gold)}
button{margin-top:20px;width:100%;padding:13px;border:0;border-radius:8px;background:var(--gold);color:#14110d;font-weight:700;font-size:1rem;cursor:pointer}
.err{background:#3d1a18;border:1px solid #8a3a3a;padding:10px 12px;border-radius:8px;margin-bottom:8px;font-size:.9rem}
.note{background:#2c2415;border:1px solid #6b5230;padding:10px 12px;border-radius:8px;margin-bottom:8px;font-size:.9rem}
.warn{font-size:.78rem;color:var(--muted);margin-top:14px;text-align:center}
a{color:var(--gold);font-size:.85rem}
</style></head><body>
<main class="card">
  <div class="brand"><img src="../assets/img/logo-djp-gold.png" alt="Djakarta Parfum"><strong>Panel Admin</strong><span>Area khusus pengelola toko</span></div>
  <?php if ($error): ?><div class="err" role="alert"><?= e($error) ?></div><?php endif; ?>
  <?php if ($notice && !$error): ?><div class="note"><?= e($notice) ?></div><?php endif; ?>
  <form method="post" autocomplete="off">
    <input type="hidden" name="csrf" value="<?= e($_SESSION['admin_login_csrf']) ?>">
    <label for="u">Username Admin</label><input id="u" name="username" required autofocus maxlength="50">
    <label for="p">Password</label><input id="p" name="password" type="password" required>
    <button type="submit">Masuk ke Panel</button>
  </form>
  <p class="warn">Akun pelanggan tidak dapat masuk dari halaman ini.</p>
  <p style="margin:12px 0 0;text-align:center"><a href="../index.php">← Kembali ke website</a> · <a href="../user/loginUser.php">Login pelanggan</a></p>
</main></body></html>
