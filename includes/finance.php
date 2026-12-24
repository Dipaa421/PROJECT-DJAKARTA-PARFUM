<?php
require_once __DIR__ . '/mb_compat.php';
/**
 * Backend 2 — Keuangan: SATU sumber perhitungan untuk halaman Laporan Keuangan, Pengeluaran, dan ekspor Excel/PDF/cetak,
 * sehingga isi laporan yang diunduh selalu sama dengan yang tampil di halaman.
 *
 * Definisi (basis kas — peristiwa dihitung pada tanggal terjadinya):
 *  - Omzet pesanan        : nilai total_bayar pesanan TIDAK dibatalkan yang dibuat pada periode (termasuk yang belum dibayar).
 *  - Pendapatan diterima  : pembayaran berstatus Lunas (nominal diterima) pada tanggal paid_at. Satu pembayaran terakhir per pesanan
 *                           (tidak ada penghitungan ganda lintas orders / order_items / payments).
 *  - Refund berhasil      : refunds berstatus 'Berhasil' pada tanggal selesai_at (refund pending/disetujui/diproses TIDAK dihitung).
 *  - Pendapatan bersih    : pendapatan diterima − refund berhasil.
 *  - HPP / pembelian stok : pengeluaran kategori Pembelian Stok / Bahan Baku (data HPP per produk tidak ada di database).
 *  - Laba kotor           : pendapatan bersih − HPP.
 *  - Beban operasional    : pengeluaran selain kategori HPP (termasuk Pengiriman yang ditanggung bisnis).
 *  - Laba bersih          : laba kotor − beban operasional.
 */

const FIN_EXPENSE_CATEGORIES = ['Operasional', 'Pembelian Stok', 'Pengiriman', 'Gaji', 'Marketing', 'Perawatan', 'Lainnya'];
/** Kategori lama (sebelum Backend Update) tetap valid agar data lama tidak rusak. */
const FIN_EXPENSE_LEGACY     = ['Bahan Baku', 'Listrik & Air', 'Sewa', 'Peralatan'];
const FIN_COGS_CATEGORIES    = ['Pembelian Stok', 'Bahan Baku'];
const FIN_PERIODS            = ['harian' => 'Harian', 'mingguan' => 'Mingguan', 'bulanan' => 'Bulanan', 'tahunan' => 'Tahunan', 'rentang' => 'Rentang Tanggal'];

function finAllExpenseCategories(): array { return array_merge(FIN_EXPENSE_CATEGORIES, FIN_EXPENSE_LEGACY); }

function finValidDate($v): bool
{
    return is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) === 1 && strtotime($v) !== false && date('Y-m-d', strtotime($v)) === $v;
}

/**
 * Terjemahkan parameter periode menjadi rentang tanggal.
 * Mode: harian (tanggal), mingguan (Senin–Minggu pada minggu tanggal), bulanan, tahunan, rentang (dari/sampai).
 * Tanpa parameter periode tetapi ada dari/sampai -> rentang (kompatibel dengan tautan lama).
 * @return array{0:string,1:string,2:string,3:string} [dari, sampai, mode, label]
 */
function finResolvePeriod(array $q, ?string $today = null): array
{
    $today = $today && finValidDate($today) ? $today : date('Y-m-d');
    $mode = (string)($q['periode'] ?? '');
    if (!isset(FIN_PERIODS[$mode])) $mode = (isset($q['dari']) || isset($q['sampai'])) ? 'rentang' : 'bulanan';
    $ref = finValidDate($q['tanggal'] ?? null) ? (string)$q['tanggal'] : $today;
    $t = strtotime($ref);
    switch ($mode) {
        case 'harian':   $from = $to = $ref; break;
        case 'mingguan': $dow = (int)date('N', $t); $from = date('Y-m-d', strtotime('-' . ($dow - 1) . ' days', $t)); $to = date('Y-m-d', strtotime('+' . (7 - $dow) . ' days', $t)); break;
        case 'tahunan':  $from = date('Y-01-01', $t); $to = date('Y-12-31', $t); break;
        case 'rentang':
            $from = finValidDate($q['dari'] ?? null) ? (string)$q['dari'] : date('Y-m-d', strtotime('-29 days', strtotime($today)));
            $to   = finValidDate($q['sampai'] ?? null) ? (string)$q['sampai'] : $today;
            if ($from > $to) [$from, $to] = [$to, $from];
            break;
        default:         $from = date('Y-m-01', $t); $to = date('Y-m-t', $t);   // bulanan
    }
    $label = $from === $to ? date('d M Y', strtotime($from)) : date('d M Y', strtotime($from)) . ' – ' . date('d M Y', strtotime($to));
    return [$from, $to, $mode, $label];
}

