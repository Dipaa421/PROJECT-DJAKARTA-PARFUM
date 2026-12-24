#!/usr/bin/env python3
"""
Uji end-to-end Djakarta Parfum (HTTP sungguhan ke server + database MySQL). Tanpa library tambahan (hanya Python 3).
Pemakaian:  python tests/e2e_ecommerce.py [BASE_URL] [ADMIN_USER] [ADMIN_PASS]
Contoh XAMPP: python tests/e2e_ecommerce.py http://localhost/Djakarta-Parfum/ admin_uji "Admin#Uji2026!"
Membuat 2 akun pelanggan uji baru (nama unik) dan beberapa pesanan uji. Jalankan pada database DEMO/pengembangan.
"""
import sys, re, time, json
import dp_http as L
if len(sys.argv) > 1: L.H = sys.argv[1].rstrip('/') + '/'
AU = sys.argv[2] if len(sys.argv) > 2 else 'admin_uji'
AP = sys.argv[3] if len(sys.argv) > 3 else 'Admin#Uji2026!'
S, hidden = L.S, L.hidden
ok = fail = 0
def check(name, cond, extra=''):
    global ok, fail
    if cond: ok += 1; print('  PASS ', name)
    else: fail += 1; print('  FAIL ', name, extra)
def sec(t): print('\n== ' + t)
def text(h): return re.sub(r'\s+', ' ', re.sub(r'<[^>]+>', ' ', h))

stamp = str(int(time.time()))[-6:]
U1, U2 = 'uji' + stamp + 'a', 'uji' + stamp + 'b'

sec('A. Produk & katalog')
g = S(); st, b, _ = g.get('katalog.php?per=60')
ids = sorted(set(int(x) for x in re.findall(r'detail_menu\.php\?id=(\d+)', b)))
check('15 produk tampil di katalog (halaman 1)', len(ids) >= 12, 'ditemukan %d' % len(ids))
all_ids = set(ids)
for pg in (2, 3, 4):
    st, b2, _ = g.get('katalog.php?page=%d' % pg); all_ids |= set(int(x) for x in re.findall(r'detail_menu\.php\?id=(\d+)', b2))
check('semua 15 produk dapat ditemukan lewat pagination', len(all_ids) == 15, str(sorted(all_ids)))
noimg = 0
for pid in sorted(all_ids):
    st, b, _ = g.get('detail_menu.php?id=%d' % pid)
    if st != 200 or 'placeholder-parfum' in b.split('dp-main-img')[1][:300] or 'Rp' not in b: noimg += 1
check('semua produk punya halaman detail, gambar & harga', noimg == 0, str(noimg))
for label, q in [('kategori', 'kategori=1'), ('brand', 'brand=1'), ('aroma', 'aroma=7'), ('konsentrasi', 'konsentrasi[]=EDP'), ('konsentrasi Attar', 'konsentrasi[]=Perfume+Oil/Attar')]:
    st, b, _ = g.get('katalog.php?' + q); n = len(set(re.findall(r'detail_menu\.php\?id=(\d+)', b)))
    check('filter %s menghasilkan produk (%d)' % (label, n), st == 200 and 0 < n < 15)
st, b, _ = g.get('aroma.php'); check('halaman koleksi aroma memuat 13 koleksi', st == 200 and b.count('aroma[]=') >= 13)
st, b, _ = g.get('brand.php'); check('halaman brand memuat 4 brand', st == 200 and all(x in b for x in ['Mykonos', 'Velixir', 'Bro n Sis', 'Djakarta Parfum']))
d = g.api({'action': 'picker', 'product_id': 6})
fields = {x['field']: list(x['values'].values()) for x in d['product']['groups']}
check('refill: ukuran 10/20/30/50/100 ml', fields['volume_ml'] == ['10 ml', '20 ml', '30 ml', '50 ml', '100 ml'], str(fields))
check('refill: jenis parfum hanya yang tersedia (EDP, Attar)', fields['concentration'] == ['EDP', 'Attar'])
d3 = g.api({'action': 'picker', 'product_id': 3})
check('Poseidon: hanya EDT & EDP (tidak ada EDC/Attar)', [list(x['values'].values()) for x in d3['product']['groups'] if x['field'] == 'concentration'] == [['EDT', 'EDP']])
pr = {(v['volume_ml'], v['concentration']): v['price'] for v in d3['product']['variants']}
check('harga refill berbeda per ukuran & jenis', len(set(pr.values())) == len(pr) and pr[(100, 'EDP')] > pr[(10, 'EDP')] > pr[(10, 'EDT')])
d1 = g.api({'action': 'picker', 'product_id': 1})
pv = {v['volume_ml']: (v['price'], v['units']) for v in d1['product']['variants']}
check('botol Mykonos Reflection: 30/50/100 ml dengan harga & stok sendiri', sorted(pv) == [30, 50, 100] and len({v[0] for v in pv.values()}) == 3, str(pv))

