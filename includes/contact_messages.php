<?php
/**
 * Pesan masuk pelanggan (halaman Kontak -> database -> dashboard admin).
 * Pesan SELALU disimpan di database; email hanya tambahan dan tidak pernah diklaim terkirim bila belum dikonfigurasi.
 */

const CONTACT_STATUS = ['baru' => 'Baru', 'dibaca' => 'Sudah Dibaca', 'dibalas' => 'Dibalas', 'arsip' => 'Diarsipkan'];
const CONTACT_LIMITS = ['nama' => 100, 'email' => 150, 'subjek' => 150, 'pesan' => 3000];

function hcEnv(string $name): string
{
    $v = getenv($name);
    if ($v === false || $v === '') $v = $_ENV[$name] ?? $_SERVER[$name] ?? '';
    return is_string($v) ? trim($v) : '';
}

function contactClientIpHash(): string
{
    // Hanya REMOTE_ADDR (header X-Forwarded-For mudah dipalsukan). IP tidak disimpan mentah.
    return hash('sha256', ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0') . '|djakartaparfum-contact');
}

/** Token waktu form (anti-bot: form terlalu cepat dikirim = bot). Dipanggil saat halaman dirender. */
function contactFormStart(): void
{
    $_SESSION['contact_form_ts'] = time();
}

/**
 * Validasi + simpan pesan.
 * @return array{ok:bool,message:string,errors:array<string,string>,code:int}
 */
function contactSubmit(PDO $pdo, array $in, ?int $userId): array
{
    $res = fn(bool $ok, string $m, array $err = [], int $code = 200) => ['ok' => $ok, 'message' => $m, 'errors' => $err, 'code' => $code];

    if (!hcCsrfCheck((string)($in['csrf'] ?? ''))) return $res(false, 'Sesi formulir kedaluwarsa. Muat ulang halaman lalu kirim lagi.', [], 400);
    // Honeypot: kolom tersembunyi harus kosong. Bot diberi jawaban "berhasil" palsu tanpa menyimpan apa pun.
    if (trim((string)($in['website'] ?? '')) !== '') return $res(true, 'Pesanmu sudah terkirim. Terima kasih!');
    $started = (int)($_SESSION['contact_form_ts'] ?? 0);
    if ($started > 0 && (time() - $started) < 3) return $res(false, 'Formulir dikirim terlalu cepat. Coba lagi sebentar.', [], 429);

    $nama = trim(preg_replace('/\s+/u', ' ', (string)($in['nama'] ?? '')) ?? '');
    $email = trim((string)($in['email'] ?? ''));
    $subjek = trim(preg_replace('/\s+/u', ' ', (string)($in['subjek'] ?? '')) ?? '');
    $pesan = trim(str_replace("\r", '', (string)($in['pesan'] ?? '')));

    $err = [];
    if ($nama === '') $err['nama'] = 'Nama wajib diisi.';
    elseif (mb_strlen($nama) > CONTACT_LIMITS['nama']) $err['nama'] = 'Nama maksimal ' . CONTACT_LIMITS['nama'] . ' karakter.';
    if ($email === '') $err['email'] = 'Email wajib diisi.';
    elseif (mb_strlen($email) > CONTACT_LIMITS['email'] || !filter_var($email, FILTER_VALIDATE_EMAIL)) $err['email'] = 'Format email tidak valid.';
    if ($subjek === '') $err['subjek'] = 'Subjek wajib diisi.';
    elseif (mb_strlen($subjek) > CONTACT_LIMITS['subjek']) $err['subjek'] = 'Subjek maksimal ' . CONTACT_LIMITS['subjek'] . ' karakter.';
    if ($pesan === '') $err['pesan'] = 'Pesan wajib diisi.';
    elseif (mb_strlen($pesan) < 10) $err['pesan'] = 'Pesan terlalu singkat (minimal 10 karakter).';
    elseif (mb_strlen($pesan) > CONTACT_LIMITS['pesan']) $err['pesan'] = 'Pesan maksimal ' . CONTACT_LIMITS['pesan'] . ' karakter.';
    if ($err) return $res(false, 'Periksa kembali isian formulir.', $err, 422);

    try {
        // Rate limiting: per sesi (20 detik), per IP (5/jam), per email (3/jam).
        if (!empty($_SESSION['contact_last']) && time() - (int)$_SESSION['contact_last'] < 20) return $res(false, 'Tunggu beberapa detik sebelum mengirim pesan lagi.', [], 429);
        $ipHash = contactClientIpHash();
        $c = $pdo->prepare('SELECT COUNT(*) FROM contact_messages WHERE ip_hash = ? AND created_at > (NOW() - INTERVAL 1 HOUR)');
        $c->execute([$ipHash]);
        if ((int)$c->fetchColumn() >= 5) return $res(false, 'Terlalu banyak pesan dari perangkatmu. Coba lagi dalam satu jam.', [], 429);
        $c = $pdo->prepare('SELECT COUNT(*) FROM contact_messages WHERE email = ? AND created_at > (NOW() - INTERVAL 1 HOUR)');
        $c->execute([$email]);
        if ((int)$c->fetchColumn() >= 3) return $res(false, 'Terlalu banyak pesan dari email ini. Coba lagi dalam satu jam.', [], 429);

        $pdo->prepare("INSERT INTO contact_messages (user_id, nama, email, subjek, pesan, status, ip_hash, created_at) VALUES (?,?,?,?,?, 'baru', ?, NOW())")
            ->execute([$userId ?: null, $nama, $email, $subjek, $pesan, $ipHash]);
        $_SESSION['contact_last'] = time();
        // Beri tahu admin lewat lonceng notifikasi bila fasilitasnya ada (kegagalan di sini tidak boleh membatalkan pesan).
        try { if (function_exists('shopAdminNotify')) { $mid = (int)$pdo->lastInsertId(); shopAdminNotify($pdo, null, 'pesan', 'Pesan baru dari ' . $nama, mb_strimwidth($subjek, 0, 100, '…'), 'pesan.php?id=' . $mid); } } catch (Throwable $e) {}
        return $res(true, 'Pesanmu sudah terkirim. Tim Djakarta Parfum akan membalas lewat email yang kamu isi.');
    } catch (Throwable $e) {
        error_log('[Djakarta Parfum] contactSubmit: ' . $e->getMessage());
        return $res(false, 'Pesan belum bisa dikirim karena gangguan sistem. Silakan coba lagi nanti.', [], 500);
    }
}

/**
 * Kirim email balasan memakai mail() PHP — hanya bila HC_MAIL_ENABLED=1 dan HC_MAIL_FROM diisi di environment.
 * @return array{status:string,error:?string}  status: terkirim | gagal | tidak_dikirim
 */
function contactSendMail(string $to, string $subject, string $body): array
{
    if (hcEnv('HC_MAIL_ENABLED') !== '1' || hcEnv('HC_MAIL_FROM') === '') return ['status' => 'tidak_dikirim', 'error' => 'Layanan email belum dikonfigurasi'];
    $clean = fn(string $s) => trim(str_replace(["\r", "\n", "\0"], ' ', $s));
    $from = $clean(hcEnv('HC_MAIL_FROM'));
    $to = $clean($to);
    if (!filter_var($to, FILTER_VALIDATE_EMAIL) || !filter_var($from, FILTER_VALIDATE_EMAIL)) return ['status' => 'gagal', 'error' => 'Alamat email tidak valid'];
    if (!function_exists('mail')) return ['status' => 'gagal', 'error' => 'Fungsi mail() tidak tersedia di server'];
    $headers = "From: Djakarta Parfum <$from>\r\nReply-To: $from\r\nMIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: 8bit";
    $ok = @mail($to, '=?UTF-8?B?' . base64_encode($clean($subject)) . '?=', $body, $headers);
    return $ok ? ['status' => 'terkirim', 'error' => null] : ['status' => 'gagal', 'error' => 'Server menolak pengiriman email'];
}
