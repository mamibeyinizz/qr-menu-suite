<?php
/**
 * QR Menu Suite — stub tabanlı mantık testleri.
 *
 * Çalıştırmak için: php tests/test-suite.php
 *
 * Gerçek bir WordPress kurulumu gerekmez; WordPress fonksiyonları
 * tests/stubs-wordpress.php içinde taklit edilir. Gövde modül dosyalarına
 * bölünmüştür; sıra ve doğrulama sayısı değişmez.
 *
 * @package QR_Menu_Suite
 */

require_once __DIR__ . '/bootstrap.php';

echo "\nQR Menu Suite — mantık testleri\n\n";

// Giriş testleri EN BAŞTA: son testi QRMS_LOGIN_DISABLE sabitini tanımlar ve
// sabit geri alınamaz. Sabit yalnızca QRMS_Login'i etkiler, başka hiçbir dosya
// bu sınıfa dokunmadığı için erken tanımlanması güvenlidir.
require_once __DIR__ . '/test-login.php';
require_once __DIR__ . '/test-kisakod-betik.php';
require_once __DIR__ . '/test-brand-identity.php';
require_once __DIR__ . '/test-hata-sayfalari.php';
require_once __DIR__ . '/test-menu-muhendisligi.php';
require_once __DIR__ . '/test-servis-paneli.php';
require_once __DIR__ . '/test-siparis-akisi.php';
require_once __DIR__ . '/test-coklu-musteri-hijyen.php';

require_once __DIR__ . '/test-core.php';
require_once __DIR__ . '/test-guncelleme.php';
require_once __DIR__ . '/test-textdomain-lifecycle.php';
require_once __DIR__ . '/test-tasima-paket-numara.php';
require_once __DIR__ . '/test-chatbot.php';
require_once __DIR__ . '/test-phase-65b.php';
require_once __DIR__ . '/test-recommendation-attribution.php';
require_once __DIR__ . '/test-oneri-rapor.php';
require_once __DIR__ . '/test-recommendation-retention.php';
require_once __DIR__ . '/test-analiz.php';
require_once __DIR__ . '/test-siparis-olgulari.php';
require_once __DIR__ . '/test-sepet-siparis-olgulari-ui.php';
require_once __DIR__ . '/test-siparis-iptal-cron.php';
require_once __DIR__ . '/test-masa-yorum.php';
require_once __DIR__ . '/test-analiz-izleme.php';
require_once __DIR__ . '/test-arama-kaydi.php';
require_once __DIR__ . '/test-masa.php';
require_once __DIR__ . '/test-cart-masa-oturum.php';
require_once __DIR__ . '/test-yorum-admin.php';
require_once __DIR__ . '/test-acilis.php';
require_once __DIR__ . '/test-ceviri.php';
require_once __DIR__ . '/test-calisma-saatleri.php';
require_once __DIR__ . '/test-paket-siparis.php';
require_once __DIR__ . '/test-restoran-menu.php';
require_once __DIR__ . '/test-elementor-widget.php';
require_once __DIR__ . '/test-quick-edit-copy.php';
require_once __DIR__ . '/test-hub-title-consistency.php';
require_once __DIR__ . '/test-restoran-secenek.php';
require_once __DIR__ . '/test-okunabilirlik.php';
require_once __DIR__ . '/test-hizli-ayarlar.php';
require_once __DIR__ . '/test-fiyat-zinciri.php';
require_once __DIR__ . '/test-servis-saati.php';
require_once __DIR__ . '/test-yorum-istatistik.php';
require_once __DIR__ . '/test-analiz-schema.php';
require_once __DIR__ . '/test-csv-import-dedup.php';
require_once __DIR__ . '/test-hfb.php';
require_once __DIR__ . '/test-banner.php';
require_once __DIR__ . '/test-banner-gorsel.php';
require_once __DIR__ . '/test-hfb-onbellek.php';
require_once __DIR__ . '/test-fouc-global-widget.php';
require_once __DIR__ . '/test-iletisim.php';
require_once __DIR__ . '/test-yorum-form-builder.php';
require_once __DIR__ . '/test-reward-capability.php';
require_once __DIR__ . '/test-ajax-403-status.php';
require_once __DIR__ . '/test-vitrin-temizlik.php';
require_once __DIR__ . '/test-garson-hesap-ux.php';
require_once __DIR__ . '/test-floating-layers.php';
require_once __DIR__ . '/test-restoran-menu-mobile.php';
require_once __DIR__ . '/test-onbellek-dayaniklilik.php';
require_once __DIR__ . '/test-ceviri-kapsam.php';
// EN SONDA: QMO_Baglanti sınıfını yükler (önceki dosyalar sınıfsız koşmuş olur).
require_once __DIR__ . '/test-servis-hesapsiz-mod.php';
// Faz C1c: test-servis-hesapsiz-mod.php'nin yardımcılarını kullanır (ondan sonra).
require_once __DIR__ . '/test-siparis-servis-hesapsiz.php';
require_once __DIR__ . '/test-kilit.php';
// Faz D-WP: /create-user işletme kodu (rest-create-user.php test-servis-hesapsiz-mod.php'den yüklenir).
require_once __DIR__ . '/test-create-user-isletme-kodu.php';
require_once __DIR__ . '/test-saklama.php';

if ( empty( $GLOBALS['qrms_failures'] ) ) {
	echo "\033[32mTüm testler geçti\033[0m (" . $GLOBALS['qrms_assertions'] . " doğrulama)\n\n";
	exit( 0 );
}

echo "\033[31m" . count( $GLOBALS['qrms_failures'] ) . " test başarısız\033[0m\n\n";
exit( 1 );
