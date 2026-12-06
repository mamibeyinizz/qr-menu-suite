<?php
/**
 * Hızlı Ayarlar — tarayıcı testi için GERÇEK paneli (PHP çıktısını) HTML sayfasına döker.
 *
 * Kullanım: php tests/hizli-ayarlar-fixture.php [kilitli-modül,…]  → stdout'a sayfa.
 * Yalnızca testler içindir; eklenti paketine girmez.
 *
 * @package QR_Menu_Suite
 */

require_once __DIR__ . '/bootstrap.php';

$kilitli = isset( $argv[1] ) && '' !== $argv[1] ? explode( ',', $argv[1] ) : array();

// Gerçek sitede modül yükleyicisi yapar; burada okuyucu sınıfları elle yüklenir.
foreach ( array(
	'QMO_Slider_Settings'        => 'modules/restoran-menu/includes/class-slider-settings.php',
	'QMO_Banner_Slider_Settings' => 'modules/restoran-menu/includes/class-banner-slider-settings.php',
	'QRMS_SP_Veri'               => 'modules/qr-servis-paneli/includes/class-qrms-sp-veri.php',
) as $sinif => $dosya ) {
	if ( ! class_exists( $sinif ) ) {
		require_once QRMS_PLUGIN_DIR . $dosya;
	}
}
if ( ! function_exists( 'qrm_pro_get_settings' ) ) {
	require_once QRMS_PLUGIN_DIR . 'modules/yorum-feedback/includes/settings.php';
}

qrms_reset();
QRMS_Hizli_Ayarlar::sifirla();
add_filter( QRMS_Hizli_Ayarlar::FILTRE, array( 'QRMS_Hizli_Ayarlar', 'yerlesik_kayitlar' ), 5 );
update_option( 'qrms_active_modules', array_values( array_diff( QRMS_Helpers::MODULE_SLUGS, $kilitli ) ) );
update_option( 'qmo_sepet_aktif', 1 );
update_option( 'qrms_calisma_saatleri_siparis_engeli', '0' );
update_option( 'qmo_chatbot_aktif', 'yes' );

// Sunucu durumu: HZ_STATE = {"anahtar":0|1,…} — modülün KENDİ option'ına yazma yolundan uygulanır.
$durum_env = getenv( 'HZ_STATE' );
if ( is_string( $durum_env ) && '' !== $durum_env ) {
	$kayit_env = QRMS_Hizli_Ayarlar::kayit();
	foreach ( (array) json_decode( $durum_env, true ) as $a => $v ) {
		if ( isset( $kayit_env[ $a ] ) ) {
			call_user_func( $kayit_env[ $a ]['yaz'], (bool) $v );
		}
	}
}

$_GET['page'] = QRMS_Admin::MENU_SLUG;
QRMS_Hizli_Ayarlar::enqueue();
$yerel = $GLOBALS['qrms_test']['localized'][0]['data'];
$yerel['ajaxUrl'] = '/wp-admin/admin-ajax.php';

$panel = QRMS_Hizli_Ayarlar::render();

echo '<!doctype html><html lang="tr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
	. '<link rel="stylesheet" href="/assets/css/admin.css"><link rel="stylesheet" href="/assets/css/admin-type.css"><link rel="stylesheet" href="/assets/css/hizli-ayarlar.css">'
	. '<style>body{margin:0;background:#f0f0f1;font:13px/1.4 -apple-system,"Segoe UI",Roboto,sans-serif;color:#1d2327}'
	. '#wpcontent{margin-left:160px;padding-left:20px}@media(max-width:782px){#wpcontent{margin-left:0;padding-left:10px}}'
	. '.wrap{margin:10px 20px 0 2px}.dashicons{font-family:sans-serif;font-style:normal}.dashicons-arrow-right-alt::before{content:"\2192"}</style></head>'
	. '<body class="qrms-premium-shell-active"><div id="wpcontent"><div id="qrms-shell-content"><div class="wrap qrms-hub qrms-overview">'
	. '<h1 class="qrms-hub-heading">QR Menü Kontrol Merkezi</h1>'
	. $panel // phpcs:ignore
	. '</div></div></div>'
	. '<script>var qrmsHizli=' . wp_json_encode( $yerel ) . ';</script><script src="/assets/js/hizli-ayarlar.js"></script></body></html>';
