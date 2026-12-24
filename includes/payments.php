<?php
require_once __DIR__ . '/mb_compat.php';
/**
 * Backend 1 — Pembayaran: siklus status yang valid, rekonsiliasi dengan pesanan, audit trail, metode pembayaran, dan refund.
 *
 * Prinsip:
 *  - Semua perubahan yang menyentuh banyak tabel berjalan dalam transaksi database (PDO::inTransaction() dihormati).
 *  - Pembayaran TIDAK PERNAH dihapus. Riwayat (payment_history / refund_history) hanya di-INSERT.
 *  - Pesanan baru dianggap lunas hanya lewat verifikasi (nominal diterima == tagihan, bukti untuk non-COD).
 *  - Refund baru dihitung di laporan keuangan setelah berstatus 'Berhasil' (dana benar-benar dikembalikan + referensi).
 */

const PAY_STATUSES     = ['Menunggu', 'Lunas', 'Gagal'];
/** Alur status pembayaran yang diizinkan. Lunas bersifat final: perubahan setelahnya hanya lewat refund. */
const PAY_TRANSITIONS  = ['Menunggu' => ['Lunas', 'Gagal'], 'Gagal' => ['Menunggu'], 'Lunas' => []];
const PAY_TOLERANCE    = 0.5;   // toleransi pembulatan (rupiah) saat membandingkan nominal
const PAY_METHOD_TYPES = ['COD', 'QRIS', 'Transfer Bank', 'E-Wallet'];

const REFUND_STATUSES    = ['Menunggu', 'Disetujui', 'Ditolak', 'Diproses', 'Berhasil', 'Gagal'];
const REFUND_TRANSITIONS = [
    'Menunggu'  => ['Disetujui', 'Ditolak'],
    'Disetujui' => ['Diproses', 'Ditolak'],
    'Diproses'  => ['Berhasil', 'Gagal'],
    'Gagal'     => ['Diproses', 'Ditolak'],
    'Berhasil'  => [],
    'Ditolak'   => [],
];
/** Status refund yang masih "menahan" nominal (belum final, belum dikurangkan dari refund_total). */
const REFUND_RESERVING = ['Menunggu', 'Disetujui', 'Diproses', 'Gagal'];
const REFUND_SOURCES   = ['retur' => 'Pengembalian barang', 'pembatalan' => 'Pembatalan pesanan', 'manual' => 'Manual'];

function payAdminId(): ?int
{
    return isset($_SESSION['admin_id']) ? (int)$_SESSION['admin_id'] : null;
}

function payMoneyEq(float $a, float $b): bool
{
    return abs($a - $b) <= PAY_TOLERANCE;
}

/** Apakah perpindahan status pembayaran sesuai alur. */
function payTransitionAllowed(string $from, string $to): bool
{
    return in_array($to, PAY_TRANSITIONS[$from] ?? [], true);
}

function refundTransitionAllowed(string $from, string $to): bool
{
    return in_array($to, REFUND_TRANSITIONS[$from] ?? [], true);
}

/* ============================ RIWAYAT (AUDIT TRAIL) ============================ */

/**
 * Catat riwayat perubahan pembayaran. Hanya INSERT. Melempar exception bila gagal sehingga transaksi pemanggil dibatalkan
 * (audit trail tidak boleh hilang diam-diam).
 */
function payLog(PDO $pdo, int $paymentId, ?int $orderId, ?string $from, string $to, string $note = '', string $aksi = 'status', ?float $jumlahDibayar = null): void
{
    $pdo->prepare('INSERT INTO payment_history (payment_id, order_id, status_lama, status_baru, oleh, catatan, admin_id, ip, aksi, jumlah_dibayar) VALUES (?,?,?,?,?,?,?,?,?,?)')
        ->execute([$paymentId, $orderId, $from, $to, mb_substr(erpActor(), 0, 60), mb_substr($note, 0, 255), payAdminId(),
                   function_exists('adminClientIp') ? adminClientIp() : substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45), $aksi, $jumlahDibayar]);
}

function refundLog(PDO $pdo, int $refundId, ?string $from, string $to, string $note = ''): void
{
    $pdo->prepare('INSERT INTO refund_history (refund_id, status_lama, status_baru, oleh, admin_id, catatan) VALUES (?,?,?,?,?,?)')
        ->execute([$refundId, $from, $to, mb_substr(erpActor(), 0, 60), payAdminId(), mb_substr($note, 0, 500)]);
}

/* ============================ STATUS PEMBAYARAN ============================ */

/**
 * Ubah status pembayaran dengan validasi alur + rekonsiliasi.
 * $opt: jumlah_dibayar (float|null), referensi (string), catatan (string)
 * @return array{0:string,1:?int} [pesan, order_id yang perlu disinkronkan setelah commit atau null]
 */
