<?php
$activePage = 'pengguna';
$pageTitle = 'Pengguna & Administrator';
require __DIR__ . '/_header.php';

$me = rbacCurrent();
$isSuper = rbacIsSuper();
$tab = in_array($_GET['tab'] ?? '', ['admin', 'akses', 'login'], true) ? $_GET['tab'] : 'admin';

/** Aturan: hanya Super Admin yang boleh menyentuh akun/role Super Admin dan mengubah hak akses. */
function pgTarget(PDO $pdo, int $id): array {
    $st = $pdo->prepare('SELECT * FROM admin WHERE id = ?'); $st->execute([$id]);
    $a = $st->fetch();
    if (!$a) throw new RuntimeException('Administrator tidak ditemukan.');
    if (($a['role'] ?? '') === 'super_admin' && !rbacIsSuper()) throw new RuntimeException('Hanya Super Admin yang dapat mengubah akun Super Admin.');
    return $a;
}
function pgActiveSupers(PDO $pdo, int $except = 0): int {
    $st = $pdo->prepare("SELECT COUNT(*) FROM admin WHERE role = 'super_admin' AND status = 'aktif' AND id <> ?"); $st->execute([$except]);
    return (int)$st->fetchColumn();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        adminRequirePostCsrf();
        $action = (string)($_POST['action'] ?? '');
        if ($action === 'save') {
            $id = (int)($_POST['id'] ?? 0);
            $username = trim((string)($_POST['username'] ?? '')); $nama = trim((string)($_POST['nama_lengkap'] ?? ''));
            $email = trim((string)($_POST['email'] ?? '')); $role = (string)($_POST['role'] ?? ''); $status = ($_POST['status'] ?? 'aktif') === 'nonaktif' ? 'nonaktif' : 'aktif';
            $pass = (string)($_POST['password'] ?? '');
            if (!preg_match('/^[A-Za-z0-9_.-]{3,50}$/', $username)) throw new RuntimeException('Username 3–50 karakter (huruf, angka, titik, strip, garis bawah).');
            if (!isset(RBAC_ROLES[$role])) throw new RuntimeException('Role tidak valid.');
            if ($role === 'super_admin' && !$isSuper) throw new RuntimeException('Hanya Super Admin yang dapat membuat Super Admin.');
            if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) throw new RuntimeException('Format email tidak valid.');
            if ($id > 0) {
                $old = pgTarget($pdo, $id);
                if ($id === (int)$me['id'] && ($status !== 'aktif' || $role !== $old['role'])) throw new RuntimeException('Anda tidak dapat menonaktifkan atau mengubah role akun sendiri.');
                if ($old['role'] === 'super_admin' && ($role !== 'super_admin' || $status !== 'aktif') && pgActiveSupers($pdo, $id) < 1) throw new RuntimeException('Harus tersisa minimal satu Super Admin aktif.');
                $dup = $pdo->prepare('SELECT id FROM admin WHERE username = ? AND id <> ?'); $dup->execute([$username, $id]);
                if ($dup->fetch()) throw new RuntimeException('Username sudah dipakai.');
                $pdo->prepare('UPDATE admin SET username=?, nama_lengkap=?, email=?, role=?, status=?, updated_at=NOW() WHERE id=?')->execute([$username, $nama ?: null, $email ?: null, $role, $status, $id]);
                if ($pass !== '') {
                    if (strlen($pass) < 8) throw new RuntimeException('Password minimal 8 karakter.');
                    $pdo->prepare('UPDATE admin SET password=? WHERE id=?')->execute([password_hash($pass, PASSWORD_DEFAULT), $id]);
                    adminLog($pdo, 'pengguna', 'reset_password', "admin #$id");
                }
                adminLog($pdo, 'pengguna', 'ubah_admin', "admin #$id role=$role status=$status");
                adminFlash('success', 'Administrator diperbarui.');
            } else {
                if (strlen($pass) < 8) throw new RuntimeException('Password awal minimal 8 karakter.');
                $dup = $pdo->prepare('SELECT id FROM admin WHERE username = ?'); $dup->execute([$username]);
                if ($dup->fetch()) throw new RuntimeException('Username sudah dipakai.');
                $pdo->prepare('INSERT INTO admin (username, password, nama_lengkap, email, role, status) VALUES (?,?,?,?,?,?)')->execute([$username, password_hash($pass, PASSWORD_DEFAULT), $nama ?: null, $email ?: null, $role, $status]);
                adminLog($pdo, 'pengguna', 'tambah_admin', "$username ($role)");
                adminFlash('success', 'Administrator ditambahkan.');
            }
        } elseif ($action === 'toggle') {
            $id = (int)($_POST['id'] ?? 0); $a = pgTarget($pdo, $id);
            if ($id === (int)$me['id']) throw new RuntimeException('Anda tidak dapat menonaktifkan akun sendiri.');
            $new = $a['status'] === 'aktif' ? 'nonaktif' : 'aktif';
            if ($new === 'nonaktif' && $a['role'] === 'super_admin' && pgActiveSupers($pdo, $id) < 1) throw new RuntimeException('Harus tersisa minimal satu Super Admin aktif.');
            $pdo->prepare('UPDATE admin SET status = ?, updated_at = NOW() WHERE id = ?')->execute([$new, $id]);
            adminLog($pdo, 'pengguna', 'status_admin', "admin #$id -> $new");
            adminFlash('success', 'Status akun diubah menjadi ' . $new . '.');
        } elseif ($action === 'unlock') {
            $id = (int)($_POST['id'] ?? 0); pgTarget($pdo, $id);
            $pdo->prepare('UPDATE admin SET failed_logins = 0, locked_until = NULL WHERE id = ?')->execute([$id]);
            adminFlash('success', 'Kunci akun dibuka.');
        } elseif ($action === 'perms') {
            if (!$isSuper) throw new RuntimeException('Hanya Super Admin yang dapat mengubah hak akses.');
            $role = (string)($_POST['role'] ?? '');
            if (!isset(RBAC_ROLES[$role]) || $role === 'super_admin') throw new RuntimeException('Role tidak valid.');
            $valid = []; foreach (RBAC_MODULES as $m => $_) { $valid[] = "$m.view"; $valid[] = "$m.edit"; }
            $sel = array_values(array_intersect($valid, array_map('strval', (array)($_POST['perm'] ?? []))));
            // izin edit otomatis menyertakan view
            foreach ($sel as $p) if (str_ends_with($p, '.edit')) $sel[] = substr($p, 0, -5) . '.view';
            $sel = array_values(array_unique($sel));
            $pdo->beginTransaction();
            $pdo->prepare('DELETE FROM role_permissions WHERE role_key = ?')->execute([$role]);
            $ins = $pdo->prepare('INSERT INTO role_permissions (role_key, permission) VALUES (?,?)');
            foreach ($sel as $p) $ins->execute([$role, $p]);
            $pdo->commit();
            adminLog($pdo, 'pengguna', 'ubah_hak_akses', "$role: " . implode(',', $sel));
            adminFlash('success', 'Hak akses role ' . RBAC_ROLES[$role][0] . ' disimpan.');
        } else throw new RuntimeException('Aksi tidak dikenali.');
    } catch (Throwable $ex) { if ($pdo->inTransaction()) $pdo->rollBack(); adminFlash('error', $ex->getMessage()); }
    adminRedirect('pengguna.php?tab=' . $tab . (!empty($_POST['role']) && ($_POST['action'] ?? '') === 'perms' ? '&role=' . urlencode((string)$_POST['role']) : ''));
}

