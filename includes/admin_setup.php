<?php
require_once __DIR__ . '/payments.php';
require_once __DIR__ . '/order_view.php';
/**
 * Bootstrap & helper Admin.
 * - Menyiapkan struktur database secara aman (tanpa menghapus data/tabel lama).
 * - Seed kategori utama parfum HANYA atas permintaan admin pada database yang benar-benar kosong.
 * - Helper: CSRF, flash/toast, upload foto, status stok, promo, status pesanan.
 */

const ADMIN_DB_VERSION   = 'v7-2026-10';
const ADMIN_LOW_STOCK    = 10;                 // stok 1..10 = Menipis
const ADMIN_MAX_UPLOAD   = 5 * 1024 * 1024;    // 5 MB
const ADMIN_MAX_PROMO    = 90;                 // diskon maksimum (%)

/** Urutan alur status pesanan. */
// Alur penuh (urutan dipakai juga untuk mendeteksi perubahan mundur). Pesanan pickup melewati 'Dikirim'.
const ADMIN_ORDER_FLOW = ['Menunggu', 'Dikonfirmasi', 'Diproses', 'Siap Diantar', 'Dikirim', 'Selesai'];
const ADMIN_ORDER_STATUSES = ['Menunggu', 'Dikonfirmasi', 'Diproses', 'Siap Diantar', 'Dikirim', 'Selesai', 'Dibatalkan', 'Gagal Diproses'];
/** Status akhir: tidak dapat dibuka kembali (mencegah pengembalian stok/voucher berulang). */
const ADMIN_ORDER_FINAL = ['Selesai', 'Dibatalkan', 'Gagal Diproses'];
/** Status akhir yang membatalkan pesanan: stok & voucher dikembalikan tepat sekali. */
const ADMIN_ORDER_VOID = ['Dibatalkan', 'Gagal Diproses'];

/* ------------------------------------------------------------------ */
/* Database                                                            */
/* ------------------------------------------------------------------ */

function adminTableExists(PDO $pdo, string $table): bool
{
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?');
    $stmt->execute([$table]);
    return (bool)$stmt->fetchColumn();
}

/** Daftar kolom sebuah tabel/view (huruf asli). */
function adminTableColumns(PDO $pdo, string $table): array
{
    $stmt = $pdo->prepare('SELECT column_name FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ?');
    $stmt->execute([$table]);
    return array_map('strval', $stmt->fetchAll(PDO::FETCH_COLUMN));
}

/** Nama kolom primary key tabel pesanan: `id` (skema admin) atau `id_order` (skema toko). */
function adminOrderPk(PDO $pdo): string
{
    static $pk = null;
    if ($pk === null) $pk = adminColumnExists($pdo, 'orders', 'id') ? 'id' : 'id_order';
    return $pk;
}

/** Ambil kolom pertama yang tersedia dari daftar kandidat; jika tidak ada pakai $fallback (ekspresi SQL). */
function adminPickCol(array $cols, array $candidates, string $fallback): string
{
    $lower = array_map('strtolower', $cols);
    foreach ($candidates as $c) if (in_array(strtolower($c), $lower, true)) return '`' . $c . '`';
    return $fallback;
}

/**
 * Buat view v_orders & v_order_items yang menyeragamkan nama kolom, apa pun skema tabel aslinya
 * (skema toko: id_order/id_user/no_hp/subtotal_produk/id_produk, atau skema admin: id/user_id/telepon/subtotal/product_id).
 * Status lama (Menunggu Konfirmasi, Dibayar, Dikemas) dipetakan ke alur baru. Semua query BACA admin memakai view ini.
 */
function adminCreateCompatViews(PDO $pdo): void
{
    $o = adminTableColumns($pdo, 'orders');
    $id = adminPickCol($o, ['id', 'id_order'], '');
    if ($id === '') throw new RuntimeException('Tabel orders tidak memiliki kolom id/id_order.');
    $total = adminPickCol($o, ['total_bayar', 'total'], '0');
    $sql = "CREATE OR REPLACE VIEW v_orders AS SELECT
        $id AS id,
        " . adminPickCol($o, ['user_id', 'id_user'], 'NULL') . " AS user_id,
        " . adminPickCol($o, ['kode_pesanan', 'invoice'], "CONCAT('INV-', $id)") . " AS kode_pesanan,
        " . adminPickCol($o, ['nama_penerima', 'nama'], "''") . " AS nama_penerima,
        " . adminPickCol($o, ['telepon', 'no_hp'], 'NULL') . " AS telepon,
        " . adminPickCol($o, ['alamat', 'alamat_pengiriman'], 'NULL') . " AS alamat,
        " . adminPickCol($o, ['subtotal', 'subtotal_produk'], $total) . " AS subtotal,
        " . adminPickCol($o, ['ongkir'], '0') . " AS ongkir,
        " . (in_array('voucher_discount', array_map('strtolower', $o), true) && in_array('loyalty_discount', array_map('strtolower', $o), true)
            ? '(`loyalty_discount` + `voucher_discount`)' : adminPickCol($o, ['diskon', 'loyalty_discount'], '0')) . " AS diskon,
        $total AS total_bayar,
        CASE `status` WHEN 'Menunggu Konfirmasi' THEN 'Menunggu' WHEN 'Dibayar' THEN 'Diproses' WHEN 'Dikemas' THEN 'Diproses' ELSE `status` END AS status,
        " . adminPickCol($o, ['catatan'], 'NULL') . " AS catatan,
        " . adminPickCol($o, ['created_at', 'tanggal'], 'NOW()') . " AS created_at,
        " . (in_array('is_demo', array_map('strtolower', $o), true) ? '`is_demo`' : '0') . " AS is_demo
        FROM `orders`";
    $pdo->exec($sql);

    $i = adminTableColumns($pdo, 'order_items');
    $pdo->exec("CREATE OR REPLACE VIEW v_order_items AS SELECT
        " . adminPickCol($i, ['id', 'id_item'], '0') . " AS id,
        " . adminPickCol($i, ['order_id', 'id_order'], '0') . " AS order_id,
        " . adminPickCol($i, ['product_id', 'id_produk'], 'NULL') . " AS product_id,
        `nama_produk`, `qty`, `harga_satuan`, `subtotal`
        FROM `order_items`");
}

