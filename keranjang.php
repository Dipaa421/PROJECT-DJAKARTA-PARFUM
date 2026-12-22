<?php
require_once 'includes/session.php';
require_once 'includes/db.php';
require_once 'includes/functions.php';
require_once 'includes/dp_layout.php';

// Keranjang dapat dipakai tamu; login diminta saat checkout (isi keranjang digabung ke akun saat login).
if (isset($_GET['remove'])) {
    cartRemove((string)$_GET['remove']);
    header('Location: keranjang.php'); exit;
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hcCsrfCheck((string)($_POST['csrf'] ?? ''))) { header('Location: keranjang.php?err=csrf'); exit; }
    $form = $_POST['form'] ?? '';
    if (is_array($_POST['qty'] ?? null)) cartApplyQuantities($pdo, $_POST['qty']);
    if ($form === 'checkout') {
        $selected = array_map('strval', (array)($_POST['selected'] ?? []));
        $selected = array_values(array_intersect($selected, array_map('strval', array_keys(cartRaw()))));
        if (!$selected) { header('Location: keranjang.php?err=nopick'); exit; }
        $_SESSION['checkout_ids'] = $selected;
        header('Location: checkout.php'); exit;
    }
    header('Location: keranjang.php'); exit;
}
$items = cartGetItems($pdo);
$total = cartTotal($items);
$gone = count(cartRaw()) - count($items);
$err = $_GET['err'] ?? '';

dpPageStart($pdo, ['title' => 'Keranjang Belanja', 'active' => '']);
?>
<div class="dp-wrap">
  <nav class="dp-crumb" aria-label="Breadcrumb"><a href="index.php">Beranda</a><span>›</span>Keranjang</nav>
  <h1 style="margin-bottom:16px">Keranjang Belanja</h1>
  <?php if ($err === 'nopick'): ?><div class="dp-alert err">Pilih minimal satu item untuk di-checkout.</div><?php endif; ?>
  <?php if ($err === 'csrf'): ?><div class="dp-alert err">Sesi formulir kedaluwarsa. Silakan coba lagi.</div><?php endif; ?>
  <?php if ($gone > 0): ?><div class="dp-alert info"><?= (int)$gone ?> item dikeluarkan karena stok habis atau varian sudah tidak tersedia.</div><?php endif; ?>
  <?php if (!$items): ?>
    <div class="dp-empty"><p><b>Keranjang Anda masih kosong.</b></p><a class="dp-btn dp-btn-dark" href="katalog.php">Mulai Belanja</a></div>
  <?php else: ?>
  <form method="post" class="dp-two" id="cartForm">
    <input type="hidden" name="csrf" value="<?= e(hcCsrfToken()) ?>"><input type="hidden" name="form" value="checkout">
    <div class="dp-box">
      <?php foreach ($items as $it): ?>
      <div class="dp-line">
        <input type="checkbox" name="selected[]" value="<?= e($it['key']) ?>" checked aria-label="Pilih <?= e($it['nama_dasar']) ?>" style="width:18px;height:18px;accent-color:#11100F">
        <a href="detail_menu.php?id=<?= (int)$it['id'] ?>"><img src="<?= e(dpImageUrl($it['gambar'])) ?>" alt="<?= e($it['nama_dasar']) ?>"></a>
        <div>
          <?php if ($it['brand']): ?><div class="dp-card-brand"><?= e($it['brand']) ?></div><?php endif; ?>
          <h4><?= e($it['nama_dasar']) ?></h4>
          <div class="var"><?= e(DP_FORMATS[$it['format']] ?? '') ?><?= $it['varian'] ? ' · ' . e($it['varian']) : '' ?></div>
          <?php if ($it['sku']): ?><div class="var">SKU <?= e($it['sku']) ?></div><?php endif; ?>
          <div class="var"><?= e(formatRupiah($it['harga'])) ?> / item<?= $it['promo_persen'] ? ' · promo -' . e($it['promo_persen']) . '%' : '' ?></div>
          <div style="margin-top:8px;display:flex;gap:12px;align-items:center">
            <div class="dp-qty"><button type="button" data-qty="-1" aria-label="Kurangi">−</button><input type="number" name="qty[<?= e($it['key']) ?>]" value="<?= (int)$it['qty'] ?>" min="1" max="<?= (int)$it['stok'] ?>" aria-label="Jumlah"><button type="button" data-qty="1" aria-label="Tambah">+</button></div>
            <a href="keranjang.php?remove=<?= urlencode($it['key']) ?>" style="color:#B3261E;font-size:13px">Hapus</a>
          </div>
          <?php if ($it['qty'] >= $it['stok']): ?><div class="var" style="color:#B26A00">Jumlah maksimum sesuai stok tersedia.</div><?php endif; ?>
        </div>
        <div class="price"><?= e(formatRupiah($it['subtotal'])) ?></div>
      </div>
      <?php endforeach; ?>
      <div style="margin-top:12px"><button class="dp-btn dp-btn-line" type="submit" name="form" value="update_qty">Perbarui Jumlah</button></div>
    </div>
    <aside class="dp-box dp-sum">
      <h3>Ringkasan</h3>
      <dl><dt>Item</dt><dd><?= (int)array_sum(array_column($items, 'qty')) ?></dd><dt class="tot">Total Belanja</dt><dd class="tot"><?= e(formatRupiah($total)) ?></dd></dl>
      <p class="dp-card-meta">Ongkir, voucher, dan metode pembayaran dipilih saat checkout. Harga &amp; stok dihitung ulang oleh server.</p>
      <button class="dp-btn dp-btn-dark dp-btn-block" type="submit">Checkout →</button>
      <a class="dp-btn dp-btn-line dp-btn-block" style="margin-top:8px" href="katalog.php">Lanjut Belanja</a>
    </aside>
  </form>
  <?php endif; ?>
</div>
<?php dpPageEnd($pdo); ?>
