<?php
require_once __DIR__ . '/../includes/payment_config.php';
require_once __DIR__ . '/../includes/qris_admin.php';
$activePage = 'pembayaran';
$pageTitle = 'Pembayaran';
require __DIR__ . '/_header.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $back = 'pembayaran.php' . (($_SERVER['QUERY_STRING'] ?? '') !== '' ? '?' . $_SERVER['QUERY_STRING'] : '');
    try {
        adminRequirePostCsrf();
        $action = $_POST['action'] ?? 'status';
        if ($action === 'save_settings') {
            $limit = filter_var($_POST['pay_limit'] ?? '', FILTER_VALIDATE_INT); $keep = filter_var($_POST['pay_keep'] ?? '', FILTER_VALIDATE_INT);
            if ($limit === false || $limit < 10 || $limit > 1000000) throw new RuntimeException('Batas kapasitas harus berupa angka antara 10 dan 1.000.000.');
            if ($keep === false || $keep < 0) throw new RuntimeException('Jumlah data yang disisakan harus berupa angka 0 atau lebih.');
            if ($keep >= $limit) throw new RuntimeException('Jumlah data yang disisakan harus lebih kecil dari batas kapasitas.');
            adminSetSetting($pdo, 'pay_limit', (string)$limit); adminSetSetting($pdo, 'pay_keep', (string)$keep); adminSetSetting($pdo, 'pay_auto', !empty($_POST['pay_auto']) ? '1' : '0');
            adminFlash('success', 'Pengaturan kapasitas pembayaran disimpan.');
        } elseif ($action === 'save_qris') {
            qrisSaveUpload($pdo, $_FILES['qris_image'] ?? [], (string)($_POST['qris_name'] ?? ''), (string)($_POST['qris_nmid'] ?? ''));
            adminFlash('success', 'Gambar QRIS berhasil diperbarui. Halaman pembayaran pelanggan langsung memakainya.');
        } elseif ($action === 'save_qris_dynamic') {
            $payload = trim((string)($_POST['qris_static_payload'] ?? ''));
            $provider = (string)($_POST['qris_provider'] ?? 'none');
            if (!in_array($provider, ['none', 'midtrans', 'xendit'], true)) throw new RuntimeException('Provider tidak dikenal.');
            if ($payload !== '') {
                $inf = shopQrisPayloadInfo($payload);
                if (!$inf) throw new RuntimeException('Payload QRIS tidak valid (format atau CRC salah). Salin teks utuh hasil scan QRIS resmi merchant.');
                if ($inf['has_amount']) throw new RuntimeException('Payload ini sudah memuat nominal. Gunakan payload QRIS statis (tanpa nominal) milik merchant.');
            }
            $exp = filter_var($_POST['qris_expiry_minutes'] ?? 30, FILTER_VALIDATE_INT);
            if ($exp === false || $exp < 5 || $exp > 1440) throw new RuntimeException('Masa berlaku QR harus 5–1440 menit.');
            hcSettingSet($pdo, 'qris_dynamic_enabled', !empty($_POST['qris_dynamic_enabled']) ? '1' : '0');
            hcSettingSet($pdo, 'qris_static_payload', $payload);
            hcSettingSet($pdo, 'qris_provider', $provider);
            hcSettingSet($pdo, 'qris_expiry_minutes', (string)$exp);
            hcSettingSet($pdo, 'qris_auto_confirm', !empty($_POST['qris_auto_confirm']) ? '1' : '0');
            $nm = trim((string)($_POST['qd_name'] ?? '')); $nmid = trim((string)($_POST['qd_nmid'] ?? ''));
            if (mb_strlen($nm) > 60 || mb_strlen($nmid) > 40) throw new RuntimeException('Nama merchant maks. 60 dan NMID maks. 40 karakter.');
            hcSettingSet($pdo, 'qris_name', $nm); hcSettingSet($pdo, 'qris_nmid', $nmid);
            adminLog($pdo, 'pembayaran', 'QRIS dinamis', 'provider=' . $provider . '; payload=' . ($payload !== '' ? 'terpasang' : 'kosong'));
            adminFlash('success', 'Pengaturan QRIS dinamis disimpan.');
        } elseif ($action === 'reset_qris') {
            qrisResetToDefault($pdo);
            adminFlash('success', 'QRIS kustom dihapus. Unggah QRIS Djakarta Parfum agar pelanggan dapat membayar.');
        } elseif ($action === 'purge_keep' || $action === 'purge_done') {
            // Data pembayaran adalah catatan keuangan: penghapusan massal dinonaktifkan di versi ERP (gunakan status Gagal/pembatalan).
            throw new RuntimeException('Penghapusan massal data pembayaran dinonaktifkan agar riwayat keuangan tetap utuh.');
        } else {
            adminFlash('success', adminUpdatePaymentStatus($pdo, (int)($_POST['id'] ?? 0), trim((string)($_POST['status'] ?? ''))));
        }
    } catch (Throwable $ex) { adminFlash('error', $ex->getMessage()); }
    adminRedirect($back);
}

