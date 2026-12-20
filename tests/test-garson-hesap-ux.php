<?php
/**
 * Garson Çağır / Hesap İste — interaction/state UX revizyonu (V1) testleri.
 *
 * Kapsam: qmo_cagri_gonder() yanıt şekli (additive 'cooldown' alanı),
 * buttons.js state makinesi (idle/loading/success, çift tıklama koruması,
 * erişilebilirlik, hata kurtarma) ve i18n köprüsü.
 *
 * NEDEN ÇOĞU KONTROL KAYNAK METNİ ÜZERİNDEN: qmo_cagri_gonder() (ve onun
 * çağırdığı qmo_oturum_zorla()/qmo_nonce_dogrula()) her erken-dönüş
 * dalında wp_send_json_error() çağırır ama ARDINDAN return/exit YOKTUR —
 * gerçek WordPress'te bunu wp_die() durdurur, bu stub ortamı durdurmaz
 * (bkz. test-ajax-403-status.php dosya başlığı ve test-chatbot.php'deki
 * "canlı sohbet AJAX uçları" testi — aynı fonksiyon AYNI nedenle sadece
 * kaynak metinden doğrulanıyor). Bu yüzden 403/429/503/500 dalları kaynak
 * metniyle doğrulanır; yalnızca HİÇBİR erken-dönüş dalının tetiklenmediği
 * mutlu yol (nonce+oturum+Firestore hazır+hız sınırı içinde) gerçek
 * çalıştırmayla test edilir — o yolda wp_send_json_success() zaten TEK
 * çağrılan wp_send_json'dur.
 *
 * Yükleyen: tests/test-suite.php — doğrudan çalıştırmayın.
 *
 * @package QR_Menu_Suite
 */

require_once QRMS_PLUGIN_DIR . 'modules/_qmo-ortak/class-qmo-firestore.php';
require_once QRMS_PLUGIN_DIR . 'modules/qr-chatbot/ajax-waiter-bill.php';
require_once QRMS_PLUGIN_DIR . 'modules/_qmo-ortak/assets.php';
require_once QRMS_PLUGIN_DIR . 'modules/qr-chatbot/includes/shortcode-buttons.php';

echo "\nGarson Çağır / Hesap İste — UX state revizyonu\n";

/**
 * QRMS_Analitik::kaydet()'in $wpdb->insert() çağrısını yakalayan minimal
 * stub — test-ajax-403-status.php'deki aynı desen (ör.
 * QRMS_Ajax403_Reward_Wpdb). Gerçek bir tablo/DB gerektirmez; qmo_cagri_gonder
 * başarı yolunda hâlâ qmo_analitik_yaz() çağırdığını KANITLAMAK için kullanılır.
 */
if ( ! class_exists( 'QRMS_GH_Wpdb' ) ) {
	class QRMS_GH_Wpdb {
		public $prefix  = 'wp_';
		public $inserts = array();

		public function insert( $table, $data, $format = null ) {
			$this->inserts[] = array( 'table' => $table, 'data' => $data );
			return 1;
		}
	}
}

/**
 * @return QRMS_GH_Wpdb
 */
function qrms_gh_wpdb() {
	$GLOBALS['wpdb'] = new QRMS_GH_Wpdb();
	return $GLOBALS['wpdb'];
}

/**
 * Firestore'u "hazır" duruma getirir ve calls koleksiyonuna yazımı taklit
 * eder (test-servis-paneli.php'deki desenle aynı: access_token() önce
 * transient'e bakar, gerçek JWT imzalamaya hiç girilmez).
 *
 * @param string $proje Firebase proje kimliği.
 * @return void
 */
function qrms_gh_firestore_hazir( $proje = 'test-gh-proj' ) {
	// Şube kimliği olmadan Firestore sorgusu atılmaz (bekleyen_cagri_bul / call_listele).
	update_option( 'qmo_branch_id', 'sube-gh' );
	update_option(
		'qmo_firebase_sa',
		wp_json_encode(
			array(
				'client_email' => 'svc@test-gh-proj.iam.gserviceaccount.com',
				'private_key'  => 'test-anahtar',
				'project_id'   => $proje,
			)
		)
	);
	set_transient(
		'qmo_gcp_token_' . substr( md5( QMO_Firestore::SCOPE_DATASTORE ), 0, 12 ),
		'test-token',
		3500
	);

	// Tekilleştirme sorgusu (documents:runQuery) ve durum ucunun belge okuması
	// senaryoya göre taklit edilir; varsayılan: bekleyen çağrı YOK, belge YOK.
	$GLOBALS['qrms_gh_sorgu'] = 'bos';
	$GLOBALS['qrms_gh_belge'] = null;

	$GLOBALS['qrms_test']['http'] = function ( $url ) use ( $proje ) {
		if ( false !== strpos( $url, "/{$proje}/databases/(default)/documents:runQuery" ) ) {
			$sorgu = $GLOBALS['qrms_gh_sorgu'];
			if ( 'hata' === $sorgu ) {
				return new WP_Error( 'zaman_asimi', 'mock: sorgu zaman aşımı' );
			}
			if ( 'bos' === $sorgu ) {
				return array(
					'response' => array( 'code' => 200 ),
					'body'     => wp_json_encode( array( array( 'readTime' => '2026-12-20T10:00:00Z' ) ) ),
				);
			}
			return array(
				'response' => array( 'code' => 200 ),
				'body'     => wp_json_encode(
					array( array( 'document' => qrms_gh_belge_json( $proje, $sorgu['id'], $sorgu ) ) )
				),
			);
		}
		if ( preg_match( "#/{$proje}/databases/\\(default\\)/documents/calls/([A-Za-z0-9_-]+)$#", $url, $m ) ) {
			$belge = $GLOBALS['qrms_gh_belge'];
			if ( 'hata' === $belge ) {
				return new WP_Error( 'zaman_asimi', 'mock: okuma zaman aşımı' );
			}
			if ( ! is_array( $belge ) ) {
				return array( 'response' => array( 'code' => 404 ), 'body' => '{}' );
			}
			return array(
				'response' => array( 'code' => 200 ),
				'body'     => wp_json_encode( qrms_gh_belge_json( $proje, $m[1], $belge ) ),
			);
		}
		if ( false !== strpos( $url, "/{$proje}/databases/(default)/documents/calls" ) ) {
			return array(
				'response' => array( 'code' => 200 ),
				'body'     => wp_json_encode(
					array( 'name' => "projects/{$proje}/databases/(default)/documents/calls/T1" )
				),
			);
		}
		return new WP_Error( 'beklenmeyen_url', 'mock kapsamı dışı: ' . $url );
	};
}

