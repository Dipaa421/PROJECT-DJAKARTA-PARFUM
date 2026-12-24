-- =====================================================================
-- HomieCozie — Migration 2026-12-01: Dynamic QRIS, Voucher, Blog & Berita, Pesan Masuk
-- Aman & idempoten: boleh dijalankan berulang. Hanya MENAMBAH (tidak ada DROP/DELETE/TRUNCATE).
-- Kompatibel MySQL 5.7+/8 dan MariaDB 10.4+ (penambahan kolom/indeks lewat information_schema).
-- Prasyarat: tabel `orders` memiliki PRIMARY KEY `id_order` (pakai database/djakarta_parfum_install.sql bila dump hosting kehilangan kunci).
-- Jalankan pada database yang dipakai aplikasi (mis. `db_parfum`).
-- =====================================================================
SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ---------- Voucher ----------
CREATE TABLE IF NOT EXISTS `vouchers` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `kode` VARCHAR(40) NOT NULL,
  `nama` VARCHAR(120) NOT NULL,
  `deskripsi` VARCHAR(500) NULL DEFAULT NULL,
  `jenis` VARCHAR(10) NOT NULL DEFAULT 'persen',
  `nilai` DECIMAL(12,2) NOT NULL DEFAULT 0,
  `min_transaksi` DECIMAL(12,2) NOT NULL DEFAULT 0,
  `maks_potongan` DECIMAL(12,2) NULL DEFAULT NULL,
  `kuota` INT(11) NULL DEFAULT NULL,
  `batas_per_user` INT(11) NOT NULL DEFAULT 1,
  `terpakai` INT(11) NOT NULL DEFAULT 0,
  `mulai_at` DATETIME NULL DEFAULT NULL,
  `berakhir_at` DATETIME NULL DEFAULT NULL,
  `aktif` TINYINT(1) NOT NULL DEFAULT 1,
  `deleted_at` DATETIME NULL DEFAULT NULL,
  `created_by` INT(11) NULL DEFAULT NULL,
  `updated_by` INT(11) NULL DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_vouchers_kode` (`kode`),
  KEY `idx_vouchers_status` (`aktif`,`deleted_at`,`berakhir_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `voucher_usages` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `voucher_id` INT(11) NOT NULL,
  `order_id` INT(11) NOT NULL,
  `user_id` INT(11) NOT NULL,
  `kode` VARCHAR(40) NOT NULL,
  `potongan` DECIMAL(12,2) NOT NULL DEFAULT 0,
  `status` VARCHAR(12) NOT NULL DEFAULT 'dipakai',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `released_at` DATETIME NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_vu_order` (`order_id`),
  KEY `idx_vu_voucher` (`voucher_id`,`status`),
  KEY `idx_vu_user` (`voucher_id`,`user_id`,`status`),
  CONSTRAINT `fk_vu_voucher` FOREIGN KEY (`voucher_id`) REFERENCES `vouchers` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- Kolom voucher pada pesanan
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'orders' AND COLUMN_NAME = 'voucher_id') = 0,
  'ALTER TABLE `orders` ADD COLUMN `voucher_id` INT(11) NULL DEFAULT NULL', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'orders' AND COLUMN_NAME = 'voucher_code') = 0,
  'ALTER TABLE `orders` ADD COLUMN `voucher_code` VARCHAR(40) NULL DEFAULT NULL', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'orders' AND COLUMN_NAME = 'voucher_discount') = 0,
  'ALTER TABLE `orders` ADD COLUMN `voucher_discount` DECIMAL(12,2) NOT NULL DEFAULT 0', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
SET @s = IF((SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'orders' AND INDEX_NAME = 'idx_orders_voucher') = 0,
  'ALTER TABLE `orders` ADD KEY `idx_orders_voucher` (`voucher_id`)', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- ---------- Blog & Berita ----------
CREATE TABLE IF NOT EXISTS `blog_categories` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `nama` VARCHAR(60) NOT NULL,
  `slug` VARCHAR(80) NOT NULL,
  `urutan` INT(11) NOT NULL DEFAULT 0,
  `aktif` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_blogcat_nama` (`nama`),
  UNIQUE KEY `uq_blogcat_slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `blog_posts` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `judul` VARCHAR(200) NOT NULL,
  `slug` VARCHAR(220) NOT NULL,
  `kategori` VARCHAR(60) NOT NULL,
  `ringkasan` VARCHAR(500) NOT NULL DEFAULT '',
  `isi` MEDIUMTEXT NOT NULL,
  `gambar` VARCHAR(255) NULL DEFAULT NULL,
  `penulis` VARCHAR(100) NOT NULL DEFAULT 'Tim HomieCozie',
  `status` VARCHAR(12) NOT NULL DEFAULT 'draft',
  `unggulan` TINYINT(1) NOT NULL DEFAULT 0,
  `waktu_baca` INT(11) NOT NULL DEFAULT 1,
  `published_at` DATETIME NULL DEFAULT NULL,
  `created_by` INT(11) NULL DEFAULT NULL,
  `updated_by` INT(11) NULL DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_blog_slug` (`slug`),
  KEY `idx_blog_status_pub` (`status`,`published_at`),
  KEY `idx_blog_kategori` (`kategori`,`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Kategori & artikel awal HANYA diisi bila tabel masih kosong (tidak menghidupkan kembali artikel yang sudah dihapus admin).
INSERT INTO `blog_categories` (`nama`,`slug`,`urutan`)
SELECT * FROM (SELECT 'Dunia Kopi' a,'dunia-kopi' b,1 c UNION ALL SELECT 'Kuliner','kuliner',2 UNION ALL SELECT 'Tips & Trik','tips-trik',3 UNION ALL SELECT 'Berita Industri','berita-industri',4) x
WHERE NOT EXISTS (SELECT 1 FROM `blog_categories`);

INSERT INTO `blog_posts` (`judul`,`slug`,`kategori`,`ringkasan`,`isi`,`gambar`,`penulis`,`status`,`unggulan`,`waktu_baca`,`published_at`)
SELECT x.a,x.b,x.c,x.d,x.e,x.f,'Tim HomieCozie','published', IF(x.b = 'mengenal-jenis-kopi',1,0), x.g, x.h FROM (
SELECT 'Mengenal Berbagai Jenis Kopi dan Karakter Rasanya' a,'mengenal-jenis-kopi' b,'Dunia Kopi' c,'Kenali perbedaan Arabika, Robusta, dan Liberika untuk menemukan kopi yang paling sesuai dengan selera.' d,'Kopi memiliki karakter rasa yang beragam. Perbedaan jenis biji, daerah tumbuh, proses pengolahan, dan cara penyeduhan dapat menghasilkan pengalaman menikmati kopi yang berbeda.

Arabika dikenal memiliki aroma yang kompleks dengan rasa yang cenderung lebih lembut. Beberapa jenis Arabika memiliki karakter fruity, floral, atau sedikit asam yang menyegarkan.

Robusta memiliki karakter rasa yang lebih kuat, cenderung pahit, dan kandungan kafein yang lebih tinggi. Jenis ini sering digunakan dalam espresso maupun campuran kopi susu.

Sementara itu, Liberika memiliki aroma khas yang unik. Karakter rasanya dapat terasa lebih kompleks dan berbeda dari Arabika maupun Robusta.

Tidak ada jenis kopi yang paling baik untuk semua orang. Pilihan terbaik adalah kopi yang sesuai dengan selera dan cara kamu menikmatinya.' e,'https://images.unsplash.com/photo-1447933601403-0c6688de566e?auto=format&fit=crop&w=1200&q=85' f,5 g,'2026-11-01 08:00:00' h
UNION ALL SELECT 'Tips Menikmati Kopi Susu yang Nikmat di Rumah','tips-kopi-susu-rumahan','Tips & Trik','Cara sederhana menikmati kopi susu dengan rasa yang seimbang dan bahan yang mudah ditemukan.','Kopi susu menjadi salah satu minuman favorit karena perpaduan rasa kopi dan susu yang nyaman dinikmati kapan saja.

Untuk mendapatkan rasa yang seimbang, pilih kopi dengan karakter yang cukup kuat agar aromanya tetap terasa setelah dicampur susu.

Kamu juga bisa menyesuaikan jumlah susu dan pemanis sesuai selera. Mulailah dengan takaran kecil, lalu sesuaikan hingga menemukan kombinasi yang pas.

Jika ingin menikmati kopi susu dingin, gunakan es batu secukupnya agar minuman tidak terlalu cepat menjadi encer.','https://images.unsplash.com/photo-1461023058943-07fcbe16d735?auto=format&fit=crop&w=1200&q=85',4,'2026-10-28 08:00:00'
UNION ALL SELECT 'Pasangan Kopi dan Pastry yang Cocok untuk Waktu Santai','pasangan-kopi-dan-pastry','Kuliner','Temukan kombinasi minuman dan makanan yang cocok untuk menemani waktu santai.','Menikmati kopi akan terasa lebih menyenangkan ketika dipadukan dengan makanan yang tepat.

Kopi dengan karakter pahit yang kuat dapat dipadukan dengan pastry manis seperti croissant atau cinnamon roll.

Untuk kopi dengan rasa yang lebih ringan, kamu bisa memilih pastry dengan rasa tidak terlalu dominan agar karakter kopinya tetap terasa.

Pada akhirnya, kombinasi terbaik adalah yang sesuai dengan selera masing-masing.','https://images.unsplash.com/photo-1555507036-ab1f4038808a?auto=format&fit=crop&w=1200&q=85',3,'2026-10-24 08:00:00'
UNION ALL SELECT 'Mengenal Tren Minuman Kopi di Industri Kuliner','tren-minuman-kopi','Berita Industri','Mengenal perkembangan minuman kopi dan kebiasaan konsumen dalam menikmati produk kuliner.','Industri minuman terus berkembang mengikuti perubahan selera dan kebiasaan konsumen.

Kopi susu, minuman berbasis espresso, dan berbagai kreasi minuman dingin menjadi bagian dari pilihan yang banyak ditemui di kedai kopi.

Selain rasa, konsumen juga memperhatikan pengalaman membeli, kemudahan pemesanan, tampilan produk, dan kualitas pelayanan.

Bagi pelaku usaha kuliner, memahami kebutuhan pelanggan menjadi salah satu hal penting dalam mengembangkan produk.','https://images.unsplash.com/photo-1495474472287-4d71bcdd2085?auto=format&fit=crop&w=1200&q=85',6,'2026-10-20 08:00:00'
UNION ALL SELECT 'Cara Menyimpan Biji Kopi agar Aroma Tetap Terjaga','cara-menyimpan-biji-kopi','Tips & Trik','Beberapa hal sederhana yang perlu diperhatikan saat menyimpan biji kopi di rumah.','Aroma kopi dapat berubah seiring waktu, terutama jika biji kopi disimpan dalam kondisi yang kurang tepat.

Simpan kopi dalam wadah tertutup rapat dan hindari paparan udara, kelembapan, panas, serta sinar matahari langsung.

Sebaiknya simpan kopi di tempat yang sejuk dan kering. Hindari memindahkan kopi ke wadah terbuka terlalu sering.

Dengan penyimpanan yang baik, karakter aroma kopi dapat lebih terjaga selama masa penyimpanannya.','https://images.unsplash.com/photo-1559525839-b184a4d698c7?auto=format&fit=crop&w=1200&q=85',4,'2026-10-16 08:00:00'
UNION ALL SELECT 'Menikmati Kopi sebagai Teman Produktivitas','menikmati-kopi-saat-bekerja','Dunia Kopi','Menjadikan waktu minum kopi sebagai bagian dari rutinitas yang lebih nyaman.','Bagi sebagian orang, secangkir kopi menjadi teman ketika bekerja, belajar, atau membaca.

Menikmati kopi dapat menjadi jeda singkat untuk beristirahat dari aktivitas yang padat.

Pilih minuman sesuai kebutuhan dan perhatikan waktu konsumsi kafein agar tidak mengganggu waktu tidur.

Tidak perlu terburu-buru. Terkadang, menikmati secangkir kopi dengan tenang sudah menjadi pengalaman yang menyenangkan.','https://images.unsplash.com/photo-1497515114629-f71d768fd07c?auto=format&fit=crop&w=1200&q=85',3,'2026-10-12 08:00:00'
) x
WHERE NOT EXISTS (SELECT 1 FROM `blog_posts`);

-- ---------- Pesan Masuk ----------
CREATE TABLE IF NOT EXISTS `contact_messages` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `user_id` INT(11) NULL DEFAULT NULL,
  `nama` VARCHAR(100) NOT NULL,
  `email` VARCHAR(150) NOT NULL,
  `subjek` VARCHAR(150) NOT NULL,
  `pesan` TEXT NOT NULL,
  `status` VARCHAR(12) NOT NULL DEFAULT 'baru',
  `ip_hash` CHAR(64) NULL DEFAULT NULL,
  `catatan_admin` TEXT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `dibaca_at` DATETIME NULL DEFAULT NULL,
  `dibaca_oleh` INT(11) NULL DEFAULT NULL,
  `dibalas_at` DATETIME NULL DEFAULT NULL,
  `updated_at` DATETIME NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_cm_status` (`status`,`created_at`),
  KEY `idx_cm_email` (`email`),
  KEY `idx_cm_ip` (`ip_hash`,`created_at`),
  KEY `idx_cm_user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `contact_replies` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `message_id` INT(11) NOT NULL,
  `admin_id` INT(11) NULL DEFAULT NULL,
  `admin_nama` VARCHAR(60) NULL DEFAULT NULL,
  `isi` TEXT NOT NULL,
  `email_status` VARCHAR(14) NOT NULL DEFAULT 'tidak_dikirim',
  `email_error` VARCHAR(255) NULL DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_cr_message` (`message_id`,`id`),
  CONSTRAINT `fk_cr_message` FOREIGN KEY (`message_id`) REFERENCES `contact_messages` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------- Referensi transaksi QRIS dinamis ----------
CREATE TABLE IF NOT EXISTS `qris_transactions` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `order_id` INT(11) NOT NULL,
  `payment_id` INT(11) NULL DEFAULT NULL,
  `kode_pesanan` VARCHAR(40) NOT NULL,
  `amount` DECIMAL(12,2) NOT NULL,
  `mode` VARCHAR(12) NOT NULL DEFAULT 'payload',
  `provider` VARCHAR(20) NULL DEFAULT NULL,
  `referensi` VARCHAR(40) NOT NULL,
  `provider_ref` VARCHAR(100) NULL DEFAULT NULL,
  `qr_string` TEXT NOT NULL,
  `status` VARCHAR(12) NOT NULL DEFAULT 'aktif',
  `expires_at` DATETIME NULL DEFAULT NULL,
  `paid_at` DATETIME NULL DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_qt_referensi` (`referensi`),
  KEY `idx_qt_order` (`order_id`,`status`,`id`),
  KEY `idx_qt_provider_ref` (`provider_ref`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------- RBAC: izin awal modul baru (hanya menambah baris yang belum ada; pengaturan khusus tidak ditimpa) ----------
INSERT INTO `role_permissions` (`role_key`,`permission`) SELECT 'administrator','voucher.view' FROM DUAL WHERE EXISTS (SELECT 1 FROM `role_permissions`) AND NOT EXISTS (SELECT 1 FROM `role_permissions` WHERE `role_key`='administrator' AND `permission`='voucher.view');
INSERT INTO `role_permissions` (`role_key`,`permission`) SELECT 'administrator','voucher.edit' FROM DUAL WHERE EXISTS (SELECT 1 FROM `role_permissions`) AND NOT EXISTS (SELECT 1 FROM `role_permissions` WHERE `role_key`='administrator' AND `permission`='voucher.edit');
INSERT INTO `role_permissions` (`role_key`,`permission`) SELECT 'administrator','blog.view' FROM DUAL WHERE EXISTS (SELECT 1 FROM `role_permissions`) AND NOT EXISTS (SELECT 1 FROM `role_permissions` WHERE `role_key`='administrator' AND `permission`='blog.view');
INSERT INTO `role_permissions` (`role_key`,`permission`) SELECT 'administrator','blog.edit' FROM DUAL WHERE EXISTS (SELECT 1 FROM `role_permissions`) AND NOT EXISTS (SELECT 1 FROM `role_permissions` WHERE `role_key`='administrator' AND `permission`='blog.edit');
INSERT INTO `role_permissions` (`role_key`,`permission`) SELECT 'administrator','pesan.view' FROM DUAL WHERE EXISTS (SELECT 1 FROM `role_permissions`) AND NOT EXISTS (SELECT 1 FROM `role_permissions` WHERE `role_key`='administrator' AND `permission`='pesan.view');
INSERT INTO `role_permissions` (`role_key`,`permission`) SELECT 'administrator','pesan.edit' FROM DUAL WHERE EXISTS (SELECT 1 FROM `role_permissions`) AND NOT EXISTS (SELECT 1 FROM `role_permissions` WHERE `role_key`='administrator' AND `permission`='pesan.edit');
INSERT INTO `role_permissions` (`role_key`,`permission`) SELECT 'staff_produk','voucher.view' FROM DUAL WHERE EXISTS (SELECT 1 FROM `role_permissions`) AND NOT EXISTS (SELECT 1 FROM `role_permissions` WHERE `role_key`='staff_produk' AND `permission`='voucher.view');
INSERT INTO `role_permissions` (`role_key`,`permission`) SELECT 'staff_produk','voucher.edit' FROM DUAL WHERE EXISTS (SELECT 1 FROM `role_permissions`) AND NOT EXISTS (SELECT 1 FROM `role_permissions` WHERE `role_key`='staff_produk' AND `permission`='voucher.edit');
INSERT INTO `role_permissions` (`role_key`,`permission`) SELECT 'staff_produk','blog.view' FROM DUAL WHERE EXISTS (SELECT 1 FROM `role_permissions`) AND NOT EXISTS (SELECT 1 FROM `role_permissions` WHERE `role_key`='staff_produk' AND `permission`='blog.view');
INSERT INTO `role_permissions` (`role_key`,`permission`) SELECT 'staff_pesanan','pesan.view' FROM DUAL WHERE EXISTS (SELECT 1 FROM `role_permissions`) AND NOT EXISTS (SELECT 1 FROM `role_permissions` WHERE `role_key`='staff_pesanan' AND `permission`='pesan.view');
INSERT INTO `role_permissions` (`role_key`,`permission`) SELECT 'staff_pembayaran','voucher.view' FROM DUAL WHERE EXISTS (SELECT 1 FROM `role_permissions`) AND NOT EXISTS (SELECT 1 FROM `role_permissions` WHERE `role_key`='staff_pembayaran' AND `permission`='voucher.view');
INSERT INTO `role_permissions` (`role_key`,`permission`) SELECT 'staff_pelanggan','pesan.view' FROM DUAL WHERE EXISTS (SELECT 1 FROM `role_permissions`) AND NOT EXISTS (SELECT 1 FROM `role_permissions` WHERE `role_key`='staff_pelanggan' AND `permission`='pesan.view');
INSERT INTO `role_permissions` (`role_key`,`permission`) SELECT 'staff_pelanggan','pesan.edit' FROM DUAL WHERE EXISTS (SELECT 1 FROM `role_permissions`) AND NOT EXISTS (SELECT 1 FROM `role_permissions` WHERE `role_key`='staff_pelanggan' AND `permission`='pesan.edit');
INSERT INTO `role_permissions` (`role_key`,`permission`) SELECT 'staff_pelanggan','blog.view' FROM DUAL WHERE EXISTS (SELECT 1 FROM `role_permissions`) AND NOT EXISTS (SELECT 1 FROM `role_permissions` WHERE `role_key`='staff_pelanggan' AND `permission`='blog.view');
INSERT INTO `role_permissions` (`role_key`,`permission`) SELECT 'staff_pelanggan','blog.edit' FROM DUAL WHERE EXISTS (SELECT 1 FROM `role_permissions`) AND NOT EXISTS (SELECT 1 FROM `role_permissions` WHERE `role_key`='staff_pelanggan' AND `permission`='blog.edit');

SET FOREIGN_KEY_CHECKS = 1;
-- Selesai. Aplikasi akan menyelaraskan view v_orders & menandai versi skema saat halaman pertama dibuka.
