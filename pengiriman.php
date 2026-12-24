<?php
$activePage = 'pengiriman';
$pageTitle = 'Manajemen Pengiriman';
require __DIR__ . '/_header.php';

$tab = in_array($_GET['tab'] ?? '', ['metode'], true) ? 'metode' : 'daftar';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        adminRequirePostCsrf();
        $action = (string)($_POST['action'] ?? '');
        if ($action === 'ship_update') {               // ubah status/kurir/resi (manual, tanpa API kurir)
            $oid = (int)($_POST['order_id'] ?? 0);
            $ship = erpEnsureShipment($pdo, $oid);
            if (!$ship) throw new RuntimeException('Pengiriman tidak ditemukan.');
            $status = (string)($_POST['status'] ?? $ship['status']);
            $kurir = mb_substr(trim((string)($_POST['kurir'] ?? '')), 0, 80); $resi = mb_substr(trim((string)($_POST['no_resi'] ?? '')), 0, 80);
            $est = mb_substr(trim((string)($_POST['estimasi'] ?? '')), 0, 80); $cat = trim((string)($_POST['catatan'] ?? ''));
            $o = $pdo->prepare('SELECT status FROM orders WHERE id_order = ?'); $o->execute([$oid]); $os = (string)$o->fetchColumn();
            if (in_array($os, ['Dibatalkan'], true)) throw new RuntimeException('Pesanan dibatalkan; pengiriman tidak dapat diubah.');
            $pdo->beginTransaction();
            $pdo->prepare('UPDATE shipments SET kurir=?, no_resi=?, estimasi=?, catatan=?, updated_at=NOW() WHERE id=?')->execute([$kurir ?: null, $resi ?: null, $est ?: null, $cat ?: null, (int)$ship['id']]);
            erpSetShipmentStatus($pdo, $oid, $status, $cat);
            $pdo->commit();
            // Status pengiriman tertentu menggerakkan status pesanan agar tetap konsisten.
            $map = ['Dikemas' => 'Diproses', 'Siap Diantar' => 'Siap Diantar', 'Siap Diambil' => 'Siap Diantar', 'Dikirim' => 'Dikirim', 'Diterima' => 'Selesai', 'Diambil' => 'Selesai'];
            if (isset($map[$status]) && $os !== $map[$status] && $os !== 'Selesai') {
                $flow = ADMIN_ORDER_FLOW; $cur = array_search($os, $flow, true); $tgt = array_search($map[$status], $flow, true);
                if ($cur !== false && $tgt !== false && $tgt > $cur) adminUpdateOrderStatus($pdo, $oid, $map[$status], false);
            }
            adminLog($pdo, 'pengiriman', 'ubah', "order #$oid status=$status resi=$resi");
            adminFlash('success', 'Pengiriman diperbarui.');
        } elseif ($action === 'method_save') {
            $id = (int)($_POST['id'] ?? 0);
            $kode = strtolower(trim((string)($_POST['kode'] ?? ''))); $label = trim((string)($_POST['label'] ?? ''));
            $tipe = ($_POST['tipe'] ?? '') === 'pickup' ? 'pickup' : 'delivery';
            $biaya = (float)($_POST['biaya'] ?? 0); $bulky = trim((string)($_POST['biaya_bulky'] ?? ''));
            if (!preg_match('/^[a-z0-9_-]{2,30}$/', $kode)) throw new RuntimeException('Kode 2–30 karakter huruf kecil/angka/strip.');
            if ($label === '' || mb_strlen($label) > 100) throw new RuntimeException('Nama metode wajib (maks 100 karakter).');
            if ($biaya < 0 || $biaya > 10000000) throw new RuntimeException('Biaya tidak valid.');
            if ($tipe === 'pickup') $biaya = 0;
            $vals = [$kode, $label, $tipe, mb_substr(trim((string)($_POST['deskripsi'] ?? '')), 0, 255), mb_substr(trim((string)($_POST['estimasi'] ?? '')), 0, 60), $biaya,
                     ($bulky !== '' && is_numeric($bulky) && $tipe === 'delivery') ? (float)$bulky : null, max(1, (int)($_POST['min_qty_bulky'] ?? 5)), isset($_POST['aktif']) ? 1 : 0, (int)($_POST['urutan'] ?? 0)];
            if ($id > 0) { $pdo->prepare('UPDATE shipping_methods SET kode=?,label=?,tipe=?,deskripsi=?,estimasi=?,biaya=?,biaya_bulky=?,min_qty_bulky=?,aktif=?,urutan=? WHERE id=?')->execute([...$vals, $id]); }
            else { $pdo->prepare('INSERT INTO shipping_methods (kode,label,tipe,deskripsi,estimasi,biaya,biaya_bulky,min_qty_bulky,aktif,urutan) VALUES (?,?,?,?,?,?,?,?,?,?)')->execute($vals); }
            adminLog($pdo, 'pengiriman', 'metode_simpan', "$kode biaya=$biaya");
            adminFlash('success', 'Metode pengiriman disimpan.');
        } elseif ($action === 'method_delete') {
            $id = (int)($_POST['id'] ?? 0);
            $k = $pdo->prepare('SELECT kode FROM shipping_methods WHERE id = ?'); $k->execute([$id]); $kode = $k->fetchColumn();
            if ($kode === false) throw new RuntimeException('Metode tidak ditemukan.');
            $used = $pdo->prepare('SELECT COUNT(*) FROM orders WHERE metode_pengiriman = ?'); $used->execute([$kode]);
            if ((int)$used->fetchColumn() > 0) throw new RuntimeException('Metode sudah dipakai pesanan; nonaktifkan saja agar riwayat tidak rusak.');
            $pdo->prepare('DELETE FROM shipping_methods WHERE id = ?')->execute([$id]);
            adminLog($pdo, 'pengiriman', 'metode_hapus', $kode);
            adminFlash('success', 'Metode dihapus.');
        } else throw new RuntimeException('Aksi tidak dikenali.');
    } catch (Throwable $ex) { if ($pdo->inTransaction()) $pdo->rollBack(); adminFlash('error', $ex->getMessage()); }
    adminRedirect('pengiriman.php?tab=' . $tab);
}
$csrf = adminCsrfToken();
?>
<div class="breadcrumb">Dashboard / Transaksi / Pengiriman</div>
<div class="page-heading"><div><strong>Manajemen Pengiriman</strong><p>Delivery dan pickup/takeaway. Pengelolaan kurir &amp; resi dilakukan manual (belum ada integrasi API kurir).</p></div></div>
<div class="chips" style="margin-bottom:12px"><a class="chip-link <?=$tab==='daftar'?'active':''?>" href="pengiriman.php" data-nav>Daftar Pengiriman</a><a class="chip-link <?=$tab==='metode'?'active':''?>" href="pengiriman.php?tab=metode" data-nav>Metode & Biaya</a></div>

