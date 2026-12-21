<?php
/**
 * QRMS_Guncelleme: WP güncelleme ekranı istemcisi (sahte HTTP, canlı istek yok).
 *
 * Yükleyen: tests/test-suite.php veya tek başına tests/guncelleme-test.php.
 *
 * @package QR_Menu_Suite
 */

echo "Eklenti güncelleme (WP ekranı)\n";

/**
 * Lisans kurulu + sabit saat + sürüm.
 *
 * @return void
 */
function qrms_gn_hazirla() {
	qrms_reset();
	update_option( 'qrms_api_key', 'GIZLI-ANAHTAR-123' );
	update_option( 'qrms_server_url', 'https://qrmenuofficial.com' );
	update_option( 'qrms_last_status', 'active' );
	QRMS_Guncelleme::$test_saat  = 1800000000;
	QRMS_Guncelleme::$test_surum = '1.3.3';
	$GLOBALS['qrms_test']['download']  = null;
	$GLOBALS['qrms_test']['downloads'] = array();
	unset( $GLOBALS['qrms_test']['cron']['qrms_daily_license_sync'] );
}

/**
 * Sunucu gibi imzalı update-check cevabı kurar.
 *
 * @param array    $b        Gövde (domain/expires_at yoksa eklenir).
 * @param int|null $kod      HTTP kodu.
 * @param bool     $imzala   false: sig eklenmez.
 * @return void
 */
function qrms_gn_cevap( array $b, $kod = 200, $imzala = true ) {
	$b += array(
		'domain'     => 'restoran.test',
		'expires_at' => 1800000000 + 900,
	);
	if ( $imzala ) {
		$b['sig'] = base64_encode( sodium_crypto_sign_detached( QRMS_Guncelleme::imzali_mesaj( $b ), sodium_crypto_sign_secretkey( $GLOBALS['qrms_test_sign_key'] ) ) );
	}
	$GLOBALS['qrms_test']['http'] = array(
		'response' => array( 'code' => $kod ),
		'body'     => wp_json_encode( $b ),
	);
}

/**
 * Geçerli teklif gövdesi.
 *
 * @param string $paket Zip içeriği.
 * @return array
 */
function qrms_gn_teklif( $paket = 'ZIPVERI' ) {
	return array(
		'status'       => 'active',
		'guncel'       => false,
		'version'      => '1.4.0',
		'changelog'    => "Yeni <script>alert(1)</script>\n- madde & \"tırnak\"",
		'requires_php' => '7.4',
		'requires_wp'  => '6.0',
		'tested_wp'    => '6.7',
		'sha256'       => hash( 'sha256', $paket ),
		'size'         => strlen( $paket ),
		'package_url'  => 'https://qrmenuofficial.com/v1/download?t=AAA.BBB',
	);
}

/**
 * @return object
 */
function qrms_gn_bos_transient() {
	return (object) array(
		'response'  => array( 'baska/baska.php' => (object) array( 'new_version' => '2.0' ) ),
		'no_update' => array(),
		'checked'   => array(),
	);
}

