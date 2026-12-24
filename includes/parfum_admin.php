<?php
/**
 * Admin Djakarta Parfum: validasi & penyimpanan atribut parfum, varian/SKU, relasi aroma/koleksi/audience, galeri.
 * Dipanggil dari admin/produk_form.php. Harga & stok produk (products.harga/stok) diturunkan dari varian aktif.
 */
require_once __DIR__ . '/parfum.php';

/** @return array{0:array,1:array} [rows, errors] dari array POST v_*[] */
function dpAdminParseVariants(PDO $pdo, array $post, int $productId): array
{
    $rows = []; $errors = []; $seenSku = []; $seenCombo = [];
    $n = count((array)($post['v_sku'] ?? []));
    for ($i = 0; $i < $n; $i++) {
        $g = fn($k) => trim((string)($post[$k][$i] ?? ''));
        $sku = strtoupper($g('v_sku')); $vol = $g('v_volume'); $solv = $g('v_solvent'); $tier = $g('v_tier');
        $harga = $g('v_harga'); $stok = $g('v_stok'); $unit = $g('v_unit') === 'ml' ? 'ml' : 'pcs';
        $id = (int)($post['v_id'][$i] ?? 0);
        $remove = !empty($post['v_hapus'][$i]);
        if ($sku === '' && $vol === '' && $harga === '' && $stok === '' && $id === 0) continue; // baris kosong
        $line = 'Varian #' . ($i + 1) . ': ';
        if (!preg_match('/^[A-Z0-9][A-Z0-9_\-]{1,39}$/', $sku)) { $errors[] = $line . 'SKU wajib 2–40 karakter (huruf besar, angka, - atau _).'; continue; }
        if (isset($seenSku[$sku])) { $errors[] = $line . "SKU $sku dipakai dua kali."; continue; }
        $seenSku[$sku] = true;
        $dupe = $pdo->prepare('SELECT id FROM product_variants WHERE sku = ? AND id <> ?'); $dupe->execute([$sku, $id]);
        if ($dupe->fetch()) { $errors[] = $line . "SKU $sku sudah dipakai produk/varian lain."; continue; }
        if ($vol !== '' && (!ctype_digit($vol) || (int)$vol < 1 || (int)$vol > 5000)) { $errors[] = $line . 'Ukuran (ml) harus angka 1–5000.'; continue; }
        if ($solv !== '' && !isset(DP_SOLVENTS[$solv])) { $errors[] = $line . 'Jenis pelarut tidak valid.'; continue; }
        $conc = trim((string)($post['v_conc'][$i] ?? ''));
        if ($conc !== '' && !in_array($conc, ['EDC', 'EDT', 'EDP', 'Attar'], true)) { $errors[] = $line . 'Jenis parfum tidak valid.'; continue; }
        if (mb_strlen($tier) > 24) { $errors[] = $line . 'Tingkat konsentrat maksimal 24 karakter.'; continue; }
        if ($harga === '' || !is_numeric($harga) || (float)$harga <= 0 || (float)$harga > 99999999) { $errors[] = $line . 'Harga harus angka lebih dari 0 (maks. Rp99.999.999).'; continue; }
        if ($stok === '' || !ctype_digit($stok) || (int)$stok > 100000000) { $errors[] = $line . 'Stok harus bilangan bulat ≥ 0.'; continue; }
        if ($unit === 'ml' && $vol === '') { $errors[] = $line . 'Stok satuan ml memerlukan ukuran (ml) varian.'; continue; }
        $combo = "$vol|$conc|$solv|$tier";
        if (!$remove && isset($seenCombo[$combo])) { $errors[] = $line . 'Kombinasi ukuran/pelarut/konsentrat sama dengan varian lain.'; continue; }
        if (!$remove) $seenCombo[$combo] = true;
        $rows[] = ['id' => $id, 'sku' => $sku, 'volume' => $vol === '' ? null : (int)$vol, 'solvent' => $solv === '' ? null : $solv, 'tier' => $tier === '' ? null : $tier, 'conc' => $conc === '' ? null : $conc,
                   'harga' => (float)$harga, 'stok' => (int)$stok, 'unit' => $unit, 'aktif' => !empty($post['v_aktif'][$i]) && !$remove ? 1 : 0, 'hapus' => $remove, 'urut' => $i + 1];
    }
    return [$rows, $errors];
}

