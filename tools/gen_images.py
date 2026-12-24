# -*- coding: utf-8 -*-
"""Generator ilustrasi produk/kategori/aroma/brand Djakarta Parfum (prosedural, tanpa teks acak/watermark).
Semua gambar adalah ILUSTRASI DEMO, bukan foto resmi merek. Jalankan: python3 tools/gen_images.py  (butuh Pillow + numpy)."""
import os, json, math, random, sys
import numpy as np
from PIL import Image, ImageDraw, ImageFilter
sys.path.insert(0, os.path.dirname(__file__))
import demo_data as D

ROOT = os.path.join(os.path.dirname(__file__), '..')
OUT = os.path.join(ROOT, 'uploads', 'products')
W, H, S = 800, 1000, 2   # ukuran akhir & faktor supersampling
LOGO = Image.open(os.path.join(ROOT, 'assets/img/logo-djp-gold.png')).convert('RGBA')

METAL = {'gold': (214, 176, 110), 'silver': (205, 208, 214), 'black': (34, 34, 38), 'rosegold': (222, 160, 150), 'taupe': (160, 140, 120)}

def arr(c): return np.array(c, dtype=np.float32)
def vgrad(w, h, top, bot):
    t = np.linspace(0, 1, h, dtype=np.float32)[:, None, None]
    return np.broadcast_to(arr(top) * (1 - t) + arr(bot) * t, (h, w, 3)).copy()

def background(theme, seed, w0=W, h0=H):
    top, bot, liquid, cap, accent, props = D.THEMES[theme]
    w, h = w0 * S, h0 * S
    img = vgrad(w, h, top, bot)
    yy, xx = np.mgrid[0:h, 0:w].astype(np.float32)
    spot = np.exp(-(((xx - w * 0.55) / (w * 0.55)) ** 2 + ((yy - h * 0.38) / (h * 0.45)) ** 2))
    light = sum(top) > 540
    img += (spot[..., None] * (30 if light else 46)) * arr((1, 0.95, 0.85))
    # permukaan meja (sepertiga bawah)
    sy = int(h * 0.76)
    surf = vgrad(w, h - sy, tuple(min(255, c * 0.92 + 6) for c in bot), tuple(c * 0.55 for c in bot))
    if light: surf = vgrad(w, h - sy, tuple(c * 0.97 for c in bot), tuple(c * 0.82 for c in bot))
    img[sy:] = surf
    edge = np.clip(1 - np.abs(yy[sy - 3:sy + 3] - sy) / 3, 0, 1)
    img[sy - 3:sy + 3] += edge[..., None] * 20
    im = Image.fromarray(np.clip(img, 0, 255).astype(np.uint8))
    rnd = random.Random(seed)
    # bokeh
    bk = Image.new('RGBA', im.size, (0, 0, 0, 0)); d = ImageDraw.Draw(bk)
    for _ in range(14):
        r = rnd.randint(30, 110) * S // 2; x = rnd.randint(0, w); y = rnd.randint(0, int(h * 0.7))
        d.ellipse([x - r, y - r, x + r, y + r], fill=tuple(int(c) for c in accent) + (rnd.randint(14, 34),))
    bk = bk.filter(ImageFilter.GaussianBlur(14 * S))
    im = Image.alpha_composite(im.convert('RGBA'), bk)
    return im, sy

