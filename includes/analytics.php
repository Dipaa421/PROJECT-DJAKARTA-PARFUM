<?php
require_once __DIR__ . '/mb_compat.php';
/**
 * Backend 2 — Analitik & Statistik. Semua angka dari database aktual.
 * "Transaksi valid" = pesanan TIDAK dibatalkan dengan pembayaran terakhir Lunas (erpRevenueCond), dihitung per TANGGAL PESANAN.
 * (Laporan Keuangan memakai basis kas per tanggal pembayaran diterima — selisih periode dapat terjadi dan itu disengaja.)
 */

const AN_GRANULARITY = ['harian' => 'Harian', 'mingguan' => 'Mingguan', 'bulanan' => 'Bulanan', 'tahunan' => 'Tahunan'];

function anRows(PDO $pdo, string $sql, array $p = []): array { $st = $pdo->prepare($sql); $st->execute($p); return $st->fetchAll(); }
function anOne(PDO $pdo, string $sql, array $p = []): array { $st = $pdo->prepare($sql); $st->execute($p); return $st->fetch() ?: []; }

/** Persentase perubahan; null bila pembanding 0 (tidak dapat dihitung). */
function anPctChange(float $now, float $prev): ?float
{
    if ($prev == 0.0) return $now == 0.0 ? 0.0 : null;
    return ($now - $prev) / $prev * 100;
}

function anTrendText(?float $pct): string
{
    if ($pct === null) return 'Baru (periode pembanding 0)';
    if (abs($pct) < 0.05) return 'Stabil (0%)';
    return ($pct > 0 ? 'Naik ' : 'Turun ') . number_format(abs($pct), 1, ',', '.') . '%';
}

/** Periode pembanding: rentang sama panjang tepat sebelum $from. */
function anPrevRange(string $from, string $to): array
{
    $days = (int)round((strtotime($to) - strtotime($from)) / 86400) + 1;
    return [date('Y-m-d', strtotime("-$days days", strtotime($from))), date('Y-m-d', strtotime('-1 day', strtotime($from)))];
}

function anBucketExpr(string $gran): string
{
    return match ($gran) {
        'mingguan' => "DATE_FORMAT(DATE_SUB(DATE(o.created_at), INTERVAL WEEKDAY(o.created_at) DAY), '%Y-%m-%d')",   // Senin awal minggu
        'bulanan'  => "DATE_FORMAT(o.created_at, '%Y-%m')",
        'tahunan'  => "DATE_FORMAT(o.created_at, '%Y')",
        default    => 'DATE(o.created_at)',
    };
}

