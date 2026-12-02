#!/usr/bin/env python3
"""Gerçek https://plus.qrmenuofficial.com/?masa=masa-N adreslerinden QR matrisleri (qr-data.json)."""
import json, qrcode, os
def mat(url):
    q = qrcode.QRCode(error_correction=qrcode.constants.ERROR_CORRECT_M, border=0, box_size=1)
    q.add_data(url); q.make(fit=True)
    return [[1 if c else 0 for c in row] for row in q.get_matrix()]
d = {"ortak": {"url": "https://plus.qrmenuofficial.com/", "m": mat("https://plus.qrmenuofficial.com/")}, "masalar": {}}
for n in range(1, 31):
    u = f"https://plus.qrmenuofficial.com/?masa=masa-{n}"
    d["masalar"][str(n)] = {"url": u, "m": mat(u)}
out = os.path.join(os.path.dirname(__file__), "qr-data.json")
json.dump(d, open(out, "w"), separators=(",", ":"))
print("yazıldı", out, len(d["masalar"]), "kod,", len(d["ortak"]["m"]), "modül")
