<?php
/**
 * QR Servis sipariş akışı (F5b) testleri.
 *
 * Yükleyen: tests/test-suite.php — doğrudan çalıştırmayın.
 *
 * İmza vektörü, sözleşmedeki PHP örneğiyle (`hash_hmac('sha256', $t.'.'.$raw, $site_key)`)
 * ve Node crypto (createHmac) ile BAĞIMSIZ hesaplanmıştır; sunucu da Node'dur.
 *
 * @package QR_Menu_Suite
 */

require_once QRMS_PLUGIN_DIR . 'modules/_qmo-ortak/class-qmo-firestore.php';
require_once QRMS_PLUGIN_DIR . 'modules/restoran-menu/includes/class-istasyon.php';
require_once QRMS_PLUGIN_DIR . 'modules/restoran-menu/includes/class-siparis-akisi.php';

echo "\nQR Servis sipariş akışı (F5b)\n";

/**
 * Akış testi ortamı: proje, şube, anahtarlar, akış açık.
 *
 * @param bool $aktif Akış açık mı.
 * @return void
 */
function qrms_sa_ortam( $aktif = true ) {
	$GLOBALS['qrms_test']['cron']      = array();
	$GLOBALS['qrms_test']['cron_args'] = array();
	$GLOBALS['qrms_test']['http_calls'] = array();
	$GLOBALS['qrms_test']['options']['qmo_firebase_sa']   = wp_json_encode( array( 'project_id' => 'proje-x' ) );
	$GLOBALS['qrms_test']['options']['qmo_branch_id']     = 'b1';
	$GLOBALS['qrms_test']['options']['qmo_qr_site_key']   = 'a1b2c3d4e5f60718293a4b5c6d7e8f90a1b2c3d4e5f60718293a4b5c6d7e8f90';
	$GLOBALS['qrms_test']['options']['qmo_menu_site_key'] = 'ffeeddccbbaa99887766554433221100ffeeddccbbaa99887766554433221100';
	if ( $aktif ) {
		$GLOBALS['qrms_test']['options']['qmo_siparis_akisi'] = 1;
	}
}

/**
 * Sabit yanıt kodlu HTTP taklidi.
 *
 * @param int         $kod  HTTP kodu.
 * @param array|null  $govde Gövde.
 * @return void
 */
function qrms_sa_http( $kod, $govde = array() ) {
	$GLOBALS['qrms_test']['http'] = array(
		'response' => array( 'code' => $kod ),
		'body'     => wp_json_encode( $govde ),
	);
}

qrms_test(
	'İmza: sözleşme örneği ve bağımsız (Node) HMAC ile aynı',
	function () {
		$key = 'a1b2c3d4e5f60718293a4b5c6d7e8f90a1b2c3d4e5f60718293a4b5c6d7e8f90';
		$raw = '{"branchId":"b1","masaNo":"5","wpOrderId":"10452","callId":"abc-123","items":[{"itemId":"201","adet":2,"not":"az pisirilmis"},{"itemId":"305","adet":1}]}';

		// Node: crypto.createHmac('sha256', key).update('1766000000.' + raw).digest('hex')
		$beklenen = '0d1dfb4350b31387338e6c4abe2a6bffc8f528f4ce741dd7aad72806c54ee412';
		qrms_assert_same( 't=1766000000,v1=' . $beklenen, RMA_Siparis_Akisi::imza_basligi( $raw, $key, 1766000000 ), 'Node vektörü' );

		// Sözleşmedeki PHP örneği, satır satır.
		$t   = 1766000000;
		$sig = hash_hmac( 'sha256', $t . '.' . $raw, $key );
		qrms_assert_same( "t=$t,v1=$sig", RMA_Siparis_Akisi::imza_basligi( $raw, $key, $t ), 'sözleşme PHP örneği' );

		qrms_assert_true( 1 === preg_match( '/^t=\d{10},v1=[0-9a-f]{64}$/', RMA_Siparis_Akisi::imza_basligi( $raw, $key ) ), 'biçim' );
	}
);

