<?php
/**
 * Voucher checkout Djakarta Parfum.
 *
 * Aturan hitung:
 *  - Diskon dihitung dari SUBTOTAL PRODUK (sudah memakai harga promo produk). Ongkos kirim tidak didiskon.
 *  - Persentase: subtotal x nilai% (dibulatkan ke rupiah), dibatasi maks_potongan bila diisi.
 *  - Nominal   : nilai tetap. Diskon tidak pernah melebihi subtotal -> total bayar tidak mungkin negatif.
 *  - Voucher TIDAK dapat digabung dengan reward/diskon Loyalty (orders.loyalty_discount > 0). Loyalty saat ini nonaktif
 *    (FEATURE_LOYALTY=false), tetapi aturannya sudah dipasang agar tidak terjadi diskon ganda bila fitur itu dinyalakan.
 *  - Semua validasi di server. Nominal diskon dari browser TIDAK pernah dipercaya.
 *  - Waktu memakai zona Asia/Jakarta (shopNowString) seperti promo produk.
 */

const VOUCHER_JENIS = ['persen' => 'Persentase (%)', 'nominal' => 'Potongan Nominal (Rp)'];

function voucherNormalizeCode(string $code): string
{
    $code = strtoupper(trim($code));
    $code = preg_replace('/[^A-Z0-9_-]+/', '', $code) ?? '';
    return substr($code, 0, 40);
}

function voucherFind(PDO $pdo, string $code, bool $lock = false): ?array
{
    $code = voucherNormalizeCode($code);
    if ($code === '') return null;
    $st = $pdo->prepare('SELECT * FROM vouchers WHERE kode = ? AND deleted_at IS NULL LIMIT 1' . ($lock ? ' FOR UPDATE' : ''));
    $st->execute([$code]);
    return $st->fetch() ?: null;
}

/** nonaktif | terjadwal | kedaluwarsa | habis | aktif */
function voucherStatus(array $v, ?string $now = null): string
{
    $now = $now ?? shopNowString();
    if ((int)$v['aktif'] !== 1) return 'nonaktif';
    if (!empty($v['berakhir_at']) && (string)$v['berakhir_at'] < $now) return 'kedaluwarsa';
    if (!empty($v['mulai_at']) && (string)$v['mulai_at'] > $now) return 'terjadwal';
    if ($v['kuota'] !== null && (int)$v['terpakai'] >= (int)$v['kuota']) return 'habis';
    return 'aktif';
}

function voucherStatusLabel(string $s): string
{
    return ['aktif' => 'Aktif', 'nonaktif' => 'Nonaktif', 'terjadwal' => 'Terjadwal', 'kedaluwarsa' => 'Kedaluwarsa', 'habis' => 'Kuota Habis'][$s] ?? $s;
}

/** Teks ringkas nilai, mis. "10% (maks. Rp 20.000)" atau "Rp 15.000". */
function voucherValueText(array $v): string
{
    if ($v['jenis'] === 'persen') {
        $t = rtrim(rtrim(number_format((float)$v['nilai'], 2, ',', '.'), '0'), ',') . '%';
        if ($v['maks_potongan'] !== null && (float)$v['maks_potongan'] > 0) $t .= ' (maks. ' . formatRupiah($v['maks_potongan']) . ')';
        return $t;
    }
    return formatRupiah($v['nilai']);
}

/** Potongan rupiah untuk subtotal tertentu (tanpa memeriksa syarat). */
function voucherCompute(array $v, float $subtotal): float
{
    $subtotal = max(0.0, $subtotal);
    $disc = $v['jenis'] === 'persen' ? round($subtotal * (float)$v['nilai'] / 100) : (float)$v['nilai'];
    if ($v['jenis'] === 'persen' && $v['maks_potongan'] !== null && (float)$v['maks_potongan'] > 0) $disc = min($disc, (float)$v['maks_potongan']);
    return max(0.0, min($disc, $subtotal));
}

function voucherUserUses(PDO $pdo, int $voucherId, int $userId): int
{
    $st = $pdo->prepare("SELECT COUNT(*) FROM voucher_usages WHERE voucher_id = ? AND user_id = ? AND status = 'dipakai'");
    $st->execute([$voucherId, $userId]);
    return (int)$st->fetchColumn();
}

/**
 * Validasi lengkap di backend.
 * @param bool $lock true = kunci baris voucher (SELECT ... FOR UPDATE). WAJIB dipakai di dalam transaksi pembuatan pesanan.
 * @return array{ok:bool,message:string,voucher:?array,discount:float}
 */
