<?php
/**
 * Faz C1c (1.3.1) — QR sipariş servis hesabı olmadan ("Siparişler uygulamada").
 *
 * Yükleyen: tests/test-suite.php, test-servis-hesapsiz-mod.php'DEN SONRA (onun
 * qrms_shm_* yardımcılarını ve QRMS_SHM_Wpdb'yi kullanır). Doğrudan çalıştırmayın.
 *
 * Gerçek ağ yok: createQrOrder / callStatus / createCall / Gemini / Firestore
 * yanıtları URL'ye göre taklit edilir.
 *
 * @package QR_Menu_Suite
 */

echo "\nQR sipariş servis hesabısız (Faz C1c) — createQrOrder callId'siz, callStatus, sepet matrisi\n";

if ( ! class_exists( 'QRMS_SSH_Wpdb' ) ) {
	/** Analitik satırlarını kaydeden minimal $wpdb. */
	class QRMS_SSH_Wpdb extends QRMS_SHM_Wpdb {
		public $satirlar   = array();
		public $last_error = '';
		public $order_sent = false;
		public $sorgular   = array();
		public function insert( $table, $data, $format = null ) {
			$this->satirlar[] = $data;
			return 1;
		}
		public function prepare( $q, ...$a ) {
			if ( 1 === count( $a ) && is_array( $a[0] ) ) {
				$a = $a[0];
			}
			foreach ( $a as $v ) {
				$q = preg_replace( '/%[sd]/', is_int( $v ) ? (string) $v : "'" . $v . "'", $q, 1 );
			}
			return $q;
		}
		public function get_var( $q ) {
			$this->sorgular[] = $q;
			if ( false !== strpos( $q, 'SHOW TABLES' ) ) {
				return 'wp_qrms_analitik';
			}
			if ( false !== strpos( $q, 'order_sent' ) ) {
				return $this->order_sent ? '1' : null;
			}
			return null;
		}
	}
}

/**
 * Ortam: 'anahtar' bağlantı (+/- servis hesabı), sipariş akışı, tek ürün (id 7, 10 TL).
 *
 * @param bool $sa   Servis hesabı.
 * @param bool $akis Sipariş akışı açık.
 * @return QRMS_SSH_Wpdb
 */
function qrms_ssh_ortam( $sa, $akis = true ) {
	qrms_shm_bagla( $sa );
	$db              = new QRMS_SSH_Wpdb();
	$GLOBALS['wpdb'] = $db;
	update_option( 'qmo_siparis_akisi', $akis ? 1 : 0 );
	update_option( 'gemini_api_key', 'test-gemini' );
	qrms_ssh_urun();
	return $db;
}

/**
 * Yayınlanmış ürün 7 (Kola, 10 TL).
 *
 * @return void
 */
function qrms_ssh_urun() {
	$GLOBALS['qrms_test']['post_types'][7]  = 'rma_menu_item';
	$GLOBALS['qrms_test']['post_title'][7]  = 'Kola';
	$GLOBALS['qrms_test']['post_meta'][7]   = array( 'rma_price' => '10' );
	$GLOBALS['qrms_test']['posts_by_id'][7] = (object) array( 'ID' => 7, 'post_type' => 'rma_menu_item', 'post_title' => 'Kola', 'post_status' => 'publish' );
}

/**
 * URL'ye göre sahte yanıt. Verilmeyen uç için 599 (testte beklenmeyen istek görünür olsun).
 *
 * @param array $harita Parça → yanıt (dizi | WP_Error | callable($url,$args)).
 * @return void
 */
function qrms_ssh_http( array $harita ) {
	$GLOBALS['qrms_test']['http'] = static function ( $url, $args ) use ( $harita ) {
		foreach ( $harita as $parca => $yanit ) {
			if ( false !== strpos( $url, $parca ) ) {
				return is_callable( $yanit ) ? call_user_func( $yanit, $url, $args ) : $yanit;
			}
		}
		return qrms_shm_yanit( 599, array( 'hata' => 'beklenmeyen' ) );
	};
}

/**
 * Gemini yanıtı.
 *
 * @param string $metin Çeviri.
 * @return array
 */
function qrms_ssh_gemini( $metin ) {
	return qrms_shm_yanit( 200, array( 'candidates' => array( array( 'content' => array( 'parts' => array( array( 'text' => $metin ) ) ) ) ) ) );
}

/**
 * Başarılı createQrOrder gövdesi.
 *
 * @param string $call_id callId.
 * @return array
 */
function qrms_ssh_siparis_ok( $call_id = 'qr_sube-k_X_c' ) {
	return qrms_shm_yanit( 200, array( 'ok' => true, 'orderId' => 'o1', 'callId' => $call_id, 'tekrar' => false, 'durum' => 'onay_bekliyor', 'araToplamKurus' => 1000 ) );
}

/**
 * Siparişi işler (masa 5, Kola ×2, isteğe bağlı not).
 *
 * @param string $not  Not.
 * @param string $dil  Dil.
 * @param string $idem Idempotency anahtarı.
 * @return array
 */
function qrms_ssh_siparis( $not = '', $dil = 'en', $idem = '' ) {
	// Hız sınırı (masa başına 10 sn) testteki ardışık siparişleri kesmesin.
	foreach ( array_keys( $GLOBALS['qrms_test']['transients'] ) as $t ) {
		if ( 0 === strpos( $t, 'qmo_rl_' ) ) {
			unset( $GLOBALS['qrms_test']['transients'][ $t ] );
		}
	}
	$r = qrms_shm_uyarisiz(
		static function () use ( $not, $dil, $idem ) {
			return qmo_siparis_isle_govde( '5', array( array( 'urunAdi' => 'Kola', 'itemId' => 7, 'adet' => 2, 'not' => $not ) ), $dil, 's_test', $idem );
		}
	);
	qrms_assert_same( array(), $r['uyarilar'], 'PHP uyarısı yok' );
	return $r['sonuc'];
}

/**
 * Bir uca giden isteklerin JSON gövdeleri.
 *
 * @param string $parca URL parçası.
 * @return array<int,array>
 */
function qrms_ssh_govdeler( $parca ) {
	return array_map(
		static function ( $c ) {
			return json_decode( (string) $c['args']['body'], true );
		},
		qrms_shm_cagrilar( $parca )
	);
}

/**
 * Servis hesabıyla Firestore/OAuth isteği sayısı.
 *
 * @return int
 */
function qrms_ssh_sa_istekleri() {
	return count( qrms_shm_cagrilar( 'firestore.googleapis.com' ) ) + count( qrms_shm_cagrilar( 'oauth2.googleapis.com' ) );
}

/* =========================================================================
   1) Yeni yol: calls'a servis hesabı isteği yok, callId'siz gövde, callId saklanır
========================================================================= */

