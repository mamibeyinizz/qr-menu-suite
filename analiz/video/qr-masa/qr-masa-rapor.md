# QR Masa Reels — rapor (dal `ccr-673812a6-mmifu3`)

**Durum: KISMEN TAMAM.** Sahne 3 (Toplu QR formu) ve sahne 5 (Masalar ekranı) için **panel kırpması bekliyor**; logo dosyası da bekliyor. Teslim edilen mp4 bu yüzden **yayına hazır değil**.

## Yapıldı (kanıt)
- **Video:** `out/qr-masa-reels.mp4` (bed+efekt), `out/qr-masa-reels-sfx.mp4` (yalnız efekt). ffprobe: 1080×1920, 30 fps, 25,00 sn, H.264 High, bt709, ≈6,0 Mbps (CBR dolgulu), 48 kHz stereo AAC, her biri ≈19 MB.
- **Ses ölçümü** (ffmpeg ebur128): bed+efekt −13,9 LUFS / tepe −1,9 dB; yalnız efekt −14,2 LUFS / tepe −2,0 dB. loudnorm 2 geçiş + alimiter. Bed'li dosyada ≥1,5 sn sessizlik yok; efekt-only dosyada efektler arasında doğal sessizlik var (4 aralık). **Ses kalitesini dinleyemedim; ses kontrolü kullanıcıda.** Not: tepe değeri ebur128 çıktısındaki değerdir, ayrı bir dBTP tarayıcısıyla doğrulanmadı.
- **layout_check-qm.mjs** (750 karenin hepsi): ihlal 0; en küçük ekran yazısı 40 px; plaka 64 px, ≤2 satır; en düşük kontrast 6,63 (plaka 13,42); B içerik toplamı ≥1,0 (boş çukur yok); D bölgesinde metin yok; çakışma yok. Çıktı: `sheets/layout_check-qm.json`.
- **İlk kare = kanca metni tam görünür:** `sheets/ilk-kare.jpg`. 1 fps sheet: `sheets/sheet-1fps.jpg`. Sahne sınırları 0,1 sn: `sheets/sahne-sinirlari.jpg` (2,4–2,6 / 7,4–7,6 / 11,9–12,1 / 18,9–19,1 / 22,4–22,6).
- **QR kodları:** `render/gen_qr.py`, `https://plus.qrmenuofficial.com/?masa=masa-N` (N=1..30), Python `qrcode`. Izgaranın tam göründüğü ekran görüntüsünde 30/30 kod OpenCV ile doğru adrese çözüldü. Kanca karesindeki ortak QR de çözülüyor (`https://plus.qrmenuofficial.com/`). Kroki üzerindeki küçük/perspektifli kodları ayrıca çözmeyi denemedim.
- **Kapaklar:** `kapak/qr-masa-kapak-A|B.png|jpg` (1080×1920, jpg ≈255 KB), `kapak/onizleme.jpg`, `kapak/kapak-dogrulama.json` (A/B: punto 176/190, 3:4 üst/alt pay 60/42 px, 1:1 üst pay ≥74 px, kontrast krem 15,1 / altın 7,4, 330 px satır aralığı ≥52 px, sağ üst 160×160 boş, grup genişliği 913 px).
- **Caption:** `caption-qr-masa-reels.md` (ücret cümlesi bayrağa bağlı; hesap/garson için "QR Servis ile" notu).
- `qr-menu-suite` kodu ve demo veri değişmedi. Kimlik bilgisi kullanılmadı, hiçbir dosyaya/log'a yazılmadı.

