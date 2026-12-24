<?php
/**
 * OPERASIONAL TOKO — jadwal buka/tutup, libur khusus, override manual, pesan informasi.
 * ---------------------------------------------------------------------------------------
 * Satu-satunya sumber kebenaran status toko. Dipakai modal & indikator di sisi pelanggan,
 * endpoint store_status.php, dan halaman admin (Operasional Toko).
 *
 * URUTAN PRIORITAS (yang atas menang):
 *   1. Override manual  (admin menekan Buka/Tutup sementara; bisa punya masa berlaku)
 *   2. Tanggal khusus   (libur / jam khusus pada tanggal atau rentang tanggal tertentu)
 *   3. Jadwal mingguan  (jam buka tiap hari Senin–Minggu)
 *
 * Aturan penting:
 *   - Semua perhitungan memakai zona waktu Asia/Jakarta, dipasang eksplisit pada setiap objek
 *     tanggal (tidak memanggil date_default_timezone_set, agar bagian lain aplikasi tidak terpengaruh).
 *   - Jadwal standar Djakarta Parfum diinisialisasi otomatis hanya ketika tabel jadwal masih kosong.
 *     Jadwal custom yang telah disimpan admin tidak ditimpa saat pembaruan.
 *   - Jam yang valid: tutup harus SETELAH buka pada hari yang sama (tidak mendukung lewat tengah malam).
 *   - Teks disimpan mentah (bukan HTML). Pengamanan XSS dilakukan saat TAMPIL dengan e()/escape.
 *
 * Struktur berkas:
 *   A. Konstanta & helper     B. Skema (dibuat otomatis)     C. Pemuat konfigurasi
 *   D. MESIN STATUS (fungsi murni, tanpa DB — diuji oleh tests/store_hours_selftest.php)
 *   E. Fungsi simpan untuk admin (validasi sisi server, prepared statement)
 */

/* ============================== A. Konstanta & helper ============================== */

const STORE_HOURS_SCHEMA_VERSION = 3;
const STORE_TZ = 'Asia/Jakarta';

function storeTz(): DateTimeZone
{
    static $tz = null;
    return $tz ??= new DateTimeZone(STORE_TZ);
}

function storeNow(): DateTimeImmutable
{
    return new DateTimeImmutable('now', storeTz());
}

/** Indeks hari mengikuti ISO-8601 (date('N')): 1 = Senin ... 7 = Minggu. */
function storeDayNames(): array
{
    return [1 => 'Senin', 2 => 'Selasa', 3 => 'Rabu', 4 => 'Kamis', 5 => 'Jumat', 6 => 'Sabtu', 7 => 'Minggu'];
}

function storeMonthNames(): array
{
    return [1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April', 5 => 'Mei', 6 => 'Juni',
        7 => 'Juli', 8 => 'Agustus', 9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember'];
}

/** "Selasa, 20 Oktober 2026" */
function storeDateLabel(DateTimeImmutable $d, bool $withDay = true): string
{
    $days = storeDayNames();
    $months = storeMonthNames();
    $txt = (int)$d->format('j') . ' ' . $months[(int)$d->format('n')] . ' ' . $d->format('Y');
    return $withDay ? $days[(int)$d->format('N')] . ', ' . $txt : $txt;
}

/** 'HH:MM' atau 'HH:MM:SS' -> detik sejak tengah malam; null bila tidak valid. */
function storeParseTime(?string $t): ?int
{
    if ($t === null || $t === '') return null;
    if (!preg_match('/^([01]?\d|2[0-3]):([0-5]\d)(?::([0-5]\d))?$/', $t, $m)) return null;
    return ((int)$m[1]) * 3600 + ((int)$m[2]) * 60 + (int)($m[3] ?? 0);
}

/** Detik -> "08.00" (format Indonesia). */
function storeFmtTime(int $sec): string
{
    return sprintf('%02d.%02d', intdiv($sec, 3600), intdiv($sec % 3600, 60));
}

/** Detik -> "08:00" (untuk <input type="time">). */
function storeFmtTimeInput(?int $sec): string
{
    return $sec === null ? '' : sprintf('%02d:%02d', intdiv($sec, 3600), intdiv($sec % 3600, 60));
}

function storeValidTimeInput(string $t): bool
{
    return (bool)preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $t);
}

function storeValidDateInput(string $d): bool
{
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $d, $m)) return false;
    return checkdate((int)$m[2], (int)$m[3], (int)$m[1]);
}

function storeStrLen(string $s): int
{
    return function_exists('mb_strlen') ? mb_strlen($s, 'UTF-8') : strlen($s);
}

/** Ubah escape baris baru literal (\n) menjadi newline asli; juga rapikan CRLF. */
function storeNormalizeLineBreaks(string $s): string
{
    $s = str_replace(["\\r\\n", "\\n", "\\r"], "\n", $s);
    return str_replace("\r\n", "\n", $s);
}

/** Bersihkan teks isian admin: trim, buang karakter kontrol (kecuali baris baru), rapikan CRLF. */
function storeCleanText(?string $s): string
{
    $s = storeNormalizeLineBreaks((string)$s);
    $s = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]+/', '', $s) ?? '';   // karakter kontrol ASCII (emoji/Unicode aman)
    return trim($s);
}

