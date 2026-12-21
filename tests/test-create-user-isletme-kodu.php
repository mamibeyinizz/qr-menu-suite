<?php
/**
 * Faz D-WP (1.3.3) — /create-user işletme kodu uyumu.
 *
 * Yükleyen: tests/test-suite.php, test-servis-hesapsiz-mod.php'DEN SONRA (qrms_shm_* yardımcıları,
 * rest-create-user.php ve QMO_Baglanti oradan yüklenir). Doğrudan çalıştırmayın.
 *
 * Gerçek ağ yok: Firestore / Identity Toolkit yanıtları URL'ye göre taklit edilir; ID token,
 * testte üretilen RSA anahtarıyla gerçekten imzalanır (sertifika önbelleği transient'e konur).
 *
 * @package QR_Menu_Suite
 */

echo "\n/create-user işletme kodu (Faz D-WP) — vektörler, kodlu/kodsuz yol, çakışma, yetki\n";

if ( ! class_exists( 'QRMS_CU_Request' ) ) {
	/** Parametreli REST isteği taklidi. */
	class QRMS_CU_Request extends WP_REST_Request {
		public $p = array();
		public function __construct( array $p = array() ) {
			$this->p = $p;
		}
		public function get_param( $k ) {
			return array_key_exists( $k, $this->p ) ? $this->p[ $k ] : null;
		}
		public function get_header( $k ) {
			return null;
		}
	}
}

/**
 * Testte imzalanmış ID token üretir; sertifikayı önbelleğe koyar.
 *
 * @param string $uid Çağıran uid.
 * @return string
 */
