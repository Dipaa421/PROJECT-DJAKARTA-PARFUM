<?php
// API "Sering Dibeli" (JSON). POST action=toggle&product_id=N
require_once __DIR__ . '/includes/session.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/frequent.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
if (!isset($_SESSION['user_id'])) { http_response_code(401); echo json_encode(['ok' => false, 'login' => true]); exit; }
$uid = (int)$_SESSION['user_id'];
session_write_close();
$pid = (int)($_POST['product_id'] ?? 0);
try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || ($_POST['action'] ?? '') !== 'toggle' || $pid <= 0) { http_response_code(400); echo json_encode(['ok' => false]); exit; }
    $chk = $pdo->prepare('SELECT COUNT(*) FROM products WHERE id = ?'); $chk->execute([$pid]);
    if (!(int)$chk->fetchColumn()) { echo json_encode(['ok' => false, 'message' => 'Produk tidak ditemukan.']); exit; }
    $has = $pdo->prepare('SELECT COUNT(*) FROM frequent_items WHERE id_user = ? AND id_produk = ?'); $has->execute([$uid, $pid]);
    if ((int)$has->fetchColumn()) $pdo->prepare('DELETE FROM frequent_items WHERE id_user = ? AND id_produk = ?')->execute([$uid, $pid]);
    else $pdo->prepare('INSERT IGNORE INTO frequent_items (id_user, id_produk) VALUES (?, ?)')->execute([$uid, $pid]);
    $map = shopFreqMap($pdo, $uid);
    echo json_encode(['ok' => true, 'kind' => $map[$pid] ?? null, 'count' => count($map)]);
} catch (Throwable $e) {
    error_log('freq_action: ' . $e->getMessage()); http_response_code(500); echo json_encode(['ok' => false]);
}
