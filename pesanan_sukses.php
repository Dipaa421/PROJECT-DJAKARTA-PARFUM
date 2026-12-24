<?php
/** Halaman "Pesanan Berhasil Dibuat" — ringkasan pemesanan. BUKAN bukti pembayaran lunas. Hanya pemilik pesanan yang dapat membukanya. */
require_once 'includes/session.php';
require_once 'includes/db.php';
require_once 'includes/functions.php';
require_once 'includes/cart.php';
require_once 'includes/dp_layout.php';
require_once 'includes/order_view.php';
if (!isset($_SESSION['user_id'])) { header('Location: login.php?role=user&redirect=' . urlencode('pesanan_sukses.php?id=' . (int)($_GET['id'] ?? 0))); exit; }
$orderId = (int)($_GET['id'] ?? 0);
$st = $pdo->prepare('SELECT * FROM orders WHERE id_order = ? AND id_user = ?');
$st->execute([$orderId, (int)$_SESSION['user_id']]);
$order = $st->fetch();
if (!$order) { header('Location: katalog.php'); exit; }
$isQris = strcasecmp((string)($order['metode_pembayaran'] ?? ''), 'QRIS') === 0;
dpPageStart($pdo, ['title' => 'Pesanan Berhasil Dibuat', 'active' => '']);
echo dpOrderSummaryCss();
?>
<div class="dp-wrap" style="max-width:900px;padding-bottom:40px">
  <div class="dp-noprint" style="text-align:center;padding:26px 0 18px">
    <div style="width:58px;height:58px;border-radius:50%;background:#11100F;color:#E8CF9A;display:inline-flex;align-items:center;justify-content:center;font-size:28px">✓</div>
    <h1 style="margin:12px 0 6px">Pesanan Berhasil Dibuat</h1>
    <?php if ($isQris): ?>
    <p class="dp-card-meta" style="max-width:560px;margin:0 auto">Terima kasih, <?= e($order['nama_penerima']) ?>! Pesanan menunggu pembayaran QRIS. Scan barcode, bayar sesuai total, lalu unggah bukti agar toko dapat memverifikasi.</p>
    <?php else: ?>
    <p class="dp-card-meta" style="max-width:560px;margin:0 auto">Terima kasih, <?= e($order['nama_penerima']) ?>! Pesanan Anda menunggu konfirmasi toko. Pembayaran COD <b>belum dibayar</b> — Anda membayar <?= $order['tipe_pesanan'] === 'pickup' ? 'saat mengambil pesanan di toko' : 'saat pesanan diterima' ?>.</p>
    <?php endif; ?>
  </div>
  <?= dpOrderSummaryHtml($pdo, $order) ?>
  <div class="dp-noprint" style="display:flex;gap:10px;flex-wrap:wrap;justify-content:center;margin-top:18px">
    <?php if ($isQris): ?>
    <a class="dp-btn dp-btn-dark" href="bayar.php?id=<?= (int)$order['id_order'] ?>">Bayar dengan QRIS</a>
    <?php else: ?>
    <button type="button" class="dp-btn dp-btn-dark" onclick="window.print()">Cetak Ringkasan Pesanan</button>
    <?php endif; ?>
    <a class="dp-btn dp-btn-gold" href="user/tracking.php?kode=<?= urlencode($order['kode_pesanan']) ?>">Lacak Pesanan</a>
    <a class="dp-btn dp-btn-line" href="user/pesanan_detail.php?id=<?= (int)$order['id_order'] ?>">Detail Pesanan</a>
    <a class="dp-btn dp-btn-line" href="user/riwayat_pesanan.php">Riwayat Pesanan</a>
    <a class="dp-btn dp-btn-line" href="katalog.php">Lanjut Belanja</a>
  </div>
</div>
<?php dpPageEnd($pdo); ?>
