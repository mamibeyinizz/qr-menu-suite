<?php
/**
 * KVKK saklama: varsayılan, kapsam ve sayfalama testleri.
 *
 * Yükleyen: tests/test-suite.php — doğrudan çalıştırmayın.
 *
 * @package QR_Menu_Suite
 */

require_once QRMS_PLUGIN_DIR . 'modules/yorum-feedback/includes/privacy.php';

/**
 * Sorgu kaydeden sahte $wpdb; her sorguda kuyruktaki "etkilenen satır" döner.
 */
class QRMS_Saklama_Wpdb {
	public $prefix  = 'wp_';
	public $sorgu   = array();
	public $donus   = array();
	public $tablo_var = true;

	public function prepare( $sql, ...$args ) {
		if ( isset( $args[0] ) && is_array( $args[0] ) ) {
			$args = $args[0];
		}
		return array( 'sql' => preg_replace( '/\s+/', ' ', $sql ), 'args' => $args );
	}

	public function get_var( $q ) {
		return $this->tablo_var ? $q['args'][0] : null;
	}

	public function query( $q ) {
		$this->sorgu[] = $q;
		$sql = $q['sql'];
		foreach ( $this->donus as $desen => $kuyruk ) {
			if ( false !== strpos( $sql, $desen ) ) {
				return count( $kuyruk ) ? array_shift( $this->donus[ $desen ] ) : 0;
			}
		}
		return 0;
	}

	public function bul( $parca ) {
		return array_values( array_filter( $this->sorgu, function ( $q ) use ( $parca ) {
			return false !== strpos( $q['sql'], $parca );
		} ) );
	}
}

echo "\nKVKK saklama süresi\n";

qrms_test(
	'option yokken varsayılan 365, kayıtlı 0 ve 90 korunur',
	function () {
		unset( $GLOBALS['qrms_test']['options']['qrm_saklama_gun'] );
		qrms_assert_same( 365, qrm_privacy_saklama_gun(), 'option yok -> 365' );

		update_option( 'qrm_saklama_gun', 0 );
		qrms_assert_same( 0, qrm_privacy_saklama_gun(), 'kayıtlı 0 korunur' );
		qrms_assert_same( 0, get_option( 'qrm_saklama_gun' ), 'option değeri değişmedi' );

		update_option( 'qrm_saklama_gun', 90 );
		qrms_assert_same( 90, qrm_privacy_saklama_gun(), 'kayıtlı 90 korunur' );
		unset( $GLOBALS['qrms_test']['options']['qrm_saklama_gun'] );
	}
);

qrms_test(
	'cron: option yokken de kurulur; kayıtlı 0 iken IP için yine kurulu',
	function () {
		unset( $GLOBALS['qrms_test']['options']['qrm_saklama_gun'], $GLOBALS['qrms_test']['cron']['qrm_privacy_saklama_temizligi'] );
		qrm_privacy_saklama_cron_kur();
		qrms_assert_true( false !== wp_next_scheduled( 'qrm_privacy_saklama_temizligi' ), 'option yok -> kurulu' );

		update_option( 'qrm_saklama_gun', 0 );
		wp_clear_scheduled_hook( 'qrm_privacy_saklama_temizligi' );
		qrm_privacy_saklama_cron_kur();
		qrms_assert_true( false !== wp_next_scheduled( 'qrm_privacy_saklama_temizligi' ), '0 -> IP için kurulu' );
		unset( $GLOBALS['qrms_test']['options']['qrm_saklama_gun'] );
	}
);

