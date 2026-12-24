-- DJAKARTA PARFUM — SATU BERKAS SIAP IMPOR (install + seed dasar + katalog 15 produk + migration e-commerce final).
-- Buat database db_parfum (utf8mb4_unicode_ci) lalu Import berkas ini. Setelah itu buat akun admin (lihat PANDUAN_FINAL.md).


-- ======== database/djakarta_parfum_install.sql ========
-- =====================================================================
-- DJAKARTA PARFUM — INSTALASI BARU (database: db_parfum). Kompatibel MySQL 8 / MariaDB 10.4+.
-- Buat database lebih dulu:  CREATE DATABASE db_parfum CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
-- Berisi skema lengkap + peran/izin admin + jam toko + metode COD & QRIS (kosong) + metode pengiriman dasar.
-- TIDAK berisi akun, produk, pesanan, atau data demo.  Urutan: install -> create_admin.php -> seed_djakarta_parfum.sql -> (opsional) seed_demo.sql
-- =====================================================================

/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;
/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;
DROP TABLE IF EXISTS `admin`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `admin` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `username` varchar(50) NOT NULL,
  `password` varchar(255) NOT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  `nama_lengkap` varchar(100) DEFAULT NULL,
  `email` varchar(120) DEFAULT NULL,
  `role` varchar(30) NOT NULL DEFAULT 'administrator',
  `status` varchar(12) NOT NULL DEFAULT 'aktif',
  `last_login_at` datetime DEFAULT NULL,
  `failed_logins` int(11) NOT NULL DEFAULT 0,
  `locked_until` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `username` (`username`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `admin` WRITE;
/*!40000 ALTER TABLE `admin` DISABLE KEYS */;
/*!40000 ALTER TABLE `admin` ENABLE KEYS */;
UNLOCK TABLES;
-- Akun awal Djakarta Parfum (Super Admin). Password disimpan sebagai hash PASSWORD_DEFAULT/BCRYPT.
-- Login: AdminParfum | Password awal: pwAdmin 123 | Ganti setelah login pertama.
INSERT INTO `admin` (`username`,`password`,`nama_lengkap`,`email`,`role`,`status`) VALUES
('AdminParfum','$2y$12$oa7CYfwC6H0G.9PBUekkmO5H/BG2yW9D9A7nwdj381Y.V3UqEwJVa','Admin Djakarta Parfum',NULL,'super_admin','aktif');

DROP TABLE IF EXISTS `admin_activity_logs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `admin_activity_logs` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `admin_id` int(11) DEFAULT NULL,
  `username` varchar(50) NOT NULL DEFAULT '',
  `modul` varchar(30) NOT NULL DEFAULT '',
  `aksi` varchar(60) NOT NULL,
  `detail` text DEFAULT NULL,
  `ip` varchar(45) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_aal_admin` (`admin_id`,`id`),
  KEY `idx_aal_modul` (`modul`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `admin_activity_logs` WRITE;
/*!40000 ALTER TABLE `admin_activity_logs` DISABLE KEYS */;
/*!40000 ALTER TABLE `admin_activity_logs` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `admin_login_history`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `admin_login_history` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `admin_id` int(11) DEFAULT NULL,
  `username` varchar(50) NOT NULL,
  `sukses` tinyint(1) NOT NULL DEFAULT 0,
  `ip` varchar(45) DEFAULT NULL,
  `user_agent` varchar(255) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_alh_admin` (`admin_id`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `admin_login_history` WRITE;
/*!40000 ALTER TABLE `admin_login_history` DISABLE KEYS */;
/*!40000 ALTER TABLE `admin_login_history` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `admin_notifications`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `admin_notifications` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `id_order` int(11) DEFAULT NULL,
  `jenis` varchar(40) NOT NULL,
  `judul` varchar(150) NOT NULL,
  `pesan` varchar(500) NOT NULL,
  `link` varchar(255) DEFAULT NULL,
  `dibaca` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_admin_notifications_read` (`dibaca`,`id`),
  KEY `idx_admin_notifications_order` (`id_order`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `admin_notifications` WRITE;
/*!40000 ALTER TABLE `admin_notifications` DISABLE KEYS */;
/*!40000 ALTER TABLE `admin_notifications` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `admin_roles`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `admin_roles` (
  `role_key` varchar(30) NOT NULL,
  `nama` varchar(60) NOT NULL,
  `deskripsi` varchar(255) NOT NULL DEFAULT '',
  `is_system` tinyint(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`role_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `admin_roles` WRITE;
/*!40000 ALTER TABLE `admin_roles` DISABLE KEYS */;
INSERT INTO `admin_roles` VALUES ('administrator','Administrator','Mengelola seluruh modul operasional; tidak dapat mengubah role/hak akses.',1);
INSERT INTO `admin_roles` VALUES ('staff_pelanggan','Staff Pelanggan','Pelanggan, CRM, dan testimoni.',1);
INSERT INTO `admin_roles` VALUES ('staff_pembayaran','Staff Pembayaran','Pembayaran, pengeluaran, dan laporan keuangan.',1);
INSERT INTO `admin_roles` VALUES ('staff_pesanan','Staff Pesanan/Operasional','Pesanan, pengiriman, pengembalian, dan testimoni.',1);
INSERT INTO `admin_roles` VALUES ('staff_produk','Staff Produk','Produk, kategori, stok, dan promo.',1);
INSERT INTO `admin_roles` VALUES ('super_admin','Super Admin','Hak akses penuh, termasuk mengelola role dan administrator.',1);
/*!40000 ALTER TABLE `admin_roles` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `announcements`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `announcements` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `kunci` varchar(60) DEFAULT NULL,
  `kategori` varchar(12) NOT NULL DEFAULT 'toko',
  `judul` varchar(150) NOT NULL,
  `isi` varchar(500) NOT NULL,
  `link` varchar(255) DEFAULT NULL,
  `status` varchar(10) NOT NULL DEFAULT 'draft',
  `konten_hash` char(32) DEFAULT NULL,
  `jumlah_terkirim` int(11) NOT NULL DEFAULT 0,
  `terbit_at` datetime DEFAULT NULL,
  `dikirim_at` datetime DEFAULT NULL,
  `dibuat_oleh` int(11) DEFAULT NULL,
  `diubah_oleh` int(11) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_ann_kunci` (`kunci`),
  KEY `idx_ann_status` (`status`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `announcements` WRITE;
/*!40000 ALTER TABLE `announcements` DISABLE KEYS */;
/*!40000 ALTER TABLE `announcements` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `app_settings`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `app_settings` (
  `k` varchar(60) NOT NULL,
  `v` text DEFAULT NULL,
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`k`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `app_settings` WRITE;
/*!40000 ALTER TABLE `app_settings` DISABLE KEYS */;
INSERT INTO `app_settings` VALUES ('feature_schema_version','20261201-1','2026-12-16 03:47:04');
INSERT INTO `app_settings` VALUES ('ops_schema_version','3','2026-12-15 14:40:36');
INSERT INTO `app_settings` VALUES ('parfum_schema_version','2026121602','2026-12-17 03:13:34');
/*!40000 ALTER TABLE `app_settings` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `app_settings_draft`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `app_settings_draft` (
  `k` varchar(60) NOT NULL,
  `v` text DEFAULT NULL,
  `updated_by` varchar(60) DEFAULT NULL,
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`k`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `app_settings_draft` WRITE;
/*!40000 ALTER TABLE `app_settings_draft` DISABLE KEYS */;
/*!40000 ALTER TABLE `app_settings_draft` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `blog_categories`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `blog_categories` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `nama` varchar(60) NOT NULL,
  `slug` varchar(80) NOT NULL,
  `urutan` int(11) NOT NULL DEFAULT 0,
  `aktif` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_blogcat_nama` (`nama`),
  UNIQUE KEY `uq_blogcat_slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `blog_categories` WRITE;
/*!40000 ALTER TABLE `blog_categories` DISABLE KEYS */;
INSERT INTO `blog_categories` VALUES (1,'Panduan Aroma','panduan-aroma',1,1,'2026-12-16 03:47:04');
INSERT INTO `blog_categories` VALUES (2,'Tips & Trik','tips-trik',2,1,'2026-12-16 03:47:04');
INSERT INTO `blog_categories` VALUES (3,'Produk & Koleksi','produk-koleksi',3,1,'2026-12-16 03:47:04');
INSERT INTO `blog_categories` VALUES (4,'Berita Toko','berita-toko',4,1,'2026-12-16 03:47:04');
/*!40000 ALTER TABLE `blog_categories` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `blog_posts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `blog_posts` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `judul` varchar(200) NOT NULL,
  `slug` varchar(220) NOT NULL,
  `kategori` varchar(60) NOT NULL,
  `ringkasan` varchar(500) NOT NULL DEFAULT '',
  `isi` mediumtext NOT NULL,
  `gambar` varchar(255) DEFAULT NULL,
  `penulis` varchar(100) NOT NULL DEFAULT 'Tim Djakarta Parfum',
  `status` varchar(12) NOT NULL DEFAULT 'draft',
  `unggulan` tinyint(1) NOT NULL DEFAULT 0,
  `waktu_baca` int(11) NOT NULL DEFAULT 1,
  `published_at` datetime DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `updated_by` int(11) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_blog_slug` (`slug`),
  KEY `idx_blog_status_pub` (`status`,`published_at`),
  KEY `idx_blog_kategori` (`kategori`,`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `blog_posts` WRITE;
/*!40000 ALTER TABLE `blog_posts` DISABLE KEYS */;
INSERT INTO `blog_posts` VALUES (1,'Mengenal Keluarga Aroma Parfum','mengenal-keluarga-aroma','Panduan Aroma','Citrus, floral, woody, hingga oriental — kenali keluarga aroma agar mudah memilih parfum yang sesuai selera.','Keluarga aroma membantu mengelompokkan karakter wangi parfum. Citrus umumnya terasa segar dan ringan, floral identik dengan nuansa bunga, sedangkan woody memberi kesan hangat dan elegan.\\n\\nAroma lain seperti aquatic, fresh, musky, spicy, oriental/amber, aromatic, powdery, dan green memiliki karakter masing-masing. Satu parfum dapat memadukan lebih dari satu keluarga aroma.\\n\\nCara terbaik memilih adalah mencoba langsung. Kunjungi toko kami untuk mencoba tester pada produk yang tersedia, lalu pilih ukuran yang sesuai kebutuhan.','','Tim Djakarta Parfum','published',1,4,'2026-12-01 09:00:00',NULL,NULL,'2026-12-16 03:47:04',NULL);
INSERT INTO `blog_posts` VALUES (2,'Parfum Refill atau Parfum Botol? Ini Perbedaannya','refill-atau-botol','Panduan Aroma','Bingung memilih antara isi ulang dan kemasan botol? Simak perbedaan format penjualan di Djakarta Parfum.','Parfum refill adalah isi ulang yang disiapkan toko sesuai ukuran dan opsi racikan yang tersedia pada produk tersebut. Harga dan stok ditentukan per varian.\\n\\nParfum botol/kemasan dijual dalam kemasan produk dengan ukuran atau SKU yang tersedia. Pilihan varian mengikuti ukuran resmi produk.\\n\\nPada halaman produk, hanya opsi yang benar-benar tersedia yang ditampilkan, sehingga Anda tidak salah memesan.','','Tim Djakarta Parfum','published',0,4,'2026-12-05 09:00:00',NULL,NULL,'2026-12-16 03:47:04',NULL);
INSERT INTO `blog_posts` VALUES (3,'Tips Menyimpan Parfum agar Tetap Terjaga','tips-menyimpan-parfum','Tips & Trik','Simpan parfum dengan benar agar kualitas aromanya terjaga lebih lama.','Simpan parfum di tempat sejuk dan kering, jauh dari paparan sinar matahari langsung dan perubahan suhu yang ekstrem.\\n\\nPastikan tutup botol selalu rapat setelah digunakan. Kamar mandi yang lembap sebaiknya dihindari.\\n\\nJika ragu, tanyakan kepada kami di toko mengenai cara penyimpanan yang sesuai untuk produk Anda.','','Tim Djakarta Parfum','published',0,3,'2026-12-10 09:00:00',NULL,NULL,'2026-12-16 03:47:04',NULL);
/*!40000 ALTER TABLE `blog_posts` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `brands`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `brands` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `nama` varchar(100) NOT NULL,
  `slug` varchar(100) NOT NULL,
  `logo` varchar(255) DEFAULT NULL,
  `deskripsi` text DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `urutan` int(11) NOT NULL DEFAULT 0,
  `banner` varchar(120) DEFAULT NULL,
  `tagline` varchar(160) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_brand_slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `brands` WRITE;
/*!40000 ALTER TABLE `brands` DISABLE KEYS */;
/*!40000 ALTER TABLE `brands` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `categories`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `categories` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `nama` varchar(100) NOT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  `gambar` varchar(255) DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `urutan` int(11) NOT NULL DEFAULT 0,
  `slug` varchar(60) DEFAULT NULL,
  `deskripsi` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `categories` WRITE;
/*!40000 ALTER TABLE `categories` DISABLE KEYS */;
/*!40000 ALTER TABLE `categories` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `collections`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `collections` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `nama` varchar(60) NOT NULL,
  `slug` varchar(60) NOT NULL,
  `deskripsi` varchar(255) DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `urutan` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_collection_slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `collections` WRITE;
/*!40000 ALTER TABLE `collections` DISABLE KEYS */;
/*!40000 ALTER TABLE `collections` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `contact_messages`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `contact_messages` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) DEFAULT NULL,
  `nama` varchar(100) NOT NULL,
  `email` varchar(150) NOT NULL,
  `subjek` varchar(150) NOT NULL,
  `pesan` text NOT NULL,
  `status` varchar(12) NOT NULL DEFAULT 'baru',
  `ip_hash` char(64) DEFAULT NULL,
  `catatan_admin` text DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `dibaca_at` datetime DEFAULT NULL,
  `dibaca_oleh` int(11) DEFAULT NULL,
  `dibalas_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_cm_status` (`status`,`created_at`),
  KEY `idx_cm_email` (`email`),
  KEY `idx_cm_ip` (`ip_hash`,`created_at`),
  KEY `idx_cm_user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `contact_messages` WRITE;
/*!40000 ALTER TABLE `contact_messages` DISABLE KEYS */;
/*!40000 ALTER TABLE `contact_messages` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `contact_replies`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `contact_replies` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `message_id` int(11) NOT NULL,
  `admin_id` int(11) DEFAULT NULL,
  `admin_nama` varchar(60) DEFAULT NULL,
  `isi` text NOT NULL,
  `email_status` varchar(14) NOT NULL DEFAULT 'tidak_dikirim',
  `email_error` varchar(255) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_cr_message` (`message_id`,`id`),
  CONSTRAINT `fk_cr_message` FOREIGN KEY (`message_id`) REFERENCES `contact_messages` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `contact_replies` WRITE;
/*!40000 ALTER TABLE `contact_replies` DISABLE KEYS */;
/*!40000 ALTER TABLE `contact_replies` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `crm_interactions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `crm_interactions` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) DEFAULT NULL,
  `lead_id` int(11) DEFAULT NULL,
  `jenis` varchar(16) NOT NULL DEFAULT 'Catatan',
  `ringkasan` varchar(500) NOT NULL,
  `admin_id` int(11) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_ci_user` (`user_id`,`id`),
  KEY `idx_ci_lead` (`lead_id`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `crm_interactions` WRITE;
/*!40000 ALTER TABLE `crm_interactions` DISABLE KEYS */;
/*!40000 ALTER TABLE `crm_interactions` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `crm_leads`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `crm_leads` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `nama` varchar(100) NOT NULL,
  `email` varchar(120) DEFAULT NULL,
  `telepon` varchar(25) DEFAULT NULL,
  `sumber` varchar(40) NOT NULL DEFAULT 'Lainnya',
  `status` varchar(16) NOT NULL DEFAULT 'Baru',
  `catatan` text DEFAULT NULL,
  `user_id` int(11) DEFAULT NULL,
  `dibuat_oleh` int(11) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_leads_status` (`status`),
  KEY `idx_leads_user` (`user_id`),
  KEY `idx_leads_email` (`email`),
  KEY `idx_leads_telepon` (`telepon`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `crm_leads` WRITE;
/*!40000 ALTER TABLE `crm_leads` DISABLE KEYS */;
/*!40000 ALTER TABLE `crm_leads` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `expense_history`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `expense_history` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `expense_id` int(11) NOT NULL,
  `aksi` varchar(12) NOT NULL,
  `sebelum` text DEFAULT NULL,
  `sesudah` text DEFAULT NULL,
  `admin_id` int(11) DEFAULT NULL,
  `oleh` varchar(60) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_exh_expense` (`expense_id`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `expense_history` WRITE;
/*!40000 ALTER TABLE `expense_history` DISABLE KEYS */;
/*!40000 ALTER TABLE `expense_history` ENABLE KEYS */;
UNLOCK TABLES;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_general_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'NO_AUTO_VALUE_ON_ZERO' */ ;
DELIMITER ;;
/*!50003 CREATE*/ /*!50017 */ /*!50003 TRIGGER `trg_expense_history_bu` BEFORE UPDATE ON `expense_history` FOR EACH ROW BEGIN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'expense_history bersifat audit trail: tidak boleh diubah'; END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_general_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'NO_AUTO_VALUE_ON_ZERO' */ ;
DELIMITER ;;
/*!50003 CREATE*/ /*!50017 */ /*!50003 TRIGGER `trg_expense_history_bd` BEFORE DELETE ON `expense_history` FOR EACH ROW BEGIN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'expense_history bersifat audit trail: tidak boleh dihapus'; END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
DROP TABLE IF EXISTS `expenses`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `expenses` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `tanggal` date NOT NULL,
  `kategori` varchar(40) NOT NULL DEFAULT 'Lainnya',
  `keterangan` varchar(200) NOT NULL,
  `jumlah` decimal(12,2) NOT NULL DEFAULT 0.00,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `dibuat_oleh` int(11) DEFAULT NULL,
  `is_void` tinyint(1) NOT NULL DEFAULT 0,
  `void_reason` varchar(255) DEFAULT NULL,
  `bukti` varchar(120) DEFAULT NULL,
  `updated_by` int(11) DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `void_at` datetime DEFAULT NULL,
  `void_by` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_expenses_tanggal` (`tanggal`),
  KEY `idx_expenses_kategori` (`kategori`,`tanggal`),
  KEY `idx_expenses_void` (`is_void`,`tanggal`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `expenses` WRITE;
/*!40000 ALTER TABLE `expenses` DISABLE KEYS */;
/*!40000 ALTER TABLE `expenses` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `frequent_items`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `frequent_items` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `id_user` int(11) NOT NULL,
  `id_produk` int(11) NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_freq` (`id_user`,`id_produk`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `frequent_items` WRITE;
/*!40000 ALTER TABLE `frequent_items` DISABLE KEYS */;
/*!40000 ALTER TABLE `frequent_items` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `notifications`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `notifications` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `id_user` int(11) NOT NULL,
  `id_order` int(11) DEFAULT NULL,
  `jenis` varchar(40) NOT NULL,
  `judul` varchar(150) NOT NULL,
  `pesan` varchar(500) NOT NULL,
  `link` varchar(255) DEFAULT NULL,
  `dibaca` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `id_pengumuman` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_notif_user_ann` (`id_user`,`id_pengumuman`),
  KEY `idx_notifications_user_read` (`id_user`,`dibaca`,`id`),
  KEY `idx_notifications_order` (`id_order`),
  KEY `idx_notif_user_read` (`id_user`,`dibaca`,`id`),
  KEY `idx_notif_user_order` (`id_user`,`id_order`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `notifications` WRITE;
/*!40000 ALTER TABLE `notifications` DISABLE KEYS */;
/*!40000 ALTER TABLE `notifications` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `order_items`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `order_items` (
  `id_item` int(11) NOT NULL AUTO_INCREMENT,
  `id_order` int(11) NOT NULL,
  `id_produk` int(11) NOT NULL,
  `nama_produk` varchar(200) NOT NULL,
  `harga_satuan` decimal(12,2) NOT NULL,
  `qty` int(11) NOT NULL,
  `subtotal` decimal(12,2) NOT NULL,
  `is_loyalty_reward` tinyint(1) NOT NULL DEFAULT 0,
  `harga_normal` decimal(12,2) DEFAULT NULL,
  `loyalty_reward_id` int(11) DEFAULT NULL,
  `id_variant` int(11) DEFAULT NULL,
  `sku` varchar(40) DEFAULT NULL,
  `varian_label` varchar(255) DEFAULT NULL,
  `brand_nama` varchar(100) DEFAULT NULL,
  `volume_ml` int(11) DEFAULT NULL,
  `stok_dipotong` int(11) NOT NULL DEFAULT 0,
  `satuan_stok` varchar(4) NOT NULL DEFAULT 'pcs',
  PRIMARY KEY (`id_item`),
  KEY `id_order` (`id_order`),
  KEY `idx_oi_order` (`id_order`),
  KEY `idx_oi_produk` (`id_produk`),
  CONSTRAINT `order_items_ibfk_1` FOREIGN KEY (`id_order`) REFERENCES `orders` (`id_order`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `order_items` WRITE;
/*!40000 ALTER TABLE `order_items` DISABLE KEYS */;
/*!40000 ALTER TABLE `order_items` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `order_status_history`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `order_status_history` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `order_id` int(11) NOT NULL,
  `status_lama` varchar(40) DEFAULT NULL,
  `status_baru` varchar(40) NOT NULL,
  `oleh` varchar(60) DEFAULT NULL,
  `catatan` varchar(255) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_osh_order` (`order_id`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `order_status_history` WRITE;
/*!40000 ALTER TABLE `order_status_history` DISABLE KEYS */;
/*!40000 ALTER TABLE `order_status_history` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `orders`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `orders` (
  `id_order` int(11) NOT NULL AUTO_INCREMENT,
  `id_user` int(11) NOT NULL,
  `kode_pesanan` varchar(20) NOT NULL,
  `nama_penerima` varchar(150) NOT NULL,
  `no_hp` varchar(25) NOT NULL,
  `alamat_pengiriman` text NOT NULL,
  `metode_pengiriman` varchar(30) NOT NULL,
  `label_pengiriman` varchar(100) NOT NULL,
  `ongkir` decimal(12,2) NOT NULL DEFAULT 0.00,
  `metode_pembayaran` varchar(40) NOT NULL DEFAULT 'COD',
  `catatan` text DEFAULT NULL,
  `subtotal_produk` decimal(12,2) NOT NULL DEFAULT 0.00,
  `total_bayar` decimal(12,2) NOT NULL DEFAULT 0.00,
  `status` varchar(40) NOT NULL DEFAULT 'Menunggu',
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `tipe_pesanan` varchar(10) NOT NULL DEFAULT 'delivery',
  `stok_dikurangi` tinyint(1) NOT NULL DEFAULT 1,
  `updated_at` datetime DEFAULT NULL,
  `completed_at` datetime DEFAULT NULL,
  `cancelled_at` datetime DEFAULT NULL,
  `cancel_reason` varchar(255) DEFAULT NULL,
  `loyalty_value` decimal(12,2) NOT NULL DEFAULT 0.00,
  `loyalty_reward_id` int(11) DEFAULT NULL,
  `loyalty_member_id` varchar(20) DEFAULT NULL,
  `loyalty_discount` decimal(12,2) NOT NULL DEFAULT 0.00,
  `voucher_id` int(11) DEFAULT NULL,
  `voucher_code` varchar(40) DEFAULT NULL,
  `voucher_discount` decimal(12,2) NOT NULL DEFAULT 0.00,
  `is_demo` tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id_order`),
  UNIQUE KEY `kode_pesanan` (`kode_pesanan`),
  KEY `idx_orders_status` (`status`),
  KEY `idx_orders_user` (`id_user`),
  KEY `idx_orders_created` (`created_at`),
  KEY `idx_orders_status_created` (`status`,`created_at`),
  KEY `idx_orders_voucher` (`voucher_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `orders` WRITE;
/*!40000 ALTER TABLE `orders` DISABLE KEYS */;
/*!40000 ALTER TABLE `orders` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `payment_history`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `payment_history` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `payment_id` int(11) NOT NULL,
  `order_id` int(11) DEFAULT NULL,
  `status_lama` varchar(30) DEFAULT NULL,
  `status_baru` varchar(30) NOT NULL,
  `oleh` varchar(60) DEFAULT NULL,
  `catatan` varchar(255) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `admin_id` int(11) DEFAULT NULL,
  `ip` varchar(45) DEFAULT NULL,
  `aksi` varchar(30) DEFAULT NULL,
  `jumlah_dibayar` decimal(12,2) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_ph_payment` (`payment_id`,`id`),
  KEY `idx_ph_order` (`order_id`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `payment_history` WRITE;
/*!40000 ALTER TABLE `payment_history` DISABLE KEYS */;
/*!40000 ALTER TABLE `payment_history` ENABLE KEYS */;
UNLOCK TABLES;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_general_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'NO_AUTO_VALUE_ON_ZERO' */ ;
DELIMITER ;;
/*!50003 CREATE*/ /*!50017 */ /*!50003 TRIGGER `trg_payment_history_bu` BEFORE UPDATE ON `payment_history` FOR EACH ROW BEGIN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'payment_history bersifat audit trail: tidak boleh diubah'; END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_general_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'NO_AUTO_VALUE_ON_ZERO' */ ;
DELIMITER ;;
/*!50003 CREATE*/ /*!50017 */ /*!50003 TRIGGER `trg_payment_history_bd` BEFORE DELETE ON `payment_history` FOR EACH ROW BEGIN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'payment_history bersifat audit trail: tidak boleh dihapus'; END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
DROP TABLE IF EXISTS `payment_methods`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `payment_methods` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `kode` varchar(30) NOT NULL,
  `label` varchar(100) NOT NULL,
  `jenis` varchar(20) NOT NULL DEFAULT 'Transfer Bank',
  `nama_akun` varchar(100) DEFAULT NULL,
  `nomor_akun` varchar(60) DEFAULT NULL,
  `instruksi` varchar(500) NOT NULL DEFAULT '',
  `icon` varchar(40) NOT NULL DEFAULT 'bi-bank',
  `aktif` tinyint(1) NOT NULL DEFAULT 1,
  `urutan` int(11) NOT NULL DEFAULT 0,
  `is_system` tinyint(1) NOT NULL DEFAULT 0,
  `created_by` int(11) DEFAULT NULL,
  `updated_by` int(11) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_pm_kode` (`kode`),
  KEY `idx_pm_aktif` (`aktif`,`urutan`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `payment_methods` WRITE;
/*!40000 ALTER TABLE `payment_methods` DISABLE KEYS */;
INSERT INTO `payment_methods` VALUES (1,'cod','Bayar di Tempat (COD)','COD',NULL,NULL,'Bayar tunai saat pesanan diterima. Pembayaran dicatat lunas setelah dikonfirmasi toko.','bi-cash-coin',1,1,1,NULL,NULL,'2026-11-12 19:02:39',NULL);
INSERT INTO `payment_methods` VALUES (2,'qris','QRIS','QRIS',NULL,NULL,'Scan barcode QRIS dengan e-wallet atau m-banking apa pun (OVO, DANA, GoPay, ShopeePay, LinkAja, BCA mobile, dll).','bi-qr-code-scan',1,2,1,NULL,NULL,'2026-11-12 19:02:39',NULL);
/*!40000 ALTER TABLE `payment_methods` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `payments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `payments` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `order_id` int(11) DEFAULT NULL,
  `kode_pesanan` varchar(40) NOT NULL,
  `nama_pembayar` varchar(120) NOT NULL,
  `metode` varchar(40) NOT NULL,
  `jumlah` decimal(12,2) NOT NULL DEFAULT 0.00,
  `status` varchar(20) NOT NULL DEFAULT 'Menunggu',
  `catatan` varchar(255) DEFAULT NULL,
  `paid_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `channel` varchar(30) DEFAULT NULL,
  `bukti` varchar(120) DEFAULT NULL,
  `bukti_at` datetime DEFAULT NULL,
  `verified_by` int(11) DEFAULT NULL,
  `verified_at` datetime DEFAULT NULL,
  `refund_total` decimal(12,2) NOT NULL DEFAULT 0.00,
  `is_void` tinyint(1) NOT NULL DEFAULT 0,
  `jumlah_dibayar` decimal(12,2) DEFAULT NULL,
  `referensi` varchar(80) DEFAULT NULL,
  `metode_kode` varchar(30) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_payments_order` (`order_id`),
  KEY `idx_payments_status` (`status`),
  KEY `idx_payments_created` (`created_at`),
  KEY `idx_payments_paid` (`paid_at`),
  CONSTRAINT `fk_payments_order` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id_order`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `payments` WRITE;
/*!40000 ALTER TABLE `payments` DISABLE KEYS */;
/*!40000 ALTER TABLE `payments` ENABLE KEYS */;
UNLOCK TABLES;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_general_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'NO_AUTO_VALUE_ON_ZERO' */ ;
DELIMITER ;;
/*!50003 CREATE*/ /*!50017 */ /*!50003 TRIGGER `trg_payments_bd` BEFORE DELETE ON `payments` FOR EACH ROW BEGIN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Transaksi pembayaran tidak boleh dihapus permanen (gunakan void/status)'; END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
DROP TABLE IF EXISTS `product_audiences`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `product_audiences` (
  `product_id` int(11) NOT NULL,
  `audience` varchar(10) NOT NULL,
  PRIMARY KEY (`product_id`,`audience`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `product_audiences` WRITE;
/*!40000 ALTER TABLE `product_audiences` DISABLE KEYS */;
/*!40000 ALTER TABLE `product_audiences` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `product_collections`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `product_collections` (
  `product_id` int(11) NOT NULL,
  `collection_id` int(11) NOT NULL,
  PRIMARY KEY (`product_id`,`collection_id`),
  KEY `idx_pc_col` (`collection_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `product_collections` WRITE;
/*!40000 ALTER TABLE `product_collections` DISABLE KEYS */;
/*!40000 ALTER TABLE `product_collections` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `product_images`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `product_images` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `product_id` int(11) NOT NULL,
  `image_path` varchar(255) NOT NULL,
  `alt_text` varchar(160) DEFAULT NULL,
  `urutan` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `idx_pi_product` (`product_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `product_images` WRITE;
/*!40000 ALTER TABLE `product_images` DISABLE KEYS */;
/*!40000 ALTER TABLE `product_images` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `product_option_groups`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `product_option_groups` (
  `product_id` int(11) NOT NULL,
  `option_group` varchar(24) NOT NULL,
  `is_required` tinyint(1) NOT NULL DEFAULT 1,
  `is_multi` tinyint(1) NOT NULL DEFAULT 0,
  `group_order` int(11) NOT NULL DEFAULT 0,
  `label` varchar(60) NOT NULL DEFAULT '',
  `input_type` varchar(10) NOT NULL DEFAULT 'single',
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `sort_order` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`product_id`,`option_group`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `product_option_groups` WRITE;
/*!40000 ALTER TABLE `product_option_groups` DISABLE KEYS */;
/*!40000 ALTER TABLE `product_option_groups` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `product_options`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `product_options` (
  `product_id` int(11) NOT NULL,
  `option_group` varchar(24) NOT NULL,
  `option_value` varchar(60) NOT NULL,
  `price_delta` decimal(10,2) NOT NULL DEFAULT 0.00,
  PRIMARY KEY (`product_id`,`option_group`,`option_value`),
  KEY `product_id` (`product_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `product_options` WRITE;
/*!40000 ALTER TABLE `product_options` DISABLE KEYS */;
/*!40000 ALTER TABLE `product_options` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `product_scents`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `product_scents` (
  `product_id` int(11) NOT NULL,
  `scent_id` int(11) NOT NULL,
  PRIMARY KEY (`product_id`,`scent_id`),
  KEY `idx_ps_scent` (`scent_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `product_scents` WRITE;
/*!40000 ALTER TABLE `product_scents` DISABLE KEYS */;
/*!40000 ALTER TABLE `product_scents` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `product_variants`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `product_variants` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `product_id` int(11) NOT NULL,
  `sku` varchar(40) NOT NULL,
  `label` varchar(120) NOT NULL DEFAULT '',
  `volume_ml` int(11) DEFAULT NULL,
  `solvent_type` varchar(12) DEFAULT NULL,
  `concentration_tier` varchar(24) DEFAULT NULL,
  `harga` decimal(12,2) NOT NULL DEFAULT 0.00,
  `stok` int(11) NOT NULL DEFAULT 0,
  `stock_unit` varchar(4) NOT NULL DEFAULT 'pcs',
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `urutan` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_variant_sku` (`sku`),
  KEY `idx_pv_product` (`product_id`,`is_active`),
  CONSTRAINT `fk_pv_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `product_variants` WRITE;
/*!40000 ALTER TABLE `product_variants` DISABLE KEYS */;
/*!40000 ALTER TABLE `product_variants` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `products`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `products` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `category_id` int(11) DEFAULT NULL,
  `nama` varchar(150) NOT NULL,
  `harga` decimal(10,2) NOT NULL,
  `stok` int(11) DEFAULT 0,
  `gambar` varchar(255) DEFAULT NULL,
  `deskripsi` text DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `tersedia` tinyint(1) NOT NULL DEFAULT 1,
  `stok_minimum` int(11) NOT NULL DEFAULT 10,
  `deleted_at` datetime DEFAULT NULL,
  `promo_aktif` tinyint(1) NOT NULL DEFAULT 0,
  `promo_persen` decimal(5,2) NOT NULL DEFAULT 0.00,
  `promo_harga` decimal(10,2) DEFAULT NULL,
  `promo_mulai` datetime DEFAULT NULL,
  `promo_berakhir` datetime DEFAULT NULL,
  `promo_syarat` varchar(500) DEFAULT NULL,
  `promo_draft` tinyint(1) NOT NULL DEFAULT 0,
  `label_menu` varchar(20) DEFAULT NULL,
  `brand_id` int(11) DEFAULT NULL,
  `format_jual` varchar(10) NOT NULL DEFAULT 'botol',
  `concentration` varchar(24) DEFAULT NULL,
  `notes_aroma` text DEFAULT NULL,
  `tester_tersedia` tinyint(1) NOT NULL DEFAULT 0,
  `is_best_seller` tinyint(1) NOT NULL DEFAULT 0,
  `is_new_arrival` tinyint(1) NOT NULL DEFAULT 0,
  `is_recommended` tinyint(1) NOT NULL DEFAULT 0,
  `catatan_internal` text DEFAULT NULL,
  `is_demo` tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `category_id` (`category_id`),
  KEY `idx_products_active` (`is_active`,`deleted_at`),
  CONSTRAINT `products_ibfk_1` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `products` WRITE;
/*!40000 ALTER TABLE `products` DISABLE KEYS */;
/*!40000 ALTER TABLE `products` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `promotions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `promotions` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `product_id` int(11) NOT NULL,
  `nama_promosi` varchar(150) NOT NULL,
  `deskripsi` text DEFAULT NULL,
  `diskon_persen` decimal(5,2) NOT NULL,
  `tanggal_mulai` datetime NOT NULL,
  `tanggal_selesai` datetime NOT NULL,
  `status` tinyint(1) NOT NULL DEFAULT 1,
  `is_hero` tinyint(1) NOT NULL DEFAULT 1,
  `urutan_hero` int(11) NOT NULL DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `is_demo` tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `fk_promotions_product` (`product_id`),
  CONSTRAINT `fk_promotions_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `promotions` WRITE;
/*!40000 ALTER TABLE `promotions` DISABLE KEYS */;
/*!40000 ALTER TABLE `promotions` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `qris_transactions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `qris_transactions` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `order_id` int(11) NOT NULL,
  `payment_id` int(11) DEFAULT NULL,
  `kode_pesanan` varchar(40) NOT NULL,
  `amount` decimal(12,2) NOT NULL,
  `mode` varchar(12) NOT NULL DEFAULT 'payload',
  `provider` varchar(20) DEFAULT NULL,
  `referensi` varchar(40) NOT NULL,
  `provider_ref` varchar(100) DEFAULT NULL,
  `qr_string` text NOT NULL,
  `status` varchar(12) NOT NULL DEFAULT 'aktif',
  `expires_at` datetime DEFAULT NULL,
  `paid_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_qt_referensi` (`referensi`),
  KEY `idx_qt_order` (`order_id`,`status`,`id`),
  KEY `idx_qt_provider_ref` (`provider_ref`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `qris_transactions` WRITE;
/*!40000 ALTER TABLE `qris_transactions` DISABLE KEYS */;
/*!40000 ALTER TABLE `qris_transactions` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `refund_history`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `refund_history` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `refund_id` int(11) NOT NULL,
  `status_lama` varchar(12) DEFAULT NULL,
  `status_baru` varchar(12) NOT NULL,
  `oleh` varchar(60) DEFAULT NULL,
  `admin_id` int(11) DEFAULT NULL,
  `catatan` varchar(500) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_rfh_refund` (`refund_id`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `refund_history` WRITE;
/*!40000 ALTER TABLE `refund_history` DISABLE KEYS */;
/*!40000 ALTER TABLE `refund_history` ENABLE KEYS */;
UNLOCK TABLES;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_general_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'NO_AUTO_VALUE_ON_ZERO' */ ;
DELIMITER ;;
/*!50003 CREATE*/ /*!50017 */ /*!50003 TRIGGER `trg_refund_history_bu` BEFORE UPDATE ON `refund_history` FOR EACH ROW BEGIN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'refund_history bersifat audit trail: tidak boleh diubah'; END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_general_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'NO_AUTO_VALUE_ON_ZERO' */ ;
DELIMITER ;;
/*!50003 CREATE*/ /*!50017 */ /*!50003 TRIGGER `trg_refund_history_bd` BEFORE DELETE ON `refund_history` FOR EACH ROW BEGIN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'refund_history bersifat audit trail: tidak boleh dihapus'; END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
DROP TABLE IF EXISTS `refunds`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `refunds` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `return_id` int(11) DEFAULT NULL,
  `order_id` int(11) NOT NULL,
  `payment_id` int(11) DEFAULT NULL,
  `jumlah` decimal(12,2) NOT NULL,
  `metode` varchar(40) NOT NULL DEFAULT 'Manual',
  `catatan` varchar(255) DEFAULT NULL,
  `admin_id` int(11) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `kode_refund` varchar(24) DEFAULT NULL,
  `status` varchar(12) NOT NULL DEFAULT 'Menunggu',
  `sumber` varchar(12) NOT NULL DEFAULT 'retur',
  `alasan` varchar(255) DEFAULT NULL,
  `diajukan_at` datetime DEFAULT NULL,
  `disetujui_at` datetime DEFAULT NULL,
  `disetujui_oleh` int(11) DEFAULT NULL,
  `diproses_at` datetime DEFAULT NULL,
  `diproses_oleh` int(11) DEFAULT NULL,
  `selesai_at` datetime DEFAULT NULL,
  `referensi` varchar(80) DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_refunds_return` (`return_id`),
  UNIQUE KEY `uq_refunds_kode` (`kode_refund`),
  KEY `idx_refunds_order` (`order_id`),
  KEY `idx_refunds_created` (`created_at`),
  KEY `idx_refunds_status` (`status`,`selesai_at`),
  KEY `idx_refunds_payment` (`payment_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `refunds` WRITE;
/*!40000 ALTER TABLE `refunds` DISABLE KEYS */;
/*!40000 ALTER TABLE `refunds` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `return_history`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `return_history` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `return_id` int(11) NOT NULL,
  `status_lama` varchar(20) DEFAULT NULL,
  `status_baru` varchar(20) NOT NULL,
  `oleh` varchar(60) DEFAULT NULL,
  `catatan` varchar(500) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_rh_return` (`return_id`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `return_history` WRITE;
/*!40000 ALTER TABLE `return_history` DISABLE KEYS */;
/*!40000 ALTER TABLE `return_history` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `return_items`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `return_items` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `return_id` int(11) NOT NULL,
  `order_item_id` int(11) NOT NULL,
  `product_id` int(11) DEFAULT NULL,
  `nama_produk` varchar(200) NOT NULL,
  `qty` int(11) NOT NULL,
  `harga_satuan` decimal(12,2) NOT NULL,
  `product_pengganti_id` int(11) DEFAULT NULL,
  `restocked` tinyint(1) NOT NULL DEFAULT 0,
  `pengganti_dikeluarkan` tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `idx_ri_return` (`return_id`),
  CONSTRAINT `fk_ri_return` FOREIGN KEY (`return_id`) REFERENCES `returns` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `return_items` WRITE;
/*!40000 ALTER TABLE `return_items` DISABLE KEYS */;
/*!40000 ALTER TABLE `return_items` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `returns`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `returns` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `kode_retur` varchar(24) NOT NULL,
  `order_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `jenis` varchar(12) NOT NULL DEFAULT 'refund',
  `alasan` varchar(60) NOT NULL,
  `deskripsi` text DEFAULT NULL,
  `bukti_foto` varchar(120) DEFAULT NULL,
  `status` varchar(20) NOT NULL DEFAULT 'Diajukan',
  `refund_status` varchar(16) NOT NULL DEFAULT 'Tidak Ada',
  `jumlah_refund` decimal(12,2) NOT NULL DEFAULT 0.00,
  `catatan_admin` varchar(500) DEFAULT NULL,
  `diproses_oleh` int(11) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT NULL,
  `kondisi_barang` varchar(24) NOT NULL DEFAULT 'Belum Diperiksa',
  `diverifikasi_at` datetime DEFAULT NULL,
  `diverifikasi_oleh` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_returns_kode` (`kode_retur`),
  KEY `idx_returns_order` (`order_id`),
  KEY `idx_returns_status` (`status`),
  KEY `idx_returns_user` (`user_id`),
  CONSTRAINT `fk_returns_order` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id_order`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `returns` WRITE;
/*!40000 ALTER TABLE `returns` DISABLE KEYS */;
/*!40000 ALTER TABLE `returns` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `role_permissions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `role_permissions` (
  `role_key` varchar(30) NOT NULL,
  `permission` varchar(40) NOT NULL,
  PRIMARY KEY (`role_key`,`permission`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `role_permissions` WRITE;
/*!40000 ALTER TABLE `role_permissions` DISABLE KEYS */;
INSERT INTO `role_permissions` VALUES ('administrator','aktivitas.edit');
INSERT INTO `role_permissions` VALUES ('administrator','aktivitas.view');
INSERT INTO `role_permissions` VALUES ('administrator','analitik.edit');
INSERT INTO `role_permissions` VALUES ('administrator','analitik.view');
INSERT INTO `role_permissions` VALUES ('administrator','blog.edit');
INSERT INTO `role_permissions` VALUES ('administrator','blog.view');
INSERT INTO `role_permissions` VALUES ('administrator','crm.edit');
INSERT INTO `role_permissions` VALUES ('administrator','crm.view');
INSERT INTO `role_permissions` VALUES ('administrator','dashboard.edit');
INSERT INTO `role_permissions` VALUES ('administrator','dashboard.view');
INSERT INTO `role_permissions` VALUES ('administrator','kategori.edit');
INSERT INTO `role_permissions` VALUES ('administrator','kategori.view');
INSERT INTO `role_permissions` VALUES ('administrator','laporan.edit');
INSERT INTO `role_permissions` VALUES ('administrator','laporan.view');
INSERT INTO `role_permissions` VALUES ('administrator','pelanggan.edit');
INSERT INTO `role_permissions` VALUES ('administrator','pelanggan.view');
INSERT INTO `role_permissions` VALUES ('administrator','pembayaran.edit');
INSERT INTO `role_permissions` VALUES ('administrator','pembayaran.view');
INSERT INTO `role_permissions` VALUES ('administrator','pengaturan.edit');
INSERT INTO `role_permissions` VALUES ('administrator','pengaturan.view');
INSERT INTO `role_permissions` VALUES ('administrator','pengeluaran.edit');
INSERT INTO `role_permissions` VALUES ('administrator','pengeluaran.view');
INSERT INTO `role_permissions` VALUES ('administrator','pengguna.edit');
INSERT INTO `role_permissions` VALUES ('administrator','pengguna.view');
INSERT INTO `role_permissions` VALUES ('administrator','pengiriman.edit');
INSERT INTO `role_permissions` VALUES ('administrator','pengiriman.view');
INSERT INTO `role_permissions` VALUES ('administrator','pengumuman.edit');
INSERT INTO `role_permissions` VALUES ('administrator','pengumuman.view');
INSERT INTO `role_permissions` VALUES ('administrator','pesan.edit');
INSERT INTO `role_permissions` VALUES ('administrator','pesan.view');
INSERT INTO `role_permissions` VALUES ('administrator','pesanan.edit');
INSERT INTO `role_permissions` VALUES ('administrator','pesanan.view');
INSERT INTO `role_permissions` VALUES ('administrator','produk.edit');
INSERT INTO `role_permissions` VALUES ('administrator','produk.view');
INSERT INTO `role_permissions` VALUES ('administrator','promo.edit');
INSERT INTO `role_permissions` VALUES ('administrator','promo.view');
INSERT INTO `role_permissions` VALUES ('administrator','retur.edit');
INSERT INTO `role_permissions` VALUES ('administrator','retur.view');
INSERT INTO `role_permissions` VALUES ('administrator','stok.edit');
INSERT INTO `role_permissions` VALUES ('administrator','stok.view');
INSERT INTO `role_permissions` VALUES ('administrator','testimoni.edit');
INSERT INTO `role_permissions` VALUES ('administrator','testimoni.view');
INSERT INTO `role_permissions` VALUES ('administrator','voucher.edit');
INSERT INTO `role_permissions` VALUES ('administrator','voucher.view');
INSERT INTO `role_permissions` VALUES ('staff_pelanggan','blog.edit');
INSERT INTO `role_permissions` VALUES ('staff_pelanggan','blog.view');
INSERT INTO `role_permissions` VALUES ('staff_pelanggan','crm.edit');
INSERT INTO `role_permissions` VALUES ('staff_pelanggan','crm.view');
INSERT INTO `role_permissions` VALUES ('staff_pelanggan','dashboard.view');
INSERT INTO `role_permissions` VALUES ('staff_pelanggan','pelanggan.edit');
INSERT INTO `role_permissions` VALUES ('staff_pelanggan','pelanggan.view');
INSERT INTO `role_permissions` VALUES ('staff_pelanggan','pengumuman.edit');
INSERT INTO `role_permissions` VALUES ('staff_pelanggan','pengumuman.view');
INSERT INTO `role_permissions` VALUES ('staff_pelanggan','pesan.edit');
INSERT INTO `role_permissions` VALUES ('staff_pelanggan','pesan.view');
INSERT INTO `role_permissions` VALUES ('staff_pelanggan','pesanan.view');
INSERT INTO `role_permissions` VALUES ('staff_pelanggan','testimoni.edit');
INSERT INTO `role_permissions` VALUES ('staff_pelanggan','testimoni.view');
INSERT INTO `role_permissions` VALUES ('staff_pembayaran','dashboard.view');
INSERT INTO `role_permissions` VALUES ('staff_pembayaran','laporan.view');
INSERT INTO `role_permissions` VALUES ('staff_pembayaran','pembayaran.edit');
INSERT INTO `role_permissions` VALUES ('staff_pembayaran','pembayaran.view');
INSERT INTO `role_permissions` VALUES ('staff_pembayaran','pengeluaran.edit');
INSERT INTO `role_permissions` VALUES ('staff_pembayaran','pengeluaran.view');
INSERT INTO `role_permissions` VALUES ('staff_pembayaran','pesanan.view');
INSERT INTO `role_permissions` VALUES ('staff_pembayaran','retur.view');
INSERT INTO `role_permissions` VALUES ('staff_pembayaran','voucher.view');
INSERT INTO `role_permissions` VALUES ('staff_pesanan','dashboard.view');
INSERT INTO `role_permissions` VALUES ('staff_pesanan','pelanggan.view');
INSERT INTO `role_permissions` VALUES ('staff_pesanan','pembayaran.view');
INSERT INTO `role_permissions` VALUES ('staff_pesanan','pengiriman.edit');
INSERT INTO `role_permissions` VALUES ('staff_pesanan','pengiriman.view');
INSERT INTO `role_permissions` VALUES ('staff_pesanan','pesan.view');
INSERT INTO `role_permissions` VALUES ('staff_pesanan','pesanan.edit');
INSERT INTO `role_permissions` VALUES ('staff_pesanan','pesanan.view');
INSERT INTO `role_permissions` VALUES ('staff_pesanan','retur.edit');
INSERT INTO `role_permissions` VALUES ('staff_pesanan','retur.view');
INSERT INTO `role_permissions` VALUES ('staff_pesanan','testimoni.view');
INSERT INTO `role_permissions` VALUES ('staff_produk','blog.view');
INSERT INTO `role_permissions` VALUES ('staff_produk','dashboard.view');
INSERT INTO `role_permissions` VALUES ('staff_produk','kategori.edit');
INSERT INTO `role_permissions` VALUES ('staff_produk','kategori.view');
INSERT INTO `role_permissions` VALUES ('staff_produk','produk.edit');
INSERT INTO `role_permissions` VALUES ('staff_produk','produk.view');
INSERT INTO `role_permissions` VALUES ('staff_produk','promo.edit');
INSERT INTO `role_permissions` VALUES ('staff_produk','promo.view');
INSERT INTO `role_permissions` VALUES ('staff_produk','stok.edit');
INSERT INTO `role_permissions` VALUES ('staff_produk','stok.view');
INSERT INTO `role_permissions` VALUES ('staff_produk','voucher.edit');
INSERT INTO `role_permissions` VALUES ('staff_produk','voucher.view');
/*!40000 ALTER TABLE `role_permissions` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `scent_families`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `scent_families` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `nama` varchar(60) NOT NULL,
  `slug` varchar(60) NOT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `urutan` int(11) NOT NULL DEFAULT 0,
  `gambar` varchar(120) DEFAULT NULL,
  `deskripsi` varchar(255) DEFAULT NULL,
  `karakter` varchar(160) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_scent_slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `scent_families` WRITE;
/*!40000 ALTER TABLE `scent_families` DISABLE KEYS */;
/*!40000 ALTER TABLE `scent_families` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `shipment_history`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `shipment_history` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `shipment_id` int(11) NOT NULL,
  `order_id` int(11) NOT NULL,
  `status` varchar(24) NOT NULL,
  `catatan` varchar(255) DEFAULT NULL,
  `admin_id` int(11) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_sh_order` (`order_id`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `shipment_history` WRITE;
/*!40000 ALTER TABLE `shipment_history` DISABLE KEYS */;
/*!40000 ALTER TABLE `shipment_history` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `shipments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `shipments` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `order_id` int(11) NOT NULL,
  `metode_kode` varchar(30) DEFAULT NULL,
  `tipe` varchar(10) NOT NULL DEFAULT 'delivery',
  `kurir` varchar(80) DEFAULT NULL,
  `no_resi` varchar(80) DEFAULT NULL,
  `estimasi` varchar(80) DEFAULT NULL,
  `status` varchar(24) NOT NULL DEFAULT 'Menunggu',
  `catatan` varchar(255) DEFAULT NULL,
  `dikirim_at` datetime DEFAULT NULL,
  `selesai_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_shipments_order` (`order_id`),
  KEY `idx_shipments_status` (`status`),
  CONSTRAINT `fk_shipments_order` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id_order`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `shipments` WRITE;
/*!40000 ALTER TABLE `shipments` DISABLE KEYS */;
/*!40000 ALTER TABLE `shipments` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `shipping_methods`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `shipping_methods` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `kode` varchar(30) NOT NULL,
  `label` varchar(100) NOT NULL,
  `tipe` varchar(10) NOT NULL DEFAULT 'delivery',
  `deskripsi` varchar(255) NOT NULL DEFAULT '',
  `estimasi` varchar(60) NOT NULL DEFAULT '',
  `biaya` decimal(12,2) NOT NULL DEFAULT 0.00,
  `biaya_bulky` decimal(12,2) DEFAULT NULL,
  `min_qty_bulky` int(11) NOT NULL DEFAULT 5,
  `icon` varchar(40) NOT NULL DEFAULT 'bi-truck',
  `aktif` tinyint(1) NOT NULL DEFAULT 1,
  `urutan` int(11) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_ship_kode` (`kode`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `shipping_methods` WRITE;
/*!40000 ALTER TABLE `shipping_methods` DISABLE KEYS */;
INSERT INTO `shipping_methods` VALUES (1,'reguler','Kurir Reguler (JNE / J&T / SiCepat)','delivery','Pengiriman standar, cocok untuk paket kecil–sedang.','2–4 hari kerja',15000.00,NULL,5,'bi-truck',1,1,'2026-11-10 07:32:44');
INSERT INTO `shipping_methods` VALUES (2,'instan','Instan / Same Day','delivery','Khusus area dalam kota, dikirim di hari yang sama.','3–6 jam',25000.00,NULL,5,'bi-lightning-charge',1,2,'2026-11-10 07:32:44');
INSERT INTO `shipping_methods` VALUES (3,'kargo','Kargo','delivery','Untuk pesanan dalam jumlah/berat besar. Lebih hemat, waktu tempuh lebih lama.','5–8 hari kerja',12000.00,10000.00,5,'bi-box-seam',1,3,'2026-11-10 07:32:44');
INSERT INTO `shipping_methods` VALUES (4,'pickup','Ambil di Toko (Pickup/Takeaway)','pickup','Ambil sendiri pesananmu di toko Djakarta Parfum tanpa ongkir.','15–30 menit',0.00,NULL,5,'bi-bag-check',1,4,'2026-11-10 07:32:44');
/*!40000 ALTER TABLE `shipping_methods` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `site_visits`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `site_visits` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `visit_date` date NOT NULL,
  `session_hash` char(64) NOT NULL,
  `user_id` int(11) DEFAULT NULL,
  `halaman` varchar(120) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_visit_day_session` (`visit_date`,`session_hash`),
  KEY `idx_visits_date` (`visit_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `site_visits` WRITE;
/*!40000 ALTER TABLE `site_visits` DISABLE KEYS */;
/*!40000 ALTER TABLE `site_visits` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `stock_movements`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `stock_movements` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `product_id` int(11) NOT NULL,
  `tipe` varchar(16) NOT NULL,
  `qty` int(11) NOT NULL,
  `stok_sebelum` int(11) NOT NULL,
  `stok_sesudah` int(11) NOT NULL,
  `ref_type` varchar(20) DEFAULT NULL,
  `ref_id` int(11) DEFAULT NULL,
  `keterangan` varchar(255) DEFAULT NULL,
  `admin_id` int(11) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `variant_id` int(11) DEFAULT NULL,
  `satuan` varchar(4) NOT NULL DEFAULT 'pcs',
  PRIMARY KEY (`id`),
  KEY `idx_sm_product` (`product_id`,`id`),
  KEY `idx_sm_ref` (`ref_type`,`ref_id`),
  KEY `idx_sm_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `stock_movements` WRITE;
/*!40000 ALTER TABLE `stock_movements` DISABLE KEYS */;
/*!40000 ALTER TABLE `stock_movements` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `store_breakfast_hours`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `store_breakfast_hours` (
  `dow` tinyint(3) unsigned NOT NULL,
  `is_available` tinyint(1) NOT NULL DEFAULT 0,
  `open_time` time DEFAULT NULL,
  `close_time` time DEFAULT NULL,
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`dow`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `store_breakfast_hours` WRITE;
/*!40000 ALTER TABLE `store_breakfast_hours` DISABLE KEYS */;
INSERT INTO `store_breakfast_hours` VALUES (1,0,NULL,NULL,'2026-12-16 03:47:04');
INSERT INTO `store_breakfast_hours` VALUES (2,1,'08:00:00','11:00:00','2026-12-16 03:47:04');
INSERT INTO `store_breakfast_hours` VALUES (3,1,'08:00:00','11:00:00','2026-12-16 03:47:04');
INSERT INTO `store_breakfast_hours` VALUES (4,1,'08:00:00','11:00:00','2026-12-16 03:47:04');
INSERT INTO `store_breakfast_hours` VALUES (5,1,'08:00:00','11:00:00','2026-12-16 03:47:04');
INSERT INTO `store_breakfast_hours` VALUES (6,0,NULL,NULL,'2026-12-16 03:47:04');
INSERT INTO `store_breakfast_hours` VALUES (7,1,'08:00:00','11:00:00','2026-12-16 03:47:04');
/*!40000 ALTER TABLE `store_breakfast_hours` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `store_hours`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `store_hours` (
  `dow` tinyint(3) unsigned NOT NULL,
  `is_open` tinyint(1) NOT NULL DEFAULT 1,
  `open_time` time DEFAULT NULL,
  `close_time` time DEFAULT NULL,
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`dow`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `store_hours` WRITE;
/*!40000 ALTER TABLE `store_hours` DISABLE KEYS */;
INSERT INTO `store_hours` VALUES (1,1,'10:00:00','22:00:00','2026-12-15 14:40:36');
INSERT INTO `store_hours` VALUES (2,1,'10:00:00','22:00:00','2026-12-15 14:40:36');
INSERT INTO `store_hours` VALUES (3,1,'10:00:00','22:00:00','2026-12-15 14:40:36');
INSERT INTO `store_hours` VALUES (4,1,'10:00:00','22:00:00','2026-12-15 14:40:36');
INSERT INTO `store_hours` VALUES (5,1,'10:00:00','22:00:00','2026-12-15 14:40:36');
INSERT INTO `store_hours` VALUES (6,1,'10:00:00','22:00:00','2026-12-15 14:40:36');
INSERT INTO `store_hours` VALUES (7,1,'10:00:00','22:00:00','2026-12-15 14:40:36');
/*!40000 ALTER TABLE `store_hours` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `store_settings`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `store_settings` (
  `k` varchar(60) NOT NULL,
  `v` text DEFAULT NULL,
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `store_settings` WRITE;
/*!40000 ALTER TABLE `store_settings` DISABLE KEYS */;
INSERT INTO `store_settings` VALUES ('ops_schema_version','3','2026-12-16 03:47:04');
INSERT INTO `store_settings` VALUES ('ops_schema_version','3','2026-12-17 03:13:34');
INSERT INTO `store_settings` VALUES ('ops_schema_version','3','2026-12-17 03:13:41');
/*!40000 ALTER TABLE `store_settings` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `store_special_days`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `store_special_days` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `date_from` date NOT NULL,
  `date_to` date NOT NULL,
  `is_open` tinyint(1) NOT NULL DEFAULT 0,
  `open_time` time DEFAULT NULL,
  `close_time` time DEFAULT NULL,
  `title` varchar(120) NOT NULL DEFAULT '',
  `message` varchar(500) NOT NULL DEFAULT '',
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_special_range` (`date_from`,`date_to`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `store_special_days` WRITE;
/*!40000 ALTER TABLE `store_special_days` DISABLE KEYS */;
/*!40000 ALTER TABLE `store_special_days` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `testimonials`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `testimonials` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `nama` varchar(120) NOT NULL,
  `rating` tinyint(4) NOT NULL DEFAULT 5,
  `isi` text NOT NULL,
  `status` varchar(20) NOT NULL DEFAULT 'Menunggu',
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `product_id` int(11) DEFAULT NULL,
  `id_user` int(11) DEFAULT NULL,
  `id_order` int(11) DEFAULT NULL,
  `is_demo` tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_testi_item` (`id_order`,`product_id`,`id_user`),
  KEY `idx_testimonials_status` (`status`),
  KEY `idx_testi_product` (`product_id`,`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `testimonials` WRITE;
/*!40000 ALTER TABLE `testimonials` DISABLE KEYS */;
/*!40000 ALTER TABLE `testimonials` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `user`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `user` (
  `id_user` int(11) NOT NULL AUTO_INCREMENT,
  `nama` varchar(100) NOT NULL,
  `alamat` varchar(255) NOT NULL,
  `username` varchar(25) NOT NULL,
  `password` varchar(255) NOT NULL,
  `email` varchar(120) DEFAULT NULL,
  `no_hp` varchar(25) DEFAULT NULL,
  `foto` varchar(120) DEFAULT NULL,
  `status` varchar(12) NOT NULL DEFAULT 'aktif',
  `last_login_at` datetime DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `is_demo` tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id_user`),
  KEY `idx_user_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `user` WRITE;
/*!40000 ALTER TABLE `user` DISABLE KEYS */;
/*!40000 ALTER TABLE `user` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `user_addresses`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `user_addresses` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `label` varchar(40) NOT NULL DEFAULT 'Rumah',
  `penerima` varchar(120) NOT NULL,
  `no_hp` varchar(25) NOT NULL,
  `alamat` varchar(255) NOT NULL,
  `kota` varchar(80) DEFAULT NULL,
  `kode_pos` varchar(10) DEFAULT NULL,
  `is_default` tinyint(1) NOT NULL DEFAULT 0,
  `is_demo` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_ua_user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `user_addresses` WRITE;
/*!40000 ALTER TABLE `user_addresses` DISABLE KEYS */;
/*!40000 ALTER TABLE `user_addresses` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `v_order_items`;
/*!50001 DROP VIEW IF EXISTS `v_order_items`*/;
SET @saved_cs_client     = @@character_set_client;
SET character_set_client = utf8mb4;
/*!50001 CREATE VIEW `v_order_items` AS SELECT
 1 AS `id`,
  1 AS `order_id`,
  1 AS `product_id`,
  1 AS `nama_produk`,
  1 AS `qty`,
  1 AS `harga_satuan`,
  1 AS `subtotal` */;
SET character_set_client = @saved_cs_client;
DROP TABLE IF EXISTS `v_orders`;
/*!50001 DROP VIEW IF EXISTS `v_orders`*/;
SET @saved_cs_client     = @@character_set_client;
SET character_set_client = utf8mb4;
/*!50001 CREATE VIEW `v_orders` AS SELECT
 1 AS `id`,
  1 AS `user_id`,
  1 AS `kode_pesanan`,
  1 AS `nama_penerima`,
  1 AS `telepon`,
  1 AS `alamat`,
  1 AS `subtotal`,
  1 AS `ongkir`,
  1 AS `diskon`,
  1 AS `total_bayar`,
  1 AS `status`,
  1 AS `catatan`,
  1 AS `created_at`,
  1 AS `is_demo` */;
SET character_set_client = @saved_cs_client;
DROP TABLE IF EXISTS `voucher_usages`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `voucher_usages` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `voucher_id` int(11) NOT NULL,
  `order_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `kode` varchar(40) NOT NULL,
  `potongan` decimal(12,2) NOT NULL DEFAULT 0.00,
  `status` varchar(12) NOT NULL DEFAULT 'dipakai',
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `released_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_vu_order` (`order_id`),
  KEY `idx_vu_voucher` (`voucher_id`,`status`),
  KEY `idx_vu_user` (`voucher_id`,`user_id`,`status`),
  CONSTRAINT `fk_vu_voucher` FOREIGN KEY (`voucher_id`) REFERENCES `vouchers` (`id`) ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `voucher_usages` WRITE;
/*!40000 ALTER TABLE `voucher_usages` DISABLE KEYS */;
/*!40000 ALTER TABLE `voucher_usages` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `vouchers`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `vouchers` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `kode` varchar(40) NOT NULL,
  `nama` varchar(120) NOT NULL,
  `deskripsi` varchar(500) DEFAULT NULL,
  `jenis` varchar(10) NOT NULL DEFAULT 'persen',
  `nilai` decimal(12,2) NOT NULL DEFAULT 0.00,
  `min_transaksi` decimal(12,2) NOT NULL DEFAULT 0.00,
  `maks_potongan` decimal(12,2) DEFAULT NULL,
  `kuota` int(11) DEFAULT NULL,
  `batas_per_user` int(11) NOT NULL DEFAULT 1,
  `terpakai` int(11) NOT NULL DEFAULT 0,
  `mulai_at` datetime DEFAULT NULL,
  `berakhir_at` datetime DEFAULT NULL,
  `aktif` tinyint(1) NOT NULL DEFAULT 1,
  `deleted_at` datetime DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `updated_by` int(11) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT NULL,
  `is_demo` tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_vouchers_kode` (`kode`),
  KEY `idx_vouchers_status` (`aktif`,`deleted_at`,`berakhir_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `vouchers` WRITE;
/*!40000 ALTER TABLE `vouchers` DISABLE KEYS */;
/*!40000 ALTER TABLE `vouchers` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `wishlist`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `wishlist` (
  `id_wishlist` int(11) NOT NULL AUTO_INCREMENT,
  `id_user` int(11) NOT NULL,
  `id_produk` int(11) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id_wishlist`),
  UNIQUE KEY `unique_user_produk` (`id_user`,`id_produk`),
  KEY `fk_wishlist_produk` (`id_produk`),
  CONSTRAINT `fk_wishlist_produk` FOREIGN KEY (`id_produk`) REFERENCES `products` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_wishlist_user` FOREIGN KEY (`id_user`) REFERENCES `user` (`id_user`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `wishlist` WRITE;
/*!40000 ALTER TABLE `wishlist` DISABLE KEYS */;
/*!40000 ALTER TABLE `wishlist` ENABLE KEYS */;
UNLOCK TABLES;
/*!50001 DROP VIEW IF EXISTS `v_order_items`*/;
/*!50001 SET @saved_cs_client          = @@character_set_client */;
/*!50001 SET @saved_cs_results         = @@character_set_results */;
/*!50001 SET @saved_col_connection     = @@collation_connection */;
/*!50001 SET character_set_client      = utf8mb4 */;
/*!50001 SET character_set_results     = utf8mb4 */;
/*!50001 SET collation_connection      = utf8mb4_general_ci */;
/*!50001 CREATE ALGORITHM=UNDEFINED */
/*!50013  SQL SECURITY DEFINER */
/*!50001 VIEW `v_order_items` AS select `order_items`.`id_item` AS `id`,`order_items`.`id_order` AS `order_id`,`order_items`.`id_produk` AS `product_id`,`order_items`.`nama_produk` AS `nama_produk`,`order_items`.`qty` AS `qty`,`order_items`.`harga_satuan` AS `harga_satuan`,`order_items`.`subtotal` AS `subtotal` from `order_items` */;
/*!50001 SET character_set_client      = @saved_cs_client */;
/*!50001 SET character_set_results     = @saved_cs_results */;
/*!50001 SET collation_connection      = @saved_col_connection */;
/*!50001 DROP VIEW IF EXISTS `v_orders`*/;
/*!50001 SET @saved_cs_client          = @@character_set_client */;
/*!50001 SET @saved_cs_results         = @@character_set_results */;
/*!50001 SET @saved_col_connection     = @@collation_connection */;
/*!50001 SET character_set_client      = utf8mb4 */;
/*!50001 SET character_set_results     = utf8mb4 */;
/*!50001 SET collation_connection      = utf8mb4_general_ci */;
/*!50001 CREATE ALGORITHM=UNDEFINED */
/*!50013  SQL SECURITY DEFINER */
/*!50001 VIEW `v_orders` AS select `orders`.`id_order` AS `id`,`orders`.`id_user` AS `user_id`,`orders`.`kode_pesanan` AS `kode_pesanan`,`orders`.`nama_penerima` AS `nama_penerima`,`orders`.`no_hp` AS `telepon`,`orders`.`alamat_pengiriman` AS `alamat`,`orders`.`subtotal_produk` AS `subtotal`,`orders`.`ongkir` AS `ongkir`,`orders`.`loyalty_discount` + `orders`.`voucher_discount` AS `diskon`,`orders`.`total_bayar` AS `total_bayar`,case `orders`.`status` when 'Menunggu Konfirmasi' then 'Menunggu' when 'Dibayar' then 'Diproses' when 'Dikemas' then 'Diproses' else `orders`.`status` end AS `status`,`orders`.`catatan` AS `catatan`,`orders`.`created_at` AS `created_at`,`orders`.`is_demo` AS `is_demo` from `orders` */;
/*!50001 SET character_set_client      = @saved_cs_client */;
/*!50001 SET character_set_results     = @saved_cs_results */;
/*!50001 SET collation_connection      = @saved_col_connection */;
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;


-- ======== database/seed_djakarta_parfum.sql ========
-- SEED RESMI DJAKARTA PARFUM: kategori, brand dasar, keluarga aroma, koleksi, pengaturan toko.
-- Bukan data demo; tidak ada produk/harga/stok. Idempoten. Jalankan setelah djakarta_parfum_install.sql.
SET NAMES utf8mb4;
INSERT INTO categories (nama, slug, deskripsi, gambar, is_active, urutan) SELECT 'Parfum Pria','parfum-pria','Aroma maskulin: woody, fresh, sport, dan dark luxury.','dp-cat-pria.jpg',1,1 FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM categories WHERE nama='Parfum Pria');
UPDATE categories SET slug='parfum-pria', deskripsi='Aroma maskulin: woody, fresh, sport, dan dark luxury.', gambar='dp-cat-pria.jpg' WHERE nama='Parfum Pria' AND (gambar IS NULL OR gambar='' OR gambar LIKE 'dp-%');
INSERT INTO categories (nama, slug, deskripsi, gambar, is_active, urutan) SELECT 'Parfum Wanita','parfum-wanita','Aroma feminin: floral, fruity, sweet, dan soft luxury.','dp-cat-wanita.jpg',1,2 FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM categories WHERE nama='Parfum Wanita');
UPDATE categories SET slug='parfum-wanita', deskripsi='Aroma feminin: floral, fruity, sweet, dan soft luxury.', gambar='dp-cat-wanita.jpg' WHERE nama='Parfum Wanita' AND (gambar IS NULL OR gambar='' OR gambar LIKE 'dp-%');
INSERT INTO categories (nama, slug, deskripsi, gambar, is_active, urutan) SELECT 'Parfum Unisex','parfum-unisex','Aroma netral untuk semua: amber, musk, woody, niche.','dp-cat-unisex.jpg',1,3 FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM categories WHERE nama='Parfum Unisex');
UPDATE categories SET slug='parfum-unisex', deskripsi='Aroma netral untuk semua: amber, musk, woody, niche.', gambar='dp-cat-unisex.jpg' WHERE nama='Parfum Unisex' AND (gambar IS NULL OR gambar='' OR gambar LIKE 'dp-%');
INSERT INTO categories (nama, slug, deskripsi, gambar, is_active, urutan) SELECT 'Body Mist','body-mist','Wewangian ringan untuk dipakai seharian.','dp-cat-bodymist.jpg',1,4 FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM categories WHERE nama='Body Mist');
UPDATE categories SET slug='body-mist', deskripsi='Wewangian ringan untuk dipakai seharian.', gambar='dp-cat-bodymist.jpg' WHERE nama='Body Mist' AND (gambar IS NULL OR gambar='' OR gambar LIKE 'dp-%');
INSERT INTO categories (nama, slug, deskripsi, gambar, is_active, urutan) SELECT 'Travel Size','travel-size','Ukuran mini yang praktis dibawa bepergian.','dp-cat-travel.jpg',1,5 FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM categories WHERE nama='Travel Size');
UPDATE categories SET slug='travel-size', deskripsi='Ukuran mini yang praktis dibawa bepergian.', gambar='dp-cat-travel.jpg' WHERE nama='Travel Size' AND (gambar IS NULL OR gambar='' OR gambar LIKE 'dp-%');
INSERT INTO categories (nama, slug, deskripsi, gambar, is_active, urutan) SELECT 'Gift Set','gift-set','Paket hadiah parfum siap diberikan.','dp-cat-giftset.jpg',1,6 FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM categories WHERE nama='Gift Set');
UPDATE categories SET slug='gift-set', deskripsi='Paket hadiah parfum siap diberikan.', gambar='dp-cat-giftset.jpg' WHERE nama='Gift Set' AND (gambar IS NULL OR gambar='' OR gambar LIKE 'dp-%');
INSERT INTO brands (nama,slug,deskripsi,tagline,banner,is_active,urutan) VALUES ('Mykonos','mykonos','Koleksi segar bernuansa Mediterania: citrus, fruity, dan woody.','Fresh & Mediterranean','dp-brand-mykonos.jpg',1,1) ON DUPLICATE KEY UPDATE deskripsi=VALUES(deskripsi), tagline=VALUES(tagline), banner=VALUES(banner);
INSERT INTO brands (nama,slug,deskripsi,tagline,banner,is_active,urutan) VALUES ('Velixir','velixir','Seri aroma fresh aquatic dan fruity yang ringan.','Fresh Aquatic Series','dp-brand-velixir.jpg',1,2) ON DUPLICATE KEY UPDATE deskripsi=VALUES(deskripsi), tagline=VALUES(tagline), banner=VALUES(banner);
INSERT INTO brands (nama,slug,deskripsi,tagline,banner,is_active,urutan) VALUES ('Bro n Sis','bro-n-sis','Duo koleksi pria dan wanita untuk gaya urban.','Urban Duo','dp-brand-bronsis.jpg',1,3) ON DUPLICATE KEY UPDATE deskripsi=VALUES(deskripsi), tagline=VALUES(tagline), banner=VALUES(banner);
INSERT INTO brands (nama,slug,deskripsi,tagline,banner,is_active,urutan) VALUES ('Djakarta Parfum','djakarta-parfum','Racikan toko: refill dan seri inspirasi aroma populer.','Signature Refill','dp-brand-djp.jpg',1,4) ON DUPLICATE KEY UPDATE deskripsi=VALUES(deskripsi), tagline=VALUES(tagline), banner=VALUES(banner);
INSERT INTO scent_families (nama,slug,deskripsi,karakter,gambar,is_active,urutan) VALUES ('Citrus','citrus','Segar, cerah, dan menyegarkan.','Jeruk, lemon, bergamot','dp-aroma-citrus.jpg',1,1) ON DUPLICATE KEY UPDATE deskripsi=VALUES(deskripsi), karakter=VALUES(karakter), gambar=VALUES(gambar);
INSERT INTO scent_families (nama,slug,deskripsi,karakter,gambar,is_active,urutan) VALUES ('Floral','floral','Lembut dan feminin dengan nuansa bunga.','Mawar, melati, peony','dp-aroma-floral.jpg',1,2) ON DUPLICATE KEY UPDATE deskripsi=VALUES(deskripsi), karakter=VALUES(karakter), gambar=VALUES(gambar);
INSERT INTO scent_families (nama,slug,deskripsi,karakter,gambar,is_active,urutan) VALUES ('Fruity','fruity','Manis-segar dari buah-buahan.','Apel, pir, beri','dp-aroma-fruity.jpg',1,3) ON DUPLICATE KEY UPDATE deskripsi=VALUES(deskripsi), karakter=VALUES(karakter), gambar=VALUES(gambar);
INSERT INTO scent_families (nama,slug,deskripsi,karakter,gambar,is_active,urutan) VALUES ('Woody','woody','Hangat, dalam, dan elegan.','Cedar, sandalwood, vetiver','dp-aroma-woody.jpg',1,4) ON DUPLICATE KEY UPDATE deskripsi=VALUES(deskripsi), karakter=VALUES(karakter), gambar=VALUES(gambar);
INSERT INTO scent_families (nama,slug,deskripsi,karakter,gambar,is_active,urutan) VALUES ('Sweet/Gourmand','sweet-gourmand','Manis seperti hidangan penutup.','Vanila, karamel, tonka','dp-aroma-sweet.jpg',1,5) ON DUPLICATE KEY UPDATE deskripsi=VALUES(deskripsi), karakter=VALUES(karakter), gambar=VALUES(gambar);
INSERT INTO scent_families (nama,slug,deskripsi,karakter,gambar,is_active,urutan) VALUES ('Aquatic','aquatic','Sejuk seperti angin laut.','Air, garam laut, ozonik','dp-aroma-aquatic.jpg',1,6) ON DUPLICATE KEY UPDATE deskripsi=VALUES(deskripsi), karakter=VALUES(karakter), gambar=VALUES(gambar);
INSERT INTO scent_families (nama,slug,deskripsi,karakter,gambar,is_active,urutan) VALUES ('Fresh','fresh','Bersih dan ringan untuk aktivitas harian.','Daun hijau, mint, embun','dp-aroma-fresh.jpg',1,7) ON DUPLICATE KEY UPDATE deskripsi=VALUES(deskripsi), karakter=VALUES(karakter), gambar=VALUES(gambar);
INSERT INTO scent_families (nama,slug,deskripsi,karakter,gambar,is_active,urutan) VALUES ('Musky','musky','Lembut menenangkan dan hangat di kulit.','Musk putih, ambrette','dp-aroma-musky.jpg',1,8) ON DUPLICATE KEY UPDATE deskripsi=VALUES(deskripsi), karakter=VALUES(karakter), gambar=VALUES(gambar);
INSERT INTO scent_families (nama,slug,deskripsi,karakter,gambar,is_active,urutan) VALUES ('Spicy','spicy','Hangat dan berkarakter.','Lada, kapulaga, kayu manis','dp-aroma-spicy.jpg',1,9) ON DUPLICATE KEY UPDATE deskripsi=VALUES(deskripsi), karakter=VALUES(karakter), gambar=VALUES(gambar);
INSERT INTO scent_families (nama,slug,deskripsi,karakter,gambar,is_active,urutan) VALUES ('Oriental/Amber','oriental-amber','Mewah, pekat, dan hangat.','Amber, resin, oud','dp-aroma-amber.jpg',1,10) ON DUPLICATE KEY UPDATE deskripsi=VALUES(deskripsi), karakter=VALUES(karakter), gambar=VALUES(gambar);
INSERT INTO scent_families (nama,slug,deskripsi,karakter,gambar,is_active,urutan) VALUES ('Aromatic','aromatic','Herbal dan menyegarkan.','Lavender, rosemary, sage','dp-aroma-aromatic.jpg',1,11) ON DUPLICATE KEY UPDATE deskripsi=VALUES(deskripsi), karakter=VALUES(karakter), gambar=VALUES(gambar);
INSERT INTO scent_families (nama,slug,deskripsi,karakter,gambar,is_active,urutan) VALUES ('Powdery','powdery','Lembut seperti bedak.','Iris, heliotrop, violet','dp-aroma-powdery.jpg',1,12) ON DUPLICATE KEY UPDATE deskripsi=VALUES(deskripsi), karakter=VALUES(karakter), gambar=VALUES(gambar);
INSERT INTO scent_families (nama,slug,deskripsi,karakter,gambar,is_active,urutan) VALUES ('Green','green','Alami seperti taman setelah hujan.','Daun, rumput, teh hijau','dp-aroma-green.jpg',1,13) ON DUPLICATE KEY UPDATE deskripsi=VALUES(deskripsi), karakter=VALUES(karakter), gambar=VALUES(gambar);
INSERT IGNORE INTO collections (nama,slug,is_active,urutan) VALUES ('Arabian','arabian',1,1);
INSERT IGNORE INTO collections (nama,slug,is_active,urutan) VALUES ('Sport','sport',1,2);
INSERT IGNORE INTO collections (nama,slug,is_active,urutan) VALUES ('Artisanal/Niche','artisanal-niche',1,3);
DELETE FROM app_settings WHERE k IN ('store_name','store_hours_text');
INSERT INTO app_settings (k,v) VALUES ('store_name','Djakarta Parfum'),('store_hours_text','Setiap hari, 10.00 – 22.00 WIB');

-- ======== database/seed_katalog_manual.sql ========
-- KATALOG AWAL DJAKARTA PARFUM (15 PRODUK)
--
-- PENTING: Produk, deskripsi aroma, dan harga berikut adalah DATA DEMO/CONTOH dari paket proyek.
-- Gambar adalah ilustrasi demo, bukan foto resmi/validasi keaslian merek.
-- Semua stok varian diatur 0 agar produk tampil tetapi TIDAK bisa dipesan sebelum stok dan harga dikonfirmasi.
-- Backup database terlebih dahulu. Jalankan setelah djakarta_parfum_install.sql.
-- Tidak perlu menjalankan seed_demo.sql penuh jika hanya ingin 15 produk pilihan ini.

SET NAMES utf8mb4;

-- 1) Master kategori, brand, keluarga aroma, koleksi, dan pengaturan toko (sesuai PRD).
-- SEED RESMI DJAKARTA PARFUM: kategori, brand dasar, keluarga aroma, koleksi, pengaturan toko.
-- Bukan data demo; tidak ada produk/harga/stok. Idempoten. Jalankan setelah djakarta_parfum_install.sql.
SET NAMES utf8mb4;
INSERT INTO categories (nama, slug, deskripsi, gambar, is_active, urutan) SELECT 'Parfum Pria','parfum-pria','Aroma maskulin: woody, fresh, sport, dan dark luxury.','dp-cat-pria.jpg',1,1 FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM categories WHERE nama='Parfum Pria');
UPDATE categories SET slug='parfum-pria', deskripsi='Aroma maskulin: woody, fresh, sport, dan dark luxury.', gambar='dp-cat-pria.jpg' WHERE nama='Parfum Pria' AND (gambar IS NULL OR gambar='' OR gambar LIKE 'dp-%');
INSERT INTO categories (nama, slug, deskripsi, gambar, is_active, urutan) SELECT 'Parfum Wanita','parfum-wanita','Aroma feminin: floral, fruity, sweet, dan soft luxury.','dp-cat-wanita.jpg',1,2 FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM categories WHERE nama='Parfum Wanita');
UPDATE categories SET slug='parfum-wanita', deskripsi='Aroma feminin: floral, fruity, sweet, dan soft luxury.', gambar='dp-cat-wanita.jpg' WHERE nama='Parfum Wanita' AND (gambar IS NULL OR gambar='' OR gambar LIKE 'dp-%');
INSERT INTO categories (nama, slug, deskripsi, gambar, is_active, urutan) SELECT 'Parfum Unisex','parfum-unisex','Aroma netral untuk semua: amber, musk, woody, niche.','dp-cat-unisex.jpg',1,3 FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM categories WHERE nama='Parfum Unisex');
UPDATE categories SET slug='parfum-unisex', deskripsi='Aroma netral untuk semua: amber, musk, woody, niche.', gambar='dp-cat-unisex.jpg' WHERE nama='Parfum Unisex' AND (gambar IS NULL OR gambar='' OR gambar LIKE 'dp-%');
INSERT INTO categories (nama, slug, deskripsi, gambar, is_active, urutan) SELECT 'Body Mist','body-mist','Wewangian ringan untuk dipakai seharian.','dp-cat-bodymist.jpg',1,4 FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM categories WHERE nama='Body Mist');
UPDATE categories SET slug='body-mist', deskripsi='Wewangian ringan untuk dipakai seharian.', gambar='dp-cat-bodymist.jpg' WHERE nama='Body Mist' AND (gambar IS NULL OR gambar='' OR gambar LIKE 'dp-%');
INSERT INTO categories (nama, slug, deskripsi, gambar, is_active, urutan) SELECT 'Travel Size','travel-size','Ukuran mini yang praktis dibawa bepergian.','dp-cat-travel.jpg',1,5 FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM categories WHERE nama='Travel Size');
UPDATE categories SET slug='travel-size', deskripsi='Ukuran mini yang praktis dibawa bepergian.', gambar='dp-cat-travel.jpg' WHERE nama='Travel Size' AND (gambar IS NULL OR gambar='' OR gambar LIKE 'dp-%');
INSERT INTO categories (nama, slug, deskripsi, gambar, is_active, urutan) SELECT 'Gift Set','gift-set','Paket hadiah parfum siap diberikan.','dp-cat-giftset.jpg',1,6 FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM categories WHERE nama='Gift Set');
UPDATE categories SET slug='gift-set', deskripsi='Paket hadiah parfum siap diberikan.', gambar='dp-cat-giftset.jpg' WHERE nama='Gift Set' AND (gambar IS NULL OR gambar='' OR gambar LIKE 'dp-%');
INSERT INTO brands (nama,slug,deskripsi,tagline,banner,is_active,urutan) VALUES ('Mykonos','mykonos','Koleksi segar bernuansa Mediterania: citrus, fruity, dan woody.','Fresh & Mediterranean','dp-brand-mykonos.jpg',1,1) ON DUPLICATE KEY UPDATE deskripsi=VALUES(deskripsi), tagline=VALUES(tagline), banner=VALUES(banner);
INSERT INTO brands (nama,slug,deskripsi,tagline,banner,is_active,urutan) VALUES ('Velixir','velixir','Seri aroma fresh aquatic dan fruity yang ringan.','Fresh Aquatic Series','dp-brand-velixir.jpg',1,2) ON DUPLICATE KEY UPDATE deskripsi=VALUES(deskripsi), tagline=VALUES(tagline), banner=VALUES(banner);
INSERT INTO brands (nama,slug,deskripsi,tagline,banner,is_active,urutan) VALUES ('Bro n Sis','bro-n-sis','Duo koleksi pria dan wanita untuk gaya urban.','Urban Duo','dp-brand-bronsis.jpg',1,3) ON DUPLICATE KEY UPDATE deskripsi=VALUES(deskripsi), tagline=VALUES(tagline), banner=VALUES(banner);
INSERT INTO brands (nama,slug,deskripsi,tagline,banner,is_active,urutan) VALUES ('Djakarta Parfum','djakarta-parfum','Racikan toko: refill dan seri inspirasi aroma populer.','Signature Refill','dp-brand-djp.jpg',1,4) ON DUPLICATE KEY UPDATE deskripsi=VALUES(deskripsi), tagline=VALUES(tagline), banner=VALUES(banner);
INSERT INTO scent_families (nama,slug,deskripsi,karakter,gambar,is_active,urutan) VALUES ('Citrus','citrus','Segar, cerah, dan menyegarkan.','Jeruk, lemon, bergamot','dp-aroma-citrus.jpg',1,1) ON DUPLICATE KEY UPDATE deskripsi=VALUES(deskripsi), karakter=VALUES(karakter), gambar=VALUES(gambar);
INSERT INTO scent_families (nama,slug,deskripsi,karakter,gambar,is_active,urutan) VALUES ('Floral','floral','Lembut dan feminin dengan nuansa bunga.','Mawar, melati, peony','dp-aroma-floral.jpg',1,2) ON DUPLICATE KEY UPDATE deskripsi=VALUES(deskripsi), karakter=VALUES(karakter), gambar=VALUES(gambar);
INSERT INTO scent_families (nama,slug,deskripsi,karakter,gambar,is_active,urutan) VALUES ('Fruity','fruity','Manis-segar dari buah-buahan.','Apel, pir, beri','dp-aroma-fruity.jpg',1,3) ON DUPLICATE KEY UPDATE deskripsi=VALUES(deskripsi), karakter=VALUES(karakter), gambar=VALUES(gambar);
INSERT INTO scent_families (nama,slug,deskripsi,karakter,gambar,is_active,urutan) VALUES ('Woody','woody','Hangat, dalam, dan elegan.','Cedar, sandalwood, vetiver','dp-aroma-woody.jpg',1,4) ON DUPLICATE KEY UPDATE deskripsi=VALUES(deskripsi), karakter=VALUES(karakter), gambar=VALUES(gambar);
INSERT INTO scent_families (nama,slug,deskripsi,karakter,gambar,is_active,urutan) VALUES ('Sweet/Gourmand','sweet-gourmand','Manis seperti hidangan penutup.','Vanila, karamel, tonka','dp-aroma-sweet.jpg',1,5) ON DUPLICATE KEY UPDATE deskripsi=VALUES(deskripsi), karakter=VALUES(karakter), gambar=VALUES(gambar);
INSERT INTO scent_families (nama,slug,deskripsi,karakter,gambar,is_active,urutan) VALUES ('Aquatic','aquatic','Sejuk seperti angin laut.','Air, garam laut, ozonik','dp-aroma-aquatic.jpg',1,6) ON DUPLICATE KEY UPDATE deskripsi=VALUES(deskripsi), karakter=VALUES(karakter), gambar=VALUES(gambar);
INSERT INTO scent_families (nama,slug,deskripsi,karakter,gambar,is_active,urutan) VALUES ('Fresh','fresh','Bersih dan ringan untuk aktivitas harian.','Daun hijau, mint, embun','dp-aroma-fresh.jpg',1,7) ON DUPLICATE KEY UPDATE deskripsi=VALUES(deskripsi), karakter=VALUES(karakter), gambar=VALUES(gambar);
INSERT INTO scent_families (nama,slug,deskripsi,karakter,gambar,is_active,urutan) VALUES ('Musky','musky','Lembut menenangkan dan hangat di kulit.','Musk putih, ambrette','dp-aroma-musky.jpg',1,8) ON DUPLICATE KEY UPDATE deskripsi=VALUES(deskripsi), karakter=VALUES(karakter), gambar=VALUES(gambar);
INSERT INTO scent_families (nama,slug,deskripsi,karakter,gambar,is_active,urutan) VALUES ('Spicy','spicy','Hangat dan berkarakter.','Lada, kapulaga, kayu manis','dp-aroma-spicy.jpg',1,9) ON DUPLICATE KEY UPDATE deskripsi=VALUES(deskripsi), karakter=VALUES(karakter), gambar=VALUES(gambar);
INSERT INTO scent_families (nama,slug,deskripsi,karakter,gambar,is_active,urutan) VALUES ('Oriental/Amber','oriental-amber','Mewah, pekat, dan hangat.','Amber, resin, oud','dp-aroma-amber.jpg',1,10) ON DUPLICATE KEY UPDATE deskripsi=VALUES(deskripsi), karakter=VALUES(karakter), gambar=VALUES(gambar);
INSERT INTO scent_families (nama,slug,deskripsi,karakter,gambar,is_active,urutan) VALUES ('Aromatic','aromatic','Herbal dan menyegarkan.','Lavender, rosemary, sage','dp-aroma-aromatic.jpg',1,11) ON DUPLICATE KEY UPDATE deskripsi=VALUES(deskripsi), karakter=VALUES(karakter), gambar=VALUES(gambar);
INSERT INTO scent_families (nama,slug,deskripsi,karakter,gambar,is_active,urutan) VALUES ('Powdery','powdery','Lembut seperti bedak.','Iris, heliotrop, violet','dp-aroma-powdery.jpg',1,12) ON DUPLICATE KEY UPDATE deskripsi=VALUES(deskripsi), karakter=VALUES(karakter), gambar=VALUES(gambar);
INSERT INTO scent_families (nama,slug,deskripsi,karakter,gambar,is_active,urutan) VALUES ('Green','green','Alami seperti taman setelah hujan.','Daun, rumput, teh hijau','dp-aroma-green.jpg',1,13) ON DUPLICATE KEY UPDATE deskripsi=VALUES(deskripsi), karakter=VALUES(karakter), gambar=VALUES(gambar);
INSERT IGNORE INTO collections (nama,slug,is_active,urutan) VALUES ('Arabian','arabian',1,1);
INSERT IGNORE INTO collections (nama,slug,is_active,urutan) VALUES ('Sport','sport',1,2);
INSERT IGNORE INTO collections (nama,slug,is_active,urutan) VALUES ('Artisanal/Niche','artisanal-niche',1,3);
DELETE FROM app_settings WHERE k IN ('store_name','store_hours_text');
INSERT INTO app_settings (k,v) VALUES ('store_name','Djakarta Parfum'),('store_hours_text','Setiap hari, 10.00 – 22.00 WIB');

-- 2) Produk pilihan. Produk tetap bertanda is_demo=1 supaya halaman detail menampilkan keterangan DATA DEMO.
START TRANSACTION;


-- Mykonos Reflection
INSERT INTO products (nama,harga,stok,gambar,deskripsi,is_active,tersedia,stok_minimum,category_id,brand_id,format_jual,concentration,notes_aroma,tester_tersedia,is_best_seller,is_new_arrival,is_recommended,catatan_internal,is_demo,promo_aktif,promo_persen,promo_mulai,promo_berakhir) SELECT 'Mykonos Reflection',0,0,'dp-p-mykonos-reflection.jpg','Aroma segar citrus dan fruity dengan dasar woody yang tahan seharian. Cocok untuk aktivitas harian dan kantor.',1,1,5,(SELECT id FROM categories WHERE nama='Parfum Pria' LIMIT 1),(SELECT id FROM brands WHERE slug='mykonos'),'botol','EDP','Top: citrus, apel hijau · Middle: fruity · Base: woody',1,1,0,1,'DATA DEMO — ilustrasi, harga/stok contoh.',1,0,0,NULL,NULL FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM products WHERE nama='Mykonos Reflection' AND is_demo=1);
INSERT INTO product_images (product_id,image_path,alt_text,urutan) SELECT (SELECT id FROM products WHERE nama='Mykonos Reflection' AND is_demo=1 LIMIT 1),'dp-p-mykonos-reflection-2.jpg','Ilustrasi Mykonos Reflection — komposisi kedua (demo)',1 FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM product_images WHERE product_id=(SELECT id FROM products WHERE nama='Mykonos Reflection' AND is_demo=1 LIMIT 1));
INSERT IGNORE INTO product_audiences (product_id,audience) VALUES ((SELECT id FROM products WHERE nama='Mykonos Reflection' AND is_demo=1 LIMIT 1),'pria');
INSERT IGNORE INTO product_scents (product_id,scent_id) SELECT (SELECT id FROM products WHERE nama='Mykonos Reflection' AND is_demo=1 LIMIT 1),id FROM scent_families WHERE slug='citrus';
INSERT IGNORE INTO product_scents (product_id,scent_id) SELECT (SELECT id FROM products WHERE nama='Mykonos Reflection' AND is_demo=1 LIMIT 1),id FROM scent_families WHERE slug='fruity';
INSERT IGNORE INTO product_scents (product_id,scent_id) SELECT (SELECT id FROM products WHERE nama='Mykonos Reflection' AND is_demo=1 LIMIT 1),id FROM scent_families WHERE slug='woody';
INSERT IGNORE INTO product_variants (product_id,sku,label,volume_ml,solvent_type,concentration_tier,harga,stok,stock_unit,is_active,urutan) VALUES ((SELECT id FROM products WHERE nama='Mykonos Reflection' AND is_demo=1 LIMIT 1), 'MR16-30', '30 ml', 30, NULL, NULL, 120000, 0, 'pcs', 1, 1);
INSERT IGNORE INTO product_variants (product_id,sku,label,volume_ml,solvent_type,concentration_tier,harga,stok,stock_unit,is_active,urutan) VALUES ((SELECT id FROM products WHERE nama='Mykonos Reflection' AND is_demo=1 LIMIT 1), 'MR16-50', '50 ml', 50, NULL, NULL, 180000, 0, 'pcs', 1, 2);
INSERT IGNORE INTO product_variants (product_id,sku,label,volume_ml,solvent_type,concentration_tier,harga,stok,stock_unit,is_active,urutan) VALUES ((SELECT id FROM products WHERE nama='Mykonos Reflection' AND is_demo=1 LIMIT 1), 'MR16-100', '100 ml', 100, NULL, NULL, 290000, 0, 'pcs', 1, 3);
UPDATE products p SET p.harga=(SELECT MIN(v.harga) FROM product_variants v WHERE v.product_id=p.id AND v.is_active=1), p.stok=(SELECT COALESCE(SUM(IF(v.stock_unit='ml', FLOOR(v.stok/GREATEST(COALESCE(v.volume_ml,1),1)), v.stok)),0) FROM product_variants v WHERE v.product_id=p.id AND v.is_active=1) WHERE p.id=(SELECT id FROM products WHERE nama='Mykonos Reflection' AND is_demo=1 LIMIT 1);
-- Mykonos Empire
INSERT INTO products (nama,harga,stok,gambar,deskripsi,is_active,tersedia,stok_minimum,category_id,brand_id,format_jual,concentration,notes_aroma,tester_tersedia,is_best_seller,is_new_arrival,is_recommended,catatan_internal,is_demo,promo_aktif,promo_persen,promo_mulai,promo_berakhir) SELECT 'Mykonos Empire',0,0,'dp-p-mykonos-empire.jpg','Aroma tegas dan elegan: pembuka citrus, jantung spicy, dasar woody. Karakter dark luxury untuk malam hari.',1,1,5,(SELECT id FROM categories WHERE nama='Parfum Pria' LIMIT 1),(SELECT id FROM brands WHERE slug='mykonos'),'botol','EDP','Top: bergamot · Middle: lada, kapulaga · Base: cedar',1,1,1,1,'DATA DEMO — ilustrasi, harga/stok contoh.',1,1,15,'2026-12-01 00:00:00','2027-01-31 23:59:59' FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM products WHERE nama='Mykonos Empire' AND is_demo=1);
INSERT INTO product_images (product_id,image_path,alt_text,urutan) SELECT (SELECT id FROM products WHERE nama='Mykonos Empire' AND is_demo=1 LIMIT 1),'dp-p-mykonos-empire-2.jpg','Ilustrasi Mykonos Empire — komposisi kedua (demo)',1 FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM product_images WHERE product_id=(SELECT id FROM products WHERE nama='Mykonos Empire' AND is_demo=1 LIMIT 1));
INSERT IGNORE INTO product_audiences (product_id,audience) VALUES ((SELECT id FROM products WHERE nama='Mykonos Empire' AND is_demo=1 LIMIT 1),'pria');
INSERT IGNORE INTO product_scents (product_id,scent_id) SELECT (SELECT id FROM products WHERE nama='Mykonos Empire' AND is_demo=1 LIMIT 1),id FROM scent_families WHERE slug='citrus';
INSERT IGNORE INTO product_scents (product_id,scent_id) SELECT (SELECT id FROM products WHERE nama='Mykonos Empire' AND is_demo=1 LIMIT 1),id FROM scent_families WHERE slug='woody';
INSERT IGNORE INTO product_scents (product_id,scent_id) SELECT (SELECT id FROM products WHERE nama='Mykonos Empire' AND is_demo=1 LIMIT 1),id FROM scent_families WHERE slug='spicy';
INSERT IGNORE INTO product_variants (product_id,sku,label,volume_ml,solvent_type,concentration_tier,harga,stok,stock_unit,is_active,urutan) VALUES ((SELECT id FROM products WHERE nama='Mykonos Empire' AND is_demo=1 LIMIT 1), 'ME41-50', '50 ml', 50, NULL, NULL, 190000, 0, 'pcs', 1, 1);
INSERT IGNORE INTO product_variants (product_id,sku,label,volume_ml,solvent_type,concentration_tier,harga,stok,stock_unit,is_active,urutan) VALUES ((SELECT id FROM products WHERE nama='Mykonos Empire' AND is_demo=1 LIMIT 1), 'ME41-100', '100 ml', 100, NULL, NULL, 310000, 0, 'pcs', 1, 2);
UPDATE products p SET p.harga=(SELECT MIN(v.harga) FROM product_variants v WHERE v.product_id=p.id AND v.is_active=1), p.stok=(SELECT COALESCE(SUM(IF(v.stock_unit='ml', FLOOR(v.stok/GREATEST(COALESCE(v.volume_ml,1),1)), v.stok)),0) FROM product_variants v WHERE v.product_id=p.id AND v.is_active=1) WHERE p.id=(SELECT id FROM products WHERE nama='Mykonos Empire' AND is_demo=1 LIMIT 1);
-- Velixir Poseidon
INSERT INTO products (nama,harga,stok,gambar,deskripsi,is_active,tersedia,stok_minimum,category_id,brand_id,format_jual,concentration,notes_aroma,tester_tersedia,is_best_seller,is_new_arrival,is_recommended,catatan_internal,is_demo,promo_aktif,promo_persen,promo_mulai,promo_berakhir) SELECT 'Velixir Poseidon',0,0,'dp-p-velixir-poseidon.jpg','Refill racikan toko dengan karakter fresh aquatic seperti angin laut. Pilih ukuran dan jenis pelarut.',1,1,3,(SELECT id FROM categories WHERE nama='Parfum Pria' LIMIT 1),(SELECT id FROM brands WHERE slug='velixir'),'refill',NULL,NULL,1,0,0,1,'DATA DEMO — ilustrasi, harga/stok contoh.',1,0,0,NULL,NULL FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM products WHERE nama='Velixir Poseidon' AND is_demo=1);
INSERT INTO product_images (product_id,image_path,alt_text,urutan) SELECT (SELECT id FROM products WHERE nama='Velixir Poseidon' AND is_demo=1 LIMIT 1),'dp-p-velixir-poseidon-2.jpg','Ilustrasi Velixir Poseidon — komposisi kedua (demo)',1 FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM product_images WHERE product_id=(SELECT id FROM products WHERE nama='Velixir Poseidon' AND is_demo=1 LIMIT 1));
INSERT IGNORE INTO product_audiences (product_id,audience) VALUES ((SELECT id FROM products WHERE nama='Velixir Poseidon' AND is_demo=1 LIMIT 1),'pria');
INSERT IGNORE INTO product_scents (product_id,scent_id) SELECT (SELECT id FROM products WHERE nama='Velixir Poseidon' AND is_demo=1 LIMIT 1),id FROM scent_families WHERE slug='aquatic';
INSERT IGNORE INTO product_scents (product_id,scent_id) SELECT (SELECT id FROM products WHERE nama='Velixir Poseidon' AND is_demo=1 LIMIT 1),id FROM scent_families WHERE slug='fresh';
INSERT IGNORE INTO product_scents (product_id,scent_id) SELECT (SELECT id FROM products WHERE nama='Velixir Poseidon' AND is_demo=1 LIMIT 1),id FROM scent_families WHERE slug='aromatic';
INSERT IGNORE INTO product_collections (product_id,collection_id) SELECT (SELECT id FROM products WHERE nama='Velixir Poseidon' AND is_demo=1 LIMIT 1),id FROM collections WHERE slug='sport';
INSERT IGNORE INTO product_variants (product_id,sku,label,volume_ml,solvent_type,concentration_tier,harga,stok,stock_unit,is_active,urutan) VALUES ((SELECT id FROM products WHERE nama='Velixir Poseidon' AND is_demo=1 LIMIT 1), 'VP71-10-AL', '10 ml', 10, 'alcohol', NULL, 18000, 0, 'ml', 1, 1);
INSERT IGNORE INTO product_variants (product_id,sku,label,volume_ml,solvent_type,concentration_tier,harga,stok,stock_unit,is_active,urutan) VALUES ((SELECT id FROM products WHERE nama='Velixir Poseidon' AND is_demo=1 LIMIT 1), 'VP71-20-AL', '20 ml', 20, 'alcohol', NULL, 30000, 0, 'ml', 1, 2);
INSERT IGNORE INTO product_variants (product_id,sku,label,volume_ml,solvent_type,concentration_tier,harga,stok,stock_unit,is_active,urutan) VALUES ((SELECT id FROM products WHERE nama='Velixir Poseidon' AND is_demo=1 LIMIT 1), 'VP71-30-AL', '30 ml', 30, 'alcohol', NULL, 42000, 0, 'ml', 1, 3);
INSERT IGNORE INTO product_variants (product_id,sku,label,volume_ml,solvent_type,concentration_tier,harga,stok,stock_unit,is_active,urutan) VALUES ((SELECT id FROM products WHERE nama='Velixir Poseidon' AND is_demo=1 LIMIT 1), 'VP71-50-AL', '50 ml', 50, 'alcohol', NULL, 68000, 0, 'ml', 1, 4);
UPDATE products p SET p.harga=(SELECT MIN(v.harga) FROM product_variants v WHERE v.product_id=p.id AND v.is_active=1), p.stok=(SELECT COALESCE(SUM(IF(v.stock_unit='ml', FLOOR(v.stok/GREATEST(COALESCE(v.volume_ml,1),1)), v.stok)),0) FROM product_variants v WHERE v.product_id=p.id AND v.is_active=1) WHERE p.id=(SELECT id FROM products WHERE nama='Velixir Poseidon' AND is_demo=1 LIMIT 1);
-- Mykonos XOXO
INSERT INTO products (nama,harga,stok,gambar,deskripsi,is_active,tersedia,stok_minimum,category_id,brand_id,format_jual,concentration,notes_aroma,tester_tersedia,is_best_seller,is_new_arrival,is_recommended,catatan_internal,is_demo,promo_aktif,promo_persen,promo_mulai,promo_berakhir) SELECT 'Mykonos XOXO',0,0,'dp-p-mykonos-xoxo.jpg','Sweet floral flirty: buah segar, mawar, dan sentuhan manis yang menggemaskan.',1,1,5,(SELECT id FROM categories WHERE nama='Parfum Wanita' LIMIT 1),(SELECT id FROM brands WHERE slug='mykonos'),'botol','EDP',NULL,1,1,0,1,'DATA DEMO — ilustrasi, harga/stok contoh.',1,0,0,NULL,NULL FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM products WHERE nama='Mykonos XOXO' AND is_demo=1);
INSERT INTO product_images (product_id,image_path,alt_text,urutan) SELECT (SELECT id FROM products WHERE nama='Mykonos XOXO' AND is_demo=1 LIMIT 1),'dp-p-mykonos-xoxo-2.jpg','Ilustrasi Mykonos XOXO — komposisi kedua (demo)',1 FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM product_images WHERE product_id=(SELECT id FROM products WHERE nama='Mykonos XOXO' AND is_demo=1 LIMIT 1));
INSERT IGNORE INTO product_audiences (product_id,audience) VALUES ((SELECT id FROM products WHERE nama='Mykonos XOXO' AND is_demo=1 LIMIT 1),'wanita');
INSERT IGNORE INTO product_scents (product_id,scent_id) SELECT (SELECT id FROM products WHERE nama='Mykonos XOXO' AND is_demo=1 LIMIT 1),id FROM scent_families WHERE slug='floral';
INSERT IGNORE INTO product_scents (product_id,scent_id) SELECT (SELECT id FROM products WHERE nama='Mykonos XOXO' AND is_demo=1 LIMIT 1),id FROM scent_families WHERE slug='fruity';
INSERT IGNORE INTO product_scents (product_id,scent_id) SELECT (SELECT id FROM products WHERE nama='Mykonos XOXO' AND is_demo=1 LIMIT 1),id FROM scent_families WHERE slug='sweet-gourmand';
INSERT IGNORE INTO product_variants (product_id,sku,label,volume_ml,solvent_type,concentration_tier,harga,stok,stock_unit,is_active,urutan) VALUES ((SELECT id FROM products WHERE nama='Mykonos XOXO' AND is_demo=1 LIMIT 1), 'MX41-30', '30 ml', 30, NULL, NULL, 130000, 0, 'pcs', 1, 1);
INSERT IGNORE INTO product_variants (product_id,sku,label,volume_ml,solvent_type,concentration_tier,harga,stok,stock_unit,is_active,urutan) VALUES ((SELECT id FROM products WHERE nama='Mykonos XOXO' AND is_demo=1 LIMIT 1), 'MX41-50', '50 ml', 50, NULL, NULL, 185000, 0, 'pcs', 1, 2);
INSERT IGNORE INTO product_variants (product_id,sku,label,volume_ml,solvent_type,concentration_tier,harga,stok,stock_unit,is_active,urutan) VALUES ((SELECT id FROM products WHERE nama='Mykonos XOXO' AND is_demo=1 LIMIT 1), 'MX41-100', '100 ml', 100, NULL, NULL, 295000, 0, 'pcs', 1, 3);
UPDATE products p SET p.harga=(SELECT MIN(v.harga) FROM product_variants v WHERE v.product_id=p.id AND v.is_active=1), p.stok=(SELECT COALESCE(SUM(IF(v.stock_unit='ml', FLOOR(v.stok/GREATEST(COALESCE(v.volume_ml,1),1)), v.stok)),0) FROM product_variants v WHERE v.product_id=p.id AND v.is_active=1) WHERE p.id=(SELECT id FROM products WHERE nama='Mykonos XOXO' AND is_demo=1 LIMIT 1);
-- Bro n Sis Rose
INSERT INTO products (nama,harga,stok,gambar,deskripsi,is_active,tersedia,stok_minimum,category_id,brand_id,format_jual,concentration,notes_aroma,tester_tersedia,is_best_seller,is_new_arrival,is_recommended,catatan_internal,is_demo,promo_aktif,promo_persen,promo_mulai,promo_berakhir) SELECT 'Bro n Sis Rose',0,0,'dp-p-bro-n-sis-rose.jpg','Seri Rose dari Bro n Sis: mawar lembut berpadu powdery yang elegan.',1,1,5,(SELECT id FROM categories WHERE nama='Parfum Wanita' LIMIT 1),(SELECT id FROM brands WHERE slug='bro-n-sis'),'botol','EDT',NULL,1,0,1,0,'DATA DEMO — ilustrasi, harga/stok contoh.',1,0,0,NULL,NULL FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM products WHERE nama='Bro n Sis Rose' AND is_demo=1);
INSERT INTO product_images (product_id,image_path,alt_text,urutan) SELECT (SELECT id FROM products WHERE nama='Bro n Sis Rose' AND is_demo=1 LIMIT 1),'dp-p-bro-n-sis-rose-2.jpg','Ilustrasi Bro n Sis Rose — komposisi kedua (demo)',1 FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM product_images WHERE product_id=(SELECT id FROM products WHERE nama='Bro n Sis Rose' AND is_demo=1 LIMIT 1));
INSERT IGNORE INTO product_audiences (product_id,audience) VALUES ((SELECT id FROM products WHERE nama='Bro n Sis Rose' AND is_demo=1 LIMIT 1),'wanita');
INSERT IGNORE INTO product_scents (product_id,scent_id) SELECT (SELECT id FROM products WHERE nama='Bro n Sis Rose' AND is_demo=1 LIMIT 1),id FROM scent_families WHERE slug='floral';
INSERT IGNORE INTO product_scents (product_id,scent_id) SELECT (SELECT id FROM products WHERE nama='Bro n Sis Rose' AND is_demo=1 LIMIT 1),id FROM scent_families WHERE slug='powdery';
INSERT IGNORE INTO product_variants (product_id,sku,label,volume_ml,solvent_type,concentration_tier,harga,stok,stock_unit,is_active,urutan) VALUES ((SELECT id FROM products WHERE nama='Bro n Sis Rose' AND is_demo=1 LIMIT 1), 'BNSR94-30', '30 ml', 30, NULL, NULL, 98000, 0, 'pcs', 1, 1);
INSERT IGNORE INTO product_variants (product_id,sku,label,volume_ml,solvent_type,concentration_tier,harga,stok,stock_unit,is_active,urutan) VALUES ((SELECT id FROM products WHERE nama='Bro n Sis Rose' AND is_demo=1 LIMIT 1), 'BNSR94-50', '50 ml', 50, NULL, NULL, 155000, 0, 'pcs', 1, 2);
UPDATE products p SET p.harga=(SELECT MIN(v.harga) FROM product_variants v WHERE v.product_id=p.id AND v.is_active=1), p.stok=(SELECT COALESCE(SUM(IF(v.stock_unit='ml', FLOOR(v.stok/GREATEST(COALESCE(v.volume_ml,1),1)), v.stok)),0) FROM product_variants v WHERE v.product_id=p.id AND v.is_active=1) WHERE p.id=(SELECT id FROM products WHERE nama='Bro n Sis Rose' AND is_demo=1 LIMIT 1);
-- Blush Vanilla - Refill
INSERT INTO products (nama,harga,stok,gambar,deskripsi,is_active,tersedia,stok_minimum,category_id,brand_id,format_jual,concentration,notes_aroma,tester_tersedia,is_best_seller,is_new_arrival,is_recommended,catatan_internal,is_demo,promo_aktif,promo_persen,promo_mulai,promo_berakhir) SELECT 'Blush Vanilla - Refill',0,0,'dp-p-blush-vanilla-refill.jpg','Refill racikan toko: vanila hangat, buah merah, dan bunga. Manis dan memikat.',1,1,3,(SELECT id FROM categories WHERE nama='Parfum Wanita' LIMIT 1),(SELECT id FROM brands WHERE slug='djakarta-parfum'),'refill',NULL,NULL,1,1,1,0,'DATA DEMO — ilustrasi, harga/stok contoh.',1,0,0,NULL,NULL FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM products WHERE nama='Blush Vanilla - Refill' AND is_demo=1);
INSERT INTO product_images (product_id,image_path,alt_text,urutan) SELECT (SELECT id FROM products WHERE nama='Blush Vanilla - Refill' AND is_demo=1 LIMIT 1),'dp-p-blush-vanilla-refill-2.jpg','Ilustrasi Blush Vanilla - Refill — komposisi kedua (demo)',1 FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM product_images WHERE product_id=(SELECT id FROM products WHERE nama='Blush Vanilla - Refill' AND is_demo=1 LIMIT 1));
INSERT IGNORE INTO product_audiences (product_id,audience) VALUES ((SELECT id FROM products WHERE nama='Blush Vanilla - Refill' AND is_demo=1 LIMIT 1),'wanita');
INSERT IGNORE INTO product_scents (product_id,scent_id) SELECT (SELECT id FROM products WHERE nama='Blush Vanilla - Refill' AND is_demo=1 LIMIT 1),id FROM scent_families WHERE slug='sweet-gourmand';
INSERT IGNORE INTO product_scents (product_id,scent_id) SELECT (SELECT id FROM products WHERE nama='Blush Vanilla - Refill' AND is_demo=1 LIMIT 1),id FROM scent_families WHERE slug='fruity';
INSERT IGNORE INTO product_scents (product_id,scent_id) SELECT (SELECT id FROM products WHERE nama='Blush Vanilla - Refill' AND is_demo=1 LIMIT 1),id FROM scent_families WHERE slug='floral';
INSERT IGNORE INTO product_variants (product_id,sku,label,volume_ml,solvent_type,concentration_tier,harga,stok,stock_unit,is_active,urutan) VALUES ((SELECT id FROM products WHERE nama='Blush Vanilla - Refill' AND is_demo=1 LIMIT 1), 'BVR43-10-ALR', '10 ml', 10, 'alcohol', 'Regular', 18000, 0, 'ml', 1, 1);
INSERT IGNORE INTO product_variants (product_id,sku,label,volume_ml,solvent_type,concentration_tier,harga,stok,stock_unit,is_active,urutan) VALUES ((SELECT id FROM products WHERE nama='Blush Vanilla - Refill' AND is_demo=1 LIMIT 1), 'BVR43-10-ALS', '10 ml', 10, 'alcohol', 'Strong/Premium', 22000, 0, 'ml', 1, 2);
INSERT IGNORE INTO product_variants (product_id,sku,label,volume_ml,solvent_type,concentration_tier,harga,stok,stock_unit,is_active,urutan) VALUES ((SELECT id FROM products WHERE nama='Blush Vanilla - Refill' AND is_demo=1 LIMIT 1), 'BVR43-10-NAR', '10 ml', 10, 'non_alcohol', 'Regular', 20000, 0, 'ml', 1, 3);
INSERT IGNORE INTO product_variants (product_id,sku,label,volume_ml,solvent_type,concentration_tier,harga,stok,stock_unit,is_active,urutan) VALUES ((SELECT id FROM products WHERE nama='Blush Vanilla - Refill' AND is_demo=1 LIMIT 1), 'BVR43-10-NAS', '10 ml', 10, 'non_alcohol', 'Strong/Premium', 24000, 0, 'ml', 1, 4);
INSERT IGNORE INTO product_variants (product_id,sku,label,volume_ml,solvent_type,concentration_tier,harga,stok,stock_unit,is_active,urutan) VALUES ((SELECT id FROM products WHERE nama='Blush Vanilla - Refill' AND is_demo=1 LIMIT 1), 'BVR43-20-ALR', '20 ml', 20, 'alcohol', 'Regular', 30000, 0, 'ml', 1, 5);
INSERT IGNORE INTO product_variants (product_id,sku,label,volume_ml,solvent_type,concentration_tier,harga,stok,stock_unit,is_active,urutan) VALUES ((SELECT id FROM products WHERE nama='Blush Vanilla - Refill' AND is_demo=1 LIMIT 1), 'BVR43-20-ALS', '20 ml', 20, 'alcohol', 'Strong/Premium', 37000, 0, 'ml', 1, 6);
INSERT IGNORE INTO product_variants (product_id,sku,label,volume_ml,solvent_type,concentration_tier,harga,stok,stock_unit,is_active,urutan) VALUES ((SELECT id FROM products WHERE nama='Blush Vanilla - Refill' AND is_demo=1 LIMIT 1), 'BVR43-20-NAR', '20 ml', 20, 'non_alcohol', 'Regular', 34000, 0, 'ml', 1, 7);
INSERT IGNORE INTO product_variants (product_id,sku,label,volume_ml,solvent_type,concentration_tier,harga,stok,stock_unit,is_active,urutan) VALUES ((SELECT id FROM products WHERE nama='Blush Vanilla - Refill' AND is_demo=1 LIMIT 1), 'BVR43-20-NAS', '20 ml', 20, 'non_alcohol', 'Strong/Premium', 41000, 0, 'ml', 1, 8);
INSERT IGNORE INTO product_variants (product_id,sku,label,volume_ml,solvent_type,concentration_tier,harga,stok,stock_unit,is_active,urutan) VALUES ((SELECT id FROM products WHERE nama='Blush Vanilla - Refill' AND is_demo=1 LIMIT 1), 'BVR43-30-ALR', '30 ml', 30, 'alcohol', 'Regular', 44000, 0, 'ml', 1, 9);
INSERT IGNORE INTO product_variants (product_id,sku,label,volume_ml,solvent_type,concentration_tier,harga,stok,stock_unit,is_active,urutan) VALUES ((SELECT id FROM products WHERE nama='Blush Vanilla - Refill' AND is_demo=1 LIMIT 1), 'BVR43-30-ALS', '30 ml', 30, 'alcohol', 'Strong/Premium', 55000, 0, 'ml', 1, 10);
INSERT IGNORE INTO product_variants (product_id,sku,label,volume_ml,solvent_type,concentration_tier,harga,stok,stock_unit,is_active,urutan) VALUES ((SELECT id FROM products WHERE nama='Blush Vanilla - Refill' AND is_demo=1 LIMIT 1), 'BVR43-30-NAR', '30 ml', 30, 'non_alcohol', 'Regular', 50000, 0, 'ml', 1, 11);
INSERT IGNORE INTO product_variants (product_id,sku,label,volume_ml,solvent_type,concentration_tier,harga,stok,stock_unit,is_active,urutan) VALUES ((SELECT id FROM products WHERE nama='Blush Vanilla - Refill' AND is_demo=1 LIMIT 1), 'BVR43-30-NAS', '30 ml', 30, 'non_alcohol', 'Strong/Premium', 61000, 0, 'ml', 1, 12);
INSERT IGNORE INTO product_variants (product_id,sku,label,volume_ml,solvent_type,concentration_tier,harga,stok,stock_unit,is_active,urutan) VALUES ((SELECT id FROM products WHERE nama='Blush Vanilla - Refill' AND is_demo=1 LIMIT 1), 'BVR43-50-ALR', '50 ml', 50, 'alcohol', 'Regular', 70000, 0, 'ml', 1, 13);
INSERT IGNORE INTO product_variants (product_id,sku,label,volume_ml,solvent_type,concentration_tier,harga,stok,stock_unit,is_active,urutan) VALUES ((SELECT id FROM products WHERE nama='Blush Vanilla - Refill' AND is_demo=1 LIMIT 1), 'BVR43-50-ALS', '50 ml', 50, 'alcohol', 'Strong/Premium', 87000, 0, 'ml', 1, 14);
INSERT IGNORE INTO product_variants (product_id,sku,label,volume_ml,solvent_type,concentration_tier,harga,stok,stock_unit,is_active,urutan) VALUES ((SELECT id FROM products WHERE nama='Blush Vanilla - Refill' AND is_demo=1 LIMIT 1), 'BVR43-50-NAR', '50 ml', 50, 'non_alcohol', 'Regular', 80000, 0, 'ml', 1, 15);
INSERT IGNORE INTO product_variants (product_id,sku,label,volume_ml,solvent_type,concentration_tier,harga,stok,stock_unit,is_active,urutan) VALUES ((SELECT id FROM products WHERE nama='Blush Vanilla - Refill' AND is_demo=1 LIMIT 1), 'BVR43-50-NAS', '50 ml', 50, 'non_alcohol', 'Strong/Premium', 97000, 0, 'ml', 1, 16);
UPDATE products p SET p.harga=(SELECT MIN(v.harga) FROM product_variants v WHERE v.product_id=p.id AND v.is_active=1), p.stok=(SELECT COALESCE(SUM(IF(v.stock_unit='ml', FLOOR(v.stok/GREATEST(COALESCE(v.volume_ml,1),1)), v.stok)),0) FROM product_variants v WHERE v.product_id=p.id AND v.is_active=1) WHERE p.id=(SELECT id FROM products WHERE nama='Blush Vanilla - Refill' AND is_demo=1 LIMIT 1);
-- Velixir Concordia
INSERT INTO products (nama,harga,stok,gambar,deskripsi,is_active,tersedia,stok_minimum,category_id,brand_id,format_jual,concentration,notes_aroma,tester_tersedia,is_best_seller,is_new_arrival,is_recommended,catatan_internal,is_demo,promo_aktif,promo_persen,promo_mulai,promo_berakhir) SELECT 'Velixir Concordia',0,0,'dp-p-velixir-concordia.jpg','Refill racikan toko dengan karakter fresh fruity dan citrus. Pilih ukuran dan jenis pelarut.',1,1,3,(SELECT id FROM categories WHERE nama='Parfum Unisex' LIMIT 1),(SELECT id FROM brands WHERE slug='velixir'),'refill',NULL,NULL,1,0,1,1,'DATA DEMO — ilustrasi, harga/stok contoh.',1,0,0,NULL,NULL FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM products WHERE nama='Velixir Concordia' AND is_demo=1);
INSERT INTO product_images (product_id,image_path,alt_text,urutan) SELECT (SELECT id FROM products WHERE nama='Velixir Concordia' AND is_demo=1 LIMIT 1),'dp-p-velixir-concordia-2.jpg','Ilustrasi Velixir Concordia — komposisi kedua (demo)',1 FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM product_images WHERE product_id=(SELECT id FROM products WHERE nama='Velixir Concordia' AND is_demo=1 LIMIT 1));
INSERT IGNORE INTO product_audiences (product_id,audience) VALUES ((SELECT id FROM products WHERE nama='Velixir Concordia' AND is_demo=1 LIMIT 1),'unisex');
INSERT IGNORE INTO product_audiences (product_id,audience) VALUES ((SELECT id FROM products WHERE nama='Velixir Concordia' AND is_demo=1 LIMIT 1),'wanita');
INSERT IGNORE INTO product_scents (product_id,scent_id) SELECT (SELECT id FROM products WHERE nama='Velixir Concordia' AND is_demo=1 LIMIT 1),id FROM scent_families WHERE slug='fruity';
INSERT IGNORE INTO product_scents (product_id,scent_id) SELECT (SELECT id FROM products WHERE nama='Velixir Concordia' AND is_demo=1 LIMIT 1),id FROM scent_families WHERE slug='citrus';
INSERT IGNORE INTO product_scents (product_id,scent_id) SELECT (SELECT id FROM products WHERE nama='Velixir Concordia' AND is_demo=1 LIMIT 1),id FROM scent_families WHERE slug='fresh';
INSERT IGNORE INTO product_variants (product_id,sku,label,volume_ml,solvent_type,concentration_tier,harga,stok,stock_unit,is_active,urutan) VALUES ((SELECT id FROM products WHERE nama='Velixir Concordia' AND is_demo=1 LIMIT 1), 'VC62-10-AL', '10 ml', 10, 'alcohol', NULL, 16000, 0, 'ml', 1, 1);
INSERT IGNORE INTO product_variants (product_id,sku,label,volume_ml,solvent_type,concentration_tier,harga,stok,stock_unit,is_active,urutan) VALUES ((SELECT id FROM products WHERE nama='Velixir Concordia' AND is_demo=1 LIMIT 1), 'VC62-10-NA', '10 ml', 10, 'non_alcohol', NULL, 18000, 0, 'ml', 1, 2);
INSERT IGNORE INTO product_variants (product_id,sku,label,volume_ml,solvent_type,concentration_tier,harga,stok,stock_unit,is_active,urutan) VALUES ((SELECT id FROM products WHERE nama='Velixir Concordia' AND is_demo=1 LIMIT 1), 'VC62-20-AL', '20 ml', 20, 'alcohol', NULL, 27000, 0, 'ml', 1, 3);
INSERT IGNORE INTO product_variants (product_id,sku,label,volume_ml,solvent_type,concentration_tier,harga,stok,stock_unit,is_active,urutan) VALUES ((SELECT id FROM products WHERE nama='Velixir Concordia' AND is_demo=1 LIMIT 1), 'VC62-20-NA', '20 ml', 20, 'non_alcohol', NULL, 31000, 0, 'ml', 1, 4);
INSERT IGNORE INTO product_variants (product_id,sku,label,volume_ml,solvent_type,concentration_tier,harga,stok,stock_unit,is_active,urutan) VALUES ((SELECT id FROM products WHERE nama='Velixir Concordia' AND is_demo=1 LIMIT 1), 'VC62-30-AL', '30 ml', 30, 'alcohol', NULL, 38000, 0, 'ml', 1, 5);
INSERT IGNORE INTO product_variants (product_id,sku,label,volume_ml,solvent_type,concentration_tier,harga,stok,stock_unit,is_active,urutan) VALUES ((SELECT id FROM products WHERE nama='Velixir Concordia' AND is_demo=1 LIMIT 1), 'VC62-30-NA', '30 ml', 30, 'non_alcohol', NULL, 43000, 0, 'ml', 1, 6);
INSERT IGNORE INTO product_variants (product_id,sku,label,volume_ml,solvent_type,concentration_tier,harga,stok,stock_unit,is_active,urutan) VALUES ((SELECT id FROM products WHERE nama='Velixir Concordia' AND is_demo=1 LIMIT 1), 'VC62-50-AL', '50 ml', 50, 'alcohol', NULL, 62000, 0, 'ml', 1, 7);
INSERT IGNORE INTO product_variants (product_id,sku,label,volume_ml,solvent_type,concentration_tier,harga,stok,stock_unit,is_active,urutan) VALUES ((SELECT id FROM products WHERE nama='Velixir Concordia' AND is_demo=1 LIMIT 1), 'VC62-50-NA', '50 ml', 50, 'non_alcohol', NULL, 71000, 0, 'ml', 1, 8);
UPDATE products p SET p.harga=(SELECT MIN(v.harga) FROM product_variants v WHERE v.product_id=p.id AND v.is_active=1), p.stok=(SELECT COALESCE(SUM(IF(v.stock_unit='ml', FLOOR(v.stok/GREATEST(COALESCE(v.volume_ml,1),1)), v.stok)),0) FROM product_variants v WHERE v.product_id=p.id AND v.is_active=1) WHERE p.id=(SELECT id FROM products WHERE nama='Velixir Concordia' AND is_demo=1 LIMIT 1);
-- Cendana Super
INSERT INTO products (nama,harga,stok,gambar,deskripsi,is_active,tersedia,stok_minimum,category_id,brand_id,format_jual,concentration,notes_aroma,tester_tersedia,is_best_seller,is_new_arrival,is_recommended,catatan_internal,is_demo,promo_aktif,promo_persen,promo_mulai,promo_berakhir) SELECT 'Cendana Super',0,0,'dp-p-cendana-super.jpg','Aroma cendana hangat dengan sentuhan musk. Tenang dan membumi.',1,1,5,(SELECT id FROM categories WHERE nama='Parfum Unisex' LIMIT 1),(SELECT id FROM brands WHERE slug='djakarta-parfum'),'botol','EDP',NULL,1,1,0,0,'DATA DEMO — ilustrasi, harga/stok contoh.',1,0,0,NULL,NULL FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM products WHERE nama='Cendana Super' AND is_demo=1);
INSERT INTO product_images (product_id,image_path,alt_text,urutan) SELECT (SELECT id FROM products WHERE nama='Cendana Super' AND is_demo=1 LIMIT 1),'dp-p-cendana-super-2.jpg','Ilustrasi Cendana Super — komposisi kedua (demo)',1 FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM product_images WHERE product_id=(SELECT id FROM products WHERE nama='Cendana Super' AND is_demo=1 LIMIT 1));
INSERT IGNORE INTO product_audiences (product_id,audience) VALUES ((SELECT id FROM products WHERE nama='Cendana Super' AND is_demo=1 LIMIT 1),'unisex');
INSERT IGNORE INTO product_scents (product_id,scent_id) SELECT (SELECT id FROM products WHERE nama='Cendana Super' AND is_demo=1 LIMIT 1),id FROM scent_families WHERE slug='woody';
INSERT IGNORE INTO product_scents (product_id,scent_id) SELECT (SELECT id FROM products WHERE nama='Cendana Super' AND is_demo=1 LIMIT 1),id FROM scent_families WHERE slug='musky';
INSERT IGNORE INTO product_collections (product_id,collection_id) SELECT (SELECT id FROM products WHERE nama='Cendana Super' AND is_demo=1 LIMIT 1),id FROM collections WHERE slug='artisanal-niche';
INSERT IGNORE INTO product_variants (product_id,sku,label,volume_ml,solvent_type,concentration_tier,harga,stok,stock_unit,is_active,urutan) VALUES ((SELECT id FROM products WHERE nama='Cendana Super' AND is_demo=1 LIMIT 1), 'CS68-30', '30 ml', 30, NULL, NULL, 110000, 0, 'pcs', 1, 1);
INSERT IGNORE INTO product_variants (product_id,sku,label,volume_ml,solvent_type,concentration_tier,harga,stok,stock_unit,is_active,urutan) VALUES ((SELECT id FROM products WHERE nama='Cendana Super' AND is_demo=1 LIMIT 1), 'CS68-50', '50 ml', 50, NULL, NULL, 165000, 0, 'pcs', 1, 2);
UPDATE products p SET p.harga=(SELECT MIN(v.harga) FROM product_variants v WHERE v.product_id=p.id AND v.is_active=1), p.stok=(SELECT COALESCE(SUM(IF(v.stock_unit='ml', FLOOR(v.stok/GREATEST(COALESCE(v.volume_ml,1),1)), v.stok)),0) FROM product_variants v WHERE v.product_id=p.id AND v.is_active=1) WHERE p.id=(SELECT id FROM products WHERE nama='Cendana Super' AND is_demo=1 LIMIT 1);
-- Musk Tahara - Refill
INSERT INTO products (nama,harga,stok,gambar,deskripsi,is_active,tersedia,stok_minimum,category_id,brand_id,format_jual,concentration,notes_aroma,tester_tersedia,is_best_seller,is_new_arrival,is_recommended,catatan_internal,is_demo,promo_aktif,promo_persen,promo_mulai,promo_berakhir) SELECT 'Musk Tahara - Refill',0,0,'dp-p-musk-tahara-refill.jpg','Refill racikan toko: musk putih yang bersih dan lembut di kulit.',1,1,3,(SELECT id FROM categories WHERE nama='Parfum Unisex' LIMIT 1),(SELECT id FROM brands WHERE slug='djakarta-parfum'),'refill',NULL,NULL,1,1,0,0,'DATA DEMO — ilustrasi, harga/stok contoh.',1,0,0,NULL,NULL FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM products WHERE nama='Musk Tahara - Refill' AND is_demo=1);
INSERT INTO product_images (product_id,image_path,alt_text,urutan) SELECT (SELECT id FROM products WHERE nama='Musk Tahara - Refill' AND is_demo=1 LIMIT 1),'dp-p-musk-tahara-refill-2.jpg','Ilustrasi Musk Tahara - Refill — komposisi kedua (demo)',1 FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM product_images WHERE product_id=(SELECT id FROM products WHERE nama='Musk Tahara - Refill' AND is_demo=1 LIMIT 1));
INSERT IGNORE INTO product_audiences (product_id,audience) VALUES ((SELECT id FROM products WHERE nama='Musk Tahara - Refill' AND is_demo=1 LIMIT 1),'unisex');
INSERT IGNORE INTO product_scents (product_id,scent_id) SELECT (SELECT id FROM products WHERE nama='Musk Tahara - Refill' AND is_demo=1 LIMIT 1),id FROM scent_families WHERE slug='musky';
INSERT IGNORE INTO product_scents (product_id,scent_id) SELECT (SELECT id FROM products WHERE nama='Musk Tahara - Refill' AND is_demo=1 LIMIT 1),id FROM scent_families WHERE slug='powdery';
INSERT IGNORE INTO product_scents (product_id,scent_id) SELECT (SELECT id FROM products WHERE nama='Musk Tahara - Refill' AND is_demo=1 LIMIT 1),id FROM scent_families WHERE slug='fresh';
INSERT IGNORE INTO product_variants (product_id,sku,label,volume_ml,solvent_type,concentration_tier,harga,stok,stock_unit,is_active,urutan) VALUES ((SELECT id FROM products WHERE nama='Musk Tahara - Refill' AND is_demo=1 LIMIT 1), 'MTR11-10-NAR', '10 ml', 10, 'non_alcohol', 'Regular', 22000, 0, 'ml', 1, 1);
INSERT IGNORE INTO product_variants (product_id,sku,label,volume_ml,solvent_type,concentration_tier,harga,stok,stock_unit,is_active,urutan) VALUES ((SELECT id FROM products WHERE nama='Musk Tahara - Refill' AND is_demo=1 LIMIT 1), 'MTR11-10-NAS', '10 ml', 10, 'non_alcohol', 'Strong/Premium', 27000, 0, 'ml', 1, 2);
INSERT IGNORE INTO product_variants (product_id,sku,label,volume_ml,solvent_type,concentration_tier,harga,stok,stock_unit,is_active,urutan) VALUES ((SELECT id FROM products WHERE nama='Musk Tahara - Refill' AND is_demo=1 LIMIT 1), 'MTR11-20-NAR', '20 ml', 20, 'non_alcohol', 'Regular', 36000, 0, 'ml', 1, 3);
INSERT IGNORE INTO product_variants (product_id,sku,label,volume_ml,solvent_type,concentration_tier,harga,stok,stock_unit,is_active,urutan) VALUES ((SELECT id FROM products WHERE nama='Musk Tahara - Refill' AND is_demo=1 LIMIT 1), 'MTR11-20-NAS', '20 ml', 20, 'non_alcohol', 'Strong/Premium', 45000, 0, 'ml', 1, 4);
INSERT IGNORE INTO product_variants (product_id,sku,label,volume_ml,solvent_type,concentration_tier,harga,stok,stock_unit,is_active,urutan) VALUES ((SELECT id FROM products WHERE nama='Musk Tahara - Refill' AND is_demo=1 LIMIT 1), 'MTR11-30-NAR', '30 ml', 30, 'non_alcohol', 'Regular', 52000, 0, 'ml', 1, 5);
INSERT IGNORE INTO product_variants (product_id,sku,label,volume_ml,solvent_type,concentration_tier,harga,stok,stock_unit,is_active,urutan) VALUES ((SELECT id FROM products WHERE nama='Musk Tahara - Refill' AND is_demo=1 LIMIT 1), 'MTR11-30-NAS', '30 ml', 30, 'non_alcohol', 'Strong/Premium', 65000, 0, 'ml', 1, 6);
INSERT IGNORE INTO product_variants (product_id,sku,label,volume_ml,solvent_type,concentration_tier,harga,stok,stock_unit,is_active,urutan) VALUES ((SELECT id FROM products WHERE nama='Musk Tahara - Refill' AND is_demo=1 LIMIT 1), 'MTR11-50-NAR', '50 ml', 50, 'non_alcohol', 'Regular', 82000, 0, 'ml', 1, 7);
INSERT IGNORE INTO product_variants (product_id,sku,label,volume_ml,solvent_type,concentration_tier,harga,stok,stock_unit,is_active,urutan) VALUES ((SELECT id FROM products WHERE nama='Musk Tahara - Refill' AND is_demo=1 LIMIT 1), 'MTR11-50-NAS', '50 ml', 50, 'non_alcohol', 'Strong/Premium', 102000, 0, 'ml', 1, 8);
UPDATE products p SET p.harga=(SELECT MIN(v.harga) FROM product_variants v WHERE v.product_id=p.id AND v.is_active=1), p.stok=(SELECT COALESCE(SUM(IF(v.stock_unit='ml', FLOOR(v.stok/GREATEST(COALESCE(v.volume_ml,1),1)), v.stok)),0) FROM product_variants v WHERE v.product_id=p.id AND v.is_active=1) WHERE p.id=(SELECT id FROM products WHERE nama='Musk Tahara - Refill' AND is_demo=1 LIMIT 1);
-- Body Mist Mykonos XOXO
INSERT INTO products (nama,harga,stok,gambar,deskripsi,is_active,tersedia,stok_minimum,category_id,brand_id,format_jual,concentration,notes_aroma,tester_tersedia,is_best_seller,is_new_arrival,is_recommended,catatan_internal,is_demo,promo_aktif,promo_persen,promo_mulai,promo_berakhir) SELECT 'Body Mist Mykonos XOXO',0,0,'dp-p-body-mist-mykonos-xoxo.jpg','Body mist ringan beraroma floral-fruity untuk dipakai seharian.',1,1,5,(SELECT id FROM categories WHERE nama='Body Mist' LIMIT 1),(SELECT id FROM brands WHERE slug='mykonos'),'botol','Body Mist',NULL,1,0,1,0,'DATA DEMO — ilustrasi, harga/stok contoh.',1,0,0,NULL,NULL FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM products WHERE nama='Body Mist Mykonos XOXO' AND is_demo=1);
INSERT INTO product_images (product_id,image_path,alt_text,urutan) SELECT (SELECT id FROM products WHERE nama='Body Mist Mykonos XOXO' AND is_demo=1 LIMIT 1),'dp-p-body-mist-mykonos-xoxo-2.jpg','Ilustrasi Body Mist Mykonos XOXO — komposisi kedua (demo)',1 FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM product_images WHERE product_id=(SELECT id FROM products WHERE nama='Body Mist Mykonos XOXO' AND is_demo=1 LIMIT 1));
INSERT IGNORE INTO product_audiences (product_id,audience) VALUES ((SELECT id FROM products WHERE nama='Body Mist Mykonos XOXO' AND is_demo=1 LIMIT 1),'wanita');
INSERT IGNORE INTO product_scents (product_id,scent_id) SELECT (SELECT id FROM products WHERE nama='Body Mist Mykonos XOXO' AND is_demo=1 LIMIT 1),id FROM scent_families WHERE slug='floral';
INSERT IGNORE INTO product_scents (product_id,scent_id) SELECT (SELECT id FROM products WHERE nama='Body Mist Mykonos XOXO' AND is_demo=1 LIMIT 1),id FROM scent_families WHERE slug='fruity';
INSERT IGNORE INTO product_variants (product_id,sku,label,volume_ml,solvent_type,concentration_tier,harga,stok,stock_unit,is_active,urutan) VALUES ((SELECT id FROM products WHERE nama='Body Mist Mykonos XOXO' AND is_demo=1 LIMIT 1), 'BMMX16-100', '100 ml', 100, NULL, NULL, 75000, 0, 'pcs', 1, 1);
UPDATE products p SET p.harga=(SELECT MIN(v.harga) FROM product_variants v WHERE v.product_id=p.id AND v.is_active=1), p.stok=(SELECT COALESCE(SUM(IF(v.stock_unit='ml', FLOOR(v.stok/GREATEST(COALESCE(v.volume_ml,1),1)), v.stok)),0) FROM product_variants v WHERE v.product_id=p.id AND v.is_active=1) WHERE p.id=(SELECT id FROM products WHERE nama='Body Mist Mykonos XOXO' AND is_demo=1 LIMIT 1);
-- Body Mist Aqua Fresh
INSERT INTO products (nama,harga,stok,gambar,deskripsi,is_active,tersedia,stok_minimum,category_id,brand_id,format_jual,concentration,notes_aroma,tester_tersedia,is_best_seller,is_new_arrival,is_recommended,catatan_internal,is_demo,promo_aktif,promo_persen,promo_mulai,promo_berakhir) SELECT 'Body Mist Aqua Fresh',0,0,'dp-p-body-mist-aqua-fresh.jpg','Body mist aquatic dingin dan ringan untuk cuaca panas.',1,1,5,(SELECT id FROM categories WHERE nama='Body Mist' LIMIT 1),(SELECT id FROM brands WHERE slug='velixir'),'botol','Body Mist',NULL,1,0,0,0,'DATA DEMO — ilustrasi, harga/stok contoh.',1,0,0,NULL,NULL FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM products WHERE nama='Body Mist Aqua Fresh' AND is_demo=1);
INSERT INTO product_images (product_id,image_path,alt_text,urutan) SELECT (SELECT id FROM products WHERE nama='Body Mist Aqua Fresh' AND is_demo=1 LIMIT 1),'dp-p-body-mist-aqua-fresh-2.jpg','Ilustrasi Body Mist Aqua Fresh — komposisi kedua (demo)',1 FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM product_images WHERE product_id=(SELECT id FROM products WHERE nama='Body Mist Aqua Fresh' AND is_demo=1 LIMIT 1));
INSERT IGNORE INTO product_audiences (product_id,audience) VALUES ((SELECT id FROM products WHERE nama='Body Mist Aqua Fresh' AND is_demo=1 LIMIT 1),'unisex');
INSERT IGNORE INTO product_scents (product_id,scent_id) SELECT (SELECT id FROM products WHERE nama='Body Mist Aqua Fresh' AND is_demo=1 LIMIT 1),id FROM scent_families WHERE slug='aquatic';
INSERT IGNORE INTO product_scents (product_id,scent_id) SELECT (SELECT id FROM products WHERE nama='Body Mist Aqua Fresh' AND is_demo=1 LIMIT 1),id FROM scent_families WHERE slug='fresh';
INSERT IGNORE INTO product_variants (product_id,sku,label,volume_ml,solvent_type,concentration_tier,harga,stok,stock_unit,is_active,urutan) VALUES ((SELECT id FROM products WHERE nama='Body Mist Aqua Fresh' AND is_demo=1 LIMIT 1), 'BMAF90-100', '100 ml', 100, NULL, NULL, 50000, 0, 'pcs', 1, 1);
INSERT IGNORE INTO product_variants (product_id,sku,label,volume_ml,solvent_type,concentration_tier,harga,stok,stock_unit,is_active,urutan) VALUES ((SELECT id FROM products WHERE nama='Body Mist Aqua Fresh' AND is_demo=1 LIMIT 1), 'BMAF90-200', '200 ml', 200, NULL, NULL, 85000, 0, 'pcs', 1, 2);
UPDATE products p SET p.harga=(SELECT MIN(v.harga) FROM product_variants v WHERE v.product_id=p.id AND v.is_active=1), p.stok=(SELECT COALESCE(SUM(IF(v.stock_unit='ml', FLOOR(v.stok/GREATEST(COALESCE(v.volume_ml,1),1)), v.stok)),0) FROM product_variants v WHERE v.product_id=p.id AND v.is_active=1) WHERE p.id=(SELECT id FROM products WHERE nama='Body Mist Aqua Fresh' AND is_demo=1 LIMIT 1);
-- Travel Mykonos Reflection
INSERT INTO products (nama,harga,stok,gambar,deskripsi,is_active,tersedia,stok_minimum,category_id,brand_id,format_jual,concentration,notes_aroma,tester_tersedia,is_best_seller,is_new_arrival,is_recommended,catatan_internal,is_demo,promo_aktif,promo_persen,promo_mulai,promo_berakhir) SELECT 'Travel Mykonos Reflection',0,0,'dp-p-travel-mykonos-reflection.jpg','Mykonos Reflection dalam ukuran mini yang praktis dibawa bepergian.',1,1,5,(SELECT id FROM categories WHERE nama='Travel Size' LIMIT 1),(SELECT id FROM brands WHERE slug='mykonos'),'botol','EDP',NULL,1,0,1,0,'DATA DEMO — ilustrasi, harga/stok contoh.',1,0,0,NULL,NULL FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM products WHERE nama='Travel Mykonos Reflection' AND is_demo=1);
INSERT INTO product_images (product_id,image_path,alt_text,urutan) SELECT (SELECT id FROM products WHERE nama='Travel Mykonos Reflection' AND is_demo=1 LIMIT 1),'dp-p-travel-mykonos-reflection-2.jpg','Ilustrasi Travel Mykonos Reflection — komposisi kedua (demo)',1 FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM product_images WHERE product_id=(SELECT id FROM products WHERE nama='Travel Mykonos Reflection' AND is_demo=1 LIMIT 1));
INSERT IGNORE INTO product_audiences (product_id,audience) VALUES ((SELECT id FROM products WHERE nama='Travel Mykonos Reflection' AND is_demo=1 LIMIT 1),'pria');
INSERT IGNORE INTO product_scents (product_id,scent_id) SELECT (SELECT id FROM products WHERE nama='Travel Mykonos Reflection' AND is_demo=1 LIMIT 1),id FROM scent_families WHERE slug='citrus';
INSERT IGNORE INTO product_scents (product_id,scent_id) SELECT (SELECT id FROM products WHERE nama='Travel Mykonos Reflection' AND is_demo=1 LIMIT 1),id FROM scent_families WHERE slug='fruity';
INSERT IGNORE INTO product_scents (product_id,scent_id) SELECT (SELECT id FROM products WHERE nama='Travel Mykonos Reflection' AND is_demo=1 LIMIT 1),id FROM scent_families WHERE slug='woody';
INSERT IGNORE INTO product_variants (product_id,sku,label,volume_ml,solvent_type,concentration_tier,harga,stok,stock_unit,is_active,urutan) VALUES ((SELECT id FROM products WHERE nama='Travel Mykonos Reflection' AND is_demo=1 LIMIT 1), 'TMR85-10', '10 ml', 10, NULL, NULL, 55000, 0, 'pcs', 1, 1);
INSERT IGNORE INTO product_variants (product_id,sku,label,volume_ml,solvent_type,concentration_tier,harga,stok,stock_unit,is_active,urutan) VALUES ((SELECT id FROM products WHERE nama='Travel Mykonos Reflection' AND is_demo=1 LIMIT 1), 'TMR85-15', '15 ml', 15, NULL, NULL, 75000, 0, 'pcs', 1, 2);
UPDATE products p SET p.harga=(SELECT MIN(v.harga) FROM product_variants v WHERE v.product_id=p.id AND v.is_active=1), p.stok=(SELECT COALESCE(SUM(IF(v.stock_unit='ml', FLOOR(v.stok/GREATEST(COALESCE(v.volume_ml,1),1)), v.stok)),0) FROM product_variants v WHERE v.product_id=p.id AND v.is_active=1) WHERE p.id=(SELECT id FROM products WHERE nama='Travel Mykonos Reflection' AND is_demo=1 LIMIT 1);
-- Travel Bro n Sis Noir
INSERT INTO products (nama,harga,stok,gambar,deskripsi,is_active,tersedia,stok_minimum,category_id,brand_id,format_jual,concentration,notes_aroma,tester_tersedia,is_best_seller,is_new_arrival,is_recommended,catatan_internal,is_demo,promo_aktif,promo_persen,promo_mulai,promo_berakhir) SELECT 'Travel Bro n Sis Noir',0,0,'dp-p-travel-bro-n-sis-noir.jpg','Bro n Sis Noir ukuran travel, siap masuk ke saku dan tas.',1,1,5,(SELECT id FROM categories WHERE nama='Travel Size' LIMIT 1),(SELECT id FROM brands WHERE slug='bro-n-sis'),'botol','EDT',NULL,1,0,0,0,'DATA DEMO — ilustrasi, harga/stok contoh.',1,0,0,NULL,NULL FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM products WHERE nama='Travel Bro n Sis Noir' AND is_demo=1);
INSERT INTO product_images (product_id,image_path,alt_text,urutan) SELECT (SELECT id FROM products WHERE nama='Travel Bro n Sis Noir' AND is_demo=1 LIMIT 1),'dp-p-travel-bro-n-sis-noir-2.jpg','Ilustrasi Travel Bro n Sis Noir — komposisi kedua (demo)',1 FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM product_images WHERE product_id=(SELECT id FROM products WHERE nama='Travel Bro n Sis Noir' AND is_demo=1 LIMIT 1));
INSERT IGNORE INTO product_audiences (product_id,audience) VALUES ((SELECT id FROM products WHERE nama='Travel Bro n Sis Noir' AND is_demo=1 LIMIT 1),'pria');
INSERT IGNORE INTO product_scents (product_id,scent_id) SELECT (SELECT id FROM products WHERE nama='Travel Bro n Sis Noir' AND is_demo=1 LIMIT 1),id FROM scent_families WHERE slug='woody';
INSERT IGNORE INTO product_scents (product_id,scent_id) SELECT (SELECT id FROM products WHERE nama='Travel Bro n Sis Noir' AND is_demo=1 LIMIT 1),id FROM scent_families WHERE slug='musky';
INSERT IGNORE INTO product_variants (product_id,sku,label,volume_ml,solvent_type,concentration_tier,harga,stok,stock_unit,is_active,urutan) VALUES ((SELECT id FROM products WHERE nama='Travel Bro n Sis Noir' AND is_demo=1 LIMIT 1), 'TBNSN72-10', '10 ml', 10, NULL, NULL, 40000, 0, 'pcs', 1, 1);
UPDATE products p SET p.harga=(SELECT MIN(v.harga) FROM product_variants v WHERE v.product_id=p.id AND v.is_active=1), p.stok=(SELECT COALESCE(SUM(IF(v.stock_unit='ml', FLOOR(v.stok/GREATEST(COALESCE(v.volume_ml,1),1)), v.stok)),0) FROM product_variants v WHERE v.product_id=p.id AND v.is_active=1) WHERE p.id=(SELECT id FROM products WHERE nama='Travel Bro n Sis Noir' AND is_demo=1 LIMIT 1);
-- Gift Set Mykonos Duo
INSERT INTO products (nama,harga,stok,gambar,deskripsi,is_active,tersedia,stok_minimum,category_id,brand_id,format_jual,concentration,notes_aroma,tester_tersedia,is_best_seller,is_new_arrival,is_recommended,catatan_internal,is_demo,promo_aktif,promo_persen,promo_mulai,promo_berakhir) SELECT 'Gift Set Mykonos Duo',0,0,'dp-p-gift-set-mykonos-duo.jpg','Paket hadiah berisi dua botol mini Mykonos dalam kotak premium.',1,1,5,(SELECT id FROM categories WHERE nama='Gift Set' LIMIT 1),(SELECT id FROM brands WHERE slug='mykonos'),'botol',NULL,NULL,1,1,0,1,'DATA DEMO — ilustrasi, harga/stok contoh.',1,0,0,NULL,NULL FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM products WHERE nama='Gift Set Mykonos Duo' AND is_demo=1);
INSERT INTO product_images (product_id,image_path,alt_text,urutan) SELECT (SELECT id FROM products WHERE nama='Gift Set Mykonos Duo' AND is_demo=1 LIMIT 1),'dp-p-gift-set-mykonos-duo-2.jpg','Ilustrasi Gift Set Mykonos Duo — komposisi kedua (demo)',1 FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM product_images WHERE product_id=(SELECT id FROM products WHERE nama='Gift Set Mykonos Duo' AND is_demo=1 LIMIT 1));
INSERT IGNORE INTO product_audiences (product_id,audience) VALUES ((SELECT id FROM products WHERE nama='Gift Set Mykonos Duo' AND is_demo=1 LIMIT 1),'unisex');
INSERT IGNORE INTO product_scents (product_id,scent_id) SELECT (SELECT id FROM products WHERE nama='Gift Set Mykonos Duo' AND is_demo=1 LIMIT 1),id FROM scent_families WHERE slug='citrus';
INSERT IGNORE INTO product_scents (product_id,scent_id) SELECT (SELECT id FROM products WHERE nama='Gift Set Mykonos Duo' AND is_demo=1 LIMIT 1),id FROM scent_families WHERE slug='fruity';
INSERT IGNORE INTO product_scents (product_id,scent_id) SELECT (SELECT id FROM products WHERE nama='Gift Set Mykonos Duo' AND is_demo=1 LIMIT 1),id FROM scent_families WHERE slug='woody';
INSERT IGNORE INTO product_variants (product_id,sku,label,volume_ml,solvent_type,concentration_tier,harga,stok,stock_unit,is_active,urutan) VALUES ((SELECT id FROM products WHERE nama='Gift Set Mykonos Duo' AND is_demo=1 LIMIT 1), 'GSMD35-PKT', 'Paket', NULL, NULL, NULL, 250000, 0, 'pcs', 1, 1);
UPDATE products p SET p.harga=(SELECT MIN(v.harga) FROM product_variants v WHERE v.product_id=p.id AND v.is_active=1), p.stok=(SELECT COALESCE(SUM(IF(v.stock_unit='ml', FLOOR(v.stok/GREATEST(COALESCE(v.volume_ml,1),1)), v.stok)),0) FROM product_variants v WHERE v.product_id=p.id AND v.is_active=1) WHERE p.id=(SELECT id FROM products WHERE nama='Gift Set Mykonos Duo' AND is_demo=1 LIMIT 1);
-- Gift Set His Dark
INSERT INTO products (nama,harga,stok,gambar,deskripsi,is_active,tersedia,stok_minimum,category_id,brand_id,format_jual,concentration,notes_aroma,tester_tersedia,is_best_seller,is_new_arrival,is_recommended,catatan_internal,is_demo,promo_aktif,promo_persen,promo_mulai,promo_berakhir) SELECT 'Gift Set His Dark',0,0,'dp-p-gift-set-his-dark.jpg','Paket hadiah untuk dia: parfum woody-spicy dan travel size dalam kotak hitam elegan.',1,1,5,(SELECT id FROM categories WHERE nama='Gift Set' LIMIT 1),(SELECT id FROM brands WHERE slug='bro-n-sis'),'botol',NULL,NULL,1,0,0,1,'DATA DEMO — ilustrasi, harga/stok contoh.',1,0,0,NULL,NULL FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM products WHERE nama='Gift Set His Dark' AND is_demo=1);
INSERT INTO product_images (product_id,image_path,alt_text,urutan) SELECT (SELECT id FROM products WHERE nama='Gift Set His Dark' AND is_demo=1 LIMIT 1),'dp-p-gift-set-his-dark-2.jpg','Ilustrasi Gift Set His Dark — komposisi kedua (demo)',1 FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM product_images WHERE product_id=(SELECT id FROM products WHERE nama='Gift Set His Dark' AND is_demo=1 LIMIT 1));
INSERT IGNORE INTO product_audiences (product_id,audience) VALUES ((SELECT id FROM products WHERE nama='Gift Set His Dark' AND is_demo=1 LIMIT 1),'pria');
INSERT IGNORE INTO product_scents (product_id,scent_id) SELECT (SELECT id FROM products WHERE nama='Gift Set His Dark' AND is_demo=1 LIMIT 1),id FROM scent_families WHERE slug='woody';
INSERT IGNORE INTO product_scents (product_id,scent_id) SELECT (SELECT id FROM products WHERE nama='Gift Set His Dark' AND is_demo=1 LIMIT 1),id FROM scent_families WHERE slug='spicy';
INSERT IGNORE INTO product_variants (product_id,sku,label,volume_ml,solvent_type,concentration_tier,harga,stok,stock_unit,is_active,urutan) VALUES ((SELECT id FROM products WHERE nama='Gift Set His Dark' AND is_demo=1 LIMIT 1), 'GSHD25-PKT', 'Paket', NULL, NULL, NULL, 350000, 0, 'pcs', 1, 1);
UPDATE products p SET p.harga=(SELECT MIN(v.harga) FROM product_variants v WHERE v.product_id=p.id AND v.is_active=1), p.stok=(SELECT COALESCE(SUM(IF(v.stock_unit='ml', FLOOR(v.stok/GREATEST(COALESCE(v.volume_ml,1),1)), v.stok)),0) FROM product_variants v WHERE v.product_id=p.id AND v.is_active=1) WHERE p.id=(SELECT id FROM products WHERE nama='Gift Set His Dark' AND is_demo=1 LIMIT 1);

-- Kurasi koleksi khusus: Musk Tahara ditempatkan sebagai contoh koleksi Arabian. Ini tag kurasi toko, bukan klaim produsen.
INSERT IGNORE INTO product_collections (product_id, collection_id)
SELECT p.id, c.id FROM products p JOIN collections c ON c.slug = 'arabian'
WHERE p.is_demo = 1 AND p.nama = 'Musk Tahara - Refill';

-- 3) Keamanan katalog: stok 0 dan matikan klaim tester/bestseller/new/rekomendasi/promo pada produk contoh.
UPDATE product_variants pv
JOIN products p ON p.id = pv.product_id
SET pv.stok = 0
WHERE p.is_demo = 1 AND p.nama IN ('Mykonos Reflection', 'Mykonos Empire', 'Velixir Poseidon', 'Mykonos XOXO', 'Bro n Sis Rose', 'Blush Vanilla - Refill', 'Velixir Concordia', 'Cendana Super', 'Musk Tahara - Refill', 'Body Mist Mykonos XOXO', 'Body Mist Aqua Fresh', 'Travel Mykonos Reflection', 'Travel Bro n Sis Noir', 'Gift Set Mykonos Duo', 'Gift Set His Dark');

UPDATE products p
SET p.stok = 0,
    p.tester_tersedia = 0,
    p.is_best_seller = 0,
    p.is_new_arrival = 0,
    p.is_recommended = 0,
    p.promo_aktif = 0,
    p.promo_persen = 0,
    p.promo_harga = NULL,
    p.promo_mulai = NULL,
    p.promo_berakhir = NULL
WHERE p.is_demo = 1 AND p.nama IN ('Mykonos Reflection', 'Mykonos Empire', 'Velixir Poseidon', 'Mykonos XOXO', 'Bro n Sis Rose', 'Blush Vanilla - Refill', 'Velixir Concordia', 'Cendana Super', 'Musk Tahara - Refill', 'Body Mist Mykonos XOXO', 'Body Mist Aqua Fresh', 'Travel Mykonos Reflection', 'Travel Bro n Sis Noir', 'Gift Set Mykonos Duo', 'Gift Set His Dark');

COMMIT;

-- 4) JANGAN jalankan sebelum pemilik toko mengonfirmasi nama, merek, foto, harga, ukuran dan stok.
-- Setelah seluruh data sudah benar, ubah status demo produk ini dengan perintah manual berikut:
-- UPDATE products SET is_demo = 0 WHERE is_demo = 1 AND nama IN (
-- 'Mykonos Reflection','Mykonos Empire','Velixir Poseidon','Mykonos XOXO','Bro n Sis Rose',
-- 'Blush Vanilla - Refill','Velixir Concordia','Cendana Super','Musk Tahara - Refill',
-- 'Body Mist Mykonos XOXO','Body Mist Aqua Fresh','Travel Mykonos Reflection',
-- 'Travel Bro n Sis Noir','Gift Set Mykonos Duo','Gift Set His Dark'
-- );

-- ======== migrations/20261218_ecommerce_final.sql ========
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
