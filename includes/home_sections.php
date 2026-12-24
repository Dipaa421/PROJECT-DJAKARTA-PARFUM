<?php
/**
 * KOMPONEN BERANDA PELANGGAN (dipakai beranda.php & user/indexUser.php agar kedua beranda identik).
 * Semua data dari database; tidak ada rating, harga, alamat, atau testimoni contoh.
 * Prasyarat: $pdo, includes/functions.php, favorites.php, product_labels.php, site_settings.php, store_ui.php.
 * $base = '' (root) atau '../' (folder user/).
 */
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/favorites.php';
require_once __DIR__ . '/product_labels.php';
require_once __DIR__ . '/site_settings.php';
require_once __DIR__ . '/store_ui.php'; // definisi storeH/storeStateMeta (aman dimuat berulang)

/** "Siti Rahayu" -> "Siti R." (privasi). */
function homePrivacyName(string $name): string
{
    $parts = preg_split('/\s+/', trim($name)) ?: [];
    if (count($parts) === 0 || $parts[0] === '') return 'Pelanggan';
    $first = mb_substr($parts[0], 0, 20);
    return count($parts) > 1 ? $first . ' ' . mb_strtoupper(mb_substr($parts[count($parts) - 1], 0, 1)) . '.' : $first;
}

function homeStars(float $rating): string
{
    $n = max(0, min(5, (int)round($rating)));
    return '<span class="hc-stars" role="img" aria-label="Rating ' . $n . ' dari 5">' . str_repeat('★', $n) . '<span class="off">' . str_repeat('★', 5 - $n) . '</span></span>';
}

/** Hero banner penuh (desain K6): slider foto otomatis 3 detik + badge status toko. Judul/deskripsi dari pengaturan admin (K4). */
function homeHeroHtml(PDO $pdo, string $base, ?array $storeS, string $greeting = ''): string
{
    $slides = siteHeroSlides($pdo, $base);
    $title = siteGet($pdo, 'hero_title', SITE_HERO_TITLE_DEFAULT);
    $desc = siteGet($pdo, 'hero_desc', SITE_HERO_DESC_DEFAULT);
    $state = $storeS['state'] ?? null;
    $badgeText = ['open' => 'Toko Buka', 'closed' => 'Toko Tutup', 'holiday' => 'Toko Libur', 'unconfigured' => 'Jam belum diatur'][$state] ?? '';
    ob_start(); ?>
<section class="hc-hero" id="hcHero" aria-roledescription="carousel" aria-label="Sorotan Djakarta Parfum" data-interval="3000">
    <div class="hc-hero-slides">
        <?php foreach ($slides as $i => $sl): ?>
            <div class="hc-hero-slide<?= $i === 0 ? ' is-active' : '' ?>" role="group" aria-roledescription="slide" aria-label="Slide <?= $i + 1 ?> dari <?= count($slides) ?>" <?= $i === 0 ? '' : 'aria-hidden="true"' ?>>
                <img src="<?= e($sl['src']) ?>" alt="<?= e($sl['alt']) ?>" width="1200" height="800" <?= $i === 0 ? 'fetchpriority="high"' : 'loading="lazy"' ?>
                     onerror="this.parentNode.classList.add('no-img');this.remove()">
            </div>
        <?php endforeach; ?>
    </div>
    <div class="hc-hero-overlay" aria-hidden="true"></div>
    <div class="hc-hero-inner">
        <div class="hc-hero-copy">
            <?php if ($storeS): $hours = (string)($storeS['hours_text'] ?? ''); ?>
                <button type="button" class="hc-hero-badge" data-open-store data-state="<?= storeH($state) ?>" aria-haspopup="dialog" aria-controls="storeModal"
                        aria-label="Status toko: <?= storeH($badgeText) ?>. Buka informasi operasional lengkap.">
                    <span class="hc-store-dot" aria-hidden="true"></span><strong><?= storeH($badgeText) ?></strong>
                    <?php if ($state === 'open' && $hours !== ''): ?><span class="sep" aria-hidden="true">|</span><span><?= storeH($hours) ?></span><?php endif; ?>
                    <i class="bi bi-chevron-right" aria-hidden="true"></i>
                </button>
            <?php endif; ?>
            <?php if ($greeting !== ''): ?><p class="hc-hero-hello"><?= e($greeting) ?></p><?php endif; ?>
            <h1><?= e($title) ?></h1>
            <p class="hc-hero-desc"><?= e($desc) ?></p>
            <div class="hc-hero-cta">
                <a class="hc-btn hc-btn-primary" href="<?= e($base) ?>katalog.php">Pesan Sekarang <i class="bi bi-arrow-right" aria-hidden="true"></i></a>
                <a class="hc-btn hc-btn-ghost" href="<?= e($base) ?>katalog.php">Lihat Menu</a>
            </div>
        </div>
    </div>
    <button type="button" class="hc-hero-nav prev" aria-label="Slide sebelumnya"><i class="bi bi-chevron-left" aria-hidden="true"></i></button>
    <button type="button" class="hc-hero-nav next" aria-label="Slide berikutnya"><i class="bi bi-chevron-right" aria-hidden="true"></i></button>
    <div class="hc-hero-dots" role="tablist" aria-label="Pilih slide">
        <?php foreach ($slides as $i => $sl): ?><button type="button" role="tab" class="<?= $i === 0 ? 'is-active' : '' ?>" aria-label="Slide <?= $i + 1 ?>" aria-selected="<?= $i === 0 ? 'true' : 'false' ?>"></button><?php endforeach; ?>
    </div>
</section>
    <?php
    return (string)ob_get_clean();
}

