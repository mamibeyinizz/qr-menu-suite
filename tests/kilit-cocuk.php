<?php
/**
 * test-kilit.php'nin ayrı süreçte koşan yarısı: kilitlenirse üst süreç onu öldürür.
 *
 *   php tests/kilit-cocuk.php siparis|iptal|ayri
 */
if ( 'cli' !== PHP_SAPI ) {
	exit;
}

define( 'ABSPATH', __DIR__ . '/' );
define( 'MINUTE_IN_SECONDS', 60 );

function apply_filters( $ad, $deger ) {
	return 'qmo_siparis_onay_oncesi' === $ad ? 'kilit-gecildi' : $deger;
}
function add_action() {}
function add_filter() {}
function __( $s ) { return $s; }
function sanitize_text_field( $s ) { return trim( (string) $s ); }
function sanitize_textarea_field( $s ) { return trim( (string) $s ); }
function sanitize_title( $s ) { return strtolower( (string) $s ); }
function sanitize_key( $s ) { return preg_replace( '/[^a-z0-9_-]/', '', strtolower( (string) $s ) ); }
function wp_unslash( $s ) { return $s; }
function absint( $n ) { return abs( (int) $n ); }
function wp_salt() { return 'test-salt'; }
function wp_json_encode( $v ) { return json_encode( $v ); }
function wp_list_pluck( $l, $k ) { return array_column( $l, $k ); }
function wp_generate_uuid4() { return '11111111-1111-4111-8111-111111111111'; }
function wp_using_ext_object_cache() { return false; }
function post_type_exists() { return false; }
function get_option( $k, $v = false ) { return $v; }
function get_transient( $k ) { return false; }
function set_transient() { return true; }
function qmo_ceviri_chat( $s ) { return $s; }
function qmo_analitik_siparis_engeli_yaz() {}
function is_wp_error() { return true; }
function current_time() { return '2026-01-01 00:00:00'; }
function get_date_from_gmt( $s ) { return $s; }
class QMO_Firestore {
	public static function hazir_mi() { return true; }
	public static function call_oku() { return null; } // belge yok: yeni sipariş
}

/** Anahtarın düştüğü 32'lik şerit (helpers.php ile aynı hesap). */
function serit( $anahtar ) {
	return hexdec( substr( md5( (string) $anahtar ), 0, 4 ) ) % 32;
}

$senaryo = $argv[1] ?? '';
$kok     = dirname( __DIR__ ) . '/modules/';

if ( 'iptal' === $senaryo ) {
	// İptal yazımı sırasında sayaç alan bir iş: dış kilitle aynı şeride zorlanır.
	function qmo_analitik_yaz( $kayit ) {
		for ( $i = 0; serit( 'sayac' . $i ) !== serit( 'order_cancelled|SIP1' ); $i++ ) {}
		qmo_sayac_arttir( 'sayac' . $i, 60 );
		echo 'kilit-gecildi';
	}
}

require $kok . '_qmo-ortak/helpers.php';

if ( 'siparis' === $senaryo ) {
	require $kok . 'qr-chatbot/rest-order.php';
	$sayac = serit( 'qmo_rl_' . md5( 'order|5|' . qmo_ip_hash() ) );
	for ( $i = 0; ; $i++ ) {
		$uuid = sprintf( '22222222-2222-4222-8222-%012d', $i );
		if ( serit( 'qmo_idem_lock_' . md5( $uuid ) ) === $sayac ) {
			break;
		}
	}
	$sonuc = qmo_siparis_isle( '5', array( array( 'urunAdi' => 'Kola', 'adet' => 1 ) ), 'tr', '', $uuid );
	echo $sonuc['msg'];
} elseif ( 'iptal' === $senaryo ) {
	require $kok . 'qr-analiz/class-qrms-siparis-iptal-uzlastirma.php';
	QRMS_Siparis_Iptal_Uzlastirma::belgeden_yaz( 'SIP1', array( 'tip' => 'siparis', 'durum' => 'iptal' ) );
} elseif ( 'ayri' === $senaryo ) {
	// Üst süreç bütün sayaç dosyalarını tutuyor: dış kilitler onlara dokunmadan dönmeli.
	foreach ( array( 'idem', 'iptal' ) as $alan ) {
		for ( $i = 0; $i < 64; $i++ ) {
			qmo_kilitli_calistir( 'k' . $i, 'time', $alan );
		}
	}
	echo 'kilit-gecildi';
}
