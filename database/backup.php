<?php
/** Backup database ke database/backup/<db>_<waktu>.sql memakai mysqldump. Pemakaian: php database/backup.php  (XAMPP: pastikan mysqldump ada di PATH atau set DP_MYSQLDUMP). */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit("Hanya CLI.\n"); }
chdir(__DIR__ . '/..');
$cfg = require 'includes/config.php';
$dir = __DIR__ . '/backup'; if (!is_dir($dir)) mkdir($dir, 0775, true);
$file = $dir . '/' . $cfg['db_name'] . '_' . date('Ymd_His') . '.sql';
$bin = getenv('DP_MYSQLDUMP') ?: 'mysqldump';
$cmd = sprintf('%s -h%s -u%s %s --routines --triggers --single-transaction %s > %s', escapeshellarg($bin), escapeshellarg($cfg['db_host']), escapeshellarg($cfg['db_user']), $cfg['db_pass'] !== '' ? '-p' . escapeshellarg($cfg['db_pass']) : '', escapeshellarg($cfg['db_name']), escapeshellarg($file));
passthru($cmd, $rc);
echo $rc === 0 ? "Backup tersimpan: $file\n" : "Backup gagal (kode $rc). Periksa PATH mysqldump / kredensial.\n";
exit($rc);