$statusFilter = in_array($_GET['status'] ?? '', ADMIN_PAYMENT_STATUSES, true) ? $_GET['status'] : '';
$methodFilter = in_array($_GET['metode'] ?? '', ADMIN_PAYMENT_METHODS, true) ? $_GET['metode'] : '';
$q = trim((string)($_GET['q'] ?? ''));
$sql = 'SELECT * FROM payments WHERE 1=1'; $params = [];
if ($statusFilter !== '') { $sql .= ' AND status = ?'; $params[] = $statusFilter; }
if ($methodFilter !== '') { $sql .= ' AND metode = ?'; $params[] = $methodFilter; }
if ($q !== '') { $sql .= ' AND (kode_pesanan LIKE ? OR nama_pembayar LIKE ?)'; $like = '%' . str_replace(['%', '_'], ['\\%', '\\_'], $q) . '%'; $params[] = $like; $params[] = $like; }
$sql .= ' ORDER BY created_at DESC, id DESC LIMIT 500';
$stmt = $pdo->prepare($sql); $stmt->execute($params); $rows = $stmt->fetchAll();

$sum = $pdo->query("SELECT COUNT(*) n, COALESCE(SUM(status='Menunggu'),0) m, COALESCE(SUM(status='Lunas'),0) l, COALESCE(SUM(status='Gagal'),0) g, COALESCE(SUM(CASE WHEN status='Lunas' THEN jumlah END),0) total FROM payments")->fetch();
$cfg = adminPaymentSettings($pdo);
$total = (int)$sum['n'];
$pct = min(100, (int)round($total / $cfg['limit'] * 100));
$barClass = $total >= $cfg['limit'] ? 'full' : ($pct >= 80 ? 'warn' : '');
$purgeKeep = adminPaymentPurgeable($pdo, $cfg['keep']);
$purgeAll = (int)$sum['l'] + (int)$sum['g'];
$csrf = adminCsrfToken();
$qrisNow = shopQrisInfo(1000, 'X', false);
$qdCfg = qrisProviderConfig();
$qdPayload = qrisSetting('qris_static_payload', '');
$qdInfo = $qdPayload !== '' ? shopQrisPayloadInfo($qdPayload) : null;
$exportQs = 'jenis=pembayaran&dari=2000-01-01&sampai=' . date('Y-m-d');
?>
<div class="breadcrumb">Dashboard / Pesanan / Pembayaran</div>
<div class="page-heading"><div><strong>Pembayaran</strong><p>Konfirmasi pembayaran pelanggan dan atur kapasitas data agar tidak menumpuk.</p></div>
    <div class="heading-actions"><a class="btn btn-ghost" href="laporan_export.php?<?=e($exportQs)?>&format=xlsx"><?=adminIcon('file-chart')?>Excel</a><a class="btn btn-ghost" href="laporan_export.php?<?=e($exportQs)?>&format=pdf"><?=adminIcon('file-text')?>PDF</a></div></div>

<section class="stats-grid" style="grid-template-columns:repeat(4,minmax(0,1fr))">
    <?php foreach ([['Total Pembayaran', $total, 'metric-brown', 'brown', 'wallet'], ['Menunggu Konfirmasi', (int)$sum['m'], 'metric-orange', 'orange', 'clock'], ['Lunas', (int)$sum['l'], 'metric-darkgreen', 'darkgreen', 'check-circle'], ['Gagal', (int)$sum['g'], 'metric-red', 'red', 'x-circle']] as [$l, $v, $c, $ic, $i]): ?>
    <article class="metric-card <?=$c?>"><div class="metric-top"><div><div class="metric-label"><?=e($l)?></div><div class="metric-value"><?=number_format($v, 0, ',', '.')?></div></div><div class="metric-icon <?=$ic?>"><?=adminIcon($i)?></div></div></article>
    <?php endforeach; ?>
