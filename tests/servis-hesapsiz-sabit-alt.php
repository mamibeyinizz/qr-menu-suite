<?php
/**
 * test-servis-hesapsiz-mod.php'nin AYRI SÜREÇTE koşan sabit senaryoları.
 *
 * wp-config sabitleri (QRSERVIS_BRANCH_ID, QMO_QR_SITE_KEY, QMO_FIREBASE_SA_JSON)
 * tanımlandıktan sonra geri alınamaz; ana test sürecini kirletmemek için burada
 * tanımlanır. Son satır JSON sonuçtur. Gerçek ağ yok (HTTP taklidi).
 *
 * Kullanım: php tests/servis-hesapsiz-sabit-alt.php esles|sabit_sa
 *
 * @package QR_Menu_Suite
 */

require_once __DIR__ . '/bootstrap.php';

$senaryo = isset( $argv[1] ) ? (string) $argv[1] : '';
$alt_qr      = str_repeat( 'a1', 32 );
$alt_menu    = str_repeat( 'b2', 32 );
$alt_uclar   = array();
foreach ( array( 'createCall', 'callStatus', 'createQrOrder', 'syncMenu', 'menuStatus' ) as $ad ) {
	$alt_uclar[ $ad ] = 'https://europe-west1-ornek-proje.cloudfunctions.net/' . $ad;
}

if ( 'esles' === $senaryo ) {
	define( 'QRSERVIS_BRANCH_ID', 'sabit-sube' );
	define( 'QMO_QR_SITE_KEY', str_repeat( 'c3', 32 ) );
} elseif ( 'sabit_sa' === $senaryo ) {
	define( 'QMO_FIREBASE_SA_JSON', '{"client_email":"svc@x.iam.gserviceaccount.com","private_key":"test","project_id":"x"}' );
}

require_once QRMS_PLUGIN_DIR . 'modules/_qmo-ortak/helpers.php';
require_once QRMS_PLUGIN_DIR . 'modules/_qmo-ortak/class-qmo-firestore.php';
require_once QRMS_PLUGIN_DIR . 'modules/_qmo-ortak/class-qmo-baglanti.php';
require_once QRMS_PLUGIN_DIR . 'modules/_qmo-ortak/firebase-ayarlari.php';

qrms_reset();
$GLOBALS['qrms_test']['can'] = true;
$out = array();

if ( 'esles' === $senaryo ) {
	$GLOBALS['qrms_test']['http'] = array(
		'response' => array( 'code' => 200 ),
		'body'     => wp_json_encode(
			array(
				'ok'          => true,
				'projectId'   => 'ornek-proje',
				'branchId'    => 'ornekSube01',
				'epoch'       => 0,
				'qrSiteKey'   => $alt_qr,
				'menuSiteKey' => $alt_menu,
				'uclar'       => $alt_uclar,
			)
		),
	);
	$_POST = array( 'qmo_baglan_kod' => 'AB3D-EF7H', 'geri' => 'qrms-analiz-ayarlar' );
	$r     = QMO_Baglanti::esles( 'AB3D-EF7H' );
	try {
		$GLOBALS['qrms_test']['options'] = array();
		qmo_baglan_isle();
	} catch ( QRMS_Test_Redirect $e ) {
		unset( $e );
	}
	$m   = get_transient( 'qmo_bag_mesaj_' . get_current_user_id() );
	$out = array(
		'atlanan'   => is_array( $r ) ? $r['atlanan'] : null,
		'branch_opt' => get_option( 'qmo_branch_id', false ),
		'qr_opt'    => get_option( 'qmo_qr_site_key', false ),
		'menu_opt'  => get_option( 'qmo_menu_site_key', false ),
		'branch_id' => QMO_Firestore::branch_id(),
		'mesaj'     => is_array( $m ) ? $m['metin'] : '',
		'mesaj_tur' => is_array( $m ) ? $m['tur'] : '',
	);
} elseif ( 'sabit_sa' === $senaryo ) {
	update_option( 'qmo_branch_id', 'sube-k' );
	update_option( 'qmo_qr_site_key', $alt_qr );
	update_option( 'qmo_menu_site_key', $alt_menu );
	update_option( 'qmo_site_uclar', $alt_uclar );
	update_option( 'qmo_son_eslesme', time() - 60 );
	update_option( 'qmo_baglanti_son_test', array( 'basarili' => true, 'zaman' => time(), 'mesaj' => '' ) );
	ob_start();
	qmo_sa_kaldirma_bolumu( 'x' );
	$html = ob_get_clean();
	$out  = array(
		'durum'  => QMO_Baglanti::sa_kaldirma_durumu(),
		'kaldir' => QMO_Baglanti::sa_kaldir(),
		'html'   => $html,
	);
}

echo "\n" . wp_json_encode( $out ) . "\n";
