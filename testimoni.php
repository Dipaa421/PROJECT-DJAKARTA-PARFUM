<?php
$activePage = 'testimoni';
$pageTitle = 'Testimoni';
require __DIR__ . '/_header.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $back = 'testimoni.php' . (($_SERVER['QUERY_STRING'] ?? '') !== '' ? '?' . $_SERVER['QUERY_STRING'] : '');
    try {
        adminRequirePostCsrf();
        $id = (int)($_POST['id'] ?? 0); $action = $_POST['action'] ?? '';
        $chk = $pdo->prepare('SELECT nama FROM testimonials WHERE id = ?'); $chk->execute([$id]);
        $nama = $chk->fetchColumn();
        if ($nama === false) throw new RuntimeException('Testimoni tidak ditemukan.');
        if ($action === 'delete') {
            $pdo->prepare('DELETE FROM testimonials WHERE id = ?')->execute([$id]);
            adminFlash('success', 'Testimoni dari ' . $nama . ' berhasil dihapus.');
        } elseif ($action === 'status') {
            $new = (string)($_POST['status'] ?? '');
            if (!in_array($new, ADMIN_TESTI_STATUSES, true)) throw new RuntimeException('Status testimoni tidak valid.');
            $pdo->prepare('UPDATE testimonials SET status = ? WHERE id = ?')->execute([$new, $id]);
            adminFlash('success', $new === 'Tampil' ? 'Testimoni ditampilkan.' : ($new === 'Disembunyikan' ? 'Testimoni disembunyikan.' : 'Status testimoni diperbarui.'));
        } else throw new RuntimeException('Aksi tidak dikenali.');
    } catch (Throwable $ex) { adminFlash('error', $ex->getMessage()); }
    adminRedirect($back);
}

$statusFilter = in_array($_GET['status'] ?? '', ADMIN_TESTI_STATUSES, true) ? $_GET['status'] : '';
$ratingFilter = (int)($_GET['rating'] ?? 0); if ($ratingFilter < 1 || $ratingFilter > 5) $ratingFilter = 0;
$sql = 'SELECT t.*, p.nama AS produk_nama, o.kode_pesanan AS kode FROM testimonials t LEFT JOIN products p ON p.id = t.product_id LEFT JOIN orders o ON o.id_order = t.id_order WHERE 1=1'; $params = [];
if ($statusFilter !== '') { $sql .= ' AND t.status = ?'; $params[] = $statusFilter; }
if ($ratingFilter) { $sql .= ' AND t.rating = ?'; $params[] = $ratingFilter; }
$stmt = $pdo->prepare($sql . ' ORDER BY t.created_at DESC, t.id DESC'); $stmt->execute($params); $rows = $stmt->fetchAll();
$sum = $pdo->query("SELECT COUNT(*) n, COALESCE(SUM(status='Tampil'),0) t, COALESCE(SUM(status='Menunggu'),0) m, COALESCE(ROUND(AVG(rating),1),0) avg FROM testimonials")->fetch();
$csrf = adminCsrfToken();
$stars = fn(int $n) => str_repeat('★', $n) . str_repeat('☆', 5 - $n);
?>
<div class="breadcrumb">Dashboard / Penjualan / Testimoni</div>
<div class="page-heading"><div><strong>Testimoni</strong><p>Testimoni per produk dari pelanggan yang pesanannya sudah selesai. Testimoni baru langsung tampil; sembunyikan atau hapus bila tidak pantas.</p></div></div>

<section class="stats-grid" style="grid-template-columns:repeat(4,minmax(0,1fr))">
    <?php foreach ([['Total Testimoni', (int)$sum['n'], 'metric-brown', 'brown', 'star'], ['Ditampilkan', (int)$sum['t'], 'metric-darkgreen', 'darkgreen', 'eye'], ['Menunggu Moderasi', (int)$sum['m'], 'metric-orange', 'orange', 'clock'], ['Rata-rata Rating', ($sum['avg'] + 0) . ' / 5', 'metric-purple', 'purple', 'award']] as [$l, $v, $c, $ic, $i]): ?>
    <article class="metric-card <?=$c?>"><div class="metric-top"><div><div class="metric-label"><?=e($l)?></div><div class="metric-value"><?=e((string)$v)?></div></div><div class="metric-icon <?=$ic?>"><?=adminIcon($i)?></div></div></article>
    <?php endforeach; ?>
</section>

