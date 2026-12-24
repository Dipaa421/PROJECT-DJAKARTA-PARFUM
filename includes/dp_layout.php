<?php
/**
 * Layout bersama Djakarta Parfum (header, navigasi, footer) untuk halaman publik & akun pelanggan.
 * Pemakaian: dpPageStart($pdo, ['title'=>'...','base'=>'','active'=>'katalog']); ...isi...; dpPageEnd($pdo, ['base'=>'']);
 * $base = '' (root) atau '../' (folder user/).
 */
require_once __DIR__ . '/parfum.php';
require_once __DIR__ . '/cart.php';

function dpSvg(string $name): string
{
    static $i = [
        'search' => '<svg viewBox="0 0 24 24"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>',
        'user'   => '<svg viewBox="0 0 24 24"><circle cx="12" cy="8" r="4"/><path d="M4 21c0-4.4 3.6-7 8-7s8 2.6 8 7"/></svg>',
        'bag'    => '<svg viewBox="0 0 24 24"><path d="M5 8h14l-1 12H6L5 8z"/><path d="M9 8V6a3 3 0 0 1 6 0v2"/></svg>',
        'heart'  => '<svg viewBox="0 0 24 24"><path d="M12 20s-7-4.4-7-10a4 4 0 0 1 7-2.5A4 4 0 0 1 19 10c0 5.6-7 10-7 10z"/></svg>',
        'menu'   => '<svg viewBox="0 0 24 24"><path d="M4 7h16M4 12h16M4 17h16"/></svg>',
        'truck'  => '<svg viewBox="0 0 24 24"><path d="M3 6h11v10H3zM14 10h4l3 3v3h-7"/><circle cx="7" cy="18" r="1.8"/><circle cx="17" cy="18" r="1.8"/></svg>',
        'shield' => '<svg viewBox="0 0 24 24"><path d="M12 3l8 3v6c0 4.5-3.2 7.8-8 9-4.8-1.2-8-4.5-8-9V6l8-3z"/><path d="m9 12 2 2 4-4"/></svg>',
        'chat'   => '<svg viewBox="0 0 24 24"><path d="M4 5h16v11H9l-5 4V5z"/></svg>',
        'store'  => '<svg viewBox="0 0 24 24"><path d="M4 9l1-5h14l1 5M4 9v11h16V9M4 9c0 2 3 2 4 0 1 2 3 2 4 0 1 2 3 2 4 0 1 2 4 2 4 0"/></svg>',
        'bell'   => '<svg viewBox="0 0 24 24"><path d="M12 3a6 6 0 0 0-6 6v2.2c0 .7-.3 1.4-.7 2L4 15.5V17h16v-1.5l-1.3-2.3c-.4-.6-.7-1.3-.7-2V9a6 6 0 0 0-6-6z"/><path d="M10 19a2 2 0 0 0 4 0"/></svg>',
    ];
    return $i[$name] ?? '';
}

function dpWaLink(array $store, string $text = ''): string
{
    if (empty($store['wa'])) return '';
    return 'https://wa.me/' . $store['wa'] . ($text !== '' ? '?text=' . rawurlencode($text) : '');
}

function dpPageStart(PDO $pdo, array $o = []): void
{
    $base = $o['base'] ?? '';
    $store = dpStore($pdo);
    $title = ($o['title'] ?? 'Beranda') . ' — ' . $store['nama'];
    $desc = $o['desc'] ?? 'Djakarta Parfum — More Than a Fragrance, It’s a Lifestyle. Parfum refill dan parfum botol dari berbagai merek.';
    $active = $o['active'] ?? '';
    $loggedIn = isset($_SESSION['user_id']);
    $cats = dpCategories($pdo);
    $cartN = cartCount();
    $accHref = $loggedIn ? $base . 'user/profil.php' : $base . 'user/loginUser.php';
    $q = (string)($_GET['q'] ?? '');
    ?><!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title><?= e($title) ?></title>
<meta name="description" content="<?= e($desc) ?>">
<meta property="og:title" content="<?= e($title) ?>"><meta property="og:description" content="<?= e($desc) ?>"><meta property="og:type" content="website">
<meta name="theme-color" content="#11100F">
<link rel="icon" href="<?= $base ?>assets/favicon/favicon.ico"><link rel="apple-touch-icon" href="<?= $base ?>assets/favicon/favicon-192.png">
<link href="<?= $base ?>assets/vendor/fonts/fonts.css" rel="stylesheet">
<link rel="stylesheet" href="<?= $base ?>assets/dp.css?v=1">
<link rel="stylesheet" href="<?= $base ?>assets/ecom.css?v=2">
<?= $o['head'] ?? '' ?>
</head>
<body class="dp <?= e($o['body'] ?? '') ?>" data-base="<?= e($base) ?>" data-csrf="<?= e(hcCsrfToken()) ?>" data-login="<?= $loggedIn ? '1' : '0' ?>">
<?php dpRenderHeader($pdo, $base, $active); ?>
<main id="main">
<?php
}