</section>

<div class="dashboard-row two" style="margin-top:13px">
    <section class="panel">
        <div class="panel-head"><div class="panel-title-wrap"><span class="panel-title-icon"><?=adminIcon('inbox')?></span><div><div class="panel-title">Kapasitas Data Pembayaran</div><div class="panel-sub">Mode otomatis: <strong><?=$cfg['auto'] ? 'Aktif' : 'Nonaktif'?></strong></div></div></div></div>
        <div class="cap-box">
            <div class="cap-top"><strong><?=number_format($total, 0, ',', '.')?></strong><span>/ <?=number_format($cfg['limit'], 0, ',', '.')?> data (<?=$pct?>%)</span></div>
            <div class="cap-bar <?=$barClass?>" role="progressbar" aria-valuenow="<?=$pct?>" aria-valuemin="0" aria-valuemax="100"><span style="width:<?=$pct?>%"></span></div>
            <p class="cap-note"><?php if ($total >= $cfg['limit']): ?>Kapasitas <strong>penuh</strong>.<?php elseif ($pct >= 80): ?>Hampir penuh.<?php else: ?>Kapasitas masih aman.<?php endif; ?>
                <?=$cfg['auto'] ? 'Saat penuh, data selesai terlama dihapus otomatis sampai tersisa ' . number_format($cfg['keep'], 0, ',', '.') . ' data.' : 'Aktifkan mode otomatis atau bersihkan secara manual.'?>
                Data berstatus <em>Menunggu</em> tidak pernah dihapus.</p>
            <?php if ($cfg['last'] !== ''): ?><p class="cap-note">Pembersihan terakhir: <?=e($cfg['last'])?></p><?php endif; ?>
            <div class="cap-actions">
            </div>
        </div>
    </section>

    <section class="panel form-panel">
        <div class="panel-head"><div class="panel-title-wrap"><span class="panel-title-icon"><?=adminIcon('refresh')?></span><div><div class="panel-title">Pengaturan Pembersihan</div><div class="panel-sub">Tentukan batas "penuh" dan sisa data setelah dibersihkan.</div></div></div></div>
        <form method="post"><input type="hidden" name="csrf" value="<?=e($csrf)?>"><input type="hidden" name="action" value="save_settings">
            <div class="form-group-grid">
                <div class="form-group"><label class="form-label" for="pay_limit">Batas kapasitas (data penuh)</label><input class="form-input" id="pay_limit" name="pay_limit" type="number" min="10" max="1000000" step="1" list="limitPresets" value="<?=$cfg['limit']?>" required>
                    <datalist id="limitPresets"><option value="1000"><option value="2500"><option value="5000"><option value="10000"><option value="25000"></datalist></div>
                <div class="form-group"><label class="form-label" for="pay_keep">Sisakan setelah dibersihkan</label><input class="form-input" id="pay_keep" name="pay_keep" type="number" min="0" step="1" value="<?=$cfg['keep']?>" required></div>
            </div>
            <div class="promo-switch" style="margin-top:6px"><div class="switch-label"><strong>Bersihkan otomatis</strong><span>Jalan sendiri saat jumlah data mencapai batas.</span></div><label class="switch"><input type="checkbox" name="pay_auto" value="1" <?=$cfg['auto'] ? 'checked' : ''?>><span class="switch-ui"></span></label></div>
            <div class="form-hint" style="margin-top:8px">Contoh: batas 5.000 dan sisakan 1.000 — saat data mencapai 5.000, 4.000 data selesai terlama dihapus.</div>
            <div class="form-actions"><button class="btn btn-primary" type="submit"><?=adminIcon('check')?>Simpan Pengaturan</button></div>
        </form>
    </section>
</div>

