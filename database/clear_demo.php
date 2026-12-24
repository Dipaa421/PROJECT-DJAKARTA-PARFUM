<?php
/**
 * Membersihkan SELURUH data DEMO (is_demo=1) beserta turunannya. Data nyata tidak disentuh.
 * Pemakaian (CLI):  php database/clear_demo.php --yes        (WAJIB backup dahulu: php database/backup.php)
 * Pembayaran/riwayat dilindungi trigger audit-trail; skrip ini melepas trigger HANYA selama penghapusan baris demo,
 * lalu memasangnya kembali persis seperti semula (dijalankan dalam blok try/finally).
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit("Hanya CLI.\n"); }
if (!in_array('--yes', $argv, true)) exit("Ini menghapus semua data DEMO. Jalankan dengan --yes setelah backup (php database/backup.php).\n");
chdir(__DIR__ . '/..');
require_once 'includes/db.php';
$stmts = array_values(array_filter(array_map('trim', preg_split('/;\s*\n/', (string)file_get_contents(__DIR__ . '/clear_demo.sql'))), fn($s) => $s !== '' && !str_starts_with($s, '--')));
$guarded = ['trg_payments_bd', 'trg_payment_history_bd'];
$saved = [];
try {
    foreach ($guarded as $t) {
        $r = $pdo->query("SHOW CREATE TRIGGER `$t`")->fetch();
        if ($r) { $saved[$t] = $r['SQL Original Statement']; $pdo->exec("DROP TRIGGER `$t`"); }
    }
    $n = 0;
    foreach ($stmts as $s) { if (preg_match('/^\s*--/', $s)) { $s = trim(preg_replace('/^(\s*--[^\n]*\n)+/', '', $s)); if ($s === '') continue; } $pdo->exec($s); $n++; }
    echo "Data demo dihapus ($n pernyataan).\n";
} finally {
    foreach ($saved as $t => $sql) { try { $pdo->exec($sql); } catch (Throwable $e) { fwrite(STDERR, "PERINGATAN: gagal memasang ulang trigger $t: " . $e->getMessage() . "\nPasang manual dari database/djakarta_parfum_install.sql\n"); } }
}
