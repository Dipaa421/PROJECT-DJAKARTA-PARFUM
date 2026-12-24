<?php
/**
 * Pilihan tambahan produk (tabel product_options; varian utama ada di product_variants). Hanya muncul bila dikonfigurasi admin per produk.
 * Migrasi 20261021_product_variants.sql wajib dijalankan; tanpa itu tidak ada varian yang ditawarkan
 * (aplikasi tetap berjalan, dan admin diberi petunjuk saat menyimpan produk).
 *
 * Kelompok pilihan dan aturannya:
 *   multi    = boleh memilih lebih dari satu opsi (checkbox); selain itu satu opsi (radio)
 *   required = pelanggan wajib memilih; selain itu opsional
 *   types    = jenis kategori yang boleh memakainya: giftset (Gift Set), parfum, other
 * Sumber kebenaran aturan kelompok: tabel product_option_groups (per produk, diisi admin; migration 20261024).
 * variantGroupMeta() hanya DEFAULT bagi kelompok yang belum punya baris konfigurasi (produk lama / sebelum migration).
 * Urutan opsi: kolom product_options.sort_order (diatur admin). Bila semua 0 -> urutan lama (harga, lalu ranking wajar).
 * Harga tambahan SELALU dihitung di server dari tabel product_options, tidak pernah dipercaya dari browser.
 */

function variantGroupMeta(): array
{
    // Ukuran, Alcohol/Non-Alcohol, dan Konsentrat dikelola sebagai VARIAN/SKU (tabel product_variants, includes/parfum.php).
    // Kelompok di bawah hanya untuk tambahan bersyarat pada produk tertentu (mis. Gift Set); tidak ada pilihan lain.
    return [
        'Kemasan Hadiah' => ['multi' => false, 'required' => false, 'types' => ['giftset'], 'example' => "Kotak hadiah|15000\nWrapping premium|25000"],
        'Tambahan'       => ['multi' => true,  'required' => false, 'types' => ['giftset'], 'example' => "Kartu ucapan|5000\nShopping bag|8000"],
    ];
}

/** Jenis produk dari nama kategori: giftset | parfum | other (tidak dikenal => semua kelompok diizinkan). */
function variantCategoryType(?string $categoryName): string
{
    $n = strtolower(trim((string)$categoryName));
    if ($n === '') return 'other';
    if (preg_match('/gift|hadiah|bundl|paket/', $n)) return 'giftset';
    if (preg_match('/parfum|perfume|body ?mist|travel|pria|wanita|unisex/', $n)) return 'parfum';
    return 'other';
}

/** Kelompok yang relevan untuk satu jenis kategori. */
function variantAllowedGroups(string $type): array
{
    $out = [];
    foreach (variantGroupMeta() as $g => $m) if ($type === 'other' || in_array($type, $m['types'], true)) $out[] = $g;
    return $out;
}

/** Produk Gift Set boleh membawa catatan khusus, mis. kartu ucapan (maks. 80 karakter). */
function variantProductType(PDO $pdo, int $productId): string
{
    static $cache = [];
    if (isset($cache[$productId])) return $cache[$productId];
    try {
        $s = $pdo->prepare('SELECT c.nama FROM products p LEFT JOIN categories c ON c.id = p.category_id WHERE p.id = ?');
        $s->execute([$productId]);
        return $cache[$productId] = variantCategoryType($s->fetchColumn() ?: '');
    } catch (Throwable $e) {
        error_log('Jenis kategori varian: ' . $e->getMessage());
        return $cache[$productId] = 'other';
    }
}
function variantNoteAllowed(PDO $pdo, int $productId): bool
{
    return variantProductType($pdo, $productId) === 'giftset';
}
function variantCleanNote($v): string
{
    $s = is_scalar($v) ? (string)$v : '';
    $s = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $s) ?? '';
    $s = trim(preg_replace('/\s+/u', ' ', str_replace(['<', '>'], '', strip_tags($s))) ?? '');
    return mb_substr($s, 0, 80);
}

