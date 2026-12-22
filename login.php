<?php
/**
 * Pintu masuk login terpadu. Beberapa halaman (checkout, bayar, loyalty, admin) mengarahkan ke
 * login.php?role=user|admin; file ini meneruskannya ke halaman login yang benar.
 */
require_once __DIR__ . '/includes/session.php';

$role = (($_GET['role'] ?? 'user') === 'admin') ? 'admin' : 'user';
$redirect = trim((string)($_GET['redirect'] ?? ''));
// Hanya izinkan tujuan relatif di dalam aplikasi.
$safe = ($redirect !== ''
    && !preg_match('#^(?:[a-z][a-z0-9+.-]*:)?//#i', $redirect)
    && !str_starts_with($redirect, '/') && !str_starts_with($redirect, '\\')
    && !str_contains($redirect, '..') && !preg_match('/[\r\n\0]/', $redirect)
    && !str_starts_with($redirect, 'admin/')) ? $redirect : '';

if ($role === 'admin') {
    header('Location: admin/login.php');
} else {
    header('Location: user/loginUser.php' . ($safe !== '' ? '?redirect=' . urlencode($safe) : ''));
}
exit;
