<?php
require_once 'includes/session.php';
require_once 'includes/db.php';
require_once 'includes/functions.php';
require_once 'includes/payment_config.php';
require_once 'includes/notify.php';

if (!isset($_SESSION['user_id'])) { header('Location: login.php?role=user'); exit; }
$uid = (int)$_SESSION['user_id'];
$orderId = (int)($_GET['id'] ?? $_POST['id'] ?? 0);

$st = $pdo->prepare('SELECT * FROM orders WHERE id_order = ? AND id_user = ?');
$st->execute([$orderId, $uid]);
$order = $st->fetch();
if (!$order) { header('Location: user/riwayat_pesanan.php'); exit; }
$ps = $pdo->prepare('SELECT * FROM payments WHERE order_id = ? ORDER BY id DESC LIMIT 1');
$ps->execute([$orderId]);
$pay = $ps->fetch();
if (!$pay || $pay['metode'] === 'COD') { header('Location: pesanan_sukses.php?id=' . $orderId); exit; }

$chKey = shopPaymentKeyFromLabel((string)($pay['channel'] ?? ''));
$ch = $chKey ? shopPaymentChannel($chKey) : null;
$isBank = $pay['metode'] === 'Transfer Bank';
$payStatus = $pay['status'];
$cancelled = $order['status'] === 'Dibatalkan';
$canUpload = $payStatus === 'Menunggu' && !$cancelled;

if (empty($_SESSION['bayar_csrf'])) $_SESSION['bayar_csrf'] = bin2hex(random_bytes(16));
$flash = $_SESSION['bayar_flash'] ?? null; unset($_SESSION['bayar_flash']);
const BUKTI_MAX = 2 * 1024 * 1024;
$buktiDir = __DIR__ . '/uploads/bukti';