function variantTableReady(PDO $pdo): bool {
    // Aplikasi lama tetap dapat membuka katalog/keranjang sebelum migrasi dipasang.
    // Tidak membuat atau mengubah skema otomatis pada request pelanggan.
    static $ready = null;
    if ($ready !== null) return $ready;
    try {
        $q = $pdo->query("SHOW TABLES LIKE 'product_options'");
        return $ready = (bool)$q->fetchColumn();
    } catch (PDOException $e) {
        error_log('Djakarta Parfum variant table check failed: ' . $e->getCode());
        return $ready = false;
    }
}

/** Konfigurasi tersimpan per produk: [kelompok => ['required'=>bool,'multi'=>bool]]. Kosong bila tabel belum ada. */
function variantGroupConfigs(PDO $pdo, int $id): array {
    static $cache = [];
    if (isset($cache[$id])) return $cache[$id];
    $out = [];
    if (shopHasTable($pdo, 'product_option_groups')) {
        try {
            $hasOrd = shopColumnExists($pdo, 'product_option_groups', 'group_order');
            $s = $pdo->prepare('SELECT option_group, is_required, is_multi' . ($hasOrd ? ', group_order' : '') . ' FROM product_option_groups WHERE product_id=? AND option_group IS NOT NULL');
            $s->execute([$id]);
            foreach ($s as $r) $out[$r['option_group']] = ['required' => (int)$r['is_required'] === 1, 'multi' => (int)$r['is_multi'] === 1, 'order' => $hasOrd ? (int)$r['group_order'] : 0];
        } catch (Throwable $e) { error_log('Konfigurasi varian: ' . $e->getMessage()); }
    }
    return $cache[$id] = $out;
}

/** Aturan efektif satu kelompok pada satu produk: konfigurasi admin > default kategori > satu pilihan wajib (kelompok lama). */
function variantEffectiveMeta(PDO $pdo, int $id, string $group): array {
    $cfg = variantGroupConfigs($pdo, $id);
    if (isset($cfg[$group])) return $cfg[$group];
    $meta = variantGroupMeta();
    return isset($meta[$group]) ? ['multi' => !empty($meta[$group]['multi']), 'required' => !empty($meta[$group]['required']), 'order' => 0] : ['multi' => false, 'required' => true, 'order' => 0];
}

/**
 * Urutan kelompok yang dikirim form -> peringkat 1..n berurutan hanya untuk kelompok yang dipakai.
 * Nilai tidak valid/ganda/kosong tidak merusak: ditata ulang stabil memakai urutan bawaan sebagai pemutus seri.
 * @param string[] $usedGroups  @param array $cfg hasil variantParseGroupConfig  @return array<string,int>
 */
function variantNormalizeGroupOrder(array $usedGroups, array $cfg): array {
    $meta = array_flip(array_keys(variantGroupMeta()));
    $used = array_values(array_unique($usedGroups));
    usort($used, function ($a, $b) use ($cfg, $meta) {
        $oa = (int)($cfg[$a]['order'] ?? 0) ?: PHP_INT_MAX; $ob = (int)($cfg[$b]['order'] ?? 0) ?: PHP_INT_MAX;
        return [$oa, $meta[$a] ?? 99, $a] <=> [$ob, $meta[$b] ?? 99, $b];
    });
    $out = []; $n = 0;
    foreach ($used as $g) $out[$g] = ++$n;
    return $out;
}

/** Baca flag wajib/banyak-pilihan dari form admin: $post['vgcfg'][Kelompok][required|multi]. Tanpa input -> default kategori. */
function variantParseGroupConfig(array $post): array {
    $out = [];
    $in = isset($post['vgcfg']) && is_array($post['vgcfg']) ? $post['vgcfg'] : [];
    foreach (variantGroupMeta() as $g => $m) {
        $c = isset($in[$g]) && is_array($in[$g]) ? $in[$g] : null;
        $out[$g] = $c === null
            ? ['required' => !empty($m['required']), 'multi' => !empty($m['multi']), 'order' => 0]
            : ['required' => ($c['required'] ?? '0') === '1', 'multi' => ($c['multi'] ?? '0') === '1', 'order' => max(0, min(99, (int)($c['order'] ?? 0)))];
    }
    return $out;
}

