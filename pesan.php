<?php
$activePage = 'pesan';
$pageTitle = 'Pesan Masuk';
require __DIR__ . '/_header.php';   // login admin + RBAC (GET=pesan.view, POST=pesan.edit)
require_once __DIR__ . '/../includes/contact_messages.php';

$ready = shopHasTable($pdo, 'contact_messages') && shopHasTable($pdo, 'contact_replies');
$adminId = (int)($_SESSION['admin_id'] ?? 0);
$adminName = (string)($_SESSION['admin_username'] ?? 'admin');
$canEdit = rbacCan('pesan.edit');

if ($ready && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $back = 'pesan.php';
    try {
        adminRequirePostCsrf();
        $action = (string)($_POST['action'] ?? '');
        $id = (int)($_POST['id'] ?? 0);
        $q = $pdo->prepare('SELECT * FROM contact_messages WHERE id = ?'); $q->execute([$id]); $m = $q->fetch();
        if (!$m) throw new RuntimeException('Pesan tidak ditemukan.');
        $back = 'pesan.php?id=' . $id;

        if ($action === 'status') {
            $new = (string)($_POST['status'] ?? '');
            if (!isset(CONTACT_STATUS[$new])) throw new RuntimeException('Status tidak valid.');
            $pdo->prepare('UPDATE contact_messages SET status = ?, dibaca_at = COALESCE(dibaca_at, IF(? <> \'baru\', NOW(), NULL)), dibaca_oleh = COALESCE(dibaca_oleh, IF(? <> \'baru\', ?, NULL)), updated_at = NOW() WHERE id = ?')
                ->execute([$new, $new, $new, $adminId ?: null, $id]);
            adminLog($pdo, 'pesan', 'Ubah status pesan', '#' . $id . ' → ' . $new);
            adminFlash('success', 'Status pesan diubah menjadi ' . CONTACT_STATUS[$new] . '.');
            if ($new === 'arsip') $back = 'pesan.php';
        } elseif ($action === 'note') {
            $note = trim((string)($_POST['catatan_admin'] ?? ''));
            if (mb_strlen($note) > 2000) throw new RuntimeException('Catatan maksimal 2000 karakter.');
            $pdo->prepare('UPDATE contact_messages SET catatan_admin = ?, updated_at = NOW() WHERE id = ?')->execute([$note !== '' ? $note : null, $id]);
            adminLog($pdo, 'pesan', 'Catatan pesan', '#' . $id);
            adminFlash('success', 'Catatan admin disimpan.');
        } elseif ($action === 'reply') {
            $isi = trim(str_replace("\r", '', (string)($_POST['isi'] ?? '')));
            if (mb_strlen($isi) < 5) throw new RuntimeException('Balasan terlalu singkat.');
            if (mb_strlen($isi) > 5000) throw new RuntimeException('Balasan maksimal 5000 karakter.');
            $mail = !empty($_POST['kirim_email'])
                ? contactSendMail($m['email'], 'Re: ' . $m['subjek'], $isi . "\n\n--\nDjakarta Parfum\n\n> Pesan kamu (" . date('d M Y', strtotime($m['created_at'])) . "):\n> " . str_replace("\n", "\n> ", $m['pesan']))
                : ['status' => 'tidak_dikirim', 'error' => 'Tidak dikirim lewat email (dipilih admin)'];
            $pdo->beginTransaction();
            $pdo->prepare('INSERT INTO contact_replies (message_id, admin_id, admin_nama, isi, email_status, email_error) VALUES (?,?,?,?,?,?)')
                ->execute([$id, $adminId ?: null, mb_substr($adminName, 0, 60), $isi, $mail['status'], $mail['error'] ? mb_substr($mail['error'], 0, 255) : null]);
            $pdo->prepare("UPDATE contact_messages SET status = 'dibalas', dibalas_at = NOW(), dibaca_at = COALESCE(dibaca_at, NOW()), dibaca_oleh = COALESCE(dibaca_oleh, ?), updated_at = NOW() WHERE id = ?")->execute([$adminId ?: null, $id]);
            $pdo->commit();
            adminLog($pdo, 'pesan', 'Balas pesan', '#' . $id . ' email=' . $mail['status']);
            adminFlash($mail['status'] === 'gagal' ? 'error' : 'success', 'Balasan tersimpan. ' . [
                'terkirim' => 'Email notifikasi dikirim ke ' . $m['email'] . '.',
                'gagal' => 'Email GAGAL dikirim (' . $mail['error'] . '); hubungi pelanggan lewat cara lain.',
                'tidak_dikirim' => 'Email tidak dikirim (' . $mail['error'] . ').',
            ][$mail['status']]);
        } else throw new RuntimeException('Aksi tidak dikenali.');
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        adminFlash('error', $ex->getMessage());
    }
    adminRedirect($back);
}