/** Penjualan transaksi valid per bucket waktu. */
function anSalesSeries(PDO $pdo, string $from, string $to, string $gran = 'harian'): array
{
    $b = anBucketExpr($gran);
    return anRows($pdo, "SELECT $b AS b, COUNT(*) AS n, COALESCE(SUM(o.total_bayar),0) AS omzet,
            COALESCE(SUM((SELECT SUM(i.qty) FROM order_items i WHERE i.id_order = o.id_order)),0) AS qty
        FROM orders o WHERE " . erpRevenueCond('o') . ' AND DATE(o.created_at) BETWEEN ? AND ? GROUP BY b ORDER BY b', [$from, $to]);
}

/** Produk terlaris (DESC) atau terendah (ASC) berdasarkan qty pada transaksi valid. */
function anProducts(PDO $pdo, string $from, string $to, int $limit, string $dir = 'DESC'): array
{
    $dir = $dir === 'ASC' ? 'ASC' : 'DESC';
    $limit = max(1, min(50, $limit));
    return anRows($pdo, 'SELECT i.id_produk, i.nama_produk, SUM(i.qty) AS qty, SUM(i.subtotal) AS omzet, COUNT(DISTINCT o.id_order) AS trx
        FROM order_items i JOIN orders o ON o.id_order = i.id_order WHERE ' . erpRevenueCond('o') . " AND DATE(o.created_at) BETWEEN ? AND ?
        GROUP BY i.id_produk, i.nama_produk ORDER BY qty $dir, omzet $dir LIMIT $limit", [$from, $to]);
}

/** Produk aktif (tidak diarsipkan) yang tidak punya penjualan valid pada periode. */
function anProductsNoSales(PDO $pdo, string $from, string $to): array
{
    return anRows($pdo, 'SELECT p.id, p.nama, p.stok FROM products p WHERE p.deleted_at IS NULL AND p.is_active = 1 AND NOT EXISTS (
            SELECT 1 FROM order_items i JOIN orders o ON o.id_order = i.id_order WHERE i.id_produk = p.id AND ' . erpRevenueCond('o') . ' AND DATE(o.created_at) BETWEEN ? AND ?)
        ORDER BY p.nama LIMIT 100', [$from, $to]);
}

/** Statistik pelanggan pada periode. */
function anCustomers(PDO $pdo, string $from, string $to): array
{
    $rev = erpRevenueCond('o');
    $tot = anOne($pdo, 'SELECT COUNT(*) total, COALESCE(SUM(DATE(created_at) BETWEEN ? AND ?),0) baru FROM `user`', [$from, $to]);
    // Pembeli pada periode + jumlah transaksi valid & nilai.
    $buyers = anRows($pdo, "SELECT o.id_user, u.nama, u.username, COUNT(*) AS trx, SUM(o.total_bayar) AS total, MAX(o.created_at) AS terakhir
        FROM orders o JOIN `user` u ON u.id_user = o.id_user WHERE $rev AND DATE(o.created_at) BETWEEN ? AND ? GROUP BY o.id_user, u.nama, u.username", [$from, $to]);
    // Pelanggan berulang = pembeli pada periode yang punya >= 2 transaksi valid sepanjang waktu.
    $repeat = anOne($pdo, "SELECT COUNT(*) n FROM (SELECT o.id_user FROM orders o WHERE $rev AND o.id_user IN (
            SELECT DISTINCT o2.id_user FROM orders o2 WHERE DATE(o2.created_at) BETWEEN ? AND ?) GROUP BY o.id_user HAVING COUNT(*) >= 2) t", [$from, $to])['n'] ?? 0;
    $nb = count($buyers); $sumTrx = 0; $sumVal = 0.0;
    foreach ($buyers as $b) { $sumTrx += (int)$b['trx']; $sumVal += (float)$b['total']; }
    usort($buyers, fn($a, $b) => (int)$b['trx'] <=> (int)$a['trx'] ?: (float)$b['total'] <=> (float)$a['total']);
    $mostActive = array_slice($buyers, 0, 5);
    usort($buyers, fn($a, $b) => (float)$b['total'] <=> (float)$a['total']);
    return [
        'total' => (int)$tot['total'], 'baru' => (int)$tot['baru'], 'pembeli' => $nb, 'berulang' => (int)$repeat,
        'transaksi' => $sumTrx, 'nilai' => $sumVal,
        'avg_nilai' => $sumTrx > 0 ? $sumVal / $sumTrx : 0.0,
        'frekuensi' => $nb > 0 ? $sumTrx / $nb : 0.0,
        'teraktif' => $mostActive, 'tertinggi' => array_slice($buyers, 0, 5),
    ];
}

/**
 * Pengunjung & konversi. site_visits = satu baris per sesi per HARI (hash sesi memuat tanggal), jadi "pengunjung unik" di sini
 * adalah sesi-unik-per-hari; orang yang sama pada hari berbeda terhitung berkali-kali (konversi bisa lebih rendah dari sebenarnya).
 */
function anVisitors(PDO $pdo, string $from, string $to, int $buyers, int $orders): array
{
    $start = $pdo->query('SELECT MIN(visit_date) FROM site_visits')->fetchColumn();
    $v = anOne($pdo, 'SELECT COUNT(*) kunjungan, COUNT(DISTINCT session_hash) uniq FROM site_visits WHERE visit_date BETWEEN ? AND ?', [$from, $to]);
    $uniq = (int)$v['uniq'];
    $covered = $start && $start <= $to;   // pencatatan sudah berjalan pada (sebagian) periode
    $rate = null; $note = '';
    if (!$covered || $uniq === 0) $note = 'Data pengunjung belum tersedia untuk periode ini' . ($start ? ' (pencatatan dimulai ' . date('d M Y', strtotime((string)$start)) . ')' : ' (belum ada kunjungan tercatat)') . '; tingkat konversi tidak dihitung.';
    elseif ($buyers > $uniq) $note = 'Jumlah pembeli melebihi pengunjung tercatat (pencatatan belum mencakup seluruh periode); konversi tidak dapat dihitung akurat.';
    else {
        $rate = $buyers / $uniq * 100;
        $note = 'Konversi = pembeli ÷ pengunjung unik × 100%. Pengunjung unik dihitung per sesi per hari, sehingga pada periode multi-hari angka konversi cenderung konservatif.';
    }
    return ['kunjungan' => (int)$v['kunjungan'], 'unik' => $uniq, 'mulai' => $start ?: null, 'pembeli' => $buyers, 'pesanan' => $orders, 'konversi' => $rate, 'catatan' => $note];
}

/** Metrik satu bulan (YYYY-MM) untuk perbandingan. */
function anMonthMetrics(PDO $pdo, string $ym): array
{
    $from = $ym . '-01'; $to = date('Y-m-t', strtotime($from));
    $s = anOne($pdo, 'SELECT COUNT(*) n, COALESCE(SUM(o.total_bayar),0) omzet, COALESCE(SUM((SELECT SUM(i.qty) FROM order_items i WHERE i.id_order = o.id_order)),0) qty
        FROM orders o WHERE ' . erpRevenueCond('o') . ' AND DATE(o.created_at) BETWEEN ? AND ?', [$from, $to]);
    $nc = (int)(anOne($pdo, 'SELECT COUNT(*) n FROM `user` WHERE DATE(created_at) BETWEEN ? AND ?', [$from, $to])['n'] ?? 0);
    $n = (int)$s['n'];
    return ['label' => date('M Y', strtotime($from)), 'omzet' => (float)$s['omzet'], 'pesanan' => $n, 'pelanggan_baru' => $nc, 'produk_terjual' => (int)$s['qty'], 'avg' => $n > 0 ? (float)$s['omzet'] / $n : 0.0];
}

/* ------------------------------- GRAFIK SVG ------------------------------- */

function anLabelOf(string $bucket, string $gran): string
{
    return match ($gran) {
        'bulanan' => date('M Y', strtotime($bucket . '-01')),
        'tahunan' => $bucket,
        'mingguan' => 'Mg ' . date('d M', strtotime($bucket)),
        default => date('d M', strtotime($bucket)),
    };
}

/** Grafik garis (labels[], values[]). */
function anSvgLine(array $labels, array $values, string $color, bool $money): string
{
    $n = count($values);
    if ($n === 0) return '<div class="empty-state"><strong>Belum ada data pada periode ini.</strong></div>';
    $w = 760; $h = 220; $pad = 34;
    $max = max(1.0, (float)max($values));
    $pts = [];
    foreach ($values as $i => $v) { $x = $pad + ($n > 1 ? ($w - 2 * $pad) * $i / ($n - 1) : ($w - 2 * $pad) / 2); $y = $h - $pad - ($h - 2 * $pad) * ((float)$v / $max); $pts[] = [round($x, 1), round($y, 1)]; }
    $svg = '<svg viewBox="0 0 ' . $w . ' ' . $h . '" style="width:100%;height:auto" role="img" aria-label="Grafik tren">';
    $svg .= '<line x1="' . $pad . '" y1="' . ($h - $pad) . '" x2="' . ($w - $pad) . '" y2="' . ($h - $pad) . '" stroke="#dfd9cd"/>';
    $svg .= '<text x="' . $pad . '" y="14" font-size="11" fill="#6f665a">maks ' . e($money ? formatRupiah($max) : (string)(int)$max) . '</text>';
    $svg .= '<polyline fill="none" stroke="' . e($color) . '" stroke-width="2.5" points="' . implode(' ', array_map(fn($p) => $p[0] . ',' . $p[1], $pts)) . '"/>';
    foreach ($pts as $i => $p) $svg .= '<circle cx="' . $p[0] . '" cy="' . $p[1] . '" r="' . ($n > 60 ? 1.2 : 3) . '" fill="' . e($color) . '"><title>' . e($labels[$i] . ': ' . ($money ? formatRupiah($values[$i]) : (string)$values[$i])) . '</title></circle>';
    $svg .= '<text x="' . $pad . '" y="' . ($h - 10) . '" font-size="11" fill="#6f665a">' . e($labels[0]) . '</text><text x="' . ($w - $pad) . '" y="' . ($h - 10) . '" font-size="11" text-anchor="end" fill="#6f665a">' . e($labels[$n - 1]) . '</text></svg>';
    return $svg;
}

/** Grafik batang horizontal peringkat (labels[], values[]). */
function anSvgRank(array $labels, array $values, string $color = '#1b1917', string $unit = ''): string
{
    $n = count($values);
    if ($n === 0) return '<div class="empty-state"><strong>Belum ada data pada periode ini.</strong></div>';
    $rowH = 28; $w = 760; $lw = 230; $h = $n * $rowH + 8;
    $max = max(1.0, (float)max($values));
    $svg = '<svg viewBox="0 0 ' . $w . ' ' . $h . '" style="width:100%;height:auto" role="img" aria-label="Grafik peringkat">';
    foreach ($values as $i => $v) {
        $y = 4 + $i * $rowH; $bw = max(2, ($w - $lw - 90) * (float)$v / $max);
        $svg .= '<text x="' . ($lw - 8) . '" y="' . ($y + 17) . '" font-size="12" text-anchor="end" fill="#51443c">' . e(mb_strimwidth((string)$labels[$i], 0, 32, '…')) . '</text>';
        $svg .= '<rect x="' . $lw . '" y="' . ($y + 4) . '" width="' . round($bw, 1) . '" height="16" rx="4" fill="' . e($color) . '"><title>' . e($labels[$i] . ': ' . $v . $unit) . '</title></rect>';
        $svg .= '<text x="' . round($lw + $bw + 6, 1) . '" y="' . ($y + 17) . '" font-size="12" fill="#6f665a">' . e(number_format((float)$v, 0, ',', '.') . $unit) . '</text>';
    }
    return $svg . '</svg>';
}

/** Grafik batang berpasangan: bulan sebelumnya vs bulan ini per metrik ($rows = [[label, prev, now], ...] sudah dinormalisasi 0..max per baris). */
function anSvgCompare(array $rows, string $prevLabel, string $nowLabel): string
{
    $rowH = 46; $w = 760; $lw = 190; $h = count($rows) * $rowH + 26;
    $svg = '<svg viewBox="0 0 ' . $w . ' ' . $h . '" style="width:100%;height:auto" role="img" aria-label="Perbandingan bulan ini dan bulan sebelumnya">';
    $svg .= '<rect x="' . $lw . '" y="4" width="10" height="10" fill="#c2a572"/><text x="' . ($lw + 14) . '" y="13" font-size="11" fill="#6f665a">' . e($prevLabel) . '</text><rect x="' . ($lw + 120) . '" y="4" width="10" height="10" fill="#1b1917"/><text x="' . ($lw + 134) . '" y="13" font-size="11" fill="#6f665a">' . e($nowLabel) . '</text>';
    foreach ($rows as $i => [$label, $prev, $now, $fmt]) {
        $y = 24 + $i * $rowH; $max = max(1.0, (float)$prev, (float)$now); $bw = $w - $lw - 120;
        $svg .= '<text x="' . ($lw - 8) . '" y="' . ($y + 20) . '" font-size="12" text-anchor="end" fill="#51443c">' . e($label) . '</text>';
        $svg .= '<rect x="' . $lw . '" y="' . $y . '" width="' . round(max(2, $bw * $prev / $max), 1) . '" height="14" rx="3" fill="#c2a572"/><text x="' . round($lw + max(2, $bw * $prev / $max) + 6, 1) . '" y="' . ($y + 11) . '" font-size="11" fill="#6f665a">' . e($fmt($prev)) . '</text>';
        $svg .= '<rect x="' . $lw . '" y="' . ($y + 17) . '" width="' . round(max(2, $bw * $now / $max), 1) . '" height="14" rx="3" fill="#1b1917"/><text x="' . round($lw + max(2, $bw * $now / $max) + 6, 1) . '" y="' . ($y + 28) . '" font-size="11" fill="#51443c">' . e($fmt($now)) . '</text>';
    }
    return $svg . '</svg>';
}
