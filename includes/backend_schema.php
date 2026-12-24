<?php
/**
 * Jaring pengaman skema untuk Backend Update (pembayaran, refund, pengeluaran, retur).
 * Sumber utama skema tetap migrations/20261112_backend_update.sql — fungsi ini menjalankan perubahan YANG SAMA
 * secara idempoten (hanya menambah tabel/kolom/indeks yang belum ada; tidak pernah DROP/DELETE) supaya instalasi
 * yang lupa menjalankan migration tidak error. Dipanggil dari adminEnsureDatabase() sekali per sesi admin.
 */

function backendAddIndex(PDO $pdo, string $table, string $name, string $cols, bool $unique = false): void
{
    if (!shopTableExists($pdo, $table)) return;
    $st = $pdo->prepare('SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = ? AND index_name = ?');
    $st->execute([$table, $name]);
    if ((int)$st->fetchColumn() > 0) return;
    $pdo->exec('ALTER TABLE `' . $table . '` ADD ' . ($unique ? 'UNIQUE ' : '') . 'KEY `' . $name . '` (' . $cols . ')');
}

/** Apakah migration Backend Update sudah terpasang (dipakai untuk menampilkan peringatan, bukan untuk memblokir). */
function backendSchemaReady(PDO $pdo): bool
{
    return shopTableExists($pdo, 'payment_methods') && shopTableExists($pdo, 'refund_history')
        && isset(shopCols($pdo, 'refunds')['status']);   // shopCols tidak di-cache: aman dipanggil setelah ALTER
}

