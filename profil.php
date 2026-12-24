<?php
$activePage = 'profil-admin';
$pageTitle = 'Profil Admin';
require __DIR__ . '/_header.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        adminRequirePostCsrf();
        $old = (string)($_POST['password_lama'] ?? ''); $new = (string)($_POST['password_baru'] ?? ''); $conf = (string)($_POST['password_konfirmasi'] ?? '');
        $stmt = $pdo->prepare('SELECT password FROM admin WHERE id = ?'); $stmt->execute([(int)$_SESSION['admin_id']]);
        $hash = (string)$stmt->fetchColumn();
        if ($hash === '' || !password_verify($old, $hash)) throw new RuntimeException('Password lama tidak sesuai.');
        if (mb_strlen($new) < 8) throw new RuntimeException('Password baru minimal 8 karakter.');
        if ($new !== $conf) throw new RuntimeException('Konfirmasi password baru tidak cocok.');
        if (hash_equals($old, $new)) throw new RuntimeException('Password baru harus berbeda dari password lama.');
        $pdo->prepare('UPDATE admin SET password = ? WHERE id = ?')->execute([password_hash($new, PASSWORD_DEFAULT), (int)$_SESSION['admin_id']]);
        session_regenerate_id(true);
        adminFlash('success', 'Password berhasil diperbarui.');
    } catch (Throwable $ex) { adminFlash('error', $ex->getMessage()); }
    adminRedirect('profil.php');
}
$stmt = $pdo->prepare('SELECT username, role, created_at FROM admin WHERE id = ?'); $stmt->execute([(int)$_SESSION['admin_id']]);
$me = $stmt->fetch() ?: ['username' => $adminName, 'role' => 'administrator', 'created_at' => null];
$roleLabels = ['super_admin' => 'Super Admin', 'administrator' => 'Administrator', 'staff_produk' => 'Staff Produk', 'staff_pesanan' => 'Staff Pesanan', 'staff_pembayaran' => 'Staff Pembayaran', 'staff_pelanggan' => 'Staff Pelanggan'];
$roleLabel = $roleLabels[(string)($me['role'] ?? 'administrator')] ?? 'Administrator';
$csrf = adminCsrfToken();
?>
<div class="breadcrumb">Dashboard / Pengaturan / Profil Admin</div>
<div class="page-heading"><div><strong>Profil Admin</strong><p>Informasi akun dan keamanan password.</p></div></div>
<div class="dashboard-row two">
    <section class="panel"><div class="panel-head"><div class="panel-title-wrap"><span class="panel-title-icon"><?=adminIcon('user')?></span><div><div class="panel-title">Akun</div></div></div></div>
        <dl class="kv"><dt>Username</dt><dd><?=e($me['username'])?></dd><dt>Role</dt><dd><?=e($roleLabel)?></dd><dt>Dibuat</dt><dd><?=$me['created_at'] ? e(date('d M Y', strtotime($me['created_at']))) : '—'?></dd></dl></section>
    <section class="panel form-panel"><div class="panel-head"><div class="panel-title-wrap"><span class="panel-title-icon"><?=adminIcon('lock')?></span><div><div class="panel-title">Ubah Password</div><div class="panel-sub">Minimal 8 karakter.</div></div></div></div>
        <form method="post" autocomplete="off"><input type="hidden" name="csrf" value="<?=e($csrf)?>">
            <div class="form-group"><label class="form-label" for="pl">Password lama</label><input class="form-input" id="pl" name="password_lama" type="password" required autocomplete="current-password"></div>
            <div class="form-group"><label class="form-label" for="pb">Password baru</label><input class="form-input" id="pb" name="password_baru" type="password" minlength="8" required autocomplete="new-password"></div>
            <div class="form-group"><label class="form-label" for="pk">Konfirmasi password baru</label><input class="form-input" id="pk" name="password_konfirmasi" type="password" minlength="8" required autocomplete="new-password"></div>
            <div class="form-actions"><button class="btn btn-primary" type="submit"><?=adminIcon('check')?>Simpan Password</button></div></form></section>
</div>
<?php require __DIR__ . '/_footer.php'; ?>
