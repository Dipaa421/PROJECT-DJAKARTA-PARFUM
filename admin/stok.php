<?php
$activePage = 'stok';
$pageTitle = 'Manajemen Stok';
require __DIR__ . '/_header.php';

$tab = ($_GET['tab'] ?? '') === 'riwayat' ? 'riwayat' : 'stok';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        adminRequirePostCsrf();
        $pid = (int)($_POST['product_id'] ?? 0);
        $vid = (int)($_POST['variant_id'] ?? 0);
        $action = (string)($_POST['action'] ?? '');
        $qty = (int)($_POST['qty'] ?? 0);
        $note = trim((string)($_POST['keterangan'] ?? ''));
        if ($action === 'minimum') {
            $min = max(0, (int)($_POST['stok_minimum'] ?? 0));
            $pdo->prepare('UPDATE products SET stok_minimum = ? WHERE id = ?')->execute([$min, $pid]);
            adminLog($pdo, 'stok', 'ubah_minimum', "produk #$pid min=$min");
            adminFlash('success', 'Batas stok minimum disimpan.');
        } else {
            if ($pid <= 0) throw new RuntimeException('Pilih produk.');
            $pdo->beginTransaction();
            if ($vid > 0) { // stok per varian (ml untuk refill, pcs untuk botol)
                $own = $pdo->prepare('SELECT stok, stock_unit FROM product_variants WHERE id = ? AND product_id = ? FOR UPDATE'); $own->execute([$vid, $pid]);
                $cur = $own->fetch(); if (!$cur) throw new RuntimeException('Varian tidak ditemukan.');
                if ($action === 'tambah') { if ($qty <= 0) throw new RuntimeException('Jumlah harus lebih dari 0.'); [$b, $a] = dpVariantStockMove($pdo, $vid, $qty, 'masuk', 'manual', null, $note ?: 'Stok masuk'); }
                elseif ($action === 'kurangi') { if ($qty <= 0) throw new RuntimeException('Jumlah harus lebih dari 0.'); if ($note === '') throw new RuntimeException('Alasan pengurangan wajib diisi.'); [$b, $a] = dpVariantStockMove($pdo, $vid, -$qty, 'keluar', 'manual', null, $note); }
                elseif ($action === 'set') {
                    $target = (int)($_POST['stok_baru'] ?? -1);
                    if ($target < 0) throw new RuntimeException('Stok baru tidak valid.');
                    if ($note === '') throw new RuntimeException('Alasan penyesuaian wajib diisi.');
                    if ($target === (int)$cur['stok']) throw new RuntimeException('Stok baru sama dengan stok saat ini.');
                    [$b, $a] = dpVariantStockMove($pdo, $vid, $target - (int)$cur['stok'], 'penyesuaian', 'manual', null, $note);
                } else throw new RuntimeException('Aksi tidak dikenali.');
                $unit = $cur['stock_unit'];
            } else {
                if ($action === 'tambah') { if ($qty <= 0) throw new RuntimeException('Jumlah harus lebih dari 0.'); [$b, $a] = erpStockMove($pdo, $pid, $qty, 'masuk', 'manual', null, $note ?: 'Stok masuk'); }
                elseif ($action === 'kurangi') { if ($qty <= 0) throw new RuntimeException('Jumlah harus lebih dari 0.'); if ($note === '') throw new RuntimeException('Alasan pengurangan wajib diisi.'); [$b, $a] = erpStockMove($pdo, $pid, -$qty, 'keluar', 'manual', null, $note); }
                elseif ($action === 'set') {
                    $target = (int)($_POST['stok_baru'] ?? -1);
                    if ($target < 0) throw new RuntimeException('Stok baru tidak valid.');
                    if ($note === '') throw new RuntimeException('Alasan penyesuaian wajib diisi.');
                    $cur = $pdo->prepare('SELECT stok FROM products WHERE id = ? FOR UPDATE'); $cur->execute([$pid]);
                    $c = $cur->fetchColumn(); if ($c === false) throw new RuntimeException('Produk tidak ditemukan.');
                    if ($target === (int)$c) throw new RuntimeException('Stok baru sama dengan stok saat ini.');
                    [$b, $a] = erpStockMove($pdo, $pid, $target - (int)$c, 'penyesuaian', 'manual', null, $note);
                } else throw new RuntimeException('Aksi tidak dikenali.');
                $unit = 'pcs';
            }
            $pdo->commit();
            try { shopStockAvailabilityNotify($pdo, $pid, (int)$b, (int)$a); } catch (Throwable $e) {}
            adminLog($pdo, 'stok', $action, "produk #$pid" . ($vid ? " varian #$vid" : '') . ": $b -> $a $unit. $note");
            adminFlash('success', "Stok diperbarui: $b → $a $unit.");
        }
    } catch (Throwable $ex) { if ($pdo->inTransaction()) $pdo->rollBack(); adminFlash('error', $ex->getMessage()); }
    adminRedirect('stok.php?tab=' . $tab);
}