/** Turunan harga mulai & stok total (unit jual) dari baris varian aktif — dipakai sebelum validasi produk. */
function dpAdminDerive(array $rows): array
{
    $min = null; $units = 0;
    foreach ($rows as $r) {
        if (!$r['aktif']) continue;
        if ($min === null || $r['harga'] < $min) $min = $r['harga'];
        $units += $r['unit'] === 'ml' ? intdiv($r['stok'], max(1, (int)$r['volume'])) : $r['stok'];
    }
    return [$min ?? 0.0, $units];
}

function dpAdminSaveMeta(PDO $pdo, int $pid, array $post, array $rows, array $files): void
{
    $fmt = ($post['format_jual'] ?? '') === 'refill' ? 'refill' : 'botol';
    $brand = (int)($post['brand_id'] ?? 0);
    if ($brand > 0) { $c = $pdo->prepare('SELECT 1 FROM brands WHERE id = ?'); $c->execute([$brand]); if (!$c->fetchColumn()) $brand = 0; }
    $conc = (string)($post['concentration'] ?? ''); if (!in_array($conc, DP_CONCENTRATIONS, true)) $conc = '';
    $notes = mb_substr(trim((string)($post['notes_aroma'] ?? '')), 0, 2000);
    $internal = mb_substr(trim((string)($post['catatan_internal'] ?? '')), 0, 2000);
    $pdo->prepare('UPDATE products SET brand_id=?, format_jual=?, concentration=?, notes_aroma=?, tester_tersedia=?, is_best_seller=?, is_new_arrival=?, is_recommended=?, catatan_internal=? WHERE id=?')
        ->execute([$brand ?: null, $fmt, $conc !== '' ? $conc : null, $notes !== '' ? $notes : null, !empty($post['tester_tersedia']) ? 1 : 0,
                   !empty($post['is_best_seller']) ? 1 : 0, !empty($post['is_new_arrival']) ? 1 : 0, !empty($post['is_recommended']) ? 1 : 0, $internal !== '' ? $internal : null, $pid]);

    // Relasi: replace aman (hanya nilai yang valid).
    $pdo->prepare('DELETE FROM product_audiences WHERE product_id = ?')->execute([$pid]);
    foreach ((array)($post['audience'] ?? []) as $a) if (isset(DP_AUDIENCES[$a])) $pdo->prepare('INSERT IGNORE INTO product_audiences (product_id, audience) VALUES (?,?)')->execute([$pid, $a]);
    foreach (['scent' => ['product_scents', 'scent_id', 'scent_families'], 'koleksi' => ['product_collections', 'collection_id', 'collections']] as $key => [$tbl, $col, $master]) {
        $pdo->prepare("DELETE FROM $tbl WHERE product_id = ?")->execute([$pid]);
        foreach (array_unique(array_map('intval', (array)($post[$key] ?? []))) as $sid) {
            if ($sid > 0) $pdo->prepare("INSERT INTO $tbl (product_id, $col) SELECT ?, id FROM $master WHERE id = ?")->execute([$pid, $sid]);
        }
    }

    // Varian: update/insert; yang dihapus -> hapus bila belum pernah dipesan, kalau sudah pernah dipesan hanya dinonaktifkan.
    $sent = [];
    foreach ($rows as $r) {
        $vid = $r['id'];
        if ($vid > 0) {
            $own = $pdo->prepare('SELECT stok FROM product_variants WHERE id = ? AND product_id = ?'); $own->execute([$vid, $pid]); $cur = $own->fetch();
            if (!$cur) continue;
            $sent[] = $vid;
            if ($r['hapus']) {
                $used = $pdo->prepare('SELECT COUNT(*) FROM order_items WHERE id_variant = ?'); $used->execute([$vid]);
                if ((int)$used->fetchColumn() > 0) $pdo->prepare('UPDATE product_variants SET is_active = 0 WHERE id = ?')->execute([$vid]);
                else $pdo->prepare('DELETE FROM product_variants WHERE id = ?')->execute([$vid]);
                continue;
            }
            $pdo->prepare('UPDATE product_variants SET sku=?, label=?, volume_ml=?, solvent_type=?, concentration_tier=?, concentration=?, harga=?, stock_unit=?, is_active=?, urutan=? WHERE id=?')
                ->execute([$r['sku'], $r['volume'] ? $r['volume'] . ' ml' : 'Paket', $r['volume'], $r['solvent'], $r['tier'], $r['conc'], $r['harga'], $r['unit'], $r['aktif'], $r['urut'], $vid]);
            if ((int)$cur['stok'] !== $r['stok']) dpVariantStockMove($pdo, $vid, $r['stok'] - (int)$cur['stok'], 'penyesuaian', 'produk', $pid, 'Diubah lewat form produk');
        } elseif (!$r['hapus']) {
            $pdo->prepare('INSERT INTO product_variants (product_id, sku, label, volume_ml, solvent_type, concentration_tier, concentration, harga, stok, stock_unit, is_active, urutan) VALUES (?,?,?,?,?,?,?,?,0,?,?,?)')
                ->execute([$pid, $r['sku'], $r['volume'] ? $r['volume'] . ' ml' : 'Paket', $r['volume'], $r['solvent'], $r['tier'], $r['conc'], $r['harga'], $r['unit'], $r['aktif'], $r['urut']]);
            $nid = (int)$pdo->lastInsertId();
            if ($r['stok'] > 0) dpVariantStockMove($pdo, $nid, $r['stok'], 'saldo_awal', 'produk', $pid, 'Stok awal varian');
        }
    }
    dpSyncProduct($pdo, $pid);

    // Galeri tambahan.
    foreach ((array)($post['hapus_galeri'] ?? []) as $gid) {
        $q = $pdo->prepare('SELECT image_path FROM product_images WHERE id = ? AND product_id = ?'); $q->execute([(int)$gid, $pid]);
        if ($f = $q->fetchColumn()) { $pdo->prepare('DELETE FROM product_images WHERE id = ?')->execute([(int)$gid]); if (function_exists('adminDeleteImageIfUnused')) adminDeleteImageIfUnused($pdo, (string)$f, $pid); }
    }
    if (!empty($files['galeri']['name']) && is_array($files['galeri']['name'])) {
        $cnt = (int)$pdo->query('SELECT COUNT(*) FROM product_images WHERE product_id = ' . $pid)->fetchColumn();
        foreach ($files['galeri']['name'] as $i => $nm) {
            if (($files['galeri']['error'][$i] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE || $cnt >= 8) continue;
            $one = ['name' => $nm, 'type' => $files['galeri']['type'][$i], 'tmp_name' => $files['galeri']['tmp_name'][$i], 'error' => $files['galeri']['error'][$i], 'size' => $files['galeri']['size'][$i]];
            $saved = adminSaveUploadedImage($one);
            $pdo->prepare('INSERT INTO product_images (product_id, image_path, alt_text, urutan) VALUES (?,?,?,?)')->execute([$pid, $saved, mb_substr((string)($post['nama'] ?? ''), 0, 150), ++$cnt]);
        }
    }
}

/** Blok HTML form: atribut parfum + editor varian. $p = baris produk (atau []), $variants = baris DB. */
function dpAdminRenderFields(PDO $pdo, array $p, array $variants, array $post): string
{
    $val = fn($k, $d = '') => $post ? (string)($post[$k] ?? $d) : (string)($p[$k] ?? $d);
    $chk = fn($k) => ($post ? !empty($post[$k]) : !empty($p[$k])) ? 'checked' : '';
    $id = (int)($p['id'] ?? 0);
    $selAud = $post ? (array)($post['audience'] ?? []) : ($id ? $pdo->query("SELECT audience FROM product_audiences WHERE product_id = $id")->fetchAll(PDO::FETCH_COLUMN) : []);
    $selSc = $post ? array_map('intval', (array)($post['scent'] ?? [])) : ($id ? array_map('intval', $pdo->query("SELECT scent_id FROM product_scents WHERE product_id = $id")->fetchAll(PDO::FETCH_COLUMN)) : []);
    $selCo = $post ? array_map('intval', (array)($post['koleksi'] ?? [])) : ($id ? array_map('intval', $pdo->query("SELECT collection_id FROM product_collections WHERE product_id = $id")->fetchAll(PDO::FETCH_COLUMN)) : []);
    $gallery = $id ? $pdo->query("SELECT * FROM product_images WHERE product_id = $id ORDER BY urutan, id")->fetchAll() : [];
    if ($post && isset($post['v_sku'])) {
        $variants = [];
        foreach ($post['v_sku'] as $i => $sku) $variants[] = ['id' => (int)($post['v_id'][$i] ?? 0), 'sku' => $sku, 'volume_ml' => $post['v_volume'][$i] ?? '', 'solvent_type' => $post['v_solvent'][$i] ?? '', 'concentration_tier' => $post['v_tier'][$i] ?? '', 'concentration' => $post['v_conc'][$i] ?? '', 'harga' => $post['v_harga'][$i] ?? '', 'stok' => $post['v_stok'][$i] ?? '', 'stock_unit' => $post['v_unit'][$i] ?? 'pcs', 'is_active' => !empty($post['v_aktif'][$i]) ? 1 : 0];
    }
    $o = fn($v, $cur, $t) => '<option value="' . e($v) . '"' . ((string)$v === (string)$cur ? ' selected' : '') . '>' . e($t) . '</option>';
    ob_start(); ?>
<section class="panel form-panel" id="parfumBox">
  <div class="panel-head"><div class="panel-title-wrap"><div><div class="panel-title">Atribut Parfum</div><div class="panel-sub">Brand, format, audience, aroma, dan label tampilan.</div></div></div></div>
  <div class="form-group-grid">
    <div class="form-group"><label class="form-label" for="brand_id">Brand</label><select class="form-select" id="brand_id" name="brand_id"><option value="0">— Pilih brand —</option>
      <?php foreach (dpBrands($pdo, false) as $b) echo $o($b['id'], $val('brand_id'), $b['nama']); ?></select><div class="form-hint"><a class="table-link" href="taksonomi.php">Kelola brand, aroma &amp; koleksi</a></div></div>
    <div class="form-group"><label class="form-label" for="format_jual">Format jual</label><select class="form-select" id="format_jual" name="format_jual">
      <?php foreach (DP_FORMATS as $k => $t) echo $o($k, $val('format_jual', 'botol'), $t); ?></select></div>
    <div class="form-group"><label class="form-label" for="concentration">Konsentrasi</label><select class="form-select" id="concentration" name="concentration"><option value="">— Tidak diisi —</option>
      <?php foreach (DP_CONCENTRATIONS as $c) echo $o($c, $val('concentration'), $c); ?></select><div class="form-hint">Isi hanya bila sudah terverifikasi.</div></div>
    <div class="form-group full"><label class="form-label">Cocok untuk (audience)</label><div style="display:flex;gap:18px;flex-wrap:wrap"><?php foreach (DP_AUDIENCES as $k => $t): ?><label><input type="checkbox" name="audience[]" value="<?= e($k) ?>" <?= in_array($k, $selAud, true) ? 'checked' : '' ?>> <?= e($t) ?></label><?php endforeach; ?></div></div>
    <div class="form-group full"><label class="form-label">Keluarga aroma</label><div style="display:flex;gap:14px;flex-wrap:wrap"><?php foreach (dpScentFamilies($pdo, false) as $s): ?><label><input type="checkbox" name="scent[]" value="<?= (int)$s['id'] ?>" <?= in_array((int)$s['id'], $selSc, true) ? 'checked' : '' ?>> <?= e($s['nama']) ?></label><?php endforeach; ?></div></div>
    <div class="form-group full"><label class="form-label">Koleksi khusus</label><div style="display:flex;gap:14px;flex-wrap:wrap"><?php foreach (dpCollections($pdo, false) as $s): ?><label><input type="checkbox" name="koleksi[]" value="<?= (int)$s['id'] ?>" <?= in_array((int)$s['id'], $selCo, true) ? 'checked' : '' ?>> <?= e($s['nama']) ?></label><?php endforeach; ?></div></div>
    <div class="form-group full"><label class="form-label" for="notes_aroma">Catatan aroma (top/middle/base)</label><textarea class="form-textarea" id="notes_aroma" name="notes_aroma" maxlength="2000" placeholder="Isi hanya data yang terverifikasi."><?= e($val('notes_aroma')) ?></textarea></div>
    <div class="form-group full" style="display:flex;gap:22px;flex-wrap:wrap">
      <label><input type="checkbox" name="tester_tersedia" value="1" <?= $chk('tester_tersedia') ?>> Tester tersedia di toko</label>
      <label><input type="checkbox" name="is_best_seller" value="1" <?= $chk('is_best_seller') ?>> Best Seller</label>
      <label><input type="checkbox" name="is_new_arrival" value="1" <?= $chk('is_new_arrival') ?>> New Arrival</label>
      <label><input type="checkbox" name="is_recommended" value="1" <?= $chk('is_recommended') ?>> Rekomendasi</label></div>
    <div class="form-group full"><label class="form-label" for="catatan_internal">Catatan internal (tidak tampil ke pelanggan)</label><textarea class="form-textarea" id="catatan_internal" name="catatan_internal" maxlength="2000"><?= e($val('catatan_internal')) ?></textarea></div>
    <div class="form-group full"><label class="form-label">Galeri tambahan (maks. 8 foto)</label>
      <?php if ($gallery): ?><div style="display:flex;gap:10px;flex-wrap:wrap;margin-bottom:8px"><?php foreach ($gallery as $g): ?><label style="text-align:center;font-size:12px"><img src="../<?= e('uploads/products/' . $g['image_path']) ?>" alt="" style="width:70px;height:70px;object-fit:cover;border-radius:8px;display:block"><input type="checkbox" name="hapus_galeri[]" value="<?= (int)$g['id'] ?>"> hapus</label><?php endforeach; ?></div><?php endif; ?>
      <input class="form-input" type="file" name="galeri[]" accept="image/jpeg,image/png,image/webp" multiple></div>
  </div>
</section>
<section class="panel form-panel" id="variantEditor">
  <div class="panel-head"><div class="panel-title-wrap"><div><div class="panel-title">Varian &amp; SKU</div><div class="panel-sub">Harga dan stok dikelola per varian. Harga/stok produk dihitung otomatis dari varian aktif. Kosongkan semua baris untuk produk tanpa varian.</div></div></div></div>
  <?php if (!empty($GLOBALS['dpVariantErrors'])): ?><div class="form-error" role="alert"><?= e(implode(' ', $GLOBALS['dpVariantErrors'])) ?></div><?php endif; ?>
  <div style="overflow-x:auto"><table class="data-table" style="min-width:980px"><thead><tr><th>SKU</th><th>Ukuran (ml)</th><th>Jenis parfum</th><th>Pelarut</th><th>Racikan</th><th>Harga (Rp)</th><th>Stok</th><th>Satuan stok</th><th>Aktif</th><th>Hapus</th></tr></thead>
  <tbody id="vRows">
  <?php foreach (array_merge($variants, [[], []]) as $v): $isNew = empty($v['sku']) && empty($v['id']); ?>
    <tr<?= $isNew ? ' data-blank="1"' : '' ?>>
      <td><input type="hidden" name="v_id[]" value="<?= (int)($v['id'] ?? 0) ?>"><input class="form-input" name="v_sku[]" value="<?= e($v['sku'] ?? '') ?>" maxlength="40" style="min-width:140px"></td>
      <td><input class="form-input" name="v_volume[]" type="number" min="1" max="5000" value="<?= e($v['volume_ml'] ?? '') ?>" style="width:90px"></td>
      <td><select class="form-select" name="v_conc[]"><option value="">—</option><?php foreach (['EDC', 'EDT', 'EDP', 'Attar'] as $cc) echo $o($cc, $v['concentration'] ?? '', $cc); ?></select></td>
      <td><select class="form-select" name="v_solvent[]"><option value="">—</option><?php foreach (DP_SOLVENTS as $k => $t) echo $o($k, $v['solvent_type'] ?? '', $t); ?></select></td>
      <td><input class="form-input" name="v_tier[]" value="<?= e($v['concentration_tier'] ?? '') ?>" maxlength="24" placeholder="mis. Regular" style="width:130px"></td>
      <td><input class="form-input" name="v_harga[]" type="number" min="1" step="any" value="<?= e(isset($v['harga']) && $v['harga'] !== '' ? (float)$v['harga'] : '') ?>" style="width:120px"></td>
      <td><input class="form-input" name="v_stok[]" type="number" min="0" step="1" value="<?= e($v['stok'] ?? '') ?>" style="width:100px"></td>
      <td><select class="form-select" name="v_unit[]"><?= $o('pcs', $v['stock_unit'] ?? 'pcs', 'pcs (botol)') . $o('ml', $v['stock_unit'] ?? 'pcs', 'ml (refill)') ?></select></td>
      <td><input type="checkbox" name="v_aktif[<?= $isNew ? 'N' : '' ?>]" value="1" <?= (!$isNew && (int)($v['is_active'] ?? 1) === 1) || $isNew ? 'checked' : '' ?> class="v-aktif"></td>
      <td><input type="checkbox" name="v_hapus[]" value="1" class="v-hapus"></td>
    </tr>
  <?php endforeach; ?></tbody></table></div>
  <button type="button" class="btn btn-secondary" id="vAdd" style="margin-top:10px">+ Tambah baris varian</button>
  <div class="form-hint">Stok refill dicatat dalam <b>ml</b> dan dikurangi sebesar ukuran × jumlah saat dipesan. Pelarut (Alcohol/Non-Alcohol) hanya tampil ke pelanggan bila diisi pada varian produk ini. Varian yang sudah pernah dipesan hanya dinonaktifkan, tidak dihapus.</div>
</section>
<script>
(function(){
  var tb=document.getElementById('vRows');
  // indeks checkbox aktif/hapus harus sejajar dengan baris: beri nilai indeks saat submit
  document.getElementById('vAdd').addEventListener('click',function(){var r=tb.rows[tb.rows.length-1].cloneNode(true);r.querySelectorAll('input:not([type=checkbox])').forEach(function(i){i.value=i.name==='v_id[]'?'0':''});tb.appendChild(r)});
  tb.closest('form').addEventListener('submit',function(){Array.prototype.forEach.call(tb.rows,function(r,i){var a=r.querySelector('.v-aktif'),h=r.querySelector('.v-hapus');a.name='v_aktif['+i+']';h.name='v_hapus['+i+']'})});
})();
</script>
<?php
    return (string)ob_get_clean();
}
