<?php
$activePage = 'pesanan';
$pageTitle = 'Pesanan';
require __DIR__ . '/_header.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $back = 'pesanan.php' . (($_SERVER['QUERY_STRING'] ?? '') !== '' ? '?' . $_SERVER['QUERY_STRING'] : '');
    try {
        adminRequirePostCsrf();
        $act = (string)($_POST['action'] ?? '');
        $msg = in_array($act, ['next', 'cancel', 'fail'], true)
            ? adminOrderAction($pdo, (int)($_POST['id'] ?? 0), $act, (string)($_POST['reason'] ?? ''))
            : adminUpdateOrderStatus($pdo, (int)($_POST['id'] ?? 0), trim((string)($_POST['status'] ?? '')), !empty($_POST['confirm_revert']));
        adminFlash('success', $msg);
    } catch (Throwable $ex) {
        adminFlash('error', $ex->getMessage());
    }
    adminRedirect($back);
}

$statusFilter = in_array($_GET['status'] ?? '', ADMIN_ORDER_STATUSES, true) ? $_GET['status'] : '';
$q = trim((string)($_GET['q'] ?? ''));
$dateFrom = (string)($_GET['dari'] ?? ''); $dateTo = (string)($_GET['sampai'] ?? '');
foreach (['dateFrom','dateTo'] as $field) { if ($$field !== '' && (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $$field) || !checkdate((int)substr($$field,5,2),(int)substr($$field,8,2),(int)substr($$field,0,4)))) $$field = ''; }
$perPage = 20;
$page = max(1, (int)($_GET['page'] ?? 1));

$where = ' WHERE 1=1' . adminScopeSql('o'); $params = [];
if ($statusFilter !== '') { $where .= ' AND o.status = ?'; $params[] = $statusFilter; }
if ($dateFrom !== '') { $where .= ' AND o.created_at >= ?'; $params[] = $dateFrom.' 00:00:00'; }
if ($dateTo !== '') { $where .= ' AND o.created_at < DATE_ADD(?, INTERVAL 1 DAY)'; $params[] = $dateTo; }
if ($q !== '') { $where .= ' AND (o.kode_pesanan LIKE ? OR o.nama_penerima LIKE ?)'; $like = '%' . str_replace(['%', '_'], ['\\%', '\\_'], $q) . '%'; $params[] = $like; $params[] = $like; }

$cnt = $pdo->prepare('SELECT COUNT(*) FROM v_orders o' . $where); $cnt->execute($params);
$total = (int)$cnt->fetchColumn();
$pages = max(1, (int)ceil($total / $perPage));
$page = min($page, $pages);
$offset = ($page - 1) * $perPage;