/**
 * Firestore REST biçiminde çağrı belgesi üretir.
 *
 * @param string $proje  Proje kimliği.
 * @param string $id     Belge kimliği.
 * @param array  $alanlar masa, tip, durum, olusturma (ISO), sube (isteğe bağlı).
 * @return array
 */
function qrms_gh_belge_json( $proje, $id, $alanlar ) {
	return array(
		'name'   => "projects/{$proje}/databases/(default)/documents/calls/{$id}",
		'fields' => array(
			'branchId'  => array( 'stringValue' => isset( $alanlar['sube'] ) ? $alanlar['sube'] : QMO_Firestore::branch_id() ),
			'masaNo'    => array( 'stringValue' => $alanlar['masa'] ),
			'tip'       => array( 'stringValue' => $alanlar['tip'] ),
			'durum'     => array( 'stringValue' => $alanlar['durum'] ),
			'createdAt' => array( 'timestampValue' => $alanlar['olusturma'] ),
		),
	);
}

/**
 * Bu testte yapılan HTTP isteklerinden yalnızca çağrı BELGESİ YAZIMLARINI sayar
 * (sorgu / okuma hariç).
 *
 * @return array
 */
function qrms_gh_yazimlar() {
	$yaz = array();
	foreach ( $GLOBALS['qrms_test']['http_calls'] as $c ) {
		if ( false === strpos( $c['url'], ':runQuery' ) && ! preg_match( '#/documents/calls/[A-Za-z0-9_-]+$#', $c['url'] ) ) {
			$yaz[] = $c;
		}
	}
	return $yaz;
}

/**
 * Geçerli bir masa oturumu + nonce POST alanı kurar.
 *
 * @param string $masa Masa slug'ı.
 * @return void
 */
function qrms_gh_oturum_kur( $masa ) {
	$GLOBALS['qrms_test']['options'][ QMO_Oturum::OPT_KEY ] = 'test-hmac-anahtari-garson-hesap-ux-icin-yeterince-uzun';
	$_COOKIE[ QMO_Oturum::COOKIE ] = QMO_Oturum::token_uret( $masa );
	$_POST['nonce'] = wp_create_nonce( QMO_NONCE_ACTION );
}

/* =========================================================================
   1) Backend — mutlu yol + additive 'cooldown' metadata
========================================================================= */

qrms_test(
	'garson çağrısı başarılı: nonce+oturum+Firestore hazırsa success + cooldown döner',
	function () {
		qrms_gh_oturum_kur( 'masa-201' );
		qrms_gh_firestore_hazir();
		$wpdb = qrms_gh_wpdb();

		qmo_ajax_garson_cagir();

		$json = $GLOBALS['qrms_test']['json'];
		qrms_assert_true( $json['success'], 'başarılı' );
		qrms_assert_same( 60, $json['data']['cooldown'], 'öntanımlı 60sn hız sınırı penceresi yanıta yansır' );
		qrms_assert_true( ! empty( $json['data']['mesaj'] ), 'frontend alanı (res.data.mesaj) korunur' );
		qrms_assert_true( ! empty( $json['data']['msg'] ), 'frontend alanı (res.data.msg) korunur' );

		qrms_assert_same( 1, count( qrms_gh_yazimlar() ), 'tek Firestore yazım isteği' );
		qrms_assert_same( 2, count( $GLOBALS['qrms_test']['http_calls'] ), 'toplam 2 istek: 1 tekilleştirme sorgusu + 1 yazım' );
		$govde = qrms_gh_yazimlar()[0]['args']['body'];
		qrms_assert_same( 'T1', $json['data']['cagriId'], 'yanıt oluşturulan çağrının kimliğini taşır' );
		qrms_assert_same( false, $json['data']['mevcut'], 'yeni çağrı: mevcut=false' );
		qrms_assert_same( 'masa-201', $json['data']['masa'], 'yanıt oturumdaki masayı taşır (ön yüz kayıt anahtarı)' );
		qrms_assert_true( false !== strpos( $govde, '"masaNo":{"stringValue":"masa-201"}' ), 'masa oturumdan Firestore\'a yazıldı' );
		qrms_assert_true( false !== strpos( $govde, '"tip":{"stringValue":"garson"}' ), 'tip garson' );

		// Analitik: mevcut event kaydı bozulmadı (event_type/masa_no doğru).
		qrms_assert_same( 1, count( $wpdb->inserts ), 'tam olarak bir analitik satırı yazıldı' );
		qrms_assert_same( 'waiter_call', $wpdb->inserts[0]['data']['event_type'], 'garson çağrısı waiter_call olarak kaydedilir' );
		qrms_assert_same( 'masa-201', $wpdb->inserts[0]['data']['masa_no'], 'analitik satırı doğru masaya bağlanır' );
	}
);

qrms_test(
	'hesap isteği başarılı: cooldown döner, Firestore\'a tip=hesap yazılır, analitik bill_request olarak kaydedilir',
	function () {
		qrms_gh_oturum_kur( 'masa-202' );
		qrms_gh_firestore_hazir();
		$wpdb = qrms_gh_wpdb();

		qmo_ajax_hesap_iste();

		$json = $GLOBALS['qrms_test']['json'];
		qrms_assert_true( $json['success'], 'başarılı' );
		qrms_assert_same( 180, $json['data']['cooldown'], 'hesap için öntanımlı pencere garsondan uzun (180sn) — bkz. FIX #3' );

		$govde = qrms_gh_yazimlar()[0]['args']['body'];
		qrms_assert_true( false !== strpos( $govde, '"tip":{"stringValue":"hesap"}' ), 'tip hesap' );

		qrms_assert_same( 1, count( $wpdb->inserts ), 'tam olarak bir analitik satırı yazıldı' );
		qrms_assert_same( 'bill_request', $wpdb->inserts[0]['data']['event_type'], 'hesap isteği bill_request olarak kaydedilir' );
	}
);

qrms_test(
	'qmo_cagri_bekleme filtresi cooldown\'ı değiştirirse yanıta yansır (backward-compatible additive alan)',
	function () {
		qrms_gh_oturum_kur( 'masa-203' );
		qrms_gh_firestore_hazir();
		qrms_gh_wpdb();

		$filtre = function ( $saniye, $tip ) {
			return 'garson' === $tip ? 15 : $saniye;
		};
		add_filter( 'qmo_cagri_bekleme', $filtre, 10, 2 );

		qmo_ajax_garson_cagir();

		// qrms_reset() her qrms_test() başında action/filter defterini
		// temizler; bu yüzden burada remove_filter() gerekmez (stub'da yok).
		qrms_assert_same( 15, $GLOBALS['qrms_test']['json']['data']['cooldown'], 'filtrelenmiş pencere yanıta yansır' );
	}
);