/** [kelompok => [baris opsi...]] terurut: kelompok sesuai urutan meta, opsi menurut harga lalu urutan wajar (Regular, Large, Hot, Iced...). */
function variantHasSortColumn(PDO $pdo): bool { return shopColumnExists($pdo, 'product_options', 'sort_order'); }

function variantGroups(PDO $pdo, int $id): array {
    if (!variantTableReady($pdo)) return [];
    $hasSort = variantHasSortColumn($pdo);
    $s = $pdo->prepare('SELECT option_group, option_value, price_delta' . ($hasSort ? ', sort_order' : '') . ' FROM product_options WHERE product_id=?');
    $s->execute([$id]);
    $out = [];
    foreach ($s as $r) $out[$r['option_group']][] = $r;
    $rank = [];
    foreach ($out as &$opts) {
        // Urutan tersimpan (admin) menang; opsi dengan sort_order 0/tidak ada jatuh ke urutan lama (harga, ranking, nama).
        usort($opts, function ($a, $b) use ($rank) {
            $sa = (int)($a['sort_order'] ?? 0); $sb = (int)($b['sort_order'] ?? 0);
            $sa = $sa > 0 ? $sa : PHP_INT_MAX; $sb = $sb > 0 ? $sb : PHP_INT_MAX;
            return [$sa, (float)$a['price_delta'], $rank[strtolower($a['option_value'])] ?? 50, $a['option_value']]
               <=> [$sb, (float)$b['price_delta'], $rank[strtolower($b['option_value'])] ?? 50, $b['option_value']];
        });
    }
    unset($opts);
    // Urutan kelompok: urutan tersimpan admin (group_order > 0) menang; sisanya urutan bawaan variantGroupMeta().
    $order = array_flip(array_keys(variantGroupMeta()));
    $cfg = variantGroupConfigs($pdo, $id);
    $ord = fn($g) => (int)($cfg[$g]['order'] ?? 0) > 0 ? (int)$cfg[$g]['order'] : PHP_INT_MAX;
    uksort($out, fn($a, $b) => $ord($a) <=> $ord($b) ?: ($order[$a] ?? 99) <=> ($order[$b] ?? 99) ?: strcmp($a, $b));
    return $out;
}

/**
 * Validasi pilihan pelanggan terhadap konfigurasi admin dan hitung harga tambahan DI SERVER.
 * $chosen: ['Ukuran' => 'Large', 'Tambahan' => ['Extra shot', 'Oat milk'], 'Catatan' => 'tanpa bawang'].
 * @throws InvalidArgumentException bila ada pilihan wajib yang kosong atau tidak valid.
 */
