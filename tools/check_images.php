<?php
/** Memeriksa bahwa semua gambar yang dirujuk database & manifest benar-benar ada di folder uploads/. */
chdir(__DIR__ . '/..'); require 'includes/db.php';
$missing = [];
$chk = function (string $label, ?string $f) use (&$missing) { if ($f && !is_file('uploads/products/' . $f)) $missing[] = "$label: $f"; };
foreach ($pdo->query('SELECT id, gambar FROM products') as $r) $chk('produk#' . $r['id'], $r['gambar']);
foreach ($pdo->query('SELECT product_id, image_path FROM product_images') as $r) $chk('galeri produk#' . $r['product_id'], $r['image_path']);
foreach ($pdo->query('SELECT id, gambar FROM categories') as $r) $chk('kategori#' . $r['id'], $r['gambar']);
foreach ($pdo->query('SELECT id, gambar FROM scent_families') as $r) $chk('aroma#' . $r['id'], $r['gambar']);
foreach ($pdo->query('SELECT id, banner FROM brands') as $r) $chk('brand#' . $r['id'], $r['banner']);
foreach (['produk', 'aset'] as $m) foreach (json_decode(file_get_contents("database/image_manifest_$m.json"), true) as $x) { $chk("manifest $m", $x['file']); foreach (($x['galeri'] ?? []) as $g) $chk("manifest $m galeri", $g); }
echo $missing ? "BERKAS HILANG (" . count($missing) . "):\n" . implode("\n", $missing) . "\n" : "OK: seluruh gambar yang dirujuk tersedia.\n";
exit($missing ? 1 : 0);
