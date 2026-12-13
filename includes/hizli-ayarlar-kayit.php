<?php
/**
 * Hızlı Ayarlar — yerleşik kayıtlar.
 *
 * Yeni bir anahtar eklemek = bu diziye TEK kayıt eklemek (ya da başka bir
 * eklentiden `qrms_hizli_ayarlar` filtresiyle). Alanların anlamı için
 * QRMS_Hizli_Ayarlar::kayit() başlığına bakın.
 *
 * Yalnızca NET boolean (açık/kapalı) ayarlar burada yer alır. Metin, sayı,
 * seçim (select), renk ve tri-state ayarlar bilinçli olarak dışarıda
 * bırakılmıştır; modülün kendi ayar sayfasında kalırlar.
 *
 * Gruplar kenar çubuğuyla aynıdır: menu-yonetimi, analiz, musteri-deneyimi,
 * gorunum, genel.
 *
 * @package QR_Menu_Suite
 */

defined( 'ABSPATH' ) || exit;

$s = array( 'QRMS_Hizli_Ayarlar', 'secenek' );

/**
 * Kayıt kısayolu: ortak alanları birleştirir.
 *
 * @param string $etiket   Başlık.
 * @param string $aciklama Tek cümle.
 * @param string $grup     Kenar çubuğu grubu.
 * @param string $modul    Lisans modülü.
 * @param array  $bag      secenek() çıktısı.
 * @param array  $ek       Ek alanlar (risk, ayar, onay, musteri, kelime…).
 * @return array
 */
$k = static function ( $etiket, $aciklama, $grup, $modul, array $bag, array $ek = array() ) {
	return array_merge(
		array(
			'etiket'     => $etiket,
			'aciklama'   => $aciklama,
			'grup'       => $grup,
			'modul'      => $modul,
		),
		$bag,
		$ek
	);
};

/**
 * Bir dizi-option içindeki anahtar için okuma/yazma çifti (modülün kendi getir/kaydet'iyle).
 */
$banner = array(
	'getir'  => array( 'QMO_Banner_Slider_Settings', 'get' ),
	'kaydet' => array( 'QMO_Banner_Slider_Settings', 'kaydet' ),
);
$slider = array(
	'getir'  => array( 'QMO_Slider_Settings', 'get' ),
	'kaydet' => array( 'QMO_Slider_Settings', 'kaydet' ),
);
$yorum  = array(
	'getir'  => 'qrm_pro_get_settings',
	'kaydet' => static function ( $dizi ) {
		update_option( 'qrm_settings', $dizi );
	},
);
$servis = array(
	'getir'  => array( 'QRMS_SP_Veri', 'ayarlar' ),
	'kaydet' => static function ( $dizi ) {
		update_option( QRMS_SP_Veri::OPTION, QRMS_SP_Veri::ayar_temizle( $dizi ) );
		delete_transient( QRMS_SP_Veri::ONBELLEK_ANAHTAR );
	},
);
// Açılış ekranı: option satırı hiç yokken ilk kurulum paleti devreye girer; satırı
// panelden oluşturmak onu bozardı. Bu yüzden satır yokken yazma reddedilir.
$acilis = array( 'kayit_sart' => true );

$m = 'menu-yonetimi';
$a = 'analiz';
$c = 'musteri-deneyimi';
$g = 'gorunum';