$csrf = adminCsrfToken();
$admins = $pdo->query('SELECT * FROM admin ORDER BY id')->fetchAll();
$editRow = null;
if ((int)($_GET['edit'] ?? 0) > 0) foreach ($admins as $a) if ((int)$a['id'] === (int)$_GET['edit']) $editRow = $a;
$permRole = isset(RBAC_ROLES[$_GET['role'] ?? '']) && $_GET['role'] !== 'super_admin' ? $_GET['role'] : 'administrator';
$curPerms = rbacPermsForRole($pdo, $permRole);
?>
<div class="breadcrumb">Dashboard / Master Data / Pengguna & Administrator</div>
<div class="page-heading"><div><strong>Pengguna &amp; Administrator</strong><p>Kelola akun administrator, role, dan hak akses (RBAC). Akun pelanggan dikelola di menu Pelanggan.</p></div></div>
<div class="chips" style="margin-bottom:14px">
    <a class="chip-link <?=$tab==='admin'?'active':''?>" href="pengguna.php?tab=admin" data-nav>Administrator</a>
    <a class="chip-link <?=$tab==='akses'?'active':''?>" href="pengguna.php?tab=akses" data-nav>Hak Akses Role</a>
    <a class="chip-link <?=$tab==='login'?'active':''?>" href="pengguna.php?tab=login" data-nav>Riwayat Login</a>