function adminColumnExists(PDO $pdo, string $table, string $column): bool
{
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?');
    $stmt->execute([$table, $column]);
    return (bool)$stmt->fetchColumn();
}

function adminAddColumn(PDO $pdo, string $table, string $column, string $definition): void
{
    if (!adminColumnExists($pdo, $table, $column)) {
        $pdo->exec('ALTER TABLE `' . $table . '` ADD COLUMN `' . $column . '` ' . $definition);
    }
}

function adminEnsureDatabase(PDO $pdo): void
{
    // Skema dibuat oleh migrations/20261110_erp_integration.sql (atau djakarta_parfum_install.sql). Di sini hanya jaring pengaman ringan.
    // TIDAK ADA data contoh/dummy yang dibuat otomatis.
    if (($_SESSION['admin_db_ready'] ?? '') === ADMIN_DB_VERSION) return;
    $views = (int)$pdo->query("SELECT COUNT(*) FROM information_schema.views WHERE table_schema = DATABASE() AND table_name IN ('v_orders','v_order_items')")->fetchColumn();
    if ($views < 2) adminCreateCompatViews($pdo);
    $_SESSION['admin_db_ready'] = ADMIN_DB_VERSION;
}

function adminCafeCategories(): array
{
    // Nama fungsi dipertahankan demi kompatibilitas; isinya kategori utama Djakarta Parfum.
    return ['Parfum Pria', 'Parfum Wanita', 'Parfum Unisex', 'Body Mist', 'Travel Size', 'Gift Set'];
}

/** Tambahkan kategori utama parfum yang BELUM ada (berdasarkan nama). Dipicu manual oleh admin; bukan data transaksi. */
function adminSeedCategories(PDO $pdo): int
{
    $have = array_map('strtolower', $pdo->query('SELECT nama FROM categories')->fetchAll(PDO::FETCH_COLUMN));
    $stmt = $pdo->prepare('INSERT INTO categories (nama) VALUES (?)');
    $n = 0;
    foreach (adminCafeCategories() as $name) {
        if (!in_array(strtolower($name), $have, true)) { $stmt->execute([$name]); $n++; }
    }
    return $n;
}

/* ------------------------------------------------------------------ */
/* Keamanan: CSRF, header, role                                         */
/* ------------------------------------------------------------------ */

function adminCsrfToken(): string
{
    if (empty($_SESSION['admin_csrf'])) $_SESSION['admin_csrf'] = bin2hex(random_bytes(24));
    return $_SESSION['admin_csrf'];
}

function adminVerifyCsrf(?string $token): bool
{
    return is_string($token) && isset($_SESSION['admin_csrf']) && hash_equals($_SESSION['admin_csrf'], $token);
}

/** Wajib POST + token CSRF valid; selain itu lempar exception (ditangkap halaman). */
function adminRequirePostCsrf(): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') throw new RuntimeException('Permintaan tidak valid.');
    if (!adminVerifyCsrf($_POST['csrf'] ?? null)) throw new RuntimeException('Sesi formulir sudah kedaluwarsa. Muat ulang halaman lalu coba lagi.');
}

/** Cegah cache supaya tombol Back setelah logout tidak menampilkan halaman admin. */
function adminSendNoCacheHeaders(): void
{
    if (headers_sent()) return;
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    header('Expires: 0');
    header('X-Frame-Options: SAMEORIGIN');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: same-origin');
}

/* ------------------------------------------------------------------ */
/* Flash / toast                                                        */
/* ------------------------------------------------------------------ */

function adminFlash(string $type, string $message): void
{
    $_SESSION['admin_flash'][] = ['type' => $type === 'error' ? 'error' : 'success', 'message' => $message];
}

function adminTakeFlash(): array
{
    $items = $_SESSION['admin_flash'] ?? [];
    unset($_SESSION['admin_flash']);
    return $items;
}

function adminRedirect(string $url): void
{
    // Buang HTML header yang sudah ter-buffer supaya header Location bisa terkirim.
    while (ob_get_level() > 0) ob_end_clean();
    header('Location: ' . $url);
    exit;
}