qrms_test(
	'FIX #3: hesap ve garson öntanımlı cooldown\'ları FARKLI (garson 60sn korunur, hesap 180sn\'e çıkar), her ikisi de qmo_cagri_bekleme ile override edilebilir kalır',
	function () {
		qrms_gh_oturum_kur( 'masa-204' );
		qrms_gh_firestore_hazir();
		qrms_gh_wpdb();
		qmo_ajax_garson_cagir();
		$garsonCooldown = $GLOBALS['qrms_test']['json']['data']['cooldown'];

		qrms_gh_oturum_kur( 'masa-205' );
		qrms_gh_firestore_hazir();
		qrms_gh_wpdb();
		qmo_ajax_hesap_iste();
		$hesapCooldown = $GLOBALS['qrms_test']['json']['data']['cooldown'];

		qrms_assert_same( 60, $garsonCooldown, 'garsonun mevcut rate-limit davranışı DEĞİŞMEDİ' );
		qrms_assert_same( 180, $hesapCooldown, 'hesap için UX cooldown\'ı garsondan uzun' );
		qrms_assert_true( $hesapCooldown > $garsonCooldown, 'hesap süresi garsondan gerçekten uzun' );

		// Aynı filtre mekanizması hâlâ HER İKİ tipi de override edebilir —
		// yeni bir sistem icat edilmedi, sadece varsayılan değişti.
		qrms_gh_oturum_kur( 'masa-206' );
		qrms_gh_firestore_hazir();
		qrms_gh_wpdb();
		$ozelFiltre = function ( $saniye, $tip ) {
			return 'hesap' === $tip ? 30 : $saniye;
		};
		add_filter( 'qmo_cagri_bekleme', $ozelFiltre, 10, 2 );
		qmo_ajax_hesap_iste();
		qrms_assert_same( 30, $GLOBALS['qrms_test']['json']['data']['cooldown'], 'operatör filtreyle yeni varsayılanı da ezebilir' );
	}
);

/* =========================================================================
   2) Backend — hız sınırı primitifi (qmo_hiz_siniri) izole testi
      (qmo_cagri_gonder'in 429 dalı wp_die() gerektirdiği için tam çalıştırma
      ile test edilemez — bkz. dosya başlığı; primitif kendisi saf bir
      fonksiyondur ve doğrudan test edilebilir.)
========================================================================= */

qrms_test(
	'qmo_hiz_siniri: aynı anahtar+masa için pencere içinde ikinci çağrı reddedilir',
	function () {
		qrms_assert_true( qmo_hiz_siniri( 'cagri_test_gh', 'masa-300', 60 ), 'ilk çağrıya izin var' );
		qrms_assert_false( qmo_hiz_siniri( 'cagri_test_gh', 'masa-300', 60 ), 'aynı pencerede ikinci çağrı reddedilir' );
	}
);

qrms_test(
	'qmo_hiz_siniri: farklı masa aynı anahtarla çakışmaz (masa+IP bazlı)',
	function () {
		qrms_assert_true( qmo_hiz_siniri( 'cagri_test_gh2', 'masa-301', 60 ), 'masa-301 ilk çağrı' );
		qrms_assert_true( qmo_hiz_siniri( 'cagri_test_gh2', 'masa-302', 60 ), 'masa-302 bağımsız pencere' );
	}
);

/* =========================================================================
   3) Backend — kaynak metni doğrulaması: nonce/oturum/hız sınırı/analitik
      sırası ve mesajları DEĞİŞMEDİ (bkz. dosya başlığı — 403/429/503/500
      dalları wp_die() gerektirir, tam çalıştırma ile test edilemez).
========================================================================= */

qrms_test(
	'qmo_cagri_gonder: oturum zorlama, masa kaynağı, hız sınırı ve analitik sırası korunuyor',
	function () {
		$php = file_get_contents( QRMS_PLUGIN_DIR . 'modules/qr-chatbot/ajax-waiter-bill.php' );

		qrms_assert_contains( '$sess = qmo_oturum_zorla();', $php, 'nonce+oturum zorlanır' );
		qrms_assert_contains( "\$masa = \$sess['masa'];", $php, 'masa DOĞRULANMIŞ oturumdan okunur' );
		qrms_assert_contains( "qmo_hiz_siniri( 'cagri_' . \$tip, \$masa, \$saniye )", $php, 'masa+IP hız sınırı korunur' );
		qrms_assert_contains(
			"apply_filters( 'qmo_cagri_bekleme', ( 'hesap' === \$tip ? 180 : 60 ), \$tip )",
			$php,
			'FIX #3: aynı filtre mekanizması, tip bazlı yeni varsayılan (garson 60 korunur, hesap 180)'
		);
		qrms_assert_contains(
			"wp_send_json_error( array( 'msg' => qmo_ceviri_chat( __( 'Çağrınız iletildi, lütfen bekleyin.', 'qrms' ) ) ), 429 )",
			$php,
			'429 mesajı ve durum kodu değişmedi'
		);
		qrms_assert_contains(
			"'event_type' => ( 'hesap' === \$tip ) ? 'bill_request' : 'waiter_call'",
			$php,
			'analitik olay tipleri değişmedi'
		);

		qrms_assert_true(
			strpos( $php, 'qmo_analitik_yaz(' ) < strpos( $php, 'qmo_db_serbest_birak()' ),
			'analitik, hız sınırına takılmayan çağrılar için hâlâ DB serbest bırakmadan ÖNCE yazılır'
		);
		qrms_assert_true(
			strpos( $php, "if ( ! qmo_hiz_siniri" ) < strpos( $php, 'qmo_analitik_yaz(' ),
			'hız sınırına takılan çağrılar analitik sayacını şişirmez (kontrol önce)'
		);

		qrms_assert_contains( "'cooldown' => \$saniye", $php, 'yeni additive alan: gerçek hız sınırı penceresi yanıta eklendi' );
		qrms_assert_contains( "'msg'      => qmo_ceviri_chat( __( 'İletildi', 'qrms' ) )", $php, 'mevcut msg alanı korunur' );
		qrms_assert_contains( "'mesaj'    => qmo_ceviri_chat( __( 'Talep alındı.', 'qrms' ) )", $php, 'mevcut mesaj alanı korunur' );
	}
);

/* =========================================================================
   4) Frontend (buttons.js) — state makinesi kaynak doğrulaması
========================================================================= */

qrms_test(
	'buttons.js: tek merkezi durum fonksiyonu var; loading disabled+aria-busy uygular',
	function () {
		$js = file_get_contents( QRMS_PLUGIN_DIR . 'modules/qr-chatbot/assets/js/buttons.js' );

		qrms_assert_contains( 'function durumUygula(', $js, 'tek merkezi state fonksiyonu' );
		qrms_assert_contains( "btn.setAttribute( 'aria-busy', 'true' )", $js, 'loading aria-busy=true' );
		qrms_assert_true(
			(bool) preg_match( "/btn\\.classList\\.add\\(\\s*'is-disabled'/", $js ),
			'loading mevcut is-disabled sınıfını kullanır (yeni paralel sınıf yok; is-loading yalnızca spinner için eklenir)'
		);
	}
);

