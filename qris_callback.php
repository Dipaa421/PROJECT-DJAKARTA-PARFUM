<?php
/**
 * Notifikasi pembayaran QRIS dari provider (Midtrans / Xendit).
 * Hanya memproses permintaan yang tanda tangan/token-nya valid dan nominalnya sama persis dengan tagihan.
 * Tanpa kredensial di environment, endpoint menjawab 503 dan TIDAK mengubah apa pun.
 * Konfirmasi otomatis berlaku hanya bila admin mengaktifkannya (Admin > Pembayaran > QRIS Dinamis).
 */
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/session.php';
require_once __DIR__ . '/includes/payment_config.php';

header('Content-Type: application/json; charset=utf-8');
$reply = function (int $code, string $msg): never { http_response_code($code); echo json_encode(['message' => $msg]); exit; };

if ($_SERVER['REQUEST_METHOD'] !== 'POST') $reply(405, 'Method not allowed');
$cfg = qrisProviderConfig();
$provider = (string)($_GET['provider'] ?? '');
if (!$cfg['ready'] || $cfg['provider'] !== $provider || qrisSetting('qris_auto_confirm', '0') !== '1') $reply(503, 'Callback tidak aktif');

$raw = file_get_contents('php://input');
if (strlen((string)$raw) > 65536) $reply(413, 'Terlalu besar');
$j = json_decode((string)$raw, true);
if (!is_array($j)) $reply(400, 'JSON tidak valid');

try {
    if ($provider === 'midtrans') {
        $oid = (string)($j['order_id'] ?? ''); $sc = (string)($j['status_code'] ?? ''); $gross = (string)($j['gross_amount'] ?? '');
        $expect = hash('sha512', $oid . $sc . $gross . qrisEnv('QRIS_MIDTRANS_SERVER_KEY'));
        if (!hash_equals($expect, (string)($j['signature_key'] ?? ''))) $reply(403, 'Tanda tangan salah');
        if (($j['transaction_status'] ?? '') !== 'settlement') $reply(200, 'Diabaikan (belum settlement)');
        $r = qrisConfirmPaid($pdo, $oid, (float)$gross, 'Midtrans');
    } else {
        if (!hash_equals(qrisEnv('QRIS_XENDIT_CALLBACK_TOKEN'), (string)($_SERVER['HTTP_X_CALLBACK_TOKEN'] ?? ''))) $reply(403, 'Token salah');
        $d = $j['data'] ?? $j;
        if (strtoupper((string)($d['status'] ?? '')) !== 'SUCCEEDED') $reply(200, 'Diabaikan (belum berhasil)');
        $r = qrisConfirmPaid($pdo, (string)($d['reference_id'] ?? ''), (float)($d['amount'] ?? 0), 'Xendit');
    }
    $reply($r['ok'] ? 200 : 422, $r['message']);
} catch (Throwable $e) {
    error_log('[Djakarta Parfum] qris_callback: ' . $e->getMessage());
    $reply(500, 'Gagal memproses');
}
