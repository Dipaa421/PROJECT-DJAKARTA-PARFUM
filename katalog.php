<?php
require_once 'includes/session.php';
require_once 'includes/db.php';
require_once 'includes/functions.php';
require_once 'includes/dp_layout.php';

$ints = fn($k) => array_values(array_filter(array_map('intval', (array)($_GET[$k] ?? [])), fn($x) => $x > 0));
$q = trim((string)($_GET['q'] ?? ''));
$kat = (int)($_GET['kategori'] ?? 0);
$untuk = isset(DP_AUDIENCES[$_GET['untuk'] ?? '']) ? $_GET['untuk'] : '';
$format = in_array($_GET['format'] ?? '', ['refill', 'botol'], true) ? $_GET['format'] : '';
$brandsF = $ints('brand'); $aromaF = $ints('aroma'); $kolF = $ints('koleksi');
$konsF = array_values(array_intersect((array)($_GET['konsentrasi'] ?? []), DP_CONCENTRATIONS));
$min = max(0, (int)($_GET['min'] ?? 0)); $max = max(0, (int)($_GET['max'] ?? 0));
$label = in_array($_GET['label'] ?? '', ['best', 'new', 'rec'], true) ? $_GET['label'] : '';
$promo = !empty($_GET['promo']);
$sort = in_array($_GET['sort'] ?? '', ['populer', 'terbaru', 'termurah', 'termahal', 'nama'], true) ? $_GET['sort'] : 'populer';
$perPage = 12; $page = max(1, (int)($_GET['page'] ?? 1));

$w = ['p.is_active = 1', 'p.tersedia = 1', 'p.deleted_at IS NULL']; $par = [];
if ($q !== '') {
    $like = '%' . str_replace(['%', '_'], ['\%', '\_'], mb_substr($q, 0, 80)) . '%';
    $w[] = '(p.nama LIKE ? OR b.nama LIKE ? OR EXISTS (SELECT 1 FROM product_scents ps JOIN scent_families sf ON sf.id = ps.scent_id WHERE ps.product_id = p.id AND sf.nama LIKE ?))';
    array_push($par, $like, $like, $like);
}
if ($kat) {
    $cn = $pdo->prepare('SELECT nama FROM categories WHERE id = ?'); $cn->execute([$kat]); $cname = (string)$cn->fetchColumn();
    $aud = ['Parfum Pria' => 'pria', 'Parfum Wanita' => 'wanita', 'Parfum Unisex' => 'unisex'][$cname] ?? null;
    if ($aud) { $w[] = '(p.category_id = ? OR EXISTS (SELECT 1 FROM product_audiences pa WHERE pa.product_id = p.id AND pa.audience = ?))'; array_push($par, $kat, $aud); }
    else { $w[] = 'p.category_id = ?'; $par[] = $kat; }
}
if ($format) { $w[] = 'p.format_jual = ?'; $par[] = $format; }
if ($untuk) { $w[] = 'EXISTS (SELECT 1 FROM product_audiences pa WHERE pa.product_id = p.id AND pa.audience = ?)'; $par[] = $untuk; }
$in = function (array $ids) { return implode(',', array_fill(0, count($ids), '?')); };
if ($brandsF) { $w[] = 'p.brand_id IN (' . $in($brandsF) . ')'; array_push($par, ...$brandsF); }
if ($aromaF) { $w[] = 'EXISTS (SELECT 1 FROM product_scents ps WHERE ps.product_id = p.id AND ps.scent_id IN (' . $in($aromaF) . '))'; array_push($par, ...$aromaF); }
if ($kolF) { $w[] = 'EXISTS (SELECT 1 FROM product_collections pc WHERE pc.product_id = p.id AND pc.collection_id IN (' . $in($kolF) . '))'; array_push($par, ...$kolF); }
if ($konsF) {   // konsentrasi produk (botol) ATAU jenis parfum pada varian refill (EDP/EDT/EDC/Attar)
    $konsV = array_values(array_unique(array_merge($konsF, in_array('Perfume Oil/Attar', $konsF, true) ? ['Attar'] : [])));
    $w[] = '(p.concentration IN (' . $in($konsF) . ') OR EXISTS (SELECT 1 FROM product_variants pv WHERE pv.product_id = p.id AND pv.is_active = 1 AND pv.concentration IN (' . $in($konsV) . ')))';
    array_push($par, ...$konsF, ...$konsV);
}
if ($min) { $w[] = 'p.harga >= ?'; $par[] = $min; }
if ($max) { $w[] = 'p.harga <= ?'; $par[] = $max; }
if ($label) { $w[] = ['best' => 'p.is_best_seller = 1', 'new' => 'p.is_new_arrival = 1', 'rec' => 'p.is_recommended = 1'][$label]; }
if ($promo) $w[] = shopPromoSqlCond($pdo, 'p');
$where = 'WHERE ' . implode(' AND ', $w);
$order = ['populer' => 'p.is_best_seller DESC, p.id DESC', 'terbaru' => 'p.id DESC', 'termurah' => 'p.harga ASC', 'termahal' => 'p.harga DESC', 'nama' => 'p.nama ASC'][$sort];

