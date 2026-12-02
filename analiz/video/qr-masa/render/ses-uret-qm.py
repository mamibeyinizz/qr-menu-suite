#!/usr/bin/env python3
"""QR Masa Reels sesi — yalnız numpy sentezi (telifsiz). Çıktı: ham wav'lar (bed.wav, sfx.wav). Anlatım/telaffuz YOK."""
import numpy as np, json, subprocess, sys, os, wave
SR = 48000; DUR = 25.0; N = int(SR * DUR)
out = sys.argv[1] if len(sys.argv) > 1 else '.'
TL = json.loads(subprocess.check_output(['node', '-e', "console.log(JSON.stringify(require('../timeline-qm.js')))"], cwd=os.path.dirname(os.path.abspath(__file__))))
rng = np.random.default_rng(7)
t = np.arange(N) / SR
def env(a, b, fi=0.05, fo=0.2):
    return np.clip(np.minimum((t - a) / fi, (b - t) / fo), 0, 1)
def tone(f, a, d, dec=6.0, amp=1.0, harm=((1, 1.0),), atk=0.004):
    n = int(d * SR); x = np.arange(n) / SR
    s = sum(h * np.sin(2 * np.pi * f * k * x) for k, h in harm)
    e = np.minimum(x / atk, 1) * np.exp(-dec * x)
    y = np.zeros(N); i = int(a * SR); y[i:i + n] = (s * e * amp)[: N - i]; return y
def noise_burst(a, d, lp=0.2, dec=30, amp=1.0):
    n = int(d * SR); x = np.arange(n) / SR; w = rng.standard_normal(n)
    for _ in range(3): w = np.convolve(w, np.ones(int(1 / lp) if lp < 1 else 1) / (1 / lp if lp < 1 else 1), 'same')
    y = np.zeros(N); i = int(a * SR); y[i:i + n] = (w * np.exp(-dec * x) * amp)[: N - i]; return y
sc = {s['id']: s for s in TL['scenes']}
# ---------- ambient bed ----------
bed = np.zeros(N)
def pad(freqs, a, b, amp, detune=0.0, lfo=0.15):
    y = np.zeros(N)
    for k, f in enumerate(freqs):
        ph = rng.uniform(0, 6.28)
        y += np.sin(2 * np.pi * (f * (1 + detune * (k % 2 * 2 - 1))) * t + ph) * (0.7 + 0.3 * np.sin(2 * np.pi * lfo * t + ph))
    return y * env(a, b, 0.8, 0.8) * amp
bed += pad([110, 164.8], 0, 2.9, 0.022, 0.001, 0.25)                                       # kanca: çok hafif zemin
bed += pad([110, 116.5, 164.8], sc[2]['t0'], sc[2]['t1'] + 0.4, 0.05, 0.002, 0.35)           # gerilim: düşük, hafif kararsız
pulse_rate = np.interp(t, [7.5, 12], [1.6, 3.4]); pulse = 0.5 + 0.5 * np.sin(2 * np.pi * np.cumsum(pulse_rate) / SR)
bed += pad([146.8, 220, 293.7], sc[3]['t0'], sc[3]['t1'] + 0.3, 0.045, 0.001, 0.2) * (0.6 + 0.4 * pulse)  # ritim yükselir
bed += pad([196, 246.9, 293.7, 392], sc[4]['t0'], sc[4]['t1'] + 0.4, 0.04, 0.0005, 0.12)
bed += pad([220, 277.2, 329.6], sc[5]['t0'], sc[5]['t1'] + 0.4, 0.045, 0.0003, 0.08)           # sakin, kontrol hissi
bed += pad([196, 293.7, 392], sc[6]['t0'], 24.85, 0.05, 0.0, 0.05) * np.where(t > 24.0, np.clip((24.9 - t) / 0.9, 0, 1), 1)
# sahne 3-4 hafif hi-hat benzeri ritim
for k in np.arange(7.8, 12.0, 0.5): bed += noise_burst(k, 0.05, 0.5, 70, 0.012)
bed *= 1.0
# ---------- efektler ----------
sfx = np.zeros(N)
sfx += tone(95, 0.0, 0.45, 9, 0.9, ((1, 1), (2, 0.25))) + noise_burst(0.0, 0.08, 0.4, 40, 0.15)  # kanca vuruşu
g0, g1 = TL['gridFill']; per = (g1 - g0) / 30
for i in range(30):  # dijital tık dizisi (30 tık, 1,2 sn)
    sfx += tone(1500 + 40 * (i % 6), g0 + i * per, 0.03, 140, 0.22) + noise_burst(g0 + i * per, 0.006, 0.7, 400, 0.05)
b = TL['bubbles']
sfx += tone(880, b[0]['a'], 0.9, 4.5, 0.3, ((1, 1), (2.76, 0.3), (5.4, 0.1)))                    # 1) zil: tok çan
sfx += tone(660, b[1]['a'], 0.35, 7, 0.28, ((1, 1), (2, .2))) + tone(990, b[1]['a'] + 0.12, 0.5, 6, 0.28, ((1, 1), (2, .2)))  # 2) iki nota
for k, f in enumerate([523.3, 659.3, 784.0]): sfx += tone(f, b[2]['a'] + k * 0.09, 0.4, 7, 0.25, ((1, 1), (3, .1)))                # 3) üçlü arpej
# çubuk dolarken yükselen ton (panel kırpması gelince zamanı panel animasyonuna göre ayarlanır)
ra, rb = 19.6, 21.6; m = (t >= ra) & (t <= rb); f = np.interp(t, [ra, rb], [300, 640]); ph = 2 * np.pi * np.cumsum(f) / SR
sfx += np.sin(ph) * m * 0.12 * np.minimum((t - ra) / 0.15, 1) * np.clip((rb - t) / 0.2, 0, 1)
sfx += tone(150, 21.65, 0.3, 9, 0.35) + tone(142, 21.8, 0.35, 8, 0.28)                              # sıfır çubuk: kısa alçak uyarı
# döngü kapanış: temiz son
sfx += tone(392, 22.55, 0.8, 5, 0.18) + tone(587, 22.55, 0.8, 5, 0.1)
def stereo(x, pan=0.0, wide=0.0):
    d = np.roll(x, int(wide * SR)); L = x * (1 - pan) * .5 + d * .1; R = x * (1 + pan) * .5 + np.roll(x, 0) * .1; return np.stack([L, R], 1)
def lowpass(x, fc):
    a = np.exp(-2 * np.pi * fc / SR); y = np.zeros_like(x); s = 0.0
    for i in range(len(x)): s = (1 - a) * x[i] + a * s; y[i] = s
    return y
bed = lowpass(bed, 2200)
def write(path, x):
    x = np.clip(x, -1, 1); w = wave.open(path, 'wb'); w.setnchannels(2); w.setsampwidth(2); w.setframerate(SR); w.writeframes((x * 32767).astype('<i2').tobytes()); w.close()
os.makedirs(out, exist_ok=True)
write(f'{out}/sfx.wav', stereo(sfx * 0.8, 0.0, 0.012))
write(f'{out}/mix.wav', stereo(bed * 0.9 + sfx * 0.8, 0.0, 0.012))
print('ses üretildi')
