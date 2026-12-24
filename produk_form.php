<?php
require_once __DIR__ . '/../includes/variants.php';
require_once __DIR__ . '/../includes/product_labels.php';
require_once __DIR__ . '/../includes/parfum_admin.php';
$activePage = 'produk';
$pageTitle = 'Tambah Produk';
require __DIR__ . '/_header.php';

$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$existing = null;
if ($id > 0) {
    $stmt = $pdo->prepare('SELECT * FROM products WHERE id = ?');
    $stmt->execute([$id]);
    $existing = $stmt->fetch();
    if (!$existing) { adminFlash('error', 'Produk tidak ditemukan.'); adminRedirect('produk.php'); }
    $pageTitle = 'Edit Produk';
}

// Filter daftar produk yang dibawa dari produk.php (whitelist) — dipakai Batal / Simpan agar konteks daftar tidak hilang.
$backArr = []; parse_str((string)($_GET['back'] ?? $_POST['back'] ?? ''), $backArr);
$backClean = [];
foreach (['q', 'category_id', 'stok', 'promo'] as $bk) { if (isset($backArr[$bk]) && is_scalar($backArr[$bk]) && (string)$backArr[$bk] !== '') $backClean[$bk] = mb_substr((string)$backArr[$bk], 0, 100); }
$backQs  = http_build_query($backClean);
$backUrl = 'produk.php' . ($backQs !== '' ? '?' . $backQs : '');

$variantExisting = $id ? variantGroups($pdo,$id) : [];
$variantTextFor = function (string $group) use (&$variantExisting): string {
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST[variantFieldName($group)])) return (string)$_POST[variantFieldName($group)];
    return implode("\n", array_map(fn($o) => $o['option_value'] . '|' . $o['price_delta'], $variantExisting[$group] ?? []));
};
$errors = [];
$name         = $existing['nama'] ?? '';
$price        = isset($existing['harga']) ? (string)(float)$existing['harga'] : '';
$stock        = (string)($existing['stok'] ?? 0);
$categoryId   = (int)($existing['category_id'] ?? 0);
$description  = $existing['deskripsi'] ?? '';
$promoActive  = $existing ? adminPromoActive($existing) : false;
$promoPercent = $existing && $promoActive ? adminPercentText($existing['promo_persen']) : '';
$currentImage = $existing['gambar'] ?? '';
$labelReady   = false; // label "Kelompok menu" (sarapan) khusus bisnis lama: dinonaktifkan
$labelMenu    = (string)($existing['label_menu'] ?? '');
// --- Tahap 7 Final: tanggal/syarat promo, konfigurasi kelompok varian (butuh migration 20261024) ---
$promoReady   = shopColumnExists($pdo, 'products', 'promo_mulai') && shopColumnExists($pdo, 'products', 'promo_berakhir') && shopColumnExists($pdo, 'products', 'promo_syarat');
$groupCfgReady = shopHasTable($pdo, 'product_option_groups')
    && shopColumnExists($pdo, 'product_option_groups', 'option_group')
    && shopColumnExists($pdo, 'product_option_groups', 'is_required')
    && shopColumnExists($pdo, 'product_option_groups', 'is_multi');
