# -*- coding: utf-8 -*-
"""Dataset DEMO Djakarta Parfum (bukan data bisnis resmi). Dipakai oleh gen_images.py dan gen_seed.py."""
import re
def slug(s): return re.sub(r'[^a-z0-9]+','-',s.lower()).strip('-')

CATEGORIES=[('Parfum Pria','Aroma maskulin: woody, fresh, sport, dan dark luxury.','dp-cat-pria.jpg'),
 ('Parfum Wanita','Aroma feminin: floral, fruity, sweet, dan soft luxury.','dp-cat-wanita.jpg'),
 ('Parfum Unisex','Aroma netral untuk semua: amber, musk, woody, niche.','dp-cat-unisex.jpg'),
 ('Body Mist','Wewangian ringan untuk dipakai seharian.','dp-cat-bodymist.jpg'),
 ('Travel Size','Ukuran mini yang praktis dibawa bepergian.','dp-cat-travel.jpg'),
 ('Gift Set','Paket hadiah parfum siap diberikan.','dp-cat-giftset.jpg')]

BRANDS=[('Mykonos','Koleksi segar bernuansa Mediterania: citrus, fruity, dan woody.','Fresh & Mediterranean','mykonos'),
 ('Velixir','Seri aroma fresh aquatic dan fruity yang ringan.','Fresh Aquatic Series','velixir'),
 ('Bro n Sis','Duo koleksi pria dan wanita untuk gaya urban.','Urban Duo','bronsis'),
 ('Djakarta Parfum','Racikan toko: refill dan seri inspirasi aroma populer.','Signature Refill','djp'),
 ('Nusantara Scent Lab','Brand lokal (demo) dengan bahan terinspirasi rempah dan kayu Nusantara.','Rempah & Kayu','nusantara'),
 ('Kota Tua Atelier','Brand lokal (demo) bergaya niche: amber, vetiver, dan musk.','Niche Atelier','kotatua'),
 ('Senja Perfumery','Brand lokal (demo) dengan aroma floral lembut dan sweet.','Soft Floral','senja')]

SCENTS=[('Citrus','Segar, cerah, dan menyegarkan.','Jeruk, lemon, bergamot','citrus'),
 ('Floral','Lembut dan feminin dengan nuansa bunga.','Mawar, melati, peony','floral'),
 ('Fruity','Manis-segar dari buah-buahan.','Apel, pir, beri','fruity'),
 ('Woody','Hangat, dalam, dan elegan.','Cedar, sandalwood, vetiver','woody'),
 ('Sweet/Gourmand','Manis seperti hidangan penutup.','Vanila, karamel, tonka','sweet'),
 ('Aquatic','Sejuk seperti angin laut.','Air, garam laut, ozonik','aquatic'),
 ('Fresh','Bersih dan ringan untuk aktivitas harian.','Daun hijau, mint, embun','fresh'),
 ('Musky','Lembut menenangkan dan hangat di kulit.','Musk putih, ambrette','musky'),
 ('Spicy','Hangat dan berkarakter.','Lada, kapulaga, kayu manis','spicy'),
 ('Oriental/Amber','Mewah, pekat, dan hangat.','Amber, resin, oud','amber'),
 ('Aromatic','Herbal dan menyegarkan.','Lavender, rosemary, sage','aromatic'),
 ('Powdery','Lembut seperti bedak.','Iris, heliotrop, violet','powdery'),
 ('Green','Alami seperti taman setelah hujan.','Daun, rumput, teh hijau','green')]
COLLECTIONS=['Arabian','Sport','Artisanal/Niche']