function dpPageEnd(PDO $pdo, array $o = []): void
{
    $base = $o['base'] ?? '';
    $store = dpStore($pdo);
    $cats = dpCategories($pdo);
    ?>
</main>
<?php dpRenderFooter($pdo, $base); ?>
<?= $o['scripts'] ?? '' ?>
</body></html>
<?php
}


function dpRenderHeader(PDO $pdo, string $base, string $active = ''): void
{
    $store = dpStore($pdo);
    $loggedIn = isset($_SESSION['user_id']);
    $cats = dpCategories($pdo);
    $cartN = cartCount();
    $accHref = $loggedIn ? $base . 'user/profil.php' : $base . 'user/loginUser.php';
    $q = (string)($_GET['q'] ?? '');
    ?>
<a class="dp-skip" href="#main">Lewati ke konten</a>
<div class="dp-topbar"><div class="dp-wrap">
  <span>Jam toko: <?= e($store['jam']) ?></span>
  <span><?php if ($store['wa']): ?><a href="<?= e(dpWaLink($store)) ?>" rel="noopener" target="_blank">Chat WhatsApp</a><?php else: ?>Pesan antar &amp; ambil di toko<?php endif; ?></span>
</div></div>
<header class="dp-header">
  <div class="dp-wrap">
    <a class="dp-logo" href="<?= $base ?>index.php" aria-label="Djakarta Parfum — beranda">
      <img src="<?= $base ?>assets/img/logo-djp-gold.png" alt="" width="100" height="47"><div><span>Djakarta</span><small>Parfum</small></div>
    </a>
    <nav class="dp-nav" id="dpNav" aria-label="Navigasi utama">
      <a href="<?= $base ?>index.php" class="<?= $active === 'beranda' ? 'on' : '' ?>">Beranda</a>
      <div class="dp-dd">
        <button type="button" class="dp-link <?= $active === 'katalog' ? 'on' : '' ?>" aria-haspopup="true" aria-expanded="false">Kategori ▾</button>
        <div class="dp-dd-menu">
          <a href="<?= $base ?>katalog.php">Semua Produk</a>
          <a href="<?= $base ?>aroma.php">Koleksi Aroma</a>
          <?php foreach ($cats as $c): ?><a href="<?= $base ?>katalog.php?kategori=<?= (int)$c['id'] ?>"><?= e($c['nama']) ?></a><?php endforeach; ?>
          <a href="<?= $base ?>katalog.php?format=refill">Parfum Refill</a>
          <a href="<?= $base ?>katalog.php?format=botol">Parfum Botol</a>
        </div>
      </div>
      <a href="<?= $base ?>brand.php" class="<?= $active === 'brand' ? 'on' : '' ?>">Brand</a>
      <a href="<?= $base ?>promo.php" class="<?= $active === 'promo' ? 'on' : '' ?>">Promo</a>
      <a href="<?= $base ?>user/tentankkami.php" class="<?= $active === 'tentang' ? 'on' : '' ?>">Tentang Kami</a>
      <a href="<?= $base ?>user/kontakkami.php" class="<?= $active === 'kontak' ? 'on' : '' ?>">Kontak</a>
    </nav>
    <div class="dp-icons">
      <button class="dp-ico" type="button" id="dpSearchBtn" aria-label="Cari produk" aria-expanded="false"><?= dpSvg('search') ?></button>
      <?php if ($loggedIn): ?>
      <div class="dp-notif" id="dpNotif">
        <button class="dp-ico" type="button" id="notifToggle" aria-label="Notifikasi" aria-haspopup="true" aria-expanded="false"><?= dpSvg('bell') ?><span class="dp-badge d-none" id="notifBadge">0</span></button>
        <div class="dp-notif-panel" id="notifPanel" hidden>
          <div class="dp-notif-head">
            <strong>Notifikasi</strong>
            <span class="dp-notif-count d-none" id="notifCount">0 baru</span>
            <button type="button" class="dp-notif-readall" id="notifReadAll" disabled>Tandai dibaca</button>
          </div>
          <div class="dp-notif-list" id="notifList"><div class="notif-loading" role="status"><span class="notif-spin"></span><span>Memuat…</span></div></div>
          <a class="dp-notif-foot" href="<?= $base ?>user/notifikasi.php">Lihat semua notifikasi →</a>
        </div>
      </div>
      <?php endif; ?>
      <a class="dp-ico" href="<?= e($accHref) ?>" aria-label="<?= $loggedIn ? 'Akun saya' : 'Masuk / Daftar' ?>"><?= dpSvg('user') ?></a>
      <a class="dp-ico" href="<?= $base ?>keranjang.php" aria-label="Keranjang (<?= (int)$cartN ?> item)"><?= dpSvg('bag') ?><span class="dp-badge" id="dpCartCount" <?= $cartN ? '' : 'hidden' ?>><?= (int)$cartN ?></span></a>
      <button class="dp-ico dp-burger" type="button" id="dpBurger" aria-label="Buka menu" aria-controls="dpNav" aria-expanded="false"><?= dpSvg('menu') ?></button>
    </div>
  </div>
  <div class="dp-search" id="dpSearch"><div class="dp-wrap">
    <form action="<?= $base ?>katalog.php" method="get" role="search"><label class="dp-sr" for="dpQ">Cari parfum atau brand</label>
      <input id="dpQ" type="search" name="q" value="<?= e($q) ?>" placeholder="Cari parfum, brand, atau aroma…" maxlength="80">
      <button class="dp-btn dp-btn-gold" type="submit">Cari</button></form>
  </div></div>
</header>
<div class="dp-scrim" id="dpScrim"></div>
<div class="dp-toast" id="dpToast" role="status" aria-live="polite"></div>
<link rel="stylesheet" href="<?= $base ?>assets/shop.css?v=2">
<?php if ($loggedIn): ?>
<link rel="stylesheet" href="<?= $base ?>assets/vendor/bootstrap-icons/bootstrap-icons.css">
<script>window.HC_NOTIF={api:<?= json_encode($base . 'notif_action.php') ?>,page:<?= json_encode($base . 'user/notifikasi.php') ?>,base:<?= json_encode($base) ?>,csrf:<?= json_encode(hcCsrfToken()) ?>};</script>
<script defer src="<?= $base ?>assets/notif.js?v=2"></script>
<?php endif; ?>
<script defer src="<?= $base ?>assets/dp.js?v=1"></script>
<script defer src="<?= $base ?>assets/picker.js?v=2"></script>
<?php
}

