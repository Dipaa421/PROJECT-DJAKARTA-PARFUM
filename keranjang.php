<?php
require_once 'includes/session.php';
require_once 'includes/db.php';
require_once 'includes/functions.php';
require_once 'includes/dp_layout.php';

// Keranjang: pelanggan login -> tersimpan di database (carts/cart_items, per akun); tamu -> session, digabung saat login.
// Perubahan jumlah/hapus/ubah varian dilakukan lewat cart_action.php (AJAX); formulir di bawah adalah cadangan tanpa JavaScript.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hcCsrfCheck((string)($_POST['csrf'] ?? ''))) { header('Location: keranjang.php?err=csrf'); exit; }
    $form = $_POST['form'] ?? '';
    if (!empty($_POST['remove_key'])) { cartRemove((string)$_POST['remove_key']); header('Location: keranjang.php'); exit; }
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
$isLogin = !empty($_SESSION['user_id']);

dpPageStart($pdo, ['title' => 'Keranjang Belanja', 'active' => '']);
?>
<div class="dp-wrap">
  <nav class="dp-crumb" aria-label="Breadcrumb"><a href="index.php">Beranda</a><span>›</span>Keranjang</nav>
  <h1 style="margin-bottom:16px">Keranjang Belanja</h1>
  <?php if ($err === 'nopick'): ?><div class="dp-alert err">Pilih minimal satu item untuk di-checkout.</div><?php endif; ?>
  <?php if ($err === 'csrf'): ?><div class="dp-alert err">Sesi formulir kedaluwarsa. Silakan coba lagi.</div><?php endif; ?>
  <?php if ($gone > 0): ?><div class="dp-alert info"><?= (int)$gone ?> item dikeluarkan dari tampilan karena stok habis atau varian sudah tidak tersedia. <a href="katalog.php">Pilih produk lain</a></div><?php endif; ?>
  <?php if (!$isLogin && $items): ?><div class="dp-alert info">Keranjang ini tersimpan sementara di perangkat Anda. <a href="login.php?role=user&amp;redirect=keranjang.php"><b>Masuk</b></a> agar keranjang tersimpan di akun dan dapat melanjutkan checkout.</div><?php endif; ?>
  <?php if (!$items): ?>
    <div class="dp-empty"><p><b>Keranjang Anda masih kosong.</b></p><p class="dp-card-meta">Pilih parfum favorit Anda, lalu tentukan ukuran dan jenisnya.</p><a class="dp-btn dp-btn-dark" href="katalog.php">Kembali Belanja</a></div>
  <?php else: ?>
  <form method="post" class="dp-two" id="cartForm">
    <input type="hidden" name="csrf" value="<?= e(hcCsrfToken()) ?>"><input type="hidden" name="form" value="checkout">
    <div class="dp-box" id="cartLines">
      <?php foreach ($items as $it): ?>
      <div class="dp-line cart-line" data-key="<?= e($it['key']) ?>" data-pid="<?= (int)$it['id'] ?>" data-vid="<?= (int)($it['variant_id'] ?? 0) ?>" data-price="<?= (float)$it['harga'] ?>" data-sub="<?= (float)$it['subtotal'] ?>" data-stok="<?= (int)$it['stok'] ?>">
        <input type="checkbox" name="selected[]" value="<?= e($it['key']) ?>" checked aria-label="Pilih <?= e($it['nama_dasar']) ?>" style="width:18px;height:18px;accent-color:#11100F">
        <a href="detail_menu.php?id=<?= (int)$it['id'] ?>"><img src="<?= e(dpImageUrl($it['gambar'])) ?>" alt="<?= e($it['nama_dasar']) ?>"></a>
        <div>
          <?php if ($it['brand']): ?><div class="dp-card-brand"><?= e($it['brand']) ?></div><?php endif; ?>
          <h4><a href="detail_menu.php?id=<?= (int)$it['id'] ?>" style="color:inherit"><?= e($it['nama_dasar']) ?></a></h4>
          <div class="var"><?= e(DP_FORMATS[$it['format']] ?? '') ?></div>
          <?php if ($it['volume_ml']): ?><div class="var"><b>Ukuran:</b> <?= (int)$it['volume_ml'] ?> ml<?php if ($it['konsentrasi']): ?> · <b>Jenis:</b> <?= e($it['konsentrasi']) ?><?php endif; ?></div>
          <?php elseif ($it['konsentrasi']): ?><div class="var"><b>Jenis:</b> <?= e($it['konsentrasi']) ?></div><?php endif; ?>
          <div class="var"><b>Varian:</b> <?= e($it['varian'] ?: '—') ?><?= $it['sku'] ? ' · SKU ' . e($it['sku']) : '' ?></div>
          <div class="var"><span class="js-price"><?= e(formatRupiah($it['harga'])) ?></span> / item<?= $it['promo_persen'] ? ' · promo -' . e($it['promo_persen']) . '%' : '' ?> · <span class="js-stok">Stok: <?= (int)$it['stok'] ?></span></div>
          <div class="cart-act">
            <div class="dp-qty"><button type="button" data-cq="-1" aria-label="Kurangi jumlah">−</button><input type="number" name="qty[<?= e($it['key']) ?>]" value="<?= (int)$it['qty'] ?>" min="1" max="<?= (int)$it['stok'] ?>" aria-label="Jumlah"><button type="button" data-cq="1" aria-label="Tambah jumlah">+</button></div>
            <?php if ($it['variant_id']): ?><button type="button" class="cart-link" data-change>Ubah Varian</button><?php endif; ?>
            <button type="button" class="cart-link danger" data-remove>Hapus</button>
            <noscript><button class="cart-link danger" name="remove_key" value="<?= e($it['key']) ?>" formaction="keranjang.php" type="submit">Hapus</button></noscript>
          </div>
          <div class="var js-max" style="color:#B26A00" <?= $it['qty'] >= $it['stok'] ? '' : 'hidden' ?>>Jumlah maksimum sesuai stok tersedia.</div>
        </div>
        <div class="price js-sub"><?= e(formatRupiah($it['subtotal'])) ?></div>
      </div>
      <?php endforeach; ?>
      <noscript><div style="margin-top:12px"><button class="dp-btn dp-btn-line" type="submit" name="form" value="update_qty">Perbarui Jumlah</button></div></noscript>
    </div>
    <aside class="dp-box dp-sum">
      <h3>Ringkasan</h3>
      <dl><dt>Jenis produk</dt><dd id="sumLines"><?= count($items) ?></dd><dt>Jumlah total</dt><dd><span id="sumUnits"><?= (int)array_sum(array_column($items, 'qty')) ?></span> unit</dd><dt class="tot">Total Belanja</dt><dd class="tot" id="sumTotal"><?= e(formatRupiah($total)) ?></dd></dl>
      <p class="dp-card-meta">Ongkir, voucher, dan metode pembayaran dipilih saat checkout. Harga &amp; stok dihitung ulang oleh server.</p>
      <button class="dp-btn dp-btn-dark dp-btn-block" type="submit" id="coBtn">Checkout →</button>
      <a class="dp-btn dp-btn-line dp-btn-block" style="margin-top:8px" href="katalog.php">Lanjut Belanja</a>
    </aside>
  </form>
  <?php endif; ?>