$groupOrdReady = $groupCfgReady && shopColumnExists($pdo, 'product_option_groups', 'group_order');
$sortReady    = variantHasSortColumn($pdo);
$dtLocal = function ($v): string { if ($v === null || $v === '') return ''; $t = strtotime((string)$v); return $t ? date('Y-m-d\TH:i', $t) : ''; };
$promoFrom    = $existing ? $dtLocal($existing['promo_mulai'] ?? null) : '';
$promoTo      = $existing ? $dtLocal($existing['promo_berakhir'] ?? null) : '';
$promoTerms   = (string)($existing['promo_syarat'] ?? '');
$groupCfg     = [];
foreach (variantGroupMeta() as $gName => $_gm) $groupCfg[$gName] = variantEffectiveMeta($pdo, $id, $gName);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name         = trim((string)($_POST['nama'] ?? ''));
    $price        = trim((string)($_POST['harga'] ?? ''));
    $stock        = trim((string)($_POST['stok'] ?? ''));
    $categoryId   = (int)($_POST['category_id'] ?? 0);
    $description  = trim((string)($_POST['deskripsi'] ?? ''));
    $promoActive  = !empty($_POST['promo_aktif']);
    $promoPercent = trim((string)($_POST['promo_persen'] ?? ''));
    $labelMenu    = (($_POST['label_menu'] ?? '') === 'sarapan') ? 'sarapan' : ''; // hanya 'sarapan' atau otomatis/biasa
    $promoFrom    = trim((string)($_POST['promo_mulai'] ?? ''));
    $promoTo      = trim((string)($_POST['promo_berakhir'] ?? ''));
    $promoTerms   = trim((string)($_POST['promo_syarat'] ?? ''));
    $groupCfg     = variantParseGroupConfig($_POST);
    // Varian/SKU parfum: bila ada baris varian, harga mulai & stok total diturunkan dari varian aktif.
    [$vRows, $vErr] = dpAdminParseVariants($pdo, $_POST, $id);
    $GLOBALS['dpVariantErrors'] = $vErr;
    if ($vRows && !$vErr) {
        [$dMin, $dUnits] = dpAdminDerive($vRows);
        if ($dMin <= 0) $vErr[] = 'Aktifkan minimal satu varian.';
        else { $price = (string)$dMin; $stock = (string)$dUnits; }
    }
    $newImage = '';

    try {
        adminRequirePostCsrf();
        if (!variantTableReady($pdo)) throw new RuntimeException('Tabel varian belum tersedia. Backup database lalu impor migrations/20261021_product_variants.sql ke database aktif sebelum menyimpan produk.');
        if (!shopColumnExists($pdo, 'product_options', 'option_group')) throw new RuntimeException('Struktur tabel product_options belum lengkap (kolom option_group tidak ada). Backup database, lalu jalankan migrations/20261024_tahap7_final.sql di database aktif dan coba simpan lagi.');

        // ----- Validasi server-side -----
        if ($name === '') $errors['nama'] = 'Nama produk wajib diisi.';
        elseif (mb_strlen($name) > 150) $errors['nama'] = 'Nama produk maksimal 150 karakter.';

        if ($price === '' || !is_numeric($price)) $errors['harga'] = 'Harga harus berupa angka.';
        elseif ((float)$price <= 0) $errors['harga'] = 'Harga harus lebih dari 0.';
        elseif ((float)$price > 99999999) $errors['harga'] = 'Harga terlalu besar (maksimal Rp99.999.999).';

        if ($stock === '' || filter_var($stock, FILTER_VALIDATE_INT) === false) $errors['stok'] = 'Stok harus berupa bilangan bulat.';
        elseif ((int)$stock < 0) $errors['stok'] = 'Stok tidak boleh negatif.';
        elseif ((int)$stock > 1000000) $errors['stok'] = 'Stok terlalu besar.';

        if ($categoryId > 0) {
            $cat = $pdo->prepare('SELECT id FROM categories WHERE id = ?'); $cat->execute([$categoryId]);
            if (!$cat->fetch()) $errors['category_id'] = 'Kategori tidak valid.';
        } else { $categoryId = 0; }

        if (mb_strlen($description) > 5000) $errors['deskripsi'] = 'Deskripsi maksimal 5.000 karakter.';

        // Varian divalidasi SEBELUM produk disimpan agar tidak ada produk tersimpan setengah jadi.
        $catName = '';
        if ($categoryId > 0) { $cn = $pdo->prepare('SELECT nama FROM categories WHERE id = ?'); $cn->execute([$categoryId]); $catName = (string)($cn->fetchColumn() ?: ''); }
        [$optionRows, $variantErrors] = variantParseAdminInput($_POST, variantCategoryType($catName));
        if ($variantErrors) $errors['variants'] = implode(' ', $variantErrors);

        $percentValue = 0.0;
        if ($promoActive) {
            if ($promoPercent === '' || !is_numeric($promoPercent)) $errors['promo_persen'] = 'Persentase promo harus berupa angka.';
            elseif ((float)$promoPercent <= 0 || (float)$promoPercent > ADMIN_MAX_PROMO) $errors['promo_persen'] = 'Persentase promo harus antara 0,1% dan ' . ADMIN_MAX_PROMO . '%.';
            else $percentValue = (float)$promoPercent;
        }

        // Tanggal & syarat promo (waktu lokal toko, Asia/Jakarta). Hanya dipakai bila promo diaktifkan.
        $fromDb = null; $toDb = null; $termsDb = null;
        if ($promoActive && $promoReady) {
            foreach (['promo_mulai' => $promoFrom, 'promo_berakhir' => $promoTo] as $pk => $pv) {
                if ($pv === '') continue;
                $dt = DateTime::createFromFormat('Y-m-d\TH:i', $pv, new DateTimeZone('Asia/Jakarta'));
                $le = DateTime::getLastErrors();
                if (!$dt || ($le && ($le['warning_count'] > 0 || $le['error_count'] > 0))) { $errors[$pk] = 'Format tanggal/waktu tidak valid.'; continue; }
                if ($pk === 'promo_mulai') $fromDb = $dt->format('Y-m-d H:i:00'); else $toDb = $dt->format('Y-m-d H:i:00');
            }
            if ($fromDb !== null && $toDb !== null && $toDb < $fromDb) $errors['promo_berakhir'] = 'Waktu berakhir tidak boleh lebih awal dari waktu mulai.';
            $promoTerms = trim(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $promoTerms) ?? '');
            if (mb_strlen($promoTerms) > 500) $errors['promo_syarat'] = 'Syarat penggunaan maksimal 500 karakter.';
            $termsDb = $promoTerms !== '' ? $promoTerms : null;
        }

        $hasUpload = !empty($_FILES['gambar']) && ($_FILES['gambar']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
        if (!$errors && $hasUpload) {
            try { $newImage = adminSaveUploadedImage($_FILES['gambar']); }
            catch (RuntimeException $ex) { $errors['gambar'] = $ex->getMessage(); }
        }

        if ($vErr) $errors['parfum'] = implode(' ', $vErr);
        if ($errors) throw new RuntimeException('Gagal menyimpan produk. Periksa kembali isian yang ditandai.');

        // Harga asli selalu disimpan di `harga`; promo hanya menambah harga_setelah_diskon.
        $priceValue = (float)$price;
        $promoPrice = $promoActive ? adminPromoPrice($priceValue, $percentValue) : null;
        $catValue   = $categoryId > 0 ? $categoryId : null;
        $imageValue = $newImage !== '' ? $newImage : ($currentImage !== '' ? $currentImage : null); // foto lama TIDAK dihapus jika tidak ada upload baru

        try {
            if ($id > 0) {
                $pdo->prepare('UPDATE products SET category_id=?, nama=?, harga=?, stok=?, gambar=?, deskripsi=?, promo_aktif=?, promo_persen=?, promo_harga=?' . ($promoReady ? ', promo_mulai=?, promo_berakhir=?, promo_syarat=?' : '') . ' WHERE id=?')
                    ->execute(array_merge([$catValue, $name, $priceValue, (int)$stock, $imageValue, $description, $promoActive ? 1 : 0, $promoActive ? $percentValue : 0, $promoPrice], $promoReady ? [$fromDb, $toDb, $termsDb] : [], [$id]));
                if ($newImage !== '' && $currentImage !== '') adminDeleteImageIfUnused($pdo, $currentImage, $id);
                $pdo->prepare('UPDATE products SET is_active=?, tersedia=?, stok_minimum=? WHERE id=?')->execute([isset($_POST['is_active']) ? 1 : 0, isset($_POST['tersedia']) ? 1 : 0, max(0, (int)($_POST['stok_minimum'] ?? 10)), $id]);
                if ($existing && empty($vRows) && (int)$existing['stok'] !== (int)$stock) {
                    $pdo->prepare('INSERT INTO stock_movements (product_id,tipe,qty,stok_sebelum,stok_sesudah,ref_type,keterangan,admin_id) VALUES (?,?,?,?,?,?,?,?)')
                        ->execute([$id, 'penyesuaian', (int)$stock - (int)$existing['stok'], (int)$existing['stok'], (int)$stock, 'produk', 'Diubah lewat form produk', (int)$_SESSION['admin_id']]);
                }
                if ($existing && abs((float)$existing['harga'] - (float)$priceValue) > 0.001) adminLog($pdo, 'produk', 'ubah_harga', "#$id {$existing['harga']} -> $priceValue");
                adminLog($pdo, 'produk', 'ubah', "#$id $name");
                adminFlash('success', 'Produk "' . $name . '" berhasil diperbarui.');
            } else {
                $pdo->prepare('INSERT INTO products (category_id,nama,harga,stok,gambar,deskripsi,promo_aktif,promo_persen,promo_harga' . ($promoReady ? ',promo_mulai,promo_berakhir,promo_syarat' : '') . ') VALUES (?,?,?,?,?,?,?,?,?' . ($promoReady ? ',?,?,?' : '') . ')')
                    ->execute(array_merge([$catValue, $name, $priceValue, (int)$stock, $imageValue, $description, $promoActive ? 1 : 0, $promoActive ? $percentValue : 0, $promoPrice], $promoReady ? [$fromDb, $toDb, $termsDb] : []));
                $newId = (int)$pdo->lastInsertId();
                $pdo->prepare('UPDATE products SET is_active=?, tersedia=?, stok_minimum=? WHERE id=?')->execute([isset($_POST['is_active']) ? 1 : 0, isset($_POST['tersedia']) ? 1 : 0, max(0, (int)($_POST['stok_minimum'] ?? 10)), $newId]);
                if ((int)$stock > 0 && empty($vRows)) $pdo->prepare('INSERT INTO stock_movements (product_id,tipe,qty,stok_sebelum,stok_sesudah,ref_type,keterangan,admin_id) VALUES (?,?,?,?,?,?,?,?)')->execute([$newId, 'saldo_awal', (int)$stock, 0, (int)$stock, 'produk', 'Stok awal produk baru', (int)$_SESSION['admin_id']]);
                adminLog($pdo, 'produk', 'tambah', "#$newId $name");
                adminFlash('success', 'Produk "' . $name . '" berhasil ditambahkan.');
            }
        } catch (Throwable $dbEx) {
            if ($newImage !== '') { $f = adminUploadDir() . DIRECTORY_SEPARATOR . $newImage; if (is_file($f)) @unlink($f); }
            throw new RuntimeException('Gagal menyimpan produk ke database.');
        }
        // Replace konfigurasi pilihan, tidak mengubah histori pesanan lama.
        $savedId = $id ?: (int)($newId ?? 0); // bukan lastInsertId(): log/mutasi stok sudah menimpa nilainya
        if ($labelReady) { $pdo->prepare('UPDATE products SET label_menu=? WHERE id=?')->execute([$labelMenu !== '' ? $labelMenu : null, $savedId]); }
        $pdo->beginTransaction();
        try {
            $pdo->prepare('DELETE FROM product_options WHERE product_id=?')->execute([$savedId]);
            $insertOpt=$pdo->prepare('INSERT INTO product_options(product_id,option_group,option_value,price_delta' . ($sortReady ? ',sort_order' : '') . ') VALUES(?,?,?,?' . ($sortReady ? ',?' : '') . ')');
            $orderN = []; $usedGroups = [];
            foreach($optionRows as $r) {
                $orderN[$r[0]] = ($orderN[$r[0]] ?? 0) + 1; $usedGroups[$r[0]] = true; // urutan = urutan baris yang diatur admin
                $insertOpt->execute(array_merge([$savedId],$r,$sortReady ? [$orderN[$r[0]]] : []));
            }
            if ($groupCfgReady) { // aturan wajib/banyak-pilihan + urutan kelompok tersimpan per produk, satu transaksi dengan opsi
                // Baris dengan option_group NULL berasal dari skema varian lama (id/label/value); pertahankan.
                $pdo->prepare('DELETE FROM product_option_groups WHERE product_id=? AND option_group IS NOT NULL')->execute([$savedId]);
                $ranks = variantNormalizeGroupOrder(array_keys($usedGroups), $groupCfg);
                $grpCols = ['product_id','option_group','is_required','is_multi'];
                $grpVals = ['?','?','?','?'];
                $grpBase = [];
                if (shopColumnExists($pdo, 'product_option_groups', 'group_order')) { $grpCols[]='group_order'; $grpVals[]='?'; }
                if (shopColumnExists($pdo, 'product_option_groups', 'label')) { $grpCols[]='label'; $grpVals[]='?'; }
                if (shopColumnExists($pdo, 'product_option_groups', 'input_type')) { $grpCols[]='input_type'; $grpVals[]='?'; }
                if (shopColumnExists($pdo, 'product_option_groups', 'is_active')) { $grpCols[]='is_active'; $grpVals[]='?'; }
                if (shopColumnExists($pdo, 'product_option_groups', 'sort_order')) { $grpCols[]='sort_order'; $grpVals[]='?'; }
                $insGrp = $pdo->prepare('INSERT INTO product_option_groups (' . implode(',', $grpCols) . ') VALUES (' . implode(',', $grpVals) . ')');
                foreach (array_keys($usedGroups) as $g) {
                    $vals = [$savedId, $g, !empty($groupCfg[$g]['required']) ? 1 : 0, !empty($groupCfg[$g]['multi']) ? 1 : 0];
                    if (in_array('group_order', $grpCols, true)) $vals[] = $ranks[$g];
                    if (in_array('label', $grpCols, true)) $vals[] = $g;
                    if (in_array('input_type', $grpCols, true)) $vals[] = !empty($groupCfg[$g]['multi']) ? 'multiple' : 'single';
                    if (in_array('is_active', $grpCols, true)) $vals[] = 1;
                    if (in_array('sort_order', $grpCols, true)) $vals[] = $ranks[$g] ?? 0;
                    $insGrp->execute($vals);
                }
            }
            $pdo->commit();
        } catch(Throwable $optionError) { if($pdo->inTransaction()) $pdo->rollBack(); throw $optionError; }
        dpAdminSaveMeta($pdo, $savedId, $_POST, $vRows, $_FILES);
        if ($vRows) { $existing = $existing ?: null; }
        // Notifikasi menu (tidak spam): menu baru -> semua pelanggan sekali; favorit tersedia lagi / habis -> hanya yang memfavoritkan.
        try {
            $availNow = isset($_POST['is_active']) && isset($_POST['tersedia']) && (int)$stock > 0;
            if (!$existing) {
                if ($availNow) shopMenuNewNotify($pdo, $savedId, $name);
            } else {
                $availBefore = (int)($existing['is_active'] ?? 1) === 1 && (int)($existing['tersedia'] ?? 1) === 1 && (int)$existing['stok'] > 0;
                if ($availNow && !$availBefore) shopMenuAvailabilityNotify($pdo, $savedId, $name, true);
                elseif (!$availNow && $availBefore) shopMenuAvailabilityNotify($pdo, $savedId, $name, false);
            }
        } catch (Throwable $notifEx) { error_log('Notifikasi menu: ' . $notifEx->getMessage()); }
        // Promo baru diaktifkan / persentasenya berubah -> beri tahu semua pelanggan (lonceng + popup).
        $startsNow = ($fromDb === null || $fromDb <= shopNowString()) && ($toDb === null || $toDb >= shopNowString()); // promo terjadwal/berakhir tidak disiarkan sekarang
        $promoChanged = $promoActive && $startsNow && (!$existing || !adminPromoActive($existing) || abs((float)$existing['promo_persen'] - $percentValue) > 0.0001 || abs((float)$existing['harga'] - $priceValue) > 0.0001);
        if ($promoChanged) {
            shopPromoBroadcast($pdo, $name, $percentValue, (float)$promoPrice, $priceValue);
            adminFlash('success', 'Notifikasi promo "' . $name . '" dikirim ke semua pelanggan.');
        }
        adminRedirect($backUrl);
    } catch (Throwable $ex) {
        adminFlash('error', $ex->getMessage());
        $flashItems = adminTakeFlash(); // tampilkan toast pada halaman ini juga
    }
}

