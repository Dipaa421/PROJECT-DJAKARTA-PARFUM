<?php
/**
 * Pengembalian & Penukaran — kebijakan retur diatur toko (jendela waktu dapat diubah).
 * Kebijakan: hanya pesanan berstatus Selesai, dalam jendela waktu (app_settings.retur_window_jam, default 24 jam),
 * dengan alasan terkait kualitas/kesalahan pesanan. Produk yang sudah dikonsumsi tidak otomatis kembali ke stok.
 */
const ERP_RETURN_TYPES   = ['refund' => 'Pengembalian dana', 'penggantian' => 'Penggantian produk', 'penukaran' => 'Penukaran produk'];
const ERP_RETURN_REASONS = ['Salah pesanan', 'Produk tidak sesuai', 'Kualitas bermasalah (basi/tumpah/rusak)', 'Pesanan tidak lengkap', 'Lainnya'];
const ERP_RETURN_STATUSES = ['Diajukan', 'Disetujui', 'Diproses', 'Selesai', 'Ditolak', 'Dibatalkan'];

function erpReturnWindowHours(PDO $pdo): int
{
    try { $v = $pdo->query("SELECT v FROM app_settings WHERE k = 'retur_window_jam'")->fetchColumn(); } catch (Throwable $e) { $v = false; }
    return ($v !== false && (int)$v > 0) ? (int)$v : 24;
}