qrms_test(
	'imza vektörü: mesaj sunucunun Releases::signedMessage çıktısıyla birebir, imza doğrulanır',
	function () {
		$b = array(
			'status' => 'active', 'guncel' => false, 'version' => '1.4.0', 'changelog' => '- Düzeltme <b>x</b>',
			'requires_php' => '7.4', 'requires_wp' => '6.0', 'tested_wp' => '6.7', 'sha256' => str_repeat( 'ab', 32 ),
			'size' => 123456, 'package_url' => 'https://qrmenuofficial.com/v1/download?t=AAA.BBB', 'domain' => 'restoran.test', 'expires_at' => 1800000000,
		);
		// anasite backend Releases::signedMessage() ile üretildi (tohum: 32 × 0x07).
		$beklenen = "qrmsu1\nactive\nrestoran.test\n0\n1.4.0\nabababababababababababababababababababababababababababababababab\n123456\nhttps://qrmenuofficial.com/v1/download?t=AAA.BBB\n7.4\n6.0\n6.7\n599668ba42313598803ac07168f6d2b72cb8aef8ef3e3ea1e5edf56f613f9410\n\n1800000000";
		qrms_assert_same( $beklenen, QRMS_Guncelleme::imzali_mesaj( $b ), 'mesaj' );
		$pub = base64_decode( '6kpsY+KcUgq+9VB7Ey7F+ZVHdq6+vnuSQh7qaRRG0iw=' );
		$sig = base64_decode( '+xOwGx7Cf9xIDgrrelGn9iXtwBe3vQa0ZbZbPI7RpKjTi+PvXhbeQCPwRfNtSBP081fc0pQ7Q2Sr2jVrIA49Cw==' );
		qrms_assert_true( sodium_crypto_sign_verify_detached( $sig, QRMS_Guncelleme::imzali_mesaj( $b ), $pub ), 'sunucu imzası doğrulanır' );
		$g = array( 'status' => 'active', 'guncel' => true, 'neden' => 'php_yetersiz', 'requires_php' => '8.3', 'engellenen_surum' => '1.5.0', 'domain' => 'restoran.test', 'expires_at' => 1800000000 );
		qrms_assert_same( "qrmsu1\nactive\nrestoran.test\n1\n\n\n\n\n8.3\n\n\ne3b0c44298fc1c149afbf4c8996fb92427ae41e4649b934ca495991b7852b855\nphp_yetersiz\n1800000000", QRMS_Guncelleme::imzali_mesaj( $g ), 'php_yetersiz mesajı' );
	}
);

qrms_test(
	'geçerli teklif → transient->response\'a eklenir, başka eklentiye dokunulmaz, istek doğru gövdeyle gider',
	function () {
		qrms_gn_hazirla();
		qrms_gn_cevap( qrms_gn_teklif() );
		$t = QRMS_Guncelleme::transient_ekle( qrms_gn_bos_transient() );
		$o = $t->response['qr-menu-suite/qr-menu-suite.php'];
		qrms_assert_same( '1.4.0', $o->new_version, 'sürüm' );
		qrms_assert_same( 'https://qrmenuofficial.com/v1/download?t=AAA.BBB', $o->package, 'paket' );
		qrms_assert_same( 'qr-menu-suite', $o->slug, 'slug' );
		qrms_assert_same( '7.4', $o->requires_php, 'requires_php' );
		qrms_assert_same( '2.0', $t->response['baska/baska.php']->new_version, 'başka eklenti korunur' );
		$c = $GLOBALS['qrms_test']['http_calls'][0];
		qrms_assert_same( 'https://qrmenuofficial.com/v1/update-check', $c['url'], 'uç' );
		$g = json_decode( $c['args']['body'], true );
		qrms_assert_same( array( 'api_key', 'domain', 'version', 'php', 'wp' ), array_keys( $g ), 'gövde alanları' );
		qrms_assert_same( 'restoran.test', $g['domain'], 'domain' );
		qrms_assert_same( '1.3.3', $g['version'], 'version' );
	}
);

qrms_test(
	'sunucu adresi license client ayarından türetilir',
	function () {
		qrms_gn_hazirla();
		update_option( 'qrms_server_url', 'https://lisans.ornek.test/' );
		$b = qrms_gn_teklif();
		$b['package_url'] = 'https://lisans.ornek.test/v1/download?t=X.Y';
		qrms_gn_cevap( $b );
		$d = QRMS_Guncelleme::denetle();
		qrms_assert_same( 'https://lisans.ornek.test/v1/update-check', $GLOBALS['qrms_test']['http_calls'][0]['url'], 'uç' );
		qrms_assert_same( 'teklif', $d['durum'], 'teklif' );
	}
);