qrms_test(
	'FIX #1: buttons.js etiket span\'ini SINIFLA seçer (ikon span\'ini ezmez); shortcode ve HFB markup\'ı bu sınıfı taşır',
	function () {
		$js       = file_get_contents( QRMS_PLUGIN_DIR . 'modules/qr-chatbot/assets/js/buttons.js' );
		$shortcode = file_get_contents( QRMS_PLUGIN_DIR . 'modules/qr-chatbot/includes/shortcode-buttons.php' );
		$hfb      = file_get_contents( QRMS_PLUGIN_DIR . 'modules/header-footer-builder/includes/trait-frontend.php' );

		qrms_assert_contains(
			"var span = btn.querySelector( '.qmo-cagri-etiket' );",
			$js,
			'seçici artık isimsiz \'span\' değil, açık .qmo-cagri-etiket class\'ı — ikon span\'i (qmo-cagri-ikon) artık asla eşleşmez'
		);
		qrms_assert_false( false !== strpos( $js, "querySelector( 'span' )" ), 'isimsiz/belirsiz span seçici kalmadı' );
		qrms_assert_false(
			(bool) preg_match( '/querySelector\\(\\s*[\'"]span:(last-of-type|not|first)/', $js ),
			':last-of-type / :not gibi kırılgan CSS seçici hilesi kullanılmadı — açık class kullanılıyor'
		);

		// shortcode-buttons.php: ikon VE etiket ayrı class'lara sahip, ikisi de span ama artık birbirinden ayırt edilebilir.
		qrms_assert_contains( 'class="qmo-cagri-ikon"', $shortcode, 'ikon span\'i kendi class\'ında kalır' );
		qrms_assert_same(
			2,
			substr_count( $shortcode, 'class="qmo-cagri-etiket"' ),
			'iki buton (garson+hesap), her birinde tam bir etiket span\'i'
		);

		// HFB footer: ikon <svg> (span değil), tek span'e de AYNI class eklendi —
		// böylece JS'in tek seçicisi iki farklı markup şeklinde de çalışır.
		qrms_assert_same(
			2,
			substr_count( $hfb, "<span class=\"qmo-cagri-etiket\">" ),
			'HFB\'nin iki butonunda da (garson+hesap) etiket span\'i aynı class\'ı taşır'
		);
	}
);

qrms_test(
	'FIX #1 (gerçek render): qmo_cagri_butonlari_html() ürettiği GERÇEK HTML\'de ikon ve etiket ayrı elemanlar, ikon metni bozulmuyor',
	function () {
		$GLOBALS['qrms_test']['options'][ QMO_Oturum::OPT_KEY ] = 'test-hmac-anahtari-garson-hesap-ux-icin-yeterince-uzun';
		$_COOKIE[ QMO_Oturum::COOKIE ] = QMO_Oturum::token_uret( 'masa-210' );

		$html = qmo_cagri_butonlari_html( 'ikili' );

		qrms_assert_true( '' !== $html, 'oturum geçerliyken buton HTML\'i üretilir' );
		qrms_assert_same( 2, substr_count( $html, 'qmo-cagri-ikon' ), 'iki ikon span\'i (garson🛎️ + hesap🧾)' );
		qrms_assert_same( 2, substr_count( $html, 'qmo-cagri-etiket' ), 'iki etiket span\'i' );
		// Emoji hâlâ SADECE ikon span'inin içinde — etiket span'i emoji taşımaz,
		// yani JS ileride etiketi güncellediğinde ikonun kendisine dokunmaz.
		qrms_assert_true(
			(bool) preg_match( '/<span class="qmo-cagri-ikon"[^>]*>\x{1F6CE}\x{FE0F}<\/span>\s*<span class="qmo-cagri-etiket">Garson Çağır<\/span>/u', $html ),
			'garson: ikon span\'i emoji taşır, HEMEN ARDINDAN ayrı etiket span\'i metni taşır'
		);
		qrms_assert_true(
			(bool) preg_match( '/<span class="qmo-cagri-ikon"[^>]*>\x{1F9FE}<\/span>\s*<span class="qmo-cagri-etiket">Hesap İste<\/span>/u', $html ),
			'hesap: aynı yapı'
		);
	}
);

qrms_test(
	'buttons.js: loading sırasında çift tıklama/rapid-click korumalı (disabled kontrolü + native disabled attribute)',
	function () {
		$js = file_get_contents( QRMS_PLUGIN_DIR . 'modules/qr-chatbot/assets/js/buttons.js' );

		qrms_assert_contains( "if ( ! btn || btn.disabled ) {\n\t\t\treturn;\n\t\t}", $js, 'zaten kilitli butonda handler erken çıkar' );
		qrms_assert_contains( "durumUygula( btn, 'loading'", $js, 'tıklamada hemen loading uygulanır (disabled=true burada olur)' );
	}
);

qrms_test(
	'buttons.js: başarı state\'i doğrudan buton üzerinde görünür (is-success + metin), cooldown backend süresiyle senkron başlar',
	function () {
		$js = file_get_contents( QRMS_PLUGIN_DIR . 'modules/qr-chatbot/assets/js/buttons.js' );

		qrms_assert_contains( "durumUygula( btn, 'success'", $js, 'başarıda buton state\'i güncellenir' );
		qrms_assert_contains( "btn.classList.add( 'is-success' )", $js, 'mevcut is-success sınıfı kullanılır' );
		qrms_assert_contains( "garsonCagrildiBtn", $js, 'garson için "✓ Garson Çağrıldı" metni' );
		qrms_assert_contains( "hesapIstendiBtn", $js, 'hesap için "✓ Hesap İstendi" metni' );
		qrms_assert_contains( 'function cooldownBaslat(', $js, 'cooldown zamanlayıcısı merkezi fonksiyon' );
		qrms_assert_contains( 'cooldownBaslat( btn, yanit.data && yanit.data.cooldown )', $js, 'backend cooldown metadata\'sı okunur' );
		qrms_assert_contains( 'COOLDOWN_YEDEK_SN = 60', $js, 'sunucu cooldown göndermezse aynı öntanımlı pencereye düşer' );
	}
);

