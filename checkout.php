<?php
/**
 * Checkout Djakarta Parfum.
 * - Data pelanggan (nama, HP, email) diisi otomatis dari akun yang sedang login (tidak pernah dari akun lain).
 * - Pengambilan: Ambil Sendiri (Pickup) atau Dikirim ke Alamat (alamat terstruktur; ongkir manual dari admin / dikonfirmasi toko).
 * - Pembayaran: COD dan QRIS aktif. Transfer bank / e-wallet lama tetap legacy (tidak ditampilkan di checkout).
 * - Semua harga, stok, ongkir, diskon dan total dihitung ulang di server di dalam transaksi database (nilai dari browser tidak dipercaya).
 * - Token sekali pakai + UNIQUE index mencegah pesanan ganda saat tombol diklik dua kali / halaman dikirim ulang.
 */
require_once 'includes/session.php';
require_once 'includes/db.php';
require_once 'includes/functions.php';
require_once 'includes/cart.php';
require_once 'includes/dp_account.php';
require_once 'includes/order_functions.php';
require_once 'includes/payment_config.php';
require_once 'includes/notify.php';
require_once 'includes/voucher.php';
if (!isset($_SESSION['user_id'])) {
    $back = 'checkout.php' . (!empty($_SERVER['QUERY_STRING']) ? '?' . $_SERVER['QUERY_STRING'] : '');
    header('Location: login.php?role=user&redirect=' . urlencode($back));
    exit;
}
$userId = (int)$_SESSION['user_id'];
$stmtUser = $pdo->prepare("SELECT * FROM user WHERE id_user = ?");
$stmtUser->execute([$userId]);
$currentUser = $stmtUser->fetch();
if (!$currentUser || ($currentUser['status'] ?? 'aktif') !== 'aktif') { header('Location: login.php?role=user'); exit; }

// --- "Beli Sekarang": ?beli=<produk>&varian=<id>&qty=n (item dihitung server; tidak menyentuh isi keranjang) ---
$buyNow = false;
if (isset($_GET['beli'])) {
    $pid = (int)$_GET['beli'];
    $vid = (int)($_GET['varian'] ?? 0) ?: null;
    $qty = max(1, min(99, (int)($_GET['qty'] ?? 1)));
    $it = cartBuildItem($pdo, cartLineKey($pid, $vid), $qty, []);
    $items = $it ? [$it] : [];
    $buyNow = true;
} else {
    $checkoutIds = $_SESSION['checkout_ids'] ?? null;
    $items = cartGetItems($pdo, $checkoutIds);
}
if (empty($items)) { header('Location: keranjang.php'); exit; }

$subtotal = cartTotal($items);
$totalQty = array_sum(array_column($items, 'qty'));
$allMethods = getShippingMethods($totalQty);
$pickupMethods = array_filter($allMethods, fn($m) => ($m['tipe'] ?? 'delivery') === 'pickup');
$deliveryMethods = array_filter($allMethods, fn($m) => ($m['tipe'] ?? 'delivery') !== 'pickup');
$pickupKey = array_key_first($pickupMethods);
$deliveryDefault = array_key_first($deliveryMethods);
$store = dpStore($pdo);
$pickupNote = trim((string)siteGet($pdo, 'pickup_note', ''));
$errors = [];
$loyaltyDiscount = 0.0;
$voucherNotice = null;

/** Ongkir (angka) + penanda "dikonfirmasi toko" untuk kunci metode yang dikirim browser — divalidasi terhadap daftar server. */
$shipInfo = function (?string $key) use ($allMethods): array {
    $m = $allMethods[(string)$key] ?? null;
    return $m ? ['biaya' => (float)$m['biaya'], 'konfirmasi' => !empty($m['konfirmasi'])] : ['biaya' => 0.0, 'konfirmasi' => false];
};

// --- AJAX voucher (item dihitung dari server) ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'voucher') {
    header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store');
    $ong = $shipInfo($_POST['ship_method'] ?? null)['biaya'];
    $out = ['ok' => false, 'message' => 'Permintaan tidak valid.', 'kode' => '', 'nama' => '', 'diskon' => 0, 'subtotal' => $subtotal, 'ongkir' => $ong, 'total' => max(0, $subtotal + $ong)];
    if (!hcCsrfCheck((string)($_POST['csrf'] ?? ''))) $out['message'] = 'Sesi kedaluwarsa. Muat ulang halaman lalu coba lagi.';
    elseif (($_POST['op'] ?? '') === 'remove') { unset($_SESSION['checkout_voucher']); $out['ok'] = true; $out['message'] = 'Voucher dilepas.'; }
    elseif (($_POST['op'] ?? '') === 'apply') {
        $r = voucherValidate($pdo, (string)($_POST['kode'] ?? ''), $userId, (float)$subtotal, false, $loyaltyDiscount);
        $out['ok'] = $r['ok']; $out['message'] = $r['message'];
        if ($r['ok']) {
            $_SESSION['checkout_voucher'] = $r['voucher']['kode'];
            $sum = voucherSummary((float)$subtotal, $ong, $r['discount']);
            $out['kode'] = $r['voucher']['kode']; $out['nama'] = $r['voucher']['nama']; $out['diskon'] = $sum['diskon_voucher']; $out['total'] = $sum['total'];
        } else unset($_SESSION['checkout_voucher']);
    }
    echo json_encode($out, JSON_UNESCAPED_UNICODE); exit;
}

