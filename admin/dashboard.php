<?php
$activePage = 'dashboard';
$pageTitle = 'Dashboard';
require __DIR__ . '/_header.php';

/* Semua angka berasal dari database. Tabel kosong => 0 (tidak error). */
function dbScalar(PDO $pdo, string $sql, array $params = [], $default = 0) {
    try { $st = $pdo->prepare($sql); $st->execute($params); $v = $st->fetchColumn(); return $v === false || $v === null ? $default : $v; }
    catch (Throwable $e) { return $default; }
}
function dbRows(PDO $pdo, string $sql, array $params = []): array {
    try { $st = $pdo->prepare($sql); $st->execute($params); return $st->fetchAll(); } catch (Throwable $e) { return []; }
}

$totalProducts   = (int)dbScalar($pdo, 'SELECT COUNT(*) FROM products WHERE deleted_at IS NULL' . adminScopeSql(''));
$totalCategories = (int)dbScalar($pdo, 'SELECT COUNT(*) FROM categories');
$totalCustomers  = adminTableExists($pdo, 'user') ? (int)dbScalar($pdo, 'SELECT COUNT(*) FROM `user` WHERE 1=1' . adminScopeSql('')) : 0;
$totalOrders     = (int)dbScalar($pdo, 'SELECT COUNT(*) FROM v_orders o WHERE 1=1' . adminScopeSql('o'));
$byStatus = [];
foreach (dbRows($pdo, 'SELECT status, COUNT(*) c FROM v_orders o WHERE 1=1' . adminScopeSql('o') . ' GROUP BY status') as $r) $byStatus[$r['status']] = (int)$r['c'];
$pending    = $byStatus['Menunggu'] ?? 0;
$processing = ($byStatus['Dikonfirmasi'] ?? 0) + ($byStatus['Diproses'] ?? 0) + ($byStatus['Siap Diantar'] ?? 0);
$shipped    = $byStatus['Dikirim'] ?? 0;
$completed  = $byStatus['Selesai'] ?? 0;

$outCount = (int)dbScalar($pdo, 'SELECT COUNT(*) FROM products WHERE stok <= 0');
$lowCount = (int)dbScalar($pdo, 'SELECT COUNT(*) FROM products WHERE deleted_at IS NULL AND stok > 0 AND stok <= stok_minimum');
$promoCount = (int)dbScalar($pdo, 'SELECT COUNT(*) FROM products p WHERE ' . shopPromoSqlCond($pdo, 'p'));

$revenue = (float)dbScalar($pdo, "SELECT COALESCE(SUM(o.total_bayar),0) FROM orders o WHERE " . erpRevenueCond('o') . adminScopeSql('o')) - (float)dbScalar($pdo, 'SELECT COALESCE(SUM(jumlah),0) FROM refunds');
$hasExpenses = adminTableExists($pdo, 'expenses');
$expense = $hasExpenses ? (float)dbScalar($pdo, 'SELECT COALESCE(SUM(jumlah),0) FROM expenses') : 0.0;
$profit = $revenue - $expense;

$stockAlerts = dbRows($pdo, 'SELECT id,nama,stok,gambar FROM products WHERE deleted_at IS NULL AND stok <= stok_minimum ORDER BY stok ASC, nama ASC LIMIT 6');
$latest = dbRows($pdo, 'SELECT id,kode_pesanan,nama_penerima,total_bayar,status,created_at FROM v_orders o WHERE 1=1' . adminScopeSql('o') . ' ORDER BY created_at DESC, id DESC LIMIT 6');
/* Produk Terlaris: dihitung per PRODUK (id), memakai nama produk TERKINI, dan per periode bergulir
   sehingga peringkat bergeser mengikuti penjualan terbaru. Pesanan dibatalkan tidak dihitung. */