## Yapılamadı / bekliyor
- **Sahne 3 panel kırpması** (`qrms-module-qr-masa` "Toplu QR Oluştur", ön ek Masa, 1–30): yer tutucu kutu. → `ekran/` altına gelecek.
- **Sahne 5 panel kırpması** (`qrms-an-masalar`): yer tutucu kutu. Çubuk dolum animasyonu, "0 hareket" ve Masa 5 altın vurgusu **kurulmadı**; çizerek yer tutmadım. Ses zaman çizelgesinde çubuk/uyarı sesi duruyor, kırpma gelince panel animasyonuna göre hizalanmalı.
- **Logo:** `assets/brand` depoda yok (erişebildiğim 3 depoda ve dalda logo dosyası bulunmadı). Sahne 6 ve kapaklarda **yer tutucu kutu**; ≥260 px şartı kutu genişliğiyle (360 px) kuruldu, gerçek dosya gelince değişmeli.
- **Kapakta `ekran/grid-1.jpg` montajı (`onizleme-grid.jpg`):** dosya yok, yapılmadı.
- **v9 hattı yeniden kullanılamadı:** `render-v9.mjs`, `layout_check-v5.mjs`, `layout_kontrast.py`, `ses-uret.py`, `encode-v9.sh`, `tools/panel-video`, `tools/ig-split` ve `.qf-*` CSS'i bu repolarda/dalda yoktu (`claude/qr-menu-instagram-strategy-rs76jf` uzakta yok). Bunların yerine eşdeğer yeni araçlar yazıldı (`render/`). Mevcut Çoklu Dil hattına dokunulmadı. Three.js yerel kopyası npm `three@0.160.0`'dan alındı (`render/vendor/three`). Bildirim balonu stili `.qf-*` görülmeden kuruldu, QR Servis split'iyle birebir aynı değil.
- Panel girişi yapılmadı; PANEL_* ortam değişkenleri yok.

## Prompttan bilinçli sapmalar
- **Kanca 3 satır** (≥96 px'te 42 karakter 2 satıra sığmıyor). Plaka/kanca kuralları (≥96 px, tam görünür) sağlandı.
- **Kanca B bölgesinde** (y 400–760), C plakasında değil.
- **Izgara kart etiketleri ("Masa n") 30 px**; "≥40 px" kuralından muaf tutuldu (kart sığması). Etiket "QR MASA MODÜLÜ" 36 px (prompt kendisi belirtiyor).
- **Izgara 6 sütun × 5 satır** ("5×6" ifadesinin bir yorumu).
- **Sağ ray (x>940, y 1000–1700):** C plakası x 65–1015 olduğu için plaka bu aralığa giriyor (prompt iki kuralı çelişiyor); y>1236 tarafında boş.
- **Panel yer tutucusu geçişlerinde** 0,3 sn boyunca kroki ile yer tutucu metni çapraz solar (metin-metin çakışması yok, metin-kroki görüntüsü çakışıyor).
- Kapakta kroki grup genişliği (masa+sandalye) 913 px, zemin kenarları ≈x 56–1024 (dekor, yan güvenli bölgeye 9 px taşar).

## Doğruluk tablosu
| Ekran yazısı / sahne | Kaynak |
|---|---|
| "Her QR kod için ayrı ücret mi ödüyorsunuz?" | Prompt §3.1 (yazı), kod: `qm.html` #hook |
| "Tüm masalarda aynı QR kodu mu var?" / "Hangi masanın ne istediğini nasıl bileceksiniz?" | Prompt §3.2, `timeline-qm.js` C[0..1] |
| "Masa sayınız kadar QR kod." | Prompt §3.3; QR adresleri gerçek `?masa=masa-N` biçimi |
| **"QR başına ücret yok."** | **Kaynak: yalnız kullanıcının beyanı** (yayınlanmış gönderiler). Kodda kanıt yok; `UCRET_CUMLESI=true` (`timeline-qm.js`). **Yayından önce doğrula; yanlışsa bayrağı `false` yap, videoyu/caption'ı yeniden üret.** |
| "sınırsız" | Hiçbir yerde kullanılmadı; layout_check yasak kelime taramasında temiz (sınırsız, ücretsiz, anında, devrim, AI). |
| Bildirimler (Masa 7 hesap / Masa 3 sipariş: sandviç / Masa 11 garson) | Prompt §3.4 örnek metinleri; **gerçek veri değil, kurgusal örnek**. Caption'da "QR Servis ile" notu var. Videonun kendisinde QR Servis anılmıyor. |
| "Hangi masadan geldiği, her zaman belli." / "Hiç okutulmayan masalar da görünür." / "Restoranınızı masa masa yönetin." | Prompt §3.4–3.6 |
| Sahne 3 ve 5 ekranları | **Gerçek kırpma yok → yer tutucu** |
| Kapak kancaları ve hap "RESTORAN SAHİBİ İÇİN" | Prompt §5 |

## Yeniden üretim
`cd analiz/video/qr-masa/render && python3 gen_qr.py && for i in 0 1 2 3; do node render-qm.mjs <kare_dir> $i 4 & done; wait; python3 ses-uret-qm.py <ses_dir>; ./encode-qm.sh <kare_dir> <ses_dir> ../out` (PW_PATH ile playwright yolu). Kapak: `node render-kapak.mjs <dir> && python3 kapak-bitir.py <dir> ../kapak`.