<?php if ($tab === 'daftar'):
    $fs = (string)($_GET['status'] ?? ''); $ft = (string)($_GET['tipe'] ?? '');
    $sql = "SELECT s.*, o.kode_pesanan, o.nama_penerima, o.no_hp, o.alamat_pengiriman, o.label_pengiriman, o.ongkir, o.status order_status FROM shipments s JOIN orders o ON o.id_order = s.order_id WHERE 1=1"; $pr = [];
    if ($fs !== '') { $sql .= ' AND s.status = ?'; $pr[] = $fs; } if (in_array($ft, ['delivery','pickup'], true)) { $sql .= ' AND s.tipe = ?'; $pr[] = $ft; }
    $st = $pdo->prepare($sql . ' ORDER BY s.id DESC LIMIT 200'); $st->execute($pr); $rows = $st->fetchAll(); ?>
<section class="panel data-card">
<form class="filter-bar" method="get" style="padding:12px"><select class="filter-select" name="status"><option value="">Semua status</option><?php foreach (array_unique(array_merge(ERP_SHIP_DELIVERY, ERP_SHIP_PICKUP)) as $s): ?><option <?=$fs===$s?'selected':''?>><?=e($s)?></option><?php endforeach; ?></select><select class="filter-select" name="tipe"><option value="">Delivery & Pickup</option><option value="delivery" <?=$ft==='delivery'?'selected':''?>>Delivery</option><option value="pickup" <?=$ft==='pickup'?'selected':''?>>Pickup</option></select><button class="btn btn-ghost btn-sm">Terapkan</button></form>
<div class="table-scroll"><table class="table-modern"><thead><tr><th>Pesanan</th><th>Penerima</th><th>Jenis</th><th>Status</th><th>Kurir / Resi / Estimasi</th><th>Riwayat</th></tr></thead><tbody>
<?php foreach ($rows as $r):
    $opts = $r['tipe'] === 'pickup' ? ERP_SHIP_PICKUP : ERP_SHIP_DELIVERY; $final = $r['order_status'] === 'Dibatalkan';
    $h = $pdo->prepare('SELECT status, catatan, created_at FROM shipment_history WHERE shipment_id = ? ORDER BY id DESC LIMIT 5'); $h->execute([(int)$r['id']]); $hist = $h->fetchAll(); ?>
