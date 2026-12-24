<?php
$activePage = 'retur';
$pageTitle = 'Pengembalian & Penukaran';
require __DIR__ . '/_header.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $rid = (int)($_POST['id'] ?? 0); $back = 'pengembalian.php';
    try {
        adminRequirePostCsrf();
        $action = (string)($_POST['action'] ?? '');
        if ($action === 'create') {      // admin mencatat pengajuan atas nama pelanggan
            $oid = (int)($_POST['order_id'] ?? 0);
            $o = $pdo->prepare('SELECT id_user FROM orders WHERE id_order = ?'); $o->execute([$oid]); $uid = $o->fetchColumn();
            if ($uid === false) throw new RuntimeException('Pesanan tidak ditemukan.');
            $qty = []; foreach ((array)($_POST['qty'] ?? []) as $k => $v) $qty[(int)$k] = (int)$v;
            $rid = erpCreateReturn($pdo, (int)$uid, $oid, (string)($_POST['jenis'] ?? ''), (string)($_POST['alasan'] ?? ''), trim((string)($_POST['deskripsi'] ?? '')), $qty, null, true);
            adminLog($pdo, 'retur', 'buat', "return #$rid order #$oid");
            adminFlash('success', 'Pengajuan dicatat.'); $back = 'pengembalian.php?id=' . $rid;
        } else {
            $amt = isset($_POST['jumlah_refund']) && $_POST['jumlah_refund'] !== '' ? (float)$_POST['jumlah_refund'] : null;
            $msg = erpReturnAdminAction($pdo, $rid, $action, trim((string)($_POST['catatan'] ?? '')), $amt, !empty($_POST['restock']));
            adminFlash('success', $msg); $back = 'pengembalian.php?id=' . $rid;
        }
    } catch (Throwable $ex) { adminFlash('error', $ex->getMessage()); $back = $rid > 0 ? 'pengembalian.php?id=' . $rid : (($_POST['action'] ?? '') === 'create' ? 'pengembalian.php?baru=' . (int)($_POST['order_id'] ?? 0) : 'pengembalian.php'); }
    adminRedirect($back);
}
$csrf = adminCsrfToken();
$id = (int)($_GET['id'] ?? 0); $new = (int)($_GET['baru'] ?? 0);
?>
<div class="breadcrumb">Dashboard / Transaksi / Pengembalian & Penukaran</div>
<div class="page-heading"><div><strong>Pengembalian &amp; Penukaran</strong><p>Kebijakan retur ditetapkan toko: pesanan Selesai, maks. <?=erpReturnWindowHours($pdo)?> jam, karena kesalahan pesanan, produk rusak, atau masalah kualitas. Refund otomatis masuk Laporan Keuangan sebagai pengurang.</p></div></div>