</div>

<?php if ($tab === 'admin'): ?>
<div class="expense-layout">
<section class="panel form-panel">
    <div class="panel-head"><div class="panel-title"><?=$editRow ? 'Edit Administrator' : 'Tambah Administrator'?></div></div>
    <form method="post"><input type="hidden" name="csrf" value="<?=e($csrf)?>"><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?=(int)($editRow['id'] ?? 0)?>">
        <div class="form-group-grid">
            <div class="form-group"><label class="form-label">Username</label><input class="form-input" name="username" required maxlength="50" value="<?=e($editRow['username'] ?? '')?>"></div>
            <div class="form-group"><label class="form-label">Nama lengkap</label><input class="form-input" name="nama_lengkap" maxlength="100" value="<?=e($editRow['nama_lengkap'] ?? '')?>"></div>
            <div class="form-group"><label class="form-label">Email</label><input class="form-input" type="email" name="email" maxlength="120" value="<?=e($editRow['email'] ?? '')?>"></div>
            <div class="form-group"><label class="form-label">Role</label><select class="form-select" name="role"><?php foreach (RBAC_ROLES as $k => $r): if ($k === 'super_admin' && !$isSuper) continue; ?><option value="<?=e($k)?>" <?=($editRow['role'] ?? 'staff_pesanan')===$k?'selected':''?>><?=e($r[0])?></option><?php endforeach; ?></select></div>
            <div class="form-group"><label class="form-label">Status</label><select class="form-select" name="status"><option value="aktif" <?=($editRow['status'] ?? 'aktif')==='aktif'?'selected':''?>>Aktif</option><option value="nonaktif" <?=($editRow['status'] ?? '')==='nonaktif'?'selected':''?>>Nonaktif</option></select></div>
            <div class="form-group"><label class="form-label"><?=$editRow ? 'Password baru (kosongkan jika tidak diganti)' : 'Password awal (min. 8 karakter)'?></label><input class="form-input" type="password" name="password" autocomplete="new-password"></div>
        </div>
        <div class="form-actions"><?php if ($editRow): ?><a class="btn btn-ghost" href="pengguna.php" data-nav>Batal</a><?php endif; ?><button class="btn btn-primary" type="submit">Simpan</button></div>
    </form>
</section>
<section class="panel data-card"><div class="table-scroll"><table class="table-modern"><thead><tr><th>Akun</th><th>Role</th><th>Status</th><th>Login terakhir</th><th style="text-align:right">Aksi</th></tr></thead><tbody>
<?php foreach ($admins as $a): $locked = !empty($a['locked_until']) && strtotime($a['locked_until']) > time(); ?>
<tr><td><strong><?=e($a['username'])?></strong><br><small class="muted"><?=e($a['nama_lengkap'] ?: ($a['email'] ?: '—'))?></small></td>
<td><span class="tag-pill"><?=e(RBAC_ROLES[$a['role']][0] ?? $a['role'])?></span></td>
<td><span class="status <?=$a['status']==='aktif'?'completed':'cancelled'?>"><?=e($a['status'])?></span><?=$locked?' <span class="status warn">terkunci</span>':''?></td>
<td><?=$a['last_login_at'] ? e(date('d M Y H:i', strtotime($a['last_login_at']))) : '—'?></td>
<td><div class="row-actions"><a class="icon-action" href="pengguna.php?edit=<?=(int)$a['id']?>" data-nav title="Edit"><?=adminIcon('edit')?></a>
<?php if ((int)$a['id'] !== (int)$me['id']): ?><form method="post" data-confirm="Ubah status akun <?=e($a['username'])?>?" data-confirm-title="Status Akun" data-confirm-ok="Ya"><input type="hidden" name="csrf" value="<?=e($csrf)?>"><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?=(int)$a['id']?>"><button class="btn btn-ghost btn-sm" type="submit"><?=$a['status']==='aktif'?'Nonaktifkan':'Aktifkan'?></button></form><?php endif; ?>
<?php if ($locked): ?><form method="post"><input type="hidden" name="csrf" value="<?=e($csrf)?>"><input type="hidden" name="action" value="unlock"><input type="hidden" name="id" value="<?=(int)$a['id']?>"><button class="btn btn-ghost btn-sm" type="submit">Buka kunci</button></form><?php endif; ?></div></td></tr>
<?php endforeach; ?></tbody></table></div></section>
</div>

