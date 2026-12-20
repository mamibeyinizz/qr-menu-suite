<?php
/**
 * Çok müşterili hazırlık, Faz A (hijyen) testleri.
 *
 * Yükleyen: tests/test-suite.php — doğrudan çalıştırmayın.
 *
 * Kapsam: call_listele şube süzgeci + indeks fallback'i, boş şubede sorgu yok,
 * call_oku / call_guncelle / bekleyen_cagri_bul şube koruması, qmo_branch_id
 * kaydında branches/{id} doğrulaması, Taşıma'da qmo_ana_site, uninstall.
 * Gerçek ağ/Firestore yok: HTTP taklit edilir.
 *
 * @package QR_Menu_Suite
 */

require_once QRMS_PLUGIN_DIR . 'modules/_qmo-ortak/class-qmo-firestore.php';
require_once QRMS_PLUGIN_DIR . 'modules/_qmo-ortak/firebase-ayarlari.php';
require_once QRMS_PLUGIN_DIR . 'includes/class-tasima.php';

if ( ! function_exists( 'add_settings_error' ) ) {
	/**
	 * Test taklidi: ayar hatalarını toplar.
	 *
	 * @param string $ayar Ayar adı.
	 * @param string $kod  Kod.
	 * @param string $mesaj Mesaj.
	 * @param string $tur  error|warning.
	 * @return void
	 */
	function add_settings_error( $ayar, $kod, $mesaj, $tur = 'error' ) {
		$GLOBALS['qrms_test']['ayar_hatalari'][] = array( $ayar, $kod, $tur );
	}
}

/**
 * Firestore'u hazır duruma getirir (JWT imzalamaya girilmez) ve şube kimliğini yazar.
 *
 * @param string $sube Şube kimliği ('' = tanımsız).
 * @return void
 */
function qrms_ch_hazir( $sube = 'sube-a' ) {
	$GLOBALS['qrms_test']['ayar_hatalari'] = array();
	update_option(
		'qmo_firebase_sa',
		wp_json_encode(
			array(
				'client_email' => 'svc@test-ch.iam.gserviceaccount.com',
				'private_key'  => 'test-anahtar',
				'project_id'   => 'test-ch',
			)
		)
	);
	update_option( 'qmo_branch_id', $sube );
	set_transient( 'qmo_gcp_token_' . substr( md5( QMO_Firestore::SCOPE_DATASTORE ), 0, 12 ), 'test-token', 3500 );
}

/**
 * runQuery yanıtı için Firestore satırı.
 *
 * @param string      $id   Belge kimliği.
 * @param string|null $sube branchId (null = alan yok).
 * @return array
 */
function qrms_ch_satir( $id, $sube ) {
	$alan = array(
		'masaNo'    => array( 'stringValue' => '5' ),
		'tip'       => array( 'stringValue' => 'garson' ),
		'createdAt' => array( 'timestampValue' => '2026-12-20T10:00:00Z' ),
	);
	if ( null !== $sube ) {
		$alan['branchId'] = array( 'stringValue' => $sube );
	}
	return array(
		'document' => array(
			'name'   => "projects/test-ch/databases/(default)/documents/calls/{$id}",
			'fields' => $alan,
		),
	);
}

/**
 * HTTP yanıtı yardımcısı.
 *
 * @param int   $kod  HTTP kodu.
 * @param mixed $govde JSON'a çevrilecek gövde.
 * @return array
 */
function qrms_ch_yanit( $kod, $govde ) {
	return array(
		'response' => array( 'code' => $kod ),
		'body'     => wp_json_encode( $govde ),
	);
}

echo "\nÇok müşterili hazırlık — Faz A (hijyen)\n";