/** Daftar produk untuk bagian "Menu Best Seller"/"Menu Pilihan": [produk[], judulBest(bool)]. */
function homeFeaturedProducts(PDO $pdo, array $labelMap): array
{
    $best = labelBestSellerIds($pdo);
    $isBest = count($best) >= 4;
    $ids = array_slice($best, 0, 6);
    if (!$isBest) {
        // Data penjualan belum cukup: Menu Pilihan = Best Seller yang ada, lalu pilihan admin, lalu Favorit Pelanggan.
        foreach (siteFeaturedIds($pdo) as $id) if (!in_array($id, $ids, true)) $ids[] = $id;
        foreach ($labelMap as $id => $key) if ($key === 'favorit' && !in_array($id, $ids, true)) $ids[] = (int)$id;
        $ids = array_slice($ids, 0, 6);
    }
    $rows = [];
    try {
        if ($ids) {
            $in = implode(',', array_map('intval', $ids));
            $byId = [];
            foreach ($pdo->query("SELECT p.*, c.nama AS kategori FROM products p LEFT JOIN categories c ON c.id = p.category_id WHERE p.id IN ($in)")->fetchAll() as $r) $byId[(int)$r['id']] = $r;
            foreach ($ids as $id) if (isset($byId[$id])) $rows[] = $byId[$id];
        }
        if (!$isBest && count($rows) < 4) { // lengkapi dengan menu terbaru yang tersedia hingga 4 kartu
            $have = array_map(fn($r) => (int)$r['id'], $rows);
            $need = 4 - count($rows);
            $notIn = $have ? 'AND p.id NOT IN (' . implode(',', $have) . ')' : '';
            foreach ($pdo->query("SELECT p.*, c.nama AS kategori FROM products p LEFT JOIN categories c ON c.id = p.category_id WHERE p.stok > 0 $notIn ORDER BY p.id DESC LIMIT $need")->fetchAll() as $r) $rows[] = $r;
        }
    } catch (Throwable $e) { error_log('Menu unggulan beranda: ' . $e->getMessage()); }
    return [$rows, $isBest];
}

function homeRatingStats(PDO $pdo): array
{
    $out = [];
    try {
        foreach ($pdo->query("SELECT product_id, ROUND(AVG(rating),1) a, COUNT(*) n FROM testimonials WHERE status='Tampil' AND product_id IS NOT NULL GROUP BY product_id") as $rs) $out[(int)$rs['product_id']] = $rs;
    } catch (Throwable $e) { error_log('Rating beranda: ' . $e->getMessage()); }
    return $out;
}

