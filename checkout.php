<?php
require_once 'includes/session.php';
require_once 'includes/db.php';
require_once 'includes/functions.php';
require_once 'includes/cart.php';
require_once 'includes/order_functions.php';
require_once 'includes/payment_config.php';
require_once 'includes/notify.php';
require_once 'includes/voucher.php';
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php?role=user&redirect=' . urlencode('checkout.php'));
    exit;
}
$stmtUser = $pdo->prepare("SELECT * FROM user WHERE id_user = ?");
$stmtUser->execute([$_SESSION['user_id']]);
$currentUser = $stmtUser->fetch();
if (!$currentUser) {
    header('Location: login.php?role=user');
    exit;
}
// --- "Beli Sekarang" langsung dari detail produk (tanpa lewat keranjang): ?beli=<produk>&varian=<id>&qty=n ---
$buyNow = false;
if (isset($_GET['beli'])) {
    $pid = (int)$_GET['beli'];
    $vid = (int)($_GET['varian'] ?? 0) ?: null;
    $qty = max(1, min(99, (int)($_GET['qty'] ?? 1)));
    $it = cartBuildItem($pdo, cartLineKey($pid, $vid), $qty, []);
    $items = $it ? [$it] : [];
    $buyNow = true;
} else {
    // --- Checkout dari item keranjang yang dipilih ---
    $checkoutIds = $_SESSION['checkout_ids'] ?? null;
    $items = cartGetItems($pdo, $checkoutIds);
}
if (empty($items)) {
    header('Location: keranjang.php');
    exit;
}
$subtotal = cartTotal($items);
$totalQty = array_sum(array_column($items, 'qty'));
$shippingMethods = getShippingMethods($totalQty);
$defaultShipping = array_key_first($shippingMethods);
$errors = [];
$userId = (int)$_SESSION['user_id'];
$loyaltyDiscount = 0.0;   // Loyalty nonaktif (FEATURE_LOYALTY=false). Bila aktif, isi dengan diskon loyalty agar voucher tidak digabung.
$voucherNotice = null;

/** Ongkir menurut metode pengiriman yang dikirim browser (divalidasi terhadap daftar server). */
$ongkirFor = function (?string $key) use ($shippingMethods, $defaultShipping): float {
    $k = isset($shippingMethods[(string)$key]) ? (string)$key : $defaultShipping;
    return (float)$shippingMethods[$k]['biaya'];
};

// --- Endpoint AJAX voucher (POST ke halaman ini; item pesanan dihitung ulang dari server, bukan dari browser) ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'voucher') {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    $ongkirNow = $ongkirFor($_POST['metode_pengiriman'] ?? null);
    $out = ['ok' => false, 'message' => 'Permintaan tidak valid.', 'kode' => '', 'nama' => '', 'diskon' => 0, 'subtotal' => $subtotal, 'ongkir' => $ongkirNow, 'total' => max(0, $subtotal + $ongkirNow)];
    if (!hcCsrfCheck((string)($_POST['csrf'] ?? ''))) {
        $out['message'] = 'Sesi kedaluwarsa. Muat ulang halaman lalu coba lagi.';
    } elseif (($_POST['op'] ?? '') === 'remove') {
        unset($_SESSION['checkout_voucher']);
        $out['ok'] = true; $out['message'] = 'Voucher dilepas.';
    } elseif (($_POST['op'] ?? '') === 'apply') {
        $r = voucherValidate($pdo, (string)($_POST['kode'] ?? ''), $userId, (float)$subtotal, false, $loyaltyDiscount);
        $out['ok'] = $r['ok']; $out['message'] = $r['message'];
        if ($r['ok']) {
            $_SESSION['checkout_voucher'] = $r['voucher']['kode'];
            $sum = voucherSummary((float)$subtotal, $ongkirNow, $r['discount']);
            $out['kode'] = $r['voucher']['kode']; $out['nama'] = $r['voucher']['nama'];
            $out['diskon'] = $sum['diskon_voucher']; $out['total'] = $sum['total'];
        } else {
            unset($_SESSION['checkout_voucher']);
        }
    }
    echo json_encode($out, JSON_UNESCAPED_UNICODE);
    exit;
}

// Voucher yang tersimpan di sesi divalidasi ulang setiap halaman dibuka (isi keranjang / syarat bisa berubah).
$appliedVoucher = null; $appliedDiscount = 0.0;
$postedVoucher = $_SERVER['REQUEST_METHOD'] === 'POST'
    ? voucherNormalizeCode((string)($_POST['voucher_kode'] ?? ''))
    : voucherNormalizeCode((string)($_SESSION['checkout_voucher'] ?? ''));
