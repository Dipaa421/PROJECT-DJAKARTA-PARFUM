<?php
$activePage = 'pengumuman';
$pageTitle = 'Pengumuman';
require __DIR__ . '/_header.php';   // login admin + RBAC (GET=pengumuman.view, POST=pengumuman.edit)

const ANN_STATUS = ['draft' => 'Draft', 'terbit' => 'Terbit', 'arsip' => 'Arsip'];
$ready = shopHasTable($pdo, 'announcements') && shopColumnExists($pdo, 'notifications', 'id_pengumuman');

if ($ready && $_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        adminRequirePostCsrf();
        $action = (string)($_POST['action'] ?? '');
        $id = (int)($_POST['id'] ?? 0);
        $adminId = (int)($_SESSION['admin_id'] ?? 0);
        $cur = null;
        if ($id > 0) {
            $q = $pdo->prepare('SELECT * FROM announcements WHERE id = ?'); $q->execute([$id]); $cur = $q->fetch();
            if (!$cur) throw new RuntimeException('Pengumuman tidak ditemukan.');
        }

        if ($action === 'save' || $action === 'publish_new') {
            if ($cur && $cur['kunci'] !== null) throw new RuntimeException('Pengumuman otomatis tidak dapat diedit; arsipkan saja bila tidak diperlukan.');
            $kat = (string)($_POST['kategori'] ?? '');
            $judul = trim((string)($_POST['judul'] ?? ''));
            $isi = trim((string)($_POST['isi'] ?? ''));
            $linkIn = trim((string)($_POST['link'] ?? ''));
            if (!in_array($kat, SHOP_ANNOUNCE_KATEGORI, true)) throw new RuntimeException('Pilih kategori pengumuman.');
            if ($judul === '' || mb_strlen($judul) > 150) throw new RuntimeException('Judul wajib diisi (maksimal 150 karakter).');
            if ($isi === '' || mb_strlen($isi) > 500) throw new RuntimeException('Isi wajib diisi (maksimal 500 karakter).');
            $link = null;
            if ($linkIn !== '') {
                $link = shopSafeInternalLink($linkIn);
                if ($link === null) throw new RuntimeException('Link tujuan harus halaman internal, contoh: katalog.php atau user/kontakkami.php.');
            }
            if ($cur && $cur['status'] === 'arsip') throw new RuntimeException('Pengumuman yang diarsipkan tidak dapat diubah.');
            if ($cur) {
                $pdo->prepare('UPDATE announcements SET kategori=?, judul=?, isi=?, link=?, diubah_oleh=?, updated_at=NOW() WHERE id=?')->execute([$kat, $judul, $isi, $link, $adminId, $id]);
            } else {
                $pdo->prepare("INSERT INTO announcements (kategori, judul, isi, link, status, dibuat_oleh) VALUES (?,?,?,?, 'draft', ?)")->execute([$kat, $judul, $isi, $link, $adminId]);
                $id = (int)$pdo->lastInsertId();
            }
            $wantPublish = $action === 'publish_new' || ($cur && $cur['status'] === 'terbit');
            if ($wantPublish) {
                $r = shopAnnouncementPublish($pdo, $id, $adminId, !empty($_POST['renotify']));
                adminLog($pdo, 'pengumuman', 'terbit', "#$id $judul");
                adminFlash($r['ok'] ? 'success' : 'error', $r['message']);
            } else {
                adminLog($pdo, 'pengumuman', 'simpan_draft', "#$id $judul");
                adminFlash('success', 'Draf pengumuman disimpan. Belum dikirim ke pelanggan.');
            }
        } elseif ($action === 'publish') {
            if (!$cur || $cur['status'] === 'arsip') throw new RuntimeException('Pengumuman tidak dapat diterbitkan.');
            $r = shopAnnouncementPublish($pdo, $id, $adminId, !empty($_POST['renotify']));
            adminLog($pdo, 'pengumuman', 'terbit', '#' . $id . ' ' . $cur['judul']);
            adminFlash($r['ok'] ? 'success' : 'error', $r['message']);
        } elseif ($action === 'archive') {
            if (!$cur) throw new RuntimeException('Pengumuman tidak ditemukan.');
            $pdo->prepare("UPDATE announcements SET status='arsip', diubah_oleh=?, updated_at=NOW() WHERE id=?")->execute([$adminId, $id]);
            adminLog($pdo, 'pengumuman', 'arsip', '#' . $id . ' ' . $cur['judul']);
            adminFlash('success', 'Pengumuman diarsipkan. Notifikasi yang sudah diterima pelanggan tidak ditarik.');
        } else {
            throw new RuntimeException('Aksi tidak dikenali.');
        }
    } catch (Throwable $ex) {
        adminFlash('error', $ex instanceof RuntimeException ? $ex->getMessage() : 'Perubahan gagal disimpan karena gangguan sistem.');
        if (!($ex instanceof RuntimeException)) error_log('admin/pengumuman: ' . $ex->getMessage());
    }
    adminRedirect('pengumuman.php');
}

