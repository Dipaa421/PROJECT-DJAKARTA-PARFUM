<?php
// API favorit pelanggan (JSON). POST action=toggle&product_id=N
require_once __DIR__ . '/includes/session.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/favorites.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
if (!isset($_SESSION['user_id'])) { http_response_code(401); echo json_encode(['ok' => false, 'login' => true]); exit; }
$uid = (int)$_SESSION['user_id'];
$csrf = (string)($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_POST['csrf'] ?? ''));
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !hcCsrfCheck($csrf)) { http_response_code(403); echo json_encode(['ok' => false, 'message' => 'Sesi kedaluwarsa. Muat ulang halaman.']); exit; }
session_write_close();
$pid = (int)($_POST['product_id'] ?? 0);
try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || ($_POST['action'] ?? '') !== 'toggle' || $pid <= 0) {
        http_response_code(400); echo json_encode(['ok' => false]); exit;
    }
    $chk = $pdo->prepare('SELECT COUNT(*) FROM products WHERE id = ?'); $chk->execute([$pid]);
    if (!(int)$chk->fetchColumn()) { echo json_encode(['ok' => false, 'message' => 'Produk tidak ditemukan.']); exit; }
    $has = $pdo->prepare('SELECT COUNT(*) FROM wishlist WHERE id_user = ? AND id_produk = ?'); $has->execute([$uid, $pid]);
    if ((int)$has->fetchColumn()) {
        $pdo->prepare('DELETE FROM wishlist WHERE id_user = ? AND id_produk = ?')->execute([$uid, $pid]); $fav = false;
    } else {
        $pdo->prepare('INSERT IGNORE INTO wishlist (id_user, id_produk) VALUES (?, ?)')->execute([$uid, $pid]); $fav = true;
    }
    $n = $pdo->prepare('SELECT COUNT(*) FROM wishlist WHERE id_user = ?'); $n->execute([$uid]);
    echo json_encode(['ok' => true, 'fav' => $fav, 'count' => (int)$n->fetchColumn()]);
} catch (Throwable $e) {
    error_log('favorit_action: ' . $e->getMessage()); http_response_code(500); echo json_encode(['ok' => false]);
}
