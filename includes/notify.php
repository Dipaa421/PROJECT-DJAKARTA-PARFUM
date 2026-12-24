<?php
/** Notifikasi pelanggan untuk perjalanan pesanan. Semua fungsi aman dipanggil: kegagalan hanya dicatat di log. */

function shopNotify(PDO $pdo, int $userId, ?int $orderId, string $jenis, string $judul, string $pesan, ?string $link = null): void
{
    if ($userId <= 0) return;
    try {
        $pdo->prepare('INSERT INTO notifications (id_user, id_order, jenis, judul, pesan, link) VALUES (?,?,?,?,?,?)')
            ->execute([$userId, $orderId, $jenis, mb_substr($judul, 0, 150), mb_substr($pesan, 0, 500), $link]);
    } catch (Throwable $e) {
        error_log('Notifikasi gagal: ' . $e->getMessage());
    }
}

/**
 * Satu pesanan = satu notifikasi. Bila pesanan sudah punya notifikasi, isinya DIPERBARUI (bukan menambah baris baru)
 * dan ditandai belum dibaca lagi; baris ganda sisa versi lama untuk pesanan yang sama dirapikan.
 * Notifikasi promo tidak ikut disentuh. Tidak melakukan apa pun bila tonggaknya (jenis) sama dengan yang terakhir.
 */
function shopNotifyOrder(PDO $pdo, int $userId, int $orderId, string $jenis, string $judul, string $pesan, ?string $link = null): void
{
    if ($userId <= 0 || $orderId <= 0) return;
    try {
        $st = $pdo->prepare("SELECT id, jenis FROM notifications WHERE id_user = ? AND id_order = ? AND jenis <> 'promo' ORDER BY id DESC");
        $st->execute([$userId, $orderId]);
        $rows = $st->fetchAll();
        if (!$rows) { shopNotify($pdo, $userId, $orderId, $jenis, $judul, $pesan, $link); return; }
        if ($rows[0]['jenis'] === $jenis) return; // tonggak yang sama: jangan bunyi dua kali
        $pdo->prepare('UPDATE notifications SET jenis = ?, judul = ?, pesan = ?, link = ?, dibaca = 0, created_at = NOW() WHERE id = ?')
            ->execute([$jenis, mb_substr($judul, 0, 150), mb_substr($pesan, 0, 500), $link, (int)$rows[0]['id']]);
        if (count($rows) > 1) {
            $old = array_map(fn($r) => (int)$r['id'], array_slice($rows, 1));
            $pdo->exec('DELETE FROM notifications WHERE id IN (' . implode(',', $old) . ')');
        }
    } catch (Throwable $e) {
        error_log('Notifikasi pesanan gagal: ' . $e->getMessage());
    }
}

/**
 * Notifikasi sesuai status baru pesanan. Satu pesanan tetap = SATU baris notifikasi: setiap tonggak baru
 * memperbarui baris yang sama (shopNotifyOrder), sehingga daftar tidak menumpuk.
 *   Menunggu -> dibuat | Diproses -> diproses | Siap Diantar -> siap (pickup: "siap diambil")
 *   Dikirim -> dikirim | Selesai -> selesai | Dibatalkan -> batal
 * Pesan TIDAK menjanjikan waktu tiba karena sistem tidak mengetahuinya.
 * Konfirmasi/penolakan pembayaran ditangani shopPaymentStatusNotify().
 */
