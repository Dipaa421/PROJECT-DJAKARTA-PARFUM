<?php
/**
 * QRIS toko.
 * QRIS bawaan dikonversi menjadi dinamis agar nominal total pesanan terisi otomatis.
 * Jika admin mengunggah QRIS baru, gambar unggahan dipakai apa adanya sebagai QRIS statis.
 * QRIS dinamis harus berasal dari payload merchant asli yang valid; jangan mengganti isi ini
 * dengan payload milik merchant lain. Nama penerima di aplikasi pembayaran tetap nama terdaftar QRIS.
 */
const SHOP_QRIS_STATIC = '';   // Kosongkan: gunakan menu Admin > Pengaturan Pembayaran untuk mengunggah QRIS Djakarta Parfum sendiri.
/** Gambar QRIS bawaan project (QRIS statis asli toko). */
const SHOP_QRIS_IMAGE  = 'assets/qris.png';
/** Nama penerima & NMID PERSIS seperti tercetak pada gambar QRIS di atas (bukan nama brand Djakarta Parfum). */
const SHOP_QRIS_NAME   = 'Djakarta Parfum';
const SHOP_QRIS_NMID   = '';
/** Folder unggahan QRIS dari admin (relatif terhadap root aplikasi). */
const SHOP_QRIS_UPLOAD_DIR = 'uploads/qris';

/**
 * Konfigurasi metode pembayaran toko.
 * !!! GANTI nomor rekening / nomor e-wallet di bawah dengan milik toko sebelum dipakai sungguhan. !!!
 * Nilai yang diawali "0000" dianggap contoh: admin akan melihat peringatan di menu Pembayaran,
 * dan pelanggan diberi tahu bahwa nomor tujuan belum final.
 * Pembayaran bersifat manual: pelanggan transfer lalu unggah bukti, admin mengonfirmasi di Admin → Pembayaran.
 * (Belum terhubung ke payment gateway otomatis seperti Midtrans/Xendit.)
 *
 * Checkout pelanggan hanya menawarkan COD dan QRIS. Transfer bank & e-wallet lama ditandai 'legacy': TIDAK tampil di
 * checkout baru, tetapi tetap ada di sini agar riwayat pesanan/pembayaran lama tetap terbaca (shopPaymentChannel(), forCheckout=false).
 */