qrms_test(
	'anahtar + akış (servis hesabı DURURKEN): calls\'a SA isteği SIFIR; createQrOrder eşzamanlı, gövdede callId yok; dönen callId saklanır',
	function () {
		$db = qrms_ssh_ortam( true );
		qrms_ssh_http(
			array(
				'createQrOrder' => qrms_ssh_siparis_ok( 'qr_sube-k_abc_c' ),
			)
		);

		$s = qrms_ssh_siparis( '', 'tr', '11111111-1111-4111-8111-111111111111' );
		qrms_assert_same( true, $s['success'], 'başarılı' );
		qrms_assert_same( 200, $s['http'], '200' );
		qrms_assert_same( 0, qrms_ssh_sa_istekleri(), 'Firestore/OAuth isteği yok' );
		qrms_assert_same( array(), $GLOBALS['qrms_test']['actions']['shutdown'] ?? array(), 'shutdown işi yok (PATCH/eski köprü yok)' );

		$g = qrms_ssh_govdeler( 'createQrOrder' );
		qrms_assert_same( 1, count( $g ), 'tek createQrOrder' );
		qrms_assert_true( ! array_key_exists( 'callId', $g[0] ), 'callId gönderilmedi' );
		qrms_assert_same( 'sube-k', $g[0]['branchId'], 'şube' );
		qrms_assert_same( '5', $g[0]['masaNo'], 'masa' );
		qrms_assert_same( '11111111-1111-4111-8111-111111111111', $g[0]['wpOrderId'], 'wpOrderId = idempotency order_id' );
		qrms_assert_same( array( array( 'itemId' => '7', 'adet' => 2, 'birimFiyatKurus' => 1000 ) ), $g[0]['items'], 'kalem (notsuz: notTr yok)' );
		qrms_assert_same( 'tr', $g[0]['notDili'], 'notDili' );
		$imza = qrms_shm_cagrilar( 'createQrOrder' )[0]['args']['headers']['X-QRS-Signature'];
		qrms_assert_true( '' !== $imza && false === strpos( $imza, QRMS_SHM_QR ), 'imzalı, anahtar başlıkta yok' );

		$k = RMA_Siparis_Akisi::cagri_kaydi( '11111111-1111-4111-8111-111111111111' );
		qrms_assert_same( array( 'call_id' => 'qr_sube-k_abc_c', 'masa' => '5' ), $k, 'callId siparişe bağlandı' );
		qrms_assert_same( '5', QMO_Baglanti::cagri_sahibi( 'qr_sube-k_abc_c' ), 'çağrı masaya bağlandı' );

		$tipler = array_column( $db->satirlar, 'event_type' );
		qrms_assert_same( array( 'order_sent' ), array_values( array_unique( $tipler ) ), 'analitik order_sent' );
		qrms_assert_same( '11111111-1111-4111-8111-111111111111', $db->satirlar[0]['order_id'], 'analitik order_id' );
	}
);

qrms_test(
	'anahtar + akış, servis hesabı YOK: sipariş gider (yapılandırılmamış 500 yok), HTTP yalnız createQrOrder',
	function () {
		qrms_ssh_ortam( false );
		qrms_ssh_http( array( 'createQrOrder' => qrms_ssh_siparis_ok() ) );
		$s = qrms_ssh_siparis();
		qrms_assert_same( true, $s['success'], 'başarılı' );
		qrms_assert_same( 1, count( $GLOBALS['qrms_test']['http_calls'] ), 'tek istek' );
		qrms_assert_same( 1, count( qrms_shm_cagrilar( 'createQrOrder' ) ), 'createQrOrder' );
	}
);

/* =========================================================================
   2) Not çevirisi: notTr / notDili, hata → notTr yok, bütçe
========================================================================= */

qrms_test(
	'çeviri: createQrOrder\'dan ÖNCE; başarılı çeviri notTr olarak (≤280), notDili müşteri dili; PATCH yok',
	function () {
		qrms_ssh_ortam( true );
		qrms_ssh_http(
			array(
				'generativelanguage' => qrms_ssh_gemini( 'az buzlu' ),
				'createQrOrder'      => qrms_ssh_siparis_ok(),
			)
		);
		$s = qrms_ssh_siparis( 'little ice', 'en' );
		qrms_assert_same( true, $s['success'], 'başarılı' );

		$urls = array_column( $GLOBALS['qrms_test']['http_calls'], 'url' );
		qrms_assert_true( false !== strpos( $urls[0], 'generativelanguage' ) && false !== strpos( $urls[1], 'createQrOrder' ), 'sıra: çeviri → createQrOrder' );
		$g = qrms_ssh_govdeler( 'createQrOrder' )[0];
		qrms_assert_same( 'little ice', $g['items'][0]['not'], 'orijinal not' );
		qrms_assert_same( 'az buzlu', $g['items'][0]['notTr'], 'notTr' );
		qrms_assert_same( 'en', $g['notDili'], 'notDili' );
		qrms_assert_true( ! array_key_exists( 'callId', $g ), 'callId yok' );
		qrms_assert_same( 0, qrms_ssh_sa_istekleri(), 'PATCH/Firestore yok' );
		qrms_assert_true( (float) qrms_shm_cagrilar( 'generativelanguage' )[0]['args']['timeout'] <= 3.0, 'çeviri zaman aşımı bütçeyle sınırlı (≤ 3 sn, 1.3.2)' );

		// Uzun çeviri 280'e kırpılır; geçersiz dil kodu gönderilmez (sunucu varsayılanı tr).
		$GLOBALS['qrms_test']['http_calls'] = array();
		qrms_ssh_http(
			array(
				'generativelanguage' => qrms_ssh_gemini( str_repeat( 'ç', 400 ) ),
				'createQrOrder'      => qrms_ssh_siparis_ok(),
			)
		);
		qrms_ssh_siparis( 'long', 'EN_x' );
		$g = qrms_ssh_govdeler( 'createQrOrder' )[0];
		qrms_assert_same( 280, mb_strlen( $g['items'][0]['notTr'] ), 'notTr ≤ 280' );
		qrms_assert_true( ! array_key_exists( 'notDili', $g ), 'geçersiz dil → notDili yok' );
	}
);