qrms_test(
	'call_listele_sorgusu: şube varsa branchId EQUAL + createdAt aralığı AND ile; yoksa yalnız aralık',
	function () {
		$s = QMO_Firestore::call_listele_sorgusu( '2026-12-20T00:00:00Z', 100, 'sube-a' );
		$w = $s['structuredQuery']['where']['compositeFilter'];
		qrms_assert_same( 'AND', $w['op'], 'AND' );
		qrms_assert_same( 'branchId', $w['filters'][0]['fieldFilter']['field']['fieldPath'], 'branchId alanı' );
		qrms_assert_same( 'EQUAL', $w['filters'][0]['fieldFilter']['op'], 'EQUAL' );
		qrms_assert_same( 'sube-a', $w['filters'][0]['fieldFilter']['value']['stringValue'], 'değer' );
		qrms_assert_same( 'GREATER_THAN_OR_EQUAL', $w['filters'][1]['fieldFilter']['op'], 'createdAt aralığı korunur' );
		qrms_assert_same( 'DESCENDING', $s['structuredQuery']['orderBy'][0]['direction'], 'createdAt DESC' );
		qrms_assert_same( 100, $s['structuredQuery']['limit'], 'limit' );

		$eski = QMO_Firestore::call_listele_sorgusu( '2026-12-20T00:00:00Z', 50, '' );
		qrms_assert_true( isset( $eski['structuredQuery']['where']['fieldFilter'] ), 'şubesiz: tek süzgeç' );
		qrms_assert_true( ! isset( $eski['structuredQuery']['where']['compositeFilter'] ), 'şubesiz: bileşik yok' );
	}
);

qrms_test(
	'call_listele: şube kimliği boşken Firestore\'a SORGU ATILMAZ, boş liste döner',
	function () {
		qrms_ch_hazir( '' );
		$GLOBALS['qrms_test']['http'] = qrms_ch_yanit( 200, array( qrms_ch_satir( 'x1', 'sube-b' ) ) );

		$r = QMO_Firestore::call_listele( array( 'since' => '2026-12-20T00:00:00Z' ) );
		qrms_assert_same( array(), $r, 'boş liste' );
		qrms_assert_same( 0, count( $GLOBALS['qrms_test']['http_calls'] ), 'HTTP isteği yok' );
	}
);

qrms_test(
	'call_listele: sorguya branchId süzgeci girer; yanıttaki başka şube / şubesiz belge savunmayla atılır',
	function () {
		qrms_ch_hazir( 'sube-a' );
		$GLOBALS['qrms_test']['http'] = qrms_ch_yanit(
			200,
			array(
				qrms_ch_satir( 'a1', 'sube-a' ),
				qrms_ch_satir( 'b1', 'sube-b' ),
				qrms_ch_satir( 'n1', null ),
				array( 'readTime' => '2026-12-20T10:00:00Z' ),
			)
		);

		$r = QMO_Firestore::call_listele( array( 'since' => '2026-12-20T00:00:00Z', 'limit' => 50 ) );
		qrms_assert_same( 1, count( $r ), 'yalnız kendi şubesi' );
		qrms_assert_same( 'a1', $r[0]['id'], 'doğru belge' );

		qrms_assert_same( 1, count( $GLOBALS['qrms_test']['http_calls'] ), 'tek istek' );
		$gonderilen = json_decode( $GLOBALS['qrms_test']['http_calls'][0]['args']['body'], true );
		qrms_assert_same(
			'sube-a',
			$gonderilen['structuredQuery']['where']['compositeFilter']['filters'][0]['fieldFilter']['value']['stringValue'],
			'gönderilen sorguda şube süzgeci'
		);
	}
);

qrms_test(
	'call_listele: FAILED_PRECONDITION (indeks yok) → eski sorguya BİR KEZ düşer, uyarı bayrağı kurulur, sonraki çağrı doğrudan eski sorgu',
	function () {
		qrms_ch_hazir( 'sube-a' );
		$sayac = 0;
		$GLOBALS['qrms_test']['http'] = function ( $url, $args ) use ( &$sayac ) {
			++$sayac;
			$g = json_decode( $args['body'], true );
			if ( isset( $g['structuredQuery']['where']['compositeFilter'] ) ) {
				return qrms_ch_yanit( 400, array( array( 'error' => array( 'code' => 400, 'status' => 'FAILED_PRECONDITION', 'message' => 'The query requires an index.' ) ) ) );
			}
			return qrms_ch_yanit( 200, array( qrms_ch_satir( 'a1', 'sube-a' ), qrms_ch_satir( 'b1', 'sube-b' ) ) );
		};

		qrms_assert_true( false === get_transient( QMO_Firestore::INDEKS_EKSIK_TRANSIENT ), 'başta bayrak yok' );

		$r = QMO_Firestore::call_listele( array( 'since' => '2026-12-20T00:00:00Z' ) );
		qrms_assert_same( 2, $sayac, 'yeni sorgu + bir kez eski sorgu' );
		qrms_assert_same( 1, count( $r ), 'eski sorguda da PHP şube süzmesi' );
		qrms_assert_same( 'a1', $r[0]['id'], 'yalnız kendi belgesi' );
		qrms_assert_true( false !== get_transient( QMO_Firestore::INDEKS_EKSIK_TRANSIENT ), 'yönetici uyarı bayrağı kuruldu' );

		$sayac = 0;
		QMO_Firestore::call_listele( array( 'since' => '2026-12-20T00:00:00Z' ) );
		qrms_assert_same( 1, $sayac, 'bayrak sürerken başarısız sorgu tekrarlanmaz' );
	}
);

