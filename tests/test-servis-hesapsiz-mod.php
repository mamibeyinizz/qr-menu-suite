<?php
/**
 * Çok müşterili hazırlık Faz C1 — servis hesabısız mod + "Uygulamaya bağla".
 *
 * Yükleyen: tests/test-suite.php (EN SONDA: QMO_Baglanti sınıfını yükler; önceki
 * dosyaların testleri sınıf yokken çalışmış olur). Doğrudan çalıştırmayın.
 *
 * Gerçek ağ yok: pairSite / createCall / callStatus / menuStatus / Firestore
 * yanıtları URL'ye göre taklit edilir. Sabit (wp-config) senaryoları ayrı süreçte
 * koşar (tests/servis-hesapsiz-sabit-alt.php): sabit tanımı geri alınamaz.
 *
 * @package QR_Menu_Suite
 */

require_once QRMS_PLUGIN_DIR . 'modules/_qmo-ortak/helpers.php';
require_once QRMS_PLUGIN_DIR . 'modules/_qmo-ortak/class-qmo-firestore.php';
require_once QRMS_PLUGIN_DIR . 'modules/_qmo-ortak/class-qmo-oturum.php';
require_once QRMS_PLUGIN_DIR . 'modules/_qmo-ortak/class-qmo-baglanti.php';
require_once QRMS_PLUGIN_DIR . 'modules/_qmo-ortak/firebase-ayarlari.php';
require_once QRMS_PLUGIN_DIR . 'modules/qr-chatbot/ajax-waiter-bill.php';
require_once QRMS_PLUGIN_DIR . 'modules/qr-chatbot/includes/shortcode-sepet.php';
require_once QRMS_PLUGIN_DIR . 'modules/qr-chatbot/rest-order.php';
require_once QRMS_PLUGIN_DIR . 'modules/qr-servis-paneli/includes/class-qrms-sp-veri.php';
require_once QRMS_PLUGIN_DIR . 'modules/qr-analiz/class-qrms-analitik.php';
require_once QRMS_PLUGIN_DIR . 'modules/qr-analiz/class-qrms-siparis-olgulari.php';
require_once QRMS_PLUGIN_DIR . 'modules/qr-analiz/class-qrms-siparis-iptal-uzlastirma.php';
require_once QRMS_PLUGIN_DIR . 'modules/restoran-menu/includes/class-siparis-akisi.php';
require_once QRMS_PLUGIN_DIR . 'includes/class-tasima.php';

if ( ! class_exists( 'WP_REST_Response' ) ) {
	/** Minimal REST yanıtı taklidi. */
	class WP_REST_Response {
		public $data;
		public $status;
		public function __construct( $data = null, $status = 200 ) {
			$this->data   = $data;
			$this->status = $status;
		}
		public function get_status() {
			return $this->status;
		}
	}
}
if ( ! class_exists( 'WP_REST_Request' ) ) {
	/** Minimal REST isteği taklidi. */
	class WP_REST_Request {
		public function get_param( $k ) {
			return null;
		}
		public function get_header( $k ) {
			return null;
		}
	}
}
require_once QRMS_PLUGIN_DIR . 'modules/qr-analiz/rest-analytics.php';
require_once QRMS_PLUGIN_DIR . 'modules/qr-analiz/rest-create-user.php';

if ( ! class_exists( 'QRMS_SHM_Wpdb' ) ) {
	/** qmo_analitik_yaz için minimal $wpdb. */
	class QRMS_SHM_Wpdb {
		public $prefix  = 'wp_';
		public $options = 'wp_options';
		public $inserts = array();
		public function insert( $table, $data, $format = null ) {
			$this->inserts[] = $table;
			return 1;
		}
		public function prepare( $q, ...$a ) {
			return $q;
		}
		public function get_results( $q, $o = null ) {
			return array();
		}
		public function get_var( $q ) {
			return null;
		}
		public function query( $q ) {
			return 0;
		}
	}
}

echo "\nServis hesabısız mod (Faz C1) — eşleştirme, createCall/callStatus, envanter\n";

const QRMS_SHM_QR   = 'a1a1a1a1a1a1a1a1a1a1a1a1a1a1a1a1a1a1a1a1a1a1a1a1a1a1a1a1a1a1a1a1';
const QRMS_SHM_MENU = 'b2b2b2b2b2b2b2b2b2b2b2b2b2b2b2b2b2b2b2b2b2b2b2b2b2b2b2b2b2b2b2b2';

/**
 * Beş uç adresi.
 *
 * @param string $proje Proje.
 * @return array<string,string>
 */
function qrms_shm_uclar( $proje = 'test-k' ) {
	$u = array();
	foreach ( QMO_Baglanti::UC_ADLARI as $ad ) {
		$u[ $ad ] = 'https://europe-west1-' . $proje . '.cloudfunctions.net/' . $ad;
	}
	return $u;
}

/**
 * Siteyi 'anahtar' moduna getirir (isteğe bağlı servis hesabıyla).
 *
 * @param bool $sa Servis hesabı da olsun mu.
 * @return void
 */
function qrms_shm_bagla( $sa = false ) {
	$GLOBALS['wpdb'] = new QRMS_SHM_Wpdb();
	update_option( 'qmo_branch_id', 'sube-k' );
	update_option( 'qmo_qr_site_key', QRMS_SHM_QR, false );
	update_option( 'qmo_menu_site_key', QRMS_SHM_MENU, false );
	update_option( 'qmo_proje_id', 'test-k', false );
	update_option( 'qmo_site_uclar', qrms_shm_uclar(), false );
	update_option( 'qmo_son_eslesme', time() - 60, false );
	if ( $sa ) {
		qrms_shm_sa();
	}
}

/**
 * Servis hesabı + önbellekteki token (JWT imzalanmaz).
 *
 * @return void
 */
function qrms_shm_sa() {
	update_option(
		'qmo_firebase_sa',
		wp_json_encode(
			array(
				'client_email' => 'svc@test-sa.iam.gserviceaccount.com',
				'private_key'  => 'test-anahtar',
				'project_id'   => 'test-sa',
			)
		)
	);
	set_transient( 'qmo_gcp_token_' . substr( md5( QMO_Firestore::SCOPE_DATASTORE ), 0, 12 ), 'test-token', 3500 );
}

/**
 * HTTP yanıtı.
 *
 * @param int   $kod   Kod.
 * @param mixed $govde Gövde.
 * @return array
 */
function qrms_shm_yanit( $kod, $govde ) {
	return array(
		'response' => array( 'code' => $kod ),
		'body'     => is_string( $govde ) ? $govde : wp_json_encode( $govde ),
	);
}

/**
 * Başarılı pairSite gövdesi.
 *
 * @return array
 */
function qrms_shm_pair_govde() {
	return array(
		'ok'          => true,
		'projectId'   => 'ornek-proje',
		'branchId'    => 'ornekSube01',
		'epoch'       => 1,
		'qrSiteKey'   => QRMS_SHM_QR,
		'menuSiteKey' => QRMS_SHM_MENU,
		'uclar'       => qrms_shm_uclar( 'ornek-proje' ),
	);
}