$categories = $pdo->query('SELECT id,nama FROM categories ORDER BY nama')->fetchAll();
$csrf = adminCsrfToken();
$previewImage = adminProductImageUrl($currentImage);
$isEdit = $id > 0;
$err = fn(string $k) => isset($errors[$k]) ? '<div class="form-error" role="alert">' . e($errors[$k]) . '</div>' : '';
$invalid = fn(string $k) => isset($errors[$k]) ? ' aria-invalid="true" style="border-color:#d7616d"' : '';
$existingPromoOn = $existing && adminPromoActive($existing);
?>
<?php if (!empty($flashItems)): ?><div data-flash="<?=e(json_encode($flashItems, JSON_UNESCAPED_UNICODE))?>" hidden></div><?php endif; ?>
<div class="breadcrumb">Dashboard / Master Data / Produk / <?=$isEdit ? 'Edit' : 'Tambah'?></div>
<div class="page-heading"><div><strong><?=$isEdit ? 'Edit Produk' : 'Tambah Produk'?></strong><p>Upload foto, tulis deskripsi, atur harga dan stok, lalu aktifkan promo bila diperlukan.</p></div><div class="heading-actions"><a class="btn btn-ghost" href="<?=e($backUrl)?>" data-nav><?=adminIcon('arrow-left')?>Kembali ke Produk</a></div></div>