/** Pengaturan teks & saklar beserta nilai bawaan. Kunci di luar daftar ini ditolak saat disimpan. */
function storeSettingDefaults(): array
{
    return [
        'modal_enabled' => '1',
        'block_orders'  => '1',   // checkout otomatis ditolak ketika toko tutup; admin dapat menonaktifkan bila diperlukan
        'open_title'    => 'Selamat datang di Djakarta Parfum!',
        'open_body'     => 'Kami siap melayani pesanan Anda. Silakan pilih menu favoritmu dan nikmati suasana hangat ala rumah bersama kami.',
        'closed_title'  => 'Mohon maaf, Djakarta Parfum saat ini sedang TUTUP/LIBUR. 🙏',
        'closed_body'   => "Jam Operasional Kami:\n- Selasa–Jumat & Minggu: 08.00–22.00 WIB\n- Sabtu: 11.00–23.00 WIB\n- Senin: Tutup\n\nPemesanan instan dihentikan saat toko tutup. Anda tetap dapat melihat menu dan kembali memesan saat toko buka. Terima kasih atas pengertian Anda!",
        'announce_on'   => '0',
        'announce_text' => '',
        'announce_until' => '',
        'override_mode' => '',
        'override_until' => '',
        'override_note' => '',
    ];
}

/** Jadwal operasional standar Djakarta Parfum. ISO weekday: 1=Senin ... 7=Minggu. */
function storeDefaultWeeklySchedule(): array
{
    return [
        1 => ['is_open' => 0, 'open_time' => null,    'close_time' => null],
        2 => ['is_open' => 1, 'open_time' => '08:00', 'close_time' => '22:00'],
        3 => ['is_open' => 1, 'open_time' => '08:00', 'close_time' => '22:00'],
        4 => ['is_open' => 1, 'open_time' => '08:00', 'close_time' => '22:00'],
        5 => ['is_open' => 1, 'open_time' => '08:00', 'close_time' => '22:00'],
        6 => ['is_open' => 1, 'open_time' => '11:00', 'close_time' => '23:00'],
        7 => ['is_open' => 1, 'open_time' => '08:00', 'close_time' => '22:00'],
    ];
}

/** Jadwal menu sarapan standar; Senin dan Sabtu tidak menyediakan sarapan. */
function storeDefaultBreakfastSchedule(): array
{
    return [
        1 => ['is_available' => 0, 'open_time' => null,    'close_time' => null],
        2 => ['is_available' => 1, 'open_time' => '08:00', 'close_time' => '11:00'],
        3 => ['is_available' => 1, 'open_time' => '08:00', 'close_time' => '11:00'],
        4 => ['is_available' => 1, 'open_time' => '08:00', 'close_time' => '11:00'],
        5 => ['is_available' => 1, 'open_time' => '08:00', 'close_time' => '11:00'],
        6 => ['is_available' => 0, 'open_time' => null,    'close_time' => null],
        7 => ['is_available' => 1, 'open_time' => '08:00', 'close_time' => '11:00'],
    ];
}

/* ================================== B. Skema ================================== */

