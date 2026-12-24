<?php
/**
 * KOMPATIBILITAS MBSTRING
 * ------------------------------------------------------------------
 * Aplikasi ini DIREKOMENDASIKAN berjalan dengan ekstensi PHP `mbstring` (lihat INSTALLATION_GUIDE.md).
 * File ini hanya jaring pengaman: bila `mbstring` belum aktif, fungsi mb_* yang dipakai aplikasi
 * didefinisikan ulang berbasis UTF-8 (PCRE /u) sehingga validasi panjang teks TETAP berjalan benar
 * dan tidak muncul "Call to undefined function mb_substr()".
 * Bila `mbstring` aktif, tidak ada satu pun fungsi yang didefinisikan di sini (fungsi asli yang dipakai).
 *
 * Fungsi tercakup: mb_strlen, mb_substr, mb_strimwidth, mb_strtoupper, mb_strtolower.
 * Keterbatasan fallback: mb_strtoupper/mb_strtolower hanya mengubah huruf ASCII; mb_strimwidth menghitung
 * lebar sebagai jumlah karakter (tidak membedakan karakter lebar-ganda CJK).
 * Teks bukan UTF-8 yang valid diperlakukan per byte agar tidak memunculkan error.
 */
if (defined('HC_MB_COMPAT_LOADED')) return;
define('HC_MB_COMPAT_LOADED', true);

/** Pecah string UTF-8 menjadi array karakter; null bila bukan UTF-8 valid. */
function hcMbChars(string $s): ?array
{
    if ($s === '') return [];
    $parts = preg_split('//u', $s, -1, PREG_SPLIT_NO_EMPTY);
    return $parts === false ? null : $parts;
}

if (!function_exists('mb_strlen')) {
    function mb_strlen($string, $encoding = null): int
    {
        $chars = hcMbChars((string)$string);
        return $chars === null ? strlen((string)$string) : count($chars);
    }
}

if (!function_exists('mb_substr')) {
    function mb_substr($string, $start, $length = null, $encoding = null): string
    {
        $string = (string)$string;
        $chars = hcMbChars($string);
        if ($chars === null) return (string)substr($string, (int)$start, $length === null ? null : (int)$length);
        return implode('', array_slice($chars, (int)$start, $length === null ? null : (int)$length));
    }
}

if (!function_exists('mb_strimwidth')) {
    function mb_strimwidth($string, $start, $width, $trim_marker = '', $encoding = null): string
    {
        $string = (string)$string;
        $rest = mb_substr($string, (int)$start);
        if (mb_strlen($rest) <= (int)$width) return $rest;
        $keep = max(0, (int)$width - mb_strlen((string)$trim_marker));
        return mb_substr($rest, 0, $keep) . (string)$trim_marker;
    }
}

if (!function_exists('mb_strtoupper')) {
    function mb_strtoupper($string, $encoding = null): string { return strtoupper((string)$string); }
}

if (!function_exists('mb_strtolower')) {
    function mb_strtolower($string, $encoding = null): string { return strtolower((string)$string); }
}
