<?php
/**
 * Membuat akun administrator pertama (CLI saja). Tidak ada akun/kata sandi bawaan di proyek ini.
 * Pemakaian:  php database/create_admin.php <username> [nama lengkap] [email]
 * Kata sandi dibaca dari input interaktif (tidak tampil di riwayat perintah) atau variabel lingkungan DP_ADMIN_PASSWORD.
 * Aturan sandi: minimal 10 karakter, huruf besar, huruf kecil, angka.
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit("Hanya dapat dijalankan dari command line.\n"); }
chdir(__DIR__ . '/..');
require_once 'includes/db.php';
$username = $argv[1] ?? '';
if (!preg_match('/^[A-Za-z0-9_.]{4,50}$/', $username)) exit("Username 4–50 karakter (huruf, angka, _ atau .).\n");
$pw = getenv('DP_ADMIN_PASSWORD') ?: '';
if ($pw === '') { fwrite(STDOUT, 'Kata sandi: '); @system('stty -echo 2>/dev/null'); $pw = trim((string)fgets(STDIN)); @system('stty echo 2>/dev/null'); echo "\n"; }
if (strlen($pw) < 10 || !preg_match('/[A-Z]/', $pw) || !preg_match('/[a-z]/', $pw) || !preg_match('/[0-9]/', $pw)) exit("Sandi minimal 10 karakter dengan huruf besar, huruf kecil, dan angka.\n");
$ex = $pdo->prepare('SELECT id FROM admin WHERE username = ?'); $ex->execute([$username]);
if ($ex->fetch()) exit("Username sudah ada.\n");
$pdo->prepare("INSERT INTO admin (username, password, nama_lengkap, email, role, status) VALUES (?,?,?,?, 'administrator', 'aktif')")
    ->execute([$username, password_hash($pw, PASSWORD_DEFAULT), $argv[2] ?? null, $argv[3] ?? null]);
echo "Administrator '$username' dibuat. Segera login di /admin/login.php.\n";