function payChangeStatus(PDO $pdo, int $paymentId, string $to, array $opt = []): array
{
    if (!in_array($to, PAY_STATUSES, true)) throw new RuntimeException('Status pembayaran tidak valid.');
    $own = !$pdo->inTransaction();
    if ($own) $pdo->beginTransaction();
    try {
        $st = $pdo->prepare('SELECT p.*, o.status AS order_status, o.total_bayar AS order_total, o.id_order AS oid, o.is_demo AS order_is_demo
                             FROM payments p LEFT JOIN orders o ON o.id_order = p.order_id WHERE p.id = ? FOR UPDATE');
        $st->execute([$paymentId]);
        $p = $st->fetch();
        if (!$p) throw new RuntimeException('Pembayaran tidak ditemukan.');
        if ((int)($p['is_void'] ?? 0) === 1) throw new RuntimeException('Pembayaran ini sudah di-void dan tidak dapat diubah.');
        $from = (string)$p['status'];
        if ($from === $to) { if ($own) $pdo->commit(); return ['Status pembayaran tidak berubah.', null]; }
        if (!payTransitionAllowed($from, $to)) {
            throw new RuntimeException("Perubahan status dari \"$from\" ke \"$to\" tidak sesuai alur." . ($from === 'Lunas' ? ' Pembayaran Lunas bersifat final; gunakan Refund untuk pengembalian dana.' : ''));
        }
        $note = trim((string)($opt['catatan'] ?? ''));
        $orderId = $p['order_id'] ? (int)$p['order_id'] : null;
        $adm = payAdminId();
        $syncOrder = null;
        $paidAmount = null;

        if ($to === 'Lunas') {
            if ($orderId === null || $p['oid'] === null) throw new RuntimeException('Pembayaran tidak terhubung ke pesanan; tidak dapat dinyatakan lunas.');
            if ($p['order_status'] === 'Dibatalkan') throw new RuntimeException('Pesanan sudah dibatalkan; pembayaran tidak dapat dinyatakan lunas.');
            // Cegah pembayaran ganda untuk satu pesanan.
            $dup = $pdo->prepare("SELECT COUNT(*) FROM payments WHERE order_id = ? AND id <> ? AND status = 'Lunas' AND is_void = 0");
            $dup->execute([$orderId, $paymentId]);
            if ((int)$dup->fetchColumn() > 0) throw new RuntimeException('Pesanan ini sudah memiliki pembayaran Lunas. Pembayaran ganda ditolak.');
            // Rekonsiliasi tagihan: nominal pembayaran harus sama dengan total pesanan.
            if (!payMoneyEq((float)$p['jumlah'], (float)$p['order_total'])) {
                throw new RuntimeException('Tagihan pembayaran (' . formatRupiah($p['jumlah']) . ') tidak sama dengan total pesanan (' . formatRupiah($p['order_total']) . '). Periksa data sebelum konfirmasi.');
            }
            // Non-COD wajib punya bukti pembayaran; COD dikonfirmasi saat uang tunai diterima.
            $isCod = (string)$p['metode'] === 'COD';
            $demoSim = !empty($opt['demo_sim']) && defined('DP_DEMO_PAYMENT') && DP_DEMO_PAYMENT && (int)($p['order_is_demo'] ?? 0) === 1; // simulasi DEMO saja
            if (!$isCod && !$demoSim && trim((string)($p['bukti'] ?? '')) === '') throw new RuntimeException('Belum ada bukti pembayaran dari pelanggan. Pembayaran non-COD tidak dapat dinyatakan lunas tanpa bukti.');
            $paidAmount = isset($opt['jumlah_dibayar']) && $opt['jumlah_dibayar'] !== null && $opt['jumlah_dibayar'] !== '' ? (float)$opt['jumlah_dibayar'] : null;
            if ($paidAmount === null) throw new RuntimeException('Isi nominal yang benar-benar diterima.');
            if ($paidAmount <= 0) throw new RuntimeException('Nominal diterima harus lebih dari 0.');
            if (!payMoneyEq($paidAmount, (float)$p['jumlah'])) {
                throw new RuntimeException('Nominal diterima (' . formatRupiah($paidAmount) . ') tidak sama dengan tagihan (' . formatRupiah($p['jumlah']) . '). '
                    . ($paidAmount < (float)$p['jumlah'] ? 'Pembayaran kurang' : 'Pembayaran lebih') . ' tidak dapat dinyatakan lunas; tandai Gagal atau minta pelanggan menyesuaikan.');
            }
            $ref = mb_substr(trim((string)($opt['referensi'] ?? '')), 0, 80);
            $pdo->prepare('UPDATE payments SET status = ?, paid_at = NOW(), verified_by = ?, verified_at = NOW(), jumlah_dibayar = ?, referensi = ? WHERE id = ?')
                ->execute(['Lunas', $adm, $paidAmount, $ref !== '' ? $ref : ($p['referensi'] ?? null), $paymentId]);
            payLog($pdo, $paymentId, $orderId, $from, 'Lunas', $note !== '' ? $note : 'Verifikasi admin' . ($ref !== '' ? ' (ref ' . $ref . ')' : ''), 'verifikasi', $paidAmount);
            // Pesanan yang masih menunggu maju ke Diproses.
            if (in_array((string)$p['order_status'], ['Menunggu', 'Menunggu Konfirmasi'], true)) {
                $pdo->prepare("UPDATE orders SET status='Diproses', updated_at = NOW() WHERE id_order = ?")->execute([$orderId]);
                erpOrderLog($pdo, $orderId, 'Menunggu', 'Diproses', null, 'Pembayaran diverifikasi lunas');
                $syncOrder = $orderId;
            }
        } elseif ($to === 'Gagal') {
            if (mb_strlen($note) < 3) throw new RuntimeException('Alasan penolakan/kegagalan wajib diisi.');
            $pdo->prepare('UPDATE payments SET status = ?, paid_at = NULL, jumlah_dibayar = NULL, verified_by = ?, verified_at = NOW() WHERE id = ?')->execute(['Gagal', $adm, $paymentId]);
            payLog($pdo, $paymentId, $orderId, $from, 'Gagal', $note, 'tolak');
        } else { // Gagal -> Menunggu (dibuka kembali)
            if ($p['order_status'] === 'Dibatalkan') throw new RuntimeException('Pesanan sudah dibatalkan; pembayaran tidak dapat dibuka kembali.');
            if (mb_strlen($note) < 3) throw new RuntimeException('Alasan membuka kembali pembayaran wajib diisi.');
            $pdo->prepare('UPDATE payments SET status = ?, paid_at = NULL, jumlah_dibayar = NULL WHERE id = ?')->execute(['Menunggu', $paymentId]);
            payLog($pdo, $paymentId, $orderId, $from, 'Menunggu', $note, 'buka_kembali');
        }
        if ($own) $pdo->commit();
        $msg = $to === 'Lunas' ? 'Pembayaran diverifikasi dan dinyatakan lunas.' : ($to === 'Gagal' ? 'Pembayaran ditandai gagal.' : 'Pembayaran dibuka kembali (Menunggu).');
        return [$msg, $syncOrder];
    } catch (Throwable $e) {
        if ($own && $pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

/**
 * Pesanan Selesai: pembayaran COD yang masih Menunggu dinyatakan Lunas (uang tunai diterima saat pesanan diterima).
 * Berjalan di transaksi pemanggil. Tercatat di audit trail — sebelumnya perubahan ini tidak punya riwayat.
 */
function payAutoSettleCod(PDO $pdo, int $orderId): void
{
    $st = $pdo->prepare("SELECT id, jumlah FROM payments WHERE order_id = ? AND status = 'Menunggu' AND metode = 'COD' AND is_void = 0 ORDER BY id DESC LIMIT 1 FOR UPDATE");
    $st->execute([$orderId]);
    $p = $st->fetch();
    if (!$p) return;
    $dup = $pdo->prepare("SELECT COUNT(*) FROM payments WHERE order_id = ? AND id <> ? AND status = 'Lunas' AND is_void = 0");
    $dup->execute([$orderId, (int)$p['id']]);
    if ((int)$dup->fetchColumn() > 0) return;   // sudah ada pembayaran lunas lain: jangan ganda
    $pdo->prepare("UPDATE payments SET status='Lunas', paid_at = NOW(), verified_by = ?, verified_at = NOW(), jumlah_dibayar = jumlah WHERE id = ?")->execute([payAdminId(), (int)$p['id']]);
    payLog($pdo, (int)$p['id'], $orderId, 'Menunggu', 'Lunas', 'Otomatis: pesanan Selesai (COD dibayar tunai saat diterima)', 'otomatis', (float)$p['jumlah']);
}

/** Pesanan dibatalkan: pembayaran yang masih Menunggu menjadi Gagal (tercatat). Berjalan di transaksi pemanggil. */
function payAutoFailOnCancel(PDO $pdo, int $orderId): void
{
    $st = $pdo->prepare("SELECT id FROM payments WHERE order_id = ? AND status = 'Menunggu' AND is_void = 0 FOR UPDATE");
    $st->execute([$orderId]);
    foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $pid) {
        $pdo->prepare("UPDATE payments SET status='Gagal' WHERE id = ?")->execute([(int)$pid]);
        payLog($pdo, (int)$pid, $orderId, 'Menunggu', 'Gagal', 'Otomatis: pesanan dibatalkan', 'otomatis');
    }
}

/** Guard alur pesanan: pesanan non-COD tidak boleh diproses sebelum pembayaran Lunas terverifikasi. */
function payAssertOrderCanProceed(PDO $pdo, int $orderId, string $newStatus): void
{
    if (!in_array($newStatus, ['Dikonfirmasi', 'Diproses', 'Siap Diantar', 'Dikirim', 'Selesai'], true)) return;
    $st = $pdo->prepare('SELECT metode, status FROM payments WHERE order_id = ? AND is_void = 0 ORDER BY id DESC LIMIT 1');
    $st->execute([$orderId]);
    $p = $st->fetch();
    if (!$p) return;   // pesanan lama tanpa baris pembayaran: perilaku lama dipertahankan
    if ($p['metode'] !== 'COD' && $p['status'] !== 'Lunas') {
        throw new RuntimeException('Pembayaran ' . $p['metode'] . ' belum diverifikasi Lunas. Verifikasi di menu Pembayaran sebelum memproses pesanan.');
    }
}

/* ============================ REKONSILIASI ============================ */

/**
 * Pemeriksaan rekonsiliasi untuk satu pembayaran. Mengembalikan daftar [label, ok(bool), detail].
 */
function payReconcileChecks(PDO $pdo, array $p): array
{
    $out = [];
    $o = null;
    if (!empty($p['order_id'])) { $st = $pdo->prepare('SELECT id_order, kode_pesanan, total_bayar, status, metode_pembayaran FROM orders WHERE id_order = ?'); $st->execute([(int)$p['order_id']]); $o = $st->fetch() ?: null; }
    $out[] = ['Terhubung ke pesanan', $o !== null, $o ? 'Pesanan ' . $o['kode_pesanan'] : 'Pesanan tidak ditemukan'];
    if ($o) {
        $out[] = ['Nomor pesanan sama', (string)$o['kode_pesanan'] === (string)$p['kode_pesanan'], $p['kode_pesanan'] . ' ↔ ' . $o['kode_pesanan']];
        $out[] = ['Tagihan = total pesanan', payMoneyEq((float)$p['jumlah'], (float)$o['total_bayar']), formatRupiah($p['jumlah']) . ' ↔ ' . formatRupiah($o['total_bayar'])];
        $dup = $pdo->prepare("SELECT COUNT(*) FROM payments WHERE order_id = ? AND id <> ? AND status = 'Lunas' AND is_void = 0"); $dup->execute([(int)$p['order_id'], (int)$p['id']]);
        $nDup = (int)$dup->fetchColumn();
        $out[] = ['Tidak ada pembayaran Lunas ganda', !($p['status'] === 'Lunas' && $nDup > 0) , $nDup > 0 ? $nDup . ' pembayaran Lunas lain untuk pesanan ini' : 'Tidak ada'];
    }
    if ($p['status'] === 'Lunas') {
        $paid = $p['jumlah_dibayar'] ?? null;
        $out[] = ['Nominal diterima = tagihan', $paid !== null && payMoneyEq((float)$paid, (float)$p['jumlah']), ($paid === null ? 'Belum tercatat' : formatRupiah($paid)) . ' ↔ ' . formatRupiah($p['jumlah'])];
        $out[] = ['Waktu pembayaran tercatat', !empty($p['paid_at']), !empty($p['paid_at']) ? date('d M Y H:i', strtotime((string)$p['paid_at'])) : 'Kosong'];
        if ((string)$p['metode'] !== 'COD') $out[] = ['Bukti pembayaran ada', trim((string)($p['bukti'] ?? '')) !== '', trim((string)($p['bukti'] ?? '')) !== '' ? 'Ada' : 'Tidak ada'];
        if ($o) $out[] = ['Pesanan tidak dibatalkan (atau sudah direfund)', $o['status'] !== 'Dibatalkan' || (float)($p['refund_total'] ?? 0) >= (float)$p['jumlah'] - PAY_TOLERANCE, 'Status pesanan: ' . $o['status']];
    }
    $out[] = ['Metode pembayaran terisi', trim((string)$p['metode']) !== '', (string)$p['metode'] . (!empty($p['channel']) ? ' · ' . $p['channel'] : '')];
    return $out;
}

/** Temuan anomali lintas data (untuk tab Rekonsiliasi). Mengembalikan [kode => [judul, rows[]]]. */
function payReconcileAnomalies(PDO $pdo, int $limit = 50): array
{
    $lim = max(1, min(200, $limit));
    $q = fn(string $sql) => $pdo->query($sql . ' LIMIT ' . $lim)->fetchAll();
    return [
        'jumlah_beda' => ['Tagihan pembayaran tidak sama dengan total pesanan', $q("SELECT p.id, p.kode_pesanan, p.jumlah, o.total_bayar, p.status FROM payments p JOIN orders o ON o.id_order = p.order_id WHERE p.is_void = 0 AND ABS(p.jumlah - o.total_bayar) > " . PAY_TOLERANCE . ' ORDER BY p.id DESC')],
        'lunas_ganda' => ['Pesanan dengan lebih dari satu pembayaran Lunas', $q("SELECT p.order_id, MAX(p.kode_pesanan) AS kode_pesanan, COUNT(*) AS n, SUM(p.jumlah) AS total FROM payments p WHERE p.status = 'Lunas' AND p.is_void = 0 GROUP BY p.order_id HAVING COUNT(*) > 1 ORDER BY p.order_id DESC")],
        'lunas_tanpa_bukti' => ['Pembayaran non-COD Lunas tanpa bukti', $q("SELECT p.id, p.kode_pesanan, p.metode, p.jumlah FROM payments p WHERE p.status = 'Lunas' AND p.is_void = 0 AND p.metode <> 'COD' AND (p.bukti IS NULL OR p.bukti = '') ORDER BY p.id DESC")],
        'diterima_beda' => ['Nominal diterima tidak sama dengan tagihan', $q("SELECT p.id, p.kode_pesanan, p.jumlah, p.jumlah_dibayar FROM payments p WHERE p.status = 'Lunas' AND p.is_void = 0 AND (p.jumlah_dibayar IS NULL OR ABS(p.jumlah_dibayar - p.jumlah) > " . PAY_TOLERANCE . ') ORDER BY p.id DESC')],
        'batal_lunas_tanpa_refund' => ['Pesanan dibatalkan, pembayaran Lunas, refund belum berhasil', $q("SELECT p.id, p.kode_pesanan, p.jumlah, p.refund_total FROM payments p JOIN orders o ON o.id_order = p.order_id WHERE p.status = 'Lunas' AND p.is_void = 0 AND o.status = 'Dibatalkan' AND p.refund_total < p.jumlah - " . PAY_TOLERANCE . ' ORDER BY p.id DESC')],
        'proses_tanpa_lunas' => ['Pesanan diproses/selesai tetapi pembayaran non-COD belum Lunas', $q("SELECT o.id_order, o.kode_pesanan, o.status, p.metode, p.status AS pay_status FROM orders o JOIN payments p ON p.id = (SELECT MAX(p2.id) FROM payments p2 WHERE p2.order_id = o.id_order AND p2.is_void = 0) WHERE o.status IN ('Diproses','Siap Diantar','Dikirim','Selesai') AND p.metode <> 'COD' AND p.status <> 'Lunas' ORDER BY o.id_order DESC")],
        'refund_lebih' => ['Total refund melebihi nilai pembayaran', $q('SELECT p.id, p.kode_pesanan, p.jumlah, p.refund_total FROM payments p WHERE p.refund_total > p.jumlah + ' . PAY_TOLERANCE . ' ORDER BY p.id DESC')],
    ];
}

/* ============================ METODE PEMBAYARAN ============================ */

function payMethodsAll(PDO $pdo): array
{
    return $pdo->query('SELECT * FROM payment_methods ORDER BY urutan, id')->fetchAll();
}

/** Validasi + simpan metode pembayaran. $id = 0 untuk baru. Mengembalikan id. Hanya Transfer Bank / E-Wallet yang dapat dibuat baru. */
function payMethodSave(PDO $pdo, array $in, int $id = 0): int
{
    $label  = trim((string)($in['label'] ?? ''));
    $jenis  = (string)($in['jenis'] ?? '');
    $nama   = trim((string)($in['nama_akun'] ?? ''));
    $nomor  = trim((string)($in['nomor_akun'] ?? ''));
    $instr  = trim((string)($in['instruksi'] ?? ''));
    $urutan = max(0, min(999, (int)($in['urutan'] ?? 0)));
    if ($label === '' || mb_strlen($label) > 100) throw new RuntimeException('Nama metode wajib diisi (maksimal 100 karakter).');
    if (mb_strlen($instr) > 500) throw new RuntimeException('Instruksi maksimal 500 karakter.');
    $existing = null;
    if ($id > 0) {
        $st = $pdo->prepare('SELECT * FROM payment_methods WHERE id = ?'); $st->execute([$id]); $existing = $st->fetch();
        if (!$existing) throw new RuntimeException('Metode pembayaran tidak ditemukan.');
        $jenis = (string)$existing['jenis'];   // jenis tidak dapat diubah setelah dibuat
    } elseif (!in_array($jenis, ['Transfer Bank', 'E-Wallet'], true)) {
        throw new RuntimeException('Metode baru hanya dapat berjenis Transfer Bank atau E-Wallet. COD dan QRIS adalah metode bawaan sistem.');
    }
    if (!in_array($jenis, PAY_METHOD_TYPES, true)) throw new RuntimeException('Jenis pembayaran tidak valid.');
    if (in_array($jenis, ['Transfer Bank', 'E-Wallet'], true)) {
        if ($nama === '' || mb_strlen($nama) > 100) throw new RuntimeException('Nama pemilik rekening/akun wajib diisi.');
        $digits = preg_replace('/[\s\-]+/', '', $nomor);
        if (!preg_match('/^[0-9]{5,30}$/', (string)$digits)) throw new RuntimeException('Nomor rekening/e-wallet harus berupa angka 5–30 digit.');
        if (str_starts_with((string)$digits, '0000')) throw new RuntimeException('Nomor yang diawali 0000 dianggap nomor contoh. Isi nomor rekening/e-wallet yang sebenarnya.');
    } else {
        $nomor = ''; // COD/QRIS tidak memakai nomor rekening manual (QRIS dikelola lewat unggahan QRIS)
    }
    $adm = payAdminId();
    if ($id > 0) {
        $pdo->prepare('UPDATE payment_methods SET label=?, nama_akun=?, nomor_akun=?, instruksi=?, urutan=?, updated_by=?, updated_at=NOW() WHERE id=?')
            ->execute([$label, $nama !== '' ? $nama : null, $nomor !== '' ? $nomor : null, $instr, $urutan, $adm, $id]);
        return $id;
    }
    $kode = strtolower(trim((string)($in['kode'] ?? '')));
    if (!preg_match('/^[a-z0-9_]{2,30}$/', $kode)) throw new RuntimeException('Kode metode 2–30 karakter: huruf kecil, angka, garis bawah.');
    $dup = $pdo->prepare('SELECT COUNT(*) FROM payment_methods WHERE kode = ?'); $dup->execute([$kode]);
    if ((int)$dup->fetchColumn() > 0) throw new RuntimeException('Kode metode sudah dipakai.');
    $icon = $jenis === 'E-Wallet' ? 'bi-phone' : 'bi-bank';
    $pdo->prepare('INSERT INTO payment_methods (kode,label,jenis,nama_akun,nomor_akun,instruksi,icon,aktif,urutan,is_system,created_by) VALUES (?,?,?,?,?,?,?,0,?,0,?)')
        ->execute([$kode, $label, $jenis, $nama, $nomor, $instr, $icon, $urutan ?: 50, $adm]);
    return (int)$pdo->lastInsertId();   // metode baru nonaktif dulu; admin mengaktifkannya setelah memeriksa data
}

/** Aktif/nonaktifkan. Minimal satu metode aktif yang benar-benar dapat dipakai pelanggan harus tersisa. QRIS hanya aktif jika sudah dikonfigurasi. */
function payMethodToggle(PDO $pdo, int $id, bool $active): string
{
    $st = $pdo->prepare('SELECT * FROM payment_methods WHERE id = ? FOR UPDATE');
    $own = !$pdo->inTransaction(); if ($own) $pdo->beginTransaction();
    try {
        $st->execute([$id]); $m = $st->fetch();
        if (!$m) throw new RuntimeException('Metode pembayaran tidak ditemukan.');
        if ($active && $m['jenis'] === 'QRIS' && function_exists('shopQrisInfo') && shopQrisInfo(1000, 'X')['mode'] === 'demo') {
            throw new RuntimeException('QRIS belum dikonfigurasi. Unggah gambar QRIS merchant yang valid di menu Pembayaran > QRIS terlebih dahulu.');
        }
        if (!$active) {
            $n = $pdo->prepare('SELECT COUNT(*) FROM payment_methods WHERE aktif = 1 AND id <> ?'); $n->execute([$id]);
            if ((int)$n->fetchColumn() < 1) throw new RuntimeException('Minimal satu metode pembayaran harus tetap aktif agar pelanggan dapat checkout.');
        }
        $pdo->prepare('UPDATE payment_methods SET aktif = ?, updated_by = ?, updated_at = NOW() WHERE id = ?')->execute([$active ? 1 : 0, payAdminId(), $id]);
        if ($own) $pdo->commit();
        return 'Metode "' . $m['label'] . '" ' . ($active ? 'diaktifkan.' : 'dinonaktifkan. Pelanggan tidak dapat memilihnya untuk transaksi baru.');
    } catch (Throwable $e) { if ($own && $pdo->inTransaction()) $pdo->rollBack(); throw $e; }
}

/* ================================== REFUND ================================== */

/** Ruang refund tersisa untuk sebuah pembayaran. */
function refundRoom(PDO $pdo, int $paymentId, int $exceptRefundId = 0): array
{
    $p = $pdo->prepare('SELECT id, jumlah, refund_total FROM payments WHERE id = ?'); $p->execute([$paymentId]); $pay = $p->fetch();
    if (!$pay) return ['bayar' => 0.0, 'berhasil' => 0.0, 'reserved' => 0.0, 'room' => 0.0];
    $in = implode(',', array_fill(0, count(REFUND_RESERVING), '?'));
    $r = $pdo->prepare("SELECT COALESCE(SUM(jumlah),0) FROM refunds WHERE payment_id = ? AND id <> ? AND status IN ($in)");
    $r->execute(array_merge([$paymentId, $exceptRefundId], REFUND_RESERVING));
    $reserved = (float)$r->fetchColumn();
    $room = (float)$pay['jumlah'] - (float)$pay['refund_total'] - $reserved;
    return ['bayar' => (float)$pay['jumlah'], 'berhasil' => (float)$pay['refund_total'], 'reserved' => $reserved, 'room' => max(0.0, $room)];
}

/**
 * Buat permintaan refund.
 * $d: order_id, payment_id, jumlah, sumber (retur|pembatalan|manual), alasan, return_id?, status? (Menunggu|Disetujui), metode?
 */
function refundCreate(PDO $pdo, array $d): int
{
    $own = !$pdo->inTransaction(); if ($own) $pdo->beginTransaction();
    try {
        $pid = (int)($d['payment_id'] ?? 0); $oid = (int)($d['order_id'] ?? 0);
        $amount = (float)($d['jumlah'] ?? 0);
        $sumber = (string)($d['sumber'] ?? 'manual');
        $status = (string)($d['status'] ?? 'Menunggu');
        if (!isset(REFUND_SOURCES[$sumber])) throw new RuntimeException('Sumber refund tidak valid.');
        if (!in_array($status, ['Menunggu', 'Disetujui'], true)) throw new RuntimeException('Status awal refund tidak valid.');
        $st = $pdo->prepare('SELECT id, order_id, status, jumlah, is_void FROM payments WHERE id = ? FOR UPDATE'); $st->execute([$pid]); $pay = $st->fetch();
        if (!$pay || (int)$pay['order_id'] !== $oid) throw new RuntimeException('Pembayaran tidak sesuai dengan pesanan.');
        if ($pay['status'] !== 'Lunas' || (int)$pay['is_void'] === 1) throw new RuntimeException('Refund hanya untuk pembayaran yang sudah Lunas.');
        $returnId = !empty($d['return_id']) ? (int)$d['return_id'] : null;
        if ($returnId !== null) {
            $ex = $pdo->prepare('SELECT COUNT(*) FROM refunds WHERE return_id = ?'); $ex->execute([$returnId]);
            if ((int)$ex->fetchColumn() > 0) throw new RuntimeException('Pengajuan retur ini sudah memiliki refund.');
        }
        $room = refundRoom($pdo, $pid);
        if ($amount <= 0 || $amount > $room['room'] + PAY_TOLERANCE) throw new RuntimeException('Nominal refund harus antara 1 dan ' . number_format($room['room'], 0, ',', '.') . ' (sisa yang dapat direfund).');
        $alasan = mb_substr(trim((string)($d['alasan'] ?? '')), 0, 255);
        if ($alasan === '') throw new RuntimeException('Alasan refund wajib diisi.');
        $kode = 'RF' . date('ymd') . strtoupper(bin2hex(random_bytes(4)));
        $adm = payAdminId();
        $pdo->prepare('INSERT INTO refunds (kode_refund, return_id, order_id, payment_id, jumlah, metode, catatan, alasan, sumber, status, admin_id, diajukan_at, disetujui_at, disetujui_oleh) VALUES (?,?,?,?,?,?,?,?,?,?,?,NOW(),?,?)')
            ->execute([$kode, $returnId, $oid, $pid, $amount, mb_substr((string)($d['metode'] ?? 'Manual'), 0, 40) ?: 'Manual', null, $alasan, $sumber, $status, $adm,
                       $status === 'Disetujui' ? date('Y-m-d H:i:s') : null, $status === 'Disetujui' ? $adm : null]);
        $rid = (int)$pdo->lastInsertId();
        refundLog($pdo, $rid, null, $status, 'Refund dibuat (' . (REFUND_SOURCES[$sumber]) . '): ' . $alasan);
        if ($returnId !== null) $pdo->prepare('UPDATE returns SET refund_status = ?, jumlah_refund = ? WHERE id = ?')->execute([$status, $amount, $returnId]);
        if ($own) $pdo->commit();
        return $rid;
    } catch (Throwable $e) { if ($own && $pdo->inTransaction()) $pdo->rollBack(); throw $e; }
}

/**
 * Ubah status refund sesuai alur. $opt: catatan, referensi, metode, jumlah (hanya saat Menunggu -> Disetujui).
 * Status 'Berhasil' mensyaratkan referensi pengembalian dana dan memperbarui payments.refund_total (dihitung di laporan).
 * @return string pesan
 */
function refundChangeStatus(PDO $pdo, int $refundId, string $to, array $opt = []): string
{
    if (!in_array($to, REFUND_STATUSES, true)) throw new RuntimeException('Status refund tidak valid.');
    $own = !$pdo->inTransaction(); if ($own) $pdo->beginTransaction();
    try {
        $st = $pdo->prepare('SELECT * FROM refunds WHERE id = ? FOR UPDATE'); $st->execute([$refundId]); $r = $st->fetch();
        if (!$r) throw new RuntimeException('Refund tidak ditemukan.');
        $from = (string)$r['status'];
        if (!refundTransitionAllowed($from, $to)) throw new RuntimeException("Perubahan status refund dari \"$from\" ke \"$to\" tidak sesuai alur.");
        $note = trim((string)($opt['catatan'] ?? ''));
        $adm = payAdminId();
        $amount = (float)$r['jumlah'];
        if ($to === 'Disetujui') {
            if (isset($opt['jumlah']) && $opt['jumlah'] !== null && $opt['jumlah'] !== '') {
                $amount = (float)$opt['jumlah'];
                $room = refundRoom($pdo, (int)$r['payment_id'], $refundId);
                if ($amount <= 0 || $amount > $room['room'] + PAY_TOLERANCE) throw new RuntimeException('Nominal refund harus antara 1 dan ' . number_format($room['room'], 0, ',', '.') . '.');
            }
            $pdo->prepare('UPDATE refunds SET status=?, jumlah=?, disetujui_at=NOW(), disetujui_oleh=?, updated_at=NOW() WHERE id=?')->execute([$to, $amount, $adm, $refundId]);
        } elseif ($to === 'Ditolak') {
            if (mb_strlen($note) < 3) throw new RuntimeException('Alasan penolakan refund wajib diisi.');
            $pdo->prepare('UPDATE refunds SET status=?, updated_at=NOW(), catatan=? WHERE id=?')->execute([$to, mb_substr($note, 0, 255), $refundId]);
        } elseif ($to === 'Diproses') {
            $metode = mb_substr(trim((string)($opt['metode'] ?? '')), 0, 40);
            $pdo->prepare('UPDATE refunds SET status=?, diproses_at=NOW(), diproses_oleh=?, metode=COALESCE(NULLIF(?, \'\'), metode), updated_at=NOW() WHERE id=?')->execute([$to, $adm, $metode, $refundId]);
        } elseif ($to === 'Berhasil') {
            $ref = mb_substr(trim((string)($opt['referensi'] ?? '')), 0, 80);
            if (mb_strlen($ref) < 3) throw new RuntimeException('Isi referensi pengembalian dana (mis. nomor transfer/bukti) sebagai verifikasi bahwa dana sudah dikembalikan.');
            $ps = $pdo->prepare('SELECT id, status, jumlah, refund_total, is_void FROM payments WHERE id = ? FOR UPDATE'); $ps->execute([(int)$r['payment_id']]); $pay = $ps->fetch();
            if (!$pay || $pay['status'] !== 'Lunas' || (int)$pay['is_void'] === 1) throw new RuntimeException('Pembayaran asal refund tidak lagi Lunas; refund tidak dapat diselesaikan.');
            if ((float)$pay['refund_total'] + $amount > (float)$pay['jumlah'] + PAY_TOLERANCE) throw new RuntimeException('Total refund akan melebihi nilai pembayaran.');
            $pdo->prepare('UPDATE payments SET refund_total = refund_total + ? WHERE id = ?')->execute([$amount, (int)$pay['id']]);
            $pdo->prepare('UPDATE refunds SET status=?, selesai_at=NOW(), referensi=?, updated_at=NOW(), diproses_oleh=COALESCE(diproses_oleh, ?) WHERE id=?')->execute([$to, $ref, $adm, $refundId]);
            payLog($pdo, (int)$pay['id'], (int)$r['order_id'], null, 'Lunas', 'Refund berhasil ' . $r['kode_refund'] . ' sebesar ' . number_format($amount, 0, ',', '.') . ' (ref ' . $ref . ')', 'refund', null);
        } else { // Gagal
            if (mb_strlen($note) < 3) throw new RuntimeException('Alasan kegagalan refund wajib diisi.');
            $pdo->prepare('UPDATE refunds SET status=?, updated_at=NOW() WHERE id=?')->execute([$to, $refundId]);
        }
        refundLog($pdo, $refundId, $from, $to, $note !== '' ? $note : ($to === 'Berhasil' ? 'Dana dikembalikan. Ref: ' . ($ref ?? '') : ''));
        if (!empty($r['return_id'])) $pdo->prepare('UPDATE returns SET refund_status = ?, jumlah_refund = ? WHERE id = ?')->execute([$to, $amount, (int)$r['return_id']]);
        if ($own) $pdo->commit();
    } catch (Throwable $e) { if ($own && $pdo->inTransaction()) $pdo->rollBack(); throw $e; }
    if (function_exists('adminLog')) adminLog($pdo, 'refund', 'ubah_status', $r['kode_refund'] . ": $from -> $to");
    if (in_array($to, ['Berhasil', 'Ditolak'], true) && function_exists('shopNotifyOrder')) {
        try {
            $u = $pdo->prepare('SELECT id_user, kode_pesanan FROM orders WHERE id_order = ?'); $u->execute([(int)$r['order_id']]); $o = $u->fetch();
            if ($o) shopNotifyOrder($pdo, (int)$o['id_user'], (int)$r['order_id'], 'refund', $to === 'Berhasil' ? 'Refund berhasil' : 'Refund ditolak',
                $to === 'Berhasil' ? 'Dana ' . formatRupiah($amount) . ' untuk pesanan ' . $o['kode_pesanan'] . ' sudah dikembalikan.' : 'Permintaan refund pesanan ' . $o['kode_pesanan'] . ' tidak dapat disetujui.', 'user/riwayat_pesanan.php');
        } catch (Throwable $e) { error_log('refund notify: ' . $e->getMessage()); }
    }
    return 'Status refund diperbarui menjadi ' . $to . '.';
}

/** Pesanan dibatalkan setelah pembayaran Lunas: buat permintaan refund (Menunggu) untuk sisa yang belum direfund. Mengembalikan id atau null. */
function refundOnOrderCancel(PDO $pdo, int $orderId): ?int
{
    $st = $pdo->prepare("SELECT id FROM payments WHERE order_id = ? AND status = 'Lunas' AND is_void = 0 ORDER BY id DESC LIMIT 1");
    $st->execute([$orderId]);
    $pid = $st->fetchColumn();
    if (!$pid) return null;
    $room = refundRoom($pdo, (int)$pid);
    if ($room['room'] <= PAY_TOLERANCE) return null;
    return refundCreate($pdo, ['order_id' => $orderId, 'payment_id' => (int)$pid, 'jumlah' => $room['room'], 'sumber' => 'pembatalan', 'alasan' => 'Pesanan dibatalkan setelah pembayaran Lunas', 'status' => 'Menunggu']);
}
