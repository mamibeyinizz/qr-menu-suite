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
require_once QRMS_PLUGIN_DIR . 'modules/restoran-menu/includes/class-tukendi.php';
require_once QRMS_PLUGIN_DIR . 'modules/restoran-menu/includes/class-porsiyon.php';
require_once QRMS_PLUGIN_DIR . 'modules/restoran-menu/includes/class-ekstra.php';
require_once QRMS_PLUGIN_DIR . 'modules/restoran-menu/includes/class-kampanya-db.php';
require_once QRMS_PLUGIN_DIR . 'modules/restoran-menu/includes/class-kampanya.php';
require_once QRMS_PLUGIN_DIR . 'modules/restoran-menu/includes/admin-kombin-meta.php';
require_once QRMS_PLUGIN_DIR . 'modules/qr-chatbot/rest-order.php';
require_once QRMS_PLUGIN_DIR . 'modules/qr-servis-paneli/includes/class-qrms-sp-veri.php';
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
	$GLOBALS['qrms_test']['options']['qmo_siparis_akisi'] = $aktif ? 1 : 0;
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
	'Gövde: sözleşme biçimi (porsiyonId/ekstraIdler/birimFiyatKurus), wpOrderId temizlenir',
	function () {
		$g = RMA_Siparis_Akisi::siparis_govdesi(
			'b1',
			'5',
			'ab_cd-12',
			array(
				array( 'item_id' => 201, 'adet' => 2, 'not' => 'az pişmiş', 'porsiyon_id' => 'Duble', 'ekstra_idler' => array( 'Ekstra peynir', 'Acı' ), 'birim_kurus' => 17500, 'urunAdi' => 'X' ),
				array( 'item_id' => 305, 'adet' => 99, 'not' => '', 'birim_kurus' => 3000 ),
			)
		);
		qrms_assert_same( 'abcd-12', $g['wpOrderId'], 'alt çizgi atılır' );
		qrms_assert_same( 'ab_cd-12', $g['callId'], 'callId belge kimliği AYNEN' );
		qrms_assert_same(
			array( 'itemId' => '201', 'porsiyonId' => 'Duble', 'ekstraIdler' => array( 'Ekstra peynir', 'Acı' ), 'adet' => 2, 'birimFiyatKurus' => 17500, 'not' => 'az pişmiş' ),
			$g['items'][0],
			'sözleşmedeki örnek kalem'
		);
		qrms_assert_same( array( 'itemId' => '305', 'adet' => 50, 'birimFiyatKurus' => 3000 ), $g['items'][1], 'isteğe bağlılar yok, adet ≤ 50' );
		qrms_assert_same( array( 'branchId', 'masaNo', 'wpOrderId', 'callId', 'items' ), array_keys( $g ), 'üst alanlar' );

		$ok = array( 'item_id' => 1, 'adet' => 1, 'birim_kurus' => 100 );
		qrms_assert_same( null, RMA_Siparis_Akisi::siparis_govdesi( 'b1', '5', 'x', array( array( 'item_id' => 0, 'adet' => 1, 'birim_kurus' => 1 ) ) ), 'çözülmemiş kalem → null' );
		qrms_assert_same( null, RMA_Siparis_Akisi::siparis_govdesi( 'b1', '5', 'x', array( array( 'item_id' => 1, 'adet' => 1 ) ) ), 'birimFiyatKurus zorunlu' );
		qrms_assert_same( null, RMA_Siparis_Akisi::siparis_govdesi( 'b1', '5', 'x', array( array( 'item_id' => 1, 'adet' => 1, 'birim_kurus' => 12.5 ) ) ), 'float kuruş reddedilir' );
		qrms_assert_same( null, RMA_Siparis_Akisi::siparis_govdesi( 'b1', '5', 'x', array( array( 'item_id' => 1, 'adet' => 1, 'birim_kurus' => -1 ) ) ), 'negatif reddedilir' );
		qrms_assert_same( null, RMA_Siparis_Akisi::siparis_govdesi( '', '5', 'x', array( $ok ) ), 'şube yok → null' );
		$uzun = RMA_Siparis_Akisi::siparis_govdesi( 'b1', '5', str_repeat( 'a', 90 ), array( $ok + array( 'not' => str_repeat( 'ş', 200 ) ) ) );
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
		RMA_Siparis_Akisi::siparis_bildir( 'doc-1', '5', array( array( 'item_id' => 1, 'adet' => 1, 'birim_kurus' => 1000 ) ) );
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
		$GLOBALS['qrms_test']['post_meta'][7]['rma_price'] = '10';
		RMA_Siparis_Akisi::siparis_bildir( 'doc-1', '5', array( array( 'item_id' => 7, 'adet' => 1, 'urunAdi' => 'Kola', 'not' => '', 'ekstralar' => array() ) ) );
		qrms_assert_same( 1, count( $GLOBALS['qrms_test']['actions']['shutdown'] ), 'shutdown kaydı' );
		qrms_assert_same( array(), $GLOBALS['qrms_test']['http_calls'], 'istek hemen atılmaz' );
	}
);

qrms_test(
	'Sipariş: 5xx → aynı wpOrderId ile planlanır; 3. denemeden sonra vazgeçilir',
	function () {
		qrms_sa_ortam();
		$p = RMA_Siparis_Akisi::siparis_govdesi( 'b1', '5', 'doc-1', array( array( 'item_id' => 7, 'adet' => 1, 'birim_kurus' => 1000 ) ) );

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
		$p = RMA_Siparis_Akisi::siparis_govdesi( 'b1', '5', 'doc-1', array( array( 'item_id' => 7, 'adet' => 1, 'birim_kurus' => 1000 ) ) );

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
		$p = RMA_Siparis_Akisi::siparis_govdesi( 'b1', '5', 'doc-1', array( array( 'item_id' => 7, 'adet' => 1, 'birim_kurus' => 1000 ) ) );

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
		qrms_assert_true( 'e5f6' === substr( $m, -4 ) && false === strpos( $m, 'a1b2' ), 'maske' );
	}
);

