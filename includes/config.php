<?php
/**
 * Konfigurasi aplikasi Djakarta Parfum (nilai bawaan untuk XAMPP lokal).
 * JANGAN menaruh kredensial produksi di berkas ini. Buat includes/config.local.php (diabaikan git) yang
 * `return [...]` untuk menimpa nilai, atau gunakan variabel lingkungan HC_DB_HOST/HC_DB_NAME/HC_DB_USER/HC_DB_PASS/DP_ENV.
 *   env: 'development' (data DEMO tampil di laporan & dasbor) | 'production' (data DEMO disembunyikan dari laporan).
 */
$cfg = [
    'db_host' => 'localhost',
    'db_name' => 'db_parfum',
    'db_user' => 'root',
    'db_pass' => '',
    'env'     => 'development',
    'demo_payment' => true,   // Mode pembayaran DEMO (simulasi) — otomatis nonaktif bila env = production
];
if (is_file(__DIR__ . '/config.local.php')) {
    $local = require __DIR__ . '/config.local.php';
    if (is_array($local)) $cfg = array_merge($cfg, $local);
}
foreach (['HC_DB_HOST' => 'db_host', 'HC_DB_NAME' => 'db_name', 'HC_DB_USER' => 'db_user', 'HC_DB_PASS' => 'db_pass', 'DP_ENV' => 'env'] as $e => $k) {
    $v = getenv($e); if ($v !== false) $cfg[$k] = $v;
}
if (!defined('DP_ENV')) define('DP_ENV', $cfg['env'] === 'production' ? 'production' : 'development');
if (!defined('DP_DEMO_PAYMENT')) define('DP_DEMO_PAYMENT', DP_ENV !== 'production' && !empty($cfg['demo_payment']));
return $cfg;