qrms_test(
	'İstek: gönderilen gövde ile imzalanan ham dizgi aynı, URL ve başlık doğru',
	function () {
		qrms_sa_ortam();
		qrms_sa_http( 200, array( 'ok' => true ) );
		$payload = array( 'branchId' => 'b1', 'not' => 'şiş köfte — az pişmiş', 'items' => array() );

		$r = RMA_Siparis_Akisi::istek( 'createQrOrder', $payload, RMA_Siparis_Akisi::anahtar( 'qr' ) );
		qrms_assert_same( 200, $r['kod'], 'kod' );

		$c = $GLOBALS['qrms_test']['http_calls'][0];
		qrms_assert_same( 'https://europe-west1-proje-x.cloudfunctions.net/createQrOrder', $c['url'], 'url' );
		qrms_assert_same( 15, $c['args']['timeout'], 'timeout 15' );

		preg_match( '/^t=(\d+),v1=([0-9a-f]{64})$/', $c['args']['headers']['X-QRS-Signature'], $m );
		$beklenen = hash_hmac( 'sha256', $m[1] . '.' . $c['args']['body'], RMA_Siparis_Akisi::anahtar( 'qr' ) );
		qrms_assert_same( $beklenen, $m[2], 'imza GÖNDERİLEN gövde üzerinden' );
	}
);

qrms_test(
	'Sınıflandırma: 5xx/ağ/429 tekrar, 4xx kalıcı; tekrar gecikmesi',
	function () {
		foreach ( array( 0, 429, 500, 502, 503 ) as $k ) {
			qrms_assert_same( 'tekrar', RMA_Siparis_Akisi::siniflandir( $k ), "kod $k" );
		}
		foreach ( array( 400, 401, 404, 405, 409, 422, -1 ) as $k ) {
			qrms_assert_same( 'kalici', RMA_Siparis_Akisi::siniflandir( $k ), "kod $k" );
		}
		qrms_assert_same( 'tamam', RMA_Siparis_Akisi::siniflandir( 200 ), '200' );
		qrms_assert_same( 65, RMA_Siparis_Akisi::tekrar_gecikmesi( 429, 1 ), '429 ≥ 1 dk' );
		qrms_assert_same( 60, RMA_Siparis_Akisi::tekrar_gecikmesi( 503, 1 ), '5xx 1. bekleme' );
		qrms_assert_same( 300, RMA_Siparis_Akisi::tekrar_gecikmesi( 0, 2 ), 'ağ 2. bekleme' );
	}
);

qrms_test(
	'Gövde: sözleşme biçimi, wpOrderId temizlenir, fiyat/ad/istasyon gönderilmez',
	function () {
		$g = RMA_Siparis_Akisi::siparis_govdesi(
			'b1',
			'5',
			'ab_cd-12',
			array(
				array( 'item_id' => 201, 'adet' => 2, 'not' => 'az pişmiş', 'urunAdi' => 'X', 'ekstralar' => array() ),
				array( 'item_id' => 305, 'adet' => 99, 'not' => '' ),
			)
		);
		qrms_assert_same( 'abcd-12', $g['wpOrderId'], 'alt çizgi atılır' );
		qrms_assert_same( 'ab_cd-12', $g['callId'], 'callId belge kimliği AYNEN' );
		qrms_assert_same( '201', $g['items'][0]['itemId'], 'itemId string' );
		qrms_assert_same( 50, $g['items'][1]['adet'], 'adet ≤ 50' );
		qrms_assert_false( isset( $g['items'][1]['not'] ), 'boş not yok' );
		qrms_assert_same( array( 'itemId', 'adet', 'not' ), array_keys( $g['items'][0] ), 'yalnız sözleşme alanları' );
		qrms_assert_same( array( 'branchId', 'masaNo', 'wpOrderId', 'callId', 'items' ), array_keys( $g ), 'üst alanlar' );

		qrms_assert_same( null, RMA_Siparis_Akisi::siparis_govdesi( 'b1', '5', 'x', array( array( 'item_id' => 0, 'adet' => 1 ) ) ), 'çözülmemiş kalem → null' );
		qrms_assert_same( null, RMA_Siparis_Akisi::siparis_govdesi( '', '5', 'x', array( array( 'item_id' => 1, 'adet' => 1 ) ) ), 'şube yok → null' );
		$uzun = RMA_Siparis_Akisi::siparis_govdesi( 'b1', '5', str_repeat( 'a', 90 ), array( array( 'item_id' => 1, 'adet' => 1, 'not' => str_repeat( 'ş', 200 ) ) ) );
		qrms_assert_same( 64, strlen( $uzun['wpOrderId'] ), 'wpOrderId ≤ 64' );
		qrms_assert_same( 140, mb_strlen( $uzun['items'][0]['not'] ), 'not ≤ 140' );
	}
);