$appliedVoucher = null; $appliedDiscount = 0.0;
$postedVoucher = $_SERVER['REQUEST_METHOD'] === 'POST' ? voucherNormalizeCode((string)($_POST['voucher_kode'] ?? '')) : voucherNormalizeCode((string)($_SESSION['checkout_voucher'] ?? ''));
if ($postedVoucher !== '') {
    $vr = voucherValidate($pdo, $postedVoucher, $userId, (float)$subtotal, false, $loyaltyDiscount);
    if ($vr['ok']) { $appliedVoucher = $vr['voucher']; $appliedDiscount = $vr['discount']; $_SESSION['checkout_voucher'] = $vr['voucher']['kode']; }
    else { unset($_SESSION['checkout_voucher']); $voucherNotice = $vr['message']; }
}

// Token checkout sekali pakai (anti double-submit).
if (empty($_SESSION['co_token'])) $_SESSION['co_token'] = bin2hex(random_bytes(16));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = (string)($_POST['co_token'] ?? '');
    $sessTok = (string)($_SESSION['co_token'] ?? '');
    $isPickup = (($_POST['fulfillment'] ?? 'pickup') === 'pickup');
    $payKey = strtolower(trim((string)($_POST['metode_pembayaran'] ?? 'cod')));

    if (!hcCsrfCheck((string)($_POST['csrf'] ?? ''))) $errors[] = 'Sesi formulir kedaluwarsa. Muat ulang halaman lalu coba lagi.';

    // Pesanan dengan token yang sama sudah dibuat (klik ganda / kirim ulang) -> arahkan ke pesanan tersebut, jangan buat lagi.
    if (!$errors && $token !== '') {
        $dup = $pdo->prepare('SELECT id_order FROM orders WHERE checkout_token = ? AND id_user = ?'); $dup->execute([$token, $userId]);
        if ($did = $dup->fetchColumn()) { header('Location: pesanan_sukses.php?id=' . (int)$did); exit; }
    }
    if (!$errors && ($token === '' || !hash_equals($sessTok, $token))) $errors[] = 'Formulir ini sudah dikirim atau kedaluwarsa. Muat ulang halaman checkout.';

    // A. Informasi pelanggan
    $nama  = mb_substr(trim((string)($_POST['nama'] ?? '')), 0, 100);
    $hp    = dpNormalizePhone((string)($_POST['no_hp'] ?? ''));
    $email = trim((string)($_POST['email'] ?? ''));
    if (mb_strlen($nama) < 2) $errors[] = 'Nama lengkap wajib diisi.';
    if ($hp === '') $errors[] = 'Nomor telepon tidak valid. Gunakan 9–15 digit, contoh: 081234567890.';
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 120) $errors[] = 'Format email/Gmail tidak valid.';

    // C. Pengambilan + B. alamat
    $addr = ['provinsi' => null, 'kota' => null, 'kecamatan' => null, 'kelurahan' => null, 'kode_pos' => null, 'patokan' => null];
    $penerima = $nama; $noHpPenerima = $hp; $alamatText = '';
    $shipKey = $pickupKey;
    if ($isPickup) {
        if (!$pickupKey) $errors[] = 'Pengambilan di toko sedang tidak tersedia.';
        $alamatText = 'Ambil di toko (pickup)';
    } else {
        $shipKey = (string)($_POST['ship_method'] ?? $deliveryDefault);
        if (!isset($deliveryMethods[$shipKey])) { $errors[] = 'Metode pengiriman tidak tersedia.'; }
        $addrId = (int)($_POST['address_id'] ?? 0);
        try {
            if ($addrId > 0) {   // alamat tersimpan: SELALU dibaca dari database dan harus milik akun ini
                $ad = $pdo->prepare('SELECT * FROM user_addresses WHERE id = ? AND user_id = ?'); $ad->execute([$addrId, $userId]); $ad = $ad->fetch();
                if (!$ad) throw new RuntimeException('Alamat yang dipilih tidak ditemukan.');
                $clean = dpValidateAddress($ad);
            } else {
                $clean = dpValidateAddress(['penerima' => $_POST['penerima'] ?? $nama, 'no_hp' => $_POST['penerima_hp'] ?? $hp] + $_POST);
            }
            $penerima = $clean['penerima']; $noHpPenerima = $clean['no_hp'];
            foreach ($addr as $k => $_) $addr[$k] = $clean[$k] !== '' ? $clean[$k] : null;
            $alamatText = dpFormatAddress($clean);
            if (empty($errors) && $addrId === 0 && !empty($_POST['simpan_alamat'])) {
                dpSaveAddress($pdo, $userId, $clean + ['label' => $_POST['label_alamat'] ?? 'Rumah', 'is_default' => 0]);
            }
        } catch (RuntimeException $ex) { $errors[] = $ex->getMessage(); }
    }

    // Metode pembayaran: COD atau QRIS (channel lain legacy, tidak ditawarkan di checkout).
    if (!in_array($payKey, ['cod', 'qris'], true)) $errors[] = 'Metode pembayaran tidak tersedia.';
    $payChannel = shopPaymentChannel($payKey);
    if (!$payChannel) $errors[] = 'Metode pembayaran belum dikonfigurasi.';
    $payMethodLabel = shopPaymentOrderLabel($payKey);
    $payChannelKey = $payKey === 'qris' ? 'qris' : null;

    $catatan = mb_substr(trim((string)($_POST['catatan'] ?? '')), 0, 200);

    if (empty($errors)) {
        $si = $shipInfo($shipKey);
        $ongkir = $isPickup ? 0.0 : $si['biaya'];
        $ongkirOk = ($isPickup || !$si['konfirmasi']) ? 1 : 0;
        $label = $allMethods[$shipKey]['label'];
        $voucherRow = null; $voucherDiscount = 0.0;
        $kode = generateOrderCode();
        try {
            $pdo->beginTransaction();
            // Kunci & cek ulang stok/varian di database (per varian SKU atau per produk).
            $locked = [];
            foreach ($items as $idx => $it) {
                if (!empty($it['variant_id'])) {
                    try { $locked[$idx] = dpResolveVariant($pdo, (int)$it['id'], (int)$it['variant_id'], (int)$it['qty'], true); }
                    catch (InvalidArgumentException $ex) { throw new Exception('Stok "' . $it['nama'] . '" tidak mencukupi lagi atau varian sudah tidak tersedia.'); }
                } else {
                    $cek = $pdo->prepare("SELECT IF(is_active = 1 AND tersedia = 1 AND deleted_at IS NULL, stok, 0) FROM products WHERE id = ? FOR UPDATE");
                    $cek->execute([$it['id']]);
                    if ((int)$cek->fetchColumn() < $it['qty']) throw new Exception('Stok "' . $it['nama'] . '" tidak mencukupi lagi.');
                }
            }
            $total = $subtotal + $ongkir;
            if ($postedVoucher !== '') {
                $vr = voucherValidate($pdo, $postedVoucher, $userId, (float)$subtotal, true, $loyaltyDiscount);
                if (!$vr['ok']) throw new Exception('Voucher tidak dapat digunakan: ' . $vr['message']);
                $voucherRow = $vr['voucher']; $voucherDiscount = $vr['discount'];
                $total = max(0.0, $subtotal - $voucherDiscount + $ongkir);
            }
            $cols = ['id_user' => $userId, 'kode_pesanan' => $kode, 'nama_penerima' => $penerima, 'no_hp' => $noHpPenerima, 'email_pemesan' => $email,
                'alamat_pengiriman' => $alamatText, 'metode_pengiriman' => $shipKey, 'label_pengiriman' => $label, 'ongkir' => $ongkir, 'ongkir_dikonfirmasi' => $ongkirOk,
                'metode_pembayaran' => $payMethodLabel, 'catatan' => $catatan !== '' ? $catatan : null, 'subtotal_produk' => $subtotal, 'total_bayar' => $total,
                'status' => 'Menunggu', 'tipe_pesanan' => $isPickup ? 'pickup' : 'delivery', 'checkout_token' => $token,
                'provinsi' => $addr['provinsi'], 'kota' => $addr['kota'], 'kecamatan' => $addr['kecamatan'], 'kelurahan' => $addr['kelurahan'], 'kode_pos' => $addr['kode_pos'], 'patokan' => $addr['patokan']];
            if (defined('DP_DEMO_PAYMENT') && DP_DEMO_PAYMENT && shopColumnExists($pdo, 'orders', 'is_demo')) $cols['is_demo'] = 1;
            if ($voucherRow) { $cols['voucher_id'] = (int)$voucherRow['id']; $cols['voucher_code'] = $voucherRow['kode']; $cols['voucher_discount'] = $voucherDiscount; }
            $pdo->prepare('INSERT INTO orders (`' . implode('`,`', array_keys($cols)) . '`) VALUES (' . implode(',', array_fill(0, count($cols), '?')) . ')')->execute(array_values($cols));
            $orderId = (int)$pdo->lastInsertId();
            if ($orderId <= 0) throw new Exception('Pesanan belum bisa diproses karena gangguan sistem. Silakan hubungi admin.');
            $stmtItem = $pdo->prepare("INSERT INTO order_items (id_order, id_produk, nama_produk, harga_satuan, qty, subtotal, id_variant, sku, varian_label, brand_nama, volume_ml, stok_dipotong, satuan_stok) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)");
            foreach ($items as $idx => $it) {
                $cost = isset($locked[$idx]) ? dpStockCost($locked[$idx], (int)$it['qty']) : (int)$it['qty'];
                $stmtItem->execute([$orderId, $it['id'], $it['nama_dasar'] . ($it['varian'] !== '' ? ' — ' . $it['varian'] : ''), $it['harga'], $it['qty'], $it['subtotal'],
                    $it['variant_id'] ?: null, $it['sku'], $it['varian'] !== '' ? $it['varian'] : null, $it['brand'] !== '' ? $it['brand'] : null, $it['volume_ml'], isset($locked[$idx]) ? $cost : 0, $it['stock_unit'] ?? 'pcs']);
                if (isset($locked[$idx])) dpVariantStockMove($pdo, (int)$it['variant_id'], -$cost, 'pesanan', 'order', $orderId, 'Checkout ' . $kode, null);
                else erpStockMove($pdo, (int)$it['id'], -(int)$it['qty'], 'pesanan', 'order', $orderId, 'Checkout ' . $kode, null);
            }
            erpOrderLog($pdo, $orderId, null, 'Menunggu', 'pelanggan', 'Pesanan dibuat (' . ($isPickup ? 'pickup' : 'dikirim') . ', ' . $payMethodLabel . ')');
            if ($voucherRow) voucherConsume($pdo, $voucherRow, $userId, $orderId, $voucherDiscount);
            // Status awal "Menunggu" (= Belum Dibayar). Lunas hanya setelah admin verifikasi (QRIS: bukti) atau terima uang (COD).
            $payNote = $payKey === 'qris'
                ? 'QRIS — scan barcode lalu unggah bukti pembayaran'
                : ($isPickup ? 'COD — bayar saat mengambil di toko' : 'COD — bayar saat barang diterima');
            $pdo->prepare("INSERT INTO payments (order_id, kode_pesanan, nama_pembayar, metode, channel, jumlah, status, catatan) VALUES (?,?,?,?,?,?,?,?)")
                ->execute([$orderId, $kode, $nama, $payMethodLabel, $payChannelKey, $total, 'Menunggu', $payNote]);
            // Profil pelanggan diperbarui hanya bila diminta, dan hanya untuk akun ini.
            if (!empty($_POST['update_profile'])) {
                $dupU = $pdo->prepare('SELECT COUNT(*) FROM user WHERE (email = ? OR no_hp = ?) AND id_user <> ?'); $dupU->execute([$email, $hp, $userId]);
                if ((int)$dupU->fetchColumn() === 0) $pdo->prepare('UPDATE user SET nama = ?, email = ?, no_hp = ? WHERE id_user = ?')->execute([$nama, $email, $hp, $userId]);
            }
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            if ($e instanceof PDOException) {
                error_log('Checkout gagal: ' . $e->getMessage());
                $errors[] = 'Pesanan belum bisa diproses karena gangguan sistem. Silakan coba lagi beberapa saat; jika masih gagal hubungi admin.';
            } else $errors[] = $e->getMessage() ?: 'Gagal memproses pesanan. Silakan coba lagi.';
        }
        if (empty($errors) && !empty($orderId)) {
            // Keranjang baru dikosongkan SETELAH pesanan tersimpan (bila gagal, keranjang tetap utuh).
            if (!$buyNow) foreach ($items as $it) cartRemove($it['key']);
            try { erpEnsureShipment($pdo, $orderId); } catch (Throwable $e) { error_log('shipment: ' . $e->getMessage()); }
            shopOrderStatusNotify($pdo, $orderId, 'Menunggu');
            shopNotifyAdminNewOrder($pdo, $orderId);
            unset($_SESSION['checkout_ids'], $_SESSION['checkout_voucher']);
            $_SESSION['co_token'] = bin2hex(random_bytes(16));
            header('Location: pesanan_sukses.php?id=' . $orderId); exit;
        }
    }
}