$csrf = adminCsrfToken();
$detail = null; $replies = []; $rows = []; $counts = ['baru' => 0, 'dibaca' => 0, 'dibalas' => 0, 'arsip' => 0];
$statusFilter = (string)($_GET['status'] ?? '');
$search = trim((string)($_GET['q'] ?? ''));
if ($ready) {
    $did = (int)($_GET['id'] ?? 0);
    if ($did > 0) {
        $q = $pdo->prepare('SELECT * FROM contact_messages WHERE id = ?'); $q->execute([$did]); $detail = $q->fetch() ?: null;
        if ($detail && $detail['status'] === 'baru' && $canEdit) {   // membuka pesan = menandai sudah dibaca
            $pdo->prepare("UPDATE contact_messages SET status = 'dibaca', dibaca_at = NOW(), dibaca_oleh = ?, updated_at = NOW() WHERE id = ? AND status = 'baru'")->execute([$adminId ?: null, $did]);
            $detail['status'] = 'dibaca'; $detail['dibaca_at'] = date('Y-m-d H:i:s');
        }
        if ($detail) { $r = $pdo->prepare('SELECT * FROM contact_replies WHERE message_id = ? ORDER BY id'); $r->execute([$did]); $replies = $r->fetchAll(); }
    }
    foreach ($pdo->query('SELECT status, COUNT(*) c FROM contact_messages GROUP BY status')->fetchAll() as $r) $counts[$r['status']] = (int)$r['c'];
    $sql = 'SELECT id, nama, email, subjek, status, created_at FROM contact_messages WHERE 1=1'; $par = [];
    if (isset(CONTACT_STATUS[$statusFilter])) { $sql .= ' AND status = ?'; $par[] = $statusFilter; }
    elseif ($statusFilter === '') { $sql .= " AND status <> 'arsip'"; }
    if ($search !== '') { $like = '%' . str_replace(['%', '_'], ['\\%', '\\_'], $search) . '%'; $sql .= ' AND (nama LIKE ? OR email LIKE ? OR subjek LIKE ?)'; array_push($par, $like, $like, $like); }
    $st = $pdo->prepare($sql . ' ORDER BY (status = \'baru\') DESC, created_at DESC, id DESC LIMIT 200'); $st->execute($par); $rows = $st->fetchAll();
}
$pill = fn(string $s) => $s === 'baru' ? 'pending' : ($s === 'arsip' ? 'cancelled' : 'completed');
?>
<?php if (!empty($flashItems)): ?><div data-flash="<?=e(json_encode($flashItems, JSON_UNESCAPED_UNICODE))?>" hidden></div><?php endif; ?>
<div class="breadcrumb">Dashboard / Layanan Pelanggan / Pesan Masuk</div>
<div class="page-heading"><div><strong>Pesan Masuk</strong><p>Pesan dari formulir Kontak pelanggan. Pesan tersimpan permanen di database walaupun email belum dikonfigurasi.</p></div></div>

<?php if (!$ready): ?>
<section class="panel data-card"><div class="empty-state"><strong>Tabel pesan belum tersedia.</strong>Jalankan <code>migrations/20261201_voucher_blog_pesan_qris.sql</code> (lihat docs/PANDUAN-IMPLEMENTASI.md).</div></section>
<?php else: ?>

