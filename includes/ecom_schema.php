<?php
/**
 * Skema tambahan alur e-commerce (keranjang tersimpan di database, alamat terstruktur, email pesanan,
 * jenis parfum pada varian, token anti-double-submit). Idempoten: hanya MENAMBAH (tidak ada DROP/DELETE).
 * Setara dengan migrations/20261218_ecommerce_final.sql; berfungsi sebagai jaring pengaman bila migration lupa dijalankan.
 * Hasil pemeriksaan ditandai di app_settings.ecom_schema_version sehingga DDL tidak berjalan di setiap request.
 */
require_once __DIR__ . '/schema_helpers.php';

const DP_ECOM_SCHEMA_VERSION = '2026121802';

const SQL_ANTAR = "INSERT INTO shipping_methods (kode, label, tipe, deskripsi, estimasi, biaya, icon, aktif, urutan, ongkir_konfirmasi)
    SELECT 'antar', 'Dikirim ke Alamat', 'delivery', 'Ongkos kirim dikonfirmasi oleh toko setelah pesanan diterima (belum ada integrasi kurir).', 'Dikonfirmasi toko', 0, 'bi-truck', 1, 1, 1
    WHERE NOT EXISTS (SELECT 1 FROM shipping_methods WHERE kode = 'antar')";

function ecomAddColumn(PDO $pdo, string $table, string $col, string $ddl): void
{
    $st = $pdo->prepare('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?');
    $st->execute([$table, $col]);
    if ((int)$st->fetchColumn() === 0) $pdo->exec("ALTER TABLE `$table` ADD COLUMN `$col` $ddl");
}

function ecomAddIndex(PDO $pdo, string $table, string $name, string $ddl): void
{
    $st = $pdo->prepare('SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ?');
    $st->execute([$table, $name]);
    if ((int)$st->fetchColumn() === 0) $pdo->exec("ALTER TABLE `$table` ADD $ddl");
}

function ecomSchemaEnsure(PDO $pdo): void
{
    static $done = false;
    if ($done) return;
    $done = true;
    try {
        $has = $pdo->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'app_settings'")->fetchColumn();
        if ((int)$has > 0) {
            $v = $pdo->prepare("SELECT v FROM app_settings WHERE k = 'ecom_schema_version' LIMIT 1");
            $v->execute();
            if ($v->fetchColumn() === DP_ECOM_SCHEMA_VERSION) return;
        }
        $t = ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';

        // 1) Keranjang belanja milik akun (satu keranjang aktif per pelanggan).
        $pdo->exec("CREATE TABLE IF NOT EXISTS carts (
            id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uq_cart_user (user_id),
            CONSTRAINT fk_cart_user FOREIGN KEY (user_id) REFERENCES `user`(id_user) ON DELETE CASCADE ON UPDATE CASCADE
        ){$t}");
        $pdo->exec("CREATE TABLE IF NOT EXISTS cart_items (
            id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
            cart_id INT NOT NULL,
            line_key VARCHAR(40) NOT NULL,
            product_id INT NOT NULL,
            variant_id INT NULL,
            qty INT NOT NULL DEFAULT 1,
            options_json TEXT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uq_cart_line (cart_id, line_key),
            KEY idx_ci_product (product_id),
            KEY idx_ci_variant (variant_id),
            CONSTRAINT fk_ci_cart FOREIGN KEY (cart_id) REFERENCES carts(id) ON DELETE CASCADE ON UPDATE CASCADE,
            CONSTRAINT fk_ci_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE ON UPDATE CASCADE,
            CONSTRAINT fk_ci_variant FOREIGN KEY (variant_id) REFERENCES product_variants(id) ON DELETE CASCADE ON UPDATE CASCADE,
            CONSTRAINT chk_ci_qty CHECK (qty >= 1)
        ){$t}");

        // 2) Jenis parfum pada varian (EDP / EDT / EDC / Attar) — hanya tampil bila diisi pada varian.
        ecomAddColumn($pdo, 'product_variants', 'concentration', 'VARCHAR(24) NULL AFTER concentration_tier');

        // 3) Alamat terstruktur pada buku alamat pelanggan.
        ecomAddColumn($pdo, 'user_addresses', 'provinsi',  'VARCHAR(80) NULL AFTER alamat');
        ecomAddColumn($pdo, 'user_addresses', 'kecamatan', 'VARCHAR(80) NULL AFTER kota');
        ecomAddColumn($pdo, 'user_addresses', 'kelurahan', 'VARCHAR(80) NULL AFTER kecamatan');
        ecomAddColumn($pdo, 'user_addresses', 'patokan',   'VARCHAR(160) NULL AFTER kode_pos');

        // 4) Snapshot kontak & alamat terstruktur pada pesanan + token anti double-submit.
        ecomAddColumn($pdo, 'orders', 'email_pemesan', 'VARCHAR(120) NULL AFTER no_hp');
        ecomAddColumn($pdo, 'orders', 'provinsi',  'VARCHAR(80) NULL');
        ecomAddColumn($pdo, 'orders', 'kota',      'VARCHAR(80) NULL');
        ecomAddColumn($pdo, 'orders', 'kecamatan', 'VARCHAR(80) NULL');
        ecomAddColumn($pdo, 'orders', 'kelurahan', 'VARCHAR(80) NULL');
        ecomAddColumn($pdo, 'orders', 'kode_pos',  'VARCHAR(10) NULL');
        ecomAddColumn($pdo, 'orders', 'patokan',   'VARCHAR(160) NULL');
        ecomAddColumn($pdo, 'orders', 'ongkir_dikonfirmasi', 'TINYINT(1) NOT NULL DEFAULT 1');
        ecomAddColumn($pdo, 'orders', 'checkout_token', 'VARCHAR(64) NULL');
        ecomAddIndex($pdo, 'orders', 'uq_orders_checkout_token', 'UNIQUE KEY uq_orders_checkout_token (checkout_token)');
        ecomAddColumn($pdo, 'orders', 'cancel_by', 'VARCHAR(20) NULL');

        // 4b) Metode pengiriman: penanda 'ongkir dikonfirmasi toko' + metode default tanpa tarif karangan.
        ecomAddColumn($pdo, 'shipping_methods', 'ongkir_konfirmasi', 'TINYINT(1) NOT NULL DEFAULT 0');
        $pdo->exec(SQL_ANTAR);

        // 5) Penanda versi.
        if ((int)$has > 0) {
            if (function_exists('hcSettingSet')) hcSettingSet($pdo, 'ecom_schema_version', DP_ECOM_SCHEMA_VERSION);
        }
    } catch (Throwable $e) {
        error_log('[Djakarta Parfum] ecomSchemaEnsure: ' . $e->getMessage());
    }
}