// ---------- Tampilan ----------
$addresses = dpAddresses($pdo, $userId);
$v = fn($k, $d = '') => e($_POST[$k] ?? $d);
$selFul = $_POST['fulfillment'] ?? 'pickup';
$selShip = $_POST['ship_method'] ?? $deliveryDefault;
$selAddr = isset($_POST['address_id']) ? (int)$_POST['address_id'] : (int)($addresses[0]['id'] ?? 0);
$si0 = $shipInfo($selFul === 'pickup' ? $pickupKey : $selShip);
$ongkirNow = $selFul === 'pickup' ? 0.0 : $si0['biaya'];
$discNow = (float)$appliedDiscount;
$totalNow = max(0, $subtotal - $discNow + $ongkirNow);
$formAction = $buyNow ? 'checkout.php?' . http_build_query(['beli' => $_GET['beli'], 'varian' => $_GET['varian'] ?? '', 'qty' => $_GET['qty'] ?? 1]) : 'checkout.php';
$base = ''; $activeNav = '';
dpPageStart($pdo, ['title' => 'Checkout']);
?>
<div class="dp-wrap">
  <nav class="dp-crumb" aria-label="Breadcrumb"><a href="index.php">Beranda</a><span>›</span><a href="keranjang.php">Keranjang</a><span>›</span>Checkout</nav>
  <ol class="dp-steps" aria-label="Langkah"><li class="on" data-n="1">Data &amp; Pengambilan</li><li class="on" data-n="2">Pembayaran &amp; Ringkasan</li><li data-n="3">Selesai</li></ol>
  <?php foreach ($errors as $m): ?><div class="dp-alert err" role="alert"><?= e($m) ?></div><?php endforeach; ?>
  <?php if ($voucherNotice): ?><div class="dp-alert info"><?= e($voucherNotice) ?></div><?php endif; ?>
  <form method="post" action="<?= e($formAction) ?>" class="dp-two" id="coForm" novalidate>
    <input type="hidden" name="csrf" value="<?= e(hcCsrfToken()) ?>"><input type="hidden" name="co_token" value="<?= e($_SESSION['co_token']) ?>">
    <div>
      <section class="dp-box" style="margin-bottom:16px"><h3>1. Informasi Pelanggan</h3>
        <p class="dp-card-meta" style="margin-top:-4px">Terisi otomatis dari akun Anda. Boleh diperbarui bila perlu.</p>
        <div class="dp-field"><label for="c_nama">Nama lengkap</label><input class="dp-input" id="c_nama" name="nama" maxlength="100" required autocomplete="name" value="<?= $v('nama', $currentUser['nama']) ?>"></div>
        <div class="co-grid2">
          <div class="dp-field"><label for="c_hp">Nomor telepon</label><input class="dp-input" id="c_hp" name="no_hp" maxlength="20" inputmode="tel" required autocomplete="tel" value="<?= $v('no_hp', $currentUser['no_hp'] ?? '') ?>"></div>
          <div class="dp-field"><label for="c_email">Gmail / email</label><input class="dp-input" id="c_email" type="email" name="email" maxlength="120" required autocomplete="email" value="<?= $v('email', $currentUser['email'] ?? '') ?>"></div>
        </div>
        <label class="co-check"><input type="checkbox" name="update_profile" value="1" <?= !empty($_POST['update_profile']) ? 'checked' : '' ?>> Simpan perubahan ini ke profil saya</label>
      </section>

      <section class="dp-box" style="margin-bottom:16px"><h3>2. Pilihan Pengambilan Pesanan</h3>
        <label class="dp-opt-card"><input type="radio" name="fulfillment" value="pickup" <?= $selFul === 'pickup' ? 'checked' : '' ?> <?= $pickupKey ? '' : 'disabled' ?>><span><b>Ambil Sendiri (Pickup)</b><small>Ambil pesanan langsung di toko. Gratis ongkir.</small></span><em>Gratis</em></label>
        <label class="dp-opt-card"><input type="radio" name="fulfillment" value="delivery" <?= $selFul === 'delivery' ? 'checked' : '' ?> <?= $deliveryMethods ? '' : 'disabled' ?>><span><b>Dikirim ke Alamat</b><small>Pesanan diantar ke alamat Anda.</small></span></label>

        <div id="pickupBox" class="co-panel" hidden>
          <h4>Informasi Pengambilan</h4>
          <dl class="co-kv"><dt>Nama toko</dt><dd><?= e($store['nama']) ?></dd>
            <dt>Alamat toko</dt><dd><?= $store['address'] !== '' ? nl2br(e($store['address'])) : '<i>Alamat toko belum diisi admin. Hubungi toko untuk konfirmasi lokasi.</i>' ?></dd>
            <dt>Jam operasional</dt><dd><?= e($store['jam']) ?></dd>
            <dt>Kontak toko</dt><dd><?= $store['phone'] !== '' ? e($store['phone']) : ($store['wa'] !== '' ? 'WhatsApp ' . e($store['wa']) : '<i>Belum diisi admin</i>') ?></dd>
            <?php if ($pickupNote !== ''): ?><dt>Catatan</dt><dd><?= e($pickupNote) ?></dd><?php endif; ?></dl>
          <?php if (!empty($store['maps'])): ?><a class="dp-btn dp-btn-line" style="min-height:36px;padding:6px 12px" href="<?= e($store['maps']) ?>" target="_blank" rel="noopener">Lihat peta</a><?php endif; ?>
        </div>

        <div id="deliveryBox" class="co-panel" hidden>
          <h4>Alamat Pengiriman</h4>
          <?php foreach ($addresses as $a): ?>
          <label class="dp-opt-card"><input type="radio" name="address_id" value="<?= (int)$a['id'] ?>" <?= $selAddr === (int)$a['id'] ? 'checked' : '' ?>>
            <span><b><?= e($a['label']) ?> · <?= e($a['penerima']) ?></b><small><?= e($a['no_hp']) ?> — <?= e(dpFormatAddress($a)) ?><?= !empty($a['patokan']) ? ' (patokan: ' . e($a['patokan']) . ')' : '' ?></small></span><?= $a['is_default'] ? '<em>Utama</em>' : '' ?></label>
          <?php endforeach; ?>
          <label class="dp-opt-card"><input type="radio" name="address_id" value="0" <?= $selAddr === 0 ? 'checked' : '' ?>><span><b>+ Gunakan alamat baru</b><small>Isi formulir di bawah</small></span></label>
          <div id="newAddr" style="margin-top:10px">
            <div class="co-grid2">
              <div class="dp-field"><label for="a_pn">Nama penerima</label><input class="dp-input" id="a_pn" name="penerima" maxlength="120" value="<?= $v('penerima', $currentUser['nama']) ?>"></div>
              <div class="dp-field"><label for="a_ph">Telepon penerima</label><input class="dp-input" id="a_ph" name="penerima_hp" maxlength="20" inputmode="tel" value="<?= $v('penerima_hp', $currentUser['no_hp'] ?? '') ?>"></div>
              <div class="dp-field"><label for="a_prov">Provinsi</label><input class="dp-input" id="a_prov" name="provinsi" list="dpProv" maxlength="80" value="<?= $v('provinsi') ?>"></div>
              <div class="dp-field"><label for="a_kota">Kota / Kabupaten</label><input class="dp-input" id="a_kota" name="kota" maxlength="80" value="<?= $v('kota') ?>"></div>
              <div class="dp-field"><label for="a_kec">Kecamatan</label><input class="dp-input" id="a_kec" name="kecamatan" maxlength="80" value="<?= $v('kecamatan') ?>"></div>
              <div class="dp-field"><label for="a_kel">Kelurahan</label><input class="dp-input" id="a_kel" name="kelurahan" maxlength="80" value="<?= $v('kelurahan') ?>"></div>
              <div class="dp-field"><label for="a_pos">Kode pos</label><input class="dp-input" id="a_pos" name="kode_pos" maxlength="5" inputmode="numeric" pattern="[0-9]{5}" value="<?= $v('kode_pos') ?>"></div>
            </div>
            <datalist id="dpProv"><?php foreach (dpProvinces() as $pv): ?><option value="<?= e($pv) ?>"><?php endforeach; ?></datalist>
            <div class="dp-field"><label for="a_al">Alamat lengkap (jalan, nomor, RT/RW)</label><textarea class="dp-input" id="a_al" name="alamat" rows="2" maxlength="255"><?= $v('alamat') ?></textarea></div>
            <div class="dp-field"><label for="a_pt">Patokan rumah (opsional)</label><input class="dp-input" id="a_pt" name="patokan" maxlength="160" placeholder="Mis. sebelah warung, pagar hitam" value="<?= $v('patokan') ?>"></div>
            <label class="co-check"><input type="checkbox" name="simpan_alamat" value="1" <?= !empty($_POST['simpan_alamat']) ? 'checked' : '' ?>> Simpan alamat ini untuk transaksi selanjutnya <input class="dp-input" style="width:120px;padding:6px 10px" name="label_alamat" placeholder="Label" value="<?= $v('label_alamat', 'Rumah') ?>"></label>
          </div>
          <?php if (count($deliveryMethods) > 1): ?><h4 style="margin-top:14px">Layanan Pengiriman</h4>
            <?php foreach ($deliveryMethods as $k => $m): ?><label class="dp-opt-card"><input type="radio" name="ship_method" value="<?= e($k) ?>" data-fee="<?= (float)$m['biaya'] ?>" data-konf="<?= !empty($m['konfirmasi']) ? 1 : 0 ?>" <?= $selShip === $k ? 'checked' : '' ?>><span><b><?= e($m['label']) ?></b><small><?= e($m['deskripsi'] ?? '') ?> <?= e($m['estimasi'] ?? '') ?></small></span><em><?= !empty($m['konfirmasi']) ? 'Dikonfirmasi toko' : e(formatRupiah($m['biaya'])) ?></em></label><?php endforeach; ?>
          <?php elseif ($deliveryMethods): $k = array_key_first($deliveryMethods); $m = $deliveryMethods[$k]; ?>
            <input type="hidden" name="ship_method" value="<?= e($k) ?>" data-fee="<?= (float)$m['biaya'] ?>" data-konf="<?= !empty($m['konfirmasi']) ? 1 : 0 ?>">
            <div class="dp-note" style="margin-top:10px"><b>Ongkos kirim:</b> <?= !empty($m['konfirmasi']) ? 'akan dikonfirmasi oleh toko setelah pesanan diterima.' : e(formatRupiah($m['biaya'])) ?> <?= e(siteGet($pdo, 'ongkir_note', '')) ?></div>
          <?php endif; ?>
        </div>
        <div class="dp-field" style="margin-top:12px"><label for="ct">Catatan untuk penjual / kurir (opsional)</label><input class="dp-input" id="ct" name="catatan" maxlength="200" value="<?= $v('catatan') ?>"></div>
      </section>

      <section class="dp-box"><h3>3. Metode Pembayaran</h3>
        <label class="dp-opt-card"><input type="radio" name="metode_pembayaran" value="cod" checked><span><b>COD / Bayar di Tempat</b>
          <small>Delivery: bayar tunai saat barang diterima. Pickup: bayar saat mengambil barang di toko.</small>
          <small><b>Status awal: Belum Dibayar.</b> Dicatat lunas setelah toko menerima uangnya.</small></span></label>
        <label class="dp-opt-card"><input type="radio" name="metode_pembayaran" value="qris"><span><b>QRIS</b>
          <small>Scan barcode QRIS dengan e-wallet / m-banking (OVO, DANA, GoPay, ShopeePay, LinkAja, BCA, dll).</small>
          <small>Setelah transfer, unggah bukti di halaman pembayaran agar admin dapat memverifikasi.</small></span></label>
      </section>
    </div>

    <aside class="dp-box dp-sum" style="position:sticky;top:84px"><h3>Ringkasan Pesanan</h3>
      <?php foreach ($items as $n => $it): ?><div class="co-item">
        <img src="<?= e(dpImageUrl($it['gambar'])) ?>" alt="">
        <div><b><?= e($it['nama_dasar']) ?></b><?php if ($it['brand']): ?><small><?= e($it['brand']) ?></small><?php endif; ?>
          <small>Varian: <?= e($it['varian'] ?: '—') ?></small><small><?= (int)$it['qty'] ?> × <?= e(formatRupiah($it['harga'])) ?></small></div>
        <b><?= e(formatRupiah($it['subtotal'])) ?></b></div><?php endforeach; ?>
      <div class="dp-field" style="margin-top:12px"><label for="vk">Kode voucher</label><div style="display:flex;gap:8px"><input class="dp-input" id="vk" name="voucher_kode" value="<?= e($appliedVoucher['kode'] ?? ($_POST['voucher_kode'] ?? '')) ?>" maxlength="30" style="text-transform:uppercase"><button type="button" class="dp-btn dp-btn-line" id="vBtn" style="min-height:42px">Pakai</button></div><div class="hint" id="vMsg" role="status"><?= $appliedVoucher ? 'Voucher ' . e($appliedVoucher['kode']) . ' dipakai.' : '' ?></div></div>
      <dl><dt>Jumlah produk</dt><dd><?= (int)$totalQty ?> unit</dd><dt>Subtotal produk</dt><dd id="sSub"><?= e(formatRupiah($subtotal)) ?></dd>
        <dt>Ongkos pengiriman</dt><dd id="sShip"><?= $selFul === 'pickup' ? 'Gratis' : ($si0['konfirmasi'] ? 'Dikonfirmasi toko' : e(formatRupiah($ongkirNow))) ?></dd>
        <dt>Diskon</dt><dd id="sDisc">−<?= e(formatRupiah($discNow)) ?></dd><dt class="tot">TOTAL PEMBAYARAN</dt><dd class="tot" id="sTot"><?= e(formatRupiah($totalNow)) ?></dd></dl>
      <p class="dp-note" id="ongkirNote" hidden>Total belum termasuk ongkos kirim; toko akan mengonfirmasi ongkir sebelum pesanan diproses.</p>
      <dl class="co-meta"><dt>Pilihan pengambilan</dt><dd id="sFul"><?= $selFul === 'pickup' ? 'Pickup (ambil di toko)' : 'Dikirim ke alamat' ?></dd><dt>Metode pembayaran</dt><dd id="sPay">COD — Bayar di Tempat</dd><dt>Status pembayaran</dt><dd>Belum Dibayar</dd></dl>
      <button class="dp-btn dp-btn-dark dp-btn-block" type="submit" id="coSubmit" style="margin-top:14px">Konfirmasi &amp; Buat Pesanan</button>
      <p class="dp-card-meta" style="margin-top:8px">Harga, stok, ongkir, dan voucher diverifikasi ulang oleh server saat pesanan dibuat.</p>
    </aside>
  </form>