qrms_test(
	'çeviri hatası / zaman aşımı → notTr gönderilmez, sipariş yine gider; anahtar yoksa çeviri isteği yok',
	function () {
		qrms_ssh_ortam( false );
		qrms_ssh_http(
			array(
				'generativelanguage' => new WP_Error( 'http_request_failed', 'cURL error 28: timeout' ),
				'createQrOrder'      => qrms_ssh_siparis_ok(),
			)
		);
		$s = qrms_ssh_siparis( 'sin hielo', 'es' );
		qrms_assert_same( true, $s['success'], 'sipariş başarılı' );
		$g = qrms_ssh_govdeler( 'createQrOrder' )[0];
		qrms_assert_same( 'sin hielo', $g['items'][0]['not'], 'orijinal not gider' );
		qrms_assert_true( ! array_key_exists( 'notTr', $g['items'][0] ), 'notTr yok' );

		// Boş çeviri yanıtı da hata sayılır.
		$GLOBALS['qrms_test']['http_calls'] = array();
		qrms_ssh_http(
			array(
				'generativelanguage' => qrms_shm_yanit( 200, array( 'candidates' => array() ) ),
				'createQrOrder'      => qrms_ssh_siparis_ok(),
			)
		);
		qrms_ssh_siparis( 'sin hielo', 'es' );
		qrms_assert_true( ! array_key_exists( 'notTr', qrms_ssh_govdeler( 'createQrOrder' )[0]['items'][0] ), 'boş yanıt → notTr yok' );

		// Gemini anahtarı yok: istek atılmaz.
		delete_option( 'gemini_api_key' );
		$GLOBALS['qrms_test']['http_calls'] = array();
		qrms_ssh_siparis( 'sin hielo', 'es' );
		qrms_assert_same( 0, count( qrms_shm_cagrilar( 'generativelanguage' ) ), 'çeviri isteği yok' );
		qrms_assert_same( 1, count( qrms_shm_cagrilar( 'createQrOrder' ) ), 'sipariş gitti' );
	}
);

qrms_test(
	'çeviri bütçesi: toplam ≤ 20 sn (filtre 99 → 20); bütçe 0 → çeviri yok; aynı not bir kez çevrilir',
	function () {
		qrms_ssh_ortam( false );
		qrms_ssh_http( array( 'generativelanguage' => qrms_ssh_gemini( 'buzsuz' ) ) );
		$temiz = array(
			array( 'not' => 'no ice' ),
			array( 'not' => '' ),
			array( 'not' => 'no ice' ),
		);

		$f = static function () {
			return 99;
		};
		add_filter( 'qmo_siparis_ceviri_butce', $f );
		$c = qmo_siparis_notlari_cevir( $temiz, 'en' );
		unset( $GLOBALS['qrms_test']['actions']['qmo_siparis_ceviri_butce'] ); // remove_filter stub'ı no-op.
		qrms_assert_same( array( 0 => 'buzsuz', 2 => 'buzsuz' ), $c, 'kalem sırasına göre; boş not atlanır' );
		qrms_assert_same( 1, count( $GLOBALS['qrms_test']['http_calls'] ), 'aynı not tek istek' );
		qrms_assert_true( (float) $GLOBALS['qrms_test']['http_calls'][0]['args']['timeout'] <= 20.0, 'en çok 20 sn' );

		$GLOBALS['qrms_test']['http_calls'] = array();
		$sifir = static function () {
			return 0;
		};
		add_filter( 'qmo_siparis_ceviri_butce', $sifir );
		qrms_assert_same( array(), qmo_siparis_notlari_cevir( $temiz, 'en' ), 'bütçe 0 → boş' );
		unset( $GLOBALS['qrms_test']['actions']['qmo_siparis_ceviri_butce'] ); // remove_filter stub'ı no-op.
		qrms_assert_same( 0, count( $GLOBALS['qrms_test']['http_calls'] ), 'istek yok' );

		// Bütçe tükenince kalan notlar çevrilmez (istek atılmaz).
		$GLOBALS['qrms_test']['http_calls'] = array();
		qrms_ssh_http(
			array(
				'generativelanguage' => static function () {
					usleep( 700000 );
					return qrms_ssh_gemini( 'x' );
				},
			)
		);
		$bir = static function () {
			return 1;
		};
		add_filter( 'qmo_siparis_ceviri_butce', $bir );
		$c = qmo_siparis_notlari_cevir( array( array( 'not' => 'a' ), array( 'not' => 'b' ), array( 'not' => 'c' ) ), 'en' );
		unset( $GLOBALS['qrms_test']['actions']['qmo_siparis_ceviri_butce'] ); // remove_filter stub'ı no-op.
		qrms_assert_same( array( 0 => 'x' ), $c, 'yalnız bütçe içindeki not' );
		qrms_assert_same( 1, count( $GLOBALS['qrms_test']['http_calls'] ), 'kalanlar için istek yok' );
	}
);

/* =========================================================================
   3) Hatalar: 409 akis-kapali, ağ zaman aşımı (callStatus kurtarması), 5xx
========================================================================= */

qrms_test(
	'409 akis-kapali: yönetici uyarısı (Siparişler uygulamada), müşteriye genel hata, masaya createCall garson yedeği, order_failed',
	function () {
		$db = qrms_ssh_ortam( false );
		qrms_ssh_http(
			array(
				'createQrOrder' => qrms_shm_yanit( 409, array( 'kod' => 'akis-kapali', 'hata' => 'akış kapalı' ) ),
				'createCall'    => qrms_shm_yanit( 200, array( 'id' => 'cagri-yedek-1', 'yeni' => true ) ),
			)
		);
		$s = qrms_ssh_siparis();
		qrms_assert_same( false, $s['success'], 'başarısız' );
		qrms_assert_same( 500, $s['http'], 'mevcut 500' );
		qrms_assert_same( 'Sipariş iletilemedi, lütfen garsona bildirin.', $s['msg'], 'mevcut genel hata' );

		$u = get_option( RMA_Siparis_Akisi::OPT_UYARI );
		qrms_assert_contains( "Uygulamada bu şubenin Sipariş akışını 'Siparişler uygulamada' yapın", $u['siparis-akis-kapali']['mesaj'], 'yönetici uyarısı' );

		$cc = qrms_ssh_govdeler( 'createCall' );
		qrms_assert_same( 1, count( $cc ), 'garson yedeği' );
		qrms_assert_same( array( 'branchId', 'masaNo', 'tip', 'istemciKimligi' ), array_keys( $cc[0] ), 'createCall gövdesi' );
		qrms_assert_same( 'garson', $cc[0]['tip'], 'tip garson' );
		qrms_assert_same( '5', $cc[0]['masaNo'], 'masa' );
		qrms_assert_true( 1 === preg_match( '/^[A-Za-z0-9_-]{8,64}$/', $cc[0]['istemciKimligi'] ), 'istemciKimligi biçimi' );
		qrms_assert_same( '5', QMO_Baglanti::cagri_sahibi( 'cagri-yedek-1' ), 'yedek çağrı masaya bağlı' );
		qrms_assert_same( 0, qrms_ssh_sa_istekleri(), 'SA isteği yok' );

		qrms_assert_same( 'order_failed', $db->satirlar[0]['event_type'], 'order_failed' );
		qrms_assert_same( 'akis_kapali', $db->satirlar[0]['reason'], 'neden' );

		// Sonraki başarılı sipariş uyarıyı kaldırır.
		qrms_ssh_http( array( 'createQrOrder' => qrms_ssh_siparis_ok() ) );
		qrms_ssh_siparis();
		$u = (array) get_option( RMA_Siparis_Akisi::OPT_UYARI, array() );
		qrms_assert_true( ! isset( $u['siparis-akis-kapali'] ), 'uyarı kalktı' );
	}
);