qrms_test(
	'imza bozuk / eksik / başka alan adı / süresi geçmiş / tutarsız alan → teklif yok',
	function () {
		$durumlar = array(
			'imzasız'          => function () { qrms_gn_cevap( qrms_gn_teklif(), 200, false ); },
			'bozuk imza'       => function () { $b = qrms_gn_teklif(); qrms_gn_cevap( $b ); $j = json_decode( $GLOBALS['qrms_test']['http']['body'], true ); $j['version'] = '9.9.9'; $GLOBALS['qrms_test']['http']['body'] = wp_json_encode( $j ); },
			'başka anahtar'    => function () { $b = qrms_gn_teklif() + array( 'domain' => 'restoran.test', 'expires_at' => 1800000900 ); $b['sig'] = base64_encode( sodium_crypto_sign_detached( QRMS_Guncelleme::imzali_mesaj( $b ), sodium_crypto_sign_secretkey( sodium_crypto_sign_keypair() ) ) ); qrms_gn_cevap( $b, 200, false ); },
			'başka domain'     => function () { qrms_gn_cevap( qrms_gn_teklif() + array( 'domain' => 'baska.test' ) ); },
			'süresi geçmiş'    => function () { qrms_gn_cevap( qrms_gn_teklif() + array( 'expires_at' => 1799999999 ) ); },
			'eski sürüm'       => function () { $b = qrms_gn_teklif(); $b['version'] = '1.3.3'; qrms_gn_cevap( $b ); },
			'yabancı paket'    => function () { $b = qrms_gn_teklif(); $b['package_url'] = 'https://kotu.test/v1/download?t=A'; qrms_gn_cevap( $b ); },
			'sha256 biçimsiz'  => function () { $b = qrms_gn_teklif(); $b['sha256'] = 'xyz'; qrms_gn_cevap( $b ); },
			'boyut dize'       => function () { $b = qrms_gn_teklif(); $b['size'] = '10'; qrms_gn_cevap( $b ); },
			'bozuk JSON'       => function () { $GLOBALS['qrms_test']['http'] = array( 'response' => array( 'code' => 200 ), 'body' => '<html>' ); },
			'ağ hatası'        => function () { qrms_mock_http_error(); },
		);
		foreach ( $durumlar as $ad => $kur ) {
			qrms_gn_hazirla();
			$kur();
			$t = QRMS_Guncelleme::transient_ekle( qrms_gn_bos_transient() );
			qrms_assert_false( isset( $t->response['qr-menu-suite/qr-menu-suite.php'] ), $ad . ': teklif yok' );
			$k = get_site_transient( QRMS_Guncelleme::ONBELLEK );
			qrms_assert_same( 1800000000 + HOUR_IN_SECONDS, $k['sonraki'], $ad . ': 1 saat geri çekilme' );
		}
	}
);

qrms_test(
	'php_yetersiz → teklif yok, neden önbellekte; plugins_api nedeni gösterir',
	function () {
		qrms_gn_hazirla();
		qrms_gn_cevap( array( 'status' => 'active', 'guncel' => true, 'neden' => 'php_yetersiz', 'requires_php' => '8.3', 'engellenen_surum' => '1.5.0' ) );
		$t = QRMS_Guncelleme::transient_ekle( qrms_gn_bos_transient() );
		qrms_assert_false( isset( $t->response['qr-menu-suite/qr-menu-suite.php'] ), 'teklif yok' );
		qrms_assert_true( isset( $t->no_update['qr-menu-suite/qr-menu-suite.php'] ), 'no_update kaydı (otomatik güncelleme bağlantısı için)' );
		$d = QRMS_Guncelleme::denetle();
		qrms_assert_same( 'php_yetersiz', $d['neden'], 'neden' );
		qrms_assert_same( '1.5.0', $d['engellenen_surum'], 'engellenen' );
		$api = QRMS_Guncelleme::plugins_api( false, 'plugin_information', (object) array( 'slug' => 'qr-menu-suite' ) );
		qrms_assert_contains( 'PHP 8.3', $api->sections['changelog'], 'neden metni' );
		qrms_assert_same( 1800000000 + 12 * HOUR_IN_SECONDS, get_site_transient( QRMS_Guncelleme::ONBELLEK )['sonraki'], '12 saat önbellek' );
	}
);