/**
 * Masa oturumu + nonce.
 *
 * @param string $masa Masa.
 * @return void
 */
function qrms_shm_oturum( $masa ) {
	$GLOBALS['qrms_test']['options'][ QMO_Oturum::OPT_KEY ] = 'test-hmac-anahtari-servis-hesapsiz-mod-icin-yeterince-uzun';
	$_COOKIE[ QMO_Oturum::COOKIE ] = QMO_Oturum::token_uret( $masa );
	$_POST['nonce'] = wp_create_nonce( QMO_NONCE_ACTION );
}

/**
 * Uyarı/notice yakalayarak çalıştırır.
 *
 * @param callable $fn İş.
 * @return array{sonuc:mixed,uyarilar:string[]}
 */
function qrms_shm_uyarisiz( callable $fn ) {
	$uyarilar = array();
	set_error_handler(
		static function ( $no, $str, $file, $line ) use ( &$uyarilar ) {
			$uyarilar[] = $str . ' @ ' . basename( $file ) . ':' . $line;
			return true;
		}
	);
	try {
		$sonuc = $fn();
	} finally {
		restore_error_handler();
	}
	return array( 'sonuc' => $sonuc, 'uyarilar' => $uyarilar );
}

/**
 * İstenen URL parçasını içeren HTTP çağrıları.
 *
 * @param string $parca URL parçası.
 * @return array
 */
function qrms_shm_cagrilar( $parca ) {
	return array_values(
		array_filter(
			$GLOBALS['qrms_test']['http_calls'],
			static function ( $c ) use ( $parca ) {
				return false !== strpos( $c['url'], $parca );
			}
		)
	);
}

/**
 * Alt süreçte sabit senaryosu (tests/servis-hesapsiz-sabit-alt.php).
 *
 * @param string $senaryo Senaryo.
 * @return array
 */
function qrms_shm_alt_surec( $senaryo ) {
	$cikti = array();
	exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __DIR__ . '/servis-hesapsiz-sabit-alt.php' ) . ' ' . escapeshellarg( $senaryo ) . ' 2>&1', $cikti );
	$son = end( $cikti );
	$d   = json_decode( (string) $son, true );
	if ( ! is_array( $d ) ) {
		throw new Exception( 'alt süreç çıktısı okunamadı: ' . implode( "\n", $cikti ) );
	}
	return $d;
}

/* =========================================================================
   1) Mod tespiti + uç beyaz listesi
========================================================================= */

qrms_test(
	'mod: yok / servis_hesabi / anahtar (servis hesabı olsa da olmasa da); eksik uç veya anahtar → anahtar değil',
	function () {
		qrms_assert_same( 'yok', QMO_Baglanti::mod(), 'boş site' );

		qrms_shm_sa();
		qrms_assert_same( 'servis_hesabi', QMO_Baglanti::mod(), 'yalnız servis hesabı' );

		// Elle girilmiş siteKey'ler ama uç adresi yok (bugünkü kurulumlar): eski yol.
		update_option( 'qmo_qr_site_key', QRMS_SHM_QR );
		update_option( 'qmo_menu_site_key', QRMS_SHM_MENU );
		qrms_assert_same( 'servis_hesabi', QMO_Baglanti::mod(), 'uçsuz siteKey → servis_hesabi' );

		update_option( 'qmo_site_uclar', qrms_shm_uclar() );
		qrms_assert_same( 'anahtar', QMO_Baglanti::mod(), 'anahtar + uç + SA → anahtar' );
		qrms_assert_true( ! QMO_Baglanti::sa_ozellikleri_kapali(), 'SA varken özellikler açık' );

		delete_option( 'qmo_firebase_sa' );
		qrms_assert_same( 'anahtar', QMO_Baglanti::mod(), 'SA yok → anahtar' );
		qrms_assert_true( QMO_Baglanti::sa_ozellikleri_kapali(), 'SA yokken özellikler kapalı' );

		$u = qrms_shm_uclar();
		unset( $u['callStatus'] );
		update_option( 'qmo_site_uclar', $u );
		qrms_assert_same( 'yok', QMO_Baglanti::mod(), 'callStatus eksik → anahtar değil' );

		update_option( 'qmo_site_uclar', qrms_shm_uclar() );
		delete_option( 'qmo_menu_site_key' );
		qrms_assert_same( 'yok', QMO_Baglanti::mod(), 'menü anahtarı eksik → anahtar değil' );
	}
);

qrms_test(
	'uç beyaz listesi: yalnız https + *.cloudfunctions.net | *.run.app; kayıtlı geçersiz adres yok sayılır',
	function () {
		foreach ( array(
			'https://europe-west1-p.cloudfunctions.net/createCall',
			'https://createcall-abc123-ew.a.run.app',
			'https://createcall-abc123-ew.a.run.app:443/x',
		) as $u ) {
			qrms_assert_true( QMO_Baglanti::uc_url_gecerli( $u ), 'geçerli: ' . $u );
		}
		foreach ( array(
			'http://europe-west1-p.cloudfunctions.net/createCall',
			'https://evil.example/createCall',
			'https://cloudfunctions.net.evil.example/x',
			'https://p.cloudfunctions.net@evil.example/x',
			'https://user:pw@p.cloudfunctions.net/x',
			'https://p.cloudfunctions.net:8443/x',
			'https://cloudfunctions.net/x',
			'javascript:alert(1)',
			'',
		) as $u ) {
			qrms_assert_true( ! QMO_Baglanti::uc_url_gecerli( $u ), 'geçersiz: ' . $u );
		}

		$u               = qrms_shm_uclar();
		$u['createCall'] = 'https://evil.example/createCall';
		update_option( 'qmo_site_uclar', $u );
		qrms_assert_same( '', QMO_Baglanti::uc_url( 'createCall' ), 'kayıtlı kötü adres okunmaz' );
		qrms_assert_same( $u['callStatus'], QMO_Baglanti::uc_url( 'callStatus' ), 'iyi adres okunur' );
	}
);

/* =========================================================================
   2) Eşleştirme (pairSite)
========================================================================= */

