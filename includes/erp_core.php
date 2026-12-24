<?php
/**
 * Inti ERP Djakarta Parfum — logika bersama untuk stok, riwayat status, pengiriman, dan pembayaran.
 * Semua fungsi yang mengubah data DIJALANKAN DI DALAM transaksi pemanggil bila sudah ada
 * (PDO::inTransaction()); bila belum, fungsi membuka & menutup transaksinya sendiri.
 */

const ERP_SHIP_DELIVERY = ['Menunggu', 'Dikemas', 'Siap Diantar', 'Dikirim', 'Diterima', 'Dibatalkan'];
const ERP_SHIP_PICKUP   = ['Menunggu', 'Dikemas', 'Siap Diambil', 'Diambil', 'Dibatalkan'];

function erpActor(): string
{
    if (!empty($_SESSION['admin_username'])) return (string)$_SESSION['admin_username'];
    if (!empty($_SESSION['user_username'])) return 'pelanggan:' . $_SESSION['user_username'];
    return 'Sistem';
}

/* ------------------------------ STOK ------------------------------ */

/**
 * Ubah stok produk secara atomik dan catat pergerakannya.
 * $delta > 0 = tambah, < 0 = kurangi. Stok tidak boleh menjadi negatif.
 * @return array{0:int,1:int} [stok_sebelum, stok_sesudah]
 */