$edit = null;
$rows = [];
$statusFilter = isset(ANN_STATUS[$_GET['status'] ?? '']) ? $_GET['status'] : '';
if ($ready) {
    if (isset($_GET['edit'])) {
        $q = $pdo->prepare('SELECT * FROM announcements WHERE id = ? AND kunci IS NULL AND status <> ?'); $q->execute([(int)$_GET['edit'], 'arsip']); $edit = $q->fetch() ?: null;
    }
    $sql = 'SELECT * FROM announcements'; $par = [];
    if ($statusFilter !== '') { $sql .= ' WHERE status = ?'; $par[] = $statusFilter; }
    $q = $pdo->prepare($sql . ' ORDER BY id DESC LIMIT 200'); $q->execute($par); $rows = $q->fetchAll();
}
$showForm = $ready && ($edit !== null || isset($_GET['baru']));
$csrf = adminCsrfToken();
$f = fn(string $k, string $d = '') => $edit ? (string)($edit[$k] ?? $d) : $d;
?>
<?php if (!empty($flashItems)): ?><div data-flash="<?=e(json_encode($flashItems, JSON_UNESCAPED_UNICODE))?>" hidden></div><?php endif; ?>
<div class="breadcrumb">Dashboard / Pemasaran / Pengumuman</div>
<div class="page-heading"><div><strong>Pengumuman &amp; Notifikasi Pelanggan</strong><p>Kirim informasi penting ke pusat notifikasi seluruh pelanggan (jam operasional, libur, promo, menu baru). Menerbitkan ulang atau mengedit tidak menggandakan notifikasi.</p></div>
    <?php if ($ready && !$showForm && rbacCan('pengumuman.edit')): ?><div class="heading-actions"><a class="btn btn-primary" href="pengumuman.php?baru=1" data-nav><?=adminIcon('plus')?>Buat Pengumuman</a></div><?php endif; ?></div>

<?php if (!$ready): ?>
<section class="panel data-card"><div class="empty-state"><strong>Tabel pengumuman belum tersedia.</strong>Jalankan <code>migrations/20261111_notifikasi_pengumuman.sql</code> pada database <code>db_parfum</code> (lihat docs/INSTALASI-XAMPP.md).</div></section>
<?php else: ?>

<?php if ($showForm && rbacCan('pengumuman.edit')): $isPub = $edit && $edit['status'] === 'terbit'; ?>
<section class="panel form-panel" style="margin-bottom:13px">
    <div class="panel-head"><div class="panel-title-wrap"><span class="panel-title-icon"><?=adminIcon('bell')?></span><div><div class="panel-title"><?=$edit ? 'Edit Pengumuman' : 'Pengumuman Baru'?></div><div class="panel-sub"><?=$isPub ? 'Sudah terbit: perubahan memperbarui teks notifikasi yang sudah terkirim.' : 'Simpan sebagai draf, atau langsung terbitkan ke semua pelanggan.'?></div></div></div></div>
    <form method="post" novalidate>
        <input type="hidden" name="csrf" value="<?=e($csrf)?>"><input type="hidden" name="id" value="<?=$edit ? (int)$edit['id'] : 0?>">
        <div class="form-group-grid">
            <div class="form-group"><label class="form-label" for="kategori">Kategori</label>
                <select class="form-select" id="kategori" name="kategori" required>
                    <?php foreach (SHOP_ANNOUNCE_KATEGORI as $k): ?><option value="<?=e($k)?>" <?=$f('kategori', 'toko') === $k ? 'selected' : ''?>><?=e(SHOP_NOTIF_KATEGORI[$k])?></option><?php endforeach; ?>
                </select></div>
            <div class="form-group"><label class="form-label" for="link">Link tujuan (opsional)</label><input class="form-input" id="link" name="link" maxlength="255" value="<?=e($f('link'))?>" placeholder="katalog.php atau user/kontakkami.php"><div class="form-hint">Hanya halaman internal situs ini.</div></div>
            <div class="form-group full"><label class="form-label" for="judul">Judul</label><input class="form-input" id="judul" name="judul" maxlength="150" required value="<?=e($f('judul'))?>" placeholder="Contoh: Toko tutup lebih awal Jumat ini"></div>
            <div class="form-group full"><label class="form-label" for="isi">Isi pengumuman</label><textarea class="form-input" id="isi" name="isi" rows="4" maxlength="500" required placeholder="Maksimal 500 karakter."><?=e($f('isi'))?></textarea></div>
            <?php if ($isPub): ?><div class="form-group full"><label><input type="checkbox" name="renotify" value="1"> Beritahu ulang semua pelanggan (tampil lagi sebagai belum dibaca)</label><div class="form-hint">Kosongkan untuk koreksi kecil: teks diperbarui diam-diam tanpa notifikasi baru.</div></div><?php endif; ?>
        </div>
        <div class="form-actions">
            <a class="btn btn-ghost" href="pengumuman.php" data-nav>Batal</a>
            <?php if ($isPub): ?><button class="btn btn-primary" type="submit" name="action" value="save"><?=adminIcon('check')?>Simpan Perubahan</button>
            <?php else: ?><button class="btn btn-ghost" type="submit" name="action" value="save">Simpan Draf</button><button class="btn btn-primary" type="submit" name="action" value="publish_new" data-confirm="Terbitkan pengumuman ini ke seluruh pelanggan sekarang?" data-confirm-title="Terbitkan Pengumuman" data-confirm-ok="Terbitkan"><?=adminIcon('check')?>Terbitkan</button><?php endif; ?>
        </div>
    </form>
