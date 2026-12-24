<?php
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/variants.php';
require_once __DIR__ . '/parfum.php';
/**
 * Keranjang belanja berbasis session (Djakarta Parfum).
 * Struktur: $_SESSION['cart_<uid|guest>'] = [ lineKey => qty ]  dengan lineKey = "<productId>" (produk tanpa varian)
 * atau "<productId>:<variantId>" (varian SKU). Satu produk dapat muncul pada beberapa baris (mis. 30 ml dan 50 ml).
 * Keranjang tamu (sebelum login) memakai kunci 'guest' dan DIGABUNGKAN ke keranjang akun saat login (cartMergeGuest).
 */

/* ---------------------------------------------------------------------------------------------
 * Penyimpanan keranjang
 *  - Pelanggan LOGIN : tabel carts + cart_items (varian & jumlah tersimpan di database, per akun).
 *  - Tamu (belum login): session ('cart_guest'); digabung ke database saat login (cartMergeGuest).
 * ------------------------------------------------------------------------------------------- */
function cartKey() {
    $uid = $_SESSION['user_id'] ?? 'guest';
    return 'cart_' . $uid;
}
function cartUid(): ?int { return !empty($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null; }
function cartPdo(): ?PDO { return (isset($GLOBALS['pdo']) && $GLOBALS['pdo'] instanceof PDO) ? $GLOBALS['pdo'] : null; }
function cartUseDb(): bool { return cartUid() !== null && cartPdo() !== null && shopHasTable(cartPdo(), 'cart_items'); }

function cartLineKey(int $productId, ?int $variantId = null): string {
    return $variantId ? ($productId . ':' . $variantId) : (string)$productId;
}
function cartParseKey($key): array {
    $p = explode(':', (string)$key, 2);
    return [(int)$p[0], isset($p[1]) ? (int)$p[1] : null];
}

/** Id keranjang milik akun yang login (dibuat bila belum ada). Hanya akun sendiri — tidak pernah dari input browser. */
function cartDbId(): int {
    $pdo = cartPdo(); $uid = cartUid();
    $st = $pdo->prepare('SELECT id FROM carts WHERE user_id = ?'); $st->execute([$uid]);
    $id = (int)$st->fetchColumn();
    if ($id > 0) return $id;
    $pdo->prepare('INSERT IGNORE INTO carts (user_id) VALUES (?)')->execute([$uid]);
    $st->execute([$uid]);
    return (int)$st->fetchColumn();
}

/** [lineKey => qty] */
function cartRaw() {
    if (cartUseDb()) {
        $st = cartPdo()->prepare('SELECT ci.line_key, ci.qty FROM cart_items ci JOIN carts c ON c.id = ci.cart_id WHERE c.user_id = ? ORDER BY ci.id');
        $st->execute([cartUid()]);
        $out = [];
        foreach ($st->fetchAll() as $r) $out[(string)$r['line_key']] = (int)$r['qty'];
        return $out;
    }
    $key = cartKey();
    if (!isset($_SESSION[$key]) || !is_array($_SESSION[$key])) $_SESSION[$key] = [];
    return $_SESSION[$key];
}
function cartSaveRaw($cart) { $_SESSION[cartKey()] = $cart; }   // hanya keranjang tamu

/** Pilihan tambahan (mis. Kemasan Hadiah) untuk satu baris. */
function cartOptionsFor(string $k): array {
    if (cartUseDb()) {
        $st = cartPdo()->prepare('SELECT ci.options_json FROM cart_items ci JOIN carts c ON c.id = ci.cart_id WHERE c.user_id = ? AND ci.line_key = ?');
        $st->execute([cartUid(), $k]);
        $j = $st->fetchColumn();
        $a = $j ? json_decode((string)$j, true) : [];
        return is_array($a) ? $a : [];
    }
    return $_SESSION[cartKey() . '_variants'][$k] ?? [];
}

/** Tambah baris. $variants = pilihan lama product_options (mis. Kemasan Hadiah) bila produk memakainya. */
function cartAdd($productId, $qty = 1, $variants = null, ?int $variantId = null) {
    $k = cartLineKey((int)$productId, $variantId);
    $qty = max(1, (int)$qty);
    if (cartUseDb()) {
        $pdo = cartPdo(); $cid = cartDbId();
        $pdo->prepare('INSERT INTO cart_items (cart_id, line_key, product_id, variant_id, qty, options_json) VALUES (?,?,?,?,?,?)
                       ON DUPLICATE KEY UPDATE qty = qty + VALUES(qty), options_json = COALESCE(VALUES(options_json), options_json)')
            ->execute([$cid, $k, (int)$productId, $variantId, $qty, $variants !== null ? json_encode($variants, JSON_UNESCAPED_UNICODE) : null]);
        $pdo->prepare('UPDATE carts SET updated_at = NOW() WHERE id = ?')->execute([$cid]);
        return;
    }
    $cart = cartRaw();
    $cart[$k] = ($cart[$k] ?? 0) + $qty;
    cartSaveRaw($cart);
    if ($variants !== null) $_SESSION[cartKey() . '_variants'][$k] = $variants;
}

function cartSetQty($lineKey, $qty) {
    $k = (string)$lineKey; $qty = (int)$qty;
    if (cartUseDb()) {
        $pdo = cartPdo(); $cid = cartDbId();
        if ($qty <= 0) $pdo->prepare('DELETE FROM cart_items WHERE cart_id = ? AND line_key = ?')->execute([$cid, $k]);
        else $pdo->prepare('UPDATE cart_items SET qty = ? WHERE cart_id = ? AND line_key = ?')->execute([$qty, $cid, $k]);
        return;
    }
    $cart = cartRaw();
    if ($qty <= 0) { unset($cart[$k], $_SESSION[cartKey() . '_variants'][$k]); }
    else $cart[$k] = $qty;
    cartSaveRaw($cart);
}

function cartRemove($lineKey) { cartSetQty($lineKey, 0); }

function cartClear() {
    if (cartUseDb()) { cartPdo()->prepare('DELETE FROM cart_items WHERE cart_id = ?')->execute([cartDbId()]); return; }
    cartSaveRaw([]);
    unset($_SESSION[cartKey() . '_variants']);
}

function cartCount() { return array_sum(cartRaw()); }

/** Gabungkan keranjang tamu ke keranjang akun sesudah login (dipanggil setelah $_SESSION['user_id'] diisi). */
function cartMergeGuest(): void {
    if (empty($_SESSION['user_id']) || empty($_SESSION['cart_guest']) || !is_array($_SESSION['cart_guest'])) return;
    foreach ($_SESSION['cart_guest'] as $k => $q) {
        [$pid, $vid] = cartParseKey($k);
        if ($pid <= 0) continue;
        try { cartAdd($pid, max(1, (int)$q), $_SESSION['cart_guest_variants'][$k] ?? null, $vid); } catch (Throwable $e) { error_log('cartMergeGuest: ' . $e->getMessage()); }
    }
    if (cartPdo()) cartApplyQuantities(cartPdo(), array_map(fn($q) => $q, cartRaw()));   // batasi ke stok
    unset($_SESSION['cart_guest'], $_SESSION['cart_guest_variants']);
}

/**
 * Ganti varian satu baris keranjang. Varian baru harus milik produk yang SAMA, aktif, dan stoknya cukup (dicek di server).
 * Bila baris varian baru sudah ada, jumlah digabung (maks. stok). Mengembalikan kunci baris baru.
 */
function cartChangeVariant(PDO $pdo, string $oldKey, int $newVariantId, ?int $newQty = null): string {
    $raw = cartRaw();
    if (!isset($raw[$oldKey])) throw new InvalidArgumentException('Item tidak ada di keranjang.');
    [$pid, $oldVid] = cartParseKey($oldKey);
    $qty = $newQty !== null ? max(1, $newQty) : (int)$raw[$oldKey];
    $newKey = cartLineKey($pid, $newVariantId);
    $merged = $qty + ($newKey !== $oldKey ? (int)($raw[$newKey] ?? 0) : 0);
    dpResolveVariant($pdo, $pid, $newVariantId, $merged);          // melempar bila varian tidak valid / stok kurang
    if ($newKey === $oldKey) { cartSetQty($oldKey, $qty); return $oldKey; }
    $opts = cartOptionsFor($oldKey);
    cartRemove($oldKey);
    cartAdd($pid, $qty, $opts ?: null, $newVariantId);
    return $newKey;
}

/** Batas jumlah baris terhadap stok DB, lalu simpan (jumlah <= 0 menghapus baris). */
function cartApplyQuantities(PDO $pdo, array $quantities): void
{
    $cart = cartRaw();
    foreach ($quantities as $k => $qty) {
        $k = (string)$k;
        if (!isset($cart[$k])) continue;
        $qty = (int)$qty;
        if ($qty <= 0) { cartSetQty($k, 0); continue; }
        [$pid, $vid] = cartParseKey($k);
        if ($vid) {
            $s = $pdo->prepare('SELECT v.*, IF(v.is_active=1 AND p.is_active=1 AND p.tersedia=1 AND p.deleted_at IS NULL,1,0) AS ok FROM product_variants v JOIN products p ON p.id=v.product_id WHERE v.id=? AND v.product_id=?');
            $s->execute([$vid, $pid]);
            $v = $s->fetch();
            $max = ($v && (int)$v['ok'] === 1) ? dpSellableUnits($v) : 0;
        } else {
            $s = $pdo->prepare('SELECT IF(is_active = 1 AND tersedia = 1 AND deleted_at IS NULL, stok, 0) FROM products WHERE id = ?');
            $s->execute([$pid]);
            $max = (int)($s->fetchColumn() ?: 0);
        }
        cartSetQty($k, $max > 0 ? min($qty, $max) : $qty);
    }
}

/**
 * Susun satu item dari kunci baris ("pid" / "pid:vid") dengan harga & stok TERBARU dari DB. null bila tidak valid/habis.
 * Kunci hasil: key, id (produk), variant_id, sku, nama (produk + label varian), nama_dasar, brand, varian (label),
 * format, harga, harga_asli, gambar, stok (unit jual maks), qty, subtotal, volume_ml, stock_unit.
 */
function cartBuildItem(PDO $pdo, string $k, int $qty, array $selected = []): ?array
{
    [$pid, $vid] = cartParseKey($k);
    $st = $pdo->prepare("SELECT p.*, IF(p.is_active = 1 AND p.tersedia = 1 AND p.deleted_at IS NULL, 1, 0) AS aktif, b.nama AS brand_nama
                         FROM products p LEFT JOIN brands b ON b.id = p.brand_id WHERE p.id = ?");
    $st->execute([$pid]);
    $p = $st->fetch();
    if (!$p || (int)$p['aktif'] !== 1) return null;
    $sku = null; $label = ''; $vol = null; $unit = 'pcs'; $vrow = [];
    if ($vid) {
        $vs = $pdo->prepare('SELECT * FROM product_variants WHERE id = ? AND product_id = ? AND is_active = 1');
        $vs->execute([$vid, $pid]);
        $v = $vs->fetch();
        if (!$v) return null;
        $vrow = $v;
        $stokMax = dpSellableUnits($v);
        $harga = dpVariantPrice($p, $v);
        $hargaAsli = (float)$v['harga'];
        $sku = $v['sku']; $label = dpVariantLabel($v); $vol = $v['volume_ml'] !== null ? (int)$v['volume_ml'] : null; $unit = $v['stock_unit'];
    } else {
        if (dpReady($pdo) && count(dpVariants($pdo, $pid)) > 0) return null; // produk bervarian wajib dibeli per varian
        $stokMax = (int)$p['stok'];
        $harga = shopFinalPrice($p);
        $hargaAsli = (float)$p['harga'];
    }
    $qty = min($qty, max(0, $stokMax));
    if ($qty <= 0) return null;
    try { $opt = variantResolve($pdo, $pid, $selected); }
    catch (InvalidArgumentException $e) { return null; } // pilihan lama dinonaktifkan admin: jangan checkout diam-diam
    $harga += $opt['delta'];
    $extra = $opt['label'];
    return [
        'key' => $k, 'id' => $pid, 'variant_id' => $vid, 'sku' => $sku,
        'nama' => $p['nama'] . ($label !== '' ? ' — ' . $label : '') . ($extra !== '' ? ' (' . $extra . ')' : ''),
        'nama_dasar' => $p['nama'], 'brand' => (string)($p['brand_nama'] ?? ''),
        'varian' => trim($label . ($extra !== '' ? ' · ' . $extra : ''), ' ·'), 'variants' => $opt['selected'],
        'format' => $p['format_jual'] ?? 'botol',
        'harga' => $harga, 'harga_asli' => $hargaAsli,
        'promo_persen' => shopPromoActive($p) && $harga < $hargaAsli ? shopPromoPercentText($p) : '',
        'gambar' => $p['gambar'], 'stok' => $stokMax, 'qty' => $qty, 'subtotal' => $qty * $harga,
        'volume_ml' => $vol, 'stock_unit' => $unit,
        'konsentrasi' => $vrow['concentration'] ?? null, 'pelarut' => $vrow['solvent_type'] ?? null, 'racikan' => $vrow['concentration_tier'] ?? null,
    ];
}

function cartGetItems(PDO $pdo, $onlyKeys = null) {
    $cart = cartRaw();
    if (empty($cart)) return [];
    $keys = array_map('strval', array_keys($cart));
    if ($onlyKeys !== null) $keys = array_values(array_intersect($keys, array_map('strval', (array)$onlyKeys)));
    $items = [];
    foreach ($keys as $k) {
        $it = cartBuildItem($pdo, $k, (int)$cart[$k], cartOptionsFor((string)$k));
        if ($it) $items[] = $it;
    }
    return $items;
}

function cartTotal(array $items) {
    $total = 0;
    foreach ($items as $it) $total += $it['subtotal'];
    return $total;
}
