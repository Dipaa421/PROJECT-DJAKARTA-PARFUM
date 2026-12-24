<?php
/**
 * Skema untuk 4 pengembangan: Dynamic QRIS, Voucher, Blog & Berita, Pesan Masuk.
 *
 * Sumber utama skema: migrations/20261201_voucher_blog_pesan_qris.sql. Fungsi ini menjalankan perubahan YANG SAMA
 * secara idempoten (hanya menambah; tidak pernah DROP/DELETE/TRUNCATE) sebagai jaring pengaman bila migration lupa dijalankan.
 *
 * Tidak ada DDL berulang di setiap request: hasil pemeriksaan ditandai di app_settings (feature_schema_version).
 * Setelah ditandai, biaya per request hanya SATU query SELECT berindeks (primary key app_settings).
 */

require_once __DIR__ . '/schema_helpers.php';
require_once __DIR__ . '/backend_schema.php';   // backendAddIndex()
require_once __DIR__ . '/rbac.php';             // RBAC_NEW_MODULE_DEFAULTS

const HC_FEATURE_SCHEMA_VERSION = '20261201-1';

/** Baca / tulis app_settings tanpa bergantung pada PRIMARY KEY (dump hosting lama pernah kehilangan kunci). */
function hcSettingGet(PDO $pdo, string $key, ?string $default = null): ?string
{
    $st = $pdo->prepare('SELECT v FROM app_settings WHERE k = ? LIMIT 1');
    $st->execute([$key]);
    $v = $st->fetchColumn();
    return $v === false ? $default : (string)$v;
}

function hcSettingSet(PDO $pdo, string $key, string $value): void
{
    $st = $pdo->prepare('SELECT COUNT(*) FROM app_settings WHERE k = ?');
    $st->execute([$key]);
    if ((int)$st->fetchColumn() > 0) {
        $pdo->prepare('UPDATE app_settings SET v = ? WHERE k = ?')->execute([$value, $key]);
    } else {
        $pdo->prepare('INSERT INTO app_settings (k, v) VALUES (?, ?)')->execute([$key, $value]);
    }
}