</div>
<style>.cart-act{margin-top:8px;display:flex;gap:14px;align-items:center;flex-wrap:wrap}.cart-link{background:none;border:0;padding:6px 0;font:600 13px var(--dp-sans,inherit);color:#11100F;text-decoration:underline;cursor:pointer}.cart-link.danger{color:#B3261E}.cart-line.busy{opacity:.55;pointer-events:none}</style>
<script>
document.addEventListener('DOMContentLoaded',function(){
  var box=document.getElementById('cartLines');if(!box)return;
  var money=DP.money;
  function rows(){return Array.prototype.slice.call(box.querySelectorAll('.cart-line'))}
  function totals(){var t=0,u=0,n=0;rows().forEach(function(r){var c=r.querySelector('input[type=checkbox]');if(c&&c.checked){t+=parseFloat(r.dataset.sub||'0');u+=parseInt(r.querySelector('.dp-qty input').value||'0',10);n++}});
    document.getElementById('sumTotal').textContent=money(t);document.getElementById('sumUnits').textContent=u;document.getElementById('sumLines').textContent=n;document.getElementById('coBtn').disabled=n===0}
  function apply(cart){ // perbarui tampilan dari data server (harga/stok terbaru dari database)
    if(cart.lines===0){location.reload();return}
    cart.items.forEach(function(it){var r=box.querySelector('.cart-line[data-key="'+it.key+'"]');if(!r)return;
      r.dataset.sub=it.subtotal;r.dataset.price=it.harga;r.dataset.stok=it.stok;
      var q=r.querySelector('.dp-qty input');q.value=it.qty;q.max=it.stok;
      r.querySelector('.js-sub').textContent=it.subtotal_text;r.querySelector('.js-price').textContent=it.harga_text;r.querySelector('.js-stok').textContent='Stok: '+it.stok;
      r.querySelector('.js-max').hidden=it.qty<it.stok});
    if(cart.gone>0||rows().length!==cart.lines){location.reload();return}
    totals();var c=document.getElementById('dpCartCount');if(c){c.hidden=false;c.textContent=cart.units}}
  function call(row,data,okMsg){row.classList.add('busy');
    return DP.post('cart_action.php',data).then(function(r){row.classList.remove('busy');
      if(!r.ok){DP.toast(r.message||'Gagal memperbarui keranjang',1);return null}
      if(r.cart)apply(r.cart);if(r.message)DP.toast(r.message);return r}).catch(function(){row.classList.remove('busy');DP.toast('Koneksi bermasalah',1)})}
  var timers={};
  function setQty(row,n){n=Math.max(1,n);var mx=parseInt(row.dataset.stok||'1',10);if(mx>0&&n>mx){n=mx;DP.toast('Jumlah dibatasi sesuai stok tersedia.',1)}
    row.querySelector('.dp-qty input').value=n;
    var sub=n*parseFloat(row.dataset.price||'0');row.dataset.sub=sub;row.querySelector('.js-sub').textContent=money(sub);totals(); // pratinjau instan; server tetap menghitung ulang
    clearTimeout(timers[row.dataset.key]);timers[row.dataset.key]=setTimeout(function(){call(row,{action:'update',key:row.dataset.key,qty:n})},250)}
  box.addEventListener('click',function(e){var row=e.target.closest('.cart-line');if(!row)return;
    var q=e.target.closest('[data-cq]');if(q){e.preventDefault();e.stopImmediatePropagation();var i=row.querySelector('.dp-qty input');setQty(row,(parseInt(i.value||'1',10)||1)+parseInt(q.dataset.cq,10));return}
    if(e.target.closest('[data-remove]')){call(row,{action:'remove',key:row.dataset.key});return}
    if(e.target.closest('[data-change]')){DP.openPicker({productId:parseInt(row.dataset.pid,10),mode:'change',lineKey:row.dataset.key,variantId:parseInt(row.dataset.vid,10)||0,qty:parseInt(row.querySelector('.dp-qty input').value||'1',10),opener:e.target});return}},true);
  box.addEventListener('change',function(e){var row=e.target.closest('.cart-line');if(!row)return;
    if(e.target.matches('.dp-qty input'))setQty(row,parseInt(e.target.value||'1',10)||1);else if(e.target.matches('input[type=checkbox]'))totals()});
  totals();
});
</script>
<?php dpPageEnd($pdo); ?>
