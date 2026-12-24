<?php
/**
 * Lacak Pesanan. Pemilik pesanan (login): info lengkap. Pengunjung lain: kode pesanan + 4 digit terakhir no. HP,
 * hanya status & produk (tanpa alamat/no. HP). Percobaan salah dibatasi.
 */
require_once '../includes/session.php';
require_once '../includes/db.php';
require_once '../includes/functions.php';
require_once '../includes/dp_layout.php';
require_once '../includes/dp_account.php';
require_once '../includes/order_view.php';
$kode = strtoupper(trim((string)($_GET['kode'] ?? $_POST['kode'] ?? '')));
$last4 = preg_replace('/\D+/', '', (string)($_POST['hp4'] ?? ''));
$error = ''; $order = null; $full = false;
if ($kode !== '') {
    if (!preg_match('/^[A-Z0-9-]{6,40}$/', $kode)) $error = 'Format kode pesanan tidak valid.';
    elseif ((int)($_SESSION['trk_block'] ?? 0) > time()) $error = 'Terlalu banyak percobaan. Coba lagi beberapa menit lagi.';
    else {
        $q = $pdo->prepare('SELECT * FROM orders WHERE kode_pesanan = ?'); $q->execute([$kode]); $o = $q->fetch();
        $isOwner = $o && !empty($_SESSION['user_id']) && (int)$o['id_user'] === (int)$_SESSION['user_id'];
        if ($o && $isOwner) { $order = $o; $full = true; }
        elseif ($o && $_SERVER['REQUEST_METHOD'] === 'POST' && hcCsrfCheck((string)($_POST['csrf'] ?? '')) && strlen($last4) === 4 && substr(preg_replace('/\D+/', '', (string)$o['no_hp']), -4) === $last4) $order = $o;
        elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $_SESSION['trk_fail'] = (int)($_SESSION['trk_fail'] ?? 0) + 1;
            if ($_SESSION['trk_fail'] >= 5) { $_SESSION['trk_block'] = time() + 300; $_SESSION['trk_fail'] = 0; }
            $error = 'Pesanan tidak ditemukan atau data verifikasi tidak cocok.';
        }
    }
}
$needVerify = $kode !== '' && !$order && !$error;
$items = $hist = []; $pay = $ship = [];
if ($order) {
    $oid = (int)$order['id_order'];
    $q = $pdo->prepare('SELECT nama_produk, qty, subtotal FROM order_items WHERE id_order = ?'); $q->execute([$oid]); $items = $q->fetchAll();
    $q = $pdo->prepare('SELECT metode, channel, status FROM payments WHERE order_id = ? AND is_void = 0 ORDER BY id DESC LIMIT 1'); $q->execute([$oid]); $pay = $q->fetch() ?: [];
    $q = $pdo->prepare('SELECT * FROM shipments WHERE order_id = ?'); $q->execute([$oid]); $ship = $q->fetch() ?: [];
    $hist = dpOrderHistory($pdo, $oid);
}
dpPageStart($pdo, ['title' => 'Lacak Pesanan', 'base' => '../']);
?>
<section class="dp-pagehead"><div class="dp-wrap"><h1>Lacak Pesanan</h1><p>Masukkan kode pesanan untuk melihat status pembayaran dan pengiriman.</p></div></section>
<div class="dp-wrap dp-section" style="max-width:860px">
  <form class="dp-box" method="post" style="margin-bottom:18px"><input type="hidden" name="csrf" value="<?= e(hcCsrfToken()) ?>">
    <div class="dp-field"><label for="kode">Kode pesanan</label><input class="dp-input" id="kode" name="kode" value="<?= e($kode) ?>" placeholder="Contoh: INV261215ABC123" maxlength="40" required></div>
    <?php if ($needVerify || ($kode !== '' && !$full && !$order)): ?><div class="dp-field"><label for="hp4">4 digit terakhir nomor HP pemesan</label><input class="dp-input" id="hp4" name="hp4" inputmode="numeric" maxlength="4" pattern="[0-9]{4}" required></div><?php endif; ?>
    <button class="dp-btn dp-btn-dark" type="submit">Lacak</button></form>
  <?php if ($error): ?><div class="dp-alert err" role="alert"><?= e($error) ?></div><?php endif; ?>
  <?php if ($needVerify && $_SERVER['REQUEST_METHOD'] !== 'POST'): ?><div class="dp-alert info">Untuk keamanan, masukkan 4 digit terakhir nomor HP pemesan, atau login ke akun pemilik pesanan.</div><?php endif; ?>
  <?php if ($order): $tipe = (string)($order['tipe_pesanan'] ?: 'delivery'); echo dpOrderTimelineCss(); ?>
  <div class="dp-box">
    <div style="display:flex;justify-content:space-between;gap:10px;flex-wrap:wrap"><div><h2 style="margin:0"><?= e($order['kode_pesanan']) ?></h2><span class="dp-card-meta"><?= e(dpDateId($order['created_at'])) ?> · <?= $tipe === 'pickup' ? 'Ambil di toko (Pickup)' : 'Dikirim ke alamat' ?></span></div><div><?= dpBadge($order['status'], dpOrderStatusLabel($order['status'], $tipe)) ?></div></div>
    <div class="dp-two" style="padding:16px 0 0">
      <div><h3>Progress Pesanan</h3><?= dpOrderTimelineHtml($order, $hist) ?>
        <p class="dp-card-meta">Lokasi kurir real-time belum tersedia.<?= !empty($ship['no_resi']) ? ' Resi ' . e($ship['no_resi']) . ' (' . e($ship['kurir']) . ').' : '' ?></p></div>
      <div><h3>Ringkasan</h3>
        <p>Pembayaran: <?= dpBadge($pay['status'] ?? 'Menunggu', dpPayStatusLabel($pay['status'] ?? 'Menunggu')) ?> <small><?= e(dpPayMethodLabel($pay['metode'] ?? 'COD', $pay['channel'] ?? null)) ?></small></p>
        <?php if ($full): ?><p class="dp-card-meta">Penerima: <?= e($order['nama_penerima']) ?><br><?= e($order['alamat_pengiriman']) ?></p><?php endif; ?>
        <ul style="padding-left:18px;font-size:14px"><?php foreach ($items as $it): ?><li><?= e($it['nama_produk']) ?> × <?= (int)$it['qty'] ?></li><?php endforeach; ?></ul>
        <?php if ($full): ?><p><b>Total: <?= e(formatRupiah($order['total_bayar'])) ?></b></p><a class="dp-btn dp-btn-line" href="pesanan_detail.php?id=<?= (int)$order['id_order'] ?>">Detail Pesanan</a><?php endif; ?></div>
    </div></div>
  <?php endif; ?>
</div>
<?php dpPageEnd($pdo, ['base' => '../']); ?>
