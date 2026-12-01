<?php
/**
 * Plugin Name:       QR Menu Suite
 * Plugin URI:        https://qrmenuofficial.com
 * Description:       Restoranlar için modüler QR menü sistemi. Modüller lisans sunucusundan gelen listeye göre etkinleşir.
 * Version:           1.2.1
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

define( 'QRMS_VERSION', '1.2.1' );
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
require_once QRMS_PLUGIN_DIR . 'includes/class-yon-bilgisi.php';
require_once QRMS_PLUGIN_DIR . 'includes/class-mor-gecis.php';

/**
 * Plugin bileşenlerinin hook'larını kaydeder.
 *
 * @return void
 */
function qrms_bootstrap() {
	QRMS_License_Client::init();
	QRMS_Module_Loader::init();
	QRMS_Wizard::init();
	QRMS_Admin::init();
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

	// E-posta: SMTP ayarı varsa wp_mail() onunla gider.
	QRMS_SMTP::init();

	// Veritabanındaki eski siyah/altın renk ayarlarını bir kez mora çevirir.
	QRMS_Mor_Gecis::init();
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