<form class="split-form" method="post" enctype="multipart/form-data" novalidate>
    <input type="hidden" name="csrf" value="<?=e($csrf)?>"><input type="hidden" name="id" value="<?=$id?>"><input type="hidden" name="back" value="<?=e($backQs)?>">
    <input type="hidden" name="MAX_FILE_SIZE" value="<?=ADMIN_MAX_UPLOAD?>">
    <section class="panel form-panel">
        <div class="panel-head"><div class="panel-title-wrap"><span class="panel-title-icon"><?=adminIcon('box')?></span><div><div class="panel-title">Informasi Produk</div><div class="panel-sub">Data utama yang tampil pada katalog.</div></div></div></div>
        <div class="form-group-grid">
            <div class="form-group full"><label class="form-label" for="nama">Nama produk</label><input class="form-input" id="nama" name="nama" maxlength="150" required value="<?=e($name)?>" placeholder="Contoh: Matcha Latte"<?=$invalid('nama')?>><?=$err('nama')?></div>
            <div class="form-group"><label class="form-label" for="category_id">Kategori</label>
                <select class="form-select" id="category_id" name="category_id"<?=$invalid('category_id')?>><option value="0">Tanpa kategori</option><?php foreach ($categories as $cat): ?><option value="<?=(int)$cat['id']?>" <?=$categoryId===(int)$cat['id']?'selected':''?>><?=e($cat['nama'])?></option><?php endforeach; ?></select>
                <?=$err('category_id')?><?php if (!$categories): ?><div class="form-hint">Belum ada kategori. <a class="table-link" href="kategori.php" data-nav>Buat kategori</a> terlebih dahulu.</div><?php endif; ?>
            </div>
            <div class="form-group"><label class="form-label" for="stok">Stok</label><input class="form-input" id="stok" name="stok" type="number" min="0" step="1" inputmode="numeric" value="<?=e($stock)?>" required<?=$invalid('stok')?>><?=$err('stok')?>
            <div class="form-group"><label class="form-label" for="stok_minimum">Batas stok minimum</label><input class="form-input" id="stok_minimum" name="stok_minimum" type="number" min="0" value="<?=e((string)($existing['stok_minimum'] ?? 10))?>"></div>
            <div class="form-group full" style="display:flex;gap:22px;flex-wrap:wrap"><label><input type="checkbox" name="is_active" <?=(!$existing || (int)($existing['is_active'] ?? 1) === 1) ? 'checked' : ''?>> Aktif (tampil di katalog)</label><label><input type="checkbox" name="tersedia" <?=(!$existing || (int)($existing['tersedia'] ?? 1) === 1) ? 'checked' : ''?>> Tersedia untuk dipesan</label></div>
                <div class="form-hint">Status otomatis: <span id="stockBadge" class="stock-badge ok">Tersedia</span> <span class="muted">(1–<?=ADMIN_LOW_STOCK?> = Menipis, 0 = Habis)</span></div></div>
            <div class="form-group"><label class="form-label" for="harga">Harga asli (Rp)</label><input class="form-input" id="harga" name="harga" type="number" min="1" step="any" inputmode="decimal" value="<?=e($price)?>" required placeholder="25000"<?=$invalid('harga')?>><?=$err('harga')?></div>
            <div class="form-group"><label class="form-label">Format foto</label><div class="form-hint">JPG / JPEG, PNG, atau WEBP · maksimal 5 MB.</div></div>
            <div class="form-group full"><label class="form-label" for="deskripsi">Deskripsi</label><textarea class="form-textarea" id="deskripsi" name="deskripsi" maxlength="5000" placeholder="Tulis bahan utama, rasa, ukuran, atau informasi lainnya..."<?=$invalid('deskripsi')?>><?=e($description)?></textarea><?=$err('deskripsi')?></div>
        </div>
        <?php $anyVariant = false; foreach (variantGroupMeta() as $vg0 => $vm0) { if (trim($variantTextFor($vg0)) !== '') { $anyVariant = true; break; } } ?>
        <div class="form-group full" id="variantBox" style="padding:15px;border:1px solid #ddd;border-radius:12px"><h3>Pilihan tambahan (opsional, mis. Kemasan Hadiah untuk Gift Set)</h3>
            <div class="vb-master"><div class="switch-label"><strong>Aktifkan varian produk</strong><span>Matikan bila produk ini tidak punya pilihan (mis. satu ukuran saja).</span></div>
                <label class="switch"><input type="checkbox" id="vbMaster" <?=$anyVariant?'checked':''?>><span class="switch-ui"></span></label></div>
            <p class="vb-hint">Opsi tambahan hanya relevan untuk <strong>Gift Set</strong> (Kemasan Hadiah, Tambahan, catatan kartu ucapan). Ukuran, pelarut, dan konsentrat diatur pada tabel <strong>Varian &amp; SKU</strong> di bawah.</p>
            <?=$err('variants')?>
            <div class="vb-groups">
            <?php
            // Render kelompok sesuai urutan tersimpan (group_order), sisanya urutan bawaan.
            $renderOrder = variantGroupMeta(); $metaIdx = array_flip(array_keys($renderOrder));
            uksort($renderOrder, function ($a, $b) use ($groupCfg, $metaIdx) { $oa = (int)($groupCfg[$a]['order'] ?? 0) ?: PHP_INT_MAX; $ob = (int)($groupCfg[$b]['order'] ?? 0) ?: PHP_INT_MAX; return [$oa, $metaIdx[$a]] <=> [$ob, $metaIdx[$b]]; });
            foreach ($renderOrder as $vg => $vm): $vf = variantFieldName($vg); $vt = $variantTextFor($vg); ?>
                <div class="variant-group vb-group" data-types="<?=e(implode(' ', $vm['types']))?>" data-has="<?=trim($vt)!==''?'1':'0'?>" data-group="<?=e($vg)?>" data-example="<?=e($vm['example'])?>" data-tag="<?=e(($groupCfg[$vg]['multi'] ?? $vm['multi'])?(($groupCfg[$vg]['required'] ?? $vm['required'])?'Pilih beberapa · wajib':'Pilih beberapa · opsional'):(($groupCfg[$vg]['required'] ?? $vm['required'])?'Pilih satu · wajib':'Pilih satu · opsional'))?>">
                    <label class="form-label vb-source-label" for="<?=e($vf)?>"><?=e($vg)?> <small class="muted">(<?=e(implode('/', $vm['types']))?>)</small></label>
                    <textarea class="form-textarea vb-source" id="<?=e($vf)?>" name="<?=e($vf)?>" rows="3" placeholder="<?=e($vm['example'])?>"><?=e($vt)?></textarea>
                    <?php $gc = $groupCfg[$vg] ?? ['required' => !empty($vm['required']), 'multi' => !empty($vm['multi'])]; ?>
                    <input type="hidden" name="vgcfg[<?=e($vg)?>][order]" value="<?= (int)($groupCfg[$vg]['order'] ?? 0) ?>" data-order>
                    <div class="vb-rules"<?= $groupCfgReady ? '' : ' hidden' ?>>
                        <input type="hidden" name="vgcfg[<?=e($vg)?>][required]" value="0"><label class="vb-rule"><input type="checkbox" name="vgcfg[<?=e($vg)?>][required]" value="1" data-rule="required" <?=$gc['required']?'checked':''?>> Wajib dipilih pelanggan</label>
                        <input type="hidden" name="vgcfg[<?=e($vg)?>][multi]" value="0"><label class="vb-rule"><input type="checkbox" name="vgcfg[<?=e($vg)?>][multi]" value="1" data-rule="multi" <?=$gc['multi']?'checked':''?>> Boleh pilih lebih dari satu</label>
                    </div>
                </div>
            <?php endforeach; ?>
            </div>
        </div>
        <div class="form-group full" style="padding:15px;border:1px solid #ddd;border-radius:12px"><h3>Label tampilan</h3>
            <p>Label Best Seller, New Arrival, dan Rekomendasi diatur lewat kotak centang pada bagian <strong>Atribut Parfum</strong> di bawah.</p>
            
        </div>
        <div class="form-actions"><a class="btn btn-ghost" href="<?=e($backUrl)?>" data-nav>Batal</a><button class="btn btn-primary" type="submit"><?=adminIcon('check')?><?=$isEdit ? 'Simpan Perubahan' : 'Tambah Produk'?></button></div>
    </section>

    <aside style="display:grid;gap:13px;align-content:start">
        <section class="panel form-panel">
            <div class="panel-head"><div class="panel-title-wrap"><span class="panel-title-icon"><?=adminIcon('image')?></span><div><div class="panel-title">Foto Produk</div><div class="panel-sub"><?=$isEdit ? 'Kosongkan jika tidak ingin mengganti foto.' : 'Pilih foto yang jelas dan menarik.'?></div></div></div></div>
            <div class="upload-box"><img class="upload-preview" id="uploadPreview" src="<?=e($previewImage)?>" alt="Preview foto produk"><input class="upload-file" id="gambar" name="gambar" type="file" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"><?=$err('gambar')?><div class="form-hint" style="margin-top:7px"><?=$isEdit ? 'Foto lama tetap dipakai kecuali kamu mengunggah foto baru.' : 'Jika dikosongkan, foto bawaan akan ditampilkan.'?></div></div>
        </section>
        <section class="panel form-panel promo-panel">
            <div class="panel-head"><div class="panel-title-wrap"><span class="panel-title-icon"><?=adminIcon('percent')?></span><div><div class="panel-title">Promo Produk</div><div class="panel-sub">Harga promo dihitung otomatis dari harga asli.</div></div></div></div>
            <div class="promo-switch"><div class="switch-label"><strong>Aktifkan promo</strong><span>Tampilkan harga coret + harga promo.</span></div><label class="switch"><input type="checkbox" name="promo_aktif" id="promoAktif" value="1" <?=$promoActive?'checked':''?>><span class="switch-ui"></span></label></div>
            <div class="form-group" style="margin-top:10px"><label class="form-label" for="promoPersen">Diskon (%)</label><input class="form-input" id="promoPersen" name="promo_persen" type="number" min="0" max="<?=ADMIN_MAX_PROMO?>" step="0.5" value="<?=e($promoPercent)?>" placeholder="mis. 10"<?=$invalid('promo_persen')?>><?=$err('promo_persen')?></div>
            <?php if ($promoReady): ?>
            <div class="form-group" style="margin-top:10px"><label class="form-label" for="promoMulai">Mulai berlaku (WIB)</label><input class="form-input" id="promoMulai" name="promo_mulai" type="datetime-local" value="<?=e($promoFrom)?>"<?=$invalid('promo_mulai')?>><?=$err('promo_mulai')?><div class="form-hint">Kosongkan = langsung berlaku.</div></div>
            <div class="form-group" style="margin-top:10px"><label class="form-label" for="promoBerakhir">Berakhir (WIB)</label><input class="form-input" id="promoBerakhir" name="promo_berakhir" type="datetime-local" value="<?=e($promoTo)?>"<?=$invalid('promo_berakhir')?>><?=$err('promo_berakhir')?><div class="form-hint">Kosongkan = tanpa batas akhir. Status aktif saja tidak cukup: promo hanya tampil di dalam rentang ini.</div></div>
            <div class="form-group" style="margin-top:10px"><label class="form-label" for="promoSyarat">Syarat penggunaan (opsional)</label><textarea class="form-textarea" id="promoSyarat" name="promo_syarat" rows="3" maxlength="500" placeholder="mis. Berlaku untuk pemesanan dine-in & take away. Tidak dapat digabung promo lain."<?=$invalid('promo_syarat')?>><?=e($promoTerms)?></textarea><?=$err('promo_syarat')?><div class="form-hint">Ditampilkan ke pelanggan di detail menu bila diisi.</div></div>
            <?php else: ?><div class="form-hint" style="margin-top:10px">Tanggal &amp; syarat promo belum aktif: jalankan <code>migrations/20261024_tahap7_final.sql</code> setelah backup database.</div><?php endif; ?>
            <div class="promo-live"><strong>Preview harga</strong><div class="promo-price-preview" id="promoPricePreview">Rp 0</div><div class="form-hint" id="promoTextPreview">Tidak ada promo.</div></div>
            <?php if ($existingPromoOn): ?><button class="btn btn-gold" type="submit" form="cancelPromoForm" style="margin-top:10px;width:100%"><?=adminIcon('tag-off')?>Batalkan Promo</button><?php endif; ?>
        </section>
    </aside>
    <?= dpAdminRenderFields($pdo, (array)$existing, $id ? dpVariants($pdo, $id, false) : [], $_SERVER['REQUEST_METHOD'] === 'POST' ? $_POST : []) ?>