qrms_test(
	'eşleştirme başarı: tek POST (varsayılan mami-af076/pairSite), gövde {kod, siteUrl, eklentiSurumu}; ayarlar autoload=no yazılır',
	function () {
		$GLOBALS['qrms_test']['http'] = qrms_shm_yanit( 200, qrms_shm_pair_govde() );
		set_transient( QMO_Baglanti::IMZA_HATASI_TRANSIENT, array( 'uc' => 'createCall' ), 60 );
		update_option( QMO_Baglanti::OPT_SON_TEST, array( 'basarili' => true, 'zaman' => 1, 'mesaj' => '' ) );

		$r = QMO_Baglanti::esles( ' ab3d-ef7h ' );
		qrms_assert_true( is_array( $r ) && array() === $r['atlanan'], 'başarılı, atlanan yok' );

		$c = $GLOBALS['qrms_test']['http_calls'];
		qrms_assert_same( 1, count( $c ), 'tek istek' );
		qrms_assert_same( 'https://europe-west1-mami-af076.cloudfunctions.net/pairSite', $c[0]['url'], 'varsayılan pairSite adresi' );
		$g = json_decode( $c[0]['args']['body'], true );
		qrms_assert_same( 'AB3DEF7H', $g['kod'], 'kod normalleşir (tire/boşluk/küçük harf)' );
		qrms_assert_same( 'https://restoran.test', $g['siteUrl'], 'siteUrl (sondaki / yok)' );
		qrms_assert_same( QRMS_VERSION, $g['eklentiSurumu'], 'eklenti sürümü' );
		qrms_assert_true( ! isset( $c[0]['args']['headers']['X-QRS-Signature'] ), 'pairSite imzasız' );

		qrms_assert_same( 'ornekSube01', get_option( 'qmo_branch_id' ), 'şube' );
		qrms_assert_same( QRMS_SHM_QR, get_option( 'qmo_qr_site_key' ), 'qr anahtarı' );
		qrms_assert_same( QRMS_SHM_MENU, get_option( 'qmo_menu_site_key' ), 'menü anahtarı' );
		qrms_assert_same( 'ornek-proje', get_option( 'qmo_proje_id' ), 'proje' );
		qrms_assert_same( qrms_shm_uclar( 'ornek-proje' ), get_option( 'qmo_site_uclar' ), 'uçlar' );
		qrms_assert_same( 1, get_option( 'qmo_anahtar_epoch' ), 'epoch' );
		qrms_assert_true( abs( time() - (int) get_option( 'qmo_son_eslesme' ) ) < 5, 'son eşleşme zamanı' );
		foreach ( array( 'qmo_qr_site_key', 'qmo_menu_site_key', 'qmo_proje_id', 'qmo_site_uclar', 'qmo_anahtar_epoch', 'qmo_son_eslesme' ) as $o ) {
			qrms_assert_same( false, $GLOBALS['qrms_test']['autoload'][ $o ], 'autoload=no: ' . $o );
		}
		qrms_assert_same( null, get_option( QMO_Baglanti::OPT_SON_TEST, null ), 'eski test sonucu silindi' );
		qrms_assert_same( false, get_transient( QMO_Baglanti::IMZA_HATASI_TRANSIENT ), 'imza uyarısı temizlendi' );
		qrms_assert_same( 'anahtar', QMO_Baglanti::mod(), 'mod anahtar' );
		qrms_assert_same( 'ornek-proje', QMO_Firestore::project_id(), 'project_id servis hesabısız qmo_proje_id' );
	}
);

qrms_test(
	'eşleştirme hataları: 401 tek mesaj, 429 (kilit/istek), ağ, 5xx, bozuk yanıt → hiçbir ayar yazılmaz',
	function () {
		$durumlar = array(
			array( qrms_shm_yanit( 401, array( 'ok' => false, 'hata' => 'gecersiz-kod' ) ), 'gecersiz_kod', 'Kod geçersiz veya süresi dolmuş; uygulamadan yeni kod alın.' ),
			array( qrms_shm_yanit( 429, array( 'ok' => false, 'hata' => 'cok-fazla-deneme' ) ), 'limit', '15 dakika' ),
			array( qrms_shm_yanit( 429, array( 'ok' => false, 'hata' => 'cok-fazla-istek' ) ), 'limit', 'Bir dakika' ),
			array( new WP_Error( 'http_request_failed', 'cURL error 28' ), 'ag', 'ulaşılamadı' ),
			array( qrms_shm_yanit( 500, array( 'ok' => false, 'hata' => 'sunucu-hatasi' ) ), 'sunucu', 'HTTP 500' ),
			array( qrms_shm_yanit( 400, array( 'ok' => false, 'hata' => 'site-adresi-gecersiz' ) ), 'site', 'site adresi' ),
			array( qrms_shm_yanit( 200, 'not json' ), 'yanit', 'beklenmeyen yanıt' ),
		);
		$bozuk                = qrms_shm_pair_govde();
		$bozuk['qrSiteKey']   = 'SAHTE-qr-degil-hex';
		$durumlar[]           = array( qrms_shm_yanit( 200, $bozuk ), 'yanit', 'beklenmeyen yanıt' );
		$kotu_uc              = qrms_shm_pair_govde();
		$kotu_uc['uclar']['createCall'] = 'https://evil.example/createCall';
		$durumlar[]           = array( qrms_shm_yanit( 200, $kotu_uc ), 'yanit', 'beklenmeyen yanıt' );

		foreach ( $durumlar as $i => $d ) {
			$GLOBALS['qrms_test']['options'] = array();
			$GLOBALS['qrms_test']['http']    = $d[0];
			$r = QMO_Baglanti::esles( 'AB3D-EF7H' );
			qrms_assert_true( is_wp_error( $r ), "#$i hata" );
			qrms_assert_same( $d[1], $r->get_error_code(), "#$i kod" );
			qrms_assert_contains( $d[2], $r->get_error_message(), "#$i Türkçe mesaj" );
			qrms_assert_same( array(), $GLOBALS['qrms_test']['options'], "#$i hiçbir option yazılmadı" );
			qrms_assert_true( false === strpos( $r->get_error_message(), QRMS_SHM_QR ), "#$i mesajda anahtar yok" );
		}
	}
);

qrms_test(
	'eşleştirme: biçimsiz kod ve https olmayan adres ağa çıkmaz; QMO_PAIR_URL filtresi beyaz listeden geçmeli',
	function () {
		$GLOBALS['qrms_test']['http'] = qrms_shm_yanit( 200, qrms_shm_pair_govde() );
		foreach ( array( 'AB3D-EF7', 'AB3D-EF7H9', 'AB3D_EF7H', '' ) as $k ) {
			$r = QMO_Baglanti::esles( $k );
			qrms_assert_true( is_wp_error( $r ) && 'kod_bicim' === $r->get_error_code(), 'biçimsiz: ' . $k );
		}
		qrms_assert_same( 0, count( $GLOBALS['qrms_test']['http_calls'] ), 'biçimsiz kod için istek yok (kilit sayacı yanmaz)' );

		add_filter(
			'qmo_pair_url',
			static function () {
				return 'https://evil.example/pairSite';
			}
		);
		$r = QMO_Baglanti::esles( 'AB3D-EF7H' );
		qrms_assert_true( is_wp_error( $r ) && 'yapilandirma' === $r->get_error_code(), 'beyaz liste dışı pairSite adresi reddedilir' );
		qrms_assert_same( 0, count( $GLOBALS['qrms_test']['http_calls'] ), 'kod kötü adrese gönderilmedi' );
	}
);

qrms_test(
	'eşleştirme: wp-config sabitiyle tanımlı alanlar atlanır + uyarı (ayrı süreç)',
	function () {
		$d = qrms_shm_alt_surec( 'esles' );
		qrms_assert_same( array( 'QRSERVIS_BRANCH_ID', 'QMO_QR_SITE_KEY' ), $d['atlanan'], 'atlanan sabitler' );
		qrms_assert_same( false, $d['branch_opt'], 'qmo_branch_id yazılmadı' );
		qrms_assert_same( false, $d['qr_opt'], 'qmo_qr_site_key yazılmadı' );
		qrms_assert_same( QRMS_SHM_MENU, $d['menu_opt'], 'sabitsiz menü anahtarı yazıldı' );
		qrms_assert_same( 'sabit-sube', $d['branch_id'], 'şube sabitten okunmaya devam eder' );
		qrms_assert_contains( 'DEĞİŞTİRİLMEDİ: QRSERVIS_BRANCH_ID, QMO_QR_SITE_KEY', $d['mesaj'], 'kullanıcıya uyarı' );
		qrms_assert_same( 'warning', $d['mesaj_tur'], 'uyarı türü' );
	}
);