function homeBestSellerHtml(PDO $pdo, string $base, array $labelMap, array $favIds, bool $loggedIn): string
{
    [$rows, $isBest] = homeFeaturedProducts($pdo, $labelMap);
    $ratings = homeRatingStats($pdo);
    ob_start(); ?>
<section class="hc-block" id="menuBestSeller" aria-labelledby="bestTitle">
    <div class="hc-block-head">
        <h2 id="bestTitle"><i class="bi <?= $isBest ? 'bi-trophy' : 'bi-box-seam' ?>" aria-hidden="true"></i> <?= $isBest ? 'Menu Best Seller' : 'Menu Pilihan' ?></h2>
        <a class="hc-more" href="<?= e($base) ?>katalog.php">Lihat Semua <i class="bi bi-arrow-right" aria-hidden="true"></i></a>
    </div>
    <?php if (!$rows): ?>
        <div class="hc-empty">Menu akan tampil di sini setelah admin menambahkan produk.</div>
    <?php else: ?>
    <div class="hc-pgrid">
        <?php foreach ($rows as $p): $pid = (int)$p['id']; $stok = (int)($p['stok'] ?? 0); $rs = $ratings[$pid] ?? null; $detail = $base . 'detail_menu.php?id=' . $pid; ?>
            <article class="hc-pcard">
                <div class="hc-pmedia">
                    <a href="<?= e($detail) ?>" tabindex="-1" aria-hidden="true">
                        <?php if (!empty($p['gambar'])): ?>
                            <img src="<?= e($base) ?>uploads/products/<?= e($p['gambar']) ?>" alt="" loading="lazy" width="320" height="220" onerror="this.style.display='none'">
                        <?php else: ?><span class="hc-noimg"><i class="bi bi-box-seam"></i></span><?php endif; ?>
                    </a>
                    <?= shopLabelStack($p, $labelMap) ?>
                    <?php if ($loggedIn): ?><?= shopFavButton($pid, in_array($pid, $favIds, true)) ?>
                    <?php else: ?><a class="fav-btn" href="<?= e($base) ?>login.php?role=user" aria-label="Masuk untuk menyimpan favorit" title="Masuk untuk menyimpan favorit"><i class="bi bi-heart"></i></a><?php endif; ?>
                </div>
                <div class="hc-pbody">
                    <h3><a href="<?= e($detail) ?>"><?= e($p['nama']) ?></a></h3>
                    <p class="hc-pdesc"><?= e(mb_strimwidth((string)($p['deskripsi'] ?? ''), 0, 90, '…')) ?></p>
                    <div class="hc-pprice"><?= shopPriceHtml($p) ?></div>
                    <div class="hc-pfoot">
                        <span class="hc-prating"><?php if ($rs): ?><span class="star">★</span> <?= e((string)$rs['a']) ?> <small>(<?= (int)$rs['n'] ?>)</small><?php else: ?><small>Belum ada ulasan</small><?php endif; ?></span>
                        <?php if ($stok > 0): ?><a class="hc-btn hc-btn-sm hc-btn-primary" href="<?= e($detail) ?>" aria-label="Pilih <?= e($p['nama']) ?> dan tambahkan ke keranjang"><i class="bi bi-plus-lg" aria-hidden="true"></i> Keranjang</a>
                        <?php else: ?><span class="hc-btn hc-btn-sm hc-btn-disabled" aria-disabled="true">Habis</span><?php endif; ?>
                    </div>
                </div>
            </article>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
</section>
    <?php
    return (string)ob_get_clean();
}

