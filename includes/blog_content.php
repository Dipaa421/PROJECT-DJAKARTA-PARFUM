<?php
/** Helper Blog & Berita: slug, waktu baca, upload gambar aman, render isi artikel, kueri halaman pelanggan. */

const BLOG_UPLOAD_DIR = __DIR__ . '/../uploads/blog';
const BLOG_UPLOAD_MAX = 3 * 1024 * 1024;   // 3 MB
const BLOG_STATUS = ['draft' => 'Draft', 'published' => 'Terbit', 'archived' => 'Diarsipkan'];

function blogSlugify(string $text): string
{
    $t = function_exists('iconv') ? (@iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $text) ?: $text) : $text;
    $t = strtolower(trim(preg_replace('/[^a-zA-Z0-9]+/', '-', $t) ?? '', '-'));
    return substr($t !== '' ? $t : 'artikel', 0, 150);
}

function blogUniqueSlug(PDO $pdo, string $base, int $ignoreId = 0): string
{
    $slug = $base = blogSlugify($base);
    for ($i = 2; $i < 500; $i++) {
        $st = $pdo->prepare('SELECT COUNT(*) FROM blog_posts WHERE slug = ? AND id <> ?');
        $st->execute([$slug, $ignoreId]);
        if ((int)$st->fetchColumn() === 0) return $slug;
        $slug = $base . '-' . $i;
    }
    return $base . '-' . bin2hex(random_bytes(3));
}

function blogReadTime(string $text): int
{
    $words = preg_match_all('/\S+/u', strip_tags($text));
    return max(1, (int)ceil($words / 200));
}

/** URL gambar: tautan http(s) apa adanya (artikel awal), atau file unggahan lokal. $prefix = jalur relatif ke root situs. */
function blogImageUrl(?string $g, string $prefix = ''): string
{
    $g = trim((string)$g);
    if ($g === '') return '';
    if (preg_match('#^https?://#i', $g)) return $g;
    return $prefix . 'uploads/blog/' . rawurlencode(basename($g));
}

function blogDeleteLocalImage(?string $g): void
{
    $g = trim((string)$g);
    if ($g === '' || preg_match('#^https?://#i', $g) || !preg_match('/^blog_[0-9a-f]{20}\.(jpg|png|webp)$/', basename($g))) return;
    $p = BLOG_UPLOAD_DIR . '/' . basename($g);
    if (is_file($p)) @unlink($p);
}

/** Validasi & simpan gambar unggahan. Mengembalikan nama file unik, atau null bila tidak ada file. Melempar RuntimeException bila tidak valid. */
function blogSaveUpload(array $f): ?string
{
    if (empty($f) || ($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) return null;
    if ($f['error'] !== UPLOAD_ERR_OK) throw new RuntimeException($f['error'] === UPLOAD_ERR_INI_SIZE || $f['error'] === UPLOAD_ERR_FORM_SIZE ? 'Ukuran gambar melebihi batas server.' : 'Unggahan gambar gagal. Coba lagi.');
    if (!is_uploaded_file($f['tmp_name'])) throw new RuntimeException('Berkas unggahan tidak valid.');
    if ($f['size'] > BLOG_UPLOAD_MAX) throw new RuntimeException('Ukuran gambar maksimal 3 MB.');
    $info = @getimagesize($f['tmp_name']);
    $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$info['mime'] ?? ''] ?? null;
    if (!$info || !$ext) throw new RuntimeException('Gambar harus berformat JPG, PNG, atau WEBP.');
    if ($info[0] < 400 || $info[1] < 200) throw new RuntimeException('Resolusi gambar terlalu kecil (minimal 400×200 px).');
    if ($info[0] > 6000 || $info[1] > 6000) throw new RuntimeException('Resolusi gambar terlalu besar (maksimal 6000 px).');
    if (!is_dir(BLOG_UPLOAD_DIR) && !@mkdir(BLOG_UPLOAD_DIR, 0755, true)) throw new RuntimeException('Folder uploads/blog tidak dapat dibuat. Periksa izin folder.');
    $name = 'blog_' . bin2hex(random_bytes(10)) . '.' . $ext;
    if (!@move_uploaded_file($f['tmp_name'], BLOG_UPLOAD_DIR . '/' . $name)) throw new RuntimeException('Gambar gagal disimpan. Periksa izin folder uploads/blog.');
    @chmod(BLOG_UPLOAD_DIR . '/' . $name, 0644);
    return $name;
}

/**
 * Render isi artikel (teks biasa) menjadi HTML aman: semua di-escape lebih dulu.
 * Blok dipisah baris kosong. "## Judul" = subjudul, baris berawalan "- " = daftar.
 */
function blogRender(string $isi): string
{
    $out = '';
    foreach (preg_split('/\R{2,}/', trim(str_replace("\r", '', $isi))) as $blk) {
        $blk = trim($blk);
        if ($blk === '') continue;
        if (preg_match('/^##\s+(.+)$/s', $blk, $m)) { $out .= '<h3>' . htmlspecialchars(trim($m[1]), ENT_QUOTES, 'UTF-8') . '</h3>'; continue; }
        $lines = explode("\n", $blk);
        if (count(array_filter($lines, fn($l) => preg_match('/^-\s+/', $l))) === count($lines)) {
            $out .= '<ul>' . implode('', array_map(fn($l) => '<li>' . htmlspecialchars(preg_replace('/^-\s+/', '', $l), ENT_QUOTES, 'UTF-8') . '</li>', $lines)) . '</ul>';
            continue;
        }
        $out .= '<p>' . nl2br(htmlspecialchars($blk, ENT_QUOTES, 'UTF-8')) . '</p>';
    }
    return $out;
}

function blogCategoryList(PDO $pdo, bool $onlyActive = true): array
{
    return $pdo->query('SELECT * FROM blog_categories' . ($onlyActive ? ' WHERE aktif = 1' : '') . ' ORDER BY urutan, nama')->fetchAll();
}

/** Klausa WHERE artikel yang boleh dilihat pelanggan: HANYA published dan sudah jatuh tempo terbit. */
function blogPublicWhere(): string
{
    return "status = 'published' AND published_at IS NOT NULL AND published_at <= ?";
}