function shopOrderStatusNotify(PDO $pdo, int $orderId, string $status): void
{
    try {
        $st = $pdo->prepare('SELECT * FROM orders WHERE id_order = ?');
        $st->execute([$orderId]);
        $o = $st->fetch();
        if (!$o || (int)$o['id_user'] <= 0) return;
        $k = $o['kode_pesanan'];
        $pickup = (($o['tipe_pesanan'] ?? 'delivery') === 'pickup');
        $riwayat = 'user/riwayat_pesanan.php#order-' . $orderId;
        $map = [
            'Menunggu'     => ['dibuat', 'Pesanan berhasil dibuat', "Pesanan $k sudah kami terima dan menunggu konfirmasi toko.", $riwayat],
            'Dikonfirmasi' => ['dikonfirmasi', 'Pesanan dikonfirmasi', "Pesanan $k sudah dikonfirmasi oleh toko.", $riwayat],
            'Diproses'     => ['diproses', 'Pesanan sedang diproses', "Pesanan $k sedang disiapkan oleh tim Djakarta Parfum.", $riwayat],
            'Siap Diantar' => $pickup
                ? ['siap', 'Pesanan siap diambil', "Pesanan $k sudah siap. Silakan ambil di toko.", $riwayat]
                : ['siap', 'Pesanan siap diantar', "Pesanan $k sudah siap dan akan diantar ke alamatmu.", $riwayat],
            'Dikirim'      => ['dikirim', 'Pesanan sedang dikirim', "Pesanan $k sedang dalam perjalanan ke alamatmu.", $riwayat],
            'Selesai'      => ['selesai', 'Pesanan selesai', "Pesanan $k telah selesai" . ($pickup ? ' (sudah diambil)' : ' (sudah diterima)') . ". Terima kasih! Kamu bisa memberi testimoni.", 'struk.php?id=' . $orderId],
            'Dibatalkan'   => ['batal', 'Pesanan dibatalkan', "Pesanan $k dibatalkan." . (!empty($o['cancel_reason']) ? ' Alasan: ' . $o['cancel_reason'] . '.' : '') . " Hubungi kami jika ada pertanyaan.", $riwayat],
            'Gagal Diproses' => ['batal', 'Pesanan gagal diproses', "Pesanan $k gagal diproses." . (!empty($o['cancel_reason']) ? ' Alasan: ' . $o['cancel_reason'] . '.' : '') . " Stok dikembalikan; hubungi kami untuk bantuan.", $riwayat],
        ];
        if (isset($map[$status])) {
            [$jenis, $judul, $pesan, $link] = $map[$status];
            shopNotifyOrder($pdo, (int)$o['id_user'], $orderId, $jenis, $judul, $pesan, $link);
        }
    } catch (Throwable $e) {
        error_log('Notifikasi status gagal: ' . $e->getMessage());
    }
}


/** Notifikasi untuk admin (mis. pesanan baru). Aman dipanggil: kegagalan hanya dicatat di log. */
function shopAdminNotify(PDO $pdo, ?int $orderId, string $jenis, string $judul, string $pesan, ?string $link = null): void
{
    try {
        $pdo->prepare('INSERT INTO admin_notifications (id_order, jenis, judul, pesan, link) VALUES (?,?,?,?,?)')
            ->execute([$orderId, $jenis, mb_substr($judul, 0, 150), mb_substr($pesan, 0, 500), $link]);
    } catch (Throwable $e) {
        error_log('Notifikasi admin gagal: ' . $e->getMessage());
    }
}

/** Beritahu admin bahwa ada pesanan baru dari pelanggan. */
function shopNotifyAdminNewOrder(PDO $pdo, int $orderId): void
{
    try {
        $st = $pdo->prepare('SELECT kode_pesanan, nama_penerima, total_bayar FROM orders WHERE id_order = ?');
        $st->execute([$orderId]);
        $o = $st->fetch();
        if (!$o) return;
        $total = 'Rp ' . number_format((float)$o['total_bayar'], 0, ',', '.');
        shopAdminNotify($pdo, $orderId, 'pesanan', 'Pesanan baru masuk',
            $o['nama_penerima'] . ' memesan ' . $o['kode_pesanan'] . ' senilai ' . $total . '. Segera proses pesanannya.',
            'pesanan_detail.php?id=' . $orderId);
    } catch (Throwable $e) {
        error_log('Notifikasi pesanan baru gagal: ' . $e->getMessage());
    }
}

