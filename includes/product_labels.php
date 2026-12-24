<?php
/**
 * LABEL PRODUK — dipakai di beranda (publik & pelanggan) dan katalog.
 *
 * Satu label utama per produk, dengan prioritas:
 *   1. Best Seller        — dihitung dari penjualan nyata (tabel order_items + orders).
 *   2. Favorit Pelanggan  — dihitung dari jumlah pelanggan yang memfavoritkan, atau rating ulasan asli.
 *   3. Menu Sarapan       — ditandai admin (kolom products.label_menu = 'sarapan').
 *   4. Biasa              — tidak memenuhi kriteria apa pun: tanpa label khusus.
 * Jika produk sedang promo, label promo ditampilkan DI BAWAH label utama (atau sendiri bila tidak ada label utama).
 *
 * Best Seller & Favorit Pelanggan tidak bisa diisi manual agar tidak menjadi klaim palsu.
 *
 * Ambang batas (bisa diubah lewat tabel app_settings, kunci di kolom k):
 *   label_bs_top (6)         jumlah maksimum produk Best Seller
 *   label_bs_min_qty (5)     minimal porsi terjual agar layak Best Seller
 *   label_bs_days (90)       jendela waktu penjualan, dalam hari
 *   label_fav_min_users (3)  minimal pelanggan berbeda yang memfavoritkan
 *   label_fav_min_reviews (3) dan label_fav_min_rating (4.5) untuk jalur rating
 * Penjualan dihitung dari pesanan berstatus selain 'Menunggu' dan 'Dibatalkan'.
 */
require_once __DIR__ . '/functions.php';

/** Apakah kolom products.label_menu sudah ada (migrasi sudah dijalankan)? */
function labelColumnReady(PDO $pdo): bool
{
    static $ready = null;
    if ($ready !== null) return $ready;
    try {
        return $ready = (bool)$pdo->query("SHOW COLUMNS FROM products LIKE 'label_menu'")->fetch();
    } catch (Throwable $e) {
        error_log('Label produk: cek kolom gagal: ' . $e->getMessage());
        return $ready = false;
    }
}

/** Teks & ikon tiap label. */
function labelMeta(): array
{
    return [
        'best_seller' => ['text' => 'Best Seller',       'icon' => 'bi-trophy-fill',   'hint' => 'Salah satu menu paling banyak dipesan'],
        'favorit'     => ['text' => 'Favorit Pelanggan', 'icon' => 'bi-heart-fill',    'hint' => 'Menu favorit pilihan pelanggan'],
        'sarapan'     => ['text' => 'Menu Sarapan',      'icon' => 'bi-sunrise-fill',  'hint' => 'Menu untuk sarapan; lihat jam sarapan pada info toko'],
    ];
}

function labelSettings(PDO $pdo): array
{
    $cfg = ['top' => 6, 'min_qty' => 5, 'days' => 90, 'fav_users' => 3, 'fav_reviews' => 3, 'fav_rating' => 4.5];
    $keys = ['label_bs_top' => 'top', 'label_bs_min_qty' => 'min_qty', 'label_bs_days' => 'days',
             'label_fav_min_users' => 'fav_users', 'label_fav_min_reviews' => 'fav_reviews', 'label_fav_min_rating' => 'fav_rating'];
    try {
        foreach ($pdo->query("SELECT k, v FROM app_settings WHERE k LIKE 'label\\_%'")->fetchAll() as $r) {
            if (isset($keys[$r['k']]) && is_numeric($r['v']) && (float)$r['v'] > 0) {
                $cfg[$keys[$r['k']]] = $keys[$r['k']] === 'fav_rating' ? min(5.0, (float)$r['v']) : (int)$r['v'];
            }
        }
    } catch (Throwable $e) { /* app_settings belum ada: pakai default */ }
    return $cfg;
}

/**
 * Hitung label utama seluruh produk (satu kali per request).
 * @return array<int,string> id produk => 'best_seller' | 'favorit' | 'sarapan' (produk "Biasa" tidak ada di peta)
 */
