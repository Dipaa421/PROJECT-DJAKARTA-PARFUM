<?php
function isLoggedIn() {
    return isset($_SESSION['admin_id']) || isset($_SESSION['user_id']);
}

function isUserLoggedIn() {
    return isset($_SESSION['user_id']);
}

function isAdminLoggedIn() {
    return isset($_SESSION['admin_id']);
}

function appBasePath(): string {
    $script = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
    $dir = rtrim(str_replace('\\', '/', dirname($script)), '/');
    $dir = preg_replace('#/(?:admin|user)(?:/.*)?$#', '', $dir);
    return $dir === '/' ? '' : $dir;
}

function requireLogin() {
    if (!isAdminLoggedIn()) {
        header('Location: ' . appBasePath() . '/login.php?role=admin');
        exit;
    }
}

function requireUserLogin() {
    if (!isset($_SESSION['user_id'])) {
        header('Location: ' . appBasePath() . '/login.php?role=user');
        exit;
    }
}

function formatRupiah($angka) {
    return 'Rp ' . number_format((float)$angka, 0, ',', '.');
}

/** Token CSRF sisi pelanggan (satu per sesi). Dipakai notifikasi; kirim lewat header X-CSRF-Token atau field "csrf". */
function hcCsrfToken(): string {
    if (empty($_SESSION['hc_csrf'])) $_SESSION['hc_csrf'] = bin2hex(random_bytes(24));
    return $_SESSION['hc_csrf'];
}

function hcCsrfCheck(?string $token): bool {
    return is_string($token) && $token !== '' && isset($_SESSION['hc_csrf']) && hash_equals($_SESSION['hc_csrf'], $token);
}

function e($value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}


/* ---------- Skema & waktu ---------- */
/** Apakah kolom ada (di-cache per request). Dipakai agar kode baru tetap jalan sebelum migration dipasang. */
function shopColumnExists(PDO $pdo, string $table, string $column): bool {
    static $cache = [];
    $k = $table . '.' . $column;
    if (isset($cache[$k])) return $cache[$k];
    try {
        $st = $pdo->prepare('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?');
        $st->execute([$table, $column]);
        return $cache[$k] = ((int)$st->fetchColumn() > 0);
    } catch (Throwable $e) { return $cache[$k] = false; }
}

function shopHasTable(PDO $pdo, string $table): bool {
    static $cache = [];
    if (isset($cache[$table])) return $cache[$table];
    try {
        $st = $pdo->prepare('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?');
        $st->execute([$table]);
        return $cache[$table] = ((int)$st->fetchColumn() > 0);
    } catch (Throwable $e) { return $cache[$table] = false; }
}

/** Waktu sekarang menurut zona waktu toko (Asia/Jakarta), format DATETIME MySQL. Tanggal promo disimpan dalam zona ini. */
function shopNowString(): string {
    return (new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta')))->format('Y-m-d H:i:s');
}

/* ---------- Promo (sisi pelanggan) ---------- */
/** Promo berlaku bila: status aktif, persen > 0, dan waktu sekarang berada di rentang tanggal (NULL = tanpa batas). */
function shopPromoActive(array $p): bool {
    if (!((int)($p['promo_aktif'] ?? 0) === 1 && (float)($p['promo_persen'] ?? 0) > 0)) return false;
    $now = shopNowString();
    $from = $p['promo_mulai'] ?? null; $to = $p['promo_berakhir'] ?? null;
    if ($from !== null && $from !== '' && (string)$from > $now) return false;
    if ($to !== null && $to !== '' && (string)$to < $now) return false;
    return true;
}

/** "2026-10-24 08:00:00" -> "24 Okt 2026 08.00 WIB" (kosong bila NULL/tidak valid). */
function shopPromoDateText($dt): string {
    if ($dt === null || $dt === '') return '';
    $t = strtotime((string)$dt);
    if (!$t) return '';
    $m = ['', 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    return date('j', $t) . ' ' . $m[(int)date('n', $t)] . ' ' . date('Y H.i', $t) . ' WIB';
}

/** Kondisi SQL setara shopPromoActive() untuk WHERE/CASE. Tanpa kolom tanggal (migration belum dipasang) -> hanya status aktif. */
function shopPromoSqlCond(PDO $pdo, string $a = 'p'): string {
    $c = "($a.promo_aktif = 1 AND $a.promo_persen > 0";
    if (shopColumnExists($pdo, 'products', 'promo_mulai') && shopColumnExists($pdo, 'products', 'promo_berakhir')) {
        $now = $pdo->quote(shopNowString());
        $c .= " AND ($a.promo_mulai IS NULL OR $a.promo_mulai <= $now) AND ($a.promo_berakhir IS NULL OR $a.promo_berakhir >= $now)";
    }
    return $c . ')';
}

/** Harga yang dibayar pelanggan: harga promo bila promo aktif, selain itu harga asli. */
function shopFinalPrice(array $p): float {
    $base = (float)($p['harga'] ?? 0);
    if (!shopPromoActive($p)) return $base;
    $promo = isset($p['promo_harga']) && $p['promo_harga'] !== null
        ? (float)$p['promo_harga']
        : round($base * (100 - min((float)$p['promo_persen'], 100)) / 100, 2);
    return ($promo > 0 && $promo < $base) ? $promo : $base;
}

function shopPromoPercentText(array $p): string {
    return rtrim(rtrim(number_format((float)($p['promo_persen'] ?? 0), 2, '.', ''), '0'), '.');
}

/** Pita kecil "PROMO -10%" di sudut kartu produk (kosong bila tidak ada promo). */
function shopPromoCorner(array $p): string {
    if (!shopPromoActive($p)) return '';
    return '<span class="promo-corner" title="Sedang promo"><i class="bi bi-lightning-charge-fill"></i> PROMO -'
        . e(shopPromoPercentText($p)) . '%</span>';
}

/** Blok harga: coret harga asli + harga promo bila promo aktif. */
function shopPriceHtml(array $p): string {
    if (!shopPromoActive($p) || shopFinalPrice($p) >= (float)$p['harga']) return e(formatRupiah($p['harga'] ?? 0));
    return '<span class="price-old">' . e(formatRupiah($p['harga'])) . '</span> <span class="price-promo">' . e(formatRupiah(shopFinalPrice($p))) . '</span>';
}

/** URL foto profil user (atau null bila belum ada). $base = '' (root) atau '../'. */
function shopAvatarUrl(?string $foto, string $base = ''): ?string {
    $foto = (string)$foto;
    if ($foto === '' || !preg_match('/^[A-Za-z0-9_.-]+$/', $foto)) return null;
    return $base . 'uploads/avatars/' . $foto;
}