qrms_test(
	'lisans durumları (invalid/inactive/expired/domain_mismatch) ve lisanssız kurulum → teklif yok',
	function () {
		foreach ( array( 'invalid', 'inactive', 'expired', 'domain_mismatch' ) as $st ) {
			qrms_gn_hazirla();
			qrms_gn_cevap( array( 'status' => $st ), 'invalid' === $st ? 404 : 200 );
			$d = QRMS_Guncelleme::denetle();
			qrms_assert_same( 'lisans', $d['durum'], $st );
			qrms_assert_same( null, $d['teklif'], $st . ' teklif' );
		}
		qrms_gn_hazirla();
		update_option( 'qrms_last_status', 'expired' );
		qrms_gn_cevap( qrms_gn_teklif() );
		$t = QRMS_Guncelleme::transient_ekle( qrms_gn_bos_transient() );
		qrms_assert_false( isset( $t->response['qr-menu-suite/qr-menu-suite.php'] ), 'yerel lisans geçersiz: teklif yok' );
		qrms_assert_same( 0, count( $GLOBALS['qrms_test']['http_calls'] ), 'lisanssız: sunucuya istek yok' );
		$meta = QRMS_Guncelleme::satir_bilgisi( array(), 'qr-menu-suite/qr-menu-suite.php' );
		qrms_assert_same( array( 'Güncellemeler için lisans gerekli' ), $meta, 'tek satır bilgi' );
		qrms_assert_same( array(), QRMS_Guncelleme::satir_bilgisi( array(), 'baska/baska.php' ), 'başka eklentiye bilgi yok' );
		update_option( 'qrms_last_status', 'active' );
		qrms_assert_same( array(), QRMS_Guncelleme::satir_bilgisi( array(), 'qr-menu-suite/qr-menu-suite.php' ), 'lisanslıyken bilgi yok' );
	}
);

qrms_test(
	'önbellek: 12 saat içinde ikinci istek yok; süre dolunca / sürüm değişince yeniden sorar; hata sonrası 1 saat',
	function () {
		qrms_gn_hazirla();
		qrms_gn_cevap( qrms_gn_teklif() );
		QRMS_Guncelleme::denetle();
		QRMS_Guncelleme::$test_saat += 11 * HOUR_IN_SECONDS;
		QRMS_Guncelleme::denetle();
		qrms_assert_same( 1, count( $GLOBALS['qrms_test']['http_calls'] ), '11. saatte önbellekten' );
		QRMS_Guncelleme::$test_saat += 2 * HOUR_IN_SECONDS;
		QRMS_Guncelleme::denetle();
		qrms_assert_same( 2, count( $GLOBALS['qrms_test']['http_calls'] ), '13. saatte yeniden' );
		QRMS_Guncelleme::$test_surum = '1.4.0';
		QRMS_Guncelleme::denetle();
		qrms_assert_same( 3, count( $GLOBALS['qrms_test']['http_calls'] ), 'sürüm değişince yeniden' );

		qrms_gn_hazirla();
		qrms_mock_http_error();
		QRMS_Guncelleme::denetle();
		QRMS_Guncelleme::$test_saat += 59 * MINUTE_IN_SECONDS;
		QRMS_Guncelleme::denetle();
		qrms_assert_same( 1, count( $GLOBALS['qrms_test']['http_calls'] ), 'hata: 59. dakikada sormaz' );
		QRMS_Guncelleme::$test_saat += 2 * MINUTE_IN_SECONDS;
		QRMS_Guncelleme::denetle();
		qrms_assert_same( 2, count( $GLOBALS['qrms_test']['http_calls'] ), 'hata: 61. dakikada yeniden' );
	}
);

