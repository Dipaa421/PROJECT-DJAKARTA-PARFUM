<?php
// Testimoni produk. GET ?action=list&product_id=N -> JSON; POST action=submit -> simpan lalu kembali ke riwayat.
require_once __DIR__ . '/includes/session.php';
require_once __DIR__ . '/includes/db.php';

$action = $_GET['action'] ?? $_POST['action'] ?? '';

if ($action === 'list') {
    header('Content-Type: application/json; charset=utf-8');
    $pid = (int)($_GET['product_id'] ?? 0);
    try {
        $sum = $pdo->prepare("SELECT COUNT(*) n, COALESCE(ROUND(AVG(rating),1),0) a FROM testimonials WHERE product_id = ? AND status = 'Tampil'");
        $sum->execute([$pid]);
        $s = $sum->fetch();
        $st = $pdo->prepare("SELECT nama, rating, isi, created_at FROM testimonials WHERE product_id = ? AND status = 'Tampil' ORDER BY created_at DESC, id DESC LIMIT 20");
        $st->execute([$pid]);
        $items = [];
        foreach ($st->fetchAll() as $r) {
            $first = trim(explode(' ', trim($r['nama']))[0]);
            $items[] = ['nama' => $first !== '' ? $first : 'Pelanggan', 'rating' => (int)$r['rating'], 'isi' => $r['isi'], 'tanggal' => date('d M Y', strtotime($r['created_at']))];
        }
        echo json_encode(['ok' => true, 'count' => (int)$s['n'], 'avg' => (float)$s['a'], 'items' => $items]);
    } catch (Throwable $e) {
        error_log('review list: ' . $e->getMessage());
        http_response_code(500);
        echo json_encode(['ok' => false]);
    }
    exit;
}

if ($action === 'submit' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $back = 'user/riwayat_pesanan.php';
    if (!isset($_SESSION['user_id'])) { header('Location: login.php?role=user'); exit; }
    $uid = (int)$_SESSION['user_id'];
    $orderId = (int)($_POST['id_order'] ?? 0);
    $pid = (int)($_POST['product_id'] ?? 0);
    $rating = (int)($_POST['rating'] ?? 0);
    $isi = trim((string)($_POST['isi'] ?? ''));
    $fail = function (string $msg) use ($back, $orderId) {
        $_SESSION['review_flash'] = ['err', $msg];
        header('Location: ' . $back . '#order-' . $orderId);
        exit;
    };
    if (!hash_equals((string)($_SESSION['rv_csrf'] ?? ''), (string)($_POST['csrf'] ?? ''))) $fail('Sesi formulir kedaluwarsa. Muat ulang halaman lalu coba lagi.');
    if ($rating < 1 || $rating > 5) $fail('Pilih rating 1 sampai 5 bintang.');
    $len = mb_strlen($isi);
    if ($len < 5 || $len > 500) $fail('Testimoni minimal 5 dan maksimal 500 karakter.');
    $o = $pdo->prepare('SELECT status FROM orders WHERE id_order = ? AND id_user = ?');
    $o->execute([$orderId, $uid]);
    $status = $o->fetchColumn();
    if ($status === false) $fail('Pesanan tidak ditemukan.');
    if ($status !== 'Selesai') $fail('Testimoni bisa diberikan setelah pesanan selesai.');
    $it = $pdo->prepare('SELECT COUNT(*) FROM order_items WHERE id_order = ? AND id_produk = ?');
    $it->execute([$orderId, $pid]);
    if (!(int)$it->fetchColumn()) $fail('Produk tidak ada dalam pesanan ini.');
    try {
        $pdo->prepare("INSERT INTO testimonials (nama, rating, isi, status, product_id, id_user, id_order) VALUES (?,?,?,?,?,?,?)")
            ->execute([mb_substr((string)($_SESSION['user_nama'] ?? 'Pelanggan'), 0, 120), $rating, $isi, 'Tampil', $pid, $uid, $orderId]);
        $_SESSION['review_flash'] = ['ok', 'Terima kasih! Testimonimu sudah terkirim.'];
    } catch (PDOException $e) {
        if ($e->getCode() === '23000') $fail('Kamu sudah memberi testimoni untuk produk ini.');
        error_log('review submit: ' . $e->getMessage());
        $fail('Testimoni belum bisa disimpan. Silakan coba lagi.');
    }
    header('Location: ' . $back . '#order-' . $orderId);
    exit;
}
http_response_code(400);
echo 'Permintaan tidak valid.';
