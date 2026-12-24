<?php
require_once '../includes/session.php';
require_once '../includes/db.php';
require_once '../includes/functions.php';
require_once '../includes/dp_account.php';
require_once '../includes/order_view.php';
$user = dpRequireUser($pdo); $uid = (int)$user['id_user'];
$id = (int)($_GET['id'] ?? 0);
$msg = ''; $err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'cancel') {
    try {
        if (!hcCsrfCheck((string)($_POST['csrf'] ?? ''))) throw new RuntimeException('Sesi formulir kedaluwarsa.');
        $msg = dpCancelOwnOrder($pdo, (int)$_POST['id'], $uid); $id = (int)$_POST['id'];
    } catch (Throwable $e) { $err = $e->getMessage(); $id = (int)($_POST['id'] ?? $id); }
}
$s = $pdo->prepare('SELECT * FROM orders WHERE id_order = ? AND id_user = ?'); $s->execute([$id, $uid]); $o = $s->fetch();
if (!$o) { http_response_code(404); dpAccountStart($pdo, $user, 'pesanan', 'Pesanan tidak ditemukan'); echo '<div class="dp-empty">Pesanan tidak ditemukan.<br><a class="dp-btn dp-btn-dark" style="margin-top:12px" href="riwayat_pesanan.php">Kembali</a></div>'; dpAccountEnd($pdo); exit; }
$pay = dpOrderPayment($pdo, $id);
$hist = dpOrderHistory($pdo, $id);
$canCancel = $o['status'] === 'Menunggu' && ($pay['status'] ?? '') !== 'Lunas';
dpAccountStart($pdo, $user, 'pesanan', 'Detail Pesanan ' . $o['kode_pesanan']);
echo dpOrderSummaryCss() . dpOrderTimelineCss();
?>
<div class="dp-crumb dp-noprint" style="padding-top:0"><a href="riwayat_pesanan.php">Pesanan Saya</a><span>›</span><?= e($o['kode_pesanan']) ?></div>
<h1 class="dp-noprint">Detail Pesanan <?= !empty($o['is_demo']) ? '<span class="dp-pill demo">DEMO</span>' : '' ?></h1>
<?php if ($msg): ?><div class="dp-alert ok"><?= e($msg) ?></div><?php endif; ?><?php if ($err): ?><div class="dp-alert err"><?= e($err) ?></div><?php endif; ?>
<div class="dp-two" style="padding-top:0">
  <div><?= dpOrderSummaryHtml($pdo, $o, '../') ?></div>
  <aside>
    <div class="dp-box dp-noprint" style="margin-bottom:14px"><h3>Pelacakan Pesanan</h3>
      <?= dpOrderTimelineHtml($o, $hist) ?>
      <p class="dp-card-meta" style="margin:6px 0 0">Posisi kurir secara real-time belum tersedia.</p></div>
    <div style="display:grid;gap:8px" class="dp-noprint">
      <a class="dp-btn dp-btn-gold" href="tracking.php?kode=<?= urlencode($o['kode_pesanan']) ?>">Lacak Pesanan</a>
      <button type="button" class="dp-btn dp-btn-dark" onclick="window.print()">Cetak Ringkasan</button>
      <?php if ($o['status'] === 'Selesai'): ?><a class="dp-btn dp-btn-line" href="../testimoni.php">Tulis Ulasan</a><?php endif; ?>
      <?php if ($canCancel): ?><form method="post" onsubmit="return confirm('Batalkan pesanan ini? Stok akan dikembalikan.')"><input type="hidden" name="csrf" value="<?= e(hcCsrfToken()) ?>"><input type="hidden" name="action" value="cancel"><input type="hidden" name="id" value="<?= $id ?>"><button class="dp-btn dp-btn-line dp-btn-block" style="color:#B3261E;border-color:#B3261E" type="submit">Batalkan Pesanan</button></form><?php endif; ?>
    </div>
  </aside>
</div>
<?php dpAccountEnd($pdo); ?>
