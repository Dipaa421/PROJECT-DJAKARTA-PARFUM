<?php
/**
 * Dynamic QRIS Djakarta Parfum.
 *
 * Tiga sumber QR, dipilih berurutan (yang pertama tersedia dipakai):
 *   1. PROVIDER  : API payment provider yang mendukung Dynamic QRIS (Midtrans / Xendit). Kredensial HANYA dari environment variable.
 *   2. PAYLOAD   : payload QRIS RESMI merchant Djakarta Parfum (disalin admin dari QRIS asli miliknya) dikonversi ke QRIS dinamis:
 *                  nominal = orders.total_bayar + referensi unik, CRC dihitung ulang. Identitas merchant tidak diubah.
 *   3. GAMBAR    : QRIS statis (gambar unggahan admin) -> pelanggan mengetik nominal sendiri. Tidak pernah dilabeli "dinamis".
 *
 * Verifikasi pembayaran:
 *   - Mode PAYLOAD dan GAMBAR tidak punya notifikasi pembayaran -> status tetap "Menunggu" sampai admin memverifikasi bukti.
 *   - Mode PROVIDER dapat dikonfirmasi otomatis HANYA lewat qris_callback.php dengan tanda tangan/token provider yang valid
 *     dan nominal yang sama persis. Selama callback belum aktif, status tetap "Menunggu".
 *
 * Satu pesanan + satu nominal = satu QR: referensi disimpan di qris_transactions sehingga refresh halaman tidak membuat QR baru.
 */

/* ------------------------------ Konfigurasi ------------------------------ */

/** Baca environment variable (getenv / $_ENV / $_SERVER, agar jalan di Apache SetEnv maupun php-fpm). */
function qrisEnv(string $name, string $default = ''): string
{
    $v = getenv($name);
    if ($v === false || $v === '') $v = $_ENV[$name] ?? $_SERVER[$name] ?? '';
    $v = is_string($v) ? trim($v) : '';
    return $v !== '' ? $v : $default;
}

function qrisSetting(string $key, string $default = ''): string
{
    $pdo = $GLOBALS['pdo'] ?? null;
    if (!($pdo instanceof PDO)) return $default;
    static $cache = [];
    if (!array_key_exists($key, $cache)) {
        try { $cache[$key] = function_exists('hcSettingGet') ? hcSettingGet($pdo, $key, null) : null; } catch (Throwable $e) { $cache[$key] = null; }
    }
    return $cache[$key] === null ? $default : (string)$cache[$key];
}

/** Payload QRIS statis resmi merchant yang valid (dari konstanta atau pengaturan admin). '' bila belum ada / tidak valid. */
function qrisActiveStaticPayload(): string
{
    if (qrisSetting('qris_dynamic_enabled', '1') !== '1') return '';
    $cand = [qrisSetting('qris_static_payload', ''), SHOP_QRIS_STATIC];
    foreach ($cand as $p) {
        $p = trim((string)$p);
        if ($p !== '' && shopQrisParse($p) !== null) return $p;
    }
    return '';
}

/** @return array{provider:string,ready:bool,missing:string[],expiry:int,auto_confirm:bool,env:string} */
function qrisProviderConfig(): array
{
    $provider = qrisSetting('qris_provider', 'none');
    if (!in_array($provider, ['midtrans', 'xendit'], true)) $provider = 'none';
    $missing = [];
    if (qrisSetting('qris_dynamic_enabled', '1') !== '1') $provider = 'none';
    if ($provider === 'midtrans' && qrisEnv('QRIS_MIDTRANS_SERVER_KEY') === '') $missing[] = 'QRIS_MIDTRANS_SERVER_KEY';
    if ($provider === 'xendit' && qrisEnv('QRIS_XENDIT_SECRET_KEY') === '') $missing[] = 'QRIS_XENDIT_SECRET_KEY';
    if ($provider !== 'none' && !function_exists('curl_init')) $missing[] = 'ekstensi PHP cURL';
    $exp = (int)qrisSetting('qris_expiry_minutes', '30');
    $exp = max(5, min(1440, $exp > 0 ? $exp : 30));
    return [
        'provider' => $provider,
        'ready' => $provider !== 'none' && !$missing,
        'missing' => $missing,
        'expiry' => $exp,
        // Konfirmasi otomatis hanya bila callback provider sudah dikonfigurasi (token/server key ada) DAN admin mengaktifkannya.
        'auto_confirm' => $provider !== 'none' && !$missing && qrisSetting('qris_auto_confirm', '0') === '1'
            && ($provider === 'midtrans' || qrisEnv('QRIS_XENDIT_CALLBACK_TOKEN') !== ''),
        'env' => qrisEnv('QRIS_MIDTRANS_ENV', 'sandbox') === 'production' ? 'production' : 'sandbox',
    ];
}

