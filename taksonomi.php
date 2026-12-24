<?php
// Master Brand, Keluarga Aroma, dan Koleksi Khusus (izin: modul Kategori).
$activePage = 'kategori';
$pageTitle = 'Brand & Aroma';
require __DIR__ . '/_header.php';

$types = [
    'brand'  => ['t' => 'brands', 'label' => 'Brand', 'rel' => ['products', 'brand_id'], 'extra' => true],
    'aroma'  => ['t' => 'scent_families', 'label' => 'Keluarga Aroma', 'rel' => ['product_scents', 'scent_id'], 'extra' => false],
    'koleksi' => ['t' => 'collections', 'label' => 'Koleksi Khusus', 'rel' => ['product_collections', 'collection_id'], 'extra' => false],
];
$tab = isset($types[$_GET['tab'] ?? '']) ? $_GET['tab'] : 'brand';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $tab = isset($types[$_POST['tab'] ?? '']) ? $_POST['tab'] : 'brand';
    $T = $types[$tab];
    try {
        adminRequirePostCsrf();
        $action = $_POST['action'] ?? '';
        $id = (int)($_POST['id'] ?? 0);
        if ($action === 'save') {
            $name = trim((string)($_POST['nama'] ?? ''));
            if ($name === '' || mb_strlen($name) > 100) throw new RuntimeException('Nama wajib diisi (maks. 100 karakter).');
            $slug = dpSlug($name);
            if ($slug === '') throw new RuntimeException('Nama harus memuat huruf atau angka.');
            $dup = $pdo->prepare("SELECT id FROM {$T['t']} WHERE slug = ? AND id <> ?"); $dup->execute([$slug, $id]);
            if ($dup->fetch()) throw new RuntimeException($T['label'] . ' "' . $name . '" sudah ada.');
            $aktif = !empty($_POST['is_active']) ? 1 : 0;
            $imgCol = $tab === 'brand' ? 'banner' : ($tab === 'aroma' ? 'gambar' : null);
            $img = null;
            if ($imgCol && !empty($_FILES['gambar_file']['name']) && ($_FILES['gambar_file']['error'] ?? 4) !== UPLOAD_ERR_NO_FILE) $img = adminSaveUploadedImage($_FILES['gambar_file']);
            $urut = max(0, (int)($_POST['urutan'] ?? 0));
            if ($T['extra']) {
                $desc = mb_substr(trim((string)($_POST['deskripsi'] ?? '')), 0, 1000);
                $tag = mb_substr(trim((string)($_POST['tagline'] ?? '')), 0, 160);
                if ($id) { $pdo->prepare("UPDATE brands SET nama=?, slug=?, deskripsi=?, tagline=?, is_active=?, urutan=? WHERE id=?")->execute([$name, $slug, $desc ?: null, $tag ?: null, $aktif, $urut, $id]); if ($img) $pdo->prepare('UPDATE brands SET banner=? WHERE id=?')->execute([$img, $id]); }
                else $pdo->prepare("INSERT INTO brands (nama, slug, deskripsi, tagline, banner, is_active, urutan) VALUES (?,?,?,?,?,?,?)")->execute([$name, $slug, $desc ?: null, $tag ?: null, $img, $aktif, $urut]);
            } else {
                if ($id) $pdo->prepare("UPDATE {$T['t']} SET nama=?, slug=?, is_active=?, urutan=? WHERE id=?")->execute([$name, $slug, $aktif, $urut, $id]);
                else { $pdo->prepare("INSERT INTO {$T['t']} (nama, slug, is_active, urutan) VALUES (?,?,?,?)")->execute([$name, $slug, $aktif, $urut]); $id = (int)$pdo->lastInsertId(); }
                if ($tab === 'aroma') { $pdo->prepare('UPDATE scent_families SET deskripsi=?, karakter=? WHERE id=?')->execute([mb_substr(trim((string)($_POST['deskripsi_aroma'] ?? '')), 0, 255) ?: null, mb_substr(trim((string)($_POST['karakter'] ?? '')), 0, 160) ?: null, $id]); if ($img) $pdo->prepare('UPDATE scent_families SET gambar=? WHERE id=?')->execute([$img, $id]); }
            }
            adminLog($pdo, 'kategori', $id ? 'ubah' : 'tambah', $T['label'] . ': ' . $name);
            adminFlash('success', $T['label'] . ' berhasil disimpan.');
        } elseif ($action === 'delete') {
            [$rt, $rc] = $T['rel'];
            $used = $pdo->prepare("SELECT COUNT(*) FROM $rt WHERE $rc = ?"); $used->execute([$id]);
            if ((int)$used->fetchColumn() > 0) throw new RuntimeException('Tidak dapat dihapus: masih dipakai produk. Nonaktifkan saja.');
            $pdo->prepare("DELETE FROM {$T['t']} WHERE id = ?")->execute([$id]);
            adminLog($pdo, 'kategori', 'hapus', $T['label'] . " #$id");
            adminFlash('success', $T['label'] . ' dihapus.');
        } else throw new RuntimeException('Aksi tidak dikenali.');
    } catch (Throwable $ex) { adminFlash('error', $ex->getMessage()); }
    adminRedirect('taksonomi.php?tab=' . $tab);
}
$T = $types[$tab];
$edit = null;
if (!empty($_GET['edit'])) { $q = $pdo->prepare("SELECT * FROM {$T['t']} WHERE id = ?"); $q->execute([(int)$_GET['edit']]); $edit = $q->fetch() ?: null; }
[$rt, $rc] = $T['rel'];
$rows = $pdo->query("SELECT x.*, (SELECT COUNT(*) FROM $rt r WHERE r.$rc = x.id) AS jml FROM {$T['t']} x ORDER BY x.urutan, x.nama")->fetchAll();
$csrf = adminCsrfToken();
?>
<div class="breadcrumb">Dashboard / Master Data / Brand &amp; Aroma</div>
<div class="page-heading"><div><strong>Brand, Aroma &amp; Koleksi</strong><p>Data master untuk filter katalog dan atribut produk parfum.</p></div></div>
<div style="display:flex;gap:8px;margin-bottom:14px;flex-wrap:wrap"><?php foreach ($types as $k => $t): ?><a class="btn <?= $k === $tab ? 'btn-primary' : 'btn-ghost' ?>" href="taksonomi.php?tab=<?= $k ?>"><?= e($t['label']) ?></a><?php endforeach; ?></div>
<section class="panel form-panel"><div class="panel-head"><div class="panel-title"><?= $edit ? 'Edit' : 'Tambah' ?> <?= e($T['label']) ?></div></div>
<form method="post" class="form-group-grid" enctype="multipart/form-data"><input type="hidden" name="csrf" value="<?= e($csrf) ?>"><input type="hidden" name="tab" value="<?= e($tab) ?>"><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= (int)($edit['id'] ?? 0) ?>">
  <div class="form-group"><label class="form-label" for="nama">Nama</label><input class="form-input" id="nama" name="nama" required maxlength="100" value="<?= e($edit['nama'] ?? '') ?>"></div>
  <div class="form-group"><label class="form-label" for="urutan">Urutan</label><input class="form-input" id="urutan" name="urutan" type="number" min="0" value="<?= (int)($edit['urutan'] ?? 0) ?>"></div>
  <?php if ($T['extra']): ?><div class="form-group"><label class="form-label" for="tagline">Tagline</label><input class="form-input" id="tagline" name="tagline" maxlength="160" value="<?= e($edit['tagline'] ?? '') ?>"></div>
  <div class="form-group full"><label class="form-label" for="deskripsi">Deskripsi singkat</label><textarea class="form-textarea" id="deskripsi" name="deskripsi" maxlength="1000"><?= e($edit['deskripsi'] ?? '') ?></textarea></div><?php endif; ?>
  <?php if ($tab === 'aroma'): ?><div class="form-group"><label class="form-label" for="deskripsi_aroma">Deskripsi</label><input class="form-input" id="deskripsi_aroma" name="deskripsi_aroma" maxlength="255" value="<?= e($edit['deskripsi'] ?? '') ?>"></div>
  <div class="form-group"><label class="form-label" for="karakter">Contoh karakter</label><input class="form-input" id="karakter" name="karakter" maxlength="160" value="<?= e($edit['karakter'] ?? '') ?>"></div><?php endif; ?>
  <?php if ($tab !== 'koleksi'): ?><div class="form-group full"><label class="form-label" for="gambar_file">Gambar <?= $tab === 'brand' ? '(banner)' : '' ?></label><input class="form-input" id="gambar_file" type="file" name="gambar_file" accept="image/jpeg,image/png,image/webp"><div class="form-hint">JPG/PNG/WEBP, maks. 5 MB. Kosongkan untuk mempertahankan gambar saat ini.</div></div><?php endif; ?>
  <div class="form-group"><label><input type="checkbox" name="is_active" value="1" <?= !$edit || (int)$edit['is_active'] === 1 ? 'checked' : '' ?>> Aktif</label></div>
  <div class="form-actions"><button class="btn btn-primary" type="submit">Simpan</button><?php if ($edit): ?> <a class="btn btn-ghost" href="taksonomi.php?tab=<?= e($tab) ?>">Batal</a><?php endif; ?></div>