<?php if ($detail): ?>
<section class="panel data-card">
    <div class="panel-head"><div class="panel-title-wrap"><span class="panel-title-icon"><?=adminIcon('inbox')?></span><div><div class="panel-title"><?=e($detail['subjek'])?></div><div class="panel-sub">Dari <b><?=e($detail['nama'])?></b> &lt;<a href="mailto:<?=e($detail['email'])?>"><?=e($detail['email'])?></a>&gt; · <?=e(date('d M Y H:i', strtotime($detail['created_at'])))?><?=$detail['user_id'] ? ' · pelanggan terdaftar #' . (int)$detail['user_id'] : ' · tamu'?></div></div></div>
        <div class="heading-actions"><span class="order-status <?=$pill($detail['status'])?>"><?=e(CONTACT_STATUS[$detail['status']] ?? $detail['status'])?></span> <a class="btn btn-ghost btn-sm" href="pesan.php" data-nav><?=adminIcon('arrow-left')?>Kembali</a></div></div>
    <div style="padding:16px" class="msg-thread">
        <div class="msg-bubble"><div class="msg-meta"><?=e($detail['nama'])?> · <?=e(date('d M Y H:i', strtotime($detail['created_at'])))?><?=$detail['dibaca_at'] ? ' · dibaca ' . e(date('d M Y H:i', strtotime($detail['dibaca_at']))) : ''?></div><?=e($detail['pesan'])?></div>
        <?php foreach ($replies as $r): ?>
            <div class="msg-bubble admin"><div class="msg-meta">Balasan oleh <?=e($r['admin_nama'] ?: 'admin')?> · <?=e(date('d M Y H:i', strtotime($r['created_at'])))?> · email: <?=e(['terkirim' => 'terkirim', 'gagal' => 'gagal', 'tidak_dikirim' => 'tidak dikirim'][$r['email_status']] ?? $r['email_status'])?><?=$r['email_error'] && $r['email_status'] === 'gagal' ? ' (' . e($r['email_error']) . ')' : ''?></div><?=e($r['isi'])?></div>
        <?php endforeach; ?>
    </div>
    <?php if ($canEdit): ?>
    <div style="padding:0 16px 16px">
        <form method="post" novalidate><input type="hidden" name="csrf" value="<?=e($csrf)?>"><input type="hidden" name="action" value="reply"><input type="hidden" name="id" value="<?=(int)$detail['id']?>">
            <div class="form-group"><label class="form-label" for="isi">Tulis balasan</label><textarea class="form-input" id="isi" name="isi" rows="5" maxlength="5000" required placeholder="Balasan disimpan di riwayat pesan."></textarea></div>
            <div class="form-group"><label><input type="checkbox" name="kirim_email" value="1" <?=hcEnv('HC_MAIL_ENABLED') === '1' ? 'checked' : 'disabled'?>> Kirim juga lewat email ke <?=e($detail['email'])?></label>
                <?php if (hcEnv('HC_MAIL_ENABLED') !== '1'): ?><div class="form-hint">Email belum dikonfigurasi (HC_MAIL_ENABLED / HC_MAIL_FROM). Balasan tetap disimpan di sini; hubungi pelanggan lewat email/WhatsApp secara manual.</div><?php endif; ?></div>
            <div class="form-actions"><button class="btn btn-primary" type="submit"><?=adminIcon('check')?>Simpan Balasan</button></div>
        </form>
        <hr style="border:0;border-top:1px solid #dfd9cc;margin:16px 0">
        <div class="form-group-grid">
            <form method="post"><input type="hidden" name="csrf" value="<?=e($csrf)?>"><input type="hidden" name="action" value="status"><input type="hidden" name="id" value="<?=(int)$detail['id']?>">
                <label class="form-label" for="st">Ubah status</label>
                <div style="display:flex;gap:8px"><select class="form-select" id="st" name="status"><?php foreach (CONTACT_STATUS as $k => $l): ?><option value="<?=$k?>" <?=$detail['status'] === $k ? 'selected' : ''?>><?=e($l)?></option><?php endforeach; ?></select><button class="btn btn-ghost" type="submit">Simpan</button></div></form>
            <form method="post"><input type="hidden" name="csrf" value="<?=e($csrf)?>"><input type="hidden" name="action" value="note"><input type="hidden" name="id" value="<?=(int)$detail['id']?>">
                <label class="form-label" for="cat">Catatan admin (internal)</label>
                <div style="display:flex;gap:8px"><textarea class="form-input" id="cat" name="catatan_admin" rows="2" maxlength="2000"><?=e((string)$detail['catatan_admin'])?></textarea><button class="btn btn-ghost" type="submit">Simpan</button></div></form>
        </div>
        <?php if ($detail['status'] !== 'arsip'): ?>
        <form method="post" style="margin-top:12px" data-confirm="Arsipkan pesan ini?" data-confirm-title="Arsipkan Pesan" data-confirm-ok="Arsipkan"><input type="hidden" name="csrf" value="<?=e($csrf)?>"><input type="hidden" name="action" value="status"><input type="hidden" name="status" value="arsip"><input type="hidden" name="id" value="<?=(int)$detail['id']?>"><button class="btn btn-ghost btn-sm" type="submit">Arsipkan pesan</button></form>
        <?php endif; ?>
    </div>
    <?php elseif ($detail['catatan_admin']): ?>
    <div style="padding:0 16px 16px"><div class="msg-meta">Catatan admin</div><div class="msg-bubble"><?=e($detail['catatan_admin'])?></div></div>
    <?php endif; ?>