/** Mode QRIS yang akan dipakai tanpa memanggil jaringan: provider | payload | image | demo. */
function qrisAvailableMode(): string
{
    if (qrisProviderConfig()['ready']) return 'provider';
    if (qrisActiveStaticPayload() !== '') return 'payload';
    $cfg = function_exists('shopQrisConfig') ? shopQrisConfig() : null;
    if ($cfg && is_file(__DIR__ . '/../' . $cfg['image'])) return 'image';
    return 'demo';
}

/* ------------------------------ Provider API ------------------------------ */

/** POST JSON dengan cURL. @return array{0:int,1:?array} [http_status, body] */
function qrisHttpJson(string $url, array $headers, array $body): array
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode($body, JSON_UNESCAPED_UNICODE),
        CURLOPT_HTTPHEADER => array_merge(['Content-Type: application/json', 'Accept: application/json'], $headers),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 6,
        CURLOPT_TIMEOUT => 12,
        CURLOPT_SSL_VERIFYPEER => true,
    ]);
    $raw = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    if ($raw === false) error_log('[Djakarta Parfum] QRIS provider cURL: ' . curl_error($ch));
    curl_close($ch);
    $json = is_string($raw) ? json_decode($raw, true) : null;
    return [$code, is_array($json) ? $json : null];
}

/**
 * Minta QR dinamis ke provider. @return array{qr:string,provider_ref:string,expires_at:?string}|null  (null = gagal, kredensial tidak dibocorkan)
 */
function qrisProviderCharge(array $cfg, string $reference, float $amount): ?array
{
    if (!$cfg['ready']) return null;
    $expiresTs = time() + $cfg['expiry'] * 60;
    try {
        if ($cfg['provider'] === 'midtrans') {
            if (floor($amount) != $amount) return null;   // Midtrans hanya menerima rupiah bulat
            $url = $cfg['env'] === 'production' ? 'https://api.midtrans.com/v2/charge' : 'https://api.sandbox.midtrans.com/v2/charge';
            [$code, $j] = qrisHttpJson($url, ['Authorization: Basic ' . base64_encode(qrisEnv('QRIS_MIDTRANS_SERVER_KEY') . ':')], [
                'payment_type' => 'qris',
                'transaction_details' => ['order_id' => $reference, 'gross_amount' => (int)$amount],
                'qris' => ['acquirer' => 'gopay'],
                'custom_expiry' => ['expiry_duration' => $cfg['expiry'], 'unit' => 'minute'],
            ]);
            if (!$j || !in_array((string)($j['status_code'] ?? ''), ['200', '201'], true) || empty($j['qr_string'])) {
                error_log('[Djakarta Parfum] Midtrans QRIS gagal: http ' . $code . ' ' . ($j['status_message'] ?? 'tanpa respons'));
                return null;
            }
            return ['qr' => (string)$j['qr_string'], 'provider_ref' => (string)($j['transaction_id'] ?? ''), 'expires_at' => date('Y-m-d H:i:s', $expiresTs)];
        }
        if ($cfg['provider'] === 'xendit') {
            [$code, $j] = qrisHttpJson('https://api.xendit.co/qr_codes', [
                'Authorization: Basic ' . base64_encode(qrisEnv('QRIS_XENDIT_SECRET_KEY') . ':'),
                'api-version: 2022-07-31',
            ], [
                'reference_id' => $reference, 'type' => 'DYNAMIC', 'currency' => 'IDR', 'amount' => (int)round($amount),
                'expires_at' => gmdate('Y-m-d\TH:i:s\Z', $expiresTs),
            ]);
            if (!$j || empty($j['qr_string'])) {
                error_log('[Djakarta Parfum] Xendit QRIS gagal: http ' . $code . ' ' . ($j['message'] ?? 'tanpa respons'));
                return null;
            }
            return ['qr' => (string)$j['qr_string'], 'provider_ref' => (string)($j['id'] ?? ''), 'expires_at' => date('Y-m-d H:i:s', $expiresTs)];
        }
    } catch (Throwable $e) {
        error_log('[Djakarta Parfum] QRIS provider: ' . $e->getMessage());
    }
    return null;
}

