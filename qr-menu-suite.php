<?php
/**
 * Plugin Name:       QR Menu Suite
 * Plugin URI:        https://qrmenuofficial.com
 * Description:       Restoranlar için modüler QR menü sistemi. Modüller lisans sunucusundan gelen listeye göre etkinleşir.
 * Version:           1.4.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            QR Menu Official
 * Text Domain:       qrms
 * Domain Path:       /languages
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 *
 * @package QR_Menu_Suite
 */

defined( 'ABSPATH' ) || exit;

define( 'QRMS_VERSION', '1.4.0' );
define( 'QRMS_PLUGIN_FILE', __FILE__ );
define( 'QRMS_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'QRMS_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

require_once QRMS_PLUGIN_DIR . 'includes/class-helpers.php';
require_once QRMS_PLUGIN_DIR . 'includes/class-license-client.php';
require_once QRMS_PLUGIN_DIR . 'includes/class-module-loader.php';
require_once QRMS_PLUGIN_DIR . 'includes/class-wizard.php';
require_once QRMS_PLUGIN_DIR . 'includes/class-shortcodes.php';
require_once QRMS_PLUGIN_DIR . 'includes/class-admin.php';
require_once QRMS_PLUGIN_DIR . 'includes/class-admin-shell.php';
require_once QRMS_PLUGIN_DIR . 'includes/class-admin-shell-auth.php';
require_once QRMS_PLUGIN_DIR . 'includes/class-brand-identity.php';
require_once QRMS_PLUGIN_DIR . 'includes/class-qrms-login.php';
require_once QRMS_PLUGIN_DIR . 'includes/class-query-monitor.php';
require_once QRMS_PLUGIN_DIR . 'includes/class-qrms-hata-sayfalari.php';
require_once QRMS_PLUGIN_DIR . 'includes/class-acil-durum.php';
require_once QRMS_PLUGIN_DIR . 'includes/class-tasima.php';
require_once QRMS_PLUGIN_DIR . 'includes/class-smtp.php';
require_once QRMS_PLUGIN_DIR . 'includes/class-ozellik-arama.php';
require_once QRMS_PLUGIN_DIR . 'includes/class-hizli-ayarlar.php';
require_once QRMS_PLUGIN_DIR . 'includes/class-yon-bilgisi.php';
require_once QRMS_PLUGIN_DIR . 'includes/class-qrms-guncelleme.php';

/**
 * Plugin bileşenlerinin hook'larını kaydeder.
 *
 * @return void
 */
function qrms_bootstrap() {
	QRMS_License_Client::init();
	QRMS_Module_Loader::init();
	QRMS_Wizard::init();

	// wpautop'tan sonra, do_shortcode'dan (11) önce.
	add_filter( 'the_content', array( 'QRMS_Shortcodes', 'paragraf_ac' ), 10 );

	QRMS_Admin::init();
	QRMS_Hizli_Ayarlar::init();
	QRMS_Brand_Identity::init();
	QRMS_Admin_Shell::init();
	QRMS_Admin_Shell_Auth::init();

	// Özel giriş adresi + giriş ekranı görünümü. İsteği plugins_loaded'da
	// yakalaması gerektiği için erken kaydedilir; kendi içinde kapalıysa
	// hiçbir kanca bağlamaz.
	QRMS_Login::init();

	// Yavaş sorgu teşhisi. WP_DEBUG + SAVEQUERIES açık değilse kendisi
	// hiçbir kanca kaydetmez; üretimde tamamen sessizdir.
	QRMS_Query_Monitor::init();

	// Tema ne olursa olsun markalı 404 belgesi. Admin / AJAX / REST / cron
	// isteklerini kendi içinde atlar.
	QRMS_Hata_Sayfalari::init();

	// Acil durum: PIN korumalı modül anahtarları + bakım modu.
	QRMS_Acil_Durum::init();
	QRMS_Tasima::init();

	// WP güncelleme ekranı: lisanstan bağımsız kaydedilir, teklif yalnız geçerli lisansla gelir.
	QRMS_Guncelleme::init();

	// E-posta: SMTP ayarı varsa wp_mail() onunla gider.
	QRMS_SMTP::init();
}
qrms_bootstrap();

/**
 * Çeviri dosyalarını yükler.
 *
 * @return void
 */
function qrms_load_textdomain() {
	load_plugin_textdomain( 'qrms', false, dirname( plugin_basename( QRMS_PLUGIN_FILE ) ) . '/languages' );
}
add_action( 'init', 'qrms_load_textdomain', 0 );

/**
 * Pakette kapalı modülün kısa kodu sayfada kalırsa ham metin olarak
 * görünmesin: kayıtsız kalan suite kısa kodları boş çıktı verir.
 */
function qrms_bos_kisa_kodlar() {
	$kodlar = array( 'garson_butonu', 'gemini_chatbot', 'hesap_iste_butonu', 'hfb_footer', 'hfb_header', 'ikili_buton', 'qmo_one_cikan_slider', 'qmo_sepet', 'qr_aktif_masa', 'qr_calisma_saatleri', 'qr_garson_hesap', 'qr_menu_contact', 'qr_menu_form', 'qr_menu_public_reviews', 'qr_menu_reviews', 'qrmenu_flags_only', 'qrmenu_flags_text', 'qrmenu_gallery', 'restaurant_menu', 'rma_qr_notice' );
	foreach ( $kodlar as $kod ) {
		if ( ! shortcode_exists( $kod ) ) {
			add_shortcode( $kod, '__return_empty_string' );
		}
	}
}
add_action( 'init', 'qrms_bos_kisa_kodlar', 999 );

/**
 * Aktivasyon: günlük lisans cron'unu kur, kurulum yapılmamışsa sihirbaza
 * tek seferlik yönlendirme bayrağı bırak.
 *
 * @return void
 */
function qrms_activate() {
	QRMS_License_Client::schedule_cron();
	QRMS_Wizard::maybe_flag_activation_redirect();
}
register_activation_hook( __FILE__, 'qrms_activate' );

/**
 * Deaktivasyon: zamanlanmış görevleri temizle.
 *
 * Lisans option'ları (anahtar, modüller, durum) ve toplanmış analitik
 * kayıtları KORUNUR; yalnızca cron kayıtları kaldırılır.
 *
 * @return void
 */
function qrms_deactivate() {
	QRMS_License_Client::unschedule_cron();

	// Analitik saklama görevi modül sınıfında tanımlıdır; modül lisansta
	// kapalıysa sınıf hiç yüklenmemiş olabilir, o yüzden kanca adı doğrudan
	// temizlenir (sınıfı yalnızca bunun için yüklemeye değmez). Chatbot geçmiş
	// temizliği için de aynı gerekçe geçerli.
	wp_clear_scheduled_hook( 'qrms_analitik_temizlik' );
	wp_clear_scheduled_hook( 'qrms_siparis_iptal_uzlastirma' );
	wp_clear_scheduled_hook( 'qmo_chatbot_gecmis_temizle' );

	require_once QRMS_PLUGIN_DIR . 'modules/restoran-menu/includes/urunum-yok/class-cron.php';

	if ( class_exists( 'RMA_Urunum_Yok_Cron' ) ) {
		RMA_Urunum_Yok_Cron::supurge_iptal();
	}
}
register_deactivation_hook( __FILE__, 'qrms_deactivate' );
