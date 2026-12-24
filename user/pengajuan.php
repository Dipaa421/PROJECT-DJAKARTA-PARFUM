<?php
/** Pelanggan mengajukan pengembalian dana / penggantian / penukaran untuk pesanan Selesai miliknya. */
require_once '../includes/session.php';
require_once '../includes/db.php';
require_once '../includes/functions.php';
require_once '../includes/cart.php';
if (!isset($_SESSION['user_id'])) { header('Location: ../login.php?role=user&redirect=' . urlencode('user/pengajuan.php?order=' . (int)($_GET['order'] ?? 0))); exit; }
$uid = (int)$_SESSION['user_id']; $base = '../'; $activeNav = 'riwayat';
$oid = (int)($_GET['order'] ?? $_POST['order'] ?? 0);
$st = $pdo->prepare('SELECT * FROM orders WHERE id_order = ? AND id_user = ?'); $st->execute([$oid, $uid]); $order = $st->fetch();   // kepemilikan diperiksa
if (empty($_SESSION['ret_csrf'])) $_SESSION['ret_csrf'] = bin2hex(random_bytes(16));
$error = ''; $ok = '';

/** Unggah foto bukti (opsional): JPG/PNG/WEBP, maks 3 MB, isi file dicek. */
function retSaveProof(array $f): ?string {
    if (($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) return null;
    if ($f['error'] !== UPLOAD_ERR_OK || $f['size'] > 3 * 1024 * 1024) throw new RuntimeException('Foto bukti gagal diunggah (maks 3 MB).');
    $info = @getimagesize($f['tmp_name']);
    $ext = [IMAGETYPE_PNG => 'png', IMAGETYPE_JPEG => 'jpg', IMAGETYPE_WEBP => 'webp'][$info[2] ?? 0] ?? null;
    if (!$ext) throw new RuntimeException('Foto harus berformat JPG, PNG, atau WEBP.');
    $name = 'rt_' . bin2hex(random_bytes(10)) . '.' . $ext;
    if (!move_uploaded_file($f['tmp_name'], __DIR__ . '/../uploads/retur/' . $name)) throw new RuntimeException('Gagal menyimpan foto.');
    return $name;
}
if ($order && $_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!hash_equals($_SESSION['ret_csrf'], (string)($_POST['csrf'] ?? ''))) throw new RuntimeException('Sesi formulir kedaluwarsa. Muat ulang halaman.');
        $qty = []; foreach ((array)($_POST['qty'] ?? []) as $k => $v) $qty[(int)$k] = (int)$v;
        $foto = retSaveProof($_FILES['foto'] ?? []);
        try { $rid = erpCreateReturn($pdo, $uid, $oid, (string)($_POST['jenis'] ?? ''), (string)($_POST['alasan'] ?? ''), trim((string)($_POST['deskripsi'] ?? '')), $qty, $foto, false); }
        catch (Throwable $e) { if ($foto) @unlink(__DIR__ . '/../uploads/retur/' . $foto); throw $e; }
        shopAdminNotify($pdo, $oid, 'retur', 'Pengajuan pengembalian baru', 'Pesanan ' . $order['kode_pesanan'] . ' mengajukan pengembalian/penukaran.', 'pengembalian.php?id=' . $rid);
        $ok = 'Pengajuan terkirim. Tim kami akan meninjaunya; statusnya tampil di halaman ini.';
    } catch (Throwable $e) { $error = $e->getMessage(); }
}
$items = $order ? erpReturnableItems($pdo, $oid) : [];
$mine = [];
if ($order) { $q = $pdo->prepare('SELECT * FROM returns WHERE order_id = ? ORDER BY id DESC'); $q->execute([$oid]); $mine = $q->fetchAll(); }
$deadline = $order ? strtotime((string)($order['completed_at'] ?: $order['created_at'])) + erpReturnWindowHours($pdo) * 3600 : 0;
?><!DOCTYPE html>
<html lang="id"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Pengembalian & Penukaran — Djakarta Parfum</title>
<?php require '../includes/head_icons.php'; ?>
<link href="../assets/vendor/bootstrap/bootstrap.min.css" rel="stylesheet">
<link href="../assets/vendor/bootstrap-icons/bootstrap-icons.css" rel="stylesheet">
<style>body{background:#f3f1ec;color:#51443c}.trk-card{background:#fcfbfa;border:1px solid #dfd9cc;border-radius:18px;padding:22px}.btn-hc{background:#1b1917;color:#fff;font-weight:700;border:0;border-radius:12px;padding:10px 18px}.btn-hc:hover{background:#11100f;color:#fff}</style></head><body>
<?php include '../includes/navbar.php'; ?>
<main class="container py-4" style="max-width:820px">
<h1 class="h3" style="font-family:'Playfair Display',serif;color:#22201d">Pengembalian &amp; Penukaran</h1>
<?php if (!$order): ?><div class="alert alert-warning">Pesanan tidak ditemukan.</div>
<?php else: ?>
<p class="text-muted">Pesanan <b><?= htmlspecialchars($order['kode_pesanan']) ?></b>. Pengajuan hanya untuk pesanan <b>Selesai</b>, maksimal <b><?= erpReturnWindowHours($pdo) ?> jam</b> setelah selesai, dan untuk produk rusak/salah kirim atau masalah kualitas (bukan karena berubah pikiran; aroma yang sudah dibuka/dicoba tidak dapat dikembalikan). Pengembalian dana diverifikasi admin dan dikembalikan sesuai metode pembayaran.</p>
<?php if ($ok): ?><div class="alert alert-success"><?= htmlspecialchars($ok) ?></div><?php endif; ?>
<?php if ($error): ?><div class="alert alert-danger"><?= htmlspecialchars($error) ?></div><?php endif; ?>
<?php if ($order['status'] !== 'Selesai'): ?><div class="alert alert-info">Pengajuan tersedia setelah pesanan berstatus Selesai.</div>
<?php elseif (time() > $deadline): ?><div class="alert alert-info">Batas waktu pengajuan sudah lewat. Silakan hubungi kami lewat halaman <a href="kontakkami.php">Kontak</a>.</div>
<?php else: ?>
<div class="trk-card mb-4"><form method="post" enctype="multipart/form-data">
<input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['ret_csrf']) ?>"><input type="hidden" name="order" value="<?= $oid ?>">
<div class="row g-3"><div class="col-md-6"><label class="form-label">Jenis pengajuan</label><select class="form-select" name="jenis"><?php foreach (ERP_RETURN_TYPES as $k => $v): ?><option value="<?= $k ?>"><?= htmlspecialchars($v) ?></option><?php endforeach; ?></select></div>
<div class="col-md-6"><label class="form-label">Alasan</label><select class="form-select" name="alasan"><?php foreach (ERP_RETURN_REASONS as $v): ?><option><?= htmlspecialchars($v) ?></option><?php endforeach; ?></select></div>
<div class="col-12"><label class="form-label">Produk bermasalah</label><?php foreach ($items as $i): ?><div class="d-flex align-items-center gap-2 mb-1"><input class="form-control" style="width:90px" type="number" min="0" max="<?= (int)$i['sisa'] ?>" name="qty[<?= (int)$i['id_item'] ?>]" value="0" <?= $i['sisa'] < 1 ? 'disabled' : '' ?>><span><?= htmlspecialchars($i['nama_produk']) ?> <small class="text-muted">(maks <?= (int)$i['sisa'] ?>)</small></span></div><?php endforeach; ?></div>
<div class="col-12"><label class="form-label">Ceritakan masalahnya</label><textarea class="form-control" name="deskripsi" rows="3" maxlength="1000"></textarea></div>
<div class="col-12"><label class="form-label">Foto bukti (opsional, JPG/PNG/WEBP maks 3 MB)</label><input class="form-control" type="file" name="foto" accept="image/jpeg,image/png,image/webp"></div>
<div class="col-12"><button class="btn-hc">Kirim Pengajuan</button></div></div></form></div>
<?php endif; ?>
<?php if ($mine): ?><h5>Pengajuan untuk pesanan ini</h5><?php foreach ($mine as $r): ?><div class="trk-card mb-2"><b><?= htmlspecialchars($r['kode_retur']) ?></b> · <?= htmlspecialchars(ERP_RETURN_TYPES[$r['jenis']] ?? $r['jenis']) ?> · <span class="badge text-bg-secondary"><?= htmlspecialchars($r['status']) ?></span>
<?php if ($r['jenis'] === 'refund'): ?><br><small>Refund: <?= htmlspecialchars($r['refund_status']) ?><?= $r['jumlah_refund'] > 0 ? ' · ' . formatRupiah($r['jumlah_refund']) : '' ?></small><?php endif; ?>
<?php if ($r['catatan_admin']): ?><br><small class="text-muted">Catatan admin: <?= htmlspecialchars($r['catatan_admin']) ?></small><?php endif; ?></div><?php endforeach; endif; ?>
<?php endif; ?>
</main>
<?php include '../footer.php'; ?>
<script src="../assets/vendor/bootstrap/bootstrap.bundle.min.js"></script>
</body></html>
