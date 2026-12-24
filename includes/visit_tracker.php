<?php
/**
 * Pencatat kunjungan sederhana & ramah privasi: satu baris per sesi per hari (hash sesi, tanpa IP/identitas).
 * Dipanggil dari navbar.php pada halaman pelanggan. Statistik pengunjung di Analitik hanya dihitung dari data ini.
 */
function erpTrackVisit(PDO $pdo): void
{
    if (PHP_SAPI === 'cli' || isset($_SESSION['admin_id'])) return;                  // admin tidak dihitung
    $ua = strtolower((string)($_SERVER['HTTP_USER_AGENT'] ?? ''));
    if ($ua === '' || preg_match('/bot|crawl|spider|slurp|curl|wget/', $ua)) return;  // abaikan bot
    $day = date('Y-m-d');
    if (($_SESSION['visit_logged'] ?? '') === $day) return;
    try {
        $hash = hash('sha256', session_id() . '|' . $day);
        $page = mb_substr(parse_url((string)($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/', 0, 120);
        $pdo->prepare('INSERT IGNORE INTO site_visits (visit_date, session_hash, user_id, halaman) VALUES (?,?,?,?)')
            ->execute([$day, $hash, isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null, $page]);
        $_SESSION['visit_logged'] = $day;
    } catch (Throwable $e) { /* tabel belum ada: abaikan */ }
}