function hcFeatureSchemaEnsure(PDO $pdo): void
{
    static $done = false;
    if ($done) return;
    $done = true;

    try {
        if (hcSettingGet($pdo, 'feature_schema_version') === HC_FEATURE_SCHEMA_VERSION) return;
    } catch (Throwable $e) {
        return;   // app_settings belum ada: database belum diimpor. db.php sudah memberi pesan yang jelas.
    }

    $ok = true;
    $run = function (string $label, callable $fn) use (&$ok): void {
        try { $fn(); } catch (Throwable $e) { $ok = false; error_log("[Djakarta Parfum] feature_schema $label: " . $e->getMessage()); }
    };
    $tail = ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';

    /* ---------------- Voucher ---------------- */
    $run('vouchers', fn() => $pdo->exec('CREATE TABLE IF NOT EXISTS `vouchers` (
        `id` INT(11) NOT NULL AUTO_INCREMENT,
        `kode` VARCHAR(40) NOT NULL,
        `nama` VARCHAR(120) NOT NULL,
        `deskripsi` VARCHAR(500) NULL DEFAULT NULL,
        `jenis` VARCHAR(10) NOT NULL DEFAULT \'persen\',
        `nilai` DECIMAL(12,2) NOT NULL DEFAULT 0,
        `min_transaksi` DECIMAL(12,2) NOT NULL DEFAULT 0,
        `maks_potongan` DECIMAL(12,2) NULL DEFAULT NULL,
        `kuota` INT(11) NULL DEFAULT NULL,
        `batas_per_user` INT(11) NOT NULL DEFAULT 1,
        `terpakai` INT(11) NOT NULL DEFAULT 0,
        `mulai_at` DATETIME NULL DEFAULT NULL,
        `berakhir_at` DATETIME NULL DEFAULT NULL,
        `aktif` TINYINT(1) NOT NULL DEFAULT 1,
        `deleted_at` DATETIME NULL DEFAULT NULL,
        `created_by` INT(11) NULL DEFAULT NULL,
        `updated_by` INT(11) NULL DEFAULT NULL,
        `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        `updated_at` DATETIME NULL DEFAULT NULL,
        PRIMARY KEY (`id`),
        UNIQUE KEY `uq_vouchers_kode` (`kode`),
        KEY `idx_vouchers_status` (`aktif`,`deleted_at`,`berakhir_at`)
    )' . $tail));
    $run('voucher_usages', fn() => $pdo->exec('CREATE TABLE IF NOT EXISTS `voucher_usages` (
        `id` INT(11) NOT NULL AUTO_INCREMENT,
        `voucher_id` INT(11) NOT NULL,
        `order_id` INT(11) NOT NULL,
        `user_id` INT(11) NOT NULL,
        `kode` VARCHAR(40) NOT NULL,
        `potongan` DECIMAL(12,2) NOT NULL DEFAULT 0,
        `status` VARCHAR(12) NOT NULL DEFAULT \'dipakai\',
        `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        `released_at` DATETIME NULL DEFAULT NULL,
        PRIMARY KEY (`id`),
        UNIQUE KEY `uq_vu_order` (`order_id`),
        KEY `idx_vu_voucher` (`voucher_id`,`status`),
        KEY `idx_vu_user` (`voucher_id`,`user_id`,`status`),
        CONSTRAINT `fk_vu_voucher` FOREIGN KEY (`voucher_id`) REFERENCES `vouchers` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE
    )' . $tail));
    foreach ([
        ['voucher_id', 'INT(11) NULL DEFAULT NULL'],
        ['voucher_code', 'VARCHAR(40) NULL DEFAULT NULL'],
        ['voucher_discount', 'DECIMAL(12,2) NOT NULL DEFAULT 0'],
    ] as [$c, $def]) {
        $run("orders.$c", fn() => shopAddColumn($pdo, 'orders', $c, $def));
    }
    $run('idx_orders_voucher', fn() => backendAddIndex($pdo, 'orders', 'idx_orders_voucher', '`voucher_id`'));

    /* ---------------- Blog & Berita ---------------- */
    $run('blog_categories', fn() => $pdo->exec('CREATE TABLE IF NOT EXISTS `blog_categories` (
        `id` INT(11) NOT NULL AUTO_INCREMENT,
        `nama` VARCHAR(60) NOT NULL,
        `slug` VARCHAR(80) NOT NULL,
        `urutan` INT(11) NOT NULL DEFAULT 0,
        `aktif` TINYINT(1) NOT NULL DEFAULT 1,
        `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`),
        UNIQUE KEY `uq_blogcat_nama` (`nama`),
        UNIQUE KEY `uq_blogcat_slug` (`slug`)
    )' . $tail));
    $run('blog_posts', fn() => $pdo->exec('CREATE TABLE IF NOT EXISTS `blog_posts` (
        `id` INT(11) NOT NULL AUTO_INCREMENT,
        `judul` VARCHAR(200) NOT NULL,
        `slug` VARCHAR(220) NOT NULL,
        `kategori` VARCHAR(60) NOT NULL,
        `ringkasan` VARCHAR(500) NOT NULL DEFAULT \'\',
        `isi` MEDIUMTEXT NOT NULL,
        `gambar` VARCHAR(255) NULL DEFAULT NULL,
        `penulis` VARCHAR(100) NOT NULL DEFAULT \'Tim Djakarta Parfum\',
        `status` VARCHAR(12) NOT NULL DEFAULT \'draft\',
        `unggulan` TINYINT(1) NOT NULL DEFAULT 0,
        `waktu_baca` INT(11) NOT NULL DEFAULT 1,
        `published_at` DATETIME NULL DEFAULT NULL,
        `created_by` INT(11) NULL DEFAULT NULL,
        `updated_by` INT(11) NULL DEFAULT NULL,
        `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        `updated_at` DATETIME NULL DEFAULT NULL,
        PRIMARY KEY (`id`),
        UNIQUE KEY `uq_blog_slug` (`slug`),
        KEY `idx_blog_status_pub` (`status`,`published_at`),
        KEY `idx_blog_kategori` (`kategori`,`status`)
    )' . $tail));

    /* ---------------- Pesan Masuk ---------------- */
    $run('contact_messages', fn() => $pdo->exec('CREATE TABLE IF NOT EXISTS `contact_messages` (
        `id` INT(11) NOT NULL AUTO_INCREMENT,
        `user_id` INT(11) NULL DEFAULT NULL,
        `nama` VARCHAR(100) NOT NULL,
        `email` VARCHAR(150) NOT NULL,
        `subjek` VARCHAR(150) NOT NULL,
        `pesan` TEXT NOT NULL,
        `status` VARCHAR(12) NOT NULL DEFAULT \'baru\',
        `ip_hash` CHAR(64) NULL DEFAULT NULL,
        `catatan_admin` TEXT NULL,
        `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        `dibaca_at` DATETIME NULL DEFAULT NULL,
        `dibaca_oleh` INT(11) NULL DEFAULT NULL,
        `dibalas_at` DATETIME NULL DEFAULT NULL,
        `updated_at` DATETIME NULL DEFAULT NULL,
        PRIMARY KEY (`id`),
        KEY `idx_cm_status` (`status`,`created_at`),
        KEY `idx_cm_email` (`email`),
        KEY `idx_cm_ip` (`ip_hash`,`created_at`),
        KEY `idx_cm_user` (`user_id`)
    )' . $tail));
    $run('contact_replies', fn() => $pdo->exec('CREATE TABLE IF NOT EXISTS `contact_replies` (
        `id` INT(11) NOT NULL AUTO_INCREMENT,
        `message_id` INT(11) NOT NULL,
        `admin_id` INT(11) NULL DEFAULT NULL,
        `admin_nama` VARCHAR(60) NULL DEFAULT NULL,
        `isi` TEXT NOT NULL,
        `email_status` VARCHAR(14) NOT NULL DEFAULT \'tidak_dikirim\',
        `email_error` VARCHAR(255) NULL DEFAULT NULL,
        `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`),
        KEY `idx_cr_message` (`message_id`,`id`),
        CONSTRAINT `fk_cr_message` FOREIGN KEY (`message_id`) REFERENCES `contact_messages` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
    )' . $tail));

    /* ---------------- QRIS dinamis ---------------- */
    $run('qris_transactions', fn() => $pdo->exec('CREATE TABLE IF NOT EXISTS `qris_transactions` (
        `id` INT(11) NOT NULL AUTO_INCREMENT,
        `order_id` INT(11) NOT NULL,
        `payment_id` INT(11) NULL DEFAULT NULL,
        `kode_pesanan` VARCHAR(40) NOT NULL,
        `amount` DECIMAL(12,2) NOT NULL,
        `mode` VARCHAR(12) NOT NULL DEFAULT \'payload\',
        `provider` VARCHAR(20) NULL DEFAULT NULL,
        `referensi` VARCHAR(40) NOT NULL,
        `provider_ref` VARCHAR(100) NULL DEFAULT NULL,
        `qr_string` TEXT NOT NULL,
        `status` VARCHAR(12) NOT NULL DEFAULT \'aktif\',
        `expires_at` DATETIME NULL DEFAULT NULL,
        `paid_at` DATETIME NULL DEFAULT NULL,
        `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        `updated_at` DATETIME NULL DEFAULT NULL,
        PRIMARY KEY (`id`),
        UNIQUE KEY `uq_qt_referensi` (`referensi`),
        KEY `idx_qt_order` (`order_id`,`status`,`id`),
        KEY `idx_qt_provider_ref` (`provider_ref`)
    )' . $tail));

    /* ---------------- Seed (hanya bila kosong) ---------------- */
    $run('seed blog', function () use ($pdo) {
        if ((int)$pdo->query('SELECT COUNT(*) FROM blog_categories')->fetchColumn() === 0) {
            $ins = $pdo->prepare('INSERT INTO blog_categories (nama, slug, urutan) VALUES (?,?,?)');
            foreach (['Panduan Aroma', 'Tips & Trik', 'Produk & Koleksi', 'Berita Toko'] as $i => $n) {
                $ins->execute([$n, strtolower(trim(preg_replace('/[^a-z0-9]+/i', '-', $n), '-')), $i + 1]);
            }
        }
        if ((int)$pdo->query('SELECT COUNT(*) FROM blog_posts')->fetchColumn() === 0 && is_file(__DIR__ . '/blog_seed.php')) {
            $ins = $pdo->prepare("INSERT INTO blog_posts (judul, slug, kategori, ringkasan, isi, gambar, penulis, status, unggulan, waktu_baca, published_at)
                                  VALUES (?,?,?,?,?,?, 'Tim Djakarta Parfum', 'published', ?, ?, ?)");
            foreach ((array)require __DIR__ . '/blog_seed.php' as $i => $a) {
                $ins->execute([$a['judul'], $a['slug'], $a['kategori'], $a['ringkasan'], $a['isi'], $a['gambar'], $i === 0 ? 1 : 0, $a['waktu_baca'], $a['tanggal']]);
            }
        }
    });

    /* ---------------- RBAC: izin awal modul baru (tidak menimpa pengaturan yang sudah ada) ---------------- */
    $run('rbac', function () use ($pdo) {
        // Tabel kosong = RBAC memakai RBAC_DEFAULT_PERMS (sudah memuat modul baru); jangan diisi agar tidak mematikan default role lain.
        if ((int)$pdo->query('SELECT COUNT(*) FROM role_permissions')->fetchColumn() === 0) return;
        $chk = $pdo->prepare('SELECT COUNT(*) FROM role_permissions WHERE role_key = ? AND permission = ?');
        $ins = $pdo->prepare('INSERT INTO role_permissions (role_key, permission) VALUES (?, ?)');
        foreach (RBAC_NEW_MODULE_DEFAULTS as $role => $perms) {
            foreach ($perms as $p) {
                $chk->execute([$role, $p]);
                if ((int)$chk->fetchColumn() === 0) $ins->execute([$role, $p]);
            }
        }
    });

    /* ---------------- View kompatibilitas (diskon = loyalty + voucher) ---------------- */
    $run('views', function () use ($pdo) {
        if (!function_exists('adminCreateCompatViews')) require_once __DIR__ . '/admin_setup.php';
        adminCreateCompatViews($pdo);
    });

    if ($ok) {
        try { hcSettingSet($pdo, 'feature_schema_version', HC_FEATURE_SCHEMA_VERSION); }
        catch (Throwable $e) { error_log('[Djakarta Parfum] feature_schema marker: ' . $e->getMessage()); }
    }
}