qrms_test(
	'call_listele: indeks dışı 400/5xx hatası eski sorguya DÜŞMEZ, WP_Error döner',
	function () {
		qrms_ch_hazir( 'sube-a' );
		$GLOBALS['qrms_test']['http'] = qrms_ch_yanit( 400, array( array( 'error' => array( 'status' => 'INVALID_ARGUMENT' ) ) ) );

		$r = QMO_Firestore::call_listele( array( 'since' => '2026-12-20T00:00:00Z' ) );
		qrms_assert_true( is_wp_error( $r ), 'hata' );
		qrms_assert_same( 1, count( $GLOBALS['qrms_test']['http_calls'] ), 'tek istek' );
		qrms_assert_true( false === get_transient( QMO_Firestore::INDEKS_EKSIK_TRANSIENT ), 'bayrak kurulmaz' );
		qrms_assert_true( QMO_Firestore::indeks_eksik_mi( array( 'error' => array( 'status' => 'FAILED_PRECONDITION' ) ) ), 'nesne biçimi' );
		qrms_assert_true( ! QMO_Firestore::indeks_eksik_mi( null ), 'null' );
	}
);

qrms_test(
	'bekleyen_cagri_bul: şube kimliği boşken sorgu atılmaz (WP_Error)',
	function () {
		qrms_ch_hazir( '' );
		$GLOBALS['qrms_test']['http'] = qrms_ch_yanit( 200, array() );

		$r = QMO_Firestore::bekleyen_cagri_bul( '5', 'garson' );
		qrms_assert_true( is_wp_error( $r ), 'WP_Error' );
		qrms_assert_same( 0, count( $GLOBALS['qrms_test']['http_calls'] ), 'HTTP yok' );
	}
);

qrms_test(
	'call_oku: başka şubenin / şubesiz belgesi "bulunamadi" döner; kendi şubesininki okunur',
	function () {
		qrms_ch_hazir( 'sube-a' );

		$GLOBALS['qrms_test']['http'] = qrms_ch_yanit( 200, qrms_ch_satir( 'b1', 'sube-b' )['document'] );
		$r = QMO_Firestore::call_oku( 'b1' );
		qrms_assert_true( is_wp_error( $r ) && 'bulunamadi' === $r->get_error_code(), 'başka şube → yok' );

		$GLOBALS['qrms_test']['http'] = qrms_ch_yanit( 200, qrms_ch_satir( 'n1', null )['document'] );
		$r = QMO_Firestore::call_oku( 'n1' );
		qrms_assert_true( is_wp_error( $r ) && 'bulunamadi' === $r->get_error_code(), 'şubesiz belge → yok' );

		$GLOBALS['qrms_test']['http'] = qrms_ch_yanit( 200, qrms_ch_satir( 'a1', 'sube-a' )['document'] );
		$r = QMO_Firestore::call_oku( 'a1' );
		qrms_assert_true( ! is_wp_error( $r ) && 'a1' === $r['id'], 'kendi şubesi okunur' );
	}
);

