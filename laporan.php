<?php
$jenis = in_array($_GET['jenis'] ?? '', ['penjualan', 'produk', 'keuangan'], true) ? $_GET['jenis'] : 'penjualan';
$activePage = 'laporan-' . $jenis;
$titles = ['penjualan' => 'Laporan Penjualan', 'produk' => 'Laporan Produk', 'keuangan' => 'Laporan Keuangan'];
$subs = ['penjualan' => 'Ringkasan pesanan dan pendapatan per hari.', 'produk' => 'Produk terjual, omzet, dan kondisi stok.', 'keuangan' => 'Pendapatan, pengeluaran, dan laba/rugi.'];
$pageTitle = $titles[$jenis];
require __DIR__ . '/_header.php';

[$from, $to] = adminReportRange();
$range = [$from . ' 00:00:00', $to . ' 23:59:59'];
$bar = fn(float $v, float $max, string $cls = '') => '<span class="inline-bar ' . $cls . '"><i style="width:' . ($max > 0 ? max(2, round($v / $max * 100)) : 0) . '%"></i></span>';
?>
<?=adminPrintHeader($titles[$jenis], $from, $to)?>
<div class="breadcrumb">Dashboard / Laporan / <?=e($titles[$jenis])?></div>
<div class="page-heading"><div><strong><?=e($titles[$jenis])?></strong><p><?=e($subs[$jenis])?> Dihitung langsung dari database untuk periode <?=e(date('d M Y', strtotime($from)))?> – <?=e(date('d M Y', strtotime($to)))?>.</p></div></div>

<section class="panel report-card">
    <div class="report-toolbar no-print">
        <form class="filter-bar" method="get"><input type="hidden" name="jenis" value="<?=e($jenis)?>">
            <input class="filter-input" type="date" name="dari" value="<?=e($from)?>" aria-label="Dari tanggal" style="min-width:140px"><span class="muted">s/d</span><input class="filter-input" type="date" name="sampai" value="<?=e($to)?>" aria-label="Sampai tanggal" style="min-width:140px">
            <button class="btn btn-ghost btn-sm" type="submit">Terapkan</button></form>
        <?=adminReportActions($jenis, $from, $to)?>
    </div>
    <div class="report-subbar no-print"><?=adminPresetChips('laporan.php', ['jenis' => $jenis], $from, $to)?></div>
</section>

