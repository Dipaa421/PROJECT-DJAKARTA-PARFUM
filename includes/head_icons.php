<?php
/**
 * FAVICON & IKON APLIKASI (dipakai di <head> semua halaman)
 * ----------------------------------------------------------
 * Cara pakai, tepat setelah tag <title>:
 *   <?php require __DIR__ . '/includes/head_icons.php'; ?>          // halaman di root
 *   <?php require __DIR__ . '/../includes/head_icons.php'; ?>       // halaman di user/ atau admin/
 *
 * Path dibuat ABSOLUT terhadap folder aplikasi (mis. /Djakarta-Parfum-main/assets/...),
 * dihitung dari SCRIPT_NAME, sehingga sama-sama benar di root, user/, maupun admin/.
 * Parameter ?v=<waktu ubah file> memaksa browser memuat ulang favicon saat file diganti.
 * Berdiri sendiri (tidak bergantung pada functions.php) agar aman di-include dari halaman mana pun.
 */
if (!function_exists('shopHeadIcons')) {
    function shopHeadIcons(): string
    {
        $script = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
        $dir    = rtrim(str_replace('\\', '/', dirname($script)), '/');
        $dir    = preg_replace('#/(?:admin|user)(?:/.*)?$#', '', $dir);
        $web    = ($dir === '/' || $dir === '.') ? '' : $dir;           // mis. /Djakarta-Parfum-main
        $fs     = dirname(__DIR__) . '/assets/favicon/';                 // lokasi fisik file ikon

        $u = function (string $file) use ($web, $fs): string {
            $v = is_file($fs . $file) ? filemtime($fs . $file) : 1;
            return htmlspecialchars($web . '/assets/favicon/' . $file . '?v=' . $v, ENT_QUOTES, 'UTF-8');
        };

        $__pdo = $GLOBALS['pdo'] ?? null;
        if ($__pdo instanceof PDO) {
            try {
                $__f = (string)$__pdo->query("SELECT v FROM app_settings WHERE k = 'site_favicon'")->fetchColumn();
                if ($__f !== '' && preg_match('/^favicon_[a-f0-9]{12}\.(png|jpg|webp)$/', $__f) && is_file(dirname(__DIR__) . '/uploads/branding/' . $__f)) {
                    $__h = htmlspecialchars($web . '/uploads/branding/' . $__f, ENT_QUOTES, 'UTF-8');
                    return '<link rel="icon" href="' . $__h . '">' . "\n" . '    <link rel="apple-touch-icon" href="' . $__h . '">' . "\n";
                }
            } catch (Throwable $__e) { /* pakai favicon bawaan */ }
        }
        return '<link rel="icon" href="' . $u('favicon.ico') . '" sizes="any">' . "\n"
            . '    <link rel="icon" type="image/png" sizes="32x32" href="' . $u('favicon-32.png') . '">' . "\n"
            . '    <link rel="icon" type="image/png" sizes="16x16" href="' . $u('favicon-16.png') . '">' . "\n"
            . '    <link rel="icon" type="image/png" sizes="192x192" href="' . $u('favicon-192.png') . '">' . "\n"
            . '    <link rel="apple-touch-icon" sizes="180x180" href="' . $u('apple-touch-icon.png') . '">' . "\n";
    }
}
echo shopHeadIcons();