qrms_test(
	'eşleştirme işleyicisi: nonce + manage_options; sonuç kullanıcıya özel tek seferlik mesaj, URL\'de değil',
	function () {
		$GLOBALS['qrms_test']['can'] = true;
		$GLOBALS['qrms_test']['http'] = qrms_shm_yanit( 401, array( 'ok' => false, 'hata' => 'gecersiz-kod' ) );
		$_POST = array( 'qmo_baglan_kod' => 'AB3D-EF7H', 'geri' => 'qrms-analiz-ayarlar' );
		$yon   = '';
		try {
			qmo_baglan_isle();
		} catch ( QRMS_Test_Redirect $e ) {
			$yon = $e->getMessage();
		}
		qrms_assert_contains( 'page=qrms-analiz-ayarlar', $yon, 'geri dönüş' );
		qrms_assert_true( false === strpos( $yon, 'geçersiz' ), 'mesaj URL\'de değil' );
		$m = get_transient( 'qmo_bag_mesaj_' . get_current_user_id() );
		qrms_assert_same( 'error', $m['tur'], 'hata mesajı' );
		qrms_assert_same( 'Kod geçersiz veya süresi dolmuş; uygulamadan yeni kod alın.', $m['metin'], 'Türkçe tek mesaj' );

		$GLOBALS['qrms_test']['can'] = false;
		$durdu = false;
		try {
			qmo_baglan_isle();
		} catch ( RuntimeException $e ) {
			$durdu = 0 === strpos( $e->getMessage(), 'wp_die' );
		}
		qrms_assert_true( $durdu, 'yetkisiz kullanıcı durdurulur' );
		$_POST = array();
	}
);

/* =========================================================================
   3) İmza (README'deki SAHTE örnek) + createCall / callStatus gövdesi
========================================================================= */

qrms_test(
	'imza: aiapp functions/README SAHTE örneğiyle birebir; RMA_Siparis_Akisi aynı ortak yardımcıyı kullanır',
	function () {
		$govde = wp_json_encode(
			array(
				'branchId'       => 'sube-ornek',
				'masaNo'         => 'bahce-6',
				'tip'            => 'garson',
				'istemciKimligi' => 'wp-7f3a9c21e0',
			)
		);
		qrms_assert_same( '{"branchId":"sube-ornek","masaNo":"bahce-6","tip":"garson","istemciKimligi":"wp-7f3a9c21e0"}', $govde, 'gövde sırası' );
		$beklenen = 't=1800000000,v1=1678b438a3f9e0901b2f66ab5dc110eb270d7cc44e7488d4eb686c31b34a644f';
		qrms_assert_same( $beklenen, QMO_Baglanti::imza_basligi( $govde, 'SAHTE-0123456789abcdef-ornek-anahtar', 1800000000 ), 'QMO_Baglanti' );
		qrms_assert_same( $beklenen, RMA_Siparis_Akisi::imza_basligi( $govde, 'SAHTE-0123456789abcdef-ornek-anahtar', 1800000000 ), 'RMA_Siparis_Akisi' );
	}
);

qrms_test(
	'createCall / callStatus: doğru uç, QR anahtarıyla imzalı ham gövde, alan sırası sözleşmedeki gibi',
	function () {
		qrms_shm_bagla();
		$GLOBALS['qrms_test']['http'] = qrms_shm_yanit( 200, array( 'id' => 'CALL1', 'yeni' => true ) );

		$r = QMO_Baglanti::cagri_olustur( 'bahce-6', 'garson', 'wp0123456789' );
		qrms_assert_same( array( 'id' => 'CALL1', 'yeni' => true ), $r, 'sonuç' );
		$c = $GLOBALS['qrms_test']['http_calls'][0];
		qrms_assert_same( 'https://europe-west1-test-k.cloudfunctions.net/createCall', $c['url'], 'createCall ucu' );
		qrms_assert_same( '{"branchId":"sube-k","masaNo":"bahce-6","tip":"garson","istemciKimligi":"wp0123456789"}', $c['args']['body'], 'ham gövde' );
		preg_match( '/^t=(\d+),v1=([0-9a-f]{64})$/', $c['args']['headers']['X-QRS-Signature'], $m );
		qrms_assert_same( hash_hmac( 'sha256', $m[1] . '.' . $c['args']['body'], QRMS_SHM_QR ), $m[2], 'v1 = HMAC(qr anahtarı, t.gövde)' );
		qrms_assert_same( 'application/json', $c['args']['headers']['Content-Type'], 'JSON' );

		$GLOBALS['qrms_test']['http_calls'] = array();
		$GLOBALS['qrms_test']['http']       = qrms_shm_yanit( 200, array( 'durum' => 'onaylandi', 'tip' => 'garson', 'guncellenme' => '2026-12-20T10:00:00Z' ) );
		$d = QMO_Baglanti::cagri_durumu( 'CALL1' );
		qrms_assert_same( array( 'durum' => 'onaylandi', 'tip' => 'garson', 'guncellenme' => '2026-12-20T10:00:00Z' ), $d, 'durum (+ guncellenme, 1.3.1)' );
		$c = $GLOBALS['qrms_test']['http_calls'][0];
		qrms_assert_same( 'https://europe-west1-test-k.cloudfunctions.net/callStatus', $c['url'], 'callStatus ucu' );
		qrms_assert_same( '{"branchId":"sube-k","callId":"CALL1"}', $c['args']['body'], 'ham gövde' );
		preg_match( '/^t=(\d+),v1=([0-9a-f]{64})$/', $c['args']['headers']['X-QRS-Signature'], $m );
		qrms_assert_same( hash_hmac( 'sha256', $m[1] . '.' . $c['args']['body'], QRMS_SHM_QR ), $m[2], 'imza' );
	}
);

qrms_test(
	'istemciKimligi: desen ^[A-Za-z0-9_-]{8,64}$; aynı kovada aynı, kova/tip/oturum değişince farklı',
	function () {
		$a = QMO_Baglanti::istemci_kimligi( 'masa-1', 1000, 'garson', 60, 6000 );
		qrms_assert_true( 1 === preg_match( '/^[A-Za-z0-9_-]{8,64}$/', $a ), 'desen' );
		qrms_assert_same( $a, QMO_Baglanti::istemci_kimligi( 'masa-1', 1000, 'garson', 60, 6059 ), 'aynı kova' );
		qrms_assert_true( $a !== QMO_Baglanti::istemci_kimligi( 'masa-1', 1000, 'garson', 60, 6060 ), 'sonraki kova' );
		qrms_assert_true( $a !== QMO_Baglanti::istemci_kimligi( 'masa-1', 1000, 'hesap', 60, 6000 ), 'tip' );
		qrms_assert_true( $a !== QMO_Baglanti::istemci_kimligi( 'masa-1', 1001, 'garson', 60, 6000 ), 'oturum' );
		qrms_assert_true( $a !== QMO_Baglanti::istemci_kimligi( 'masa-2', 1000, 'garson', 60, 6000 ), 'masa' );
	}
);

