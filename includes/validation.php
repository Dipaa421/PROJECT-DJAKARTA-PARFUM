<?php
/**
 * Aturan validasi akun pelanggan (dipakai pendaftaran & profil agar konsisten).
 * Server adalah penentu; pemeriksaan di browser hanya membantu pengguna.
 */

/** Syarat password: minimal 8 karakter, 1 huruf besar, 1 angka. Mengembalikan pesan galat atau null bila valid. */
function validatePasswordStrength(string $pw): ?string
{
    $missing = [];
    if (mb_strlen($pw) < 8) $missing[] = 'minimal 8 karakter';
    if (!preg_match('/\p{Lu}/u', $pw)) $missing[] = '1 huruf besar';
    if (!preg_match('/[0-9]/', $pw)) $missing[] = '1 angka';
    if ($missing) return 'Password harus mengandung ' . implode(', ', $missing) . '.';
    if (strlen($pw) > 72) return 'Password maksimal 72 karakter.'; // batas bcrypt: lebih dari itu terpotong diam-diam
    return null;
}

/**
 * Alamat wajib diawali "Jl." lalu nama jalan (mis. "Jl. Melati No. 12"). Teks asal seperti "hgdsugsha9" ditolak.
 * Awalan dirapikan menjadi "Jl. " (huruf J besar, ada spasi) dan spasi berlebih dirapatkan.
 * @return array{0:string,1:?string} [alamat yang sudah dirapikan, pesan galat atau null]
 */
function validateAddressJl(string $raw, int $max = 50): array
{
    $a = trim(preg_replace('/\s+/u', ' ', $raw) ?? '');
    if ($a === '') return ['', 'Alamat wajib diisi.'];
    if (!preg_match('/^jl\.\s*(.+)$/iu', $a, $m)) {
        return [$a, 'Alamat harus diawali "Jl." lalu nama jalan, contoh: Jl. Melati No. 12.'];
    }
    $rest = trim($m[1]);
    if (mb_strlen($rest) < 3 || !preg_match('/\p{L}/u', $rest)) {
        return [$a, 'Setelah "Jl." tulis nama jalan, contoh: Jl. Melati No. 12.'];
    }
    $norm = 'Jl. ' . $rest;
    if (mb_strlen($norm) > $max) return [$norm, 'Alamat maksimal ' . $max . ' karakter.'];
    return [$norm, null];
}