qrms_test(
	'ağ zaman aşımı: sözleşmedeki qr_<şube>_<wpOrderId>_c callStatus ile sorulur; varsa başarı + saklanır, yoksa hata + garson yedeği',
	function () {
		$db = qrms_ssh_ortam( false );
		qrms_ssh_http(
			array(
				'createQrOrder' => new WP_Error( 'http_request_failed', 'cURL error 28' ),
				'callStatus'    => qrms_shm_yanit( 200, array( 'durum' => 'bekliyor', 'tip' => 'siparis', 'guncellenme' => '2026-12-20T10:00:00Z' ) ),
			)
		);
		$s = qrms_ssh_siparis( '', 'tr', '22222222-2222-4222-8222-222222222222' );
		qrms_assert_same( true, $s['success'], 'sunucuda yazılmış: başarı' );
		$cs = qrms_ssh_govdeler( 'callStatus' );
		qrms_assert_same( array( 'branchId' => 'sube-k', 'callId' => 'qr_sube-k_22222222-2222-4222-8222-222222222222_c' ), $cs[0], 'callStatus gövdesi' );
		qrms_assert_true( (float) qrms_shm_cagrilar( 'callStatus' )[0]['args']['timeout'] <= 4.0, 'kurtarma zaman aşımı ≤ 4 sn (1.3.2)' );
		qrms_assert_same( 'qr_sube-k_22222222-2222-4222-8222-222222222222_c', RMA_Siparis_Akisi::cagri_kaydi( '22222222-2222-4222-8222-222222222222' )['call_id'], 'saklandı' );
		qrms_assert_same( 0, count( qrms_shm_cagrilar( 'createCall' ) ), 'yedek gerekmedi' );

		$GLOBALS['qrms_test']['http_calls'] = array();
		$db->satirlar                       = array();
		qrms_ssh_http(
			array(
				'createQrOrder' => new WP_Error( 'http_request_failed', 'cURL error 28' ),
				'callStatus'    => qrms_shm_yanit( 200, array( 'durum' => 'yok' ) ),
				'createCall'    => qrms_shm_yanit( 200, array( 'id' => 'y2', 'yeni' => true ) ),
			)
		);
		$s = qrms_ssh_siparis( '', 'tr', '33333333-3333-4333-8333-333333333333' );
		qrms_assert_same( false, $s['success'], 'yazılmamış: hata' );
		qrms_assert_same( null, RMA_Siparis_Akisi::cagri_kaydi( '33333333-3333-4333-8333-333333333333' ), 'kayıt yok' );
		qrms_assert_same( 1, count( qrms_shm_cagrilar( 'createCall' ) ), 'garson yedeği' );
		qrms_assert_same( 'unconfirmed', $db->satirlar[0]['reason'], 'neden unconfirmed' );
	}
);

qrms_test(
	'5xx / 422 / 401: tekrar planlanmaz (müşteri aynı anahtarla yeniden dener), uyarı yazılır; 401\'de garson yedeği denenmez',
	function () {
		qrms_ssh_ortam( false );
		qrms_ssh_http(
			array(
				'createQrOrder' => qrms_shm_yanit( 503, array( 'hata' => 'x' ) ),
				'createCall'    => qrms_shm_yanit( 200, array( 'id' => 'y3', 'yeni' => true ) ),
			)
		);
		$s = qrms_ssh_siparis();
		qrms_assert_same( false, $s['success'], '5xx hata' );
		qrms_assert_same( array(), $GLOBALS['qrms_test']['cron_args']['qmo_qr_siparis_tekrar'] ?? array(), 'cron tekrarı yok' );
		qrms_assert_same( 0, count( qrms_shm_cagrilar( 'callStatus' ) ), '5xx: kurtarma okuması yok' );
		qrms_assert_contains( 'HTTP 503', get_option( RMA_Siparis_Akisi::OPT_UYARI )['siparis-hata']['mesaj'], 'uyarı' );

		$GLOBALS['qrms_test']['http_calls'] = array();
		qrms_ssh_http( array( 'createQrOrder' => qrms_shm_yanit( 422, array( 'kod' => 'yonlendirilemeyen-urun', 'itemIdler' => array( '7' ) ) ), 'createCall' => qrms_shm_yanit( 200, array( 'id' => 'y4', 'yeni' => true ) ) ) );
		qrms_ssh_siparis();
		qrms_assert_contains( 'kimlikleri: 7', get_option( RMA_Siparis_Akisi::OPT_UYARI )['siparis-422']['mesaj'], '422 uyarısı' );

		$GLOBALS['qrms_test']['http_calls'] = array();
		qrms_ssh_http( array( 'createQrOrder' => qrms_shm_yanit( 401, array( 'hata' => 'imza' ) ) ) );
		qrms_ssh_siparis();
		qrms_assert_same( 0, count( qrms_shm_cagrilar( 'createCall' ) ), '401: yedek yok' );
		qrms_assert_same( 'createQrOrder', get_transient( QMO_Baglanti::IMZA_HATASI_TRANSIENT )['uc'], 'imza uyarısı' );
	}
);

/* =========================================================================
   4) Idempotency + 'servis_hesabi' / 'wp' modları
========================================================================= */

qrms_test(
	'idempotency (anahtar + akış, SA dururken): Firestore okunmaz; order_sent + kayıt varsa ağsız tekrar; farklı gövde 409',
	function () {
		$db  = qrms_ssh_ortam( true );
		$key = '44444444-4444-4444-8444-444444444444';
		qrms_ssh_http( array( 'createQrOrder' => qrms_ssh_siparis_ok( 'qr_sube-k_4_c' ) ) );
		qrms_ssh_siparis( '', 'tr', $key );
		qrms_assert_same( 1, count( qrms_shm_cagrilar( 'createQrOrder' ) ), 'ilk istek' );

		$db->order_sent                     = true;
		$GLOBALS['qrms_test']['http_calls'] = array();
		$s = qrms_ssh_siparis( '', 'tr', $key );
		qrms_assert_same( true, $s['success'], 'tekrar başarılı' );
		qrms_assert_same( 0, count( $GLOBALS['qrms_test']['http_calls'] ), 'tekrar: hiç HTTP yok (Firestore/callStatus/createQrOrder)' );

		$s = qrms_ssh_siparis( 'farklı', 'tr', $key );
		qrms_assert_same( 409, $s['http'], 'farklı gövde reddedilir' );
		qrms_assert_same( 0, qrms_ssh_sa_istekleri(), 'SA isteği yok' );
	}
);

