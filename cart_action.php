<?php
require_once 'includes/session.php';
require_once 'includes/db.php';
require_once 'includes/functions.php';
require_once 'includes/cart.php';
require_once 'includes/dp_layout.php';
header('Content-Type: application/json');
// Keranjang boleh dipakai tamu (session); checkout tetap mewajibkan login dan keranjang tamu digabung saat login.
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'message' => 'Metode tidak diizinkan.']);
    exit;
}
if (!hcCsrfCheck((string)($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_POST['csrf'] ?? '')))) {   // CSRF: token dikirim dp.js lewat header
    http_response_code(403);
    echo json_encode(['ok' => false, 'message' => 'Sesi kedaluwarsa. Muat ulang halaman.']);
    exit;
}
$action = (string)($_POST['action'] ?? '');
function cartJson(bool $ok, string $msg = '', array $extra = []): void {
    echo json_encode(['ok' => $ok, 'message' => $msg, 'count' => cartCount()] + $extra);
    exit;
}

/** Ringkasan keranjang terbaru (harga & stok dihitung ulang dari database) untuk memperbarui halaman tanpa reload. */
function cartSummary(PDO $pdo): array {
    $items = cartGetItems($pdo);
    $rows = [];
    foreach ($items as $it) $rows[] = ['key' => $it['key'], 'qty' => (int)$it['qty'], 'stok' => (int)$it['stok'], 'harga' => (float)$it['harga'],
        'subtotal' => (float)$it['subtotal'], 'subtotal_text' => formatRupiah($it['subtotal']), 'harga_text' => formatRupiah($it['harga'])];
    return ['items' => $rows, 'total' => (float)cartTotal($items), 'total_text' => formatRupiah(cartTotal($items)),
            'units' => (int)array_sum(array_column($items, 'qty')), 'lines' => count($items), 'gone' => count(cartRaw()) - count($items)];
}

if ($action === 'count') cartJson(true);

// Data modal "Pilih Varian": varian aktif, harga & stok langsung dari database.
if ($action === 'picker') {
    $pid = (int)($_POST['product_id'] ?? 0);
    $d = $pid > 0 ? dpPickerData($pdo, $pid) : null;
    if (!$d) cartJson(false, 'Produk tidak ditemukan atau tidak tersedia.');
    cartJson(true, '', ['product' => $d]);
}

// Ubah varian satu baris keranjang (produk sama; varian baru divalidasi server).
if ($action === 'change_variant') {
    try {
        cartChangeVariant($pdo, (string)($_POST['key'] ?? ''), (int)($_POST['variant_id'] ?? 0), isset($_POST['qty']) ? (int)$_POST['qty'] : null);
    } catch (InvalidArgumentException $e) { cartJson(false, $e->getMessage()); }
    cartJson(true, 'Varian diperbarui.', ['cart' => cartSummary($pdo)]);
}

if ($action === 'clear') { cartClear(); cartJson(true); }

if ($action === 'reorder') {
    if (!isset($_SESSION['user_id'])) { http_response_code(401); cartJson(false, 'Silakan login terlebih dahulu.'); }
    // "Beli Lagi": hanya pesanan milik user; hanya varian/produk yang masih aktif dan cukup stok.
    $st = $pdo->prepare('SELECT oi.id_produk, oi.id_variant, oi.qty FROM order_items oi JOIN orders o ON o.id_order = oi.id_order WHERE o.id_order = ? AND o.id_user = ?');
    $st->execute([(int)($_POST['order_id'] ?? 0), (int)$_SESSION['user_id']]);
    $added = 0; $skipped = 0;
    foreach ($st->fetchAll() as $r) {
        try {
            if ($r['id_variant']) { dpResolveVariant($pdo, (int)$r['id_produk'], (int)$r['id_variant'], (int)$r['qty']); cartAdd((int)$r['id_produk'], (int)$r['qty'], null, (int)$r['id_variant']); }
            else {
                $s = $pdo->prepare('SELECT IF(is_active = 1 AND tersedia = 1 AND deleted_at IS NULL, stok, 0) FROM products WHERE id = ?'); $s->execute([(int)$r['id_produk']]);
                $stok = (int)$s->fetchColumn();
                if ($stok < 1) throw new InvalidArgumentException('habis');
                cartAdd((int)$r['id_produk'], min((int)$r['qty'], $stok));
            }
            $added++;
        } catch (InvalidArgumentException $e) { $skipped++; }
    }
    cartJson($added > 0, $added > 0 ? '' : 'Produk pada pesanan ini sedang habis atau sudah tidak tersedia.', ['added' => $added, 'skipped' => $skipped]);
}