/* =========================================================================
   4) Garson/hesap AJAX — anahtar modu
========================================================================= */

qrms_test(
	'anahtar modu: garson çağrısı tek createCall isteği (Firestore sorgusu/yazımı YOK); kimlik masaya bağlanır',
	function () {
		qrms_shm_bagla( true ); // Servis hesabı da var: anahtar modu yine createCall kullanır.
		qrms_shm_oturum( 'masa-501' );
		$GLOBALS['qrms_test']['http'] = qrms_shm_yanit( 200, array( 'id' => 'CALLX', 'yeni' => true ) );

		qmo_ajax_garson_cagir();

		$j = $GLOBALS['qrms_test']['json'];
		qrms_assert_true( $j['success'], 'başarılı' );
		qrms_assert_same( 'CALLX', $j['data']['cagriId'], 'cagriId' );
		qrms_assert_same( false, $j['data']['mevcut'], 'yeni çağrı' );
		qrms_assert_same( 60, $j['data']['cooldown'], 'cooldown korunur' );
		qrms_assert_same( 1, count( $GLOBALS['qrms_test']['http_calls'] ), 'tek istek' );
		qrms_assert_same( 1, count( qrms_shm_cagrilar( '/createCall' ) ), 'createCall' );
		qrms_assert_same( 0, count( qrms_shm_cagrilar( 'firestore.googleapis.com' ) ), 'Firestore yok (bekleyen_cagri_bul atlandı)' );
		$g = json_decode( $GLOBALS['qrms_test']['http_calls'][0]['args']['body'], true );
		qrms_assert_same( 'masa-501', $g['masaNo'], 'masa oturumdan' );
		qrms_assert_same( 'garson', $g['tip'], 'tip' );
		qrms_assert_same( 'masa-501', QMO_Baglanti::cagri_sahibi( 'CALLX' ), 'kimlik masaya bağlandı' );
	}
);

qrms_test(
	'anahtar modu: sunucu tekilleştirirse (yeni:false) mevcut:true; 401 → genel hata + yönetici uyarısı; 409/ağ → genel hata',
	function () {
		qrms_shm_bagla();
		qrms_shm_oturum( 'masa-502' );
		$GLOBALS['qrms_test']['http'] = qrms_shm_yanit( 200, array( 'id' => 'CALLY', 'yeni' => false ) );
		qmo_ajax_hesap_iste();
		$j = $GLOBALS['qrms_test']['json'];
		qrms_assert_true( $j['success'] && true === $j['data']['mevcut'], 'mevcut çağrı' );
		qrms_assert_same( 'CALLY', $j['data']['cagriId'], 'aynı kimlik' );
		qrms_assert_same( 180, $j['data']['cooldown'], 'hesap penceresi' );

		foreach ( array(
			array( qrms_shm_yanit( 401, array( 'ok' => false, 'hata' => 'imza' ) ), true ),
			array( qrms_shm_yanit( 409, array( 'kod' => 'sube-pasif' ) ), false ),
			array( new WP_Error( 'http_request_failed', 'zaman aşımı' ), false ),
		) as $i => $d ) {
			$GLOBALS['qrms_test']['transients'] = array();
			$GLOBALS['qrms_test']['http']       = $d[0];
			qmo_ajax_garson_cagir();
			$j = $GLOBALS['qrms_test']['json'];
			qrms_assert_true( false === $j['success'], "#$i hata" );
			qrms_assert_same( 500, $j['status'], "#$i HTTP 500" );
			qrms_assert_same( 'Çağrı iletilemedi, lütfen tekrar deneyin.', $j['data']['msg'], "#$i mevcut genel mesaj" );
			qrms_assert_same( $d[1], is_array( get_transient( QMO_Baglanti::IMZA_HATASI_TRANSIENT ) ), "#$i yönetici uyarısı yalnız 401'de" );
		}

		set_transient( QMO_Baglanti::IMZA_HATASI_TRANSIENT, array( 'uc' => 'createCall', 'zaman' => time() ), 60 );
		$GLOBALS['qrms_test']['can'] = true;
		ob_start();
		QMO_Baglanti::imza_uyarisi();
		$h = ob_get_clean();
		qrms_assert_contains( 'site anahtarı reddedildi', $h, 'admin_notices uyarısı' );
		qrms_assert_true( false === strpos( $h, QRMS_SHM_QR ), 'uyarıda anahtar yok' );
	}
);

qrms_test(
	'anahtar modu cagri_durum: kendi çağrısı callStatus ile; başka masanın kimliği sunucuya SORULMADAN "yok"; hata → 503',
	function () {
		qrms_shm_bagla();
		qrms_shm_oturum( 'masa-503' );
		QMO_Baglanti::cagri_sahibi_yaz( 'CALLZ', 'masa-503' );
		QMO_Baglanti::cagri_sahibi_yaz( 'BASKA', 'masa-999' );

		foreach ( array( 'bekliyor' => 'bekliyor', 'onaylandi' => 'onaylandi', 'serviste' => 'onaylandi', 'iptal' => 'iptal', 'yok' => 'yok' ) as $sunucu => $beklenen ) {
			$GLOBALS['qrms_test']['http_calls'] = array();
			$GLOBALS['qrms_test']['http']       = qrms_shm_yanit( 200, 'yok' === $sunucu ? array( 'durum' => 'yok' ) : array( 'durum' => $sunucu, 'tip' => 'garson', 'guncellenme' => '2026-12-20T10:00:00Z' ) );
			$_POST['cagriId'] = 'CALLZ';
			qmo_ajax_cagri_durum();
			$j = $GLOBALS['qrms_test']['json'];
			qrms_assert_same( $beklenen, $j['data']['durum'], 'durum ' . $sunucu );
			qrms_assert_same( 1, count( qrms_shm_cagrilar( '/callStatus' ) ), 'callStatus ' . $sunucu );
		}

		$GLOBALS['qrms_test']['http_calls'] = array();
		$_POST['cagriId'] = 'BASKA';
		qmo_ajax_cagri_durum();
		qrms_assert_same( 'yok', $GLOBALS['qrms_test']['json']['data']['durum'], 'başka masa → yok' );
		qrms_assert_same( 0, count( $GLOBALS['qrms_test']['http_calls'] ), 'sunucuya sorulmadı' );

		$_POST['cagriId'] = 'BILINMEYEN';
		qmo_ajax_cagri_durum();
		qrms_assert_same( 'yok', $GLOBALS['qrms_test']['json']['data']['durum'], 'bilinmeyen kimlik → yok' );

		$GLOBALS['qrms_test']['http'] = qrms_shm_yanit( 503, '' );
		$_POST['cagriId']             = 'CALLZ';
		qmo_ajax_cagri_durum();
		$j = $GLOBALS['qrms_test']['json'];
		qrms_assert_true( false === $j['success'] && 503 === $j['status'] && 'gecici' === $j['data']['kod'], 'hata → 503 gecici' );
		unset( $_POST['cagriId'] );
	}
);