qrms_test(
	'Bayrak kapalıyken: kanca yok, shutdown yok, HTTP yok',
	function () {
		qrms_sa_ortam( false );
		qrms_sa_http( 200 );
		RMA_Siparis_Akisi::init();
		RMA_Siparis_Akisi::siparis_bildir( 'doc-1', '5', array( array( 'item_id' => 1, 'adet' => 1 ) ) );
		RMA_Siparis_Akisi::siparis_gonder( 'doc1', array( 'x' => 1 ), 1 );
		RMA_Siparis_Akisi::menu_senkron_calistir( 1 );

		qrms_assert_same( array(), $GLOBALS['qrms_test']['http_calls'], 'HTTP çağrısı yok' );
		qrms_assert_false( isset( $GLOBALS['qrms_test']['actions']['shutdown'] ), 'shutdown kancası yok' );
		qrms_assert_false( isset( $GLOBALS['qrms_test']['actions']['save_post_rma_menu_item'] ), 'menü kancaları yok' );
		qrms_assert_same( array(), $GLOBALS['qrms_test']['cron'], 'cron yok' );
		qrms_assert_same( false, get_option( 'qmo_siparis_akisi_uyari', false ), 'uyarı yok' );
	}
);

qrms_test(
	'Sipariş: bayrak açıkken yalnız shutdown kuyruğa girer (müşteri beklemez)',
	function () {
		qrms_sa_ortam();
		qrms_sa_http( 200 );
		RMA_Siparis_Akisi::siparis_bildir( 'doc-1', '5', array( array( 'item_id' => 7, 'adet' => 1 ) ) );
		qrms_assert_same( 1, count( $GLOBALS['qrms_test']['actions']['shutdown'] ), 'shutdown kaydı' );
		qrms_assert_same( array(), $GLOBALS['qrms_test']['http_calls'], 'istek hemen atılmaz' );
	}
);

qrms_test(
	'Sipariş: 5xx → aynı wpOrderId ile planlanır; 3. denemeden sonra vazgeçilir',
	function () {
		qrms_sa_ortam();
		$p = RMA_Siparis_Akisi::siparis_govdesi( 'b1', '5', 'doc-1', array( array( 'item_id' => 7, 'adet' => 1 ) ) );

		qrms_sa_http( 503 );
		RMA_Siparis_Akisi::siparis_gonder( $p['wpOrderId'], $p, 1 );
		$a = $GLOBALS['qrms_test']['cron_args']['qmo_qr_siparis_tekrar'];
		qrms_assert_same( 1, count( $a ), '1. hata → 1 tekrar' );
		qrms_assert_same( array( 'doc-1', $p, 2 ), $a[0], 'aynı wpOrderId ve içerik, deneme 2' );

		RMA_Siparis_Akisi::siparis_gonder( $p['wpOrderId'], $p, 2 );
		qrms_assert_same( 3, $GLOBALS['qrms_test']['cron_args']['qmo_qr_siparis_tekrar'][1][2], 'deneme 3' );

		RMA_Siparis_Akisi::siparis_gonder( $p['wpOrderId'], $p, 3 );
		qrms_assert_same( 2, count( $GLOBALS['qrms_test']['cron_args']['qmo_qr_siparis_tekrar'] ), '3. denemeden sonra yeni plan yok' );
		qrms_assert_same( 3, count( $GLOBALS['qrms_test']['http_calls'] ), 'toplam 3 HTTP' );
		qrms_assert_true( isset( get_option( 'qmo_siparis_akisi_uyari' )['siparis-hata'] ), 'tükenince yönetici uyarısı' );
	}
);

qrms_test(
	'Sipariş: ağ hatası ve 429 ortak sayaçla tekrar edilir',
	function () {
		qrms_sa_ortam();
		$p = RMA_Siparis_Akisi::siparis_govdesi( 'b1', '5', 'doc-1', array( array( 'item_id' => 7, 'adet' => 1 ) ) );

		qrms_mock_http_error();
		RMA_Siparis_Akisi::siparis_gonder( 'doc1', $p, 1 );
		qrms_sa_http( 429 );
		RMA_Siparis_Akisi::siparis_gonder( 'doc1', $p, 2 );
		RMA_Siparis_Akisi::siparis_gonder( 'doc1', $p, 3 );
		qrms_assert_same( 2, count( $GLOBALS['qrms_test']['cron_args']['qmo_qr_siparis_tekrar'] ), 'ağ + 429 sayaca dahil, en çok 3 deneme' );
	}
);

