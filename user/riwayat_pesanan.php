<?php
require_once '../includes/session.php';
require_once '../includes/db.php';
require_once '../includes/functions.php';
require_once '../includes/dp_account.php';
require_once '../includes/order_view.php';
$user = dpRequireUser($pdo); $uid = (int)$user['id_user'];
$f = in_array($_GET['status'] ?? '', ['Menunggu', 'Dikonfirmasi', 'Diproses', 'Siap Diantar', 'Dikirim', 'Selesai', 'Dibatalkan', 'Gagal Diproses'], true) ? $_GET['status'] : '';
$sql = 'SELECT o.*, (SELECT status FROM payments p WHERE p.order_id = o.id_order AND p.is_void = 0 ORDER BY p.id DESC LIMIT 1) AS pay_status FROM orders o WHERE o.id_user = ?' . ($f ? ' AND o.status = ?' : '') . ' ORDER BY o.id_order DESC LIMIT 100';
$st = $pdo->prepare($sql); $st->execute($f ? [$uid, $f] : [$uid]); $orders = $st->fetchAll();
$itemQ = $pdo->prepare('SELECT nama_produk, qty, subtotal, id_produk FROM order_items WHERE id_order = ?');
dpAccountStart($pdo, $user, 'pesanan', 'Pesanan Saya');
?>
<h1>Pesanan Saya</h1>
<div class="dp-chips" style="justify-content:flex-start;margin-bottom:16px">
  <a class="dp-chip <?= !$f ? 'on' : '' ?>" href="riwayat_pesanan.php">Semua</a>
  <?php foreach (['Menunggu', 'Dikonfirmasi', 'Diproses', 'Siap Diantar', 'Dikirim', 'Selesai', 'Dibatalkan'] as $s): ?><a class="dp-chip <?= $f === $s ? 'on' : '' ?>" href="riwayat_pesanan.php?status=<?= urlencode($s) ?>"><?= e(dpOrderStatusLabel($s, 'delivery')) ?></a><?php endforeach; ?></div>
<?php if (!$orders): ?><div class="dp-empty"><p><b>Belum ada pesanan.</b></p><a class="dp-btn dp-btn-dark" href="../katalog.php">Mulai Belanja</a></div><?php endif; ?>
<?php foreach ($orders as $o): $itemQ->execute([(int)$o['id_order']]); $items = $itemQ->fetchAll(); ?>
<div class="dp-box" style="margin-bottom:14px">
  <div style="display:flex;justify-content:space-between;gap:10px;flex-wrap:wrap;align-items:center">
    <div><a href="pesanan_detail.php?id=<?= (int)$o['id_order'] ?>"><b><?= e($o['kode_pesanan']) ?></b></a> <?= !empty($o['is_demo']) ? '<span class="dp-pill demo">DEMO</span>' : '' ?><br><small class="dp-card-meta"><?= e(dpDateId($o['created_at'])) ?></small></div>
    <div><?= dpBadge($o['status'], dpOrderStatusLabel($o['status'], (string)$o['tipe_pesanan'])) ?> <?= dpBadge((string)$o['pay_status'], 'Bayar: ' . dpPayStatusLabel($o['pay_status'])) ?> <span class="dp-pill"><?= $o['tipe_pesanan'] === 'pickup' ? 'Pickup' : 'Dikirim' ?></span></div></div>
  <ul style="margin:10px 0;padding-left:18px;font-size:14px"><?php foreach (array_slice($items, 0, 3) as $it): ?><li><?= e($it['nama_produk']) ?> × <?= (int)$it['qty'] ?></li><?php endforeach; ?><?= count($items) > 3 ? '<li>+' . (count($items) - 3) . ' item lain</li>' : '' ?></ul>
  <div style="display:flex;justify-content:space-between;gap:10px;flex-wrap:wrap;align-items:center"><b><?= e(formatRupiah($o['total_bayar'])) ?></b>
    <div style="display:flex;gap:8px;flex-wrap:wrap">
      <a class="dp-btn dp-btn-line" style="min-height:38px;padding:8px 14px" href="pesanan_detail.php?id=<?= (int)$o['id_order'] ?>">Detail</a>
      <a class="dp-btn dp-btn-line" style="min-height:38px;padding:8px 14px" href="tracking.php?kode=<?= urlencode($o['kode_pesanan']) ?>">Lacak</a>
      <?php if ($o['status'] === 'Menunggu' && $o['pay_status'] === 'Menunggu' && $o['metode_pembayaran'] !== 'COD'): ?><a class="dp-btn dp-btn-gold" style="min-height:38px;padding:8px 14px" href="../bayar.php?id=<?= (int)$o['id_order'] ?>">Bayar</a><?php endif; ?>
      <button type="button" class="dp-btn dp-btn-dark" style="min-height:38px;padding:8px 14px" data-reorder="<?= (int)$o['id_order'] ?>">Beli Lagi</button>
    </div></div></div>
<?php endforeach; ?>
<script>document.addEventListener('click',function(e){var b=e.target.closest('[data-reorder]');if(!b)return;b.classList.add('loading');DP.post('cart_action.php',{action:'reorder',order_id:b.dataset.reorder}).then(function(r){b.classList.remove('loading');if(r.ok)location.href='../keranjang.php';else DP.toast(r.message||'Gagal',1)}).catch(function(){b.classList.remove('loading');DP.toast('Koneksi bermasalah',1)})});</script>
<?php dpAccountEnd($pdo); ?>