qrms_test(
	'call_guncelle: başka şubenin belgesine PATCH atılmaz; kendi şubesine GET + PATCH; doğrulanmış çağrıda yalnız PATCH',
	function () {
		qrms_ch_hazir( 'sube-a' );
		$alanlar = array( 'durum' => array( 'stringValue' => 'onaylandi' ) );

		$GLOBALS['qrms_test']['http'] = qrms_ch_yanit( 200, qrms_ch_satir( 'b1', 'sube-b' )['document'] );
		$r = QMO_Firestore::call_guncelle( 'b1', $alanlar );
		qrms_assert_true( is_wp_error( $r ) && 'bulunamadi' === $r->get_error_code(), 'başka şube → yok' );
		$patch = 0;
		foreach ( $GLOBALS['qrms_test']['http_calls'] as $c ) {
			if ( isset( $c['args']['method'] ) && 'PATCH' === $c['args']['method'] ) {
				++$patch;
			}
		}
		qrms_assert_same( 0, $patch, 'PATCH yok' );

		$GLOBALS['qrms_test']['http_calls'] = array();
		$GLOBALS['qrms_test']['http']       = qrms_ch_yanit( 200, qrms_ch_satir( 'a1', 'sube-a' )['document'] );
		qrms_assert_same( true, QMO_Firestore::call_guncelle( 'a1', $alanlar ), 'kendi şubesi güncellenir' );
		qrms_assert_same( 2, count( $GLOBALS['qrms_test']['http_calls'] ), 'GET + PATCH' );

		$GLOBALS['qrms_test']['http_calls'] = array();
		qrms_assert_same( true, QMO_Firestore::call_guncelle( 'a1', $alanlar, true ), 'doğrulanmış çağrı' );
		qrms_assert_same( 1, count( $GLOBALS['qrms_test']['http_calls'] ), 'yalnız PATCH' );
	}
);

qrms_test(
	'qmo_sube_kimligi_temizle: 404 → kaydedilmez + hata; 200 → kaydedilir; ağ/izin hatası → kaydedilir + uyarı',
	function () {
		qrms_ch_hazir( 'eski-sube' );

		// 404.
		$GLOBALS['qrms_test']['http'] = qrms_ch_yanit( 404, array( 'error' => array( 'status' => 'NOT_FOUND' ) ) );
		qrms_assert_same( 'eski-sube', qmo_sube_kimligi_temizle( 'yok-sube' ), '404: eski değer korunur' );
		qrms_assert_same( 'error', $GLOBALS['qrms_test']['ayar_hatalari'][0][2], '404: hata mesajı' );
		qrms_assert_true( false !== strpos( $GLOBALS['qrms_test']['http_calls'][0]['url'], '/documents/branches/yok-sube' ), 'branches/{id} GET' );

		// 200.
		$GLOBALS['qrms_test']['ayar_hatalari'] = array();
		$GLOBALS['qrms_test']['http']          = qrms_ch_yanit( 200, array( 'name' => 'x', 'fields' => array() ) );
		qrms_assert_same( 'yeni-sube', qmo_sube_kimligi_temizle( ' yeni-sube ' ), '200: yeni değer' );
		qrms_assert_same( array(), $GLOBALS['qrms_test']['ayar_hatalari'], '200: uyarı yok' );

		// 403 (izin) ve ağ hatası: doğrulanamadı → kaydet + uyarı.
		foreach ( array( qrms_ch_yanit( 403, array() ), new WP_Error( 'http_request_failed', 'cURL error 28' ) ) as $yanit ) {
			$GLOBALS['qrms_test']['ayar_hatalari'] = array();
			$GLOBALS['qrms_test']['http']          = $yanit;
			qrms_assert_same( 'baska-sube', qmo_sube_kimligi_temizle( 'baska-sube' ), 'doğrulanamadı: kaydedilir' );
			qrms_assert_same( 'warning', $GLOBALS['qrms_test']['ayar_hatalari'][0][2], 'doğrulanamadı uyarısı' );
		}

		// Servis hesabı yok: doğrulanamadı.
		delete_option( 'qmo_firebase_sa' );
		$GLOBALS['qrms_test']['ayar_hatalari'] = array();
		qrms_assert_same( 'sa-yok-sube', qmo_sube_kimligi_temizle( 'sa-yok-sube' ), 'SA yok: kaydedilir' );
		qrms_assert_same( 'warning', $GLOBALS['qrms_test']['ayar_hatalari'][0][2], 'SA yok: uyarı' );
	}
);