qrms_test(
	'süpürme kapsamı: yorum ad/telefon, ödül e-posta+IP, form, 30 gün IP',
	function () {
		$eski = $GLOBALS['wpdb'] ?? null;
		$wpdb = new QRMS_Saklama_Wpdb();
		$GLOBALS['wpdb'] = $wpdb;
		unset( $GLOBALS['qrms_test']['options']['qrm_saklama_gun'] );

		qrm_privacy_saklama_uygula();

		$y = $wpdb->bul( 'UPDATE wp_qrm_reviews' );
		qrms_assert_same( 1, count( $y ), 'yorum sorgusu' );
		qrms_assert_contains( "customer_phone = ''", $y[0]['sql'], 'telefon silinir' );
		qrms_assert_contains( 'customer_name = %s', $y[0]['sql'], 'ad anonim' );
		qrms_assert_same( 'Anonim', $y[0]['args'][0], 'ad değeri' );
		qrms_assert_same( gmdate( 'Y-m-d', time() - 365 * DAY_IN_SECONDS ), substr( $y[0]['args'][1], 0, 10 ), '365 gün eşiği' );
		qrms_assert_same( 500, end( $y[0]['args'] ), 'parti 500' );

		qrms_assert_same( 1, count( $wpdb->bul( "SET email = NULL, ip_address = ''" ) ), 'ödül e-posta+IP' );
		qrms_assert_same( 1, count( $wpdb->bul( 'DELETE FROM wp_qrm_cf_submissions' ) ), 'form verisi silinir' );

		$oip = $wpdb->bul( "UPDATE wp_qrm_reward_codes SET ip_address = '' WHERE" );
		$fip = $wpdb->bul( "UPDATE wp_qrm_cf_submissions SET ip_address = ''" );
		qrms_assert_same( 1, count( $oip ), 'ödül IP 30 gün' );
		qrms_assert_same( 1, count( $fip ), 'form IP 30 gün' );
		qrms_assert_same( gmdate( 'Y-m-d', time() - 30 * DAY_IN_SECONDS ), substr( $oip[0]['args'][0], 0, 10 ), '30 gün eşiği' );

		// Kayıtlı 0: kişisel veri süresiz, IP yine 30 günde silinir.
		$wpdb = new QRMS_Saklama_Wpdb();
		$GLOBALS['wpdb'] = $wpdb;
		update_option( 'qrm_saklama_gun', 0 );
		qrm_privacy_saklama_uygula();
		qrms_assert_same( 0, count( $wpdb->bul( 'UPDATE wp_qrm_reviews' ) ), '0 -> yorum dokunulmaz' );
		qrms_assert_same( 0, count( $wpdb->bul( 'DELETE FROM' ) ), '0 -> form silinmez' );
		qrms_assert_same( 2, count( $wpdb->bul( "SET ip_address = '' WHERE" ) ), '0 -> IP yine silinir' );

		// Form tablosu yoksa ona sorgu atılmaz.
		$wpdb = new QRMS_Saklama_Wpdb();
		$wpdb->tablo_var = false;
		$GLOBALS['wpdb'] = $wpdb;
		unset( $GLOBALS['qrms_test']['options']['qrm_saklama_gun'] );
		qrm_privacy_saklama_uygula();
		qrms_assert_same( 0, count( $wpdb->bul( 'qrm_cf_submissions' ) ), 'tablo yok -> sorgu yok' );

		$GLOBALS['wpdb'] = $eski;
	}
);

qrms_test(
	'sayfalama: tam parti dolunca devam, eksik partide durur, tur sınırı',
	function () {
		$eski = $GLOBALS['wpdb'] ?? null;
		$wpdb = new QRMS_Saklama_Wpdb();
		$wpdb->donus = array( 'UPDATE wp_qrm_reviews' => array( 500, 500, 137 ) );
		$GLOBALS['wpdb'] = $wpdb;
		unset( $GLOBALS['qrms_test']['options']['qrm_saklama_gun'] );

		$s = qrm_privacy_saklama_uygula();
		qrms_assert_same( 3, count( $wpdb->bul( 'UPDATE wp_qrm_reviews' ) ), '3 parti' );
		qrms_assert_same( 1137, $s['yorum'], 'toplam' );

		$wpdb = new QRMS_Saklama_Wpdb();
		$wpdb->donus = array( 'DELETE FROM' => array_fill( 0, 50, 500 ) );
		$GLOBALS['wpdb'] = $wpdb;
		$s = qrm_privacy_saklama_uygula();
		qrms_assert_same( 20, count( $wpdb->bul( 'DELETE FROM' ) ), 'tur sınırı 20' );
		qrms_assert_same( 10000, $s['form'], 'tur sınırı toplamı' );

		$GLOBALS['wpdb'] = $eski;
	}
);