function dpRenderFooter(PDO $pdo, string $base): void
{
    $store = dpStore($pdo);
    $cats = dpCategories($pdo);
    ?>
<footer class="dp-footer">
  <div class="dp-footer-cta"><div class="dp-wrap">
    <h3>Temukan Aroma Terbaikmu di Djakarta Parfum</h3>
    <a class="dp-btn dp-btn-gold" href="<?= $base ?>katalog.php">Jelajahi Sekarang →</a>
  </div></div>
  <div class="dp-wrap dp-footer-grid">
    <div><img src="<?= $base ?>assets/img/logo-djp-gold.png" alt="Djakarta Parfum" width="120" style="margin-bottom:10px">
      <p style="margin:0;font-size:14px">More Than a Fragrance, It’s a Lifestyle.</p></div>
    <div><h4>Quick Link</h4><ul>
      <li><a href="<?= $base ?>index.php">Beranda</a></li><li><a href="<?= $base ?>katalog.php">Katalog</a></li>
      <li><a href="<?= $base ?>promo.php">Promo</a></li><li><a href="<?= $base ?>user/tentankkami.php">Tentang Kami</a></li><li><a href="<?= $base ?>user/kontakkami.php">Kontak</a></li></ul></div>
    <div><h4>Layanan</h4><ul>
      <li><a href="<?= $base ?>user/tracking.php">Lacak Pesanan</a></li><li><a href="<?= $base ?>user/faq.php">FAQ</a></li>
      <li><a href="<?= $base ?>user/syaratketentuan.php">Syarat &amp; Ketentuan</a></li><li><a href="<?= $base ?>user/kebijakanprivasi.php">Kebijakan Privasi</a></li></ul></div>
    <div><h4>Hubungi Kami</h4><ul>
      <?php if ($store['wa']): ?><li>WhatsApp: <a href="<?= e(dpWaLink($store)) ?>" target="_blank" rel="noopener">+<?= e($store['wa']) ?></a></li><?php endif; ?>
      <?php if ($store['phone']): ?><li>Telp: <?= e($store['phone']) ?></li><?php endif; ?>
      <?php if ($store['address']): ?><li><?= nl2br(e($store['address'])) ?></li><?php endif; ?>
      <?php if (!$store['wa'] && !$store['phone'] && !$store['address']): ?><li>Kontak toko akan ditampilkan di sini setelah diisi admin.</li><?php endif; ?>
      <?php if ($store['instagram']): ?><li><a href="<?= e($store['instagram']) ?>" target="_blank" rel="noopener">Instagram</a></li><?php endif; ?>
      <?php if ($store['tiktok']): ?><li><a href="<?= e($store['tiktok']) ?>" target="_blank" rel="noopener">TikTok</a></li><?php endif; ?></ul></div>
    <div><h4>Jam Operasional</h4><ul><li><?= e($store['jam']) ?></li><li>Tester tersedia di toko</li></ul></div>
  </div>
  <?php if ($store['address']): $mapQ = trim(preg_replace('/\bRT\s*\d+\s*\/\s*RW\s*\d+,?\s*/i', '', $store['address'])); ?>
  <div class="dp-wrap dp-footer-map">
    <iframe title="Peta lokasi <?= e($store['nama']) ?>" loading="lazy" referrerpolicy="no-referrer-when-downgrade" src="https://maps.google.com/maps?q=<?= rawurlencode($mapQ) ?>&amp;z=16&amp;output=embed"></iframe>
    <?php if ($store['maps']): ?><a class="dp-btn dp-btn-gold" href="<?= e($store['maps']) ?>" target="_blank" rel="noopener">Buka di Google Maps →</a><?php endif; ?>
  </div>
  <?php endif; ?>
  <div class="dp-footer-bottom"><div class="dp-wrap"><span>© <?= date('Y') ?> Djakarta Parfum. All rights reserved.</span>
    <span><a href="<?= $base ?>user/syaratketentuan.php">Syarat &amp; Ketentuan</a> · <a href="<?= $base ?>user/kebijakanprivasi.php">Kebijakan Privasi</a></span></div></div>
</footer>
<?php if ($store['wa']): ?><a class="dp-wa" href="<?= e(dpWaLink($store, 'Halo Djakarta Parfum, saya ingin bertanya tentang produk.')) ?>" target="_blank" rel="noopener" aria-label="Chat WhatsApp"><svg viewBox="0 0 24 24"><path d="M12 2a10 10 0 0 0-8.6 15L2 22l5.2-1.4A10 10 0 1 0 12 2zm5.3 14.1c-.2.6-1.3 1.2-1.8 1.2-.5.1-1 .2-3.3-.7-2.8-1.2-4.6-4-4.7-4.2-.1-.2-1.1-1.5-1.1-2.8s.7-2 1-2.3c.2-.3.5-.3.7-.3h.5c.2 0 .4 0 .6.5l.9 2.1c.1.2.1.4 0 .5l-.4.6c-.1.2-.3.3-.1.6.2.3.8 1.3 1.7 2.1 1.2 1 2.1 1.3 2.4 1.5.3.1.4.1.6-.1l.8-1c.2-.3.4-.2.7-.1l2 1c.3.1.5.2.5.4.1.1.1.7-.1 1.2z"/></svg></a><?php endif; ?>
<?php
}