function shopPaymentChannels(bool $forCheckout = false): array
{
    $all = [
        'cod' => [
            'group' => 'COD', 'label' => 'Bayar di Tempat (COD)', 'icon' => 'bi-cash-coin',
            'desc' => 'Bayar tunai saat pesanan diterima. Pembayaran dicatat lunas setelah dikonfirmasi toko.',
        ],
        'bca'     => ['legacy' => true, 'group' => 'Transfer Bank', 'label' => 'BCA',     'icon' => 'bi-bank', 'tujuan' => '0000 0000 00',   'nama' => 'Djakarta Parfum', 'desc' => 'Transfer bank BCA'],
        'bri'     => ['legacy' => true, 'group' => 'Transfer Bank', 'label' => 'BRI',     'icon' => 'bi-bank', 'tujuan' => '0000 0000 0000 000', 'nama' => 'Djakarta Parfum', 'desc' => 'Transfer bank BRI'],
        'mandiri' => ['legacy' => true, 'group' => 'Transfer Bank', 'label' => 'Mandiri', 'icon' => 'bi-bank', 'tujuan' => '0000 0000 0000',  'nama' => 'Djakarta Parfum', 'desc' => 'Transfer bank Mandiri'],
        'bni'     => ['legacy' => true, 'group' => 'Transfer Bank', 'label' => 'BNI',     'icon' => 'bi-bank', 'tujuan' => '0000 0000 00',   'nama' => 'Djakarta Parfum', 'desc' => 'Transfer bank BNI'],
        'qris' => [
            'group' => 'QRIS', 'label' => 'QRIS', 'icon' => 'bi-qr-code-scan', 'nama' => shopQrisConfig()['name'],
            'desc' => 'Scan barcode QRIS dengan e-wallet atau m-banking apa pun (OVO, DANA, GoPay, ShopeePay, LinkAja, BCA mobile, dll).',
        ],
        'ovo'       => ['legacy' => true, 'group' => 'E-Wallet', 'label' => 'OVO',       'icon' => 'bi-phone', 'tujuan' => '0000 0000 0000', 'nama' => 'Djakarta Parfum', 'desc' => 'Kirim ke nomor OVO'],
        'dana'      => ['legacy' => true, 'group' => 'E-Wallet', 'label' => 'DANA',      'icon' => 'bi-phone', 'tujuan' => '0000 0000 0000', 'nama' => 'Djakarta Parfum', 'desc' => 'Kirim ke nomor DANA'],
        'gopay'     => ['legacy' => true, 'group' => 'E-Wallet', 'label' => 'GoPay',     'icon' => 'bi-phone', 'tujuan' => '0000 0000 0000', 'nama' => 'Djakarta Parfum', 'desc' => 'Kirim ke nomor GoPay'],
        'shopeepay' => ['legacy' => true, 'group' => 'E-Wallet', 'label' => 'ShopeePay', 'icon' => 'bi-phone', 'tujuan' => '0000 0000 0000', 'nama' => 'Djakarta Parfum', 'desc' => 'Kirim ke nomor ShopeePay'],
    ];
    // Mode PEMBAYARAN DEMO (hanya env development): rekening/e-wallet contoh agar alur transfer & e-wallet dapat diuji.
    // Nomor di bawah adalah FIKTIF dan jelas ditandai demo; nonaktif otomatis pada env production.
    if (defined('DP_DEMO_PAYMENT') && DP_DEMO_PAYMENT) {
        $demoNo = ['bca' => '1234 5678 90', 'bri' => '1234 5678 9012 345', 'mandiri' => '1234 5678 9012', 'bni' => '1234 5678 90', 'ovo' => '0812 3456 7890', 'dana' => '0812 3456 7890', 'gopay' => '0812 3456 7890', 'shopeepay' => '0812 3456 7890'];
        foreach ($demoNo as $k => $no) {
            if (!isset($all[$k])) continue;
            unset($all[$k]['legacy']); $all[$k]['tujuan'] = $no; $all[$k]['demo'] = true; $all[$k]['nama'] = 'Djakarta Parfum (DEMO)';
            $all[$k]['desc'] = 'REKENING DEMO untuk simulasi — jangan transfer uang sungguhan.';
        }
        if (!$forCheckout) return $all;
        return array_filter($all, fn($c) => empty($c['legacy']));
    }
    // Produksi: metode Transfer Bank / E-Wallet yang diaktifkan admin (tabel payment_methods) ikut tampil di checkout.
    global $pdo;
    if (($pdo ?? null) instanceof PDO) {
        try {
            foreach ($pdo->query("SELECT kode, label, jenis, nama_akun, nomor_akun, instruksi FROM payment_methods WHERE aktif = 1 AND jenis IN ('Transfer Bank','E-Wallet') ORDER BY urutan, id") as $r) {
                $key = strtolower($r['kode']);
                $isBank = $r['jenis'] === 'Transfer Bank';
                $all[$key] = ['group' => $r['jenis'], 'label' => $r['label'], 'icon' => $isBank ? 'bi-bank' : 'bi-phone', 'tujuan' => (string)$r['nomor_akun'], 'nama' => (string)$r['nama_akun'],
                              'desc' => (string)($r['instruksi'] ?: ($isBank ? 'Transfer bank' : 'Kirim ke nomor e-wallet'))];
            }
        } catch (Throwable $e) { error_log('[payment_config] ' . $e->getMessage()); }
    }
    if (!$forCheckout) return $all;
    return array_filter($all, fn($c) => empty($c['legacy']));
}