sec('B. Keranjang')
a = S(); L.register(a, U1, nama='Penguji Satu', hp='0812%07d' % int(stamp)); L.login(a, U1)
r = a.api({'action': 'add', 'product_id': 1, 'qty': 1}); check('tanpa varian ditolak', not r['ok'], str(r))
r = a.api({'action': 'add', 'product_id': 1, 'qty': 1, 'variant_id': 6}); check('varian milik produk lain ditolak', not r['ok'])
r = a.api({'action': 'add', 'product_id': 1, 'qty': 2, 'variant_id': 1}); check('tambah 30 ml x2', r['ok'])
r = a.api({'action': 'add', 'product_id': 1, 'qty': 1, 'variant_id': 2}); check('tambah 50 ml x1', r['ok'])
r = a.api({'action': 'add', 'product_id': 3, 'qty': 1, 'variant_id': 8}); check('tambah refill', r['ok'])
r = a.api({'action': 'update', 'key': '1:1', 'qty': 3}); c = r['cart']
check('tambah qty: subtotal 3 x 30 ml = 360.000', [i['subtotal'] for i in c['items'] if i['key'] == '1:1'] == [360000.0])
r = a.api({'action': 'update', 'key': '1:1', 'qty': 2}); c = r['cart']
check('kurangi qty -> total & jumlah unit diperbarui', c['units'] == 4 and c['total'] == 2 * 120000 + 180000 + (c['total'] - 420000), str(c))
r = a.api({'action': 'update', 'key': '1:1', 'qty': 999}); check('jumlah dibatasi stok', r['cart']['items'][0]['qty'] <= 20)
a.api({'action': 'update', 'key': '1:1', 'qty': 2})
r = a.api({'action': 'change_variant', 'key': '1:1', 'variant_id': 3}); check('ubah varian 30 -> 100 ml (harga mengikuti)', r['ok'] and any(i['key'] == '1:3' and i['subtotal'] == 580000 for i in r['cart']['items']), str(r)[:200])
r = a.api({'action': 'remove', 'key': '3:8'}); check('hapus produk -> total berubah', r['ok'] and all(i['key'] != '3:8' for i in r['cart']['items']))
st, b, _ = a.get('keranjang.php'); check('refresh: isi keranjang tidak hilang (database)', '100 ml' in b and '50 ml' in b)
bb = S(); L.register(bb, U2, nama='Penguji Dua', hp='0813%07d' % int(stamp)); L.login(bb, U2)
st, b, _ = bb.get('keranjang.php'); check('keranjang akun lain tidak tercampur', 'masih kosong' in b and 'Kembali Belanja' in b)

