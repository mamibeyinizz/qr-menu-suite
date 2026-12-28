<?php
/**
 * QR Chatbot modülü — ön yüz kısa kodları, AJAX uçları ve yönetim sayfası.
 *
 * Dosyalar eski qr-menu-official eklentisindeki includes/ yapısından taşındı;
 * burada yalnızca sabitler ve require zinciri var.
 *
 * @package QR_Menu_Suite
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'QMO_CHATBOT_DIR' ) ) {
	define( 'QMO_CHATBOT_DIR', plugin_dir_path( __FILE__ ) );
}
if ( ! defined( 'QMO_CHATBOT_URL' ) ) {
	define( 'QMO_CHATBOT_URL', plugin_dir_url( __FILE__ ) );
}

require_once QMO_CHATBOT_DIR . 'includes/class-ayarlar.php';
require_once QMO_CHATBOT_DIR . 'includes/class-db.php';
require_once QMO_CHATBOT_DIR . 'includes/ajax-chat.php';
require_once QMO_CHATBOT_DIR . 'includes/ajax-admin.php';
require_once QMO_CHATBOT_DIR . 'includes/shortcode-chatbot.php';
require_once QMO_CHATBOT_DIR . 'includes/shortcode-buttons.php';
require_once QMO_CHATBOT_DIR . 'includes/shortcode-whatsapp.php';
require_once QMO_CHATBOT_DIR . 'includes/shortcode-sepet.php';

// Sipariş boru hattı: REST ucu ile chatbot AJAX ucu aynı qmo_siparis_isle()
// fonksiyonuna düşer, bu yüzden ajax-order.php rest-order.php'den sonra
// yüklenir. Garson/hesap çağrıları QMO_Firestore üzerinden yazar.
require_once QMO_CHATBOT_DIR . 'rest-order.php';
require_once QMO_CHATBOT_DIR . 'ajax-order.php';
require_once QMO_CHATBOT_DIR . 'ajax-waiter-bill.php';
require_once QMO_CHATBOT_DIR . 'ajax-sepet-analitik.php';
require_once QMO_CHATBOT_DIR . 'ajax-sepet-upsell.php';
require_once QMO_CHATBOT_DIR . 'ajax-canli-sohbet.php';

add_action( 'wp_enqueue_scripts', 'qmo_chatbot_buton_varliklarini_kaydet', 5 );
add_action( 'wp_enqueue_scripts', 'qmo_chatbot_otomatik_varliklarini_yukle', 10 );
add_action( 'wp_footer', 'qmo_chatbot_footer_bas', 5 );
add_action( 'wp_footer', 'qmo_wa_footer_bas', 6 );
add_filter( 'script_loader_tag', 'qmo_chatbot_betigi_ertele', 10, 3 );

/**
 * chatbot.js sayfa açılışını bekletmez: yüklemeden sonra boşta, daha önce düğmeye
 * basılırsa hemen iner ve basış yeniden oynatılır. Düğme sunucudan basıldığı için
 * görünür kalır.
 *
 * @param string $etiket Betik etiketi (satır içi ön veriler dahil).
 * @param string $handle Tanıtıcı.
 * @param string $src    Adres.
 * @return string
 */
if ( ! function_exists( 'qmo_chatbot_betigi_ertele' ) ) {
	function qmo_chatbot_betigi_ertele( $etiket, $handle, $src ) {
		if ( 'qmo-chatbot' !== $handle || is_admin() ) {
			return $etiket;
		}

		$yukleyici = '<script>(function(w,d){var y=0,dugme=null,k=d.querySelector(".gemini-shortcode-container");if(!k){return;}'
			. 'function yukle(){if(y){return;}y=1;var s=d.createElement("script");s.src=' . wp_json_encode( $src ) . ';s.onload=function(){if(dugme){dugme.click();}};d.body.appendChild(s);}'
			. 'd.addEventListener("click",function(e){var b=e.target.closest&&e.target.closest(".gemini-chat-toggle-btn");if(b&&!k.dataset.qmoInit){e.preventDefault();e.stopPropagation();dugme=b;yukle();}},true);'
			. 'function bos(){if(w.requestIdleCallback){w.requestIdleCallback(yukle,{timeout:2000});}else{setTimeout(yukle,800);}}'
			. 'if("complete"===d.readyState){bos();}else{w.addEventListener("load",bos);}})(window,document);</script>';

		return (string) preg_replace_callback(
			'#<script\b[^>]*\bsrc=[^>]*></script>#',
			function () use ( $yukleyici ) {
				return $yukleyici;
			},
			$etiket,
			1
		);
	}
}