function shopPaymentChannel(string $key): ?array
{
    $all = shopPaymentChannels();
    return $all[$key] ?? null;
}

/** Nama yang disimpan di orders.metode_pembayaran, mis. "COD", "Transfer BCA", "DANA". */
function shopPaymentOrderLabel(string $key): string
{
    $c = shopPaymentChannel($key);
    if (!$c) return 'COD';
    return match ($c['group']) { 'Transfer Bank' => 'Transfer ' . $c['label'], 'QRIS' => 'QRIS', default => $c['label'] === 'Bayar di Tempat (COD)' ? 'COD' : $c['label'] };
}

/** Cari kunci channel dari teks orders.metode_pembayaran / payments.channel. */
function shopPaymentKeyFromLabel(string $label): ?string
{
    foreach (shopPaymentChannels() as $k => $c) {
        if (strcasecmp(shopPaymentOrderLabel($k), $label) === 0 || strcasecmp($c['label'], $label) === 0) return $k;
    }
    return strcasecmp($label, 'COD') === 0 ? 'cod' : null;
}

function shopPaymentIsPlaceholder(array $c): bool
{
    if (($c['group'] ?? '') === 'QRIS') return shopQrisInfo(1000, 'X')['mode'] === 'demo';
    return isset($c['tujuan']) && str_starts_with(str_replace(' ', '', $c['tujuan']), '0000');
}

function shopPaymentHasPlaceholders(): bool
{
    foreach (shopPaymentChannels(true) as $c) if (shopPaymentIsPlaceholder($c)) return true;
    return false;
}


/* ------------------------------ QRIS ------------------------------ */
function shopQrisCrc16(string $s): string
{
    $crc = 0xFFFF;
    foreach (str_split($s) as $ch) {
        $crc ^= ord($ch) << 8;
        for ($i = 0; $i < 8; $i++) $crc = ($crc & 0x8000) ? ((($crc << 1) ^ 0x1021) & 0xFFFF) : (($crc << 1) & 0xFFFF);
    }
    return strtoupper(str_pad(dechex($crc), 4, '0', STR_PAD_LEFT));
}

/**
 * Pecah payload QRIS (EMV TLV) menjadi daftar [tag, nilai]. Null bila format/CRC tidak valid.
 * Payload yang CRC-nya salah ditolak: jangan pernah membuat QR dari data yang rusak.
 * @return array{tags:array<int,array{0:string,1:string}>}|null
 */
function shopQrisParse(string $payload): ?array
{
    $payload = trim($payload);
    if (strlen($payload) < 30 || !preg_match('/^[\x20-\x7E]+$/', $payload)) return null;
    $body = substr($payload, 0, -4);
    if (substr($body, -4) !== '6304' || strtoupper(substr($payload, -4)) !== shopQrisCrc16($body)) return null;
    $data = substr($body, 0, -4);
    $tags = []; $pos = 0; $n = strlen($data);
    while ($pos + 4 <= $n) {
        $lenStr = substr($data, $pos + 2, 2);
        if (!ctype_digit($lenStr)) return null;
        $len = (int)$lenStr;
        $val = substr($data, $pos + 4, $len);
        if (strlen($val) !== $len) return null;
        $tags[] = [substr($data, $pos, 2), $val];
        $pos += 4 + $len;
    }
    return $pos === $n ? ['tags' => $tags] : null;
}

/** Info ringkas payload (untuk pratinjau admin): nama merchant, kota, NMID, apakah memuat biaya layanan (tag 55-57). */
function shopQrisPayloadInfo(string $payload): ?array
{
    $p = shopQrisParse($payload);
    if (!$p) return null;
    $info = ['name' => '', 'city' => '', 'nmid' => '', 'initiation' => '', 'has_amount' => false, 'has_fee' => false];
    foreach ($p['tags'] as [$t, $v]) {
        if ($t === '59') $info['name'] = $v;
        elseif ($t === '60') $info['city'] = $v;
        elseif ($t === '01') $info['initiation'] = $v;
        elseif ($t === '54') $info['has_amount'] = true;
        elseif (in_array($t, ['55', '56', '57'], true)) $info['has_fee'] = true;
        elseif ($t === '51' && preg_match('/ID[0-9A-Z]{8,25}/', $v, $m)) $info['nmid'] = $m[0];
    }
    return $info;
}

