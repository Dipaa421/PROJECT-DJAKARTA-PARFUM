<?php
require_once __DIR__ . '/includes/session.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/dp_layout.php';
http_response_code(404);
dpPageStart($pdo, ['title' => 'Halaman tidak ditemukan']);
?>
<div class="dp-wrap" style="padding:70px 20px;text-align:center"><div style="font-family:var(--dp-serif);font-size:5rem;color:var(--dp-gold-d);line-height:1">404</div>
  <h1>Halaman tidak ditemukan</h1><p class="dp-card-meta" style="font-size:1rem">Tautan mungkin salah atau halaman sudah dipindahkan.</p>
  <p><a class="dp-btn dp-btn-dark" href="<?= e(appBasePath()) ?>/index.php">Kembali ke Beranda</a> <a class="dp-btn dp-btn-line" href="<?= e(appBasePath()) ?>/katalog.php">Lihat Katalog</a></p></div>
<?php dpPageEnd($pdo); ?>