if ( is_admin() ) {
	require_once QMO_CHATBOT_DIR . 'includes/admin/admin-sayfa.php';
}

if ( ! wp_next_scheduled( 'qmo_chatbot_gecmis_temizle' ) ) {
	wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'qmo_chatbot_gecmis_temizle' );
}

/**
 * Garson / hesap buton ve sepet varlıklarını kaydet.
 *
 * Ortak assets.php bu handle'ları yorum satırına almıştı (dosyalar henüz
 * yoktu). Kayıt burada yapılır; qmo_asset_enqueue() / qmo_icerikten_yukle()
 * kayıtlı handle'ı yükler.
 *
 * @return void
 */
if ( ! function_exists( 'qmo_chatbot_buton_varliklarini_kaydet' ) ) {
	function qmo_chatbot_buton_varliklarini_kaydet() {
		static $kayitli = false;
		if ( $kayitli ) {
			return;
		}
		$kayitli = true;

		$url = QMO_CHATBOT_URL . 'assets/';

		// Sürüm dosyanın son değişiklik zamanından gelir; sabit bir sürüm
		// kullanmak dosya değiştiğinde eski kopyanın sunulmasına yol açardı.
		$css    = QRMS_Helpers::asset_version( 'modules/qr-chatbot/assets/css/buttons.css' );
		$js     = QRMS_Helpers::asset_version( 'modules/qr-chatbot/assets/js/buttons.js' );
		$shared = QRMS_Helpers::asset_version( 'modules/qr-chatbot/assets/js/qmo-chatbot-shared.js' );
		$durum  = QRMS_Helpers::asset_version( 'modules/qr-chatbot/assets/js/cagri-durum.js' );

		if ( ! wp_script_is( 'qmo-chatbot-shared', 'registered' ) ) {
			wp_register_script( 'qmo-chatbot-shared', $url . 'js/qmo-chatbot-shared.js', array(), $shared, true );
		}

		$toast_css = QRMS_Helpers::asset_version( 'modules/qr-chatbot/assets/css/cagri-toast.css' );
		wp_register_style( 'qmo-cagri-toast', $url . 'css/cagri-toast.css', array(), $toast_css );
		wp_register_style( 'qmo-buttons', $url . 'css/buttons.css', array( 'qmo-cagri-toast' ), $css );
		// cagri-durum.js: bekleyen çağrı durumunun saf karar mantığı (DOM'suz);
		// buttons.js'ten önce yüklenir (window.qmoCagriDurum).
		wp_register_script( 'qmo-cagri-durum', $url . 'js/cagri-durum.js', array(), $durum, true );
		wp_register_script( 'qmo-buttons', $url . 'js/buttons.js', array( 'qmo-chatbot-shared', 'qmo-cagri-durum' ), $js, true );

		// [qr_garson_hesap] / [ikili_buton] aynı dosyaları kullanır; ayrı bir
		// tema dosyası yok. Bu handle bir TAKMA ADDIR: kendi kaynağı yoktur,
		// yalnızca qmo-buttons'a bağımlıdır.
		//
		// Eskiden aynı dosyalar ikinci kez, ayrı kaynakla kaydediliyordu.
		// WordPress iki farklı handle'ı iki farklı varlık saydığı için, bir
		// sayfada hem [garson_butonu] hem [ikili_buton] varsa buttons.js İKİ
		// KEZ basılıyor, olay dinleyicileri butonlara iki kez bağlanıyor ve
		// tek tıkta iki AJAX isteği gidiyordu. İkinci istek çağrı ucundaki 60
		// saniyelik hız sınırına takıldığı için müşteri, çağrısı aslında
		// iletilmişken uyarı mesajı görüyordu.
		wp_register_style( 'qmo-garson-hesap', false, array( 'qmo-buttons' ), $css );
		wp_register_script( 'qmo-garson-hesap', false, array( 'qmo-buttons' ), $js, true );

		// [qmo_sepet] — menüden direkt sipariş. Ortak assets.php bu handle'ı
		// yorum satırına almıştı (dosya henüz yoktu); kayıt burada yapılır.
		$sepet_css = QRMS_Helpers::asset_version( 'modules/qr-chatbot/assets/css/sepet.css' );
		$sepet_js  = QRMS_Helpers::asset_version( 'modules/qr-chatbot/assets/js/sepet.js' );
		wp_register_style( 'qmo-sepet', $url . 'css/sepet.css', array( 'qmo-floating-layers' ), $sepet_css );
		wp_register_script( 'qmo-sepet', $url . 'js/sepet.js', array(), $sepet_js, true );
	}
}

