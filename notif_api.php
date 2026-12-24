<?php
// API notifikasi admin (JSON): pesanan baru dari pelanggan. Hanya untuk sesi admin.
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/db.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/rbac.php';
if (!rbacCurrent($pdo)) {
    http_response_code(401);
    echo json_encode(['ok' => false]);
    exit;
}
session_write_close(); // jangan menahan sesi saat polling
$action = $_GET['action'] ?? '';

try {
    if ($action === 'poll') {
        $last = (int)$pdo->query('SELECT COALESCE(MAX(id),0) FROM admin_notifications')->fetchColumn();
        $items = [];
        if (isset($_GET['after'])) {
            $st = $pdo->prepare('SELECT id, jenis, judul, pesan, link, dibaca, created_at FROM admin_notifications WHERE id > ? ORDER BY id ASC LIMIT 10');
            $st->execute([(int)$_GET['after']]);
            $items = $st->fetchAll();
        }
        $unread = (int)$pdo->query('SELECT COUNT(*) FROM admin_notifications WHERE dibaca = 0')->fetchColumn();
        echo json_encode(['ok' => true, 'unread' => $unread, 'last' => $last, 'items' => $items]);
    } elseif ($action === 'list') {
        $items = $pdo->query('SELECT id, jenis, judul, pesan, link, dibaca, created_at FROM admin_notifications ORDER BY id DESC LIMIT 15')->fetchAll();
        echo json_encode(['ok' => true, 'items' => $items]);
    } elseif ($action === 'read' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        // Perlindungan CSRF: wajib header kustom (tidak bisa dikirim lintas situs tanpa preflight) dan asal same-origin.
        $site = $_SERVER['HTTP_SEC_FETCH_SITE'] ?? 'same-origin';
        if (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') !== 'XMLHttpRequest' || !in_array($site, ['same-origin', 'none'], true)) {
            http_response_code(403);
            echo json_encode(['ok' => false]);
            exit;
        }
        $pdo->exec('UPDATE admin_notifications SET dibaca = 1 WHERE dibaca = 0');
        echo json_encode(['ok' => true]);
    } else {
        http_response_code(400);
        echo json_encode(['ok' => false]);
    }
} catch (Throwable $e) {
    error_log('admin notif_api: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['ok' => false]);
}