/** Tentang + testimoni (kolom utama, di bawah menu). */
function homeAboutTestimonialHtml(PDO $pdo, string $base): string
{
    $title = siteGet($pdo, 'about_title', 'Djakarta Parfum');
    $text = siteGet($pdo, 'about_text', 'Djakarta Parfum menghadirkan parfum refill dan parfum botol dari berbagai merek pilihan.');
    $testi = [];
    try {
        $testi = $pdo->query("SELECT t.nama, t.rating, t.isi, t.created_at, p.nama AS produk FROM testimonials t LEFT JOIN products p ON p.id = t.product_id
                              WHERE t.status = 'Tampil' ORDER BY t.created_at DESC, t.id DESC LIMIT 8")->fetchAll();
    } catch (Throwable $e) { error_log('Testimoni beranda: ' . $e->getMessage()); }
    ob_start(); ?>
<div class="hc-duo">
    <section class="hc-block hc-about" aria-labelledby="aboutTitle">
        <div class="hc-block-head"><h2><i class="bi bi-shop" aria-hidden="true"></i> Tentang Djakarta Parfum</h2></div>
        <div class="hc-about-card">
            <img src="<?= e(siteAboutImage($pdo, $base)) ?>" alt="Suasana Djakarta Parfum" loading="lazy" onerror="this.style.display='none'">
            <div>
                <h3 id="aboutTitle"><?= e($title) ?></h3>
                <p><?= e($text) ?></p>
                <a class="hc-btn hc-btn-outline hc-btn-sm" href="<?= e($base) ?>tentang-kami.php">Selengkapnya <i class="bi bi-arrow-right" aria-hidden="true"></i></a>
            </div>
        </div>
    </section>
    <section class="hc-block hc-testi" aria-labelledby="testiTitle">
        <div class="hc-block-head">
            <h2 id="testiTitle"><i class="bi bi-chat-quote" aria-hidden="true"></i> Testimoni Pelanggan</h2>
            <a class="hc-more" href="<?= e($base) ?>testimoni.php">Lihat Semua Testimoni <i class="bi bi-arrow-right" aria-hidden="true"></i></a>
        </div>
        <?php if (!$testi): ?>
            <div class="hc-empty">Belum ada ulasan yang ditampilkan. Ulasan muncul setelah pelanggan menilai pesanan dan disetujui admin.</div>
        <?php else: ?>
        <div class="hc-carousel" data-carousel aria-roledescription="carousel" aria-label="Testimoni pelanggan">
            <div class="hc-car-viewport">
                <?php foreach ($testi as $i => $t): ?>
                    <figure class="hc-car-slide hc-testi-card<?= $i === 0 ? ' is-active' : '' ?>" <?= $i === 0 ? '' : 'aria-hidden="true"' ?>>
                        <div class="hc-avatar" aria-hidden="true"><?= e(mb_strtoupper(mb_substr(trim($t['nama']), 0, 1)) ?: '?') ?></div>
                        <div class="hc-testi-main">
                            <figcaption><strong><?= e(homePrivacyName($t['nama'])) ?></strong> <?= homeStars((float)$t['rating']) ?></figcaption>
                            <blockquote><?= e(mb_strimwidth((string)$t['isi'], 0, 170, '…')) ?></blockquote>
                            <small><?= !empty($t['produk']) ? 'Menu: ' . e($t['produk']) . ' · ' : '' ?><?= e(date('d M Y', strtotime($t['created_at']))) ?></small>
                        </div>
                    </figure>
                <?php endforeach; ?>
            </div>
            <?php if (count($testi) > 1): ?>
                <div class="hc-car-ctrl">
                    <button type="button" class="hc-car-btn prev" aria-label="Testimoni sebelumnya"><i class="bi bi-chevron-left" aria-hidden="true"></i></button>
                    <div class="hc-car-dots" aria-hidden="true"><?php foreach ($testi as $i => $_): ?><span class="<?= $i === 0 ? 'is-active' : '' ?>"></span><?php endforeach; ?></div>
                    <button type="button" class="hc-car-btn next" aria-label="Testimoni berikutnya"><i class="bi bi-chevron-right" aria-hidden="true"></i></button>
                </div>
            <?php endif; ?>
        </div>
        <?php endif; ?>
    </section>
</div>
    <?php
    return (string)ob_get_clean();
}

/** Kolom samping: carousel promo yang BERLAKU (aktif + dalam rentang tanggal). Nol promo -> tidak ada blok. Satu promo -> tanpa panah. */
function homePromoHtml(PDO $pdo, string $base): string
{
    $promos = [];
    try {
        $promos = $pdo->query("SELECT p.* FROM products p WHERE " . shopPromoSqlCond($pdo, 'p') . " ORDER BY p.promo_persen DESC, p.nama LIMIT 6")->fetchAll();
    } catch (Throwable $e) { error_log('Promo beranda: ' . $e->getMessage()); }
    $promos = array_values(array_filter($promos, fn($p) => shopPromoActive($p) && shopFinalPrice($p) < (float)$p['harga']));
    if (!$promos) return '';
    ob_start(); ?>
<section class="hc-promo" aria-label="Promo aktif">
    <div class="hc-carousel hc-promo-car" data-carousel aria-roledescription="carousel" aria-label="Promo aktif">
        <div class="hc-car-viewport">
            <?php foreach ($promos as $i => $p): $until = shopPromoDateText($p['promo_berakhir'] ?? null); $terms = trim((string)($p['promo_syarat'] ?? '')); ?>
                <div class="hc-car-slide hc-promo-slide<?= $i === 0 ? ' is-active' : '' ?>" role="group" aria-roledescription="slide" aria-label="Promo <?= $i + 1 ?> dari <?= count($promos) ?>" <?= $i === 0 ? '' : 'aria-hidden="true"' ?>>
                    <div class="hc-promo-copy">
                        <span class="hc-promo-tag"><i class="bi bi-lightning-charge-fill" aria-hidden="true"></i> Promo Spesial</span>
                        <strong class="hc-promo-pct">Diskon <?= e(shopPromoPercentText($p)) ?>%</strong>
                        <p class="hc-promo-name"><?= e($p['nama']) ?></p>
                        <p class="hc-promo-price"><b><?= e(formatRupiah(shopFinalPrice($p))) ?></b> <s><?= e(formatRupiah($p['harga'])) ?></s></p>
                        <?php if ($until !== ''): ?><small class="hc-promo-until">Berlaku sampai <?= e($until) ?></small><?php endif; ?>
                        <?php if ($terms !== ''): ?><small class="hc-promo-terms"><b>Syarat:</b> <?= e(mb_strimwidth($terms, 0, 110, '…')) ?></small><?php endif; ?>
                        <a class="hc-btn hc-btn-light hc-btn-sm" href="<?= e($base) ?>detail_menu.php?id=<?= (int)$p['id'] ?>">Pesan Sekarang <i class="bi bi-arrow-right" aria-hidden="true"></i></a>
                    </div>
                    <?php if (!empty($p['gambar'])): ?><img src="<?= e($base) ?>uploads/products/<?= e($p['gambar']) ?>" alt="" loading="lazy" onerror="this.style.display='none'"><?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
        <?php if (count($promos) > 1): ?>
            <div class="hc-car-ctrl on-dark">
                <button type="button" class="hc-car-btn prev" aria-label="Promo sebelumnya"><i class="bi bi-chevron-left" aria-hidden="true"></i></button>
                <div class="hc-car-dots" aria-hidden="true"><?php foreach ($promos as $i => $_): ?><span class="<?= $i === 0 ? 'is-active' : '' ?>"></span><?php endforeach; ?></div>
                <button type="button" class="hc-car-btn next" aria-label="Promo berikutnya"><i class="bi bi-chevron-right" aria-hidden="true"></i></button>
            </div>
        <?php endif; ?>
    </div>
</section>
    <?php
    return (string)ob_get_clean();
}

/** Gabungkan hari berurutan yang jamnya sama: "Selasa – Jumat". */
function homeGroupWeek(array $week): array
{
    $out = [];
    foreach ($week as $d) {
        $last = count($out) - 1;
        if ($last >= 0 && $out[$last]['text'] === $d['text'] && $out[$last]['open'] === (bool)$d['open']) {
            $out[$last]['to'] = $d['day']; $out[$last]['today'] = $out[$last]['today'] || !empty($d['today']);
        } else {
            $out[] = ['from' => $d['day'], 'to' => $d['day'], 'text' => $d['text'], 'open' => (bool)$d['open'], 'today' => !empty($d['today'])];
        }
    }
    return $out;
}

/** Kartu Jam Operasional + kontak (sumber data sama dengan badge hero: storeStatus()). */
function homeHoursHtml(PDO $pdo, ?array $storeS): string
{
    $c = siteContact($pdo);
    ob_start(); ?>
<aside class="hc-hours" aria-labelledby="hoursTitle">
    <h2 id="hoursTitle"><i class="bi bi-clock" aria-hidden="true"></i> Jam Operasional</h2>
    <?php if ($storeS && !empty($storeS['week'])): ?>
        <ul class="hc-hours-list">
            <?php foreach (homeGroupWeek($storeS['week']) as $g): ?>
                <li class="<?= $g['today'] ? 'is-today' : '' ?>">
                    <span><?= storeH($g['from'] === $g['to'] ? $g['from'] : $g['from'] . ' – ' . $g['to']) ?></span>
                    <span class="<?= $g['open'] ? '' : 'off' ?>"><?= storeH($g['text']) ?></span>
                </li>
            <?php endforeach; ?>
        </ul>
        <?php $meta = storeStateMeta($storeS['state']); ?>
        <p class="hc-hours-now" data-state="<?= storeH($storeS['state']) ?>"><span class="hc-store-dot" aria-hidden="true"></span> Hari ini: <strong><?= storeH($meta['badge']) ?></strong><?= !empty($storeS['hours_text']) ? ' · ' . storeH($storeS['hours_text']) : '' ?></p>
        <button type="button" class="hc-btn hc-btn-outline hc-btn-sm hc-btn-block" data-open-store aria-haspopup="dialog" aria-controls="storeModal">Lihat informasi lengkap</button>
    <?php else: ?>
        <p class="hc-muted">Jam operasional belum diatur oleh admin.</p>
    <?php endif; ?>
    <?php if ($c['address'] !== '' || $c['maps'] !== '' || $c['wa'] !== '' || $c['phone'] !== ''): ?>
        <div class="hc-contact">
            <?php if ($c['address'] !== '' || $c['maps'] !== ''): ?>
                <h3><i class="bi bi-geo-alt-fill" aria-hidden="true"></i> Lokasi Kami</h3>
                <?php if ($c['address'] !== ''): ?><p><?= e($c['address']) ?></p><?php endif; ?>
                <?php if ($c['maps'] !== ''): ?><a class="hc-more" href="<?= e($c['maps']) ?>" target="_blank" rel="noopener noreferrer">Lihat di Google Maps <i class="bi bi-box-arrow-up-right" aria-hidden="true"></i></a><?php endif; ?>
            <?php endif; ?>
            <?php if ($c['phone'] !== ''): ?><p><i class="bi bi-telephone" aria-hidden="true"></i> <?= e($c['phone']) ?></p><?php endif; ?>
            <?php if ($c['wa'] !== ''): ?><a class="hc-btn hc-btn-primary hc-btn-block" href="https://wa.me/<?= e($c['wa']) ?>" target="_blank" rel="noopener noreferrer"><i class="bi bi-whatsapp" aria-hidden="true"></i> Hubungi Kami via WhatsApp</a><?php endif; ?>
        </div>
    <?php endif; ?>
</aside>
    <?php
    return (string)ob_get_clean();
}

/** Seluruh isi beranda di bawah navbar: hero + menu + (tentang/testimoni) + (promo/jam). */
function homeRender(PDO $pdo, string $base, ?array $storeS, array $labelMap, array $favIds, bool $loggedIn, string $greeting = ''): string
{
    $promo = homePromoHtml($pdo, $base);
    return homeHeroHtml($pdo, $base, $storeS, $greeting)
        . '<main class="hc-home ' . ($promo === '' ? 'no-promo' : 'has-promo') . '" id="konten">'
        . '<div class="hc-home-main">' . homeBestSellerHtml($pdo, $base, $labelMap, $favIds, $loggedIn) . homeAboutTestimonialHtml($pdo, $base) . '</div>'
        . '<div class="hc-home-side' . ($promo === '' ? ' no-promo' : '') . '">' . $promo . homeHoursHtml($pdo, $storeS) . '</div>'
        . '</main>';
}