$stmt = $pdo->prepare("SELECT o.id,o.kode_pesanan,o.nama_penerima,o.telepon,o.total_bayar,o.status,o.created_at,
        (SELECT x.tipe_pesanan FROM orders x WHERE x.id_order = o.id) AS tipe,
        (SELECT x.email_pemesan FROM orders x WHERE x.id_order = o.id) AS email,
        (SELECT GROUP_CONCAT(CONCAT(oi.nama_produk, ' ×', oi.qty) SEPARATOR '; ') FROM order_items oi WHERE oi.id_order = o.id) AS produk_ringkas,
        (SELECT p.status FROM payments p WHERE p.order_id = o.id ORDER BY p.id DESC LIMIT 1) AS pay_status,
        (SELECT COALESCE(p.channel, p.metode) FROM payments p WHERE p.order_id = o.id ORDER BY p.id DESC LIMIT 1) AS pay_label,
        (SELECT COUNT(*) FROM payments p WHERE p.order_id = o.id AND p.bukti IS NOT NULL) AS has_bukti,
        (SELECT COALESCE(SUM(qty),0) FROM v_order_items oi WHERE oi.order_id = o.id) AS item_qty
    FROM v_orders o $where ORDER BY o.created_at DESC, o.id DESC LIMIT $perPage OFFSET $offset");
$stmt->execute($params);
$rows = $stmt->fetchAll();

$statusCounts = [];
foreach ($pdo->query('SELECT status, COUNT(*) c FROM v_orders o WHERE 1=1' . adminScopeSql('o') . ' GROUP BY status')->fetchAll() as $r) $statusCounts[$r['status']] = (int)$r['c'];
$csrf = adminCsrfToken();
$qs = fn(array $extra) => http_build_query(array_filter(array_merge(['status' => $statusFilter, 'q' => $q, 'dari' => $dateFrom, 'sampai' => $dateTo], $extra), fn($v) => $v !== '' && $v !== null));
?>
<div class="breadcrumb">Dashboard / Pesanan</div>
<div class="page-heading"><div><strong>Pesanan</strong><p>Pantau pesanan, ubah status sesuai alur, dan tandai selesai saat pesanan tuntas.</p></div><div class="heading-actions"><a class="btn btn-ghost" href="index.php" data-nav>Dashboard</a></div></div>

<section class="panel data-card">
    <div class="toolbar" style="flex-wrap:wrap">
        <div class="chips">
            <a class="chip-link <?=$statusFilter===''?'active':''?>" href="pesanan.php" data-nav>Semua (<?=array_sum($statusCounts)?>)</a>
            <?php foreach (ADMIN_ORDER_STATUSES as $st): ?><a class="chip-link <?=$statusFilter===$st?'active':''?>" href="pesanan.php?status=<?=urlencode($st)?>" data-nav><?=e(dpOrderStatusLabel($st, 'delivery'))?> (<?=$statusCounts[$st] ?? 0?>)</a><?php endforeach; ?>
        </div>
    </div>
    <div class="toolbar">
        <form class="filter-bar toolbar-left" method="get" data-autosubmit>
            <input class="filter-input" type="search" name="q" value="<?=e($q)?>" placeholder="Cari invoice atau customer..." aria-label="Cari pesanan">
            <select class="filter-select" name="status" aria-label="Filter status"><option value="">Semua status</option><?php foreach (ADMIN_ORDER_STATUSES as $st): ?><option value="<?=e($st)?>" <?=$statusFilter===$st?'selected':''?>><?=e($st)?></option><?php endforeach; ?></select>
            <label class="muted">Dari <input type="date" name="dari" value="<?=e($dateFrom)?>" class="filter-input"></label><label class="muted">Sampai <input type="date" name="sampai" value="<?=e($dateTo)?>" class="filter-input"></label><button class="btn btn-ghost btn-sm" type="submit">Cari</button>
            <?php if ($statusFilter !== '' || $q !== '' || $dateFrom !== '' || $dateTo !== ''): ?><a class="btn btn-ghost btn-sm" href="pesanan.php" data-nav>Reset</a><?php endif; ?>
        </form>
        <div class="toolbar-right"><span class="muted"><?=$total?> pesanan</span></div>
    </div>

    <div class="table-scroll"><table class="table-modern"><thead><tr><th>No Invoice</th><th>Customer</th><th>Produk &amp; Varian</th><th>Tanggal</th><th>Pengambilan</th><th>Total</th><th>Status</th><th>Pembayaran</th><th style="text-align:right">Proses Pesanan</th></tr></thead><tbody>
    <?php if ($rows): foreach ($rows as $row): $s = $row['status']; $done = $s === 'Selesai'; ?>
        <tr id="order-<?=(int)$row['id']?>">
            <td><a class="table-link" href="pesanan_detail.php?id=<?=(int)$row['id']?>" data-nav><?=e($row['kode_pesanan'])?></a><div class="order-meta"><?=(int)$row['item_qty']?> item</div></td>
            <td><strong style="font-size:11px;color:#334053"><?=e($row['nama_penerima'])?></strong><div class="order-meta"><?=e($row['telepon'] ?? '')?></div><div class="order-meta"><?=e($row['email'] ?? '')?></div></td>
            <td style="max-width:240px;font-size:11px"><?=e(mb_strimwidth((string)$row['produk_ringkas'], 0, 140, '…'))?></td>
            <td><?=e(date('d M Y', strtotime($row['created_at'])))?><div class="order-meta"><?=e(date('H:i', strtotime($row['created_at'])))?></div></td>
            <td><?=($row['tipe'] ?? '') === 'pickup' ? 'Pickup' : 'Dikirim'?></td>
            <td><span class="money"><?=formatRupiah($row['total_bayar'])?></span></td>
            <td><span class="order-status <?=adminOrderStatusClass($s)?>"><?=e(dpOrderStatusLabel($s, (string)($row['tipe'] ?? 'delivery')))?></span><?php if ($done): ?> <span class="done-mark" title="Pesanan selesai"><?=adminIcon('check-circle')?></span><?php endif; ?></td>
            <td>
                <?php if ($row['pay_status'] === null): ?><span class="muted">—</span>
                <?php else: ?>
                    <span class="order-status <?=adminPaymentStatusClass($row['pay_status'])?>"><?=e(dpPayStatusLabel($row['pay_status']))?></span>
                    <div class="order-meta"><?=e($row['pay_label'])?><?=($row['pay_status'] === 'Menunggu' && (int)$row['has_bukti'] > 0) ? ' · bukti masuk' : ''?></div>
                <?php endif; ?>
            </td>
            <td><div class="row-actions flow-actions">
                <?php $nextLabel = adminNextButtonLabel($s); $canCancel = !in_array($s, ADMIN_ORDER_FINAL, true); ?>
                <?php if ($nextLabel): $unpaid = in_array($row['pay_status'], ['Menunggu', 'Gagal'], true) && $row['pay_label'] !== 'COD' && $row['pay_label'] !== null; ?>
                <form method="post"<?php if ($unpaid): ?> data-confirm="<?=e('Pembayaran ' . $row['kode_pesanan'] . ' belum dikonfirmasi lunas. Tetap lanjutkan ke ' . adminNextOrderStatus($s) . '?')?>" data-confirm-title="Pembayaran belum lunas" data-confirm-ok="Tetap lanjutkan"<?php endif; ?>>
                    <input type="hidden" name="csrf" value="<?=e($csrf)?>"><input type="hidden" name="id" value="<?=(int)$row['id']?>"><input type="hidden" name="action" value="next">
                    <button class="btn-flow next" type="submit" title="Lanjut ke <?=e(dpOrderStatusLabel(adminNextOrderStatus($s, (string)($row['tipe'] ?? 'delivery')), (string)($row['tipe'] ?? 'delivery')))?>"><?=e($nextLabel)?> <?=adminIcon('arrow-right')?></button>
                </form>
                <?php endif; ?>
                <?php if ($canCancel): ?><a class="btn-flow cancel" href="pesanan_detail.php?id=<?=(int)$row['id']?>#batal" data-nav title="Pembatalan memerlukan alasan">Batalkan…</a>
                <?php endif; ?>
                <?php if (!$nextLabel && !$canCancel): ?><span class="muted" style="font-size:10px"><?=e($s)?></span><?php endif; ?>
                <a class="icon-action" href="pesanan_detail.php?id=<?=(int)$row['id']?>" data-nav aria-label="Detail pesanan" title="Detail"><?=adminIcon('eye')?></a>
            </div></td>
        </tr>
    <?php endforeach; else: ?>
        <tr><td colspan="9"><div class="empty-state"><strong><?=($statusFilter !== '' || $q !== '' || $dateFrom !== '' || $dateTo !== '') ? 'Tidak ada pesanan yang cocok.' : 'Belum ada pesanan.'?></strong>Pesanan yang masuk akan tampil di sini.</div></td></tr>
    <?php endif; ?>
    </tbody></table></div>

    <?php if ($pages > 1): ?>
    <div class="toolbar" style="justify-content:space-between;border-top:1px solid #f0ece8">
        <span class="muted">Halaman <?=$page?> dari <?=$pages?></span>
        <div class="chips">
            <?php if ($page > 1): ?><a class="chip-link" href="pesanan.php?<?=e($qs(['page' => $page - 1]))?>" data-nav>← Sebelumnya</a><?php endif; ?>
            <?php if ($page < $pages): ?><a class="chip-link" href="pesanan.php?<?=e($qs(['page' => $page + 1]))?>" data-nav>Berikutnya →</a><?php endif; ?>
        </div>
    </div>
    <?php endif; ?>
</section>
<?php require __DIR__ . '/_footer.php'; ?>