qrms_test(
	'Sipariş: 4xx (400/401/404/409) denenmez; 422 itemIdler ile yönetici uyarısı',
	function () {
		qrms_sa_ortam();
		$p = RMA_Siparis_Akisi::siparis_govdesi( 'b1', '5', 'doc-1', array( array( 'item_id' => 7, 'adet' => 1 ) ) );

		foreach ( array( 400, 401, 404, 409 ) as $k ) {
			qrms_sa_http( $k, array( 'kod' => 'farkli-icerik' ) );
			RMA_Siparis_Akisi::siparis_gonder( 'doc1', $p, 1 );
		}
		qrms_assert_false( isset( $GLOBALS['qrms_test']['cron_args']['qmo_qr_siparis_tekrar'] ), '4xx yeniden denenmez' );

		qrms_sa_http( 422, array( 'kod' => 'yonlendirilemeyen-urun', 'itemIdler' => array( '7', '9' ) ) );
		RMA_Siparis_Akisi::siparis_gonder( 'doc1', $p, 1 );
		$u = get_option( 'qmo_siparis_akisi_uyari' );
		qrms_assert_true( isset( $u['siparis-422'] ), '422 uyarısı' );
		qrms_assert_contains( '7, 9', $u['siparis-422']['mesaj'], 'itemIdler mesajda' );
		qrms_assert_false( isset( $GLOBALS['qrms_test']['cron_args']['qmo_qr_siparis_tekrar'] ), '422 denenmez' );
	}
);

qrms_test(
	'Sipariş: siteKey yoksa istek atılmaz, uyarı verilir',
	function () {
		qrms_sa_ortam();
		unset( $GLOBALS['qrms_test']['options']['qmo_qr_site_key'] );
		qrms_sa_http( 200 );
		RMA_Siparis_Akisi::siparis_gonder( 'doc1', array( 'x' => 1 ), 1 );
		qrms_assert_same( array(), $GLOBALS['qrms_test']['http_calls'], 'HTTP yok' );
		qrms_assert_true( isset( get_option( 'qmo_siparis_akisi_uyari' )['siparis-anahtar'] ), 'uyarı' );
	}
);

qrms_test(
	'Anahtar maskesi yalnız son 4 karakteri gösterir',
	function () {
		qrms_assert_same( '', RMA_Siparis_Akisi::maske( '' ), 'boş' );
		$m = RMA_Siparis_Akisi::maske( 'a1b2c3d4e5f6' );
		qrms_assert_true( str_ends_with( $m, 'e5f6' ) && false === strpos( $m, 'a1b2' ), 'maske' );
	}
);