$topPeriods = ['7' => '7 hari', '30' => '30 hari', '90' => '3 bulan', 'all' => 'Semua'];
$topKey = (string)($_GET['top'] ?? '30');
if (!isset($topPeriods[$topKey])) $topKey = '30';
$topDays = $topKey === 'all' ? 0 : (int)$topKey;
$topRank = function (string $dateCond) use ($pdo): array {
    return dbRows($pdo, "SELECT COALESCE(CAST(p.id AS CHAR), oi.nama_produk) AS pkey, COALESCE(p.nama, MAX(oi.nama_produk)) AS nama_produk,
            SUM(oi.qty) AS terjual, MAX(o.created_at) AS terakhir, MAX(p.gambar) AS gambar
        FROM v_order_items oi JOIN v_orders o ON o.id = oi.order_id LEFT JOIN products p ON p.id = oi.product_id
        WHERE o.status <> 'Dibatalkan' $dateCond" . adminScopeSql('o') . "
        GROUP BY pkey, p.nama ORDER BY terjual DESC, terakhir DESC, nama_produk ASC LIMIT 20");
};
$bestAll = $topRank($topDays > 0 ? " AND o.created_at >= DATE_SUB(NOW(), INTERVAL $topDays DAY)" : '');
$bestSellers = array_slice($bestAll, 0, 5);
// Perbandingan dengan periode sebelumnya (hanya untuk periode bergulir) -> penanda naik/turun peringkat.
$prevRank = [];
if ($topDays > 0) {
    foreach ($topRank(" AND o.created_at >= DATE_SUB(NOW(), INTERVAL " . (2 * $topDays) . " DAY) AND o.created_at < DATE_SUB(NOW(), INTERVAL $topDays DAY)") as $i => $r) $prevRank[$r['pkey']] = $i + 1;
}

/* Data grafik 7 hari */
$days = []; $orderCounts = []; $revenuePoints = []; $dateKeys = [];
for ($i = 6; $i >= 0; $i--) {
    $d = date('Y-m-d', strtotime("-$i days"));
    $dateKeys[] = $d; $days[] = date('j M', strtotime($d)); $orderCounts[] = 0; $revenuePoints[] = 0.0;
}
$map = [];
foreach (dbRows($pdo, "SELECT DATE(created_at) d, COUNT(*) total_order, COALESCE(SUM(CASE WHEN " . erpRevenueCond('o') . " THEN total_bayar ELSE 0 END),0) revenue FROM orders o WHERE DATE(created_at) >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)" . adminScopeSql('o') . " GROUP BY DATE(created_at)") as $r) $map[$r['d']] = $r;
foreach ($dateKeys as $i => $d) if (isset($map[$d])) { $orderCounts[$i] = (int)$map[$d]['total_order']; $revenuePoints[$i] = (float)$map[$d]['revenue']; }
$maxOrders = max(1, ...$orderCounts);
$maxRevenue = max(1, ...$revenuePoints);

/* KPI Tahap 7 — semua dari data nyata; tanpa data => tanda strip, bukan angka dummy. */
$ordersToday  = (int)dbScalar($pdo, 'SELECT COUNT(*) FROM v_orders o WHERE DATE(created_at) = CURDATE()' . adminScopeSql('o'));
$revenueToday = (float)dbScalar($pdo, "SELECT COALESCE(SUM(o.total_bayar),0) FROM orders o WHERE " . erpRevenueCond('o') . adminScopeSql('o') . " AND DATE(o.created_at) = CURDATE()");
$ratingRow = adminTableExists($pdo, 'testimonials') ? dbRows($pdo, "SELECT ROUND(AVG(rating),1) a, COUNT(*) n FROM testimonials WHERE status='Tampil'") : [];
$ratingAvg = (!empty($ratingRow[0]) && (int)$ratingRow[0]['n'] > 0) ? (float)$ratingRow[0]['a'] : null;
$ratingN   = $ratingAvg !== null ? (int)$ratingRow[0]['n'] : 0;

$dayNames = ['Sunday'=>'Minggu','Monday'=>'Senin','Tuesday'=>'Selasa','Wednesday'=>'Rabu','Thursday'=>'Kamis','Friday'=>'Jumat','Saturday'=>'Sabtu'];
$monthNames = [1=>'Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];
$todayText = ($dayNames[date('l')] ?? date('l')) . ', ' . date('j') . ' ' . $monthNames[(int)date('n')] . ' ' . date('Y');

$scope = adminDataScope();
$payPending = (int)dbScalar($pdo, "SELECT COUNT(*) FROM payments p JOIN orders o ON o.id_order = p.order_id WHERE p.status = 'Menunggu' AND p.is_void = 0 AND o.status = 'Menunggu'" . adminScopeSql('o'));
$demoOrders = (int)dbScalar($pdo, 'SELECT COUNT(*) FROM orders WHERE is_demo = 1');
$byCat = dbRows($pdo, "SELECT COALESCE(c.nama,'Tanpa kategori') kategori, SUM(oi.qty) qty, SUM(oi.subtotal) omzet
    FROM order_items oi JOIN orders o ON o.id_order = oi.id_order LEFT JOIN products p ON p.id = oi.id_produk LEFT JOIN categories c ON c.id = p.category_id
    WHERE " . erpRevenueCond('o') . adminScopeSql('o') . " GROUP BY kategori ORDER BY omzet DESC");
$catMax = max(1, ...array_map(fn($r) => (float)$r['omzet'], $byCat ?: [['omzet' => 1]]));

$stats = [
    ['Total Produk',     $totalProducts,   'metric-brown',     'brown',     'box',      $outCount > 0 ? "$outCount produk habis" : 'Semua produk tersedia'],
    ['Total Kategori',   $totalCategories, 'metric-green',     'green',     'category', 'Pengelompokan menu'],
    ['Total Customer',   $totalCustomers,  'metric-purple',    'purple',    'users',    'Akun pelanggan terdaftar'],
    ['Total Pesanan',    $totalOrders,     'metric-red',       'red',       'cart',     'Semua status'],
    ['Pembayaran Menunggu', $payPending, 'metric-orange', 'orange', 'wallet', 'Menunggu verifikasi/pembayaran'],
    ['Pesanan Menunggu', $pending,         'metric-orange',    'orange',    'clock',    'Perlu ditindaklanjuti'],
    ['Pesanan Diproses', $processing,      'metric-teal',      'teal',      'refresh',  'Sedang disiapkan'],
    ['Pesanan Dikirim',  $shipped,         'metric-blue',      'blue',      'truck',    'Dalam pengiriman'],
    ['Pesanan Selesai',  $completed,       'metric-darkgreen', 'darkgreen', 'check-circle', 'Sudah tuntas'],
    ['Pesanan Hari Ini', $ordersToday,     'metric-blue',      'blue',      'calendar', 'Masuk sejak 00.00'],
    ['Penjualan Hari Ini', formatRupiah($revenueToday), 'metric-green', 'green', 'wallet', 'Pembayaran lunas hari ini'],
    ['Stok Menipis',     $lowCount + $outCount, 'metric-orange', 'orange',  'alert',    "$outCount habis · $lowCount menipis"],
    ['Rating Pelanggan', $ratingAvg !== null ? number_format($ratingAvg, 1, ',', '.') . ' / 5' : '—', 'metric-purple', 'purple', 'star', $ratingAvg !== null ? "Dari $ratingN testimoni tampil" : 'Belum ada testimoni tampil'],
];
?>
<div class="breadcrumb">Dashboard / Ringkasan</div>
<section class="hero-row">
    <div class="hero-brand">
        <img class="hero-logo" src="../assets/logo-round.png" alt="Logo Djakarta Parfum" width="64" height="64">
        <div>
            <h1 class="welcome-title">Selamat Datang, <?=e($adminName)?></h1>
            <p class="welcome-sub"><strong>Djakarta Parfum</strong> — ringkasan toko dari data terbaru di database.</p>
        </div>
    </div>
    <div class="date-pill"><?=adminIcon('calendar')?><span><?=e($todayText)?></span></div>
</section>

<?php if ($demoOrders > 0 || $scope !== 'real'): ?>
<div class="helper-card" style="display:flex;gap:10px;align-items:center;flex-wrap:wrap;margin-bottom:14px">
    <strong>Cakupan data:</strong>
    <?php foreach (['semua' => 'Semua', 'real' => 'Hanya nyata', 'demo' => 'Hanya DEMO'] as $k => $t): if (DP_ENV === 'production' && $k !== 'real') continue; ?>
        <a class="btn <?= $scope === $k ? 'btn-primary' : 'btn-ghost' ?> btn-sm" href="dashboard.php?data=<?= $k ?>"><?= e($t) ?></a>
    <?php endforeach; ?>
    <span style="color:#6f665a;font-size:13px"><?= DP_ENV === 'production' ? 'Mode production: data DEMO tidak ikut laporan.' : 'Mode development: ' . $demoOrders . ' pesanan DEMO tersimpan (hapus dengan database/clear_demo.sql).' ?></span>
</div>
<?php endif; ?>
<section class="stats-grid">
    <?php foreach ($stats as [$label, $value, $cls, $iconCls, $icon, $note]): ?>
        <article class="metric-card <?=$cls?>">
            <div class="metric-top">
                <div>
                    <div class="metric-label"><?=e($label)?></div>
                    <div class="metric-value"><?=is_string($value) ? e($value) : number_format($value, 0, ',', '.')?></div>
                    <div class="metric-foot"><span><?=e($note)?></span></div>
                </div>
                <div class="metric-icon <?=$iconCls?>"><?=adminIcon($icon)?></div>
            </div>
        </article>
    <?php endforeach; ?>
</section>

<section class="finance-grid">
    <article class="finance-card revenue"><div class="finance-icon" style="background:#8558a8"><?=adminIcon('wallet')?></div><div><div class="finance-label">Pendapatan</div><div class="finance-value"><?=formatRupiah($revenue)?></div><div class="finance-note">Dari pesanan berstatus Selesai</div></div></article>
    <article class="finance-card expense"><div class="finance-icon" style="background:#dc5361"><?=adminIcon('trend-down')?></div><div><div class="finance-label">Pengeluaran</div><div class="finance-value"><?=$hasExpenses ? formatRupiah($expense) : '—'?></div><div class="finance-note"><?=$hasExpenses ? 'Total dari modul pengeluaran' : 'Belum ada data pengeluaran'?></div></div></article>
    <article class="finance-card profit"><div class="finance-icon" style="background:#506b82"><?=adminIcon('chart')?></div><div><div class="finance-label">Laba / Rugi</div><div class="finance-value"><?=$hasExpenses ? formatRupiah($profit) : '—'?></div><div class="finance-note"><?=$hasExpenses ? 'Pendapatan dikurangi pengeluaran' : 'Tersedia setelah pengeluaran dicatat'?></div></div></article>
</section>
<section class="panel" style="margin-bottom:18px"><div class="panel-head"><div class="panel-title-wrap"><div><div class="panel-title">Penjualan per Kategori</div><div class="panel-sub">Omzet pesanan berstatus bayar lunas &amp; tidak dibatalkan</div></div></div></div>
    <div style="padding:6px 18px 18px;display:grid;gap:10px">
    <?php foreach ($byCat as $r): ?><div style="display:grid;grid-template-columns:150px 1fr 160px;gap:10px;align-items:center;font-size:14px"><span><?= e($r['kategori']) ?></span>
        <span style="background:#efe7da;border-radius:6px;height:14px;overflow:hidden"><span style="display:block;height:100%;width:<?= max(3, round((float)$r['omzet'] / $catMax * 100)) ?>%;background:linear-gradient(90deg,#c9a66b,#a8864c)"></span></span>
        <span style="text-align:right"><b><?= e(formatRupiah($r['omzet'])) ?></b> <small>(<?= (int)$r['qty'] ?> item)</small></span></div><?php endforeach; ?>
    <?php if (!$byCat): ?><div class="empty-state"><strong>Belum ada penjualan lunas.</strong></div><?php endif; ?></div></section>


<div class="dashboard-row two">
    <section class="panel">
        <div class="panel-head"><div class="panel-title-wrap"><span class="panel-title-icon"><?=adminIcon('trend-up')?></span><div><div class="panel-title">Pesanan 7 Hari Terakhir</div><div class="panel-sub">Jumlah pesanan masuk per hari</div></div></div></div>
        <div class="chart-wrap">
            <div class="chart-grid">
                <div class="y-axis"><span><?=$maxOrders?></span><span><?=ceil($maxOrders*.75)?></span><span><?=ceil($maxOrders*.5)?></span><span><?=ceil($maxOrders*.25)?></span><span>0</span></div>
                <div class="chart-area">
                    <div class="line-grid"></div>
                    <?php
                    $pts = []; $n = count($orderCounts);
                    foreach ($orderCounts as $i => $val) { $x = ($i / ($n - 1)) * 100; $y = 96 - ($val / $maxOrders) * 78; $pts[] = round($x, 2) . ',' . round($y, 2); }
                    $pointString = implode(' ', $pts);
                    ?>
                    <svg class="line-svg" viewBox="0 0 100 100" preserveAspectRatio="none"><defs><linearGradient id="area" x1="0" x2="0" y1="0" y2="1"><stop offset="0" stop-color="#c2a572" stop-opacity=".35"/><stop offset="1" stop-color="#c2a572" stop-opacity="0"/></linearGradient></defs><polyline points="0,96 <?=$pointString?> 100,96" fill="url(#area)" stroke="none"/><polyline points="<?=$pointString?>" fill="none" stroke="#caaa72" stroke-width="2.2" vector-effect="non-scaling-stroke" stroke-linecap="round" stroke-linejoin="round"/></svg>
                    <?php foreach ($orderCounts as $i => $val): $left = ($i / ($n - 1)) * 100; $bottom = 4 + ($val / $maxOrders) * 78; ?><span title="<?=e($days[$i])?>: <?=$val?> pesanan" style="position:absolute;left:<?=round($left,2)?>%;bottom:calc(<?=round($bottom,2)?>% - 3px);width:6px;height:6px;transform:translateX(-50%);border-radius:50%;background:#caaa72;border:2px solid #fff;box-shadow:0 1px 4px rgba(166,106,63,.35)"></span><?php endforeach; ?>
                </div>
            </div>
            <div class="x-axis"><?php foreach ($days as $d): ?><span><?=e($d)?></span><?php endforeach; ?></div>
        </div>
    </section>

    <section class="panel">
        <div class="panel-head"><div class="panel-title-wrap"><span class="panel-title-icon"><?=adminIcon('chart')?></span><div><div class="panel-title">Pendapatan 7 Hari</div><div class="panel-sub">Nilai pesanan selesai per hari</div></div></div></div>
        <div class="bar-chart">
            <?php foreach ($revenuePoints as $i => $val): $h = ($val / $maxRevenue) * 100; ?><div class="bar-col" title="<?=e(formatRupiah($val))?>"><span class="bar revenue" style="height:<?=max(2, round($h, 1))?>%"></span><span class="bar-label"><?=e($days[$i])?></span></div><?php endforeach; ?>
        </div>
    </section>
</div>

<div class="dashboard-row bottom">
    <section class="panel">
        <div class="panel-head"><div class="panel-title-wrap"><span class="panel-title-icon" style="color:#caaa72"><?=adminIcon('alert')?></span><div><div class="panel-title">Stok Perlu Diperhatikan</div><div class="panel-sub"><?=$outCount?> habis · <?=$lowCount?> menipis</div></div></div><a class="panel-link" href="produk.php?stok=menipis" data-nav>Lihat Semua →</a></div>
        <div class="alert-list">
            <?php if ($stockAlerts): foreach ($stockAlerts as $row): $st = adminStockStatus((int)$row['stok']); ?>
                <div class="alert-row"><span class="alert-dot <?=$st['key']==='habis'?'red':''?>"></span><div><div class="alert-name"><?=e($row['nama'])?></div><div class="alert-meta">Sisa stok: <?=(int)$row['stok']?> pcs</div></div><span class="stock-badge <?=$st['class']?>"><?=$st['label']?></span></div>
            <?php endforeach; else: ?><div class="muted" style="padding:14px">Semua stok produk dalam kondisi aman.</div><?php endif; ?>
        </div>
    </section>

    <section class="panel">
        <div class="panel-head"><div class="panel-title-wrap"><span class="panel-title-icon"><?=adminIcon('award')?></span><div><div class="panel-title">Produk Terlaris</div><div class="panel-sub">Berdasarkan jumlah terjual · <?=e($topKey === 'all' ? 'semua waktu' : $topPeriods[$topKey] . ' terakhir')?></div></div></div></div>
        <div class="chips" style="padding:0 16px 8px;gap:6px;flex-wrap:wrap">
            <?php foreach ($topPeriods as $k => $lbl): ?><a class="chip-link <?=$topKey === (string)$k ? 'active' : ''?>" href="dashboard.php?top=<?=e((string)$k)?>" data-nav><?=e($lbl)?></a><?php endforeach; ?>
        </div>
        <div class="list">
            <?php if ($bestSellers): foreach ($bestSellers as $i => $p):
                $rank = $i + 1; $prev = $prevRank[$p['pkey']] ?? null;
                if ($topDays === 0) $trend = '';
                elseif ($prev === null) $trend = '<span style="color:#7a5cc4;font-weight:700">● Baru naik</span>';
                elseif ($prev > $rank) $trend = '<span style="color:#1f7a4d;font-weight:700">▲ naik ' . ($prev - $rank) . '</span>';
                elseif ($prev < $rank) $trend = '<span style="color:#c0392b;font-weight:700">▼ turun ' . ($rank - $prev) . '</span>';
                else $trend = '<span style="color:#6f665a">– tetap</span>'; ?>
                <div class="product-row">
                    <img class="product-thumb" src="<?=e(adminProductImageUrl($p['gambar'] ?? null))?>" alt="" onerror="this.src='../user/img/gambarHeader.jpeg'">
                    <div><div class="product-name"><?=e($p['nama_produk'])?></div><div class="product-meta">Peringkat <?=$rank?><?=$trend !== '' ? ' · ' . $trend : ''?></div></div>
                    <div class="product-num"><?=(int)$p['terjual']?> terjual</div>
                </div>
            <?php endforeach; else: ?><div class="muted" style="padding:14px">Belum ada penjualan pada periode ini.</div><?php endif; ?>
        </div>
    </section>

    <section class="panel">
        <div class="panel-head"><div class="panel-title-wrap"><span class="panel-title-icon"><?=adminIcon('cart')?></span><div><div class="panel-title">Pesanan Terbaru</div><div class="panel-sub"><?=$promoCount?> produk sedang promo</div></div></div><a class="panel-link" href="pesanan.php" data-nav>Semua →</a></div>
        <div class="table-wrap">
            <table class="table"><thead><tr><th>Invoice</th><th>Customer</th><th>Status</th></tr></thead><tbody>
            <?php if ($latest): foreach ($latest as $row): ?><tr><td><a class="table-link" href="pesanan_detail.php?id=<?=(int)$row['id']?>" data-nav><?=e($row['kode_pesanan'])?></a><div class="product-meta"><?=formatRupiah($row['total_bayar'])?></div></td><td><?=e($row['nama_penerima'])?></td><td><span class="order-status <?=adminOrderStatusClass($row['status'])?>"><?=e($row['status'])?></span></td></tr><?php endforeach; else: ?><tr><td colspan="3" style="padding:26px 8px;color:#929aa4">Belum ada pesanan.</td></tr><?php endif; ?></tbody></table>
        </div>
    </section>
</div>
<?php require __DIR__ . '/_footer.php'; ?>
