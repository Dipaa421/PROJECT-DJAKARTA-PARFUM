<?php
$activePage = 'pelanggan';
$pageTitle = 'Manajemen Pelanggan';
require __DIR__ . '/_header.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $back = 'pelanggan.php'; $id = (int)($_POST['id'] ?? 0);
    try {
        adminRequirePostCsrf();
        $action = (string)($_POST['action'] ?? ''); $id = (int)($_POST['id'] ?? 0);
        if ($action === 'save') {
            $username = trim((string)($_POST['username'] ?? '')); $nama = trim((string)($_POST['nama'] ?? '')); $alamat = trim((string)($_POST['alamat'] ?? ''));
            $email = trim((string)($_POST['email'] ?? '')); $hp = preg_replace('/[\s\-().]+/', '', (string)($_POST['no_hp'] ?? '')); $pass = (string)($_POST['password'] ?? '');
            if (!preg_match('/^[A-Za-z0-9_.-]{3,25}$/', $username)) throw new RuntimeException('Username 3–25 karakter (huruf, angka, titik, strip, garis bawah).');
            if ($nama === '' || mb_strlen($nama) > 100) throw new RuntimeException('Nama wajib diisi (maks 100 karakter).');
            if ($alamat === '' || mb_strlen($alamat) > 255) throw new RuntimeException('Alamat wajib diisi (maks 255 karakter).');
            if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) throw new RuntimeException('Format email tidak valid.');
            if ($hp !== '' && !preg_match('/^\+?[0-9]{9,15}$/', $hp)) throw new RuntimeException('Nomor HP tidak valid.');
            $dup = $pdo->prepare('SELECT id_user FROM `user` WHERE username = ? AND id_user <> ?'); $dup->execute([$username, $id]);
            if ($dup->fetch()) throw new RuntimeException('Username sudah dipakai pelanggan lain.');
            if ($id > 0) {
                $pdo->prepare('UPDATE `user` SET username=?, nama=?, alamat=?, email=?, no_hp=? WHERE id_user=?')->execute([$username, $nama, $alamat, $email ?: null, $hp ?: null, $id]);
                if ($pass !== '') { if (strlen($pass) < 8) throw new RuntimeException('Password minimal 8 karakter.'); $pdo->prepare('UPDATE `user` SET password=? WHERE id_user=?')->execute([password_hash($pass, PASSWORD_DEFAULT), $id]); }
                adminLog($pdo, 'pelanggan', 'ubah', "user #$id");
                adminFlash('success', 'Data pelanggan diperbarui.'); $back = 'pelanggan.php?id=' . $id;
            } else {
                if (strlen($pass) < 8) throw new RuntimeException('Password awal minimal 8 karakter.');
                $pdo->prepare('INSERT INTO `user` (username, nama, alamat, email, no_hp, password, status, created_at) VALUES (?,?,?,?,?,?,?,NOW())')->execute([$username, $nama, $alamat, $email ?: null, $hp ?: null, password_hash($pass, PASSWORD_DEFAULT), 'aktif']);
                adminLog($pdo, 'pelanggan', 'tambah', $username);
                adminFlash('success', 'Pelanggan ditambahkan.');
            }
        } elseif ($action === 'toggle') {
            $pdo->prepare("UPDATE `user` SET status = IF(status='aktif','nonaktif','aktif') WHERE id_user = ?")->execute([$id]);
            adminLog($pdo, 'pelanggan', 'status', "user #$id"); adminFlash('success', 'Status pelanggan diubah.');
        } elseif ($action === 'delete') {
            $n = $pdo->prepare('SELECT COUNT(*) FROM orders WHERE id_user = ?'); $n->execute([$id]);
            if ((int)$n->fetchColumn() > 0) throw new RuntimeException('Pelanggan memiliki riwayat pesanan, tidak dapat dihapus. Nonaktifkan akunnya agar riwayat keuangan tetap utuh.');
            $pdo->prepare('DELETE FROM `user` WHERE id_user = ?')->execute([$id]);
            adminLog($pdo, 'pelanggan', 'hapus', "user #$id"); adminFlash('success', 'Pelanggan dihapus.');
        } else throw new RuntimeException('Aksi tidak dikenali.');
    } catch (Throwable $ex) { adminFlash('error', $ex->getMessage()); $back = $id > 0 ? 'pelanggan.php?id=' . $id : 'pelanggan.php'; }
    adminRedirect($back);
}
$csrf = adminCsrfToken();
$detail = null;
if ((int)($_GET['id'] ?? 0) > 0) { $st = $pdo->prepare('SELECT * FROM `user` WHERE id_user = ?'); $st->execute([(int)$_GET['id']]); $detail = $st->fetch() ?: null; }
$editRow = ($detail && isset($_GET['edit'])) ? $detail : null;
?>
<div class="breadcrumb">Dashboard / Master Data / Pelanggan</div>
<div class="page-heading"><div><strong>Manajemen Pelanggan</strong><p>Akun pelanggan terhubung ke riwayat pesanan dan CRM. Password tidak pernah ditampilkan.</p></div></div>

