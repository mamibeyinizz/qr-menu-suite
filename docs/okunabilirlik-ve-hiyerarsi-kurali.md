# OKH-1 — Okunabilirlik ve Metin Hiyerarşisi Kuralı

Yönetim paneli (premium kabuk, `#qrms-shell-content`) için bağlayıcı kural. Kaynak:
`assets/css/admin-type.css` (11 rollü yazı ölçeği + bu kuralın uygulaması). Yeni ekran
yazan herkes bu kurala uyar; denetim `scripts/okunabilirlik-denetimi.js` ve
`tests/test-okunabilirlik.php` ile yapılır.

## Kurallar

| # | Kural | Ölçüt |
|---|-------|-------|
| R1 | **Yalnız ölçekteki boyutlar.** 12, 13, 14, 15, 16, 17, 18, 20, 22, 24, 26 px. Ara değer (12.5, 13.5…) ve 12 px altı yok. | Ölçek dışı / 12 px altı metin = 0 |
| R2 | **Hiyerarşi.** Sayfada tek H1 (panel başlığı); seviye atlanmaz (H1→H3 yok); üst seviye alt seviyeden büyük **ve** kalınlığı eşit/fazla; H3 gövdeden en az 2 px büyük (mobilde de). | H1 = 1, atlama = 0, ters boyut = 0 |
| R3 | **Okuma ölçüsü.** Akan metin (açıklama, not, giriş cümlesi) en çok 75 karakter genişliğinde. Gövde satır aralığı ≥ 1.5, başlık 1.2–1.35. | Satır > 100 karakter = 0 |
| R4 | **Başlık ritmi.** Başlık → içerik boşluğu: H2 14 px, H3 10 px, H4 8 px. Başlık içeriğe yapışık durmaz (0–6 px yasak). | Boşluk ölçülen değere eşit |
| R5 | **Kutu içi nefes.** Kart/kutu içinde metin kenardan yatayda ≥ 12 px, dikeyde ≥ 8 px uzakta; 28 px'i geçmez. | Sıfır yaklaşım = 0 |
| R6 | **Kontrast.** Normal metin ≥ 4.5:1; ≥ 24 px (ya da ≥ 18.66 px kalın) ≥ 3:1. Gri yardımcı metin de aynı eşikte. | İhlal = 0 |
| R7 | **Dokunma.** Etkileşimli öğe telefonda ≥ 44 × 44 px. | Küçük hedef = 0 |

## Yazı ölçeği (R1 + R2)

| Rol | Etiket | Masaüstü / Mobil | Kalınlık |
|-----|--------|------------------|----------|
| 1 | Sayfa başlığı (H1) | 26 / 22 | 800 |
| 2 | Metrik sayı | 24 / 22 | 800 |
| 3 | Bölüm başlığı (H2) | 20 / 18 | 700 |
| 4 | Kart başlığı (H3) | 17 / 17 | 700 |
| 5 | Alt başlık (H4–H6) | 15 | 700 |
| 6 | Gövde | 15 | 400 |
| 7 | Form alanı | 16 | 400 |
| 8 | Buton | 14 / 15 | 700 |
| 9 | Etiket / bağlantı | 14 | 600 |
| 10 | Yardımcı metin | 13 | 400 |
| 11 | Üst etiket (BÜYÜK HARF) | 12 | 700 |

## Nasıl uygulanır

* Yeni metin için kendi `font-size` değerini yazma; ilgili rolün `var(--qa-fs-…)`
  değişkenini kullan. Rol yoksa en yakın role eşle.
* Başlık aralığı için kendi `margin-bottom`'unu yazma; kural `var(--qa-gap-h2|h3|h4)`
  değişkenleriyle zaten uygulanır.
* Uzun açıklama için `p.description`, `.rma-desc`, `.qmo-aciklama` gibi mevcut sınıfları
  kullan; 75 ch sınırı bunlara tanımlıdır. Yeni bir açıklama sınıfı eklersen
  `admin-type.css` içindeki okuma ölçüsü listesine ekle.
* Önizleme/maket alanları (`[class*="preview"]`, `[class*="onizleme"]`) bu kuralın
  dışındadır; kullanıcıya gösterilen sayfanın küçültülmüş kopyasıdır.

## Denetim

```
# Canlı ya da hazırlık sitesini tarar (yönetici oturum çerezi gerekir):
BASE_URL=https://site.example STORAGE_STATE=state.json \
  node scripts/okunabilirlik-denetimi.js 390 1366
```

Çıktı: H1 sayısı, seviye atlama, ölçek dışı boyut, 12 px altı metin, 100+ karakterlik
satır ve başlık boşluğu sapmaları. Hepsi 0 olmalıdır.