$cnt = $pdo->prepare("SELECT COUNT(*) FROM products p LEFT JOIN brands b ON b.id = p.brand_id $where"); $cnt->execute($par);
$total = (int)$cnt->fetchColumn();
$pages = max(1, (int)ceil($total / $perPage)); $page = min($page, $pages);
$st = $pdo->prepare(dpProductSelect($pdo) . " $where ORDER BY $order LIMIT $perPage OFFSET " . (($page - 1) * $perPage));
$st->execute($par);
$rows = $st->fetchAll();

$cats = dpCategories($pdo); $brands = dpBrands($pdo); $scents = dpScentFamilies($pdo); $cols = dpCollections($pdo);
$fav = dpFavIds($pdo);
$qs = function (array $over = [], array $drop = []) {
    $g = $_GET; unset($g['page']);
    foreach ($drop as $d) unset($g[$d]);
    return 'katalog.php?' . http_build_query(array_filter($over + $g, fn($v) => $v !== '' && $v !== null && $v !== []));
};
$chips = [];
if ($q !== '') $chips['Cari: ' . $q] = $qs([], ['q']);
if ($kat) foreach ($cats as $c) if ((int)$c['id'] === $kat) $chips[$c['nama']] = $qs([], ['kategori']);
if ($format) $chips[DP_FORMATS[$format]] = $qs([], ['format']);
if ($untuk) $chips['Untuk ' . DP_AUDIENCES[$untuk]] = $qs([], ['untuk']);
foreach ($brandsF as $id) foreach ($brands as $b) if ((int)$b['id'] === $id) { $g = $_GET; $g['brand'] = array_values(array_diff($brandsF, [$id])); $chips[$b['nama']] = 'katalog.php?' . http_build_query(array_filter($g)); }
foreach ($aromaF as $id) foreach ($scents as $s) if ((int)$s['id'] === $id) { $g = $_GET; $g['aroma'] = array_values(array_diff($aromaF, [$id])); $chips[$s['nama']] = 'katalog.php?' . http_build_query(array_filter($g)); }
if ($promo) $chips['Promo'] = $qs([], ['promo']);
if ($label) $chips[['best' => 'Best Seller', 'new' => 'New Arrival', 'rec' => 'Rekomendasi'][$label]] = $qs([], ['label']);
if ($min || $max) $chips['Harga ' . ($min ? formatRupiah($min) : '0') . ' – ' . ($max ? formatRupiah($max) : '∞')] = $qs([], ['min', 'max']);

dpPageStart($pdo, ['title' => 'Katalog Parfum', 'active' => 'katalog', 'desc' => 'Katalog parfum refill dan parfum botol Djakarta Parfum.']);
?>
<section class="dp-pagehead"><div class="dp-pagehead-art" style="background-image:url('<?= e(dpImageUrl('dp-hero-1.jpg')) ?>')"></div>
  <div class="dp-wrap"><h1>Katalog Parfum</h1><p>Temukan wangi terbaik untuk setiap momen.</p></div></section>