qrms_test(
	'servis_hesabi modu + akış: eski yol birebir (calls\'a SA ile yazım, createQrOrder shutdown\'da callId = order_id)',
	function () {
		$GLOBALS['wpdb'] = new QRMS_SSH_Wpdb();
		qrms_shm_sa();
		update_option( 'qmo_branch_id', 'sube-k' );
		update_option( 'qmo_siparis_akisi', 1 );
		update_option( 'qmo_qr_site_key', QRMS_SHM_QR, false ); // Uç adresi yok → 'servis_hesabi'.
		qrms_ssh_urun();
		qrms_assert_same( 'servis_hesabi', QMO_Baglanti::mod(), 'mod' );
		qrms_assert_same( false, RMA_Siparis_Akisi::sunucu_yolu(), 'yeni yol kapalı' );

		qrms_ssh_http(
			array(
				'firestore.googleapis.com' => static function ( $url, $args ) {
					return qrms_shm_yanit( 200, array( 'name' => 'projects/test-sa/databases/(default)/documents/calls/' . basename( strtok( $url, '?' ) ) ) );
				},
				'createQrOrder'            => qrms_ssh_siparis_ok(),
			)
		);
		$s = qrms_ssh_siparis( '', 'tr', '55555555-5555-4555-8555-555555555555' );
		qrms_assert_same( true, $s['success'], 'başarılı' );
		qrms_assert_true( count( qrms_shm_cagrilar( 'firestore.googleapis.com' ) ) >= 1, 'calls SA ile yazıldı' );
		qrms_assert_same( 0, count( qrms_shm_cagrilar( 'createQrOrder' ) ), 'createQrOrder yanıttan önce gitmez' );
		qrms_assert_same( 1, count( $GLOBALS['qrms_test']['actions']['shutdown'] ?? array() ), 'shutdown köprüsü kuyrukta' );
		$GLOBALS['qrms_test']['http_calls'] = array();
		foreach ( $GLOBALS['qrms_test']['actions']['shutdown'] as $cb ) {
			call_user_func( is_array( $cb ) && isset( $cb['callback'] ) ? $cb['callback'] : $cb );
		}
		$g = qrms_ssh_govdeler( 'createQrOrder' );
		qrms_assert_same( '55555555-5555-4555-8555-555555555555', $g[0]['callId'], 'callId = order_id (eski sözleşme)' );
		qrms_assert_true( ! array_key_exists( 'notDili', $g[0] ), 'eski gövde değişmedi' );
	}
);

qrms_test(
	'anahtar + akış KAPALI (\'wp\' modu): SA varsa eski calls yazımı (createQrOrder yok); SA yoksa 500 yapılandırılmamış, HTTP yok',
	function () {
		qrms_ssh_ortam( true, false );
		qrms_assert_same( false, RMA_Siparis_Akisi::sunucu_yolu(), 'yeni yol kapalı' );
		qrms_ssh_http(
			array(
				'firestore.googleapis.com' => qrms_shm_yanit( 200, array( 'name' => 'projects/test-sa/databases/(default)/documents/calls/x' ) ),
			)
		);
		$s = qrms_ssh_siparis();
		qrms_assert_same( true, $s['success'], 'SA ile başarılı' );
		qrms_assert_same( 0, count( qrms_shm_cagrilar( 'createQrOrder' ) ), 'createQrOrder yok' );

		$GLOBALS['qrms_test']['options']    = array();
		$GLOBALS['qrms_test']['transients'] = array();
		qrms_ssh_ortam( false, false );
		$GLOBALS['qrms_test']['http_calls'] = array();
		$s = qrms_ssh_siparis();
		qrms_assert_same( 500, $s['http'], '500' );
		qrms_assert_same( 0, count( $GLOBALS['qrms_test']['http_calls'] ), 'HTTP yok' );
	}
);

/* =========================================================================
   5) İptal uzlaştırma: callStatus
========================================================================= */

qrms_test(
	'uzlaştırma (anahtar): callStatus saklanan callId ile; iptal → order_cancelled (zaman = guncellenme, masa kayıttan); SA isteği yok',
	function () {
		$db = qrms_ssh_ortam( true );
		RMA_Siparis_Akisi::cagri_kaydet( 'oid-1', 'qr_sube-k_oid-1_c', '5' );
		qrms_ssh_http( array( 'callStatus' => qrms_shm_yanit( 200, array( 'durum' => 'iptal', 'tip' => 'siparis', 'guncellenme' => '2026-12-20T10:15:00Z' ) ) ) );

		$b = QRMS_Siparis_Iptal_Uzlastirma::durum_oku( 'oid-1', 5 );
		qrms_assert_same( array( 'tip' => 'siparis', 'durum' => 'iptal', 'guncellendi' => '2026-12-20T10:15:00Z', 'masaNo' => '5' ), $b, 'belge eşlemesi' );
		qrms_assert_same( 'qr_sube-k_oid-1_c', qrms_ssh_govdeler( 'callStatus' )[0]['callId'], 'saklanan callId' );

		qrms_assert_same( true, QRMS_Siparis_Iptal_Uzlastirma::uzlastir( 'oid-1' ), 'yazıldı' );
		$c = $db->satirlar[0];
		qrms_assert_same( 'order_cancelled', $c['event_type'], 'olay' );
		qrms_assert_same( 'oid-1', $c['order_id'], 'order_id' );
		qrms_assert_same( '5', $c['masa_no'], 'masa' );
		qrms_assert_same( 'iptal', $c['reason'], 'neden (callStatus iptalNedeni vermez)' );
		qrms_assert_same( QRMS_Siparis_Iptal_Uzlastirma::timestamp_mysql( '2026-12-20T10:15:00Z' ), $c['created_at'], 'iptal zamanı guncellenme' );
		qrms_assert_same( 0, qrms_ssh_sa_istekleri(), 'SA isteği yok' );
	}
);