/** Kartu produk katalog. $p wajib memuat kolom products + brand_nama; harga ditentukan dari varian aktif. */
function dpProductCard(PDO $pdo, array $p, string $base = '', array $favIds = []): string
{
    [$min, $max] = dpPriceRange($pdo, $p);
    $habis = (int)$p['stok'] <= 0;
    $img = dpImageUrl($p['gambar'] ?? null, $base);
    $href = $base . 'detail_menu.php?id=' . (int)$p['id'];
    $promo = shopPromoActive($p);
    $fmt = DP_FORMATS[$p['format_jual'] ?? 'botol'] ?? '';
    $h = '<article class="dp-card"><a class="dp-card-img" href="' . e($href) . '"><img loading="lazy" src="' . e($img) . '" alt="' . e($p['nama']) . '">';
    $h .= '<span class="dp-tag">';
    if (!empty($p['is_best_seller'])) $h .= '<span class="dp-pill gold">Best Seller</span>';
    if (!empty($p['is_new_arrival'])) $h .= '<span class="dp-pill">New</span>';
    if ($promo) $h .= '<span class="dp-pill red">PROMO -' . e(shopPromoPercentText($p)) . '%</span>';
    if ($habis) $h .= '<span class="dp-pill gray">Stok Habis</span>';
    $h .= '</span></a>';
    $h .= '<button type="button" class="dp-fav ' . (in_array((int)$p['id'], $favIds, true) ? 'on' : '') . '" data-fav="' . (int)$p['id'] . '" aria-label="Simpan ke favorit">' . dpSvg('heart') . '</button>';
    $h .= '<div class="dp-card-b">';
    if (!empty($p['brand_nama'])) $h .= '<div class="dp-card-brand">' . e($p['brand_nama']) . '</div>';
    $h .= '<a class="dp-card-name" href="' . e($href) . '">' . e($p['nama']) . '</a>';
    $h .= '<div class="dp-card-meta">' . e($fmt) . (!empty($p['concentration']) ? ' · ' . e($p['concentration']) : '') . '</div>';
    if (!empty($p['rating_avg'])) $h .= '<div class="dp-stars">★ ' . number_format((float)$p['rating_avg'], 1) . ' <span style="color:#6F665A">(' . (int)$p['rating_n'] . ')</span></div>';
    $h .= '<div class="dp-price">' . ($max > 0 ? ($min !== $max ? '<span style="font-weight:400;font-size:12px;color:#6F665A">mulai </span>' : '') . e(formatRupiah($min)) : '<span style="color:#6F665A;font-weight:400">Harga belum tersedia</span>') . '</div>';
    if ($habis) {
        $h .= '<a class="dp-btn dp-btn-line" href="' . e($href) . '">Lihat Detail</a>';
    } else {   // tombol membuka modal Pilih Varian (varian wajib dipilih sebelum masuk keranjang / checkout)
        $h .= '<div class="dp-card-act"><button type="button" class="dp-btn dp-btn-line" data-pick="' . (int)$p['id'] . '">Tambah ke Keranjang</button>'
            . '<button type="button" class="dp-btn dp-btn-dark" data-pick="' . (int)$p['id'] . '" data-mode="now">Beli Sekarang</button></div>';
    }
    $h .= '</div></article>';
    return $h;
}

