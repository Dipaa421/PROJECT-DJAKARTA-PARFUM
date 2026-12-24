<?php
$activePage = 'kategori';
$pageTitle = 'Kategori';
require __DIR__ . '/_header.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $back = 'kategori.php';
    try {
        adminRequirePostCsrf();
        $action = $_POST['action'] ?? '';
        if ($action === 'save') {
            $name = trim((string)($_POST['nama'] ?? ''));
            $id = (int)($_POST['id'] ?? 0);
            if ($name === '' || mb_strlen($name) > 100) throw new RuntimeException('Nama kategori wajib diisi dan maksimal 100 karakter.');
            $dup = $pdo->prepare('SELECT id FROM categories WHERE LOWER(nama) = LOWER(?) AND id <> ? LIMIT 1');
            $dup->execute([$name, $id]);
            if ($dup->fetch()) throw new RuntimeException('Kategori "' . $name . '" sudah ada.');
            if ($id > 0) {
                $chk = $pdo->prepare('SELECT id FROM categories WHERE id = ?'); $chk->execute([$id]);
                if (!$chk->fetch()) throw new RuntimeException('Kategori tidak ditemukan.');
                $pdo->prepare('UPDATE categories SET nama = ? WHERE id = ?')->execute([$name, $id]);
                adminFlash('success', 'Kategori berhasil diperbarui.');
            } else {
                $pdo->prepare('INSERT INTO categories (nama) VALUES (?)')->execute([$name]);
                adminFlash('success', 'Kategori berhasil ditambahkan.');
            }
        } elseif ($action === 'delete') {
            $id = (int)($_POST['id'] ?? 0);
            if ($id <= 0) throw new RuntimeException('Kategori tidak valid.');
            $stmt = $pdo->prepare('DELETE FROM categories WHERE id = ?'); $stmt->execute([$id]);
            if ($stmt->rowCount() === 0) throw new RuntimeException('Kategori tidak ditemukan.');
            adminFlash('success', 'Kategori berhasil dihapus. Produk di dalamnya tetap tersimpan tanpa kategori.');
        } elseif ($action === 'seed') {
            // Dummy hanya dibuat jika tabel benar-benar kosong (tidak pernah dobel).
            $n = adminSeedCategories($pdo);
            adminFlash($n > 0 ? 'success' : 'error', $n > 0 ? 'Kategori utama Djakarta Parfum berhasil dibuat.' : 'Kategori sudah memiliki data, dummy tidak ditambahkan.');
        } else {
            throw new RuntimeException('Aksi tidak dikenali.');
        }
    } catch (Throwable $ex) {
        adminFlash('error', $ex->getMessage());
        if (($_POST['action'] ?? '') === 'save' && (int)($_POST['id'] ?? 0) > 0) $back = 'kategori.php?edit=' . (int)$_POST['id'];
    }
    adminRedirect($back);
}

$editId = (int)($_GET['edit'] ?? 0);
$editRow = null;
if ($editId > 0) {
    $stmt = $pdo->prepare('SELECT id, nama FROM categories WHERE id = ?');
    $stmt->execute([$editId]);
    $editRow = $stmt->fetch() ?: null;
}

$rows = $pdo->query("SELECT c.id, c.nama, c.created_at, COUNT(p.id) product_count FROM categories c LEFT JOIN products p ON p.category_id = c.id GROUP BY c.id, c.nama, c.created_at ORDER BY c.nama ASC")->fetchAll();
$csrf = adminCsrfToken();
?>
<div class="breadcrumb">Dashboard / Master Data / Kategori</div>
<div class="page-heading">
    <div><strong>Kelola Kategori</strong><p>Kelompokkan produk parfum (Pria, Wanita, Unisex, Body Mist, Travel Size, Gift Set).</p></div>
    <div class="heading-actions"><a class="btn btn-ghost" href="produk.php" data-nav>Lihat Produk</a><a class="btn btn-primary" href="kategori.php" data-nav><?=adminIcon('plus')?>Kategori Baru</a></div>
</div>