</form>

<?php if ($existingPromoOn): ?>
<form id="cancelPromoForm" method="post" action="produk.php" data-confirm="Batalkan promo untuk &quot;<?=e($existing['nama'])?>&quot;? Harga kembali ke <?=e(formatRupiah($existing['harga']))?>." data-confirm-title="Batalkan Promo" data-confirm-ok="Batalkan Promo">
    <input type="hidden" name="csrf" value="<?=e($csrf)?>"><input type="hidden" name="action" value="cancel_promo"><input type="hidden" name="id" value="<?=$id?>">
</form>
<?php endif; ?>
<script>
(() => {
  const $ = (id) => document.getElementById(id);
  const file = $('gambar'), preview = $('uploadPreview'), price = $('harga'), percent = $('promoPersen'), active = $('promoAktif');
  const pPrice = $('promoPricePreview'), pText = $('promoTextPreview'), stock = $('stok'), badge = $('stockBadge');
  const LOW = <?=ADMIN_LOW_STOCK?>, MAX = <?=ADMIN_MAX_UPLOAD?>;
  const rupiah = n => 'Rp ' + new Intl.NumberFormat('id-ID', { maximumFractionDigits: 0 }).format(Math.round(n || 0));
  file?.addEventListener('change', () => {
    const f = file.files?.[0]; if (!f) return;
    if (f.size > MAX) { window.adminToast?.('error', 'Ukuran foto maksimal 5 MB.'); file.value = ''; return; }
    preview.src = URL.createObjectURL(f);
  });
  const refresh = () => {
    const normal = Number(price.value || 0), p = Math.max(0, Math.min(<?=ADMIN_MAX_PROMO?>, Number(percent.value || 0)));
    const live = active.checked && p > 0;
    pPrice.textContent = rupiah(live ? normal * (100 - p) / 100 : normal);
    pText.textContent = live ? `Harga asli ${rupiah(normal)} · diskon ${p}%` : 'Tidak ada promo.';
    const s = Number(stock.value || 0);
    badge.className = 'stock-badge ' + (s <= 0 ? 'out' : s <= LOW ? 'low' : 'ok');
    badge.textContent = s <= 0 ? 'Habis' : s <= LOW ? 'Menipis' : 'Tersedia';
  };
  [price, percent, active, stock].forEach(el => el?.addEventListener('input', refresh)); refresh();
})();
</script>
<script>
/* Pembuat varian visual: admin tidak perlu mengetik format "Nama|Harga". Hasilnya diserialkan ke textarea
   yang sama (kompatibel penuh dengan backend & data varian lama). */