/** Filter laporan dari $_GET (nilai tidak dikenal diabaikan). */
function finResolveFilters(array $q): array
{
    $metode = in_array($q['metode'] ?? '', PAY_METHOD_TYPES, true) ? (string)$q['metode'] : '';
    $kat = in_array($q['kategori'] ?? '', finAllExpenseCategories(), true) ? (string)$q['kategori'] : '';
    $status = in_array($q['status'] ?? '', PAY_STATUSES, true) ? (string)$q['status'] : '';
    return ['metode' => $metode, 'kategori' => $kat, 'status' => $status];
}

/** Query string untuk tautan (halaman/ekspor) agar filter yang sama dipakai di keduanya. */
function finQueryString(array $q, array $extra = []): string
{
    $keep = [];
    foreach (['periode', 'tanggal', 'dari', 'sampai', 'metode', 'kategori', 'status'] as $k) if (isset($q[$k]) && $q[$k] !== '') $keep[$k] = $q[$k];
    return http_build_query($extra + $keep);
}

/** Pembayaran TERAKHIR yang tidak di-void untuk tiap pesanan (mencegah hitung ganda bila ada beberapa baris payments). */
function finLatestPaymentJoin(string $alias = 'p'): string
{
    return "$alias.is_void = 0 AND $alias.id = (SELECT MAX(p2.id) FROM payments p2 WHERE p2.order_id = $alias.order_id AND p2.is_void = 0)";
}

function finScalar(PDO $pdo, string $sql, array $params = []): float
{
    $st = $pdo->prepare($sql); $st->execute($params);
    return (float)($st->fetchColumn() ?: 0);
}

/**
 * Rekap keuangan lengkap.
 * @return array<string,float|int|array>
 */