qrms_test(
	'FIX #2: success metinleri kısaltıldı (mobil 320px\'te gerçek Chromium ölçümünde butonun kendi kutusunu taşıyordu)',
	function () {
		$js = file_get_contents( QRMS_PLUGIN_DIR . 'modules/qr-chatbot/assets/js/buttons.js' );

		qrms_assert_contains( "metin( 'garsonCagrildiBtn', '✓ Çağrıldı' )", $js, 'garson success yedek metni kısaltıldı' );
		qrms_assert_contains( "metin( 'hesapIstendiBtn', '✓ İstendi' )", $js, 'hesap success yedek metni kısaltıldı' );
		qrms_assert_false( false !== strpos( $js, '✓ Garson Çağrıldı' ), 'eski uzun metin JS\'de kalmadı' );
		qrms_assert_false( false !== strpos( $js, '✓ Hesap İstendi' ), 'eski uzun metin JS\'de kalmadı' );
		// Butonun temel boyutu/görünümü DEĞİŞMEDİ — yalnızca metin kısaldı,
		// overflow:hidden/ellipsis gibi bir "safety net" eklenmedi (gerçek
		// ölçümde kısaltma tek başına yeterliydi).
		qrms_assert_false( false !== strpos( $js, 'text-overflow' ), 'ellipsis fallback\'ine gerek kalmadı' );
	}
);

qrms_test(
	'buttons.js: backend hatasında ve bağlantı hatasında buton idle\'a döner, kilitli kalmaz',
	function () {
		$js = file_get_contents( QRMS_PLUGIN_DIR . 'modules/qr-chatbot/assets/js/buttons.js' );

		// success:false dalı.
		qrms_assert_true(
			(bool) preg_match( "/sonucaDon\\( btn, tip \\);\\s*\\n\\s*yaz\\( bar, mesaj, true \\);/", $js ),
			'success:false yanıtında önceki duruma (bekleyen çağrı yoksa idle) dönülür, sonra hata metni yazılır'
		);
		// ağ hatası (.catch) dalı.
		qrms_assert_true(
			(bool) preg_match( "/\\.catch\\( function \\(\\) \\{\\s*\\n\\s*sonucaDon\\( btn, tip \\);/", $js ),
			'.catch() içinde de önceki duruma dönülür — UI kilitli kalmaz'
		);
		qrms_assert_true(
			(bool) preg_match( "/function sonucaDon\\( btn, tip \\) \\{.*?durumUygula\\( btn, 'idle' \\);/s", $js ),
			'sonucaDon: bekleyen çağrı kaydı yoksa butonu idle\'a döndürür'
		);
	}
);

qrms_test(
	'buttons.js: erişilebilirlik — aria-label, klavye (native <button>), reduced motion metin/DOM tarafında güvenli (textContent, innerHTML yok)',
	function () {
		$js  = file_get_contents( QRMS_PLUGIN_DIR . 'modules/qr-chatbot/assets/js/buttons.js' );
		$php = file_get_contents( QRMS_PLUGIN_DIR . 'modules/qr-chatbot/includes/shortcode-buttons.php' );

		qrms_assert_contains( "btn.setAttribute( 'aria-label', durumMetni )", $js, 'her state için aria-label güncellenir' );
		qrms_assert_contains( "btn.removeAttribute( 'aria-label' )", $js, 'idle\'da aria-label temizlenir (orijinal metin span\'de yeterli)' );
		qrms_assert_false( false !== strpos( $js, '.innerHTML' ), 'DOM güncellemeleri innerHTML kullanmaz (XSS riski yok), textContent kullanılır' );
		qrms_assert_contains( 'span.textContent = durumMetni', $js, 'buton metni textContent ile basılır' );
		qrms_assert_false( false !== strpos( $js, 'console.' ), 'prodüksiyon kodunda console.* yok' );
		qrms_assert_contains( '<button type="button"', $php, 'butonlar native <button> — klavye (Enter/Space) tarayıcı tarafından desteklenir' );
		qrms_assert_contains( 'role="status" aria-live="polite"', $php, 'durum satırı ekran okuyucuya duyurulur' );
		$hfb = file_get_contents( QRMS_PLUGIN_DIR . 'modules/header-footer-builder/includes/trait-frontend.php' );
		qrms_assert_contains( 'hfb-footer__call-btn--primary', $hfb, 'HFB garson primary sınıfı' );
		qrms_assert_contains( 'hfb-footer__call-btn--secondary', $hfb, 'HFB hesap secondary sınıfı' );
	}
);

qrms_test(
	'CSS: is-success state gerçekten görünür (disabled opacity\'si tarafından ezilmiyor), prefers-reduced-motion destekleniyor',
	function () {
		$footer_css   = file_get_contents( QRMS_PLUGIN_DIR . 'modules/header-footer-builder/assets/css/frontend.css' );
		$shortcode_css = file_get_contents( QRMS_PLUGIN_DIR . 'modules/qr-chatbot/assets/css/buttons.css' );

		qrms_assert_contains( '.hfb-footer__call-btn.is-success', $footer_css, 'HFB footer is-success sınıfı durur' );
		qrms_assert_true(
			(bool) preg_match( '/\.hfb-footer__call-btn\.is-success \{[^}]*opacity: 1;/s', $footer_css ),
			'is-success artık :disabled\'ın opacity:0.5\'i tarafından soluklaştırılmıyor'
		);
		qrms_assert_contains( '@media (prefers-reduced-motion: reduce)', $footer_css, 'footer butonu reduced motion\'a uyar' );

		qrms_assert_contains( '.qmo-cagri-btn.is-success', $shortcode_css, 'kısa kod varyantında da is-success tanımlı (paralel state sistemi değil, aynı sınıf adı)' );
		qrms_assert_true(
			(bool) preg_match( '/\.qmo-cagri-btn\.is-success \{[^}]*opacity: 1;/s', $shortcode_css ),
			'kısa kod is-success de soluklaşmaz'
		);
		qrms_assert_contains( '@media (prefers-reduced-motion: reduce)', $shortcode_css, 'kısa kod butonu da reduced motion\'a uyar' );
		qrms_assert_false( false !== strpos( $shortcode_css, 'linear-gradient' ), 'yeni is-success eklenirken gradient/gösterişli efekt eklenmedi' );
	}
);

/* =========================================================================
   5) i18n köprüsü — yeni state metinleri de qmo_ceviri_chat/kataloğu üzerinden gider
========================================================================= */

