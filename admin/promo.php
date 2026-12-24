<?php
$activePage = 'promo';
$pageTitle = 'Promo';
require __DIR__ . '/_header.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        adminRequirePostCsrf();
        $id = (int)($_POST['id'] ?? 0);
        $stmt = $pdo->prepare('SELECT nama FROM products WHERE id = ?'); $stmt->execute([$id]);
        $name = $stmt->fetchColumn();
        if ($name === false) throw new RuntimeException('Produk tidak ditemukan.');
        adminCancelPromo($pdo, $id);
        adminFlash('success', 'Promo "' . $name . '" berhasil dibatalkan.');
    } catch (Throwable $ex) { adminFlash('error', $ex->getMessage()); }
    adminRedirect('promo.php');
}

$rows = $pdo->query("SELECT p.*,c.nama kategori FROM products p LEFT JOIN categories c ON c.id=p.category_id WHERE p.promo_aktif=1 AND p.promo_persen>0 ORDER BY p.promo_persen DESC, p.nama")->fetchAll();
$liveCount = 0; foreach ($rows as $__r) if (adminPromoState($__r) === 'berlaku') $liveCount++;
$csrf = adminCsrfToken();
?>
<div class="breadcrumb">Dashboard / Penjualan / Promo</div>
<div class="page-heading"><div><strong>Promo Aktif</strong><p>Produk dengan promo diaktifkan, lengkap dengan status jadwalnya. Atur diskon, tanggal mulai/berakhir, dan syarat lewat form produk; harga asli tidak pernah dihapus.</p></div><div class="heading-actions"><a class="btn btn-primary" href="produk.php?promo=tidak" data-nav><?=adminIcon('plus')?>Pilih Produk untuk Promo</a></div></div>
<?php if ($rows): ?>
<section class="panel form-panel promo-preview" aria-label="Pratinjau tampilan pelanggan">
    <div class="panel-head"><div class="panel-title-wrap"><div><div class="panel-title">Pratinjau tampilan pelanggan</div><div class="panel-sub">Seperti inilah promo terlihat di katalog. Hanya promo berstatus <strong>Berlaku</strong> yang tampil ke pelanggan; <strong>Terjadwal</strong> belum mulai, <strong>Berakhir</strong> sudah lewat. Promo lama tanpa tanggal tetap berlaku selama aktif.</div></div></div></div>
    <div class="pp-grid">
    <?php foreach ($rows as $r): $pp = $r['promo_harga'] !== null ? (float)$r['promo_harga'] : adminPromoPrice((float)$r['harga'], (float)$r['promo_persen']); ?>
        <article class="pp-card">
            <div class="pp-thumb"><img src="<?=e(adminProductImageUrl($r['gambar']))?>" alt="" loading="lazy" onerror="this.src='../user/img/gambarHeader.jpeg'"><span class="pp-badge">PROMO -<?=e(adminPercentText($r['promo_persen']))?>%</span></div>
            <div class="pp-body"><small><?=e($r['kategori'] ?? 'Produk')?></small><strong><?=e($r['nama'])?></strong>
                <span class="pp-old"><?=formatRupiah($r['harga'])?></span><span class="pp-new"><?=formatRupiah($pp)?></span><span class="promo-state <?=adminPromoState($r)==='berlaku'?'on':'off'?>"><?=e(adminPromoStateLabel(adminPromoState($r)))?></span></div>
        </article>
    <?php endforeach; ?>
    </div>
</section>
<?php endif; ?>
<section class="panel data-card">
    <div class="toolbar"><div class="toolbar-right"><span class="muted"><?=$liveCount?> berlaku · <?=count($rows)?> diaktifkan</span></div></div>
    <div class="table-scroll"><table class="table-modern"><thead><tr><th>Foto</th><th>Produk</th><th>Harga Asli</th><th>Diskon</th><th>Harga Promo</th><th>Jadwal &amp; Syarat</th><th>Stok</th><th style="text-align:right">Aksi</th></tr></thead><tbody>
    <?php if ($rows): foreach ($rows as $r): $st = adminStockStatus((int)$r['stok']); $pp = $r['promo_harga'] !== null ? (float)$r['promo_harga'] : adminPromoPrice((float)$r['harga'], (float)$r['promo_persen']); ?>
        <tr><td><div class="product-cell"><img src="<?=e(adminProductImageUrl($r['gambar']))?>" alt="" onerror="this.src='../user/img/gambarHeader.jpeg'"></div></td>
        <td><strong><?=e($r['nama'])?></strong><br><small style="color:#8a93a3"><?=e($r['kategori'] ?? 'Tanpa kategori')?></small></td>
        <td><span class="price-old"><?=formatRupiah($r['harga'])?></span></td>
        <td><span class="promo-badge" style="margin:0">-<?=e(adminPercentText($r['promo_persen']))?>%</span></td>
        <td><span class="price-new"><?=formatRupiah($pp)?></span></td>
        <td><span class="promo-state <?=adminPromoState($r)==='berlaku'?'on':'off'?>"><?=e(adminPromoStateLabel(adminPromoState($r)))?></span><br><small class="muted"><?= !empty($r['promo_mulai']) ? 'Mulai ' . e(adminPromoDateText($r['promo_mulai'])) : 'Tanpa tanggal mulai' ?><br><?= !empty($r['promo_berakhir']) ? 'Sampai ' . e(adminPromoDateText($r['promo_berakhir'])) : 'Tanpa tanggal akhir' ?></small><?php if (!empty($r['promo_syarat'])): ?><br><small title="<?=e($r['promo_syarat'])?>">Syarat: <?=e(mb_strimwidth((string)$r['promo_syarat'], 0, 60, '…'))?></small><?php endif; ?></td>
        <td><span class="stock-badge <?=$st['class']?>"><?=$st['label']?></span></td>
        <td><div class="row-actions"><a class="icon-action" href="produk_form.php?id=<?=(int)$r['id']?>" data-nav title="Edit produk" aria-label="Edit <?=e($r['nama'])?>"><?=adminIcon('edit')?></a>
            <form method="post" data-confirm="Batalkan promo untuk &quot;<?=e($r['nama'])?>&quot;? Harga kembali ke <?=e(formatRupiah($r['harga']))?>." data-confirm-title="Batalkan Promo" data-confirm-ok="Batalkan Promo"><input type="hidden" name="csrf" value="<?=e($csrf)?>"><input type="hidden" name="id" value="<?=(int)$r['id']?>"><button class="icon-action warn" type="submit" title="Batalkan Promo" aria-label="Batalkan promo <?=e($r['nama'])?>"><?=adminIcon('tag-off')?></button></form></div></td></tr>
    <?php endforeach; else: ?><tr><td colspan="8"><div class="empty-state"><strong>Belum ada promo diaktifkan.</strong>Aktifkan promo dari form tambah/edit produk.</div></td></tr><?php endif; ?>
    </tbody></table></div>
</section>
<?php require __DIR__ . '/_footer.php'; ?>
