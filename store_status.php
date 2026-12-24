<?php
// Status operasional toko (JSON, publik, hanya-baca). Dipakai modal & indikator di sisi pelanggan
// agar tampilan ikut berubah sesuai waktu dan setelah admin menyimpan perubahan — tanpa muat ulang manual.
require_once __DIR__ . '/includes/session.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/store_ui.php';
session_write_close(); // jangan menahan sesi saat polling

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('X-Content-Type-Options: nosniff');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    http_response_code(405);
    header('Allow: GET');
    echo json_encode(['ok' => false, 'message' => 'Metode tidak diizinkan.']);
    exit;
}

try {
    $status = storeStatus($pdo);
    // Awalan path hanya boleh berupa '' atau rangkaian '../' (dikirim halaman agar tautan di modal benar).
    $base = (string)($_GET['base'] ?? '');
    if (!preg_match('#^(\.\./){0,3}$#', $base)) $base = '';
    $meta = storeStateMeta($status['state']);
    echo json_encode([
        'ok' => true,
        'status' => $status,
        'pill' => ['state' => $status['state'], 'text' => $meta['pill'], 'title' => storePillTitle($status)],
        'modal_html' => storeModalBodyHtml($status, $base),
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (Throwable $e) {
    error_log('store_status.php: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['ok' => false, 'message' => 'Status toko tidak dapat dibaca saat ini.']);
}