qrms_test(
	'yeni buton state metinleri i18n kataloğuna ve JS localize köprüsüne eklendi (hardcoded değil)',
	function () {
		$katalog = file_get_contents( QRMS_PLUGIN_DIR . 'modules/qr-ceviri/includes/ui-stringler.php' );
		$boot    = file_get_contents( QRMS_PLUGIN_DIR . 'modules/qr-chatbot/chatbot.php' );

		foreach ( array( 'Çağrılıyor...', 'İsteniyor...', '✓ Çağrıldı', '✓ İstendi' ) as $metin ) {
			qrms_assert_contains( "'" . $metin . "'", $katalog, $metin . ' çeviri kataloğunda (chat modülü)' );
		}

		foreach ( array( 'garsonCagriliyor', 'garsonCagrildiBtn', 'hesapIsteniyor', 'hesapIstendiBtn' ) as $anahtar ) {
			qrms_assert_contains( "'{$anahtar}'", $boot, $anahtar . ' qmo_chat_js_metinleri() localize köprüsünde' );
			qrms_assert_contains( "qmo_ceviri_chat(", $boot, 'qmo_ceviri_chat köprüsü kullanılıyor' );
		}
	}
);

/* =========================================================================
   Bekleyen çağrı tekilleştirme + durum ucu + ön yüz durum makinesi
========================================================================= */

qrms_test(
	'tekilleştirme: aynı masa+tip için "bekliyor" çağrı varsa YENİ BELGE YAZILMAZ, mevcut:true + cagriId döner',
	function () {
		qrms_gh_oturum_kur( 'masa-301' );
		qrms_gh_firestore_hazir();
		$wpdb = qrms_gh_wpdb();
		$GLOBALS['qrms_gh_sorgu'] = array(
			'id'        => 'MEVCUT42',
			'masa'      => 'masa-301',
			'tip'       => 'garson',
			'durum'     => 'bekliyor',
			'olusturma' => gmdate( 'Y-m-d\TH:i:s\Z', time() - 120 ),
		);

		qmo_ajax_garson_cagir();

		$json = $GLOBALS['qrms_test']['json'];
		qrms_assert_true( $json['success'], 'başarılı yanıt (müşteri hata görmez)' );
		qrms_assert_same( true, $json['data']['mevcut'], 'mevcut:true' );
		qrms_assert_same( 'MEVCUT42', $json['data']['cagriId'], 'mevcut çağrının kimliği döner' );
		qrms_assert_true( ! empty( $json['data']['olusturma'] ), 'olusturma zamanı döner' );
		qrms_assert_same( 60, $json['data']['cooldown'], 'eski alanlar korunur (cooldown)' );
		qrms_assert_true( ! empty( $json['data']['msg'] ) && ! empty( $json['data']['mesaj'] ), 'eski alanlar korunur (msg/mesaj)' );
		qrms_assert_same( 0, count( qrms_gh_yazimlar() ), 'Firestore\'a YENİ belge yazılmadı' );
		qrms_assert_same( 1, count( $GLOBALS['qrms_test']['http_calls'] ), 'tek istek: tek tekilleştirme sorgusu (1 belge okuması)' );
		qrms_assert_same( 1, count( $wpdb->inserts ), 'basış müşteri isteği olarak sayılır (analitik, Firestore yazımından bağımsız)' );

		$sorgu = $GLOBALS['qrms_test']['http_calls'][0]['args']['body'];
		qrms_assert_contains( '"limit":1', $sorgu, 'sorgu limit 1' );
		foreach ( array( 'masaNo' => 'masa-301', 'tip' => 'garson', 'durum' => 'bekliyor' ) as $alan => $deger ) {
			qrms_assert_true( false !== strpos( $sorgu, '"stringValue":"' . $deger . '"' ), "sorgu {$alan} eşitliği" );
		}
		qrms_assert_true( false !== strpos( $sorgu, '"branchId"' ), 'sorgu branchId eşitliği' );
		qrms_assert_false( false !== strpos( $sorgu, 'orderBy' ), 'sıralama yok (ek bileşik indeks gerekmez)' );
	}
);

qrms_test(
	'tekilleştirme: hesap isteği sorgusu tip=hesap ile yapılır (garson çağrısı hesabı yutmaz)',
	function () {
		qrms_gh_oturum_kur( 'masa-302' );
		qrms_gh_firestore_hazir();
		qrms_gh_wpdb();

		qmo_ajax_hesap_iste();

		$sorgu = $GLOBALS['qrms_test']['http_calls'][0]['args']['body'];
		qrms_assert_true( false !== strpos( $sorgu, '"stringValue":"hesap"' ), 'sorgu tip=hesap' );
		qrms_assert_false( false !== strpos( $sorgu, '"stringValue":"garson"' ), 'sorguda garson yok' );
		qrms_assert_same( 1, count( qrms_gh_yazimlar() ), 'bekleyen yoksa yeni çağrı yazıldı' );
	}
);

qrms_test(
	'tekilleştirme FAIL-OPEN: sorgu zaman aşımına uğrarsa çağrı yine oluşturulur (müşteri çağrısı kaybolmaz)',
	function () {
		qrms_gh_oturum_kur( 'masa-303' );
		qrms_gh_firestore_hazir();
		qrms_gh_wpdb();
		$GLOBALS['qrms_gh_sorgu'] = 'hata';

		qmo_ajax_garson_cagir();

		$json = $GLOBALS['qrms_test']['json'];
		qrms_assert_true( $json['success'], 'başarılı' );
		qrms_assert_same( false, $json['data']['mevcut'], 'mevcut:false' );
		qrms_assert_same( 1, count( qrms_gh_yazimlar() ), 'çağrı yazıldı' );
	}
);

qrms_test(
	'tekilleştirme: 2 saatten eski "bekliyor" kayıt unutulmuş sayılır, yeni çağrı oluşturulur',
	function () {
		qrms_gh_oturum_kur( 'masa-304' );
		qrms_gh_firestore_hazir();
		qrms_gh_wpdb();
		$GLOBALS['qrms_gh_sorgu'] = array(
			'id'        => 'ESKI1',
			'masa'      => 'masa-304',
			'tip'       => 'garson',
			'durum'     => 'bekliyor',
			'olusturma' => gmdate( 'Y-m-d\TH:i:s\Z', time() - 3 * 3600 ),
		);

		qmo_ajax_garson_cagir();

		qrms_assert_same( false, $GLOBALS['qrms_test']['json']['data']['mevcut'], 'eski kayıt yutmaz' );
		qrms_assert_same( 1, count( qrms_gh_yazimlar() ), 'yeni çağrı yazıldı' );
	}
);

qrms_test(
	'qmo_cagri_tekil_karar: WP_Error / boş / zamansız / kimliği bozuk kayıt → null (çağrı oluşturulur)',
	function () {
		$simdi = 1788000000;
		$iso   = gmdate( 'Y-m-d\TH:i:s\Z', $simdi - 30 );
		qrms_assert_same( null, qmo_cagri_tekil_karar( new WP_Error( 'x', 'y' ), $simdi ), 'WP_Error' );
		qrms_assert_same( null, qmo_cagri_tekil_karar( null, $simdi ), 'kayıt yok' );
		qrms_assert_same( null, qmo_cagri_tekil_karar( array( 'id' => 'A1' ), $simdi ), 'zaman bilinmiyor' );
		qrms_assert_same( null, qmo_cagri_tekil_karar( array( 'id' => '../', 'createdAt' => $iso ), $simdi ), 'kimlik temizlenince boş' );
		$ok = qmo_cagri_tekil_karar( array( 'id' => 'A1', 'createdAt' => $iso ), $simdi );
		qrms_assert_same( 'A1', $ok['id'], 'geçerli kayıt' );
	}
);