<?php if ($jenis === 'penjualan'):
    $st = $pdo->prepare("SELECT COUNT(*) n, COALESCE(SUM(status='Selesai'),0) selesai, COALESCE(SUM(status='Dibatalkan'),0) batal, COALESCE(SUM(CASE WHEN status='Selesai' THEN total_bayar END),0) omzet FROM v_orders WHERE created_at BETWEEN ? AND ?" . adminScopeSql(''));
    $st->execute($range); $s = $st->fetch();
    $st = $pdo->prepare("SELECT DATE(created_at) d, COUNT(*) n, COALESCE(SUM(CASE WHEN status='Selesai' THEN total_bayar END),0) omzet FROM v_orders WHERE created_at BETWEEN ? AND ?" . adminScopeSql('') . " GROUP BY DATE(created_at) ORDER BY d DESC");
    $st->execute($range); $days = $st->fetchAll();
    $maxOmzet = 0; foreach ($days as $d) $maxOmzet = max($maxOmzet, (float)$d['omzet']);
    $st = $pdo->prepare("SELECT id, kode_pesanan, created_at, nama_penerima, status, total_bayar FROM v_orders WHERE created_at BETWEEN ? AND ?" . adminScopeSql('') . " ORDER BY created_at DESC, id DESC LIMIT 100");
    $st->execute($range); $orders = $st->fetchAll(); ?>
    <section class="kpi-grid">
        <?=adminKpi('Total Pesanan', number_format((int)$s['n'], 0, ',', '.'), 'cart', 'brown', 'Semua status')?>
        <?=adminKpi('Pesanan Selesai', number_format((int)$s['selesai'], 0, ',', '.'), 'check-circle', 'green', 'Dihitung sebagai pendapatan')?>
        <?=adminKpi('Dibatalkan', number_format((int)$s['batal'], 0, ',', '.'), 'x-circle', 'red', 'Tidak masuk pendapatan')?>
        <?=adminKpi('Pendapatan', formatRupiah($s['omzet']), 'wallet', 'blue', (int)$s['selesai'] > 0 ? 'Rata-rata ' . formatRupiah((float)$s['omzet'] / (int)$s['selesai']) . ' / pesanan' : 'Belum ada pesanan selesai')?>
    </section>
    <section class="panel data-card report-table"><div class="panel-head"><div class="panel-title-wrap"><span class="panel-title-icon"><?=adminIcon('calendar')?></span><div><div class="panel-title">Rekap Per Hari</div><div class="panel-sub"><?=count($days)?> hari ada transaksi</div></div></div></div>
        <div class="table-scroll"><table class="table-modern"><thead><tr><th>Tanggal</th><th>Jumlah Pesanan</th><th style="min-width:200px">Pendapatan (Selesai)</th></tr></thead><tbody>
        <?php foreach ($days as $d): ?><tr><td><?=e(date('d M Y', strtotime($d['d'])))?></td><td><?=(int)$d['n']?></td><td><div class="bar-cell"><span class="money"><?=formatRupiah($d['omzet'])?></span><?=$bar((float)$d['omzet'], (float)$maxOmzet)?></div></td></tr><?php endforeach; if (!$days): ?><tr><td colspan="3"><div class="empty-state"><strong>Tidak ada data pada periode ini.</strong>Coba perluas rentang tanggal.</div></td></tr><?php endif; ?></tbody></table></div></section>
    <section class="panel data-card report-table"><div class="panel-head"><div class="panel-title-wrap"><span class="panel-title-icon"><?=adminIcon('receipt')?></span><div><div class="panel-title">Daftar Pesanan</div><div class="panel-sub">Menampilkan hingga 100 pesanan terbaru — unduh Excel/PDF untuk data lengkap.</div></div></div></div>
        <div class="table-scroll"><table class="table-modern"><thead><tr><th>No Invoice</th><th>Tanggal</th><th>Customer</th><th>Status</th><th style="text-align:right">Total</th></tr></thead><tbody>
        <?php foreach ($orders as $o): ?><tr><td><a class="table-link" href="pesanan_detail.php?id=<?=(int)$o['id']?>" data-nav><?=e($o['kode_pesanan'])?></a></td><td><?=e(date('d M Y H:i', strtotime($o['created_at'])))?></td><td><?=e($o['nama_penerima'])?></td><td><span class="order-status <?=adminOrderStatusClass($o['status'])?>"><?=e($o['status'])?></span></td><td style="text-align:right"><span class="money"><?=formatRupiah($o['total_bayar'])?></span></td></tr><?php endforeach; if (!$orders): ?><tr><td colspan="5"><div class="empty-state"><strong>Tidak ada pesanan.</strong></div></td></tr><?php endif; ?></tbody></table></div></section>