/**
 * Ubah payload QRIS RESMI merchant (statis, tanpa nominal) menjadi QRIS dinamis untuk satu tagihan:
 *  - tag 01 : 11 (statis) -> 12 (dinamis)
 *  - tag 54 : nominal tagihan (persis, tanpa pembulatan lain)
 *  - tag 62.05 : referensi unik transaksi (Reference Label), tag 62 lain dipertahankan
 *  - tag 63 : CRC16 dihitung ulang
 * Identitas merchant (tag 26-51, NMID, nama, kota) TIDAK diubah sama sekali.
 * Null bila payload tidak valid. Payload harus berasal dari QRIS merchant Djakarta Parfum sendiri.
 */
function shopQrisDynamic(string $static, float $amount, string $reference = ''): ?string
{
    $p = shopQrisParse($static);
    if (!$p || $amount <= 0) return null;
    $amt = (floor($amount) == $amount) ? (string)(int)$amount : number_format($amount, 2, '.', '');
    if (strlen($amt) > 13) return null;
    $ref = substr(preg_replace('/[^A-Za-z0-9]/', '', $reference) ?? '', 0, 25);

    $out = ''; $doneAmt = false; $done62 = false;
    $emit = function (string $t, string $v) use (&$out): void { $out .= $t . sprintf('%02d', strlen($v)) . $v; };
    foreach ($p['tags'] as [$t, $v]) {
        if ($t === '54') continue;                                  // buang nominal lama bila ada
        if ($t === '01') $v = '12';                                  // 11 = statis, 12 = dinamis
        if (!$doneAmt && (int)$t >= 55) { $emit('54', $amt); $doneAmt = true; }
        if ($t === '62') {
            $subs = []; $q = 0; $m = strlen($v);
            while ($q + 4 <= $m) {
                $l = (int)substr($v, $q + 2, 2);
                $sv = substr($v, $q + 4, $l);
                if (strlen($sv) !== $l) return null;
                if (substr($v, $q, 2) !== '05') $subs[] = [substr($v, $q, 2), $sv];
                $q += 4 + $l;
            }
            if ($ref !== '') $subs[] = ['05', $ref];
            usort($subs, fn($a, $b) => strcmp($a[0], $b[0]));
            $nv = ''; foreach ($subs as [$st, $sv]) $nv .= $st . sprintf('%02d', strlen($sv)) . $sv;
            if ($nv !== '') $emit('62', $nv);
            $done62 = true;
            continue;
        }
        $emit($t, $v);
    }
    if (!$doneAmt) $emit('54', $amt);
    if (!$done62 && $ref !== '') $emit('62', '05' . sprintf('%02d', strlen($ref)) . $ref);
    $out .= '6304';
    return $out . shopQrisCrc16($out);
}

/**
 * Konfigurasi QRIS aktif: gambar unggahan admin (bila ada & file-nya masih ada), selain itu bawaan project.
 * Dibaca dari app_settings (qris_image, qris_name, qris_nmid) lewat koneksi global $pdo bila tersedia.
 * @return array{image:string,name:string,nmid:string,source:string}  image = path relatif root aplikasi
 */