function financeSummary(PDO $pdo, string $from, string $to, array $filters = []): array
{
    $metode = $filters['metode'] ?? ''; $kat = $filters['kategori'] ?? '';
    $d0 = $from . ' 00:00:00'; $d1 = $to . ' 23:59:59';
    $lp = finLatestPaymentJoin('p');

    // Omzet pesanan (nilai pesanan tidak dibatalkan yang dibuat pada periode) — metode difilter lewat pembayaran terakhir pesanan.
    $sql = "SELECT COUNT(*) n, COALESCE(SUM(o.total_bayar),0) omzet, COALESCE(SUM(o.subtotal_produk),0) produk, COALESCE(SUM(o.ongkir),0) ongkir, COALESCE(SUM(" . voucherDiscountSql($pdo) . "),0) diskon
            FROM orders o WHERE o.status <> 'Dibatalkan' AND o.created_at BETWEEN ? AND ?";
    $par = [$d0, $d1];
    if ($metode !== '') { $sql .= " AND (SELECT p.metode FROM payments p WHERE p.order_id = o.id_order AND p.is_void = 0 ORDER BY p.id DESC LIMIT 1) = ?"; $par[] = $metode; }
    $st = $pdo->prepare($sql); $st->execute($par); $o = $st->fetch();

    // Pesanan berjalan yang belum lunas (informasi, BUKAN pendapatan).
    $sql = "SELECT COALESCE(SUM(o.total_bayar),0) FROM orders o WHERE o.status IN ('Menunggu','Dikonfirmasi','Diproses','Siap Diantar','Dikirim') AND o.created_at BETWEEN ? AND ?
            AND COALESCE((SELECT p.status FROM payments p WHERE p.order_id = o.id_order AND p.is_void = 0 ORDER BY p.id DESC LIMIT 1), 'Menunggu') <> 'Lunas'";
    $par = [$d0, $d1];
    if ($metode !== '') { $sql .= " AND (SELECT p.metode FROM payments p WHERE p.order_id = o.id_order AND p.is_void = 0 ORDER BY p.id DESC LIMIT 1) = ?"; $par[] = $metode; }
    $belumLunas = finScalar($pdo, $sql, $par);

    // Pendapatan diterima = pembayaran Lunas pada tanggal paid_at (nominal diterima; fallback tagihan untuk data lama).
    $sql = "SELECT COUNT(*) n, COALESCE(SUM(COALESCE(p.jumlah_dibayar, p.jumlah)),0) t FROM payments p WHERE p.status = 'Lunas' AND $lp
            AND COALESCE(p.paid_at, p.verified_at, p.created_at) BETWEEN ? AND ?";
    $par = [$d0, $d1];
    if ($metode !== '') { $sql .= ' AND p.metode = ?'; $par[] = $metode; }
    $st = $pdo->prepare($sql); $st->execute($par); $rc = $st->fetch();

    // Refund BERHASIL pada periode (refund pending tidak dihitung). Filter metode mengikuti metode pembayaran asal.
    $sql = "SELECT COUNT(*) n, COALESCE(SUM(r.jumlah),0) t FROM refunds r LEFT JOIN payments p ON p.id = r.payment_id WHERE r.status = 'Berhasil' AND r.selesai_at BETWEEN ? AND ?";
    $par = [$d0, $d1];
    if ($metode !== '') { $sql .= ' AND p.metode = ?'; $par[] = $metode; }
    $st = $pdo->prepare($sql); $st->execute($par); $rf = $st->fetch();
    $refundPending = finScalar($pdo, "SELECT COALESCE(SUM(jumlah),0) FROM refunds WHERE status IN ('Menunggu','Disetujui','Diproses','Gagal')");

    // Pengeluaran (tidak termasuk yang di-void).
    $cogsIn = implode(',', array_fill(0, count(FIN_COGS_CATEGORIES), '?'));
    $sql = 'SELECT kategori, COUNT(*) n, COALESCE(SUM(jumlah),0) total FROM expenses WHERE is_void = 0 AND tanggal BETWEEN ? AND ?';
    $par = [$from, $to];
    if ($kat !== '') { $sql .= ' AND kategori = ?'; $par[] = $kat; }
    $st = $pdo->prepare($sql . ' GROUP BY kategori ORDER BY total DESC'); $st->execute($par); $cats = $st->fetchAll();
    $expTotal = 0.0; $hpp = 0.0; $ship = 0.0;
    foreach ($cats as $c) {
        $expTotal += (float)$c['total'];
        if (in_array($c['kategori'], FIN_COGS_CATEGORIES, true)) $hpp += (float)$c['total'];
        if ($c['kategori'] === 'Pengiriman') $ship += (float)$c['total'];
    }
    $received = (float)$rc['t']; $refund = (float)$rf['t'];
    $net = $received - $refund;
    $gross = $net - $hpp;
    $opex = $expTotal - $hpp;
    return [
        'dari' => $from, 'sampai' => $to,
        'omzet_pesanan' => (float)$o['omzet'], 'jumlah_pesanan' => (int)$o['n'], 'subtotal_produk' => (float)$o['produk'], 'ongkir_ditagih' => (float)$o['ongkir'], 'diskon' => (float)$o['diskon'],
        'belum_lunas' => $belumLunas,
        'pendapatan_diterima' => $received, 'jumlah_pembayaran' => (int)$rc['n'],
        'refund_berhasil' => $refund, 'jumlah_refund' => (int)$rf['n'], 'refund_pending' => $refundPending,
        'pendapatan_bersih' => $net,
        'pengeluaran' => $expTotal, 'hpp' => $hpp, 'biaya_pengiriman' => $ship, 'beban_operasional' => $opex,
        'laba_kotor' => $gross, 'laba_bersih' => $gross - $opex,
        'kategori' => $cats,
    ];
}

