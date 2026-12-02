#!/usr/bin/env python3
"""Ham kapak PNG -> dither + PNG/JPG + doğrulama (3:4, 1:1, 330 px, kontrast, kenar payı) + onizleme.jpg"""
import sys, json, os, numpy as np
from PIL import Image, ImageDraw
src, dst = sys.argv[1], sys.argv[2]; os.makedirs(dst, exist_ok=True)
info = json.load(open(f'{src}/info.json')); rng = np.random.default_rng(3); rep = {}
def lum(c):
    c = np.array(c) / 255.0; c = np.where(c <= 0.03928, c / 12.92, ((c + 0.055) / 1.055) ** 2.4); return 0.2126 * c[0] + 0.7152 * c[1] + 0.0722 * c[2]
def cr(a, b): A, B = lum(a), lum(b); return (max(A, B) + .05) / (min(A, B) + .05)
CREAM, GOLD = (244, 241, 232), (201, 168, 76); outs = {}
for v in 'AB':
    im = np.asarray(Image.open(f'{src}/ham-{v}.png').convert('RGB')).astype(np.float32)
    d = np.clip(np.round(im + rng.uniform(-1.0, 1.0, im.shape[:2])[..., None]), 0, 255).astype(np.uint8)   # dither (banding yok)
    img = Image.fromarray(d, 'RGB'); img.save(f'{dst}/qr-masa-kapak-{v}.png'); img.save(f'{dst}/qr-masa-kapak-{v}.jpg', quality=92, subsampling=0, optimize=True)
    outs[v] = img; a = d.astype(int)
    # metin kutusu (krem/altın piksel) y 400–900
    reg = a[400:900]; m = (np.abs(reg - np.array(CREAM)).sum(2) < 40) | (np.abs(reg - np.array(GOLD)).sum(2) < 50)
    ys, xs = np.where(m); ty0, ty1, tx0, tx1 = ys.min() + 400, ys.max() + 400, xs.min(), xs.max()
    rows = np.where(m.any(1))[0] + 400; gaps = np.where(np.diff(rows) > 12)[0]
    # hap
    inf = info[v]; g = inf['group']; gx0, gy0, gx1, gy1 = g
    bg_head = tuple(int(x) for x in a[600, 20]); bg_obj = tuple(int(x) for x in a[900, 40])
    res = dict(punto=inf['fs'], metin_kutusu=[int(tx0), int(ty0), int(tx1), int(ty1)], metin_genislik=int(tx1 - tx0), grup=[round(gx0), round(gy0), round(gx1), round(gy1)], grup_genislik=round(gx1 - gx0),
      kontrast_krem=round(cr(CREAM, bg_head), 2), kontrast_altin=round(cr(GOLD, bg_head), 2), logo_kutusu=[round(x) for x in inf['logo']], hap=[round(x) for x in inf['hap']])
    res['satir_adedi'] = len(inf['hlRect']); res['satir_araligi_px'] = round(inf['hlRect'][1][1] - inf['hlRect'][0][1]); res['330px_satir_araligi'] = round(res['satir_araligi_px'] * 330 / 1080, 1)
    # kırpım kenar payı: kritik = hap, metin, grup (3:4 y240–1680, 1:1 y420–1500: yalnız 1:1'e giren içerik)
    res['pay_3x4'] = dict(ust=round(min(inf['hap'][1], ty0) - 240), alt=round(1680 - max(inf['logo'][3], gy1)))
    res['pay_1x1'] = dict(ust=round(ty0 - 420), alt=round(1500 - gy1))
    res['yan_pay_min'] = round(min(tx0, 1080 - tx1, gx0, 1080 - gx1)); res['sag_ust_160_bos'] = bool(a[0:160, 920:1080].reshape(-1, 3).std(0).max() < 3)
    res['jpg_kb'] = round(os.path.getsize(f'{dst}/qr-masa-kapak-{v}.jpg') / 1024)
    ok = res['punto'] >= 170 and res['kontrast_krem'] >= 4.5 and res['kontrast_altin'] >= 4.5 and res['pay_3x4']['ust'] >= 40 and res['pay_3x4']['alt'] >= 40 and res['pay_1x1']['ust'] >= 40 and res['pay_1x1']['alt'] >= 40 and res['grup_genislik'] >= 900 and res['sag_ust_160_bos'] and res['jpg_kb'] <= 2048 and res['330px_satir_araligi'] >= 30 and res['satir_adedi'] == 2
    res['gecti'] = bool(ok); rep[v] = res
json.dump(rep, open(f'{dst}/kapak-dogrulama.json', 'w'), indent=1, ensure_ascii=False)
# önizleme: A|B, 9:16 + 3:4 + 1:1 çerçeveleri ve 330 px küçük
W = 540; pad = 20; sheet = Image.new('RGB', (W * 2 + pad * 4 + 330 * 2, 960 + pad * 2), (30, 30, 30)); dr = ImageDraw.Draw(sheet)
for i, v in enumerate('AB'):
    t = outs[v].resize((W, 960)); d2 = ImageDraw.Draw(t); s = W / 1080
    d2.rectangle([0, 240 * s, W - 1, 1680 * s], outline=(255, 80, 80), width=2); d2.rectangle([0, 420 * s, W - 1, 1500 * s], outline=(80, 160, 255), width=2)
    sheet.paste(t, (pad + i * (W + pad), pad))
sheet.paste(outs['A'].resize((330, 587)), (pad * 3 + W * 2, pad)); sheet.paste(outs['B'].resize((330, 587)), (pad * 4 + W * 2 + 330, pad))
sheet.save(f'{dst}/onizleme.jpg', quality=90)
print(json.dumps(rep, ensure_ascii=False, indent=1))