function shopQrisConfig(bool $refresh = false): array
{
    static $cfg = null;
    if ($cfg !== null && !$refresh) return $cfg;
    $default = ['image' => SHOP_QRIS_IMAGE, 'name' => SHOP_QRIS_NAME, 'nmid' => SHOP_QRIS_NMID, 'source' => 'default'];
    $pdo = $GLOBALS['pdo'] ?? null;
    if (!($pdo instanceof PDO)) return $default;   // belum ada koneksi: jangan di-cache
    $cfg = $default;
    try {
        $st = $pdo->query("SELECT k, v FROM app_settings WHERE k IN ('qris_image','qris_name','qris_nmid')");
        $set = [];
        foreach ($st->fetchAll() as $r) $set[$r['k']] = (string)$r['v'];
        $file = $set['qris_image'] ?? '';
        $name = trim($set['qris_name'] ?? '');
        // Hanya nama berkas aman dari folder unggahan khusus; selain itu abaikan dan pakai bawaan.
        if ($file !== '' && $name !== '' && preg_match('/^qris_[a-f0-9]{16}\.(png|jpg|webp)$/', $file)
            && is_file(__DIR__ . '/../' . SHOP_QRIS_UPLOAD_DIR . '/' . $file)) {
            $cfg = ['image' => SHOP_QRIS_UPLOAD_DIR . '/' . $file, 'name' => $name, 'nmid' => trim($set['qris_nmid'] ?? ''), 'source' => 'admin'];
        }
    } catch (Throwable $e) {
        error_log('Gagal membaca konfigurasi QRIS: ' . $e->getMessage());
    }
    return $cfg;
}

/**
 * Info barcode QRIS untuk satu pesanan.
 *  mode 'dynamic' : payload QRIS resmi dengan nominal otomatis (digambar ulang sebagai QR)
 *  mode 'image'   : gambar QRIS statis unggahan admin; pelanggan mengetik nominal sendiri
 *                   + name/nmid (identitas merchant), width/height (ukuran asli), file (untuk unduh)
 *  mode 'demo'    : BELUM dikonfigurasi, QR contoh yang tidak bisa dibayar
 */
function shopQrisInfo(float $amount, string $kode, bool $allowProvider = true): array
{
    $cfg = shopQrisConfig();
    // Probe ketersediaan (tanpa jaringan): provider siap -> dinamis. QR per pesanan dibuat oleh qrisForOrder().
    if ($allowProvider && function_exists('qrisProviderConfig') && qrisProviderConfig()['ready']) {
        return ['mode' => 'dynamic', 'payload' => '', 'name' => $cfg['name'], 'nmid' => $cfg['nmid'], 'source' => 'provider', 'static' => false];
    }
    // Payload merchant resmi (konstanta / pengaturan admin) -> QRIS dinamis, nominal terisi otomatis.
    $static = function_exists('qrisActiveStaticPayload') ? qrisActiveStaticPayload() : SHOP_QRIS_STATIC;
    if ($static !== '') {
        $dyn = shopQrisDynamic($static, $amount, $kode);
        if ($dyn !== null) return [
            'mode' => 'dynamic', 'payload' => $dyn,
            'name' => $cfg['name'], 'nmid' => $cfg['nmid'], 'source' => 'payload', 'static' => false,
        ];
        error_log('Payload QRIS merchant tidak valid (CRC/format salah).');
    }
    $path = __DIR__ . '/../' . $cfg['image'];
    if (is_file($path)) {
        $dim = @getimagesize($path);
        return [
            'mode' => 'image',
            'file' => $cfg['image'],
            'image' => $cfg['image'] . '?v=' . (int)@filemtime($path),
            'name' => $cfg['name'], 'nmid' => $cfg['nmid'], 'source' => $cfg['source'],
            'width' => $dim ? (int)$dim[0] : 0, 'height' => $dim ? (int)$dim[1] : 0,
            'ext' => strtolower(pathinfo($cfg['image'], PATHINFO_EXTENSION)) ?: 'png',
            'static' => true,
        ];
    }
    return ['mode' => 'demo', 'payload' => 'DEMO-QRIS|DJAKARTA PARFUM|' . $kode . '|' . (int)$amount];
}

require_once __DIR__ . '/qris_dynamic.php';