qrms_test(
	'Menü: fiyatlı ürün gider; istasyonsuz ve "garson taşır" ürün mutfağa düşer; fiyatsız atlanır; kuruş int',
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
		$mk( 105, 'Garson taşır', '5' );
		$GLOBALS['qrms_test']['post_meta'][105]['_rma_istasyon'] = 'yok';

		$GLOBALS['qrms_test']['post_terms'][101]['rma_category'] = array( (object) array( 'term_id' => 1, 'name' => 'Ana Yemekler' ) );
		$GLOBALS['qrms_test']['post_terms'][102]['rma_category'] = array( (object) array( 'term_id' => 2, 'name' => 'İçecekler' ) );
		$GLOBALS['qrms_test']['post_terms'][104]['rma_category'] = array( (object) array( 'term_id' => 1, 'name' => 'Ana Yemekler' ) );
		$GLOBALS['qrms_test']['term_meta'][1]['rma_istasyon'] = 'mutfak';
		$GLOBALS['qrms_test']['term_meta'][2]['rma_istasyon'] = 'bar';

		$m = RMA_Siparis_Akisi::menu_kalemleri();
		qrms_assert_same( array( 104 => 'fiyat sayı değil' ), $m['atlanan'], 'yalnız fiyatsız atlanır' );
		qrms_assert_same( array( 'mutfak', 'bar', 'mutfak', 'mutfak' ), array_column( $m['items'], 'istasyon' ), 'istasyonsuz / garson taşır → mutfak (sipariş 422 ile düşmesin)' );
		qrms_assert_false( $m['items'][0]['wpTukendi'], 'wpTukendi alanı var, varsayılan false' );
		qrms_assert_false( isset( $m['items'][0]['porsiyonlar'] ) || isset( $m['items'][0]['ekstralar'] ) || isset( $m['items'][0]['ekstraMaks'] ), 'porsiyon/ekstra yoksa alan yok' );
		qrms_assert_same( 4, count( $m['items'] ), '4 ürün' );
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


/**
 * Menü ürünü kurar (yayında, mutfak istasyonlu).
 *
 * @param int    $id    Ürün.
 * @param string $fiyat rma_price.
 * @param array  $meta  Ek meta.
 * @return void
 */
function qrms_sa_urun( $id, $fiyat, array $meta = array() ) {
	$GLOBALS['qrms_test']['posts'][]                      = (object) array(
		'ID' => $id, 'post_title' => 'Ürün ' . $id, 'post_status' => 'publish', 'menu_order' => 0, 'post_modified_gmt' => '',
	);
	$GLOBALS['qrms_test']['post_meta'][ $id ]             = array( 'rma_price' => $fiyat ) + $meta;
	$GLOBALS['qrms_test']['post_terms'][ $id ]['rma_category'] = array( (object) array( 'term_id' => 1, 'name' => 'K' ) );
	$GLOBALS['qrms_test']['term_meta'][1]['rma_istasyon'] = 'mutfak';
}

/**
 * Kampanya belleğini doldurur (null = kampanya yok).
 *
 * @param int|null $yuzde İndirim yüzdesi.
 * @return void
 */
function qrms_sa_kampanya( $yuzde ) {
	$k    = null === $yuzde ? array() : array(
		'id' => 9, 'status' => 'active', 'scope_type' => 'all', 'calc_type' => 'percent',
		'direction' => 'decrease', 'amount' => $yuzde, 'rounding' => 'none',
	);
	$ref  = new ReflectionClass( 'RMA_Kampanya' );
	$prop = $ref->getProperty( 'memo' );
	$prop->setAccessible( true );
	$prop->setValue( null, array( 'ham' => $k, 'aktif' => $k ? $k : null ) );
}

qrms_test(
	'Kuruş dönüşümü: float tuzakları yuvarlanır, (int) kesmesi yok',
	function () {
		qrms_assert_same( 1150, RMA_Siparis_Akisi::kurus( 11.5 ), '11.5' );
		qrms_assert_same( 115, RMA_Siparis_Akisi::kurus( 1.15 ), '1.15*100 = 114.999… → 115' );
		qrms_assert_same( 7, RMA_Siparis_Akisi::kurus( 0.07 ), '0.07' );
		qrms_assert_same( 1999, RMA_Siparis_Akisi::kurus( 19.99 ), '19.99' );
		qrms_assert_same( 2000, RMA_Siparis_Akisi::kurus( 19.99 + 0.01 ), 'taban+fark' );
		qrms_assert_same( 30, RMA_Siparis_Akisi::kurus( 0.1 + 0.2 ), '0.1+0.2' );
		qrms_assert_same( 1235, RMA_Siparis_Akisi::kurus( 12.345 ), 'yarım kuruş yukarı' );
		qrms_assert_same( 0, RMA_Siparis_Akisi::kurus( 0 ), 'sıfır' );
		qrms_assert_true( is_int( RMA_Siparis_Akisi::kurus( '35.5' ) ), 'int tipi' );
	}
);

qrms_test(
	'Porsiyon: fark → MUTLAK fiyat (taban + fark), Standart satırı, kampanya tabanı bozmaz',
	function () {
		qrms_sa_ortam();
		$GLOBALS['qrms_test']['posts'] = array();
		qrms_sa_urun( 201, '100', array( RMA_Porsiyon::META => array( array( 'ad' => 'Duble', 'fark' => 60 ), array( 'ad' => 'Küçük', 'fark' => -20 ) ) ) );

		$p = RMA_Siparis_Akisi::porsiyon_satirlari( 201, RMA_Siparis_Akisi::taban_tl( 201 ) );
		qrms_assert_same(
			array(
				array( 'id' => 'Standart', 'ad' => 'Standart', 'fiyatKurus' => 10000 ),
				array( 'id' => 'Duble', 'ad' => 'Duble', 'fiyatKurus' => 16000 ),
				array( 'id' => 'Küçük', 'ad' => 'Küçük', 'fiyatKurus' => 8000 ),
			),
			$p,
			'mutlak fiyat; negatif fark mümkün'
		);

		// Aktif kampanya liste tabanını değiştirmez.
		qrms_sa_kampanya( 50 );
		qrms_assert_same( 10000, RMA_Siparis_Akisi::fiyat_kurus( 201 ), 'fiyatKurus = liste tabanı' );
		qrms_sa_kampanya( null );

		// Negatif sonuç → atla + uyarı nedeni.
		qrms_sa_urun( 202, '10', array( RMA_Porsiyon::META => array( array( 'ad' => 'Mini', 'fark' => -15 ) ) ) );
		$neg = RMA_Siparis_Akisi::porsiyon_satirlari( 202, 10.0 );
		qrms_assert_true( is_string( $neg ) && false !== strpos( $neg, 'negatif' ), 'taban+fark < 0 → hata nedeni' );
		$m = RMA_Siparis_Akisi::menu_kalemleri();
		qrms_assert_true( isset( $m['atlanan'][202] ), 'ürün gönderilmez' );
		qrms_assert_same( array( 201 ), array_column( $m['items'], 'id' ), 'yalnız geçerli ürün gider' );
		qrms_assert_same( 3, count( $m['items'][0]['porsiyonlar'] ), 'porsiyonlar gövdede' );

		// Kuruş yuvarlama: 19.99 + 0.01 = 20.00; 19.99 + 0.07.
		qrms_sa_urun( 205, '19.99', array( RMA_Porsiyon::META => array( array( 'ad' => 'A', 'fark' => 0.01 ), array( 'ad' => 'B', 'fark' => 0.07 ), array( 'ad' => 'C', 'fark' => -19.99 ) ) ) );
		$r = RMA_Siparis_Akisi::porsiyon_satirlari( 205, RMA_Siparis_Akisi::taban_tl( 205 ) );
		qrms_assert_same( array( 1999, 2000, 2006, 0 ), array_column( $r, 'fiyatKurus' ), 'Standart, +0.01, +0.07, sonuç tam 0 (negatif değil)' );

		// Fark satırı sıfırsa Standart eklenmez.
		qrms_sa_urun( 203, '50', array( RMA_Porsiyon::META => array( array( 'ad' => 'Normal', 'fark' => 0 ), array( 'ad' => 'Büyük', 'fark' => 10 ) ) ) );
		$r = RMA_Siparis_Akisi::porsiyon_satirlari( 203, 50.0 );
		qrms_assert_same( array( 'Normal', 'Büyük' ), array_column( $r, 'id' ), 'sıfır satır varsa Standart yok' );
	}
);

qrms_test(
	'Ekstra: listelerin birleşimi; aynı ad+aynı fiyat tekilleşir; farklı fiyat → ürün atlanır; ekstraMaks',
	function () {
		qrms_sa_ortam();
		$GLOBALS['qrms_test']['posts'] = array();
		$GLOBALS['qrms_test']['options']['rma_ekstra_listeleri'] = array(
			array( 'id' => 'a', 'ad' => 'Sos', 'urunler' => array( array( 'ad' => 'Ekstra peynir', 'fiyat' => 25 ), array( 'ad' => 'Acı', 'fiyat' => 0 ) ) ),
			array( 'id' => 'b', 'ad' => 'Ek', 'urunler' => array( array( 'ad' => 'ekstra PEYNİR', 'fiyat' => 25 ), array( 'ad' => 'Turşu', 'fiyat' => 5.5 ) ) ),
			array( 'id' => 'c', 'ad' => 'Çakışan', 'urunler' => array( array( 'ad' => 'Acı', 'fiyat' => 3 ) ) ),
		);
		qrms_sa_urun( 301, '10', array( RMA_Ekstra::META_LISTE => array( 'a', 'b' ), RMA_Ekstra::META_MANUEL => array( array( 'ad' => 'Limon', 'fiyat' => 1 ) ) ) );
		qrms_sa_urun( 302, '10', array( RMA_Ekstra::META_LISTE => array( 'a', 'c' ) ) );

		$e = RMA_Siparis_Akisi::ekstra_satirlari( 301 );
		qrms_assert_same( array( 'Ekstra peynir', 'Acı', 'Turşu', 'Limon' ), array_column( $e, 'id' ), 'birleşim; "ekstra PEYNİR" ilkine tekilleşir' );
		qrms_assert_same( array( 2500, 0, 550, 100 ), array_column( $e, 'fiyatKurus' ), 'kuruş' );

		$c = RMA_Siparis_Akisi::ekstra_satirlari( 302 );
		qrms_assert_true( is_string( $c ) && false !== strpos( $c, 'Acı' ), 'aynı ad farklı fiyat → hata nedeni' );

		$m = RMA_Siparis_Akisi::menu_kalemleri();
		qrms_assert_same( array( 301 ), array_column( $m['items'], 'id' ), 'çakışan ürün gönderilmez' );
		qrms_assert_true( isset( $m['atlanan'][302] ), 'uyarı listesinde' );
		qrms_assert_same( RMA_Ekstra::AZAMI_SECIM, $m['items'][0]['ekstraMaks'], 'ekstraMaks = AZAMI_SECIM' );
		qrms_assert_same( 4, count( $m['items'][0]['ekstralar'] ), 'ekstralar gövdede' );

		qrms_assert_same( null, RMA_Siparis_Akisi::ekstra_satirlari( 999 ), 'ekstrası olmayan ürün → alan yok' );
	}
);

qrms_test(
	'wpTukendi yalnız WP meta\'sı; uygulama tükendisi sync\'e sızmaz',
	function () {
		qrms_sa_ortam();
		$GLOBALS['qrms_test']['posts'] = array();
		qrms_sa_urun( 401, '10', array( '_rma_tukendi' => '1' ) );
		qrms_sa_urun( 402, '10' );
		$m = RMA_Siparis_Akisi::menu_kalemleri();
		qrms_assert_true( true === $m['items'][0]['wpTukendi'] && false === $m['items'][1]['wpTukendi'], 'wpTukendi' );
	}
);

qrms_test(
	'Ayrıştırıcı: "Ad (Porsiyon)" + ekstra adları → porsiyonId / ekstraIdler',
	function () {
		qrms_sa_ortam();
		$GLOBALS['qrms_test']['posts'] = array();
		qrms_sa_urun( 501, '100', array( RMA_Porsiyon::META => array( array( 'ad' => 'Duble', 'fark' => 60 ) ) ) );
		qrms_sa_urun( 502, '40' );

		$a = RMA_Siparis_Akisi::kalem_ayristir( 'Ürün 501 (duble)', 501, array( 'Ekstra peynir', 'ekstra PEYNİR', ' Acı ', '' ) );
		qrms_assert_same( 'Duble', $a['porsiyonId'], 'harf duyarsız eşleşir, katalog yazımı döner' );
		qrms_assert_same( array( 'Ekstra peynir', 'Acı' ), $a['ekstraIdler'], 'tekrarsız, trim' );

		$s = RMA_Siparis_Akisi::kalem_ayristir( 'Ürün 501 (Standart)', 501 );
		qrms_assert_same( 'Standart', $s['porsiyonId'], 'Standart satırı' );

		$d = RMA_Siparis_Akisi::kalem_ayristir( 'Ürün 501', 501 );
		qrms_assert_same( 'Standart', $d['porsiyonId'], 'porsiyonlu üründe etiket yoksa fark-0 satırı (birim fiyatla tutarlı)' );

		$u = RMA_Siparis_Akisi::kalem_ayristir( 'Ürün 501 (Uydurma)', 501 );
		qrms_assert_same( 'Standart', $u['porsiyonId'], 'bilinmeyen parantez porsiyon sayılmaz' );

		$y = RMA_Siparis_Akisi::kalem_ayristir( 'Köfte (Special) (Duble)', 501 );
		qrms_assert_same( 'Duble', $y['porsiyonId'], 'yalnız SONDAKİ parantez' );

		$n = RMA_Siparis_Akisi::kalem_ayristir( 'Ürün 502 (Acılı)', 502 );
		qrms_assert_same( null, $n['porsiyonId'], 'porsiyonsuz üründe porsiyonId yok' );

		// Türkçe yerel ayar (sunucu normKey = toLocaleLowerCase('tr')): İ→i, I→ı.
		$tr = RMA_Siparis_Akisi::kalem_ayristir( 'Ürün 502', 502, array( 'Iğdır', 'IĞDIR', 'İzmir', 'izmir', 'ISPARTA', 'isparta' ) );
		qrms_assert_same( array( 'Iğdır', 'İzmir', 'ISPARTA', 'isparta' ), $tr['ekstraIdler'], 'Iğdır=IĞDIR, İzmir=izmir ama ISPARTA≠isparta (ı≠i)' );

		$cok = RMA_Siparis_Akisi::kalem_ayristir( 'Ürün 502', 502, array_map( 'strval', range( 1, 15 ) ) );
		qrms_assert_same( 10, count( $cok['ekstraIdler'] ), 'ekstraIdler ≤ 10' );
	}
);

qrms_test(
	'kalemleri_hazirla: birimFiyatKurus = qmo_siparis_kalem_unit_price × 100 (porsiyon + ekstra + kampanya)',
	function () {
		qrms_sa_ortam();
		$GLOBALS['qrms_test']['posts'] = array();
		$GLOBALS['qrms_test']['options']['rma_ekstra_listeleri'] = array();
		qrms_sa_urun( 601, '100', array(
			RMA_Porsiyon::META      => array( array( 'ad' => 'Duble', 'fark' => 59.99 ) ),
			RMA_Ekstra::META_MANUEL => array( array( 'ad' => 'Peynir', 'fiyat' => 15 ), array( 'ad' => 'Sos', 'fiyat' => 0.1 ) ),
		) );

		$k = RMA_Siparis_Akisi::kalemleri_hazirla( array(
			array( 'item_id' => 601, 'urunAdi' => 'Ürün 601 (Duble)', 'adet' => 2, 'not' => 'az pişmiş', 'ekstralar' => array( 'Peynir', 'Sos' ) ),
		) );
		// 100 + 59.99 + 15 + 0.1 = 175.09 TL
		qrms_assert_same( 17509, $k[0]['birim_kurus'], 'birim fiyat × 100, tam sayı' );
		qrms_assert_same( 'Duble', $k[0]['porsiyon_id'], 'porsiyon' );
		qrms_assert_same( array( 'Peynir', 'Sos' ), $k[0]['ekstra_idler'], 'ekstralar' );

		// Kampanya: birim fiyat kampanyalı (WP'nin gerçek hesabı), liste tabanı değil.
		qrms_sa_kampanya( 10 );
		$kamp = RMA_Siparis_Akisi::kalemleri_hazirla( array( array( 'item_id' => 601, 'urunAdi' => 'Ürün 601', 'adet' => 1, 'not' => '', 'ekstralar' => array() ) ) );
		qrms_sa_kampanya( null );
		qrms_assert_same( 9000, $kamp[0]['birim_kurus'], 'kampanyalı birim fiyat (%10 → 90 TL)' );

		// Fiyat çözülemezse çağrı yapılmaz (null).
		qrms_assert_same( null, RMA_Siparis_Akisi::kalemleri_hazirla( array( array( 'item_id' => 777, 'urunAdi' => 'Yok', 'adet' => 1 ) ) ), 'fiyat yok → null' );
	}
);

qrms_test(
	'Menü tetikleyicileri: tükendi/porsiyon/ekstra/fiyat meta\'sı değişince senkron planlanır; ilgisiz meta planlamaz',
	function () {
		qrms_sa_ortam();
		$GLOBALS['qrms_test']['posts'] = array();
		qrms_sa_urun( 701, '10' );
		$GLOBALS['qrms_test']['post_types'][701] = 'rma_menu_item';

		$ref = new ReflectionProperty( 'RMA_Siparis_Akisi', 'menu_planlandi' );
		$ref->setAccessible( true );

		$ref->setValue( null, false );
		RMA_Siparis_Akisi::meta_degisti( 1, 701, '_foo', 'x' );
		qrms_assert_false( isset( $GLOBALS['qrms_test']['cron']['qmo_menu_senkron'] ), 'ilgisiz meta planlamaz' );

		foreach ( array( '_rma_tukendi', '_rma_porsiyonlar', '_rma_ekstra_manuel', '_rma_ekstra_listeler', 'rma_price' ) as $anahtar ) {
			$ref->setValue( null, false );
			$GLOBALS['qrms_test']['cron'] = array();
			RMA_Siparis_Akisi::meta_degisti( 1, 701, $anahtar, 'x' );
			qrms_assert_true( isset( $GLOBALS['qrms_test']['cron']['qmo_menu_senkron'] ), "$anahtar → planlandı" );
		}

		// Debounce: aynı istekte ikinci tetik ikinci olay üretmez.
		$ref->setValue( null, false );
		$GLOBALS['qrms_test']['cron_args'] = array();
		$GLOBALS['qrms_test']['cron']      = array();
		RMA_Siparis_Akisi::meta_degisti( 1, 701, '_rma_tukendi', '1' );
		RMA_Siparis_Akisi::meta_degisti( 1, 701, '_rma_porsiyonlar', array() );
		qrms_assert_same( 1, count( $GLOBALS['qrms_test']['cron_args']['qmo_menu_senkron'] ), 'istek başına tek plan' );

		// Kapalıyken planlanmaz.
		qrms_sa_ortam( false );
		$ref->setValue( null, false );
		RMA_Siparis_Akisi::meta_degisti( 1, 701, '_rma_tukendi', '1' );
		qrms_assert_false( isset( $GLOBALS['qrms_test']['cron']['qmo_menu_senkron'] ), 'bayrak kapalı → plan yok' );
	}
);

qrms_test(
	'menuStatus imzası: "<t>.menuStatus:<branchId>" — Node ile bağımsız vektör',
	function () {
		$key = 'ffeeddccbbaa99887766554433221100ffeeddccbbaa99887766554433221100';
		// Node: createHmac('sha256', key).update('1766000000.menuStatus:b1').digest('hex')
		qrms_assert_same(
			't=1766000000,v1=bb667b3046f455bc0c16bfbe90f5b51093718fb32041545e3ac452ee8819d5d1',
			RMA_Siparis_Akisi::status_imza_basligi( 'b1', $key, 1766000000 ),
			'ASCII şube'
		);
		qrms_assert_same(
			't=1766000000,v1=f00dd2da16ea54be4eb45f35970491060da58b96bf3cddf9da4d686edc7f8ce9',
			RMA_Siparis_Akisi::status_imza_basligi( 'sube-ç/1', $key, 1766000000 ),
			'ham (kodlanmamış) branchId imzalanır'
		);
		// Sözleşmedeki PHP örneği.
		$t = 1766000000;
		qrms_assert_same( "t=$t,v1=" . hash_hmac( 'sha256', $t . '.menuStatus:' . 'b1', $key ), RMA_Siparis_Akisi::status_imza_basligi( 'b1', $key, $t ), 'sözleşme örneği' );
	}
);

/**
 * menuStatus cevabı kuran HTTP taklidi; çağrı sayacı döner.
 *
 * @param array $cevap Gövde.
 * @param int   $kod   HTTP kodu.
 * @return void
 */
function qrms_sa_status_http( $kod, array $cevap = array() ) {
	$GLOBALS['qrms_test']['http_calls'] = array();
	$GLOBALS['qrms_test']['http']       = array( 'response' => array( 'code' => $kod ), 'body' => wp_json_encode( $cevap ) );
}

qrms_test(
	'menuStatus: GET + imza başlığı + 5 sn; 60 sn transient; surum aynıysa yeniden işlenmez',
	function () {
		qrms_sa_ortam();
		RMA_Siparis_Akisi::status_bellegini_sifirla();
		qrms_sa_status_http( 200, array( 'ok' => true, 'branchId' => 'b1', 'tukendiItemIds' => array( '201', '305' ), 'surum' => 42 ) );

		$k = RMA_Siparis_Akisi::tukendi_kumesi();
		qrms_assert_same( array( 201, 305 ), array_keys( $k ), 'küme' );
		$c = $GLOBALS['qrms_test']['http_calls'][0];
		qrms_assert_same( 'https://europe-west1-proje-x.cloudfunctions.net/menuStatus?branchId=b1', $c['url'], 'url' );
		qrms_assert_same( 5, $c['args']['timeout'], 'timeout 5' );
		preg_match( '/^t=(\d+),v1=([0-9a-f]{64})$/', $c['args']['headers']['X-QRS-Signature'], $m );
		qrms_assert_same( hash_hmac( 'sha256', $m[1] . '.menuStatus:b1', RMA_Siparis_Akisi::anahtar( 'menu' ) ), $m[2], 'MENÜ anahtarı ile imza' );

		// Aynı istek: bellek. Yeni istek + transient: HTTP yok.
		RMA_Siparis_Akisi::tukendi_kumesi();
		RMA_Siparis_Akisi::status_bellegini_sifirla();
		RMA_Siparis_Akisi::tukendi_kumesi();
		qrms_assert_same( 1, count( $GLOBALS['qrms_test']['http_calls'] ), '60 sn içinde ikinci HTTP yok' );

		// Transient bitti, surum AYNI → liste yeniden işlenmez (işlenmiş küme sentinel ile kanıtlanır).
		$opt        = get_option( 'qmo_menu_status_son' );
		$opt['set'] = array( 999 => true );
		update_option( 'qmo_menu_status_son', $opt, false );
		delete_transient( 'qrs_menu_status_b1' );
		RMA_Siparis_Akisi::status_bellegini_sifirla();
		$k2 = RMA_Siparis_Akisi::tukendi_kumesi();
		qrms_assert_same( 2, count( $GLOBALS['qrms_test']['http_calls'] ), 'transient bitince tek yeni HTTP' );
		qrms_assert_same( array( 999 ), array_keys( $k2 ), 'surum aynı → önceki işlenmiş küme (yeniden işlenmedi)' );

		// Surum değişti → yeniden işlenir.
		qrms_sa_status_http( 200, array( 'ok' => true, 'tukendiItemIds' => array( '305' ), 'surum' => 43 ) );
		delete_transient( 'qrs_menu_status_b1' );
		RMA_Siparis_Akisi::status_bellegini_sifirla();
		qrms_assert_same( array( 305 ), array_keys( RMA_Siparis_Akisi::tukendi_kumesi() ), 'yeni surum → yeni küme' );
		qrms_assert_same( 43, get_option( 'qmo_menu_status_son' )['surum'], 'surum saklandı' );
	}
);

qrms_test(
	'menuStatus FAIL-OPEN: 503/429/ağ hatası → yalnız WP meta\'sı; hata sonrası 30 sn tekrar vurulmaz',
	function () {
		foreach ( array( 503, 429, 401, 404 ) as $kod ) {
			qrms_sa_ortam();
			RMA_Siparis_Akisi::status_bellegini_sifirla();
			$GLOBALS['qrms_test']['transients'] = array();
			qrms_sa_status_http( $kod );
			qrms_assert_same( array(), RMA_Siparis_Akisi::tukendi_kumesi(), "HTTP $kod → boş küme" );
		}

		qrms_sa_ortam();
		RMA_Siparis_Akisi::status_bellegini_sifirla();
		$GLOBALS['qrms_test']['transients'] = array();
		qrms_mock_http_error();
		$GLOBALS['qrms_test']['http_calls'] = array();
		qrms_assert_same( array(), RMA_Siparis_Akisi::tukendi_kumesi(), 'ağ hatası → boş' );
		RMA_Siparis_Akisi::status_bellegini_sifirla();
		RMA_Siparis_Akisi::tukendi_kumesi();
		qrms_assert_same( 1, count( $GLOBALS['qrms_test']['http_calls'] ), 'hata sonrası kısa sürede yeniden HTTP yok' );

		// Etkin tükendi: WP meta'sı hâlâ çalışır, uygulama listesi yokken sızıntı yok.
		$GLOBALS['qrms_test']['post_meta'][801]['_rma_tukendi'] = '1';
		$GLOBALS['qrms_test']['post_meta'][802]['_rma_tukendi'] = '0';
		qrms_assert_true( RMA_Tukendi::urun_tukendi_etkin( 801 ), 'WP tükendi → etkin' );
		qrms_assert_false( RMA_Tukendi::urun_tukendi_etkin( 802 ), 'hata anında diğer ürünler satılır' );
	}
);

qrms_test(
	'Etkin tükendi = WP meta\'sı VEYA menuStatus; rozet ve sunucu sipariş engeli ikisini de kullanır; bayrak kapalıysa yalnız WP',
	function () {
		qrms_sa_ortam();
		RMA_Siparis_Akisi::status_bellegini_sifirla();
		$GLOBALS['qrms_test']['post_types'][901] = 'rma_menu_item';
		$GLOBALS['qrms_test']['post_types'][902] = 'rma_menu_item';
		$GLOBALS['qrms_test']['post_meta'][902]['_rma_tukendi'] = '1';
		qrms_sa_status_http( 200, array( 'ok' => true, 'tukendiItemIds' => array( '901' ), 'surum' => 5 ) );

		qrms_assert_true( RMA_Tukendi::urun_tukendi_etkin( 901 ), 'yalnız uygulamada tükendi → etkin' );
		qrms_assert_false( RMA_Tukendi::urun_tukendi( 901 ), 'WP meta\'sı DEĞİŞMEDİ (wpTukendi bunu kullanır)' );
		qrms_assert_true( RMA_Tukendi::urun_tukendi_etkin( 902 ), 'yalnız WP\'de tükendi → etkin' );
		qrms_assert_contains( 'rma-tukendi-rozet', RMA_Tukendi::rozet_html( 901 ), 'menüde "Tükendi" rozeti' );

		$engel = RMA_Tukendi::siparis_engeli_detay( array( array( 'item_id' => 901, 'urunAdi' => 'X' ) ) );
		qrms_assert_same( 901, $engel['item_id'], 'SUNUCU doğrulaması uygulama tükendisini keser' );

		// Bayrak kapalı: menuStatus hiç çağrılmaz, davranış bugünkü.
		qrms_sa_ortam( false );
		RMA_Siparis_Akisi::status_bellegini_sifirla();
		$GLOBALS['qrms_test']['http_calls'] = array();
		qrms_assert_false( RMA_Tukendi::urun_tukendi_etkin( 901 ), 'bayrak kapalı → uygulama listesi yok sayılır' );
		qrms_assert_same( array(), $GLOBALS['qrms_test']['http_calls'], 'HTTP yok' );
	}
);

qrms_test(
	'Panel: akış açıkken siparis tipi salt görüntü (sunucu reddi + JS + not); kapalıyken bugünkü; garson/hesap etkilenmez',
	function () {
		qrms_sa_ortam();
		update_option(
			'qmo_firebase_sa',
			wp_json_encode( array( 'project_id' => 'test-proj', 'client_email' => 'sa@test.iam.gserviceaccount.com', 'private_key' => 'test-key' ) )
		);
		set_transient( 'qmo_gcp_token_' . substr( md5( QMO_Firestore::SCOPE_DATASTORE ), 0, 12 ), 'test-token', 3500 );

		$belge   = array( 'durum' => 'bekliyor', 'tip' => 'siparis', 'branchId' => QMO_Firestore::branch_id() ); // Belge bu sitenin şubesine ait (call_oku şube kontrolü).
		$yazilan = array();
		$GLOBALS['qrms_test']['http'] = function ( $url, $args = array() ) use ( &$belge, &$yazilan ) {
			if ( false === strpos( $url, '/documents/calls/S1' ) ) {
				return array( 'response' => array( 'code' => 404 ), 'body' => '' );
			}
			if ( isset( $args['method'] ) && 'PATCH' === $args['method'] ) {
				$yazilan = array( 'url' => $url );
			}
			$alanlar = array();
			foreach ( $belge as $k => $v ) {
				$alanlar[ $k ] = array( 'stringValue' => $v );
			}
			return array( 'response' => array( 'code' => 200 ), 'body' => wp_json_encode( array( 'name' => 'projects/test-proj/databases/(default)/documents/calls/S1', 'fields' => $alanlar ) ) );
		};

		qrms_assert_true( QRMS_SP_Veri::siparis_uygulamadan_yonetiliyor(), 'bayrak açık' );
		$r = QRMS_SP_Veri::durum_degistir( 'S1', 'bekliyor', 'hazirlaniyor' );
		qrms_assert_same( 'akis-uygulama', is_wp_error( $r ) ? $r->get_error_code() : '', 'siparis tipi geçişi sunucuda reddedilir' );
		qrms_assert_same( array(), $yazilan, 'Firestore\'a yazma yok' );

		$belge['tip'] = 'garson';
		$r = QRMS_SP_Veri::durum_degistir( 'S1', 'bekliyor', 'tamamlandi' );
		qrms_assert_true( true === $r, 'garson çağrısı akış açıkken de yönetilir' );

		// Bayrak kapalı → bugünkü davranış: sipariş geçişi yazılır.
		qrms_sa_ortam( false );
		update_option( 'qmo_firebase_sa', wp_json_encode( array( 'project_id' => 'test-proj', 'client_email' => 'sa@test.iam.gserviceaccount.com', 'private_key' => 'test-key' ) ) );
		$belge   = array( 'durum' => 'bekliyor', 'tip' => 'siparis', 'branchId' => QMO_Firestore::branch_id() ); // Belge bu sitenin şubesine ait (call_oku şube kontrolü).
		$yazilan = array();
		qrms_assert_false( QRMS_SP_Veri::siparis_uygulamadan_yonetiliyor(), 'bayrak kapalı' );
		$r = QRMS_SP_Veri::durum_degistir( 'S1', 'bekliyor', 'hazirlaniyor' );
		qrms_assert_true( true === $r && ! empty( $yazilan ), 'kapalıyken sipariş geçişi bugünkü gibi yazılır' );

		// İstemci: düğme üretimi bayrağa bağlı; sayfa notu var.
		$js = file_get_contents( QRMS_PLUGIN_DIR . 'modules/qr-servis-paneli/assets/js/panel.js' );
		qrms_assert_contains( "C.saltSiparis && 'siparis' === kayit.tip", $js, 'JS: salt görüntüleme koşulu' );
		$modul = file_get_contents( QRMS_PLUGIN_DIR . 'modules/qr-servis-paneli/module.php' );
		qrms_assert_contains( "'saltSiparis' => QRMS_SP_Veri::siparis_uygulamadan_yonetiliyor()", $modul, 'bayrak JS\'e iletilir' );
		$sayfa = file_get_contents( QRMS_PLUGIN_DIR . 'modules/qr-servis-paneli/includes/admin/panel-sayfasi.php' );
		qrms_assert_contains( 'Bu şubede siparişler QR Servis uygulamasından yönetiliyor', $sayfa, 'sayfa notu' );
	}
);

qrms_test(
	'Masa raporu: WP masaNo (slug) listesi, yinelenen/boş uyarısı; Firestore\'a erişmez',
	function () {
		$r = RMA_Siparis_Akisi::masa_raporu( array(
			(object) array( 'table_name' => 'Bahçe 1', 'table_slug' => 'bahce-1' ),
			(object) array( 'table_name' => 'Bahçe 1 (kopya)', 'table_slug' => 'BAHCE-1' ),
			(object) array( 'table_name' => 'Boş', 'table_slug' => '' ),
		) );
		qrms_assert_same( array( 'bahce-1', 'BAHCE-1', '' ), array_column( $r['satirlar'], 'masaNo' ), 'gönderilen masaNo = slug' );
		qrms_assert_same( 2, count( $r['uyarilar'] ), 'yinelenen + boş' );
		qrms_assert_true( 1 === count( RMA_Siparis_Akisi::masa_raporu( array() )['uyarilar'] ), 'masa yoksa uyarı' );

		$kaynak = file_get_contents( QRMS_PLUGIN_DIR . 'modules/restoran-menu/includes/class-siparis-akisi.php' );
		$govde  = substr( $kaynak, strpos( $kaynak, 'public static function masa_kontrol' ), 700 );
		qrms_assert_false( false !== strpos( $govde, 'call_yaz' ) || false !== strpos( $govde, 'call_guncelle' ) || false !== strpos( $govde, 'wp_remote_post' ), 'masa kontrolü Firestore\'a yazmaz' );
	}
);


qrms_test(
	'masalar: slug süzme (^[a-z0-9-]{1,64}$), yinelenen, ad ≤60/slug yedeği, gönderilen = QR masaNo',
	function () {
		$r = RMA_Siparis_Akisi::masalar_hazirla( array(
			(object) array( 'table_name' => 'Bahçe 6', 'table_slug' => 'bahce-6' ),
			(object) array( 'table_name' => '  Masa 31 ', 'table_slug' => '31' ),
			(object) array( 'table_name' => '', 'table_slug' => 'adsiz' ),
			(object) array( 'table_name' => str_repeat( 'ş', 80 ), 'table_slug' => 'uzun-ad' ),
			(object) array( 'table_name' => 'Büyük', 'table_slug' => 'BAHCE-7' ),
			(object) array( 'table_name' => 'Alt çizgi', 'table_slug' => 'masa_2' ),
			(object) array( 'table_name' => 'Uzun slug', 'table_slug' => str_repeat( 'a', 65 ) ),
			(object) array( 'table_name' => 'Boş', 'table_slug' => '' ),
			(object) array( 'table_name' => 'Satır sonu', 'table_slug' => "masa-9\n" ),
			(object) array( 'table_name' => 'Yinelenen', 'table_slug' => 'bahce-6' ),
			(object) array( 'table_name' => 'Edge', 'table_slug' => str_repeat( 'b', 64 ) ),
		) );

		$slugs = array_column( $r['alan']['masalar'], 'slug' );
		qrms_assert_same( array( 'bahce-6', '31', 'adsiz', 'uzun-ad', str_repeat( 'b', 64 ) ), $slugs, 'yalnız desene uyan, tekrarsız slug\'lar' );
		qrms_assert_same( array( 'slug' => '31', 'ad' => 'Masa 31' ), $r['alan']['masalar'][1], 'ad kırpılır' );
		qrms_assert_same( 'adsiz', $r['alan']['masalar'][2]['ad'], 'ad boşsa slug' );
		qrms_assert_same( 60, mb_strlen( $r['alan']['masalar'][3]['ad'] ), 'ad ≤ 60' );
		qrms_assert_same( 6, count( $r['uyarilar'] ), 'her elenen satır için yönetici uyarısı' );
		qrms_assert_false( isset( $r['alan']['masalarBosOnay'] ), 'dolu listede onay yok' );

		// QR siparişinde giden masaNo ile birebir aynı değer: masa_raporu ve gövde aynı slug.
		$rapor = RMA_Siparis_Akisi::masa_raporu( array( (object) array( 'table_name' => 'Bahçe 6', 'table_slug' => 'bahce-6' ) ) );
		$g     = RMA_Siparis_Akisi::siparis_govdesi( 'b1', 'bahce-6', 'doc', array( array( 'item_id' => 1, 'adet' => 1, 'birim_kurus' => 1 ) ) );
		qrms_assert_same( $rapor['satirlar'][0]['masaNo'], $g['masaNo'], 'masaNo = slug (Masa kontrolü ile aynı)' );
		qrms_assert_same( $r['alan']['masalar'][0]['slug'], $g['masaNo'], 'senkron slug = createQrOrder masaNo' );
	}
);

qrms_test(
	'masalar: boş liste YALNIZ gerçekten masa yoksa + masalarBosOnay:true; aksi halde alan hiç gönderilmez',
	function () {
		$bos = RMA_Siparis_Akisi::masalar_hazirla( array() );
		qrms_assert_same( array( 'masalar' => array(), 'masalarBosOnay' => true ), $bos['alan'], 'gerçekten boş → [] + onay' );

		$gecersiz = RMA_Siparis_Akisi::masalar_hazirla( array( (object) array( 'table_name' => 'X', 'table_slug' => 'BÜYÜK' ) ) );
		qrms_assert_same( array(), $gecersiz['alan'], 'masa var ama hiçbiri geçerli değil → alan YOK (boş liste gitmez)' );
		qrms_assert_true( count( $gecersiz['uyarilar'] ) >= 2, 'uyarı' );

		$hata = RMA_Siparis_Akisi::masalar_hazirla( 'hata' );
		qrms_assert_same( array(), $hata['alan'], 'okuma hatası → alan yok' );
		qrms_assert_same( 1, count( $hata['uyarilar'] ), 'okuma hatası uyarısı' );

		$yok = RMA_Siparis_Akisi::masalar_hazirla( 'yok' );
		qrms_assert_same( array( 'alan' => array(), 'uyarilar' => array() ), $yok, 'masa modülü yok → sessizce alan yok' );

		$cok = array();
		for ( $i = 1; $i <= 301; $i++ ) {
			$cok[] = (object) array( 'table_name' => "M $i", 'table_slug' => "m-$i" );
		}
		$r301 = RMA_Siparis_Akisi::masalar_hazirla( $cok );
		qrms_assert_same( array(), $r301['alan'], '301 masa → alan gönderilmez (sunucu 400 verirdi)' );
		array_pop( $cok );
		qrms_assert_same( 300, count( RMA_Siparis_Akisi::masalar_hazirla( $cok )['alan']['masalar'] ), '300 masa gider' );
	}
);

qrms_test(
	'syncMenu gövdesi: masalar / masalarBosOnay yalnız doğru durumda; sunucu masa raporu uyarıya dönüşür',
	function () {
		qrms_sa_ortam();
		$GLOBALS['qrms_test']['posts'] = array();
		qrms_sa_urun( 101, '10' );

		$govde = function () {
			return json_decode( end( $GLOBALS['qrms_test']['http_calls'] )['args']['body'], true );
		};

		add_filter( 'qmo_siparis_akisi_masalar', function () {
			return array( (object) array( 'table_name' => 'Bahçe 6', 'table_slug' => 'bahce-6' ) );
		} );
		qrms_sa_http( 200, array( 'ok' => true, 'masalar' => array( 'atlanan' => array( array( 'sira' => 0, 'slug' => 'bahce-6', 'neden' => 'elle-masa-cakismasi' ) ) ) ) );
		RMA_Siparis_Akisi::menu_senkron_calistir( 1 );
		$g = $govde();
		qrms_assert_same( array( array( 'slug' => 'bahce-6', 'ad' => 'Bahçe 6' ) ), $g['masalar'], 'masalar gövdede' );
		qrms_assert_false( array_key_exists( 'masalarBosOnay', $g ), 'dolu listede onay yok' );
		qrms_assert_contains( 'elle-masa-cakismasi', get_option( 'qmo_siparis_akisi_uyari' )['menu-masa-sunucu']['mesaj'], 'sunucunun atladığı masa uyarısı' );

		// Sunucu "boş liste onaysız" atladıysa uyarı.
		qrms_sa_http( 200, array( 'ok' => true, 'masalar' => array( 'atlandi' => 'bos-liste-onaysiz' ) ) );
		RMA_Siparis_Akisi::menu_senkron_calistir( 1 );
		qrms_assert_contains( 'bos-liste-onaysiz', get_option( 'qmo_siparis_akisi_uyari' )['menu-masa-sunucu']['mesaj'], 'bos-liste-onaysiz uyarısı' );

		// Temiz yanıt uyarıyı kaldırır.
		qrms_sa_http( 200, array( 'ok' => true, 'masalar' => array( 'eklenen' => 0, 'atlanan' => array() ) ) );
		RMA_Siparis_Akisi::menu_senkron_calistir( 1 );
		qrms_assert_false( isset( get_option( 'qmo_siparis_akisi_uyari' )['menu-masa-sunucu'] ), 'uyarı temizlenir' );
	}
);

qrms_test(
	'syncMenu gövdesi: gerçekten masa yoksa masalar:[] + masalarBosOnay:true; masa hiç okunamıyorsa alan yok',
	function () {
		qrms_sa_ortam();
		$GLOBALS['qrms_test']['posts'] = array();
		qrms_sa_urun( 101, '10' );
		qrms_sa_http( 200, array( 'ok' => true ) );

		add_filter( 'qmo_siparis_akisi_masalar', function () {
			return array();
		} );
		RMA_Siparis_Akisi::menu_senkron_calistir( 1 );
		$raw = end( $GLOBALS['qrms_test']['http_calls'] )['args']['body'];
		$g   = json_decode( $raw, true );
		qrms_assert_same( array(), $g['masalar'], 'masalar: []' );
		qrms_assert_true( true === $g['masalarBosOnay'], 'masalarBosOnay:true' );
		qrms_assert_contains( '"masalar":[]', $raw, 'JSON\'da [] (nesne {} değil)' );

		// Masa modülü yok → alan hiç yok (eski davranış).
		qrms_sa_ortam();
		$GLOBALS['qrms_test']['actions'] = array();
		qrms_sa_http( 200, array( 'ok' => true ) );
		RMA_Siparis_Akisi::menu_senkron_calistir( 1 );
		$g2 = json_decode( end( $GLOBALS['qrms_test']['http_calls'] )['args']['body'], true );
		qrms_assert_false( array_key_exists( 'masalar', $g2 ) || array_key_exists( 'masalarBosOnay', $g2 ), 'okunamayınca ne masalar ne onay' );
	}
);

qrms_test(
	'Masa değişimi: ekle/sil/ad değişti → debounce\'lu senkron; günlük senkron aynı gövdeyi kurar; bayrak kapalıyken kanca yok',
	function () {
		$kaynak = file_get_contents( QRMS_PLUGIN_DIR . 'modules/qr-masa/class-qmo-masalar.php' );
		qrms_assert_same( 3, substr_count( $kaynak, "do_action( 'qmo_masalar_degisti' )" ), 'ekle + guncelle + sil' );

		$ref = new ReflectionProperty( 'RMA_Siparis_Akisi', 'menu_planlandi' );
		$ref->setAccessible( true );

		qrms_sa_ortam();
		$ref->setValue( null, false );
		RMA_Siparis_Akisi::init();
		do_action( 'qmo_masalar_degisti' );
		do_action( 'qmo_masalar_degisti' );
		qrms_assert_same( 1, count( $GLOBALS['qrms_test']['cron_args']['qmo_menu_senkron'] ), 'iki masa değişimi → tek planlı senkron' );

		qrms_sa_ortam( false );
		$GLOBALS['qrms_test']['actions'] = array();
		$ref->setValue( null, false );
		RMA_Siparis_Akisi::init();
		do_action( 'qmo_masalar_degisti' );
		qrms_assert_false( isset( $GLOBALS['qrms_test']['cron']['qmo_menu_senkron'] ), 'bayrak kapalı → planlanmaz' );

		// Günlük tam senkron de aynı menu_senkron_calistir() yolunu kullanır (masalar dahil).
		qrms_assert_same( 'menu_senkron_calistir', ( new ReflectionMethod( 'RMA_Siparis_Akisi', 'menu_senkron_gunluk' ) )->getName() === 'menu_senkron_gunluk' ? 'menu_senkron_calistir' : '', 'günlük yol' );
		$k = file_get_contents( QRMS_PLUGIN_DIR . 'modules/restoran-menu/includes/class-siparis-akisi.php' );
		qrms_assert_true( 1 === preg_match( '/function menu_senkron_gunluk\(\)\s*\{\s*self::menu_senkron_calistir\( 1 \);/', $k ), 'günlük senkron = tam senkron (masalar dahil)' );
	}
);

qrms_test(
	'Porsiyon sınırı 1–10: "Standart" ile 9–10 satır atlanmaz; 10\'u aşan atlanır + uyarı',
	function () {
		qrms_assert_true( RMA_Siparis_Akisi::porsiyon_sayisi_gecerli( 1 ), '1' );
		qrms_assert_true( RMA_Siparis_Akisi::porsiyon_sayisi_gecerli( 9 ), '9 (8 + Standart)' );
		qrms_assert_true( RMA_Siparis_Akisi::porsiyon_sayisi_gecerli( 10 ), '10' );
		qrms_assert_false( RMA_Siparis_Akisi::porsiyon_sayisi_gecerli( 11 ), '11 atlanır' );
		qrms_assert_false( RMA_Siparis_Akisi::porsiyon_sayisi_gecerli( 0 ), '0' );

		qrms_sa_ortam();
		$GLOBALS['qrms_test']['posts'] = array();
		$sekiz = array();
		for ( $i = 1; $i <= 8; $i++ ) {
			$sekiz[] = array( 'ad' => "P$i", 'fark' => $i );
		}
		qrms_sa_urun( 801, '10', array( RMA_Porsiyon::META => $sekiz ) );
		$r = RMA_Siparis_Akisi::porsiyon_satirlari( 801, 10.0 );
		qrms_assert_true( is_array( $r ), '8 satır + Standart = 9: artık atlanmaz' );
		qrms_assert_same( 9, count( $r ), '9 satır gider' );
		qrms_assert_same( 'Standart', $r[0]['id'], 'Standart dahil' );
		$m = RMA_Siparis_Akisi::menu_kalemleri();
		qrms_assert_same( array( 801 ), array_column( $m['items'], 'id' ), 'ürün menüde' );
		qrms_assert_same( array(), $m['atlanan'], 'atlanan yok' );

		qrms_assert_same( 10, RMA_Siparis_Akisi::PORSIYON_MAX, 'sınır sabiti 10' );
		$kaynak = file_get_contents( QRMS_PLUGIN_DIR . 'modules/restoran-menu/includes/class-siparis-akisi.php' );
		qrms_assert_contains( "'porsiyon sayısı ' . self::PORSIYON_MAX", $kaynak, 'aşılınca uyarı nedeni' );
	}
);
