<?php
require_once 'includes/session.php';
require_once 'includes/db.php';
require_once 'includes/functions.php';
require_once 'includes/dp_layout.php';

$id = (int)($_GET['id'] ?? 0);
$st = $pdo->prepare(dpProductSelect($pdo) . ' WHERE p.id = ? AND p.is_active = 1 AND p.tersedia = 1 AND p.deleted_at IS NULL');
$st->execute([$id]);
$p = $st->fetch();
if (!$p) {
    http_response_code(404);
    dpPageStart($pdo, ['title' => 'Produk tidak ditemukan']);
    echo '<div class="dp-wrap" style="padding:60px 20px"><div class="dp-empty"><h2>Produk tidak ditemukan</h2><p>Produk mungkin sudah tidak tersedia.</p><a class="dp-btn dp-btn-dark" href="katalog.php">Kembali ke Katalog</a></div></div>';
    dpPageEnd($pdo); exit;
}
$variants = dpVariants($pdo, $id);
$groups = dpVariantGroups($variants);
$promo = shopPromoActive($p);
[$pmin, $pmax] = dpPriceRange($pdo, $p);
$images = dpProductImages($pdo, $p);
if (!$images) $images = [['file' => '', 'alt' => $p['nama']]];
$fav = in_array($id, dpFavIds($pdo), true);
$scents = $pdo->prepare('SELECT sf.nama FROM product_scents ps JOIN scent_families sf ON sf.id = ps.scent_id WHERE ps.product_id = ? ORDER BY sf.urutan'); $scents->execute([$id]); $scents = $scents->fetchAll(PDO::FETCH_COLUMN);
$auds = $pdo->prepare('SELECT audience FROM product_audiences WHERE product_id = ?'); $auds->execute([$id]); $auds = array_map(fn($a) => DP_AUDIENCES[$a] ?? $a, $auds->fetchAll(PDO::FETCH_COLUMN));
$cols = $pdo->prepare('SELECT c.nama FROM product_collections pc JOIN collections c ON c.id = pc.collection_id WHERE pc.product_id = ?'); $cols->execute([$id]); $cols = $cols->fetchAll(PDO::FETCH_COLUMN);
$reviews = [];
try { $r = $pdo->prepare("SELECT nama, rating, isi, created_at FROM testimonials WHERE product_id = ? AND status = 'Tampil' ORDER BY id DESC LIMIT 10"); $r->execute([$id]); $reviews = $r->fetchAll(); } catch (Throwable $e) {}
$avg = $reviews ? round(array_sum(array_column($reviews, 'rating')) / count($reviews), 1) : 0;
$opts = variantGroups($pdo, $id); // pilihan tambahan (mis. Kemasan Hadiah)
$related = $pdo->prepare(dpProductSelect($pdo) . ' WHERE p.is_active = 1 AND p.tersedia = 1 AND p.deleted_at IS NULL AND p.id <> ? AND (p.category_id <=> ? OR p.brand_id <=> ?) ORDER BY p.is_best_seller DESC, p.id DESC LIMIT 4');
$related->execute([$id, $p['category_id'], $p['brand_id']]); $related = $related->fetchAll();
$store = dpStore($pdo);

$vjs = array_map(function ($v) use ($p) {
    $price = dpVariantPrice($p, $v);
    return ['id' => (int)$v['id'], 'sku' => $v['sku'], 'volume_ml' => $v['volume_ml'] !== null ? (int)$v['volume_ml'] : null,
        'solvent_type' => $v['solvent_type'], 'concentration_tier' => $v['concentration_tier'],
        'price' => $price, 'old' => $price < (float)$v['harga'] ? (float)$v['harga'] : null,
        'units' => dpSellableUnits($v), 'unit' => $v['stock_unit'], 'label' => dpVariantLabel($v)];
}, $variants);
$data = ['id' => $id, 'variants' => $vjs, 'rangeText' => $pmax > 0 ? dpPriceText($pmin, $pmax) : 'Harga belum tersedia'];
$totalStock = (int)$p['stok'];