/** Kirim notifikasi promo ke semua pelanggan (dipanggil saat admin mengaktifkan/mengubah promo produk). */
function shopPromoBroadcast(PDO $pdo, string $namaProduk, float $persen, float $hargaPromo, float $hargaAsli): void
{
    try {
        $p = rtrim(rtrim(number_format($persen, 2, '.', ''), '0'), '.');
        $judul = 'Promo baru: ' . mb_substr($namaProduk, 0, 90);
        $pesan = $namaProduk . ' diskon ' . $p . '%! Dari Rp ' . number_format($hargaAsli, 0, ',', '.') . ' jadi Rp ' . number_format($hargaPromo, 0, ',', '.') . '. Yuk cek sekarang.';
        $pdo->prepare("INSERT INTO notifications (id_user, id_order, jenis, judul, pesan, link)
                       SELECT id_user, NULL, 'promo', ?, ?, 'katalog.php' FROM `user`")
            ->execute([mb_substr($judul, 0, 150), mb_substr($pesan, 0, 500)]);
    } catch (Throwable $e) {
        error_log('Broadcast promo gagal: ' . $e->getMessage());
    }
}


/** Beritahu pelanggan bahwa pembayaran dikonfirmasi / ditolak admin. */
function shopPaymentStatusNotify(PDO $pdo, int $orderId, string $status): void
{
    if (!in_array($status, ['Lunas', 'Gagal'], true)) return;
    try {
        $st = $pdo->prepare('SELECT id_user, kode_pesanan FROM orders WHERE id_order = ?');
        $st->execute([$orderId]);
        $o = $st->fetch();
        if (!$o) return;
        $judul = $status === 'Lunas' ? 'Pembayaran dikonfirmasi' : 'Pembayaran belum terverifikasi';
        $pesan = $status === 'Lunas'
            ? 'Pembayaran pesanan ' . $o['kode_pesanan'] . ' sudah kami terima. Pesananmu segera diproses.'
            : 'Pembayaran pesanan ' . $o['kode_pesanan'] . ' belum dapat kami verifikasi. Cek kembali bukti pembayaranmu atau hubungi kami.';
        shopNotifyOrder($pdo, (int)$o['id_user'], $orderId, $status === 'Lunas' ? 'pembayaran' : 'pembayaran_gagal', $judul, $pesan,
            $status === 'Lunas' ? 'user/riwayat_pesanan.php#order-' . $orderId : 'bayar.php?id=' . $orderId);
    } catch (Throwable $e) { error_log('Notif pembayaran gagal: ' . $e->getMessage()); }
}


/* ========================================================================== */
/* Pusat notifikasi pelanggan: kategori, tautan aman, query, pengumuman admin  */
/* ========================================================================== */

/** Kategori yang dikenal pusat notifikasi (kunci => label). */
const SHOP_NOTIF_KATEGORI = [
    'pesanan'    => 'Pesanan',
    'pembayaran' => 'Pembayaran',
    'promo'      => 'Promo',
    'toko'       => 'Informasi Toko',
    'menu'       => 'Update Menu',
];
/** Kategori yang boleh dipilih admin pada pengumuman. */
const SHOP_ANNOUNCE_KATEGORI = ['toko', 'promo', 'menu'];
/** jenis notifikasi => kategori. jenis yang tidak terdaftar dianggap 'pesanan'. */
const SHOP_NOTIF_JENIS_KATEGORI = [
    'pembayaran' => 'pembayaran', 'pembayaran_gagal' => 'pembayaran', 'pembayaran_bukti' => 'pembayaran',
    'promo' => 'promo', 'toko' => 'toko', 'menu' => 'menu',
];

function shopNotifKategori(string $jenis): string
{
    return SHOP_NOTIF_JENIS_KATEGORI[$jenis] ?? 'pesanan';
}

/**
 * Tautan tujuan notifikasi: HANYA halaman .php internal aplikasi (relatif terhadap root), tanpa skema/host,
 * tanpa "..", tanpa folder admin. Mengembalikan null bila tidak aman. Dipakai saat menyimpan DAN saat menampilkan.
 */
function shopSafeInternalLink(?string $link): ?string
{
    $link = trim((string)$link);
    if ($link === '' || strlen($link) > 255) return null;
    if (preg_match('#^(?:[a-z][a-z0-9+.\-]*:|//|/|\\\\)#i', $link)) return null;
    if (str_contains($link, '..') || preg_match('/[\x00-\x1f\x7f\\\\]/', $link)) return null;
    if (str_starts_with($link, 'admin/') || str_starts_with($link, 'includes/') || str_starts_with($link, 'tools/')) return null;
    if (!preg_match('#^[A-Za-z0-9_\-./]+\.php(?:\?[A-Za-z0-9_=&%.+\-]*)?(?:\#[A-Za-z0-9_\-]*)?$#', $link)) return null;
    return $link;
}

/** Potongan WHERE untuk filter kategori. Mengisi $params. Kategori tak dikenal / kosong = semua. */
function shopNotifKategoriWhere(string $kategori, array &$params): string
{
    if (!isset(SHOP_NOTIF_KATEGORI[$kategori])) return '';
    if ($kategori === 'pesanan') {
        $grouped = array_keys(SHOP_NOTIF_JENIS_KATEGORI);
        $params = array_merge($params, $grouped);
        return ' AND jenis NOT IN (' . implode(',', array_fill(0, count($grouped), '?')) . ')';
    }
    $jenis = [];
    foreach (SHOP_NOTIF_JENIS_KATEGORI as $j => $k) { if ($k === $kategori) $jenis[] = $j; }
    $params = array_merge($params, $jenis);
    return ' AND jenis IN (' . implode(',', array_fill(0, count($jenis), '?')) . ')';
}

/** Bentuk baris notifikasi untuk API/halaman (tautan disaring, kategori dihitung). */
function shopNotifPresent(array $r): array
{
    $kat = shopNotifKategori((string)$r['jenis']);
    return [
        'id' => (int)$r['id'], 'jenis' => (string)$r['jenis'], 'kategori' => $kat, 'kategori_label' => SHOP_NOTIF_KATEGORI[$kat],
        'judul' => (string)$r['judul'], 'pesan' => (string)$r['pesan'], 'link' => shopSafeInternalLink($r['link'] ?? null),
        'dibaca' => (int)$r['dibaca'], 'created_at' => (string)$r['created_at'],
    ];
}

/** Daftar notifikasi milik SATU pelanggan. $opt: kategori, status (all|unread), limit (1..50), offset. */
function shopNotifList(PDO $pdo, int $userId, array $opt = []): array
{
    $limit = max(1, min(50, (int)($opt['limit'] ?? 20)));
    $offset = max(0, (int)($opt['offset'] ?? 0));
    $params = [$userId];
    $sql = 'SELECT id, jenis, judul, pesan, link, dibaca, created_at FROM notifications WHERE id_user = ?';
    if (($opt['status'] ?? 'all') === 'unread') $sql .= ' AND dibaca = 0';
    $sql .= shopNotifKategoriWhere((string)($opt['kategori'] ?? ''), $params);
    $sql .= ' ORDER BY created_at DESC, id DESC LIMIT ' . ($limit + 1) . ' OFFSET ' . $offset;
    $st = $pdo->prepare($sql);
    $st->execute($params);
    $rows = $st->fetchAll();
    $more = count($rows) > $limit;
    if ($more) array_pop($rows);
    return ['items' => array_map('shopNotifPresent', $rows), 'has_more' => $more];
}

/** Jumlah belum dibaca (total + per kategori). Satu query terindeks (id_user, dibaca). */
function shopNotifCounts(PDO $pdo, int $userId): array
{
    $st = $pdo->prepare('SELECT jenis, COUNT(*) c FROM notifications WHERE id_user = ? AND dibaca = 0 GROUP BY jenis');
    $st->execute([$userId]);
    $per = array_fill_keys(array_keys(SHOP_NOTIF_KATEGORI), 0);
    $total = 0;
    foreach ($st->fetchAll() as $r) { $per[shopNotifKategori((string)$r['jenis'])] += (int)$r['c']; $total += (int)$r['c']; }
    return ['unread' => $total, 'per_kategori' => $per];
}

/**
 * Polling ringan: jumlah belum dibaca + penanda notifikasi belum dibaca terbaru (last_at).
 * Bila $since (penanda dari poll sebelumnya) diberikan, kembalikan maks. 5 notifikasi belum dibaca yang LEBIH BARU darinya
 * (untuk toast). Tanpa $since tidak ada item (mencegah banjir toast saat halaman dibuka).
 */
function shopNotifPoll(PDO $pdo, int $userId, ?string $since = null): array
{
    $st = $pdo->prepare('SELECT COUNT(*) c, MAX(created_at) m FROM notifications WHERE id_user = ? AND dibaca = 0');
    $st->execute([$userId]);
    $r = $st->fetch();
    $out = ['unread' => (int)($r['c'] ?? 0), 'last_at' => (string)($r['m'] ?? ''), 'items' => []];
    if ($since !== null && $since !== '' && preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $since) && $out['last_at'] !== '' && $out['last_at'] > $since) {
        $q = $pdo->prepare('SELECT id, jenis, judul, pesan, link, dibaca, created_at FROM notifications WHERE id_user = ? AND dibaca = 0 AND created_at > ? ORDER BY created_at ASC, id ASC LIMIT 5');
        $q->execute([$userId, $since]);
        $out['items'] = array_map('shopNotifPresent', $q->fetchAll());
    }
    return $out;
}