(function(){
  var box=document.getElementById('variantBox'); if(!box) return;
  var master=document.getElementById('vbMaster');
  var groups=[].slice.call(box.querySelectorAll('.variant-group'));
  var state=[];
  function el(tag,cls,txt){var n=document.createElement(tag); if(cls) n.className=cls; if(txt!=null) n.textContent=txt; return n;}
  function parse(text){return String(text||'').split(/\r?\n/).filter(function(l){return l.trim()!=='';}).map(function(l){var i=l.indexOf('|');return {n:(i<0?l:l.slice(0,i)).trim(),p:(i<0?'0':l.slice(i+1)).trim()};});}
  function clean(n){return String(n).replace(/[|\r\n]+/g,' ').trim();}
  function sync(st){
    var on=master.checked && st.on;
    st.ta.value=on ? st.rows.filter(function(r){return clean(r.n)!=='';}).map(function(r){var p=String(r.p).trim(); return clean(r.n)+'|'+(p===''?'0':p);}).join('\n') : '';
    st.ta.dispatchEvent(new Event('input',{bubbles:true}));
  }
  function render(st){
    st.list.textContent='';
    st.rows.forEach(function(r,i){
      var row=el('div','vb-row');
      var n=el('input','form-input'); n.type='text'; n.maxLength=60; n.placeholder='Nama pilihan'; n.value=r.n; n.setAttribute('aria-label',st.name+' — nama pilihan '+(i+1));
      n.addEventListener('input',function(){r.n=n.value; sync(st);});
      var pw=el('div','vb-price'); var p=el('input','form-input'); p.type='number'; p.min='0'; p.max='999999'; p.step='any'; p.inputMode='decimal'; p.placeholder='0'; p.value=r.p; p.setAttribute('aria-label',st.name+' — tambahan harga '+(i+1));
      p.addEventListener('input',function(){r.p=p.value; sync(st);}); pw.appendChild(p);
      var d=el('button','vb-del','×'); d.type='button'; d.setAttribute('aria-label','Hapus pilihan '+(r.n||(i+1))); d.title='Hapus pilihan';
      d.addEventListener('click',function(){st.rows.splice(i,1); render(st); sync(st);});
      function move(dir,focusCls){var j=i+dir; if(j<0||j>=st.rows.length) return; var t=st.rows[i]; st.rows[i]=st.rows[j]; st.rows[j]=t; render(st); sync(st); var b=st.list.querySelectorAll('.vb-row')[j]; if(b){var f=b.querySelector(focusCls); if(f&&!f.disabled) f.focus();}}
      var up=el('button','vb-mv','↑'); up.type='button'; up.disabled=i===0; up.title='Naikkan urutan'; up.setAttribute('aria-label','Naikkan urutan '+(r.n||('pilihan '+(i+1))));
      up.addEventListener('click',function(){move(-1,'.vb-mv:nth-of-type(1)');});
      var dn=el('button','vb-mv','↓'); dn.type='button'; dn.disabled=i===st.rows.length-1; dn.title='Turunkan urutan'; dn.setAttribute('aria-label','Turunkan urutan '+(r.n||('pilihan '+(i+1))));
      dn.addEventListener('click',function(){move(1,'.vb-mv:nth-of-type(2)');});
      row.appendChild(n); row.appendChild(pw); row.appendChild(up); row.appendChild(dn); row.appendChild(d); st.list.appendChild(row);
    });
  }
  groups.forEach(function(g){
    var ta=g.querySelector('textarea.vb-source'), lbl=g.querySelector('.vb-source-label');
    var st={ta:ta,name:g.dataset.group,rows:parse(ta.value),on:ta.value.trim()!==''};
    state.push(st);
    ta.hidden=true; if(lbl) lbl.hidden=true;
    var head=el('div','vb-head'); var t=el('div','vb-title',st.name); t.appendChild(el('span','vb-tag',g.dataset.tag)); head.appendChild(t);
    var mv=el('div','vb-gmove'); var gu=el('button','vb-mv','↑'), gd=el('button','vb-mv','↓'); gu.type=gd.type='button';
    gu.title='Naikkan kelompok'; gd.title='Turunkan kelompok'; gu.setAttribute('aria-label','Naikkan urutan kelompok '+st.name); gd.setAttribute('aria-label','Turunkan urutan kelompok '+st.name);
    gu.addEventListener('click',function(){moveGroup(g,-1,gu);}); gd.addEventListener('click',function(){moveGroup(g,1,gd);});
    if(g.querySelector('.vb-rules') && !g.querySelector('.vb-rules').hidden){mv.appendChild(gu); mv.appendChild(gd); head.appendChild(mv);}
    var sw=el('label','switch'); var cb=document.createElement('input'); cb.type='checkbox'; cb.checked=st.on; cb.setAttribute('aria-label','Aktifkan kelompok '+st.name); sw.appendChild(cb); sw.appendChild(el('span','switch-ui')); head.appendChild(sw);
    var body=el('div','vb-body'); st.list=el('div','vb-rows'); body.appendChild(st.list);
    var act=el('div','vb-actions');
    var add=el('button','btn btn-ghost btn-sm','+ Tambah pilihan'); add.type='button';
    add.addEventListener('click',function(){st.rows.push({n:'',p:'0'}); render(st); var ins=st.list.querySelectorAll('.vb-row input[type=text]'); if(ins.length) ins[ins.length-1].focus();});
    var ex=el('button','btn btn-ghost btn-sm','Isi contoh'); ex.type='button';
    ex.addEventListener('click',function(){st.rows=parse(g.dataset.example); st.on=true; cb.checked=true; body.hidden=false; render(st); sync(st);});
    act.appendChild(add); act.appendChild(ex); body.appendChild(act);
    cb.addEventListener('change',function(){st.on=cb.checked; body.hidden=!st.on; if(st.on&&!st.rows.length) st.rows.push({n:'',p:'0'}); render(st); sync(st);});
    var rules=g.querySelector('.vb-rules'); if(rules){ body.insertBefore(rules,body.firstChild);
      var tagEl=head.querySelector('.vb-tag');
      var updTag=function(){var rq=rules.querySelector('[data-rule=required]').checked, mu=rules.querySelector('[data-rule=multi]').checked; if(tagEl) tagEl.textContent=(mu?'Pilih beberapa':'Pilih satu')+' · '+(rq?'wajib':'opsional');};
      rules.addEventListener('change',updTag); updTag(); }
    body.hidden=!st.on; g.appendChild(head); g.appendChild(body); render(st);
  });
  /* Urutan kelompok: tukar dengan kelompok terlihat terdekat; nilai urutan ditulis ulang ke input tersembunyi (server menormalkan). */
  function vis(x){return x.offsetParent!==null;}
  function writeOrder(){var cont=groups[0]&&groups[0].parentNode; if(!cont) return; Array.prototype.forEach.call(cont.querySelectorAll('.vb-group'),function(g,i){var o=g.querySelector('input[data-order]'); if(o) o.value=String(i+1);});}
  function moveGroup(g,dir,btn){var s=dir<0?g.previousElementSibling:g.nextElementSibling; while(s&&!(s.classList.contains('vb-group')&&vis(s))) s=dir<0?s.previousElementSibling:s.nextElementSibling; if(!s) return; if(dir<0) g.parentNode.insertBefore(g,s); else g.parentNode.insertBefore(s,g); writeOrder(); if(btn) btn.focus();}
  function applyMaster(){box.classList.toggle('vb-off',!master.checked); state.forEach(sync);}
  master.addEventListener('change',applyMaster); applyMaster();
})();
</script>
<script>
/* Validasi gagal: bawa pengguna ke kolom bermasalah pertama (bukan ke puncak halaman) */
(function(){var e=document.querySelector('.form-error'); if(!e) return;
  var f=e.parentElement && e.parentElement.querySelector('input,select,textarea'); var t=f||e;
  var reduce=window.matchMedia&&window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  requestAnimationFrame(function(){t.scrollIntoView({block:'center',behavior:reduce?'auto':'smooth'}); if(f&&f.type!=='hidden'&&!f.hidden){try{f.focus({preventScroll:true});}catch(_){}}});
})();
</script>
<script>
(function(){
  var sel=document.getElementById('category_id'); if(!sel) return;
  var TYPES=<?=json_encode(array_reduce($categories, function($c,$cat){ $c[(string)$cat['id']] = variantCategoryType($cat['nama']); return $c; }, []))?>;
  function apply(){
    var t=TYPES[sel.value]||'other';
    document.querySelectorAll('#variantBox .variant-group').forEach(function(g){
      var ok = t==='other' || g.dataset.types.split(' ').indexOf(t)>-1;
      var ta=g.querySelector('textarea');
      g.hidden = !ok && ta.value.trim()==='';
      g.style.opacity = ok ? '' : '.6';
      var w=g.querySelector('.vwarn'); if(!ok && ta.value.trim()!==''){ if(!w){w=document.createElement('div');w.className='form-hint vwarn';w.textContent='Kelompok ini tidak sesuai kategori terpilih. Kosongkan sebelum menyimpan.';g.appendChild(w);} } else if(w){w.remove();}
    });
  }
  sel.addEventListener('change',apply); document.querySelectorAll('#variantBox textarea').forEach(function(t){t.addEventListener('input',apply)}); apply();
})();
</script>
<?php require __DIR__ . '/_footer.php'; ?>