function storeEnsureSchema(PDO $pdo): void
{
    if (session_status() === PHP_SESSION_ACTIVE && ($_SESSION['store_schema_v'] ?? 0) === STORE_HOURS_SCHEMA_VERSION) return;
    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS `store_hours` (
            `dow` TINYINT UNSIGNED NOT NULL,
            `is_open` TINYINT(1) NOT NULL DEFAULT 1,
            `open_time` TIME NULL DEFAULT NULL,
            `close_time` TIME NULL DEFAULT NULL,
            `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (`dow`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $pdo->exec("CREATE TABLE IF NOT EXISTS `store_breakfast_hours` (
            `dow` TINYINT UNSIGNED NOT NULL,
            `is_available` TINYINT(1) NOT NULL DEFAULT 0,
            `open_time` TIME NULL DEFAULT NULL,
            `close_time` TIME NULL DEFAULT NULL,
            `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (`dow`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $pdo->exec("CREATE TABLE IF NOT EXISTS `store_special_days` (
            `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
            `date_from` DATE NOT NULL,
            `date_to` DATE NOT NULL,
            `is_open` TINYINT(1) NOT NULL DEFAULT 0,
            `open_time` TIME NULL DEFAULT NULL,
            `close_time` TIME NULL DEFAULT NULL,
            `title` VARCHAR(120) NOT NULL DEFAULT '',
            `message` VARCHAR(500) NOT NULL DEFAULT '',
            `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            KEY `idx_special_range` (`date_from`, `date_to`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $pdo->exec("CREATE TABLE IF NOT EXISTS `store_settings` (
            `k` VARCHAR(60) NOT NULL,
            `v` TEXT NULL,
            `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (`k`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        // Isi jadwal standar hanya ketika tabel benar-benar kosong; jangan menimpa jadwal kustom admin.
        if ((int)$pdo->query('SELECT COUNT(*) FROM store_hours')->fetchColumn() === 0) {
            $st = $pdo->prepare('INSERT IGNORE INTO store_hours (dow, is_open, open_time, close_time) VALUES (?, ?, ?, ?)');
            foreach (storeDefaultWeeklySchedule() as $dow => $r) {
                $st->execute([$dow, $r['is_open'], $r['open_time'], $r['close_time']]);
            }
        }
        if ((int)$pdo->query('SELECT COUNT(*) FROM store_breakfast_hours')->fetchColumn() === 0) {
            $st = $pdo->prepare('INSERT IGNORE INTO store_breakfast_hours (dow, is_available, open_time, close_time) VALUES (?, ?, ?, ?)');
            foreach (storeDefaultBreakfastSchedule() as $dow => $r) {
                $st->execute([$dow, $r['is_available'], $r['open_time'], $r['close_time']]);
            }
        }

        // Migrasikan data lama tepat satu kali per instalasi, bukan per sesi pengguna.
        $installedVersion = $pdo->query("SELECT v FROM store_settings WHERE k = 'ops_schema_version'")->fetchColumn();
        if ($installedVersion === false || (int)$installedVersion < 3) {
            // Ganti hanya teks default versi lama; pesan yang dikustomisasi admin dipertahankan.
            $legacy = [
                'open_title' => 'Djakarta Parfum sedang buka!',
                'open_body' => 'Kami siap menerima pesananmu.',
                'closed_title' => 'Mohon maaf, toko sedang tutup.',
                'closed_body' => 'Kami belum menerima pesanan pada waktu ini. Silakan kembali sesuai jadwal operasional berikutnya.',
                // Versi lama menyimpan nilai 0 sebagai default; versi ini mengaktifkan blokir agar checkout tertutup di luar jam.
                'block_orders' => '0',
            ];
            $defaults = storeSettingDefaults();
            $up = $pdo->prepare('UPDATE store_settings SET v = ? WHERE k = ? AND v = ?');
            foreach ($legacy as $key => $oldValue) $up->execute([$defaults[$key], $key, $oldValue]);
        }
        $versionUp = $pdo->prepare("INSERT INTO store_settings (k, v) VALUES ('ops_schema_version', ?) ON DUPLICATE KEY UPDATE v = VALUES(v)");
        $versionUp->execute([(string)STORE_HOURS_SCHEMA_VERSION]);

        if (session_status() === PHP_SESSION_ACTIVE) $_SESSION['store_schema_v'] = STORE_HOURS_SCHEMA_VERSION;
    } catch (Throwable $e) {
        error_log('Skema operasional toko gagal dibuat: ' . $e->getMessage());
        $GLOBALS['store_schema_error'] = $e->getMessage();
    }
}

/* ============================ C. Pemuat konfigurasi ============================ */

/** @return array<string,string> semua pengaturan (nilai bawaan + yang tersimpan). */
function storeSettings(PDO $pdo): array
{
    $out = storeSettingDefaults();
    foreach ($pdo->query('SELECT k, v FROM store_settings')->fetchAll() as $r) {
        if (array_key_exists($r['k'], $out) && $r['v'] !== null) {
            $value = (string)$r['v'];
            // Normalisasi pengaturan lama agar "\n" yang tersimpan literal tampil sebagai baris baru.
            if (in_array($r['k'], ['open_body', 'closed_body', 'announce_text', 'override_note'], true)) {
                $value = storeNormalizeLineBreaks($value);
            }
            $out[$r['k']] = $value;
        }
    }
    return $out;
}

function storeSetSetting(PDO $pdo, string $key, string $value): void
{
    if (!array_key_exists($key, storeSettingDefaults())) throw new InvalidArgumentException('Pengaturan tidak dikenal: ' . $key);
    $pdo->prepare('INSERT INTO store_settings (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)')->execute([$key, $value]);
}

/** @return array<int,array> jadwal mingguan, kunci = dow (1..7). Kosong bila belum dikonfigurasi. */
function storeLoadWeekly(PDO $pdo): array
{
    $out = [];
    foreach ($pdo->query('SELECT dow, is_open, open_time, close_time FROM store_hours ORDER BY dow')->fetchAll() as $r) {
        $out[(int)$r['dow']] = $r;
    }
    return $out;
}

/** @return array<int,array> jadwal menu sarapan mingguan, kunci = ISO weekday. */
function storeLoadBreakfastWeekly(PDO $pdo): array
{
    $out = [];
    foreach ($pdo->query('SELECT dow, is_available, open_time, close_time FROM store_breakfast_hours ORDER BY dow')->fetchAll() as $r) {
        $out[(int)$r['dow']] = $r;
    }
    return $out;
}

/** Terapkan ulang jadwal standar toko dan sarapan secara atomik atas permintaan admin. */
function storeApplyDefaultSchedules(PDO $pdo): void
{
    $general = storeDefaultWeeklySchedule();
    $breakfast = storeDefaultBreakfastSchedule();
    $pdo->beginTransaction();
    try {
        $stGeneral = $pdo->prepare('INSERT INTO store_hours (dow, is_open, open_time, close_time) VALUES (?, ?, ?, ?)
                                    ON DUPLICATE KEY UPDATE is_open = VALUES(is_open), open_time = VALUES(open_time), close_time = VALUES(close_time)');
        foreach ($general as $dow => $r) $stGeneral->execute([$dow, $r['is_open'], $r['open_time'], $r['close_time']]);
        $stBreakfast = $pdo->prepare('INSERT INTO store_breakfast_hours (dow, is_available, open_time, close_time) VALUES (?, ?, ?, ?)
                                      ON DUPLICATE KEY UPDATE is_available = VALUES(is_available), open_time = VALUES(open_time), close_time = VALUES(close_time)');
        foreach ($breakfast as $dow => $r) $stBreakfast->execute([$dow, $r['is_available'], $r['open_time'], $r['close_time']]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

/** Menyimpan jadwal sarapan tujuh hari sekaligus dengan validasi server. */
function storeSaveBreakfastWeekly(PDO $pdo, array $in): void
{
    $rows = [];
    foreach (storeDayNames() as $dow => $name) {
        $available = !empty($in['available'][$dow]) ? 1 : 0;
        $from = trim((string)($in['from'][$dow] ?? ''));
        $to = trim((string)($in['to'][$dow] ?? ''));
        $fromOk = storeValidTimeInput($from);
        $toOk = storeValidTimeInput($to);
        if ($available) {
            if (!$fromOk || !$toOk) throw new RuntimeException("Jam sarapan hari $name harus diisi dengan format JJ:MM.");
            if (storeParseTime($to) <= storeParseTime($from)) throw new RuntimeException("Jam akhir sarapan hari $name harus setelah jam mulai.");
        }
        $rows[] = [$dow, $available, $fromOk ? $from : null, $toOk ? $to : null];
    }
    $pdo->beginTransaction();
    try {
        $st = $pdo->prepare('INSERT INTO store_breakfast_hours (dow, is_available, open_time, close_time) VALUES (?, ?, ?, ?)
                             ON DUPLICATE KEY UPDATE is_available = VALUES(is_available), open_time = VALUES(open_time), close_time = VALUES(close_time)');
        foreach ($rows as $r) $st->execute($r);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

/** Tanggal khusus yang relevan (belum lewat, dan mulai dalam $horizonDays hari ke depan). */
function storeLoadSpecials(PDO $pdo, DateTimeImmutable $now, int $horizonDays = 45): array
{
    $from = $now->format('Y-m-d');
    $to = $now->modify('+' . $horizonDays . ' days')->format('Y-m-d');
    $st = $pdo->prepare('SELECT id, date_from, date_to, is_open, open_time, close_time, title, message
                         FROM store_special_days WHERE date_to >= ? AND date_from <= ? ORDER BY date_from, id');
    $st->execute([$from, $to]);
    return $st->fetchAll();
}

/**
 * Status toko saat ini (memuat konfigurasi dari DB lalu memanggil mesin status).
 * Gagal baca DB => 'unconfigured' (bukan "buka").
 */
function storeStatus(PDO $pdo, ?DateTimeImmutable $now = null): array
{
    static $memo = null;
    if ($now === null && $memo !== null) return $memo;
    $isLive = ($now === null);
    $now = $now ?? storeNow();
    try {
        $weekly = storeLoadWeekly($pdo);
        $breakfastWeekly = storeLoadBreakfastWeekly($pdo);
        $specials = storeLoadSpecials($pdo, $now);
        $settings = storeSettings($pdo);
    } catch (Throwable $e) {
        error_log('Gagal membaca konfigurasi operasional: ' . $e->getMessage());
        $weekly = []; $breakfastWeekly = []; $specials = []; $settings = storeSettingDefaults();
    }
    $status = storeComputeStatus($weekly, $specials, $settings, $now);
    $status['breakfast'] = storeComputeBreakfastStatus($breakfastWeekly, $now, $status['state']);
    $status['week'] = storeWeekSummary($weekly, (int)$now->format('N'), $breakfastWeekly);
    $status['signature'] = md5(json_encode([$status['signature'], $status['breakfast'], $status['week']], JSON_UNESCAPED_UNICODE));
    if ($isLive) $memo = $status;
    return $status;
}

/**
 * Dipakai checkout: apakah pesanan boleh dibuat sekarang?
 * Menolak checkout ketika toko tutup bila block_orders aktif (default aktif untuk mencegah pesanan instan di luar jam).
 * @return array{ok:bool,message:string}
 */
function storeOrderGate(PDO $pdo): array
{
    try {
        $settings = storeSettings($pdo);
    } catch (Throwable $e) {
        return ['ok' => true, 'message' => ''];
    }
    if (($settings['block_orders'] ?? '1') !== '1') return ['ok' => true, 'message' => ''];
    $s = storeStatus($pdo);
    if ($s['state'] === 'open') return ['ok' => true, 'message' => ''];
    $msg = 'Pemesanan instan Djakarta Parfum sedang dihentikan karena toko tutup. Anda tetap dapat melihat menu dan kembali memesan saat toko buka.';
    if (!empty($s['next_open_label'])) $msg .= ' Buka kembali: ' . $s['next_open_label'] . '.';
    return ['ok' => false, 'message' => $msg];
}

/* ===================== D. MESIN STATUS (fungsi murni, tanpa DB) ===================== */

/** Tanggal khusus yang berlaku pada $date ('Y-m-d'); bila tumpang tindih: rentang terpendek, lalu id terbesar. */
function storePickSpecial(string $date, array $specials): ?array
{
    $best = null; $bestSpan = 0;
    foreach ($specials as $r) {
        if ($r['date_from'] > $date || $r['date_to'] < $date) continue;
        $span = (int)((strtotime($r['date_to'] . ' UTC') - strtotime($r['date_from'] . ' UTC')) / 86400);
        if ($best === null || $span < $bestSpan || ($span === $bestSpan && (int)$r['id'] > (int)$best['id'])) {
            $best = $r; $bestSpan = $span;
        }
    }
    return $best;
}

/**
 * Aturan operasional satu tanggal.
 * kind: 'open' (punya jendela buka) | 'closed' (tutup menurut jadwal mingguan)
 *       | 'holiday' (tutup karena tanggal khusus) | 'none' (jadwal belum dikonfigurasi)
 * @return array{kind:string,source:string,open:?int,close:?int,special:?array}
 */
function storeDayRule(string $date, array $weekly, array $specials): array
{
    $sp = storePickSpecial($date, $specials);
    if ($sp !== null) {
        if ((int)$sp['is_open'] === 0) {
            return ['kind' => 'holiday', 'source' => 'special', 'open' => null, 'close' => null, 'special' => $sp];
        }
        $o = storeParseTime($sp['open_time'] ?? null);
        $c = storeParseTime($sp['close_time'] ?? null);
        if ($o !== null && $c !== null && $c > $o) {
            return ['kind' => 'open', 'source' => 'special', 'open' => $o, 'close' => $c, 'special' => $sp];
        }
        // Jam khusus tidak valid: abaikan aturan ini dan pakai jadwal mingguan.
    }
    if (!$weekly) return ['kind' => 'none', 'source' => 'none', 'open' => null, 'close' => null, 'special' => null];

    $dow = (int)(new DateTimeImmutable($date . ' 12:00:00', storeTz()))->format('N');
    $w = $weekly[$dow] ?? null;
    if ($w === null || (int)$w['is_open'] !== 1) {
        return ['kind' => 'closed', 'source' => 'weekly', 'open' => null, 'close' => null, 'special' => null];
    }
    $o = storeParseTime($w['open_time'] ?? null);
    $c = storeParseTime($w['close_time'] ?? null);
    if ($o === null || $c === null || $c <= $o) {
        return ['kind' => 'closed', 'source' => 'weekly', 'open' => null, 'close' => null, 'special' => null];
    }
    return ['kind' => 'open', 'source' => 'weekly', 'open' => $o, 'close' => $c, 'special' => null];
}

/** Override manual yang masih berlaku, atau null (tidak ada / sudah kedaluwarsa). */
function storeActiveOverride(array $S, DateTimeImmutable $now): ?array
{
    $mode = $S['override_mode'] ?? '';
    if ($mode !== 'open' && $mode !== 'closed') return null;
    $until = null;
    $raw = $S['override_until'] ?? '';
    if ($raw !== '') {
        $until = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $raw, storeTz());
        if ($until === false) return null;
        if ($until <= $now) return null;
    }
    return ['mode' => $mode, 'until' => $until, 'note' => (string)($S['override_note'] ?? '')];
}

/** Waktu buka berikutnya sejak $from (termasuk $from bila sedang dalam jendela buka). Null bila tak ada dalam 30 hari. */
function storeNextOpen(DateTimeImmutable $from, array $weekly, array $specials): ?DateTimeImmutable
{
    if (!$weekly && !$specials) return null;
    $day0 = $from->setTime(0, 0, 0);
    for ($i = 0; $i <= 30; $i++) {
        $d = $day0->modify('+' . $i . ' days');
        $rule = storeDayRule($d->format('Y-m-d'), $weekly, $specials);
        if ($rule['kind'] !== 'open') continue;
        $openDt = $d->setTime(intdiv($rule['open'], 3600), intdiv($rule['open'] % 3600, 60), $rule['open'] % 60);
        $closeDt = $d->setTime(intdiv($rule['close'], 3600), intdiv($rule['close'] % 3600, 60), $rule['close'] % 60);
        if ($closeDt > $from) return $openDt > $from ? $openDt : $from;
    }
    return null;
}

/** "08.00 WIB hari ini" / "08.00 WIB, Selasa (besok)" / "08.00 WIB, Kamis" / "08.00 WIB, Senin, 2 November 2026". */
function storeNextOpenLabel(DateTimeImmutable $at, DateTimeImmutable $now): string
{
    $time = storeFmtTime((int)$at->format('G') * 3600 + (int)$at->format('i') * 60) . ' WIB';
    $days = storeDayNames();
    $diff = (int)$now->setTime(0, 0, 0)->diff($at->setTime(0, 0, 0))->format('%r%a');
    if ($diff <= 0) return $time . ' hari ini';
    $dayName = $days[(int)$at->format('N')];
    if ($diff === 1) return $time . ', ' . $dayName . ' (besok)';
    if ($diff <= 6) return $time . ', ' . $dayName;
    return $time . ', ' . storeDateLabel($at);
}

/** Ringkasan 7 hari (untuk daftar jam di modal). Kosong bila jadwal belum dikonfigurasi. */
function storeWeekSummary(array $weekly, int $todayDow, array $breakfastWeekly = []): array
{
    if (!$weekly) return [];
    $out = [];
    foreach (storeDayNames() as $dow => $name) {
        $w = $weekly[$dow] ?? null;
        $o = $w ? storeParseTime($w['open_time'] ?? null) : null;
        $c = $w ? storeParseTime($w['close_time'] ?? null) : null;
        $open = $w && (int)$w['is_open'] === 1 && $o !== null && $c !== null && $c > $o;
        $row = ['dow' => $dow, 'day' => $name, 'open' => $open, 'text' => $open ? storeFmtTime($o) . '–' . storeFmtTime($c) : 'Tutup', 'today' => $dow === $todayDow];
        if ($breakfastWeekly) {
            $b = $breakfastWeekly[$dow] ?? null;
            $bo = $b ? storeParseTime($b['open_time'] ?? null) : null;
            $bc = $b ? storeParseTime($b['close_time'] ?? null) : null;
            $bOpen = $b && (int)$b['is_available'] === 1 && $bo !== null && $bc !== null && $bc > $bo;
            $row['breakfast_text'] = $bOpen ? storeFmtTime($bo) . '–' . storeFmtTime($bc) : 'Tidak tersedia';
        }
        $out[] = $row;
    }
    return $out;
}

/**
 * MESIN STATUS. Murni: hasil hanya bergantung pada argumen.
 * @param array $weekly   [dow => ['is_open','open_time','close_time']]
 * @param array $specials baris store_special_days
 * @param array $settings pengaturan (kunci seperti storeSettingDefaults)
 */
/** Status ketersediaan menu sarapan untuk hari dan waktu saat ini. */
function storeComputeBreakfastStatus(array $breakfastWeekly, DateTimeImmutable $now, string $storeState = 'open'): array
{
    $now = $now->setTimezone(storeTz());
    $dow = (int)$now->format('N');
    $r = $breakfastWeekly[$dow] ?? null;
    $open = $r ? storeParseTime($r['open_time'] ?? null) : null;
    $close = $r ? storeParseTime($r['close_time'] ?? null) : null;
    $configured = $r !== null;
    $scheduled = $configured && (int)($r['is_available'] ?? 0) === 1 && $open !== null && $close !== null && $close > $open;
    $sec = ((int)$now->format('G')) * 3600 + ((int)$now->format('i')) * 60 + (int)$now->format('s');
    $inWindow = $scheduled && $sec >= $open && $sec < $close;
    $available = $storeState === 'open' && $inWindow;
    if (!$configured) $state = 'unconfigured';
    elseif (!$scheduled) $state = 'unavailable';
    elseif ($available) $state = 'available';
    elseif ($storeState !== 'open') $state = 'store_closed';
    else $state = 'outside_hours';
    return [
        'state' => $state,
        'is_available' => $available,
        'scheduled_today' => $scheduled,
        'hours_text' => $scheduled ? storeFmtTime($open) . '–' . storeFmtTime($close) . ' WIB' : 'Tidak tersedia hari ini',
        'open_time' => $scheduled ? storeFmtTimeInput($open) : null,
        'close_time' => $scheduled ? storeFmtTimeInput($close) : null,
        'message' => $available ? 'Menu sarapan tersedia sekarang.' : ($scheduled ? 'Menu sarapan tersedia ' . storeFmtTime($open) . '–' . storeFmtTime($close) . ' WIB saat toko buka.' : 'Menu sarapan tidak tersedia hari ini.'),
    ];
}

function storeComputeStatus(array $weekly, array $specials, array $settings, DateTimeImmutable $now): array
{
    $S = $settings + storeSettingDefaults();
    $now = $now->setTimezone(storeTz());
    $date = $now->format('Y-m-d');
    $sec = (int)$now->format('G') * 3600 + (int)$now->format('i') * 60 + (int)$now->format('s');

    $rule = storeDayRule($date, $weekly, $specials);
    $ov = storeActiveOverride($S, $now);
    $inWindow = $rule['kind'] === 'open' && $sec >= $rule['open'] && $sec < $rule['close'];

    // --- keputusan status ---
    if ($ov !== null) {
        $state = $ov['mode'] === 'open' ? 'open' : 'closed';
        $source = 'override';
    } elseif ($rule['kind'] === 'none') {
        $state = 'unconfigured'; $source = 'none';
    } elseif ($rule['kind'] === 'holiday') {
        $state = 'holiday'; $source = 'special';
    } else {
        $state = $inWindow ? 'open' : 'closed';
        $source = $rule['source'];
    }

    // --- jam hari ini ---
    $hoursText = null; $openT = null; $closeT = null;
    if ($rule['kind'] === 'open') {
        $hoursText = storeFmtTime($rule['open']) . '–' . storeFmtTime($rule['close']) . ' WIB';
        $openT = storeFmtTimeInput($rule['open']);
        $closeT = storeFmtTimeInput($rule['close']);
    }
    $closesLabel = ($state === 'open' && $inWindow && $ov === null) ? 'Tutup pukul ' . storeFmtTime($rule['close']) . ' WIB' : null;

    // --- teks ---
    $sp = $rule['special'];
    $hoursNote = null;
    switch (true) {
        case $state === 'unconfigured':
            $title = 'Jam operasional belum tersedia';
            $message = 'Toko belum mengatur jadwal operasional. Silakan hubungi kami untuk informasi lebih lanjut.';
            break;
        case $source === 'override' && $state === 'open':
            $title = $S['open_title'] !== '' ? $S['open_title'] : storeSettingDefaults()['open_title'];
            $message = $ov['note'] !== '' ? $ov['note'] : ($S['open_body'] !== '' ? $S['open_body'] : storeSettingDefaults()['open_body']);
            break;
        case $source === 'override':
            $title = $S['closed_title'] !== '' ? $S['closed_title'] : storeSettingDefaults()['closed_title'];
            $message = $ov['note'] !== '' ? $ov['note'] : ($S['closed_body'] !== '' ? $S['closed_body'] : storeSettingDefaults()['closed_body']);
            break;
        case $state === 'holiday':
            $title = ($sp['title'] ?? '') !== '' ? $sp['title'] : 'Informasi Libur Operasional';
            $message = ($sp['message'] ?? '') !== '' ? $sp['message']
                : 'Pemberitahuan Operasional Khusus: Hari ini ' . storeDateLabel($now) . ', Djakarta Parfum sedang libur. Kami akan kembali melayani Anda sesuai jadwal normal berikutnya. Terima kasih!';
            break;
        case $state === 'open':
            $title = $S['open_title'] !== '' ? $S['open_title'] : storeSettingDefaults()['open_title'];
            $message = $S['open_body'] !== '' ? $S['open_body'] : storeSettingDefaults()['open_body'];
            if ($rule['source'] === 'special' && $sp !== null) {
                $parts = array_filter([trim((string)($sp['title'] ?? '')), trim((string)($sp['message'] ?? ''))], fn($x) => $x !== '');
                $hoursNote = $parts ? implode(' — ', $parts) : 'Jam operasional khusus hari ini';
                $title = trim((string)($sp['title'] ?? '')) !== '' ? (string)$sp['title'] : 'Operasional Khusus Djakarta Parfum';
                if (trim((string)($sp['message'] ?? '')) !== '') {
                    $message = (string)$sp['message'];
                } else {
                    $specialHours = $hoursText !== null ? $hoursText : 'sesuai jadwal khusus hari ini';
                    $message = 'Pemberitahuan Operasional Khusus: Hari ini ' . storeDateLabel($now) . ', Djakarta Parfum beroperasi dengan jadwal khusus (' . $specialHours . '). Kami akan kembali melayani Anda secara normal setelah jadwal khusus berakhir. Terima kasih!';
                }
            }
            break;
        default: // 'closed'
            if ($rule['source'] === 'special' && $sp !== null) {
                $title = ($sp['title'] ?? '') !== '' ? (string)$sp['title'] : 'Operasional khusus Djakarta Parfum';
                if (($sp['message'] ?? '') !== '') {
                    $message = (string)$sp['message'];
                } else {
                    $specialHours = $hoursText !== null ? $hoursText : 'di luar jam buka khusus';
                    $message = 'Pemberitahuan Operasional Khusus: Hari ini ' . storeDateLabel($now) . ', Djakarta Parfum beroperasi dengan jadwal khusus (' . $specialHours . '). Pemesanan instan tersedia kembali pada jam operasional tersebut. Terima kasih!';
                }
            } else {
                $title = $S['closed_title'] !== '' ? $S['closed_title'] : storeSettingDefaults()['closed_title'];
                $message = $S['closed_body'] !== '' ? $S['closed_body'] : storeSettingDefaults()['closed_body'];
            }
    }

    // --- buka berikutnya ---
    $nextAt = null;
    if ($state === 'closed' || $state === 'holiday') {
        if ($ov !== null && $ov['mode'] === 'closed') {
            // Ditutup manual: buka kembali paling cepat saat masa override habis; tanpa batas = tidak diketahui.
            $nextAt = $ov['until'] !== null ? storeNextOpen($ov['until'], $weekly, $specials) : null;
        } else {
            $nextAt = storeNextOpen($now, $weekly, $specials);
        }
    }
    $nextLabel = $nextAt !== null ? storeNextOpenLabel($nextAt, $now) : null;

    // --- pengumuman ---
    $announcement = null;
    if (($S['announce_on'] ?? '0') === '1' && trim((string)$S['announce_text']) !== '') {
        $until = (string)($S['announce_until'] ?? '');
        if ($until === '' || $date <= $until) $announcement = trim((string)$S['announce_text']);
    }

    // --- info override ---
    $overrideInfo = ['active' => $ov !== null, 'mode' => $ov['mode'] ?? '', 'note' => $ov['note'] ?? '',
        'until_label' => ($ov !== null && $ov['until'] !== null) ? storeDateLabel($ov['until']) . ', ' . storeFmtTime((int)$ov['until']->format('G') * 3600 + (int)$ov['until']->format('i') * 60) . ' WIB' : null,
        'indefinite' => $ov !== null && $ov['until'] === null];

    $timeLabel = storeFmtTime((int)$now->format('G') * 3600 + (int)$now->format('i') * 60) . ' WIB';
    $status = [
        'state' => $state,
        'is_open' => $state === 'open',
        'accepts_orders' => $state === 'open',
        'source' => $source,
        'now' => $now->format('c'),
        'tz' => STORE_TZ,
        'day_name' => storeDayNames()[(int)$now->format('N')],
        'date_label' => storeDateLabel($now),
        'time_label' => $timeLabel,
        'hours_text' => $hoursText,
        'open_time' => $openT,
        'close_time' => $closeT,
        'closes_label' => $closesLabel,
        'hours_note' => $hoursNote,
        'title' => $title,
        'message' => $message,
        'next_open_label' => $nextLabel,
        'next_open_at' => $nextAt !== null ? $nextAt->format('c') : null,
        'announcement' => $announcement,
        'override' => $overrideInfo,
        'modal_enabled' => ($S['modal_enabled'] ?? '1') === '1',
        'week' => storeWeekSummary($weekly, (int)$now->format('N')),
    ];
    // Tanda tangan isi: modal dapat ditampilkan ulang bila isi pentingnya berubah (mis. pengumuman baru).
    $status['signature'] = md5(json_encode([$state, $title, $message, $announcement, $hoursText, $nextLabel, $hoursNote], JSON_UNESCAPED_UNICODE));
    return $status;
}

/* ====================== E. Fungsi simpan untuk admin ====================== */
/* Semua melempar RuntimeException berisi pesan yang ramah dibaca bila validasi gagal. */

/**
 * Simpan jadwal mingguan (ketujuh hari sekaligus, atomik).
 * @param array $in ['open'=>[dow=>'1'], 'from'=>[dow=>'08:00'], 'to'=>[dow=>'21:00']]
 */
function storeSaveWeekly(PDO $pdo, array $in): void
{
    $rows = [];
    foreach (storeDayNames() as $dow => $name) {
        $isOpen = !empty($in['open'][$dow]) ? 1 : 0;
        $from = trim((string)($in['from'][$dow] ?? ''));
        $to = trim((string)($in['to'][$dow] ?? ''));
        $fromOk = storeValidTimeInput($from);
        $toOk = storeValidTimeInput($to);
        if ($isOpen) {
            if (!$fromOk || !$toOk) throw new RuntimeException("Jam buka dan jam tutup hari $name harus diisi dengan format JJ:MM.");
            if (storeParseTime($to) <= storeParseTime($from)) throw new RuntimeException("Jam tutup hari $name harus setelah jam buka.");
        }
        $rows[] = [$dow, $isOpen, $fromOk ? $from : null, $toOk ? $to : null];
    }
    $pdo->beginTransaction();
    try {
        $st = $pdo->prepare('INSERT INTO store_hours (dow, is_open, open_time, close_time) VALUES (?, ?, ?, ?)
                             ON DUPLICATE KEY UPDATE is_open = VALUES(is_open), open_time = VALUES(open_time), close_time = VALUES(close_time)');
        foreach ($rows as $r) $st->execute($r);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

/**
 * Tambah tanggal/rentang khusus. Mengembalikan id baris baru.
 * @param array $in ['from','to','open'(0|1),'from_time','to_time','title','message']
 */
function storeAddSpecialDay(PDO $pdo, array $in): int
{
    $from = trim((string)($in['from'] ?? ''));
    $to = trim((string)($in['to'] ?? '')) ?: $from;
    if (!storeValidDateInput($from) || !storeValidDateInput($to)) throw new RuntimeException('Tanggal khusus tidak valid. Pilih tanggal yang benar.');
    if ($to < $from) throw new RuntimeException('Tanggal selesai tidak boleh sebelum tanggal mulai.');
    $days = (int)((strtotime($to . ' UTC') - strtotime($from . ' UTC')) / 86400) + 1;
    if ($days > 366) throw new RuntimeException('Rentang tanggal khusus maksimal 366 hari.');

    $title = storeCleanText($in['title'] ?? '');
    $message = storeCleanText($in['message'] ?? '');
    if ($title === '') throw new RuntimeException('Nama atau alasan libur wajib diisi.');
    if (storeStrLen($title) > 120) throw new RuntimeException('Nama atau alasan maksimal 120 karakter.');
    if (storeStrLen($message) > 500) throw new RuntimeException('Pesan untuk pelanggan maksimal 500 karakter.');

    $isOpen = !empty($in['open']) ? 1 : 0;
    $ot = null; $ct = null;
    if ($isOpen) {
        $ot = trim((string)($in['from_time'] ?? '')); $ct = trim((string)($in['to_time'] ?? ''));
        if (!storeValidTimeInput($ot) || !storeValidTimeInput($ct)) throw new RuntimeException('Jam khusus harus diisi dengan format JJ:MM.');
        if (storeParseTime($ct) <= storeParseTime($ot)) throw new RuntimeException('Jam tutup khusus harus setelah jam buka khusus.');
    }
    $st = $pdo->prepare('INSERT INTO store_special_days (date_from, date_to, is_open, open_time, close_time, title, message) VALUES (?, ?, ?, ?, ?, ?, ?)');
    $st->execute([$from, $to, $isOpen, $ot, $ct, $title, $message]);
    return (int)$pdo->lastInsertId();
}

function storeDeleteSpecialDay(PDO $pdo, int $id): bool
{
    $st = $pdo->prepare('DELETE FROM store_special_days WHERE id = ?');
    $st->execute([$id]);
    return $st->rowCount() > 0;
}

/** Semua tanggal khusus untuk daftar admin (yang akan datang dulu, lalu yang lampau terbaru). */
function storeListSpecialDays(PDO $pdo, DateTimeImmutable $now, int $pastLimit = 20): array
{
    $today = $now->format('Y-m-d');
    $st = $pdo->prepare('SELECT * FROM store_special_days WHERE date_to >= ? ORDER BY date_from, id');
    $st->execute([$today]);
    $upcoming = $st->fetchAll();
    $st = $pdo->prepare('SELECT * FROM store_special_days WHERE date_to < ? ORDER BY date_to DESC, id DESC LIMIT ' . (int)$pastLimit);
    $st->execute([$today]);
    return ['upcoming' => $upcoming, 'past' => $st->fetchAll()];
}

/** Simpan saklar, judul, pesan, dan pengumuman modal. */
function storeSaveTexts(PDO $pdo, array $in): void
{
    $limits = ['open_title' => 120, 'closed_title' => 120, 'open_body' => 500, 'closed_body' => 500, 'announce_text' => 500];
    $vals = [];
    foreach ($limits as $k => $max) {
        $v = storeCleanText($in[$k] ?? '');
        if (storeStrLen($v) > $max) throw new RuntimeException("Teks \"$k\" maksimal $max karakter.");
        $vals[$k] = $v;
    }
    $until = trim((string)($in['announce_until'] ?? ''));
    if ($until !== '' && !storeValidDateInput($until)) throw new RuntimeException('Tanggal akhir pengumuman tidak valid.');
    $vals['announce_until'] = $until;
    $vals['announce_on'] = !empty($in['announce_on']) ? '1' : '0';
    $vals['modal_enabled'] = !empty($in['modal_enabled']) ? '1' : '0';
    $vals['block_orders'] = !empty($in['block_orders']) ? '1' : '0';
    if ($vals['announce_on'] === '1' && $vals['announce_text'] === '') throw new RuntimeException('Isi teks pengumuman, atau matikan saklar pengumuman.');

    $pdo->beginTransaction();
    try {
        foreach ($vals as $k => $v) storeSetSetting($pdo, $k, $v);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

/**
 * Atur / hapus override manual.
 * @param string $mode     'open' | 'closed' | '' (hapus override, kembali ke jadwal)
 * @param string $duration '1h' | '3h' | 'today' (sampai pergantian hari) | 'indef' (sampai dimatikan admin)
 */
function storeSetOverride(PDO $pdo, string $mode, string $duration = 'indef', string $note = '', ?DateTimeImmutable $now = null): void
{
    $now = $now ?? storeNow();
    if ($mode === '') {
        storeSetSetting($pdo, 'override_mode', '');
        storeSetSetting($pdo, 'override_until', '');
        storeSetSetting($pdo, 'override_note', '');
        return;
    }
    if ($mode !== 'open' && $mode !== 'closed') throw new RuntimeException('Mode override tidak valid.');
    $note = storeCleanText($note);
    if (storeStrLen($note) > 200) throw new RuntimeException('Catatan override maksimal 200 karakter.');
    switch ($duration) {
        case '1h':    $until = $now->modify('+1 hour')->format('Y-m-d H:i:s'); break;
        case '3h':    $until = $now->modify('+3 hours')->format('Y-m-d H:i:s'); break;
        case 'today': $until = $now->setTime(0, 0, 0)->modify('+1 day')->format('Y-m-d H:i:s'); break;
        case 'indef': $until = ''; break;
        default: throw new RuntimeException('Masa berlaku override tidak valid.');
    }
    $pdo->beginTransaction();
    try {
        storeSetSetting($pdo, 'override_mode', $mode);
        storeSetSetting($pdo, 'override_until', $until);
        storeSetSetting($pdo, 'override_note', $note);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}
