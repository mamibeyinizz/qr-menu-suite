<?php
/**
 * Modül: Paket Sipariş (qr-paket-siparis)
 *
 * Masada olmayan müşterinin WhatsApp üzerinden paket sipariş vermesi.
 * Ön yüz yalnızca menü kısa kodu basılırken ve yalnızca masa oturumu
 * olmayan ziyaretçide yüklenir (bkz. includes/onyuz.php). Ayarlar `qrms_paket_siparis` option'ında durur.
 *
 * @package QR_Menu_Suite
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/includes/ayarlar.php';

/**
 * Modülü başlatır. QRMS_Module_Loader tarafından argümansız çağrılır.
 *
 * @return void
 */
function qrms_module_qr_paket_siparis_init() {
	qrms_ps_yuklendi( true );

	require_once __DIR__ . '/includes/rest.php';
	require_once __DIR__ . '/includes/onyuz.php';

	add_action( 'rest_api_init', 'qrms_ps_rest_kaydet' );

	// Tam sayfa önbelleğinden gelen menüde nonce bayatlar; taze-anahtar.js yeniler.
	add_filter( 'qmo_taze_anahtarlar', 'qrms_ps_taze_anahtar' );

	// Tek giriş: menü kısa kodunun çıktısı. Uygun değilse hiçbir şey eklenmez.
	add_filter( 'rma_menu_cikti', 'qrms_ps_menu_cikti' );

	if ( is_admin() ) {
		require_once __DIR__ . '/includes/admin-sayfa.php';

		QRMS_Admin::register_module_page( 'qr-paket-siparis', 'qrms_ps_admin_sayfasi' );

		add_action( 'admin_enqueue_scripts', 'qrms_module_qr_paket_siparis_admin_assets' );
	}
}

/**
 * Tazelenen anahtarlara paket sipariş nonce'unu ekler.
 *
 * @param array $veri Anahtarlar.
 * @return array
 */
function qrms_ps_taze_anahtar( $veri ) {
	$veri['paket'] = wp_create_nonce( QRMS_PS_NONCE );

	return $veri;
}

/**
 * Yönetim varlıkları — yalnızca bu modülün sayfasında.
 *
 * @return void
 */
function qrms_module_qr_paket_siparis_admin_assets() {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';

	if ( QRMS_Admin::get_module_page_slug( 'qr-paket-siparis' ) !== $page ) {
		return;
	}

	wp_enqueue_style(
		'qrms-ps-admin',
		QRMS_PLUGIN_URL . 'modules/qr-paket-siparis/assets/css/admin.css',
		array( 'qrms-admin' ),
		QRMS_Helpers::asset_version( 'modules/qr-paket-siparis/assets/css/admin.css' )
	);

	wp_enqueue_script(
		'qrms-ps-admin',
		QRMS_PLUGIN_URL . 'modules/qr-paket-siparis/assets/js/admin.js',
		array(),
		QRMS_Helpers::asset_version( 'modules/qr-paket-siparis/assets/js/admin.js' ),
		true
	);

	$sepet = qrms_ps_ornek_sepet();

	wp_localize_script(
		'qrms-ps-admin',
		'QRMS_PS',
		array(
			'sepet'      => $sepet,
			'esik'       => QRMS_PS_MESAJ_UYARI,
			'paraBicimi' => __( '%s ₺', 'qrms' ),
			'yerel'      => str_replace( '_', '-', get_user_locale() ),
			'sayac'      => __( '%1$d / %2$d karakter', 'qrms' ),
			'uyari'      => __( 'Mesaj 1500 karakteri aşıyor. Bazı telefonlarda kesilebilir; şablonu kısaltın.', 'qrms' ),
			'numaraYok'  => __( 'Açmak için önce geçerli bir WhatsApp numarası girip kaydedin.', 'qrms' ),
			'numaraHata' => __( 'Numara geçersiz. Ülke koduyla girin, ör. 0532 123 45 67.', 'qrms' ),
		)
	);
}