<tr><td><a href="pesanan_detail.php?id=<?=(int)$r['order_id']?>" data-nav><strong><?=e($r['kode_pesanan'])?></strong></a><br><small class="muted"><?=e($r['label_pengiriman'])?> · <?=formatRupiah($r['ongkir'])?></small></td>
<td><?=e($r['nama_penerima'])?><br><small class="muted"><?=e($r['no_hp'])?><?=$r['tipe']==='delivery' ? ' · ' . e(mb_substr($r['alamat_pengiriman'], 0, 50)) : ''?></small></td>
<td><span class="tag-pill"><?=$r['tipe']==='pickup'?'Pickup':'Delivery'?></span></td>
<td colspan="1"><?php if ($final): ?><span class="status cancelled">Dibatalkan</span><?php else: ?>
<form method="post" style="display:grid;gap:6px;min-width:260px"><input type="hidden" name="csrf" value="<?=e($csrf)?>"><input type="hidden" name="action" value="ship_update"><input type="hidden" name="order_id" value="<?=(int)$r['order_id']?>">
<select class="form-select" name="status"><?php foreach ($opts as $o): if ($o === 'Dibatalkan') continue; ?><option <?=$r['status']===$o?'selected':''?>><?=e($o)?></option><?php endforeach; ?></select>
<?php if ($r['tipe'] === 'delivery'): ?><input class="form-input" name="kurir" placeholder="Nama kurir" value="<?=e($r['kurir'])?>" maxlength="80"><input class="form-input" name="no_resi" placeholder="No. resi (opsional)" value="<?=e($r['no_resi'])?>" maxlength="80"><?php endif; ?>
<input class="form-input" name="estimasi" placeholder="Estimasi" value="<?=e($r['estimasi'])?>" maxlength="80"><input class="form-input" name="catatan" placeholder="Catatan" value="" maxlength="255"><button class="btn btn-primary btn-sm">Simpan</button></form><?php endif; ?></td>
<td><?=e($r['kurir'] ?: '—')?><br><small class="muted"><?=e($r['no_resi'] ?: 'tanpa resi')?> · <?=e($r['estimasi'] ?: '—')?></small></td>
<td><?php foreach ($hist as $x): ?><small><?=e(date('d/m H:i', strtotime($x['created_at'])))?> · <?=e($x['status'])?></small><br><?php endforeach; ?></td></tr>
<?php endforeach; if (!$rows): ?><tr><td colspan="6"><div class="empty-state"><strong>Belum ada data pengiriman.</strong></div></td></tr><?php endif; ?>
</tbody></table></div></section>

<?php else:
    $methods = $pdo->query('SELECT * FROM shipping_methods ORDER BY urutan, id')->fetchAll();
    $edit = null; foreach ($methods as $m) if ((int)$m['id'] === (int)($_GET['edit'] ?? 0)) $edit = $m; ?>
