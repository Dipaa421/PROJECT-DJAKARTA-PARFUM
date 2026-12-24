<?php
$activePage = 'refund';
$pageTitle = 'Refund';
require __DIR__ . '/_header.php';
require_once __DIR__ . '/_pay_tabs.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $rid = (int)($_POST['id'] ?? 0); $back = 'refund.php' . ($rid > 0 ? '?id=' . $rid : '');
    try {
        adminRequirePostCsrf();
        $action = (string)($_POST['action'] ?? '');
        if ($action === 'create') {
            $oid = (int)($_POST['order_id'] ?? 0);
            $st = $pdo->prepare("SELECT id FROM payments WHERE order_id = ? AND status = 'Lunas' AND is_void = 0 ORDER BY id DESC LIMIT 1"); $st->execute([$oid]);
            $pid = (int)$st->fetchColumn();
            if ($pid <= 0) throw new RuntimeException('Pesanan tidak memiliki pembayaran Lunas.');
            $rid = refundCreate($pdo, ['order_id' => $oid, 'payment_id' => $pid, 'jumlah' => (float)($_POST['jumlah'] ?? 0), 'sumber' => 'manual', 'alasan' => (string)($_POST['alasan'] ?? ''), 'status' => 'Menunggu']);
            adminLog($pdo, 'refund', 'buat', "refund #$rid order #$oid");
            adminFlash('success', 'Permintaan refund dibuat (status Menunggu).'); $back = 'refund.php?id=' . $rid;
        } elseif (in_array($action, REFUND_STATUSES, true)) {
            adminFlash('success', refundChangeStatus($pdo, $rid, $action, ['catatan' => (string)($_POST['catatan'] ?? ''), 'referensi' => (string)($_POST['referensi'] ?? ''), 'metode' => (string)($_POST['metode'] ?? ''),
                'jumlah' => ($_POST['jumlah'] ?? '') !== '' ? (float)$_POST['jumlah'] : null]));
        } else throw new RuntimeException('Aksi tidak dikenali.');
    } catch (Throwable $ex) { adminFlash('error', $ex->getMessage()); }
    adminRedirect($back);
}
$csrf = adminCsrfToken();
$id = (int)($_GET['id'] ?? 0);
$cls = fn($s) => $s === 'Berhasil' ? 'completed' : (in_array($s, ['Ditolak', 'Gagal'], true) ? 'cancelled' : 'pending');
?>
<div class="breadcrumb">Dashboard / Transaksi / Refund</div>
<div class="page-heading"><div><strong>Refund</strong><p>Refund tidak otomatis berhasil saat disetujui. Status <em>Berhasil</em> hanya setelah dana benar-benar dikembalikan dan referensinya dicatat; hanya refund berhasil yang masuk Laporan Keuangan.</p></div></div>
<?=payMigrationBanner($pdo)?>
<?=payTabsHtml('refund')?>
<?php if ($id > 0):
    $st = $pdo->prepare('SELECT r.*, o.kode_pesanan, o.nama_penerima, p.metode AS pay_metode, p.channel, p.jumlah AS pay_jumlah, p.refund_total, rt.kode_retur, ad.username AS u_setuju, ap.username AS u_proses
        FROM refunds r JOIN orders o ON o.id_order = r.order_id LEFT JOIN payments p ON p.id = r.payment_id LEFT JOIN returns rt ON rt.id = r.return_id LEFT JOIN admin ad ON ad.id = r.disetujui_oleh LEFT JOIN admin ap ON ap.id = r.diproses_oleh WHERE r.id = ?');
    $st->execute([$id]); $r = $st->fetch();
    if (!$r): ?><div class="empty-state"><strong>Refund tidak ditemukan.</strong></div><?php else:
        $hist = $pdo->prepare('SELECT h.*, a.username FROM refund_history h LEFT JOIN admin a ON a.id = h.admin_id WHERE h.refund_id = ? ORDER BY h.id DESC'); $hist->execute([$id]); $hist = $hist->fetchAll();
        $next = REFUND_TRANSITIONS[$r['status']] ?? []; $room = $r['payment_id'] ? refundRoom($pdo, (int)$r['payment_id'], $id) : ['room' => 0]; ?>
<p><a href="refund.php" data-nav>← Semua refund</a></p>
<div class="expense-layout">
<section class="panel form-panel"><div class="panel-head"><div class="panel-title"><?=e($r['kode_refund'])?> <span class="status <?=$cls($r['status'])?>"><?=e($r['status'])?></span></div></div>
<dl style="display:grid;grid-template-columns:150px 1fr;gap:6px 10px;font-size:12px">
<dt>Nominal</dt><dd><strong><?=formatRupiah($r['jumlah'])?></strong></dd>
<dt>Pesanan</dt><dd><a class="table-link" href="pesanan_detail.php?id=<?=(int)$r['order_id']?>" data-nav><?=e($r['kode_pesanan'])?></a> · <?=e($r['nama_penerima'])?></dd>
<dt>Pembayaran asal</dt><dd><?php if ($r['payment_id']): ?><a class="table-link" href="pembayaran.php?id=<?=(int)$r['payment_id']?>" data-nav>#<?=(int)$r['payment_id']?></a> · <?=e((string)$r['pay_metode'])?> · <?=formatRupiah($r['pay_jumlah'])?> (sudah direfund <?=formatRupiah($r['refund_total'])?>)<?php else: ?>—<?php endif; ?></dd>
<dt>Sumber</dt><dd><?=e(REFUND_SOURCES[$r['sumber']] ?? $r['sumber'])?><?php if ($r['kode_retur']): ?> · <a class="table-link" href="pengembalian.php?id=<?=(int)$r['return_id']?>" data-nav><?=e($r['kode_retur'])?></a><?php endif; ?></dd>
<dt>Alasan</dt><dd><?=e((string)$r['alasan'])?></dd>
<dt>Metode pengembalian</dt><dd><?=e((string)$r['metode'])?></dd>
<dt>Diajukan</dt><dd><?=$r['diajukan_at'] ? e(date('d M Y H:i', strtotime((string)$r['diajukan_at']))) : '—'?></dd>
<dt>Disetujui</dt><dd><?=$r['disetujui_at'] ? e(date('d M Y H:i', strtotime((string)$r['disetujui_at']))) . ' oleh ' . e((string)$r['u_setuju']) : '—'?></dd>
<dt>Diproses</dt><dd><?=$r['diproses_at'] ? e(date('d M Y H:i', strtotime((string)$r['diproses_at']))) . ' oleh ' . e((string)$r['u_proses']) : '—'?></dd>
<dt>Selesai</dt><dd><?=$r['selesai_at'] ? e(date('d M Y H:i', strtotime((string)$r['selesai_at']))) . ' · ref ' . e((string)$r['referensi']) : '—'?></dd></dl>
<?php if ($next): ?><hr><form method="post" style="display:grid;gap:8px"><input type="hidden" name="csrf" value="<?=e($csrf)?>"><input type="hidden" name="id" value="<?=$id?>">
<?php if ($r['status'] === 'Menunggu'): ?><label class="form-label">Nominal disetujui (maks <?=formatRupiah($room['room'])?>)</label><input class="form-input" type="number" name="jumlah" min="1" step="any" max="<?=e((string)$room['room'])?>" value="<?=e((string)min((float)$r['jumlah'], (float)$room['room']))?>"><?php endif; ?>
<?php if (in_array('Diproses', $next, true)): ?><label class="form-label">Metode pengembalian dana</label><input class="form-input" name="metode" maxlength="40" value="<?=e((string)$r['metode'])?>" placeholder="QRIS / Transfer / Tunai"><?php endif; ?>
<?php if (in_array('Berhasil', $next, true)): ?><label class="form-label">Referensi pengembalian dana (wajib untuk Berhasil)</label><input class="form-input" name="referensi" maxlength="80" placeholder="No. transfer / bukti"><?php endif; ?>
<label class="form-label">Catatan (wajib untuk Ditolak / Gagal)</label><input class="form-input" name="catatan" maxlength="255">
<div class="form-actions"><?php foreach ($next as $n): $danger = in_array($n, ['Ditolak', 'Gagal'], true); ?><button class="btn <?=$danger ? 'btn-ghost' : 'btn-primary'?>" name="action" value="<?=e($n)?>" type="submit" <?=$danger ? 'style="color:#a33"' : ''?>><?=e($n === 'Disetujui' ? 'Setujui' : ($n === 'Diproses' ? 'Mulai Proses' : ($n === 'Berhasil' ? 'Tandai Berhasil (dana sudah kembali)' : ($n === 'Gagal' ? 'Tandai Gagal' : 'Tolak'))))?></button><?php endforeach; ?></div></form><?php endif; ?>
</section>
<section class="panel data-card"><div style="padding:12px"><h4>Riwayat status</h4><?php foreach ($hist as $h): ?><p style="margin:6px 0;font-size:12px"><small><?=e(date('d M Y H:i:s', strtotime((string)$h['created_at'])))?> · <b><?=e((string)($h['status_lama'] ?? '—'))?> → <?=e($h['status_baru'])?></b> · <?=e($h['username'] ?: $h['oleh'])?><?=$h['catatan'] ? '<br>' . e($h['catatan']) : ''?></small></p><?php endforeach; ?></div></section></div>
    <?php endif; ?>
<?php else:
    $fs = in_array($_GET['status'] ?? '', REFUND_STATUSES, true) ? (string)$_GET['status'] : ''; $fq = trim((string)($_GET['q'] ?? ''));
    $sql = 'SELECT r.*, o.kode_pesanan, rt.kode_retur FROM refunds r JOIN orders o ON o.id_order = r.order_id LEFT JOIN returns rt ON rt.id = r.return_id WHERE 1=1'; $par = [];
    if ($fs !== '') { $sql .= ' AND r.status = ?'; $par[] = $fs; }
    if ($fq !== '') { $sql .= ' AND (r.kode_refund LIKE ? OR o.kode_pesanan LIKE ? OR rt.kode_retur LIKE ?)'; $l = '%' . str_replace(['%', '_'], ['\\%', '\\_'], $fq) . '%'; array_push($par, $l, $l, $l); }
    $st = $pdo->prepare($sql . ' ORDER BY r.id DESC LIMIT 300'); $st->execute($par); $rows = $st->fetchAll();
    $sum = $pdo->query("SELECT COALESCE(SUM(status='Berhasil'),0) nb, COALESCE(SUM(CASE WHEN status='Berhasil' THEN jumlah END),0) tb, COALESCE(SUM(status IN ('Menunggu','Disetujui','Diproses','Gagal')),0) np, COALESCE(SUM(CASE WHEN status IN ('Menunggu','Disetujui','Diproses','Gagal') THEN jumlah END),0) tp FROM refunds")->fetch(); ?>
<section class="kpi-grid"><?=adminKpi('Refund Berhasil', formatRupiah($sum['tb']), 'wallet', 'red', (int)$sum['nb'] . ' refund · dihitung di laporan')?><?=adminKpi('Belum Selesai', formatRupiah($sum['tp']), 'clock', 'orange', (int)$sum['np'] . ' refund · belum dihitung')?></section>
<div class="expense-layout"><section class="panel form-panel"><div class="panel-head"><div class="panel-title">Buat Refund Manual</div></div>
<form method="post" style="display:grid;gap:8px"><input type="hidden" name="csrf" value="<?=e($csrf)?>"><input type="hidden" name="action" value="create">
<label class="form-label">ID pesanan (angka, dari halaman detail pesanan)</label><input class="form-input" type="number" name="order_id" min="1" required>
<label class="form-label">Nominal (Rp)</label><input class="form-input" type="number" name="jumlah" min="1" step="any" required>
<label class="form-label">Alasan</label><input class="form-input" name="alasan" maxlength="255" required>
<div class="form-hint">Refund dari retur dibuat otomatis saat pengajuan disetujui; dari pembatalan pesanan dibuat otomatis bila sudah Lunas.</div>
<div class="form-actions"><button class="btn btn-primary" type="submit">Buat Permintaan</button></div></form></section>
<section class="panel data-card"><form class="filter-bar" method="get" style="padding:12px" data-loading><input class="filter-input" type="search" name="q" value="<?=e($fq)?>" placeholder="Kode refund / pesanan / retur"><select class="filter-select" name="status"><option value="">Semua status</option><?php foreach (REFUND_STATUSES as $s): ?><option <?=$fs === $s ? 'selected' : ''?>><?=e($s)?></option><?php endforeach; ?></select><button class="btn btn-ghost btn-sm">Terapkan</button></form>
<div class="table-scroll"><table class="table-modern"><thead><tr><th>Refund</th><th>Pesanan</th><th>Sumber</th><th>Nominal</th><th>Status</th><th></th></tr></thead><tbody>
<?php foreach ($rows as $r): ?><tr><td><strong><?=e($r['kode_refund'])?></strong><br><small class="muted"><?=$r['diajukan_at'] ? e(date('d M Y H:i', strtotime((string)$r['diajukan_at']))) : ''?></small></td><td><?=e($r['kode_pesanan'])?><?=$r['kode_retur'] ? '<br><small class="muted">' . e($r['kode_retur']) . '</small>' : ''?></td><td><?=e(REFUND_SOURCES[$r['sumber']] ?? $r['sumber'])?></td><td><?=formatRupiah($r['jumlah'])?></td><td><span class="status <?=$cls($r['status'])?>"><?=e($r['status'])?></span></td><td><a class="btn btn-ghost btn-sm" href="refund.php?id=<?=(int)$r['id']?>" data-nav>Detail</a></td></tr>
<?php endforeach; if (!$rows): ?><tr><td colspan="6"><div class="empty-state"><strong>Belum ada refund.</strong></div></td></tr><?php endif; ?></tbody></table></div></section></div>
<?php endif; ?>
<?php require __DIR__ . '/_footer.php'; ?>
