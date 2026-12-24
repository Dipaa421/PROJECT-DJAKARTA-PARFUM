<?php
// Ringkasan produk favorit pelanggan (wishlist). Baca-saja; izin: modul Pelanggan.
$activePage = 'pelanggan';
$pageTitle = 'Favorit Pelanggan';
require __DIR__ . '/_header.php';
$rows = $pdo->query("SELECT p.id, p.nama, p.gambar, p.is_demo, b.nama AS brand, COUNT(w.id_user) AS jml
    FROM wishlist w JOIN products p ON p.id = w.id_produk LEFT JOIN brands b ON b.id = p.brand_id" . (adminDataScope() === 'real' ? ' WHERE p.is_demo = 0' : '') . "
    GROUP BY p.id, p.nama, p.gambar, p.is_demo, b.nama ORDER BY jml DESC, p.nama LIMIT 100")->fetchAll();
$total = (int)$pdo->query('SELECT COUNT(*) FROM wishlist')->fetchColumn();
?>
<div class="breadcrumb">Dashboard / Pelanggan / Favorit</div>
<div class="page-heading"><div><strong>Favorit Pelanggan</strong><p>Produk yang paling banyak disimpan pelanggan (<?= $total ?> simpanan).</p></div></div>
<section class="panel data-card"><div class="table-scroll"><table class="table-modern"><thead><tr><th>Produk</th><th>Brand</th><th>Disimpan oleh</th></tr></thead><tbody>
<?php foreach ($rows as $r): ?><tr><td><strong><?= e($r['nama']) ?></strong> <?= $r['is_demo'] ? '<span class="tag-pill">DEMO</span>' : '' ?></td><td><?= e($r['brand'] ?? '—') ?></td><td><?= (int)$r['jml'] ?> pelanggan</td></tr>
<?php endforeach; if (!$rows): ?><tr><td colspan="3"><div class="empty-state"><strong>Belum ada favorit.</strong></div></td></tr><?php endif; ?></tbody></table></div></section>
<?php require __DIR__ . '/_footer.php'; ?>