<?php if ($id > 0):
    $st = $pdo->prepare('SELECT r.*, o.kode_pesanan, o.nama_penerima, o.total_bayar, u.nama user_nama FROM returns r JOIN orders o ON o.id_order = r.order_id LEFT JOIN `user` u ON u.id_user = r.user_id WHERE r.id = ?'); $st->execute([$id]); $r = $st->fetch();
    if (!$r) { echo '<div class="empty-state"><strong>Pengajuan tidak ditemukan.</strong></div>'; } else {
    $items = $pdo->prepare('SELECT * FROM return_items WHERE return_id = ?'); $items->execute([$id]); $items = $items->fetchAll();
    $hist = $pdo->prepare('SELECT * FROM return_history WHERE return_id = ? ORDER BY id DESC'); $hist->execute([$id]); $hist = $hist->fetchAll();
    $ceil = erpRefundCeiling($pdo, $id); $open = !in_array($r['status'], ['Selesai','Ditolak','Dibatalkan'], true);
    $ref = $pdo->prepare('SELECT * FROM refunds WHERE return_id = ?'); $ref->execute([$id]); $ref = $ref->fetch(); ?>
<p><a href="pengembalian.php" data-nav>← Semua pengajuan</a></p>
<div class="expense-layout">
<section class="panel form-panel"><div class="panel-head"><div class="panel-title"><?=e($r['kode_retur'])?> · <?=e(ERP_RETURN_TYPES[$r['jenis']] ?? $r['jenis'])?></div></div>
<p><span class="status <?=in_array($r['status'],['Selesai'])?'completed':(in_array($r['status'],['Ditolak','Dibatalkan'])?'cancelled':'pending')?>"><?=e($r['status'])?></span> · Refund: <b><?=e($r['refund_status'])?></b></p>
<p>Pesanan <a href="pesanan_detail.php?id=<?=(int)$r['order_id']?>" data-nav><?=e($r['kode_pesanan'])?></a> · <?=e($r['user_nama'] ?? $r['nama_penerima'])?><br>Alasan: <b><?=e($r['alasan'])?></b><br><?=nl2br(e((string)$r['deskripsi']))?></p>
<?php if ($r['bukti_foto']): ?><p><a href="../uploads/retur/<?=e($r['bukti_foto'])?>" target="_blank" rel="noopener"><img src="../uploads/retur/<?=e($r['bukti_foto'])?>" alt="Bukti" style="max-width:220px;border-radius:10px"></a></p><?php endif; ?>
<table class="table-modern"><thead><tr><th>Produk bermasalah</th><th>Qty</th><th>Nilai</th></tr></thead><tbody><?php foreach ($items as $i): ?><tr><td><?=e($i['nama_produk'])?></td><td><?=(int)$i['qty']?></td><td><?=formatRupiah($i['qty'] * $i['harga_satuan'])?></td></tr><?php endforeach; ?></tbody></table>
<?php if ($r['jenis'] === 'refund'): ?><p>Refund disetujui: <b><?=formatRupiah($r['jumlah_refund'])?></b> · Batas maksimum saat ini: <?=formatRupiah($ceil['max'])?><?=$ref?' · Dicatat '.e(date('d M Y H:i', strtotime($ref['created_at']))):''?></p><?php endif; ?>
<?php if ($r['catatan_admin']): ?><p><small class="muted">Catatan admin: <?=e($r['catatan_admin'])?></small></p><?php endif; ?>
<?php if ($open): ?>
<form method="post" style="display:grid;gap:8px"><input type="hidden" name="csrf" value="<?=e($csrf)?>"><input type="hidden" name="id" value="<?=$id?>">
<?php if ($r['jenis']==='refund' && $r['status']==='Diajukan'): ?><label class="form-label">Nominal refund (maks <?=formatRupiah($ceil['max'])?>)</label><input class="form-input" type="number" name="jumlah_refund" min="1" max="<?=e((string)$ceil['max'])?>" step="any" value="<?=e((string)$ceil['max'])?>"><?php endif; ?>
<?php if ($r['status']!=='Diajukan'): ?><label><input type="checkbox" name="restock" value="1"> Kembalikan produk ke stok saat selesai (hanya bila produk masih layak jual, segel utuh)</label><?php endif; ?>
<?php if ($r['jenis']==='refund'): ?><input class="form-input" name="metode_refund" placeholder="Metode pengembalian dana (mis. QRIS/Tunai/Transfer)" maxlength="40"><?php endif; ?>
<textarea class="form-input" name="catatan" rows="2" maxlength="500" placeholder="Catatan administrator (wajib bila menolak)"></textarea>
<div class="form-actions"><?php if ($r['status']==='Diajukan'): ?><button class="btn btn-primary" name="action" value="approve">Setujui</button><?php endif; ?>
<?php if ($r['status']==='Disetujui'): ?><button class="btn btn-ghost" name="action" value="process">Tandai Diproses</button><?php endif; ?>
<?php if (in_array($r['status'],['Disetujui','Diproses'])): ?><button class="btn btn-primary" name="action" value="complete"><?=$r['jenis']==='refund'?'Catat Refund & Selesai':'Selesaikan'?></button><?php endif; ?>
<button class="btn btn-ghost" name="action" value="reject" style="color:#a33">Tolak</button></div></form><?php endif; ?></section>
<section class="panel data-card"><div class="panel-head"><div class="panel-title">Riwayat status</div></div><div style="padding:12px"><?php foreach ($hist as $h): ?><p><small><?=e(date('d M Y H:i', strtotime($h['created_at'])))?> · <b><?=e($h['status_baru'])?></b> · <?=e($h['oleh'])?><?=$h['catatan']?'<br>'.e($h['catatan']):''?></small></p><?php endforeach; ?></div></section></div>
<?php } ?>

<?php elseif ($new > 0):
    $o = $pdo->prepare('SELECT * FROM orders WHERE id_order = ?'); $o->execute([$new]); $o = $o->fetch(); ?>