<div class="dashboard-row two">
    <section class="panel form-panel">
        <div class="panel-head"><div class="panel-title-wrap"><span class="panel-title-icon"><?=adminIcon($editRow ? 'edit' : 'plus')?></span><div><div class="panel-title"><?=$editRow ? 'Edit Kategori' : 'Tambah Kategori'?></div><div class="panel-sub">Gunakan nama yang mudah dikenali saat menambahkan produk.</div></div></div></div>
        <form method="post">
            <input type="hidden" name="csrf" value="<?=e($csrf)?>"><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?=(int)($editRow['id'] ?? 0)?>">
            <div class="form-group"><label class="form-label" for="nama">Nama kategori</label><input class="form-input" id="nama" name="nama" maxlength="100" required value="<?=e($editRow['nama'] ?? '')?>" placeholder="Contoh: Parfum Pria" <?=$editRow ? 'autofocus' : ''?>></div>
            <div class="form-actions"><?php if ($editRow): ?><a class="btn btn-ghost" href="kategori.php" data-nav>Batal</a><?php endif; ?><button class="btn btn-primary" type="submit"><?=adminIcon('check')?><?=$editRow ? 'Simpan Perubahan' : 'Tambah Kategori'?></button></div>
        </form>
        <div class="helper-card"><strong>Kategori utama:</strong> tombol "Isi Kategori Utama" membuat 6 kategori standar Djakarta Parfum hanya bila belum ada. Brand, keluarga aroma, dan koleksi dikelola di <a class="table-link" href="taksonomi.php">halaman Brand &amp; Aroma</a>.</div>
    </section>

    <section class="panel">
        <div class="panel-head"><div class="panel-title-wrap"><span class="panel-title-icon"><?=adminIcon('category')?></span><div><div class="panel-title">Ringkasan Kategori</div><div class="panel-sub">Total kategori tersimpan</div></div></div><strong style="font:800 24px/1 'Plus Jakarta Sans',Inter,sans-serif;color:#253247"><?=count($rows)?></strong></div>
        <div style="padding:0 13px 13px;display:grid;gap:8px"><?php foreach (array_slice($rows, 0, 5) as $row): ?><div style="display:flex;align-items:center;gap:9px;padding:9px 0;border-bottom:1px solid #f0ece8"><span class="category-icon"><?=e(strtoupper(mb_substr($row['nama'], 0, 1)))?></span><div style="min-width:0;flex:1"><strong style="display:block;font-size:11px;color:#344152"><?=e($row['nama'])?></strong><span class="category-count"><?=(int)$row['product_count']?> produk</span></div></div><?php endforeach; ?><?php if (!$rows): ?><div class="muted">Belum ada kategori.</div><?php endif; ?></div>
    </section>
</div>

<section class="panel data-card" style="margin-top:13px">
    <div class="panel-head"><div class="panel-title-wrap"><span class="panel-title-icon"><?=adminIcon('file-text')?></span><div><div class="panel-title">Daftar Kategori</div><div class="panel-sub">Edit atau hapus sesuai kebutuhan.</div></div></div>
        <?php if (!$rows): ?><form method="post"><input type="hidden" name="csrf" value="<?=e($csrf)?>"><input type="hidden" name="action" value="seed"><button class="btn btn-primary" type="submit">Isi Kategori Utama</button></form><?php endif; ?></div>
    <div class="table-scroll"><table class="table-modern"><thead><tr><th>Kategori</th><th>Produk</th><th>Dibuat</th><th style="text-align:right">Aksi</th></tr></thead><tbody>
    <?php if ($rows): foreach ($rows as $row): $cnt = (int)$row['product_count']; ?>
        <tr>
            <td><div class="product-cell"><span class="category-icon"><?=e(strtoupper(mb_substr($row['nama'], 0, 1)))?></span><div><strong><?=e($row['nama'])?></strong><small>Kategori produk</small></div></div></td>
            <td><a class="category-count" href="produk.php?category_id=<?=(int)$row['id']?>" data-nav><?=$cnt?> produk</a></td>
            <td><?=e(date('d M Y', strtotime($row['created_at'] ?? 'now')))?></td>
            <td><div class="row-actions">
                <a class="icon-action" href="kategori.php?edit=<?=(int)$row['id']?>" data-nav aria-label="Edit <?=e($row['nama'])?>" title="Edit"><?=adminIcon('edit')?></a>
                <form method="post" data-confirm="Hapus kategori &quot;<?=e($row['nama'])?>&quot;?<?=$cnt > 0 ? " $cnt produk di dalamnya akan tetap tersimpan tanpa kategori." : ''?>" data-confirm-title="Hapus Kategori" data-confirm-ok="Hapus" data-confirm-danger="1">
                    <input type="hidden" name="csrf" value="<?=e($csrf)?>"><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?=(int)$row['id']?>">
                    <button class="icon-action danger" type="submit" aria-label="Hapus <?=e($row['nama'])?>" title="Hapus"><?=adminIcon('trash')?></button>
                </form>
            </div></td>
        </tr>
    <?php endforeach; else: ?><tr><td colspan="4"><div class="empty-state"><strong>Belum ada kategori.</strong>Klik "Isi Kategori Utama" untuk membuat 6 kategori utama parfum.</div></td></tr><?php endif; ?>
    </tbody></table></div>
</section>
<?php require __DIR__ . '/_footer.php'; ?>
