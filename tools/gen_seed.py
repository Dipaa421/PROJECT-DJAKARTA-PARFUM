# -*- coding: utf-8 -*-
"""Menghasilkan database/seed_djakarta_parfum.sql (taksonomi resmi) dan database/seed_demo.sql (DATA DEMO) dari tools/demo_data.py."""
import os, random, subprocess, datetime
import demo_data as D
ROOT = os.path.join(os.path.dirname(__file__), '..')
q = lambda s: 'NULL' if s is None else "'" + str(s).replace('\\', '\\\\').replace("'", "''") + "'"
DEMO_PW = 'Demo#2026'
pwhash = subprocess.check_output(['php', '-r', 'echo password_hash("%s", PASSWORD_DEFAULT);' % DEMO_PW]).decode()

# ================= SEED RESMI (taksonomi, bukan data demo) =================
L = ["-- SEED RESMI DJAKARTA PARFUM: kategori, brand dasar, keluarga aroma, koleksi, pengaturan toko.",
     "-- Bukan data demo; tidak ada produk/harga/stok. Idempoten. Jalankan setelah djakarta_parfum_install.sql.", "SET NAMES utf8mb4;"]
for i, (n, d, img) in enumerate(D.CATEGORIES, 1):
    L.append(f"INSERT INTO categories (nama, slug, deskripsi, gambar, is_active, urutan) SELECT {q(n)},{q(D.slug(n))},{q(d)},{q(img)},1,{i} FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM categories WHERE nama={q(n)});")
    L.append(f"UPDATE categories SET slug={q(D.slug(n))}, deskripsi={q(d)}, gambar={q(img)} WHERE nama={q(n)} AND (gambar IS NULL OR gambar='' OR gambar LIKE 'dp-%');")
OFFICIAL_BRANDS = D.BRANDS[:4]
for i, (n, d, tag, key) in enumerate(OFFICIAL_BRANDS, 1):
    L.append(f"INSERT INTO brands (nama,slug,deskripsi,tagline,banner,is_active,urutan) VALUES ({q(n)},{q(D.slug(n))},{q(d)},{q(tag)},{q('dp-brand-'+key+'.jpg')},1,{i}) ON DUPLICATE KEY UPDATE deskripsi=VALUES(deskripsi), tagline=VALUES(tagline), banner=VALUES(banner);")
for i, (n, d, kar, key) in enumerate(D.SCENTS, 1):
    L.append(f"INSERT INTO scent_families (nama,slug,deskripsi,karakter,gambar,is_active,urutan) VALUES ({q(n)},{q(D.slug(n))},{q(d)},{q(kar)},{q('dp-aroma-'+key+'.jpg')},1,{i}) ON DUPLICATE KEY UPDATE deskripsi=VALUES(deskripsi), karakter=VALUES(karakter), gambar=VALUES(gambar);")
for i, c in enumerate(D.COLLECTIONS, 1):
    L.append(f"INSERT IGNORE INTO collections (nama,slug,is_active,urutan) VALUES ({q(c)},{q(D.slug(c))},1,{i});")
L.append("DELETE FROM app_settings WHERE k IN ('store_name','store_hours_text');")
L.append("INSERT INTO app_settings (k,v) VALUES ('store_name','Djakarta Parfum'),('store_hours_text','Setiap hari, 10.00 – 22.00 WIB');")
open(os.path.join(ROOT, 'database/seed_djakarta_parfum.sql'), 'w', encoding='utf-8').write("\n".join(L) + "\n")

# ================= SEED DEMO =================
R = random.Random(2026)
S = ["-- =====================================================================",
     "-- SEED DATA DEMO DJAKARTA PARFUM — SEMUA DATA DI SINI ADALAH DEMONSTRASI (is_demo=1), BUKAN DATA BISNIS.",
     "-- Harga, stok, ulasan, pelanggan, dan transaksi adalah contoh. Produk memakai ilustrasi (bukan foto resmi merek).",
     "-- Nama merek nyata dipakai hanya sebagai referensi aroma 'terinspirasi'; tidak ada klaim original/afiliasi.",
     "-- Bersihkan dengan: php database/backup.php && php database/clear_demo.php --yes",
     "-- Akun pelanggan demo: lihat docs/AKUN-DEMO.md. Jalankan setelah seed_djakarta_parfum.sql.",
     "-- =====================================================================", "SET NAMES utf8mb4;", "SET FOREIGN_KEY_CHECKS=0;"]