qrms_test(
	'uzlaştırma (anahtar): emin olunmayan kayıtta işlem yok — yok / tip boş / başka tip / iptal değil / hata; kayıt yoksa order_id (eski calls belgesi) sorulur',
	function () {
		$db = qrms_ssh_ortam( false );
		foreach ( array(
			'yok'      => array( 'durum' => 'yok' ),
			'tipsiz'   => array( 'durum' => 'iptal' ),
			'garson'   => array( 'durum' => 'iptal', 'tip' => 'garson' ),
			'bekliyor' => array( 'durum' => 'bekliyor', 'tip' => 'siparis' ),
		) as $ad => $govde ) {
			qrms_ssh_http( array( 'callStatus' => qrms_shm_yanit( 200, $govde ) ) );
			qrms_assert_same( false, QRMS_Siparis_Iptal_Uzlastirma::uzlastir( 'oid-' . $ad ), $ad . ': yazılmaz' );
		}
		foreach ( array( 401, 429, 500 ) as $kod ) {
			qrms_ssh_http( array( 'callStatus' => qrms_shm_yanit( $kod, array() ) ) );
			qrms_assert_same( false, QRMS_Siparis_Iptal_Uzlastirma::uzlastir( 'oid-h' ), $kod . ': yazılmaz' );
		}
		qrms_ssh_http( array( 'callStatus' => new WP_Error( 'http_request_failed', 'x' ) ) );
		qrms_assert_same( false, QRMS_Siparis_Iptal_Uzlastirma::uzlastir( 'oid-ag' ), 'ağ: yazılmaz' );
		qrms_assert_same( array(), $db->satirlar, 'hiç iptal yazılmadı' );

		qrms_assert_same( 'transport', QRMS_Siparis_Iptal_Uzlastirma::oku_sinifi( new WP_Error( 'ag', 'x' ) ), 'ag → transport' );
		qrms_assert_same( 'transport', QRMS_Siparis_Iptal_Uzlastirma::oku_sinifi( new WP_Error( 'limit', 'x' ) ), 'limit → transport' );
		qrms_assert_same( 'auth', QRMS_Siparis_Iptal_Uzlastirma::oku_sinifi( new WP_Error( 'imza', 'x' ) ), 'imza → auth' );
		qrms_assert_same( 'config', QRMS_Siparis_Iptal_Uzlastirma::oku_sinifi( new WP_Error( 'yapilandirma', 'x' ) ), 'yapilandirma → config' );

		$GLOBALS['qrms_test']['http_calls'] = array();
		qrms_ssh_http( array( 'callStatus' => qrms_shm_yanit( 200, array( 'durum' => 'iptal', 'tip' => 'siparis' ) ) ) );
		qrms_assert_same( true, QRMS_Siparis_Iptal_Uzlastirma::uzlastir( 'eski-uuid-1' ), 'eski yol siparişi' );
		qrms_assert_same( 'eski-uuid-1', qrms_ssh_govdeler( 'callStatus' )[0]['callId'], 'callId = order_id' );
		qrms_assert_true( empty( $db->satirlar[0]['masa_no'] ), 'masa bilinmiyorsa boş' );
	}
);

qrms_test(
	'uzlaştırma turu (anahtar, SA yok): servis_hesabi_yok ile kesilmez, adaylar callStatus ile okunur',
	function () {
		$db = qrms_ssh_ortam( false );
		RMA_Siparis_Akisi::cagri_kaydet( 'oid-t', 'qr_sube-k_oid-t_c', '7' );
		$db2 = new class() extends QRMS_SSH_Wpdb {
			public function get_results( $q, $o = null ) {
				return array( array( 'order_id' => 'oid-t', 'ilk_gonderim' => '2026-12-20 10:00:00' ) );
			}
		};
		$GLOBALS['wpdb'] = $db2;
		qrms_ssh_http( array( 'callStatus' => qrms_shm_yanit( 200, array( 'durum' => 'iptal', 'tip' => 'siparis', 'guncellenme' => '2026-12-20T10:20:00Z' ) ) ) );
		$o = QRMS_Siparis_Iptal_Uzlastirma::tur();
		qrms_assert_same( '', $o['kesme'], 'kesme yok' );
		qrms_assert_same( 1, $o['get'], 'bir callStatus' );
		qrms_assert_same( 1, $o['yazilan'], 'iptal yazıldı' );
		qrms_assert_same( 'qr_sube-k_oid-t_c', qrms_ssh_govdeler( 'callStatus' )[0]['callId'], 'saklanan callId' );
		qrms_assert_same( 0, qrms_ssh_sa_istekleri(), 'SA isteği yok' );
		unset( $db );
	}
);

/* =========================================================================
   6) Sepet görünürlük matrisi + metinler
========================================================================= */

qrms_test(
	'sepet matrisi: mod × akış × servis hesabı',
	function () {
		$matris = array(
			// mod, akış, SA → beklenen.
			array( 'anahtar', true, false, true ),
			array( 'anahtar', true, true, true ),
			array( 'anahtar', false, false, false ), // 'wp' modu + SA yok → gizli.
			array( 'anahtar', false, true, true ),
			array( 'servis_hesabi', true, true, true ),
			array( 'servis_hesabi', false, true, true ),
			array( 'yok', false, false, true ), // Bağlanmamış site: eski davranış.
			array( 'yok', true, false, true ),
		);
		foreach ( $matris as $m ) {
			list( $mod, $akis, $sa, $beklenen ) = $m;
			$GLOBALS['qrms_test']['options']    = array();
			$GLOBALS['qrms_test']['transients'] = array();
			if ( 'anahtar' === $mod ) {
				qrms_shm_bagla( $sa );
			} elseif ( $sa ) {
				qrms_shm_sa();
			}
			update_option( 'qmo_siparis_akisi', $akis ? 1 : 0 );
			update_option( 'qmo_sepet_aktif', 1 );
			$etiket = $mod . '/' . ( $akis ? 'akış' : 'wp' ) . '/' . ( $sa ? 'SA' : 'SA-yok' );
			qrms_assert_same( $mod, QMO_Baglanti::mod(), 'mod ' . $etiket );
			qrms_assert_same( $beklenen, qmo_sepet_aktif_mi(), 'sepet ' . $etiket );
			update_option( 'qmo_sepet_aktif', 0 );
			qrms_assert_same( false, qmo_sepet_aktif_mi(), 'ayar kapalı → gizli ' . $etiket );
		}
	}
);

qrms_test(
	'metinler: kaldırma onayındaki sipariş maddesi yalnız \'wp\' modunda; uzlaştırma listeden çıktı; ekran notları; README + sürüm 1.3.3',
	function () {
		$liste = implode( "\n", qmo_sa_gerektiren_ozellikler() );
		qrms_assert_contains( "yalnız 'wp' modunda", $liste, 'sipariş maddesi' );
		qrms_assert_contains( 'Siparişler uygulamada', $liste, 'uygulama modu açıklaması' );
		qrms_assert_true( false === strpos( $liste, 'iptal uzlaştırması' ), 'uzlaştırma artık kapanmıyor' );

		$GLOBALS['qrms_test']['can'] = true;
		qrms_shm_bagla( false );
		update_option( 'qmo_siparis_akisi', 0 );
		ob_start();
		RMA_Siparis_Akisi::render_bolum();
		$h = ob_get_clean();
		qrms_assert_contains( 'servis hesabı gerektirir', $h, "'wp' modunda not" );
		update_option( 'qmo_siparis_akisi', 1 );
		ob_start();
		RMA_Siparis_Akisi::render_bolum();
		$h = ob_get_clean();
		qrms_assert_true( false === strpos( $h, 'servis hesabı gerektirir' ), 'akış açıkken not yok' );
		qrms_assert_contains( "'Siparişler uygulamada'", $h, 'uygulama ayarı anlatılıyor' );

		$adm = file_get_contents( QRMS_PLUGIN_DIR . 'modules/restoran-menu/includes/trait-admin-pages.php' );
		qrms_assert_contains( "sepet müşteriye gösterilmiyor", $adm, 'sepet kartı notu' );
		qrms_assert_contains( 'RMA_Siparis_Akisi::aktif()', $adm, 'not yalnız wp modunda' );

		$readme = file_get_contents( QRMS_PLUGIN_DIR . 'README.md' );
		qrms_assert_contains( '**1.3.3**', $readme, 'sürüm notu' );
		qrms_assert_contains( 'Sipariş akışı → Siparişler uygulamada', $readme, 'kurulum adımı' );
		$ana = file_get_contents( QRMS_PLUGIN_DIR . 'qr-menu-suite.php' );
		qrms_assert_true( (bool) preg_match( '/^ \* Version:\s+(\S+)$/m', $ana, $qrms_sv ) && version_compare( $qrms_sv[1], '1.3.3', '>=' ), 'başlık (≥ 1.3.3)' );
		qrms_assert_contains( "define( 'QRMS_VERSION', '" . $qrms_sv[1] . "' );", $ana, 'sabit = başlık' );
	}
);