function labelComputeMap(PDO $pdo): array
{
    static $map = null;
    if ($map !== null) return $map;
    $map = [];
    $GLOBALS['hcBestOrder'] = [];
    $cfg = labelSettings($pdo);
    $best = $fav = $breakfast = [];

    try {
        $top = max(1, min(12, (int)$cfg['top']));
        $min = max(1, (int)$cfg['min_qty']);
        $days = max(1, min(3650, (int)$cfg['days']));
        $rows = $pdo->query("SELECT oi.id_produk AS pid, SUM(oi.qty) AS total
            FROM order_items oi JOIN orders o ON o.id_order = oi.id_order
            WHERE o.status NOT IN ('Menunggu','Dibatalkan') AND oi.id_produk IS NOT NULL
              AND o.created_at >= DATE_SUB(NOW(), INTERVAL $days DAY)
            GROUP BY oi.id_produk HAVING SUM(oi.qty) >= $min
            ORDER BY total DESC, pid ASC LIMIT $top")->fetchAll();
        foreach ($rows as $r) { $best[(int)$r['pid']] = true; $GLOBALS['hcBestOrder'][] = (int)$r['pid']; }
    } catch (Throwable $e) { error_log('Label Best Seller: ' . $e->getMessage()); }

    try {
        $u = max(1, (int)$cfg['fav_users']);
        foreach ($pdo->query("SELECT id_produk AS pid FROM wishlist GROUP BY id_produk HAVING COUNT(DISTINCT id_user) >= $u")->fetchAll() as $r) $fav[(int)$r['pid']] = true;
        $n = max(1, (int)$cfg['fav_reviews']);
        $a = (float)$cfg['fav_rating'];
        foreach ($pdo->query("SELECT product_id AS pid FROM testimonials WHERE status = 'Tampil' AND product_id IS NOT NULL
            GROUP BY product_id HAVING COUNT(*) >= $n AND AVG(rating) >= $a")->fetchAll() as $r) $fav[(int)$r['pid']] = true;
    } catch (Throwable $e) { error_log('Label Favorit: ' . $e->getMessage()); }

    if (labelColumnReady($pdo)) {
        try {
            foreach ($pdo->query("SELECT id FROM products WHERE label_menu = 'sarapan'")->fetchAll() as $r) $breakfast[(int)$r['id']] = true;
        } catch (Throwable $e) { error_log('Label Sarapan: ' . $e->getMessage()); }
    }

    foreach ($breakfast as $id => $_) $map[$id] = 'sarapan';
    foreach ($fav as $id => $_)       $map[$id] = 'favorit';
    foreach ($best as $id => $_)      $map[$id] = 'best_seller';
    return $map;
}

/** Nama label ("Best Seller", ..., "Biasa") untuk tampilan admin. */
function labelNameFor(int $productId, array $map): string
{
    $meta = labelMeta();
    $k = $map[$productId] ?? null;
    return $k && isset($meta[$k]) ? $meta[$k]['text'] : 'Biasa';
}

/**
 * Tumpukan label di sudut kartu: label utama di atas, label promo tepat di bawahnya.
 * Mengembalikan string kosong bila produk "Biasa" dan tidak sedang promo.
 */
function shopLabelStack(array $p, array $map): string
{
    $meta = labelMeta();
    $key = $map[(int)($p['id'] ?? 0)] ?? null;
    $out = '';
    if ($key !== null && isset($meta[$key])) {
        $out .= '<span class="hc-label hc-label-' . e(str_replace('_', '-', $key)) . '" title="' . e($meta[$key]['hint']) . '">'
            . '<i class="bi ' . e($meta[$key]['icon']) . '" aria-hidden="true"></i>' . e($meta[$key]['text']) . '</span>';
    }
    if (shopPromoActive($p) && shopFinalPrice($p) < (float)($p['harga'] ?? 0)) {
        $out .= '<span class="hc-label hc-label-promo" title="Sedang promo"><i class="bi bi-lightning-charge-fill" aria-hidden="true"></i>PROMO -'
            . e(shopPromoPercentText($p)) . '%</span>';
    }
    return $out === '' ? '' : '<div class="hc-label-stack">' . $out . '</div>';
}

/** Id produk Best Seller, urut dari penjualan terbanyak (dihitung dari data nyata). */
function labelBestSellerIds(PDO $pdo): array
{
    labelComputeMap($pdo);
    return array_values($GLOBALS['hcBestOrder'] ?? []);
}
