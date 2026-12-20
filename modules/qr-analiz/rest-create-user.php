<?php
/**
 * REST: POST /wp-json/qrservis/v1/create-user — merkezi kullanıcı oluşturma.
 *
 * SADECE ANA SİTEDE açılır (qrmenuofficial.com). Şube sitelerinde bu uç
 * kayıtlı DEĞİLDİR — QR Menü → Ayarlar → "Bu site ana sitedir" seçeneği
 * işaretlenmedikçe rota hiç register edilmez.
 *
 * Admin/müdür uygulamada "kullanıcı ekle" dediğinde app buraya istek atar.
 * Endpoint çağıranın Firebase ID token'ını doğrular, rolünü kontrol eder
 * (admin her şeyi, müdür sadece kendi şubesine garson), sonra service
 * account ile hem Auth hesabını hem Firestore users dokümanını oluşturur.
 *
 * @package QR_Menu_Official
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'rest_api_init', 'qmo_rest_create_user_kaydet' );

/**
 * Rotayı kaydet (yalnızca ana sitede).
 */
if ( ! function_exists( 'qmo_rest_create_user_kaydet' ) ) {
	function qmo_rest_create_user_kaydet() {
		if ( ! get_option( 'qmo_ana_site', false ) ) {
			return;
		}
		register_rest_route(
			'qrservis/v1',
			'/create-user',
			array(
				'methods'             => 'POST',
				'callback'            => 'qmo_rest_create_user',
				// Yetki içeride: Firebase ID token + rol kontrolü.
				'permission_callback' => '__return_true',
			)
		);
	}
}

/**
 * İşletme kodu (Faz D) — aiapp functions/src/isletmeKodu.ts ile aynı kurallar;
 * ortak vektörler: tests/fixtures/isletme-kodu.json.
 */
if ( ! function_exists( 'qmo_isletme_kodu_normalize' ) ) {
	/**
	 * trim + küçük harf (dizge değilse boş).
	 *
	 * @param mixed $ham Ham değer.
	 * @return string
	 */
	function qmo_isletme_kodu_normalize( $ham ) {
		return is_string( $ham ) ? strtolower( trim( $ham ) ) : '';
	}
}

if ( ! function_exists( 'qmo_isletme_kodu_dogrula' ) ) {
	/**
	 * Kod doğrulama. null = geçerli; aksi hâlde BOS | UZUNLUK | KARAKTER | AYRILMIS.
	 * Girdi normalize EDİLMEDEN denetlenir.
	 *
	 * @param string $kod Kod.
	 * @return string|null
	 */
	function qmo_isletme_kodu_dogrula( $kod ) {
		$kod = (string) $kod;
		$ayrilmis = array( 'admin', 'test', 'qrservis', 'root', 'system', 'destek', 'support', 'api', 'www', 'demo', 'null', 'undefined', 'yonetim', 'panel', 'app', 'mail', 'isletme', 'sube' );
		if ( '' === $kod ) {
			return 'BOS';
		}
		if ( strlen( $kod ) < 3 || strlen( $kod ) > 20 ) {
			return 'UZUNLUK';
		}
		if ( ! preg_match( '/^[a-z0-9][a-z0-9-]{1,18}[a-z0-9]$/D', $kod ) ) {
			return 'KARAKTER';
		}
		if ( in_array( $kod, $ayrilmis, true ) ) {
			return 'AYRILMIS';
		}
		return null;
	}
}

if ( ! function_exists( 'qmo_isletme_kodu_eposta' ) ) {
	/**
	 * Yeni hesap e-postası: kodlu "<ad>+<kod>@qrservis.local", kodsuz "<ad>@qrservis.local".
	 * Geçersiz ad ("+", "@", boşluk içeren ya da boş) veya kod → null (yanlış biçimde hesap açılmaz).
	 *
	 * @param mixed $ad  Kullanıcı adı.
	 * @param mixed $kod Kod (boş/null = kodsuz).
	 * @return string|null
	 */
	function qmo_isletme_kodu_eposta( $ad, $kod ) {
		$ad = qmo_isletme_kodu_normalize( $ad );
		if ( '' === $ad || preg_match( '/[+@\s]/', $ad ) ) {
			return null;
		}
		$k = qmo_isletme_kodu_normalize( $kod );
		if ( '' === $k ) {
			return $ad . '@qrservis.local';
		}
		if ( null !== qmo_isletme_kodu_dogrula( $k ) ) {
			return null;
		}
		return $ad . '+' . $k . '@qrservis.local';
	}
}

