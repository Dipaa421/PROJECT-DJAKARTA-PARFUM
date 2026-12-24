<?php
$activePage = 'pesanan';
$pageTitle = 'Detail Pesanan';
require __DIR__ . '/_header.php';

$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        adminRequirePostCsrf();
        $act = (string)($_POST['action'] ?? '');
        $reason = (string)($_POST['reason'] ?? '');
        $msg = match (true) {
            in_array($act, ['next', 'cancel', 'fail'], true) => adminOrderAction($pdo, $id, $act, $reason),
            $act === 'cod_paid' => adminConfirmCodPaid($pdo, $id),
            $act === 'set_ongkir' => adminSetOngkir($pdo, $id, (float)preg_replace('/[^0-9.]/', '', (string)($_POST['ongkir'] ?? ''))),
            default => adminUpdateOrderStatus($pdo, $id, trim((string)($_POST['status'] ?? '')), !empty($_POST['confirm_revert']), $reason),
        };
        adminFlash('success', $msg);
    } catch (Throwable $ex) {
        adminFlash('error', $ex->getMessage());
    }
    adminRedirect('pesanan_detail.php?id=' . $id);
}

$stmt = $pdo->prepare('SELECT * FROM orders WHERE id_order = ?');
$stmt->execute([$id]);
$order = $stmt->fetch();
if (!$order) { adminFlash('error', 'Pesanan tidak ditemukan.'); adminRedirect('pesanan.php'); }
$tipe = (string)($order['tipe_pesanan'] ?: 'delivery');
$items = dpOrderItems($pdo, $id);
$pay = dpOrderPayment($pdo, $id);
$hist = dpOrderHistory($pdo, $id);
$store = dpStore($pdo);
$status = $order['status'] === 'Menunggu Konfirmasi' ? 'Menunggu' : $order['status'];
$final = in_array($status, ADMIN_ORDER_FINAL, true);
$cancelled = in_array($status, ADMIN_ORDER_VOID, true);
$next = adminNextOrderStatus($status, $tipe);
$steps = dpOrderSteps($tipe);
$flowIndex = array_search($status, $steps, true);
$csrf = adminCsrfToken();
$subtotal = (float)$order['subtotal_produk']; $shipping = (float)$order['ongkir']; $total = (float)$order['total_bayar'];
$discount = max(0.0, round($subtotal + $shipping - $total, 2));
$ongkirPending = $tipe !== 'pickup' && (int)($order['ongkir_dikonfirmasi'] ?? 1) === 0;
$payLunas = ($pay['status'] ?? '') === 'Lunas';
$canCod = !$final && !$payLunas && ($pay['metode'] ?? 'COD') === 'COD' && in_array($status, ['Siap Diantar', 'Dikirim'], true) && !$ongkirPending;
$pageTitle = 'Pesanan ' . $order['kode_pesanan'];
$nextLabelTxt = $next ? dpOrderStatusLabel($next, $tipe) : '';
?>
<div class="breadcrumb">Dashboard / Pesanan / <?=e($order['kode_pesanan'])?></div>
<div class="page-heading"><div><strong><?=e($order['kode_pesanan'])?></strong><p>Dibuat <?=e(date('d M Y, H:i', strtotime($order['created_at'])))?> · <?=$tipe === 'pickup' ? 'Ambil di toko (Pickup)' : 'Dikirim ke alamat'?> · <?=e(dpPayMethodLabel($pay['metode'] ?? 'COD'))?></p></div><div class="heading-actions"><a class="btn btn-ghost" href="pesanan.php" data-nav><?=adminIcon('arrow-left')?>Kembali ke Pesanan</a></div></div>

