<?php
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/admin_setup.php';

adminSendNoCacheHeaders();

// Logout wajib POST + token CSRF (mencegah logout paksa lewat link/gambar dari situs lain).
// Jika diakses langsung lewat GET (mis. bookmark lama), tampilkan login tanpa menghancurkan sesi orang lain.
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && adminVerifyCsrf($_POST['csrf'] ?? null)) {
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
    header('Clear-Site-Data: "cache"');
    header('Location: ../index.php?logged_out=1');
    exit;
}
header('Location: index.php');
exit;