if ( ! function_exists( 'qmo_cu_belge_alani' ) ) {
	/**
	 * Firestore belgesinin metin alanları (servis hesabı token'ıyla).
	 *
	 * @param string $token   Access token.
	 * @param string $project Proje.
	 * @param string $yol     "koleksiyon/belge".
	 * @return array<string,string>|null|WP_Error Alanlar; null = belge yok; WP_Error = okunamadı.
	 */
	function qmo_cu_belge_alani( $token, $project, $yol ) {
		$r = wp_remote_get(
			"https://firestore.googleapis.com/v1/projects/{$project}/databases/(default)/documents/" . implode( '/', array_map( 'rawurlencode', explode( '/', $yol ) ) ),
			array(
				'timeout' => 15,
				'headers' => array( 'Authorization' => 'Bearer ' . $token ),
			)
		);
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		$kod = (int) wp_remote_retrieve_response_code( $r );
		if ( 404 === $kod ) {
			return null;
		}
		if ( 200 !== $kod ) {
			return new WP_Error( 'okunamadi', 'Firestore okunamadı (' . $kod . ')' );
		}
		$d   = json_decode( wp_remote_retrieve_body( $r ), true );
		$out = array();
		foreach ( (array) ( $d['fields'] ?? array() ) as $ad => $v ) {
			$out[ $ad ] = isset( $v['stringValue'] ) ? (string) $v['stringValue'] : '';
		}
		return $out;
	}
}

if ( ! function_exists( 'qmo_cu_ad_cakisiyor_mu' ) ) {
	/**
	 * Kodlu şubede ad çakışması (aiapp staffUser.ts ile aynı kural): aynı kod + aynı ad
	 * VEYA aynı şubede kodsuz (eski biçim) aynı ad. Pasif hesaplar dahil (users sorgusu).
	 *
	 * @param string $token   Access token.
	 * @param string $project Proje.
	 * @param string $ad      Yalın kullanıcı adı.
	 * @param string $kod     İşletme kodu.
	 * @param string $sube    Şube.
	 * @return bool|WP_Error true: çakışır; WP_Error: sorgulanamadı (hesap açılmaz).
	 */
	function qmo_cu_ad_cakisiyor_mu( $token, $project, $ad, $kod, $sube ) {
		$r = wp_remote_post(
			"https://firestore.googleapis.com/v1/projects/{$project}/databases/(default)/documents:runQuery",
			array(
				'timeout' => 15,
				'headers' => array(
					'Authorization' => 'Bearer ' . $token,
					'Content-Type'  => 'application/json',
				),
				'body'    => wp_json_encode(
					array(
						'structuredQuery' => array(
							'from'  => array( array( 'collectionId' => 'users' ) ),
							'where' => array(
								'fieldFilter' => array(
									'field' => array( 'fieldPath' => 'kullaniciAdi' ),
									'op'    => 'EQUAL',
									'value' => array( 'stringValue' => $ad ),
								),
							),
							'limit' => 500,
						),
					)
				),
			)
		);
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		if ( 200 !== (int) wp_remote_retrieve_response_code( $r ) ) {
			return new WP_Error( 'okunamadi', 'Kullanıcı sorgusu başarısız' );
		}
		foreach ( (array) json_decode( wp_remote_retrieve_body( $r ), true ) as $satir ) {
			$f = isset( $satir['document']['fields'] ) ? $satir['document']['fields'] : null;
			if ( ! is_array( $f ) ) {
				continue;
			}
			$k = qmo_isletme_kodu_normalize( isset( $f['isletmeKodu']['stringValue'] ) ? $f['isletmeKodu']['stringValue'] : '' );
			$b = isset( $f['branchId']['stringValue'] ) ? (string) $f['branchId']['stringValue'] : '';
			if ( $k === $kod || ( '' === $k && $b === $sube ) ) {
				return true;
			}
		}
		return false;
	}
}