<section class="panel qris-admin" style="margin-top:13px">
    <div class="panel-head"><div class="panel-title-wrap"><span class="panel-title-icon"><?=adminIcon('wallet')?></span><div><div class="panel-title">QRIS Pembayaran</div><div class="panel-sub">QRIS aktif untuk pelanggan. QRIS bawaan memakai nominal dinamis sesuai total pesanan; unggahan gambar admin digunakan apa adanya sebagai QRIS statis.</div></div></div></div>
    <div class="qris-admin-grid">
        <div class="qris-admin-now">
            <?php if ($qrisNow['mode'] === 'image'): ?>
                <img src="../<?=e($qrisNow['image'])?>" alt="QRIS aktif" <?=$qrisNow['width'] > 0 ? 'width="' . (int)$qrisNow['width'] . '" height="' . (int)$qrisNow['height'] . '"' : ''?>>
                <dl>
                    <div><dt>Penerima (sesuai QRIS)</dt><dd><?=e($qrisNow['name'])?></dd></div>
                    <div><dt>NMID</dt><dd><?=e($qrisNow['nmid'] !== '' ? $qrisNow['nmid'] : '—')?></dd></div>
                    <div><dt>Sumber</dt><dd><?=$qrisNow['source'] === 'admin' ? 'Unggahan admin' : 'Bawaan project (assets/qris.png)'?></dd></div>
                    <div><dt>Ukuran gambar</dt><dd><?=(int)$qrisNow['width']?> × <?=(int)$qrisNow['height']?> px<?=$qrisNow['width'] > 0 && $qrisNow['width'] < 500 ? ' — resolusi rendah, disarankan unggah versi lebih besar' : ''?></dd></div>
                    <div><dt>Jenis</dt><dd>QRIS statis — nominal diketik pelanggan</dd></div>
                </dl>
            <?php elseif ($qrisNow['mode'] === 'dynamic'): ?>
                <div id="qrisAdminPreview" aria-label="Pratinjau QRIS dinamis"></div>
                <dl>
                    <div><dt>Penerima (sesuai QRIS)</dt><dd><?=e($qrisNow['name'])?></dd></div>
                    <div><dt>NMID</dt><dd><?=e($qrisNow['nmid'] !== '' ? $qrisNow['nmid'] : '—')?></dd></div>
                    <div><dt>Jenis</dt><dd>QRIS dinamis — nominal mengikuti total setiap pesanan</dd></div>
                    <div><dt>Nominal pratinjau</dt><dd>Rp 1.000 (contoh admin, bukan transaksi)</dd></div>
                </dl>
                <script src="../assets/qrcode.js"></script>
                <script>
                (function(){var box=document.getElementById('qrisAdminPreview');if(!box)return;try{var qr=qrcode(0,'M');qr.addData(<?=json_encode($qrisNow['payload'])?>);qr.make();box.innerHTML='<img alt="Pratinjau barcode QRIS dinamis" src="'+qr.createDataURL(6,4)+'">';}catch(e){box.textContent='Pratinjau QRIS tidak dapat dibuat.';}})();
                </script>
            <?php else: ?>
                <div class="ops-banner warn" role="status"><strong>QRIS belum terpasang.</strong> Pelanggan melihat barcode contoh yang tidak bisa dibayar. Unggah QRIS merchant yang valid.</div>
            <?php endif; ?>
        </div>
        <div class="qris-admin-form">
            <form method="post" enctype="multipart/form-data" data-confirm="Ganti gambar QRIS yang dilihat pelanggan? Pastikan nama merchant sesuai tulisan pada QRIS." data-confirm-title="Ganti QRIS" data-confirm-ok="Ganti">
                <input type="hidden" name="csrf" value="<?=e($csrf)?>"><input type="hidden" name="action" value="save_qris">
                <div class="form-group"><label class="form-label" for="qris_image">File gambar QRIS <small class="muted">(PNG/JPG/WEBP, maks. 3 MB, min. 200 px)</small></label>
                    <input class="form-input" id="qris_image" name="qris_image" type="file" accept="image/png,image/jpeg,image/webp" required></div>
                <div class="form-group-grid">
                    <div class="form-group"><label class="form-label" for="qris_name">Nama merchant sesuai QRIS</label><input class="form-input" id="qris_name" name="qris_name" maxlength="60" required placeholder="Nama persis seperti yang tercetak di QRIS"></div>
                    <div class="form-group"><label class="form-label" for="qris_nmid">NMID <small class="muted">(opsional)</small></label><input class="form-input" id="qris_nmid" name="qris_nmid" maxlength="22" placeholder="Contoh: ID1026614255341"></div>
                </div>
                <div class="form-hint">Mengunggah gambar akan memakai QRIS statis sehingga pelanggan perlu mengisi nominal manual. Nama penerima harus sama persis dengan nama merchant terdaftar pada QRIS, meskipun brand toko adalah Djakarta Parfum.</div>
                <div class="form-actions"><button class="btn btn-primary" type="submit"><?=adminIcon('check')?>Simpan QRIS</button></div>
            </form>
            <?php if ($qrisNow['mode'] === 'image' && $qrisNow['source'] === 'admin'): ?>
                <form method="post" data-confirm="Kembalikan ke QRIS bawaan project? Gambar unggahan akan dihapus." data-confirm-title="Pulihkan QRIS Bawaan" data-confirm-ok="Pulihkan" data-confirm-danger="1" style="margin-top:8px">
                    <input type="hidden" name="csrf" value="<?=e($csrf)?>"><input type="hidden" name="action" value="reset_qris">
                    <button class="btn btn-ghost btn-sm" type="submit"><?=adminIcon('refresh')?>Pulihkan QRIS bawaan</button>
                </form>
            <?php endif; ?>
        </div>
    </div>