<?php elseif ($jenis === 'produk'):
    $st = $pdo->prepare("SELECT p.id, p.nama, p.stok, c.nama kategori,
        COALESCE(SUM(CASE WHEN o.status <> 'Dibatalkan' THEN oi.qty END),0) terjual,
        COALESCE(SUM(CASE WHEN o.status <> 'Dibatalkan' THEN oi.subtotal END),0) omzet
        FROM products p LEFT JOIN categories c ON c.id=p.category_id
        LEFT JOIN v_order_items oi ON oi.product_id=p.id
        LEFT JOIN v_orders o ON o.id=oi.order_id AND o.created_at BETWEEN ? AND ?" . adminScopeSql('o') . "
        GROUP BY p.id, p.nama, p.stok, c.nama ORDER BY terjual DESC, p.nama");
    $st->execute($range); $rows = $st->fetchAll();
    $qty = 0; $omzet = 0.0; $maxQty = 0; $low = 0;
    foreach ($rows as $r) { $qty += (int)$r['terjual']; $omzet += (float)$r['omzet']; $maxQty = max($maxQty, (int)$r['terjual']); if ((int)$r['stok'] <= ADMIN_LOW_STOCK) $low++; } ?>
    <section class="kpi-grid">
        <?=adminKpi('Jumlah Produk', number_format(count($rows), 0, ',', '.'), 'box', 'brown', 'Terdaftar di katalog')?>
        <?=adminKpi('Unit Terjual', number_format($qty, 0, ',', '.'), 'cart', 'green', 'Pada periode terpilih')?>
        <?=adminKpi('Omzet Produk', formatRupiah($omzet), 'wallet', 'blue', 'Tidak termasuk pesanan batal')?>
        <?=adminKpi('Stok Perlu Perhatian', number_format($low, 0, ',', '.'), 'alert', 'orange', 'Menipis atau habis')?>
    </section>
    <section class="panel data-card report-table"><div class="panel-head"><div class="panel-title-wrap"><span class="panel-title-icon"><?=adminIcon('file-text')?></span><div><div class="panel-title">Kinerja Produk</div><div class="panel-sub">Diurutkan dari yang paling laku</div></div></div></div>
        <div class="table-scroll"><table class="table-modern"><thead><tr><th>Produk</th><th>Kategori</th><th style="min-width:170px">Terjual</th><th>Omzet</th><th>Stok</th><th>Status</th></tr></thead><tbody>
        <?php foreach ($rows as $r): $sk = adminStockStatus((int)$r['stok']); ?><tr><td><strong><?=e($r['nama'])?></strong></td><td><?=e($r['kategori'] ?? '—')?></td><td><div class="bar-cell"><strong><?=(int)$r['terjual']?></strong><?=$bar((float)$r['terjual'], (float)$maxQty, 'gold')?></div></td><td><?=formatRupiah($r['omzet'])?></td><td><?=(int)$r['stok']?></td><td><span class="stock-badge <?=$sk['class']?>"><?=$sk['label']?></span></td></tr><?php endforeach; if (!$rows): ?><tr><td colspan="6"><div class="empty-state"><strong>Belum ada produk.</strong></div></td></tr><?php endif; ?></tbody></table></div></section>

<?php else:
    $st = $pdo->prepare("SELECT COALESCE(SUM(o.total_bayar),0) pendapatan, COALESCE(SUM(" . voucherDiscountSql($pdo) . "),0) diskon FROM orders o WHERE " . erpRevenueCond('o') . " AND o.created_at BETWEEN ? AND ?");
    $st->execute($range); $f = $st->fetch();
    $bj = $pdo->prepare("SELECT COALESCE(SUM(total_bayar),0) FROM orders WHERE status IN ('Menunggu','Dikonfirmasi','Diproses','Siap Diantar','Dikirim') AND created_at BETWEEN ? AND ?"); $bj->execute($range); $f['berjalan'] = $bj->fetchColumn();
    $rf = $pdo->prepare('SELECT COALESCE(SUM(jumlah),0) FROM refunds WHERE created_at BETWEEN ? AND ?'); $rf->execute($range); $refund = (float)$rf->fetchColumn();
    $f['bersih'] = (float)$f['pendapatan'] - $refund;
    $es = $pdo->prepare('SELECT COALESCE(SUM(jumlah),0) FROM expenses WHERE tanggal BETWEEN ? AND ?'); $es->execute([$from, $to]); $exp = (float)$es->fetchColumn();
    $profit = (float)$f['bersih'] - $exp;
    $cs = $pdo->prepare('SELECT kategori, COUNT(*) n, SUM(jumlah) total FROM expenses WHERE tanggal BETWEEN ? AND ? GROUP BY kategori ORDER BY total DESC'); $cs->execute([$from, $to]); $cats = $cs->fetchAll();
    $maxCat = 0; foreach ($cats as $c) $maxCat = max($maxCat, (float)$c['total']); ?>
    <section class="kpi-grid">
        <?=adminKpi('Pendapatan Bersih', formatRupiah($f['bersih']), 'trend-up', 'green', 'Lunas − refund')?>
        <?=adminKpi('Pengeluaran', formatRupiah($exp), 'trend-down', 'red', 'Dari menu Pengeluaran')?>
        <?=adminKpi($profit >= 0 ? 'Laba' : 'Rugi', formatRupiah(abs($profit)), 'chart', $profit >= 0 ? 'blue' : 'red', $profit >= 0 ? 'Pendapatan bersih − pengeluaran' : 'Pengeluaran melebihi pendapatan')?>
        <?=adminKpi('Pesanan Berjalan', formatRupiah($f['berjalan']), 'clock', 'orange', 'Belum selesai')?>
    </section>
    <section class="panel data-card report-table"><div class="panel-head"><div class="panel-title-wrap"><span class="panel-title-icon"><?=adminIcon('file-chart')?></span><div><div class="panel-title">Ringkasan Keuangan</div><div class="panel-sub">Periode terpilih</div></div></div></div>
        <div class="table-scroll"><table class="table-modern"><tbody>
            <tr><td><strong>Pendapatan kotor (pembayaran Lunas, pesanan tidak dibatalkan)</strong></td><td style="text-align:right"><span class="money"><?=formatRupiah($f['pendapatan'])?></span></td></tr>
            <tr><td>Refund (pengurang)</td><td style="text-align:right">− <?=formatRupiah($refund)?></td></tr>
            <tr><td><strong>Pendapatan bersih</strong></td><td style="text-align:right"><span class="money"><?=formatRupiah($f['bersih'])?></span></td></tr>
            <tr><td>Diskon/voucher yang diberikan (sudah termasuk dalam harga)</td><td style="text-align:right"><?=formatRupiah($f['diskon'])?></td></tr>
            <tr><td>Pesanan berjalan (belum selesai)</td><td style="text-align:right"><?=formatRupiah($f['berjalan'])?></td></tr>
            <tr><td>Pengeluaran</td><td style="text-align:right"><?=formatRupiah($exp)?></td></tr>
            <tr class="total-row"><td>Laba / Rugi</td><td style="text-align:right;color:<?=$profit >= 0 ? '#2f7d4e' : '#bd3947'?>"><?=($profit < 0 ? '− ' : '') . formatRupiah(abs($profit))?></td></tr>
        </tbody></table></div></section>
    <section class="panel data-card report-table"><div class="panel-head"><div class="panel-title-wrap"><span class="panel-title-icon"><?=adminIcon('wallet')?></span><div><div class="panel-title">Pengeluaran per Kategori</div><div class="panel-sub"><a class="table-link no-print" href="pengeluaran.php?dari=<?=e($from)?>&amp;sampai=<?=e($to)?>" data-nav>Kelola pengeluaran →</a></div></div></div></div>
        <div class="table-scroll"><table class="table-modern"><thead><tr><th>Kategori</th><th>Catatan</th><th style="min-width:220px">Total</th></tr></thead><tbody>
        <?php foreach ($cats as $c): ?><tr><td><span class="tag-pill"><?=e($c['kategori'])?></span></td><td><?=(int)$c['n']?></td><td><div class="bar-cell"><span class="money"><?=formatRupiah($c['total'])?></span><?=$bar((float)$c['total'], $maxCat, 'red')?></div></td></tr><?php endforeach; if (!$cats): ?><tr><td colspan="3"><div class="empty-state"><strong>Belum ada pengeluaran pada periode ini.</strong>Catat di menu Pengeluaran agar laba/rugi akurat.</div></td></tr><?php endif; ?></tbody></table></div></section>
<?php endif; ?>
<?php require __DIR__ . '/_footer.php'; ?>