# theme -> (bg_top, bg_bottom, liquid, cap, accent, props)
THEMES={
 'pria_navy':((18,28,58),(6,10,24),(30,70,160),'black',(201,166,107),['sparkle']),
 'pria_fresh':((16,70,100),(6,24,44),(50,170,205),'silver',(150,220,240),['drops']),
 'pria_woody':((52,36,22),(14,9,5),(165,100,45),'gold',(201,166,107),['wood']),
 'pria_black':((30,30,32),(6,6,8),(70,70,80),'silver',(201,166,107),['sparkle']),
 'pria_green':((22,50,36),(7,18,12),(60,130,80),'black',(160,200,150),['leaf']),
 'wanita_rose':((250,226,232),(228,176,190),(232,125,155),'rosegold',(214,120,140),['petal']),
 'wanita_peach':((252,236,222),(236,196,168),(245,170,120),'gold',(230,150,110),['petal']),
 'wanita_lilac':((240,230,248),(200,182,226),(176,140,220),'silver',(160,120,200),['petal']),
 'wanita_cream':((250,244,232),(226,208,184),(240,205,150),'rosegold',(200,160,120),['petal']),
 'unisex_amber':((66,44,24),(20,12,6),(205,145,52),'gold',(224,170,80),['sparkle']),
 'unisex_musk':((238,228,214),(204,190,170),(232,218,192),'taupe',(180,160,130),['soft']),
 'unisex_clear':((236,238,240),(196,202,208),(214,230,238),'silver',(150,170,190),['soft']),
 'unisex_vetiver':((196,206,186),(150,164,140),(150,176,120),'black',(110,140,90),['leaf']),
 'unisex_oud':((40,20,18),(10,5,5),(120,50,30),'gold',(201,166,107),['sparkle']),
 'mist_pink':((252,232,238),(240,196,212),(250,170,200),'rosegold',(240,130,170),['petal']),
 'mist_citrus':((255,244,214),(250,214,120),(255,206,70),'silver',(250,180,40),['citrus']),
 'mist_vanilla':((252,244,230),(236,214,180),(246,222,170),'gold',(214,170,110),['soft']),
 'mist_aqua':((220,244,250),(150,206,226),(110,196,226),'silver',(80,170,210),['drops']),
 'gift_black':((28,26,24),(8,8,8),(90,70,40),'gold',(201,166,107),['sparkle']),
 'gift_rose':((250,228,232),(226,176,190),(226,120,150),'rosegold',(214,120,140),['petal']),
 'gift_ivory':((246,240,230),(214,200,180),(232,200,140),'gold',(201,166,107),['soft']),
}

def P(nama,brand,kat,fmt,aud,scents,theme,shape,desc,conc=None,cols=(),flags=(0,0,0),var=None,promo=0,notes=None,tester=1):
    return dict(nama=nama,brand=brand,kat=kat,fmt=fmt,aud=list(aud),scents=list(scents),theme=theme,shape=shape,desc=desc,conc=conc,cols=list(cols),flags=flags,var=var,promo=promo,notes=notes,tester=tester)