dpPageStart($pdo, ['title' => $p['nama'], 'active' => 'katalog', 'desc' => mb_substr(strip_tags((string)$p['deskripsi']), 0, 155) ?: 'Detail produk ' . $p['nama'] . ' di Djakarta Parfum.']);
?>
<div class="dp-wrap">
  <nav class="dp-crumb" aria-label="Breadcrumb"><a href="index.php">Beranda</a><span>›</span><a href="katalog.php">Katalog</a><span>›</span><?= e($p['nama']) ?></nav>
  <div class="dp-detail">
    <div class="dp-gallery">
      <div class="dp-thumbs"><?php foreach ($images as $i => $im): ?><button type="button" class="<?= $i === 0 ? 'on' : '' ?>" data-src="<?= e(dpImageUrl($im['file'])) ?>" data-alt="<?= e($im['alt']) ?>" aria-label="Foto <?= $i + 1 ?>"><img src="<?= e(dpImageUrl($im['file'])) ?>" alt=""></button><?php endforeach; ?></div>
      <div class="dp-main-img"><img id="dpMainImg" src="<?= e(dpImageUrl($images[0]['file'])) ?>" alt="<?= e($images[0]['alt']) ?>"></div>
    </div>
    <div class="dp-info-col">
      <?php if ($p['brand_nama']): ?><div class="dp-brandline"><?= e($p['brand_nama']) ?></div><?php endif; ?>
      <h1><?= e($p['nama']) ?></h1>
      <div class="dp-card-meta"><?= e(DP_FORMATS[$p['format_jual']] ?? '') ?><?= $p['concentration'] ? ' · ' . e($p['concentration']) : '' ?><?= $p['kategori_nama'] ? ' · ' . e($p['kategori_nama']) : '' ?></div>
      <?php if ($reviews): ?><div class="dp-stars" style="margin-top:4px">★ <?= $avg ?> · <?= count($reviews) ?> ulasan</div><?php endif; ?>
      <div class="dp-bigprice" id="dpPrice"><?= e($data['rangeText']) ?></div>
      <?php if ($promo): ?><span class="dp-pill red">PROMO -<?= e(shopPromoPercentText($p)) ?>%</span><?php endif; ?>
      <?php if ($p['deskripsi']): ?><p><?= nl2br(e($p['deskripsi'])) ?></p><?php endif; ?>

      <form id="dpBuy" onsubmit="return false">
        <?php foreach ($groups as $field => $g): ?>
          <div class="dp-opt" data-vgroup="<?= e($field) ?>" <?= $g['fixed'] ? 'data-fixed="' . e((string)array_key_first($g['values'])) . '"' : '' ?>>
            <b><?= e($g['label']) ?><?= $g['fixed'] ? '' : ' <span style="color:#B3261E">*</span>' ?></b>
            <?php if ($g['fixed']): ?><span class="dp-fixed"><?= e(reset($g['values'])) ?></span>
            <?php else: ?><div class="dp-opt-row"><?php foreach ($g['values'] as $val => $lab): $iid = 'v_' . $field . '_' . preg_replace('/\W/', '', (string)$val); ?>
              <span><input type="radio" name="g_<?= e($field) ?>" id="<?= e($iid) ?>" value="<?= e((string)$val) ?>"><label for="<?= e($iid) ?>"><?= e($lab) ?></label></span><?php endforeach; ?></div><?php endif; ?>
          </div>
        <?php endforeach; ?>
        <?php foreach ($opts as $g => $rows): $m = variantEffectiveMeta($pdo, $id, $g); ?>
          <div class="dp-opt"><b><?= e($g) ?><?= $m['required'] ? ' *' : '' ?></b>
            <select class="dp-input" data-opt="<?= e($g) ?>" <?= $m['required'] ? 'required' : '' ?>><?php if (!$m['required']): ?><option value="">Tanpa <?= e(strtolower($g)) ?></option><?php else: ?><option value="">Pilih…</option><?php endif; ?>
              <?php foreach ($rows as $o): ?><option value="<?= e($o['option_value']) ?>"><?= e($o['option_value']) ?><?= (float)$o['price_delta'] > 0 ? ' (+' . e(formatRupiah($o['price_delta'])) . ')' : '' ?></option><?php endforeach; ?></select></div>
        <?php endforeach; ?>
        <input type="hidden" id="dpVid" value="">
        <div id="dpSummary" class="dp-card-meta"></div>
        <div id="dpStock" class="dp-stock"><?= $totalStock > 0 ? '' : 'Stok habis' ?></div>
        <div id="dpSku" class="dp-card-meta"></div>
        <div class="dp-opt"><b>Jumlah</b><div class="dp-qty"><button type="button" data-qty="-1" aria-label="Kurangi">−</button><input id="dpQtyInput" type="number" min="1" max="99" value="1" aria-label="Jumlah"><button type="button" data-qty="1" aria-label="Tambah">+</button></div></div>
        <?php if (!$variants && $totalStock <= 0): ?><div class="dp-alert err">Produk ini sedang tidak tersedia untuk dibeli.</div><?php endif; ?>
        <div class="dp-actions dp-sticky-cta">
          <button type="button" class="dp-btn dp-btn-dark" data-buy="cart" <?= ($variants || $totalStock > 0) ? '' : 'disabled' ?>>Tambah ke Keranjang</button>
          <button type="button" class="dp-btn dp-btn-line" data-buy="now" <?= ($variants || $totalStock > 0) ? '' : 'disabled' ?>>Beli Sekarang</button>
          <button type="button" class="dp-btn dp-btn-line" data-fav="<?= $id ?>" style="border-color:#E2D9C9"><?= $fav ? '♥ Tersimpan di Favorit' : '♡ Simpan ke Favorit' ?></button>
        </div>
      </form>
      <?php if ($p['tester_tersedia']): ?><div class="dp-note">Tester tersedia di toko — coba aromanya langsung sebelum membeli.</div><?php endif; ?>
      <div class="dp-assure"><div><b>Pengiriman</b><br>Antar lokal &amp; ambil di toko</div><div><b>Pembayaran</b><br>Pilih metode saat checkout</div><div><b>Bantuan</b><br><?= e($store['jam']) ?></div></div>
    </div>
  </div>

  <div class="dp-tabs" role="tablist"><button class="on" data-tab="deskripsi">Deskripsi</button><button data-tab="detail">Detail Produk</button><button data-tab="ulasan">Ulasan (<?= count($reviews) ?>)</button></div>
  <div data-pane="deskripsi" class="dp-box"><?= $p['deskripsi'] ? nl2br(e($p['deskripsi'])) : 'Deskripsi produk belum diisi.' ?>
    <?php if ($p['notes_aroma']): ?><p><b>Catatan aroma:</b> <?= nl2br(e($p['notes_aroma'])) ?></p><?php endif; ?></div>
  <div data-pane="detail" class="dp-box" hidden><table class="dp-table"><tbody>
    <tr><th>Brand</th><td><?= e($p['brand_nama'] ?: '—') ?></td></tr>
    <tr><th>Format</th><td><?= e(DP_FORMATS[$p['format_jual']] ?? '—') ?></td></tr>
    <tr><th>Untuk</th><td><?= $auds ? e(implode(', ', $auds)) : '—' ?></td></tr>
    <tr><th>Keluarga aroma</th><td><?= $scents ? e(implode(', ', $scents)) : '—' ?></td></tr>
    <?php if ($cols): ?><tr><th>Koleksi</th><td><?= e(implode(', ', $cols)) ?></td></tr><?php endif; ?>
    <?php if ($p['concentration']): ?><tr><th>Konsentrasi</th><td><?= e($p['concentration']) ?></td></tr><?php endif; ?>
    <tr><th>Tester di toko</th><td><?= $p['tester_tersedia'] ? 'Tersedia' : 'Belum tersedia' ?></td></tr></tbody></table></div>
  <div data-pane="ulasan" class="dp-box" hidden><?php if (!$reviews): ?>Belum ada ulasan untuk produk ini.<?php else: foreach ($reviews as $r): ?>
    <div style="padding:10px 0;border-bottom:1px solid #E2D9C9"><b><?= e($r['nama']) ?></b> <span class="dp-stars">★ <?= (int)$r['rating'] ?></span><p style="margin:4px 0 0"><?= nl2br(e($r['isi'])) ?></p></div><?php endforeach; endif; ?></div>

  <?php if ($related): ?><section class="dp-section"><div class="dp-sechead"><h2>Produk Terkait</h2></div><div class="dp-grid"><?php $fv = dpFavIds($pdo); foreach ($related as $rp) echo dpProductCard($pdo, $rp, '', $fv); ?></div></section><?php endif; ?>
</div>
<script type="application/json" id="dpVariantData"><?= json_encode($data, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
<?php dpPageEnd($pdo); ?>