if ($postedVoucher !== '') {
    $vr = voucherValidate($pdo, $postedVoucher, $userId, (float)$subtotal, false, $loyaltyDiscount);
    if ($vr['ok']) { $appliedVoucher = $vr['voucher']; $appliedDiscount = $vr['discount']; $_SESSION['checkout_voucher'] = $vr['voucher']['kode']; }
    else { unset($_SESSION['checkout_voucher']); $voucherNotice = $vr['message']; }
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $namaPenerima = trim($_POST['nama_penerima'] ?? '');
    $noHp         = trim($_POST['no_hp'] ?? '');
    $alamat       = trim($_POST['alamat'] ?? '');
    $metodeKirim  = $_POST['metode_pengiriman'] ?? '';
    $catatan      = trim($_POST['catatan'] ?? '');
    $metodeBayar  = strtolower(trim((string)($_POST['metode_pembayaran'] ?? 'cod')));
    $payChannel   = shopPaymentChannel($metodeBayar);
    if (!hcCsrfCheck((string)($_POST['csrf'] ?? ''))) $errors[] = 'Sesi formulir kedaluwarsa. Muat ulang halaman lalu coba lagi.';
    if (!$namaPenerima) $errors[] = 'Nama penerima wajib diisi.';
    // Nomor HP: buang spasi/strip/titik/kurung, terima +62 / 62 / 0 di depan, 9-15 digit.
    $noHp = preg_replace('/[\s\-\.\(\)]+/', '', $noHp);
    if (preg_match('/^(\+62|62)(8\d+)$/', $noHp, $mm)) $noHp = '0' . $mm[2];
    if (!preg_match('/^\+?[0-9]{9,15}$/', $noHp)) $errors[] = 'Nomor HP tidak valid. Gunakan 9-15 digit, contoh: 081234567890.';
    if (!isset($shippingMethods[$metodeKirim])) $errors[] = 'Metode pengiriman tidak valid.';
    $isPickup = isset($shippingMethods[$metodeKirim]) && ($shippingMethods[$metodeKirim]['tipe'] ?? 'delivery') === 'pickup';
    if ($isPickup) $alamat = 'Ambil di toko (pickup/takeaway)';
    elseif (!$alamat) $errors[] = 'Alamat pengiriman wajib diisi.';
    if (!$payChannel || !empty($payChannel['legacy'])) $errors[] = 'Pilih metode pembayaran yang tersedia.';
    if (empty($errors)) {
        $ongkir = $shippingMethods[$metodeKirim]['biaya'];
        $label  = $shippingMethods[$metodeKirim]['label'];
        $total  = $subtotal + $ongkir;
        $voucherRow = null; $voucherDiscount = 0.0;
        $kode   = generateOrderCode();
        try {
            $pdo->beginTransaction();
            // Cek ulang stok & ketersediaan (terkunci FOR UPDATE) sebelum insert — per varian SKU atau per produk.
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
            // Voucher: validasi ulang DI DALAM transaksi dengan mengunci baris voucher (kuota & batas per pengguna aman dari checkout bersamaan).
            if ($postedVoucher !== '') {
                $vr = voucherValidate($pdo, $postedVoucher, $userId, (float)$subtotal, true, $loyaltyDiscount);
                if (!$vr['ok']) throw new Exception('Voucher tidak dapat digunakan: ' . $vr['message']);
                $voucherRow = $vr['voucher'];
                $voucherDiscount = $vr['discount'];
                $total = max(0.0, $subtotal - $voucherDiscount + $ongkir);   // tidak pernah negatif
            }
            $orderCols = ['id_user' => $userId, 'kode_pesanan' => $kode, 'nama_penerima' => $namaPenerima, 'no_hp' => $noHp,
                'alamat_pengiriman' => $alamat, 'metode_pengiriman' => $metodeKirim, 'label_pengiriman' => $label, 'ongkir' => $ongkir,
                'metode_pembayaran' => shopPaymentOrderLabel($metodeBayar), 'catatan' => $catatan, 'subtotal_produk' => $subtotal,
                'total_bayar' => $total, 'status' => 'Menunggu', 'tipe_pesanan' => $isPickup ? 'pickup' : 'delivery'];
            if ($voucherRow && shopColumnExists($pdo, 'orders', 'voucher_id')) {
                $orderCols['voucher_id'] = (int)$voucherRow['id'];
                $orderCols['voucher_code'] = $voucherRow['kode'];
                $orderCols['voucher_discount'] = $voucherDiscount;
            }
            $stmt = $pdo->prepare('INSERT INTO orders (`' . implode('`,`', array_keys($orderCols)) . '`) VALUES (' . implode(',', array_fill(0, count($orderCols), '?')) . ')');
            $stmt->execute(array_values($orderCols));
            $orderId = (int)$pdo->lastInsertId();
            if ($orderId <= 0) {
                error_log('[Djakarta Parfum] orders.id_order tidak AUTO_INCREMENT (lastInsertId=0). Jalankan database/hoco_terbaru_diperbaiki.sql.');
                throw new Exception('Pesanan belum bisa diproses karena gangguan sistem. Silakan hubungi admin.');
            }
            $stmtItem = $pdo->prepare("
                INSERT INTO order_items
                    (id_order, id_produk, nama_produk, harga_satuan, qty, subtotal, id_variant, sku, varian_label, brand_nama, volume_ml, stok_dipotong, satuan_stok)
                VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)
            ");
            foreach ($items as $idx => $it) {
                $cost = isset($locked[$idx]) ? dpStockCost($locked[$idx], (int)$it['qty']) : (int)$it['qty'];
                $stmtItem->execute([
                    $orderId, $it['id'], $it['nama_dasar'] . ($it['varian'] !== '' ? ' — ' . $it['varian'] : ''), $it['harga'], $it['qty'], $it['subtotal'],
                    $it['variant_id'] ?: null, $it['sku'], $it['varian'] !== '' ? $it['varian'] : null, $it['brand'] !== '' ? $it['brand'] : null,
                    $it['volume_ml'], isset($locked[$idx]) ? $cost : 0, $it['stock_unit'] ?? 'pcs'
                ]);
                if (isset($locked[$idx])) {
                    dpVariantStockMove($pdo, (int)$it['variant_id'], -$cost, 'pesanan', 'order', (int)$orderId, 'Checkout ' . $kode, null);
                } else {
                    erpStockMove($pdo, (int)$it['id'], -(int)$it['qty'], 'pesanan', 'order', (int)$orderId, 'Checkout ' . $kode, null);
                }
                cartRemove($it['key']); // hapus baris keranjang ini
            }
            erpOrderLog($pdo, (int)$orderId, null, 'Menunggu', 'pelanggan', 'Pesanan dibuat');
            if ($voucherRow) voucherConsume($pdo, $voucherRow, $userId, (int)$orderId, $voucherDiscount);
            // Catat pembayaran agar pesanan muncul di menu Pembayaran admin (tabel dari hoco.sql).
            try {
                $payGroup = $payChannel['group'];
                $pdo->prepare("INSERT INTO payments (order_id, kode_pesanan, nama_pembayar, metode, channel, jumlah, status, catatan)
                               VALUES (?,?,?,?,?,?,?,?)")
                    ->execute([
                        $orderId,
                        $kode,
                        $namaPenerima,
                        $payGroup,
                        $payGroup === 'COD' ? null : $payChannel['label'],
                        $total,
                        'Menunggu',
                        $payGroup === 'COD' ? 'Pesanan dari toko online (bayar di tempat)' : 'Menunggu pembayaran ' . $payChannel['label'] . ' dari pelanggan'
                    ]);
            } catch (PDOException $e) {
                error_log('Catat pembayaran gagal: ' . $e->getMessage());
            }
            $pdo->commit();
            erpEnsureShipment($pdo, (int)$orderId);
            shopOrderStatusNotify($pdo, (int)$orderId, 'Menunggu');
            shopNotifyAdminNewOrder($pdo, (int)$orderId); // beri tahu admin ada pesanan baru
            unset($_SESSION['checkout_ids'], $_SESSION['checkout_voucher']);
            header('Location: ' . ($payChannel['group'] === 'COD' ? 'pesanan_sukses.php?id=' : 'bayar.php?id=') . $orderId);
            exit;
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log('Checkout gagal: ' . $e->getMessage());
            $errors[] = 'Pesanan belum bisa diproses karena gangguan sistem. Silakan coba lagi beberapa saat; jika masih gagal hubungi admin.';
        } catch (Exception $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $errors[] = $e->getMessage()
                ?: 'Gagal memproses pesanan. Silakan coba lagi.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Checkout — Djakarta Parfum</title>
    <?php require __DIR__ . '/includes/head_icons.php'; ?>
    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css"
        rel="stylesheet">
    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css"
        rel="stylesheet">
    <style>
        /* =====================================================
           THEME
        ===================================================== */
        :root {
            --brown: #1b1917;
            --brown-dark: #11100f;
            --brown-light: #2a2622;
            --cream: #f2f0eb;
            --cream-2: #eae6df;
            --cream-3: #dfd9cc;
            --gold: #c2a572;
            --text: #211e1a;
            --muted: #6f665a;
            --border: #dfd9cc;
            --white: #ffffff;
        }

        * {
            box-sizing: border-box;
        }

        html {
            scroll-behavior: smooth;
        }

        body {
            margin: 0;
            font-family: 'Segoe UI', Arial, sans-serif;
            color: var(--text);
            background:
                radial-gradient(circle at 0% 15%,
                    rgba(201, 166, 107, .08),
                    transparent 22%),
                radial-gradient(circle at 100% 85%,
                    rgba(27, 25, 23, .07),
                    transparent 25%),
                #f8f7f5;
        }

        /* =====================================================
           CONTAINER
        ===================================================== */
        .checkout-container {
            width: 100%;
            max-width: 1450px;
            margin: 0 auto;
            padding: 20px 35px 60px;
        }

        /* =====================================================
           DECORATIVE BACKGROUND
        ===================================================== */
        .page-wrapper {
            position: relative;
        }

        .page-wrapper::before {
            content: "";
            position: fixed;
            width: 220px;
            height: 220px;
            left: -120px;
            bottom: 80px;
            border-radius: 50%;
            background: rgba(201, 166, 107, .08);
            pointer-events: none;
        }

        .page-wrapper::after {
            content: "";
            position: fixed;
            width: 270px;
            height: 270px;
            right: -150px;
            bottom: -100px;
            border-radius: 50%;
            background: rgba(27, 25, 23, .06);
            pointer-events: none;
        }

        /* =====================================================
           HERO CHECKOUT
        ===================================================== */
        .checkout-hero {
            position: relative;
            min-height: 185px;
            margin: 20px 0 26px;
            border-radius: 18px;
            overflow: hidden;
            background:
                radial-gradient(circle at 82% 35%,
                    rgba(255, 255, 255, .16) 0 8%,
                    transparent 9%),
                radial-gradient(circle at 88% 70%,
                    rgba(255, 255, 255, .10) 0 13%,
                    transparent 14%),
                linear-gradient(105deg,
                    #393631 0%,
                    #c39f60 46%,
                    #b9975c 100%);
            box-shadow:
                0 12px 30px rgba(27, 25, 23, .12);
        }

        .checkout-hero::before {
            content: "";
            position: absolute;
            width: 440px;
            height: 440px;
            right: -120px;
            top: -230px;
            border-radius: 50%;
            background: rgba(255, 255, 255, .10);
        }

        .checkout-hero::after {
            content: "";
            position: absolute;
            width: 330px;
            height: 330px;
            right: 110px;
            bottom: -250px;
            border-radius: 50%;
            border: 55px solid rgba(255, 255, 255, .07);
        }

        .hero-content {
            position: relative;
            z-index: 2;
            padding: 32px 46px;
            color: #fff;
        }

        .hero-small {
            display: flex;
            align-items: center;
            gap: 9px;
            margin-bottom: 5px;
            font-size: 13px;
            font-weight: 600;
            letter-spacing: 3px;
            text-transform: uppercase;
            color: rgba(255, 255, 255, .88);
        }

        .hero-small i {
            font-size: 18px;
        }

        .hero-title {
            margin: 0;
            font-family:
                Georgia,
                'Times New Roman',
                serif;
            font-size: clamp(42px, 5vw, 64px);
            line-height: 1;
            font-weight: 700;
            letter-spacing: -2px;
        }

        .hero-description {
            margin: 12px 0 0;
            font-size: 15px;
            font-weight: 500;
            color: rgba(255, 255, 255, .92);
        }

        /* =====================================================
           DEKORASI
        ===================================================== */
        .dp-deco {
            position: absolute;
            z-index: 3;
            right: 75px;
            top: 20px;
            width: 150px;
            height: 150px;
            border-radius: 50%;
            background: rgba(255, 241, 216, .82);
            display: flex;
            align-items: center;
            justify-content: center;
            box-shadow:
                0 15px 35px rgba(72, 38, 18, .16);
        }

        .dp-deco-item {
            width: 85px;
            height: 65px;
            border-radius:
                0 0 42px 42px;
            background: #f7f6f3;
            border: 7px solid #eae6df;
            position: relative;
            box-shadow:
                inset 0 -7px 0 rgba(27, 25, 23, .08);
        }

        .dp-deco-item::before {
            content: "";
            position: absolute;
            width: 47px;
            height: 40px;
            left: 12px;
            top: 5px;
            border-radius: 50%;
            background: #2f2c28;
        }

        .dp-deco-item::after {
            content: "";
            position: absolute;
            width: 27px;
            height: 27px;
            right: -28px;
            top: 9px;
            border: 7px solid #eae6df;
            border-left: 0;
            border-radius:
                0 50% 50% 0;
        }

        /* =====================================================
           ERROR
        ===================================================== */
        .error-box {
            background: #f8f7f4;
            border: 1px solid #ded8cc;
            color: #bf9957;
            border-radius: 12px;
            padding: 12px 16px;
            margin-bottom: 20px;
            font-size: 13px;
        }

        .error-box div+div {
            margin-top: 4px;
        }

        /* =====================================================
           GRID
        ===================================================== */
        .checkout-grid {
            display: grid;
            grid-template-columns:
                minmax(0, 1.9fr) minmax(300px, .95fr);
            gap: 24px;
            align-items: start;
        }

        /* =====================================================
           CARD
        ===================================================== */
        .section-card,
        .summary-card {
            background: rgba(255, 255, 255, .86);
            border: 1px solid var(--border);
            border-radius: 17px;
            box-shadow:
                0 7px 25px rgba(27, 25, 23, .055);
            backdrop-filter: blur(4px);
        }

        .section-card {
            padding: 27px 32px;
            margin-bottom: 22px;
        }

        .section-title {
            display: flex;
            align-items: center;
            gap: 12px;
            margin-bottom: 25px;
            font-size: 19px;
            font-weight: 800;
            color: var(--brown-dark);
        }

        .section-title i {
            width: 35px;
            height: 35px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 10px;
            background: var(--cream-2);
            color: var(--brown);
            font-size: 17px;
        }

        /* =====================================================
           FORM
        ===================================================== */
        .form-label {
            margin-bottom: 8px;
            font-size: 12px;
            font-weight: 700;
            color: #6e5848;
            text-transform: uppercase;
            letter-spacing: 1px;
        }

        .form-control,
        .form-select {
            min-height: 47px;
            border: 1px solid #dfd9cc;
            border-radius: 10px;
            background: #f8f7f5;
            color: var(--text);
            font-size: 14px;
            padding: 10px 14px;
            transition: .2s ease;
        }

        textarea.form-control {
            min-height: 105px;
            resize: vertical;
        }

        .form-control::placeholder {
            color: #aa9b8e;
        }

        .form-control:focus,
        .form-select:focus {
            border-color: #b38e4d;
            background: #fff;
            box-shadow:
                0 0 0 3px rgba(184, 122, 72, .10);
        }

        .form-text {
            color: #968576 !important;
            margin-top: 7px;
        }

        /* =====================================================
           SHIPPING
        ===================================================== */
        .ship-option {
            border: 1px solid var(--border);
            border-radius: 12px;
            padding: 14px 16px;
            margin-bottom: 10px;
            cursor: pointer;
            background: #f8f7f5;
            transition:
                .2s ease;
        }

        .ship-option:hover {
            border-color: #c8ad7f;
            background: #f8f7f5;
            transform: translateY(-1px);
        }

        .ship-option:has(input:checked) {
            border-color: var(--brown);
            background:
                linear-gradient(90deg,
                    #f0ede7,
                    #f8f7f5);
            box-shadow:
                0 4px 12px rgba(27, 25, 23, .07);
        }

        .ship-option input {
            accent-color: var(--brown);
        }

        .ship-option .biaya {
            font-weight: 800;
            color: var(--brown);
            white-space: nowrap;
        }

        .shipping-name {
            font-size: 14px;
            font-weight: 700;
            color: var(--brown-dark);
        }

        .shipping-name i {
            margin-right: 5px;
        }

        .shipping-desc {
            margin-top: 3px;
            font-size: 12px;
            color: var(--muted);
        }

        /* =====================================================
           PAYMENT
        ===================================================== */
        .pay-option {
            border: 1px solid var(--border);
            border-radius: 12px;
            padding: 14px 16px;
            margin-bottom: 10px;
            background: #f8f7f5;
        }

        .pay-option.active {
            border-color: var(--brown);
            background:
                linear-gradient(90deg,
                    #f0ede7,
                    #f8f7f5);
        }

        .pay-option.disabled {
            opacity: .5;
        }

        .pay-option input {
            accent-color: var(--brown);
        }

        .payment-name {
            font-size: 14px;
            font-weight: 700;
            color: var(--brown-dark);
        }

        .payment-desc {
            font-size: 12px;
            color: var(--muted);
            margin-top: 3px;
        }

        /* =====================================================
           SUMMARY
        ===================================================== */
        .summary-card {
            padding: 27px 28px;
            position: sticky;
            top: 90px;
        }

        .summary-title {
            display: flex;
            align-items: center;
            gap: 11px;
            margin-bottom: 22px;
            font-size: 19px;
            font-weight: 800;
            color: var(--brown-dark);
        }

        .summary-title i {
            width: 35px;
            height: 35px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 10px;
            background: var(--cream-2);
            color: var(--brown);
        }

        .item-row {
            display: flex;
            justify-content: space-between;
            gap: 15px;
            font-size: 14px;
            margin-bottom: 12px;
        }

        .item-row .nama {
            color: #66574c;
            line-height: 1.45;
        }

        .item-row>span:last-child {
            color: #312f2a;
            white-space: nowrap;
        }

        .summary-divider {
            border: 0;
            border-top: 1px solid var(--border);
            margin: 18px 0;
        }

        .total-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
            font-size: 19px;
            font-weight: 800;
            color: var(--brown-dark);
        }

        .total-price {
            color: var(--brown);
            white-space: nowrap;
        }

        /* =====================================================
           VOUCHER
        ===================================================== */
        .voucher-box {
            margin: 4px 0 16px;
            padding: 14px;
            border: 1.5px dashed #c2a572;
            border-radius: 14px;
            background: #f8f7f5;
        }

        .voucher-title {
            display: flex;
            align-items: center;
            gap: 8px;
            font-weight: 800;
            font-size: 14.5px;
            color: var(--brown-dark);
            margin-bottom: 10px;
        }

        .voucher-form {
            display: flex;
            gap: 8px;
        }

        .voucher-form input {
            flex: 1;
            min-width: 0;
            border: 1.5px solid var(--border);
            border-radius: 10px;
            padding: 9px 12px;
            font-size: 14px;
            text-transform: uppercase;
            letter-spacing: .6px;
            background: #fff;
            color: var(--text);
        }

        .voucher-form input:focus {
            outline: none;
            border-color: var(--brown);
            box-shadow: 0 0 0 3px rgba(27, 25, 23, .12);
        }

        .voucher-form button {
            border: 0;
            border-radius: 10px;
            padding: 9px 14px;
            font-weight: 800;
            font-size: 13px;
            background: var(--brown);
            color: #fff;
            white-space: nowrap;
            cursor: pointer;
        }

        .voucher-form button:disabled {
            opacity: .6;
            cursor: wait;
        }

        .voucher-msg {
            margin-top: 9px;
            font-size: 13px;
            line-height: 1.45;
            min-height: 0;
        }

        .voucher-msg.ok {
            color: #1f6b36;
        }

        .voucher-msg.err {
            color: #b3392c;
        }

        .voucher-applied {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            background: #dff5e4;
            border: 1px solid #b8e2c3;
            color: #1f6b36;
            border-radius: 10px;
            padding: 9px 12px;
            font-size: 13.5px;
            font-weight: 700;
        }

        .voucher-applied button {
            border: 0;
            background: transparent;
            color: #a32a1e;
            font-weight: 800;
            font-size: 12.5px;
            cursor: pointer;
        }

        .item-row.discount>span:last-child {
            color: #1f6b36;
            font-weight: 700;
        }

        .item-row.saving .nama,
        .item-row.saving>span:last-child {
            color: #6f665a;
            font-size: 13px;
        }

        @media (max-width: 480px) {
            .voucher-form {
                flex-direction: column;
            }
        }

        /* =====================================================
           BUTTON
        ===================================================== */
        .btn-order {
            width: 100%;
            border: none;
            border-radius: 11px;
            padding: 13px;
            margin-top: 22px;
            background:
                linear-gradient(135deg,
                    #36332e,
                    #bd9550);
            color: #fff;
            font-size: 14px;
            font-weight: 700;
            box-shadow:
                0 8px 18px rgba(27, 25, 23, .16);
            transition: .2s ease;
        }

        .btn-order:hover {
            color: #fff;
            background:
                linear-gradient(135deg,
                    #2d2b26,
                    #3d3a34);
            transform: translateY(-1px);
            box-shadow:
                0 10px 22px rgba(27, 25, 23, .22);
        }

        .btn-back {
            display: block;
            width: 100%;
            border: 1px solid #cfb78e;
            border-radius: 11px;
            padding: 11px;
            margin-top: 18px;
            background: transparent;
            color: var(--brown);
            font-size: 13px;
            font-weight: 600;
            text-align: center;
            box-sizing: border-box;
            clear: both;
            transition: .2s ease;
        }

        .btn-back:hover {
            background: var(--cream-2);
            border-color: var(--brown);
            color: var(--brown-dark);
        }

        /* =====================================================
           INFO NOTE
        ===================================================== */
        .shipping-info {
            display: flex;
            align-items: flex-start;
            gap: 7px;
            margin-top: 12px;
            font-size: 12px;
            color: var(--muted);
        }

        .shipping-info i {
            color: var(--brown);
            margin-top: 1px;
        }

        /* =====================================================
           FOOTER
        ===================================================== */
        footer {
            border-top: 1px solid var(--border) !important;
            background: rgba(255, 249, 239, .7);
            color: #9a8979 !important;
            padding: 25px 0 !important;
            font-size: 12px !important;
        }

        /* =====================================================
           RESPONSIVE
        ===================================================== */
        @media (max-width: 1100px) {
            .checkout-container {
                padding-left: 25px;
                padding-right: 25px;
            }

            .checkout-grid {
                grid-template-columns:
                    minmax(0, 1.55fr) minmax(280px, .9fr);
            }

            .dp-deco {
                right: 45px;
            }
        }

        @media (max-width: 800px) {
            .checkout-container {
                padding:
                    15px 18px 45px;
            }

            .checkout-hero {
                min-height: 165px;
                margin-top: 15px;
            }

            .hero-content {
                padding: 28px 27px;
            }

            .hero-title {
                font-size: 45px;
            }

            .dp-deco {
                right: 20px;
                width: 115px;
                height: 115px;
            }

            .dp-deco-item {
                transform: scale(.78);
            }

            .checkout-grid {
                grid-template-columns: 1fr;
                gap: 0;
            }

            .summary-card {
                position: static;
                margin-bottom: 20px;
            }

            .section-card {
                padding: 23px;
            }
        }

        @media (max-width: 600px) {
            .checkout-container {
                padding-left: 14px;
                padding-right: 14px;
            }

            .checkout-hero {
                min-height: 185px;
            }

            .hero-content {
                padding: 27px 23px;
            }

            .hero-small {
                font-size: 11px;
                letter-spacing: 2px;
            }

            .hero-title {
                font-size: 40px;
            }

            .hero-description {
                max-width: 250px;
                font-size: 13px;
            }

            .dp-deco {
                opacity: .5;
                right: -10px;
                top: 48px;
            }

            .section-card {
                padding: 20px 17px;
            }

            .summary-card {
                padding: 22px 19px;
            }

            .section-title,
            .summary-title {
                font-size: 17px;
            }

            .shipping-desc {
                max-width: 220px;
            }

            .ship-option {
                align-items: flex-start !important;
            }

            .ship-option .biaya {
                font-size: 12px;
            }
        }

        @media (max-width: 380px) {
            .checkout-container {
                padding-left: 12px;
                padding-right: 12px;
            }

            .hero-title {
                font-size: 36px;
            }

            .dp-deco {
                display: none;
            }

            .section-card {
                padding: 18px 14px;
            }
        }
    </style>
</head>

<body>
    <div class="page-wrapper">
        <?php
        $base = '';
        $activeNav = 'keranjang';
        include 'includes/navbar.php';
        ?>
        <main class="checkout-container">
            <!-- =================================================
             HERO
        ================================================== -->
            <section class="checkout-hero">
                <div class="hero-content">
                    <div class="hero-small">
                        <i class="bi bi-credit-card"></i>
                        Pembayaran
                    </div>
                    <h1 class="hero-title">
                        Checkout
                    </h1>
                    <p class="hero-description">
                        Lengkapi alamat, pilih metode pengiriman,
                        lalu selesaikan pesanan.
                    </p>
                </div>
            </section>
            <!-- =================================================
             ERROR
        ================================================== -->
            <?php if (!empty($errors)): ?>
                <div class="error-box">
                    <?php foreach ($errors as $e): ?>
                        <div>
                            <i class="bi bi-exclamation-circle"></i>
                            <?= htmlspecialchars($e) ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
            <!-- Form checkout -->
            <form method="POST">
                <input type="hidden" name="csrf" value="<?= htmlspecialchars(hcCsrfToken()) ?>">
                <input type="hidden" name="voucher_kode" id="voucherKode" value="<?= $appliedVoucher ? htmlspecialchars($appliedVoucher['kode']) : '' ?>">
                <div class="checkout-grid">
                    <!-- =========================================
                     LEFT
                ========================================== -->
                    <div>
                        <!-- ALAMAT PENGIRIMAN -->
                        <div class="section-card">
                            <div class="section-title">
                                <i class="bi bi-geo-alt-fill"></i>
                                Alamat Pengiriman
                            </div>
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label class="form-label">
                                        Nama Penerima
                                    </label>
                                    <input
                                        type="text"
                                        name="nama_penerima"
                                        class="form-control"
                                        value="<?= htmlspecialchars(
                                                    $_POST['nama_penerima']
                                                        ?? $currentUser['nama']
                                                ) ?>"
                                        required>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label">
                                        Nomor HP
                                    </label>
                                    <input
                                        type="text"
                                        name="no_hp"
                                        class="form-control"
                                        placeholder="08xxxxxxxxxx"
                                        value="<?= htmlspecialchars(
                                                    $_POST['no_hp'] ?? ''
                                                ) ?>"
                                        required>
                                </div>
                                <div class="col-12">
                                    <label class="form-label">
                                        Alamat Lengkap
                                    </label>
                                    <textarea
                                        name="alamat"
                                        class="form-control"
                                        rows="3"
                                        placeholder="Nama jalan, no rumah, RT/RW, kelurahan, kecamatan, kota, kode pos"
                                        required><?= htmlspecialchars(
                                                        $_POST['alamat']
                                                            ?? $currentUser['alamat']
                                                    ) ?></textarea>
                                    <div class="form-text">
                                        Alamat ini diambil dari profil akunmu.
                                        Kamu bisa mengubahnya khusus untuk pesanan ini.
                                    </div>
                                </div>
                                <div class="col-12">
                                    <label class="form-label">
                                        Catatan untuk kurir (opsional)
                                    </label>
                                    <input
                                        type="text"
                                        name="catatan"
                                        class="form-control"
                                        placeholder="Contoh: rumah pagar hijau, titip di security"
                                        value="<?= htmlspecialchars(
                                                    $_POST['catatan'] ?? ''
                                                ) ?>">
                                </div>
                            </div>
                        </div>
                        <!-- METODE PENGIRIMAN -->
                        <div class="section-card">
                            <div class="section-title">
                                <i class="bi bi-truck"></i>
                                Metode Pengiriman
                            </div>
                            <?php foreach ($shippingMethods as $key => $m): ?>
                                <label
                                    class="ship-option d-flex justify-content-between align-items-center">
                                    <div class="d-flex align-items-center gap-3">
                                        <input
                                            type="radio"
                                            name="metode_pengiriman"
                                            value="<?= $key ?>"
                                            <?= (
                                                ($_POST['metode_pengiriman']
                                                    ?? $defaultShipping)
                                                === $key
                                            ) ? 'checked' : '' ?>
                                            required>
                                        <div>
                                            <div class="shipping-name">
                                                <i class="bi <?= $m['icon'] ?>"></i>
                                                <?= htmlspecialchars($m['label']) ?>
                                            </div>
                                            <div class="shipping-desc">
                                                <?= htmlspecialchars($m['deskripsi']) ?>
                                                · Estimasi
                                                <?= htmlspecialchars($m['estimasi']) ?>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="biaya">
                                        <?= formatRupiah($m['biaya']) ?>
                                    </div>
                                </label>
                            <?php endforeach; ?>
                            <?php if ($totalQty >= 5): ?>
                                <div class="shipping-info">
                                    <i class="bi bi-info-circle-fill"></i>
                                    <span>
                                        Pesananmu berjumlah
                                        <?= $totalQty ?> item —
                                        Kargo bisa jadi pilihan paling hemat
                                        untuk muatan besar.
                                    </span>
                                </div>
                            <?php endif; ?>
                        </div>
                        <!-- METODE PEMBAYARAN -->
                        <div class="section-card">
                            <div class="section-title">
                                <i class="bi bi-wallet2"></i>
                                Metode Pembayaran
                            </div>
                            <?php
                            $selPay = strtolower((string)($_POST['metode_pembayaran'] ?? 'cod'));
                            if (!shopPaymentChannel($selPay) || !empty(shopPaymentChannel($selPay)['legacy'])) $selPay = 'cod';
                            $payGroups = [];
                            foreach (shopPaymentChannels(true) as $pk => $pc) $payGroups[$pc['group']][$pk] = $pc;
                            $groupMeta = ['COD' => ['Bayar Tunai', 'bi-cash-coin'], 'Transfer Bank' => ['Transfer Bank', 'bi-bank'], 'QRIS' => ['QRIS · E-Wallet (Scan Barcode)', 'bi-qr-code-scan']];
                            foreach ($payGroups as $gName => $chs): ?>
                                <div class="pay-group-title"><i class="bi <?= $groupMeta[$gName][1] ?>"></i> <?= htmlspecialchars($groupMeta[$gName][0]) ?></div>
                                <div class="pay-grid <?= in_array($gName, ['COD', 'QRIS'], true) ? 'single' : '' ?>">
                                    <?php foreach ($chs as $pk => $pc): ?>
                                        <label class="pay-choice <?= $selPay === $pk ? 'active' : '' ?>">
                                            <input type="radio" name="metode_pembayaran" value="<?= htmlspecialchars($pk) ?>" data-group="<?= htmlspecialchars($gName) ?>" <?= $selPay === $pk ? 'checked' : '' ?> required>
                                            <span class="pay-choice-ico"><i class="bi <?= htmlspecialchars($pc['icon']) ?>"></i></span>
                                            <span class="pay-choice-body">
                                                <b><?= htmlspecialchars($pc['label']) ?></b>
                                                <?php if ($gName === 'COD' || $gName === 'QRIS'): ?><small><?= htmlspecialchars($gName === 'QRIS' ? 'OVO · DANA · GoPay · ShopeePay · m-banking' : $pc['desc']) ?></small><?php endif; ?>
                                            </span>
                                        </label>
                                    <?php endforeach; ?>
                                </div>
                            <?php endforeach; ?>
                            <div class="pay-note" id="payNote"><i class="bi bi-info-circle"></i> <span></span></div>
                            <style>
                                .pay-group-title {
                                    font-weight: 800;
                                    color: #11100f;
                                    font-size: .86rem;
                                    margin: 14px 0 8px;
                                    display: flex;
                                    gap: 7px;
                                    align-items: center
                                }

                                .pay-group-title:first-of-type {
                                    margin-top: 4px
                                }

                                .pay-grid {
                                    display: grid;
                                    grid-template-columns: repeat(2, 1fr);
                                    gap: 9px
                                }

                                .pay-grid.single {
                                    grid-template-columns: 1fr
                                }

                                .pay-choice {
                                    display: flex;
                                    align-items: center;
                                    gap: 10px;
                                    padding: 11px 12px;
                                    border: 1.5px solid #dfd9cc;
                                    border-radius: 14px;
                                    background: #fff;
                                    cursor: pointer;
                                    transition: border-color .15s, background .15s, box-shadow .15s;
                                    position: relative;
                                    min-height: 54px
                                }

                                .pay-choice:hover {
                                    border-color: #c2a572
                                }

                                .pay-choice.active {
                                    border-color: #1b1917;
                                    background: #f7f5f2;
                                    box-shadow: 0 0 0 3px rgba(27, 25, 23, .1)
                                }

                                .pay-choice input {
                                    position: absolute;
                                    opacity: 0;
                                    pointer-events: none
                                }

                                .pay-choice-ico {
                                    width: 36px;
                                    height: 36px;
                                    border-radius: 11px;
                                    background: #eae6df;
                                    color: #1b1917;
                                    display: flex;
                                    align-items: center;
                                    justify-content: center;
                                    flex: none;
                                    font-size: 1.05rem
                                }

                                .pay-choice.active .pay-choice-ico {
                                    background: #1b1917;
                                    color: #fff
                                }

                                .pay-choice-body {
                                    display: flex;
                                    flex-direction: column;
                                    min-width: 0;
                                    line-height: 1.25
                                }

                                .pay-choice-body b {
                                    font-size: .9rem;
                                    color: #211e1a
                                }

                                .pay-choice-body small {
                                    font-size: .75rem;
                                    color: #6f665a;
                                    margin-top: 2px
                                }

                                .pay-note {
                                    margin-top: 12px;
                                    padding: 10px 12px;
                                    border-radius: 12px;
                                    background: #eae6df;
                                    color: #b48b44;
                                    font-size: .8rem;
                                    display: flex;
                                    gap: 8px;
                                    align-items: flex-start
                                }

                                @media(max-width:420px) {
                                    .pay-grid {
                                        grid-template-columns: 1fr 1fr
                                    }

                                    .pay-choice {
                                        padding: 10px
                                    }

                                    .pay-choice-ico {
                                        width: 32px;
                                        height: 32px
                                    }
                                }
                            </style>
                            <script>
                                (function() {
                                    var radios = document.querySelectorAll('input[name="metode_pembayaran"]'),
                                        note = document.querySelector('#payNote span'),
                                        btn = document.getElementById('btnOrder');
                                    var txt = {
                                        'COD': 'Kamu membayar tunai ke kurir saat pesanan tiba.',
                                        'Transfer Bank': 'Setelah pesanan dibuat, kamu akan melihat nomor rekening tujuan dan bisa mengunggah bukti transfer.',
                                        'QRIS': 'Setelah pesanan dibuat, kamu akan melihat barcode QRIS. Scan dengan e-wallet (OVO, DANA, GoPay, ShopeePay) atau m-banking, lalu unggah bukti pembayaran.'
                                    };

                                    function upd() {
                                        radios.forEach(function(r) {
                                            r.closest('.pay-choice').classList.toggle('active', r.checked);
                                            if (r.checked) {
                                                note.textContent = txt[r.dataset.group];
                                                if (btn) {
                                                    btn.lastChild.textContent = r.dataset.group === 'COD' ? ' Buat Pesanan (COD)' : ' Buat Pesanan & Bayar';
                                                }
                                            }
                                        });
                                    }
                                    radios.forEach(function(r) {
                                        r.addEventListener('change', upd)
                                    });
                                    upd();
                                })();
                            </script>
                        </div>
                    </div>
                    <!-- =========================================
                     RIGHT - SUMMARY
                ========================================== -->
                    <div>
                        <div class="summary-card">
                            <div class="summary-title">
                                <i class="bi bi-receipt"></i>
                                Ringkasan Pesanan
                            </div>
                            <?php foreach ($items as $it): ?>
                                <div class="item-row">
                                    <span class="nama">
                                        <?= htmlspecialchars($it['nama']) ?>
                                        ×
                                        <?= $it['qty'] ?>
                                        <?php if (!empty($it['promo_persen'])): ?><small style="color:#d9381e;font-weight:700">(promo -<?= htmlspecialchars($it['promo_persen']) ?>%)</small><?php endif; ?>
                                    </span>
                                    <span>
                                        <?= formatRupiah($it['subtotal']) ?>
                                    </span>
                                </div>
                            <?php endforeach; ?>
                            <?php
                            $ongkirInit = (float)$ongkirFor($_POST['metode_pengiriman'] ?? null);
                            $promoSaving = 0.0;
                            foreach ($items as $it) {
                                if (isset($it['harga_asli']) && (float)$it['harga_asli'] > (float)$it['harga']) $promoSaving += ((float)$it['harga_asli'] - (float)$it['harga']) * (int)$it['qty'];
                            }
                            ?>
                            <div class="item-row">
                                <span class="nama">
                                    Subtotal produk
                                </span>
                                <span>
                                    <?= formatRupiah($subtotal) ?>
                                </span>
                            </div>
                            <?php if ($promoSaving > 0): ?>
                                <div class="item-row saving">
                                    <span class="nama">Sudah termasuk diskon promo produk</span>
                                    <span>&minus;<?= formatRupiah($promoSaving) ?></span>
                                </div>
                            <?php endif; ?>
                            <div class="item-row">
                                <span class="nama">
                                    Ongkos kirim
                                </span>
                                <span id="ongkirDisplay">
                                    <?= formatRupiah($ongkirInit) ?>
                                </span>
                            </div>
                            <div class="item-row discount" id="voucherRow" <?= $appliedVoucher ? '' : 'hidden' ?>>
                                <span class="nama">Diskon voucher <small id="voucherRowCode"><?= $appliedVoucher ? '(' . htmlspecialchars($appliedVoucher['kode']) . ')' : '' ?></small></span>
                                <span id="voucherDiscountDisplay">&minus;<?= formatRupiah($appliedDiscount) ?></span>
                            </div>

                            <div class="voucher-box" id="voucherBox">
                                <div class="voucher-title"><i class="bi bi-ticket-perforated-fill"></i> Punya Kode Voucher?</div>
                                <div id="voucherApplied" class="voucher-applied" <?= $appliedVoucher ? '' : 'hidden' ?>>
                                    <span><i class="bi bi-check-circle-fill"></i> <span id="voucherAppliedName"><?= $appliedVoucher ? htmlspecialchars($appliedVoucher['kode'] . ' — ' . $appliedVoucher['nama']) : '' ?></span></span>
                                    <button type="button" id="voucherRemove">Hapus</button>
                                </div>
                                <div id="voucherForm" class="voucher-form" <?= $appliedVoucher ? 'hidden' : '' ?>>
                                    <input type="text" id="voucherInput" maxlength="40" placeholder="Masukkan kode voucher" autocomplete="off" autocapitalize="characters" aria-label="Kode voucher">
                                    <button type="button" id="voucherBtn">Gunakan Voucher</button>
                                </div>
                                <div id="voucherMsg" class="voucher-msg <?= $voucherNotice ? 'err' : '' ?>" role="status" aria-live="polite"><?= $voucherNotice ? htmlspecialchars($voucherNotice) : '' ?></div>
                            </div>

                            <hr class="summary-divider">
                            <div class="total-row">
                                <span>
                                    Total Bayar
                                </span>
                                <span
                                    class="total-price"
                                    id="totalDisplay">
                                    <?= formatRupiah(max(0, $subtotal - $appliedDiscount + $ongkirInit)) ?>
                                </span>
                            </div>
                            <button
                                type="submit"
                                id="btnOrder"
                                class="btn-order">
                                <i class="bi bi-check-circle-fill"></i>
                                Buat Pesanan
                            </button>
                            <a
                                href="keranjang.php"
                                class="btn-back">
                                <i class="bi bi-arrow-left"></i>
                                Kembali ke keranjang
                            </a>
                        </div>
                    </div>
                </div>
            </form>
        </main>
    </div>
    <?php include 'footer.php'; ?>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        const ongkirData =
            <?= json_encode(
                array_map(
                    fn($m) => $m['biaya'],
                    $shippingMethods
                )
            ) ?>;
        // Tombol buat pesanan: cegah klik ganda & tampilkan proses.
        document.querySelector('form[method="POST"]').addEventListener('submit', function(e) {
            const btn = document.getElementById('btnOrder');
            if (!this.checkValidity()) return;
            if (btn.dataset.busy) {
                e.preventDefault();
                return;
            }
            btn.dataset.busy = '1';
            btn.style.opacity = '.75';
            btn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Memproses pesanan...';
        });
        // Sorot pilihan pengiriman yang aktif.
        function markShip() {
            document.querySelectorAll('.ship-option').forEach(function(l) {
                const r = l.querySelector('input[type=radio]');
                l.classList.toggle('active', !!(r && r.checked));
            });
        }
        document.querySelectorAll('input[name="metode_pengiriman"]').forEach(r => r.addEventListener('change', markShip));
        markShip();
        const subtotal = <?= json_encode((float)$subtotal) ?>;
        let voucherDiscount = <?= json_encode((float)$appliedDiscount) ?>;
        const csrfToken = <?= json_encode(hcCsrfToken()) ?>;
        const shipType = <?= json_encode(array_map(fn($m) => $m['tipe'] ?? 'delivery', $shippingMethods)) ?>;
        function toggleAddr() {
            const r = document.querySelector('input[name="metode_pengiriman"]:checked');
            const pick = r && shipType[r.value] === 'pickup';
            const ta = document.querySelector('textarea[name="alamat"]');
            if (ta) { ta.required = !pick; ta.closest('.col-12').style.display = pick ? 'none' : ''; }
        }
        document.querySelectorAll('input[name="metode_pengiriman"]').forEach(r => r.addEventListener('change', toggleAddr));
        toggleAddr();

        // Isi alamat berdasarkan lokasi perangkat; hasil tetap bisa diedit pengguna.
        (function setupAddressLocator() {
            const ta = document.querySelector('textarea[name="alamat"]');
            if (!ta || !navigator.geolocation) return;
            const wrap = ta.parentElement;
            const btn = document.createElement('button');
            btn.type = 'button'; btn.className = 'btn btn-outline-secondary btn-sm mt-2';
            btn.innerHTML = '<i class="bi bi-geo-alt"></i> Gunakan lokasi saya';
            const status = document.createElement('small'); status.className = 'd-block text-muted mt-1';
            wrap.appendChild(btn); wrap.appendChild(status);
            btn.addEventListener('click', () => {
                btn.disabled = true; status.textContent = 'Mengambil lokasi perangkat…';
                navigator.geolocation.getCurrentPosition(async pos => {
                    const {latitude, longitude} = pos.coords;
                    try {
                        const url = 'https://nominatim.openstreetmap.org/reverse?format=jsonv2&lat=' + encodeURIComponent(latitude) + '&lon=' + encodeURIComponent(longitude);
                        const response = await fetch(url, {headers: {'Accept':'application/json'}});
                        if (!response.ok) throw new Error('Gagal membaca alamat lokasi.');
                        const data = await response.json();
                        ta.value = data.display_name || (latitude.toFixed(6) + ', ' + longitude.toFixed(6));
                        ta.dispatchEvent(new Event('input', {bubbles:true}));
                        status.textContent = 'Lokasi berhasil diisi. Periksa dan sesuaikan alamat sebelum membuat pesanan.';
                    } catch (e) {
                        ta.value = latitude.toFixed(6) + ', ' + longitude.toFixed(6);
                        status.textContent = 'Koordinat berhasil didapat, tetapi alamat otomatis gagal dimuat. Silakan lengkapi alamat.';
                    } finally { btn.disabled = false; }
                }, err => {
                    status.textContent = err.code === 1 ? 'Izin lokasi ditolak. Aktifkan izin lokasi pada browser.' : 'Lokasi tidak dapat diperoleh. Pastikan GPS aktif.';
                    btn.disabled = false;
                }, {enableHighAccuracy:true, timeout:15000, maximumAge:60000});
            });
        })();

        function formatRupiah(n) {
            return 'Rp ' +
                Math.round(n).toLocaleString('id-ID');
        }

        // Total = subtotal - diskon voucher + ongkir. Angka resmi tetap dihitung ulang server saat pesanan dibuat.
        function currentOngkir() {
            const r = document.querySelector('input[name="metode_pengiriman"]:checked');
            return r ? (ongkirData[r.value] || 0) : 0;
        }

        function refreshTotals() {
            document.getElementById('ongkirDisplay').textContent = formatRupiah(currentOngkir());
            document.getElementById('totalDisplay').textContent = formatRupiah(Math.max(0, subtotal - voucherDiscount + currentOngkir()));
        }

        // ---------- Voucher ----------
        (function setupVoucher() {
            const input = document.getElementById('voucherInput'),
                btn = document.getElementById('voucherBtn'),
                msg = document.getElementById('voucherMsg'),
                form = document.getElementById('voucherForm'),
                applied = document.getElementById('voucherApplied'),
                appliedName = document.getElementById('voucherAppliedName'),
                row = document.getElementById('voucherRow'),
                rowCode = document.getElementById('voucherRowCode'),
                rowAmt = document.getElementById('voucherDiscountDisplay'),
                hidden = document.getElementById('voucherKode'),
                removeBtn = document.getElementById('voucherRemove');
            if (!input || !btn) return;

            function show(text, ok) {
                msg.textContent = text || '';
                msg.className = 'voucher-msg' + (text ? (ok ? ' ok' : ' err') : '');
            }

            function setApplied(d) {
                voucherDiscount = d ? d.diskon : 0;
                hidden.value = d ? d.kode : '';
                form.hidden = !!d;
                applied.hidden = !d;
                row.hidden = !d;
                if (d) {
                    appliedName.textContent = d.kode + ' — ' + d.nama;
                    rowCode.textContent = '(' + d.kode + ')';
                    rowAmt.textContent = '− ' + formatRupiah(d.diskon);
                }
                refreshTotals();
            }

            async function call(op) {
                const fd = new FormData();
                fd.append('action', 'voucher');
                fd.append('op', op);
                fd.append('csrf', csrfToken);
                fd.append('kode', input.value);
                fd.append('metode_pengiriman', (document.querySelector('input[name="metode_pengiriman"]:checked') || {}).value || '');
                const res = await fetch(window.location.href, {
                    method: 'POST',
                    body: fd,
                    credentials: 'same-origin',
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest'
                    }
                });
                if (!res.ok) throw new Error('http ' + res.status);
                return res.json();
            }
            async function apply() {
                if (!input.value.trim()) {
                    show('Masukkan kode voucher terlebih dahulu.', false);
                    input.focus();
                    return;
                }
                btn.disabled = true;
                const old = btn.textContent;
                btn.textContent = 'Memeriksa...';
                show('', true);
                try {
                    const d = await call('apply');
                    if (d.ok) {
                        setApplied(d);
                        show(d.message, true);
                        input.value = '';
                    } else {
                        setApplied(null);
                        show(d.message, false);
                    }
                } catch (e) {
                    show('Voucher belum bisa diperiksa. Periksa koneksi lalu coba lagi.', false);
                } finally {
                    btn.disabled = false;
                    btn.textContent = old;
                }
            }
            btn.addEventListener('click', apply);
            input.addEventListener('keydown', function(e) {
                if (e.key === 'Enter') {
                    e.preventDefault();
                    apply();
                }
            });
            if (removeBtn) removeBtn.addEventListener('click', async function() {
                try {
                    await call('remove');
                } catch (e) {}
                setApplied(null);
                show('Voucher dilepas.', true);
            });
        })();
        document
            .querySelectorAll(
                'input[name="metode_pengiriman"]'
            )
            .forEach(radio => {
                radio.addEventListener(
                    'change',
                    function() {
                        refreshTotals();
                    }
                );
            });
    </script>
</body>

</html>