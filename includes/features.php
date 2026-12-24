<?php
/**
 * Saklar fitur Djakarta Parfum.
 *
 * FEATURE_LOYALTY = false  → Loyalty (poin, stamp, reward, kartu digital/fisik, QR, member) NONAKTIF.
 *   - Dengan sengaja berupa konstanta, bukan pengaturan database/env, agar tidak bisa menyala otomatis
 *     saat halaman dibuka atau saat skema diperiksa.
 *   - Halaman & endpoint Loyalty (loyalty*.php, admin/loyalty_*.php) hanya berisi pengalihan / HTTP 410.
 *   - Pustaka includes/loyalty*.php berhenti dimuat selama saklar ini false.
 *   - Tabel/data Loyalty pada database lama TIDAK disentuh (tidak dihapus, tidak diubah).
 *   - SQL Loyalty dipisah ke migrations/disabled/ dan TIDAK dijalankan otomatis.
 */
const FEATURE_LOYALTY = false;

function featureEnabled(string $name): bool
{
    return $name === 'loyalty' ? FEATURE_LOYALTY : false;
}