<div class="detail-grid">
    <section class="panel data-card">
        <div class="panel-head"><div class="panel-title-wrap"><span class="panel-title-icon"><?=adminIcon('receipt')?></span><div><div class="panel-title">Produk Dipesan</div><div class="panel-sub"><?=count($items)?> baris · <?=(int)array_sum(array_column($items, 'qty'))?> unit</div></div></div></div>
        <div class="table-scroll"><table class="sum-table"><thead><tr><th>Produk</th><th>Varian</th><th class="num">Harga</th><th class="num">Jml</th><th class="num">Subtotal</th></tr></thead><tbody>
            <?php foreach ($items as $it): $var = (string)($it['varian_label'] ?? ''); $nm = $it['nama_produk']; if ($var !== '' && str_ends_with($nm, ' — ' . $var)) $nm = substr($nm, 0, -strlen(' — ' . $var)); ?>
            <tr><td><strong><?=e($nm)?></strong><?php if (!empty($it['brand_nama'])): ?><div class="order-meta"><?=e($it['brand_nama'])?></div><?php endif; ?></td>
                <td><?=e($var ?: '—')?><?php if (!empty($it['sku'])): ?><div class="order-meta">SKU <?=e($it['sku'])?></div><?php endif; ?></td>
                <td class="num"><?=formatRupiah($it['harga_satuan'])?></td><td class="num">× <?=(int)$it['qty']?></td><td class="num"><?=formatRupiah($it['subtotal'])?></td></tr>
            <?php endforeach; if (!$items): ?><tr><td colspan="5" class="muted" style="padding:20px 14px">Tidak ada rincian produk.</td></tr><?php endif; ?>
        </tbody></table></div>
        <div class="sum-total">
            <div><span>Subtotal produk</span><span><?=formatRupiah($subtotal)?></span></div>
            <div><span>Ongkos kirim</span><span><?=$tipe === 'pickup' ? 'Gratis (pickup)' : ($ongkirPending ? 'Belum ditetapkan' : formatRupiah($shipping))?></span></div>
            <div><span>Diskon<?=!empty($order['voucher_code']) ? ' (voucher ' . e($order['voucher_code']) . ')' : ''?></span><span><?=$discount > 0 ? '− ' . formatRupiah($discount) : formatRupiah(0)?></span></div>
            <div class="grand"><span>Total</span><span><?=formatRupiah($total)?></span></div>
        </div>
        <?php if ($ongkirPending && !$final): ?>
        <form method="post" style="padding:12px 16px;border-top:1px solid #eee;display:flex;gap:8px;flex-wrap:wrap;align-items:end"><input type="hidden" name="csrf" value="<?=e($csrf)?>"><input type="hidden" name="id" value="<?=$id?>"><input type="hidden" name="action" value="set_ongkir">
            <label style="font-size:12px;flex:1;min-width:180px">Tetapkan ongkos kirim (Rp)<input class="filter-input" style="width:100%" name="ongkir" inputmode="numeric" required placeholder="mis. 15000"></label>
            <button class="btn btn-primary" type="submit">Simpan Ongkir</button>
            <div class="muted" style="font-size:11px;width:100%">Ongkir pesanan ini belum ditentukan. Setelah disimpan, total & tagihan COD diperbarui dan pelanggan diberi tahu.</div></form>
        <?php endif; ?>
    </section>

    <aside style="display:grid;gap:13px;align-content:start">
        <section class="panel <?=$cancelled ? 'state-cancelled' : ''?>">
            <div class="panel-head"><div class="panel-title-wrap"><span class="panel-title-icon"><?=adminIcon('truck')?></span><div><div class="panel-title">Status Pesanan</div><div class="panel-sub"><span class="order-status <?=adminOrderStatusClass($status)?>"><?=e(dpOrderStatusLabel($status, $tipe))?></span></div></div></div></div>
            <div class="stepper">
                <?php if ($cancelled): ?><div class="step current"><i><?=adminIcon('x')?></i><?=e(dpOrderStatusLabel($status, $tipe))?></div>
                <?php else: foreach ($steps as $i => $st): $cls = $flowIndex !== false && $i < $flowIndex ? 'done' : ($i === $flowIndex ? 'current' : ''); ?>
                    <div class="step <?=$cls?>"><i><?=$cls === 'done' || ($cls === 'current' && $st === 'Selesai') ? adminIcon('check') : $i + 1?></i><?=e(dpOrderStatusLabel($st, $tipe))?></div>
                <?php endforeach; endif; ?>
            </div>
            <div style="padding:0 16px 16px;display:grid;gap:9px">
                <?php if ($next): ?>
                <form method="post"><input type="hidden" name="csrf" value="<?=e($csrf)?>"><input type="hidden" name="id" value="<?=$id?>"><input type="hidden" name="action" value="next">
                    <button class="btn-flow next" type="submit" style="width:100%;height:40px;justify-content:center;font-size:12px"><?=e(adminNextButtonLabel($status))?> → <?=e($nextLabelTxt)?> <?=adminIcon('arrow-right')?></button></form>
                <?php endif; ?>
                <?php if ($canCod): ?>
                <form method="post" data-confirm="Konfirmasi uang COD <?=e(formatRupiah($total))?> sudah diterima?" data-confirm-title="Pembayaran COD diterima" data-confirm-ok="Ya, sudah diterima"><input type="hidden" name="csrf" value="<?=e($csrf)?>"><input type="hidden" name="id" value="<?=$id?>"><input type="hidden" name="action" value="cod_paid">
                    <button class="btn btn-primary" type="submit" style="width:100%;justify-content:center">Konfirmasi Pembayaran COD Diterima (<?=formatRupiah($total)?>)</button></form>
                <?php elseif (!$final && !$payLunas): ?><div class="muted" style="font-size:11px"><?=$ongkirPending ? 'Tetapkan ongkir sebelum menerima pembayaran.' : 'Tombol "Konfirmasi Pembayaran COD" aktif saat status ' . ($tipe === 'pickup' ? 'Siap Diambil' : 'Siap Dikirim / Sedang Dikirim') . '.'?></div>
                <?php endif; ?>
                <?php if (!$final): ?>
                <form method="post" id="batal" data-confirm="Batalkan pesanan <?=e($order['kode_pesanan'])?>? Stok dikembalikan dan pelanggan diberi tahu." data-confirm-title="Batalkan Pesanan" data-confirm-ok="Ya, batalkan" data-confirm-danger="1" style="display:grid;gap:6px"><input type="hidden" name="csrf" value="<?=e($csrf)?>"><input type="hidden" name="id" value="<?=$id?>">
                    <input class="filter-input" name="reason" required minlength="3" maxlength="200" placeholder="Alasan pembatalan / gagal diproses (wajib)" aria-label="Alasan pembatalan">
                    <div style="display:flex;gap:8px"><button class="btn-flow cancel" name="action" value="cancel" type="submit" style="flex:1;height:38px;justify-content:center;font-size:12px"><?=adminIcon('x-circle')?>Batalkan Pesanan</button>
                    <button class="btn-flow cancel" name="action" value="fail" type="submit" style="flex:1;height:38px;justify-content:center;font-size:12px">Gagal Diproses</button></div></form>
                <?php elseif ($cancelled && !empty($order['cancel_reason'])): ?><div class="muted" style="font-size:12px">Alasan: <?=e($order['cancel_reason'])?> (<?=e($order['cancel_by'] ?? 'admin')?>)</div>
                <?php endif; ?>
                <a class="btn btn-ghost" href="../pesanan_sukses.php?id=<?=$id?>" target="_blank" style="width:100%;justify-content:center;display:none">Ringkasan</a>
                <a class="btn btn-ghost" href="../struk.php?id=<?=$id?>" target="_blank" style="width:100%;justify-content:center">Lihat Struk Digital</a>
            </div>
        </section>

        <section class="panel">
            <div class="panel-head"><div class="panel-title-wrap"><span class="panel-title-icon"><?=adminIcon('user')?></span><div><div class="panel-title">Pelanggan &amp; Pengambilan</div></div></div></div>
            <dl class="kv">
                <dt>Nama</dt><dd><?=e($order['nama_penerima'])?></dd>
                <dt>Telepon</dt><dd><?=e($order['no_hp'] ?: '—')?></dd>
                <dt>Email</dt><dd><?=e($order['email_pemesan'] ?: '—')?></dd>
                <dt>Pengambilan</dt><dd><?=$tipe === 'pickup' ? 'Ambil Sendiri (Pickup) di toko' : 'Dikirim ke alamat'?></dd>
                <?php if ($tipe !== 'pickup'): ?>
                <dt>Alamat</dt><dd><?=e($order['alamat_pengiriman'])?></dd>
                <?php if ($order['provinsi']): ?><dt>Wilayah</dt><dd><?=e(implode(' · ', array_filter([$order['kelurahan'], $order['kecamatan'], $order['kota'], $order['provinsi'], $order['kode_pos']])))?></dd><?php endif; ?>
                <?php if ($order['patokan']): ?><dt>Patokan</dt><dd><?=e($order['patokan'])?></dd><?php endif; ?>
                <?php endif; ?>
                <dt>Tanggal</dt><dd><?=e(date('d M Y, H:i', strtotime($order['created_at'])))?></dd>
                <dt>Metode bayar</dt><dd><?=e(dpPayMethodLabel($pay['metode'] ?? 'COD'))?></dd>
                <dt>Status bayar</dt><dd><span class="order-status <?=adminPaymentStatusClass($pay['status'] ?? 'Menunggu')?>"><?=e(dpPayStatusLabel($pay['status'] ?? 'Menunggu'))?></span><?php if ($payLunas && !empty($pay['paid_at'])): ?><div class="order-meta">diterima <?=e(date('d M Y, H:i', strtotime($pay['paid_at'])))?></div><?php endif; ?></dd>
                <?php if (!empty($order['catatan'])): ?><dt>Catatan</dt><dd><?=e($order['catatan'])?></dd><?php endif; ?>
            </dl>
        </section>

        <section class="panel">
            <div class="panel-head"><div class="panel-title-wrap"><span class="panel-title-icon"><?=adminIcon('clock')?></span><div><div class="panel-title">Riwayat Perubahan Status</div><div class="panel-sub">Setiap perubahan tercatat dengan waktu &amp; pelaku</div></div></div></div>
            <div class="table-scroll"><table class="sum-table"><thead><tr><th>Waktu</th><th>Status</th><th>Oleh</th></tr></thead><tbody>
            <?php foreach (array_reverse($hist) as $h): ?><tr><td style="white-space:nowrap;font-size:11px"><?=e(date('d M Y H:i', strtotime($h['created_at'])))?></td>
                <td><strong><?=e(dpOrderStatusLabel((string)$h['status_baru'], $tipe))?></strong><?php if ($h['catatan']): ?><div class="order-meta"><?=e($h['catatan'])?></div><?php endif; ?></td><td style="font-size:11px"><?=e($h['oleh'] ?: 'Sistem')?></td></tr><?php endforeach; ?>
            <?php if (!$hist): ?><tr><td colspan="3" class="muted" style="padding:14px">Belum ada riwayat.</td></tr><?php endif; ?></tbody></table></div>
        </section>
    </aside>
</div>
<?php require __DIR__ . '/_footer.php'; ?>