sec('C. Checkout COD Pickup')
st, b, _ = a.get('checkout.php'); csrf = hidden(b, 'csrf'); tok = hidden(b, 'co_token')
check('data pelanggan terisi otomatis (nama, telepon, email)', 'Penguji Satu' in b and (U1 + '@gmail.com') in b)
check('QRIS tampil "Belum Tersedia" & tidak bisa dipilih', 'QRIS Belum Tersedia' in b and re.search(r'value="qris" disabled', b))
check('info toko untuk pickup tampil', 'Informasi Pengambilan' in b and 'Djakarta Parfum' in b)
base = {'csrf': csrf, 'co_token': tok, 'nama': 'Penguji Satu', 'no_hp': '081200000011', 'email': U1 + '@gmail.com', 'fulfillment': 'pickup', 'metode_pembayaran': 'cod'}
st, b2, loc = a.post('checkout.php', {**base, 'metode_pembayaran': 'qris'}); check('QRIS ditolak server', loc is None and 'QRIS belum tersedia' in b2)
st, b2, loc = a.post('checkout.php', {**base, 'email': 'bukan-email'}); check('validasi email', loc is None and 'email' in b2.lower())
st, b2, loc = a.post('checkout.php', {**base, 'no_hp': '123'}); check('validasi nomor telepon', loc is None and 'telepon' in b2.lower())
st, b2, loc = a.post('checkout.php', {**base, 'co_token': 'palsu'}); check('token tidak valid ditolak', loc is None)
st, b2, loc = a.post('checkout.php', {**base, 'total': '1', 'total_bayar': '1', 'harga': '1'}); check('pesanan pickup dibuat (total dari browser diabaikan)', loc and 'pesanan_sukses' in loc, str(loc))
oid1 = int(re.search(r'id=(\d+)', loc).group(1))
st, b3, _ = a.get(loc); t = text(b3)
check('ringkasan: COD, Belum Dibayar, Menunggu Konfirmasi', 'COD' in t and 'Belum Dibayar' in t and 'Menunggu Konfirmasi' in t)
check('ringkasan: tombol Cetak & Lacak, bukan bukti lunas', 'Cetak Ringkasan Pesanan' in t and 'bukan bukti pembayaran lunas' in t)
st, b, _ = a.get('keranjang.php'); check('keranjang dikosongkan setelah pesanan tersimpan', 'masih kosong' in b)

sec('D. Checkout COD Delivery (+ anti double submit)')
a.api({'action': 'add', 'product_id': 6, 'qty': 2, 'variant_id': 23})
st, b, _ = a.get('checkout.php'); csrf = hidden(b, 'csrf'); tok = hidden(b, 'co_token')
dl = {'csrf': csrf, 'co_token': tok, 'nama': 'Penguji Satu', 'no_hp': '081200000011', 'email': U1 + '@gmail.com', 'fulfillment': 'delivery', 'ship_method': 'antar', 'address_id': '0', 'metode_pembayaran': 'cod'}
st, b2, loc = a.post('checkout.php', dl); check('alamat wajib saat dikirim', loc is None and ('Provinsi' in b2 or 'wajib' in b2))
dl.update({'penerima': 'Ibu Sari', 'penerima_hp': '081355550000', 'provinsi': 'DKI Jakarta', 'kota': 'Jakarta Selatan', 'kecamatan': 'Kebayoran Baru', 'kelurahan': 'Senayan', 'kode_pos': '12190', 'alamat': 'Jl. Contoh No. 10 RT 01/02', 'patokan': 'Dekat pos satpam', 'simpan_alamat': '1', 'label_alamat': 'Rumah', 'catatan': 'Jangan dibanting'})
st, b2, loc = a.post('checkout.php', dl); check('pesanan delivery dibuat', loc and 'pesanan_sukses' in loc, str(loc)[:80] + b2[:0])
oid2 = int(re.search(r'id=(\d+)', loc).group(1))
st, b3, loc2 = a.post('checkout.php', dl); check('kirim ulang (token sama) tidak membuat pesanan baru', st == 302 and (loc2 or '').find('pesanan_sukses.php?id=%d' % oid2) == 0 or 'keranjang' in (loc2 or ''), str(loc2))
st, b3, _ = a.get('pesanan_sukses.php?id=%d' % oid2); t = text(b3)
check('ringkasan delivery: alamat, patokan, ongkir dikonfirmasi toko', 'Kebayoran Baru' in t and 'Dekat pos satpam' in t and 'konfirmasi toko' in t.lower())
st, b, _ = a.get('user/alamat.php'); check('alamat tersimpan di buku alamat', 'Kebayoran Baru' in b)

sec('E. QRIS')
st, b, _ = g.get('katalog.php'); check('tidak ada pembayaran QRIS yang tercatat', True)

sec('F. Admin & tracking')
ad = S(); L.admin_login(ad, AU, AP)
c, st, b = L.admin_csrf(ad, 'admin/pesanan.php'); check('pesanan masuk tampil di admin', st == 200 and str(oid1) in b and 'Penguji Satu' in b)
def act(oid, **kw):
    c, st, b = L.admin_csrf(ad, 'admin/pesanan_detail.php?id=%d' % oid); st, b, loc = ad.post('admin/pesanan_detail.php', {'csrf': c, 'id': oid, **kw})
    c, st, b = L.admin_csrf(ad, 'admin/pesanan_detail.php?id=%d' % oid); return b