for (n, d, tag, key) in D.BRANDS[4:]:
    S.append(f"INSERT INTO brands (nama,slug,deskripsi,tagline,banner,is_active,urutan) VALUES ({q(n)},{q(D.slug(n))},{q(d)},{q(tag)},{q('dp-brand-'+key+'.jpg')},1,{D.BRANDS.index((n,d,tag,key))+1}) ON DUPLICATE KEY UPDATE deskripsi=VALUES(deskripsi), banner=VALUES(banner);")
bid = lambda n: f"(SELECT id FROM brands WHERE slug={q(D.slug(n))})"
cid = lambda n: f"(SELECT id FROM categories WHERE nama={q(n)} LIMIT 1)"
pid = lambda n: f"(SELECT id FROM products WHERE nama={q(n)} AND is_demo=1 LIMIT 1)"
NOW = datetime.datetime(2026, 12, 16, 9, 0, 0)

SKU_N = 0
variants_index = {}   # nama -> list of dict
for p in D.PRODUCTS:
    code = ''.join(w[0] for w in p['nama'].replace('-', ' ').split() if w[0].isalnum()).upper()[:5] + str(sum(map(ord, p['slug'])) % 90 + 10)
    promo = p['promo']; img = f"dp-p-{p['slug']}.jpg"
    pm = f"promo_aktif=1, promo_persen={promo}, promo_mulai='2026-12-01 00:00:00', promo_berakhir='2027-01-31 23:59:59'" if promo else "promo_aktif=0"
    S.append(f"-- {p['nama']}")
    S.append(f"INSERT INTO products (nama,harga,stok,gambar,deskripsi,is_active,tersedia,stok_minimum,category_id,brand_id,format_jual,concentration,notes_aroma,tester_tersedia,is_best_seller,is_new_arrival,is_recommended,catatan_internal,is_demo,promo_aktif,promo_persen,promo_mulai,promo_berakhir) "
             f"SELECT {q(p['nama'])},0,0,{q(img)},{q(p['desc'])},1,1,{5 if p['fmt']=='botol' else 3},{cid(p['kat'])},{bid(p['brand'])},{q(p['fmt'])},{q(p['conc'])},{q(p['notes'])},{p['tester']},{p['flags'][0]},{p['flags'][1]},{p['flags'][2]},'DATA DEMO — ilustrasi, harga/stok contoh.',1,"
             f"{1 if promo else 0},{promo},{q('2026-12-01 00:00:00') if promo else 'NULL'},{q('2027-01-31 23:59:59') if promo else 'NULL'} FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM products WHERE nama={q(p['nama'])} AND is_demo=1);")
    S.append(f"INSERT INTO product_images (product_id,image_path,alt_text,urutan) SELECT {pid(p['nama'])},{q('dp-p-'+p['slug']+'-2.jpg')},{q('Ilustrasi '+p['nama']+' — komposisi kedua (demo)')},1 FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM product_images WHERE product_id={pid(p['nama'])});")
    for a in p['aud']: S.append(f"INSERT IGNORE INTO product_audiences (product_id,audience) VALUES ({pid(p['nama'])},{q(a)});")
    for s_ in p['scents']: S.append(f"INSERT IGNORE INTO product_scents (product_id,scent_id) SELECT {pid(p['nama'])},id FROM scent_families WHERE slug={q(D.slug(s_))};")
    for c in p['cols']: S.append(f"INSERT IGNORE INTO product_collections (product_id,collection_id) SELECT {pid(p['nama'])},id FROM collections WHERE slug={q(D.slug(c))};")
    vs = []; v = p['var']; order = 0
    def addv(sku, vol, solv, tier, harga, stok, unit, label=None):
        global order
        order += 1
        vs.append(dict(sku=sku, vol=vol, solv=solv, tier=tier, harga=harga, stok=stok, unit=unit))
        S.append(f"INSERT IGNORE INTO product_variants (product_id,sku,label,volume_ml,solvent_type,concentration_tier,harga,stok,stock_unit,is_active,urutan) VALUES ({pid(p['nama'])},{q(sku)},{q(label or (str(vol)+' ml' if vol else 'Paket'))},{vol if vol else 'NULL'},{q(solv)},{q(tier)},{harga},{stok},{q(unit)},1,{order});")
    if v[0] == 'botol':
        for ml, h, st in v[1]: addv(f"{code}-{ml}", ml, None, None, h, st, 'pcs')
    elif v[0] == 'paket':
        addv(f"{code}-PKT", None, None, None, v[1], v[2], 'pcs', 'Paket')
    else:
        _, solvm, tierm, rows = v
        for ml, h, st in rows:
            solvents = {'both': ['alcohol', 'non_alcohol'], 'alcohol_only': ['alcohol'], 'non_alcohol_only': ['non_alcohol'], 'none': [None]}[solvm]
            tiers = [None] if tierm == 'none' else ['Regular', 'Strong/Premium']
            for sv in solvents:
                for tr in tiers:
                    price = h + (int(h * .15 // 1000 * 1000) if sv == 'non_alcohol' and solvm == 'both' else 0) + (int(h * .25 // 1000 * 1000) if tr == 'Strong/Premium' else 0)
                    suffix = ('AL' if sv == 'alcohol' else 'NA' if sv == 'non_alcohol' else '') + ('S' if tr == 'Strong/Premium' else 'R' if tr else '')
                    stock_ml = st if (sv != 'non_alcohol' and tr != 'Strong/Premium') else max(0, st // 2)
                    addv(f"{code}-{ml}{('-' + suffix) if suffix else ''}", ml, sv, tr, price, stock_ml, 'ml')
    variants_index[p['nama']] = vs
    S.append(f"UPDATE products p SET p.harga=(SELECT MIN(v.harga) FROM product_variants v WHERE v.product_id=p.id AND v.is_active=1), p.stok=(SELECT COALESCE(SUM(IF(v.stock_unit='ml', FLOOR(v.stok/GREATEST(COALESCE(v.volume_ml,1),1)), v.stok)),0) FROM product_variants v WHERE v.product_id=p.id AND v.is_active=1) WHERE p.id={pid(p['nama'])};")

# opsi tambahan Gift Set
for gname in ['Gift Set Mykonos Duo', 'Gift Set Her Elegance']:
    S.append(f"INSERT IGNORE INTO product_options (product_id,option_group,option_value,price_delta) SELECT {pid(gname)},'Kemasan Hadiah','Kotak hadiah',15000 FROM DUAL;")
    S.append(f"INSERT IGNORE INTO product_options (product_id,option_group,option_value,price_delta) SELECT {pid(gname)},'Kemasan Hadiah','Wrapping premium',25000 FROM DUAL;")
    S.append(f"INSERT IGNORE INTO product_option_groups (product_id,option_group,is_required,is_multi,group_order) SELECT {pid(gname)},'Kemasan Hadiah',0,0,1 FROM DUAL;")

# ---------- pelanggan, alamat ----------
CUST = [('Aulia Rahmawati','demo_aulia','081300000001','Jl. Melati No. 12, Kebayoran Baru','Jakarta Selatan','12120'),
        ('Budi Santoso','demo_budi','081300000002','Jl. Kenanga No. 5, Tebet','Jakarta Selatan','12810'),
        ('Citra Dewi','demo_citra','081300000003','Jl. Anggrek No. 33, Kelapa Gading','Jakarta Utara','14240'),
        ('Dimas Pratama','demo_dimas','081300000004','Jl. Cempaka No. 8, Cakung','Jakarta Timur','13910'),
        ('Eka Putri','demo_eka','081300000005','Jl. Mawar No. 21, Kemayoran','Jakarta Pusat','10620'),
        ('Fajar Nugroho','demo_fajar','081300000006','Jl. Flamboyan No. 3, Grogol','Jakarta Barat','11450'),
        ('Gita Lestari','demo_gita','081300000007','Jl. Dahlia No. 17, Pasar Minggu','Jakarta Selatan','12520'),
        ('Hendra Wijaya','demo_hendra','081300000008','Jl. Teratai No. 9, Pulo Gadung','Jakarta Timur','13260')]
for i, (n, u, hp, al, kota, pos) in enumerate(CUST):
    S.append(f"INSERT INTO user (nama,alamat,username,password,email,no_hp,status,created_at,is_demo) SELECT {q(n)},{q(al+', '+kota)},{q(u)},{q(pwhash)},{q(u+'@demo.example')},{q(hp)},'aktif',{q((NOW-datetime.timedelta(days=90-i*7)).strftime('%Y-%m-%d %H:%M:%S'))},1 FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM user WHERE username={q(u)});")
    S.append(f"INSERT INTO user_addresses (user_id,label,penerima,no_hp,alamat,kota,kode_pos,is_default,is_demo) SELECT id_user,'Rumah',{q(n)},{q(hp)},{q(al)},{q(kota)},{q(pos)},1,1 FROM user WHERE username={q(u)} AND NOT EXISTS (SELECT 1 FROM user_addresses a JOIN user x ON x.id_user=a.user_id WHERE x.username={q(u)});")
    if i % 2 == 0:
        S.append(f"INSERT INTO user_addresses (user_id,label,penerima,no_hp,alamat,kota,kode_pos,is_default,is_demo) SELECT id_user,'Kantor',{q(n)},{q(hp)},{q('Gedung Contoh Lt. 5, Jl. Jend. Sudirman Kav. '+str(10+i))},'Jakarta Pusat','10220',0,1 FROM user WHERE username={q(u)} AND (SELECT COUNT(*) FROM user_addresses a JOIN user x ON x.id_user=a.user_id WHERE x.username={q(u)})=1;")

# ---------- voucher ----------
for kode, nama, jenis, nilai, mn, mx in [('DEMOHEMAT10', 'Diskon 10% (demo)', 'persen', 10, 100000, 50000), ('DEMOONGKIR', 'Potongan Rp15.000 (demo)', 'nominal', 15000, 150000, None), ('DEMOWELCOME', 'Selamat datang 5% (demo)', 'persen', 5, 0, 25000)]:
    S.append(f"INSERT INTO vouchers (kode,nama,deskripsi,jenis,nilai,min_transaksi,maks_potongan,kuota,batas_per_user,terpakai,mulai_at,berakhir_at,aktif,is_demo) SELECT {q(kode)},{q(nama)},'Voucher DEMO untuk pengujian.',{q(jenis)},{nilai},{mn},{q(mx) if mx else 'NULL'},100,2,0,'2026-11-01 00:00:00','2027-03-31 23:59:59',1,1 FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM vouchers WHERE kode={q(kode)});")

# ---------- pesanan demo (terhubung ke varian nyata) ----------
def price_of(pr, vv):
    return vv['harga'] if not pr['promo'] else int(round(vv['harga'] * (100 - pr['promo']) / 100))
ORDERS = [  # (cust idx, hari lalu, status, bayar, [(produk,idx_varian,qty)], pengiriman, voucher)
 (0, 62, 'Selesai', 'QRIS', [('Mykonos XOXO', 0, 1), ('Body Mist Mykonos XOXO', 0, 1)], 'reguler', None),
 (1, 55, 'Selesai', 'COD', [('Mykonos Reflection', 1, 1)], 'reguler', None),
 (2, 48, 'Selesai', 'Transfer Bank', [('Flora Dream', 0, 1), ('Travel Flora Dream', 0, 2)], 'instan', 'DEMOHEMAT10'),
 (3, 40, 'Selesai', 'QRIS', [('Sauvage Dior - Refill Inspirasi', 2, 2)], 'reguler', None),
 (4, 33, 'Selesai', 'E-Wallet', [('Gift Set Her Elegance', 0, 1)], 'reguler', None),
 (5, 27, 'Selesai', 'COD', [('Bro n Sis Noir', 0, 1)], 'pickup', None),
 (6, 20, 'Selesai', 'QRIS', [('Cendana Super', 1, 1), ('Amber Minimal', 0, 1)], 'reguler', 'DEMOONGKIR'),
 (7, 14, 'Dikirim', 'Transfer Bank', [('Velixir Concordia', 3, 1), ('Velixir Poseidon', 1, 1)], 'reguler', None),
 (0, 9, 'Dikirim', 'QRIS', [('Mykonos Empire', 0, 1)], 'instan', None),
 (1, 6, 'Siap Diantar', 'COD', [('Dunhill Blue - Refill Inspirasi', 1, 1)], 'instan', None),
 (2, 4, 'Diproses', 'E-Wallet', [('Blush Vanilla - Refill', 4, 1)], 'reguler', None),
 (3, 3, 'Diproses', 'QRIS', [('Gift Set His Dark', 0, 1)], 'reguler', None),
 (4, 2, 'Menunggu', 'Transfer Bank', [('Senja Peony', 0, 1)], 'reguler', None),
 (5, 1, 'Menunggu', 'QRIS', [('Oud Silk', 0, 1)], 'reguler', None),
 (6, 12, 'Dibatalkan', 'QRIS', [('Kota Tua Jasmine', 0, 1)], 'reguler', None),
 (7, 5, 'Dibatalkan', 'COD', [('Travel Cendana Super', 0, 1)], 'pickup', None),
]
SHIP = {'reguler': ('Reguler (2-3 hari)', 15000, 'JNE Reguler'), 'instan': ('Instan (Same Day)', 25000, 'Kurir Instan'), 'pickup': ('Ambil di Toko', 0, None)}
byname = {p['nama']: p for p in D.PRODUCTS}
sales = {}
for oi, (ci, days, status, pay, items, ship, vch) in enumerate(ORDERS, 1):
    n, u, hp, al, kota, pos = CUST[ci]; dt = NOW - datetime.timedelta(days=days, hours=oi % 7); dts = dt.strftime('%Y-%m-%d %H:%M:%S')
    kode = f"DEMO{dt.strftime('%y%m%d')}{oi:03d}"
    lines = []; sub = 0
    for nm, vi, qty in items:
        p = byname[nm]; vv = variants_index[nm][min(vi, len(variants_index[nm]) - 1)]; hrg = price_of(p, vv); sub += hrg * qty; lines.append((nm, vv, hrg, qty))
        sales[nm] = sales.get(nm, 0) + (qty if status != 'Dibatalkan' else 0)
    lab, ong, kur = SHIP[ship]; disc = 0
    if vch == 'DEMOHEMAT10': disc = min(int(sub * .10), 50000)
    if vch == 'DEMOONGKIR': disc = 15000
    total = sub + ong - disc
    alamat = al + ', ' + kota + ' ' + pos if ship != 'pickup' else 'Ambil di toko Djakarta Parfum'
    tipe = 'pickup' if ship == 'pickup' else 'delivery'
    done = f"'{(dt+datetime.timedelta(days=3)).strftime('%Y-%m-%d %H:%M:%S')}'" if status == 'Selesai' else 'NULL'
    canc = f"'{(dt+datetime.timedelta(hours=5)).strftime('%Y-%m-%d %H:%M:%S')}'" if status == 'Dibatalkan' else 'NULL'
    S.append(f"INSERT INTO orders (id_user,kode_pesanan,nama_penerima,no_hp,alamat_pengiriman,metode_pengiriman,label_pengiriman,ongkir,metode_pembayaran,catatan,subtotal_produk,total_bayar,status,created_at,tipe_pesanan,stok_dikurangi,updated_at,completed_at,cancelled_at,cancel_reason,voucher_code,voucher_discount,is_demo) "
             f"SELECT id_user,{q(kode)},{q(n)},{q(hp)},{q(alamat)},{q(ship)},{q(lab)},{ong},{q(pay)},'Pesanan DEMO',{sub},{total},{q(status)},{q(dts)},{q(tipe)},{0 if status=='Dibatalkan' else 1},{q(dts)},{done},{canc},{q('Dibatalkan pelanggan (demo)') if status=='Dibatalkan' else 'NULL'},{q(vch)},{disc},1 FROM user WHERE username={q(u)} AND NOT EXISTS (SELECT 1 FROM orders WHERE kode_pesanan={q(kode)});")
    oid = f"(SELECT id_order FROM orders WHERE kode_pesanan={q(kode)})"
    for nm, vv, hrg, qty in lines:
        S.append(f"INSERT INTO order_items (id_order,id_produk,nama_produk,harga_satuan,qty,subtotal,id_variant,sku,varian_label,brand_nama,volume_ml,stok_dipotong,satuan_stok) SELECT {oid},{pid(nm)},{q(nm+' — '+(str(vv['vol'])+' ml' if vv['vol'] else 'Paket'))},{hrg},{qty},{hrg*qty},v.id,v.sku,v.label,(SELECT b.nama FROM products pr JOIN brands b ON b.id=pr.brand_id WHERE pr.id=v.product_id),v.volume_ml,{(vv['vol']*qty) if vv['unit']=='ml' else qty},v.stock_unit FROM product_variants v WHERE v.sku={q(vv['sku'])} AND NOT EXISTS (SELECT 1 FROM order_items WHERE id_order={oid} AND sku={q(vv['sku'])});")
    # riwayat status
    flow = ['Menunggu', 'Diproses', 'Siap Diantar', 'Dikirim', 'Selesai']; hist = ['Menunggu'] if status == 'Dibatalkan' else flow[:flow.index(status) + 1]
    if status == 'Dibatalkan': hist.append('Dibatalkan')
    prev = None
    for k, st in enumerate(hist):
        t = (dt + datetime.timedelta(hours=k * 6)).strftime('%Y-%m-%d %H:%M:%S')
        S.append(f"INSERT INTO order_status_history (order_id,status_lama,status_baru,oleh,catatan,created_at) SELECT {oid},{q(prev)},{q(st)},{q('pelanggan' if k==0 else 'admin')},{q('Pesanan dibuat (DEMO)' if k==0 else 'Status diperbarui (DEMO)')},{q(t)} FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM order_status_history WHERE order_id={oid} AND status_baru={q(st)});"); prev = st
    # pembayaran
    paid = status in ('Diproses', 'Siap Diantar', 'Dikirim', 'Selesai') or (status == 'Selesai')
    if pay == 'COD': paid = status == 'Selesai'
    pst = 'Lunas' if paid else ('Gagal' if status == 'Dibatalkan' else 'Menunggu')
    metode = 'COD' if pay == 'COD' else pay
    S.append(f"INSERT INTO payments (order_id,kode_pesanan,nama_pembayar,metode,channel,jumlah,status,catatan,paid_at,created_at,jumlah_dibayar,is_void) SELECT {oid},{q(kode)},{q(n)},{q(metode)},{q(None if pay=='COD' else pay)},{total},{q(pst)},'Pembayaran DEMO (simulasi)',{q(dts) if paid else 'NULL'},{q(dts)},{total if paid else 'NULL'},0 FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM payments WHERE order_id={oid});")
    S.append(f"INSERT INTO payment_history (payment_id,order_id,status_lama,status_baru,oleh,catatan,created_at,aksi) SELECT id,{oid},NULL,{q(pst)},'sistem','Data demo',{q(dts)},'demo' FROM payments WHERE order_id={oid} AND NOT EXISTS (SELECT 1 FROM payment_history WHERE order_id={oid});")
    # pengiriman
    ss = {'Menunggu': 'Menunggu', 'Diproses': 'Dikemas', 'Siap Diantar': 'Siap Diambil' if ship == 'pickup' else 'Siap Diantar', 'Dikirim': 'Siap Diambil' if ship == 'pickup' else 'Dikirim', 'Selesai': 'Diambil' if ship == 'pickup' else 'Diterima', 'Dibatalkan': 'Dibatalkan'}[status]
    resi = f"DEMO{oi:04d}JNE" if (kur and status in ('Dikirim', 'Selesai')) else None
    S.append(f"INSERT INTO shipments (order_id,metode_kode,tipe,kurir,no_resi,estimasi,status,catatan,created_at,updated_at) SELECT {oid},{q(ship)},{q(tipe)},{q(kur)},{q(resi)},{q(lab)},{q(ss)},'Pengiriman DEMO',{q(dts)},{q(dts)} FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM shipments WHERE order_id={oid});")
    S.append(f"INSERT INTO shipment_history (shipment_id,order_id,status,catatan,created_at) SELECT id,{oid},{q(ss)},'Data demo',{q(dts)} FROM shipments WHERE order_id={oid} AND NOT EXISTS (SELECT 1 FROM shipment_history WHERE order_id={oid});")
    S.append(f"INSERT INTO notifications (id_user,id_order,jenis,judul,pesan,link,dibaca,created_at) SELECT id_user,{oid},'pesanan',{q('Pesanan '+kode+' — '+status)},{q('Status pesanan Anda (DEMO): '+status)},{q('user/tracking.php?kode='+kode)},{1 if status=='Selesai' else 0},{q(dts)} FROM user WHERE username={q(u)} AND NOT EXISTS (SELECT 1 FROM notifications WHERE id_order={oid});")
    if vch: S.append(f"UPDATE vouchers SET terpakai=(SELECT COUNT(*) FROM orders WHERE voucher_code={q(vch)} AND is_demo=1) WHERE kode={q(vch)};")

# ---------- ulasan produk & testimoni umum ----------
REV = [('Aulia R.','Mykonos XOXO',5,'Wangi manis segar, tahan hampir seharian. Botolnya cantik.',0),('Budi S.','Mykonos Reflection',4,'Segar dan cocok untuk kerja. Sillage sedang.',1),
 ('Citra D.','Flora Dream',5,'Floral ringan, banyak yang tanya pakai parfum apa.',2),('Dimas P.','Sauvage Dior - Refill Inspirasi',4,'Refill 30 ml pas untuk dicoba. Pelarut alcohol cepat kering.',3),
 ('Eka P.','Gift Set Her Elegance',5,'Kemasan hadiah rapi, penerima senang.',4),('Fajar N.','Bro n Sis Noir',4,'Woody-musk yang kalem, pickup di toko cepat.',5),
 ('Gita L.','Cendana Super',5,'Cendana hangat, nyaman dipakai malam.',6),('Gita L.','Amber Minimal',4,'Minimalis dan bersih. Harga sepadan.',6)]
for i, (nm, prod, rt, txt, ci) in enumerate(REV):
    S.append(f"INSERT INTO testimonials (nama,rating,isi,status,created_at,product_id,id_user,is_demo) SELECT {q(nm+' (DEMO)')},{rt},{q(txt)},'Tampil',{q((NOW-datetime.timedelta(days=50-i*5)).strftime('%Y-%m-%d %H:%M:%S'))},{pid(prod)},(SELECT id_user FROM user WHERE username={q(CUST[ci][1])}),1 FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM testimonials WHERE isi={q(txt)});")
for i, (nm, rt, txt) in enumerate([('Rina A.', 5, 'Tokonya rapi, admin responsif, dan pilihan aromanya banyak.'), ('Yoga M.', 5, 'Suka fitur pilih ukuran refill, jadi bisa coba banyak aroma dulu.'), ('Salsa K.', 4, 'Pengiriman cepat dan kemasan aman.')]):
    S.append(f"INSERT INTO testimonials (nama,rating,isi,status,created_at,product_id,is_demo) SELECT {q(nm+' (DEMO)')},{rt},{q(txt)},'Tampil',{q((NOW-datetime.timedelta(days=12+i)).strftime('%Y-%m-%d %H:%M:%S'))},NULL,1 FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM testimonials WHERE isi={q(txt)});")
# favorit
for ci, prods in {0: ['Mykonos XOXO', 'Flora Dream', 'Blush Vanilla - Refill'], 1: ['Mykonos Empire', 'Oud Silk'], 2: ['Senja Peony']}.items():
    for pn in prods: S.append(f"INSERT INTO wishlist (id_user,id_produk) SELECT u.id_user,{pid(pn)} FROM user u WHERE u.username={q(CUST[ci][1])} AND NOT EXISTS (SELECT 1 FROM wishlist w WHERE w.id_user=u.id_user AND w.id_produk={pid(pn)});")
# pesan kontak demo
S.append("INSERT INTO contact_messages (nama,email,subjek,pesan,status,created_at) SELECT 'Pengunjung Demo','pengunjung@demo.example','Tanya stok refill (DEMO)','Halo, apakah refill 50 ml tersedia? (pesan demo)','baru','2026-12-14 10:00:00' FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM contact_messages WHERE email='pengunjung@demo.example');")
S.append("SET FOREIGN_KEY_CHECKS=1;")
# kurangi stok sesuai penjualan demo agar konsisten (stok varian dianggap sudah net) -> tidak dikurangi lagi; hanya sinkron produk
S.append("UPDATE products p SET p.harga=(SELECT MIN(v.harga) FROM product_variants v WHERE v.product_id=p.id AND v.is_active=1), p.stok=(SELECT COALESCE(SUM(IF(v.stock_unit='ml', FLOOR(v.stok/GREATEST(COALESCE(v.volume_ml,1),1)), v.stok)),0) FROM product_variants v WHERE v.product_id=p.id AND v.is_active=1) WHERE p.is_demo=1;")
open(os.path.join(ROOT, 'database/seed_demo.sql'), 'w', encoding='utf-8').write("\n".join(S) + "\n")

# ---------- pembersih demo ----------
C = ["-- Menghapus SELURUH data DEMO (is_demo=1) beserta turunannya. BACKUP DATABASE dahulu. Data nyata tidak disentuh.", "SET FOREIGN_KEY_CHECKS=0;",
 "DELETE FROM notifications WHERE id_order IN (SELECT id_order FROM orders WHERE is_demo=1) OR id_user IN (SELECT id_user FROM user WHERE is_demo=1);",
 "DELETE FROM shipment_history WHERE order_id IN (SELECT id_order FROM orders WHERE is_demo=1);", "DELETE FROM shipments WHERE order_id IN (SELECT id_order FROM orders WHERE is_demo=1);",
 "DELETE FROM payment_history WHERE order_id IN (SELECT id_order FROM orders WHERE is_demo=1);", "DELETE FROM payments WHERE order_id IN (SELECT id_order FROM orders WHERE is_demo=1);",
 "DELETE FROM order_status_history WHERE order_id IN (SELECT id_order FROM orders WHERE is_demo=1);", "DELETE FROM voucher_usages WHERE order_id IN (SELECT id_order FROM orders WHERE is_demo=1);",
 "DELETE FROM order_items WHERE id_order IN (SELECT id_order FROM orders WHERE is_demo=1);", "DELETE FROM orders WHERE is_demo=1;",
 "DELETE FROM stock_movements WHERE product_id IN (SELECT id FROM products WHERE is_demo=1);",
 "DELETE FROM wishlist WHERE id_user IN (SELECT id_user FROM user WHERE is_demo=1) OR id_produk IN (SELECT id FROM products WHERE is_demo=1);",
 "DELETE FROM testimonials WHERE is_demo=1;", "DELETE FROM vouchers WHERE is_demo=1;", "DELETE FROM promotions WHERE is_demo=1;",
 "DELETE FROM user_addresses WHERE is_demo=1;", "DELETE FROM user WHERE is_demo=1;",
 "DELETE FROM product_options WHERE product_id IN (SELECT id FROM products WHERE is_demo=1);", "DELETE FROM product_option_groups WHERE product_id IN (SELECT id FROM products WHERE is_demo=1);",
 "DELETE FROM product_images WHERE product_id IN (SELECT id FROM products WHERE is_demo=1);", "DELETE FROM product_audiences WHERE product_id IN (SELECT id FROM products WHERE is_demo=1);",
 "DELETE FROM product_scents WHERE product_id IN (SELECT id FROM products WHERE is_demo=1);", "DELETE FROM product_collections WHERE product_id IN (SELECT id FROM products WHERE is_demo=1);",
 "DELETE FROM product_variants WHERE product_id IN (SELECT id FROM products WHERE is_demo=1);", "DELETE FROM products WHERE is_demo=1;",
 "DELETE FROM brands WHERE slug IN ('nusantara-scent-lab','kota-tua-atelier','senja-perfumery') AND id NOT IN (SELECT DISTINCT brand_id FROM products WHERE brand_id IS NOT NULL);",
 "DELETE FROM contact_messages WHERE email='pengunjung@demo.example';", "SET FOREIGN_KEY_CHECKS=1;"]
open(os.path.join(ROOT, 'database/clear_demo.sql'), 'w', encoding='utf-8').write("\n".join(C) + "\n")
print('seed ok; statements:', len(S))
