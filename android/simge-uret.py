# Modern simge: mor gradyan zemin, ustte beyaz "kasa" kutusu ve icinde lira isareti
from PIL import Image, ImageDraw, ImageFont
import os, sys
FONT='/usr/share/fonts/opentype/inter/Inter-ExtraBold.otf'
A,B=(0x5b,0x2a,0x7a),(0x8a,0x4b,0xb5)
def zemin(S):
    g=Image.new('RGBA',(S,S)); d=ImageDraw.Draw(g)
    for y in range(S):
        t=y/S; d.line([(0,y),(S,y)],fill=tuple(int(A[i]+(B[i]-A[i])*t) for i in range(3))+(255,))
    return g
def cizim(S, renk=(255,255,255,255), olcek=1.0):
    im=Image.new('RGBA',(S,S),(0,0,0,0)); d=ImageDraw.Draw(im)
    c=S/2; w=S*0.50*olcek; h=S*0.40*olcek; top=c-h/2+S*0.03*olcek
    # kasa govdesi
    d.rounded_rectangle([c-w/2,top,c+w/2,top+h],radius=S*0.07*olcek,fill=renk)
    # kapak tutamagi
    d.rounded_rectangle([c-w*0.22,top-S*0.075*olcek,c+w*0.22,top-S*0.025*olcek],radius=S*0.02*olcek,fill=renk)
    # para yuvasi (saydam)
    f=ImageFont.truetype(FONT,int(S*0.30*olcek))
    m=Image.new('L',(S,S),0); ImageDraw.Draw(m).text((c,top+h*0.52),"₺",font=f,fill=255,anchor="mm")
    im.putalpha(Image.composite(Image.new('L',(S,S),0),im.getchannel('A'),m))
    return im
def tam(n, yuvarlak=True):
    S=n*4; z=zemin(S)
    if yuvarlak:
        mask=Image.new('L',(S,S),0); ImageDraw.Draw(mask).rounded_rectangle([0,0,S-1,S-1],radius=S*0.22,fill=255)
        z.putalpha(mask)
    z.alpha_composite(cizim(S))
    return z.resize((n,n),Image.LANCZOS)
def kare(n,olcek=1.0):  # maskelenebilir (kenarlar dolu)
    S=n*4; z=zemin(S); z.alpha_composite(cizim(S,olcek=olcek)); return z.resize((n,n),Image.LANCZOS)
w=sys.argv[1]; a=sys.argv[2]
tam(192).save(f'{w}/ikon-192.png'); tam(512).save(f'{w}/ikon-512.png')
kare(512,0.8).save(f'{w}/ikon-maskable-512.png'); kare(180).save(f'{w}/apple-touch-icon.png')
cizim(96*4).resize((96,96),Image.LANCZOS).save(f'{w}/ikon-rozet.png')
# Android
res=f'{a}/app/src/main/res'
for d,n in {'mdpi':48,'hdpi':72,'xhdpi':96,'xxhdpi':144,'xxxhdpi':192}.items():
    os.makedirs(f'{res}/mipmap-{d}',exist_ok=True)
    tam(n).save(f'{res}/mipmap-{d}/ic_launcher.png')
    # uyarlanabilir simge on plani: 108dp tuvalin ortadaki 66%'si guvenli alan
    fg=n*108//48; S=fg*4; im=cizim(S,olcek=0.74); im.resize((fg,fg),Image.LANCZOS).save(f'{res}/mipmap-{d}/ic_launcher_foreground.png')
    mono=cizim(S,renk=(0,0,0,255),olcek=0.74); mono.resize((fg,fg),Image.LANCZOS).save(f'{res}/mipmap-{d}/ic_launcher_monochrome.png')
    zemin(fg).save(f'{res}/mipmap-{d}/ic_launcher_background.png')
    bn={'mdpi':24,'hdpi':36,'xhdpi':48,'xxhdpi':72,'xxxhdpi':96}[d]
    cizim(bn*4,olcek=1.15).resize((bn,bn),Image.LANCZOS).save(f'{res}/drawable-{d}/ic_bildirim.png')
    sp={'mdpi':160,'hdpi':240,'xhdpi':320,'xxhdpi':480,'xxxhdpi':640}[d]
    os.makedirs(f'{res}/drawable-{d}',exist_ok=True); tam(sp).save(f'{res}/drawable-{d}/acilis.png')
print('ikonlar tamam')