qrms_test(
	'qmo_cagri_durum_coz: durum eşlemesi + başka masa/şube/tip sızdırılmaz ("yok")',
	function () {
		$sube = QMO_Firestore::branch_id();
		$b    = function ( $durum, $masa = 'm1', $tip = 'garson', $s = null ) use ( $sube ) {
			return array( 'masaNo' => $masa, 'tip' => $tip, 'durum' => $durum, 'branchId' => null === $s ? $sube : $s );
		};
		qrms_assert_same( 'bekliyor', qmo_cagri_durum_coz( $b( 'bekliyor' ), 'm1', $sube ), 'bekliyor' );
		foreach ( array( 'onaylandi', 'hazirlaniyor', 'serviste', 'tamamlandi' ) as $d ) {
			qrms_assert_same( 'onaylandi', qmo_cagri_durum_coz( $b( $d ), 'm1', $sube ), $d . ' → onaylandi' );
		}
		qrms_assert_same( 'iptal', qmo_cagri_durum_coz( $b( 'iptal' ), 'm1', $sube ), 'iptal' );
		qrms_assert_same( 'yok', qmo_cagri_durum_coz( $b( 'bilinmeyen' ), 'm1', $sube ), 'bilinmeyen durum → yok' );
		qrms_assert_same( 'yok', qmo_cagri_durum_coz( $b( 'bekliyor', 'm2' ), 'm1', $sube ), 'başka masa → yok' );
		qrms_assert_same( 'yok', qmo_cagri_durum_coz( $b( 'bekliyor', 'm1', 'garson', 'baska-sube' ), 'm1', $sube ), 'başka şube → yok' );
		qrms_assert_same( 'yok', qmo_cagri_durum_coz( $b( 'bekliyor', 'm1', 'siparis' ), 'm1', $sube ), 'garson/hesap dışı tip → yok' );
		qrms_assert_same( 'yok', qmo_cagri_durum_coz( null, 'm1', $sube ), 'belge yok' );
		qrms_assert_same( 'yok', qmo_cagri_durum_coz( $b( 'bekliyor', '' ), '', $sube ), 'masa boşsa eşleşme yok' );
	}
);

/**
 * cagri_durum ucunu çağırır; yanıtı döndürür.
 *
 * @param string $id Çağrı kimliği.
 * @return array
 */
function qrms_gh_durum_sor( $id ) {
	$_POST['cagriId'] = $id;
	$GLOBALS['qrms_test']['http_calls'] = array();
	qmo_ajax_cagri_durum();
	return $GLOBALS['qrms_test']['json'];
}

qrms_test(
	'cagri_durum ucu: kendi masasının çağrısı için bekliyor/onaylandi/iptal döner; her sorgu 1 belge okuması',
	function () {
		qrms_gh_oturum_kur( 'masa-310' );
		qrms_gh_firestore_hazir();
		$iso = gmdate( 'Y-m-d\TH:i:s\Z', time() - 60 );

		$GLOBALS['qrms_gh_belge'] = array( 'masa' => 'masa-310', 'tip' => 'garson', 'durum' => 'bekliyor', 'olusturma' => $iso );
		$j = qrms_gh_durum_sor( 'CAGRI1' );
		qrms_assert_true( $j['success'], 'başarılı' );
		qrms_assert_same( 'bekliyor', $j['data']['durum'], 'bekliyor' );
		qrms_assert_same( 'CAGRI1', $j['data']['cagriId'], 'cagriId geri döner' );
		qrms_assert_same( 1, count( $GLOBALS['qrms_test']['http_calls'] ), 'tek belge okuması' );

		$GLOBALS['qrms_gh_belge']['durum'] = 'onaylandi';
		qrms_assert_same( 'onaylandi', qrms_gh_durum_sor( 'CAGRI1' )['data']['durum'], 'onaylandi' );

		$GLOBALS['qrms_gh_belge']['durum'] = 'iptal';
		qrms_assert_same( 'iptal', qrms_gh_durum_sor( 'CAGRI1' )['data']['durum'], 'iptal' );
	}
);

qrms_test(
	'cagri_durum ucu: başka masanın çağrısı ve var olmayan belge "yok" döner (varlık sızdırılmaz)',
	function () {
		qrms_gh_oturum_kur( 'masa-311' );
		qrms_gh_firestore_hazir();
		$iso = gmdate( 'Y-m-d\TH:i:s\Z', time() - 60 );

		$GLOBALS['qrms_gh_belge'] = array( 'masa' => 'masa-BASKA', 'tip' => 'garson', 'durum' => 'bekliyor', 'olusturma' => $iso );
		qrms_assert_same( 'yok', qrms_gh_durum_sor( 'CAGRI2' )['data']['durum'], 'başka masa → yok' );

		$GLOBALS['qrms_gh_belge'] = null; // 404
		$j = qrms_gh_durum_sor( 'CAGRI3' );
		qrms_assert_true( $j['success'], '404 hata değil' );
		qrms_assert_same( 'yok', $j['data']['durum'], 'belge yok → yok' );
	}
);

qrms_test(
	'cagri_durum ucu: oturum yok → 403 oturum_bitti; geçersiz kimlik → 400; Firestore okuma hatası → 503 gecici',
	function () {
		qrms_gh_oturum_kur( 'masa-312' );
		qrms_gh_firestore_hazir();

		$j = qrms_gh_durum_sor( '../..' );
		qrms_assert_same( 400, $j['status'], 'kimlik temizlenince boş → 400' );

		$j = qrms_gh_durum_sor( str_repeat( 'a', 65 ) );
		qrms_assert_same( 400, $j['status'], '64 karakterden uzun → 400' );

		$GLOBALS['qrms_gh_belge'] = 'hata';
		$j = qrms_gh_durum_sor( 'CAGRI4' );
		qrms_assert_same( 503, $j['status'], 'okuma hatası → 503' );
		qrms_assert_same( 'gecici', $j['data']['kod'], 'gecici kodu (ön yüz durumu korur)' );

		unset( $_COOKIE[ QMO_Oturum::COOKIE ] );
		$j = qrms_gh_durum_sor( 'CAGRI5' );
		qrms_assert_same( 403, $j['status'], 'oturumsuz → 403' );
		qrms_assert_same( 'oturum_bitti', $j['data']['kod'], 'oturum_bitti kodu' );
		qrms_assert_same( 0, count( $GLOBALS['qrms_test']['http_calls'] ), 'oturumsuz istek Firestore\'a gitmez' );
	}
);