<section class="panel form-panel"><div class="panel-head"><div class="panel-title">Catat pengajuan untuk pesanan <?=e($o['kode_pesanan'] ?? '?')?></div></div>
<?php if (!$o || $o['status'] !== 'Selesai'): ?><p class="muted">Pengajuan hanya untuk pesanan yang berstatus Selesai.</p><?php else: ?>
<form method="post"><input type="hidden" name="csrf" value="<?=e($csrf)?>"><input type="hidden" name="action" value="create"><input type="hidden" name="order_id" value="<?=$new?>">
<div class="form-group-grid"><div class="form-group"><label class="form-label">Jenis</label><select class="form-select" name="jenis"><?php foreach (ERP_RETURN_TYPES as $k => $v): ?><option value="<?=e($k)?>"><?=e($v)?></option><?php endforeach; ?></select></div>
<div class="form-group"><label class="form-label">Alasan</label><select class="form-select" name="alasan"><?php foreach (ERP_RETURN_REASONS as $v): ?><option><?=e($v)?></option><?php endforeach; ?></select></div>
<div class="form-group full"><label class="form-label">Deskripsi</label><input class="form-input" name="deskripsi" maxlength="1000"></div></div>
<table class="table-modern"><thead><tr><th>Produk</th><th>Dibeli</th><th>Dapat diajukan</th><th>Jumlah</th></tr></thead><tbody><?php foreach (erpReturnableItems($pdo, $new) as $i): ?><tr><td><?=e($i['nama_produk'])?></td><td><?=(int)$i['qty']?></td><td><?=(int)$i['sisa']?></td><td><input class="form-input" style="width:80px" type="number" min="0" max="<?=(int)$i['sisa']?>" name="qty[<?=(int)$i['id_item']?>]" value="0"></td></tr><?php endforeach; ?></tbody></table>
<div class="form-actions"><button class="btn btn-primary">Simpan Pengajuan</button></div></form><?php endif; ?></section>

<?php else:
    $fs = (string)($_GET['status'] ?? ''); $q = trim((string)($_GET['q'] ?? ''));
    $sql = 'SELECT r.*, o.kode_pesanan, u.nama FROM returns r JOIN orders o ON o.id_order = r.order_id LEFT JOIN `user` u ON u.id_user = r.user_id WHERE 1=1'; $pr = [];
    if (in_array($fs, ERP_RETURN_STATUSES, true)) { $sql .= ' AND r.status = ?'; $pr[] = $fs; }
    if ($q !== '') { $sql .= ' AND (r.kode_retur LIKE ? OR o.kode_pesanan LIKE ? OR u.nama LIKE ?)'; $l = "%$q%"; array_push($pr, $l, $l, $l); }
    $st = $pdo->prepare($sql . ' ORDER BY r.id DESC LIMIT 200'); $st->execute($pr); $rows = $st->fetchAll();
    $sumRef = (float)$pdo->query('SELECT COALESCE(SUM(jumlah),0) FROM refunds')->fetchColumn(); ?>
<section class="kpi-grid"><?=adminKpi('Total Refund Dicatat', formatRupiah($sumRef), 'wallet', 'red', 'Mengurangi pendapatan di laporan')?><?=adminKpi('Menunggu Keputusan', (string)(int)$pdo->query("SELECT COUNT(*) FROM returns WHERE status='Diajukan'")->fetchColumn(), 'alert', 'orange', 'Status Diajukan')?></section>
<section class="panel data-card">
<form class="filter-bar" method="get" style="padding:12px"><input class="filter-input" type="search" name="q" value="<?=e($q)?>" placeholder="Kode retur / pesanan / pelanggan"><select class="filter-select" name="status"><option value="">Semua status</option><?php foreach (ERP_RETURN_STATUSES as $s): ?><option <?=$fs===$s?'selected':''?>><?=e($s)?></option><?php endforeach; ?></select><button class="btn btn-ghost btn-sm">Terapkan</button>
<span class="muted" style="margin-left:auto">Catat atas nama pelanggan: buka <a href="pesanan.php?status=Selesai" data-nav>Pesanan Selesai</a> → detail → tombol Pengajuan.</span></form>
<div class="table-scroll"><table class="table-modern"><thead><tr><th>Kode</th><th>Pesanan</th><th>Pelanggan</th><th>Jenis</th><th>Alasan</th><th>Status</th><th>Refund</th><th></th></tr></thead><tbody>
<?php foreach ($rows as $r): ?><tr><td><strong><?=e($r['kode_retur'])?></strong><br><small class="muted"><?=e(date('d M Y H:i', strtotime($r['created_at'])))?></small></td><td><?=e($r['kode_pesanan'])?></td><td><?=e($r['nama'] ?? '—')?></td><td><?=e(ERP_RETURN_TYPES[$r['jenis']] ?? $r['jenis'])?></td><td><small><?=e($r['alasan'])?></small></td><td><span class="status <?=$r['status']==='Selesai'?'completed':(in_array($r['status'],['Ditolak','Dibatalkan'])?'cancelled':'pending')?>"><?=e($r['status'])?></span></td><td><?=$r['jenis']==='refund'?e(formatRupiah($r['jumlah_refund'])).'<br><small class="muted">'.e($r['refund_status']).'</small>':'—'?></td><td><a class="btn btn-ghost btn-sm" href="pengembalian.php?id=<?=(int)$r['id']?>" data-nav>Detail</a></td></tr>
<?php endforeach; if (!$rows): ?><tr><td colspan="8"><div class="empty-state"><strong>Belum ada pengajuan.</strong>Pelanggan mengajukan dari Riwayat Pesanan (pesanan Selesai).</div></td></tr><?php endif; ?></tbody></table></div></section>
<?php endif; ?>
<?php require __DIR__ . '/_footer.php'; ?>