qrms_test(
	'qmo_sube_kimligi_temizle: boş değer ve değişmemiş değer ağa çıkmaz; geçersiz kimlik (/) 404 gibi reddedilir',
	function () {
		qrms_ch_hazir( 'sube-a' );
		$GLOBALS['qrms_test']['http'] = qrms_ch_yanit( 404, array() );

		qrms_assert_same( '', qmo_sube_kimligi_temizle( '' ), 'boş: temizleme' );
		qrms_assert_same( 'sube-a', qmo_sube_kimligi_temizle( 'sube-a' ), 'değişmedi' );
		qrms_assert_same( 0, count( $GLOBALS['qrms_test']['http_calls'] ), 'HTTP yok' );

		qrms_assert_same( 'sube-a', qmo_sube_kimligi_temizle( 'a/b' ), 'eğik çizgili kimlik reddedilir' );
		qrms_assert_same( 0, count( $GLOBALS['qrms_test']['http_calls'] ), 'bunun için de HTTP yok' );
		qrms_assert_same( 'error', $GLOBALS['qrms_test']['ayar_hatalari'][0][2], 'hata gösterilir' );
	}
);

qrms_test(
	'şube kaydı: iki ekran tek kayıt grubunu ve tek doğrulama fonksiyonunu kullanır; SA önce kaydedilir; QRSERVIS_BRANCH_ID varsa form salt bilgi',
	function () {
		$ortak = file_get_contents( QRMS_PLUGIN_DIR . 'modules/_qmo-ortak/firebase-ayarlari.php' );
		$bot   = file_get_contents( QRMS_PLUGIN_DIR . 'modules/qr-chatbot/includes/admin/admin-sayfa.php' );

		qrms_assert_contains( "'sanitize_callback' => 'qmo_sube_kimligi_temizle'", $ortak, 'qmo_branch_id doğrulayıcıya bağlı' );
		qrms_assert_true( strpos( $ortak, "'qmo_firebase_sa',\n\t\t\tarray(" ) < strpos( $ortak, "'qmo_branch_id',\n\t\t\tarray(" ), 'SA, şubeden önce kaydedilir' );
		qrms_assert_contains( 'QMO_FIREBASE_AYAR_GRUBU', $bot, 'chatbot ekranı aynı grubu kullanır' );
		qrms_assert_contains( "defined( 'QRSERVIS_BRANCH_ID' )", $ortak, 'ortak form: sabit bilgisi' );
		qrms_assert_contains( "defined( 'QRSERVIS_BRANCH_ID' )", $bot, 'chatbot formu: sabit bilgisi' );
		qrms_assert_true( false === strpos( $bot, "register_setting( \$grup,\n\t\t\t'qmo_branch_id'" ), 'chatbot kendi kaydını yapmaz' );
	}
);

qrms_test(
	'Taşıma: qmo_ana_site izin listesinde değil, deny listesinde (ana site paketi şube sitesinde /create-user açmaz)',
	function () {
		qrms_assert_same( false, QRMS_Tasima::secenek_izinli( 'qmo_ana_site' ), 'qmo_ana_site taşınmaz' );
		qrms_assert_same( true, QRMS_Tasima::secenek_izinli( 'qmo_sepet_aktif' ), 'komşu izinli ayar etkilenmedi' );
		qrms_assert_same( true, QRMS_Tasima::secenek_izinli( 'qmo_chatbot_banned_words' ), 'qmo_chatbot_ önekli ayar etkilenmedi' );
	}
);

qrms_test(
	'uninstall.php: qr_masa_hmac_key silinir; eski ad da silinmeye devam eder',
	function () {
		$kald = file_get_contents( QRMS_PLUGIN_DIR . 'uninstall.php' );
		qrms_assert_contains( "'qr_masa_hmac_key'", $kald, 'gerçek HMAC anahtarı' );
		qrms_assert_contains( "'qmo_oturum_anahtar'", $kald, 'eski ad korunur' );
		qrms_assert_same( QMO_Oturum::OPT_KEY, 'qr_masa_hmac_key', 'sabitle uyumlu' );
	}
);