/* ------------------------------------------------------------------ */
/* Produk: foto, stok, promo                                            */
/* ------------------------------------------------------------------ */

function adminUploadDir(): string
{
    $dir = __DIR__ . '/../uploads/products';
    if (!is_dir($dir)) @mkdir($dir, 0775, true);
    return $dir;
}

function adminProductImageUrl(?string $filename): string
{
    $filename = basename(trim((string)$filename));
    if ($filename === '') return '../user/img/gambarHeader.jpeg';
    if (is_file(__DIR__ . '/../uploads/products/' . $filename)) return '../uploads/products/' . rawurlencode($filename);
    if (is_file(__DIR__ . '/../admin/uploads/products/' . $filename)) return 'uploads/products/' . rawurlencode($filename); // folder lama
    if (is_file(__DIR__ . '/../user/img/' . $filename)) return '../user/img/' . rawurlencode($filename);
    return '../user/img/gambarHeader.jpeg';
}

/**
 * Validasi + simpan foto upload. Mengembalikan nama file baru (produk_YYYYMMDD_xxxxxxxx.ext).
 * Tidak pernah memakai nama file asli dari user.
 */
function adminSaveUploadedImage(array $file): string
{
    $err = $file['error'] ?? UPLOAD_ERR_NO_FILE;
    if ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE) throw new RuntimeException('Ukuran foto maksimal 5 MB.');
    if ($err !== UPLOAD_ERR_OK) throw new RuntimeException('Upload foto gagal. Silakan coba lagi.');
    if ((int)$file['size'] > ADMIN_MAX_UPLOAD) throw new RuntimeException('Ukuran foto maksimal 5 MB.');
    if (!is_uploaded_file($file['tmp_name'])) throw new RuntimeException('Berkas upload tidak valid.');

    $ext = strtolower(pathinfo((string)$file['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) throw new RuntimeException('Format foto harus JPG, JPEG, PNG, atau WEBP.');

    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime = $finfo ? (string)finfo_file($finfo, $file['tmp_name']) : '';
    if ($finfo) finfo_close($finfo);
    $map = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    if (!isset($map[$mime])) throw new RuntimeException('Isi berkas bukan gambar JPG, PNG, atau WEBP yang valid.');
    if (@getimagesize($file['tmp_name']) === false) throw new RuntimeException('Berkas gambar rusak atau tidak dapat dibaca.');

    $name = 'produk_' . date('Ymd') . '_' . bin2hex(random_bytes(5)) . '.' . $map[$mime];
    if (!move_uploaded_file($file['tmp_name'], adminUploadDir() . DIRECTORY_SEPARATOR . $name)) {
        throw new RuntimeException('Foto tidak bisa disimpan. Pastikan folder uploads/products dapat ditulis.');
    }
    return $name;
}

/** Hapus file foto hanya jika tidak dipakai produk lain dan berada di folder upload. */
function adminDeleteImageIfUnused(PDO $pdo, ?string $filename, int $exceptProductId = 0): void
{
    $filename = basename(trim((string)$filename));
    if ($filename === '') return;
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM products WHERE gambar = ? AND id <> ?');
    $stmt->execute([$filename, $exceptProductId]);
    if ((int)$stmt->fetchColumn() > 0) return;
    // File seed bawaan project tidak ikut dihapus.
    if (str_starts_with($filename, 'seed_')) return;
    $path = adminUploadDir() . DIRECTORY_SEPARATOR . $filename;
    if (is_file($path)) @unlink($path);
}

/** @return array{key:string,label:string,class:string} */
function adminStockStatus(int $stock): array
{
    if ($stock <= 0) return ['key' => 'habis', 'label' => 'Habis', 'class' => 'out'];
    if ($stock <= ADMIN_LOW_STOCK) return ['key' => 'menipis', 'label' => 'Menipis', 'class' => 'low'];
    return ['key' => 'tersedia', 'label' => 'Tersedia', 'class' => 'ok'];
}

function adminPromoPrice(float $price, float $percent): float
{
    if ($percent <= 0) return $price;
    return round($price * (100 - min($percent, ADMIN_MAX_PROMO)) / 100, 2);
}

function adminPromoActive(array $row): bool
{
    return (int)($row['promo_aktif'] ?? 0) === 1 && (float)($row['promo_persen'] ?? 0) > 0;
}

/** Status promo untuk admin: nonaktif | terjadwal (belum mulai) | berlaku | berakhir. Tanggal NULL = tanpa batas. */
function adminPromoState(array $row): string
{
    if (!adminPromoActive($row)) return 'nonaktif';
    $now = shopNowString();
    $from = $row['promo_mulai'] ?? null; $to = $row['promo_berakhir'] ?? null;
    if ($from !== null && $from !== '' && (string)$from > $now) return 'terjadwal';
    if ($to !== null && $to !== '' && (string)$to < $now) return 'berakhir';
    return 'berlaku';
}

function adminPromoStateLabel(string $state): string
{
    return ['berlaku' => 'Berlaku', 'terjadwal' => 'Terjadwal', 'berakhir' => 'Berakhir', 'nonaktif' => 'Tidak Aktif'][$state] ?? 'Tidak Aktif';
}

/** "2026-10-24 08:00:00" -> "24 Okt 2026 08.00 WIB" (kosong bila NULL). */
function adminPromoDateText($dt): string
{
    return shopPromoDateText($dt);
}

/** Batalkan promo satu produk (harga asli tidak disentuh). Tanggal & syarat ikut dikosongkan bila kolomnya ada. */
function adminCancelPromo(PDO $pdo, int $id): void
{
    $extra = '';
    if (shopColumnExists($pdo, 'products', 'promo_mulai') && shopColumnExists($pdo, 'products', 'promo_berakhir') && shopColumnExists($pdo, 'products', 'promo_syarat')) {
        $extra = ', promo_mulai = NULL, promo_berakhir = NULL, promo_syarat = NULL';
    }
    $pdo->prepare('UPDATE products SET promo_aktif = 0, promo_persen = 0, promo_harga = NULL' . $extra . ' WHERE id = ?')->execute([$id]);
}

function adminPercentText($value): string
{
    return rtrim(rtrim(number_format((float)$value, 2, '.', ''), '0'), '.');
}

/* ------------------------------------------------------------------ */
/* Pesanan                                                              */
/* ------------------------------------------------------------------ */

function adminOrderStatusClass(string $status): string
{
    return match ($status) {
        'Menunggu' => 'pending', 'Dikonfirmasi' => 'processing', 'Diproses' => 'processing', 'Siap Diantar' => 'ready', 'Dikirim' => 'shipped',
        'Selesai' => 'completed', 'Dibatalkan' => 'cancelled', 'Gagal Diproses' => 'cancelled', default => 'pending',
    };
}

/** Status berikutnya pada alur normal (null bila sudah akhir). */
function adminNextOrderStatus(string $current, string $tipe = 'delivery'): ?string
{
    $flow = array_values(array_filter(ADMIN_ORDER_FLOW, fn($x) => !($tipe === 'pickup' && $x === 'Dikirim')));
    $i = array_search($current, $flow, true);
    return ($i === false || $i >= count($flow) - 1) ? null : $flow[$i + 1];
}

/** Apakah perpindahan status dianggap "mundur" dan butuh konfirmasi. */
function adminIsRevert(string $from, string $to): bool
{
    if ($from === $to) return false;
    if (in_array($from, ADMIN_ORDER_FINAL, true)) return true; // status akhir
    $a = array_search($from, ADMIN_ORDER_FLOW, true);
    $b = array_search($to, ADMIN_ORDER_FLOW, true);
    return $a !== false && $b !== false && $b < $a;
}

/**
 * Ubah status pesanan di database. Perubahan mundur wajib $confirmRevert = true.
 * @return string pesan sukses
 */
function adminUpdateOrderStatus(PDO $pdo, int $orderId, string $newStatus, bool $confirmRevert, string $reason = '', string $by = 'admin'): string
{
    if ($orderId <= 0 || !in_array($newStatus, ADMIN_ORDER_STATUSES, true)) throw new RuntimeException('Pesanan atau status tidak valid.');
    $pdo->beginTransaction();
    try {
        $pk = adminOrderPk($pdo);
        $stmt = $pdo->prepare("SELECT status FROM orders WHERE `$pk` = ? FOR UPDATE");
        $stmt->execute([$orderId]);
        $raw = $stmt->fetchColumn();
        if ($raw === false) throw new RuntimeException('Pesanan tidak ditemukan.');
        $current = match ((string)$raw) { 'Menunggu Konfirmasi' => 'Menunggu', 'Dibayar', 'Dikemas' => 'Diproses', default => (string)$raw };
        if ($current === $newStatus) { $pdo->commit(); return 'Status pesanan tidak berubah.'; }
        // Status final tidak dapat dibuka kembali: mencegah pengembalian stok berulang.
        if (in_array($current, ADMIN_ORDER_FINAL, true)) throw new RuntimeException('Status akhir tidak dapat diubah kembali.');
        $reason = trim($reason);
        if (in_array($newStatus, ADMIN_ORDER_VOID, true) && mb_strlen($reason) < 3) throw new RuntimeException('Alasan pembatalan / kegagalan wajib diisi (minimal 3 karakter).');
        $tipeQ = $pdo->prepare("SELECT tipe_pesanan FROM orders WHERE `$pk` = ?"); $tipeQ->execute([$orderId]);
        if ($newStatus === 'Dikirim' && (string)$tipeQ->fetchColumn() === 'pickup') throw new RuntimeException('Pesanan pickup tidak memakai status "Dikirim". Gunakan "Siap Diambil" lalu "Selesai" (sudah diambil).');
        if ($newStatus === 'Selesai') {   // COD tidak dianggap lunas sampai admin mengonfirmasi uangnya diterima
            $pq = $pdo->prepare("SELECT metode, status FROM payments WHERE order_id = ? AND is_void = 0 ORDER BY id DESC LIMIT 1"); $pq->execute([$orderId]); $pr = $pq->fetch();
            if ($pr && $pr['status'] !== 'Lunas') throw new RuntimeException('Pembayaran ' . $pr['metode'] . ' belum dikonfirmasi diterima. Klik "Konfirmasi Pembayaran Diterima" terlebih dahulu, baru selesaikan pesanan.');
        }
        if (adminIsRevert($current, $newStatus) && !$confirmRevert) throw new RuntimeException('Perubahan status mundur membutuhkan konfirmasi.');
        if (function_exists('payAssertOrderCanProceed')) payAssertOrderCanProceed($pdo, $orderId, $newStatus); // pesanan non-COD wajib Lunas sebelum diproses
        $restored = false;
        if (in_array($newStatus, ADMIN_ORDER_VOID, true)) {
            // Stok dikembalikan tepat sekali (dijaga orders.stok_dikurangi) dan dicatat di stock_movements.
            $restored = erpOrderStockRestore($pdo, $orderId, 'Pesanan dibatalkan');
        }
        $pdo->prepare("UPDATE orders SET status = ?, updated_at = NOW(), completed_at = IF(? = 'Selesai', NOW(), completed_at), cancelled_at = IF(? IN ('Dibatalkan','Gagal Diproses'), NOW(), cancelled_at) WHERE `$pk` = ?")->execute([$newStatus, $newStatus, $newStatus, $orderId]);
        if (in_array($newStatus, ADMIN_ORDER_VOID, true)) $pdo->prepare('UPDATE orders SET cancel_reason = ?, cancel_by = ? WHERE id_order = ?')->execute([mb_substr($reason, 0, 255), mb_substr($by, 0, 20), $orderId]);
        $histNote = $reason !== '' ? $reason : ($confirmRevert ? 'Dikonfirmasi admin' : '');
        erpOrderLog($pdo, $orderId, $current, $newStatus, erpActor(), $histNote);
        if (in_array($newStatus, ADMIN_ORDER_VOID, true)) {
            if (function_exists('payAutoFailOnCancel')) payAutoFailOnCancel($pdo, $orderId);
            else $pdo->prepare("UPDATE payments SET status='Gagal' WHERE order_id = ? AND status='Menunggu'")->execute([$orderId]);
        }
        // Voucher yang dipakai pesanan ini dikembalikan (kuota & batas per pengguna) tepat sekali, di transaksi yang sama.
        if (in_array($newStatus, ADMIN_ORDER_VOID, true) && function_exists('voucherRelease')) voucherRelease($pdo, $orderId);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
    erpSyncShipmentWithOrder($pdo, $orderId, $newStatus);
    if (function_exists('adminLog')) adminLog($pdo, 'pesanan', 'ubah_status', "order #$orderId: $current -> $newStatus");
    if (function_exists('shopOrderStatusNotify')) {
        try { shopOrderStatusNotify($pdo, $orderId, $newStatus); } catch (Throwable $e) { error_log('Notifikasi status: '.$e->getMessage()); }
    }
    if (in_array($newStatus, ADMIN_ORDER_VOID, true)) {
        $paid = $pdo->prepare("SELECT COUNT(*) FROM payments WHERE order_id = ? AND status = 'Lunas' AND is_void = 0");
        $paid->execute([$orderId]);
        return 'Pesanan dibatalkan dan stok dikembalikan sekali.' . ((int)$paid->fetchColumn() > 0 ? ' PERHATIAN: pembayaran sudah Lunas — pengembalian dana perlu ditindaklanjuti secara manual.' : '');
    }
    return 'Status pesanan berhasil diperbarui.';
}

/** Aksi tombol: 'next' = maju satu langkah alur, 'cancel' = batalkan (hanya bila belum Selesai/Dibatalkan). */
function adminOrderAction(PDO $pdo, int $orderId, string $action, string $reason = ''): string
{
    $st = $pdo->prepare('SELECT status, tipe_pesanan FROM orders WHERE id_order = ?');
    $st->execute([$orderId]);
    $row = $st->fetch();
    if (!$row) throw new RuntimeException('Pesanan tidak ditemukan.');
    $cur = $row['status'] === 'Menunggu Konfirmasi' ? 'Menunggu' : $row['status'];
    if ($action === 'next') {
        $to = adminNextOrderStatus((string)$cur, (string)$row['tipe_pesanan']);
        if ($to === null) throw new RuntimeException('Pesanan ini sudah ' . ($cur === 'Selesai' ? 'selesai' : 'berada di status akhir') . '.');
        return adminUpdateOrderStatus($pdo, $orderId, $to, false);
    }
    if ($action === 'cancel') {
        if (in_array($cur, ADMIN_ORDER_FINAL, true)) throw new RuntimeException('Pesanan berstatus ' . $cur . ' tidak bisa dibatalkan.');
        return adminUpdateOrderStatus($pdo, $orderId, 'Dibatalkan', true, $reason);
    }
    if ($action === 'fail') {
        if (in_array($cur, ADMIN_ORDER_FINAL, true)) throw new RuntimeException('Pesanan berstatus ' . $cur . ' tidak bisa diubah.');
        return adminUpdateOrderStatus($pdo, $orderId, 'Gagal Diproses', true, $reason);
    }
    throw new RuntimeException('Aksi tidak dikenal.');
}

/** Label tombol "next" sesuai status saat ini. */
function adminNextButtonLabel(string $current): ?string
{
    return match ($current) { 'Menunggu' => 'Konfirmasi', 'Dikonfirmasi' => 'Proses', 'Diproses' => 'Siapkan', 'Siap Diantar' => 'Lanjut', 'Dikirim' => 'Selesaikan', default => null };
}

/* ------------------------------------------------------------------ */
/* Pembayaran & Testimoni                                               */
/* ------------------------------------------------------------------ */

const ADMIN_PAYMENT_STATUSES = ['Menunggu', 'Lunas', 'Gagal'];
const ADMIN_PAYMENT_METHODS  = ['Transfer Bank', 'QRIS', 'E-Wallet', 'COD'];
const ADMIN_TESTI_STATUSES   = ['Menunggu', 'Tampil', 'Disembunyikan'];

function adminPaymentStatusClass(string $s): string
{
    return match ($s) { 'Lunas' => 'completed', 'Gagal' => 'cancelled', default => 'pending' };
}

/** Ubah status pembayaran; Lunas pada pesanan "Menunggu" otomatis memajukan pesanan ke "Diproses". */
function adminUpdatePaymentStatus(PDO $pdo, int $id, string $status): string
{
    if (!in_array($status, ADMIN_PAYMENT_STATUSES, true)) throw new RuntimeException('Status pembayaran tidak valid.');
    $pdo->beginTransaction();
    try {
        $st = $pdo->prepare('SELECT order_id, status FROM payments WHERE id = ? FOR UPDATE'); $st->execute([$id]);
        $p = $st->fetch();
        if (!$p) throw new RuntimeException('Pembayaran tidak ditemukan.');
        if ($p['status'] === $status) { $pdo->commit(); return 'Status pembayaran tidak berubah.'; }
        $adm = isset($_SESSION['admin_id']) ? (int)$_SESSION['admin_id'] : null;
        $pdo->prepare('UPDATE payments SET status = ?, paid_at = ?, verified_by = ?, verified_at = NOW() WHERE id = ?')
            ->execute([$status, $status === 'Lunas' ? date('Y-m-d H:i:s') : null, $adm, $id]);
        erpPaymentLog($pdo, $id, $p['order_id'] ? (int)$p['order_id'] : null, (string)$p['status'], $status, 'Verifikasi admin');
        if ($status === 'Lunas' && $p['order_id']) {
            $o = $pdo->prepare("SELECT status FROM orders WHERE id_order = ? FOR UPDATE"); $o->execute([(int)$p['order_id']]);
            if (in_array($o->fetchColumn(), ['Menunggu', 'Menunggu Konfirmasi'], true)) {
                $pdo->prepare("UPDATE orders SET status='Diproses', updated_at = NOW() WHERE id_order = ?")->execute([(int)$p['order_id']]);
                erpOrderLog($pdo, (int)$p['order_id'], 'Menunggu', 'Diproses', null, 'Pembayaran diverifikasi lunas');
                $moveShip = true;
            }
        }
        $pdo->commit();
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw ($e instanceof RuntimeException ? $e : new RuntimeException('Gagal memperbarui pembayaran.')); }
    if (!empty($moveShip)) erpSyncShipmentWithOrder($pdo, (int)$p['order_id'], 'Diproses');
    adminLog($pdo, 'pembayaran', 'ubah_status', "payment #$id: {$p['status']} -> $status");
    if (!empty($p['order_id']) && function_exists('shopPaymentStatusNotify')) shopPaymentStatusNotify($pdo, (int)$p['order_id'], $status);
    return $status === 'Lunas' ? 'Pembayaran diverifikasi dan dinyatakan lunas.' : 'Status pembayaran berhasil diperbarui.';
}

/* ------------------------------------------------------------------ */
/* Kapasitas & pembersihan data pembayaran                              */
/* ------------------------------------------------------------------ */

function adminSetting(PDO $pdo, string $key, ?string $default = null): ?string
{
    $st = $pdo->prepare('SELECT v FROM app_settings WHERE k = ?'); $st->execute([$key]);
    $v = $st->fetchColumn();
    return $v === false ? $default : (string)$v;
}

function adminSetSetting(PDO $pdo, string $key, string $value): void
{
    $pdo->prepare('INSERT INTO app_settings (k,v) VALUES (?,?) ON DUPLICATE KEY UPDATE v = VALUES(v)')->execute([$key, $value]);
}

/** @return array{limit:int,keep:int,auto:bool,last:string} */
function adminPaymentSettings(PDO $pdo): array
{
    $limit = max(10, (int)adminSetting($pdo, 'pay_limit', '1000'));
    $keep  = (int)adminSetting($pdo, 'pay_keep', '200');
    if ($keep < 0 || $keep >= $limit) $keep = max(0, (int)floor($limit / 5));
    return ['limit' => $limit, 'keep' => $keep, 'auto' => false, 'last' => (string)adminSetting($pdo, 'pay_last_clean', '')];
}

/** Berapa data yang BISA dihapus agar total <= $keep (hanya Lunas/Gagal; Menunggu tidak pernah dihapus). */
function adminPaymentPurgeable(PDO $pdo, int $keep): int
{
    $total = (int)$pdo->query('SELECT COUNT(*) FROM payments')->fetchColumn();
    $final = (int)$pdo->query("SELECT COUNT(*) FROM payments WHERE status IN ('Lunas','Gagal')")->fetchColumn();
    return max(0, min($total - max(0, $keep), $final));
}

/** Hapus data selesai TERLAMA sampai total <= $keep. Mengembalikan jumlah terhapus. */
function adminPurgePayments(PDO $pdo, int $keep, string $mode = 'manual'): int
{
    $n = adminPaymentPurgeable($pdo, $keep);
    if ($n <= 0) return 0;
    $deleted = $pdo->exec("DELETE FROM payments WHERE status IN ('Lunas','Gagal') ORDER BY created_at ASC, id ASC LIMIT " . (int)$n);
    adminSetSetting($pdo, 'pay_last_clean', date('d M Y H:i') . ' · ' . (int)$deleted . ' data · ' . $mode);
    return (int)$deleted;
}

/** Hapus SEMUA data selesai (Lunas/Gagal). */
function adminPurgeAllFinalPayments(PDO $pdo): int
{
    $deleted = (int)$pdo->exec("DELETE FROM payments WHERE status IN ('Lunas','Gagal')");
    if ($deleted > 0) adminSetSetting($pdo, 'pay_last_clean', date('d M Y H:i') . ' · ' . $deleted . ' data · manual (semua selesai)');
    return $deleted;
}

/** Mode otomatis: bila total data mencapai batas, hapus data selesai terlama sampai tersisa $keep. */
function adminAutoCleanPayments(PDO $pdo): int
{
    $s = adminPaymentSettings($pdo);
    if (!$s['auto']) return 0;
    if ((int)$pdo->query('SELECT COUNT(*) FROM payments')->fetchColumn() < $s['limit']) return 0;
    return adminPurgePayments($pdo, $s['keep'], 'otomatis');
}


/**
 * Sinkronkan promo produk (diatur admin di products.promo_*) ke tabel `promotions`, yang dipakai halaman pelanggan
 * (katalog, beranda, checkout) dengan jendela tanggal. Baris yang dikelola otomatis ditandai deskripsi "[produk]";
 * promo yang dibuat manual di tabel promotions tidak disentuh.
 */
function adminSyncPromotions(PDO $pdo): void
{
    try {
        $pdo->beginTransaction();
        $pdo->exec("DELETE FROM promotions WHERE deskripsi LIKE '[produk]%'");
        $rows = $pdo->query("SELECT id, nama, promo_persen, promo_mulai, promo_berakhir FROM products
            WHERE promo_aktif = 1 AND COALESCE(promo_draft,0) = 0 AND promo_persen > 0 AND deleted_at IS NULL
              AND (promo_berakhir IS NULL OR promo_berakhir >= NOW())")->fetchAll();
        $ins = $pdo->prepare('INSERT INTO promotions (product_id, nama_promosi, deskripsi, diskon_persen, status, tanggal_mulai, tanggal_selesai) VALUES (?,?,?,?,1,?,?)');
        foreach ($rows as $r) {
            $ins->execute([(int)$r['id'], 'Promo ' . mb_substr((string)$r['nama'], 0, 120), '[produk] dikelola dari Admin > Produk',
                (float)$r['promo_persen'], $r['promo_mulai'] ? date('Y-m-d', strtotime($r['promo_mulai'])) : '2000-01-01',
                $r['promo_berakhir'] ? date('Y-m-d', strtotime($r['promo_berakhir'])) : '2099-12-31']);
        }
        $pdo->commit();
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); error_log('adminSyncPromotions: ' . $e->getMessage()); }
}


/* ---------- Cakupan data DEMO vs NYATA pada admin ---------- */
/** 'semua' | 'real' | 'demo'. Default: development => semua, production => real. Dapat diganti lewat ?data= (disimpan di session). */
function adminDataScope(): string
{
    if (isset($_GET['data']) && in_array($_GET['data'], ['semua', 'real', 'demo'], true)) $_SESSION['admin_scope'] = $_GET['data'];
    $sc = $_SESSION['admin_scope'] ?? (defined('DP_ENV') && DP_ENV === 'production' ? 'real' : 'semua');
    if (defined('DP_ENV') && DP_ENV === 'production' && $sc !== 'real') $sc = 'real';   // produksi: data demo tidak pernah ikut laporan
    return $sc;
}
function adminScopeSql(string $alias = 'o'): string
{
    $col = $alias === '' ? 'is_demo' : "$alias.is_demo";
    return match (adminDataScope()) { 'real' => " AND $col = 0", 'demo' => " AND $col = 1", default => '' };
}

/* ------------------------------------------------------------------ */
/* Aksi pesanan tambahan: konfirmasi COD diterima & penetapan ongkir    */
/* ------------------------------------------------------------------ */

/**
 * Admin mengonfirmasi uang COD SUDAH DITERIMA. Hanya saat pesanan siap diambil/diantar atau sedang dikirim
 * (saat barang diserahkan), dan nominal harus sama dengan total pesanan. Tercatat di riwayat pembayaran & status.
 */
function adminConfirmCodPaid(PDO $pdo, int $orderId): string
{
    $o = $pdo->prepare('SELECT status, total_bayar, tipe_pesanan, ongkir_dikonfirmasi FROM orders WHERE id_order = ?'); $o->execute([$orderId]); $o = $o->fetch();
    if (!$o) throw new RuntimeException('Pesanan tidak ditemukan.');
    if (in_array($o['status'], ADMIN_ORDER_VOID, true)) throw new RuntimeException('Pesanan sudah dibatalkan/gagal; pembayaran tidak dapat dikonfirmasi.');
    if (!in_array($o['status'], ['Siap Diantar', 'Dikirim', 'Selesai'], true)) throw new RuntimeException('Konfirmasi pembayaran COD dilakukan saat barang diserahkan: ubah status ke ' . ($o['tipe_pesanan'] === 'pickup' ? '"Siap Diambil"' : '"Siap Dikirim"/"Sedang Dikirim"') . ' terlebih dahulu.');
    if ((int)$o['ongkir_dikonfirmasi'] === 0 && $o['tipe_pesanan'] !== 'pickup') throw new RuntimeException('Tetapkan ongkos kirim terlebih dahulu sebelum menerima pembayaran.');
    $p = $pdo->prepare("SELECT id, jumlah, status FROM payments WHERE order_id = ? AND is_void = 0 AND metode = 'COD' ORDER BY id DESC LIMIT 1"); $p->execute([$orderId]); $p = $p->fetch();
    if (!$p) throw new RuntimeException('Data pembayaran COD tidak ditemukan.');
    if ($p['status'] === 'Lunas') return 'Pembayaran COD sudah tercatat lunas.';
    $pdo->beginTransaction();
    try {
        [$msg, ] = payChangeStatus($pdo, (int)$p['id'], 'Lunas', ['jumlah_dibayar' => (float)$p['jumlah'], 'catatan' => 'COD diterima toko ' . ($o['tipe_pesanan'] === 'pickup' ? 'saat pengambilan' : 'saat barang diterima')]);
        erpOrderLog($pdo, $orderId, $o['status'], $o['status'], erpActor(), 'Pembayaran COD diterima (' . formatRupiah($p['jumlah']) . ')');
        $pdo->commit();
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
    if (function_exists('adminLog')) adminLog($pdo, 'pesanan', 'cod_diterima', "order #$orderId COD diterima");
    return 'Pembayaran COD dicatat sudah diterima (Lunas).';
}

/** Tetapkan ongkos kirim manual untuk pesanan delivery yang ongkirnya "dikonfirmasi toko". Total & tagihan COD diperbarui. */
function adminSetOngkir(PDO $pdo, int $orderId, float $ongkir): string
{
    if ($ongkir < 0 || $ongkir > 10000000) throw new RuntimeException('Nominal ongkir tidak valid.');
    $pdo->beginTransaction();
    try {
        $s = $pdo->prepare('SELECT * FROM orders WHERE id_order = ? FOR UPDATE'); $s->execute([$orderId]); $o = $s->fetch();
        if (!$o) throw new RuntimeException('Pesanan tidak ditemukan.');
        if ($o['tipe_pesanan'] === 'pickup') throw new RuntimeException('Pesanan pickup tidak memakai ongkir.');
        if (in_array($o['status'], ADMIN_ORDER_FINAL, true)) throw new RuntimeException('Pesanan sudah berstatus akhir.');
        $p = $pdo->prepare('SELECT id, status FROM payments WHERE order_id = ? AND is_void = 0 ORDER BY id DESC LIMIT 1 FOR UPDATE'); $p->execute([$orderId]); $p = $p->fetch();
        if ($p && $p['status'] === 'Lunas') throw new RuntimeException('Pembayaran sudah lunas; ongkir tidak dapat diubah.');
        $total = max(0.0, (float)$o['subtotal_produk'] - (float)$o['voucher_discount'] - (float)$o['loyalty_discount'] + $ongkir);
        $pdo->prepare('UPDATE orders SET ongkir = ?, total_bayar = ?, ongkir_dikonfirmasi = 1, updated_at = NOW() WHERE id_order = ?')->execute([$ongkir, $total, $orderId]);
        if ($p) $pdo->prepare('UPDATE payments SET jumlah = ? WHERE id = ?')->execute([$total, $p['id']]);
        erpOrderLog($pdo, $orderId, $o['status'], $o['status'], erpActor(), 'Ongkir ditetapkan ' . formatRupiah($ongkir) . '; total menjadi ' . formatRupiah($total));
        $pdo->commit();
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
    if (function_exists('shopNotify') && (int)$o['id_user'] > 0) {
        try { shopNotify($pdo, (int)$o['id_user'], $orderId, 'ongkir', 'Ongkos kirim dikonfirmasi', 'Ongkir pesanan ' . $o['kode_pesanan'] . ' ditetapkan ' . formatRupiah($ongkir) . '. Total pembayaran: ' . formatRupiah($total) . '.', 'user/pesanan_detail.php?id=' . $orderId); } catch (Throwable $e) { error_log($e->getMessage()); }
    }
    return 'Ongkir ditetapkan. Total pesanan: ' . formatRupiah($total) . '.';
}