qrms_test(
	'servis_hesabi modu: eski yol birebir (runQuery + Firestore yazımı; Cloud Function isteği yok)',
	function () {
		$GLOBALS['wpdb'] = new QRMS_SHM_Wpdb();
		qrms_shm_sa();
		update_option( 'qmo_branch_id', 'sube-sa' );
		// Elle girilmiş siteKey (uçsuz) modu değiştirmez.
		update_option( 'qmo_qr_site_key', QRMS_SHM_QR );
		update_option( 'qmo_menu_site_key', QRMS_SHM_MENU );
		qrms_shm_oturum( 'masa-504' );
		$GLOBALS['qrms_test']['http'] = function ( $url ) {
			if ( false !== strpos( $url, ':runQuery' ) ) {
				return qrms_shm_yanit( 200, array( array( 'readTime' => '2026-12-20T10:00:00Z' ) ) );
			}
			return qrms_shm_yanit( 200, array( 'name' => 'projects/test-sa/databases/(default)/documents/calls/YENI1', 'fields' => array() ) );
		};

		qrms_assert_same( 'servis_hesabi', QMO_Baglanti::mod(), 'mod' );
		qmo_ajax_garson_cagir();

		qrms_assert_true( $GLOBALS['qrms_test']['json']['success'], 'başarılı' );
		qrms_assert_same( 2, count( $GLOBALS['qrms_test']['http_calls'] ), 'sorgu + yazım' );
		qrms_assert_same( 2, count( qrms_shm_cagrilar( 'firestore.googleapis.com' ) ), 'ikisi de Firestore' );
		qrms_assert_same( 0, count( qrms_shm_cagrilar( 'cloudfunctions.net' ) ), 'Cloud Function yok' );
	}
);

/* =========================================================================
   5) Servis hesabı yokken envanter: fatal/uyarı yok, kapalı
========================================================================= */

qrms_test(
	'envanter (anahtar modu, servis hesabı YOK): her özellik kapalı döner, HTTP yok, PHP uyarısı yok',
	function () {
		qrms_shm_bagla( false );
		// Kaldırılmış servis hesabından önbellekte kalan token da kullanılmamalı.
		set_transient( 'qmo_gcp_token_' . substr( md5( QMO_Firestore::SCOPE_DATASTORE ), 0, 12 ), 'eski-token', 3500 );
		update_option( 'qmo_sepet_aktif', 1 );

		$r = qrms_shm_uyarisiz(
			static function () {
				$o = array();
				$o['sepet']      = qmo_sepet_aktif_mi();
				$o['panel']      = QRMS_SP_Veri::panel_verisi();
				$o['durum']      = QRMS_SP_Veri::durum_degistir( 'X1', 'bekliyor', 'onaylandi' );
				$o['listele']    = QMO_Firestore::call_listele( array( 'since' => '2026-12-20T00:00:00Z' ) );
				$o['oku']        = QMO_Firestore::call_oku( 'X1' );
				$o['siparis']    = qmo_siparis_isle_govde( 'masa-1', array( array( 'urunAdi' => 'Çay', 'adet' => 1 ) ), 'tr', '' );
				$o['uzlastirma'] = QRMS_Siparis_Iptal_Uzlastirma::tur();
				qmo_order_ceviri_tamamla( array( array( 'not' => 'az şekerli' ) ), 'tr', 'projects/test-k/databases/(default)/documents/calls/X1', array() );
				$o['analytics']  = qmo_rest_analytics( new WP_REST_Request() );
				$o['createuser'] = qmo_rest_create_user( new WP_REST_Request() );
				$o['sube']       = QMO_Firestore::sube_var_mi( 'sube-k' );
				return $o;
			}
		);
		$o = $r['sonuc'];

		qrms_assert_same( array(), $r['uyarilar'], 'PHP uyarısı/notice yok' );
		qrms_assert_same( 0, count( $GLOBALS['qrms_test']['http_calls'] ), 'hiçbir HTTP isteği yok (çeviri PATCH dahil)' );
		qrms_assert_same( false, $o['sepet'], 'sepet gizli (ayar açık olsa bile; sipariş akışı kapalı = \'wp\' modu)' );
		qrms_assert_true( is_wp_error( $o['panel'] ), 'servis paneli verisi yok' );
		qrms_assert_true( is_wp_error( $o['durum'] ), 'panel durum değişikliği yok' );
		qrms_assert_true( is_wp_error( $o['listele'] ), 'call_listele hata' );
		qrms_assert_true( is_wp_error( $o['oku'] ), 'call_oku hata' );
		qrms_assert_same( false, $o['siparis']['success'], 'sipariş reddedilir' );
		qrms_assert_same( 500, $o['siparis']['http'], 'sipariş 500 (mevcut mesaj)' );
		// 1.3.1: 'anahtar' modunda uzlaştırma callStatus ile çalışır; aday yokken istek atmaz.
		qrms_assert_same( '', $o['uzlastirma']['kesme'], 'iptal uzlaştırma callStatus yoluyla tur atar' );
		qrms_assert_same( 0, $o['uzlastirma']['get'], 'aday yok: callStatus isteği yok' );
		qrms_assert_same( 500, $o['analytics']->get_status(), '/analytics 500' );
		qrms_assert_same( 500, $o['createuser']->get_status(), '/create-user 500' );
		qrms_assert_true( is_wp_error( $o['sube'] ), 'şube doğrulaması "doğrulanamadı"' );
	}
);

qrms_test(
	'envanter: servis_hesabi modunda sepet ayara uyar (davranış değişmedi); ekranlarda "servis hesabı gerektirir" notu var',
	function () {
		qrms_shm_sa();
		update_option( 'qmo_sepet_aktif', 1 );
		qrms_assert_same( true, qmo_sepet_aktif_mi(), 'servis hesabıyla sepet açık' );
		$GLOBALS['qrms_test']['options'] = array();
		update_option( 'qmo_sepet_aktif', 1 );
		qrms_assert_same( true, qmo_sepet_aktif_mi(), 'hiç yapılandırılmamış site: eski davranış (değişmedi)' );

		qrms_assert_contains( 'Bu özellik servis hesabı gerektirir; personel uygulamasını kullanın.', QMO_Baglanti::sa_gerekli_notu( 'X' ), 'not metni' );
		foreach ( array(
			'modules/qr-servis-paneli/includes/admin/panel-sayfasi.php',
			'modules/qr-servis-paneli/includes/admin/ayarlar-sayfasi.php',
			'modules/restoran-menu/includes/trait-admin-pages.php',
			'modules/restoran-menu/includes/class-siparis-akisi.php',
		) as $f ) {
			qrms_assert_contains( 'QMO_Baglanti::sa_gerekli_notu(', file_get_contents( QRMS_PLUGIN_DIR . $f ), 'not: ' . $f );
		}
		qrms_assert_contains( 'servis hesabı gerektirir', file_get_contents( QRMS_PLUGIN_DIR . 'modules/qr-masa-oturum-guvenligi/firebase-ayarlari-sayfasi.php' ), 'REST uçları satırı' );
		qrms_assert_contains( 'akış açıkken QR siparişi servis hesabı istemez', file_get_contents( QRMS_PLUGIN_DIR . 'modules/restoran-menu/includes/class-siparis-akisi.php' ), 'sipariş akışı ekranında belirtildi (1.3.1)' );
	}
);