qrms_test(
	'cagri_durum ucu: nonce yoksa Firestore\'a gidilmez; hız sınırı pencerede 12 isteği aşınca 429',
	function () {
		qrms_gh_oturum_kur( 'masa-313' );
		qrms_gh_firestore_hazir();
		$GLOBALS['qrms_gh_belge'] = array( 'masa' => 'masa-313', 'tip' => 'garson', 'durum' => 'bekliyor', 'olusturma' => gmdate( 'Y-m-d\TH:i:s\Z' ) );

		for ( $i = 1; $i <= 12; $i++ ) {
			qrms_assert_true( qrms_gh_durum_sor( 'CAGRI6' )['success'], "istek {$i} geçer" );
		}
		$j = qrms_gh_durum_sor( 'CAGRI6' );
		qrms_assert_same( 429, $j['status'], '13. istek 429' );
		qrms_assert_same( 'limit', $j['data']['kod'], 'limit kodu (ön yüz durumu korur)' );
		qrms_assert_same( 0, count( $GLOBALS['qrms_test']['http_calls'] ), 'sınırı aşan istek Firestore\'a gitmez (okuma maliyeti yok)' );
	}
);

qrms_test(
	'cagri_durum kaynağı: nonce doğrulanır, oturum çerezi YENİLENMEZ (qmo_oturum_zorla yok), uç iki action\'a bağlı',
	function () {
		$kaynak = file_get_contents( QRMS_PLUGIN_DIR . 'modules/qr-chatbot/ajax-waiter-bill.php' );
		qrms_assert_contains( "add_action( 'wp_ajax_cagri_durum'", $kaynak, 'giriş yapmış kullanıcı action\'ı' );
		qrms_assert_contains( "add_action( 'wp_ajax_nopriv_cagri_durum'", $kaynak, 'ziyaretçi action\'ı' );
		$basla = strpos( $kaynak, 'function qmo_ajax_cagri_durum()' );
		qrms_assert_true( false !== $basla, 'işlev var' );
		$govde = substr( $kaynak, $basla );
		qrms_assert_contains( 'qmo_nonce_dogrula()', $govde, 'nonce doğrulanır' );
		qrms_assert_contains( 'qmo_oturum()', $govde, 'oturum yalnız doğrulanır' );
		qrms_assert_false( false !== strpos( $govde, 'qmo_oturum_zorla' ), 'yoklama oturum çerezini yenilemez (boşta kalma süresi uzamaz)' );
		qrms_assert_contains( 'qmo_sayac_arttir', $govde, 'hız sınırı' );
	}
);

qrms_test(
	'buttons.js durum makinesi: bekleniyor korunur, sessionStorage, 20sn yoklama, visibilitychange, aria-disabled, eski sunucuya geri düşüş',
	function () {
		$js = file_get_contents( QRMS_PLUGIN_DIR . 'modules/qr-chatbot/assets/js/buttons.js' );
		$cd = file_get_contents( QRMS_PLUGIN_DIR . 'modules/qr-chatbot/assets/js/cagri-durum.js' );

		qrms_assert_contains( "action: 'cagri_durum'", $js, 'durum ucu çağrılır' );
		qrms_assert_contains( "DEPO_ONEK = 'qmoCagri:'", $js, 'sessionStorage anahtarı' );
		qrms_assert_contains( 'window.sessionStorage.setItem', $js, 'kayıt yazılır' );
		qrms_assert_contains( "'visibilitychange'", $js, 'sekme görünürlüğü dinlenir' );
		qrms_assert_contains( "setAttribute( 'aria-disabled', 'true' )", $js, 'disabled iken aria-disabled' );
		qrms_assert_contains( "removeAttribute( 'aria-disabled' )", $js, 'idle/hatirlat\'ta aria-disabled kalkar' );
		qrms_assert_contains( 'function duyur(', $js, 'aria-live duyurusu' );
		qrms_assert_contains( 'cooldownBaslat( btn, yanit.data && yanit.data.cooldown )', $js, 'cagriId yoksa eski cooldown yolu' );
		qrms_assert_contains( 'YOKLAMA_MS = 20000', $cd, '20 sn yoklama' );
		qrms_assert_contains( 'BEKLEME_UST_MS = 600000', $cd, '10 dk üst sınır' );
	}
);

qrms_test(
	'ön yüz: cagri-durum.js buttons.js\'in bağımlılığı olarak kayıtlı; durum metinleri katalogda ve localize köprüsünde; canlı bölge aria-live="polite"',
	function () {
		$boot   = file_get_contents( QRMS_PLUGIN_DIR . 'modules/qr-chatbot/chatbot.php' );
		$katalog = file_get_contents( QRMS_PLUGIN_DIR . 'modules/qr-ceviri/includes/ui-stringler.php' );
		$kisa   = file_get_contents( QRMS_PLUGIN_DIR . 'modules/qr-chatbot/includes/shortcode-buttons.php' );

		qrms_assert_contains( "wp_register_script( 'qmo-cagri-durum'", $boot, 'yeni script kayıtlı' );
		qrms_assert_true( (bool) preg_match( "/wp_register_script\\( 'qmo-buttons'[^;]*'qmo-cagri-durum'/", $boot ), 'qmo-buttons qmo-cagri-durum\'a bağımlı' );
		qrms_assert_contains( 'aria-live="polite"', $kisa, 'kısa kod canlı bölgesi' );

		$metinler = array(
			'garsonBekleniyorBtn' => '✓ Çağrıldı · bekleniyor',
			'hesapBekleniyorBtn'  => '✓ İstendi · bekleniyor',
			'garsonGeliyorBtn'    => '✓ Garson geliyor',
			'hesapGeliyorBtn'     => '✓ Hesap geliyor',
			'tekrarHatirlatBtn'   => 'Tekrar hatırlat',
			'garsonGeliyorMsg'    => 'Garson çağrınız onaylandı, garson geliyor.',
			'hesapGeliyorMsg'     => 'Hesap talebiniz onaylandı, hesap geliyor.',
			'tekrarHatirlatMsg'   => 'Çağrınız hâlâ bekliyor. Tekrar hatırlatabilirsiniz.',
			'cagriSonlandi'       => 'Çağrı durumu güncellendi.',
		);
		foreach ( $metinler as $anahtar => $tr ) {
			qrms_assert_contains( "'{$anahtar}'", $boot, $anahtar . ' localize köprüsünde' );
			qrms_assert_contains( "'" . $tr . "'", $katalog, $tr . ' çeviri kataloğunda' );
		}
	}
);
