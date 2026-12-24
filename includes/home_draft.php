<?php
/**
 * DRAFT -> PRATINJAU -> TERBITKAN untuk Tampilan Beranda.
 * - Draft disimpan di tabel app_settings_draft (migration 20261024), terpisah dari app_settings yang dibaca publik.
 * - Pratinjau = beranda.php?preview=1, hanya untuk sesi admin; membaca draft lewat siteDraftMode(true), tanpa menulis apa pun.
 * - Terbitkan = salin draft ke app_settings dalam SATU transaksi, lalu kosongkan draft. Gagal -> rollback, publik tidak berubah.
 * Gambar tidak disimpan sebagai binary: hanya nama file di uploads/products (diunggah lewat adminSaveUploadedImage).
 * Prasyarat: includes/site_settings.php, includes/admin_setup.php (adminSetting/adminUploadDir).
 */

const HOME_DRAFT_IMG_KEYS = ['hero_img1', 'hero_img2', 'hero_img3', 'about_img'];

function homeDraftReady(PDO $pdo): bool
{
    return shopHasTable($pdo, 'app_settings_draft');
}

/** @return array<string,string> kunci => nilai draft ([] bila tidak ada draft / tabel belum ada) */
function homeDraftRows(PDO $pdo): array
{
    if (!homeDraftReady($pdo)) return [];
    $out = [];
    foreach ($pdo->query('SELECT k, v FROM app_settings_draft')->fetchAll() as $r) {
        if (in_array($r['k'], SITE_DRAFT_KEYS, true)) $out[$r['k']] = (string)$r['v'];
    }
    return $out;
}

/** @return array{exists:bool,updated_at:?string,updated_by:?string} */
function homeDraftInfo(PDO $pdo): array
{
    if (!homeDraftReady($pdo)) return ['exists' => false, 'updated_at' => null, 'updated_by' => null];
    $r = $pdo->query('SELECT MAX(updated_at) AS t, COUNT(*) AS n FROM app_settings_draft')->fetch();
    if (!$r || (int)$r['n'] === 0) return ['exists' => false, 'updated_at' => null, 'updated_by' => null];
    $by = $pdo->query('SELECT updated_by FROM app_settings_draft ORDER BY updated_at DESC LIMIT 1')->fetchColumn();
    return ['exists' => true, 'updated_at' => (string)$r['t'], 'updated_by' => $by !== false ? (string)$by : null];
}

/** Nilai terbit saat ini (app_settings) untuk kunci draft. */
function homePublishedValues(PDO $pdo): array
{
    $out = [];
    foreach (SITE_DRAFT_KEYS as $k) $out[$k] = adminSetting($pdo, $k, '') ?? '';
    return $out;
}

/** Simpan snapshot LENGKAP draft (semua SITE_DRAFT_KEYS) dalam satu transaksi. */
function homeDraftSave(PDO $pdo, array $values, string $by): void
{
    if (!homeDraftReady($pdo)) throw new RuntimeException('Tabel draft belum ada. Backup database lalu jalankan migrations/20261024_tahap7_final.sql.');
    $pdo->beginTransaction();
    try {
        $st = $pdo->prepare('INSERT INTO app_settings_draft (k, v, updated_by) VALUES (?,?,?) ON DUPLICATE KEY UPDATE v = VALUES(v), updated_by = VALUES(updated_by)');
        foreach (SITE_DRAFT_KEYS as $k) $st->execute([$k, (string)($values[$k] ?? ''), mb_substr($by, 0, 60)]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw new RuntimeException('Gagal menyimpan draft.');
    }
}

/** Hapus file gambar bila hanya dipakai draft (bukan nilai terbit, bukan produk, bukan seed_). */
function homeDraftDeleteImageIfOrphan(PDO $pdo, string $name, array $keepNames): void
{
    $name = basename(trim($name));
    if ($name === '' || in_array($name, $keepNames, true) || str_starts_with($name, 'seed_')) return;
    if (!preg_match('/^[A-Za-z0-9_.-]+$/', $name)) return;
    $st = $pdo->prepare('SELECT COUNT(*) FROM products WHERE gambar = ?'); $st->execute([$name]);
    if ((int)$st->fetchColumn() > 0) return;
    $path = adminUploadDir() . DIRECTORY_SEPARATOR . $name;
    if (is_file($path)) @unlink($path);
}

/** Buang draft; file gambar yang hanya ada di draft ikut dihapus. */
function homeDraftDiscard(PDO $pdo): void
{
    if (!homeDraftReady($pdo)) return;
    $draft = homeDraftRows($pdo);
    $pub = homePublishedValues($pdo);
    $keep = array_values(array_filter(array_map(fn($k) => $pub[$k] ?? '', HOME_DRAFT_IMG_KEYS)));
    $pdo->exec('DELETE FROM app_settings_draft');
    foreach (HOME_DRAFT_IMG_KEYS as $k) if (!empty($draft[$k])) homeDraftDeleteImageIfOrphan($pdo, $draft[$k], $keep);
}

/** Terbitkan draft: atomik. Mengembalikan jumlah pengaturan yang diterbitkan. */
function homeDraftPublish(PDO $pdo): int
{
    $draft = homeDraftRows($pdo);
    if (!$draft) throw new RuntimeException('Tidak ada draft untuk diterbitkan.');
    $n = 0;
    $pdo->beginTransaction();
    try {
        $up = $pdo->prepare('INSERT INTO app_settings (k,v) VALUES (?,?) ON DUPLICATE KEY UPDATE v = VALUES(v)');
        foreach ($draft as $k => $v) { $up->execute([$k, $v]); $n++; }
        $pdo->exec('DELETE FROM app_settings_draft');
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw new RuntimeException('Gagal menerbitkan. Tampilan publik tidak diubah.');
    }
    return $n;
}
