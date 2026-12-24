<?php
// Unduh laporan (Excel / PDF). Hanya untuk admin; hanya membaca data.
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/admin_setup.php';
require_once __DIR__ . '/../includes/report_export.php';

require_once __DIR__ . '/../includes/rbac.php';
rbacRequire('laporan.view');
adminEnsureDatabase($pdo);

$types = adminReportTypes();
$jenis = isset($types[$_GET['jenis'] ?? '']) ? $_GET['jenis'] : 'penjualan';
$format = ($_GET['format'] ?? '') === 'pdf' ? 'pdf' : 'xlsx';
$valid = fn($v) => is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) && strtotime($v) !== false;
$from = $valid($_GET['dari'] ?? null) ? $_GET['dari'] : date('Y-m-d', strtotime('-29 days'));
$to   = $valid($_GET['sampai'] ?? null) ? $_GET['sampai'] : date('Y-m-d');
if ($from > $to) [$from, $to] = [$to, $from];

$data = adminReportData($pdo, $jenis, $from, $to);
$name = 'djakarta-parfum_' . $jenis . '_' . $from . '_sd_' . $to . '.' . $format;

while (ob_get_level() > 0) ob_end_clean();
if ($format === 'pdf') {
    $body = reportPdf($data, __DIR__ . '/../assets/logo-round.jpg');
    header('Content-Type: application/pdf');
} else {
    $body = reportXlsx($data);
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
}
header('Content-Disposition: attachment; filename="' . $name . '"');
header('Content-Length: ' . strlen($body));
header('Cache-Control: no-store, no-cache, must-revalidate');
header('X-Content-Type-Options: nosniff');
echo $body;
exit;