/** Tandai dibaca. $ids kosong/null = semua milik pelanggan. Mengembalikan jumlah baris yang berubah. */
function shopNotifMarkRead(PDO $pdo, int $userId, ?array $ids = null): int
{
    if ($ids === null) {
        $st = $pdo->prepare('UPDATE notifications SET dibaca = 1 WHERE id_user = ? AND dibaca = 0');
        $st->execute([$userId]);
        return $st->rowCount();
    }
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids), fn($i) => $i > 0)));
    if (!$ids) return 0;
    $st = $pdo->prepare('UPDATE notifications SET dibaca = 1 WHERE id_user = ? AND dibaca = 0 AND id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')');
    $st->execute(array_merge([$userId], $ids));
    return $st->rowCount();
}

/** Hapus satu notifikasi milik pelanggan. */
function shopNotifDelete(PDO $pdo, int $userId, int $id): int
{
    $st = $pdo->prepare('DELETE FROM notifications WHERE id = ? AND id_user = ?');
    $st->execute([$id, $userId]);
    return $st->rowCount();
}

/** Hapus SEMUA notifikasi milik pelanggan. */
function shopNotifClear(PDO $pdo, int $userId): int
{
    $st = $pdo->prepare('DELETE FROM notifications WHERE id_user = ?');
    $st->execute([$userId]);
    return $st->rowCount();
}