<div class="dp-wrap dp-cat-layout">
  <aside class="dp-filters" id="dpFilters" aria-label="Filter produk">
    <button type="button" class="dp-filter-close" data-close-filter aria-label="Tutup filter">×</button>
    <h3>Filter Produk</h3>
    <form method="get" action="katalog.php">
      <?php if ($q !== ''): ?><input type="hidden" name="q" value="<?= e($q) ?>"><?php endif; ?>
      <input type="hidden" name="sort" value="<?= e($sort) ?>">
      <div class="dp-fg"><b>Kategori</b>
        <label><input type="radio" name="kategori" value="" <?= !$kat ? 'checked' : '' ?>> Semua</label>
        <?php foreach ($cats as $c): ?><label><input type="radio" name="kategori" value="<?= (int)$c['id'] ?>" <?= $kat === (int)$c['id'] ? 'checked' : '' ?>> <?= e($c['nama']) ?></label><?php endforeach; ?></div>
      <div class="dp-fg"><b>Cocok untuk</b>
        <label><input type="radio" name="untuk" value="" <?= !$untuk ? 'checked' : '' ?>> Semua</label>
        <?php foreach (DP_AUDIENCES as $k => $v): ?><label><input type="radio" name="untuk" value="<?= $k ?>" <?= $untuk === $k ? 'checked' : '' ?>> <?= e($v) ?></label><?php endforeach; ?></div>
      <div class="dp-fg"><b>Format</b>
        <label><input type="radio" name="format" value="" <?= !$format ? 'checked' : '' ?>> Semua</label>
        <?php foreach (DP_FORMATS as $k => $v): ?><label><input type="radio" name="format" value="<?= $k ?>" <?= $format === $k ? 'checked' : '' ?>> <?= e($v) ?></label><?php endforeach; ?></div>
      <?php if ($brands): ?><div class="dp-fg"><b>Brand</b><?php foreach ($brands as $b): ?><label><input type="checkbox" name="brand[]" value="<?= (int)$b['id'] ?>" <?= in_array((int)$b['id'], $brandsF, true) ? 'checked' : '' ?>> <?= e($b['nama']) ?><small><?= (int)$b['jml'] ?></small></label><?php endforeach; ?></div><?php endif; ?>
      <div class="dp-fg"><b>Aroma</b><?php foreach ($scents as $s): ?><label><input type="checkbox" name="aroma[]" value="<?= (int)$s['id'] ?>" <?= in_array((int)$s['id'], $aromaF, true) ? 'checked' : '' ?>> <?= e($s['nama']) ?></label><?php endforeach; ?></div>
      <?php if ($cols): ?><div class="dp-fg"><b>Koleksi</b><?php foreach ($cols as $s): ?><label><input type="checkbox" name="koleksi[]" value="<?= (int)$s['id'] ?>" <?= in_array((int)$s['id'], $kolF, true) ? 'checked' : '' ?>> <?= e($s['nama']) ?></label><?php endforeach; ?></div><?php endif; ?>
      <div class="dp-fg"><b>Konsentrasi</b><?php foreach (DP_CONCENTRATIONS as $s): ?><label><input type="checkbox" name="konsentrasi[]" value="<?= e($s) ?>" <?= in_array($s, $konsF, true) ? 'checked' : '' ?>> <?= e($s) ?></label><?php endforeach; ?></div>
      <div class="dp-fg"><b>Rentang Harga (Rp)</b><div class="dp-price-in"><input type="number" name="min" min="0" step="1000" placeholder="Min" value="<?= $min ?: '' ?>" aria-label="Harga minimum"><input type="number" name="max" min="0" step="1000" placeholder="Maks" value="<?= $max ?: '' ?>" aria-label="Harga maksimum"></div></div>
      <div class="dp-fg"><label><input type="checkbox" name="promo" value="1" <?= $promo ? 'checked' : '' ?>> Sedang promo</label></div>
      <button class="dp-btn dp-btn-dark dp-btn-block" type="submit">Terapkan Filter</button>
      <a class="dp-btn dp-btn-line dp-btn-block" style="margin-top:8px" href="katalog.php">Reset Filter</a>
    </form>
  </aside>
  <div>
    <div class="dp-bar">
      <span>Menampilkan <?= $total ? (($page - 1) * $perPage + 1) . '–' . min($total, $page * $perPage) : 0 ?> dari <?= $total ?> produk</span>
      <div style="display:flex;gap:8px;flex-wrap:wrap">
        <button type="button" class="dp-btn dp-btn-line dp-filter-toggle" data-open-filter>Filter</button>
        <form method="get" action="katalog.php"><?php foreach ($_GET as $k => $v): if ($k === 'sort' || $k === 'page') continue; foreach ((array)$v as $vv): ?><input type="hidden" name="<?= e($k) ?><?= is_array($v) ? '[]' : '' ?>" value="<?= e($vv) ?>"><?php endforeach; endforeach; ?>
          <label class="dp-sr" for="sort">Urutkan</label>
          <select class="dp-input" id="sort" name="sort" onchange="this.form.submit()">
            <?php foreach (['populer' => 'Terpopuler', 'terbaru' => 'Terbaru', 'termurah' => 'Harga terendah', 'termahal' => 'Harga tertinggi', 'nama' => 'Nama A–Z'] as $k => $v): ?><option value="<?= $k ?>" <?= $sort === $k ? 'selected' : '' ?>><?= $v ?></option><?php endforeach; ?></select></form>
      </div>
    </div>
    <?php if ($chips): ?><div class="dp-active"><?php foreach ($chips as $t => $href): ?><a href="<?= e($href) ?>"><?= e($t) ?></a><?php endforeach; ?><a href="katalog.php" style="border-color:#B3261E">Reset semua</a></div><?php endif; ?>
    <?php if (!$rows): ?>
      <div class="dp-empty"><p><b>Produk tidak ditemukan.</b></p><p>Coba ubah kata kunci atau kurangi filter.</p><a class="dp-btn dp-btn-dark" href="katalog.php">Lihat Semua Produk</a></div>
    <?php else: ?>
      <div class="dp-grid c3"><?php foreach ($rows as $p) echo dpProductCard($pdo, $p, '', $fav); ?></div>
      <?php if ($pages > 1): ?><nav class="dp-pager" aria-label="Halaman"><?php
        if ($page > 1) echo '<a href="' . e($qs(['page' => $page - 1])) . '" aria-label="Sebelumnya">‹</a>';
        for ($i = 1; $i <= $pages; $i++) echo $i === $page ? '<span class="on" aria-current="page">' . $i . '</span>' : '<a href="' . e($qs(['page' => $i])) . '">' . $i . '</a>';
        if ($page < $pages) echo '<a href="' . e($qs(['page' => $page + 1])) . '" aria-label="Berikutnya">›</a>'; ?></nav><?php endif; ?>
    <?php endif; ?>
  </div>
</div>
<?php dpPageEnd($pdo); ?>