/* =========================================================================
   7) Faz C1d (1.3.2): tek son tarih (deadline), kısalan timeout'lar, atlanan adımlar
========================================================================= */

/**
 * Son tarihi B sn sonrasına kurar (sure_baslat'ın yerine; gerçek bütçe 10–25 sn olduğundan
 * testte süreyi kısaltmak için).
 *
 * @param float $b Saniye.
 * @return void
 */
function qrms_ssh_bitis( $b ) {
	$ref = new ReflectionProperty( 'RMA_Siparis_Akisi', 'bitis' );
	$ref->setAccessible( true );
	$ref->setValue( null, microtime( true ) + $b );
	$ref2 = new ReflectionProperty( 'RMA_Siparis_Akisi', 'atlanan' );
	$ref2->setAccessible( true );
	$ref2->setValue( null, array() );
}

/**
 * Gecikmeli sahte uç: istek süresi = min(gecikme, timeout); gecikme > timeout ise zaman aşımı.
 *
 * @param float $gecikme Saniye.
 * @return callable
 */
function qrms_ssh_yavas( $gecikme ) {
	return static function ( $url, $args ) use ( $gecikme ) {
		$t = (float) $args['timeout'];
		usleep( (int) ( min( $gecikme, $t ) * 1e6 ) );
		return $gecikme > $t ? new WP_Error( 'http_request_failed', 'cURL error 28' ) : qrms_shm_yanit( 200, array( 'id' => 'y', 'yeni' => true, 'ok' => true, 'callId' => 'qr_sube-k_x_c' ) );
	};
}

qrms_test(
	'bütçe: sure_baslat toplam bütçeyi 10–25 sn arasına kısar (varsayılan 22); sinirla = min(tavan, kalan−1)',
	function () {
		$_SERVER['REQUEST_TIME_FLOAT'] = microtime( true ) - 100; // Çok eski: başlangıç olarak sayılmaz (>5 sn).
		$kalan = static function ( $v ) {
			$f = static function () use ( $v ) {
				return $v;
			};
			add_filter( 'qmo_siparis_toplam_butce', $f );
			RMA_Siparis_Akisi::sure_baslat();
			unset( $GLOBALS['qrms_test']['actions']['qmo_siparis_toplam_butce'] );
			return RMA_Siparis_Akisi::kalan();
		};
		$k100 = $kalan( 100 );
		qrms_assert_true( abs( $k100 - 25.0 ) < 0.5, '100 → 25 (' . $k100 . ')' );
		qrms_assert_true( abs( $kalan( 1 ) - 10.0 ) < 0.5, '1 → 10' );
		RMA_Siparis_Akisi::sure_baslat();
		qrms_assert_true( abs( RMA_Siparis_Akisi::kalan() - 22.0 ) < 0.5, 'varsayılan 22' );
		qrms_assert_same( 10.0, RMA_Siparis_Akisi::sinirla( 10 ), 'bol bütçede tavan' );
		$_SERVER['REQUEST_TIME_FLOAT'] = microtime( true ) - 2.0; // İstek 2 sn önce başladı: bütçeden düşer.
		RMA_Siparis_Akisi::sure_baslat();
		qrms_assert_true( abs( RMA_Siparis_Akisi::kalan() - 20.0 ) < 0.5, 'istek başlangıcı bütçeye dahil' );
		$_SERVER['REQUEST_TIME_FLOAT'] = microtime( true ) - 100;
		RMA_Siparis_Akisi::sure_baslat();
		qrms_assert_true( RMA_Siparis_Akisi::sinirla( 99 ) < 22.0 && RMA_Siparis_Akisi::sinirla( 99 ) > 20.0, 'tavan büyükse kalan−1' );
		qrms_ssh_bitis( 1.5 );
		qrms_assert_same( 0.0, RMA_Siparis_Akisi::sinirla( 10 ), 'kalan−1 < 1 → çağrı yok' );
		qrms_ssh_bitis( 2.0 );
		qrms_assert_same( false, RMA_Siparis_Akisi::adim_yapilabilir( 'yedek' ), 'kalan < 3 → adım atlanır' );
		qrms_assert_same( array( 'yedek' ), RMA_Siparis_Akisi::atlananlar(), 'atlanan kaydı' );
	}
);

qrms_test(
	'süre tavanı: tüm uçlar asılı (en küçük bütçe 10 sn) → toplam ≤ bütçe+1; kurtarma ve yedek atlanır, uyarılar yazılır, hata yanıtı döner',
	function () {
		$db = qrms_ssh_ortam( false );
		$B  = 10;
		$f  = static function () use ( $B ) {
			return $B;
		};
		add_filter( 'qmo_siparis_toplam_butce', $f );
		$GLOBALS['qrms_test']['http'] = qrms_ssh_yavas( 99 ); // Her uç zaman aşımına kadar bekler.
		$gelen = null;
		add_action(
			'qmo_siparis_sure',
			static function ( $c, $i, $r ) use ( &$gelen ) {
				$gelen = $r;
			},
			10,
			3
		);

		$t0 = microtime( true );
		$s  = qrms_ssh_siparis( 'no ice', 'en' );
		$toplam = microtime( true ) - $t0;
		unset( $GLOBALS['qrms_test']['actions']['qmo_siparis_toplam_butce'] );

		qrms_assert_true( $toplam <= $B + 1, 'toplam süre ≤ bütçe+1 (' . round( $toplam, 2 ) . ' sn)' );
		qrms_assert_same( 500, $s['http'], 'müşteriye genel hata' );
		qrms_assert_same( 0, count( qrms_shm_cagrilar( 'callStatus' ) ), 'kurtarma atlandı' );
		qrms_assert_same( 0, count( qrms_shm_cagrilar( 'createCall' ) ), 'yedek atlandı' );
		qrms_assert_true( in_array( 'kurtarma', $gelen['atlanan'], true ) && in_array( 'yedek', $gelen['atlanan'], true ), 'atlananlar: ' . implode( ',', $gelen['atlanan'] ) );
		$u = get_option( RMA_Siparis_Akisi::OPT_UYARI );
		qrms_assert_true( isset( $u['siparis-hata'] ) && isset( $u['siparis-yedek-atlandi'] ), 'uyarılar yazıldı' );
		qrms_assert_contains( 'doğrulanamadı', $u['siparis-hata']['mesaj'], 'neden metni' );
		qrms_assert_same( 'order_failed', $db->satirlar[0]['event_type'], 'analitik order_failed' );
		qrms_assert_true( $gelen['kalan_ms'] <= 3000, 'kalan bütçe raporlandı (' . $gelen['kalan_ms'] . ' ms)' );
		foreach ( qrms_shm_cagrilar( '' ) as $c ) {
			qrms_assert_true( (float) $c['args']['timeout'] <= 10.0, 'hiçbir timeout 10 sn üstü değil' );
		}
	}
);