qrms_test(
	'plugins_api: yalnız bu slug; changelog esc_html + wpautop; alanlar kaçışlı',
	function () {
		qrms_gn_hazirla();
		qrms_gn_cevap( qrms_gn_teklif() );
		qrms_assert_same( 'onceki', QRMS_Guncelleme::plugins_api( 'onceki', 'plugin_information', (object) array( 'slug' => 'baska' ) ), 'başka slug dokunulmaz' );
		qrms_assert_same( false, QRMS_Guncelleme::plugins_api( false, 'query_plugins', (object) array( 'slug' => 'qr-menu-suite' ) ), 'başka eylem dokunulmaz' );
		$api = QRMS_Guncelleme::plugins_api( false, 'plugin_information', (object) array( 'slug' => 'qr-menu-suite' ) );
		$c   = $api->sections['changelog'];
		qrms_assert_false( false !== strpos( $c, '<script>' ), 'script kaçışlı' );
		qrms_assert_contains( '&lt;script&gt;', $c, 'kaçış' );
		qrms_assert_contains( '<p>', $c, 'wpautop' );
		qrms_assert_contains( '&amp;', $c, '& kaçışlı' );
		qrms_assert_same( 'QR Menu Suite', $api->name, 'ad' );
		qrms_assert_same( '1.4.0', $api->version, 'sürüm' );
		qrms_assert_same( '6.0', $api->requires, 'requires' );
		qrms_assert_same( '6.7', $api->tested, 'tested' );
		qrms_assert_same( '7.4', $api->requires_php, 'requires_php' );
	}
);

qrms_test(
	'pre_download: sha/boyut eşleşir → dosya; eşleşmez → WP_Error + geçici dosya silinir',
	function () {
		qrms_gn_hazirla();
		qrms_gn_cevap( qrms_gn_teklif( 'GERCEK-ZIP' ) );
		QRMS_Guncelleme::denetle();
		$paket = 'https://qrmenuofficial.com/v1/download?t=AAA.BBB';

		$GLOBALS['qrms_test']['download'] = 'GERCEK-ZIP';
		$dosya = QRMS_Guncelleme::on_indirme( false, $paket, null, array( 'plugin' => 'qr-menu-suite/qr-menu-suite.php' ) );
		qrms_assert_true( is_string( $dosya ) && 'GERCEK-ZIP' === file_get_contents( $dosya ), 'doğru paket kabul' );
		wp_delete_file( $dosya );

		$GLOBALS['qrms_test']['download'] = function () { return 'SAHTE-ZIP!'; };
		$once = glob( sys_get_temp_dir() . '/qrmsdl*' );
		$r    = QRMS_Guncelleme::on_indirme( false, $paket, null, array() );
		qrms_assert_true( is_wp_error( $r ), 'boyut farklı → hata' );
		qrms_assert_same( $once, glob( sys_get_temp_dir() . '/qrmsdl*' ), 'geçici dosya silindi' );

		$GLOBALS['qrms_test']['download'] = 'GERCEK-ZIq';
		$r = QRMS_Guncelleme::on_indirme( false, $paket, null, array() );
		qrms_assert_true( is_wp_error( $r ) && 'qrms_paket_dogrulanamadi' === $r->get_error_code(), 'aynı boyut, farklı SHA → hata' );

		$GLOBALS['qrms_test']['download'] = new WP_Error( 'http_404', 'Not Found' );
		qrms_assert_true( is_wp_error( QRMS_Guncelleme::on_indirme( false, $paket, null, array() ) ), '404 → hata' );
	}
);

qrms_test(
	'pre_download: başka eklentilerin indirmesine dokunmaz',
	function () {
		qrms_gn_hazirla();
		qrms_gn_cevap( qrms_gn_teklif() );
		QRMS_Guncelleme::denetle();
		qrms_assert_same( false, QRMS_Guncelleme::on_indirme( false, 'https://downloads.wordpress.org/plugin/akismet.zip', null, array( 'plugin' => 'akismet/akismet.php' ) ), 'wp.org paketi' );
		qrms_assert_same( false, QRMS_Guncelleme::on_indirme( false, 'https://qrmenuofficial.com/v1/download?t=AAA.BBB', null, array( 'plugin' => 'baska/baska.php' ) ), 'başka eklenti kancası' );
		qrms_assert_same( '/tmp/x.zip', QRMS_Guncelleme::on_indirme( '/tmp/x.zip', 'https://qrmenuofficial.com/v1/download?t=AAA.BBB', null, array() ), 'önceki filtre sonucu korunur' );
		qrms_assert_same( array(), $GLOBALS['qrms_test']['downloads'], 'hiç indirme yapılmadı' );
	}
);