/** Detail transaksi uang masuk/keluar pada periode (pembayaran Lunas, refund berhasil, pengeluaran), terurut waktu. */
function financeTransactions(PDO $pdo, string $from, string $to, array $filters = [], int $limit = 5000): array
{
    $metode = $filters['metode'] ?? ''; $kat = $filters['kategori'] ?? ''; $status = $filters['status'] ?? '';
    $d0 = $from . ' 00:00:00'; $d1 = $to . ' 23:59:59'; $lp = finLatestPaymentJoin('p');
    $rows = [];
    // Pembayaran (status transaksi dapat difilter: Lunas/Menunggu/Gagal). Hanya Lunas yang bernilai "masuk".
    $sql = "SELECT p.id, p.kode_pesanan, p.metode, p.channel, p.status, p.jumlah, p.jumlah_dibayar, COALESCE(p.paid_at, p.created_at) AS waktu FROM payments p
            WHERE $lp AND COALESCE(p.paid_at, p.created_at) BETWEEN ? AND ?";
    $par = [$d0, $d1];
    if ($metode !== '') { $sql .= ' AND p.metode = ?'; $par[] = $metode; }
    if ($status !== '') { $sql .= ' AND p.status = ?'; $par[] = $status; }
    $st = $pdo->prepare($sql . ' ORDER BY waktu, p.id LIMIT ' . (int)$limit); $st->execute($par);
    foreach ($st->fetchAll() as $r) {
        $in = $r['status'] === 'Lunas' ? (float)($r['jumlah_dibayar'] ?? $r['jumlah']) : 0.0;
        $rows[] = ['waktu' => $r['waktu'], 'jenis' => 'Pembayaran', 'ref' => $r['kode_pesanan'], 'metode' => $r['metode'], 'status' => $r['status'], 'ket' => $r['channel'] ?: $r['metode'], 'masuk' => $in, 'keluar' => 0.0, 'nominal' => (float)$r['jumlah']];
    }
    if ($status === '' || $status === 'Lunas') {
        $sql = "SELECT r.kode_refund, r.jumlah, r.selesai_at, r.alasan, o.kode_pesanan, p.metode FROM refunds r JOIN orders o ON o.id_order = r.order_id LEFT JOIN payments p ON p.id = r.payment_id
                WHERE r.status = 'Berhasil' AND r.selesai_at BETWEEN ? AND ?";
        $par = [$d0, $d1];
        if ($metode !== '') { $sql .= ' AND p.metode = ?'; $par[] = $metode; }
        $st = $pdo->prepare($sql . ' ORDER BY r.selesai_at LIMIT ' . (int)$limit); $st->execute($par);
        foreach ($st->fetchAll() as $r) $rows[] = ['waktu' => $r['selesai_at'], 'jenis' => 'Refund', 'ref' => $r['kode_pesanan'] . ' / ' . $r['kode_refund'], 'metode' => (string)$r['metode'], 'status' => 'Berhasil', 'ket' => (string)$r['alasan'], 'masuk' => 0.0, 'keluar' => (float)$r['jumlah'], 'nominal' => (float)$r['jumlah']];
        $sql = 'SELECT id, tanggal, kategori, keterangan, jumlah FROM expenses WHERE is_void = 0 AND tanggal BETWEEN ? AND ?'; $par = [$from, $to];
        if ($kat !== '') { $sql .= ' AND kategori = ?'; $par[] = $kat; }
        if ($metode === '') {   // pengeluaran tidak punya metode pembayaran: tidak ikut saat filter metode aktif
            $st = $pdo->prepare($sql . ' ORDER BY tanggal, id LIMIT ' . (int)$limit); $st->execute($par);
            foreach ($st->fetchAll() as $r) $rows[] = ['waktu' => $r['tanggal'] . ' 00:00:00', 'jenis' => 'Pengeluaran', 'ref' => 'EXP-' . $r['id'], 'metode' => '', 'status' => '-', 'ket' => $r['kategori'] . ': ' . $r['keterangan'], 'masuk' => 0.0, 'keluar' => (float)$r['jumlah'], 'nominal' => (float)$r['jumlah']];
        }
    }
    usort($rows, fn($a, $b) => strcmp((string)$a['waktu'], (string)$b['waktu']));
    return $rows;
}

