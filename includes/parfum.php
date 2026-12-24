<?php
/**
 * Domain Djakarta Parfum: format jual, varian/SKU, harga, stok (pcs & ml), galeri, taksonomi.
 * Harga & stok SELALU dihitung/diverifikasi di server dari tabel product_variants; input browser tidak dipercaya.
 */
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/schema_helpers.php';

const DP_FORMATS = ['refill' => 'Parfum Refill', 'botol' => 'Parfum Botol / Kemasan'];
const DP_AUDIENCES = ['pria' => 'Pria', 'wanita' => 'Wanita', 'unisex' => 'Unisex', 'kids' => 'Kids'];
const DP_CONCENTRATIONS = ['EDC', 'EDT', 'EDP', 'Extrait de Parfum', 'Body Mist', 'Perfume Oil/Attar'];
const DP_SOLVENTS = ['alcohol' => 'Alcohol', 'non_alcohol' => 'Non-Alcohol'];
const DP_MAIN_CATEGORIES = ['Parfum Pria', 'Parfum Wanita', 'Parfum Unisex', 'Body Mist', 'Travel Size', 'Gift Set'];

function dpSlug(string $s): string
{
    $s = strtolower(trim($s));
    $s = preg_replace('/[^a-z0-9]+/', '-', $s) ?? '';
    return trim($s, '-');
}

function dpReady(PDO $pdo): bool
{
    return shopHasTable($pdo, 'product_variants') && shopColumnExists($pdo, 'products', 'brand_id');
}

/* ------------------------------ Taksonomi ------------------------------ */
function dpBrands(PDO $pdo, bool $onlyActive = true): array
{
    if (!shopHasTable($pdo, 'brands')) return [];
    $sql = 'SELECT b.*, (SELECT COUNT(*) FROM products p WHERE p.brand_id = b.id AND p.is_active = 1 AND p.deleted_at IS NULL) AS jml
            FROM brands b' . ($onlyActive ? ' WHERE b.is_active = 1' : '') . ' ORDER BY b.urutan, b.nama';
    return $pdo->query($sql)->fetchAll();
}
function dpScentFamilies(PDO $pdo, bool $onlyActive = true): array
{
    if (!shopHasTable($pdo, 'scent_families')) return [];
    return $pdo->query('SELECT * FROM scent_families' . ($onlyActive ? ' WHERE is_active = 1' : '') . ' ORDER BY urutan, nama')->fetchAll();
}
function dpCollections(PDO $pdo, bool $onlyActive = true): array
{
    if (!shopHasTable($pdo, 'collections')) return [];
    return $pdo->query('SELECT * FROM collections' . ($onlyActive ? ' WHERE is_active = 1' : '') . ' ORDER BY urutan, nama')->fetchAll();
}
function dpCategories(PDO $pdo): array
{
    return $pdo->query('SELECT * FROM categories WHERE is_active = 1 ORDER BY urutan, id')->fetchAll();
}

/* ------------------------------ Gambar ------------------------------ */
/** Nama berkas aman (hanya huruf/angka/_.-) atau null. */
function dpSafeFile(?string $f): ?string
{
    $f = (string)$f;
    return ($f !== '' && preg_match('/^[A-Za-z0-9_.\-]+$/', $f)) ? $f : null;
}
function dpImageUrl(?string $file, string $base = ''): string
{
    $f = dpSafeFile($file);
    if ($f !== null && is_file(__DIR__ . '/../uploads/products/' . $f)) return $base . 'uploads/products/' . $f;
    return $base . 'assets/img/placeholder-parfum.svg';
}
/** Galeri produk (foto utama pertama). */
function dpProductImages(PDO $pdo, array $p): array
{
    $out = [];
    if (!empty($p['gambar'])) $out[] = ['file' => $p['gambar'], 'alt' => $p['nama']];
    if (shopHasTable($pdo, 'product_images')) {
        $s = $pdo->prepare('SELECT image_path, alt_text FROM product_images WHERE product_id = ? ORDER BY urutan, id');
        $s->execute([(int)$p['id']]);
        foreach ($s as $r) if (!in_array($r['image_path'], array_column($out, 'file'), true)) $out[] = ['file' => $r['image_path'], 'alt' => $r['alt_text'] ?: $p['nama']];
    }
    return $out;
}