function qrms_cu_token( $uid ) {
	static $anahtar = null, $sert = null;
	if ( null === $anahtar ) {
		$anahtar = openssl_pkey_new( array( 'private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA ) );
		$csr     = openssl_csr_new( array( 'commonName' => 'test' ), $anahtar );
		$x509    = openssl_csr_sign( $csr, null, $anahtar, 1 );
		openssl_x509_export( $x509, $sert );
	}
	set_transient( 'qrservis_secure_certs', array( 'kid1' => $sert ), 3600 );
	$proje = QMO_Firestore::project_id();
	$b64   = static function ( $d ) {
		return rtrim( strtr( base64_encode( $d ), '+/', '-_' ), '=' );
	};
	$h = $b64( wp_json_encode( array( 'alg' => 'RS256', 'kid' => 'kid1' ) ) );
	$p = $b64( wp_json_encode( array( 'aud' => $proje, 'iss' => 'https://securetoken.google.com/' . $proje, 'exp' => time() + 600, 'sub' => $uid ) ) );
	openssl_sign( $h . '.' . $p, $imza, $anahtar, OPENSSL_ALGO_SHA256 );
	return $h . '.' . $p . '.' . $b64( $imza );
}

/**
 * Ortam + sahte uçlar.
 *
 * @param array $o caller (rol, branchId), sube (isletmeKodu|null|'yok'), kayit (branchId|null), kullanicilar (runQuery satırları), email_var.
 * @return void
 */
function qrms_cu_ortam( array $o = array() ) {
	$o = $o + array(
		'caller'       => array( 'rol' => 'admin', 'branchId' => 'b0' ),
		'sube'         => 'kafe',
		'kayit'        => 'b1',
		'kullanicilar' => array(),
		'email_var'    => false,
	);
	$GLOBALS['wpdb'] = new QRMS_SHM_Wpdb();
	qrms_shm_sa();
	update_option( 'qmo_ana_site', 1 );
	set_transient( 'qmo_gcp_token_' . substr( md5( QMO_Firestore::SCOPE_CLOUD ), 0, 12 ), 'test-token', 3500 );
	$str = static function ( $v ) {
		return array( 'stringValue' => $v );
	};
	$GLOBALS['qrms_test']['http'] = static function ( $url, $args ) use ( $o, $str ) {
		$gov = function ( $k, $g ) {
			return qrms_shm_yanit( $k, $g );
		};
		if ( false !== strpos( $url, 'identitytoolkit.googleapis.com' ) ) {
			if ( false !== strpos( $url, 'accounts:delete' ) ) {
				return $gov( 200, array() );
			}
			return $o['email_var'] ? $gov( 400, array( 'error' => array( 'message' => 'EMAIL_EXISTS' ) ) ) : $gov( 200, array( 'localId' => 'yeni-uid' ) );
		}
		if ( false !== strpos( $url, 'documents:runQuery' ) ) {
			$satirlar = array();
			foreach ( $o['kullanicilar'] as $k ) {
				$f = array( 'branchId' => $str( $k['branchId'] ) );
				if ( ! empty( $k['isletmeKodu'] ) ) {
					$f['isletmeKodu'] = $str( $k['isletmeKodu'] );
				}
				$satirlar[] = array( 'document' => array( 'fields' => $f ) );
			}
			return $gov( 200, $satirlar ?: array( array( 'readTime' => 'x' ) ) );
		}
		if ( false !== strpos( $url, 'users?documentId=' ) ) {
			return $gov( 200, array( 'name' => 'x' ) );
		}
		if ( false !== strpos( $url, '/documents/users/' ) ) {
			return $gov( 200, array( 'fields' => array( 'rol' => $str( $o['caller']['rol'] ), 'branchId' => $str( $o['caller']['branchId'] ) ) ) );
		}
		if ( false !== strpos( $url, '/documents/branches/' ) ) {
			if ( null === $o['sube'] ) {
				return $gov( 200, array( 'fields' => array( 'ad' => $str( 'Şube' ) ) ) ); // Kod alanı yok.
			}
			return 'yok' === $o['sube'] ? $gov( 404, array() ) : $gov( 200, array( 'fields' => array( 'isletmeKodu' => $str( $o['sube'] ) ) ) );
		}
		if ( false !== strpos( $url, '/documents/isletmeKodlari/' ) ) {
			return null === $o['kayit'] ? $gov( 404, array() ) : $gov( 200, array( 'fields' => array( 'branchId' => $str( $o['kayit'] ) ) ) );
		}
		return $gov( 599, array( 'hata' => 'beklenmeyen ' . $url ) );
	};
}

/**
 * Kodlu istek parametreleri.
 *
 * @param array $ek Üzerine yazılacaklar.
 * @return array
 */
function qrms_cu_kodlu( array $ek = array() ) {
	return $ek + array(
		'idToken'           => qrms_cu_token( 'caller-uid' ),
		'kodluKullaniciAdi' => 'ali',
		'isletmeKodu'       => 'kafe',
		'eposta'            => 'ali+kafe@qrservis.local',
		'sifre'             => 'secret1',
		'rol'               => 'garson',
		'ad'                => 'Ali Veli',
		'branchId'          => 'b1',
	);
}

/**
 * Kodsuz (eski) istek parametreleri.
 *
 * @param array $ek Üzerine yazılacaklar.
 * @return array
 */
function qrms_cu_eski( array $ek = array() ) {
	return $ek + array(
		'idToken'      => qrms_cu_token( 'caller-uid' ),
		'kullaniciAdi' => 'ali',
		'sifre'        => 'secret1',
		'rol'          => 'garson',
		'ad'           => 'Ali Veli',
		'branchId'     => 'b1',
	);
}

/**
 * Ucu çağırır; PHP uyarısı yakalanır.
 *
 * @param array $p Parametreler.
 * @return WP_REST_Response
 */
function qrms_cu_cagir( array $p ) {
	$r = qrms_shm_uyarisiz(
		static function () use ( $p ) {
			return qmo_rest_create_user( new QRMS_CU_Request( $p ) );
		}
	);
	qrms_assert_same( array(), $r['uyarilar'], 'PHP uyarısı yok' );
	return $r['sonuc'];
}

/**
 * Hesap açma isteği (Identity Toolkit) sayısı.
 *
 * @return int
 */
function qrms_cu_hesap_istekleri() {
	$n = 0;
	foreach ( $GLOBALS['qrms_test']['http_calls'] as $c ) {
		if ( false !== strpos( $c['url'], 'identitytoolkit' ) && false === strpos( $c['url'], 'accounts:delete' ) ) {
			++$n;
		}
	}
	return $n;
}

/* =========================================================================
   1) Ortak vektörler (tests/fixtures/isletme-kodu.json = aiapp bc1c222)
========================================================================= */

qrms_test(
	'vektörler: e-posta, kodGecerli, kodGecersiz, ayrilmis (aiapp ile aynı dosya)',
	function () {
		$v = json_decode( file_get_contents( QRMS_PLUGIN_DIR . 'tests/fixtures/isletme-kodu.json' ), true );
		qrms_assert_true( is_array( $v ) && ! empty( $v['_kaynak'] ) && false !== strpos( $v['_kaynak'], 'bc1c222' ), 'kaynak commit notu' );
		qrms_assert_same( '+', $v['ayrac'], 'ayraç' );
		qrms_assert_same( 'qrservis.local', $v['alanAdi'], 'alan adı' );

		foreach ( $v['eposta'] as $i => $c ) {
			$e = qmo_isletme_kodu_eposta( $c['kullaniciAdi'], $c['kod'] );
			if ( ! empty( $c['hata'] ) ) {
				qrms_assert_same( null, $e, "eposta[$i] hata bekleniyor" );
			} else {
				qrms_assert_same( $c['beklenen'], $e, "eposta[$i]" );
			}
		}
		foreach ( $v['kodGecerli'] as $k ) {
			qrms_assert_same( null, qmo_isletme_kodu_dogrula( $k ), "geçerli: $k" );
		}
		foreach ( $v['kodGecersiz'] as $k ) {
			qrms_assert_true( null !== qmo_isletme_kodu_dogrula( $k ), 'geçersiz: ' . $k );
		}
		foreach ( $v['ayrilmis'] as $k ) {
			qrms_assert_same( 'AYRILMIS', qmo_isletme_kodu_dogrula( $k ), "ayrılmış: $k" );
		}
		qrms_assert_same( 'BOS', qmo_isletme_kodu_dogrula( '' ), 'boş' );
		qrms_assert_same( 'UZUNLUK', qmo_isletme_kodu_dogrula( 'ab' ), 'kısa' );
		qrms_assert_same( 'KARAKTER', qmo_isletme_kodu_dogrula( '-abc' ), 'karakter' );
	}
);

/* =========================================================================
   2) Kodlu yol
========================================================================= */

qrms_test(
	'kodlu başarı: e-posta birebir, users alanları (yalın ad + isletmeKodu), yanıtta isletmeKodu + email; kullaniciAdi alanı yok sayılır',
	function () {
		qrms_cu_ortam();
		$r = qrms_cu_cagir( qrms_cu_kodlu( array( 'kullaniciAdi' => 'baska-ad' ) ) );
		qrms_assert_same( 200, $r->status, '200' );
		qrms_assert_same( array( 'success' => true, 'uid' => 'yeni-uid', 'isletmeKodu' => 'kafe', 'email' => 'ali+kafe@qrservis.local' ), $r->data, 'yanıt' );

		$ac = null;
		$us = null;
		foreach ( $GLOBALS['qrms_test']['http_calls'] as $c ) {
			if ( false !== strpos( $c['url'], 'identitytoolkit' ) && false === strpos( $c['url'], ':delete' ) ) {
				$ac = json_decode( $c['args']['body'], true );
			}
			if ( false !== strpos( $c['url'], 'users?documentId=' ) ) {
				$us = json_decode( $c['args']['body'], true );
			}
		}
		qrms_assert_same( 'ali+kafe@qrservis.local', $ac['email'], 'Auth e-postası' );
		$f = $us['fields'];
		qrms_assert_same( 'ali', $f['kullaniciAdi']['stringValue'], 'yalın ad' );
		qrms_assert_same( 'kafe', $f['isletmeKodu']['stringValue'], 'isletmeKodu' );
		qrms_assert_same( 'garson', $f['rol']['stringValue'], 'rol' );
		qrms_assert_same( 'b1', $f['branchId']['stringValue'], 'şube' );
		qrms_assert_same( 'Ali Veli', $f['ad']['stringValue'], 'ad' );
		qrms_assert_same( '', $f['fcmToken']['stringValue'], 'fcmToken' );
		qrms_assert_true( isset( $f['createdAt']['timestampValue'] ), 'createdAt' );
		qrms_assert_same( array( 'kullaniciAdi', 'rol', 'branchId', 'ad', 'fcmToken', 'createdAt', 'isletmeKodu' ), array_keys( $f ), 'alan kümesi' );

		// Büyük harf / boşluk normalize edilir.
		qrms_cu_ortam();
		$r = qrms_cu_cagir( qrms_cu_kodlu( array( 'kodluKullaniciAdi' => ' Ali ', 'isletmeKodu' => ' KAFE ' ) ) );
		qrms_assert_same( 200, $r->status, 'normalize' );
	}
);

qrms_test(
	'kodlu: şubede kod yok / eşleşmiyor / isletmeKodlari uyuşmuyor ya da yok / geçersiz kod → 400, hesap açılmaz, hata yanıtı isletmeKodu taşır',
	function () {
		foreach ( array(
			'şubede kod yok'         => array( array( 'sube' => null ), array() ),
			'şube belgesi yok'       => array( array( 'sube' => 'yok' ), array() ),
			'istekteki kod farklı'   => array( array(), array( 'isletmeKodu' => 'baska', 'eposta' => 'ali+baska@qrservis.local' ) ),
			'kayıt başka şubeye ait' => array( array( 'kayit' => 'b9' ), array() ),
			'kayıt yok'              => array( array( 'kayit' => null ), array() ),
			'ayrılmış kod'           => array( array(), array( 'isletmeKodu' => 'admin', 'eposta' => 'ali+admin@qrservis.local' ) ),
			'tire ile başlayan kod'  => array( array(), array( 'isletmeKodu' => '-kafe', 'eposta' => 'ali+-kafe@qrservis.local' ) ),
		) as $ad => $s ) {
			qrms_cu_ortam( $s[0] );
			$r = qrms_cu_cagir( qrms_cu_kodlu( $s[1] ) );
			qrms_assert_same( 400, $r->status, $ad . ': 400' );
			qrms_assert_same( false, $r->data['success'], $ad . ': başarısız' );
			qrms_assert_true( array_key_exists( 'isletmeKodu', $r->data ), $ad . ': yanıtta isletmeKodu (uygulama "güncelleyin" demesin)' );
			qrms_assert_same( 0, qrms_cu_hesap_istekleri(), $ad . ': hesap açılmadı' );
		}
	}
);

qrms_test(
	'kodlu: e-posta uyuşmazlığı → 400 (eksik, başka ad, başka kod, kodsuz biçim)',
	function () {
		foreach ( array( '', 'ali@qrservis.local', 'veli+kafe@qrservis.local', 'ali+baska@qrservis.local', 'ALI+kafe@qrservis.local', 'ali+kafe@qrservis.local ' ) as $e ) {
			qrms_cu_ortam();
			$r = qrms_cu_cagir( qrms_cu_kodlu( array( 'eposta' => $e ) ) );
			qrms_assert_same( 400, $r->status, 'eposta "' . $e . '" → 400' );
			qrms_assert_same( 'kafe', $r->data['isletmeKodu'], 'hata yanıtında kod' );
			qrms_assert_same( 0, qrms_cu_hesap_istekleri(), 'hesap açılmadı' );
		}
		// Ad "+" içeremez (e-posta ayracı).
		qrms_cu_ortam();
		$r = qrms_cu_cagir( qrms_cu_kodlu( array( 'kodluKullaniciAdi' => 'al+i', 'eposta' => 'al+i+kafe@qrservis.local' ) ) );
		qrms_assert_same( 400, $r->status, '"+" içeren ad' );
		// kodluKullaniciAdi olmadan (yalnız isletmeKodu) → 400.
		qrms_cu_ortam();
		$p = qrms_cu_kodlu();
		unset( $p['kodluKullaniciAdi'] );
		qrms_assert_same( 400, qrms_cu_cagir( $p )->status, 'ad yok' );
	}
);

qrms_test(
	'kodlu çakışma → 409: aynı kod + aynı ad; aynı şubede eski biçimli aynı ad; başka şubedeki eski biçim / başka kod çakışmaz; Auth EMAIL_EXISTS da 409',
	function () {
		foreach ( array(
			'aynı kod + aynı ad'     => array( array( 'branchId' => 'b1', 'isletmeKodu' => 'kafe' ) ),
			'başka şube, aynı kod'   => array( array( 'branchId' => 'b7', 'isletmeKodu' => 'kafe' ) ),
			'eski biçim, aynı şube'  => array( array( 'branchId' => 'b1' ) ),
		) as $ad => $k ) {
			qrms_cu_ortam( array( 'kullanicilar' => $k ) );
			$r = qrms_cu_cagir( qrms_cu_kodlu() );
			qrms_assert_same( 409, $r->status, $ad . ': 409' );
			qrms_assert_same( 'kafe', $r->data['isletmeKodu'], $ad . ': kod' );
			qrms_assert_same( 0, qrms_cu_hesap_istekleri(), $ad . ': hesap açılmadı' );
		}
		foreach ( array(
			'eski biçim, başka şube' => array( array( 'branchId' => 'b7' ) ),
			'başka kod'              => array( array( 'branchId' => 'b1', 'isletmeKodu' => 'diger' ) ),
		) as $ad => $k ) {
			qrms_cu_ortam( array( 'kullanicilar' => $k ) );
			qrms_assert_same( 200, qrms_cu_cagir( qrms_cu_kodlu() )->status, $ad . ': çakışmaz' );
		}
		qrms_cu_ortam( array( 'email_var' => true ) );
		qrms_assert_same( 409, qrms_cu_cagir( qrms_cu_kodlu() )->status, 'Auth e-posta var → 409' );
		$q = array_values( array_filter( $GLOBALS['qrms_test']['http_calls'], static function ( $c ) {
			return false !== strpos( $c['url'], 'runQuery' );
		} ) );
		$b = json_decode( $q[0]['args']['body'], true );
		qrms_assert_same( 'ali', $b['structuredQuery']['where']['fieldFilter']['value']['stringValue'], 'sorgu yalın ada göre' );
	}
);

/* =========================================================================
   3) Yetki (değişmedi)
========================================================================= */

qrms_test(
	'yetki: müdür başka şubeye 403 (şube/kod okunmadan); kendi şubesine garson 200; müdür rolü ekleyemez 403; geçersiz/eksik token 401',
	function () {
		qrms_cu_ortam( array( 'caller' => array( 'rol' => 'mudur', 'branchId' => 'b9' ) ) );
		$r = qrms_cu_cagir( qrms_cu_kodlu() );
		qrms_assert_same( 403, $r->status, 'başka şube' );
		qrms_assert_same( 'kafe', $r->data['isletmeKodu'], '403 yanıtında da kod' );
		qrms_assert_same( 0, count( array_filter( $GLOBALS['qrms_test']['http_calls'], static function ( $c ) {
			return false !== strpos( $c['url'], '/documents/branches/' ) || false !== strpos( $c['url'], 'isletmeKodlari' );
		} ) ), 'yetkisizde şube/kod belgesi okunmadı' );
		qrms_assert_same( 0, qrms_cu_hesap_istekleri(), 'hesap yok' );

		qrms_cu_ortam( array( 'caller' => array( 'rol' => 'mudur', 'branchId' => 'b1' ) ) );
		qrms_assert_same( 200, qrms_cu_cagir( qrms_cu_kodlu() )->status, 'kendi şubesi' );
		qrms_cu_ortam( array( 'caller' => array( 'rol' => 'mudur', 'branchId' => 'b1' ) ) );
		qrms_assert_same( 403, qrms_cu_cagir( qrms_cu_kodlu( array( 'rol' => 'mudur' ) ) )->status, 'müdür müdür ekleyemez' );
		qrms_cu_ortam( array( 'caller' => array( 'rol' => 'garson', 'branchId' => 'b1' ) ) );
		qrms_assert_same( 403, qrms_cu_cagir( qrms_cu_kodlu() )->status, 'garson ekleyemez' );

		qrms_cu_ortam();
		qrms_assert_same( 401, qrms_cu_cagir( qrms_cu_kodlu( array( 'idToken' => 'bozuk' ) ) )->status, 'bozuk token' );
		qrms_assert_same( 401, qrms_cu_cagir( qrms_cu_kodlu( array( 'idToken' => null ) ) )->status, 'token yok' );
	}
);

/* =========================================================================
   4) Kodsuz (eski) yol
========================================================================= */

qrms_test(
	'kodsuz yol: davranış aynı (e-posta <ad>@qrservis.local, users alanları aynı, şube/kod okunmaz); yanıta isletmeKodu:"" ve email eklendi',
	function () {
		qrms_cu_ortam();
		$r = qrms_cu_cagir( qrms_cu_eski() );
		qrms_assert_same( 200, $r->status, '200' );
		qrms_assert_same( array( 'success' => true, 'uid' => 'yeni-uid', 'isletmeKodu' => '', 'email' => 'ali@qrservis.local' ), $r->data, 'yanıt' );
		foreach ( $GLOBALS['qrms_test']['http_calls'] as $c ) {
			qrms_assert_true( false === strpos( $c['url'], '/documents/branches/' ) && false === strpos( $c['url'], 'isletmeKodlari' ) && false === strpos( $c['url'], 'runQuery' ), 'kodsuzda ek okuma yok: ' . $c['url'] );
			if ( false !== strpos( $c['url'], 'users?documentId=' ) ) {
				$f = json_decode( $c['args']['body'], true )['fields'];
				qrms_assert_same( array( 'kullaniciAdi', 'rol', 'branchId', 'ad', 'fcmToken', 'createdAt' ), array_keys( $f ), 'alan kümesi bugünkü gibi' );
				qrms_assert_same( 'ali', $f['kullaniciAdi']['stringValue'], 'ad' );
			}
			if ( false !== strpos( $c['url'], 'identitytoolkit' ) && false === strpos( $c['url'], ':delete' ) ) {
				qrms_assert_same( 'ali@qrservis.local', json_decode( $c['args']['body'], true )['email'], 'Auth e-postası' );
			}
		}

		// Hatalar bugünkü biçimde: isletmeKodu alanı yok; EMAIL_EXISTS 400.
		qrms_cu_ortam( array( 'email_var' => true ) );
		$r = qrms_cu_cagir( qrms_cu_eski() );
		qrms_assert_same( 400, $r->status, 'EMAIL_EXISTS 400 (bugünkü)' );
		qrms_assert_same( array( 'success' => false, 'msg' => 'Bu kullanıcı adı zaten kullanılıyor' ), $r->data, 'hata biçimi aynı' );
		qrms_cu_ortam();
		$r = qrms_cu_cagir( qrms_cu_eski( array( 'sifre' => '123' ) ) );
		qrms_assert_same( array( 'success' => false, 'msg' => 'Geçersiz veri (şifre en az 6 karakter)' ), $r->data, 'doğrulama hatası aynı' );
	}
);

qrms_test(
	'kodsuz yol: kullanıcı adında "+" reddedilir (400, ağ yok); diğer karakter kuralları aynı',
	function () {
		qrms_cu_ortam();
		$r = qrms_cu_cagir( qrms_cu_eski( array( 'kullaniciAdi' => 'ali+kafe' ) ) );
		qrms_assert_same( 400, $r->status, '+ reddi' );
		qrms_assert_false( array_key_exists( 'isletmeKodu', $r->data ), 'kodsuz hata yanıtında isletmeKodu yok' );
		qrms_assert_same( 0, qrms_cu_hesap_istekleri(), 'hesap açılmadı' );
		foreach ( array( 'ab', 'a b c', 'ali@x', 'ALİ' ) as $kotu ) {
			qrms_cu_ortam();
			qrms_assert_same( 400, qrms_cu_cagir( qrms_cu_eski( array( 'kullaniciAdi' => $kotu ) ) )->status, "'$kotu' reddedilir" );
		}
		qrms_cu_ortam();
		qrms_assert_same( 200, qrms_cu_cagir( qrms_cu_eski( array( 'kullaniciAdi' => ' Ali.Veli_1-x ' ) ) )->status, 'normalize edilen geçerli ad' );
	}
);

qrms_test(
	'sürüm 1.3.3 + README "İşletme kodu" notu',
	function () {
		$ana = file_get_contents( QRMS_PLUGIN_DIR . 'qr-menu-suite.php' );
		qrms_assert_true( (bool) preg_match( '/^ \* Version:\s+(\S+)$/m', $ana, $qrms_sv ) && version_compare( $qrms_sv[1], '1.3.3', '>=' ), 'başlık (≥ 1.3.3)' );
		qrms_assert_contains( "define( 'QRMS_VERSION', '" . $qrms_sv[1] . "' );", $ana, 'sabit = başlık' );
		$r = file_get_contents( QRMS_PLUGIN_DIR . 'README.md' );
		qrms_assert_contains( '### İşletme kodu', $r, 'bölüm' );
		qrms_assert_contains( '**1.3.3**', $r, 'sürüm notu' );
	}
);