<?php if ($detail && !$editRow):
    $uid = (int)$detail['id_user'];
    $orders = $pdo->prepare('SELECT o.*, (SELECT p.status FROM payments p WHERE p.order_id = o.id_order ORDER BY p.id DESC LIMIT 1) pay FROM orders o WHERE o.id_user = ? ORDER BY o.id_order DESC LIMIT 100'); $orders->execute([$uid]); $orders = $orders->fetchAll();
    $tot = $pdo->prepare('SELECT COUNT(*) n, COALESCE(SUM(o.total_bayar),0) t FROM orders o WHERE o.id_user = ? AND ' . erpRevenueCond('o')); $tot->execute([$uid]); $tot = $tot->fetch();
    $act = $pdo->prepare('SELECT jenis, ringkasan, created_at FROM crm_interactions WHERE user_id = ? ORDER BY id DESC LIMIT 10'); $act->execute([$uid]); $act = $act->fetchAll(); ?>
<p><a href="pelanggan.php" data-nav>← Semua pelanggan</a></p>
<section class="kpi-grid">
<?=adminKpi('Total Transaksi (lunas)', formatRupiah($tot['t']), 'wallet', 'green', (int)$tot['n'] . ' pesanan')?>
<?=adminKpi('Total Pesanan', (string)count($orders), 'cart', 'brown', 'Semua status')?>
</section>
<div class="expense-layout">
<section class="panel form-panel"><div class="panel-head"><div class="panel-title"><?=e($detail['nama'])?></div></div>
<p>@<?=e($detail['username'])?><br><?=e($detail['email'] ?: '—')?><br><?=e($detail['no_hp'] ?: '—')?><br><?=e($detail['alamat'])?><br><small class="muted">Daftar: <?=e($detail['created_at'] ?: '—')?> · Status: <?=e($detail['status'])?></small></p>
<div class="form-actions"><a class="btn btn-ghost" href="pelanggan.php?id=<?=$uid?>&edit=1" data-nav>Edit</a>
<form method="post" data-confirm="Ubah status akun pelanggan?" data-confirm-ok="Ya"><input type="hidden" name="csrf" value="<?=e($csrf)?>"><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?=$uid?>"><button class="btn btn-ghost"><?=$detail['status']==='aktif'?'Nonaktifkan':'Aktifkan'?></button></form>
<a class="btn btn-ghost" href="crm.php?user=<?=$uid?>" data-nav>Buka di CRM</a></div>
<h4>Interaksi terbaru</h4><?php foreach ($act as $a): ?><p><small><?=e(date('d M Y', strtotime($a['created_at'])))?> · <b><?=e($a['jenis'])?></b>: <?=e($a['ringkasan'])?></small></p><?php endforeach; if (!$act) echo '<p class="muted">Belum ada interaksi.</p>'; ?></section>
<section class="panel data-card"><div class="table-scroll"><table class="table-modern"><thead><tr><th>Kode</th><th>Tanggal</th><th>Total</th><th>Pembayaran</th><th>Status</th></tr></thead><tbody>
<?php foreach ($orders as $o): ?><tr><td><a href="pesanan_detail.php?id=<?=(int)$o['id_order']?>" data-nav><?=e($o['kode_pesanan'])?></a></td><td><?=e(date('d M Y H:i', strtotime($o['created_at'])))?></td><td><?=formatRupiah($o['total_bayar'])?></td><td><?=e($o['pay'] ?? '—')?></td><td><span class="status <?=e(adminOrderStatusClass($o['status']))?>"><?=e($o['status'])?></span></td></tr>
<?php endforeach; if (!$orders) echo '<tr><td colspan="5"><div class="empty-state"><strong>Belum ada pesanan.</strong></div></td></tr>'; ?></tbody></table></div></section></div>