/* ------------------------------ Varian ------------------------------ */
function dpVariants(PDO $pdo, int $productId, bool $onlyActive = true): array
{
    if (!shopHasTable($pdo, 'product_variants')) return [];
    $s = $pdo->prepare('SELECT * FROM product_variants WHERE product_id = ?' . ($onlyActive ? ' AND is_active = 1' : '') . ' ORDER BY urutan, volume_ml, concentration, solvent_type, id');
    $s->execute([$productId]);
    return $s->fetchAll();
}

/** Satuan jual yang masih bisa dibeli dari stok varian (ml dibagi volume per unit). */
function dpSellableUnits(array $v): int
{
    $stok = max(0, (int)$v['stok']);
    if (($v['stock_unit'] ?? 'pcs') === 'ml') {
        $vol = max(1, (int)($v['volume_ml'] ?? 0));
        return intdiv($stok, $vol);
    }
    return $stok;
}
/** Jumlah stok (dalam satuan stok varian) yang terpakai bila membeli $qty unit. */
function dpStockCost(array $v, int $qty): int
{
    return (($v['stock_unit'] ?? 'pcs') === 'ml') ? max(1, (int)$v['volume_ml']) * $qty : $qty;
}

/** Harga akhir varian: harga varian dikenai persen promo produk bila promo aktif. */
function dpVariantPrice(array $product, array $variant): float
{
    $base = (float)$variant['harga'];
    if (function_exists('shopPromoActive') && shopPromoActive($product)) {
        $pct = min(100.0, max(0.0, (float)($product['promo_persen'] ?? 0)));
        if ($pct > 0) return round($base * (100 - $pct) / 100, 2);
    }
    return $base;
}

/** Label ringkas varian untuk tampilan/snapshot, mis. "50 ml · Alcohol · Strong/Premium". */
function dpVariantLabel(array $v): string
{
    $parts = [];
    if (!empty($v['volume_ml'])) $parts[] = (int)$v['volume_ml'] . ' ml';
    if (!empty($v['concentration'])) $parts[] = $v['concentration'];
    if (!empty($v['solvent_type']) && isset(DP_SOLVENTS[$v['solvent_type']])) $parts[] = DP_SOLVENTS[$v['solvent_type']];
    if (!empty($v['concentration_tier'])) $parts[] = $v['concentration_tier'];
    if (!$parts && !empty($v['label'])) $parts[] = $v['label'];
    return implode(' · ', $parts);
}

/**
 * Susun kelompok pilihan untuk UI dari varian AKTIF produk. Kelompok hanya ada bila ≥1 varian memakainya;
 * kelompok dengan satu nilai saja dikembalikan sebagai 'fixed' (informasi, bukan pilihan) — sehingga
 * Alcohol/Non-Alcohol tidak pernah muncul global, melainkan hanya sesuai konfigurasi varian produk tersebut.
 * @return array<string,array{label:string,values:array<string,string>,fixed:bool}>
 */