function variantResolve(PDO $pdo, int $id, array $chosen): array {
    $groups = variantGroups($pdo, $id);
    $result = []; $delta = 0.0;

    $note = '';
    if (array_key_exists('Catatan', $chosen)) {
        $note = variantCleanNote($chosen['Catatan']);
        unset($chosen['Catatan']);
        if ($note !== '' && !variantNoteAllowed($pdo, $id)) throw new InvalidArgumentException('Catatan khusus hanya tersedia untuk Gift Set.');
    }

    foreach ($groups as $group => $options) {
        $m = variantEffectiveMeta($pdo, $id, $group); // konfigurasi tersimpan per produk; default kategori bila belum ada
        $raw = $chosen[$group] ?? [];
        $vals = is_array($raw) ? array_values($raw) : [$raw];
        $vals = array_values(array_filter($vals, fn($x) => !(is_string($x) && trim($x) === '') && $x !== null));
        foreach ($vals as $x) if (!is_scalar($x)) throw new InvalidArgumentException('Pilihan varian tidak valid.');
        if (!$vals) {
            if (!empty($m['required'])) throw new InvalidArgumentException('Pilih varian ' . $group . ' yang tersedia.');
            continue;
        }
        if (empty($m['multi']) && count($vals) > 1) throw new InvalidArgumentException('Pilih satu varian ' . $group . '.');
        $picked = [];
        foreach ($vals as $val) {
            $ok = false;
            foreach ($options as $o) if (hash_equals((string)$o['option_value'], (string)$val)) { $picked[$o['option_value']] = (float)$o['price_delta']; $ok = true; break; }
            if (!$ok) throw new InvalidArgumentException('Pilih varian ' . $group . ' yang tersedia.');
        }
        $ordered = [];
        foreach ($options as $o) if (isset($picked[$o['option_value']])) { $ordered[] = $o['option_value']; $delta += (float)$o['price_delta']; }
        $result[$group] = !empty($m['multi']) ? $ordered : $ordered[0];
    }
    if (array_diff(array_keys($chosen), array_keys($groups))) throw new InvalidArgumentException('Pilihan varian tidak valid.');

    $parts = [];
    foreach ($result as $g => $v) $parts[] = $g . ': ' . (is_array($v) ? implode(' + ', $v) : $v);
    if ($note !== '') { $result['Catatan'] = $note; $parts[] = 'Catatan: ' . $note; }
    return ['selected' => $result, 'delta' => $delta, 'label' => implode(', ', $parts)];
}

/** Id produk yang memiliki minimal satu pilihan varian (untuk tombol kartu katalog). */
function variantProductsWithOptions(PDO $pdo): array
{
    if (!variantTableReady($pdo)) return [];
    try { return array_map('intval', $pdo->query('SELECT DISTINCT product_id FROM product_options')->fetchAll(PDO::FETCH_COLUMN)); }
    catch (Throwable $e) { return []; }
}

/** Nama field textarea admin untuk satu kelompok, mis. "Level Pedas" => option_level_pedas. */
function variantFieldName(string $group): string { return 'option_' . strtolower(str_replace(' ', '_', $group)); }

/**
 * Baca & validasi input admin ("Nama|TambahanHarga" per baris) sebelum apa pun disimpan.
 * @return array{0: array, 1: array} [baris [group,value,delta]..., galat per kelompok]
 */
function variantParseAdminInput(array $post, string $categoryType): array
{
    $rows = []; $errors = [];
    foreach (variantGroupMeta() as $group => $m) {
        $seen = [];
        $lines = preg_split('/\r\n|\r|\n/', (string)($post[variantFieldName($group)] ?? ''));
        foreach ($lines as $line) {
            if (trim($line) === '') continue;
            $parts = explode('|', $line, 2);
            $label = trim($parts[0]); $extra = trim($parts[1] ?? '0');
            if ($label === '' || mb_strlen($label) > 60 || !preg_match('/^\d+(?:\.\d{1,2})?$/', $extra) || (float)$extra > 999999) {
                $errors[$group] = 'Format tidak valid pada ' . $group . '. Gunakan satu baris per opsi: Nama|TambahanHarga (angka tanpa titik ribuan).';
                continue 2;
            }
            if (isset($seen[strtolower($label)])) { $errors[$group] = 'Opsi "' . $label . '" ganda pada ' . $group . '.'; continue 2; }
            $seen[strtolower($label)] = true;
            $rows[] = [$group, $label, $extra];
        }
        if (count($seen) > 12) $errors[$group] = 'Maksimal 12 opsi pada ' . $group . '.';
        if ($seen && $categoryType !== 'other' && !in_array($categoryType, $m['types'], true)) {
            $errors[$group] = 'Kelompok "' . $group . '" tidak sesuai kategori produk ini. Kosongkan atau ganti kategori.';
        }
    }
    return [$rows, $errors];
}