$productId = (int)($_POST['product_id'] ?? 0);
$variantId = (int)($_POST['variant_id'] ?? 0) ?: null;
$qty       = (int)($_POST['qty'] ?? 1);
$lineKey   = (string)($_POST['key'] ?? '');

if ($action === 'remove') { if ($lineKey === '' && $productId) $lineKey = cartLineKey($productId, $variantId); cartRemove($lineKey); cartJson(true, 'Produk dihapus dari keranjang.', ['cart' => cartSummary($pdo)]); }
if ($action === 'update') {
    if ($lineKey === '' && $productId) $lineKey = cartLineKey($productId, $variantId);
    if (!isset(cartRaw()[$lineKey])) cartJson(false, 'Item tidak ada di keranjang.');
    cartApplyQuantities($pdo, [$lineKey => $qty]);
    $sum = cartSummary($pdo);
    $now = 0; foreach ($sum['items'] as $r) if ($r['key'] === $lineKey) $now = $r['qty'];
    cartJson(true, ($qty > $now && $now > 0) ? 'Jumlah dibatasi sesuai stok tersedia.' : '', ['cart' => $sum]);
}
if ($action !== 'add') cartJson(false, 'Aksi tidak dikenal.');

if ($productId <= 0) cartJson(false, 'Produk tidak valid.');
$qty = max(1, min($qty, 99));
$p = $pdo->prepare('SELECT id, is_active, tersedia, deleted_at, stok FROM products WHERE id = ?');
$p->execute([$productId]);
$prod = $p->fetch();
if (!$prod || (int)$prod['is_active'] !== 1 || (int)$prod['tersedia'] !== 1 || $prod['deleted_at'] !== null) cartJson(false, 'Produk tidak ditemukan atau tidak tersedia.');

$hasVariants = dpReady($pdo) && count(dpVariants($pdo, $productId)) > 0;
$opts = [];
foreach ((array)($_POST['opt'] ?? []) as $g => $v) if (is_string($g)) $opts[$g] = $v;
if (isset($_POST['catatan'])) $opts['Catatan'] = $_POST['catatan'];

try {
    if ($hasVariants) {
        if (!$variantId) throw new InvalidArgumentException('Pilih ukuran/varian produk terlebih dahulu.');
        $already = (int)(cartRaw()[cartLineKey($productId, $variantId)] ?? 0);
        dpResolveVariant($pdo, $productId, $variantId, $already + $qty); // varian aktif, stok cukup (server)
    } else {
        if ($variantId) throw new InvalidArgumentException('Varian tidak valid untuk produk ini.');
        $already = (int)(cartRaw()[cartLineKey($productId)] ?? 0);
        if ((int)$prod['stok'] < $already + $qty) throw new InvalidArgumentException('Stok produk tidak mencukupi.');
    }
    $resolved = variantResolve($pdo, $productId, $opts); // pilihan tambahan (Gift Set) divalidasi & dihitung server
} catch (InvalidArgumentException $e) {
    cartJson(false, $e->getMessage());
}
cartAdd($productId, $qty, $resolved['selected'], $variantId);
cartJson(true, 'Ditambahkan ke keranjang.');