qrms_test(
	'süre tavanı: createQrOrder hemen ağ hatası verirse kurtarma ve yedek bütçe içinde çalışır (tek ağ hatası ≤ 22 sn toplam)',
	function () {
		qrms_ssh_ortam( false );
		qrms_ssh_http(
			array(
				'createQrOrder' => new WP_Error( 'http_request_failed', 'cURL error 28' ),
				'callStatus'    => qrms_ssh_yavas( 99 ),
				'createCall'    => qrms_ssh_yavas( 99 ),
			)
		);
		$t0 = microtime( true );
		$s  = qrms_ssh_siparis();
		$toplam = microtime( true ) - $t0;
		qrms_assert_same( 500, $s['http'], 'hata' );
		qrms_assert_true( $toplam <= 4 + 5 + 1, 'kurtarma 4 + yedek 5 sn tavanı (' . round( $toplam, 2 ) . ' sn)' );
		qrms_assert_same( 4.0, (float) qrms_shm_cagrilar( 'callStatus' )[0]['args']['timeout'], 'callStatus 4' );
		qrms_assert_same( 5.0, (float) qrms_shm_cagrilar( 'createCall' )[0]['args']['timeout'], 'createCall 5' );
		$u = (array) get_option( RMA_Siparis_Akisi::OPT_UYARI, array() );
		qrms_assert_true( ! isset( $u['siparis-yedek-atlandi'] ), 'yedek atlanmadı' );
	}
);

qrms_test(
	'süre tavanı: timeout değerleri kalan süreye göre kısalır (çeviri ≤ 3, createQrOrder ≤ 10, callStatus ≤ 4, createCall ≤ 5)',
	function () {
		qrms_ssh_ortam( false );
		qrms_ssh_http(
			array(
				'generativelanguage' => qrms_ssh_gemini( 'buzsuz' ),
				'createQrOrder'      => new WP_Error( 'http_request_failed', 'cURL error 28' ),
				'callStatus'         => qrms_shm_yanit( 200, array( 'durum' => 'yok' ) ),
				'createCall'         => qrms_shm_yanit( 200, array( 'id' => 'y9', 'yeni' => true ) ),
			)
		);
		$temiz = array( array( 'urunAdi' => 'Kola', 'item_id' => 7, 'adet' => 1, 'not' => 'no ice', 'ekstralar' => array() ) );

		// Bol bütçe (22): kendi tavanları.
		RMA_Siparis_Akisi::sure_baslat();
		$nt = qmo_siparis_notlari_cevir( $temiz, 'en' );
		$r  = RMA_Siparis_Akisi::sunucu_siparisi( 'oid-d2', '5', $temiz, $nt, 'en' );
		RMA_Siparis_Akisi::garson_yedegi( '5', 'oid-d2' );
		$t = static function ( $parca ) {
			return (float) qrms_shm_cagrilar( $parca )[0]['args']['timeout'];
		};
		qrms_assert_true( abs( $t( 'generativelanguage' ) - 3.0 ) < 0.01, 'çeviri 3' );
		qrms_assert_same( 10.0, $t( 'createQrOrder' ), 'createQrOrder 10' );
		qrms_assert_same( 4.0, $t( 'callStatus' ), 'callStatus 4' );
		qrms_assert_same( 5.0, $t( 'createCall' ), 'createCall 5' );
		qrms_assert_same( array(), RMA_Siparis_Akisi::atlananlar(), 'atlanan yok' );

		// Dar bütçe (7 sn kalan): her timeout = min(tavan, kalan−1).
		$GLOBALS['qrms_test']['http_calls'] = array();
		qrms_ssh_bitis( 7 );
		RMA_Siparis_Akisi::sunucu_siparisi( 'oid-d3', '5', $temiz, array(), 'en' );
		qrms_assert_true( $t( 'createQrOrder' ) <= 6.0 && $t( 'createQrOrder' ) > 5.0, 'createQrOrder ≈ kalan−1' );
		qrms_assert_true( $t( 'callStatus' ) <= 4.0, 'callStatus ≤ 4' );
		unset( $r );
	}
);

qrms_test(
	'süre tavanı: sipariş yolu ignore_user_abort(true) kurar; \'servis_hesabi\' modu son tarihe tabi değil',
	function () {
		qrms_ssh_ortam( false );
		qrms_ssh_http( array( 'createQrOrder' => qrms_ssh_siparis_ok() ) );
		ignore_user_abort( false );
		qrms_ssh_siparis();
		qrms_assert_same( 1, ignore_user_abort(), 'ignore_user_abort açık' );
		$src = file_get_contents( QRMS_PLUGIN_DIR . 'modules/qr-chatbot/rest-order.php' );
		qrms_assert_contains( '@set_time_limit( 40 )', $src, 'set_time_limit denemesi (sessiz)' );
		qrms_assert_contains( "function_exists( 'set_time_limit' )", $src, 'function_exists koruması' );

		// Eski yol: sure_baslat çağrılmaz (qmo_siparis_isle_govde'de yalnız sunucu yolu dalında).
		$govde = substr( $src, strpos( $src, 'function qmo_siparis_isle_govde' ) );
		qrms_assert_same( 1, substr_count( $src, 'RMA_Siparis_Akisi::sure_baslat()' ), 'tek çağrı noktası' );
		qrms_assert_true( false === strpos( $govde, 'sure_baslat' ), 'eski yol gövdesinde yok' );
	}
);

qrms_test(
	'qmo_siparis_sure kancası: kalan bütçe (kalan_ms) ve atlanan adımlar',
	function () {
		qrms_ssh_ortam( false );
		qrms_ssh_http( array( 'createQrOrder' => qrms_ssh_siparis_ok() ) );
		$gelen = null;
		add_action(
			'qmo_siparis_sure',
			static function ( $c, $i, $r ) use ( &$gelen ) {
				$gelen = $r;
			},
			10,
			3
		);
		qrms_ssh_siparis();
		qrms_assert_true( is_array( $gelen ) && array_key_exists( 'kalan_ms', $gelen ) && array_key_exists( 'atlanan', $gelen ), 'alanlar var' );
		qrms_assert_true( $gelen['kalan_ms'] > 15000 && $gelen['kalan_ms'] <= 22000, 'kalan ≈ 22 sn − kullanılan' );
		qrms_assert_same( array(), $gelen['atlanan'], 'atlanan yok' );
		qrms_assert_true( ! isset( $gelen['anahtar'] ), 'sır yok' );
	}
);