<div class="expense-layout">
<section class="panel form-panel"><div class="panel-head"><div class="panel-title"><?=$edit?'Edit Metode':'Tambah Metode'?></div></div>
<form method="post"><input type="hidden" name="csrf" value="<?=e($csrf)?>"><input type="hidden" name="action" value="method_save"><input type="hidden" name="id" value="<?=(int)($edit['id'] ?? 0)?>">
<div class="form-group-grid">
<div class="form-group"><label class="form-label">Kode</label><input class="form-input" name="kode" required maxlength="30" value="<?=e($edit['kode'] ?? '')?>"></div>
<div class="form-group"><label class="form-label">Nama metode</label><input class="form-input" name="label" required maxlength="100" value="<?=e($edit['label'] ?? '')?>"></div>
<div class="form-group"><label class="form-label">Jenis</label><select class="form-select" name="tipe"><option value="delivery" <?=($edit['tipe'] ?? '')==='delivery'?'selected':''?>>Delivery</option><option value="pickup" <?=($edit['tipe'] ?? '')==='pickup'?'selected':''?>>Pickup / Takeaway</option></select></div>
<div class="form-group"><label class="form-label">Biaya (Rp)</label><input class="form-input" type="number" min="0" step="500" name="biaya" value="<?=e($edit['biaya'] ?? 0)?>"></div>
<div class="form-group"><label class="form-label">Biaya muatan besar (opsional)</label><input class="form-input" type="number" min="0" step="500" name="biaya_bulky" value="<?=e($edit['biaya_bulky'] ?? '')?>"></div>
<div class="form-group"><label class="form-label">Min. qty muatan besar</label><input class="form-input" type="number" min="1" name="min_qty_bulky" value="<?=e($edit['min_qty_bulky'] ?? 5)?>"></div>
<div class="form-group"><label class="form-label">Estimasi</label><input class="form-input" name="estimasi" maxlength="60" value="<?=e($edit['estimasi'] ?? '')?>"></div>
<div class="form-group"><label class="form-label">Urutan</label><input class="form-input" type="number" name="urutan" value="<?=e($edit['urutan'] ?? 0)?>"></div>
<div class="form-group full"><label class="form-label">Deskripsi</label><input class="form-input" name="deskripsi" maxlength="255" value="<?=e($edit['deskripsi'] ?? '')?>"></div>
<div class="form-group"><label><input type="checkbox" name="aktif" <?=!$edit || $edit['aktif'] ? 'checked' : ''?>> Aktif (tampil di checkout)</label></div></div>
<div class="form-actions"><?php if ($edit): ?><a class="btn btn-ghost" href="pengiriman.php?tab=metode" data-nav>Batal</a><?php endif; ?><button class="btn btn-primary">Simpan</button></div></form></section>
<section class="panel data-card"><div class="table-scroll"><table class="table-modern"><thead><tr><th>Metode</th><th>Jenis</th><th>Biaya</th><th>Estimasi</th><th>Status</th><th>Aksi</th></tr></thead><tbody>
<?php foreach ($methods as $m): ?><tr><td><strong><?=e($m['label'])?></strong><br><small class="muted"><?=e($m['kode'])?></small></td><td><?=$m['tipe']==='pickup'?'Pickup':'Delivery'?></td><td><?=formatRupiah($m['biaya'])?><?=$m['biaya_bulky']!==null?'<br><small class="muted">≥'.(int)$m['min_qty_bulky'].' item: '.e(formatRupiah($m['biaya_bulky'])).'</small>':''?></td><td><?=e($m['estimasi'])?></td><td><span class="status <?=$m['aktif']?'completed':'cancelled'?>"><?=$m['aktif']?'Aktif':'Nonaktif'?></span></td>
<td><div class="row-actions"><a class="icon-action" href="pengiriman.php?tab=metode&edit=<?=(int)$m['id']?>" data-nav><?=adminIcon('edit')?></a><form method="post" data-confirm="Hapus metode <?=e($m['label'])?>? (ditolak bila sudah dipakai pesanan)" data-confirm-danger="1"><input type="hidden" name="csrf" value="<?=e($csrf)?>"><input type="hidden" name="action" value="method_delete"><input type="hidden" name="id" value="<?=(int)$m['id']?>"><button class="btn btn-ghost btn-sm">Hapus</button></form></div></td></tr>
<?php endforeach; ?></tbody></table></div></section></div>
<?php endif; ?>
<?php require __DIR__ . '/_footer.php'; ?>