/**
 * Otomatik wp_footer enjeksiyonu için chatbot varlıklarını kuyruğa alır.
 *
 * Varlıklar footer HTML'i basılırken değil, normal head/footer sırasında
 * yüklenir; böylece wp_print_footer_scripts'ten önce CSS/JS çıkar.
 *
 * @return void
 */
if ( ! function_exists( 'qmo_chatbot_otomatik_varliklarini_yukle' ) ) {
	function qmo_chatbot_otomatik_varliklarini_yukle() {
		if ( ! function_exists( 'qmo_chatbot_otomatik_basilmali_mi' ) || ! qmo_chatbot_otomatik_basilmali_mi() ) {
			return;
		}
		if ( ! function_exists( 'qmo_chatbot_onyuz_yuklensin_mi' ) || ! qmo_chatbot_onyuz_yuklensin_mi() ) {
			return;
		}
		$oturum_zorunlu = ! function_exists( 'qmo_chatbot_oturum_zorunlu_mu' ) || qmo_chatbot_oturum_zorunlu_mu();
		if ( $oturum_zorunlu && ( ! function_exists( 'qmo_oturum' ) || ! qmo_oturum() ) ) {
			return;
		}
		qmo_asset_enqueue( 'qmo-chatbot' );
	}
}

/**
 * buttons.js / chatbot.js için localize metinleri.
 *
 * Anahtarlar JS yedeğiyle aynı Türkçe metne bağlanır; tablo boşsa Türkçe
 * döner. sepet.js qmoSepet.i18n kullanır (shortcode-sepet.php); burada yok.
 *
 * @return array<string,string>
 */
