-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Dec 19, 2026 at 02:24 AM
-- Server version: 10.4.32-MariaDB
-- PHP Version: 8.2.12

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `db_parfum`
--

-- --------------------------------------------------------

--
-- Table structure for table `admin`
--

CREATE TABLE `admin` (
  `id` int(11) NOT NULL,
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
  `updated_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `admin`
--

INSERT INTO `admin` (`id`, `username`, `password`, `created_at`, `nama_lengkap`, `email`, `role`, `status`, `last_login_at`, `failed_logins`, `locked_until`, `updated_at`) VALUES
(1, 'AdminParfum', '$2y$10$hkYm1p0ILDMQPqMAXVzV8.JV7KoS2bQVX0ofWKmUNMiYgVsBNCqmW', '2026-12-18 23:39:21', 'Admin Djakarta Parfum', NULL, 'super_admin', 'aktif', '2026-12-19 06:40:24', 0, NULL, NULL);

-- --------------------------------------------------------

--
-- Table structure for table `admin_activity_logs`
--

CREATE TABLE `admin_activity_logs` (
  `id` int(11) NOT NULL,
  `admin_id` int(11) DEFAULT NULL,
  `username` varchar(50) NOT NULL DEFAULT '',
  `modul` varchar(30) NOT NULL DEFAULT '',
  `aksi` varchar(60) NOT NULL,
  `detail` text DEFAULT NULL,
  `ip` varchar(45) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `admin_activity_logs`
--

INSERT INTO `admin_activity_logs` (`id`, `admin_id`, `username`, `modul`, `aksi`, `detail`, `ip`, `created_at`) VALUES
(1, 1, 'AdminParfum', 'auth', 'login', 'Login berhasil', '::1', '2026-12-19 06:40:24'),
(2, 1, 'AdminParfum', 'pesanan', 'ubah_status', 'order #1: Menunggu -> Dikonfirmasi', '::1', '2026-12-19 08:20:27'),
(3, 1, 'AdminParfum', 'pesanan', 'ubah_status', 'order #1: Dikonfirmasi -> Diproses', '::1', '2026-12-19 08:20:28'),
(4, 1, 'AdminParfum', 'pesanan', 'ubah_status', 'order #1: Diproses -> Siap Diantar', '::1', '2026-12-19 08:20:29'),
(5, 1, 'AdminParfum', 'pesanan', 'ubah_status', 'order #1: Siap Diantar -> Dikirim', '::1', '2026-12-19 08:20:29'),
(6, 1, 'AdminParfum', 'pembayaran', 'ubah_status', 'payment #1: Menunggu -> Lunas', '::1', '2026-12-19 08:20:46'),
(7, 1, 'AdminParfum', 'pesanan', 'ubah_status', 'order #1: Dikirim -> Selesai', '::1', '2026-12-19 08:20:50');

-- --------------------------------------------------------

--
-- Table structure for table `admin_login_history`
--

CREATE TABLE `admin_login_history` (
  `id` int(11) NOT NULL,
  `admin_id` int(11) DEFAULT NULL,
  `username` varchar(50) NOT NULL,
  `sukses` tinyint(1) NOT NULL DEFAULT 0,
  `ip` varchar(45) DEFAULT NULL,
  `user_agent` varchar(255) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `admin_login_history`
--

INSERT INTO `admin_login_history` (`id`, `admin_id`, `username`, `sukses`, `ip`, `user_agent`, `created_at`) VALUES
(1, 1, 'AdminParfum', 0, '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/159.0.0.0 Safari/537.36', '2026-12-19 06:40:01'),
(2, 1, 'AdminParfum', 1, '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/159.0.0.0 Safari/537.36', '2026-12-19 06:40:24');

-- --------------------------------------------------------

--
-- Table structure for table `admin_notifications`
--

CREATE TABLE `admin_notifications` (
  `id` int(11) NOT NULL,
  `id_order` int(11) DEFAULT NULL,
  `jenis` varchar(40) NOT NULL,
  `judul` varchar(150) NOT NULL,
  `pesan` varchar(500) NOT NULL,
  `link` varchar(255) DEFAULT NULL,
  `dibaca` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `admin_notifications`
--

INSERT INTO `admin_notifications` (`id`, `id_order`, `jenis`, `judul`, `pesan`, `link`, `dibaca`, `created_at`) VALUES
(1, 1, 'pesanan', 'Pesanan baru masuk', 'Febri memesan INV261219CC74D9 senilai Rp 700.000. Segera proses pesanannya.', 'pesanan_detail.php?id=1', 0, '2026-12-19 08:19:24');

-- --------------------------------------------------------

--
-- Table structure for table `admin_roles`
--

CREATE TABLE `admin_roles` (
  `role_key` varchar(30) NOT NULL,
  `nama` varchar(60) NOT NULL,
  `deskripsi` varchar(255) NOT NULL DEFAULT '',
  `is_system` tinyint(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `admin_roles`
--

INSERT INTO `admin_roles` (`role_key`, `nama`, `deskripsi`, `is_system`) VALUES
('administrator', 'Administrator', 'Mengelola seluruh modul operasional; tidak dapat mengubah role/hak akses.', 1),
('staff_pelanggan', 'Staff Pelanggan', 'Pelanggan, CRM, dan testimoni.', 1),
('staff_pembayaran', 'Staff Pembayaran', 'Pembayaran, pengeluaran, dan laporan keuangan.', 1),
('staff_pesanan', 'Staff Pesanan/Operasional', 'Pesanan, pengiriman, pengembalian, dan testimoni.', 1),
('staff_produk', 'Staff Produk', 'Produk, kategori, stok, dan promo.', 1),
('super_admin', 'Super Admin', 'Hak akses penuh, termasuk mengelola role dan administrator.', 1);

-- --------------------------------------------------------

--
-- Table structure for table `announcements`
--

CREATE TABLE `announcements` (
  `id` int(11) NOT NULL,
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
  `updated_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `app_settings`
--

CREATE TABLE `app_settings` (
  `k` varchar(60) NOT NULL,
  `v` text DEFAULT NULL,
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `app_settings`
--

INSERT INTO `app_settings` (`k`, `v`, `updated_at`) VALUES
('ecom_schema_version', '2026121802', '2026-12-19 06:39:30'),
('feature_schema_version', '20261201-1', '2026-12-16 03:47:04'),
('ongkir_note', 'Ongkos kirim dikonfirmasi oleh toko setelah pesanan diterima.', '2026-12-19 06:39:30'),
('ops_schema_version', '3', '2026-12-15 14:40:36'),
('parfum_schema_version', '2026121602', '2026-12-17 03:13:34'),
('pickup_note', 'Tunjukkan kode pesanan saat mengambil. Pembayaran COD dilakukan di toko ketika barang diambil.', '2026-12-19 06:39:30'),
('store_hours_text', 'Setiap hari, 10.00 – 22.00 WIB', '2026-12-19 06:39:28'),
('store_name', 'Djakarta Parfum', '2026-12-19 06:39:28');

-- --------------------------------------------------------

--
-- Table structure for table `app_settings_draft`
--

CREATE TABLE `app_settings_draft` (
  `k` varchar(60) NOT NULL,
  `v` text DEFAULT NULL,
  `updated_by` varchar(60) DEFAULT NULL,
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `blog_categories`
--

CREATE TABLE `blog_categories` (
  `id` int(11) NOT NULL,
  `nama` varchar(60) NOT NULL,
  `slug` varchar(80) NOT NULL,
  `urutan` int(11) NOT NULL DEFAULT 0,
  `aktif` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `blog_categories`
--

INSERT INTO `blog_categories` (`id`, `nama`, `slug`, `urutan`, `aktif`, `created_at`) VALUES
(1, 'Panduan Aroma', 'panduan-aroma', 1, 1, '2026-12-16 03:47:04'),
(2, 'Tips & Trik', 'tips-trik', 2, 1, '2026-12-16 03:47:04'),
(3, 'Produk & Koleksi', 'produk-koleksi', 3, 1, '2026-12-16 03:47:04'),
(4, 'Berita Toko', 'berita-toko', 4, 1, '2026-12-16 03:47:04');

-- --------------------------------------------------------

--
-- Table structure for table `blog_posts`
--

CREATE TABLE `blog_posts` (
  `id` int(11) NOT NULL,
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
  `updated_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `blog_posts`
--

INSERT INTO `blog_posts` (`id`, `judul`, `slug`, `kategori`, `ringkasan`, `isi`, `gambar`, `penulis`, `status`, `unggulan`, `waktu_baca`, `published_at`, `created_by`, `updated_by`, `created_at`, `updated_at`) VALUES
(1, 'Mengenal Keluarga Aroma Parfum', 'mengenal-keluarga-aroma', 'Panduan Aroma', 'Citrus, floral, woody, hingga oriental — kenali keluarga aroma agar mudah memilih parfum yang sesuai selera.', 'Keluarga aroma membantu mengelompokkan karakter wangi parfum. Citrus umumnya terasa segar dan ringan, floral identik dengan nuansa bunga, sedangkan woody memberi kesan hangat dan elegan.\\n\\nAroma lain seperti aquatic, fresh, musky, spicy, oriental/amber, aromatic, powdery, dan green memiliki karakter masing-masing. Satu parfum dapat memadukan lebih dari satu keluarga aroma.\\n\\nCara terbaik memilih adalah mencoba langsung. Kunjungi toko kami untuk mencoba tester pada produk yang tersedia, lalu pilih ukuran yang sesuai kebutuhan.', '', 'Tim Djakarta Parfum', 'published', 1, 4, '2026-12-01 09:00:00', NULL, NULL, '2026-12-16 03:47:04', NULL),
(2, 'Parfum Refill atau Parfum Botol? Ini Perbedaannya', 'refill-atau-botol', 'Panduan Aroma', 'Bingung memilih antara isi ulang dan kemasan botol? Simak perbedaan format penjualan di Djakarta Parfum.', 'Parfum refill adalah isi ulang yang disiapkan toko sesuai ukuran dan opsi racikan yang tersedia pada produk tersebut. Harga dan stok ditentukan per varian.\\n\\nParfum botol/kemasan dijual dalam kemasan produk dengan ukuran atau SKU yang tersedia. Pilihan varian mengikuti ukuran resmi produk.\\n\\nPada halaman produk, hanya opsi yang benar-benar tersedia yang ditampilkan, sehingga Anda tidak salah memesan.', '', 'Tim Djakarta Parfum', 'published', 0, 4, '2026-12-05 09:00:00', NULL, NULL, '2026-12-16 03:47:04', NULL),
(3, 'Tips Menyimpan Parfum agar Tetap Terjaga', 'tips-menyimpan-parfum', 'Tips & Trik', 'Simpan parfum dengan benar agar kualitas aromanya terjaga lebih lama.', 'Simpan parfum di tempat sejuk dan kering, jauh dari paparan sinar matahari langsung dan perubahan suhu yang ekstrem.\\n\\nPastikan tutup botol selalu rapat setelah digunakan. Kamar mandi yang lembap sebaiknya dihindari.\\n\\nJika ragu, tanyakan kepada kami di toko mengenai cara penyimpanan yang sesuai untuk produk Anda.', '', 'Tim Djakarta Parfum', 'published', 0, 3, '2026-12-10 09:00:00', NULL, NULL, '2026-12-16 03:47:04', NULL);

-- --------------------------------------------------------

--
-- Table structure for table `brands`
--

CREATE TABLE `brands` (
  `id` int(11) NOT NULL,
  `nama` varchar(100) NOT NULL,
  `slug` varchar(100) NOT NULL,
  `logo` varchar(255) DEFAULT NULL,
  `deskripsi` text DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `urutan` int(11) NOT NULL DEFAULT 0,
  `banner` varchar(120) DEFAULT NULL,
  `tagline` varchar(160) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `brands`
--

INSERT INTO `brands` (`id`, `nama`, `slug`, `logo`, `deskripsi`, `is_active`, `urutan`, `banner`, `tagline`) VALUES
(1, 'Mykonos', 'mykonos', NULL, 'Koleksi segar bernuansa Mediterania: citrus, fruity, dan woody.', 1, 1, 'dp-brand-mykonos.jpg', 'Fresh & Mediterranean'),
(2, 'Velixir', 'velixir', NULL, 'Seri aroma fresh aquatic dan fruity yang ringan.', 1, 2, 'dp-brand-velixir.jpg', 'Fresh Aquatic Series'),
(3, 'Bro n Sis', 'bro-n-sis', NULL, 'Duo koleksi pria dan wanita untuk gaya urban.', 1, 3, 'dp-brand-bronsis.jpg', 'Urban Duo'),
(4, 'Djakarta Parfum', 'djakarta-parfum', NULL, 'Racikan toko: refill dan seri inspirasi aroma populer.', 1, 4, 'dp-brand-djp.jpg', 'Signature Refill');

-- --------------------------------------------------------

--
-- Table structure for table `carts`
--

CREATE TABLE `carts` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `carts`
--

INSERT INTO `carts` (`id`, `user_id`, `created_at`, `updated_at`) VALUES
(1, 1, '2026-12-19 08:16:52', '2026-12-19 08:16:52');

-- --------------------------------------------------------

--
-- Table structure for table `cart_items`
--

CREATE TABLE `cart_items` (
  `id` int(11) NOT NULL,
  `cart_id` int(11) NOT NULL,
  `line_key` varchar(40) NOT NULL,
  `product_id` int(11) NOT NULL,
  `variant_id` int(11) DEFAULT NULL,
  `qty` int(11) NOT NULL DEFAULT 1,
  `options_json` text DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ;

-- --------------------------------------------------------

--
-- Table structure for table `categories`
--

CREATE TABLE `categories` (
  `id` int(11) NOT NULL,
  `nama` varchar(100) NOT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  `gambar` varchar(255) DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `urutan` int(11) NOT NULL DEFAULT 0,
  `slug` varchar(60) DEFAULT NULL,
  `deskripsi` varchar(255) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `categories`
--

INSERT INTO `categories` (`id`, `nama`, `created_at`, `gambar`, `is_active`, `urutan`, `slug`, `deskripsi`) VALUES
(1, 'Parfum Pria', '2026-12-19 06:39:27', 'dp-cat-pria.jpg', 1, 1, 'parfum-pria', 'Aroma maskulin: woody, fresh, sport, dan dark luxury.'),
(2, 'Parfum Wanita', '2026-12-19 06:39:27', 'dp-cat-wanita.jpg', 1, 2, 'parfum-wanita', 'Aroma feminin: floral, fruity, sweet, dan soft luxury.'),
(3, 'Parfum Unisex', '2026-12-19 06:39:27', 'dp-cat-unisex.jpg', 1, 3, 'parfum-unisex', 'Aroma netral untuk semua: amber, musk, woody, niche.'),
(4, 'Body Mist', '2026-12-19 06:39:27', 'dp-cat-bodymist.jpg', 1, 4, 'body-mist', 'Wewangian ringan untuk dipakai seharian.'),
(5, 'Travel Size', '2026-12-19 06:39:27', 'dp-cat-travel.jpg', 1, 5, 'travel-size', 'Ukuran mini yang praktis dibawa bepergian.'),
(6, 'Gift Set', '2026-12-19 06:39:27', 'dp-cat-giftset.jpg', 1, 6, 'gift-set', 'Paket hadiah parfum siap diberikan.');

-- --------------------------------------------------------

--
-- Table structure for table `collections`
--

CREATE TABLE `collections` (
  `id` int(11) NOT NULL,
  `nama` varchar(60) NOT NULL,
  `slug` varchar(60) NOT NULL,
  `deskripsi` varchar(255) DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `urutan` int(11) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `collections`
--

INSERT INTO `collections` (`id`, `nama`, `slug`, `deskripsi`, `is_active`, `urutan`) VALUES
(1, 'Arabian', 'arabian', 'Aroma bernuansa Timur Tengah: musk, oud, amber, dan rempah yang hangat dan tahan lama.', 1, 1),
(2, 'Sport', 'sport', 'Aroma segar dan energik untuk aktivitas luar ruang, olahraga, dan cuaca panas.', 1, 2),
(3, 'Artisanal/Niche', 'artisanal-niche', 'Kurasi aroma artisan dan niche dengan karakter unik, berbeda dari parfum arus utama.', 1, 3);

-- --------------------------------------------------------

--
-- Table structure for table `contact_messages`
--

CREATE TABLE `contact_messages` (
  `id` int(11) NOT NULL,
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
  `updated_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `contact_replies`
--

CREATE TABLE `contact_replies` (
  `id` int(11) NOT NULL,
  `message_id` int(11) NOT NULL,
  `admin_id` int(11) DEFAULT NULL,
  `admin_nama` varchar(60) DEFAULT NULL,
  `isi` text NOT NULL,
  `email_status` varchar(14) NOT NULL DEFAULT 'tidak_dikirim',
  `email_error` varchar(255) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `crm_interactions`
--

CREATE TABLE `crm_interactions` (
  `id` int(11) NOT NULL,
  `user_id` int(11) DEFAULT NULL,
  `lead_id` int(11) DEFAULT NULL,
  `jenis` varchar(16) NOT NULL DEFAULT 'Catatan',
  `ringkasan` varchar(500) NOT NULL,
  `admin_id` int(11) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `crm_leads`
--

CREATE TABLE `crm_leads` (
  `id` int(11) NOT NULL,
  `nama` varchar(100) NOT NULL,
  `email` varchar(120) DEFAULT NULL,
  `telepon` varchar(25) DEFAULT NULL,
  `sumber` varchar(40) NOT NULL DEFAULT 'Lainnya',
  `status` varchar(16) NOT NULL DEFAULT 'Baru',
  `catatan` text DEFAULT NULL,
  `user_id` int(11) DEFAULT NULL,
  `dibuat_oleh` int(11) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `expenses`
--

CREATE TABLE `expenses` (
  `id` int(11) NOT NULL,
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
  `void_by` int(11) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `expense_history`
--

CREATE TABLE `expense_history` (
  `id` int(11) NOT NULL,
  `expense_id` int(11) NOT NULL,
  `aksi` varchar(12) NOT NULL,
  `sebelum` text DEFAULT NULL,
  `sesudah` text DEFAULT NULL,
  `admin_id` int(11) DEFAULT NULL,
  `oleh` varchar(60) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Triggers `expense_history`
--
DELIMITER $$
CREATE TRIGGER `trg_expense_history_bd` BEFORE DELETE ON `expense_history` FOR EACH ROW BEGIN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'expense_history bersifat audit trail: tidak boleh dihapus'; END
$$
DELIMITER ;
DELIMITER $$
CREATE TRIGGER `trg_expense_history_bu` BEFORE UPDATE ON `expense_history` FOR EACH ROW BEGIN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'expense_history bersifat audit trail: tidak boleh diubah'; END
$$
DELIMITER ;

-- --------------------------------------------------------

--
-- Table structure for table `frequent_items`
--

CREATE TABLE `frequent_items` (
  `id` int(11) NOT NULL,
  `id_user` int(11) NOT NULL,
  `id_produk` int(11) NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `notifications`
--

CREATE TABLE `notifications` (
  `id` int(11) NOT NULL,
  `id_user` int(11) NOT NULL,
  `id_order` int(11) DEFAULT NULL,
  `jenis` varchar(40) NOT NULL,
  `judul` varchar(150) NOT NULL,
  `pesan` varchar(500) NOT NULL,
  `link` varchar(255) DEFAULT NULL,
  `dibaca` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `id_pengumuman` int(11) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `notifications`
--

INSERT INTO `notifications` (`id`, `id_user`, `id_order`, `jenis`, `judul`, `pesan`, `link`, `dibaca`, `created_at`, `id_pengumuman`) VALUES
(1, 1, 1, 'selesai', 'Pesanan selesai', 'Pesanan INV261219CC74D9 telah selesai (sudah diterima). Terima kasih! Kamu bisa memberi testimoni.', 'struk.php?id=1', 0, '2026-12-19 08:20:50', NULL);

-- --------------------------------------------------------

--
-- Table structure for table `orders`
--

CREATE TABLE `orders` (
  `id_order` int(11) NOT NULL,
  `id_user` int(11) NOT NULL,
  `kode_pesanan` varchar(20) NOT NULL,
  `nama_penerima` varchar(150) NOT NULL,
  `no_hp` varchar(25) NOT NULL,
  `email_pemesan` varchar(120) DEFAULT NULL,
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
  `provinsi` varchar(80) DEFAULT NULL,
  `kota` varchar(80) DEFAULT NULL,
  `kecamatan` varchar(80) DEFAULT NULL,
  `kelurahan` varchar(80) DEFAULT NULL,
  `kode_pos` varchar(10) DEFAULT NULL,
  `patokan` varchar(160) DEFAULT NULL,
  `ongkir_dikonfirmasi` tinyint(1) NOT NULL DEFAULT 1,
  `checkout_token` varchar(64) DEFAULT NULL,
  `cancel_by` varchar(20) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `orders`
--

INSERT INTO `orders` (`id_order`, `id_user`, `kode_pesanan`, `nama_penerima`, `no_hp`, `email_pemesan`, `alamat_pengiriman`, `metode_pengiriman`, `label_pengiriman`, `ongkir`, `metode_pembayaran`, `catatan`, `subtotal_produk`, `total_bayar`, `status`, `created_at`, `tipe_pesanan`, `stok_dikurangi`, `updated_at`, `completed_at`, `cancelled_at`, `cancel_reason`, `loyalty_value`, `loyalty_reward_id`, `loyalty_member_id`, `loyalty_discount`, `voucher_id`, `voucher_code`, `voucher_discount`, `is_demo`, `provinsi`, `kota`, `kecamatan`, `kelurahan`, `kode_pos`, `patokan`, `ongkir_dikonfirmasi`, `checkout_token`, `cancel_by`) VALUES
(1, 1, 'INV261219CC74D9', 'Febri', '08867577578', 'febrifebri5204@gmail.com', 'jln h moong, Kel. baru, Kec. pasar rebo, DKI Jakarta, DKI Jakarta 13780', 'antar', 'Dikirim ke Alamat', 0.00, 'COD', NULL, 700000.00, 700000.00, 'Selesai', '2026-12-19 08:19:24', 'delivery', 1, '2026-12-19 08:20:50', '2026-12-19 08:20:50', NULL, NULL, 0.00, NULL, NULL, 0.00, NULL, NULL, 0.00, 1, 'DKI Jakarta', 'DKI Jakarta', 'pasar rebo', 'baru', '13780', 'rumh', 0, '0656a022478bcd3252ab5a2004448f13', NULL);

-- --------------------------------------------------------

--
-- Table structure for table `order_items`
--

CREATE TABLE `order_items` (
  `id_item` int(11) NOT NULL,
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
  `satuan_stok` varchar(4) NOT NULL DEFAULT 'pcs'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `order_items`
--

INSERT INTO `order_items` (`id_item`, `id_order`, `id_produk`, `nama_produk`, `harga_satuan`, `qty`, `subtotal`, `is_loyalty_reward`, `harga_normal`, `loyalty_reward_id`, `id_variant`, `sku`, `varian_label`, `brand_nama`, `volume_ml`, `stok_dipotong`, `satuan_stok`) VALUES
(1, 1, 15, 'Gift Set His Dark — Paket', 350000.00, 2, 700000.00, 0, NULL, NULL, 56, 'GSHD25-PKT', 'Paket', 'Bro n Sis', NULL, 2, 'pcs');

-- --------------------------------------------------------

--
-- Table structure for table `order_status_history`
--

CREATE TABLE `order_status_history` (
  `id` int(11) NOT NULL,
  `order_id` int(11) NOT NULL,
  `status_lama` varchar(40) DEFAULT NULL,
  `status_baru` varchar(40) NOT NULL,
  `oleh` varchar(60) DEFAULT NULL,
  `catatan` varchar(255) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `order_status_history`
--

INSERT INTO `order_status_history` (`id`, `order_id`, `status_lama`, `status_baru`, `oleh`, `catatan`, `created_at`) VALUES
(1, 1, NULL, 'Menunggu', 'pelanggan', 'Pesanan dibuat (dikirim, COD)', '2026-12-19 08:19:24'),
(2, 1, 'Menunggu', 'Dikonfirmasi', 'AdminParfum', '', '2026-12-19 08:20:27'),
(3, 1, 'Dikonfirmasi', 'Diproses', 'AdminParfum', '', '2026-12-19 08:20:28'),
(4, 1, 'Diproses', 'Siap Diantar', 'AdminParfum', '', '2026-12-19 08:20:29'),
(5, 1, 'Siap Diantar', 'Dikirim', 'AdminParfum', '', '2026-12-19 08:20:29'),
(6, 1, 'Dikirim', 'Selesai', 'AdminParfum', '', '2026-12-19 08:20:50');

-- --------------------------------------------------------

--
-- Table structure for table `payments`
--

CREATE TABLE `payments` (
  `id` int(11) NOT NULL,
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
  `metode_kode` varchar(30) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `payments`
--

INSERT INTO `payments` (`id`, `order_id`, `kode_pesanan`, `nama_pembayar`, `metode`, `jumlah`, `status`, `catatan`, `paid_at`, `created_at`, `channel`, `bukti`, `bukti_at`, `verified_by`, `verified_at`, `refund_total`, `is_void`, `jumlah_dibayar`, `referensi`, `metode_kode`) VALUES
(1, 1, 'INV261219CC74D9', 'Febri', 'COD', 700000.00, 'Lunas', 'COD — bayar saat barang diterima', '2026-12-19 02:20:46', '2026-12-19 08:19:24', NULL, NULL, NULL, 1, '2026-12-19 08:20:46', 0.00, 0, NULL, NULL, NULL);

--
-- Triggers `payments`
--
DELIMITER $$
CREATE TRIGGER `trg_payments_bd` BEFORE DELETE ON `payments` FOR EACH ROW BEGIN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Transaksi pembayaran tidak boleh dihapus permanen (gunakan void/status)'; END
$$
DELIMITER ;

-- --------------------------------------------------------

--
-- Table structure for table `payment_history`
--

CREATE TABLE `payment_history` (
  `id` int(11) NOT NULL,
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
  `jumlah_dibayar` decimal(12,2) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `payment_history`
--

INSERT INTO `payment_history` (`id`, `payment_id`, `order_id`, `status_lama`, `status_baru`, `oleh`, `catatan`, `created_at`, `admin_id`, `ip`, `aksi`, `jumlah_dibayar`) VALUES
(1, 1, 1, 'Menunggu', 'Lunas', 'AdminParfum', 'Verifikasi admin', '2026-12-19 08:20:46', NULL, NULL, NULL, NULL);

--
-- Triggers `payment_history`
--
DELIMITER $$
CREATE TRIGGER `trg_payment_history_bd` BEFORE DELETE ON `payment_history` FOR EACH ROW BEGIN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'payment_history bersifat audit trail: tidak boleh dihapus'; END
$$
DELIMITER ;
DELIMITER $$
CREATE TRIGGER `trg_payment_history_bu` BEFORE UPDATE ON `payment_history` FOR EACH ROW BEGIN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'payment_history bersifat audit trail: tidak boleh diubah'; END
$$
DELIMITER ;

-- --------------------------------------------------------

--
-- Table structure for table `payment_methods`
--

CREATE TABLE `payment_methods` (
  `id` int(11) NOT NULL,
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
  `updated_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `payment_methods`
--

INSERT INTO `payment_methods` (`id`, `kode`, `label`, `jenis`, `nama_akun`, `nomor_akun`, `instruksi`, `icon`, `aktif`, `urutan`, `is_system`, `created_by`, `updated_by`, `created_at`, `updated_at`) VALUES
(1, 'cod', 'Bayar di Tempat (COD)', 'COD', NULL, NULL, 'Bayar tunai saat pesanan diterima. Pembayaran dicatat lunas setelah dikonfirmasi toko.', 'bi-cash-coin', 1, 1, 1, NULL, NULL, '2026-11-12 19:02:39', NULL),
(2, 'qris', 'QRIS', 'QRIS', NULL, NULL, 'Scan barcode QRIS dengan e-wallet atau m-banking apa pun (OVO, DANA, GoPay, ShopeePay, LinkAja, BCA mobile, dll).', 'bi-qr-code-scan', 1, 2, 1, NULL, NULL, '2026-11-12 19:02:39', NULL);

-- --------------------------------------------------------

--
-- Table structure for table `products`
--

CREATE TABLE `products` (
  `id` int(11) NOT NULL,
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
  `is_demo` tinyint(1) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `products`
--

INSERT INTO `products` (`id`, `category_id`, `nama`, `harga`, `stok`, `gambar`, `deskripsi`, `created_at`, `is_active`, `tersedia`, `stok_minimum`, `deleted_at`, `promo_aktif`, `promo_persen`, `promo_harga`, `promo_mulai`, `promo_berakhir`, `promo_syarat`, `promo_draft`, `label_menu`, `brand_id`, `format_jual`, `concentration`, `notes_aroma`, `tester_tersedia`, `is_best_seller`, `is_new_arrival`, `is_recommended`, `catatan_internal`, `is_demo`) VALUES
(1, 1, 'Mykonos Reflection', 120000.00, 60, 'dp-p-mykonos-reflection.jpg', 'Aroma segar citrus dan fruity dengan dasar woody yang tahan seharian. Cocok untuk aktivitas harian dan kantor.', '2026-12-19 06:39:28', 1, 1, 5, NULL, 0, 0.00, NULL, NULL, NULL, NULL, 0, NULL, 1, 'botol', 'EDP', 'Top: citrus, apel hijau · Middle: fruity · Base: woody', 0, 0, 0, 0, 'DATA DEMO — ilustrasi, harga/stok contoh.', 1),
(2, 1, 'Mykonos Empire', 190000.00, 40, 'dp-p-mykonos-empire.jpg', 'Aroma tegas dan elegan: pembuka citrus, jantung spicy, dasar woody. Karakter dark luxury untuk malam hari.', '2026-12-19 06:39:28', 1, 1, 5, NULL, 0, 0.00, NULL, NULL, NULL, NULL, 0, NULL, 1, 'botol', 'EDP', 'Top: bergamot · Middle: lada, kapulaga · Base: cedar', 0, 0, 0, 0, 'DATA DEMO — ilustrasi, harga/stok contoh.', 1),
(3, 1, 'Velixir Poseidon', 18000.00, 640, 'dp-p-velixir-poseidon.jpg', 'Refill racikan toko dengan karakter fresh aquatic seperti angin laut. Pilih ukuran dan jenis pelarut.', '2026-12-19 06:39:28', 1, 1, 3, NULL, 0, 0.00, NULL, NULL, NULL, NULL, 0, NULL, 2, 'refill', NULL, NULL, 0, 0, 0, 0, 'DATA DEMO — ilustrasi, harga/stok contoh.', 1),
(4, 2, 'Mykonos XOXO', 130000.00, 60, 'dp-p-mykonos-xoxo.jpg', 'Sweet floral flirty: buah segar, mawar, dan sentuhan manis yang menggemaskan.', '2026-12-19 06:39:28', 1, 1, 5, NULL, 0, 0.00, NULL, NULL, NULL, NULL, 0, NULL, 1, 'botol', 'EDP', NULL, 0, 0, 0, 0, 'DATA DEMO — ilustrasi, harga/stok contoh.', 1),
(5, 2, 'Bro n Sis Rose', 98000.00, 40, 'dp-p-bro-n-sis-rose.jpg', 'Seri Rose dari Bro n Sis: mawar lembut berpadu powdery yang elegan.', '2026-12-19 06:39:28', 1, 1, 5, NULL, 0, 0.00, NULL, NULL, NULL, NULL, 0, NULL, 3, 'botol', 'EDT', NULL, 0, 0, 0, 0, 'DATA DEMO — ilustrasi, harga/stok contoh.', 1),
(6, 2, 'Blush Vanilla - Refill', 18000.00, 1280, 'dp-p-blush-vanilla-refill.jpg', 'Refill racikan toko: vanila hangat, buah merah, dan bunga. Manis dan memikat.', '2026-12-19 06:39:28', 1, 1, 3, NULL, 0, 0.00, NULL, NULL, NULL, NULL, 0, NULL, 4, 'refill', NULL, NULL, 0, 0, 0, 0, 'DATA DEMO — ilustrasi, harga/stok contoh.', 1),
(7, 3, 'Velixir Concordia', 14000.00, 960, 'dp-p-velixir-concordia.jpg', 'Refill racikan toko dengan karakter fresh fruity dan citrus. Pilih ukuran dan jenis pelarut.', '2026-12-19 06:39:28', 1, 1, 3, NULL, 0, 0.00, NULL, NULL, NULL, NULL, 0, NULL, 2, 'refill', NULL, NULL, 0, 0, 0, 0, 'DATA DEMO — ilustrasi, harga/stok contoh.', 1),
(8, 3, 'Cendana Super', 110000.00, 40, 'dp-p-cendana-super.jpg', 'Aroma cendana hangat dengan sentuhan musk. Tenang dan membumi.', '2026-12-19 06:39:28', 1, 1, 5, NULL, 0, 0.00, NULL, NULL, NULL, NULL, 0, NULL, 4, 'botol', 'EDP', NULL, 0, 0, 0, 0, 'DATA DEMO — ilustrasi, harga/stok contoh.', 1),
(9, 3, 'Musk Tahara - Refill', 22000.00, 640, 'dp-p-musk-tahara-refill.jpg', 'Refill racikan toko: musk putih yang bersih dan lembut di kulit.', '2026-12-19 06:39:29', 1, 1, 3, NULL, 0, 0.00, NULL, NULL, NULL, NULL, 0, NULL, 4, 'refill', NULL, NULL, 0, 0, 0, 0, 'DATA DEMO — ilustrasi, harga/stok contoh.', 1),
(10, 4, 'Body Mist Mykonos XOXO', 75000.00, 20, 'dp-p-body-mist-mykonos-xoxo.jpg', 'Body mist ringan beraroma floral-fruity untuk dipakai seharian.', '2026-12-19 06:39:29', 1, 1, 5, NULL, 0, 0.00, NULL, NULL, NULL, NULL, 0, NULL, 1, 'botol', 'Body Mist', NULL, 0, 0, 0, 0, 'DATA DEMO — ilustrasi, harga/stok contoh.', 1),
(11, 4, 'Body Mist Aqua Fresh', 50000.00, 40, 'dp-p-body-mist-aqua-fresh.jpg', 'Body mist aquatic dingin dan ringan untuk cuaca panas.', '2026-12-19 06:39:29', 1, 1, 5, NULL, 0, 0.00, NULL, NULL, NULL, NULL, 0, NULL, 2, 'botol', 'Body Mist', NULL, 0, 0, 0, 0, 'DATA DEMO — ilustrasi, harga/stok contoh.', 1),
(12, 5, 'Travel Mykonos Reflection', 55000.00, 30, 'dp-p-travel-mykonos-reflection.jpg', 'Mykonos Reflection dalam ukuran mini yang praktis dibawa bepergian.', '2026-12-19 06:39:29', 1, 1, 5, NULL, 0, 0.00, NULL, NULL, NULL, NULL, 0, NULL, 1, 'botol', 'EDP', NULL, 0, 0, 0, 0, 'DATA DEMO — ilustrasi, harga/stok contoh.', 1),
(13, 5, 'Travel Bro n Sis Noir', 40000.00, 15, 'dp-p-travel-bro-n-sis-noir.jpg', 'Bro n Sis Noir ukuran travel, siap masuk ke saku dan tas.', '2026-12-19 06:39:29', 1, 1, 5, NULL, 0, 0.00, NULL, NULL, NULL, NULL, 0, NULL, 3, 'botol', 'EDT', NULL, 0, 0, 0, 0, 'DATA DEMO — ilustrasi, harga/stok contoh.', 1),
(14, 6, 'Gift Set Mykonos Duo', 250000.00, 10, 'dp-p-gift-set-mykonos-duo.jpg', 'Paket hadiah berisi dua botol mini Mykonos dalam kotak premium.', '2026-12-19 06:39:29', 1, 1, 5, NULL, 0, 0.00, NULL, NULL, NULL, NULL, 0, NULL, 1, 'botol', NULL, NULL, 0, 0, 0, 0, 'DATA DEMO — ilustrasi, harga/stok contoh.', 1),
(15, 6, 'Gift Set His Dark', 350000.00, 8, 'dp-p-gift-set-his-dark.jpg', 'Paket hadiah untuk dia: parfum woody-spicy dan travel size dalam kotak hitam elegan.', '2026-12-19 06:39:29', 1, 1, 5, NULL, 0, 0.00, NULL, NULL, NULL, NULL, 0, NULL, 3, 'botol', NULL, NULL, 0, 0, 0, 0, 'DATA DEMO — ilustrasi, harga/stok contoh.', 1);

-- --------------------------------------------------------

--
-- Table structure for table `product_audiences`
--

CREATE TABLE `product_audiences` (
  `product_id` int(11) NOT NULL,
  `audience` varchar(10) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `product_audiences`
--

INSERT INTO `product_audiences` (`product_id`, `audience`) VALUES
(1, 'pria'),
(2, 'pria'),
(3, 'pria'),
(4, 'wanita'),
(5, 'wanita'),
(6, 'wanita'),
(7, 'unisex'),
(7, 'wanita'),
(8, 'unisex'),
(9, 'unisex'),
(10, 'wanita'),
(11, 'unisex'),
(12, 'pria'),
(13, 'pria'),
(14, 'unisex'),
(15, 'pria');

-- --------------------------------------------------------

--
-- Table structure for table `product_collections`
--

CREATE TABLE `product_collections` (
  `product_id` int(11) NOT NULL,
  `collection_id` int(11) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `product_collections`
--

INSERT INTO `product_collections` (`product_id`, `collection_id`) VALUES
(3, 2),
(8, 3),
(9, 1);

-- --------------------------------------------------------

--
-- Table structure for table `product_images`
--

CREATE TABLE `product_images` (
  `id` int(11) NOT NULL,
  `product_id` int(11) NOT NULL,
  `image_path` varchar(255) NOT NULL,
  `alt_text` varchar(160) DEFAULT NULL,
  `urutan` int(11) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `product_images`
--

INSERT INTO `product_images` (`id`, `product_id`, `image_path`, `alt_text`, `urutan`) VALUES
(1, 1, 'dp-p-mykonos-reflection-2.jpg', 'Ilustrasi Mykonos Reflection — komposisi kedua (demo)', 1),
(2, 2, 'dp-p-mykonos-empire-2.jpg', 'Ilustrasi Mykonos Empire — komposisi kedua (demo)', 1),
(3, 3, 'dp-p-velixir-poseidon-2.jpg', 'Ilustrasi Velixir Poseidon — komposisi kedua (demo)', 1),
(4, 4, 'dp-p-mykonos-xoxo-2.jpg', 'Ilustrasi Mykonos XOXO — komposisi kedua (demo)', 1),
(5, 5, 'dp-p-bro-n-sis-rose-2.jpg', 'Ilustrasi Bro n Sis Rose — komposisi kedua (demo)', 1),
(6, 6, 'dp-p-blush-vanilla-refill-2.jpg', 'Ilustrasi Blush Vanilla - Refill — komposisi kedua (demo)', 1),
(7, 7, 'dp-p-velixir-concordia-2.jpg', 'Ilustrasi Velixir Concordia — komposisi kedua (demo)', 1),
(8, 8, 'dp-p-cendana-super-2.jpg', 'Ilustrasi Cendana Super — komposisi kedua (demo)', 1),
(9, 9, 'dp-p-musk-tahara-refill-2.jpg', 'Ilustrasi Musk Tahara - Refill — komposisi kedua (demo)', 1),
(10, 10, 'dp-p-body-mist-mykonos-xoxo-2.jpg', 'Ilustrasi Body Mist Mykonos XOXO — komposisi kedua (demo)', 1),
(11, 11, 'dp-p-body-mist-aqua-fresh-2.jpg', 'Ilustrasi Body Mist Aqua Fresh — komposisi kedua (demo)', 1),
(12, 12, 'dp-p-travel-mykonos-reflection-2.jpg', 'Ilustrasi Travel Mykonos Reflection — komposisi kedua (demo)', 1),
(13, 13, 'dp-p-travel-bro-n-sis-noir-2.jpg', 'Ilustrasi Travel Bro n Sis Noir — komposisi kedua (demo)', 1),
(14, 14, 'dp-p-gift-set-mykonos-duo-2.jpg', 'Ilustrasi Gift Set Mykonos Duo — komposisi kedua (demo)', 1),
(15, 15, 'dp-p-gift-set-his-dark-2.jpg', 'Ilustrasi Gift Set His Dark — komposisi kedua (demo)', 1);

-- --------------------------------------------------------

--
-- Table structure for table `product_options`
--

CREATE TABLE `product_options` (
  `product_id` int(11) NOT NULL,
  `option_group` varchar(24) NOT NULL,
  `option_value` varchar(60) NOT NULL,
  `price_delta` decimal(10,2) NOT NULL DEFAULT 0.00
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `product_option_groups`
--

CREATE TABLE `product_option_groups` (
  `product_id` int(11) NOT NULL,
  `option_group` varchar(24) NOT NULL,
  `is_required` tinyint(1) NOT NULL DEFAULT 1,
  `is_multi` tinyint(1) NOT NULL DEFAULT 0,
  `group_order` int(11) NOT NULL DEFAULT 0,
  `label` varchar(60) NOT NULL DEFAULT '',
  `input_type` varchar(10) NOT NULL DEFAULT 'single',
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `sort_order` int(11) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `product_scents`
--

CREATE TABLE `product_scents` (
  `product_id` int(11) NOT NULL,
  `scent_id` int(11) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `product_scents`
--

INSERT INTO `product_scents` (`product_id`, `scent_id`) VALUES
(1, 1),
(1, 3),
(1, 4),
(2, 1),
(2, 4),
(2, 9),
(2, 10),
(3, 6),
(3, 7),
(3, 11),
(3, 13),
(4, 2),
(4, 3),
(4, 5),
(5, 2),
(5, 12),
(6, 2),
(6, 3),
(6, 5),
(7, 1),
(7, 3),
(7, 7),
(8, 4),
(8, 8),
(8, 10),
(9, 7),
(9, 8),
(9, 12),
(10, 2),
(10, 3),
(11, 6),
(11, 7),
(11, 13),
(12, 1),
(12, 3),
(12, 4),
(13, 4),
(13, 8),
(14, 1),
(14, 3),
(14, 4),
(15, 4),
(15, 9),
(15, 10);

-- --------------------------------------------------------

--
-- Table structure for table `product_variants`
--

CREATE TABLE `product_variants` (
  `id` int(11) NOT NULL,
  `product_id` int(11) NOT NULL,
  `sku` varchar(40) NOT NULL,
  `label` varchar(120) NOT NULL DEFAULT '',
  `volume_ml` int(11) DEFAULT NULL,
  `solvent_type` varchar(12) DEFAULT NULL,
  `concentration_tier` varchar(24) DEFAULT NULL,
  `concentration` varchar(24) DEFAULT NULL,
  `harga` decimal(12,2) NOT NULL DEFAULT 0.00,
  `stok` int(11) NOT NULL DEFAULT 0,
  `stock_unit` varchar(4) NOT NULL DEFAULT 'pcs',
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `urutan` int(11) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `product_variants`
--

INSERT INTO `product_variants` (`id`, `product_id`, `sku`, `label`, `volume_ml`, `solvent_type`, `concentration_tier`, `concentration`, `harga`, `stok`, `stock_unit`, `is_active`, `urutan`) VALUES
(1, 1, 'MR16-30', '30 ml', 30, NULL, NULL, NULL, 120000.00, 20, 'pcs', 1, 1),
(2, 1, 'MR16-50', '50 ml', 50, NULL, NULL, NULL, 180000.00, 20, 'pcs', 1, 2),
(3, 1, 'MR16-100', '100 ml', 100, NULL, NULL, NULL, 290000.00, 20, 'pcs', 1, 3),
(4, 2, 'ME41-50', '50 ml', 50, NULL, NULL, NULL, 190000.00, 20, 'pcs', 1, 1),
(5, 2, 'ME41-100', '100 ml', 100, NULL, NULL, NULL, 310000.00, 20, 'pcs', 1, 2),
(6, 3, 'VP71-10-AL', '10 ml', 10, 'alcohol', NULL, 'EDT', 18000.00, 1500, 'ml', 1, 1),
(7, 3, 'VP71-20-AL', '20 ml', 20, 'alcohol', NULL, 'EDT', 30000.00, 1500, 'ml', 1, 2),
(8, 3, 'VP71-30-AL', '30 ml', 30, 'alcohol', NULL, 'EDT', 42000.00, 1500, 'ml', 1, 3),
(9, 3, 'VP71-50-AL', '50 ml', 50, 'alcohol', NULL, 'EDT', 68000.00, 1500, 'ml', 1, 4),
(10, 4, 'MX41-30', '30 ml', 30, NULL, NULL, NULL, 130000.00, 20, 'pcs', 1, 1),
(11, 4, 'MX41-50', '50 ml', 50, NULL, NULL, NULL, 185000.00, 20, 'pcs', 1, 2),
(12, 4, 'MX41-100', '100 ml', 100, NULL, NULL, NULL, 295000.00, 20, 'pcs', 1, 3),
(13, 5, 'BNSR94-30', '30 ml', 30, NULL, NULL, NULL, 98000.00, 20, 'pcs', 1, 1),
(14, 5, 'BNSR94-50', '50 ml', 50, NULL, NULL, NULL, 155000.00, 20, 'pcs', 1, 2),
(15, 6, 'BVR43-10-ALR', '10 ml', 10, 'alcohol', 'Regular', 'EDP', 18000.00, 1500, 'ml', 1, 1),
(16, 6, 'BVR43-10-ALS', '10 ml', 10, 'alcohol', 'Strong/Premium', 'EDP', 22000.00, 1500, 'ml', 1, 2),
(17, 6, 'BVR43-10-NAR', '10 ml', 10, 'non_alcohol', 'Regular', 'Attar', 20000.00, 1500, 'ml', 1, 3),
(18, 6, 'BVR43-10-NAS', '10 ml', 10, 'non_alcohol', 'Strong/Premium', 'Attar', 24000.00, 1500, 'ml', 1, 4),
(19, 6, 'BVR43-20-ALR', '20 ml', 20, 'alcohol', 'Regular', 'EDP', 30000.00, 1500, 'ml', 1, 5),
(20, 6, 'BVR43-20-ALS', '20 ml', 20, 'alcohol', 'Strong/Premium', 'EDP', 37000.00, 1500, 'ml', 1, 6),
(21, 6, 'BVR43-20-NAR', '20 ml', 20, 'non_alcohol', 'Regular', 'Attar', 34000.00, 1500, 'ml', 1, 7),
(22, 6, 'BVR43-20-NAS', '20 ml', 20, 'non_alcohol', 'Strong/Premium', 'Attar', 41000.00, 1500, 'ml', 1, 8),
(23, 6, 'BVR43-30-ALR', '30 ml', 30, 'alcohol', 'Regular', 'EDP', 44000.00, 1500, 'ml', 1, 9),
(24, 6, 'BVR43-30-ALS', '30 ml', 30, 'alcohol', 'Strong/Premium', 'EDP', 55000.00, 1500, 'ml', 1, 10),
(25, 6, 'BVR43-30-NAR', '30 ml', 30, 'non_alcohol', 'Regular', 'Attar', 50000.00, 1500, 'ml', 1, 11),
(26, 6, 'BVR43-30-NAS', '30 ml', 30, 'non_alcohol', 'Strong/Premium', 'Attar', 61000.00, 1500, 'ml', 1, 12),
(27, 6, 'BVR43-50-ALR', '50 ml', 50, 'alcohol', 'Regular', 'EDP', 70000.00, 1500, 'ml', 1, 13),
(28, 6, 'BVR43-50-ALS', '50 ml', 50, 'alcohol', 'Strong/Premium', 'EDP', 87000.00, 1500, 'ml', 1, 14),
(29, 6, 'BVR43-50-NAR', '50 ml', 50, 'non_alcohol', 'Regular', 'Attar', 80000.00, 1500, 'ml', 1, 15),
(30, 6, 'BVR43-50-NAS', '50 ml', 50, 'non_alcohol', 'Strong/Premium', 'Attar', 97000.00, 1500, 'ml', 1, 16),
(31, 7, 'VC62-10-AL', '10 ml', 10, 'alcohol', NULL, 'EDT', 16000.00, 1500, 'ml', 1, 1),
(32, 7, 'VC62-10-NA', '10 ml', 10, 'non_alcohol', NULL, 'Attar', 18000.00, 1500, 'ml', 1, 2),
(33, 7, 'VC62-20-AL', '20 ml', 20, 'alcohol', NULL, 'EDT', 27000.00, 1500, 'ml', 1, 3),
(34, 7, 'VC62-20-NA', '20 ml', 20, 'non_alcohol', NULL, 'Attar', 31000.00, 1500, 'ml', 1, 4),
(35, 7, 'VC62-30-AL', '30 ml', 30, 'alcohol', NULL, 'EDT', 38000.00, 1500, 'ml', 1, 5),
(36, 7, 'VC62-30-NA', '30 ml', 30, 'non_alcohol', NULL, 'Attar', 43000.00, 1500, 'ml', 1, 6),
(37, 7, 'VC62-50-AL', '50 ml', 50, 'alcohol', NULL, 'EDT', 62000.00, 1500, 'ml', 1, 7),
(38, 7, 'VC62-50-NA', '50 ml', 50, 'non_alcohol', NULL, 'Attar', 71000.00, 1500, 'ml', 1, 8),
(39, 8, 'CS68-30', '30 ml', 30, NULL, NULL, NULL, 110000.00, 20, 'pcs', 1, 1),
(40, 8, 'CS68-50', '50 ml', 50, NULL, NULL, NULL, 165000.00, 20, 'pcs', 1, 2),
(41, 9, 'MTR11-10-NAR', '10 ml', 10, 'non_alcohol', 'Regular', 'Attar', 22000.00, 1500, 'ml', 1, 1),
(42, 9, 'MTR11-10-NAS', '10 ml', 10, 'non_alcohol', 'Strong/Premium', 'Attar', 27000.00, 1500, 'ml', 1, 2),
(43, 9, 'MTR11-20-NAR', '20 ml', 20, 'non_alcohol', 'Regular', 'Attar', 36000.00, 1500, 'ml', 1, 3),
(44, 9, 'MTR11-20-NAS', '20 ml', 20, 'non_alcohol', 'Strong/Premium', 'Attar', 45000.00, 1500, 'ml', 1, 4),
(45, 9, 'MTR11-30-NAR', '30 ml', 30, 'non_alcohol', 'Regular', 'Attar', 52000.00, 1500, 'ml', 1, 5),
(46, 9, 'MTR11-30-NAS', '30 ml', 30, 'non_alcohol', 'Strong/Premium', 'Attar', 65000.00, 1500, 'ml', 1, 6),
(47, 9, 'MTR11-50-NAR', '50 ml', 50, 'non_alcohol', 'Regular', 'Attar', 82000.00, 1500, 'ml', 1, 7),
(48, 9, 'MTR11-50-NAS', '50 ml', 50, 'non_alcohol', 'Strong/Premium', 'Attar', 102000.00, 1500, 'ml', 1, 8),
(49, 10, 'BMMX16-100', '100 ml', 100, NULL, NULL, NULL, 75000.00, 20, 'pcs', 1, 1),
(50, 11, 'BMAF90-100', '100 ml', 100, NULL, NULL, NULL, 50000.00, 20, 'pcs', 1, 1),
(51, 11, 'BMAF90-200', '200 ml', 200, NULL, NULL, NULL, 85000.00, 20, 'pcs', 1, 2),
(52, 12, 'TMR85-10', '10 ml', 10, NULL, NULL, NULL, 55000.00, 15, 'pcs', 1, 1),
(53, 12, 'TMR85-15', '15 ml', 15, NULL, NULL, NULL, 75000.00, 15, 'pcs', 1, 2),
(54, 13, 'TBNSN72-10', '10 ml', 10, NULL, NULL, NULL, 40000.00, 15, 'pcs', 1, 1),
(55, 14, 'GSMD35-PKT', 'Paket', NULL, NULL, NULL, NULL, 250000.00, 10, 'pcs', 1, 1),
(56, 15, 'GSHD25-PKT', 'Paket', NULL, NULL, NULL, NULL, 350000.00, 8, 'pcs', 1, 1),
(57, 3, 'VP71-10-AL-EDP', '10 ml', 10, 'alcohol', NULL, 'EDP', 22000.00, 1500, 'ml', 1, 1),
(58, 3, 'VP71-20-AL-EDP', '20 ml', 20, 'alcohol', NULL, 'EDP', 36000.00, 1500, 'ml', 1, 2),
(59, 3, 'VP71-30-AL-EDP', '30 ml', 30, 'alcohol', NULL, 'EDP', 50000.00, 1500, 'ml', 1, 3),
(60, 3, 'VP71-50-AL-EDP', '50 ml', 50, 'alcohol', NULL, 'EDP', 82000.00, 1500, 'ml', 1, 4),
(64, 7, 'VC62-10-AL-EDC', '10 ml', 10, 'alcohol', NULL, 'EDC', 14000.00, 1500, 'ml', 1, 1),
(65, 7, 'VC62-20-AL-EDC', '20 ml', 20, 'alcohol', NULL, 'EDC', 23000.00, 1500, 'ml', 1, 3),
(66, 7, 'VC62-30-AL-EDC', '30 ml', 30, 'alcohol', NULL, 'EDC', 32000.00, 1500, 'ml', 1, 5),
(67, 7, 'VC62-50-AL-EDC', '50 ml', 50, 'alcohol', NULL, 'EDC', 53000.00, 1500, 'ml', 1, 7),
(71, 3, 'VP71-100-AL', '100 ml', 100, 'alcohol', NULL, 'EDT', 122000.00, 1500, 'ml', 1, 5),
(72, 6, 'BVR43-100-ALR', '100 ml', 100, 'alcohol', 'Regular', 'EDP', 126000.00, 1500, 'ml', 1, 14),
(73, 6, 'BVR43-100-ALS', '100 ml', 100, 'alcohol', 'Strong/Premium', 'EDP', 157000.00, 1500, 'ml', 1, 15),
(74, 6, 'BVR43-100-NAR', '100 ml', 100, 'non_alcohol', 'Regular', 'Attar', 144000.00, 1500, 'ml', 1, 16),
(75, 6, 'BVR43-100-NAS', '100 ml', 100, 'non_alcohol', 'Strong/Premium', 'Attar', 175000.00, 1500, 'ml', 1, 17),
(76, 7, 'VC62-100-AL', '100 ml', 100, 'alcohol', NULL, 'EDT', 112000.00, 1500, 'ml', 1, 8),
(77, 7, 'VC62-100-NA', '100 ml', 100, 'non_alcohol', NULL, 'Attar', 128000.00, 1500, 'ml', 1, 9),
(78, 9, 'MTR11-100-NAR', '100 ml', 100, 'non_alcohol', 'Regular', 'Attar', 148000.00, 1500, 'ml', 1, 8),
(79, 9, 'MTR11-100-NAS', '100 ml', 100, 'non_alcohol', 'Strong/Premium', 'Attar', 184000.00, 1500, 'ml', 1, 9),
(80, 3, 'VP71-100-AL-EDP', '100 ml', 100, 'alcohol', NULL, 'EDP', 148000.00, 1500, 'ml', 1, 5),
(81, 7, 'VC62-100-AL-EDC', '100 ml', 100, 'alcohol', NULL, 'EDC', 95000.00, 1500, 'ml', 1, 8);

-- --------------------------------------------------------

--
-- Table structure for table `promotions`
--

CREATE TABLE `promotions` (
  `id` int(11) NOT NULL,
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
  `is_demo` tinyint(1) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `qris_transactions`
--

CREATE TABLE `qris_transactions` (
  `id` int(11) NOT NULL,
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
  `updated_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `refunds`
--

CREATE TABLE `refunds` (
  `id` int(11) NOT NULL,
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
  `updated_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `refund_history`
--

CREATE TABLE `refund_history` (
  `id` int(11) NOT NULL,
  `refund_id` int(11) NOT NULL,
  `status_lama` varchar(12) DEFAULT NULL,
  `status_baru` varchar(12) NOT NULL,
  `oleh` varchar(60) DEFAULT NULL,
  `admin_id` int(11) DEFAULT NULL,
  `catatan` varchar(500) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Triggers `refund_history`
--
DELIMITER $$
CREATE TRIGGER `trg_refund_history_bd` BEFORE DELETE ON `refund_history` FOR EACH ROW BEGIN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'refund_history bersifat audit trail: tidak boleh dihapus'; END
$$
DELIMITER ;
DELIMITER $$
CREATE TRIGGER `trg_refund_history_bu` BEFORE UPDATE ON `refund_history` FOR EACH ROW BEGIN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'refund_history bersifat audit trail: tidak boleh diubah'; END
$$
DELIMITER ;

-- --------------------------------------------------------

--
-- Table structure for table `returns`
--

CREATE TABLE `returns` (
  `id` int(11) NOT NULL,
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
  `diverifikasi_oleh` int(11) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `return_history`
--

CREATE TABLE `return_history` (
  `id` int(11) NOT NULL,
  `return_id` int(11) NOT NULL,
  `status_lama` varchar(20) DEFAULT NULL,
  `status_baru` varchar(20) NOT NULL,
  `oleh` varchar(60) DEFAULT NULL,
  `catatan` varchar(500) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `return_items`
--

CREATE TABLE `return_items` (
  `id` int(11) NOT NULL,
  `return_id` int(11) NOT NULL,
  `order_item_id` int(11) NOT NULL,
  `product_id` int(11) DEFAULT NULL,
  `nama_produk` varchar(200) NOT NULL,
  `qty` int(11) NOT NULL,
  `harga_satuan` decimal(12,2) NOT NULL,
  `product_pengganti_id` int(11) DEFAULT NULL,
  `restocked` tinyint(1) NOT NULL DEFAULT 0,
  `pengganti_dikeluarkan` tinyint(1) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `role_permissions`
--

CREATE TABLE `role_permissions` (
  `role_key` varchar(30) NOT NULL,
  `permission` varchar(40) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `role_permissions`
--

INSERT INTO `role_permissions` (`role_key`, `permission`) VALUES
('administrator', 'aktivitas.edit'),
('administrator', 'aktivitas.view'),
('administrator', 'analitik.edit'),
('administrator', 'analitik.view'),
('administrator', 'blog.edit'),
('administrator', 'blog.view'),
('administrator', 'crm.edit'),
('administrator', 'crm.view'),
('administrator', 'dashboard.edit'),
('administrator', 'dashboard.view'),
('administrator', 'kategori.edit'),
('administrator', 'kategori.view'),
('administrator', 'laporan.edit'),
('administrator', 'laporan.view'),
('administrator', 'pelanggan.edit'),
('administrator', 'pelanggan.view'),
('administrator', 'pembayaran.edit'),
('administrator', 'pembayaran.view'),
('administrator', 'pengaturan.edit'),
('administrator', 'pengaturan.view'),
('administrator', 'pengeluaran.edit'),
('administrator', 'pengeluaran.view'),
('administrator', 'pengguna.edit'),
('administrator', 'pengguna.view'),
('administrator', 'pengiriman.edit'),
('administrator', 'pengiriman.view'),
('administrator', 'pengumuman.edit'),
('administrator', 'pengumuman.view'),
('administrator', 'pesan.edit'),
('administrator', 'pesan.view'),
('administrator', 'pesanan.edit'),
('administrator', 'pesanan.view'),
('administrator', 'produk.edit'),
('administrator', 'produk.view'),
('administrator', 'promo.edit'),
('administrator', 'promo.view'),
('administrator', 'retur.edit'),
('administrator', 'retur.view'),
('administrator', 'stok.edit'),
('administrator', 'stok.view'),
('administrator', 'testimoni.edit'),
('administrator', 'testimoni.view'),
('administrator', 'voucher.edit'),
('administrator', 'voucher.view'),
('staff_pelanggan', 'blog.edit'),
('staff_pelanggan', 'blog.view'),
('staff_pelanggan', 'crm.edit'),
('staff_pelanggan', 'crm.view'),
('staff_pelanggan', 'dashboard.view'),
('staff_pelanggan', 'pelanggan.edit'),
('staff_pelanggan', 'pelanggan.view'),
('staff_pelanggan', 'pengumuman.edit'),
('staff_pelanggan', 'pengumuman.view'),
('staff_pelanggan', 'pesan.edit'),
('staff_pelanggan', 'pesan.view'),
('staff_pelanggan', 'pesanan.view'),
('staff_pelanggan', 'testimoni.edit'),
('staff_pelanggan', 'testimoni.view'),
('staff_pembayaran', 'dashboard.view'),
('staff_pembayaran', 'laporan.view'),
('staff_pembayaran', 'pembayaran.edit'),
('staff_pembayaran', 'pembayaran.view'),
('staff_pembayaran', 'pengeluaran.edit'),
('staff_pembayaran', 'pengeluaran.view'),
('staff_pembayaran', 'pesanan.view'),
('staff_pembayaran', 'retur.view'),
('staff_pembayaran', 'voucher.view'),
('staff_pesanan', 'dashboard.view'),
('staff_pesanan', 'pelanggan.view'),
('staff_pesanan', 'pembayaran.view'),
('staff_pesanan', 'pengiriman.edit'),
('staff_pesanan', 'pengiriman.view'),
('staff_pesanan', 'pesan.view'),
('staff_pesanan', 'pesanan.edit'),
('staff_pesanan', 'pesanan.view'),
('staff_pesanan', 'retur.edit'),
('staff_pesanan', 'retur.view'),
('staff_pesanan', 'testimoni.view'),
('staff_produk', 'blog.view'),
('staff_produk', 'dashboard.view'),
('staff_produk', 'kategori.edit'),
('staff_produk', 'kategori.view'),
('staff_produk', 'produk.edit'),
('staff_produk', 'produk.view'),
('staff_produk', 'promo.edit'),
('staff_produk', 'promo.view'),
('staff_produk', 'stok.edit'),
('staff_produk', 'stok.view'),
('staff_produk', 'voucher.edit'),
('staff_produk', 'voucher.view');

-- --------------------------------------------------------

--
-- Table structure for table `scent_families`
--

CREATE TABLE `scent_families` (
  `id` int(11) NOT NULL,
  `nama` varchar(60) NOT NULL,
  `slug` varchar(60) NOT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `urutan` int(11) NOT NULL DEFAULT 0,
  `gambar` varchar(120) DEFAULT NULL,
  `deskripsi` varchar(255) DEFAULT NULL,
  `karakter` varchar(160) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `scent_families`
--

INSERT INTO `scent_families` (`id`, `nama`, `slug`, `is_active`, `urutan`, `gambar`, `deskripsi`, `karakter`) VALUES
(1, 'Citrus', 'citrus', 1, 1, 'dp-aroma-citrus.jpg', 'Segar, cerah, dan menyegarkan.', 'Jeruk, lemon, bergamot'),
(2, 'Floral', 'floral', 1, 2, 'dp-aroma-floral.jpg', 'Lembut dan feminin dengan nuansa bunga.', 'Mawar, melati, peony'),
(3, 'Fruity', 'fruity', 1, 3, 'dp-aroma-fruity.jpg', 'Manis-segar dari buah-buahan.', 'Apel, pir, beri'),
(4, 'Woody', 'woody', 1, 4, 'dp-aroma-woody.jpg', 'Hangat, dalam, dan elegan.', 'Cedar, sandalwood, vetiver'),
(5, 'Sweet/Gourmand', 'sweet-gourmand', 1, 5, 'dp-aroma-sweet.jpg', 'Manis seperti hidangan penutup.', 'Vanila, karamel, tonka'),
(6, 'Aquatic', 'aquatic', 1, 6, 'dp-aroma-aquatic.jpg', 'Sejuk seperti angin laut.', 'Air, garam laut, ozonik'),
(7, 'Fresh', 'fresh', 1, 7, 'dp-aroma-fresh.jpg', 'Bersih dan ringan untuk aktivitas harian.', 'Daun hijau, mint, embun'),
(8, 'Musky', 'musky', 1, 8, 'dp-aroma-musky.jpg', 'Lembut menenangkan dan hangat di kulit.', 'Musk putih, ambrette'),
(9, 'Spicy', 'spicy', 1, 9, 'dp-aroma-spicy.jpg', 'Hangat dan berkarakter.', 'Lada, kapulaga, kayu manis'),
(10, 'Oriental/Amber', 'oriental-amber', 1, 10, 'dp-aroma-amber.jpg', 'Mewah, pekat, dan hangat.', 'Amber, resin, oud'),
(11, 'Aromatic', 'aromatic', 1, 11, 'dp-aroma-aromatic.jpg', 'Herbal dan menyegarkan.', 'Lavender, rosemary, sage'),
(12, 'Powdery', 'powdery', 1, 12, 'dp-aroma-powdery.jpg', 'Lembut seperti bedak.', 'Iris, heliotrop, violet'),
(13, 'Green', 'green', 1, 13, 'dp-aroma-green.jpg', 'Alami seperti taman setelah hujan.', 'Daun, rumput, teh hijau');

-- --------------------------------------------------------

--
-- Table structure for table `shipments`
--

CREATE TABLE `shipments` (
  `id` int(11) NOT NULL,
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
  `updated_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `shipments`
--

INSERT INTO `shipments` (`id`, `order_id`, `metode_kode`, `tipe`, `kurir`, `no_resi`, `estimasi`, `status`, `catatan`, `dikirim_at`, `selesai_at`, `created_at`, `updated_at`) VALUES
(1, 1, 'antar', 'delivery', NULL, NULL, 'Dikonfirmasi toko', 'Diterima', NULL, '2026-12-19 08:20:29', '2026-12-19 08:20:50', '2026-12-19 08:19:24', '2026-12-19 08:20:50');

-- --------------------------------------------------------

--
-- Table structure for table `shipment_history`
--

CREATE TABLE `shipment_history` (
  `id` int(11) NOT NULL,
  `shipment_id` int(11) NOT NULL,
  `order_id` int(11) NOT NULL,
  `status` varchar(24) NOT NULL,
  `catatan` varchar(255) DEFAULT NULL,
  `admin_id` int(11) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `shipment_history`
--

INSERT INTO `shipment_history` (`id`, `shipment_id`, `order_id`, `status`, `catatan`, `admin_id`, `created_at`) VALUES
(1, 1, 1, 'Dikemas', 'Mengikuti status pesanan: Diproses', 1, '2026-12-19 08:20:28'),
(2, 1, 1, 'Siap Diantar', 'Mengikuti status pesanan: Siap Diantar', 1, '2026-12-19 08:20:29'),
(3, 1, 1, 'Dikirim', 'Mengikuti status pesanan: Dikirim', 1, '2026-12-19 08:20:29'),
(4, 1, 1, 'Diterima', 'Mengikuti status pesanan: Selesai', 1, '2026-12-19 08:20:50');

-- --------------------------------------------------------

--
-- Table structure for table `shipping_methods`
--

CREATE TABLE `shipping_methods` (
  `id` int(11) NOT NULL,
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
  `ongkir_konfirmasi` tinyint(1) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `shipping_methods`
--

INSERT INTO `shipping_methods` (`id`, `kode`, `label`, `tipe`, `deskripsi`, `estimasi`, `biaya`, `biaya_bulky`, `min_qty_bulky`, `icon`, `aktif`, `urutan`, `created_at`, `ongkir_konfirmasi`) VALUES
(1, 'reguler', 'Kurir Reguler (JNE / J&T / SiCepat)', 'delivery', 'Pengiriman standar, cocok untuk paket kecil–sedang.', '2–4 hari kerja', 15000.00, NULL, 5, 'bi-truck', 0, 1, '2026-11-10 07:32:44', 0),
(2, 'instan', 'Instan / Same Day', 'delivery', 'Khusus area dalam kota, dikirim di hari yang sama.', '3–6 jam', 25000.00, NULL, 5, 'bi-lightning-charge', 0, 2, '2026-11-10 07:32:44', 0),
(3, 'kargo', 'Kargo', 'delivery', 'Untuk pesanan dalam jumlah/berat besar. Lebih hemat, waktu tempuh lebih lama.', '5–8 hari kerja', 12000.00, 10000.00, 5, 'bi-box-seam', 0, 3, '2026-11-10 07:32:44', 0),
(4, 'pickup', 'Ambil di Toko (Pickup/Takeaway)', 'pickup', 'Ambil sendiri pesananmu di toko Djakarta Parfum tanpa ongkir.', '15–30 menit', 0.00, NULL, 5, 'bi-bag-check', 1, 4, '2026-11-10 07:32:44', 0),
(5, 'antar', 'Dikirim ke Alamat', 'delivery', 'Ongkos kirim dikonfirmasi oleh toko setelah pesanan diterima (belum ada integrasi kurir).', 'Dikonfirmasi toko', 0.00, NULL, 5, 'bi-truck', 1, 1, '2026-12-19 06:39:30', 1);

-- --------------------------------------------------------

--
-- Table structure for table `site_visits`
--

CREATE TABLE `site_visits` (
  `id` int(11) NOT NULL,
  `visit_date` date NOT NULL,
  `session_hash` char(64) NOT NULL,
  `user_id` int(11) DEFAULT NULL,
  `halaman` varchar(120) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `stock_movements`
--

CREATE TABLE `stock_movements` (
  `id` int(11) NOT NULL,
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
  `satuan` varchar(4) NOT NULL DEFAULT 'pcs'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `stock_movements`
--

INSERT INTO `stock_movements` (`id`, `product_id`, `tipe`, `qty`, `stok_sebelum`, `stok_sesudah`, `ref_type`, `ref_id`, `keterangan`, `admin_id`, `created_at`, `variant_id`, `satuan`) VALUES
(1, 15, 'pesanan', -2, 10, 8, 'order', 1, 'Checkout INV261219CC74D9', 1, '2026-12-19 08:19:24', 56, 'pcs');

-- --------------------------------------------------------

--
-- Table structure for table `store_breakfast_hours`
--

CREATE TABLE `store_breakfast_hours` (
  `dow` tinyint(3) UNSIGNED NOT NULL,
  `is_available` tinyint(1) NOT NULL DEFAULT 0,
  `open_time` time DEFAULT NULL,
  `close_time` time DEFAULT NULL,
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `store_breakfast_hours`
--

INSERT INTO `store_breakfast_hours` (`dow`, `is_available`, `open_time`, `close_time`, `updated_at`) VALUES
(1, 0, NULL, NULL, '2026-12-16 03:47:04'),
(2, 1, '08:00:00', '11:00:00', '2026-12-16 03:47:04'),
(3, 1, '08:00:00', '11:00:00', '2026-12-16 03:47:04'),
(4, 1, '08:00:00', '11:00:00', '2026-12-16 03:47:04'),
(5, 1, '08:00:00', '11:00:00', '2026-12-16 03:47:04'),
(6, 0, NULL, NULL, '2026-12-16 03:47:04'),
(7, 1, '08:00:00', '11:00:00', '2026-12-16 03:47:04');

-- --------------------------------------------------------

--
-- Table structure for table `store_hours`
--

CREATE TABLE `store_hours` (
  `dow` tinyint(3) UNSIGNED NOT NULL,
  `is_open` tinyint(1) NOT NULL DEFAULT 1,
  `open_time` time DEFAULT NULL,
  `close_time` time DEFAULT NULL,
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `store_hours`
--

INSERT INTO `store_hours` (`dow`, `is_open`, `open_time`, `close_time`, `updated_at`) VALUES
(1, 1, '10:00:00', '22:00:00', '2026-12-15 14:40:36'),
(2, 1, '10:00:00', '22:00:00', '2026-12-15 14:40:36'),
(3, 1, '10:00:00', '22:00:00', '2026-12-15 14:40:36'),
(4, 1, '10:00:00', '22:00:00', '2026-12-15 14:40:36'),
(5, 1, '10:00:00', '22:00:00', '2026-12-15 14:40:36'),
(6, 1, '10:00:00', '22:00:00', '2026-12-15 14:40:36'),
(7, 1, '10:00:00', '22:00:00', '2026-12-15 14:40:36');

-- --------------------------------------------------------

--
-- Table structure for table `store_settings`
--

CREATE TABLE `store_settings` (
  `k` varchar(60) NOT NULL,
  `v` text DEFAULT NULL,
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `store_settings`
--

INSERT INTO `store_settings` (`k`, `v`, `updated_at`) VALUES
('ops_schema_version', '3', '2026-12-16 03:47:04'),
('ops_schema_version', '3', '2026-12-17 03:13:34'),
('ops_schema_version', '3', '2026-12-17 03:13:41');

-- --------------------------------------------------------

--
-- Table structure for table `store_special_days`
--

CREATE TABLE `store_special_days` (
  `id` int(10) UNSIGNED NOT NULL,
  `date_from` date NOT NULL,
  `date_to` date NOT NULL,
  `is_open` tinyint(1) NOT NULL DEFAULT 0,
  `open_time` time DEFAULT NULL,
  `close_time` time DEFAULT NULL,
  `title` varchar(120) NOT NULL DEFAULT '',
  `message` varchar(500) NOT NULL DEFAULT '',
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `testimonials`
--

CREATE TABLE `testimonials` (
  `id` int(11) NOT NULL,
  `nama` varchar(120) NOT NULL,
  `rating` tinyint(4) NOT NULL DEFAULT 5,
  `isi` text NOT NULL,
  `status` varchar(20) NOT NULL DEFAULT 'Menunggu',
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `product_id` int(11) DEFAULT NULL,
  `id_user` int(11) DEFAULT NULL,
  `id_order` int(11) DEFAULT NULL,
  `is_demo` tinyint(1) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `user`
--

CREATE TABLE `user` (
  `id_user` int(11) NOT NULL,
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
  `is_demo` tinyint(1) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `user`
--

INSERT INTO `user` (`id_user`, `nama`, `alamat`, `username`, `password`, `email`, `no_hp`, `foto`, `status`, `last_login_at`, `created_at`, `is_demo`) VALUES
(1, 'Febri', 'jlhj.inah', 'Rakha', '$2y$10$zWTdCZp8boPo25OtQZ/J/OcCAW9cIzlR/h55Xs4WYbbDpx.Z/eYZq', 'febrifebri5204@gmail.com', '08867577578', NULL, 'aktif', '2026-12-19 08:14:33', '2026-12-19 08:14:14', 0);

-- --------------------------------------------------------

--
-- Table structure for table `user_addresses`
--

CREATE TABLE `user_addresses` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `label` varchar(40) NOT NULL DEFAULT 'Rumah',
  `penerima` varchar(120) NOT NULL,
  `no_hp` varchar(25) NOT NULL,
  `alamat` varchar(255) NOT NULL,
  `provinsi` varchar(80) DEFAULT NULL,
  `kota` varchar(80) DEFAULT NULL,
  `kecamatan` varchar(80) DEFAULT NULL,
  `kelurahan` varchar(80) DEFAULT NULL,
  `kode_pos` varchar(10) DEFAULT NULL,
  `patokan` varchar(160) DEFAULT NULL,
  `is_default` tinyint(1) NOT NULL DEFAULT 0,
  `is_demo` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `user_addresses`
--

INSERT INTO `user_addresses` (`id`, `user_id`, `label`, `penerima`, `no_hp`, `alamat`, `provinsi`, `kota`, `kecamatan`, `kelurahan`, `kode_pos`, `patokan`, `is_default`, `is_demo`, `created_at`) VALUES
(1, 1, 'Rumah', 'Febri', '08867577578', 'jln h moong', 'DKI Jakarta', 'DKI Jakarta', 'pasar rebo', 'baru', '13780', 'rumh', 1, 0, '2026-12-19 08:19:24');

-- --------------------------------------------------------

--
-- Table structure for table `vouchers`
--

CREATE TABLE `vouchers` (
  `id` int(11) NOT NULL,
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
  `is_demo` tinyint(1) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `voucher_usages`
--

CREATE TABLE `voucher_usages` (
  `id` int(11) NOT NULL,
  `voucher_id` int(11) NOT NULL,
  `order_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `kode` varchar(40) NOT NULL,
  `potongan` decimal(12,2) NOT NULL DEFAULT 0.00,
  `status` varchar(12) NOT NULL DEFAULT 'dipakai',
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `released_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Stand-in structure for view `v_orders`
-- (See below for the actual view)
--
CREATE TABLE `v_orders` (
`id` int(11)
,`user_id` int(11)
,`kode_pesanan` varchar(20)
,`nama_penerima` varchar(150)
,`telepon` varchar(25)
,`alamat` text
,`subtotal` decimal(12,2)
,`ongkir` decimal(12,2)
,`diskon` decimal(13,2)
,`total_bayar` decimal(12,2)
,`status` varchar(40)
,`catatan` text
,`created_at` datetime
,`is_demo` tinyint(1)
);

-- --------------------------------------------------------

--
-- Stand-in structure for view `v_order_items`
-- (See below for the actual view)
--
CREATE TABLE `v_order_items` (
`id` int(11)
,`order_id` int(11)
,`product_id` int(11)
,`nama_produk` varchar(200)
,`qty` int(11)
,`harga_satuan` decimal(12,2)
,`subtotal` decimal(12,2)
);

-- --------------------------------------------------------

--
-- Table structure for table `wishlist`
--

CREATE TABLE `wishlist` (
  `id_wishlist` int(11) NOT NULL,
  `id_user` int(11) NOT NULL,
  `id_produk` int(11) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Structure for view `v_orders`
--
DROP TABLE IF EXISTS `v_orders`;

CREATE ALGORITHM=UNDEFINED DEFINER=`root`@`localhost` SQL SECURITY DEFINER VIEW `v_orders`  AS SELECT `orders`.`id_order` AS `id`, `orders`.`id_user` AS `user_id`, `orders`.`kode_pesanan` AS `kode_pesanan`, `orders`.`nama_penerima` AS `nama_penerima`, `orders`.`no_hp` AS `telepon`, `orders`.`alamat_pengiriman` AS `alamat`, `orders`.`subtotal_produk` AS `subtotal`, `orders`.`ongkir` AS `ongkir`, `orders`.`loyalty_discount`+ `orders`.`voucher_discount` AS `diskon`, `orders`.`total_bayar` AS `total_bayar`, CASE `orders`.`status` WHEN 'Menunggu Konfirmasi' THEN 'Menunggu' WHEN 'Dibayar' THEN 'Diproses' WHEN 'Dikemas' THEN 'Diproses' ELSE `orders`.`status` END AS `status`, `orders`.`catatan` AS `catatan`, `orders`.`created_at` AS `created_at`, `orders`.`is_demo` AS `is_demo` FROM `orders` ;

-- --------------------------------------------------------

--
-- Structure for view `v_order_items`
--
DROP TABLE IF EXISTS `v_order_items`;

CREATE ALGORITHM=UNDEFINED DEFINER=`root`@`localhost` SQL SECURITY DEFINER VIEW `v_order_items`  AS SELECT `order_items`.`id_item` AS `id`, `order_items`.`id_order` AS `order_id`, `order_items`.`id_produk` AS `product_id`, `order_items`.`nama_produk` AS `nama_produk`, `order_items`.`qty` AS `qty`, `order_items`.`harga_satuan` AS `harga_satuan`, `order_items`.`subtotal` AS `subtotal` FROM `order_items` ;

--
-- Indexes for dumped tables
--

--
-- Indexes for table `admin`
--
ALTER TABLE `admin`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `username` (`username`);

--
-- Indexes for table `admin_activity_logs`
--
ALTER TABLE `admin_activity_logs`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_aal_admin` (`admin_id`,`id`),
  ADD KEY `idx_aal_modul` (`modul`,`id`);

--
-- Indexes for table `admin_login_history`
--
ALTER TABLE `admin_login_history`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_alh_admin` (`admin_id`,`id`);

--
-- Indexes for table `admin_notifications`
--
ALTER TABLE `admin_notifications`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_admin_notifications_read` (`dibaca`,`id`),
  ADD KEY `idx_admin_notifications_order` (`id_order`);

--
-- Indexes for table `admin_roles`
--
ALTER TABLE `admin_roles`
  ADD PRIMARY KEY (`role_key`);

--
-- Indexes for table `announcements`
--
ALTER TABLE `announcements`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_ann_kunci` (`kunci`),
  ADD KEY `idx_ann_status` (`status`,`id`);

--
-- Indexes for table `app_settings`
--
ALTER TABLE `app_settings`
  ADD PRIMARY KEY (`k`);

--
-- Indexes for table `app_settings_draft`
--
ALTER TABLE `app_settings_draft`
  ADD PRIMARY KEY (`k`);

--
-- Indexes for table `blog_categories`
--
ALTER TABLE `blog_categories`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_blogcat_nama` (`nama`),
  ADD UNIQUE KEY `uq_blogcat_slug` (`slug`);

--
-- Indexes for table `blog_posts`
--
ALTER TABLE `blog_posts`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_blog_slug` (`slug`),
  ADD KEY `idx_blog_status_pub` (`status`,`published_at`),
  ADD KEY `idx_blog_kategori` (`kategori`,`status`);

--
-- Indexes for table `brands`
--
ALTER TABLE `brands`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_brand_slug` (`slug`);

--
-- Indexes for table `carts`
--
ALTER TABLE `carts`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_cart_user` (`user_id`);

--
-- Indexes for table `cart_items`
--
ALTER TABLE `cart_items`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_cart_line` (`cart_id`,`line_key`),
  ADD KEY `idx_ci_product` (`product_id`),
  ADD KEY `idx_ci_variant` (`variant_id`);

--
-- Indexes for table `categories`
--
ALTER TABLE `categories`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `collections`
--
ALTER TABLE `collections`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_collection_slug` (`slug`);

--
-- Indexes for table `contact_messages`
--
ALTER TABLE `contact_messages`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_cm_status` (`status`,`created_at`),
  ADD KEY `idx_cm_email` (`email`),
  ADD KEY `idx_cm_ip` (`ip_hash`,`created_at`),
  ADD KEY `idx_cm_user` (`user_id`);

--
-- Indexes for table `contact_replies`
--
ALTER TABLE `contact_replies`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_cr_message` (`message_id`,`id`);

--
-- Indexes for table `crm_interactions`
--
ALTER TABLE `crm_interactions`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_ci_user` (`user_id`,`id`),
  ADD KEY `idx_ci_lead` (`lead_id`,`id`);

--
-- Indexes for table `crm_leads`
--
ALTER TABLE `crm_leads`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_leads_status` (`status`),
  ADD KEY `idx_leads_user` (`user_id`),
  ADD KEY `idx_leads_email` (`email`),
  ADD KEY `idx_leads_telepon` (`telepon`);

--
-- Indexes for table `expenses`
--
ALTER TABLE `expenses`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_expenses_tanggal` (`tanggal`),
  ADD KEY `idx_expenses_kategori` (`kategori`,`tanggal`),
  ADD KEY `idx_expenses_void` (`is_void`,`tanggal`);

--
-- Indexes for table `expense_history`
--
ALTER TABLE `expense_history`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_exh_expense` (`expense_id`,`id`);

--
-- Indexes for table `frequent_items`
--
ALTER TABLE `frequent_items`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_freq` (`id_user`,`id_produk`);

--
-- Indexes for table `notifications`
--
ALTER TABLE `notifications`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_notif_user_ann` (`id_user`,`id_pengumuman`),
  ADD KEY `idx_notifications_user_read` (`id_user`,`dibaca`,`id`),
  ADD KEY `idx_notifications_order` (`id_order`),
  ADD KEY `idx_notif_user_read` (`id_user`,`dibaca`,`id`),
  ADD KEY `idx_notif_user_order` (`id_user`,`id_order`);

--
-- Indexes for table `orders`
--
ALTER TABLE `orders`
  ADD PRIMARY KEY (`id_order`),
  ADD UNIQUE KEY `kode_pesanan` (`kode_pesanan`),
  ADD UNIQUE KEY `uq_orders_checkout_token` (`checkout_token`),
  ADD KEY `idx_orders_status` (`status`),
  ADD KEY `idx_orders_user` (`id_user`),
  ADD KEY `idx_orders_created` (`created_at`),
  ADD KEY `idx_orders_status_created` (`status`,`created_at`),
  ADD KEY `idx_orders_voucher` (`voucher_id`);

--
-- Indexes for table `order_items`
--
ALTER TABLE `order_items`
  ADD PRIMARY KEY (`id_item`),
  ADD KEY `id_order` (`id_order`),
  ADD KEY `idx_oi_order` (`id_order`),
  ADD KEY `idx_oi_produk` (`id_produk`);

--
-- Indexes for table `order_status_history`
--
ALTER TABLE `order_status_history`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_osh_order` (`order_id`,`id`);

--
-- Indexes for table `payments`
--
ALTER TABLE `payments`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_payments_order` (`order_id`),
  ADD KEY `idx_payments_status` (`status`),
  ADD KEY `idx_payments_created` (`created_at`),
  ADD KEY `idx_payments_paid` (`paid_at`);

--
-- Indexes for table `payment_history`
--
ALTER TABLE `payment_history`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_ph_payment` (`payment_id`,`id`),
  ADD KEY `idx_ph_order` (`order_id`,`id`);

--
-- Indexes for table `payment_methods`
--
ALTER TABLE `payment_methods`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_pm_kode` (`kode`),
  ADD KEY `idx_pm_aktif` (`aktif`,`urutan`);

--
-- Indexes for table `products`
--
ALTER TABLE `products`
  ADD PRIMARY KEY (`id`),
  ADD KEY `category_id` (`category_id`),
  ADD KEY `idx_products_active` (`is_active`,`deleted_at`);

--
-- Indexes for table `product_audiences`
--
ALTER TABLE `product_audiences`
  ADD PRIMARY KEY (`product_id`,`audience`);

--
-- Indexes for table `product_collections`
--
ALTER TABLE `product_collections`
  ADD PRIMARY KEY (`product_id`,`collection_id`),
  ADD KEY `idx_pc_col` (`collection_id`);

--
-- Indexes for table `product_images`
--
ALTER TABLE `product_images`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_pi_product` (`product_id`);

--
-- Indexes for table `product_options`
--
ALTER TABLE `product_options`
  ADD PRIMARY KEY (`product_id`,`option_group`,`option_value`),
  ADD KEY `product_id` (`product_id`);

--
-- Indexes for table `product_option_groups`
--
ALTER TABLE `product_option_groups`
  ADD PRIMARY KEY (`product_id`,`option_group`);

--
-- Indexes for table `product_scents`
--
ALTER TABLE `product_scents`
  ADD PRIMARY KEY (`product_id`,`scent_id`),
  ADD KEY `idx_ps_scent` (`scent_id`);

--
-- Indexes for table `product_variants`
--
ALTER TABLE `product_variants`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_variant_sku` (`sku`),
  ADD KEY `idx_pv_product` (`product_id`,`is_active`);

--
-- Indexes for table `promotions`
--
ALTER TABLE `promotions`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_promotions_product` (`product_id`);

--
-- Indexes for table `qris_transactions`
--
ALTER TABLE `qris_transactions`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_qt_referensi` (`referensi`),
  ADD KEY `idx_qt_order` (`order_id`,`status`,`id`),
  ADD KEY `idx_qt_provider_ref` (`provider_ref`);

--
-- Indexes for table `refunds`
--
ALTER TABLE `refunds`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_refunds_return` (`return_id`),
  ADD UNIQUE KEY `uq_refunds_kode` (`kode_refund`),
  ADD KEY `idx_refunds_order` (`order_id`),
  ADD KEY `idx_refunds_created` (`created_at`),
  ADD KEY `idx_refunds_status` (`status`,`selesai_at`),
  ADD KEY `idx_refunds_payment` (`payment_id`);

--
-- Indexes for table `refund_history`
--
ALTER TABLE `refund_history`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_rfh_refund` (`refund_id`,`id`);

--
-- Indexes for table `returns`
--
ALTER TABLE `returns`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_returns_kode` (`kode_retur`),
  ADD KEY `idx_returns_order` (`order_id`),
  ADD KEY `idx_returns_status` (`status`),
  ADD KEY `idx_returns_user` (`user_id`);

--
-- Indexes for table `return_history`
--
ALTER TABLE `return_history`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_rh_return` (`return_id`,`id`);

--
-- Indexes for table `return_items`
--
ALTER TABLE `return_items`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_ri_return` (`return_id`);

--
-- Indexes for table `role_permissions`
--
ALTER TABLE `role_permissions`
  ADD PRIMARY KEY (`role_key`,`permission`);

--
-- Indexes for table `scent_families`
--
ALTER TABLE `scent_families`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_scent_slug` (`slug`);

--
-- Indexes for table `shipments`
--
ALTER TABLE `shipments`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_shipments_order` (`order_id`),
  ADD KEY `idx_shipments_status` (`status`);

--
-- Indexes for table `shipment_history`
--
ALTER TABLE `shipment_history`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_sh_order` (`order_id`,`id`);

--
-- Indexes for table `shipping_methods`
--
ALTER TABLE `shipping_methods`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_ship_kode` (`kode`);

--
-- Indexes for table `site_visits`
--
ALTER TABLE `site_visits`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_visit_day_session` (`visit_date`,`session_hash`),
  ADD KEY `idx_visits_date` (`visit_date`);

--
-- Indexes for table `stock_movements`
--
ALTER TABLE `stock_movements`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_sm_product` (`product_id`,`id`),
  ADD KEY `idx_sm_ref` (`ref_type`,`ref_id`),
  ADD KEY `idx_sm_created` (`created_at`);

--
-- Indexes for table `store_breakfast_hours`
--
ALTER TABLE `store_breakfast_hours`
  ADD PRIMARY KEY (`dow`);

--
-- Indexes for table `store_hours`
--
ALTER TABLE `store_hours`
  ADD PRIMARY KEY (`dow`);

--
-- Indexes for table `store_special_days`
--
ALTER TABLE `store_special_days`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_special_range` (`date_from`,`date_to`);

--
-- Indexes for table `testimonials`
--
ALTER TABLE `testimonials`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_testi_item` (`id_order`,`product_id`,`id_user`),
  ADD KEY `idx_testimonials_status` (`status`),
  ADD KEY `idx_testi_product` (`product_id`,`status`);

--
-- Indexes for table `user`
--
ALTER TABLE `user`
  ADD PRIMARY KEY (`id_user`),
  ADD KEY `idx_user_status` (`status`);

--
-- Indexes for table `user_addresses`
--
ALTER TABLE `user_addresses`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_ua_user` (`user_id`);

--
-- Indexes for table `vouchers`
--
ALTER TABLE `vouchers`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_vouchers_kode` (`kode`),
  ADD KEY `idx_vouchers_status` (`aktif`,`deleted_at`,`berakhir_at`);

--
-- Indexes for table `voucher_usages`
--
ALTER TABLE `voucher_usages`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_vu_order` (`order_id`),
  ADD KEY `idx_vu_voucher` (`voucher_id`,`status`),
  ADD KEY `idx_vu_user` (`voucher_id`,`user_id`,`status`);

--
-- Indexes for table `wishlist`
--
ALTER TABLE `wishlist`
  ADD PRIMARY KEY (`id_wishlist`),
  ADD UNIQUE KEY `unique_user_produk` (`id_user`,`id_produk`),
  ADD KEY `fk_wishlist_produk` (`id_produk`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `admin`
--
ALTER TABLE `admin`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `admin_activity_logs`
--
ALTER TABLE `admin_activity_logs`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=8;

--
-- AUTO_INCREMENT for table `admin_login_history`
--
ALTER TABLE `admin_login_history`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `admin_notifications`
--
ALTER TABLE `admin_notifications`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `announcements`
--
ALTER TABLE `announcements`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `blog_categories`
--
ALTER TABLE `blog_categories`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `blog_posts`
--
ALTER TABLE `blog_posts`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `brands`
--
ALTER TABLE `brands`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=9;

--
-- AUTO_INCREMENT for table `carts`
--
ALTER TABLE `carts`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `cart_items`
--
ALTER TABLE `cart_items`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `categories`
--
ALTER TABLE `categories`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- AUTO_INCREMENT for table `collections`
--
ALTER TABLE `collections`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- AUTO_INCREMENT for table `contact_messages`
--
ALTER TABLE `contact_messages`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `contact_replies`
--
ALTER TABLE `contact_replies`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `crm_interactions`
--
ALTER TABLE `crm_interactions`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `crm_leads`
--
ALTER TABLE `crm_leads`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `expenses`
--
ALTER TABLE `expenses`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `expense_history`
--
ALTER TABLE `expense_history`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `frequent_items`
--
ALTER TABLE `frequent_items`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `notifications`
--
ALTER TABLE `notifications`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `orders`
--
ALTER TABLE `orders`
  MODIFY `id_order` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `order_items`
--
ALTER TABLE `order_items`
  MODIFY `id_item` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `order_status_history`
--
ALTER TABLE `order_status_history`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- AUTO_INCREMENT for table `payments`
--
ALTER TABLE `payments`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `payment_history`
--
ALTER TABLE `payment_history`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `payment_methods`
--
ALTER TABLE `payment_methods`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `products`
--
ALTER TABLE `products`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=16;

--
-- AUTO_INCREMENT for table `product_images`
--
ALTER TABLE `product_images`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=16;

--
-- AUTO_INCREMENT for table `product_variants`
--
ALTER TABLE `product_variants`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=86;

--
-- AUTO_INCREMENT for table `promotions`
--
ALTER TABLE `promotions`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `qris_transactions`
--
ALTER TABLE `qris_transactions`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `refunds`
--
ALTER TABLE `refunds`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `refund_history`
--
ALTER TABLE `refund_history`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `returns`
--
ALTER TABLE `returns`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `return_history`
--
ALTER TABLE `return_history`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `return_items`
--
ALTER TABLE `return_items`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `scent_families`
--
ALTER TABLE `scent_families`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=27;

--
-- AUTO_INCREMENT for table `shipments`
--
ALTER TABLE `shipments`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `shipment_history`
--
ALTER TABLE `shipment_history`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `shipping_methods`
--
ALTER TABLE `shipping_methods`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;

--
-- AUTO_INCREMENT for table `site_visits`
--
ALTER TABLE `site_visits`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `stock_movements`
--
ALTER TABLE `stock_movements`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `store_special_days`
--
ALTER TABLE `store_special_days`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `testimonials`
--
ALTER TABLE `testimonials`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `user`
--
ALTER TABLE `user`
  MODIFY `id_user` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `user_addresses`
--
ALTER TABLE `user_addresses`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `vouchers`
--
ALTER TABLE `vouchers`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `voucher_usages`
--
ALTER TABLE `voucher_usages`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `wishlist`
--
ALTER TABLE `wishlist`
  MODIFY `id_wishlist` int(11) NOT NULL AUTO_INCREMENT;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `carts`
--
ALTER TABLE `carts`
  ADD CONSTRAINT `fk_cart_user` FOREIGN KEY (`user_id`) REFERENCES `user` (`id_user`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `cart_items`
--
ALTER TABLE `cart_items`
  ADD CONSTRAINT `fk_ci_cart` FOREIGN KEY (`cart_id`) REFERENCES `carts` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_ci_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_ci_variant` FOREIGN KEY (`variant_id`) REFERENCES `product_variants` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `contact_replies`
--
ALTER TABLE `contact_replies`
  ADD CONSTRAINT `fk_cr_message` FOREIGN KEY (`message_id`) REFERENCES `contact_messages` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `order_items`
--
ALTER TABLE `order_items`
  ADD CONSTRAINT `order_items_ibfk_1` FOREIGN KEY (`id_order`) REFERENCES `orders` (`id_order`) ON DELETE CASCADE;

--
-- Constraints for table `payments`
--
ALTER TABLE `payments`
  ADD CONSTRAINT `fk_payments_order` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id_order`) ON DELETE SET NULL ON UPDATE CASCADE;

--
-- Constraints for table `products`
--
ALTER TABLE `products`
  ADD CONSTRAINT `products_ibfk_1` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;

--
-- Constraints for table `product_variants`
--
ALTER TABLE `product_variants`
  ADD CONSTRAINT `fk_pv_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `promotions`
--
ALTER TABLE `promotions`
  ADD CONSTRAINT `fk_promotions_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `returns`
--
ALTER TABLE `returns`
  ADD CONSTRAINT `fk_returns_order` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id_order`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `return_items`
--
ALTER TABLE `return_items`
  ADD CONSTRAINT `fk_ri_return` FOREIGN KEY (`return_id`) REFERENCES `returns` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `shipments`
--
ALTER TABLE `shipments`
  ADD CONSTRAINT `fk_shipments_order` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id_order`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `voucher_usages`
--
ALTER TABLE `voucher_usages`
  ADD CONSTRAINT `fk_vu_voucher` FOREIGN KEY (`voucher_id`) REFERENCES `vouchers` (`id`) ON UPDATE CASCADE;

--
-- Constraints for table `wishlist`
--
ALTER TABLE `wishlist`
  ADD CONSTRAINT `fk_wishlist_produk` FOREIGN KEY (`id_produk`) REFERENCES `products` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_wishlist_user` FOREIGN KEY (`id_user`) REFERENCES `user` (`id_user`) ON DELETE CASCADE;

-- ===== Update tampilan beranda (Best Seller, New Arrival, testimoni) =====
-- Djakarta Parfum — update tampilan beranda (jalankan SEKALI di phpMyAdmin > db_parfum > SQL)
-- Tidak mengubah struktur tabel, hanya mengisi data.

-- 1) Best Seller & New Arrival (produk + gambarnya tampil di beranda)
UPDATE products SET is_best_seller = 0, is_new_arrival = 0;
UPDATE products SET is_best_seller = 1 WHERE id IN (1, 2, 4, 5);     -- Mykonos Reflection, Mykonos Empire, Mykonos XOXO, Bro n Sis Rose
UPDATE products SET is_new_arrival = 1 WHERE id IN (3, 6, 8, 15);    -- Velixir Poseidon, Blush Vanilla Refill, Cendana Super, Gift Set His Dark

-- 2) Testimoni pelanggan (12 ulasan, tampil di beranda)
DELETE FROM testimonials WHERE id BETWEEN 1 AND 12 OR nama IN ('Dimas Anggara','Hamed Hadid','Septi Putri','Rina Maryanti','Denis Sheptiawan','Risky Subhan','Vina Kurniawan','Adellia Safitri','Toro Firmawan','Andre Pratama','Irfan Ramadhan','Bintang Saputra');
INSERT INTO testimonials (id, nama, rating, isi, status, created_at, product_id, is_demo) VALUES
(1, 'Dimas Anggara',    5, 'Wanginya segar banget dan awet seharian di kantor. Banyak rekan kerja yang nanya pakai parfum apa.', 'Tampil', '2026-12-18 09:15:00', 1, 0),
(2, 'Hamed Hadid',      5, 'Karakternya tegas dan elegan, cocok buat acara malam. Packing rapi dan sampai dengan aman.', 'Tampil', '2026-12-17 20:40:00', 2, 0),
(3, 'Septi Putri',      4, 'Manisnya pas, tidak bikin enek. Cuma berharap ukuran botolnya ada yang lebih besar lagi.', 'Tampil', '2026-12-16 14:05:00', 4, 0),
(4, 'Rina Maryanti',    5, 'Aroma mawarnya lembut dan feminin, bikin percaya diri pas ketemu klien. Pasti repurchase!', 'Tampil', '2026-12-15 11:30:00', 5, 0),
(5, 'Denis Sheptiawan', 4, 'Refill-nya hemat dan wanginya mirip seperti angin laut. Pelayanan adminnya juga ramah.', 'Tampil', '2026-12-14 16:20:00', 3, 0),
(6, 'Risky Subhan',     5, 'Cendana-nya hangat dan menenangkan, enak dipakai santai maupun ke masjid. Recommended banget.', 'Tampil', '2026-12-13 08:50:00', 8, 0),
(7, 'Vina Kurniawan',   5, 'Vanilanya manis hangat dan tahan lama sampai sore. Harga refill-nya ramah di kantong.', 'Tampil', '2026-12-12 19:10:00', 6, 0),
(8, 'Adellia Safitri',  5, 'Body mist-nya ringan dan segar, pas buat dipakai ke kampus. Teman-teman pada suka wanginya.', 'Tampil', '2026-12-11 13:25:00', 11, 0),
(9, 'Toro Firmawan',    4, 'Gift set-nya mewah, saya beli untuk kado ulang tahun suami dan dia senang sekali.', 'Tampil', '2026-12-10 10:00:00', 15, 0),
(10, 'Andre Pratama',    5, 'Ukuran travel-nya praktis, muat di kantong jaket. Wanginya tetap enak walau botol kecil.', 'Tampil', '2026-12-09 17:45:00', 12, 0),
(11, 'Irfan Ramadhan',   4, 'Pengiriman cepat, tester di toko juga membantu saya memilih aroma yang cocok sebelum beli.', 'Tampil', '2026-12-08 12:15:00', 7, 0),
(12, 'Bintang Saputra',  5, 'Pertama kali coba dan langsung jatuh cinta. Wangi fruity-nya bikin mood naik sepanjang hari.', 'Tampil', '2026-12-07 15:35:00', 4, 0);

-- 3) Hilangkan penanda DEMO dari data tampilan (produk & testimoni)
UPDATE testimonials SET is_demo = 0;


-- ===== Hubungi Kami (kontak toko + peta) =====
INSERT INTO `app_settings` (`k`, `v`, `updated_at`) VALUES
('contact_wa', '081282311770', NOW()),
('contact_address', 'Jl. H. Hasan No. 28, RT 004/RW 009, Kelurahan Baru, Kecamatan Pasar Rebo, Jakarta Timur', NOW()),
('contact_maps', 'https://www.google.com/maps/search/?api=1&query=Jl.%20H.%20Hasan%20No.%2028%2C%20Baru%2C%20Pasar%20Rebo%2C%20Jakarta%20Timur', NOW())
ON DUPLICATE KEY UPDATE `v` = VALUES(`v`), `updated_at` = VALUES(`updated_at`);

COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
