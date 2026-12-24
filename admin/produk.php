<?php
$activePage = 'produk';
$pageTitle = 'Produk';
require __DIR__ . '/_header.php';

/* ---------- Aksi (POST + CSRF) lalu redirect agar refresh tidak mengulang aksi ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $back = 'produk.php' . (($_SERVER['QUERY_STRING'] ?? '') !== '' ? '?' . $_SERVER['QUERY_STRING'] : '');
    try {
        adminRequirePostCsrf();
        $action = $_POST['action'] ?? '';
        $id = (int)($_POST['id'] ?? 0);
        if ($id <= 0) throw new RuntimeException('Produk tidak valid.');
        $stmt = $pdo->prepare('SELECT id, nama, gambar FROM products WHERE id = ?');
        $stmt->execute([$id]);
        $product = $stmt->fetch();
        if (!$product) throw new RuntimeException('Produk tidak ditemukan.');

        if ($action === 'delete') {
            $used = $pdo->prepare('SELECT COUNT(*) FROM order_items WHERE id_produk = ?'); $used->execute([$id]);
            if ((int)$used->fetchColumn() > 0) {   // punya riwayat transaksi -> arsip (soft delete); riwayat keuangan tetap utuh
                $pdo->prepare('UPDATE products SET deleted_at = NOW(), is_active = 0, promo_aktif = 0 WHERE id = ?')->execute([$id]);
                adminLog($pdo, 'produk', 'arsip', "#$id {$product['nama']}");
                adminFlash('success', 'Produk "' . $product['nama'] . '" sudah pernah dipesan, jadi diarsipkan (tidak tampil di katalog, riwayat pesanan tetap utuh).');
            } else {
                $pdo->prepare('DELETE FROM stock_movements WHERE product_id = ?')->execute([$id]);
                $pdo->prepare('DELETE FROM products WHERE id = ?')->execute([$id]);
                adminDeleteImageIfUnused($pdo, $product['gambar']);
                adminLog($pdo, 'produk', 'hapus', "#$id {$product['nama']}");
                adminFlash('success', 'Produk "' . $product['nama'] . '" berhasil dihapus.');
            }
        } elseif ($action === 'cancel_promo') {
            // Harga asli (kolom harga) tidak disentuh; hanya promo yang dinonaktifkan.
            adminCancelPromo($pdo, $id);
            adminFlash('success', 'Promo "' . $product['nama'] . '" berhasil dibatalkan.');
        } else {
            throw new RuntimeException('Aksi tidak dikenali.');
        }
    } catch (Throwable $ex) {
        adminFlash('error', $ex->getMessage());
    }
    adminRedirect($back);
}

/* ---------- Filter ---------- */
$q = trim((string)($_GET['q'] ?? ''));
$categoryId = (int)($_GET['category_id'] ?? 0);
$stokFilter = in_array($_GET['stok'] ?? '', ['tersedia', 'menipis', 'habis'], true) ? $_GET['stok'] : '';
$promoFilter = in_array($_GET['promo'] ?? '', ['aktif', 'tidak'], true) ? $_GET['promo'] : '';

$sql = "SELECT p.*,c.nama AS kategori
        FROM products p LEFT JOIN categories c ON c.id = p.category_id WHERE p.deleted_at IS NULL";
$params = [];
if ($q !== '') { $sql .= ' AND (p.nama LIKE ? OR p.deskripsi LIKE ?)'; $like = '%' . str_replace(['%', '_'], ['\\%', '\\_'], $q) . '%'; $params[] = $like; $params[] = $like; }
if ($categoryId > 0) { $sql .= ' AND p.category_id = ?'; $params[] = $categoryId; }
if ($stokFilter === 'habis') $sql .= ' AND p.stok <= 0';
elseif ($stokFilter === 'menipis') $sql .= ' AND p.stok > 0 AND p.stok <= ' . ADMIN_LOW_STOCK;
elseif ($stokFilter === 'tersedia') $sql .= ' AND p.stok > ' . ADMIN_LOW_STOCK;
if ($promoFilter === 'aktif') $sql .= ' AND ' . shopPromoSqlCond($pdo, 'p');
elseif ($promoFilter === 'tidak') $sql .= ' AND NOT ' . shopPromoSqlCond($pdo, 'p');
$sql .= ' ORDER BY p.created_at DESC, p.id DESC';
$stmt = $pdo->prepare($sql); $stmt->execute($params); $rows = $stmt->fetchAll();
require_once __DIR__ . '/../includes/product_labels.php';
$labelMap = labelComputeMap($pdo);