/* =========================================================================
   6) Bağlantı testi + servis hesabını kaldırma
========================================================================= */

qrms_test(
	'bağlantı testi: menuStatus (menü anahtarı, GET) + callStatus (QR anahtarı); sonuç Türkçe ve autoload=no',
	function () {
		qrms_shm_bagla();
		$GLOBALS['qrms_test']['http'] = function ( $url ) {
			if ( false !== strpos( $url, '/menuStatus' ) ) {
				return qrms_shm_yanit( 200, array( 'ok' => true, 'surum' => 7, 'tukendiItemIds' => array() ) );
			}
			return qrms_shm_yanit( 200, array( 'durum' => 'yok' ) );
		};
		$t = QMO_Baglanti::test_et();
		qrms_assert_true( $t['basarili'], 'başarılı' );
		qrms_assert_contains( 'Bağlantı çalışıyor', $t['mesaj'], 'Türkçe' );
		qrms_assert_contains( 'sürüm 7', $t['mesaj'], 'sürüm' );
		$m = qrms_shm_cagrilar( '/menuStatus' );
		qrms_assert_contains( 'branchId=sube-k', $m[0]['url'], 'şube sorguda' );
		preg_match( '/^t=(\d+),v1=([0-9a-f]{64})$/', $m[0]['args']['headers']['X-QRS-Signature'], $mm );
		qrms_assert_same( hash_hmac( 'sha256', $mm[1] . '.menuStatus:sube-k', QRMS_SHM_MENU ), $mm[2], 'menuStatus imzası menü anahtarıyla' );
		qrms_assert_same( 1, count( qrms_shm_cagrilar( '/callStatus' ) ), 'callStatus denendi' );
		qrms_assert_same( false, $GLOBALS['qrms_test']['autoload'][ QMO_Baglanti::OPT_SON_TEST ], 'autoload=no' );

		$GLOBALS['qrms_test']['http'] = qrms_shm_yanit( 401, array( 'ok' => false ) );
		$t = QMO_Baglanti::test_et();
		qrms_assert_true( ! $t['basarili'], '401 başarısız' );
		qrms_assert_contains( 'reddedildi', $t['mesaj'], '401 mesajı' );
		qrms_assert_true( is_array( get_transient( QMO_Baglanti::IMZA_HATASI_TRANSIENT ) ), 'yönetici uyarısı' );

		$GLOBALS['qrms_test']['http'] = new WP_Error( 'http_request_failed', 'x' );
		qrms_assert_contains( 'ulaşılamadı', QMO_Baglanti::test_et()['mesaj'], 'ağ mesajı' );
	}
);

qrms_test(
	'kaldırma düğmesi koşulları: ana site gizli; bağlı değil / test yok / başarısız / eşleşmeden eski test → kapalı; başarılı test → etkin',
	function () {
		qrms_assert_same( 'yok', QMO_Baglanti::sa_kaldirma_durumu(), 'servis hesabı yok → bölüm yok' );

		qrms_shm_sa();
		qrms_assert_same( 'bagli_degil', QMO_Baglanti::sa_kaldirma_durumu(), 'bağlı değil' );

		qrms_shm_bagla( true );
		qrms_assert_same( 'test_gerekli', QMO_Baglanti::sa_kaldirma_durumu(), 'test yok' );

		update_option( QMO_Baglanti::OPT_SON_TEST, array( 'basarili' => false, 'zaman' => time(), 'mesaj' => '' ) );
		qrms_assert_same( 'test_gerekli', QMO_Baglanti::sa_kaldirma_durumu(), 'başarısız test' );

		update_option( QMO_Baglanti::OPT_SON_TEST, array( 'basarili' => true, 'zaman' => time() - 3600, 'mesaj' => '' ) );
		qrms_assert_same( 'test_gerekli', QMO_Baglanti::sa_kaldirma_durumu(), 'test son eşleşmeden eski' );

		update_option( QMO_Baglanti::OPT_SON_TEST, array( 'basarili' => true, 'zaman' => time(), 'mesaj' => '' ) );
		qrms_assert_same( 'etkin', QMO_Baglanti::sa_kaldirma_durumu(), 'etkin' );

		update_option( 'qmo_ana_site', true );
		qrms_assert_same( 'ana_site', QMO_Baglanti::sa_kaldirma_durumu(), 'ana site' );
		qrms_assert_same( false, QMO_Baglanti::sa_kaldir(), 'ana sitede silinmez' );
		qrms_assert_true( '' !== (string) get_option( 'qmo_firebase_sa', '' ), 'SA duruyor' );
		ob_start();
		qmo_sa_kaldirma_bolumu( 'x' );
		$h = ob_get_clean();
		qrms_assert_contains( 'ana sitede gösterilmez', $h, 'ana site açıklaması' );
		qrms_assert_true( false === strpos( $h, 'qmo_sa_kaldir_onay' ), 'ana sitede düğme yok' );
	}
);

qrms_test(
	'kaldırma: onaysız silinmez; onayla qmo_firebase_sa + önbellekteki token\'lar silinir, mod anahtar kalır',
	function () {
		$GLOBALS['qrms_test']['can'] = true;
		qrms_shm_bagla( true );
		update_option( QMO_Baglanti::OPT_SON_TEST, array( 'basarili' => true, 'zaman' => time(), 'mesaj' => '' ) );

		ob_start();
		qmo_sa_kaldirma_bolumu( 'x' );
		$h = ob_get_clean();
		qrms_assert_contains( 'name="qmo_sa_kaldir_onay"', $h, 'onay kutusu' );
		qrms_assert_true( false === strpos( $h, 'qmo_sa_kaldir_onay" value="1" required disabled' ), 'etkin' );
		qrms_assert_contains( 'window.confirm(', $h, 'tarayıcı onayı' );

		$_POST = array( 'geri' => 'qrms-analiz-ayarlar' );
		try {
			qmo_sa_kaldir_isle();
		} catch ( QRMS_Test_Redirect $e ) {
			unset( $e );
		}
		qrms_assert_true( '' !== (string) get_option( 'qmo_firebase_sa', '' ), 'onaysız: duruyor' );

		$_POST = array( 'geri' => 'qrms-analiz-ayarlar', 'qmo_sa_kaldir_onay' => '1' );
		try {
			qmo_sa_kaldir_isle();
		} catch ( QRMS_Test_Redirect $e ) {
			unset( $e );
		}
		qrms_assert_same( '', (string) get_option( 'qmo_firebase_sa', '' ), 'silindi' );
		qrms_assert_same( false, get_transient( 'qmo_gcp_token_' . substr( md5( QMO_Firestore::SCOPE_DATASTORE ), 0, 12 ) ), 'token önbelleği silindi' );
		qrms_assert_same( 'anahtar', QMO_Baglanti::mod(), 'mod anahtar' );
		qrms_assert_same( 'success', get_transient( 'qmo_bag_mesaj_' . get_current_user_id() )['tur'], 'başarı mesajı' );
		$_POST = array();

		// Test yokken: düğme kapalı + neden.
		qrms_shm_sa();
		delete_option( QMO_Baglanti::OPT_SON_TEST );
		ob_start();
		qmo_sa_kaldirma_bolumu( 'x' );
		$h = ob_get_clean();
		qrms_assert_contains( 'required disabled', $h, 'kapalı' );
		qrms_assert_contains( 'Bağlantıyı test et', $h, 'neden' );
	}
);

