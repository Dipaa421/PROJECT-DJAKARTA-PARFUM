-- =====================================================================================
-- Djakarta Parfum — MIGRATION 20261218: alur e-commerce final
-- Database: db_parfum  (MySQL 8 / MariaDB 10.4+)
--
-- ISI: (A) struktur baru  (B) data katalog contoh yang siap diuji (DATA DEMO).
-- AMAN & IDEMPOTEN: hanya MENAMBAH tabel/kolom/baris. Tidak ada DROP/TRUNCATE/DELETE atas data lama.
-- Boleh dijalankan berulang. Aplikasi juga menjalankan bagian (A) otomatis (includes/ecom_schema.php).
-- PRASYARAT: djakarta_parfum_install.sql  ->  seed_djakarta_parfum.sql  ->  seed_katalog_manual.sql
-- CARA: phpMyAdmin -> pilih db_parfum -> tab Import/SQL -> jalankan berkas ini.
-- =====================================================================================
SET NAMES utf8mb4;

-- ------------------------------------------------------------------ (A) STRUKTUR
CREATE TABLE IF NOT EXISTS `carts` (
  `id` INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `user_id` INT NOT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY `uq_cart_user` (`user_id`),
  CONSTRAINT `fk_cart_user` FOREIGN KEY (`user_id`) REFERENCES `user`(`id_user`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `cart_items` (
  `id` INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `cart_id` INT NOT NULL,
  `line_key` VARCHAR(40) NOT NULL,
  `product_id` INT NOT NULL,
  `variant_id` INT NULL,
  `qty` INT NOT NULL DEFAULT 1,
  `options_json` TEXT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY `uq_cart_line` (`cart_id`,`line_key`),
  KEY `idx_ci_product` (`product_id`),
  KEY `idx_ci_variant` (`variant_id`),
  CONSTRAINT `fk_ci_cart` FOREIGN KEY (`cart_id`) REFERENCES `carts`(`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_ci_product` FOREIGN KEY (`product_id`) REFERENCES `products`(`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_ci_variant` FOREIGN KEY (`variant_id`) REFERENCES `product_variants`(`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `chk_ci_qty` CHECK (`qty` >= 1)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET @s := (SELECT IF(COUNT(*)=0, 'ALTER TABLE `product_variants` ADD COLUMN `concentration` VARCHAR(24) NULL AFTER `concentration_tier`', 'SELECT 1') FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='product_variants' AND COLUMN_NAME='concentration');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
SET @s := (SELECT IF(COUNT(*)=0, 'ALTER TABLE `user_addresses` ADD COLUMN `provinsi` VARCHAR(80) NULL AFTER `alamat`', 'SELECT 1') FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='user_addresses' AND COLUMN_NAME='provinsi');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
SET @s := (SELECT IF(COUNT(*)=0, 'ALTER TABLE `user_addresses` ADD COLUMN `kecamatan` VARCHAR(80) NULL AFTER `kota`', 'SELECT 1') FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='user_addresses' AND COLUMN_NAME='kecamatan');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
SET @s := (SELECT IF(COUNT(*)=0, 'ALTER TABLE `user_addresses` ADD COLUMN `kelurahan` VARCHAR(80) NULL AFTER `kecamatan`', 'SELECT 1') FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='user_addresses' AND COLUMN_NAME='kelurahan');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
SET @s := (SELECT IF(COUNT(*)=0, 'ALTER TABLE `user_addresses` ADD COLUMN `patokan` VARCHAR(160) NULL AFTER `kode_pos`', 'SELECT 1') FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='user_addresses' AND COLUMN_NAME='patokan');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
SET @s := (SELECT IF(COUNT(*)=0, 'ALTER TABLE `orders` ADD COLUMN `email_pemesan` VARCHAR(120) NULL AFTER `no_hp`', 'SELECT 1') FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='orders' AND COLUMN_NAME='email_pemesan');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
SET @s := (SELECT IF(COUNT(*)=0, 'ALTER TABLE `orders` ADD COLUMN `provinsi` VARCHAR(80) NULL', 'SELECT 1') FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='orders' AND COLUMN_NAME='provinsi');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
SET @s := (SELECT IF(COUNT(*)=0, 'ALTER TABLE `orders` ADD COLUMN `kota` VARCHAR(80) NULL', 'SELECT 1') FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='orders' AND COLUMN_NAME='kota');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
SET @s := (SELECT IF(COUNT(*)=0, 'ALTER TABLE `orders` ADD COLUMN `kecamatan` VARCHAR(80) NULL', 'SELECT 1') FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='orders' AND COLUMN_NAME='kecamatan');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
SET @s := (SELECT IF(COUNT(*)=0, 'ALTER TABLE `orders` ADD COLUMN `kelurahan` VARCHAR(80) NULL', 'SELECT 1') FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='orders' AND COLUMN_NAME='kelurahan');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
SET @s := (SELECT IF(COUNT(*)=0, 'ALTER TABLE `orders` ADD COLUMN `kode_pos` VARCHAR(10) NULL', 'SELECT 1') FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='orders' AND COLUMN_NAME='kode_pos');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
SET @s := (SELECT IF(COUNT(*)=0, 'ALTER TABLE `orders` ADD COLUMN `patokan` VARCHAR(160) NULL', 'SELECT 1') FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='orders' AND COLUMN_NAME='patokan');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
SET @s := (SELECT IF(COUNT(*)=0, 'ALTER TABLE `orders` ADD COLUMN `ongkir_dikonfirmasi` TINYINT(1) NOT NULL DEFAULT 1', 'SELECT 1') FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='orders' AND COLUMN_NAME='ongkir_dikonfirmasi');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
SET @s := (SELECT IF(COUNT(*)=0, 'ALTER TABLE `orders` ADD COLUMN `checkout_token` VARCHAR(64) NULL', 'SELECT 1') FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='orders' AND COLUMN_NAME='checkout_token');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
SET @s := (SELECT IF(COUNT(*)=0, 'ALTER TABLE `orders` ADD COLUMN `cancel_by` VARCHAR(20) NULL', 'SELECT 1') FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='orders' AND COLUMN_NAME='cancel_by');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
SET @s := (SELECT IF(COUNT(*)=0, 'ALTER TABLE `orders` ADD UNIQUE KEY `uq_orders_checkout_token` (`checkout_token`)', 'SELECT 1') FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='orders' AND INDEX_NAME='uq_orders_checkout_token');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
SET @s := (SELECT IF(COUNT(*)=0, 'ALTER TABLE `shipping_methods` ADD COLUMN `ongkir_konfirmasi` TINYINT(1) NOT NULL DEFAULT 0', 'SELECT 1') FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='shipping_methods' AND COLUMN_NAME='ongkir_konfirmasi');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- ------------------------------------------------------------------ (B) DATA KATALOG CONTOH (DATA DEMO)
-- Semua produk tetap bertanda is_demo = 1. Harga, stok, jenis parfum, dan deskripsi adalah CONTOH:
-- wajib diverifikasi pemilik toko di Admin -> Produk sebelum dipakai jualan sungguhan.

-- B1. Jenis parfum (konsentrasi) varian refill — hanya pada aroma yang memang menyediakannya.
--     Velixir Poseidon (id 3): EDT & EDP (alkohol) | Velixir Concordia (id 7): EDT & EDC (alkohol) + Attar (non-alkohol)
--     Blush Vanilla (id 6): EDP (alkohol) + Attar (non-alkohol) | Musk Tahara (id 9): Attar saja.
UPDATE product_variants SET concentration='EDT' WHERE product_id=3 AND solvent_type='alcohol' AND concentration IS NULL;
UPDATE product_variants SET concentration='EDT' WHERE product_id=7 AND solvent_type='alcohol' AND concentration IS NULL;
UPDATE product_variants SET concentration='EDP' WHERE product_id=6 AND solvent_type='alcohol' AND concentration IS NULL;
UPDATE product_variants SET concentration='Attar' WHERE product_id IN (6,7,9) AND solvent_type='non_alcohol' AND concentration IS NULL;

-- B2. Jenis tambahan: Poseidon EDP (+20%), Concordia EDC (-15%).
INSERT INTO product_variants (product_id, sku, label, volume_ml, solvent_type, concentration_tier, concentration, harga, stok, stock_unit, is_active, urutan)
SELECT v.product_id, CONCAT(v.sku,'-EDP'), v.label, v.volume_ml, v.solvent_type, v.concentration_tier, 'EDP', ROUND(v.harga*1.2/1000)*1000, v.stok, v.stock_unit, 1, v.urutan
FROM product_variants v WHERE v.product_id=3 AND v.concentration='EDT' AND v.sku NOT LIKE '%-EDP' AND v.sku NOT LIKE '%-EDC'
  AND NOT EXISTS (SELECT 1 FROM product_variants x WHERE x.sku = CONCAT(v.sku,'-EDP'));
INSERT INTO product_variants (product_id, sku, label, volume_ml, solvent_type, concentration_tier, concentration, harga, stok, stock_unit, is_active, urutan)
SELECT v.product_id, CONCAT(v.sku,'-EDC'), v.label, v.volume_ml, v.solvent_type, v.concentration_tier, 'EDC', ROUND(v.harga*0.85/1000)*1000, v.stok, v.stock_unit, 1, v.urutan
FROM product_variants v WHERE v.product_id=7 AND v.concentration='EDT' AND v.sku NOT LIKE '%-EDP' AND v.sku NOT LIKE '%-EDC'
  AND NOT EXISTS (SELECT 1 FROM product_variants x WHERE x.sku = CONCAT(v.sku,'-EDC'));

-- B3. Ukuran refill 100 ml (harga contoh = harga 50 ml x 1,8, dibulatkan ribuan) untuk semua jenis refill.
INSERT INTO product_variants (product_id, sku, label, volume_ml, solvent_type, concentration_tier, concentration, harga, stok, stock_unit, is_active, urutan)
SELECT v.product_id, REPLACE(v.sku,'-50-','-100-'), '100 ml', 100, v.solvent_type, v.concentration_tier, v.concentration, ROUND(v.harga*1.8/1000)*1000, v.stok, 'ml', 1, v.urutan + 1
FROM product_variants v WHERE v.product_id IN (3,6,7,9) AND v.volume_ml=50 AND v.sku LIKE '%-50-%'
  AND NOT EXISTS (SELECT 1 FROM product_variants x WHERE x.sku = REPLACE(v.sku,'-50-','-100-'));

-- B4. Stok contoh agar alur beli dapat diuji (ubah di Admin -> Stok). Hanya baris yang masih 0.
UPDATE product_variants SET stok = 1500 WHERE stock_unit='ml'  AND stok = 0;   -- refill: stok dalam ml (100 ml = 15 pesanan)
UPDATE product_variants v JOIN products p ON p.id=v.product_id
   SET v.stok = CASE WHEN p.category_id=6 THEN 10 WHEN p.category_id=5 THEN 15 ELSE 20 END
 WHERE v.stock_unit='pcs' AND v.stok = 0;

-- B5. Sinkronkan harga mulai & total stok (unit jual) tiap produk dari varian aktifnya.
UPDATE products p SET
  p.harga = COALESCE((SELECT MIN(v.harga) FROM product_variants v WHERE v.product_id=p.id AND v.is_active=1), p.harga),
  p.stok  = COALESCE((SELECT SUM(CASE WHEN v.stock_unit='ml' THEN FLOOR(v.stok/GREATEST(v.volume_ml,1)) ELSE v.stok END)
                      FROM product_variants v WHERE v.product_id=p.id AND v.is_active=1), p.stok)
WHERE EXISTS (SELECT 1 FROM product_variants v WHERE v.product_id=p.id);

-- B6. Deskripsi koleksi khusus (sebelumnya kosong).
UPDATE collections SET deskripsi='Aroma bernuansa Timur Tengah: musk, oud, amber, dan rempah yang hangat dan tahan lama.' WHERE slug='arabian' AND (deskripsi IS NULL OR deskripsi='');
UPDATE collections SET deskripsi='Aroma segar dan energik untuk aktivitas luar ruang, olahraga, dan cuaca panas.' WHERE slug='sport' AND (deskripsi IS NULL OR deskripsi='');
UPDATE collections SET deskripsi='Kurasi aroma artisan dan niche dengan karakter unik, berbeda dari parfum arus utama.' WHERE slug='artisanal-niche' AND (deskripsi IS NULL OR deskripsi='');

-- B7. Pengaturan pickup & ongkir manual (diedit di Admin -> Tampilan / Pengaturan). Tidak ada alamat toko karangan.
INSERT INTO app_settings (k, v) SELECT 'pickup_note', 'Tunjukkan kode pesanan saat mengambil. Pembayaran COD dilakukan di toko ketika barang diambil.'
  WHERE NOT EXISTS (SELECT 1 FROM app_settings WHERE k='pickup_note');
INSERT INTO app_settings (k, v) SELECT 'ongkir_note', 'Ongkos kirim dikonfirmasi oleh toko setelah pesanan diterima.'
  WHERE NOT EXISTS (SELECT 1 FROM app_settings WHERE k='ongkir_note');
INSERT INTO app_settings (k, v) SELECT 'ecom_schema_version', '2026121801'
  WHERE NOT EXISTS (SELECT 1 FROM app_settings WHERE k='ecom_schema_version');
-- B8. Metode pengiriman: tarif contoh (Reguler/Instan/Kargo) dinonaktifkan agar tidak ada tarif karangan di checkout.
--     Tambahkan/aktifkan tarif sebenarnya di Admin -> Pengiriman. Default: "Dikirim ke Alamat" (ongkir dikonfirmasi toko).
INSERT INTO shipping_methods (kode, label, tipe, deskripsi, estimasi, biaya, icon, aktif, urutan, ongkir_konfirmasi)
SELECT 'antar', 'Dikirim ke Alamat', 'delivery', 'Ongkos kirim dikonfirmasi oleh toko setelah pesanan diterima (belum ada integrasi kurir).', 'Dikonfirmasi toko', 0, 'bi-truck', 1, 1, 1
WHERE NOT EXISTS (SELECT 1 FROM shipping_methods WHERE kode = 'antar');
UPDATE shipping_methods SET aktif = 0 WHERE kode IN ('reguler','instan','kargo');
UPDATE app_settings SET v = '2026121802' WHERE k = 'ecom_schema_version';
-- B9. Koleksi aroma yang masih kosong diberi produk contoh agar filter selalu menampilkan produk (DATA DEMO; ubah di Admin -> Produk).
INSERT IGNORE INTO product_scents (product_id, scent_id) SELECT 2, id FROM scent_families WHERE nama = 'Oriental/Amber';
INSERT IGNORE INTO product_scents (product_id, scent_id) SELECT 8, id FROM scent_families WHERE nama = 'Oriental/Amber';
INSERT IGNORE INTO product_scents (product_id, scent_id) SELECT 15, id FROM scent_families WHERE nama = 'Oriental/Amber';
INSERT IGNORE INTO product_scents (product_id, scent_id) SELECT 11, id FROM scent_families WHERE nama = 'Green';
INSERT IGNORE INTO product_scents (product_id, scent_id) SELECT 3, id FROM scent_families WHERE nama = 'Green';
-- (selesai)
