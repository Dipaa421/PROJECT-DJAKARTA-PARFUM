<?php
/**
 * ADMIN — unggah / pulihkan gambar QRIS pembayaran.
 * Gambar disimpan APA ADANYA (byte asli, tidak di-resize/di-filter/di-konversi) di uploads/qris/,
 * dengan nama acak. Yang dicatat di app_settings: qris_image, qris_name, qris_nmid.
 * Pembacaan konfigurasi aktif ada di shopQrisConfig() (includes/payment_config.php).
 */
require_once __DIR__ . '/payment_config.php';

const QRIS_UPLOAD_MAX_BYTES = 3 * 1024 * 1024;   // 3 MB
const QRIS_MIN_SIDE = 200;                       // px — di bawah ini hampir pasti tidak terpindai
const QRIS_MAX_SIDE = 4000;                      // px

function qrisUploadDir(): string
{
    return dirname(__DIR__) . '/' . SHOP_QRIS_UPLOAD_DIR;
}

/** Hanya berkas hasil unggahan kita sendiri (pola nama ketat) yang boleh dihapus. */
function qrisIsManagedFile(string $name): bool
{
    return (bool)preg_match('/^qris_[a-f0-9]{16}\.(png|jpg|webp)$/', $name);
}

/**
 * Simpan gambar QRIS baru + identitas merchant-nya.
 * @param array  $file  entri $_FILES['qris_image']
 * @throws RuntimeException berisi pesan ramah untuk admin
 */
function qrisSaveUpload(PDO $pdo, array $file, string $name, string $nmid): void
{
    $name = trim(preg_replace('/[\x00-\x1F\x7F]+/', '', $name) ?? '');
    $nmid = strtoupper(trim($nmid));
    $len = function_exists('mb_strlen') ? mb_strlen($name, 'UTF-8') : strlen($name);
    if ($len < 3 || $len > 60) throw new RuntimeException('Nama merchant sesuai QRIS wajib diisi (3–60 karakter), persis seperti tercetak pada QRIS.');
    if ($nmid !== '' && !preg_match('/^ID[0-9]{8,20}$/', $nmid)) throw new RuntimeException('NMID tidak valid. Contoh format: ID1026614255341 (boleh dikosongkan).');

    $err = $file['error'] ?? UPLOAD_ERR_NO_FILE;
    if ($err === UPLOAD_ERR_NO_FILE) throw new RuntimeException('Pilih file gambar QRIS terlebih dahulu.');
    if (in_array($err, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) || ($file['size'] ?? 0) > QRIS_UPLOAD_MAX_BYTES) throw new RuntimeException('Ukuran file terlalu besar. Maksimal 3 MB.');
    if ($err !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'] ?? '')) throw new RuntimeException('Upload gagal. Silakan coba lagi.');

    $info = @getimagesize($file['tmp_name']);
    $extMap = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp'];
    $mime = $info['mime'] ?? '';
    if (!$info || !isset($extMap[$mime])) throw new RuntimeException('Format file tidak didukung. Gunakan PNG, JPG, atau WEBP.');
    if ($info[0] < QRIS_MIN_SIDE || $info[1] < QRIS_MIN_SIDE) throw new RuntimeException('Gambar terlalu kecil (minimal ' . QRIS_MIN_SIDE . ' px). Gunakan hasil unduhan/tangkapan layar QRIS dengan resolusi lebih tinggi.');
    if ($info[0] > QRIS_MAX_SIDE || $info[1] > QRIS_MAX_SIDE) throw new RuntimeException('Dimensi gambar terlalu besar (maksimal ' . QRIS_MAX_SIDE . ' px).');

    $dir = qrisUploadDir();
    if (!is_dir($dir) && !@mkdir($dir, 0755, true)) throw new RuntimeException('Folder uploads/qris tidak dapat dibuat. Periksa izin tulis folder uploads.');
    $htaccess = $dir . '/.htaccess';
    if (!is_file($htaccess) && is_file(dirname(__DIR__) . '/uploads/bukti/.htaccess')) @copy(dirname(__DIR__) . '/uploads/bukti/.htaccess', $htaccess);

    $newName = 'qris_' . bin2hex(random_bytes(8)) . '.' . $extMap[$mime];
    if (!@move_uploaded_file($file['tmp_name'], $dir . '/' . $newName)) throw new RuntimeException('Gambar belum bisa disimpan. Pastikan folder uploads/qris dapat ditulis.');

    $old = (string)adminSetting($pdo, 'qris_image', '');
    try {
        adminSetSetting($pdo, 'qris_image', $newName);
        adminSetSetting($pdo, 'qris_name', $name);
        adminSetSetting($pdo, 'qris_nmid', $nmid);
    } catch (Throwable $e) {
        @unlink($dir . '/' . $newName);   // jangan tinggalkan berkas yatim bila DB gagal
        throw $e;
    }
    if ($old !== '' && $old !== $newName && qrisIsManagedFile($old)) @unlink($dir . '/' . $old);
    shopQrisConfig(true);
}

/** Kembali ke QRIS bawaan project (assets/qris.png + identitasnya). */
function qrisResetToDefault(PDO $pdo): void
{
    $old = (string)adminSetting($pdo, 'qris_image', '');
    adminSetSetting($pdo, 'qris_image', '');
    adminSetSetting($pdo, 'qris_name', '');
    adminSetSetting($pdo, 'qris_nmid', '');
    if ($old !== '' && qrisIsManagedFile($old)) @unlink(qrisUploadDir() . '/' . $old);
    shopQrisConfig(true);
}