function voucherValidate(PDO $pdo, string $code, int $userId, float $subtotal, bool $lock = false, float $loyaltyDiscount = 0.0): array
{
    $fail = fn(string $m) => ['ok' => false, 'message' => $m, 'voucher' => null, 'discount' => 0.0];
    if (voucherNormalizeCode($code) === '') return $fail('Masukkan kode voucher.');
    if (!shopHasTable($pdo, 'vouchers')) return $fail('Fitur voucher belum siap. Hubungi admin.');
    if ($userId <= 0) return $fail('Silakan login untuk memakai voucher.');

    $v = voucherFind($pdo, $code, $lock);
    if (!$v) return $fail('Kode voucher tidak ditemukan.');

    switch (voucherStatus($v)) {
        case 'nonaktif':    return $fail('Voucher ini sedang tidak aktif.');
        case 'terjadwal':   return $fail('Voucher belum berlaku. Mulai ' . shopPromoDateText($v['mulai_at']) . '.');
        case 'kedaluwarsa': return $fail('Voucher sudah kedaluwarsa.');
        case 'habis':       return $fail('Kuota voucher sudah habis.');
    }
    if ($loyaltyDiscount > 0) return $fail('Voucher tidak dapat digabung dengan reward loyalty.');
    if ($subtotal < (float)$v['min_transaksi']) return $fail('Minimal belanja ' . formatRupiah($v['min_transaksi']) . ' untuk memakai voucher ini.');
    if ((int)$v['batas_per_user'] > 0 && voucherUserUses($pdo, (int)$v['id'], $userId) >= (int)$v['batas_per_user']) {
        return $fail('Kamu sudah mencapai batas pemakaian voucher ini.');
    }
    $disc = voucherCompute($v, $subtotal);
    if ($disc <= 0) return $fail('Voucher ini tidak memberi potongan untuk pesananmu.');
    return ['ok' => true, 'message' => 'Voucher berhasil dipakai. Kamu hemat ' . formatRupiah($disc) . '.', 'voucher' => $v, 'discount' => $disc];
}

/**
 * Catat pemakaian (di dalam transaksi checkout, SETELAH baris pesanan dibuat dan voucherValidate(..., lock: true) lolos).
 * Kuota dikurangi dengan UPDATE bersyarat sehingga tidak mungkin melebihi batas walau ada checkout bersamaan.
 */
function voucherConsume(PDO $pdo, array $voucher, int $userId, int $orderId, float $discount): void
{
    if (!$pdo->inTransaction()) throw new LogicException('voucherConsume wajib dipanggil di dalam transaksi.');
    $up = $pdo->prepare('UPDATE vouchers SET terpakai = terpakai + 1 WHERE id = ? AND (kuota IS NULL OR terpakai < kuota)');
    $up->execute([(int)$voucher['id']]);
    if ($up->rowCount() < 1) throw new RuntimeException('Kuota voucher sudah habis.');
    $pdo->prepare("INSERT INTO voucher_usages (voucher_id, order_id, user_id, kode, potongan, status) VALUES (?,?,?,?,?, 'dipakai')")
        ->execute([(int)$voucher['id'], $orderId, $userId, $voucher['kode'], $discount]);
}

/** Kembalikan pemakaian voucher sebuah pesanan (pesanan dibatalkan). Idempoten: hanya berefek sekali. */
function voucherRelease(PDO $pdo, int $orderId): bool
{
    if ($orderId <= 0 || !shopHasTable($pdo, 'voucher_usages')) return false;
    $own = !$pdo->inTransaction();
    if ($own) $pdo->beginTransaction();
    try {
        $st = $pdo->prepare("SELECT id, voucher_id FROM voucher_usages WHERE order_id = ? AND status = 'dipakai' FOR UPDATE");
        $st->execute([$orderId]);
        $u = $st->fetch();
        $released = false;
        if ($u) {
            $r = $pdo->prepare("UPDATE voucher_usages SET status = 'dibatalkan', released_at = NOW() WHERE id = ? AND status = 'dipakai'");
            $r->execute([(int)$u['id']]);
            if ($r->rowCount() > 0) {
                $pdo->prepare('UPDATE vouchers SET terpakai = GREATEST(terpakai - 1, 0) WHERE id = ?')->execute([(int)$u['voucher_id']]);
                $released = true;
            }
        }
        if ($own) $pdo->commit();
        return $released;
    } catch (Throwable $e) {
        if ($own && $pdo->inTransaction()) $pdo->rollBack();
        error_log('[Djakarta Parfum] voucherRelease: ' . $e->getMessage());
        if (!$own) throw $e;
        return false;
    }
}

/** Ekspresi SQL total diskon pesanan (loyalty + voucher) untuk laporan; aman bila kolom voucher belum ada. */
function voucherDiscountSql(PDO $pdo, string $alias = 'o'): string
{
    return shopColumnExists($pdo, 'orders', 'voucher_discount')
        ? "($alias.loyalty_discount + $alias.voucher_discount)"
        : "$alias.loyalty_discount";
}

/** Angka untuk JSON/ringkasan checkout. Semua dihitung server. */
function voucherSummary(float $subtotal, float $ongkir, float $discount): array
{
    $discount = max(0.0, min($discount, $subtotal));
    return ['subtotal' => $subtotal, 'ongkir' => $ongkir, 'diskon_voucher' => $discount, 'total' => max(0.0, $subtotal - $discount + $ongkir)];
}