function dpVariantGroups(array $variants): array
{
    $defs = ['volume_ml' => 'Ukuran', 'concentration' => 'Jenis Parfum', 'solvent_type' => 'Jenis Pelarut', 'concentration_tier' => 'Tingkat Racikan'];
    $groups = [];
    foreach ($defs as $field => $label) {
        $vals = [];
        foreach ($variants as $v) {
            $raw = $v[$field] ?? null;
            if ($raw === null || $raw === '') continue;
            $key = (string)$raw;
            $vals[$key] = $field === 'volume_ml' ? $key . ' ml' : ($field === 'solvent_type' ? (DP_SOLVENTS[$key] ?? $key) : $key);
        }
        if (!$vals) continue;
        if ($field === 'volume_ml') uksort($vals, fn($a, $b) => (int)$a <=> (int)$b);
        if ($field === 'concentration') { $rank = ['EDC' => 1, 'EDT' => 2, 'EDP' => 3, 'Attar' => 4]; uksort($vals, fn($a, $b) => ($rank[$a] ?? 9) <=> ($rank[$b] ?? 9)); }
        $groups[$field] = ['label' => $label, 'values' => $vals, 'fixed' => count($vals) === 1];
    }
    // Jenis parfum (EDP/EDT/EDC/Attar) sudah menentukan pelarutnya -> pilihan pelarut disembunyikan agar tidak redundan
    // dan tidak membuka kombinasi yang tidak ada. Hanya bila tiap jenis parfum memang punya tepat satu pelarut.
    if (isset($groups['concentration'], $groups['solvent_type'])) {
        $map = [];
        foreach ($variants as $v) $map[(string)($v['concentration'] ?? '')][(string)($v['solvent_type'] ?? '')] = true;
        $unique = true; foreach ($map as $solv) if (count($solv) > 1) $unique = false;
        if ($unique) unset($groups['solvent_type']);
    }
    return $groups;
}