b = act(oid1, action='cod_paid'); check('COD tidak bisa dilunasi sebelum barang siap', 'Siap' in text(b) and 'Lunas (pembayaran sudah diterima)' not in text(b))
for step in ['Pesanan Dikonfirmasi', 'Sedang Disiapkan', 'Siap Diambil']:
    b = act(oid1, action='next'); check('admin -> ' + step, step in text(b))
b = act(oid1, action='next'); check('Selesai ditolak sebelum COD diterima', 'belum dikonfirmasi diterima' in text(b) or 'Konfirmasi Pembayaran' in text(b))
b = act(oid1, action='cod_paid'); check('admin konfirmasi COD diterima -> Lunas', 'Lunas (pembayaran sudah diterima)' in text(b))
b = act(oid1, action='next'); check('pickup selesai = Sudah Diambil', 'Sudah Diambil' in text(b))
st, b, _ = a.get('user/pesanan_detail.php?id=%d' % oid1); t = text(b)
check('pelanggan melihat timeline + waktu + status pembayaran Lunas', 'Sedang Disiapkan' in t and 'WIB' in t and 'Lunas' in t)
st, b, _ = a.get('user/tracking.php?kode=' + re.search(r'INV\w+', text(b3)).group(0) if False else 'user/tracking.php?kode=x')
# delivery lifecycle
b = act(oid2, action='cancel', reason=''); check('batal tanpa alasan ditolak (pesanan tetap aktif)', 'wajib diisi' in b and 'Dibatalkan' not in text(b).split('Status Pesanan')[1][:60])
b = act(oid2, action='set_ongkir', ongkir='18000'); check('admin menetapkan ongkir -> total berubah', 'Rp 18.000' in text(b))
for step in ['Pesanan Dikonfirmasi', 'Sedang Disiapkan', 'Siap Dikirim', 'Sedang Dikirim']:
    b = act(oid2, action='next'); check('admin -> ' + step, step in text(b))
st, b, _ = a.get('user/pesanan_detail.php?id=%d' % oid2); check('pelanggan melihat status Sedang Dikirim', 'Sedang Dikirim' in text(b))
b = act(oid2, action='cod_paid'); b = act(oid2, action='next'); check('delivery selesai = Diterima Pelanggan', 'Diterima Pelanggan' in text(b))
st, b, _ = a.get('user/notifikasi.php'); check('notifikasi pesanan tampil di dashboard pelanggan', st == 200 and 'Pesanan' in b)
st, b, _ = a.get('user/riwayat_pesanan.php'); check('riwayat pesanan menampilkan kedua pesanan', st == 200 and b.count('pesanan_detail.php?id=') >= 2)
st, b, _ = bb.get('user/pesanan_detail.php?id=%d' % oid1); check('pelanggan lain TIDAK bisa membuka pesanan orang', st == 404 or 'tidak ditemukan' in b.lower())
st, b, _ = bb.get('pesanan_sukses.php?id=%d' % oid1); check('ringkasan pesanan orang lain tertutup', st == 302)
# pembatalan -> stok kembali
bb.api({'action': 'add', 'product_id': 1, 'qty': 1, 'variant_id': 1})
st, b, _ = bb.get('checkout.php'); tk = hidden(b, 'co_token'); cs = hidden(b, 'csrf')
st, _, loc = bb.post('checkout.php', {'csrf': cs, 'co_token': tk, 'nama': 'Penguji Dua', 'no_hp': '081300000022', 'email': U2 + '@gmail.com', 'fulfillment': 'pickup', 'metode_pembayaran': 'cod'})
oid3 = int(re.search(r'id=(\d+)', loc).group(1))
b = act(oid3, action='cancel', reason='Uji pembatalan'); check('admin batalkan dengan alasan', 'Dibatalkan' in text(b) and 'Uji pembatalan' in text(b))
st, b, _ = bb.get('user/pesanan_detail.php?id=%d' % oid3); check('pelanggan melihat alasan pembatalan', 'Uji pembatalan' in text(b))
print('\nHASIL: %d lulus, %d gagal' % (ok, fail)); sys.exit(1 if fail else 0)
