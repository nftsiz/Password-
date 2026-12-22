# El Izi logosu: beyaz zemini saydam yapar, cevresine beyaz "cikartma" kenari ekler, site ve uygulama simgelerini uretir.
from PIL import Image, ImageDraw, ImageFilter, ImageChops
import sys, os
src, site, kasa, android = sys.argv[1:5]
im = Image.open(src).convert('RGBA')
W, H = im.size
# beyaza yakin pikseller
rgb = im.convert('RGB')
r, g, b = rgb.split()
mn = ImageChops.darker(ImageChops.darker(r, g), b)
beyaz = mn.point(lambda v: 255 if v > 235 else 0)
# kenarlardan baglanan beyaz alani bul (flood fill)
dolgu = beyaz.copy()
for p in [(0, 0), (W-1, 0), (0, H-1), (W-1, H-1)]:
    ImageDraw.floodfill(dolgu, p, 128, thresh=0)
zemin = dolgu.point(lambda v: 255 if v == 128 else 0)
sekil = ImageChops.invert(zemin)                       # logo + ic beyazlar
kenar = sekil.filter(ImageFilter.MaxFilter(25))         # beyaz cerceve payi
kenar = kenar.filter(ImageFilter.GaussianBlur(2)).point(lambda v: 255 if v > 127 else 0).filter(ImageFilter.GaussianBlur(1.2))
out = Image.new('RGBA', (W, H), (255, 255, 255, 0))
out.putalpha(kenar)
out = Image.composite(im, out, sekil.filter(ImageFilter.GaussianBlur(0.8)))
out = out.crop(out.getbbox())
def kaydet(img, yol, w):
    h = round(img.height * w / img.width); img.resize((w, h), Image.LANCZOS).save(yol, optimize=True)
kaydet(out, f'{site}/img/logo.png', 900)
kaydet(out, f'{site}/img/logo-kucuk.png', 160)
# kare simge yardimcisi: beyaz zemin, ortada logo
def kare(n, oran=0.86, yuvarlak=False, zem=(255, 255, 255, 255)):
    S = n*4; z = Image.new('RGBA', (S, S), zem)
    if yuvarlak:
        m = Image.new('L', (S, S), 0); ImageDraw.Draw(m).rounded_rectangle([0, 0, S-1, S-1], radius=S*0.22, fill=255); z.putalpha(m)
    L = out.copy(); L.thumbnail((int(S*oran), int(S*oran)), Image.LANCZOS)
    z.alpha_composite(L, ((S-L.width)//2, (S-L.height)//2))
    return z.resize((n, n), Image.LANCZOS)
for kl in (site, kasa):
    kare(180, .84).save(f'{kl}/apple-touch-icon.png')
kare(32, .96).save(f'{site}/favicon.png'); kare(192, .9, True).save(f'{site}/img/simge-192.png')
kare(512, .9, True).save(f'{site}/img/paylas.png')
kare(192, .88, True).save(f'{kasa}/ikon-192.png'); kare(512, .88, True).save(f'{kasa}/ikon-512.png')
kare(512, .70).save(f'{kasa}/ikon-maskable-512.png')
# Android
res = f'{android}/app/src/main/res'
for d, n in {'mdpi': 48, 'hdpi': 72, 'xhdpi': 96, 'xxhdpi': 144, 'xxxhdpi': 192}.items():
    kare(n, .88, True).save(f'{res}/mipmap-{d}/ic_launcher.png')
    fg = n*108//48
    # on plan: saydam, logo guvenli alanda (ortadaki %66)
    S = fg*4; f = Image.new('RGBA', (S, S), (0, 0, 0, 0)); L = out.copy(); L.thumbnail((int(S*.62),)*2, Image.LANCZOS)
    f.alpha_composite(L, ((S-L.width)//2, (S-L.height)//2)); f.resize((fg, fg), Image.LANCZOS).save(f'{res}/mipmap-{d}/ic_launcher_foreground.png')
    Image.new('RGBA', (fg, fg), (255, 255, 255, 255)).save(f'{res}/mipmap-{d}/ic_launcher_background.png')
    # tek renk (Android 13 temali simge): logonun siluetini kullan
    a = f.getchannel('A'); mono = Image.new('RGBA', f.size, (0, 0, 0, 0)); mono.putalpha(a)
    mono.resize((fg, fg), Image.LANCZOS).save(f'{res}/mipmap-{d}/ic_launcher_monochrome.png')
    sp = {'mdpi': 160, 'hdpi': 240, 'xhdpi': 320, 'xxhdpi': 480, 'xxxhdpi': 640}[d]
    kare(sp, .9, True).save(f'{res}/drawable-{d}/acilis.png')
print('tamam', out.size)