return array(

	/* ----------------------------- Menü ----------------------------- */
	'rm-sepet'          => $k(
		__( 'Sepetle sipariş', 'qrms' ),
		__( 'Menünün altında sepet gösterilir; masadan QR ile giren müşteri sipariş verebilir.', 'qrms' ),
		$m,
		'restoran-menu',
		call_user_func( $s, 'qmo_sepet_aktif', null, array( 'autoload' => true ) ),
		array(
			'risk'  => 'riskli',
			'ayar'  => 'qrms-rm-diger',
			'onay'  => __( 'Müşteri tarafında sepet ve sipariş verme kapanacak. Emin misiniz?', 'qrms' ),
			'kelime' => 'sipariş sepet cart',
		)
	),
	'rm-banner-ok'      => $k(
		__( 'Kampanya banner okları', 'qrms' ),
		__( 'Birden fazla kampanya görseli varken sağ/sol geçiş okları görünür.', 'qrms' ),
		$m,
		'restoran-menu',
		call_user_func( $s, 'qmo_banner_slider_settings', 'show_nav', $banner ),
		array( 'ayar' => 'qrms-rm-kampanya-banner', 'kelime' => 'banner kampanya görsel slider ok' )
	),
	'rm-banner-nokta'   => $k(
		__( 'Kampanya banner noktaları', 'qrms' ),
		__( 'Banner altında kaçıncı görselde olunduğunu gösteren noktalar görünür.', 'qrms' ),
		$m,
		'restoran-menu',
		call_user_func( $s, 'qmo_banner_slider_settings', 'show_dots', $banner ),
		array( 'ayar' => 'qrms-rm-kampanya-banner', 'kelime' => 'banner kampanya görsel slider nokta' )
	),
	'rm-banner-baslik'  => $k(
		__( 'Kampanya banner başlığı', 'qrms' ),
		__( 'Banner görselinin üstünde kampanya adı yazılır.', 'qrms' ),
		$m,
		'restoran-menu',
		call_user_func( $s, 'qmo_banner_slider_settings', 'show_title', $banner ),
		array( 'ayar' => 'qrms-rm-kampanya-banner', 'kelime' => 'banner kampanya görsel başlık' )
	),
	'rm-slider-ok'      => $k(
		__( 'Öne çıkan ürün okları', 'qrms' ),
		__( 'Ürün slider\'ında sağ/sol geçiş okları görünür.', 'qrms' ),
		$m,
		'restoran-menu',
		call_user_func( $s, 'qmo_slider_settings', 'show_nav', $slider ),
		array( 'ayar' => 'qrms-rm-one-cikanlar', 'kelime' => 'slider öne çıkan ürün ok' )
	),
	'rm-slider-baslik'  => $k(
		__( 'Öne çıkan ürün başlığı', 'qrms' ),
		__( 'Ürün slider\'ının üstünde başlık yazılır.', 'qrms' ),
		$m,
		'restoran-menu',
		call_user_func( $s, 'qmo_slider_settings', 'show_title', $slider ),
		array( 'ayar' => 'qrms-rm-one-cikanlar', 'kelime' => 'slider öne çıkan ürün başlık' )
	),
	'sp-ses'            => $k(
		__( 'Servis paneli bildirim sesi', 'qrms' ),
		__( 'Yeni sipariş ve garson çağrısı geldiğinde personel panelinde ses çalar.', 'qrms' ),
		$m,
		'qr-servis-paneli',
		call_user_func( $s, 'qrms_sp_ayarlar', 'ses', $servis ),
		array( 'ayar' => 'qrms-sp-ayarlar', 'musteri' => false, 'kelime' => 'servis personel garson ses bildirim' )
	),

	/* ----------------------------- Analiz / Yorum ----------------------------- */
	'yf-herkese-acik'   => $k(
		__( 'Herkese açık yorumlar', 'qrms' ),
		__( 'Ana sayfada, formun üstünde onaylı yorumlar gösterilir.', 'qrms' ),
		$a,
		'yorum-feedback',
		call_user_func( $s, 'qrm_settings', 'public_reviews_show', $yorum ),
		array( 'ayar' => 'qrms-yf-ayarlar', 'kelime' => 'yorum geri bildirim feedback review' )
	),
	'yf-sadece-metinli' => $k(
		__( 'Yalnızca metinli yorumlar', 'qrms' ),
		__( 'Herkese açık listede sadece yazılı yorumu olan değerlendirmeler yer alır.', 'qrms' ),
		$a,
		'yorum-feedback',
		call_user_func( $s, 'qrm_settings', 'public_reviews_only_text', array_merge( $yorum, array( 'varsayilan' => true ) ) ),
		array( 'ayar' => 'qrms-yf-ayarlar', 'kelime' => 'yorum geri bildirim feedback review metin' )
	),
	'yf-genel-puan'     => $k(
		__( 'Genel puan özeti', 'qrms' ),
		__( 'Yorum sayfasının başında ortalama puan ve kriter çubukları gösterilir.', 'qrms' ),
		$a,
		'yorum-feedback',
		call_user_func( $s, 'qrm_settings', 'show_overall_stats', array_merge( $yorum, array( 'varsayilan' => true ) ) ),
		array( 'ayar' => 'qrms-yf-ayarlar', 'kelime' => 'yorum puan ortalama istatistik' )
	),
	'yf-google'         => $k(
		__( 'Google yorum yönlendirmesi', 'qrms' ),
		__( 'Yüksek puan veren müşteri Google\'da değerlendirmeye yönlendirilir.', 'qrms' ),
		$a,
		'yorum-feedback',
		call_user_func( $s, 'qrm_settings', 'google_review_enabled', array_merge( $yorum, array( 'varsayilan' => true ) ) ),
		array( 'ayar' => 'qrms-yf-odul', 'kelime' => 'google yorum yönlendirme review gating' )
	),
	'yf-odul'           => $k(
		__( 'Yorum ödülü (indirim kodu)', 'qrms' ),
		__( 'Google\'da değerlendiren müşteriye indirim kodu penceresi açılır.', 'qrms' ),
		$a,
		'yorum-feedback',
		call_user_func( $s, 'qrm_settings', 'qrm_reward_enabled', $yorum ),
		array( 'ayar' => 'qrms-yf-odul', 'kelime' => 'ödül indirim kodu kupon popup' )
	),
	'yf-hesap-puan'     => $k(
		__( 'Hesap sonrası puanlama', 'qrms' ),
		__( 'Müşteri hesap istedikten sonra puanlama penceresi açılır.', 'qrms' ),
		$a,
		'yorum-feedback',
		call_user_func( $s, 'qrm_settings', 'qrm_bill_panel_enabled', array_merge( $yorum, array( 'varsayilan' => true ) ) ),
		array( 'ayar' => 'qrms-yf-ayarlar', 'kelime' => 'hesap puanlama yorum panel' )
	),
	'yf-renk'           => $k(
		__( 'Form alanı otomatik renklendirme', 'qrms' ),
		__( 'Yorum formundaki alanlar sırayla vurgu renklerine boyanır.', 'qrms' ),
		$a,
		'yorum-feedback',
		call_user_func( $s, 'qrm_settings', 'auto_color_enabled', $yorum ),
		array( 'ayar' => 'qrms-yf-ayarlar', 'kelime' => 'yorum form renk' )
	),
	'yf-ozet'           => $k(
		__( 'Gönderim öncesi özet adımı', 'qrms' ),
		__( 'Yorum formuna göndermeden önce bir özet adımı eklenir.', 'qrms' ),
		$a,
		'yorum-feedback',
		call_user_func( $s, 'qrm_settings', 'qrm_steps_summary_enabled', $yorum ),
		array( 'ayar' => 'qrms-yf-ayarlar', 'kelime' => 'yorum form adım özet' )
	),

	/* ----------------------------- Müşteri Deneyimi ----------------------------- */
	'cv-sayfa'          => $k(
		__( 'Sayfa çevirisi', 'qrms' ),
		__( 'Menü sayfaları seçilen dile çevrilerek sunulur.', 'qrms' ),
		$c,
		'qr-ceviri',
		call_user_func( $s, 'rma_ceviri_tampon_acik', null, array( 'varsayilan' => true, 'autoload' => false ) ),
		array(
			'risk'  => 'riskli',
			'ayar'  => 'qrms-cv-diller',
			'onay'  => __( 'Müşteri tarafında sayfa çevirisi kapanacak; menü yalnızca Türkçe görünecek. Emin misiniz?', 'qrms' ),
			'kelime' => 'çeviri dil translation',
		)
	),
	'cv-toplama'        => $k(
		__( 'Çeviri metin toplama modu', 'qrms' ),
		__( 'Yönetici gezerken çevrilecek metinler aday olarak toplanır (ziyaretçiyi etkilemez).', 'qrms' ),
		$c,
		'qr-ceviri',
		call_user_func( $s, 'rma_ceviri_toplama_acik', null, array( 'autoload' => false ) ),
		array( 'ayar' => 'qrms-cv-toplama', 'musteri' => false, 'kelime' => 'çeviri metin toplama' )
	),
	'cb-aktif'          => $k(
		__( 'Sohbet asistanı', 'qrms' ),
		__( 'Menüde sohbet asistanı simgesi görünür ve sorulara cevap verir.', 'qrms' ),
		$c,
		'qr-chatbot',
		call_user_func( $s, 'qmo_chatbot_aktif', null, array( 'tip' => 'yesno', 'varsayilan' => true, 'sadece_kapali' => true ) ),
		array( 'kelime' => 'chatbot asistan yapay zeka gemini' )
	),
	'cb-halka'          => $k(
		__( 'Asistan ikonu halkası', 'qrms' ),
		__( 'İkonun etrafında dönen ışıltılı halka görünür.', 'qrms' ),
		$c,
		'qr-chatbot',
		call_user_func( $s, 'qmo_chatbot_icon_ring', null, array( 'tip' => 'yesno', 'varsayilan' => true, 'sadece_kapali' => true ) ),
		array( 'ayar' => 'qrms-chatbot-appearance', 'kelime' => 'chatbot asistan halka ikon' )
	),
	'cb-rozet'          => $k(
		__( 'Asistan bildirim noktası', 'qrms' ),
		__( 'Yeni cevap veya karşılama balonu çıkınca ikonun üstünde nokta görünür.', 'qrms' ),
		$c,
		'qr-chatbot',
		call_user_func( $s, 'qmo_chatbot_badge', null, array( 'tip' => 'yesno', 'varsayilan' => true ) ),
		array( 'ayar' => 'qrms-chatbot-appearance', 'kelime' => 'chatbot asistan rozet nokta' )
	),
	'cb-balon'          => $k(
		__( 'Asistan davet balonu', 'qrms' ),
		__( 'İkonun yanında müşterinin dikkatini çeken kısa bir mesaj gösterilir.', 'qrms' ),
		$c,
		'qr-chatbot',
		call_user_func( $s, 'qmo_chatbot_teaser', null, array( 'tip' => 'yesno' ) ),
		array( 'ayar' => 'qrms-chatbot-appearance', 'kelime' => 'chatbot asistan teaser balon mesaj' )
	),
	'cb-karsilama'      => $k(
		__( 'Asistan karşılama ekranı', 'qrms' ),
		__( 'Sohbet ilk açıldığında asistan adı, ikon ve kısa tanıtım gösterilir.', 'qrms' ),
		$c,
		'qr-chatbot',
		call_user_func( $s, 'qmo_chatbot_welcome_screen', null, array( 'tip' => 'yesno' ) ),
		array( 'ayar' => 'qrms-chatbot-appearance', 'kelime' => 'chatbot asistan karşılama' )
	),
	'cb-dil'            => $k(
		__( 'Asistan dil seçici', 'qrms' ),
		__( 'Sohbet penceresinde bayrakla dil seçimi gösterilir (birden fazla dil açıksa).', 'qrms' ),
		$c,
		'qr-chatbot',
		call_user_func( $s, 'qmo_chatbot_lang_switch', null, array( 'tip' => 'yesno', 'varsayilan' => true ) ),
		array( 'ayar' => 'qrms-chatbot-appearance', 'kelime' => 'chatbot asistan dil bayrak' )
	),
	'cb-otomatik'       => $k(
		__( 'Asistanı otomatik ekle', 'qrms' ),
		__( 'Asistan menü sayfalarına kısa kod gerekmeden kendiliğinden eklenir.', 'qrms' ),
		$c,
		'qr-chatbot',
		call_user_func( $s, 'qmo_chatbot_auto_inject', null, array( 'tip' => 'yesno', 'varsayilan' => true ) ),
		array( 'ayar' => 'qrms-chatbot-visibility', 'kelime' => 'chatbot asistan otomatik ekleme' )
	),
	'cb-mesai'          => $k(
		__( 'Asistanı kapalıyken gizle', 'qrms' ),
		__( 'Çalışma saatleri dışında asistan müşteriye gösterilmez.', 'qrms' ),
		$c,
		'qr-chatbot',
		call_user_func( $s, 'qmo_chatbot_hide_after_hours', null, array( 'tip' => 'yesno' ) ),
		array( 'ayar' => 'qrms-chatbot-visibility', 'kelime' => 'chatbot asistan mesai saat gizle' )
	),
	'cb-eskalasyon'     => $k(
		__( 'Asistan garson çağırma önerisi', 'qrms' ),
		__( 'Asistan cevaplayamadığında garson çağırma butonu gösterir.', 'qrms' ),
		$c,
		'qr-chatbot',
		call_user_func( $s, 'qmo_chatbot_eskalasyon', null, array( 'tip' => 'yesno', 'varsayilan' => true ) ),
		array( 'ayar' => 'qrms-chatbot-ai-behavior', 'kelime' => 'chatbot asistan garson eskalasyon' )
	),
	'cb-whatsapp'       => $k(
		__( 'WhatsApp butonu', 'qrms' ),
		__( 'Menüde müşterinin sizinle WhatsApp\'tan yazışmasını sağlayan buton gösterilir.', 'qrms' ),
		$c,
		'qr-chatbot',
		call_user_func( $s, 'qmo_wa_aktif', null, array( 'tip' => 'yesno' ) ),
		array(
			'risk'  => 'riskli',
			'ayar'  => 'qrms-chatbot-visibility',
			'onay'  => __( 'Müşteri tarafında WhatsApp butonu kapanacak. Emin misiniz?', 'qrms' ),
			'kelime' => 'whatsapp wa iletişim',
		)
	),
	'gl-lightbox'       => $k(
		__( 'Galeri büyütme (lightbox)', 'qrms' ),
		__( 'Galeri görseline tıklayınca görsel tam ekran açılır.', 'qrms' ),
		$c,
		'qr-galeri',
		call_user_func( $s, 'qrmgm_settings', 'lightbox', array( 'varsayilan' => true ) ),
		array( 'ayar' => 'qrmgm-settings', 'kelime' => 'galeri lightbox büyütme' )
	),
	'gl-filtre'         => $k(
		__( 'Galeri filtre çubuğu', 'qrms' ),
		__( 'Galeri bölümlerine göre süzmek için filtre çubuğu gösterilir.', 'qrms' ),
		$c,
		'qr-galeri',
		call_user_func( $s, 'qrmgm_settings', 'filter_bar', array( 'varsayilan' => true ) ),
		array( 'ayar' => 'qrmgm-settings', 'kelime' => 'galeri filtre' )
	),
	'gl-animasyon'      => $k(
		__( 'Galeri animasyonları', 'qrms' ),
		__( 'Galeri görselleri belirirken hareketli geçiş uygulanır.', 'qrms' ),
		$c,
		'qr-galeri',
		call_user_func( $s, 'qrmgm_settings', 'animations', array( 'varsayilan' => true ) ),
		array( 'ayar' => 'qrmgm-settings', 'kelime' => 'galeri animasyon' )
	),
	'gl-lazy'           => $k(
		__( 'Galeri tembel yükleme', 'qrms' ),
		__( 'Görseller ekrana yaklaşınca yüklenir; sayfa daha hızlı açılır.', 'qrms' ),
		$c,
		'qr-galeri',
		call_user_func( $s, 'qrmgm_settings', 'lazy_load', array( 'varsayilan' => true ) ),
		array( 'ayar' => 'qrmgm-settings', 'kelime' => 'galeri lazy yükleme hız' )
	),
	'gl-webp'           => $k(
		__( 'Galeri WebP dönüşümü', 'qrms' ),
		__( 'Yüklenen galeri görselleri mümkünse WebP biçiminde sunulur.', 'qrms' ),
		$c,
		'qr-galeri',
		call_user_func( $s, 'qrmgm_settings', 'webp', array( 'varsayilan' => true ) ),
		array( 'ayar' => 'qrmgm-settings', 'kelime' => 'galeri webp görsel' )
	),
	'gl-ayirici'        => $k(
		__( 'Galeri başlık ayırıcısı', 'qrms' ),
		__( 'Galeri başlığının altında ince bir ayırıcı çizgi gösterilir.', 'qrms' ),
		$c,
		'qr-galeri',
		call_user_func( $s, 'qrmgm_settings', 'divider_show', array( 'varsayilan' => true ) ),
		array( 'ayar' => 'qrmgm-settings', 'kelime' => 'galeri ayırıcı çizgi başlık' )
	),
	'gl-nav-sabit'      => $k(
		__( 'Galeri kategori çubuğu sabit', 'qrms' ),
		__( 'Kaydırırken galeri kategori çubuğu ekranın üstüne yapışık kalır.', 'qrms' ),
		$c,
		'qr-galeri',
		call_user_func( $s, 'qrmgm_settings', 'nav_sticky', array( 'varsayilan' => true ) ),
		array( 'ayar' => 'qrmgm-settings', 'kelime' => 'galeri kategori sticky sabit' )
	),
	'ae-dil-secici'     => $k(
		__( 'Açılış ekranı dil seçici', 'qrms' ),
		__( 'Açılış ekranının solunda bayraklı dil seçici gösterilir.', 'qrms' ),
		$c,
		'qr-acilis-ekrani',
		call_user_func( $s, 'splash_screen_options', 'ceviri_selector', $acilis ),
		array( 'ayar' => 'qrms-ae-gorunum', 'kelime' => 'açılış splash ekran dil bayrak' )
	),
	'ae-tr-en'          => $k(
		__( 'Açılış ekranı TR/EN düğmesi', 'qrms' ),
		__( 'Eski iki dilli kurulumlar içindir; ekranda TR/EN düğmesi gösterilir.', 'qrms' ),
		$c,
		'qr-acilis-ekrani',
		call_user_func( $s, 'splash_screen_options', 'lang_toggle', $acilis ),
		array( 'ayar' => 'qrms-ae-butonlar', 'kelime' => 'açılış splash ekran dil tr en' )
	),
	'cs-siparis-engeli' => $k(
		__( 'Kapalıyken sipariş engeli', 'qrms' ),
		__( 'Çalışma saatleri dışında gelen sepet ve asistan siparişleri reddedilir.', 'qrms' ),
		$c,
		'qr-calisma-saatleri',
		call_user_func( $s, 'qrms_calisma_saatleri_siparis_engeli', null, array( 'tip' => 'strint', 'autoload' => false ) ),
		array(
			'risk'       => 'riskli',
			'riskli_yon' => 'ac',
			'onay'       => __( 'Çalışma saatleri dışında müşteri tarafında sipariş alınamayacak. Emin misiniz?', 'qrms' ),
			'kelime'     => 'çalışma saatleri sipariş kapalı engel',
		)
	),

	/* ----------------------------- Görünüm (Header & Footer) ----------------------------- */
	'hf-sticky'         => $k(
		__( 'Üst menü sabit', 'qrms' ),
		__( 'Sayfa kaydırılırken üst menü ekranın tepesinde kalır.', 'qrms' ),
		$g,
		'header-footer-builder',
		call_user_func( $s, 'hfb_header_options', 'sticky', array( 'varsayilan' => true ) ),
		array( 'kelime' => 'header üst menü sticky sabit' )
	),
	'hf-sticky-gizle'   => $k(
		__( 'Üst menü kaydırınca gizlensin', 'qrms' ),
		__( 'Aşağı kaydırınca üst menü saklanır, yukarı kaydırınca geri gelir.', 'qrms' ),
		$g,
		'header-footer-builder',
		call_user_func( $s, 'hfb_header_options', 'sticky_hide_on_scroll', array() ),
		array( 'kelime' => 'header üst menü sticky gizle kaydır' )
	),
	'hf-sticky-blur'    => $k(
		__( 'Üst menü bulanık zemin', 'qrms' ),
		__( 'Sabit üst menünün arkası bulanıklaştırılır.', 'qrms' ),
		$g,
		'header-footer-builder',
		call_user_func( $s, 'hfb_header_options', 'sticky_blur', array() ),
		array( 'kelime' => 'header üst menü blur bulanık' )
	),
	'hf-duyuru'         => $k(
		__( 'Duyuru şeridi', 'qrms' ),
		__( 'Üst menünün üstünde kısa bir duyuru şeridi gösterilir.', 'qrms' ),
		$g,
		'header-footer-builder',
		call_user_func( $s, 'hfb_header_options', 'announce_enabled', array() ),
		array( 'kelime' => 'header duyuru şerit announcement' )
	),
	'hf-dil'            => $k(
		__( 'Üst menü dil seçici', 'qrms' ),
		__( 'Üst menüde dil seçici gösterilir (birden fazla dil açıksa).', 'qrms' ),
		$g,
		'header-footer-builder',
		call_user_func( $s, 'hfb_header_options', 'lang_show', array( 'varsayilan' => true ) ),
		array( 'kelime' => 'header üst menü dil bayrak' )
	),
	'hf-atla'           => $k(
		__( 'İçeriğe atla bağlantısı', 'qrms' ),
		__( 'Klavye ve ekran okuyucu kullanıcıları için "içeriğe atla" bağlantısı eklenir.', 'qrms' ),
		$g,
		'header-footer-builder',
		call_user_func( $s, 'hfb_header_options', 'skip_link', array( 'varsayilan' => true ) ),
		array( 'kelime' => 'header erişilebilirlik atla skip' )
	),
	'hf-garson-hesap'   => $k(
		__( 'Garson çağır / Hesap iste butonları', 'qrms' ),
		__( 'Menünün altında müşteri için Garson Çağır ve Hesap İste düğmeleri gösterilir.', 'qrms' ),
		$g,
		'header-footer-builder',
		call_user_func( $s, 'hfb_footer_options', 'call_enabled', array() ),
		array(
			'risk'    => 'riskli',
			'gerekli' => array( 'qr-chatbot' ),
			'onay'  => __( 'Müşteri tarafında Garson Çağır ve Hesap İste düğmeleri kapanacak. Emin misiniz?', 'qrms' ),
			'kelime' => 'footer garson hesap çağrı',
		)
	),
);