<?php elseif ($tab === 'akses'): ?>
<section class="panel data-card" style="padding:18px">
    <form method="get" class="filter-bar"><input type="hidden" name="tab" value="akses"><select class="filter-select" name="role" onchange="this.form.submit()"><?php foreach (RBAC_ROLES as $k => $r): if ($k === 'super_admin') continue; ?><option value="<?=e($k)?>" <?=$permRole===$k?'selected':''?>><?=e($r[0])?></option><?php endforeach; ?></select></form>
    <p class="muted"><?=e(RBAC_ROLES[$permRole][1])?> Super Admin selalu memiliki akses penuh dan tidak dapat diubah.</p>
    <form method="post"><input type="hidden" name="csrf" value="<?=e($csrf)?>"><input type="hidden" name="action" value="perms"><input type="hidden" name="role" value="<?=e($permRole)?>">
    <div class="table-scroll"><table class="table-modern"><thead><tr><th>Modul</th><th>Lihat</th><th>Ubah (tambah/edit/hapus)</th></tr></thead><tbody>
    <?php foreach (RBAC_MODULES as $m => $label): ?><tr><td><?=e($label)?></td>
    <td><input type="checkbox" name="perm[]" value="<?=e($m)?>.view" <?=in_array("$m.view", $curPerms, true)?'checked':''?> <?=$isSuper?'':'disabled'?>></td>
    <td><input type="checkbox" name="perm[]" value="<?=e($m)?>.edit" <?=in_array("$m.edit", $curPerms, true)?'checked':''?> <?=$isSuper?'':'disabled'?>></td></tr><?php endforeach; ?>
    </tbody></table></div>
    <?php if ($isSuper): ?><div class="form-actions"><button class="btn btn-primary" type="submit">Simpan Hak Akses</button></div><?php else: ?><p class="muted">Hanya Super Admin yang dapat mengubah hak akses.</p><?php endif; ?>
    </form>
</section>

<?php else:
    $hist = $pdo->query('SELECT * FROM admin_login_history ORDER BY id DESC LIMIT 200')->fetchAll(); ?>
<section class="panel data-card"><div class="table-scroll"><table class="table-modern"><thead><tr><th>Waktu</th><th>Username</th><th>Hasil</th><th>IP</th><th>Perangkat</th></tr></thead><tbody>
<?php if ($hist): foreach ($hist as $h): ?><tr><td><?=e(date('d M Y H:i:s', strtotime($h['created_at'])))?></td><td><?=e($h['username'])?></td><td><span class="status <?=$h['sukses']?'completed':'cancelled'?>"><?=$h['sukses']?'Berhasil':'Gagal'?></span></td><td><?=e($h['ip'])?></td><td><small class="muted"><?=e(mb_substr((string)$h['user_agent'], 0, 60))?></small></td></tr><?php endforeach; else: ?><tr><td colspan="5"><div class="empty-state"><strong>Belum ada riwayat login.</strong></div></td></tr><?php endif; ?>
</tbody></table></div></section>
<?php endif; ?>
<?php require __DIR__ . '/_footer.php'; ?>