qrms_test(
	'Menü: istasyonlu+fiyatlı ürün gider; istasyonsuz/fiyatsız atlanır; kuruş int',
	function () {
		qrms_sa_ortam();
		$mk = function ( $id, $baslik, $fiyat, $durum = 'publish' ) {
			$GLOBALS['qrms_test']['posts'][]                  = (object) array(
				'ID' => $id, 'post_title' => $baslik, 'post_status' => $durum, 'menu_order' => 3,
				'post_modified_gmt' => '2026-12-18 10:00:00',
			);
			$GLOBALS['qrms_test']['post_meta'][ $id ]['rma_price'] = $fiyat;
		};
		$GLOBALS['qrms_test']['posts'] = array();
		$mk( 101, 'Izgara Köfte', '250', 'publish' );
		$mk( 102, 'Kola', '35.5', 'draft' );
		$mk( 103, 'İstasyonsuz', '10' );
		$mk( 104, 'Fiyatsız', 'ücretsiz' );

		$GLOBALS['qrms_test']['post_terms'][101]['rma_category'] = array( (object) array( 'term_id' => 1, 'name' => 'Ana Yemekler' ) );
		$GLOBALS['qrms_test']['post_terms'][102]['rma_category'] = array( (object) array( 'term_id' => 2, 'name' => 'İçecekler' ) );
		$GLOBALS['qrms_test']['post_terms'][104]['rma_category'] = array( (object) array( 'term_id' => 1, 'name' => 'Ana Yemekler' ) );
		$GLOBALS['qrms_test']['term_meta'][1]['rma_istasyon'] = 'mutfak';
		$GLOBALS['qrms_test']['term_meta'][2]['rma_istasyon'] = 'bar';

		$m = RMA_Siparis_Akisi::menu_kalemleri();
		qrms_assert_same( array( 103, 104 ), $m['atlanan'], 'istasyonsuz ve fiyatsız atlanır' );
		qrms_assert_same( 2, count( $m['items'] ), '2 ürün' );
		qrms_assert_same( 25000, $m['items'][0]['fiyatKurus'], '250 TL = 25000 kuruş (int)' );
		qrms_assert_same( 'mutfak', $m['items'][0]['istasyon'], 'kategori istasyonu' );
		qrms_assert_same( 'Ana Yemekler', $m['items'][0]['kategori'], 'kategori adı' );
		qrms_assert_true( true === $m['items'][0]['aktif'] && false === $m['items'][1]['aktif'], 'taslak = aktif:false' );
		qrms_assert_same( 3550, $m['items'][1]['fiyatKurus'], '35.5 TL' );
		qrms_assert_same( '2026-12-18T10:00:00Z', $m['items'][0]['wpUpdatedAt'], 'wpUpdatedAt ISO' );
	}
);

qrms_test(
	'syncMenu: 200 + atlanan → yönetici uyarısı; 5xx → tekrar planlanır, 4xx denenmez',
	function () {
		qrms_sa_ortam();
		$GLOBALS['qrms_test']['posts']   = array( (object) array( 'ID' => 101, 'post_title' => 'A', 'post_status' => 'publish', 'menu_order' => 0, 'post_modified_gmt' => '' ) );
		$GLOBALS['qrms_test']['post_meta'][101]['rma_price']     = '10';
		$GLOBALS['qrms_test']['post_terms'][101]['rma_category'] = array( (object) array( 'term_id' => 1, 'name' => 'K' ) );
		$GLOBALS['qrms_test']['term_meta'][1]['rma_istasyon']    = 'bar';

		qrms_sa_http( 200, array( 'ok' => true, 'atlanan' => array( array( 'sira' => 0, 'id' => '101', 'neden' => 'adsız' ) ) ) );
		RMA_Siparis_Akisi::menu_senkron_calistir( 1 );
		$c = $GLOBALS['qrms_test']['http_calls'][0];
		qrms_assert_same( 'https://europe-west1-proje-x.cloudfunctions.net/syncMenu', $c['url'], 'syncMenu url' );
		$govde = json_decode( $c['args']['body'], true );
		qrms_assert_same( 'b1', $govde['branchId'], 'branchId' );
		qrms_assert_same( 'bar', $govde['items'][0]['istasyon'], 'istasyon' );
		preg_match( '/^t=(\d+),v1=([0-9a-f]{64})$/', $c['args']['headers']['X-QRS-Signature'], $m );
		qrms_assert_same( hash_hmac( 'sha256', $m[1] . '.' . $c['args']['body'], RMA_Siparis_Akisi::anahtar( 'menu' ) ), $m[2], 'MENÜ anahtarıyla imzalı' );
		qrms_assert_true( isset( get_option( 'qmo_siparis_akisi_uyari' )['menu-atlanan'] ), 'atlanan uyarısı' );

		qrms_sa_http( 502 );
		RMA_Siparis_Akisi::menu_senkron_calistir( 1 );
		qrms_assert_same( array( array( 2 ) ), $GLOBALS['qrms_test']['cron_args']['qmo_menu_senkron'], '5xx → deneme 2' );
		RMA_Siparis_Akisi::menu_senkron_calistir( 3 );
		qrms_assert_same( 1, count( $GLOBALS['qrms_test']['cron_args']['qmo_menu_senkron'] ), '3. denemeden sonra plan yok' );

		$GLOBALS['qrms_test']['cron_args'] = array();
		qrms_sa_http( 401 );
		RMA_Siparis_Akisi::menu_senkron_calistir( 1 );
		qrms_assert_false( isset( $GLOBALS['qrms_test']['cron_args']['qmo_menu_senkron'] ), '401 denenmez' );
	}
);