qrms_test(
	'pre_download: belirteç süresi geçtiyse taze teklif alınır',
	function () {
		qrms_gn_hazirla();
		qrms_gn_cevap( qrms_gn_teklif( 'Z' ) );
		QRMS_Guncelleme::denetle();
		QRMS_Guncelleme::$test_saat += 3 * HOUR_IN_SECONDS;
		$b = qrms_gn_teklif( 'Z' );
		$b['package_url'] = 'https://qrmenuofficial.com/v1/download?t=YENI.TOK';
		qrms_gn_cevap( $b + array( 'expires_at' => QRMS_Guncelleme::$test_saat + 900 ) );
		$GLOBALS['qrms_test']['download'] = 'Z';
		$d = QRMS_Guncelleme::on_indirme( false, 'https://qrmenuofficial.com/v1/download?t=AAA.BBB', null, array() );
		qrms_assert_same( array( 'https://qrmenuofficial.com/v1/download?t=YENI.TOK' ), $GLOBALS['qrms_test']['downloads'], 'taze adres kullanıldı' );
		qrms_assert_true( is_string( $d ), 'kabul' );
		wp_delete_file( $d );
	}
);

qrms_test(
	'upgrader_process_complete: yalnız bu eklenti güncellenince önbellek temizlenir, lisans yeniden doğrulanır',
	function () {
		qrms_gn_hazirla();
		qrms_gn_cevap( qrms_gn_teklif() );
		QRMS_Guncelleme::denetle();
		QRMS_Guncelleme::guncelleme_bitti( null, array( 'type' => 'plugin', 'action' => 'update', 'plugins' => array( 'baska/baska.php' ) ) );
		qrms_assert_true( false !== get_site_transient( QRMS_Guncelleme::ONBELLEK ), 'başka eklenti: önbellek kalır' );
		qrms_assert_false( wp_next_scheduled( 'qrms_daily_license_sync' ), 'başka eklenti: zamanlama yok' );
		QRMS_Guncelleme::guncelleme_bitti( null, array( 'type' => 'plugin', 'action' => 'update', 'plugins' => array( 'qr-menu-suite/qr-menu-suite.php' ) ) );
		qrms_assert_false( get_site_transient( QRMS_Guncelleme::ONBELLEK ), 'önbellek temizlendi' );
		qrms_assert_true( (bool) wp_next_scheduled( 'qrms_daily_license_sync' ), 'lisans yeniden doğrulaması zamanlandı' );
	}
);

qrms_test(
	'kayıtlarda sır yok: önbellek api_key içermez; otomatik güncelleme filtresine dokunulmaz',
	function () {
		qrms_gn_hazirla();
		qrms_gn_cevap( qrms_gn_teklif() );
		QRMS_Guncelleme::denetle();
		qrms_assert_false( false !== strpos( serialize( get_site_transient( QRMS_Guncelleme::ONBELLEK ) ), 'GIZLI-ANAHTAR-123' ), 'önbellekte anahtar yok' );
		QRMS_Guncelleme::init();
		qrms_assert_true( empty( $GLOBALS['qrms_test']['actions']['auto_update_plugin'] ), 'auto_update_plugin kancası yok' );
		qrms_assert_false( empty( $GLOBALS['qrms_test']['actions']['upgrader_pre_download'] ), 'pre_download kayıtlı' );
		$kaynak = file_get_contents( QRMS_PLUGIN_DIR . 'includes/class-qrms-guncelleme.php' );
		qrms_assert_false( (bool) preg_match( '/error_log|trigger_error|var_dump|print_r/', $kaynak ), 'log çağrısı yok' );
		QRMS_Guncelleme::$test_saat  = null;
		QRMS_Guncelleme::$test_surum = null;
	}
);