function backendEnsureSchema(PDO $pdo): void
{
    $tail = ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
    $tables = [
        'payment_methods' => 'CREATE TABLE IF NOT EXISTS `payment_methods` (
            `id` INT(11) NOT NULL AUTO_INCREMENT, `kode` VARCHAR(30) NOT NULL, `label` VARCHAR(100) NOT NULL,
            `jenis` VARCHAR(20) NOT NULL DEFAULT \'Transfer Bank\', `nama_akun` VARCHAR(100) NULL DEFAULT NULL, `nomor_akun` VARCHAR(60) NULL DEFAULT NULL,
            `instruksi` VARCHAR(500) NOT NULL DEFAULT \'\', `icon` VARCHAR(40) NOT NULL DEFAULT \'bi-bank\', `aktif` TINYINT(1) NOT NULL DEFAULT 1,
            `urutan` INT(11) NOT NULL DEFAULT 0, `is_system` TINYINT(1) NOT NULL DEFAULT 0, `created_by` INT(11) NULL DEFAULT NULL,
            `updated_by` INT(11) NULL DEFAULT NULL, `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, `updated_at` DATETIME NULL DEFAULT NULL,
            PRIMARY KEY (`id`), UNIQUE KEY `uq_pm_kode` (`kode`), KEY `idx_pm_aktif` (`aktif`,`urutan`)) ' . $tail,
        'refund_history' => 'CREATE TABLE IF NOT EXISTS `refund_history` (
            `id` INT(11) NOT NULL AUTO_INCREMENT, `refund_id` INT(11) NOT NULL, `status_lama` VARCHAR(12) NULL DEFAULT NULL,
            `status_baru` VARCHAR(12) NOT NULL, `oleh` VARCHAR(60) NULL DEFAULT NULL, `admin_id` INT(11) NULL DEFAULT NULL,
            `catatan` VARCHAR(500) NULL DEFAULT NULL, `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`), KEY `idx_rfh_refund` (`refund_id`,`id`)) ' . $tail,
        'expense_history' => 'CREATE TABLE IF NOT EXISTS `expense_history` (
            `id` INT(11) NOT NULL AUTO_INCREMENT, `expense_id` INT(11) NOT NULL, `aksi` VARCHAR(12) NOT NULL, `sebelum` TEXT NULL, `sesudah` TEXT NULL,
            `admin_id` INT(11) NULL DEFAULT NULL, `oleh` VARCHAR(60) NULL DEFAULT NULL, `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`), KEY `idx_exh_expense` (`expense_id`,`id`)) ' . $tail,
    ];
    foreach ($tables as $sql) $pdo->exec($sql);

    $cols = [
        ['payments', 'jumlah_dibayar', 'DECIMAL(12,2) NULL DEFAULT NULL'],
        ['payments', 'referensi', 'VARCHAR(80) NULL DEFAULT NULL'],
        ['payments', 'metode_kode', 'VARCHAR(30) NULL DEFAULT NULL'],
        ['payment_history', 'admin_id', 'INT(11) NULL DEFAULT NULL'],
        ['payment_history', 'ip', 'VARCHAR(45) NULL DEFAULT NULL'],
        ['payment_history', 'aksi', 'VARCHAR(30) NULL DEFAULT NULL'],
        ['payment_history', 'jumlah_dibayar', 'DECIMAL(12,2) NULL DEFAULT NULL'],
        ['refunds', 'kode_refund', 'VARCHAR(24) NULL DEFAULT NULL'],
        ['refunds', 'status', "VARCHAR(12) NOT NULL DEFAULT 'Menunggu'"],
        ['refunds', 'sumber', "VARCHAR(12) NOT NULL DEFAULT 'retur'"],
        ['refunds', 'alasan', 'VARCHAR(255) NULL DEFAULT NULL'],
        ['refunds', 'diajukan_at', 'DATETIME NULL DEFAULT NULL'],
        ['refunds', 'disetujui_at', 'DATETIME NULL DEFAULT NULL'],
        ['refunds', 'disetujui_oleh', 'INT(11) NULL DEFAULT NULL'],
        ['refunds', 'diproses_at', 'DATETIME NULL DEFAULT NULL'],
        ['refunds', 'diproses_oleh', 'INT(11) NULL DEFAULT NULL'],
        ['refunds', 'selesai_at', 'DATETIME NULL DEFAULT NULL'],
        ['refunds', 'referensi', 'VARCHAR(80) NULL DEFAULT NULL'],
        ['refunds', 'updated_at', 'DATETIME NULL DEFAULT NULL'],
        ['returns', 'kondisi_barang', "VARCHAR(24) NOT NULL DEFAULT 'Belum Diperiksa'"],
        ['returns', 'diverifikasi_at', 'DATETIME NULL DEFAULT NULL'],
        ['returns', 'diverifikasi_oleh', 'INT(11) NULL DEFAULT NULL'],
        ['return_items', 'product_pengganti_id', 'INT(11) NULL DEFAULT NULL'],
        ['return_items', 'restocked', 'TINYINT(1) NOT NULL DEFAULT 0'],
        ['return_items', 'pengganti_dikeluarkan', 'TINYINT(1) NOT NULL DEFAULT 0'],
        ['expenses', 'bukti', 'VARCHAR(120) NULL DEFAULT NULL'],
        ['expenses', 'updated_by', 'INT(11) NULL DEFAULT NULL'],
        ['expenses', 'updated_at', 'DATETIME NULL DEFAULT NULL'],
        ['expenses', 'void_at', 'DATETIME NULL DEFAULT NULL'],
        ['expenses', 'void_by', 'INT(11) NULL DEFAULT NULL'],
    ];
    foreach ($cols as [$t, $c, $def]) shopAddColumn($pdo, $t, $c, $def);

    // Refund lama (sebelum kolom status ada) sudah benar-benar dicatat selesai -> Berhasil. Hanya dijalankan saat kolom baru dibuat.
    try { $pdo->exec('ALTER TABLE `refunds` MODIFY `return_id` INT(11) NULL DEFAULT NULL'); } catch (Throwable $e) { error_log('refunds.return_id: ' . $e->getMessage()); }
    if (isset(shopCols($pdo, 'refunds')['diajukan_at'])) {
        try {
            $pdo->exec("UPDATE `refunds` SET `status`='Berhasil', `diajukan_at`=`created_at`, `disetujui_at`=`created_at`, `disetujui_oleh`=`admin_id`, `selesai_at`=`created_at`, `diproses_oleh`=`admin_id` WHERE `diajukan_at` IS NULL");
            $pdo->exec("UPDATE `refunds` SET `kode_refund` = CONCAT('RF', DATE_FORMAT(`created_at`,'%y%m%d'), LPAD(`id`,5,'0')) WHERE `kode_refund` IS NULL");
            $pdo->exec("UPDATE `returns` SET `refund_status`='Berhasil' WHERE `refund_status`='Dikembalikan'");
        } catch (Throwable $e) { error_log('backfill refunds: ' . $e->getMessage()); }
    }
    try {
        $pdo->exec("UPDATE `payments` SET `jumlah_dibayar` = `jumlah` WHERE `status` = 'Lunas' AND `jumlah_dibayar` IS NULL");
        $pdo->exec("UPDATE `payments` SET `paid_at` = COALESCE(`verified_at`, `created_at`) WHERE `status` = 'Lunas' AND `paid_at` IS NULL");
    } catch (Throwable $e) { error_log('backfill payments: ' . $e->getMessage()); }

    $pdo->exec("INSERT IGNORE INTO `payment_methods` (`kode`,`label`,`jenis`,`instruksi`,`icon`,`aktif`,`urutan`,`is_system`) VALUES
        ('cod','Bayar di Tempat (COD)','COD','Bayar tunai saat pesanan diterima. Pembayaran dicatat lunas setelah dikonfirmasi toko.','bi-cash-coin',1,1,1),
        ('qris','QRIS','QRIS','Scan barcode QRIS dengan e-wallet atau m-banking apa pun (OVO, DANA, GoPay, ShopeePay, LinkAja, BCA mobile, dll).','bi-qr-code-scan',1,2,1)");

    $idx = [
        ['payments', 'idx_payments_order', '`order_id`,`id`', false], ['payments', 'idx_payments_status', '`status`', false], ['payments', 'idx_payments_paid', '`paid_at`', false],
        ['payment_history', 'idx_ph_order', '`order_id`,`id`', false],
        ['refunds', 'uq_refunds_kode', '`kode_refund`', true], ['refunds', 'idx_refunds_status', '`status`,`selesai_at`', false], ['refunds', 'idx_refunds_payment', '`payment_id`', false],
        ['returns', 'idx_returns_user', '`user_id`', false],
        ['expenses', 'idx_expenses_kategori', '`kategori`,`tanggal`', false], ['expenses', 'idx_expenses_void', '`is_void`,`tanggal`', false],
        ['orders', 'idx_orders_status_created', '`status`,`created_at`', false],
        ['order_items', 'idx_oi_order', '`id_order`', false], ['order_items', 'idx_oi_produk', '`id_produk`', false],
        ['crm_leads', 'idx_leads_email', '`email`', false], ['crm_leads', 'idx_leads_telepon', '`telepon`', false],
        ['site_visits', 'idx_visits_date', '`visit_date`', false], ['stock_movements', 'idx_sm_created', '`created_at`', false],
    ];
    foreach ($idx as [$t, $n, $c, $u]) {
        try { backendAddIndex($pdo, $t, $n, $c, $u); } catch (Throwable $e) { error_log("index $n: " . $e->getMessage()); }
    }
}