/* ------------------------------ Pengumuman admin ------------------------------ */

function shopAnnouncementHash(array $a): string
{
    return md5(implode("\x1f", [(string)$a['kategori'], (string)$a['judul'], (string)$a['isi'], (string)($a['link'] ?? '')]));
}

/**
 * Terbitkan pengumuman ke pusat notifikasi pelanggan TANPA menggandakan kiriman:
 *  - Satu pelanggan maksimal satu notifikasi per pengumuman (UNIQUE id_user+id_pengumuman).
 *  - Penerbitan pertama: dikirim ke semua pelanggan aktif.
 *  - Terbit ulang/ubah isi: teks notifikasi yang sudah terkirim ikut diperbarui di tempat; tidak ada baris baru dan
 *    tidak ada yang ditandai belum dibaca lagi, kecuali $renotify = true (admin sengaja memberi tahu ulang) —
 *    saat itu notifikasi muncul lagi sebagai belum dibaca dan pelanggan yang sempat menghapusnya mendapat kembali.
 *  - Isi identik dengan kiriman terakhir (hash sama) tidak melakukan apa pun, kecuali $force = true.
 * @return array{ok:bool,sent:int,refreshed:int,message:string}
 */
function shopAnnouncementPublish(PDO $pdo, int $id, ?int $adminId = null, bool $renotify = false, bool $force = false): array
{
    $own = !$pdo->inTransaction();
    try {
        if ($own) $pdo->beginTransaction();
        $st = $pdo->prepare('SELECT * FROM announcements WHERE id = ? FOR UPDATE');
        $st->execute([$id]);
        $a = $st->fetch();
        if (!$a) { if ($own) $pdo->rollBack(); return ['ok' => false, 'sent' => 0, 'refreshed' => 0, 'message' => 'Pengumuman tidak ditemukan.']; }
        if (!isset(SHOP_NOTIF_KATEGORI[$a['kategori']]) || !in_array($a['kategori'], SHOP_ANNOUNCE_KATEGORI, true)) {
            if ($own) $pdo->rollBack();
            return ['ok' => false, 'sent' => 0, 'refreshed' => 0, 'message' => 'Kategori pengumuman tidak valid.'];
        }
        $link = shopSafeInternalLink($a['link'] ?? null);
        $a['link'] = $link;
        $hash = shopAnnouncementHash($a);
        $firstSend = $a['dikirim_at'] === null;
        if (!$firstSend && !$force && !$renotify && $a['konten_hash'] === $hash && $a['status'] === 'terbit') {
            if ($own) $pdo->rollBack();
            return ['ok' => true, 'sent' => 0, 'refreshed' => 0, 'message' => 'Tidak ada perubahan; tidak ada notifikasi baru yang dikirim.'];
        }

        $judul = mb_substr((string)$a['judul'], 0, 150);
        $isi = mb_substr((string)$a['isi'], 0, 500);
        $kat = (string)$a['kategori'];

        // Perbarui teks pada notifikasi yang sudah terkirim (tanpa menambah baris).
        $refreshed = 0;
        if (!$firstSend) {
            $sql = 'UPDATE notifications SET jenis = ?, judul = ?, pesan = ?, link = ?' . ($renotify ? ', dibaca = 0, created_at = NOW()' : '') . ' WHERE id_pengumuman = ?';
            $u = $pdo->prepare($sql);
            $u->execute([$kat, $judul, $isi, $link, $id]);
            $refreshed = $u->rowCount();
        }

        // Kirim ke pelanggan aktif yang belum punya notifikasi ini (penerbitan pertama, atau pemberitahuan ulang).
        $sent = 0;
        if ($firstSend || $renotify) {
            $active = shopColumnExists($pdo, 'user', 'status') ? " AND COALESCE(u.status, 'aktif') = 'aktif'" : '';
            $ins = $pdo->prepare('INSERT INTO notifications (id_user, id_order, jenis, judul, pesan, link, dibaca, id_pengumuman)
                                  SELECT u.id_user, NULL, ?, ?, ?, ?, 0, ? FROM `user` u
                                  WHERE NOT EXISTS (SELECT 1 FROM notifications n WHERE n.id_user = u.id_user AND n.id_pengumuman = ?)' . $active);
            $ins->execute([$kat, $judul, $isi, $link, $id, $id]);
            $sent = $ins->rowCount();
        }

        $cnt = $pdo->prepare('SELECT COUNT(*) FROM notifications WHERE id_pengumuman = ?');
        $cnt->execute([$id]);
        $pdo->prepare("UPDATE announcements SET status = 'terbit', konten_hash = ?, jumlah_terkirim = ?, terbit_at = COALESCE(terbit_at, NOW()), dikirim_at = NOW(), diubah_oleh = ?, updated_at = NOW() WHERE id = ?")
            ->execute([$hash, (int)$cnt->fetchColumn(), $adminId, $id]);
        if ($own) $pdo->commit();
        return ['ok' => true, 'sent' => $sent, 'refreshed' => $refreshed,
                'message' => $firstSend ? "Pengumuman diterbitkan ke $sent pelanggan." : ($renotify ? "Pemberitahuan ulang: $sent notifikasi dibuat, $refreshed diperbarui." : "Isi pengumuman diperbarui pada $refreshed notifikasi yang sudah terkirim (tanpa pemberitahuan ulang).")];
    } catch (Throwable $e) {
        if ($own && $pdo->inTransaction()) $pdo->rollBack();
        error_log('Terbitkan pengumuman gagal: ' . $e->getMessage());
        return ['ok' => false, 'sent' => 0, 'refreshed' => 0, 'message' => 'Pengumuman gagal diterbitkan karena gangguan sistem.'];
    }
}

/**
 * Pengumuman otomatis (mis. 'toko-operasional', 'menu-baru-12'): buat bila belum ada (berdasarkan kunci), lalu terbitkan.
 * Mengembalikan hasil shopAnnouncementPublish atau null bila tabel belum ada (migrasi belum dijalankan).
 */
function shopAnnouncementAuto(PDO $pdo, string $kunci, string $kategori, string $judul, string $isi, ?string $link, bool $renotify = false, bool $force = false): ?array
{
    try {
        if (!shopHasTable($pdo, 'announcements') || !in_array($kategori, SHOP_ANNOUNCE_KATEGORI, true)) return null;
        $link = shopSafeInternalLink($link);
        $st = $pdo->prepare('SELECT id FROM announcements WHERE kunci = ?');
        $st->execute([$kunci]);
        $id = (int)$st->fetchColumn();
        if ($id > 0) {
            $pdo->prepare("UPDATE announcements SET kategori = ?, judul = ?, isi = ?, link = ?, updated_at = NOW() WHERE id = ?")
                ->execute([$kategori, mb_substr($judul, 0, 150), mb_substr($isi, 0, 500), $link, $id]);
        } else {
            $pdo->prepare("INSERT INTO announcements (kunci, kategori, judul, isi, link, status) VALUES (?,?,?,?,?, 'draft')")
                ->execute([$kunci, $kategori, mb_substr($judul, 0, 150), mb_substr($isi, 0, 500), $link]);
            $id = (int)$pdo->lastInsertId();
        }
        return shopAnnouncementPublish($pdo, $id, isset($_SESSION['admin_id']) ? (int)$_SESSION['admin_id'] : null, $renotify, $force);
    } catch (Throwable $e) {
        error_log('Pengumuman otomatis gagal: ' . $e->getMessage());
        return null;
    }
}

/* ------------------------- Pemicu otomatis (tidak spam) ------------------------- */

/**
 * Informasi operasional toko berubah (jam, hari khusus, buka/tutup sementara). Hanya mengirim bila KEADAAN jadwal
 * benar-benar berbeda dari yang terakhir diumumkan (sidik jari disimpan di app_settings 'notif_state_toko').
 */
function shopStoreInfoNotify(PDO $pdo, string $judul, string $isi): void
{
    try {
        if (!function_exists('storeLoadWeekly') || !shopHasTable($pdo, 'app_settings')) return;
        $now = storeNow();
        $S = storeSettings($pdo);
        $state = md5(json_encode([
            storeLoadWeekly($pdo), storeLoadBreakfastWeekly($pdo), storeLoadSpecials($pdo, $now, 45),
            [$S['override_mode'] ?? '', $S['override_until'] ?? '', $S['override_note'] ?? ''],
        ], JSON_UNESCAPED_UNICODE));
        $st = $pdo->prepare("SELECT v FROM app_settings WHERE k = 'notif_state_toko'");
        $st->execute();
        $prev = $st->fetchColumn();
        if ($prev === $state) return;                      // tidak ada perubahan nyata -> tidak ada notifikasi
        $r = shopAnnouncementAuto($pdo, 'toko-operasional', 'toko', $judul, $isi, 'user/kontakkami.php', true, true);
        if ($r !== null && $r['ok']) {
            $pdo->prepare("INSERT INTO app_settings (k, v) VALUES ('notif_state_toko', ?) ON DUPLICATE KEY UPDATE v = VALUES(v)")->execute([$state]);
        }
    } catch (Throwable $e) {
        error_log('Notifikasi info toko gagal: ' . $e->getMessage());
    }
}

/** Menu baru tersedia: satu kali per produk (kunci menu-baru-ID), dikirim ke semua pelanggan aktif. */
function shopMenuNewNotify(PDO $pdo, int $productId, string $name): void
{
    if ($productId <= 0 || trim($name) === '') return;
    shopAnnouncementAuto($pdo, 'menu-baru-' . $productId, 'menu', 'Menu baru: ' . mb_substr($name, 0, 100),
        $name . ' kini tersedia di Djakarta Parfum. Yuk coba!', 'detail_menu.php?id=' . $productId);
}

/**
 * Menu favorit kembali tersedia / sedang tidak tersedia — hanya untuk pelanggan yang memfavoritkan produk itu,
 * dan tidak diulang dalam 24 jam untuk produk yang sama.
 */
function shopMenuAvailabilityNotify(PDO $pdo, int $productId, string $name, bool $available): void
{
    if ($productId <= 0 || trim($name) === '') return;
    try {
        $link = 'detail_menu.php?id=' . $productId;
        $judul = $available ? 'Menu favoritmu tersedia lagi' : 'Menu favoritmu sedang tidak tersedia';
        $pesan = $available ? $name . ' sudah tersedia lagi. Yuk pesan sebelum habis.'
                            : $name . ' sedang tidak tersedia untuk sementara. Kami kabari lagi saat sudah tersedia.';
        $pdo->prepare("INSERT INTO notifications (id_user, id_order, jenis, judul, pesan, link, dibaca)
                       SELECT w.id_user, NULL, 'menu', ?, ?, ?, 0 FROM wishlist w
                       WHERE w.id_produk = ? AND NOT EXISTS (
                           SELECT 1 FROM notifications n WHERE n.id_user = w.id_user AND n.jenis = 'menu' AND n.link = ? AND n.created_at > (NOW() - INTERVAL 1 DAY))")
            ->execute([mb_substr($judul, 0, 150), mb_substr($pesan, 0, 500), $link, $productId, $link]);
    } catch (Throwable $e) {
        error_log('Notifikasi ketersediaan menu gagal: ' . $e->getMessage());
    }
}

/** Dipanggil setelah stok berubah manual: hanya saat stok melintasi 0 pada produk aktif & tersedia. */
function shopStockAvailabilityNotify(PDO $pdo, int $productId, int $before, int $after): void
{
    if (!(($before <= 0 && $after > 0) || ($before > 0 && $after <= 0))) return;
    try {
        $st = $pdo->prepare('SELECT nama, is_active, tersedia FROM products WHERE id = ?');
        $st->execute([$productId]);
        $p = $st->fetch();
        if ($p && (int)$p['is_active'] === 1 && (int)$p['tersedia'] === 1) shopMenuAvailabilityNotify($pdo, $productId, (string)$p['nama'], $after > 0);
    } catch (Throwable $e) {
        error_log('Notifikasi stok gagal: ' . $e->getMessage());
    }
}