</section>
<?php endif; ?>

<section class="panel data-card">
    <div class="toolbar"><form class="filter-bar toolbar-left" method="get" data-autosubmit>
        <select class="filter-select" name="status" aria-label="Filter status"><option value="">Semua status</option><?php foreach (ANN_STATUS as $k => $l): ?><option value="<?=e($k)?>" <?=$statusFilter === $k ? 'selected' : ''?>><?=e($l)?></option><?php endforeach; ?></select>
        <?php if ($statusFilter !== ''): ?><a class="btn btn-ghost btn-sm" href="pengumuman.php" data-nav>Reset</a><?php endif; ?>
    </form><div class="toolbar-right"><span class="muted"><?=count($rows)?> pengumuman</span></div></div>
    <div class="table-scroll"><table class="table-modern"><thead><tr><th>Judul</th><th>Kategori</th><th>Status</th><th>Terkirim</th><th>Terakhir dikirim</th><th style="text-align:right">Aksi</th></tr></thead><tbody>
    <?php if ($rows): foreach ($rows as $r): $s = $r['status']; $auto = $r['kunci'] !== null; ?>
        <tr>
            <td style="max-width:360px"><strong><?=e($r['judul'])?></strong><?php if ($auto): ?> <span class="muted">· otomatis</span><?php endif; ?><br><small class="muted"><?=e(mb_strimwidth((string)$r['isi'], 0, 110, '…'))?></small></td>
            <td><?=e(SHOP_NOTIF_KATEGORI[$r['kategori']] ?? $r['kategori'])?></td>
            <td><span class="order-status <?=$s === 'terbit' ? 'completed' : ($s === 'draft' ? 'pending' : 'cancelled')?>"><?=e(ANN_STATUS[$s] ?? $s)?></span></td>
            <td><?=(int)$r['jumlah_terkirim']?></td>
            <td><?=$r['dikirim_at'] ? e(date('d M Y H:i', strtotime($r['dikirim_at']))) : '<span class="muted">—</span>'?></td>
            <td><div class="row-actions">
                <?php if (rbacCan('pengumuman.edit') && $s !== 'arsip'): ?>
                    <?php if (!$auto): ?><a class="btn btn-ghost btn-sm" href="pengumuman.php?edit=<?=(int)$r['id']?>" data-nav><?=adminIcon('edit')?>Edit</a><?php endif; ?>
                    <?php if ($s === 'draft'): ?><form method="post" data-confirm="Terbitkan &quot;<?=e($r['judul'])?>&quot; ke seluruh pelanggan?" data-confirm-title="Terbitkan Pengumuman" data-confirm-ok="Terbitkan"><input type="hidden" name="csrf" value="<?=e($csrf)?>"><input type="hidden" name="id" value="<?=(int)$r['id']?>"><input type="hidden" name="action" value="publish"><button class="btn btn-primary btn-sm" type="submit">Terbitkan</button></form><?php endif; ?>
                    <form method="post" data-confirm="Arsipkan &quot;<?=e($r['judul'])?>&quot;? Notifikasi yang sudah diterima pelanggan tidak ditarik." data-confirm-title="Arsipkan Pengumuman" data-confirm-ok="Arsipkan"><input type="hidden" name="csrf" value="<?=e($csrf)?>"><input type="hidden" name="id" value="<?=(int)$r['id']?>"><input type="hidden" name="action" value="archive"><button class="btn btn-ghost btn-sm" type="submit">Arsipkan</button></form>
                <?php endif; ?>
            </div></td>
        </tr>
    <?php endforeach; else: ?><tr><td colspan="6"><div class="empty-state"><strong>Belum ada pengumuman.</strong>Buat pengumuman pertama untuk pelanggan.</div></td></tr><?php endif; ?>
    </tbody></table></div>
</section>
<?php endif; ?>
<?php require __DIR__ . '/_footer.php'; ?>