</section>

<section class="panel" style="margin-top:13px">
    <div class="panel-head"><div class="panel-title-wrap"><span class="panel-title-icon"><?=adminIcon('wallet')?></span><div><div class="panel-title">QRIS Dinamis</div><div class="panel-sub">Nominal terisi otomatis sesuai total pesanan</div></div></div></div>
    <div style="padding:16px">
        <?php $modeNow = qrisAvailableMode(); ?>
        <div class="ops-banner <?=in_array($modeNow, ['provider', 'payload'], true) ? 'ok' : 'warn'?>" role="status">
            <strong>Mode aktif: <?=['provider' => 'Provider API (QRIS dinamis)', 'payload' => 'Payload merchant (QRIS dinamis)', 'image' => 'Gambar statis (pelanggan mengetik nominal)', 'demo' => 'Belum terpasang (barcode contoh)'][$modeNow]?></strong>
            <?php if ($modeNow === 'payload'): ?> Pembayaran <u>tidak</u> terverifikasi otomatis; admin memverifikasi bukti.<?php endif; ?>
            <?php if ($qdCfg['provider'] !== 'none' && $qdCfg['missing']): ?> Provider dipilih tetapi belum lengkap: <?=e(implode(', ', $qdCfg['missing']))?>.<?php endif; ?>
        </div>
        <form method="post" data-confirm="Simpan pengaturan QRIS dinamis? Pelanggan langsung memakainya." data-confirm-title="Simpan QRIS Dinamis">
            <input type="hidden" name="csrf" value="<?=e($csrf)?>"><input type="hidden" name="action" value="save_qris_dynamic">
            <div class="form-group"><label class="form-label"><input type="checkbox" name="qris_dynamic_enabled" value="1" <?=qrisSetting('qris_dynamic_enabled', '1') === '1' ? 'checked' : ''?>> QRIS dinamis aktif <small class="muted">(nonaktif = kembali ke gambar QRIS statis)</small></label></div>
            <div class="form-group"><label class="form-label" for="qris_static_payload">Payload QRIS resmi merchant Djakarta Parfum <small class="muted">(teks hasil scan QRIS statis milik sendiri)</small></label>
                <textarea class="form-input" id="qris_static_payload" name="qris_static_payload" rows="3" maxlength="700" spellcheck="false" placeholder="00020101021126..."><?=e($qdPayload)?></textarea>
                <div class="form-hint"><?php if ($qdInfo): ?>Terbaca: <b><?=e($qdInfo['name'])?></b>, <?=e($qdInfo['city'])?><?=$qdInfo['nmid'] !== '' ? ' · NMID ' . e($qdInfo['nmid']) : ''?>. <?php if ($qdInfo['has_fee']): ?><b>Perhatian:</b> payload memuat biaya layanan (tag 55–57); aplikasi pembayar dapat menambah biaya sehingga nominal terbayar berbeda dari tagihan. <?php endif; ?><?php elseif ($qdPayload !== ''): ?><b style="color:#b3392c">Payload tersimpan tidak valid.</b> <?php endif; ?>Jangan memakai QRIS milik pihak lain. Hanya identitas merchant di payload ini yang dipakai; nominal &amp; referensi ditambahkan sistem.</div></div>
            <div class="form-group-grid">
                <div class="form-group"><label class="form-label" for="qd_name">Nama merchant (tampilan)</label><input class="form-input" id="qd_name" name="qd_name" maxlength="60" value="<?=e(qrisSetting('qris_name', ''))?>" placeholder="Kosong = dari payload"></div>
                <div class="form-group"><label class="form-label" for="qd_nmid">NMID (tampilan)</label><input class="form-input" id="qd_nmid" name="qd_nmid" maxlength="40" value="<?=e(qrisSetting('qris_nmid', ''))?>" placeholder="Kosong = dari payload"></div>
            </div>
            <div class="form-group-grid">
                <div class="form-group"><label class="form-label" for="qris_provider">Provider Dynamic QRIS</label>
                    <select class="form-input" id="qris_provider" name="qris_provider">
                        <?php foreach (['none' => 'Tidak memakai provider', 'midtrans' => 'Midtrans (Core API)', 'xendit' => 'Xendit (QR Codes)'] as $k => $lbl): ?><option value="<?=e($k)?>" <?=qrisSetting('qris_provider', 'none') === $k ? 'selected' : ''?>><?=e($lbl)?></option><?php endforeach; ?>
                    </select></div>
                <div class="form-group"><label class="form-label" for="qris_expiry_minutes">Masa berlaku QR (menit, provider)</label><input class="form-input" id="qris_expiry_minutes" name="qris_expiry_minutes" type="number" min="5" max="1440" value="<?=(int)qrisSetting('qris_expiry_minutes', '30')?>"></div>
            </div>
            <div class="form-group"><label class="form-label"><input type="checkbox" name="qris_auto_confirm" value="1" <?=qrisSetting('qris_auto_confirm', '0') === '1' ? 'checked' : ''?>> Konfirmasi otomatis dari notifikasi provider <small class="muted">(aktifkan hanya setelah URL callback didaftarkan di dashboard provider)</small></label></div>
            <div class="form-hint">Kredensial <b>tidak</b> disimpan di database/kode. Status environment variable:
                Midtrans server key <b><?=qrisEnv('QRIS_MIDTRANS_SERVER_KEY') !== '' ? 'terpasang' : 'belum ada'?></b> ·
                Xendit secret key <b><?=qrisEnv('QRIS_XENDIT_SECRET_KEY') !== '' ? 'terpasang' : 'belum ada'?></b> ·
                Xendit callback token <b><?=qrisEnv('QRIS_XENDIT_CALLBACK_TOKEN') !== '' ? 'terpasang' : 'belum ada'?></b>.
                URL callback: <code><?=e((isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'domain-anda') . rtrim(dirname(dirname($_SERVER['SCRIPT_NAME'] ?? '/admin/x')), '/') . '/qris_callback.php?provider=')?>midtrans|xendit</code></div>
            <div class="form-actions"><button class="btn btn-primary" type="submit"><?=adminIcon('check')?>Simpan QRIS Dinamis</button></div>
        </form>
    </div>
