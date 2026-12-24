<?php
/**
 * PENGATURAN TAMPILAN SITUS (beranda, footer, kontak) — disimpan di tabel app_settings yang sudah ada.
 * Dikelola admin lewat admin/tampilan.php. Tidak ada data fiktif: kontak/alamat/media sosial kosong
 * sampai admin mengisinya, dan bagian terkait disembunyikan saat kosong.
 */
require_once __DIR__ . '/functions.php';

const SITE_HERO_DEFAULTS = ['uploads/products/dp-hero-1.jpg', 'uploads/products/dp-hero-2.jpg', 'uploads/products/dp-promo-banner.jpg'];
const SITE_HERO_TITLE_DEFAULT = 'More Than a Fragrance, It’s a Lifestyle.';
const SITE_HERO_DESC_DEFAULT = 'Temukan parfum refill dan parfum botol dari berbagai merek pilihan.';
const SITE_ABOUT_IMG_DEFAULT = 'user/img/gambarDaftar.jpeg';

/** Kunci pengaturan beranda yang memiliki versi draft (Draft -> Pratinjau -> Terbitkan). Kontak/QRIS tidak ikut draft. */
const SITE_DRAFT_KEYS = ['hero_title', 'hero_desc', 'hero_img1', 'hero_img2', 'hero_img3', 'announce_on', 'announce_text', 'featured_ids', 'about_title', 'about_text', 'about_img'];

/**
 * Mode pratinjau draft: bila aktif, siteAll() menimpa nilai terbit dengan nilai draft (hanya kunci SITE_DRAFT_KEYS).
 * Hanya boleh diaktifkan oleh halaman yang sudah memastikan sesi admin (lihat beranda.php). Publik tidak pernah memicunya.
 */
function siteDraftMode(?bool $set = null): bool
{
    static $on = false;
    if ($set !== null) $on = $set;
    return $on;
}

function siteAll(PDO $pdo): array
{
    static $cache = [];
    $mode = siteDraftMode() ? 'draft' : 'live';
    if (isset($cache[$mode])) return $cache[$mode];
    $all = [];
    try {
        foreach ($pdo->query('SELECT k, v FROM app_settings')->fetchAll() as $r) $all[$r['k']] = (string)$r['v'];
        if ($mode === 'draft' && shopHasTable($pdo, 'app_settings_draft')) {
            foreach ($pdo->query('SELECT k, v FROM app_settings_draft')->fetchAll() as $r) {
                if (in_array($r['k'], SITE_DRAFT_KEYS, true)) $all[$r['k']] = (string)$r['v'];
            }
        }
    } catch (Throwable $e) { error_log('Pengaturan situs: ' . $e->getMessage()); }
    return $cache[$mode] = $all;
}

function siteGet(PDO $pdo, string $key, string $default = ''): string
{
    $a = siteAll($pdo);
    return isset($a[$key]) && trim($a[$key]) !== '' ? $a[$key] : $default;
}

/** Nama file gambar hasil unggah admin (aman: hanya huruf/angka/_.-) dan benar-benar ada di uploads/products. */
function siteUploadedImage(string $name): ?string
{
    if ($name === '' || !preg_match('/^[A-Za-z0-9_.-]+$/', $name)) return null;
    return is_file(__DIR__ . '/../uploads/products/' . $name) ? $name : null;
}

/** Tiga slide hero (URL relatif terhadap $base). Memakai foto admin bila ada, selain itu foto lokal bawaan. */
function siteHeroSlides(PDO $pdo, string $base): array
{
    $out = [];
    for ($i = 1; $i <= 3; $i++) {
        $f = siteUploadedImage(siteGet($pdo, 'hero_img' . $i));
        $out[] = [
            'src' => $base . ($f ? 'uploads/products/' . $f : SITE_HERO_DEFAULTS[$i - 1]),
            'alt' => 'Suasana dan menu Djakarta Parfum ' . $i,
            'custom' => $f !== null,
        ];
    }
    return $out;
}

function siteAboutImage(PDO $pdo, string $base): string
{
    $f = siteUploadedImage(siteGet($pdo, 'about_img'));
    return $base . ($f ? 'uploads/products/' . $f : SITE_ABOUT_IMG_DEFAULT);
}

/** Hanya URL http(s) yang diterima. */
function siteSafeUrl(string $u): string
{
    $u = trim($u);
    return preg_match('#^https?://[^\s<>"\']+$#i', $u) ? $u : '';
}

/** Kontak resmi; nilai kosong berarti belum dikonfigurasi admin. */
function siteContact(PDO $pdo): array
{
    $wa = preg_replace('/\D+/', '', siteGet($pdo, 'contact_wa'));
    if ($wa !== '' && $wa[0] === '0') $wa = '62' . substr($wa, 1);
    return [
        'wa'        => strlen($wa) >= 9 && strlen($wa) <= 15 ? $wa : '',
        'phone'     => siteGet($pdo, 'contact_phone'),
        'address'   => siteGet($pdo, 'contact_address'),
        'maps'      => siteSafeUrl(siteGet($pdo, 'contact_maps')),
        'instagram' => siteSafeUrl(siteGet($pdo, 'contact_instagram')),
        'tiktok'    => siteSafeUrl(siteGet($pdo, 'contact_tiktok')),
    ];
}

/** Pengumuman running text dari admin (kosong/nonaktif => ''). */
function siteAnnouncement(PDO $pdo): string
{
    if (siteGet($pdo, 'announce_on', '1') !== '1') return '';
    return trim(siteGet($pdo, 'announce_text'));
}

/** Id produk unggulan pilihan admin (maks. 6). */
function siteFeaturedIds(PDO $pdo): array
{
    $ids = [];
    foreach (explode(',', siteGet($pdo, 'featured_ids')) as $x) { $x = (int)trim($x); if ($x > 0) $ids[$x] = $x; }
    return array_slice(array_values($ids), 0, 6);
}