</form></section>
<section class="panel" style="margin-top:16px"><div style="overflow-x:auto"><table class="data-table"><thead><tr><th>Nama</th><th>Produk</th><th>Urutan</th><th>Status</th><th>Aksi</th></tr></thead><tbody>
<?php foreach ($rows as $r): ?><tr><td><?= e($r['nama']) ?></td><td><?= (int)$r['jml'] ?></td><td><?= (int)$r['urutan'] ?></td><td><?= (int)$r['is_active'] ? 'Aktif' : 'Nonaktif' ?></td>
<td><a class="table-link" href="taksonomi.php?tab=<?= e($tab) ?>&edit=<?= (int)$r['id'] ?>">Edit</a>
<form method="post" style="display:inline" onsubmit="return confirm('Hapus <?= e($r['nama']) ?>?')"><input type="hidden" name="csrf" value="<?= e($csrf) ?>"><input type="hidden" name="tab" value="<?= e($tab) ?>"><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><button class="table-link" type="submit" style="background:none;border:0;cursor:pointer;color:#B3261E">Hapus</button></form></td></tr>
<?php endforeach; if (!$rows): ?><tr><td colspan="5">Belum ada data.</td></tr><?php endif; ?></tbody></table></div></section>
<?php require __DIR__ . '/_footer.php'; ?>