function erpStockMove(PDO $pdo, int $productId, int $delta, string $tipe, ?string $refType = null, ?int $refId = null, string $note = '', ?int $adminId = null): array
{
    $own = !$pdo->inTransaction();
    if ($own) $pdo->beginTransaction();
    try {
        $st = $pdo->prepare('SELECT stok FROM products WHERE id = ? FOR UPDATE');
        $st->execute([$productId]);
        $before = $st->fetchColumn();
        if ($before === false) throw new RuntimeException('Produk tidak ditemukan.');
        $before = (int)$before;
        $after = $before + $delta;
        if ($after < 0) throw new RuntimeException('Stok tidak mencukupi (tersisa ' . $before . ').');
        $pdo->prepare('UPDATE products SET stok = ? WHERE id = ?')->execute([$after, $productId]);
        $pdo->prepare('INSERT INTO stock_movements (product_id, tipe, qty, stok_sebelum, stok_sesudah, ref_type, ref_id, keterangan, admin_id) VALUES (?,?,?,?,?,?,?,?,?)')
            ->execute([$productId, $tipe, $delta, $before, $after, $refType, $refId, mb_substr($note, 0, 255), $adminId ?? (isset($_SESSION['admin_id']) ? (int)$_SESSION['admin_id'] : null)]);
        if ($own) $pdo->commit();
        return [$before, $after];
    } catch (Throwable $e) {
        if ($own && $pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

/**
 * Kembalikan stok seluruh item sebuah pesanan TEPAT SEKALI (dijaga kolom orders.stok_dikurangi).
 * @return bool true bila stok benar-benar dikembalikan pada pemanggilan ini
 */
function erpOrderStockRestore(PDO $pdo, int $orderId, string $note = 'Pesanan dibatalkan'): bool
{
    $own = !$pdo->inTransaction();
    if ($own) $pdo->beginTransaction();
    try {
        $st = $pdo->prepare('SELECT stok_dikurangi FROM orders WHERE id_order = ? FOR UPDATE');
        $st->execute([$orderId]);
        $flag = $st->fetchColumn();
        if ($flag === false) throw new RuntimeException('Pesanan tidak ditemukan.');
        if ((int)$flag !== 1) { if ($own) $pdo->commit(); return false; }
        $it = $pdo->prepare('SELECT id_produk, id_variant, qty, stok_dipotong FROM order_items WHERE id_order = ?');
        $it->execute([$orderId]);
        foreach ($it->fetchAll() as $row) {
            if ((int)$row['qty'] <= 0 || (int)$row['id_produk'] <= 0) continue;
            if (!empty($row['id_variant']) && function_exists('dpVariantStockMove')) {
                // Varian SKU: kembalikan tepat sebesar yang dipotong (ml untuk refill, pcs untuk botol).
                $back = (int)$row['stok_dipotong'] > 0 ? (int)$row['stok_dipotong'] : (int)$row['qty'];
                dpVariantStockMove($pdo, (int)$row['id_variant'], $back, 'batal', 'order', $orderId, $note);
            } else {
                erpStockMove($pdo, (int)$row['id_produk'], (int)$row['qty'], 'batal', 'order', $orderId, $note);
            }
        }
        $pdo->prepare('UPDATE orders SET stok_dikurangi = 0 WHERE id_order = ?')->execute([$orderId]);
        if ($own) $pdo->commit();
        return true;
    } catch (Throwable $e) {
        if ($own && $pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

/* ------------------------- RIWAYAT STATUS ------------------------- */

function erpOrderLog(PDO $pdo, int $orderId, ?string $from, string $to, ?string $by = null, string $note = ''): void
{
    try {
        $pdo->prepare('INSERT INTO order_status_history (order_id, status_lama, status_baru, oleh, catatan) VALUES (?,?,?,?,?)')
            ->execute([$orderId, $from, $to, mb_substr($by ?? erpActor(), 0, 60), mb_substr($note, 0, 255)]);
    } catch (Throwable $e) { error_log('erpOrderLog: ' . $e->getMessage()); }
}

function erpPaymentLog(PDO $pdo, int $paymentId, ?int $orderId, ?string $from, string $to, string $note = ''): void
{
    try {
        $pdo->prepare('INSERT INTO payment_history (payment_id, order_id, status_lama, status_baru, oleh, catatan) VALUES (?,?,?,?,?,?)')
            ->execute([$paymentId, $orderId, $from, $to, mb_substr(erpActor(), 0, 60), mb_substr($note, 0, 255)]);
    } catch (Throwable $e) { error_log('erpPaymentLog: ' . $e->getMessage()); }
}

/* ---------------------------- PENGIRIMAN ---------------------------- */

/** Status pengiriman yang sesuai dengan status pesanan. */
function erpShipmentStatusFor(string $orderStatus, string $tipe): string
{
    $pickup = $tipe === 'pickup';
    return match ($orderStatus) {
        'Dikonfirmasi' => 'Menunggu',
        'Diproses'     => 'Dikemas',
        'Siap Diantar' => $pickup ? 'Siap Diambil' : 'Siap Diantar',
        'Dikirim'      => $pickup ? 'Siap Diambil' : 'Dikirim',
        'Selesai'      => $pickup ? 'Diambil' : 'Diterima',
        'Dibatalkan'   => 'Dibatalkan',
        'Gagal Diproses' => 'Dibatalkan',
        default        => 'Menunggu',
    };
}

/** Pastikan pesanan punya baris pengiriman. Mengembalikan baris shipments. */
function erpEnsureShipment(PDO $pdo, int $orderId): ?array
{
    $st = $pdo->prepare('SELECT * FROM shipments WHERE order_id = ?');
    $st->execute([$orderId]);
    $row = $st->fetch();
    if ($row) return $row;
    $o = $pdo->prepare('SELECT o.metode_pengiriman, o.tipe_pesanan, o.status, sm.estimasi FROM orders o LEFT JOIN shipping_methods sm ON sm.kode = o.metode_pengiriman WHERE o.id_order = ?');
    $o->execute([$orderId]);
    $ord = $o->fetch();
    if (!$ord) return null;
    $tipe = $ord['tipe_pesanan'] ?: 'delivery';
    $pdo->prepare('INSERT IGNORE INTO shipments (order_id, metode_kode, tipe, estimasi, status) VALUES (?,?,?,?,?)')
        ->execute([$orderId, $ord['metode_pengiriman'], $tipe, $ord['estimasi'], erpShipmentStatusFor((string)$ord['status'], $tipe)]);
    $st->execute([$orderId]);
    return $st->fetch() ?: null;
}

/** Ubah status pengiriman + catat riwayat. Dipanggil dari modul Pengiriman dan sinkron status pesanan. */
function erpSetShipmentStatus(PDO $pdo, int $orderId, string $status, string $note = '', ?int $adminId = null): void
{
    $ship = erpEnsureShipment($pdo, $orderId);
    if (!$ship) return;
    $allowed = $ship['tipe'] === 'pickup' ? ERP_SHIP_PICKUP : ERP_SHIP_DELIVERY;
    if (!in_array($status, $allowed, true)) throw new RuntimeException('Status pengiriman tidak valid untuk jenis pesanan ini.');
    if ($ship['status'] === $status) return;
    $extra = '';
    if (in_array($status, ['Dikirim'], true)) $extra = ', dikirim_at = COALESCE(dikirim_at, NOW())';
    if (in_array($status, ['Diterima', 'Diambil'], true)) $extra = ', selesai_at = NOW()';
    $pdo->prepare("UPDATE shipments SET status = ?, updated_at = NOW() $extra WHERE id = ?")->execute([$status, (int)$ship['id']]);
    $pdo->prepare('INSERT INTO shipment_history (shipment_id, order_id, status, catatan, admin_id) VALUES (?,?,?,?,?)')
        ->execute([(int)$ship['id'], $orderId, $status, mb_substr($note, 0, 255), $adminId ?? (isset($_SESSION['admin_id']) ? (int)$_SESSION['admin_id'] : null)]);
}

/** Dipanggil setelah status pesanan berubah: samakan status pengiriman. Tidak pernah menggagalkan perubahan pesanan. */
function erpSyncShipmentWithOrder(PDO $pdo, int $orderId, string $orderStatus): void
{
    try {
        $ship = erpEnsureShipment($pdo, $orderId);
        if (!$ship) return;
        erpSetShipmentStatus($pdo, $orderId, erpShipmentStatusFor($orderStatus, (string)$ship['tipe']), 'Mengikuti status pesanan: ' . $orderStatus);
    } catch (Throwable $e) { error_log('erpSyncShipmentWithOrder: ' . $e->getMessage()); }
}

/** Metode pengiriman aktif dari database (format sama dengan getShippingMethods lama). Cadangan bila tabel belum ada. */
function erpShippingMethods(PDO $pdo, int $totalQty = 1): array
{
    $out = [];
    try {
        $rows = $pdo->query('SELECT * FROM shipping_methods WHERE aktif = 1 ORDER BY urutan, id')->fetchAll();
    } catch (Throwable $e) { return []; }
    foreach ($rows as $r) {
        $bulky = $r['biaya_bulky'] !== null && $totalQty >= (int)$r['min_qty_bulky'];
        $out[$r['kode']] = [
            'label'     => $r['label'] . ($bulky && $r['kode'] === 'kargo' ? ' (disarankan)' : ''),
            'deskripsi' => $r['deskripsi'],
            'estimasi'  => $r['estimasi'],
            'biaya'     => $bulky ? (float)$r['biaya_bulky'] : (float)$r['biaya'],
            'icon'      => $r['icon'] ?: 'bi-truck',
            'tipe'      => $r['tipe'],
            'konfirmasi' => (int)($r['ongkir_konfirmasi'] ?? 0) === 1,   // ongkir ditetapkan toko setelah pesanan masuk
        ];
    }
    return $out;
}

/* ------------------------- KONDISI KEUANGAN ------------------------- */

/**
 * Pendapatan sah: pesanan TIDAK dibatalkan dan pembayaran TERAKHIR berstatus Lunas (diverifikasi).
 * Pembayaran 'Menunggu' tidak pernah dihitung sebagai lunas. Refund dikurangkan terpisah (tabel refunds).
 */
function erpRevenueCond(string $o = 'o'): string
{
    return "$o.status <> 'Dibatalkan' AND (SELECT p.status FROM payments p WHERE p.order_id = $o.id_order AND p.is_void = 0 ORDER BY p.id DESC LIMIT 1) = 'Lunas'";
}
