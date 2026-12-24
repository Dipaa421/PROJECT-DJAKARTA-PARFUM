-- =====================================================================
-- MIGRASI SKEMA DJAKARTA PARFUM -> v2 (2026121602). Portabel MySQL 8 & MariaDB. Idempoten.
-- BACKUP DULU:  php database/backup.php
-- Tidak menghapus tabel/kolom/data lama. Sesudah dijalankan, buka aplikasi sekali: includes/parfum_schema.php
-- membuat ulang view v_orders (menyertakan is_demo) dan menandai versi skema.
-- (Jalur otomatis yang sama berjalan sendiri saat aplikasi dibuka; file ini untuk yang ingin migrasi manual.)
-- =====================================================================
SET NAMES utf8mb4;
DROP PROCEDURE IF EXISTS dp_add_col;
DELIMITER $$
CREATE PROCEDURE dp_add_col(IN t VARCHAR(64), IN c VARCHAR(64), IN d VARCHAR(255))
BEGIN
  IF EXISTS (SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = t)
     AND NOT EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = t AND column_name = c) THEN
    SET @s = CONCAT('ALTER TABLE `', t, '` ADD COLUMN `', c, '` ', d);
    PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
  END IF;
END$$
DELIMITER ;

CREATE TABLE IF NOT EXISTS brands (id INT NOT NULL AUTO_INCREMENT PRIMARY KEY, nama VARCHAR(100) NOT NULL, slug VARCHAR(100) NOT NULL, logo VARCHAR(255) NULL, deskripsi TEXT NULL, is_active TINYINT(1) NOT NULL DEFAULT 1, urutan INT NOT NULL DEFAULT 0, UNIQUE KEY uq_brand_slug (slug)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS scent_families (id INT NOT NULL AUTO_INCREMENT PRIMARY KEY, nama VARCHAR(60) NOT NULL, slug VARCHAR(60) NOT NULL, is_active TINYINT(1) NOT NULL DEFAULT 1, urutan INT NOT NULL DEFAULT 0, UNIQUE KEY uq_scent_slug (slug)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS collections (id INT NOT NULL AUTO_INCREMENT PRIMARY KEY, nama VARCHAR(60) NOT NULL, slug VARCHAR(60) NOT NULL, deskripsi VARCHAR(255) NULL, is_active TINYINT(1) NOT NULL DEFAULT 1, urutan INT NOT NULL DEFAULT 0, UNIQUE KEY uq_collection_slug (slug)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CALL dp_add_col('products','brand_id','INT NULL');
CALL dp_add_col('products','format_jual',"VARCHAR(10) NOT NULL DEFAULT 'botol'");
CALL dp_add_col('products','concentration','VARCHAR(24) NULL');
CALL dp_add_col('products','notes_aroma','TEXT NULL');
CALL dp_add_col('products','tester_tersedia','TINYINT(1) NOT NULL DEFAULT 0');
CALL dp_add_col('products','is_best_seller','TINYINT(1) NOT NULL DEFAULT 0');
CALL dp_add_col('products','is_new_arrival','TINYINT(1) NOT NULL DEFAULT 0');
CALL dp_add_col('products','is_recommended','TINYINT(1) NOT NULL DEFAULT 0');
CALL dp_add_col('products','catatan_internal','TEXT NULL');
CALL dp_add_col('categories','slug','VARCHAR(60) NULL');
CALL dp_add_col('categories','deskripsi','VARCHAR(255) NULL');

CREATE TABLE IF NOT EXISTS product_audiences (product_id INT NOT NULL, audience VARCHAR(10) NOT NULL, PRIMARY KEY (product_id, audience)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS product_scents (product_id INT NOT NULL, scent_id INT NOT NULL, PRIMARY KEY (product_id, scent_id), KEY idx_ps_scent (scent_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS product_collections (product_id INT NOT NULL, collection_id INT NOT NULL, PRIMARY KEY (product_id, collection_id), KEY idx_pc_col (collection_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS product_images (id INT NOT NULL AUTO_INCREMENT PRIMARY KEY, product_id INT NOT NULL, image_path VARCHAR(255) NOT NULL, alt_text VARCHAR(160) NULL, urutan INT NOT NULL DEFAULT 0, KEY idx_pi_product (product_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS product_variants (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY, product_id INT NOT NULL, sku VARCHAR(40) NOT NULL, label VARCHAR(120) NOT NULL DEFAULT '',
  volume_ml INT NULL, solvent_type VARCHAR(12) NULL, concentration_tier VARCHAR(24) NULL, harga DECIMAL(12,2) NOT NULL DEFAULT 0,
  stok INT NOT NULL DEFAULT 0, stock_unit VARCHAR(4) NOT NULL DEFAULT 'pcs', is_active TINYINT(1) NOT NULL DEFAULT 1, urutan INT NOT NULL DEFAULT 0,
  UNIQUE KEY uq_variant_sku (sku), KEY idx_pv_product (product_id, is_active),
  CONSTRAINT fk_pv_product FOREIGN KEY (product_id) REFERENCES products (id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CALL dp_add_col('order_items','id_variant','INT NULL');
CALL dp_add_col('order_items','sku','VARCHAR(40) NULL');
CALL dp_add_col('order_items','varian_label','VARCHAR(255) NULL');
CALL dp_add_col('order_items','brand_nama','VARCHAR(100) NULL');
CALL dp_add_col('order_items','volume_ml','INT NULL');
CALL dp_add_col('order_items','stok_dipotong','INT NOT NULL DEFAULT 0');
CALL dp_add_col('order_items','satuan_stok',"VARCHAR(4) NOT NULL DEFAULT 'pcs'");
CALL dp_add_col('stock_movements','variant_id','INT NULL');
CALL dp_add_col('stock_movements','satuan',"VARCHAR(4) NOT NULL DEFAULT 'pcs'");

-- v2: penanda DEMO, atribut aroma/brand, buku alamat
CALL dp_add_col('products','is_demo','TINYINT(1) NOT NULL DEFAULT 0');
CALL dp_add_col('user','is_demo','TINYINT(1) NOT NULL DEFAULT 0');
CALL dp_add_col('orders','is_demo','TINYINT(1) NOT NULL DEFAULT 0');
CALL dp_add_col('testimonials','is_demo','TINYINT(1) NOT NULL DEFAULT 0');
CALL dp_add_col('vouchers','is_demo','TINYINT(1) NOT NULL DEFAULT 0');
CALL dp_add_col('promotions','is_demo','TINYINT(1) NOT NULL DEFAULT 0');
CALL dp_add_col('scent_families','gambar','VARCHAR(120) NULL');
CALL dp_add_col('scent_families','deskripsi','VARCHAR(255) NULL');
CALL dp_add_col('scent_families','karakter','VARCHAR(160) NULL');
CALL dp_add_col('brands','banner','VARCHAR(120) NULL');
CALL dp_add_col('brands','tagline','VARCHAR(160) NULL');
CREATE TABLE IF NOT EXISTS user_addresses (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY, user_id INT NOT NULL, label VARCHAR(40) NOT NULL DEFAULT 'Rumah', penerima VARCHAR(120) NOT NULL,
  no_hp VARCHAR(25) NOT NULL, alamat VARCHAR(255) NOT NULL, kota VARCHAR(80) NULL, kode_pos VARCHAR(10) NULL, is_default TINYINT(1) NOT NULL DEFAULT 0,
  is_demo TINYINT(1) NOT NULL DEFAULT 0, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, KEY idx_ua_user (user_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP PROCEDURE IF EXISTS dp_add_col;

-- app_settings dump lama tanpa PRIMARY KEY & berisi duplikat: rapikan SEBELUM menambah kunci (jalankan manual bila perlu):
--   CREATE TABLE app_settings_bak AS SELECT * FROM app_settings;
--   DELETE a FROM app_settings a JOIN (SELECT k, MAX(updated_at) mu FROM app_settings GROUP BY k) m ON a.k = m.k AND a.updated_at < m.mu;
--   ALTER TABLE app_settings ADD PRIMARY KEY (k);   -- bila masih ada duplikat dengan updated_at sama, hapus manual lalu ulangi.