<?php else:
    $q = trim((string)($_GET['q'] ?? '')); $sf = $_GET['status'] ?? '';
    $sql = 'SELECT u.*, (SELECT COUNT(*) FROM orders o WHERE o.id_user = u.id_user) n_order,
            (SELECT COALESCE(SUM(o.total_bayar),0) FROM orders o WHERE o.id_user = u.id_user AND ' . erpRevenueCond('o') . ') total
            FROM `user` u WHERE 1=1'; $pr = [];
    if ($q !== '') { $sql .= ' AND (u.nama LIKE ? OR u.username LIKE ? OR u.email LIKE ?)'; $l = '%' . $q . '%'; array_push($pr, $l, $l, $l); }
    if (in_array($sf, ['aktif', 'nonaktif'], true)) { $sql .= ' AND u.status = ?'; $pr[] = $sf; }
    $st = $pdo->prepare($sql . ' ORDER BY u.id_user DESC LIMIT 300'); $st->execute($pr); $rows = $st->fetchAll(); ?>
<div class="expense-layout">
<section class="panel form-panel"><div class="panel-head"><div class="panel-title"><?=$editRow?'Edit Pelanggan':'Tambah Pelanggan'?></div></div>
<form method="post" autocomplete="off"><input type="hidden" name="csrf" value="<?=e($csrf)?>"><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?=(int)($editRow['id_user'] ?? 0)?>">
<div class="form-group-grid">
<div class="form-group"><label class="form-label">Username</label><input class="form-input" name="username" required maxlength="25" value="<?=e($editRow['username'] ?? '')?>"></div>
<div class="form-group"><label class="form-label">Nama</label><input class="form-input" name="nama" required maxlength="100" value="<?=e($editRow['nama'] ?? '')?>"></div>
<div class="form-group"><label class="form-label">Email</label><input class="form-input" type="email" name="email" maxlength="120" value="<?=e($editRow['email'] ?? '')?>"></div>
<div class="form-group"><label class="form-label">No. HP</label><input class="form-input" name="no_hp" maxlength="25" value="<?=e($editRow['no_hp'] ?? '')?>"></div>
<div class="form-group full"><label class="form-label">Alamat</label><input class="form-input" name="alamat" required maxlength="255" value="<?=e($editRow['alamat'] ?? '')?>"></div>
<div class="form-group full"><label class="form-label"><?=$editRow?'Password baru (kosongkan jika tidak diganti)':'Password awal (min. 8 karakter)'?></label><input class="form-input" type="password" name="password" autocomplete="new-password"></div></div>
<div class="form-actions"><?php if ($editRow): ?><a class="btn btn-ghost" href="pelanggan.php?id=<?=(int)$editRow['id_user']?>" data-nav>Batal</a><?php endif; ?><button class="btn btn-primary">Simpan</button></div></form></section>
<section class="panel data-card">
<form class="filter-bar" method="get" style="padding:12px"><input class="filter-input" type="search" name="q" value="<?=e($q)?>" placeholder="Cari nama/username/email"><select class="filter-select" name="status"><option value="">Semua</option><option value="aktif" <?=$sf==='aktif'?'selected':''?>>Aktif</option><option value="nonaktif" <?=$sf==='nonaktif'?'selected':''?>>Nonaktif</option></select><button class="btn btn-ghost btn-sm">Cari</button></form>
<div class="table-scroll"><table class="table-modern"><thead><tr><th>Pelanggan</th><th>Kontak</th><th>Pesanan</th><th>Total (lunas)</th><th>Status</th><th>Aksi</th></tr></thead><tbody>
<?php foreach ($rows as $r): ?><tr><td><strong><?=e($r['nama'])?></strong><br><small class="muted">@<?=e($r['username'])?> · #<?=(int)$r['id_user']?></small></td><td><small><?=e($r['email'] ?: '—')?><br><?=e($r['no_hp'] ?: '—')?></small></td><td><?=(int)$r['n_order']?></td><td><?=formatRupiah($r['total'])?></td><td><span class="status <?=$r['status']==='aktif'?'completed':'cancelled'?>"><?=e($r['status'])?></span></td>
<td><div class="row-actions"><a class="icon-action" href="pelanggan.php?id=<?=(int)$r['id_user']?>" data-nav title="Detail"><?=adminIcon('search')?></a><a class="icon-action" href="pelanggan.php?id=<?=(int)$r['id_user']?>&edit=1" data-nav title="Edit"><?=adminIcon('edit')?></a>
<form method="post" data-confirm="Hapus pelanggan <?=e($r['nama'])?>? Ditolak bila memiliki riwayat pesanan." data-confirm-danger="1"><input type="hidden" name="csrf" value="<?=e($csrf)?>"><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?=(int)$r['id_user']?>"><button class="btn btn-ghost btn-sm">Hapus</button></form></div></td></tr>
<?php endforeach; if (!$rows): ?><tr><td colspan="6"><div class="empty-state"><strong>Belum ada pelanggan.</strong></div></td></tr><?php endif; ?></tbody></table></div></section></div>
<?php endif; ?>
<?php require __DIR__ . '/_footer.php'; ?>