// ---- MODE PEMBAYARAN DEMO: simulasi status. Hanya untuk pesanan bertanda is_demo pada env development. ----
$demoSim = defined('DP_DEMO_PAYMENT') && DP_DEMO_PAYMENT && !empty($order['is_demo']);
if ($demoSim && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['demo_sim'])) {
    $sim = (string)$_POST['demo_sim'];
    if (!hcCsrfCheck((string)($_POST['csrf'] ?? ''))) $msg = ['err', 'Sesi formulir kedaluwarsa.'];
    else {
        try {
            require_once __DIR__ . '/includes/payments.php';
            if ($sim === 'berhasil') { payChangeStatus($pdo, (int)$pay['id'], 'Lunas', ['catatan' => 'SIMULASI DEMO: pembayaran berhasil', 'demo_sim' => true, 'jumlah_dibayar' => (float)$order['total_bayar']]); $msg = ['ok', 'Simulasi: pembayaran berhasil (Lunas).']; }
            elseif ($sim === 'gagal' || $sim === 'kedaluwarsa') { payChangeStatus($pdo, (int)$pay['id'], 'Gagal', ['catatan' => 'SIMULASI DEMO: ' . ($sim === 'gagal' ? 'pembayaran gagal' : 'pembayaran kedaluwarsa')]); $msg = ['ok', 'Simulasi: pembayaran ' . ($sim === 'gagal' ? 'gagal' : 'kedaluwarsa') . '.']; }
            elseif ($sim === 'menunggu') { $msg = ['ok', 'Simulasi: pembayaran tetap menunggu.']; }
        } catch (Throwable $e) { $msg = ['err', $e->getMessage()]; }
    }
    $_SESSION['bayar_flash'] = $msg; header('Location: bayar.php?id=' . $orderId); exit;
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $msg = null;
    if (!hash_equals($_SESSION['bayar_csrf'], (string)($_POST['csrf'] ?? ''))) {
        $msg = ['err', 'Sesi formulir kedaluwarsa. Muat ulang halaman lalu coba lagi.'];
    } elseif (!$canUpload) {
        $msg = ['err', 'Pembayaran ini sudah tidak dapat diubah.'];
    } else {
        $f = $_FILES['bukti'] ?? null;
        if (!$f || ($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) $msg = ['err', 'Pilih foto/screenshot bukti pembayaran terlebih dahulu.'];
        elseif (in_array($f['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) || $f['size'] > BUKTI_MAX) $msg = ['err', 'Ukuran file terlalu besar. Maksimal 2 MB.'];
        elseif ($f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) $msg = ['err', 'Upload gagal. Silakan coba lagi.'];
        else {
            $info = @getimagesize($f['tmp_name']);
            $extMap = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
            $mime = $info['mime'] ?? '';
            if (!$info || !isset($extMap[$mime])) $msg = ['err', 'Format file tidak didukung. Gunakan JPG, PNG, atau WEBP.'];
            elseif ($info[0] > 6000 || $info[1] > 12000) $msg = ['err', 'Dimensi gambar terlalu besar.'];
            else {
                if (!is_dir($buktiDir)) @mkdir($buktiDir, 0755, true);
                $name = 'bk_' . $orderId . '_' . bin2hex(random_bytes(8)) . '.' . $extMap[$mime];
                if (!@move_uploaded_file($f['tmp_name'], $buktiDir . '/' . $name)) {
                    $msg = ['err', 'Bukti belum bisa disimpan. Pastikan folder uploads/bukti dapat ditulis.'];
                } else {
                    $old = (string)($pay['bukti'] ?? '');
                    $pdo->prepare('UPDATE payments SET bukti = ?, bukti_at = NOW(), catatan = ? WHERE id = ?')
                        ->execute([$name, 'Bukti pembayaran ' . ($pay['channel'] ?? '') . ' dikirim pelanggan, menunggu konfirmasi admin', $pay['id']]);
                    if ($old !== '' && preg_match('/^[A-Za-z0-9_.-]+$/', $old) && is_file($buktiDir . '/' . $old)) @unlink($buktiDir . '/' . $old);
                    if (function_exists('shopNotifyOrder')) shopNotifyOrder($pdo, (int)$order['id_user'], (int)$orderId, 'pembayaran_bukti', 'Bukti pembayaran diterima',
                        'Bukti pembayaran pesanan ' . $order['kode_pesanan'] . ' sudah kami terima dan sedang menunggu verifikasi.', 'bayar.php?id=' . (int)$orderId);
                    shopAdminNotify($pdo, $orderId, 'pembayaran', 'Bukti pembayaran masuk',
                        $order['nama_penerima'] . ' mengirim bukti pembayaran ' . ($pay['channel'] ?? '') . ' untuk ' . $order['kode_pesanan'] . ' (Rp ' . number_format((float)$order['total_bayar'], 0, ',', '.') . '). Cek di menu Pembayaran.',
                        'pembayaran.php?q=' . urlencode($order['kode_pesanan']));
                    $msg = ['ok', 'Bukti pembayaran terkirim. Admin akan memverifikasi dan memproses pesananmu secepatnya.'];
                }
            }
        }
    }
    $_SESSION['bayar_flash'] = $msg;
    header('Location: bayar.php?id=' . $orderId);
    exit;
}
$total = (float)$order['total_bayar'];
$hasBukti = !empty($pay['bukti']);
$placeholder = $ch && shopPaymentIsPlaceholder($ch);
$base = ''; $activeNav = '';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pembayaran <?= htmlspecialchars($order['kode_pesanan']) ?> — Djakarta Parfum</title>
    <?php require __DIR__ . '/includes/head_icons.php'; ?>
    <link href="assets/vendor/bootstrap/bootstrap.min.css" rel="stylesheet">
    <link href="assets/vendor/bootstrap-icons/bootstrap-icons.css" rel="stylesheet">
    <link href="assets/tokens.css" rel="stylesheet">
    <link href="assets/shop.css" rel="stylesheet">
    <style>
        body{background:#f2f0eb;color:#211e1a;font-family:system-ui,-apple-system,"Segoe UI",Roboto,sans-serif}
        .pay-wrap{max-width:640px;margin:0 auto;padding:22px 16px 60px}
        .pay-card{background:#fff;border:1px solid #dfd9cc;border-radius:20px;padding:20px;margin-bottom:16px;box-shadow:0 8px 24px rgba(17,16,15,.06)}
        .pay-title{font-weight:800;font-size:1.25rem;color:#11100f;margin:0 0 4px}
        .pay-sub{color:#6f665a;font-size:.88rem;margin:0}
        .amount-box{background:linear-gradient(135deg,#1b1917,#11100f);color:#fff;border-radius:16px;padding:16px 18px;margin:16px 0;display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap}
        .amount-box small{opacity:.8;display:block;font-size:.76rem}
        .amount-box b{font-size:1.5rem;letter-spacing:.3px}
        .copy-btn{border:1.5px solid rgba(255,255,255,.5);background:rgba(255,255,255,.12);color:#fff;border-radius:10px;padding:6px 12px;font-size:.78rem;font-weight:700;cursor:pointer}
        .dest{border:1.5px dashed #c2a572;border-radius:16px;padding:14px 16px;background:#f8f7f5;display:flex;gap:14px;align-items:center}
        .dest .ico{width:46px;height:46px;border-radius:14px;background:#1b1917;color:#fff;display:flex;align-items:center;justify-content:center;font-size:1.3rem;flex:none}
        .dest .num{font-size:1.25rem;font-weight:800;letter-spacing:1px;word-break:break-all}
        .dest .an{font-size:.82rem;color:#6f665a}
        .copy-dark{border:1.5px solid #d4ccbd;background:#fff;color:#1b1917;border-radius:10px;padding:6px 12px;font-size:.78rem;font-weight:700;cursor:pointer;margin-left:auto;flex:none}
        .steps{padding-left:1.1rem;margin:12px 0 0;font-size:.88rem;color:#393630}
        .steps li{margin-bottom:6px}
        .badge-st{display:inline-flex;align-items:center;gap:6px;border-radius:999px;padding:5px 12px;font-size:.78rem;font-weight:800}
        .st-Menunggu{background:#f0ede7;color:#383530}.st-Lunas{background:#dff5e4;color:#1f6b36}.st-Gagal{background:#fde3e0;color:#a32a1e}
        .warn{background:#f0ede7;border:1px solid #ccc2ae;color:#312f2a;border-radius:12px;padding:10px 12px;font-size:.82rem;margin-top:12px;display:flex;gap:8px}
        .up-zone{border:2px dashed #c2a572;border-radius:16px;padding:18px;text-align:center;background:#f8f7f5;cursor:pointer}
        .up-zone img{max-width:100%;max-height:220px;border-radius:12px;margin-top:10px}
        .btn-brown{background:#1b1917;color:#fff;border:0;border-radius:14px;padding:12px 18px;font-weight:800;width:100%}
        .btn-brown:disabled{opacity:.5}
        .btn-line{display:block;text-align:center;border:1.5px solid #d4ccbd;color:#1b1917;border-radius:14px;padding:11px;font-weight:700;text-decoration:none;background:#fff}
        .bukti-thumb{max-width:160px;border-radius:12px;border:1px solid #dfd9cc}
    </style>
</head>
<body>
<?php include 'includes/navbar.php'; ?>
<main class="pay-wrap">
    <?php if ($flash): ?><div class="alert alert-<?= $flash[0] === 'ok' ? 'success' : 'danger' ?>"><?= htmlspecialchars($flash[1]) ?></div><?php endif; ?>

    <div class="pay-card">
        <div class="d-flex justify-content-between align-items-start gap-2 flex-wrap">
            <div>
                <h1 class="pay-title">Pembayaran <?= htmlspecialchars($pay['channel'] ?? '') ?></h1>
                <p class="pay-sub">Pesanan <b><?= htmlspecialchars($order['kode_pesanan']) ?></b> · <?= htmlspecialchars($pay['metode']) ?></p>
            </div>
            <span class="badge-st st-<?= htmlspecialchars($payStatus) ?>"><?= $payStatus === 'Menunggu' ? ($hasBukti ? 'Menunggu verifikasi' : 'Belum dibayar') : htmlspecialchars($payStatus) ?></span>
        </div>

        <div class="amount-box">
            <div><small>Total yang harus dibayar</small><b id="amt">Rp <?= number_format($total, 0, ',', '.') ?></b></div>
            <button type="button" class="copy-btn" data-copy="<?= (int)$total ?>"><i class="bi bi-clipboard"></i> Salin nominal</button>
        </div>

        <?php if ((float)($order['voucher_discount'] ?? 0) > 0): ?>
            <div class="pay-sub mb-2"><i class="bi bi-ticket-perforated"></i> Sudah termasuk voucher <b><?= htmlspecialchars((string)$order['voucher_code']) ?></b> (&minus;Rp <?= number_format((float)$order['voucher_discount'], 0, ',', '.') ?>)</div>
        <?php endif; ?>
        <?php if ($demoSim && $payStatus === 'Menunggu' && !$cancelled): ?>
            <form method="post" class="p-3 mb-3" style="border:2px dashed #e6c55a;background:#fff8e1;border-radius:14px">
                <input type="hidden" name="csrf" value="<?= htmlspecialchars(hcCsrfToken()) ?>"><input type="hidden" name="id" value="<?= (int)$orderId ?>">
                <div class="fw-bold mb-1">SIMULASI PEMBAYARAN (DEMO)</div>
                <div class="small mb-2">Hanya untuk pengujian. Tidak ada uang sungguhan; hanya mengubah status pesanan demo ini.</div>
                <div class="d-flex flex-wrap gap-2"><button class="btn btn-success btn-sm" name="demo_sim" value="berhasil">Berhasil</button><button class="btn btn-secondary btn-sm" name="demo_sim" value="menunggu">Menunggu</button><button class="btn btn-danger btn-sm" name="demo_sim" value="gagal">Gagal</button><button class="btn btn-warning btn-sm" name="demo_sim" value="kedaluwarsa">Kedaluwarsa</button></div>
            </form>
        <?php endif; ?>
        <?php if ($payStatus === 'Lunas'): ?>
            <div class="alert alert-success mb-0"><i class="bi bi-check-circle-fill"></i> Pembayaran sudah dikonfirmasi. Pesananmu sedang diproses.</div>
        <?php elseif ($payStatus === 'Gagal' || $cancelled): ?>
            <div class="alert alert-danger mb-0"><i class="bi bi-x-circle-fill"></i> <?= $cancelled ? 'Pesanan ini dibatalkan.' : 'Pembayaran ditolak/gagal. Hubungi kami bila kamu sudah membayar.' ?></div>
        <?php elseif ($ch && $ch['group'] === 'QRIS'): $qr = qrisForOrder($pdo, $order, $pay) ?? shopQrisInfo($total, $order['kode_pesanan'], false); ?>
            <div class="qris-card">
                <div class="qris-logo"><i class="bi bi-qr-code-scan"></i> QRIS <small>Scan &amp; bayar dengan e-wallet / m-banking</small></div>
                <div class="qris-box" id="qrisBox">
                    <?php if ($qr['mode'] === 'image'): ?><img src="<?= htmlspecialchars($qr['image']) ?>" alt="Barcode QRIS <?= htmlspecialchars($ch['nama']) ?>"><?php endif; ?>
                </div>
                <div class="qris-name"><?= htmlspecialchars(($qr['name'] ?? '') !== '' ? $qr['name'] : $ch['nama']) ?></div>
                <div class="qris-amt">Rp <?= number_format($total, 0, ',', '.') ?></div>
                <div class="qris-actions">
                    <a href="#" id="qrisDl" download="QRIS-<?= htmlspecialchars($order['kode_pesanan']) ?>.png"><i class="bi bi-download"></i> Simpan barcode</a>
                </div>
                <?php if ($qr['mode'] === 'dynamic'): ?>
                    <div class="qris-demo" style="background:#eef9f0;border-color:#bfe3c8;color:#1f6b36"><i class="bi bi-check-circle-fill"></i> <b>QRIS dinamis.</b> Nominal <b>Rp <?= number_format($total, 0, ',', '.') ?></b> sudah terisi otomatis<?= !empty($qr['nmid']) ? ' · NMID ' . htmlspecialchars($qr['nmid']) : '' ?>.
                        <?php if (!empty($qr['auto_confirm'])): ?>Pembayaran dikonfirmasi otomatis setelah notifikasi provider diterima; bukti tetap dapat diunggah bila status belum berubah.<?php else: ?>Pembayaran tetap berstatus <b>menunggu verifikasi</b> sampai admin mengonfirmasi bukti pembayaranmu.<?php endif; ?>
                        <?php if (!empty($qr['expires_at'])): ?> Berlaku sampai <?= htmlspecialchars(date('d M Y, H.i', strtotime($qr['expires_at']))) ?>.<?php endif; ?></div>
                <?php endif; ?>
                <?php if ($qr['mode'] === 'demo'): ?>
                    <div class="qris-demo"><i class="bi bi-exclamation-triangle-fill"></i> <b>Barcode contoh.</b> QRIS toko belum dipasang, jadi barcode ini belum bisa dibayar. Hubungi toko sebelum membayar.</div>
                <?php elseif ($qr['mode'] === 'image'): ?>
                    <div class="qris-demo" style="background:#eef6ff;border-color:#c9def5;color:#1d4f86"><i class="bi bi-info-circle-fill"></i> Barcode ini tidak memuat nominal. Masukkan nominal <b>tepat Rp <?= number_format($total, 0, ',', '.') ?></b> saat membayar.</div>
                <?php endif; ?>
            </div>
            <ol class="steps">
                <li>Buka aplikasi e-wallet (OVO, DANA, GoPay, ShopeePay, LinkAja) atau m-banking, pilih <b>Scan / Bayar</b>.</li>
                <li>Arahkan kamera ke barcode di atas<?= $qr['mode'] === 'dynamic' ? ' (nominal terisi otomatis)' : '' ?>, pastikan nominal <b>tepat Rp <?= number_format($total, 0, ',', '.') ?></b>.</li>
                <li>Selesaikan pembayaran, lalu simpan screenshot bukti.</li>
                <li>Unggah bukti di bawah ini. Admin memverifikasi lalu pesananmu diproses.</li>
            </ol>
            <?php if ($qr['mode'] !== 'image'): ?>
            <script src="assets/qrcode.js"></script>
            <script>
            (function(){
                var box=document.getElementById('qrisBox'),dl=document.getElementById('qrisDl');
                try{
                    var q=qrcode(0,'M'); q.addData(<?= json_encode($qr['payload']) ?>); q.make();
                    var url=q.createDataURL(8,4);
                    box.innerHTML='<img alt="Barcode QRIS" src="'+url+'">'; dl.href=url;
                }catch(e){ box.textContent='Barcode gagal dibuat. Muat ulang halaman.'; dl.style.display='none'; }
            })();
            </script>
            <?php else: ?>
            <script>document.getElementById('qrisDl').href=<?= json_encode($qr['image']) ?>;</script>
            <?php endif; ?>
        <?php elseif ($ch): ?>
            <div class="dest">
                <div class="ico"><i class="bi <?= htmlspecialchars($ch['icon']) ?>"></i></div>
                <div style="min-width:0">
                    <div class="an"><?= $isBank ? 'Rekening ' : 'Nomor ' ?><?= htmlspecialchars($ch['label']) ?></div>
                    <div class="num" id="destNum"><?= htmlspecialchars($ch['tujuan']) ?></div>
                    <div class="an">a.n. <?= htmlspecialchars($ch['nama']) ?></div>
                </div>
                <button type="button" class="copy-dark" data-copy="<?= htmlspecialchars(str_replace(' ', '', $ch['tujuan'])) ?>"><i class="bi bi-clipboard"></i> Salin</button>
            </div>
            <?php if ($placeholder): ?>
                <div class="warn"><i class="bi bi-exclamation-triangle-fill"></i><span><b>Nomor tujuan masih contoh.</b> Jangan transfer dulu — konfirmasi nomor resmi toko lebih dulu.</span></div>
            <?php endif; ?>
            <ol class="steps">
                <li>Buka aplikasi <?= htmlspecialchars($ch['label']) ?><?= $isBank ? ' / m-banking' : '' ?> lalu pilih <?= $isBank ? 'transfer ke rekening di atas' : 'kirim uang ke nomor di atas' ?>.</li>
                <li>Masukkan nominal <b>tepat Rp <?= number_format($total, 0, ',', '.') ?></b>.</li>
                <li>Simpan screenshot / foto bukti, lalu unggah di bawah ini.</li>
                <li>Admin memverifikasi, lalu pesananmu otomatis diproses.</li>
            </ol>
        <?php endif; ?>
    </div>

    <?php if ($canUpload): ?>
    <form class="pay-card" method="POST" enctype="multipart/form-data" id="buktiForm">
        <h2 class="pay-title" style="font-size:1.05rem"><i class="bi bi-receipt"></i> Bukti Pembayaran</h2>
        <p class="pay-sub mb-3">JPG, PNG, atau WEBP · maksimal 2 MB.</p>
        <?php if ($hasBukti): ?>
            <div class="mb-3"><div class="pay-sub mb-1">Bukti terkirim <?= htmlspecialchars(date('d M Y, H:i', strtotime($pay['bukti_at']))) ?> — kamu bisa menggantinya:</div>
                <img class="bukti-thumb" src="uploads/bukti/<?= htmlspecialchars($pay['bukti']) ?>" alt="Bukti pembayaran"></div>
        <?php endif; ?>
        <input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['bayar_csrf']) ?>">
        <input type="hidden" name="id" value="<?= $orderId ?>">
        <input type="hidden" name="MAX_FILE_SIZE" value="<?= BUKTI_MAX ?>">
        <input type="file" name="bukti" id="bukti" accept="image/jpeg,image/png,image/webp" hidden>
        <div class="up-zone" id="zone"><i class="bi bi-cloud-arrow-up" style="font-size:1.8rem;color:#1b1917"></i><div class="fw-bold">Pilih foto bukti pembayaran</div><div class="pay-sub" id="fname">Ketuk untuk memilih file</div><div id="prev"></div></div>
        <button class="btn-brown mt-3" id="sendBtn" type="submit" disabled><i class="bi bi-send-check"></i> <?= $hasBukti ? 'Ganti Bukti' : 'Kirim Bukti Pembayaran' ?></button>
    </form>
    <?php elseif ($hasBukti && $payStatus !== 'Gagal'): ?>
    <div class="pay-card"><div class="pay-sub mb-2">Bukti pembayaran yang kamu kirim:</div><img class="bukti-thumb" src="uploads/bukti/<?= htmlspecialchars($pay['bukti']) ?>" alt="Bukti pembayaran"></div>
    <?php endif; ?>

    <div class="d-grid gap-2">
        <a class="btn-line" href="user/riwayat_pesanan.php#order-<?= $orderId ?>"><i class="bi bi-clock-history"></i> Lihat Riwayat Pesanan</a>
        <a class="btn-line" href="katalog.php"><i class="bi bi-bag"></i> Lanjut Belanja</a>
    </div>
</main>
<script>
document.querySelectorAll('[data-copy]').forEach(function(b){b.addEventListener('click',function(){
    var v=b.dataset.copy,done=function(){var o=b.innerHTML;b.innerHTML='<i class="bi bi-check2"></i> Tersalin';setTimeout(function(){b.innerHTML=o},1400)};
    if(navigator.clipboard&&window.isSecureContext){navigator.clipboard.writeText(v).then(done)}else{var t=document.createElement('textarea');t.value=v;document.body.appendChild(t);t.select();try{document.execCommand('copy');done()}catch(e){}t.remove()}
})});
(function(){var f=document.getElementById('bukti');if(!f)return;var z=document.getElementById('zone'),n=document.getElementById('fname'),p=document.getElementById('prev'),s=document.getElementById('sendBtn');
z.addEventListener('click',function(){f.click()});
f.addEventListener('change',function(){var x=f.files&&f.files[0];s.disabled=true;p.innerHTML='';if(!x){n.textContent='Ketuk untuk memilih file';return}
 if(['image/jpeg','image/png','image/webp'].indexOf(x.type)<0){n.textContent='Format harus JPG, PNG, atau WEBP.';n.style.color='#b3392c';f.value='';return}
 if(x.size><?= BUKTI_MAX ?>){n.textContent='Ukuran '+(x.size/1048576).toFixed(1)+' MB — maksimal 2 MB.';n.style.color='#b3392c';f.value='';return}
 n.style.color='';n.textContent=x.name;var r=new FileReader();r.onload=function(e){p.innerHTML='<img alt="" src="'+e.target.result+'">'};r.readAsDataURL(x);s.disabled=false;});})();
</script>
<?php include 'footer.php'; ?>
</body>
</html>