if ( ! function_exists( 'qmo_chat_js_metinleri' ) ) {
	function qmo_chat_js_metinleri() {
		return array(
			'garsonIletildi'     => qmo_ceviri_chat( __( 'Garson çağrınız iletildi.', 'qrms' ) ),
			'hesapIletildi'      => qmo_ceviri_chat( __( 'Hesap talebiniz iletildi.', 'qrms' ) ),
			'istekIletilemedi'   => qmo_ceviri_chat( __( 'İstek iletilemedi, lütfen tekrar deneyin.', 'qrms' ) ),
			'baglantiHatasi'     => qmo_ceviri_chat( __( 'Bağlantı hatası oluştu.', 'qrms' ) ),
			'yaziyor'            => qmo_ceviri_chat( __( 'Yazıyor...', 'qrms' ) ),
			'birHata'            => qmo_ceviri_chat( __( 'Bir hata oluştu, lütfen tekrar deneyin.', 'qrms' ) ),
			'birHataKisa'        => qmo_ceviri_chat( __( 'Bir hata oluştu.', 'qrms' ) ),
			'siparisIletilemedi' => qmo_ceviri_chat( __( 'Siparişiniz iletilemedi, lütfen garsona bildirin.', 'qrms' ) ),
			'eskalasyonMsg'      => qmo_chatbot_ayar_cevir( 'qmo_chatbot_eskalasyon_msg' ),
			'garsonCagir'        => qmo_ceviri_chat( __( 'Garson Çağır', 'qrms' ) ),
			'garsonCagrildi'     => qmo_ceviri_chat( __( 'Garson çağrıldı ✓', 'qrms' ) ),
			'tekrarDene'         => qmo_ceviri_chat( __( 'Tekrar Dene', 'qrms' ) ),
			// Sticky footer / kısa kod garson-hesap butonlarının state metinleri (buttons.js).
			'garsonCagriliyor'   => qmo_ceviri_chat( __( 'Çağrılıyor...', 'qrms' ) ),
			// "✓ Garson Çağrıldı" yerine kısa "✓ Çağrıldı": 320px sticky footer
			// genişliğinde (2 buton yan yana, nowrap) uzun metin butonun kendi
			// kutusundan taşıyordu (gerçek tarayıcı ölçümüyle doğrulandı).
			// Buton bağlamı (ikon + konum) zaten hangi eylem olduğunu taşıyor.
			'garsonCagrildiBtn'  => qmo_ceviri_chat( __( '✓ Çağrıldı', 'qrms' ) ),
			'hesapIsteniyor'     => qmo_ceviri_chat( __( 'İsteniyor...', 'qrms' ) ),
			'hesapIstendiBtn'    => qmo_ceviri_chat( __( '✓ İstendi', 'qrms' ) ),
			// Çağrı gönderildikten sonraki "garsonda bekliyor" durumları (buttons.js).
			'garsonBekleniyorBtn' => qmo_ceviri_chat( __( '✓ Çağrıldı · bekleniyor', 'qrms' ) ),
			'hesapBekleniyorBtn'  => qmo_ceviri_chat( __( '✓ İstendi · bekleniyor', 'qrms' ) ),
			'garsonGeliyorBtn'    => qmo_ceviri_chat( __( '✓ Garson geliyor', 'qrms' ) ),
			'hesapGeliyorBtn'     => qmo_ceviri_chat( __( '✓ Hesap geliyor', 'qrms' ) ),
			'tekrarHatirlatBtn'   => qmo_ceviri_chat( __( 'Tekrar hatırlat', 'qrms' ) ),
			'garsonGeliyorMsg'    => qmo_ceviri_chat( __( 'Garson çağrınız onaylandı, garson geliyor.', 'qrms' ) ),
			'hesapGeliyorMsg'     => qmo_ceviri_chat( __( 'Hesap talebiniz onaylandı, hesap geliyor.', 'qrms' ) ),
			'tekrarHatirlatMsg'   => qmo_ceviri_chat( __( 'Çağrınız hâlâ bekliyor. Tekrar hatırlatabilirsiniz.', 'qrms' ) ),
			'cagriSonlandi'       => qmo_ceviri_chat( __( 'Çağrı durumu güncellendi.', 'qrms' ) ),
			// Model [CALL_BILL] üretmeden "hesabı getiriyorum" dediğinde
			// gösterilen onay butonu (chatbot.js hesapBalonu).
			'hesapSorusu'        => qmo_ceviri_chat( __( 'Hesap talebinizi iletmek için dokunun:', 'qrms' ) ),
			'hesapIste'          => qmo_ceviri_chat( __( 'Hesap İste', 'qrms' ) ),
			'hesapIstendi'       => qmo_ceviri_chat( __( 'Hesap istendi ✓', 'qrms' ) ),
			'siparisZatenIletildi' => qmo_ceviri_chat( __( 'Bu sipariş az önce iletildi; tekrar gönderilmedi.', 'qrms' ) ),
		);
	}
}