def props(im, kind_list, accent, sy, seed, side=1):
    rnd = random.Random(seed); d = ImageDraw.Draw(im, 'RGBA'); w, h = im.size
    for kind in kind_list:
        if kind == 'petal':
            for _ in range(16):
                x = rnd.randint(int(w * .05), int(w * .95)); y = rnd.randint(int(sy * .82), int(h * .97)); a = rnd.uniform(0, 3.14)
                L, Wd = rnd.randint(28, 56) * S, rnd.randint(14, 28) * S
                pet = Image.new('RGBA', (L * 2, L * 2), (0, 0, 0, 0)); pd = ImageDraw.Draw(pet)
                pd.ellipse([L - Wd, L - L // 2, L + Wd, L + L // 2], fill=tuple(int(min(255, c * rnd.uniform(.85, 1.1))) for c in accent) + (rnd.randint(150, 220),))
                pet = pet.rotate(math.degrees(a), resample=Image.BICUBIC); im.alpha_composite(pet, (x - L, y - L))
        elif kind == 'citrus':
            for cx, cy, r in [(int(w * .17), int(sy + (h - sy) * .45), 70 * S), (int(w * .86), int(sy + (h - sy) * .62), 52 * S)]:
                d.ellipse([cx - r, cy - r * .6, cx + r, cy + r * .6], fill=(250, 214, 90, 255)); d.ellipse([cx - r * .88, cy - r * .5, cx + r * .88, cy + r * .5], fill=(255, 236, 150, 255))
                for k in range(8):
                    a = k * math.pi / 4; d.line([cx, cy, cx + math.cos(a) * r * .84, cy + math.sin(a) * r * .46], fill=(250, 214, 90, 255), width=3 * S)
        elif kind == 'leaf':
            for _ in range(9):
                x = rnd.choice([rnd.randint(0, int(w * .25)), rnd.randint(int(w * .75), w)]); y = rnd.randint(int(h * .25), int(h * .95)); a = rnd.uniform(-1, 1) + (0 if x < w / 2 else 3.14)
                L = rnd.randint(70, 150) * S; leaf = Image.new('RGBA', (L * 2, L * 2), (0, 0, 0, 0)); ld = ImageDraw.Draw(leaf)
                ld.ellipse([L - L * .22, L - L * .8, L + L * .22, L + L * .8], fill=tuple(int(c * rnd.uniform(.7, 1)) for c in accent) + (210,))
                ld.line([L, L - L * .78, L, L + L * .78], fill=(255, 255, 255, 70), width=2 * S)
                leaf = leaf.rotate(math.degrees(a), resample=Image.BICUBIC); im.alpha_composite(leaf, (x - L, y - L))
        elif kind == 'wood':
            for cx, cy, r in [(int(w * .15), int(sy + (h - sy) * .5), 80 * S), (int(w * .88), int(sy + (h - sy) * .7), 60 * S)]:
                for k in range(6, 0, -1):
                    rr = r * k / 6; d.ellipse([cx - rr, cy - rr * .5, cx + rr, cy + rr * .5], fill=(120 + k * 12, 78 + k * 8, 40 + k * 4, 255), outline=(60, 38, 20, 255))
        elif kind == 'drops':
            for _ in range(26):
                x = rnd.randint(0, w); y = rnd.randint(int(h * .55), int(h * .98)); r = rnd.randint(5, 16) * S
                d.ellipse([x - r, y - r, x + r, y + r], fill=(255, 255, 255, 60), outline=(255, 255, 255, 140)); d.ellipse([x - r * .5, y - r * .6, x - r * .1, y - r * .2], fill=(255, 255, 255, 190))
        elif kind == 'sparkle':
            for _ in range(22):
                x = rnd.randint(int(w * .08), int(w * .92)); y = rnd.randint(int(h * .06), int(h * .72)); r = rnd.randint(8, 22) * S
                a = rnd.randint(110, 230); c = tuple(int(v) for v in accent) + (a,)
                d.polygon([(x, y - r), (x + r * .18, y - r * .18), (x + r, y), (x + r * .18, y + r * .18), (x, y + r), (x - r * .18, y + r * .18), (x - r, y), (x - r * .18, y - r * .18)], fill=c)
        elif kind == 'soft':
            for i in range(5):
                x = rnd.randint(0, w); y = rnd.randint(int(h * .1), int(h * .7)); r = rnd.randint(110, 220) * S
                bl = Image.new('RGBA', im.size, (0, 0, 0, 0)); bd = ImageDraw.Draw(bl); bd.ellipse([x - r, y - r, x + r, y + r], fill=tuple(int(c) for c in accent) + (26,))
                im.alpha_composite(bl.filter(ImageFilter.GaussianBlur(40 * S)))
    return im

def shade_cyl(w, h, base, spec=0.30, dark=0.55, glass=False):
    """Shading silinder: array (h,w,3) dengan highlight vertikal."""
    x = np.linspace(0, 1, w, dtype=np.float32)
    prof = dark + (1 - dark) * np.clip(np.sin(np.pi * x), 0, 1) ** 0.7
    hi = np.exp(-((x - spec) / 0.045) ** 2) * (0.55 if glass else 0.7)
    hi2 = np.exp(-((x - 0.8) / 0.03) ** 2) * 0.25
    out = base[None, None, :] * prof[None, :, None] + 255 * (hi + hi2)[None, :, None]
    return np.broadcast_to(out, (h, w, 3)).copy()

def paste_arr(im, a, mask, x0, y0):
    rgb = Image.fromarray(np.clip(a, 0, 255).astype(np.uint8)).convert('RGBA'); rgb.putalpha(mask)
    im.alpha_composite(rgb, (int(x0), int(y0)))

def rr_mask(w, h, r, top_r=None):
    m = Image.new('L', (int(w), int(h)), 0); d = ImageDraw.Draw(m)
    d.rounded_rectangle([0, 0, w - 1, h - 1], radius=r, fill=255); return m

def logo_stamp(im, cx, cy, width, color=(235, 205, 150), alpha=215):
    l = LOGO.copy(); l.thumbnail((int(width), int(width)))
    r, g, b, a = l.split(); a = a.point(lambda v: int(v * alpha / 255)); col = Image.new('RGBA', l.size, color + (0,)); col.putalpha(a)
    im.alpha_composite(col, (int(cx - l.width / 2), int(cy - l.height / 2)))

def cap(im, kind, x, y, w, h, metal, round_=False):
    base = arr(METAL[metal])
    a = shade_cyl(int(w), int(h), base, spec=0.28, dark=0.5)
    m = rr_mask(w, h, int(min(w, h) * (0.5 if round_ else 0.14)))
    paste_arr(im, a, m, x, y)
    d = ImageDraw.Draw(im, 'RGBA'); d.line([x + 4, y + h * .18, x + w - 4, y + h * .18], fill=(255, 255, 255, 60), width=2 * S)

def liquid_fill(w, h, liquid, glass_tint=1.0):
    base = arr(liquid)
    a = shade_cyl(int(w), int(h), base, spec=0.26, dark=0.62, glass=True)
    t = np.linspace(0, 1, int(h), dtype=np.float32)[:, None, None]
    a = a * (1.12 - 0.3 * t)  # lebih terang di atas
    return a

def bottle(im, shape, cx, base_y, bh, theme, seed=0):
    top, bot, liquid, capm, accent, _ = D.THEMES[theme]
    d = ImageDraw.Draw(im, 'RGBA')
    sh = Image.new('RGBA', im.size, (0, 0, 0, 0)); sd = ImageDraw.Draw(sh)
    bw_guess = bh * .46
    sd.ellipse([cx - bw_guess * .75, base_y - 14 * S, cx + bw_guess * .75, base_y + 26 * S], fill=(0, 0, 0, 120))
    im.alpha_composite(sh.filter(ImageFilter.GaussianBlur(14 * S)))
    mk = lambda *a, **k: None
    if shape == 'flacon':   # persegi, kaca tebal
        bw, bhh = bh * .50, bh * .62; x0, y0 = cx - bw / 2, base_y - bhh
        outer = rr_mask(bw, bhh, int(bw * .09)); paste_arr(im, shade_cyl(int(bw), int(bhh), arr((235, 240, 245)), spec=.2, dark=.78, glass=True), outer, x0, y0)
        iw, ih = bw * .84, bhh * .74; ix, iy = x0 + (bw - iw) / 2, y0 + bhh * .17
        paste_arr(im, liquid_fill(iw, ih, liquid), rr_mask(iw, ih, int(iw * .06)), ix, iy)
        lw, lh = bw * .5, bhh * .3; lx, ly = cx - lw / 2, y0 + bhh * .46
        lab = Image.new('RGBA', (int(lw), int(lh)), (250, 245, 235, 205)); lm = rr_mask(lw, lh, 6 * S); lab.putalpha(Image.composite(lab.split()[3], Image.new('L', lab.size, 0), lm)); im.alpha_composite(lab, (int(lx), int(ly)))
        logo_stamp(im, cx, ly + lh / 2, lw * .72, color=(60, 48, 36))
        cap(im, 'c', cx - bw * .2, y0 - bh * .17, bw * .4, bh * .17, capm); cap(im, 'c', cx - bw * .13, y0 - bh * .04, bw * .26, bh * .05, 'gold' if capm != 'gold' else 'silver')
        return base_y - bhh - bh * .17
    if shape == 'round':
        r = bh * .27; cyc = base_y - r
        m = Image.new('L', im.size, 0); ImageDraw.Draw(m).ellipse([cx - r, cyc - r, cx + r, cyc + r], fill=255)
        full = shade_cyl(int(2 * r), int(2 * r), arr((235, 240, 245)), spec=.25, dark=.7, glass=True); gm = Image.new('L', (int(2 * r), int(2 * r)), 0); ImageDraw.Draw(gm).ellipse([0, 0, 2 * r - 1, 2 * r - 1], fill=255)
        paste_arr(im, full, gm, cx - r, cyc - r)
        ir = r * .88; lq = liquid_fill(2 * ir, 2 * ir, liquid); lm = Image.new('L', (int(2 * ir), int(2 * ir)), 0); ImageDraw.Draw(lm).ellipse([0, 0, 2 * ir - 1, 2 * ir - 1], fill=255)
        paste_arr(im, lq, lm, cx - ir, cyc - ir + r * .04)
        logo_stamp(im, cx, cyc + r * .05, r * 1.1, color=(250, 240, 220))
        nw, nh = r * .5, bh * .09; cap(im, 'n', cx - nw / 2, cyc - r - nh * .6, nw, nh * 1.2, 'silver')
        cap(im, 'c', cx - r * .38, cyc - r - nh * .6 - bh * .17, r * .76, bh * .17, capm, round_=False)
        return cyc - r - bh * .26
    if shape in ('cyl', 'tall'):
        bw = bh * (.36 if shape == 'cyl' else .26); bhh = bh * (.66 if shape == 'cyl' else .76); x0, y0 = cx - bw / 2, base_y - bhh
        paste_arr(im, shade_cyl(int(bw), int(bhh), arr((235, 240, 245)), spec=.22, dark=.7, glass=True), rr_mask(bw, bhh, int(bw * .12)), x0, y0)
        iw, ih = bw * .86, bhh * .84; paste_arr(im, liquid_fill(iw, ih, liquid), rr_mask(iw, ih, int(iw * .1)), x0 + (bw - iw) / 2, y0 + bhh * .1)
        logo_stamp(im, cx, y0 + bhh * .56, bw * .6, color=(250, 240, 220))
        cap(im, 'c', cx - bw * .36, y0 - bh * .13, bw * .72, bh * .14, capm)
        return y0 - bh * .13
    if shape == 'alu':   # botol alumunium refill
        bw, bhh = bh * .36, bh * .58; x0, y0 = cx - bw / 2, base_y - bhh
        paste_arr(im, shade_cyl(int(bw), int(bhh), arr((196, 200, 208)), spec=.22, dark=.55), rr_mask(bw, bhh, int(bw * .16)), x0, y0)
        sw, shh = bw * .62, bh * .13; paste_arr(im, shade_cyl(int(sw), int(shh), arr((190, 194, 202)), spec=.25, dark=.55), rr_mask(sw, shh, int(sw * .2)), cx - sw / 2, y0 - shh * .85)
        nw, nh = bw * .36, bh * .1; paste_arr(im, shade_cyl(int(nw), int(nh), arr((180, 184, 192)), spec=.25, dark=.55), rr_mask(nw, nh, 4), cx - nw / 2, y0 - shh * .85 - nh * .9)
        cw, ch = bw * .4, bh * .1; cap(im, 'c', cx - cw / 2, y0 - shh * .85 - nh * .9 - ch * .85, cw, ch, 'silver')
        # label berwarna tema (tanpa teks)
        lw, lh = bw * .94, bhh * .5; ly = y0 + bhh * .3
        lab = Image.new('RGB', (int(lw), int(lh)), (0, 0, 0)); a = np.broadcast_to(arr(liquid), (int(lh), int(lw), 3)) * shade_cyl(int(lw), int(lh), arr((1, 1, 1)), spec=.25, dark=.7)[..., :1] / 255 * 1.0
        a = shade_cyl(int(lw), int(lh), arr(liquid), spec=.24, dark=.65)
        paste_arr(im, a, Image.new('L', (int(lw), int(lh)), 255), cx - lw / 2, ly)
        d.rectangle([cx - lw / 2, ly + lh * .06, cx + lw / 2, ly + lh * .1], fill=(255, 255, 255, 110))
        logo_stamp(im, cx, ly + lh * .5, bw * .7, color=(252, 244, 228))
        for k in range(4):
            c = [(255, 255, 255, 190), (255, 255, 255, 130), (255, 255, 255, 90), (255, 255, 255, 60)][k]
            d.rounded_rectangle([cx - bw * .3, ly + lh * (.7 + k * .06), cx + bw * (.3 - k * .06), ly + lh * (.74 + k * .06)], radius=3, fill=c)
        return y0 - shh - nh - ch
    if shape == 'spray':
        bw, bhh = bh * .3, bh * .62; x0, y0 = cx - bw / 2, base_y - bhh
        paste_arr(im, shade_cyl(int(bw), int(bhh), arr(liquid), spec=.24, dark=.6, glass=True), rr_mask(bw, bhh, int(bw * .16)), x0, y0)
        logo_stamp(im, cx, y0 + bhh * .55, bw * .62, color=(255, 255, 255))
        cap(im, 'c', cx - bw * .3, y0 - bh * .06, bw * .6, bh * .07, 'silver')
        nw, nh = bw * .26, bh * .1; cap(im, 'c', cx - nw / 2, y0 - bh * .16, nw, nh, capm)
        d.rectangle([cx + nw / 2, y0 - bh * .15, cx + nw / 2 + bw * .22, y0 - bh * .125], fill=(60, 60, 64, 255))
        return y0 - bh * .17
    if shape == 'atomizer':
        bw, bhh = bh * .2, bh * .6; x0, y0 = cx - bw / 2, base_y - bhh
        paste_arr(im, shade_cyl(int(bw), int(bhh), arr(METAL[capm] if capm in METAL else (200, 200, 200)), spec=.24, dark=.55), rr_mask(bw, bhh, int(bw * .2)), x0, y0)
        wn, hn = bw * .8, bhh * .4; paste_arr(im, liquid_fill(wn, hn, liquid), rr_mask(wn, hn, 6), cx - wn / 2, y0 + bhh * .28)
        d.rounded_rectangle([cx - wn / 2, y0 + bhh * .28, cx + wn / 2, y0 + bhh * .68], radius=6, outline=(255, 255, 255, 120), width=2 * S)
        cap(im, 'c', cx - bw * .32, y0 - bh * .1, bw * .64, bh * .1, 'black')
        return y0 - bh * .1
    if shape == 'giftbox':
        bw, bhh = bh * .8, bh * .36; x0, y0 = cx - bw / 2, base_y - bhh
        ac = arr(accent); body = shade_cyl(int(bw), int(bhh), ac * .8, spec=.15, dark=.75)
        paste_arr(im, body, rr_mask(bw, bhh, 10 * S), x0, y0)
        lid_h = bhh * .2; paste_arr(im, shade_cyl(int(bw * 1.04), int(lid_h), ac * .95, spec=.15, dark=.8), rr_mask(bw * 1.04, lid_h, 8 * S), x0 - bw * .02, y0 - lid_h * .4)
        d.rectangle([cx - bw * .05, y0 - lid_h * .4, cx + bw * .05, base_y], fill=(250, 240, 220, 230))
        # dua botol mini di depan
        for off, ph, sh_ in [(-bw * .24, bh * .52, 'flacon'), (bw * .22, bh * .46, 'cyl')]:
            bottle(im, sh_, cx + off, y0 + bhh * .25, ph, theme)
        d.rectangle([x0, y0 + bhh * .55, x0 + bw, y0 + bhh], fill=(0, 0, 0, 0))
        # bagian depan kotak menutupi dasar botol
        front = shade_cyl(int(bw), int(bhh * .5), ac * .75, spec=.15, dark=.75); paste_arr(im, front, rr_mask(bw, bhh * .5, 8 * S), x0, y0 + bhh * .5)
        d.rectangle([cx - bw * .05, y0 + bhh * .5, cx + bw * .05, base_y], fill=(250, 240, 220, 230))
        logo_stamp(im, cx - bw * .27, y0 + bhh * .74, bw * .22, color=(250, 235, 200))
        return y0 - bh * .5

def reflection(im, sy, fade=0.28):
    w, h = im.size
    region = im.crop((0, int(sy - (h - sy)), w, sy)).transpose(Image.FLIP_TOP_BOTTOM)
    a = region.split()[3]; mask = np.linspace(fade * 255, 0, region.height, dtype=np.float32)[:, None]
    m = (np.array(a, dtype=np.float32) / 255 * mask).astype(np.uint8)
    region.putalpha(Image.fromarray(m)); region = region.filter(ImageFilter.GaussianBlur(2 * S)); im.alpha_composite(region, (0, sy))

def finish(im, path, size=(W, H)):
    im = im.convert('RGB').resize(size, Image.LANCZOS)
    arr_ = np.array(im).astype(np.float32); h, w = arr_.shape[:2]
    yy, xx = np.mgrid[0:h, 0:w].astype(np.float32); v = 1 - 0.28 * (((xx - w / 2) / (w / 2)) ** 2 + ((yy - h / 2) / (h / 2)) ** 2) / 2
    arr_ *= v[..., None]; noise = np.random.RandomState(7).normal(0, 1.6, arr_.shape); arr_ += noise
    Image.fromarray(np.clip(arr_, 0, 255).astype(np.uint8)).save(path, quality=88, optimize=True)

def render_product(p, variant=0):
    seed = hash(p['slug']) & 0xffff
    im, sy = background(p['theme'], seed + variant)
    top, bot, liquid, capm, accent, pr = D.THEMES[p['theme']]
    im = props(im, pr, accent, sy, seed)
    w, h = im.size
    if variant == 0: cx, base, bh = w * .5, sy + h * .035, h * .70
    else: cx, base, bh = w * .42, sy + h * .05, h * .80
    if p['shape'] == 'giftbox': bh *= 1.05
    if p['shape'] == 'atomizer': bh *= 1.1
    bottle(im, p['shape'], cx, base, bh, p['theme'], seed)
    if variant == 1:  # komposisi kedua: botol pendamping kecil + properti
        bottle(im, 'atomizer' if p['shape'] != 'atomizer' else 'cyl', w * .76, sy + h * .03, h * .34, p['theme'])
    reflection(im, sy)
    return im


SCENT_SCENES={'citrus':('mist_citrus',['citrus'],'round'),'floral':('wanita_rose',['petal'],'flacon'),'fruity':('wanita_peach',['petal','citrus'],'round'),
 'woody':('pria_woody',['wood'],'flacon'),'sweet':('mist_vanilla',['soft','petal'],'cyl'),'aquatic':('pria_fresh',['drops'],'flacon'),
 'fresh':('unisex_clear',['drops','leaf'],'tall'),'musky':('unisex_musk',['soft'],'cyl'),'spicy':('unisex_oud',['sparkle'],'flacon'),
 'amber':('unisex_amber',['sparkle','soft'],'flacon'),'aromatic':('unisex_vetiver',['leaf'],'tall'),'powdery':('wanita_lilac',['soft','petal'],'tall'),'green':('pria_green',['leaf'],'cyl')}

def scene(theme, shapes, w0, h0, seed, extra_props=None, scale=.7):
    im, sy = background(theme, seed, w0, h0); top, bot, liquid, capm, accent, pr = D.THEMES[theme]
    im = props(im, extra_props or pr, accent, sy, seed); w, h = im.size
    n = len(shapes)
    for i, sh in enumerate(shapes):
        cx = w * (0.5 if n == 1 else .5 + (i - (n - 1) / 2) * (.30 if w0 >= h0 else .33))
        k = 1.0 if (n == 1 or i == (n // 2)) else .86
        bottle(im, sh, cx, sy + h * .035 + (0 if k == 1 else h * .012), h * scale * k * (1.05 if sh == 'giftbox' else 1), theme, seed + i)
    reflection(im, sy); return im

def extras():
    man = []
    def save(name, im, size, alt, kind):
        finish(im, os.path.join(OUT, name), size); man.append(dict(file=name, alt=alt, jenis=kind, status='ilustrasi-demo'))
    cats = {'dp-cat-pria.jpg':('pria_navy',['flacon','cyl','tall']),'dp-cat-wanita.jpg':('wanita_rose',['round','flacon','tall']),
            'dp-cat-unisex.jpg':('unisex_amber',['cyl','flacon','tall']),'dp-cat-bodymist.jpg':('mist_pink',['spray','spray','spray']),
            'dp-cat-travel.jpg':('pria_fresh',['atomizer','atomizer','atomizer']),'dp-cat-giftset.jpg':('gift_ivory',['giftbox']),
            'dp-cat-refill.jpg':('unisex_clear',['alu','alu','alu']),'dp-cat-botol.jpg':('pria_woody',['flacon','round','cyl'])}
    for i, (fn, (th, sh)) in enumerate(cats.items()):
        save(fn, scene(th, sh, 800, 1000, 100 + i, scale=.54 if len(sh) > 1 else .7), (600, 750), 'Visual kategori ' + fn[7:-4], 'kategori')
    for i, (k, (th, pr, sh)) in enumerate(SCENT_SCENES.items()):
        save(f'dp-aroma-{k}.jpg', scene(th, [sh], 800, 800, 200 + i, extra_props=pr, scale=.62), (640, 640), 'Visual keluarga aroma ' + k, 'aroma')
    for i, b in enumerate(D.BRANDS):
        th = ['pria_fresh', 'pria_fresh', 'pria_black', 'unisex_amber', 'pria_woody', 'unisex_vetiver', 'wanita_rose'][i]
        save(f'dp-brand-{b[3]}.jpg', scene(th, ['flacon', 'round', 'cyl'] if i % 2 == 0 else ['tall', 'flacon', 'alu'], 1200, 560, 300 + i, scale=.62), (1200, 560), f'Banner brand {b[0]} (visual ilustrasi)', 'brand')
    save('dp-hero-1.jpg', scene('pria_oud' if False else 'unisex_oud', ['flacon', 'round', 'cyl'], 1400, 760, 400, scale=.66), (1400, 760), 'Hero Djakarta Parfum', 'hero')
    save('dp-hero-2.jpg', scene('wanita_rose', ['round', 'flacon', 'tall'], 1400, 760, 401, scale=.66), (1400, 760), 'Hero koleksi wanita', 'hero')
    save('dp-promo-banner.jpg', scene('gift_black', ['giftbox', 'flacon'], 1400, 560, 402, scale=.6), (1400, 560), 'Banner promo', 'promo')
    save('dp-about.jpg', scene('unisex_musk', ['cyl', 'flacon', 'round'], 1200, 800, 403, scale=.6), (1200, 800), 'Tentang Djakarta Parfum', 'about')
    json.dump(man, open(os.path.join(ROOT, 'database', 'image_manifest_aset.json'), 'w'), ensure_ascii=False, indent=1)

def main():
    if 'extras' in sys.argv[1:]: extras(); return
    os.makedirs(OUT, exist_ok=True); manifest = []
    only = set(sys.argv[1:])
    for p in D.PRODUCTS:
        if only and p['slug'] not in only: continue
        fn = f"dp-p-{p['slug']}.jpg"; fn2 = f"dp-p-{p['slug']}-2.jpg"
        finish(render_product(p, 0), os.path.join(OUT, fn)); finish(render_product(p, 1), os.path.join(OUT, fn2))
        manifest.append(dict(produk=p['nama'], slug=p['slug'], kategori=p['kat'], brand=p['brand'], format=p['fmt'], file=fn, galeri=[fn2],
                             alt=f"Ilustrasi botol {p['nama']} ({p['kat']}) — visual demo", status='ilustrasi-demo (bukan foto resmi)'))
        print('ok', p['slug'], flush=True)
    if not only: json.dump(manifest, open(os.path.join(ROOT, 'database', 'image_manifest_produk.json'), 'w'), ensure_ascii=False, indent=1)

if __name__ == '__main__': main()