</section>
<?php elseif (isset($_GET['id'])): ?>
<section class="panel data-card"><div class="empty-state"><strong>Pesan tidak ditemukan.</strong><a href="pesan.php" data-nav>Kembali ke daftar</a></div></section>
<?php else: ?>

<section class="stats-grid" style="grid-template-columns:repeat(4,minmax(0,1fr))">
    <?php foreach ([['Pesan Baru', $counts['baru'], 'metric-orange', 'orange', 'inbox'], ['Sudah Dibaca', $counts['dibaca'], 'metric-brown', 'brown', 'eye'], ['Dibalas', $counts['dibalas'], 'metric-darkgreen', 'darkgreen', 'check-circle'], ['Diarsipkan', $counts['arsip'], 'metric-purple', 'purple', 'file-text']] as [$l, $v, $c, $ic, $i]): ?>
    <article class="metric-card <?=$c?>"><div class="metric-top"><div><div class="metric-label"><?=e($l)?></div><div class="metric-value"><?=(int)$v?></div></div><div class="metric-icon <?=$ic?>"><?=adminIcon($i)?></div></div></article>
    <?php endforeach; ?>
</section>

<section class="panel data-card" style="margin-top:13px">
    <div class="toolbar"><form class="filter-bar toolbar-left" method="get" data-autosubmit>
        <input class="filter-input" type="search" name="q" value="<?=e($search)?>" placeholder="Cari nama, email, atau subjek..." aria-label="Cari pesan">
        <select class="filter-select" name="status" aria-label="Filter status"><option value="">Semua (tanpa arsip)</option><?php foreach (CONTACT_STATUS as $k => $l): ?><option value="<?=$k?>" <?=$statusFilter === $k ? 'selected' : ''?>><?=e($l)?></option><?php endforeach; ?></select>
        <?php if ($statusFilter !== '' || $search !== ''): ?><a class="btn btn-ghost btn-sm" href="pesan.php" data-nav>Reset</a><?php endif; ?>
    </form><div class="toolbar-right"><span class="muted"><?=count($rows)?> pesan</span></div></div>
    <div class="table-scroll"><table class="table-modern"><thead><tr><th>Pengirim</th><th>Subjek</th><th>Diterima</th><th>Status</th><th style="text-align:right">Aksi</th></tr></thead><tbody>
    <?php if ($rows): foreach ($rows as $r): ?>
        <tr>
            <td><strong><?=e($r['nama'])?></strong><br><small class="muted"><?=e($r['email'])?></small></td>
            <td style="max-width:340px"><?=$r['status'] === 'baru' ? '<strong>' . e($r['subjek']) . '</strong>' : e($r['subjek'])?></td>
            <td><?=e(date('d M Y H:i', strtotime($r['created_at'])))?></td>
            <td><span class="order-status <?=$pill($r['status'])?>"><?=e(CONTACT_STATUS[$r['status']] ?? $r['status'])?></span></td>
            <td><div class="row-actions"><a class="btn btn-ghost btn-sm" href="pesan.php?id=<?=(int)$r['id']?>" data-nav>Buka</a></div></td>
        </tr>
    <?php endforeach; else: ?>
        <tr><td colspan="5"><div class="empty-state"><strong>Belum ada pesan.</strong><?=$statusFilter !== '' || $search !== '' ? 'Tidak ada pesan yang cocok dengan filter.' : 'Pesan dari halaman Kontak pelanggan akan muncul di sini.'?></div></td></tr>
    <?php endif; ?>
    </tbody></table></div>
</section>
<?php endif; ?>
<?php endif; ?>
<?php require __DIR__ . '/_footer.php'; ?>