/** Id produk favorit milik pelanggan yang login (tabel wishlist yang sudah ada). */
function dpFavIds(PDO $pdo): array
{
    if (empty($_SESSION['user_id']) || !shopHasTable($pdo, 'wishlist')) return [];
    try {
        $cols = shopCols($pdo, 'wishlist');
        $pc = isset($cols['id_produk']) ? 'id_produk' : (isset($cols['product_id']) ? 'product_id' : null);
        $uc = isset($cols['id_user']) ? 'id_user' : (isset($cols['user_id']) ? 'user_id' : null);
        if (!$pc || !$uc) return [];
        $s = $pdo->prepare("SELECT `$pc` FROM wishlist WHERE `$uc` = ?");
        $s->execute([(int)$_SESSION['user_id']]);
        return array_map('intval', $s->fetchAll(PDO::FETCH_COLUMN));
    } catch (Throwable $e) { return []; }
}

/** SELECT dasar produk aktif + brand + rating nyata dari ulasan (tidak ada rating karangan). */
function dpProductSelect(PDO $pdo): string
{
    $rate = shopHasTable($pdo, 'testimonials')
        ? ", (SELECT ROUND(AVG(t.rating),1) FROM testimonials t WHERE t.product_id = p.id AND t.status = 'Tampil') AS rating_avg,
             (SELECT COUNT(*) FROM testimonials t WHERE t.product_id = p.id AND t.status = 'Tampil') AS rating_n" : '';
    return "SELECT p.*, b.nama AS brand_nama, c.nama AS kategori_nama{$rate} FROM products p
            LEFT JOIN brands b ON b.id = p.brand_id LEFT JOIN categories c ON c.id = p.category_id";
}