qrms_test(
	'kaldırma: QMO_FIREBASE_SA_JSON sabiti varsa düğme yerine wp-config talimatı (ayrı süreç)',
	function () {
		$d = qrms_shm_alt_surec( 'sabit_sa' );
		qrms_assert_same( 'sabit', $d['durum'], 'durum sabit' );
		qrms_assert_same( false, $d['kaldir'], 'silinmez' );
		qrms_assert_contains( 'QMO_FIREBASE_SA_JSON</code> satırını silin', $d['html'], 'talimat' );
		qrms_assert_true( false === strpos( $d['html'], 'qmo_sa_kaldir_onay' ), 'düğme yok' );
	}
);

/* =========================================================================
   7) Kart + Gelişmiş bölüm, Taşıma, kaldırma (uninstall)
========================================================================= */

qrms_test(
	'kart: bağlı değilken kod alanı + "Şube → Web sitesi → Siteyi bağla"; bağlıyken şube/zaman/test/yeniden bağla; elle alanlar Gelişmiş\'te',
	function () {
		$GLOBALS['qrms_test']['can'] = true;
		ob_start();
		qmo_baglan_karti();
		$h = ob_get_clean();
		qrms_assert_contains( 'Şube → Web sitesi → Siteyi bağla', $h, 'yönerge' );
		qrms_assert_contains( 'name="qmo_baglan_kod"', $h, 'kod alanı' );
		qrms_assert_contains( 'value="qmo_baglan"', $h, 'admin_post eylemi' );
		qrms_assert_true( false === strpos( $h, 'Bağlantıyı test et' ), 'test düğmesi yok' );

		qrms_shm_bagla();
		ob_start();
		qmo_baglan_karti();
		$h = ob_get_clean();
		qrms_assert_contains( '<code>sube-k</code>', $h, 'şube' );
		qrms_assert_contains( 'Bağlanma zamanı', $h, 'zaman' );
		qrms_assert_contains( 'Bağlantıyı test et', $h, 'test' );
		qrms_assert_contains( 'Yeniden bağla', $h, 'yeniden bağla' );
		qrms_assert_true( false === strpos( $h, QRMS_SHM_QR ) && false === strpos( $h, QRMS_SHM_MENU ), 'anahtarlar sayfada yok' );

		ob_start();
		qmo_firebase_ayar_formu();
		$f = ob_get_clean();
		qrms_assert_true( strpos( $f, 'id="qmo-baglan-karti"' ) < strpos( $f, 'id="qmo-firebase-form"' ), 'kart en üstte' );
		qrms_assert_contains( 'Gelişmiş (elle kurulum)', $f, 'katlanır bölüm' );
		$bas = strpos( $f, '<details class="qmo-gelismis">' );
		$son = strpos( $f, '</details>', $bas ); // Kartın "Yeniden bağla" details'i bundan önce kapanır.
		qrms_assert_true( $bas < strpos( $f, 'name="qmo_branch_id"' ), 'şube alanı Gelişmiş içinde' );
		qrms_assert_true( strpos( $f, 'name="qmo_firebase_sa"' ) < $son, 'SA alanı Gelişmiş içinde' );
		qrms_assert_true( $son < strpos( $f, 'name="qmo_ana_site"' ), 'ana site kutusu dışarıda, aynı formda' );

		$bot = file_get_contents( QRMS_PLUGIN_DIR . 'modules/qr-chatbot/includes/admin/admin-sayfa.php' );
		qrms_assert_contains( 'qmo_baglan_karti();', $bot, 'Restoran Verisi ekranında kart' );
		qrms_assert_contains( 'Gelişmiş (elle kurulum)', $bot, 'Restoran Verisi ekranında Gelişmiş' );
		qrms_assert_contains( 'Gelişmiş (elle kurulum)', file_get_contents( QRMS_PLUGIN_DIR . 'modules/restoran-menu/includes/class-siparis-akisi.php' ), 'siteKey alanları Gelişmiş' );
	}
);

qrms_test(
	'Taşıma: yeni bağlantı option\'ları deny listesinde; uninstall bunları siler',
	function () {
		foreach ( array( 'qmo_proje_id', 'qmo_site_uclar', 'qmo_anahtar_epoch', 'qmo_son_eslesme', 'qmo_baglanti_son_test', 'qmo_qr_site_key', 'qmo_menu_site_key' ) as $o ) {
			qrms_assert_same( false, QRMS_Tasima::secenek_izinli( $o ), 'taşınmaz: ' . $o );
		}
		$tas = file_get_contents( QRMS_PLUGIN_DIR . 'includes/class-tasima.php' );
		qrms_assert_contains( 'proje_id|site_uclar|anahtar_epoch|son_eslesme|site_key|baglanti_son_test', $tas, 'deny regex' );

		$un = file_get_contents( QRMS_PLUGIN_DIR . 'uninstall.php' );
		foreach ( array( 'qmo_proje_id', 'qmo_site_uclar', 'qmo_anahtar_epoch', 'qmo_son_eslesme', 'qmo_baglanti_son_test' ) as $o ) {
			qrms_assert_contains( "'" . $o . "'", $un, 'uninstall: ' . $o );
		}
	}
);

qrms_test(
	'RMA sipariş akışı: eşleştirilmiş uç adresi kullanılır; servis hesabısız proje kimliği qmo_proje_id\'den',
	function () {
		qrms_shm_bagla();
		update_option( 'qmo_site_uclar', array_merge( qrms_shm_uclar(), array( 'syncMenu' => 'https://syncmenu-xyz-ew.a.run.app' ) ) );
		qrms_assert_same( 'https://syncmenu-xyz-ew.a.run.app', RMA_Siparis_Akisi::fonksiyon_url( 'syncMenu' ), 'eşleştirilmiş uç' );
		qrms_assert_same( QRMS_SHM_MENU, RMA_Siparis_Akisi::anahtar( 'menu' ), 'ortak anahtar okuyucu' );
		update_option( 'qmo_site_uclar', array() );
		qrms_assert_same( 'https://europe-west1-test-k.cloudfunctions.net/syncMenu', RMA_Siparis_Akisi::fonksiyon_url( 'syncMenu' ), 'uç yoksa proje kimliğinden (qmo_proje_id)' );
	}
);
