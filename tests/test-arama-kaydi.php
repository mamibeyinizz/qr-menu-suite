<?php
/**
 * Menü arama kaydı: sonuç bulan (menu_search_hit) ve bulamayan (menu_search_miss).
 *
 * Yükleyen: tests/test-suite.php — doğrudan çalıştırmayın.
 *
 * @package QR_Menu_Suite
 */

require_once QRMS_PLUGIN_DIR . 'modules/qr-analiz/class-qrms-analitik.php';
require_once QRMS_PLUGIN_DIR . 'modules/qr-analiz/arama-kelime.php';

/** insert/update/get_results kaydeden en küçük $wpdb taklidi. */
class QRMS_Arama_Wpdb extends QRMS_Sayan_Wpdb {
	public $satirlar  = array();
	public $insert_id = 0;

	public function insert( $tablo, $veri, $bicim = null ) {
		$this->insert_id++;
		$this->satirlar[ $this->insert_id ] = $veri;
		return 1;
	}

	public function update( $tablo, $veri, $kosul, $bicim = null, $kosul_bicim = null ) {
		$id = (int) $kosul['id'];
		if ( ! isset( $this->satirlar[ $id ] ) || $this->satirlar[ $id ]['event_type'] !== $kosul['event_type'] ) {
			return 0;
		}
		$this->satirlar[ $id ] = array_merge( $this->satirlar[ $id ], $veri );
		return 1;
	}
}

function qrms_arama_wpdb() {
	qrms_sayan_wpdb();
	$GLOBALS['wpdb'] = new QRMS_Arama_Wpdb();
	return $GLOBALS['wpdb'];
}

function qrms_arama_tipleri( $wpdb, $tip ) {
	$out = array();
	foreach ( $wpdb->satirlar as $s ) {
		if ( $s['event_type'] === $tip ) {
			$out[] = $s['item_name'];
		}
	}
	return $out;
}

echo "\nMenü arama kaydı (bulunan + bulunamayan)\n";

qrms_test(
	'sonuç bulan arama menu_search_hit olarak kaydedilir; harf harf yazım tek satır',
	function () {
		$wpdb = qrms_arama_wpdb();

		foreach ( array( 'p', 'pi', 'piz', 'pizz', 'pizza' ) as $harf ) {
			QRMS_Analitik::izle_arama_bulundu( $harf, 'tr', 'abc123' );
		}

		qrms_assert_same( array( 'pizza' ), qrms_arama_tipleri( $wpdb, 'menu_search_hit' ), 'ara kelimeler yazılmaz' );
		qrms_assert_same( array(), qrms_arama_tipleri( $wpdb, 'menu_search_miss' ), 'miss yazılmaz' );
	}
);

qrms_test(
	'geri silme ve tekrar yeni satır açmaz; HTML/sayı temizlenir',
	function () {
		$wpdb = qrms_arama_wpdb();

		QRMS_Analitik::izle_arama_bulundu( 'Sushi', 'tr', 'abc123' );
		QRMS_Analitik::izle_arama_bulundu( 'sush', 'tr', 'abc123' );
		QRMS_Analitik::izle_arama_bulundu( 'sushi', 'tr', 'abc123' );
		QRMS_Analitik::izle_arama_bulundu( '<b>123</b>', 'tr', 'baska1' );

		qrms_assert_same( array( 'sushi' ), qrms_arama_tipleri( $wpdb, 'menu_search_hit' ), 'tek satır' );
	}
);

qrms_test(
	'hit ve miss zincirleri birbirinin satırını güncellemez',
	function () {
		$wpdb = qrms_arama_wpdb();

		QRMS_Analitik::izle_arama_bulundu( 'piz', 'tr', 'abc123' );
		QRMS_Analitik::izle_arama_bulunamadi( 'pizzax', 'tr', 'abc123' );

		qrms_assert_same( array( 'piz' ), qrms_arama_tipleri( $wpdb, 'menu_search_hit' ), 'hit satırı korunur' );
		qrms_assert_same( array( 'pizzax' ), qrms_arama_tipleri( $wpdb, 'menu_search_miss' ), 'miss ayrı satır' );

		// Okumada iki tip tek zincire iner: "En çok aranan" listesinde tek kayıt.
		$birlesik = qrms_analitik_arama_birlestir(
			array(
				array( 'kelime' => 'piz', 'ip' => 'abc123', 't' => 100 ),
				array( 'kelime' => 'pizzax', 'ip' => 'abc123', 't' => 103 ),
			)
		);
		qrms_assert_same( array( 'pizzax' => 1 ), $birlesik, 'çapraz tip birleştirme' );
	}
);

qrms_test(
	'arama_kayitlari: hepsi=true iki tipi idx_td IN aralığıyla okur, miss bayrağı taşır',
	function () {
		$wpdb = qrms_arama_wpdb();
		$wpdb->results[] = array(
			array( 'event_type' => 'menu_search_hit', 'item_name' => 'pizza', 'ip_hash' => 'h', 'session_id' => 'ara_x', 'created_at' => '2026-03-02 10:00:00' ),
			array( 'event_type' => 'menu_search_miss', 'item_name' => 'sushi', 'ip_hash' => 'h', 'session_id' => '', 'created_at' => '2026-03-02 11:00:00' ),
		);

		$k = QRMS_Analitik::arama_kayitlari( '2026-03-01 00:00:00', '2026-03-31 23:59:59', '', true );

		qrms_assert_contains( "event_type IN ('menu_search_miss','menu_search_hit')", $wpdb->queries[0], 'iki tip IN' );
		qrms_assert_contains( 'created_at BETWEEN', $wpdb->queries[0], 'aralık koşulu' );
		qrms_assert_false( $k[0]['miss'], 'hit bayrağı' );
		qrms_assert_true( $k[1]['miss'], 'miss bayrağı' );
	}
);

qrms_test(
	'menu_search_hit saklama ve temizlik listelerinde; menü kancası tanımlı',
	function () {
		qrms_assert_true( in_array( 'menu_search_hit', QRMS_Analitik::OLAY_TIPLERI, true ), 'OLAY_TIPLERI' );
		qrms_assert_same( 180, QRMS_Analitik::SAKLAMA_GUN_TIP['menu_search_hit'], 'saklama 180 gün' );

		$ajax = file_get_contents( QRMS_PLUGIN_DIR . 'modules/restoran-menu/includes/trait-ajax.php' );
		qrms_assert_contains( "do_action( 'rma_arama_bulundu'", $ajax, 'bulundu kancası tetiklenir' );
		qrms_assert_contains( "(int) \$payload['bulunan'] > 0 && empty( \$payload['filtreli'] )", $ajax, 'yalnız filtresiz, sonuçlu arama' );
	}
);
