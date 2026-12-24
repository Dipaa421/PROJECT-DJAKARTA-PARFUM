<?php
$activePage = 'analitik';
$pageTitle = 'Analitik & Statistik';
require __DIR__ . '/_header.php';

[$from, $to] = adminReportRange();
$rev = erpRevenueCond('o');
$p = [$from, $to];
$one = function (string $sql, array $params = []) use ($pdo) { $st = $pdo->prepare($sql); $st->execute($params); return $st->fetch(); };

$ord = $one("SELECT COUNT(*) total, SUM(o.status='Selesai') selesai, SUM(o.status='Dibatalkan') batal, SUM(o.status IN ('Menunggu','Dikonfirmasi','Diproses','Siap Diantar','Dikirim')) berjalan
             FROM orders o WHERE DATE(o.created_at) BETWEEN ? AND ?", $p);
$pend = $one("SELECT COALESCE(SUM(o.total_bayar),0) gross, COUNT(*) n FROM orders o WHERE $rev AND DATE(o.created_at) BETWEEN ? AND ?", $p);
$refund = (float)$one('SELECT COALESCE(SUM(jumlah),0) t FROM refunds WHERE DATE(created_at) BETWEEN ? AND ?', $p)['t'];
$net = (float)$pend['gross'] - $refund;
$users = $one('SELECT COUNT(*) total, SUM(DATE(created_at) BETWEEN ? AND ?) baru FROM `user`', $p);
$visits = (int)$one('SELECT COUNT(*) n FROM site_visits WHERE visit_date BETWEEN ? AND ?', $p)['n'];
$visitStart = $pdo->query('SELECT MIN(visit_date) FROM site_visits')->fetchColumn();

// Tren harian (pendapatan & jumlah pesanan) — semua hari pada rentang diisi 0 bila kosong.
$st = $pdo->prepare("SELECT DATE(o.created_at) d, COUNT(*) n, COALESCE(SUM(CASE WHEN $rev THEN o.total_bayar ELSE 0 END),0) r FROM orders o WHERE DATE(o.created_at) BETWEEN ? AND ? GROUP BY DATE(o.created_at)");
$st->execute($p); $byDay = []; foreach ($st->fetchAll() as $r) $byDay[$r['d']] = $r;
$days = []; for ($t = strtotime($from); $t <= strtotime($to) && count($days) < 366; $t += 86400) { $d = date('Y-m-d', $t); $days[] = ['d' => $d, 'n' => (int)($byDay[$d]['n'] ?? 0), 'r' => (float)($byDay[$d]['r'] ?? 0)]; }

$top = $pdo->prepare("SELECT i.nama_produk, SUM(i.qty) qty, SUM(i.subtotal) omzet FROM order_items i JOIN orders o ON o.id_order = i.id_order WHERE $rev AND DATE(o.created_at) BETWEEN ? AND ? GROUP BY i.id_produk, i.nama_produk ORDER BY qty DESC LIMIT 10");
$top->execute($p); $top = $top->fetchAll();
$cat = $pdo->prepare("SELECT COALESCE(c.nama,'Tanpa kategori') kategori, SUM(i.qty) qty, SUM(i.subtotal) omzet FROM order_items i JOIN orders o ON o.id_order = i.id_order LEFT JOIN products pr ON pr.id = i.id_produk LEFT JOIN categories c ON c.id = pr.category_id WHERE $rev AND DATE(o.created_at) BETWEEN ? AND ? GROUP BY c.nama ORDER BY omzet DESC");
$cat->execute($p); $cat = $cat->fetchAll();
$active = $one("SELECT COUNT(DISTINCT o.id_user) n FROM orders o WHERE DATE(o.created_at) BETWEEN ? AND ?", $p)['n'];

/** Grafik garis SVG responsif dari data harian. */
function anSvgLine(array $days, string $key, string $color, bool $money): string {
    $w = 760; $h = 220; $pad = 34; $n = count($days); if ($n === 0) return '';
    $max = max(1, max(array_column($days, $key)));
    $pts = []; foreach ($days as $i => $d) { $x = $pad + ($n > 1 ? ($w - 2 * $pad) * $i / ($n - 1) : ($w - 2 * $pad) / 2); $y = $h - $pad - ($h - 2 * $pad) * ($d[$key] / $max); $pts[] = round($x, 1) . ',' . round($y, 1); }
    $svg = '<svg viewBox="0 0 ' . $w . ' ' . $h . '" style="width:100%;height:auto" role="img" aria-label="Grafik harian">';
    $svg .= '<line x1="' . $pad . '" y1="' . ($h - $pad) . '" x2="' . ($w - $pad) . '" y2="' . ($h - $pad) . '" stroke="#dfd9cd"/>';
    $svg .= '<text x="' . $pad . '" y="14" font-size="11" fill="#6f665a">' . ($money ? 'maks ' . htmlspecialchars(formatRupiah($max)) : 'maks ' . (int)$max) . '</text>';
    $svg .= '<polyline fill="none" stroke="' . $color . '" stroke-width="2.5" points="' . implode(' ', $pts) . '"/>';
    foreach ($pts as $i => $pt) { [$x, $y] = explode(',', $pt); $svg .= '<circle cx="' . $x . '" cy="' . $y . '" r="' . ($n > 60 ? 1.2 : 3) . '" fill="' . $color . '"><title>' . htmlspecialchars(date('d M', strtotime($days[$i]['d'])) . ': ' . ($money ? formatRupiah($days[$i][$key]) : $days[$i][$key])) . '</title></circle>'; }
    $svg .= '<text x="' . $pad . '" y="' . ($h - 10) . '" font-size="11" fill="#6f665a">' . htmlspecialchars(date('d M', strtotime($days[0]['d']))) . '</text><text x="' . ($w - $pad) . '" y="' . ($h - 10) . '" font-size="11" text-anchor="end" fill="#6f665a">' . htmlspecialchars(date('d M', strtotime($days[$n - 1]['d']))) . '</text></svg>';
    return $svg;
}
?>
<div class="breadcrumb">Dashboard / Analitik</div>
<div class="page-heading"><div><strong>Analitik &amp; Statistik</strong><p>Semua angka dihitung langsung dari database pada periode <?=e(date('d M Y', strtotime($from)))?> – <?=e(date('d M Y', strtotime($to)))?>. Pendapatan hanya dari pesanan tidak dibatalkan dengan pembayaran Lunas terverifikasi.</p></div></div>
<section class="report-toolbar no-print"><form class="filter-bar" method="get"><input class="filter-input" type="date" name="dari" value="<?=e($from)?>"><input class="filter-input" type="date" name="sampai" value="<?=e($to)?>"><button class="btn btn-ghost btn-sm">Terapkan</button></form><?=adminPresetChips('analitik.php', [], $from, $to)?></section>
<section class="kpi-grid">
<?=adminKpi('Jumlah Pesanan', number_format((int)$ord['total'], 0, ',', '.'), 'cart', 'brown', 'Semua status')?>
<?=adminKpi('Pesanan Selesai', number_format((int)$ord['selesai'], 0, ',', '.'), 'check-circle', 'green', (int)$ord['berjalan'] . ' sedang berjalan')?>
<?=adminKpi('Pesanan Dibatalkan', number_format((int)$ord['batal'], 0, ',', '.'), 'alert', 'red', 'Tidak dihitung pendapatan')?>
<?=adminKpi('Pendapatan Bersih', formatRupiah($net), 'wallet', 'green', 'Kotor ' . formatRupiah($pend['gross']) . ' − refund ' . formatRupiah($refund))?>
<?=adminKpi('Pelanggan Terdaftar', number_format((int)$users['total'], 0, ',', '.'), 'users', 'blue', (int)$users['baru'] . ' baru pada periode · ' . (int)$active . ' bertransaksi')?>
<?=adminKpi('Pengunjung (sesi unik)', $visitStart ? number_format($visits, 0, ',', '.') : 'Belum tercatat', 'trend-up', 'orange', $visitStart ? 'Pencatatan sejak ' . date('d M Y', strtotime($visitStart)) : 'Pencatat aktif; data muncul setelah ada kunjungan')?>
</section>
<div class="expense-layout" style="grid-template-columns:1fr 1fr">
<section class="panel data-card" style="padding:14px"><div class="panel-title">Grafik Pendapatan Harian</div><?=anSvgLine($days, 'r', '#1b1917', true)?></section>
<section class="panel data-card" style="padding:14px"><div class="panel-title">Tren Jumlah Pesanan</div><?=anSvgLine($days, 'n', '#c2a572', false)?></section></div>
<div class="expense-layout" style="grid-template-columns:1fr 1fr">
<section class="panel data-card" id="terlaris"><div class="panel-head"><div class="panel-title">Produk Terlaris</div></div><div class="table-scroll"><table class="table-modern"><thead><tr><th>#</th><th>Produk</th><th>Terjual</th><th style="text-align:right">Omzet</th></tr></thead><tbody>
<?php foreach ($top as $i => $r): ?><tr><td><?=$i+1?></td><td><?=e($r['nama_produk'])?></td><td><?=(int)$r['qty']?></td><td style="text-align:right"><?=formatRupiah($r['omzet'])?></td></tr><?php endforeach; if (!$top): ?><tr><td colspan="4"><div class="empty-state"><strong>Belum ada penjualan lunas pada periode ini.</strong></div></td></tr><?php endif; ?></tbody></table></div></section>
<section class="panel data-card" id="kategori-terlaris"><div class="panel-head"><div class="panel-title">Kategori Terlaris</div></div><div class="table-scroll"><table class="table-modern"><thead><tr><th>Kategori</th><th>Terjual</th><th style="text-align:right">Omzet</th></tr></thead><tbody>
<?php foreach ($cat as $r): ?><tr><td><?=e($r['kategori'])?></td><td><?=(int)$r['qty']?></td><td style="text-align:right"><?=formatRupiah($r['omzet'])?></td></tr><?php endforeach; if (!$cat): ?><tr><td colspan="3"><div class="empty-state"><strong>Belum ada data.</strong></div></td></tr><?php endif; ?></tbody></table></div></section></div>
<?php require __DIR__ . '/_footer.php'; ?>
