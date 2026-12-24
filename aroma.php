<?php
require_once 'includes/session.php';
require_once 'includes/db.php';
require_once 'includes/functions.php';
require_once 'includes/dp_layout.php';
$aromas = dpScentsWithCount($pdo);
dpPageStart($pdo, ['title' => 'Koleksi Aroma', 'active' => 'katalog', 'desc' => 'Jelajahi keluarga aroma parfum: citrus, floral, woody, amber, dan lainnya.']);
?>
<section class="dp-pagehead"><div class="dp-pagehead-art" style="background-image:url('<?= e(dpImageUrl('dp-hero-1.jpg')) ?>')"></div>
  <div class="dp-wrap"><h1>Koleksi Aroma</h1><p>Temukan parfum berdasarkan karakter wangi.</p></div></section>
<div class="dp-wrap dp-section"><div class="dp-aromas">
<?php foreach ($aromas as $a): ?>
  <a class="dp-aroma" href="katalog.php?aroma[]=<?= (int)$a['id'] ?>"><img loading="lazy" src="<?= e(dpImageUrl($a['gambar'])) ?>" alt="Aroma <?= e($a['nama']) ?>">
    <span class="t"><b><?= e($a['nama']) ?></b><span class="k"><?= e($a['deskripsi']) ?></span><span class="k" style="font-style:italic">Contoh: <?= e($a['karakter']) ?></span><span class="n"><?= (int)$a['jml'] ?> produk tersedia →</span></span></a>
<?php endforeach; if (!$aromas): ?><div class="dp-empty" style="grid-column:1/-1">Belum ada keluarga aroma.</div><?php endif; ?>
</div></div>
<?php dpPageEnd($pdo); ?>