$q = trim((string)($_GET['q'] ?? '')); $f = $_GET['f'] ?? '';
$csrf = adminCsrfToken();
$prods = $pdo->query('SELECT p.id, p.nama, p.stok, p.stok_minimum, c.nama kategori FROM products p LEFT JOIN categories c ON c.id = p.category_id WHERE p.deleted_at IS NULL ORDER BY p.nama')->fetchAll();
$lines = []; $habis = $menipis = 0;
foreach ($prods as $p) {
    $vs = dpVariants($pdo, (int)$p['id'], false);
    if ($vs) foreach ($vs as $v) $lines[] = ['p' => $p, 'v' => $v, 'units' => dpSellableUnits($v), 'raw' => (int)$v['stok'], 'unit' => $v['stock_unit'], 'aktif' => (int)$v['is_active']];
    else $lines[] = ['p' => $p, 'v' => null, 'units' => (int)$p['stok'], 'raw' => (int)$p['stok'], 'unit' => 'pcs', 'aktif' => 1];
}
foreach ($lines as $l) { if (!$l['aktif']) continue; if ($l['units'] <= 0) $habis++; elseif ($l['units'] <= (int)$l['p']['stok_minimum']) $menipis++; }
$rows = array_values(array_filter($lines, function ($l) use ($q, $f) {
    if ($q !== '' && stripos($l['p']['nama'] . ' ' . ($l['v']['sku'] ?? ''), $q) === false) return false;
    if ($f === 'habis') return $l['units'] <= 0;
    if ($f === 'menipis') return $l['units'] > 0 && $l['units'] <= (int)$l['p']['stok_minimum'];
    return true;
}));
?>
<div class="breadcrumb">Dashboard / Master Data / Stok</div>
<div class="page-heading"><div><strong>Manajemen Stok</strong><p>Stok dikelola per varian/SKU (refill dalam ml, botol dalam pcs). Setiap perubahan tercatat; stok berkurang saat checkout dan kembali tepat sekali saat pesanan dibatalkan.</p></div></div>
<section class="kpi-grid">
<?=adminKpi('Total SKU/Baris', (string)count($lines), 'box', 'brown', 'Varian + produk tanpa varian')?>
<?=adminKpi('Stok Menipis', (string)$menipis, 'alert', 'orange', 'Unit jual ≤ batas minimum')?>
<?=adminKpi('Stok Habis', (string)$habis, 'alert', 'red', 'Tidak dapat dipesan')?>
</section>
<div class="chips" style="margin:12px 0"><a class="chip-link <?=$tab==='stok'?'active':''?>" href="stok.php" data-nav>Daftar Stok</a><a class="chip-link <?=$tab==='riwayat'?'active':''?>" href="stok.php?tab=riwayat" data-nav>Riwayat Pergerakan</a></div>

