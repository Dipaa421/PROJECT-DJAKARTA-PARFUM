<?php
/**
 * API notifikasi pelanggan (JSON). Hanya untuk pelanggan yang login; setiap query dibatasi id_user sesi.
 * GET : poll | list | counts
 * POST: read (id) | read_all | delete (id) | clear   — wajib CSRF (header X-CSRF-Token atau field csrf).
 * Logika data ada di includes/notify.php (satu sumber).
 */
require_once __DIR__ . '/includes/session.php';
require_once __DIR__ . '/includes/db.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'message' => 'Silakan login.']);
    exit;
}
$uid = (int)$_SESSION['user_id'];
$action = (string)($_GET['action'] ?? $_POST['action'] ?? '');
$isPost = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
$token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_POST['csrf'] ?? null);
$csrfOk = hcCsrfCheck(is_string($token) ? $token : null);
session_write_close(); // jangan menahan sesi saat polling ($_SESSION tetap terbaca)

$writes = ['read', 'read_all', 'delete', 'clear'];
if (in_array($action, $writes, true)) {
    if (!$isPost) { http_response_code(405); echo json_encode(['ok' => false, 'message' => 'Metode tidak diizinkan.']); exit; }
    if (!$csrfOk) { http_response_code(403); echo json_encode(['ok' => false, 'message' => 'Sesi formulir kedaluwarsa. Muat ulang halaman.']); exit; }
}

try {
    switch ($action) {
        case 'poll':
            $since = isset($_GET['since']) ? (string)$_GET['since'] : null;
            echo json_encode(['ok' => true] + shopNotifPoll($pdo, $uid, $since));
            break;
        case 'counts':
            echo json_encode(['ok' => true] + shopNotifCounts($pdo, $uid));
            break;
        case 'list':
            $r = shopNotifList($pdo, $uid, [
                'kategori' => (string)($_GET['kategori'] ?? ''), 'status' => (string)($_GET['status'] ?? 'all'),
                'limit' => (int)($_GET['limit'] ?? 20), 'offset' => (int)($_GET['offset'] ?? 0),
            ]);
            echo json_encode(['ok' => true] + $r + ['unread' => shopNotifCounts($pdo, $uid)['unread']]);
            break;
        case 'read':
            shopNotifMarkRead($pdo, $uid, [(int)($_POST['id'] ?? 0)]);
            echo json_encode(['ok' => true, 'unread' => shopNotifCounts($pdo, $uid)['unread']]);
            break;
        case 'read_all':
            shopNotifMarkRead($pdo, $uid, null);
            echo json_encode(['ok' => true, 'unread' => 0]);
            break;
        case 'delete':
            shopNotifDelete($pdo, $uid, (int)($_POST['id'] ?? 0));
            echo json_encode(['ok' => true, 'unread' => shopNotifCounts($pdo, $uid)['unread']]);
            break;
        case 'clear':
            shopNotifClear($pdo, $uid);
            echo json_encode(['ok' => true, 'unread' => 0]);
            break;
        default:
            http_response_code(400);
            echo json_encode(['ok' => false, 'message' => 'Aksi tidak dikenali.']);
    }
} catch (Throwable $e) {
    error_log('notif_action: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['ok' => false, 'message' => 'Notifikasi belum dapat dimuat. Coba lagi nanti.']);
}