/** Rekonsiliasi refund pada periode: setiap refund berhasil dapat ditelusuri ke pesanan & pembayaran asalnya. */
function financeRefundRecon(PDO $pdo, string $from, string $to): array
{
    $st = $pdo->prepare("SELECT r.kode_refund, r.status, r.jumlah, r.selesai_at, r.diajukan_at, r.sumber, r.referensi, o.kode_pesanan, p.id AS payment_id, p.jumlah AS bayar, p.refund_total, rt.kode_retur
        FROM refunds r JOIN orders o ON o.id_order = r.order_id LEFT JOIN payments p ON p.id = r.payment_id LEFT JOIN returns rt ON rt.id = r.return_id
        WHERE (r.status = 'Berhasil' AND r.selesai_at BETWEEN ? AND ?) OR (r.status IN ('Menunggu','Disetujui','Diproses','Gagal') AND r.diajukan_at BETWEEN ? AND ?)
        ORDER BY COALESCE(r.selesai_at, r.diajukan_at) DESC LIMIT 500");
    $st->execute([$from . ' 00:00:00', $to . ' 23:59:59', $from . ' 00:00:00', $to . ' 23:59:59']);
    return $st->fetchAll();
}

/* ============================ PENGELUARAN ============================ */

function expenseSnapshot(array $r): string
{
    return json_encode(['tanggal' => $r['tanggal'] ?? null, 'kategori' => $r['kategori'] ?? null, 'keterangan' => $r['keterangan'] ?? null, 'jumlah' => isset($r['jumlah']) ? (float)$r['jumlah'] : null,
                        'bukti' => $r['bukti'] ?? null, 'is_void' => (int)($r['is_void'] ?? 0)], JSON_UNESCAPED_UNICODE);
}

function expenseLog(PDO $pdo, int $expenseId, string $aksi, ?string $before, ?string $after): void
{
    $pdo->prepare('INSERT INTO expense_history (expense_id, aksi, sebelum, sesudah, admin_id, oleh) VALUES (?,?,?,?,?,?)')
        ->execute([$expenseId, $aksi, $before, $after, payAdminId(), mb_substr(erpActor(), 0, 60)]);
}

/** Simpan bukti pengeluaran (JPG/PNG/WEBP/PDF, maks 3 MB) ke uploads/expenses. Mengembalikan nama berkas atau null bila tidak ada upload. */
function expenseSaveProof(array $f): ?string
{
    if (($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) return null;
    if (($f['error'] ?? 0) !== UPLOAD_ERR_OK || (int)($f['size'] ?? 0) > 3 * 1024 * 1024) throw new RuntimeException('Bukti gagal diunggah (maks 3 MB).');
    if (!is_uploaded_file((string)$f['tmp_name'])) throw new RuntimeException('Berkas upload tidak valid.');
    $fi = function_exists('finfo_open') ? finfo_open(FILEINFO_MIME_TYPE) : false;
    $mime = $fi ? (string)finfo_file($fi, $f['tmp_name']) : '';
    if ($fi) finfo_close($fi);
    $map = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'application/pdf' => 'pdf'];
    if (!isset($map[$mime])) throw new RuntimeException('Bukti harus berformat JPG, PNG, WEBP, atau PDF.');
    if ($mime !== 'application/pdf' && @getimagesize($f['tmp_name']) === false) throw new RuntimeException('Gambar bukti rusak atau tidak dapat dibaca.');
    $dir = __DIR__ . '/../uploads/expenses';
    if (!is_dir($dir)) @mkdir($dir, 0755, true);
    $name = 'exp_' . date('Ymd') . '_' . bin2hex(random_bytes(6)) . '.' . $map[$mime];
    if (!move_uploaded_file($f['tmp_name'], $dir . '/' . $name)) throw new RuntimeException('Bukti belum bisa disimpan. Pastikan folder uploads/expenses dapat ditulis.');
    return $name;
}

/**
 * Tambah/ubah pengeluaran dengan riwayat perubahan (transaksi). $in: tanggal, kategori, keterangan, jumlah, $proof nama berkas baru atau null.
 * @return array{0:int,1:string} [id, pesan]
 */
function expenseSave(PDO $pdo, array $in, int $id = 0, ?string $proof = null): array
{
    $tgl = trim((string)($in['tanggal'] ?? '')); $kat = (string)($in['kategori'] ?? ''); $ket = trim((string)($in['keterangan'] ?? '')); $jum = trim((string)($in['jumlah'] ?? ''));
    if (!finValidDate($tgl)) throw new RuntimeException('Tanggal tidak valid.');
    if ($tgl > date('Y-m-d', strtotime('+1 day'))) throw new RuntimeException('Tanggal pengeluaran tidak boleh di masa depan.');
    if (!in_array($kat, finAllExpenseCategories(), true)) throw new RuntimeException('Kategori tidak valid.');
    if ($ket === '' || mb_strlen($ket) > 200) throw new RuntimeException('Keterangan wajib diisi (maksimal 200 karakter).');
    if ($jum === '' || !is_numeric($jum) || (float)$jum <= 0) throw new RuntimeException('Jumlah harus berupa angka lebih dari 0.');
    if ((float)$jum > 999999999) throw new RuntimeException('Jumlah terlalu besar.');
    $adm = payAdminId();
    $own = !$pdo->inTransaction(); if ($own) $pdo->beginTransaction();
    try {
        if ($id > 0) {
            $st = $pdo->prepare('SELECT * FROM expenses WHERE id = ? FOR UPDATE'); $st->execute([$id]); $old = $st->fetch();
            if (!$old) throw new RuntimeException('Data pengeluaran tidak ditemukan.');
            if ((int)$old['is_void'] === 1) throw new RuntimeException('Pengeluaran yang sudah dibatalkan (void) tidak dapat diubah.');
            $newProof = $proof ?? $old['bukti'];
            $pdo->prepare('UPDATE expenses SET tanggal=?, kategori=?, keterangan=?, jumlah=?, bukti=?, updated_by=?, updated_at=NOW() WHERE id=?')->execute([$tgl, $kat, $ket, (float)$jum, $newProof, $adm, $id]);
            $new = $old; $new['tanggal'] = $tgl; $new['kategori'] = $kat; $new['keterangan'] = $ket; $new['jumlah'] = (float)$jum; $new['bukti'] = $newProof;
            expenseLog($pdo, $id, 'ubah', expenseSnapshot($old), expenseSnapshot($new));
            $msg = 'Pengeluaran berhasil diperbarui.';
        } else {
            $pdo->prepare('INSERT INTO expenses (tanggal,kategori,keterangan,jumlah,bukti,dibuat_oleh) VALUES (?,?,?,?,?,?)')->execute([$tgl, $kat, $ket, (float)$jum, $proof, $adm]);
            $id = (int)$pdo->lastInsertId();
            expenseLog($pdo, $id, 'buat', null, expenseSnapshot(['tanggal' => $tgl, 'kategori' => $kat, 'keterangan' => $ket, 'jumlah' => (float)$jum, 'bukti' => $proof, 'is_void' => 0]));
            $msg = 'Pengeluaran berhasil dicatat.';
        }
        if ($own) $pdo->commit();
        return [$id, $msg];
    } catch (Throwable $e) { if ($own && $pdo->inTransaction()) $pdo->rollBack(); throw $e; }
}

/** Batalkan (void) pengeluaran — data tidak dihapus, hanya dikeluarkan dari perhitungan; alasan wajib. */
function expenseVoid(PDO $pdo, int $id, string $reason): void
{
    $reason = trim($reason);
    if (mb_strlen($reason) < 3 || mb_strlen($reason) > 255) throw new RuntimeException('Alasan pembatalan wajib diisi (3–255 karakter).');
    $pdo->beginTransaction();
    try {
        $st = $pdo->prepare('SELECT * FROM expenses WHERE id = ? FOR UPDATE'); $st->execute([$id]); $old = $st->fetch();
        if (!$old) throw new RuntimeException('Data pengeluaran tidak ditemukan.');
        if ((int)$old['is_void'] === 1) throw new RuntimeException('Pengeluaran sudah dibatalkan sebelumnya.');
        $pdo->prepare('UPDATE expenses SET is_void = 1, void_reason = ?, void_at = NOW(), void_by = ?, updated_at = NOW(), updated_by = ? WHERE id = ?')->execute([$reason, payAdminId(), payAdminId(), $id]);
        $new = $old; $new['is_void'] = 1;
        expenseLog($pdo, $id, 'void', expenseSnapshot($old), expenseSnapshot($new) . ' | alasan: ' . $reason);
        $pdo->commit();
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
}

/* ============================ DATA LAPORAN (halaman = ekspor) ============================ */

/**
 * Susun struktur laporan keuangan untuk jenis: keuangan | transaksi | refund | pengeluaran.
 * Dipakai halaman (render) DAN ekspor Excel/PDF/cetak -> isinya identik.
 * Format struktur sama dengan adminReportData(): title, subtitle, summary, tables.
 */
function financeReportData(PDO $pdo, string $jenis, string $from, string $to, array $filters = []): array
{
    $periode = date('d M Y', strtotime($from)) . ' - ' . date('d M Y', strtotime($to));
    $flt = [];
    if (!empty($filters['metode'])) $flt[] = 'Metode: ' . $filters['metode'];
    if (!empty($filters['kategori'])) $flt[] = 'Kategori: ' . $filters['kategori'];
    if (!empty($filters['status'])) $flt[] = 'Status: ' . $filters['status'];
    $titles = ['keuangan' => 'Laporan Keuangan', 'transaksi' => 'Laporan Detail Transaksi', 'refund' => 'Laporan Rekonsiliasi Refund', 'pengeluaran' => 'Laporan Pengeluaran'];
    $data = ['title' => $titles[$jenis] ?? 'Laporan Keuangan', 'subtitle' => 'Periode ' . $periode . ($flt ? ' · ' . implode(' · ', $flt) : ''), 'summary' => [], 'tables' => []];

    if ($jenis === 'keuangan') {
        $s = financeSummary($pdo, $from, $to, $filters);
        $data['summary'] = [
            ['Omzet pesanan (nilai pesanan tidak dibatalkan)', rpCell($s['omzet_pesanan'])],
            ['Pendapatan diterima (pembayaran Lunas)', rpCell($s['pendapatan_diterima'])],
            ['Refund berhasil (pengurang)', rpCell($s['refund_berhasil'])],
            ['Pendapatan bersih', rpCell($s['pendapatan_bersih'])],
            ['Total pengeluaran', rpCell($s['pengeluaran'])],
            ['Laba kotor', rpCell($s['laba_kotor'])],
            ['Laba bersih', rpCell($s['laba_bersih'])],
        ];
        $rows = [
            ['Omzet pesanan (nilai pesanan tidak dibatalkan, termasuk yang belum dibayar)', rpCell($s['omzet_pesanan'])],
            ['   · Subtotal produk', rpCell($s['subtotal_produk'])],
            ['   · Ongkos kirim yang ditagih ke pelanggan', rpCell($s['ongkir_ditagih'])],
            ['   · Diskon/voucher yang diberikan (sudah termasuk dalam total)', rpCell($s['diskon'])],
            ['Pesanan berjalan belum lunas (BUKAN pendapatan)', rpCell($s['belum_lunas'])],
            ['Pendapatan diterima — pembayaran Lunas (' . $s['jumlah_pembayaran'] . ' transaksi)', rpCell($s['pendapatan_diterima'])],
            ['Refund berhasil (' . $s['jumlah_refund'] . ' refund) — pengurang', rpCell(-$s['refund_berhasil'])],
            ['Pendapatan bersih', rpCell($s['pendapatan_bersih'])],
            ['HPP / pembelian stok', rpCell(-$s['hpp'])],
            ['Laba kotor', rpCell($s['laba_kotor'])],
            ['Beban operasional (termasuk pengiriman yang ditanggung bisnis ' . formatRupiah($s['biaya_pengiriman']) . ')', rpCell(-$s['beban_operasional'])],
            ['Laba bersih', rpCell($s['laba_bersih'])],
            ['Catatan: refund belum berhasil (menunggu/disetujui/diproses/gagal) saat ini, tidak dihitung', rpCell($s['refund_pending'])],
        ];
        $data['tables'][] = ['title' => 'Rekapitulasi Keuangan', 'columns' => [['Keterangan', 'l', 6], ['Nilai', 'r', 3]], 'rows' => $rows];
        $crow = [];
        foreach ($s['kategori'] as $c) $crow[] = [$c['kategori'], intCell($c['n']), rpCell($c['total'])];
        $data['tables'][] = ['title' => 'Pengeluaran per Kategori', 'columns' => [['Kategori', 'l', 4], ['Jumlah Catatan', 'r', 2], ['Total', 'r', 3]], 'rows' => $crow];
    } elseif ($jenis === 'transaksi') {
        $tx = financeTransactions($pdo, $from, $to, $filters);
        $in = 0.0; $out = 0.0; $rows = []; $i = 0;
        foreach ($tx as $t) {
            $in += $t['masuk']; $out += $t['keluar'];
            $rows[] = [(string)++$i, date('d M Y H:i', strtotime((string)$t['waktu'])), $t['jenis'], (string)$t['ref'], (string)$t['metode'], (string)$t['status'], (string)$t['ket'], rpCell($t['masuk']), rpCell($t['keluar'])];
        }
        $data['summary'] = [['Jumlah transaksi', intCell(count($tx))], ['Total uang masuk (pembayaran Lunas)', rpCell($in)], ['Total uang keluar (refund berhasil + pengeluaran)', rpCell($out)], ['Selisih', rpCell($in - $out)]];
        $data['tables'][] = ['title' => 'Detail Transaksi', 'columns' => [['No', 'c', 1], ['Waktu', 'l', 3], ['Jenis', 'l', 2], ['Referensi', 'l', 4], ['Metode', 'l', 2], ['Status', 'l', 2], ['Keterangan', 'l', 5], ['Masuk', 'r', 2.4], ['Keluar', 'r', 2.4]], 'rows' => $rows];
    } elseif ($jenis === 'refund') {
        $rows = []; $tot = 0.0;
        foreach (financeRefundRecon($pdo, $from, $to) as $r) {
            if ($r['status'] === 'Berhasil') $tot += (float)$r['jumlah'];
            $rows[] = [(string)$r['kode_refund'], (string)$r['kode_pesanan'], (string)($r['kode_retur'] ?? '-'), (string)$r['sumber'], (string)$r['status'], rpCell($r['jumlah']), (string)($r['referensi'] ?? '-'), $r['selesai_at'] ? date('d M Y', strtotime((string)$r['selesai_at'])) : '-'];
        }
        $data['summary'] = [['Refund berhasil pada periode (dihitung di laporan)', rpCell($tot)]];
        $data['tables'][] = ['title' => 'Rekonsiliasi Refund', 'columns' => [['Kode Refund', 'l', 3], ['Pesanan', 'l', 3], ['Retur', 'l', 3], ['Sumber', 'l', 2], ['Status', 'l', 2], ['Jumlah', 'r', 2.4], ['Referensi', 'l', 3], ['Selesai', 'l', 2]], 'rows' => $rows];
    } else { // pengeluaran
        $kat = $filters['kategori'] ?? '';
        $sql = 'SELECT tanggal, kategori, keterangan, jumlah, bukti FROM expenses WHERE is_void = 0 AND tanggal BETWEEN ? AND ?'; $par = [$from, $to];
        if ($kat !== '') { $sql .= ' AND kategori = ?'; $par[] = $kat; }
        $st = $pdo->prepare($sql . ' ORDER BY tanggal, id'); $st->execute($par);
        $rows = []; $tot = 0.0; $n = 0;
        foreach ($st->fetchAll() as $r) { $n++; $tot += (float)$r['jumlah']; $rows[] = [date('d M Y', strtotime($r['tanggal'])), $r['kategori'], $r['keterangan'], !empty($r['bukti']) ? 'Ada' : '-', rpCell($r['jumlah'])]; }
        $data['summary'] = [['Jumlah catatan', intCell($n)], ['Total pengeluaran', rpCell($tot)]];
        $data['tables'][] = ['title' => 'Daftar Pengeluaran', 'columns' => [['Tanggal', 'l', 2.2], ['Kategori', 'l', 2.4], ['Keterangan', 'l', 5], ['Bukti', 'c', 1.2], ['Jumlah', 'r', 2.4]], 'rows' => $rows];
    }
    return $data;
}