/* ------------------------------ QR per pesanan ------------------------------ */

function qrisMerchantIdentity(): array
{
    $cfg = shopQrisConfig();
    $static = qrisActiveStaticPayload();
    $info = $static !== '' ? shopQrisPayloadInfo($static) : null;
    $name = qrisSetting('qris_name', '') ?: ($info['name'] ?? '') ?: $cfg['name'];
    $nmid = qrisSetting('qris_nmid', '') ?: ($info['nmid'] ?? '') ?: $cfg['nmid'];
    return ['name' => $name, 'nmid' => $nmid];
}

/**
 * QRIS dinamis untuk SATU pesanan. Dipakai bayar.php.
 * Memakai ulang QR yang masih berlaku (pesanan + nominal sama) -> refresh halaman TIDAK membuat transaksi QRIS baru.
 * Nominal selalu diambil dari orders.total_bayar (bukan dari browser).
 * @return array|null  null = tidak ada sumber dinamis (pemanggil memakai QRIS statis / contoh).
 */
function qrisForOrder(PDO $pdo, array $order, ?array $payment = null): ?array
{
    if (!shopHasTable($pdo, 'qris_transactions')) return null;
    $mode = qrisAvailableMode();
    if ($mode !== 'provider' && $mode !== 'payload') return null;

    $orderId = (int)$order['id_order'];
    $amount = round((float)$order['total_bayar'], 2);
    if ($orderId <= 0 || $amount <= 0) return null;
    $kode = (string)$order['kode_pesanan'];
    $cfg = qrisProviderConfig();
    $lockName = 'hc_qris_' . $orderId;
    $locked = false;
    try {
        $lk = $pdo->prepare('SELECT GET_LOCK(?, 5)'); $lk->execute([$lockName]); $locked = (int)$lk->fetchColumn() === 1;

        $now = date('Y-m-d H:i:s');
        // Reuse: baris aktif, nominal identik dan belum kedaluwarsa, dari mode yang sama.
        $st = $pdo->prepare("SELECT * FROM qris_transactions WHERE order_id = ? AND status = 'aktif' ORDER BY id DESC");
        $st->execute([$orderId]);
        foreach ($st->fetchAll() as $row) {
            $stale = (abs((float)$row['amount'] - $amount) > 0.001)
                || ($row['expires_at'] !== null && (string)$row['expires_at'] <= $now)
                || ($row['mode'] === 'provider' && $mode !== 'provider')
                || ($row['mode'] === 'payload' && $mode === 'provider');
            if ($stale) {
                $pdo->prepare("UPDATE qris_transactions SET status = ?, updated_at = NOW() WHERE id = ? AND status = 'aktif'")
                    ->execute([($row['expires_at'] !== null && (string)$row['expires_at'] <= $now) ? 'kedaluwarsa' : 'batal', (int)$row['id']]);
                continue;
            }
            return qrisRowToInfo($row, $cfg);
        }

        // Buat baru.
        $ref = 'HC' . $orderId . '-' . substr(bin2hex(random_bytes(6)), 0, 12);
        $qr = null; $used = $mode; $provRef = null; $expires = null;
        if ($mode === 'provider') {
            $r = qrisProviderCharge($cfg, $ref, $amount);
            if ($r) { $qr = $r['qr']; $provRef = $r['provider_ref']; $expires = $r['expires_at']; }
            else { $used = 'payload'; }   // provider gagal -> coba payload merchant, bila ada
        }
        if ($qr === null && $used === 'payload') {
            $static = qrisActiveStaticPayload();
            if ($static !== '') $qr = shopQrisDynamic($static, $amount, $kode);
        }
        if ($qr === null) return null;

        $pdo->prepare('INSERT INTO qris_transactions (order_id, payment_id, kode_pesanan, amount, mode, provider, referensi, provider_ref, qr_string, status, expires_at)
                       VALUES (?,?,?,?,?,?,?,?,?,?,?)')
            ->execute([$orderId, $payment['id'] ?? null, $kode, $amount, $used === 'provider' ? 'provider' : 'payload',
                $used === 'provider' ? $cfg['provider'] : null, $ref, $provRef, $qr, 'aktif', $expires]);
        $row = ['id' => (int)$pdo->lastInsertId(), 'amount' => $amount, 'mode' => $used === 'provider' ? 'provider' : 'payload',
            'provider' => $used === 'provider' ? $cfg['provider'] : null, 'referensi' => $ref, 'qr_string' => $qr, 'expires_at' => $expires];
        return qrisRowToInfo($row, $cfg);
    } catch (Throwable $e) {
        error_log('[Djakarta Parfum] qrisForOrder: ' . $e->getMessage());
        return null;
    } finally {
        if ($locked) { try { $pdo->prepare('SELECT RELEASE_LOCK(?)')->execute([$lockName]); } catch (Throwable $e) {} }
    }
}

function qrisRowToInfo(array $row, array $cfg): array
{
    $id = qrisMerchantIdentity();
    $auto = $row['mode'] === 'provider' && $cfg['auto_confirm'];
    return [
        'mode' => 'dynamic', 'payload' => (string)$row['qr_string'],
        'name' => $id['name'], 'nmid' => $id['nmid'],
        'source' => $row['mode'], 'provider' => $row['provider'] ?? null, 'static' => false,
        'referensi' => $row['referensi'], 'amount' => (float)$row['amount'], 'expires_at' => $row['expires_at'] ?? null,
        'auto_confirm' => $auto,   // true hanya bila callback provider aktif; selain itu pembayaran diverifikasi admin
    ];
}

/* ------------------------------ Callback provider ------------------------------ */

/**
 * Tandai transaksi QRIS dibayar dan pembayaran Lunas — HANYA dipanggil dari qris_callback.php setelah tanda tangan valid.
 * Nominal wajib sama persis dengan transaksi QR dan dengan orders.total_bayar.
 * @return array{ok:bool,message:string}
 */
function qrisConfirmPaid(PDO $pdo, string $reference, float $paidAmount, string $providerLabel): array
{
    $st = $pdo->prepare('SELECT * FROM qris_transactions WHERE referensi = ? LIMIT 1');
    $st->execute([$reference]);
    $qt = $st->fetch();
    if (!$qt) return ['ok' => false, 'message' => 'Referensi tidak dikenal.'];
    if ($qt['status'] === 'dibayar') return ['ok' => true, 'message' => 'Sudah tercatat.'];
    if (abs($paidAmount - (float)$qt['amount']) > 0.5) {
        error_log('[Djakarta Parfum] QRIS callback nominal tidak cocok untuk ' . $reference);
        return ['ok' => false, 'message' => 'Nominal tidak cocok.'];
    }
    $o = $pdo->prepare('SELECT id_order, total_bayar, status FROM orders WHERE id_order = ?');
    $o->execute([(int)$qt['order_id']]);
    $order = $o->fetch();
    if (!$order || abs((float)$order['total_bayar'] - (float)$qt['amount']) > 0.5) return ['ok' => false, 'message' => 'Total pesanan berbeda dengan nominal QR.'];
    if ($order['status'] === 'Dibatalkan') return ['ok' => false, 'message' => 'Pesanan sudah dibatalkan.'];

    $p = $pdo->prepare('SELECT id, status FROM payments WHERE order_id = ? AND is_void = 0 ORDER BY id DESC LIMIT 1');
    $p->execute([(int)$qt['order_id']]);
    $pay = $p->fetch();
    if (!$pay) return ['ok' => false, 'message' => 'Data pembayaran tidak ditemukan.'];

    $pdo->prepare("UPDATE qris_transactions SET status = 'dibayar', paid_at = NOW(), updated_at = NOW() WHERE id = ? AND status = 'aktif'")->execute([(int)$qt['id']]);
    if ($pay['status'] === 'Menunggu') {
        if (!function_exists('adminUpdatePaymentStatus')) require_once __DIR__ . '/admin_setup.php';
        adminUpdatePaymentStatus($pdo, (int)$pay['id'], 'Lunas');
        $pdo->prepare('UPDATE payments SET referensi = ?, jumlah_dibayar = ?, catatan = ? WHERE id = ?')
            ->execute([substr($reference, 0, 80), $paidAmount, 'Dikonfirmasi otomatis oleh ' . $providerLabel . ' (notifikasi pembayaran QRIS)', (int)$pay['id']]);
    }
    return ['ok' => true, 'message' => 'Pembayaran dikonfirmasi.'];
}