$categories = $pdo->query('SELECT id,nama FROM categories ORDER BY nama')->fetchAll();
$counts = $pdo->query('SELECT COUNT(*) total,
    COALESCE(SUM(stok > ' . ADMIN_LOW_STOCK . '),0) tersedia,
    COALESCE(SUM(stok > 0 AND stok <= ' . ADMIN_LOW_STOCK . '),0) menipis,
    COALESCE(SUM(stok <= 0),0) habis,
    COALESCE(SUM' . shopPromoSqlCond($pdo, 'products') . ',0) promo FROM products')->fetch();
$csrf = adminCsrfToken();
$hasFilter = $q !== '' || $categoryId > 0 || $stokFilter !== '' || $promoFilter !== '';
$chipUrl = fn(string $stok) => 'produk.php' . ($stok !== '' ? '?stok=' . $stok : '');
// Filter aktif dibawa ke editor agar Batal / Simpan kembali ke daftar yang sama (bukan daftar tanpa filter).
$backQs = http_build_query(array_filter(['q' => $q, 'category_id' => $categoryId ?: '', 'stok' => $stokFilter, 'promo' => $promoFilter], fn($v) => $v !== '' && $v !== null));
$backParam = $backQs !== '' ? '&back=' . rawurlencode($backQs) : '';
?>
<div class="breadcrumb">Dashboard / Master Data / Produk</div>
<div class="page-heading">
    <div><strong>Produk</strong><p>Kelola foto, nama, harga, stok, deskripsi, dan promo. Produk dengan stok 0 tetap tersimpan dan hanya berstatus Habis.</p></div>
    <div class="heading-actions"><a class="btn btn-ghost" href="kategori.php" data-nav>Kelola Kategori</a><a class="btn btn-primary" href="produk_form.php<?=$backQs!==''?'?back='.rawurlencode($backQs):''?>" data-nav data-keep-ctx><?=adminIcon('plus')?>Tambah Produk</a></div>
</div>

<section class="panel data-card">
    <div class="toolbar" style="flex-wrap:wrap;gap:10px">
        <div class="chips" aria-label="Filter cepat status stok">
            <a class="chip-link <?=$stokFilter===''?'active':''?>" href="<?=$chipUrl('')?>" data-nav>Semua (<?=(int)$counts['total']?>)</a>
            <a class="chip-link <?=$stokFilter==='tersedia'?'active':''?>" href="<?=$chipUrl('tersedia')?>" data-nav>Tersedia (<?=(int)$counts['tersedia']?>)</a>
            <a class="chip-link <?=$stokFilter==='menipis'?'active':''?>" href="<?=$chipUrl('menipis')?>" data-nav>Menipis (<?=(int)$counts['menipis']?>)</a>
            <a class="chip-link <?=$stokFilter==='habis'?'active':''?>" href="<?=$chipUrl('habis')?>" data-nav>Habis (<?=(int)$counts['habis']?>)</a>
        </div>
    </div>
    <div class="toolbar">
        <form class="filter-bar toolbar-left" method="get" data-autosubmit>
            <input class="filter-input" type="search" name="q" value="<?=e($q)?>" placeholder="Cari nama atau deskripsi..." aria-label="Cari produk">
            <select class="filter-select" name="category_id" aria-label="Filter kategori">
                <option value="0">Semua kategori</option>
                <?php foreach ($categories as $cat): ?><option value="<?=(int)$cat['id']?>" <?=$categoryId===(int)$cat['id']?'selected':''?>><?=e($cat['nama'])?></option><?php endforeach; ?>
            </select>
            <select class="filter-select" name="stok" aria-label="Filter status stok">
                <option value="">Semua status</option>
                <option value="tersedia" <?=$stokFilter==='tersedia'?'selected':''?>>Tersedia</option>
                <option value="menipis" <?=$stokFilter==='menipis'?'selected':''?>>Menipis</option>
                <option value="habis" <?=$stokFilter==='habis'?'selected':''?>>Habis</option>
            </select>
            <select class="filter-select" name="promo" aria-label="Filter promo">
                <option value="">Semua promo</option>
                <option value="aktif" <?=$promoFilter==='aktif'?'selected':''?>>Promo aktif</option>
                <option value="tidak" <?=$promoFilter==='tidak'?'selected':''?>>Tanpa promo</option>
            </select>
            <button class="btn btn-ghost btn-sm" type="submit">Cari</button>
            <?php if ($hasFilter): ?><a class="btn btn-ghost btn-sm" href="produk.php" data-nav>Reset</a><?php endif; ?>
        </form>
        <div class="toolbar-right"><span class="muted"><?=count($rows)?> produk · <?=(int)$counts['promo']?> promo aktif</span></div>
    </div>

    <div class="table-scroll"><table class="table-modern"><thead><tr>
        <th>Foto</th><th>Nama Produk</th><th>Kategori</th><th>Label</th><th>Harga</th><th>Promo</th><th>Harga Promo</th><th>Stok</th><th>Status</th><th style="text-align:right">Aksi</th>
    </tr></thead><tbody>
    <?php if ($rows): foreach ($rows as $row):
        $promoState = adminPromoState($row); $promoOn = adminPromoActive($row); $promoLive = $promoState === 'berlaku';
        $promoPrice = $promoOn ? ($row['promo_harga'] !== null ? (float)$row['promo_harga'] : adminPromoPrice((float)$row['harga'], (float)$row['promo_persen'])) : null;
        $stock = (int)$row['stok']; $st = adminStockStatus($stock);
    ?>
        <tr data-row-id="p<?=(int)$row['id']?>" class="<?=$st['key']==='habis'?'is-soldout':''?>">
            <td><div class="product-cell"><img src="<?=e(adminProductImageUrl($row['gambar']))?>" alt="Foto <?=e($row['nama'])?>" loading="lazy" onerror="this.src='../user/img/gambarHeader.jpeg'"></div></td>
            <td><strong><?=e($row['nama'])?></strong><br><small style="color:#8a93a3"><?=e(mb_strimwidth((string)$row['deskripsi'], 0, 60, '…'))?></small></td>
            <td><?=e($row['kategori'] ?? 'Tanpa kategori')?></td>
            <td><?php $lbl = labelNameFor((int)$row['id'], $labelMap); ?><span class="<?=$lbl==='Biasa'?'muted':''?>"><?=e($lbl)?></span></td>
            <td><span class="money"><?=formatRupiah($row['harga'])?></span></td>
            <td><?php if ($promoOn): ?><span class="promo-state <?=$promoLive?'on':'off'?>"><?=e(adminPromoStateLabel($promoState))?> · <?=e(adminPercentText($row['promo_persen']))?>%</span><?php if (!empty($row['promo_berakhir'])): ?><br><small class="muted">s/d <?=e(adminPromoDateText($row['promo_berakhir']))?></small><?php endif; ?><?php else: ?><span class="promo-state off">Tidak Aktif</span><?php endif; ?></td>
            <td><?php if ($promoLive): ?><span class="price-new"><?=formatRupiah($promoPrice)?></span><?php else: ?><span class="muted">—</span><?php endif; ?></td>
            <td><strong><?=$stock?></strong> <span class="muted">pcs</span></td>
            <td><span class="stock-badge <?=$st['class']?>"><?=$st['label']?></span></td>
            <td><div class="row-actions">
                <a class="icon-action" href="produk_form.php?id=<?=(int)$row['id']?><?=$backParam?>" data-nav data-keep-ctx data-row-id="p<?=(int)$row['id']?>" aria-label="Edit <?=e($row['nama'])?>" title="Edit"><?=adminIcon('edit')?></a>
                <?php if ($promoOn): ?>
                <form method="post" data-confirm="Batalkan promo untuk &quot;<?=e($row['nama'])?>&quot;? Harga kembali ke <?=e(formatRupiah($row['harga']))?>." data-confirm-title="Batalkan Promo" data-confirm-ok="Batalkan Promo">
                    <input type="hidden" name="csrf" value="<?=e($csrf)?>"><input type="hidden" name="action" value="cancel_promo"><input type="hidden" name="id" value="<?=(int)$row['id']?>">
                    <button class="icon-action warn" type="submit" aria-label="Batalkan promo <?=e($row['nama'])?>" title="Batalkan Promo"><?=adminIcon('tag-off')?></button>
                </form>
                <?php endif; ?>
                <form method="post" data-confirm="Yakin ingin menghapus produk &quot;<?=e($row['nama'])?>&quot;? Tindakan ini tidak bisa dibatalkan." data-confirm-title="Hapus Produk" data-confirm-ok="Hapus" data-confirm-danger="1">
                    <input type="hidden" name="csrf" value="<?=e($csrf)?>"><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?=(int)$row['id']?>">
                    <button class="icon-action danger" type="submit" aria-label="Hapus <?=e($row['nama'])?>" title="Hapus"><?=adminIcon('trash')?></button>
                </form>
            </div></td>
        </tr>
    <?php endforeach; else: ?>
        <tr><td colspan="10"><div class="empty-state"><strong><?=$hasFilter ? 'Tidak ada produk yang cocok dengan filter.' : 'Belum ada produk.'?></strong><?=$hasFilter ? 'Coba ubah atau reset filter.' : 'Tambahkan produk pertama dengan foto JPG, PNG, atau WEBP.'?></div></td></tr>
    <?php endif; ?>
    </tbody></table></div>
</section>
<?php require __DIR__ . '/_footer.php'; ?>