<section class="panel data-card" style="margin-top:13px">
    <div class="toolbar"><form class="filter-bar toolbar-left" method="get" data-autosubmit>
        <select class="filter-select" name="status" aria-label="Filter status"><option value="">Semua status</option><?php foreach (ADMIN_TESTI_STATUSES as $x): ?><option <?=$statusFilter===$x?'selected':''?>><?=e($x)?></option><?php endforeach; ?></select>
        <select class="filter-select" name="rating" aria-label="Filter rating"><option value="0">Semua rating</option><?php for ($i = 5; $i >= 1; $i--): ?><option value="<?=$i?>" <?=$ratingFilter===$i?'selected':''?>><?=$i?> bintang</option><?php endfor; ?></select>
        <?php if ($statusFilter !== '' || $ratingFilter): ?><a class="btn btn-ghost btn-sm" href="testimoni.php" data-nav>Reset</a><?php endif; ?>
    </form><div class="toolbar-right"><span class="muted"><?=count($rows)?> testimoni</span></div></div>
    <div class="table-scroll"><table class="table-modern"><thead><tr><th>Pelanggan</th><th>Produk</th><th>Rating</th><th>Ulasan</th><th>Tanggal</th><th>Status</th><th style="text-align:right">Aksi</th></tr></thead><tbody>
    <?php if ($rows): foreach ($rows as $r): $s = $r['status']; ?>
        <tr>
            <td><div class="product-cell"><span class="category-icon"><?=e(strtoupper(mb_substr($r['nama'], 0, 1)))?></span><strong><?=e($r['nama'])?></strong></div></td>
            <td><?php if (!empty($r['produk_nama'])): ?><strong><?=e($r['produk_nama'])?></strong><?php if (!empty($r['kode'])): ?><br><small class="muted"><?=e($r['kode'])?></small><?php endif; ?><?php else: ?><span class="muted">Umum</span><?php endif; ?></td>
            <td><span style="color:#c2a572;letter-spacing:1px;white-space:nowrap" aria-label="<?=(int)$r['rating']?> dari 5"><?=$stars((int)$r['rating'])?></span></td>
            <td style="max-width:340px;line-height:1.5"><?=e($r['isi'])?></td>
            <td><?=e(date('d M Y', strtotime($r['created_at'])))?></td>
            <td><span class="order-status <?=$s === 'Tampil' ? 'completed' : ($s === 'Menunggu' ? 'pending' : 'cancelled')?>"><?=e($s)?></span></td>
            <td><div class="row-actions">
                <?php if ($s !== 'Tampil'): ?><form method="post"><input type="hidden" name="csrf" value="<?=e($csrf)?>"><input type="hidden" name="id" value="<?=(int)$r['id']?>"><input type="hidden" name="action" value="status"><input type="hidden" name="status" value="Tampil"><button class="icon-action" type="submit" title="Tampilkan" aria-label="Tampilkan testimoni <?=e($r['nama'])?>"><?=adminIcon('eye')?></button></form><?php endif; ?>
                <?php if ($s !== 'Disembunyikan'): ?><form method="post"><input type="hidden" name="csrf" value="<?=e($csrf)?>"><input type="hidden" name="id" value="<?=(int)$r['id']?>"><input type="hidden" name="action" value="status"><input type="hidden" name="status" value="Disembunyikan"><button class="icon-action warn" type="submit" title="Sembunyikan" aria-label="Sembunyikan testimoni <?=e($r['nama'])?>"><?=adminIcon('x-circle')?></button></form><?php endif; ?>
                <form method="post" data-confirm="Hapus testimoni dari &quot;<?=e($r['nama'])?>&quot;? Tindakan ini tidak bisa dibatalkan." data-confirm-title="Hapus Testimoni" data-confirm-ok="Hapus" data-confirm-danger="1"><input type="hidden" name="csrf" value="<?=e($csrf)?>"><input type="hidden" name="id" value="<?=(int)$r['id']?>"><input type="hidden" name="action" value="delete"><button class="icon-action danger" type="submit" title="Hapus" aria-label="Hapus testimoni <?=e($r['nama'])?>"><?=adminIcon('trash')?></button></form>
            </div></td>
        </tr>
    <?php endforeach; else: ?><tr><td colspan="7"><div class="empty-state"><strong>Belum ada testimoni.</strong>Ulasan pelanggan akan tampil di sini.</div></td></tr><?php endif; ?>
    </tbody></table></div>
</section>
<?php require __DIR__ . '/_footer.php'; ?>
