<?php
/**
 * Koneksi database tunggal Djakarta Parfum (nama database bawaan: db_parfum).
 * Konfigurasi dibaca dari includes/config.php (+ config.local.php / variabel lingkungan HC_DB_*, DP_ENV);
 * nilai bawaan "db_parfum" — seluruh modul (toko, ERP, notifikasi) memakai SATU database yang sama.
 * Instalasi lama: ikuti prosedur migrasi di docs/INSTALASI-XAMPP.md (database lama TIDAK dihapus).
 */
$cfg     = require __DIR__ . '/config.php';
$host    = $cfg['db_host'];
$db      = $cfg['db_name'];
$user    = $cfg['db_user'];
$pass    = $cfg['db_pass'];
$charset = 'utf8mb4';

$dsn = "mysql:host=$host;dbname=$db;charset=$charset";
$options = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES   => false,
];

try {
    $pdo = new PDO($dsn, $user, $pass, $options);
} catch (PDOException $e) {
    // Jangan bocorkan detail koneksi/kredensial ke pengunjung.
    error_log('[Djakarta Parfum] Koneksi database gagal: ' . $e->getMessage());
    http_response_code(503);
    exit('Layanan sedang tidak tersedia. Pastikan MySQL berjalan dan database "db_parfum" sudah diimpor (lihat docs/INSTALASI-XAMPP.md).');
}

require_once __DIR__ . '/features.php';
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/schema_helpers.php';
require_once __DIR__ . '/erp_core.php';
require_once __DIR__ . '/erp_returns.php';
require_once __DIR__ . '/visit_tracker.php';
require_once __DIR__ . '/notify.php';

// Operasional toko (jam buka, libur, pesan).
require_once __DIR__ . '/store_hours.php';
if (function_exists('storeEnsureSchema')) storeEnsureSchema($pdo);

// Voucher, Blog & Berita, Pesan Masuk, QRIS dinamis (idempoten; ditandai di app_settings agar tidak menjalankan DDL tiap request).
require_once __DIR__ . '/feature_schema.php';
hcFeatureSchemaEnsure($pdo);
require_once __DIR__ . '/voucher.php';

// Domain parfum: brand, aroma, koleksi, varian/SKU (idempoten, sekali per versi).
require_once __DIR__ . '/parfum_schema.php';
dpSchemaEnsure($pdo);
require_once __DIR__ . '/parfum.php';

// Alur e-commerce final: keranjang DB, alamat terstruktur, jenis parfum varian, token checkout (idempoten, hanya menambah).
require_once __DIR__ . '/ecom_schema.php';
ecomSchemaEnsure($pdo);