# var: ('botol', [(ml,harga,stok)...]) | ('refill', solvent_mode, tier_mode, [(ml,harga,stok_ml)...]) | ('paket', harga, stok)
PRODUCTS=[
 # ---------- PRIA ----------
 P('Mykonos Reflection','Mykonos','Parfum Pria','botol',['pria'],['Citrus','Fruity','Woody'],'pria_fresh','flacon','Aroma segar citrus dan fruity dengan dasar woody yang tahan seharian. Cocok untuk aktivitas harian dan kantor.','EDP',[],(1,0,1),('botol',[(30,120000,20),(50,180000,12),(100,290000,6)]),notes='Top: citrus, apel hijau · Middle: fruity · Base: woody'),
 P('Mykonos Empire','Mykonos','Parfum Pria','botol',['pria'],['Citrus','Woody','Spicy'],'pria_navy','flacon','Aroma tegas dan elegan: pembuka citrus, jantung spicy, dasar woody. Karakter dark luxury untuk malam hari.','EDP',[],(1,1,1),('botol',[(50,190000,10),(100,310000,0)]),promo=15,notes='Top: bergamot · Middle: lada, kapulaga · Base: cedar'),
 P('Velixir Poseidon','Velixir','Parfum Pria','refill',['pria'],['Aquatic','Fresh','Aromatic'],'pria_fresh','alu','Refill racikan toko dengan karakter fresh aquatic seperti angin laut. Pilih ukuran dan jenis pelarut.',None,['Sport'],(0,0,1),('refill','alcohol_only','none',[(10,18000,500),(20,30000,800),(30,42000,1200),(50,68000,1500)])),
 P('Sauvage Dior - Refill Inspirasi','Djakarta Parfum','Parfum Pria','refill',['pria'],['Fresh','Spicy','Aromatic'],'pria_black','alu','Refill racikan toko TERINSPIRASI karakter aroma fresh-spicy. Bukan produk resmi atau afiliasi merek terkait.',None,[],(1,0,0),('refill','both','tier',[(10,20000,400),(20,34000,600),(30,48000,900),(50,78000,1000)])),
 P('Dunhill Blue - Refill Inspirasi','Djakarta Parfum','Parfum Pria','refill',['pria'],['Citrus','Aquatic','Fresh'],'pria_navy','alu','Refill racikan toko TERINSPIRASI karakter aroma citrus-aquatic. Bukan produk resmi atau afiliasi merek terkait.',None,['Sport'],(0,1,0),('refill','both','none',[(10,17000,300),(20,28000,500),(30,40000,60),(50,62000,0)])),
 P('Versace Eros - Refill Inspirasi','Djakarta Parfum','Parfum Pria','refill',['pria'],['Fresh','Spicy','Sweet/Gourmand'],'pria_green','alu','Refill racikan toko TERINSPIRASI karakter aroma fresh-sweet. Bukan produk resmi atau afiliasi merek terkait.',None,[],(0,0,0),('refill','non_alcohol_only','tier',[(10,24000,300),(20,38000,500),(30,54000,900),(50,84000,800)])),
 P('Afnan 9PM Rebel - Refill Inspirasi','Djakarta Parfum','Parfum Pria','refill',['pria'],['Oriental/Amber','Spicy','Sweet/Gourmand'],'unisex_oud','alu','Refill racikan toko TERINSPIRASI karakter aroma oriental-sweet bergaya Arabian. Bukan produk resmi merek terkait.',None,['Arabian'],(1,0,0),('refill','none','tier',[(10,19000,400),(20,32000,600),(30,46000,900),(50,72000,500)])),
 P('Bro n Sis Noir','Bro n Sis','Parfum Pria','botol',['pria'],['Woody','Musky','Aromatic'],'pria_black','cyl','Seri Noir dari Bro n Sis: woody-musk gelap dengan sentuhan aromatik. Tampil percaya diri di segala suasana.','EDT',[],(1,0,0),('botol',[(30,95000,18),(50,150000,9),(100,250000,5)])),
 P('Nusantara Cedar Noir','Nusantara Scent Lab','Parfum Pria','botol',['pria'],['Woody','Spicy'],'pria_woody','flacon','Perpaduan kayu cedar dan rempah Nusantara yang hangat. Karakter berani untuk malam hari.','EDP',[],(0,1,0),('botol',[(50,210000,8),(100,340000,4)])),
 # ---------- WANITA ----------
 P('Mykonos XOXO','Mykonos','Parfum Wanita','botol',['wanita'],['Floral','Fruity','Sweet/Gourmand'],'wanita_rose','round','Sweet floral flirty: buah segar, mawar, dan sentuhan manis yang menggemaskan.','EDP',[],(1,0,1),('botol',[(30,130000,15),(50,185000,8),(100,295000,3)])),
 P('Bro n Sis Rose','Bro n Sis','Parfum Wanita','botol',['wanita'],['Floral','Powdery'],'wanita_rose','flacon','Seri Rose dari Bro n Sis: mawar lembut berpadu powdery yang elegan.','EDT',[],(0,1,0),('botol',[(30,98000,14),(50,155000,10)])),
 P('Flora Dream','Senja Perfumery','Parfum Wanita','botol',['wanita'],['Floral','Fruity','Fresh'],'wanita_peach','round','Bunga segar dan buah berair seperti pagi di taman bunga. Ringan dan ceria.','EDP',[],(1,0,0),('botol',[(30,110000,16),(50,170000,11),(100,270000,7)]),promo=10),
 P('Senja Peony','Senja Perfumery','Parfum Wanita','botol',['wanita'],['Floral','Musky','Powdery'],'wanita_lilac','tall','Peony lembut dengan musk dan powdery. Kesan anggun dan menenangkan.','EDP',[],(0,1,1),('botol',[(30,125000,10),(50,195000,6)])),
 P('Kota Tua Jasmine','Kota Tua Atelier','Parfum Wanita','botol',['wanita'],['Floral','Green','Woody'],'wanita_cream','flacon','Melati putih dengan sentuhan hijau dan kayu halus. Elegan dan klasik.','EDP',['Artisanal/Niche'],(0,0,1),('botol',[(50,240000,7),(100,300000,3)])),
 P('Blush Vanilla - Refill','Djakarta Parfum','Parfum Wanita','refill',['wanita'],['Sweet/Gourmand','Fruity','Floral'],'wanita_cream','alu','Refill racikan toko: vanila hangat, buah merah, dan bunga. Manis dan memikat.',None,[],(1,1,0),('refill','both','tier',[(10,18000,400),(20,30000,600),(30,44000,900),(50,70000,1000)])),
 P('Peach Petal - Refill','Djakarta Parfum','Parfum Wanita','refill',['wanita'],['Fruity','Floral','Fresh'],'wanita_peach','alu','Refill racikan toko: persik juicy dan kelopak bunga. Segar dan ceria.',None,[],(0,0,0),('refill','non_alcohol_only','none',[(10,21000,300),(20,35000,500),(30,50000,800),(50,80000,600)])),
 # ---------- UNISEX ----------
 P('Velixir Concordia','Velixir','Parfum Unisex','refill',['unisex','wanita'],['Fruity','Citrus','Fresh'],'unisex_clear','alu','Refill racikan toko dengan karakter fresh fruity dan citrus. Pilih ukuran dan jenis pelarut.',None,[],(0,1,1),('refill','both','none',[(10,16000,500),(20,27000,800),(30,38000,1200),(50,62000,1500)])),
 P('Cendana Super','Djakarta Parfum','Parfum Unisex','botol',['unisex'],['Woody','Musky'],'unisex_amber','flacon','Aroma cendana hangat dengan sentuhan musk. Tenang dan membumi.','EDP',['Artisanal/Niche'],(1,0,0),('botol',[(30,110000,9),(50,165000,5)])),
 P('Amber Minimal','Kota Tua Atelier','Parfum Unisex','botol',['unisex'],['Oriental/Amber','Musky'],'unisex_amber','cyl','Amber lembut dan minimalis: hangat, bersih, dan tidak berlebihan.','Extrait de Parfum',['Artisanal/Niche'],(0,1,1),('botol',[(30,260000,6),(50,340000,4)])),
 P('Musk Tahara - Refill','Djakarta Parfum','Parfum Unisex','refill',['unisex'],['Musky','Powdery','Fresh'],'unisex_musk','alu','Refill racikan toko: musk putih yang bersih dan lembut di kulit.',None,[],(1,0,0),('refill','non_alcohol_only','tier',[(10,22000,400),(20,36000,600),(30,52000,900),(50,82000,700)])),
 P('Aqua Neutral','Nusantara Scent Lab','Parfum Unisex','botol',['unisex'],['Aquatic','Fresh','Green'],'unisex_clear','tall','Aquatic bersih dengan sentuhan hijau. Netral, ringan, dan segar.','EDT',['Sport'],(0,0,1),('botol',[(30,90000,12),(50,140000,8),(100,230000,5)])),
 P('Oud Silk','Nusantara Scent Lab','Parfum Unisex','botol',['unisex'],['Oriental/Amber','Woody','Spicy'],'unisex_oud','flacon','Oud lembut seperti sutra berpadu rempah. Mewah dan berkarakter.','Extrait de Parfum',['Arabian'],(1,0,0),('botol',[(30,280000,5),(50,330000,3)])),
 P('Vetiver Zen','Kota Tua Atelier','Parfum Unisex','botol',['unisex'],['Green','Woody','Aromatic'],'unisex_vetiver','cyl','Vetiver hijau yang menenangkan dengan aromatik herbal. Niche dan elegan.','EDP',['Artisanal/Niche'],(0,0,1),('botol',[(50,290000,6),(100,300000,2)])),
 # ---------- BODY MIST ----------
 P('Body Mist Mykonos XOXO','Mykonos','Body Mist','botol',['wanita'],['Floral','Fruity'],'mist_pink','spray','Body mist ringan beraroma floral-fruity untuk dipakai seharian.','Body Mist',[],(0,1,0),('botol',[(100,75000,20)])),
 P('Body Mist Citrus Splash','Senja Perfumery','Body Mist','botol',['unisex'],['Citrus','Fresh'],'mist_citrus','spray','Body mist citrus yang menyegarkan, cocok setelah berolahraga.','Body Mist',['Sport'],(0,1,0),('botol',[(100,60000,18),(200,95000,6)])),
 P('Body Mist Vanilla Cloud','Bro n Sis','Body Mist','botol',['wanita'],['Sweet/Gourmand','Musky'],'mist_vanilla','spray','Body mist vanila lembut seperti awan. Manis, hangat, dan menenangkan.','Body Mist',[],(1,0,0),('botol',[(100,55000,14)])),
 P('Body Mist Aqua Fresh','Velixir','Body Mist','botol',['unisex'],['Aquatic','Fresh'],'mist_aqua','spray','Body mist aquatic dingin dan ringan untuk cuaca panas.','Body Mist',[],(0,0,0),('botol',[(100,50000,25),(200,85000,0)])),
 # ---------- TRAVEL ----------
 P('Travel Mykonos Reflection','Mykonos','Travel Size','botol',['pria'],['Citrus','Fruity','Woody'],'pria_fresh','atomizer','Mykonos Reflection dalam ukuran mini yang praktis dibawa bepergian.','EDP',[],(0,1,0),('botol',[(10,55000,25),(15,75000,12)])),
 P('Travel Bro n Sis Noir','Bro n Sis','Travel Size','botol',['pria'],['Woody','Musky'],'pria_black','atomizer','Bro n Sis Noir ukuran travel, siap masuk ke saku dan tas.','EDT',[],(0,0,0),('botol',[(10,40000,30)])),
 P('Travel Flora Dream','Senja Perfumery','Travel Size','botol',['wanita'],['Floral','Fruity'],'wanita_peach','atomizer','Flora Dream ukuran mini untuk dibawa ke mana saja.','EDP',[],(0,1,0),('botol',[(10,45000,20),(15,65000,10)])),
 P('Travel Cendana Super','Djakarta Parfum','Travel Size','botol',['unisex'],['Woody','Musky'],'unisex_amber','atomizer','Cendana Super ukuran travel. Hangat dan menenangkan.','EDP',[],(0,0,1),('botol',[(10,50000,16)])),
 # ---------- GIFT SET ----------
 P('Gift Set Mykonos Duo','Mykonos','Gift Set','botol',['unisex'],['Citrus','Fruity','Woody'],'gift_ivory','giftbox','Paket hadiah berisi dua botol mini Mykonos dalam kotak premium.',None,[],(1,0,1),('paket',250000,10)),
 P('Gift Set Her Elegance','Senja Perfumery','Gift Set','botol',['wanita'],['Floral','Sweet/Gourmand'],'gift_rose','giftbox','Paket hadiah untuk dia: parfum floral-sweet dan body mist dalam kotak cantik.',None,[],(0,1,0),('paket',320000,7),promo=10),
 P('Gift Set His Dark','Bro n Sis','Gift Set','botol',['pria'],['Woody','Spicy'],'gift_black','giftbox','Paket hadiah untuk dia: parfum woody-spicy dan travel size dalam kotak hitam elegan.',None,[],(0,0,1),('paket',350000,5)),
 P('Gift Set Travel Trio','Djakarta Parfum','Gift Set','botol',['unisex'],['Fresh','Musky','Citrus'],'gift_ivory','giftbox','Tiga atomizer travel pilihan toko dalam satu kotak hadiah.',None,[],(0,1,0),('paket',150000,12)),
]
for p in PRODUCTS: p['slug']=slug(p['nama'])
