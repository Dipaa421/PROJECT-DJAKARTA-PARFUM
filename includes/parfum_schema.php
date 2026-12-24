<?php
/**
 * Skema Djakarta Parfum — idempoten, dijalankan sekali per versi (ditandai di app_settings.parfum_schema_version).
 * Setara dengan migrations/20261215_djakarta_parfum_schema.sql. Tidak menghapus tabel/kolom lama dan tidak
 * mengubah data transaksi historis. Seed katalog TIDAK dijalankan di sini (lihat database/seed_djakarta_parfum.sql).
 */
require_once __DIR__ . '/schema_helpers.php';

const DP_SCHEMA_VERSION = '2026121602';

function dpSchemaEnsure(PDO $pdo): void
{
    static $done = false;
    if ($done) return;
    $done = true;
    try {
        if (shopTableExists($pdo, 'app_settings')) {
            $v = $pdo->prepare("SELECT v FROM app_settings WHERE k = 'parfum_schema_version' LIMIT 1");
            $v->execute();
            if ($v->fetchColumn() === DP_SCHEMA_VERSION) return;
        }
        $t = ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';

        // Master brand, keluarga aroma, koleksi khusus.
        $pdo->exec("CREATE TABLE IF NOT EXISTS brands (
            id INT NOT NULL AUTO_INCREMENT PRIMARY KEY, nama VARCHAR(100) NOT NULL, slug VARCHAR(100) NOT NULL,
            logo VARCHAR(255) NULL, deskripsi TEXT NULL, is_active TINYINT(1) NOT NULL DEFAULT 1, urutan INT NOT NULL DEFAULT 0,
            UNIQUE KEY uq_brand_slug (slug)){$t}");
        $pdo->exec("CREATE TABLE IF NOT EXISTS scent_families (
            id INT NOT NULL AUTO_INCREMENT PRIMARY KEY, nama VARCHAR(60) NOT NULL, slug VARCHAR(60) NOT NULL,
            is_active TINYINT(1) NOT NULL DEFAULT 1, urutan INT NOT NULL DEFAULT 0, UNIQUE KEY uq_scent_slug (slug)){$t}");
        $pdo->exec("CREATE TABLE IF NOT EXISTS collections (
            id INT NOT NULL AUTO_INCREMENT PRIMARY KEY, nama VARCHAR(60) NOT NULL, slug VARCHAR(60) NOT NULL,
            deskripsi VARCHAR(255) NULL, is_active TINYINT(1) NOT NULL DEFAULT 1, urutan INT NOT NULL DEFAULT 0,
            UNIQUE KEY uq_collection_slug (slug)){$t}");

        // Kolom baru pada produk & kategori.
        foreach ([
            ['brand_id', 'INT NULL'], ['format_jual', "VARCHAR(10) NOT NULL DEFAULT 'botol'"], ['concentration', 'VARCHAR(24) NULL'],
            ['notes_aroma', 'TEXT NULL'], ['tester_tersedia', 'TINYINT(1) NOT NULL DEFAULT 0'],
            ['is_best_seller', 'TINYINT(1) NOT NULL DEFAULT 0'], ['is_new_arrival', 'TINYINT(1) NOT NULL DEFAULT 0'],
            ['is_recommended', 'TINYINT(1) NOT NULL DEFAULT 0'], ['catatan_internal', 'TEXT NULL'],
        ] as [$c, $d]) shopAddColumn($pdo, 'products', $c, $d);
        shopAddColumn($pdo, 'categories', 'slug', 'VARCHAR(60) NULL');
        shopAddColumn($pdo, 'categories', 'deskripsi', 'VARCHAR(255) NULL');

        // Relasi banyak-ke-banyak (tanpa menggandakan produk).
        $pdo->exec("CREATE TABLE IF NOT EXISTS product_audiences (
            product_id INT NOT NULL, audience VARCHAR(10) NOT NULL, PRIMARY KEY (product_id, audience)){$t}");
        $pdo->exec("CREATE TABLE IF NOT EXISTS product_scents (
            product_id INT NOT NULL, scent_id INT NOT NULL, PRIMARY KEY (product_id, scent_id), KEY idx_ps_scent (scent_id)){$t}");
        $pdo->exec("CREATE TABLE IF NOT EXISTS product_collections (
            product_id INT NOT NULL, collection_id INT NOT NULL, PRIMARY KEY (product_id, collection_id), KEY idx_pc_col (collection_id)){$t}");
        $pdo->exec("CREATE TABLE IF NOT EXISTS product_images (
            id INT NOT NULL AUTO_INCREMENT PRIMARY KEY, product_id INT NOT NULL, image_path VARCHAR(255) NOT NULL,
            alt_text VARCHAR(160) NULL, urutan INT NOT NULL DEFAULT 0, KEY idx_pi_product (product_id)){$t}");

        // Varian/SKU: harga + stok per kombinasi. stock_unit 'ml' = stok dicatat dalam ml (refill), 'pcs' = botol.
        $pdo->exec("CREATE TABLE IF NOT EXISTS product_variants (
            id INT NOT NULL AUTO_INCREMENT PRIMARY KEY, product_id INT NOT NULL, sku VARCHAR(40) NOT NULL,
            label VARCHAR(120) NOT NULL DEFAULT '', volume_ml INT NULL, solvent_type VARCHAR(12) NULL,
            concentration_tier VARCHAR(24) NULL, harga DECIMAL(12,2) NOT NULL DEFAULT 0,
            stok INT NOT NULL DEFAULT 0, stock_unit VARCHAR(4) NOT NULL DEFAULT 'pcs',
            is_active TINYINT(1) NOT NULL DEFAULT 1, urutan INT NOT NULL DEFAULT 0,
            UNIQUE KEY uq_variant_sku (sku), KEY idx_pv_product (product_id, is_active),
            CONSTRAINT fk_pv_product FOREIGN KEY (product_id) REFERENCES products (id) ON DELETE CASCADE){$t}");

        // Snapshot varian pada item pesanan + mutasi stok per varian.
        foreach ([
            ['id_variant', 'INT NULL'], ['sku', 'VARCHAR(40) NULL'], ['varian_label', 'VARCHAR(255) NULL'],
            ['brand_nama', 'VARCHAR(100) NULL'], ['volume_ml', 'INT NULL'], ['stok_dipotong', 'INT NOT NULL DEFAULT 0'],
            ['satuan_stok', "VARCHAR(4) NOT NULL DEFAULT 'pcs'"],
        ] as [$c, $d]) shopAddColumn($pdo, 'order_items', $c, $d);
        shopAddColumn($pdo, 'stock_movements', 'variant_id', 'INT NULL');
        shopAddColumn($pdo, 'stock_movements', 'satuan', "VARCHAR(4) NOT NULL DEFAULT 'pcs'");


        // v2: penanda data DEMO, gambar/deskripsi aroma & brand, buku alamat pelanggan.
        foreach (['products', 'user', 'orders', 'testimonials', 'vouchers', 'promotions'] as $tbl) {
            if (shopTableExists($pdo, $tbl)) shopAddColumn($pdo, $tbl, 'is_demo', 'TINYINT(1) NOT NULL DEFAULT 0');
        }
        shopAddColumn($pdo, 'scent_families', 'gambar', 'VARCHAR(120) NULL');
        shopAddColumn($pdo, 'scent_families', 'deskripsi', 'VARCHAR(255) NULL');
        shopAddColumn($pdo, 'scent_families', 'karakter', 'VARCHAR(160) NULL');
        shopAddColumn($pdo, 'brands', 'banner', 'VARCHAR(120) NULL');
        shopAddColumn($pdo, 'brands', 'tagline', 'VARCHAR(160) NULL');
        $pdo->exec("CREATE TABLE IF NOT EXISTS user_addresses (
            id INT NOT NULL AUTO_INCREMENT PRIMARY KEY, user_id INT NOT NULL, label VARCHAR(40) NOT NULL DEFAULT 'Rumah',
            penerima VARCHAR(120) NOT NULL, no_hp VARCHAR(25) NOT NULL, alamat VARCHAR(255) NOT NULL,
            kota VARCHAR(80) NULL, kode_pos VARCHAR(10) NULL, is_default TINYINT(1) NOT NULL DEFAULT 0,
            is_demo TINYINT(1) NOT NULL DEFAULT 0, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_ua_user (user_id)){$t}");

        try { require_once __DIR__ . '/admin_setup.php'; if (function_exists('adminCreateCompatViews') && shopTableExists($pdo, 'orders')) adminCreateCompatViews($pdo); }
        catch (Throwable $e) { error_log('[Djakarta Parfum] view v_orders: ' . $e->getMessage()); }
        // Tanda versi (app_settings dari dump lama mungkin belum punya PRIMARY KEY -> hapus lalu sisipkan).
        $pdo->prepare("DELETE FROM app_settings WHERE k = 'parfum_schema_version'")->execute();
        $pdo->prepare("INSERT INTO app_settings (k, v) VALUES ('parfum_schema_version', ?)")->execute([DP_SCHEMA_VERSION]);
    } catch (Throwable $e) {
        error_log('[Djakarta Parfum] Skema gagal dipasang: ' . $e->getMessage());
    }
}