</section>

<section class="panel data-card" style="margin-top:13px">
    <div class="toolbar"><form class="filter-bar toolbar-left" method="get" data-autosubmit>
        <input class="filter-input" type="search" name="q" value="<?=e($q)?>" placeholder="Cari invoice atau nama..." aria-label="Cari pembayaran">
        <select class="filter-select" name="status" aria-label="Filter status"><option value="">Semua status</option><?php foreach (ADMIN_PAYMENT_STATUSES as $x): ?><option <?=$statusFilter===$x?'selected':''?>><?=e($x)?></option><?php endforeach; ?></select>
        <select class="filter-select" name="metode" aria-label="Filter metode"><option value="">Semua metode</option><?php foreach (ADMIN_PAYMENT_METHODS as $x): ?><option <?=$methodFilter===$x?'selected':''?>><?=e($x)?></option><?php endforeach; ?></select>
        <button class="btn btn-ghost btn-sm" type="submit">Cari</button>
        <?php if ($statusFilter !== '' || $methodFilter !== '' || $q !== ''): ?><a class="btn btn-ghost btn-sm" href="pembayaran.php" data-nav>Reset</a><?php endif; ?>
    </form><div class="toolbar-right"><span class="muted">Menampilkan <?=count($rows)?><?=count($rows) >= 500 ? '+ (maks. 500 terbaru)' : ''?> · Lunas: <?=formatRupiah($sum['total'])?></span></div></div>
    <?php if (shopPaymentHasPlaceholders()): ?><div style="margin:12px 16px 0;padding:10px 12px;border-radius:10px;background:#f0ede7;border:1px solid #ccc2ae;color:#312f2a;font-size:11px"><strong>Nomor rekening / QRIS masih contoh.</strong> QRIS: unggah gambar QRIS di panel <em>QRIS Pembayaran</em> di atas. Nomor rekening: ganti di <code>includes/payment_config.php</code> sebelum toko dipakai agar pelanggan tidak transfer ke nomor yang salah.</div><?php endif; ?>
    <div class="table-scroll"><table class="table-modern"><thead><tr><th>Invoice</th><th>Pembayar</th><th>Metode</th><th>Bukti</th><th>Jumlah</th><th>Tanggal</th><th>Status</th><th style="text-align:right">Aksi</th></tr></thead><tbody>
    <?php if ($rows): foreach ($rows as $r): $s = $r['status']; ?>
        <tr>
            <td><?php if ($r['order_id']): ?><a class="table-link" href="pesanan_detail.php?id=<?=(int)$r['order_id']?>" data-nav><?=e($r['kode_pesanan'])?></a><?php else: ?><strong><?=e($r['kode_pesanan'])?></strong><?php endif; ?></td>
            <td><?=e($r['nama_pembayar'])?></td><td><?=e($r['metode'])?><?php if (!empty($r['channel'])): ?><div class="order-meta"><?=e($r['channel'])?></div><?php endif; ?></td>
            <td><?php if (!empty($r['bukti'])): ?><a class="table-link" href="../uploads/bukti/<?=e($r['bukti'])?>" target="_blank" rel="noopener">Lihat bukti</a><div class="order-meta"><?=e(date('d M, H:i', strtotime($r['bukti_at'] ?? $r['created_at'])))?></div><?php elseif ($r['metode'] !== 'COD' && $r['status'] === 'Menunggu'): ?><span class="muted">Belum ada</span><?php else: ?><span class="muted">—</span><?php endif; ?></td><td><span class="money"><?=formatRupiah($r['jumlah'])?></span></td>
            <td><?=e(date('d M Y', strtotime($r['created_at'])))?></td>
            <td><span class="order-status <?=adminPaymentStatusClass($s)?>"><?=e($s)?></span><?php if ($s === 'Lunas'): ?> <span class="done-mark"><?=adminIcon('check-circle')?></span><?php endif; ?></td>
            <td><div class="row-actions">
                <?php if ($s !== 'Lunas'): ?><form method="post" data-confirm="Konfirmasi pembayaran <?=e($r['kode_pesanan'])?> sebagai Lunas?<?=$r['order_id'] ? ' Pesanan yang masih Menunggu akan otomatis menjadi Diproses.' : ''?>" data-confirm-title="Konfirmasi Pembayaran" data-confirm-ok="Konfirmasi Lunas"><input type="hidden" name="csrf" value="<?=e($csrf)?>"><input type="hidden" name="id" value="<?=(int)$r['id']?>"><input type="hidden" name="status" value="Lunas"><button class="icon-action" type="submit" title="Konfirmasi Lunas" aria-label="Konfirmasi lunas <?=e($r['kode_pesanan'])?>"><?=adminIcon('check')?></button></form><?php endif; ?>
                <?php if ($s === 'Menunggu'): ?><form method="post" data-confirm="Tandai pembayaran <?=e($r['kode_pesanan'])?> sebagai Gagal?" data-confirm-title="Tolak Pembayaran" data-confirm-ok="Tandai Gagal" data-confirm-danger="1"><input type="hidden" name="csrf" value="<?=e($csrf)?>"><input type="hidden" name="id" value="<?=(int)$r['id']?>"><input type="hidden" name="status" value="Gagal"><button class="icon-action danger" type="submit" title="Tandai Gagal" aria-label="Tandai gagal <?=e($r['kode_pesanan'])?>"><?=adminIcon('x')?></button></form><?php endif; ?>
                <?php if ($s === 'Lunas'): ?><span class="muted">—</span><?php endif; ?>
            </div></td>
        </tr>
    <?php endforeach; else: ?><tr><td colspan="8"><div class="empty-state"><strong>Belum ada pembayaran.</strong>Pembayaran pelanggan akan tampil di sini.</div></td></tr><?php endif; ?>
    </tbody></table></div>
</section>
<?php require __DIR__ . '/_footer.php'; ?>