<?php if ($tab === 'stok'): ?>
<section class="panel data-card">
<form class="filter-bar" method="get" style="padding:12px"><input class="filter-input" type="search" name="q" value="<?=e($q)?>" placeholder="Cari produk atau SKU..."><select class="filter-select" name="f"><option value="">Semua</option><option value="menipis" <?=$f==='menipis'?'selected':''?>>Menipis</option><option value="habis" <?=$f==='habis'?'selected':''?>>Habis</option></select><button class="btn btn-primary btn-sm" type="submit">Terapkan</button></form>
<div class="table-scroll"><table class="table-modern"><thead><tr><th>Produk / Varian</th><th>SKU</th><th>Stok</th><th>Min. (unit jual)</th><th>Penyesuaian</th></tr></thead><tbody>
<?php foreach ($rows as $l): $p = $l['p']; $v = $l['v']; $s = $l['units']; $cls = $s <= 0 ? 'cancelled' : ($s <= (int)$p['stok_minimum'] ? 'warn' : 'completed'); ?>
<tr><td><strong><?=e($p['nama'])?></strong><?php if ($v): ?><br><small><?=e(dpVariantLabel($v))?><?= $l['aktif'] ? '' : ' · nonaktif' ?></small><?php endif; ?></td>
<td><?=e($v['sku'] ?? '—')?></td>
<td><span class="status <?=$cls?>"><?= $l['raw'] ?> <?= e($l['unit']) ?><?= $l['unit']==='ml' ? ' (' . $s . ' unit)' : '' ?><?=$s<=0?' · Habis':($cls==='warn'?' · Menipis':'')?></span></td>
<td><form method="post" style="display:flex;gap:6px"><input type="hidden" name="csrf" value="<?=e($csrf)?>"><input type="hidden" name="action" value="minimum"><input type="hidden" name="product_id" value="<?=(int)$p['id']?>"><input class="form-input" style="width:70px" type="number" min="0" name="stok_minimum" value="<?=(int)$p['stok_minimum']?>"><button class="btn btn-ghost btn-sm" type="submit">Simpan</button></form></td>
<td><form method="post" style="display:flex;gap:6px;flex-wrap:wrap"><input type="hidden" name="csrf" value="<?=e($csrf)?>"><input type="hidden" name="product_id" value="<?=(int)$p['id']?>"><input type="hidden" name="variant_id" value="<?=(int)($v['id'] ?? 0)?>">
<select class="form-select" name="action" style="width:130px"><option value="tambah">Stok masuk (+)</option><option value="kurangi">Stok keluar (−)</option><option value="set">Set stok = </option></select>
<input class="form-input" style="width:90px" type="number" name="qty" min="0" placeholder="<?=e($l['unit'])?>"><input class="form-input" style="width:170px" name="keterangan" placeholder="Keterangan / alasan" maxlength="255">
<input type="hidden" name="stok_baru" value=""><button class="btn btn-primary btn-sm" type="submit" onclick="var f=this.form;if(f.action.value==='set'){f.stok_baru.value=f.qty.value;}">Terapkan</button></form></td></tr>
<?php endforeach; if (!$rows): ?><tr><td colspan="5"><div class="empty-state"><strong>Tidak ada data stok.</strong></div></td></tr><?php endif; ?>
</tbody></table></div></section>
<?php else:
    $mv = $pdo->query('SELECT m.*, p.nama, a.username, v.sku, v.label FROM stock_movements m LEFT JOIN products p ON p.id = m.product_id LEFT JOIN admin a ON a.id = m.admin_id LEFT JOIN product_variants v ON v.id = m.variant_id ORDER BY m.id DESC LIMIT 300')->fetchAll(); ?>
<section class="panel data-card"><div class="table-scroll"><table class="table-modern"><thead><tr><th>Waktu</th><th>Produk / SKU</th><th>Jenis</th><th>Perubahan</th><th>Sebelum → Sesudah</th><th>Referensi</th><th>Oleh / Keterangan</th></tr></thead><tbody>
<?php foreach ($mv as $m): ?><tr><td><?=e(date('d M Y H:i', strtotime($m['created_at'])))?></td><td><?=e($m['nama'] ?? '#'.$m['product_id'])?><?= $m['sku'] ? '<br><small>' . e($m['sku']) . '</small>' : '' ?></td><td><span class="tag-pill"><?=e($m['tipe'])?></span></td>
<td><strong style="color:<?=$m['qty']>=0?'#1f6b36':'#a33'?>"><?=($m['qty']>0?'+':'').(int)$m['qty']?> <?=e($m['satuan'] ?? 'pcs')?></strong></td><td><?=(int)$m['stok_sebelum']?> → <?=(int)$m['stok_sesudah']?></td><td><?=e(trim(($m['ref_type'] ?? '') . ' ' . ($m['ref_id'] ?? '')))?></td><td><?=e(($m['username'] ?? 'sistem') . ($m['keterangan'] ? ' — ' . $m['keterangan'] : ''))?></td></tr>
<?php endforeach; if (!$mv): ?><tr><td colspan="7"><div class="empty-state"><strong>Belum ada pergerakan stok.</strong></div></td></tr><?php endif; ?>
</tbody></table></div></section>
<?php endif; ?>
<?php require __DIR__ . '/_footer.php'; ?>