/** Item pesanan beserta sisa qty yang masih boleh diajukan (qty dibeli - qty pada pengajuan aktif/selesai). */
function erpReturnableItems(PDO $pdo, int $orderId): array
{
    $st = $pdo->prepare("SELECT i.id_item, i.id_produk, i.nama_produk, i.harga_satuan, i.qty,
        COALESCE((SELECT SUM(ri.qty) FROM return_items ri JOIN returns r ON r.id = ri.return_id WHERE ri.order_item_id = i.id_item AND r.status NOT IN ('Ditolak','Dibatalkan')),0) AS sudah
        FROM order_items i WHERE i.id_order = ?");
    $st->execute([$orderId]);
    $out = [];
    foreach ($st->fetchAll() as $r) { $r['sisa'] = max(0, (int)$r['qty'] - (int)$r['sudah']); $out[] = $r; }
    return $out;
}

function erpReturnHistory(PDO $pdo, int $returnId, ?string $from, string $to, string $note = ''): void
{
    $pdo->prepare('INSERT INTO return_history (return_id, status_lama, status_baru, oleh, catatan) VALUES (?,?,?,?,?)')
        ->execute([$returnId, $from, $to, mb_substr(erpActor(), 0, 60), mb_substr($note, 0, 500)]);
}

/**
 * Buat pengajuan. $qtyByItem = [id_item => qty]. $byAdmin = true melewati batas jendela waktu (admin mencatat atas nama pelanggan).
 * @return int id returns
 */
function erpCreateReturn(PDO $pdo, int $userId, int $orderId, string $jenis, string $alasan, string $deskripsi, array $qtyByItem, ?string $foto = null, bool $byAdmin = false): int
{
    if (!isset(ERP_RETURN_TYPES[$jenis])) throw new RuntimeException('Jenis pengajuan tidak valid.');
    if (!in_array($alasan, ERP_RETURN_REASONS, true)) throw new RuntimeException('Alasan tidak valid.');
    if (mb_strlen($deskripsi) > 1000) throw new RuntimeException('Deskripsi terlalu panjang.');
    $pdo->beginTransaction();
    try {
        $o = $pdo->prepare('SELECT id_order, id_user, status, completed_at, created_at FROM orders WHERE id_order = ? FOR UPDATE');
        $o->execute([$orderId]);
        $ord = $o->fetch();
        if (!$ord || (!$byAdmin && (int)$ord['id_user'] !== $userId)) throw new RuntimeException('Pesanan tidak ditemukan.');
        if ($ord['status'] !== 'Selesai') throw new RuntimeException('Pengajuan hanya untuk pesanan yang sudah Selesai.');
        if (!$byAdmin) {
            $base = strtotime((string)($ord['completed_at'] ?: $ord['created_at']));
            if (time() - $base > erpReturnWindowHours($pdo) * 3600) throw new RuntimeException('Batas waktu pengajuan (' . erpReturnWindowHours($pdo) . ' jam setelah pesanan selesai) sudah lewat. Hubungi kami melalui halaman Kontak.');
        }
        $items = [];
        foreach (erpReturnableItems($pdo, $orderId) as $it) {
            $q = (int)($qtyByItem[$it['id_item']] ?? 0);
            if ($q <= 0) continue;
            if ($q > (int)$it['sisa']) throw new RuntimeException('Jumlah "' . $it['nama_produk'] . '" melebihi yang dapat diajukan (' . $it['sisa'] . ').');
            $items[] = [$it, $q];
        }
        if (!$items) throw new RuntimeException('Pilih minimal satu produk dan jumlahnya.');
        $kode = 'RTN' . date('ymd') . strtoupper(substr(bin2hex(random_bytes(3)), 0, 6));
        $total = 0.0; foreach ($items as [$it, $q]) $total += $q * (float)$it['harga_satuan'];
        $pdo->prepare("INSERT INTO returns (kode_retur, order_id, user_id, jenis, alasan, deskripsi, bukti_foto, status, refund_status, jumlah_refund) VALUES (?,?,?,?,?,?,?,'Diajukan',?,0)")
            ->execute([$kode, $orderId, (int)$ord['id_user'], $jenis, $alasan, $deskripsi ?: null, $foto, $jenis === 'refund' ? 'Menunggu' : 'Tidak Ada']);
        $rid = (int)$pdo->lastInsertId();
        $ins = $pdo->prepare('INSERT INTO return_items (return_id, order_item_id, product_id, nama_produk, qty, harga_satuan) VALUES (?,?,?,?,?,?)');
        foreach ($items as [$it, $q]) $ins->execute([$rid, (int)$it['id_item'], (int)$it['id_produk'], $it['nama_produk'], $q, $it['harga_satuan']]);
        erpReturnHistory($pdo, $rid, null, 'Diajukan', ($byAdmin ? 'Dicatat oleh admin. ' : '') . $alasan);
        $pdo->commit();
        return $rid;
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
}

/** Nilai maksimum refund = nilai item diajukan, dibatasi sisa pembayaran lunas yang belum direfund. */
function erpRefundCeiling(PDO $pdo, int $returnId): array
{
    $r = $pdo->prepare('SELECT order_id FROM returns WHERE id = ?'); $r->execute([$returnId]); $oid = (int)$r->fetchColumn();
    $i = $pdo->prepare('SELECT COALESCE(SUM(qty * harga_satuan),0) FROM return_items WHERE return_id = ?'); $i->execute([$returnId]);
    $items = (float)$i->fetchColumn();
    $p = $pdo->prepare("SELECT id, jumlah, refund_total FROM payments WHERE order_id = ? AND status = 'Lunas' AND is_void = 0 ORDER BY id DESC LIMIT 1"); $p->execute([$oid]);
    $pay = $p->fetch();
    $room = $pay ? (float)$pay['jumlah'] - (float)$pay['refund_total'] : 0.0;
    return ['max' => max(0.0, min($items, $room)), 'items' => $items, 'payment' => $pay ?: null, 'order_id' => $oid];
}

/** Tindakan admin atas pengajuan. $act: approve|reject|process|complete. */
function erpReturnAdminAction(PDO $pdo, int $returnId, string $act, string $note, ?float $refundAmount = null, bool $restock = false, ?int $adminId = null): string
{
    $pdo->beginTransaction();
    try {
        $st = $pdo->prepare('SELECT * FROM returns WHERE id = ? FOR UPDATE'); $st->execute([$returnId]); $r = $st->fetch();
        if (!$r) throw new RuntimeException('Pengajuan tidak ditemukan.');
        $from = $r['status'];
        if (in_array($from, ['Selesai', 'Ditolak', 'Dibatalkan'], true)) throw new RuntimeException('Pengajuan berstatus ' . $from . ' tidak dapat diubah lagi.');
        $adminId = $adminId ?? (isset($_SESSION['admin_id']) ? (int)$_SESSION['admin_id'] : null);
        $msg = '';
        if ($act === 'reject') {
            if (trim($note) === '') throw new RuntimeException('Catatan penolakan wajib diisi.');
            $pdo->prepare("UPDATE returns SET status='Ditolak', refund_status=IF(refund_status='Menunggu','Tidak Ada',refund_status), catatan_admin=?, diproses_oleh=?, updated_at=NOW() WHERE id=?")->execute([$note, $adminId, $returnId]);
            erpReturnHistory($pdo, $returnId, $from, 'Ditolak', $note); $msg = 'Pengajuan ditolak.';
        } elseif ($act === 'approve') {
            if ($from !== 'Diajukan') throw new RuntimeException('Hanya pengajuan berstatus Diajukan yang dapat disetujui.');
            $amount = 0.0;
            if ($r['jenis'] === 'refund') {
                $c = erpRefundCeiling($pdo, $returnId);
                if (!$c['payment']) throw new RuntimeException('Pesanan belum memiliki pembayaran Lunas yang terverifikasi; refund tidak dapat disetujui.');
                $amount = $refundAmount ?? $c['max'];
                if ($amount <= 0 || $amount > $c['max'] + 0.001) throw new RuntimeException('Nominal refund harus 1 s.d. ' . number_format($c['max'], 0, ',', '.') . '.');
            }
            $pdo->prepare("UPDATE returns SET status='Disetujui', jumlah_refund=?, catatan_admin=?, diproses_oleh=?, updated_at=NOW() WHERE id=?")->execute([$amount, $note ?: null, $adminId, $returnId]);
            erpReturnHistory($pdo, $returnId, $from, 'Disetujui', $note); $msg = 'Pengajuan disetujui.';
        } elseif ($act === 'process') {
            if ($from !== 'Disetujui') throw new RuntimeException('Setujui pengajuan terlebih dahulu.');
            $pdo->prepare("UPDATE returns SET status='Diproses', updated_at=NOW() WHERE id=?")->execute([$returnId]);
            erpReturnHistory($pdo, $returnId, $from, 'Diproses', $note); $msg = 'Pengajuan diproses.';
        } elseif ($act === 'complete') {
            if (!in_array($from, ['Disetujui', 'Diproses'], true)) throw new RuntimeException('Pengajuan harus disetujui sebelum diselesaikan.');
            if ($r['jenis'] === 'refund') {
                $c = erpRefundCeiling($pdo, $returnId);
                $amount = (float)$r['jumlah_refund'];
                if (!$c['payment'] || $amount <= 0 || $amount > $c['max'] + 0.001) throw new RuntimeException('Nominal refund melebihi sisa pembayaran lunas. Periksa data pembayaran.');
                $pdo->prepare('INSERT INTO refunds (return_id, order_id, payment_id, jumlah, metode, catatan, admin_id) VALUES (?,?,?,?,?,?,?)')
                    ->execute([$returnId, (int)$r['order_id'], (int)$c['payment']['id'], $amount, (string)($_POST['metode_refund'] ?? 'Manual'), mb_substr($note, 0, 255), $adminId]);
                $pdo->prepare('UPDATE payments SET refund_total = refund_total + ? WHERE id = ?')->execute([$amount, (int)$c['payment']['id']]);
                $pdo->prepare("UPDATE returns SET refund_status='Dikembalikan' WHERE id=?")->execute([$returnId]);
            }
            if ($restock) {
                foreach ($pdo->query('SELECT product_id, qty FROM return_items WHERE return_id = ' . (int)$returnId)->fetchAll() as $ri) {
                    if ((int)$ri['product_id'] > 0) erpStockMove($pdo, (int)$ri['product_id'], (int)$ri['qty'], 'retur', 'return', $returnId, 'Dikembalikan ke stok (pengajuan ' . $r['kode_retur'] . ')', $adminId);
                }
            }
            $pdo->prepare("UPDATE returns SET status='Selesai', catatan_admin=COALESCE(NULLIF(?, ''), catatan_admin), diproses_oleh=?, updated_at=NOW() WHERE id=?")->execute([$note, $adminId, $returnId]);
            erpReturnHistory($pdo, $returnId, $from, 'Selesai', $note);
            $msg = $r['jenis'] === 'refund' ? 'Refund dicatat dan pengajuan selesai.' : 'Pengajuan selesai.';
        } else throw new RuntimeException('Aksi tidak dikenali.');
        $pdo->commit();
        if (function_exists('adminLog')) adminLog($pdo, 'retur', $act, $r['kode_retur'] . ($refundAmount !== null ? ' nominal=' . $refundAmount : ''));
        return $msg;
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
}