/**
 * Kullanıcı oluşturma ucu.
 *
 * @param WP_REST_Request $req İstek.
 * @return WP_REST_Response
 */
if ( ! function_exists( 'qmo_rest_create_user' ) ) {
	function qmo_rest_create_user( WP_REST_Request $req ) {

		// Kodlu şube isteği (Faz D): isletmeKodu veya kodluKullaniciAdi varsa. Bu yolda her hata
		// yanıtı `isletmeKodu` taşır; uygulama alanı göremezse "WP eklentisini güncelleyin" der.
		$kodlu     = null !== $req->get_param( 'isletmeKodu' ) || null !== $req->get_param( 'kodluKullaniciAdi' );
		$kod       = qmo_isletme_kodu_normalize( $req->get_param( 'isletmeKodu' ) );
		$hata      = static function ( $msg, $http ) use ( $kodlu, $kod ) {
			$g = array( 'success' => false );
			if ( $kodlu ) {
				$g['isletmeKodu'] = $kod;
			}
			$g['msg'] = $msg;
			return new WP_REST_Response( $g, $http );
		};

		// GÜVENLİK: kullanıcı oluşturma pahalı bir işlemdir (ID token doğrulama,
		// Identity Toolkit + Firestore çağrıları) ve hiçbir hız sınırı yoktu.
		// IP başına saatlik tavan, geçersiz token'larla veya çalıntı ama süresi
		// dolmuş token'larla yapılacak deneme trafiğini sınırlar.
		if ( function_exists( 'qmo_ip_hash' ) && function_exists( 'qmo_sayac_arttir' ) ) {
			$deneme = qmo_sayac_arttir( 'qmo_cu_' . qmo_ip_hash(), HOUR_IN_SECONDS );
			if ( $deneme > 30 ) {
				return $hata( 'Çok fazla istek. Lütfen daha sonra tekrar deneyin.', 429 );
			}
		}

		if ( ! QMO_Firestore::hazir_mi() ) {
			return $hata( 'Firebase yapılandırması eksik.', 500 );
		}
		$project = QMO_Firestore::project_id();

		// 1) Çağıranın ID token'ı.
		$id_token = $req->get_param( 'idToken' );
		if ( ! $id_token ) {
			$auth = $req->get_header( 'authorization' );
			if ( $auth && 0 === stripos( $auth, 'Bearer ' ) ) {
				$id_token = trim( substr( $auth, 7 ) );
			}
		}
		if ( ! $id_token ) {
			return $hata( 'Kimlik doğrulama gerekli', 401 );
		}

		$caller_uid = QMO_Firestore::id_token_dogrula( $id_token, $project );
		if ( is_wp_error( $caller_uid ) ) {
			return $hata( $caller_uid->get_error_message(), 401 );
		}

		// 2) Girdi.
		$sifre     = (string) $req->get_param( 'sifre' );
		$rol       = (string) $req->get_param( 'rol' );
		$ad        = sanitize_text_field( (string) $req->get_param( 'ad' ) );
		$branch_id = sanitize_text_field( (string) $req->get_param( 'branchId' ) );
		$eposta    = '';

		if ( $kodlu ) {
			// Kodlu yolda `kullaniciAdi` alanı yok sayılır; ad kodluKullaniciAdi'ndan gelir.
			$kullanici_adi = qmo_isletme_kodu_normalize( $req->get_param( 'kodluKullaniciAdi' ) );
			if ( null !== qmo_isletme_kodu_dogrula( $kod ) ) {
				return $hata( 'Geçersiz işletme kodu.', 400 );
			}
			$eposta = qmo_isletme_kodu_eposta( $kullanici_adi, $kod );
			if ( null === $eposta ) {
				return $hata( 'Kullanıcı adı geçersiz (ayraç içeremez).', 400 );
			}
		} else {
			$kullanici_adi = strtolower( trim( (string) $req->get_param( 'kullaniciAdi' ) ) );
			// "+" e-posta ayracıdır (kodlu biçimle karışmasın): kodsuz yolda da yasak.
			if ( false !== strpos( $kullanici_adi, '+' ) ) {
				return $hata( 'Kullanıcı adında "+" kullanılamaz.', 400 );
			}
		}

		// Kullanıcı adı e-posta yerel kısmına gireceği için daraltılmış karakter seti.
		if ( ! preg_match( '/^[a-z0-9._-]{3,64}$/', $kullanici_adi ) ) {
			return $hata( 'Kullanıcı adı 3-64 karakter olmalı; sadece harf, rakam, nokta, tire ve alt çizgi kullanılabilir.', 400 );
		}
		if ( strlen( $sifre ) < 6 || ! in_array( $rol, array( 'garson', 'mudur' ), true ) || '' === $branch_id ) {
			return $hata( 'Geçersiz veri (şifre en az 6 karakter)', 400 );
		}

		// 3) Service account token (Identity Toolkit için cloud-platform kapsamı).
		$token = QMO_Firestore::access_token( QMO_Firestore::SCOPE_CLOUD );
		if ( is_wp_error( $token ) ) {
			return $hata( $token->get_error_message(), 500 );
		}

		// 4) Çağıranın rolü/şubesi.
		$caller = QMO_Firestore::kullanici_doc( $token, $project, $caller_uid );
		if ( is_wp_error( $caller ) ) {
			return $hata( 'Yetki bulunamadı', 403 );
		}

		// 5) Yetkilendirme.
		$izin = false;
		if ( 'admin' === $caller['rol'] ) {
			// Admin her şubeye garson veya müdür ekleyebilir.
			$izin = true;
		} elseif ( 'mudur' === $caller['rol'] ) {
			// Müdür sadece kendi şubesine garson ekleyebilir.
			$izin = ( 'garson' === $rol && $branch_id === $caller['branchId'] );
		}
		if ( ! $izin ) {
			return $hata( 'Bu işlem için yetkiniz yok', 403 );
		}

		// 5b) Kodlu şube: kod ŞUBE belgesinden okunur (isteğe güvenilmez) ve kod kaydıyla,
		// e-posta ve ad çakışmasıyla doğrulanır; biri tutmazsa hesap AÇILMAZ.
		if ( $kodlu ) {
			$sube = qmo_cu_belge_alani( $token, $project, 'branches/' . $branch_id );
			if ( is_wp_error( $sube ) ) {
				return $hata( 'Şube doğrulanamadı, tekrar deneyin.', 500 );
			}
			$sube_kod = null === $sube ? '' : qmo_isletme_kodu_normalize( isset( $sube['isletmeKodu'] ) ? $sube['isletmeKodu'] : '' );
			if ( '' === $sube_kod || $sube_kod !== $kod ) {
				return $hata( 'İşletme kodu bu şubeyle eşleşmiyor.', 400 );
			}
			$kayit = qmo_cu_belge_alani( $token, $project, 'isletmeKodlari/' . $kod );
			if ( is_wp_error( $kayit ) ) {
				return $hata( 'İşletme kodu doğrulanamadı, tekrar deneyin.', 500 );
			}
			if ( null === $kayit || ! isset( $kayit['branchId'] ) || $kayit['branchId'] !== $branch_id ) {
				return $hata( 'Şubenin işletme kodu kaydı tutarsız. Yöneticinize başvurun.', 400 );
			}
			if ( ! hash_equals( $eposta, (string) $req->get_param( 'eposta' ) ) ) {
				return $hata( 'E-posta, kullanıcı adı ve işletme koduyla uyuşmuyor.', 400 );
			}
			$cakisma = qmo_cu_ad_cakisiyor_mu( $token, $project, $kullanici_adi, $kod, $branch_id );
			if ( is_wp_error( $cakisma ) ) {
				return $hata( 'Kullanıcı adı denetlenemedi, tekrar deneyin.', 500 );
			}
			if ( $cakisma ) {
				return $hata( 'Bu kullanıcı adı zaten kullanılıyor.', 409 );
			}
		}

		// 6) Auth hesabı oluştur (Identity Toolkit admin).
		$email = $kodlu ? $eposta : $kullanici_adi . '@qrservis.local';

		// Üç ardışık dış istek (hesap oluştur, Firestore yaz, hata halinde
		// geri al) boyunca bağlantı kullanılmaz; tek bırak/geri-al ile sarılır.
		$db_kapali = qmo_db_serbest_birak();

		$acc   = wp_remote_post(
			"https://identitytoolkit.googleapis.com/v1/projects/{$project}/accounts",
			array(
				'timeout' => 15,
				'headers' => array(
					'Authorization' => 'Bearer ' . $token,
					'Content-Type'  => 'application/json',
				),
				'body'    => wp_json_encode(
					array(
						'email'         => $email,
						'password'      => $sifre,
						'emailVerified' => false,
					)
				),
			)
		);
		if ( is_wp_error( $acc ) ) {
			qmo_db_geri_baglan( $db_kapali );
			return $hata( $acc->get_error_message(), 500 );
		}

		$acc_body = json_decode( wp_remote_retrieve_body( $acc ), true );
		if ( 200 !== wp_remote_retrieve_response_code( $acc ) || empty( $acc_body['localId'] ) ) {
			$err = $acc_body['error']['message'] ?? 'Hesap oluşturulamadı';
			$http = 400;
			if ( false !== stripos( $err, 'EMAIL_EXISTS' ) ) {
				$err  = 'Bu kullanıcı adı zaten kullanılıyor';
				$http = $kodlu ? 409 : 400; // Kodlu yol: çakışma 409 (yarış durumunda Auth yakalar).
			}
			qmo_db_geri_baglan( $db_kapali );
			return $hata( $err, $http );
		}
		$new_uid = $acc_body['localId'];

		// 7) Firestore users/{uid} dokümanı.
		$doc = wp_remote_post(
			"https://firestore.googleapis.com/v1/projects/{$project}/databases/(default)/documents/users?documentId=" . rawurlencode( $new_uid ),
			array(
				'timeout' => 15,
				'headers' => array(
					'Authorization' => 'Bearer ' . $token,
					'Content-Type'  => 'application/json',
				),
				'body'    => wp_json_encode(
					array(
						'fields' => array(
							'kullaniciAdi' => array( 'stringValue' => $kullanici_adi ),
							'rol'          => array( 'stringValue' => $rol ),
							'branchId'     => array( 'stringValue' => $branch_id ),
							'ad'           => array( 'stringValue' => $ad ),
							'fcmToken'     => array( 'stringValue' => '' ),
							'createdAt'    => array( 'timestampValue' => gmdate( 'Y-m-d\TH:i:s\Z' ) ),
						) + ( $kodlu ? array( 'isletmeKodu' => array( 'stringValue' => $kod ) ) : array() ),
					)
				),
			)
		);

		// Firestore yazımı başarısızsa Auth hesabını geri al (yetim kalmasın).
		if ( is_wp_error( $doc ) || wp_remote_retrieve_response_code( $doc ) >= 300 ) {
			wp_remote_post(
				"https://identitytoolkit.googleapis.com/v1/projects/{$project}/accounts:delete",
				array(
					'timeout' => 15,
					'headers' => array(
						'Authorization' => 'Bearer ' . $token,
						'Content-Type'  => 'application/json',
					),
					'body'    => wp_json_encode( array( 'localId' => $new_uid ) ),
				)
			);
			qmo_db_geri_baglan( $db_kapali );
			return $hata( 'Kullanıcı kaydı tamamlanamadı, işlem geri alındı.', 500 );
		}

		qmo_db_geri_baglan( $db_kapali );

		return new WP_REST_Response(
			array(
				'success'     => true,
				'uid'         => $new_uid,
				'isletmeKodu' => $kodlu ? $kod : '',
				'email'       => $email,
			),
			200
		);
	}
}
