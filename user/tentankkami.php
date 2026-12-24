<?php
require_once '../includes/session.php';
require_once '../includes/db.php';
require_once '../includes/functions.php';
require_once '../includes/dp_layout.php';
$store = dpStore($pdo);
$aboutTitle = siteGet($pdo, 'about_title', 'Djakarta Parfum');
$aboutText = siteGet($pdo, 'about_text', '');
dpPageStart($pdo, ['title' => 'Tentang Kami', 'base' => '../', 'active' => 'tentang']);
?>
<section class="dp-pagehead"><div class="dp-pagehead-art" style="background-image:url('<?= e(dpImageUrl('dp-about.jpg', '../')) ?>')"></div>
  <div class="dp-wrap"><h1>Tentang Kami</h1><p>Lebih dari sekadar parfum — gaya hidup.</p></div></section>
<div class="dp-wrap dp-section">
  <div class="dp-two" style="padding-top:0">
    <div class="dp-box">
      <h2><?= e($aboutTitle) ?></h2>
      <?php if ($aboutText !== ''): ?><p><?= nl2br(e($aboutText)) ?></p><?php else: ?>
      <p>Djakarta Parfum adalah toko parfum yang menghadirkan <b>parfum refill</b> dan <b>parfum botol/kemasan</b> dari berbagai merek. Kami membantu Anda menemukan aroma yang sesuai — berdasarkan pemakai, karakter aroma, merek, dan ukuran.</p>
      <p>Anda dapat mencoba tester di toko, berkonsultasi soal aroma, lalu memesan secara online untuk diantar atau diambil di toko.</p><?php endif; ?>
      <h3>Layanan</h3>
      <ul><li><b>Parfum Refill</b> — pilih ukuran dan opsi racikan yang tersedia pada tiap aroma.</li><li><b>Parfum Botol/Kemasan</b> — beragam merek dan ukuran resmi.</li><li><b>Tester di toko</b> — coba aroma sebelum membeli (pada produk yang tersedia).</li><li><b>Pesan antar &amp; ambil di toko</b> — area dan biaya sesuai pengaturan toko.</li></ul>
    </div>
    <aside class="dp-box">
      <h3>Informasi Toko</h3>
      <p><b>Jam operasional</b><br><?= e($store['jam']) ?></p>
      <?php if ($store['address']): ?><p><b>Alamat</b><br><?= nl2br(e($store['address'])) ?></p><?php endif; ?>
      <?php if ($store['wa']): ?><p><b>WhatsApp</b><br><a href="<?= e(dpWaLink($store)) ?>" target="_blank" rel="noopener">+<?= e($store['wa']) ?></a></p><?php endif; ?>
      <?php if (!$store['address'] && !$store['wa']): ?><p class="dp-card-meta">Alamat dan WhatsApp toko akan tampil di sini setelah diisi admin.</p><?php endif; ?>
      <a class="dp-btn dp-btn-gold dp-btn-block" href="kontakkami.php">Hubungi Kami</a>
    </aside>
  </div>
</div>
<?php dpPageEnd($pdo, ['base' => '../']); ?>