/** Ambil & validasi satu varian untuk dibeli. Melempar InvalidArgumentException bila tidak valid. */
function dpResolveVariant(PDO $pdo, int $productId, int $variantId, int $qty = 1, bool $lock = false): array
{
    $s = $pdo->prepare('SELECT v.*, p.nama AS p_nama, p.is_active AS p_active, p.tersedia AS p_tersedia, p.deleted_at AS p_deleted
                        FROM product_variants v JOIN products p ON p.id = v.product_id WHERE v.id = ? AND v.product_id = ?' . ($lock ? ' FOR UPDATE' : ''));
    $s->execute([$variantId, $productId]);
    $v = $s->fetch();
    if (!$v || (int)$v['is_active'] !== 1 || (int)$v['p_active'] !== 1 || (int)$v['p_tersedia'] !== 1 || $v['p_deleted'] !== null) {
        throw new InvalidArgumentException('Varian produk tidak tersedia.');
    }
    if ($qty > dpSellableUnits($v)) throw new InvalidArgumentException('Stok varian "' . dpVariantLabel($v) . '" tidak mencukupi.');
    return $v;
}

/** Sinkronkan products.harga (harga mulai) dan products.stok (total unit jual) dari varian aktif. */
function dpSyncProduct(PDO $pdo, int $productId): void
{
    if (!shopHasTable($pdo, 'product_variants')) return;
    $vs = dpVariants($pdo, $productId, true);
    if (!$vs) return; // produk tanpa varian: harga/stok produk dipakai apa adanya
    $min = null; $units = 0;
    foreach ($vs as $v) {
        $price = (float)$v['harga'];
        if ($min === null || $price < $min) $min = $price;
        $units += dpSellableUnits($v);
    }
    $pdo->prepare('UPDATE products SET harga = ?, stok = ? WHERE id = ?')->execute([$min ?? 0, $units, $productId]);
}

/**
 * Ubah stok varian secara atomik (kunci baris) & catat mutasi. $delta dalam SATUAN STOK varian (ml atau pcs).
 * Dijalankan di dalam transaksi pemanggil bila ada.
 * @return array{0:int,1:int} [sebelum, sesudah]
 */
function dpVariantStockMove(PDO $pdo, int $variantId, int $delta, string $tipe, ?string $refType = null, ?int $refId = null, string $note = '', ?int $adminId = null): array
{
    $own = !$pdo->inTransaction();
    if ($own) $pdo->beginTransaction();
    try {
        $s = $pdo->prepare('SELECT product_id, stok, stock_unit FROM product_variants WHERE id = ? FOR UPDATE');
        $s->execute([$variantId]);
        $row = $s->fetch();
        if (!$row) throw new RuntimeException('Varian tidak ditemukan.');
        $before = (int)$row['stok']; $after = $before + $delta;
        if ($after < 0) throw new RuntimeException('Stok varian tidak mencukupi (tersisa ' . $before . ' ' . $row['stock_unit'] . ').');
        $pdo->prepare('UPDATE product_variants SET stok = ? WHERE id = ?')->execute([$after, $variantId]);
        $pdo->prepare('INSERT INTO stock_movements (product_id, variant_id, satuan, tipe, qty, stok_sebelum, stok_sesudah, ref_type, ref_id, keterangan, admin_id) VALUES (?,?,?,?,?,?,?,?,?,?,?)')
            ->execute([(int)$row['product_id'], $variantId, $row['stock_unit'], $tipe, $delta, $before, $after, $refType, $refId, mb_substr($note, 0, 255),
                $adminId ?? (isset($_SESSION['admin_id']) ? (int)$_SESSION['admin_id'] : null)]);
        dpSyncProduct($pdo, (int)$row['product_id']);
        if ($own) $pdo->commit();
        return [$before, $after];
    } catch (Throwable $e) {
        if ($own && $pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

/* ------------------------------ Katalog ------------------------------ */
/** Rentang harga tampilan produk (min–maks varian aktif; produk tanpa varian: harga produk). */
function dpPriceRange(PDO $pdo, array $p): array
{
    $vs = dpVariants($pdo, (int)$p['id']);
    if (!$vs) { $f = shopFinalPrice($p); return [$f, $f]; }
    $prices = array_map(fn($v) => dpVariantPrice($p, $v), $vs);
    return [min($prices), max($prices)];
}
function dpPriceText(float $min, float $max): string
{
    return $min === $max ? formatRupiah($min) : formatRupiah($min) . ' – ' . formatRupiah($max);
}

/**
 * Pengaturan toko dari app_settings (diisi admin di Admin > Tampilan). Kosong = belum dikonfigurasi (tidak ada data karangan).
 * Memakai siteContact() yang sudah ada: wa, phone, address, maps, instagram, tiktok.
 */
require_once __DIR__ . '/site_settings.php';
function dpStore(PDO $pdo): array
{
    $c = siteContact($pdo);
    return $c + [
        'nama' => siteGet($pdo, 'store_name', 'Djakarta Parfum'),
        'jam'  => siteGet($pdo, 'store_hours_text', 'Setiap hari, 10.00 – 22.00 WIB'),
        'area' => siteGet($pdo, 'delivery_area_text', ''),
    ];
}

/* ------------------------------ Statistik taksonomi & demo ------------------------------ */
const DP_ACTIVE_SQL = 'p.is_active = 1 AND p.tersedia = 1 AND p.deleted_at IS NULL';

/** Kategori aktif + jumlah produk aktif (produk dengan audience yang sama ikut terhitung pada kategori gender). */
function dpCategoriesWithCount(PDO $pdo): array
{
    $rows = $pdo->query("SELECT c.*, (SELECT COUNT(*) FROM products p WHERE " . DP_ACTIVE_SQL . " AND p.category_id = c.id) AS jml FROM categories c WHERE c.is_active = 1 ORDER BY c.urutan, c.id")->fetchAll();
    return $rows;
}
function dpScentsWithCount(PDO $pdo): array
{
    return $pdo->query("SELECT s.*, (SELECT COUNT(*) FROM product_scents ps JOIN products p ON p.id = ps.product_id WHERE ps.scent_id = s.id AND " . DP_ACTIVE_SQL . ") AS jml FROM scent_families s WHERE s.is_active = 1 ORDER BY s.urutan, s.nama")->fetchAll();
}
function dpBrandsWithCount(PDO $pdo, bool $onlyWithProducts = true): array
{
    $rows = dpBrands($pdo, true);
    return $onlyWithProducts ? array_values(array_filter($rows, fn($b) => (int)$b['jml'] > 0)) : $rows;
}
/** Gambar taksonomi (kategori/aroma/brand) dari file lokal; fallback placeholder. */
function dpTaxImage(?string $file, string $base = ''): string { return dpImageUrl($file, $base); }

/** Apakah data demo boleh tampil di laporan/dasbor (hanya pada env development). */
function dpShowDemoInReports(): bool { return !defined('DP_ENV') || DP_ENV !== 'production'; }
/** Potongan SQL untuk mengecualikan transaksi demo dari laporan produksi: pakai pada alias tabel orders. */
function dpDemoExclude(string $alias = 'o'): string { return dpShowDemoInReports() ? '' : " AND $alias.is_demo = 0"; }
function dpHasDemo(PDO $pdo): bool
{
    try { return (int)$pdo->query('SELECT COUNT(*) FROM products WHERE is_demo = 1')->fetchColumn() > 0; } catch (Throwable $e) { return false; }
}

/** Testimoni/ulasan yang tampil (dinamis). $productId = null -> semua. */
function dpTestimonials(PDO $pdo, int $limit = 6, ?int $productId = null): array
{
    $sql = "SELECT t.*, p.nama AS produk_nama, p.id AS produk_id FROM testimonials t LEFT JOIN products p ON p.id = t.product_id WHERE t.status = 'Tampil'";
    $par = [];
    if ($productId) { $sql .= ' AND t.product_id = ?'; $par[] = $productId; }
    $sql .= ' ORDER BY t.created_at DESC, t.id DESC LIMIT ' . (int)$limit;
    $s = $pdo->prepare($sql); $s->execute($par);
    return $s->fetchAll();
}
function dpDateId(string $dt): string
{
    $t = strtotime($dt); if (!$t) return '';
    $m = ['', 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    return date('j', $t) . ' ' . $m[(int)date('n', $t)] . ' ' . date('Y', $t);
}


/**
 * Data pemilih varian (modal "Pilih Varian") — dihitung server dari tabel product_variants.
 * Hanya varian AKTIF dari produk aktif; harga memakai promo produk; stok dalam unit jual.
 */
function dpPickerData(PDO $pdo, int $productId): ?array
{
    $st = $pdo->prepare(dpProductSelect($pdo) . ' WHERE p.id = ? AND p.is_active = 1 AND p.tersedia = 1 AND p.deleted_at IS NULL');
    $st->execute([$productId]);
    $p = $st->fetch();
    if (!$p) return null;
    $variants = dpVariants($pdo, $productId);
    $groups = [];
    foreach (dpVariantGroups($variants) as $field => $g) $groups[] = ['field' => $field, 'label' => $g['label'], 'fixed' => $g['fixed'], 'values' => $g['values']];
    $vjs = array_map(function ($v) use ($p) {
        $price = dpVariantPrice($p, $v);
        return ['id' => (int)$v['id'], 'sku' => $v['sku'],
            'volume_ml' => $v['volume_ml'] !== null ? (int)$v['volume_ml'] : null,
            'concentration' => $v['concentration'] ?? null, 'solvent_type' => $v['solvent_type'], 'concentration_tier' => $v['concentration_tier'],
            'price' => $price, 'old' => $price < (float)$v['harga'] ? (float)$v['harga'] : null,
            'units' => dpSellableUnits($v), 'unit' => $v['stock_unit'], 'label' => dpVariantLabel($v)];
    }, $variants);
    return [
        'id' => (int)$p['id'], 'nama' => $p['nama'], 'brand' => (string)($p['brand_nama'] ?? ''),
        'format' => DP_FORMATS[$p['format_jual'] ?? 'botol'] ?? '', 'kategori' => (string)($p['kategori_nama'] ?? ''),
        'gambar' => dpImageUrl($p['gambar'] ?? null), 'demo' => !empty($p['is_demo']),
        'groups' => $groups, 'variants' => $vjs,
        'plain_stock' => $variants ? null : (int)$p['stok'], 'plain_price' => $variants ? null : shopFinalPrice($p),
        'refill' => ($p['format_jual'] ?? '') === 'refill',
    ];
}