</div>
<style>
.dp-opt-card{display:flex;align-items:center;gap:12px;border:1px solid var(--dp-line);border-radius:10px;padding:12px 14px;margin-top:8px;cursor:pointer;background:#fff}.dp-opt-card:has(input:checked){border-color:var(--dp-gold);background:#fbf6ea}.dp-opt-card input{accent-color:#11100F;width:18px;height:18px}.dp-opt-card span{flex:1}.dp-opt-card small{display:block;color:var(--dp-muted);font-size:12.5px}.dp-opt-card em{font-style:normal;font-weight:700;white-space:nowrap}
.dp-opt-card.is-disabled{opacity:.6;cursor:not-allowed;background:#f4f1ea;border-style:dashed}.dp-opt-card.is-disabled *{cursor:not-allowed}
.co-grid2{display:grid;grid-template-columns:1fr 1fr;gap:0 12px}@media(max-width:620px){.co-grid2{grid-template-columns:1fr}}
.co-panel{margin-top:12px;padding:14px;border:1px solid var(--dp-line);border-radius:10px;background:#fcfaf5}.co-panel h4{margin:0 0 8px}
.co-kv,.co-meta{display:grid;grid-template-columns:130px 1fr;gap:6px 12px;margin:0 0 10px;font-size:14px}.co-kv dt,.co-meta dt{color:var(--dp-muted)}.co-kv dd,.co-meta dd{margin:0}
.co-meta{border-top:1px dashed var(--dp-line);padding-top:10px;margin-top:10px;grid-template-columns:1fr auto}.co-meta dd{text-align:right;font-weight:600}
.co-check{display:flex;gap:8px;align-items:center;font-size:14px;flex-wrap:wrap}
.co-item{display:grid;grid-template-columns:54px 1fr auto;gap:10px;align-items:center;padding:8px 0;border-bottom:1px solid var(--dp-line);font-size:13.5px}.co-item img{width:54px;height:64px;object-fit:contain;background:#EFE7DA;border-radius:6px}.co-item small{display:block;color:var(--dp-muted);font-size:12px}
</style>
<script>
document.addEventListener('DOMContentLoaded',function(){
  var f=document.getElementById('coForm'),sub=<?= json_encode((float)$subtotal) ?>,disc=<?= json_encode($discNow) ?>,csrf=f.csrf.value,money=DP.money,sending=false;
  function ful(){var r=f.querySelector('input[name=fulfillment]:checked');return r?r.value:'pickup'}
  function shipEl(){return f.querySelector('input[name=ship_method]:checked')||f.querySelector('input[type=hidden][name=ship_method]')}
  function upd(){var pk=ful()==='pickup',s=shipEl(),fee=pk||!s?0:parseFloat(s.dataset.fee||'0'),konf=!pk&&s&&s.dataset.konf==='1';
    document.getElementById('pickupBox').hidden=!pk;document.getElementById('deliveryBox').hidden=pk;
    document.getElementById('sShip').textContent=pk?'Gratis':(konf?'Dikonfirmasi toko':money(fee));document.getElementById('ongkirNote').hidden=!konf;
    document.getElementById('sDisc').textContent='−'+money(disc);document.getElementById('sTot').textContent=money(Math.max(0,sub-disc+fee));
    document.getElementById('sFul').textContent=pk?'Pickup (ambil di toko)':'Dikirim ke alamat';
    var pay=f.querySelector('input[name=metode_pembayaran]:checked');document.getElementById('sPay').textContent=pay&&pay.value==='qris'?'QRIS':'COD — Bayar di Tempat';
    var na=f.querySelector('input[name=address_id]:checked');document.getElementById('newAddr').style.display=(!na||na.value==='0')?'block':'none'}
  f.addEventListener('change',upd);upd();
  f.addEventListener('submit',function(e){if(sending){e.preventDefault();return}sending=true;var b=document.getElementById('coSubmit');b.disabled=true;b.textContent='Memproses pesanan…'}); // cegah klik ganda
  document.getElementById('vBtn').addEventListener('click',function(){var b=this,k=document.getElementById('vk').value.trim();if(!k){DP.toast('Masukkan kode voucher',1);return}b.classList.add('loading');
    var fd=new FormData();fd.append('action','voucher');fd.append('op','apply');fd.append('kode',k);fd.append('csrf',csrf);var s=shipEl();fd.append('ship_method',ful()==='pickup'?'':(s?s.value:''));
    fetch(location.href,{method:'POST',body:fd,credentials:'same-origin'}).then(function(r){return r.json()}).then(function(r){b.classList.remove('loading');document.getElementById('vMsg').textContent=r.message;disc=r.ok?r.diskon:0;upd()}).catch(function(){b.classList.remove('loading');DP.toast('Koneksi bermasalah',1)})});
});
</script>
<?php dpPageEnd($pdo); ?>
