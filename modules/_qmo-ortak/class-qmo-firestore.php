<?php
/**
 * QMO Firestore — Google service account ile Firestore erişimi.
 *
 * GÜVENLİK NOTU
 * -------------
 * Service account JSON'ı KOD İÇİNE GÖMÜLMEZ. Eski WPCode snippet'lerinde
 * özel anahtar düz metin olarak dosyanın içindeydi; anahtarı gören herkes
 * Firebase projesine tam yetkiyle erişebiliyordu. Artık şu sırayla aranır:
 *
 *   1. wp-config.php içindeki QMO_FIREBASE_SA_JSON sabiti  (ÖNERİLEN)
 *   2. qmo_firebase_sa option'ı (Ayarlar sayfasından yapıştırılır)
 *   3. Eski qrservis_service_account_json() fonksiyonu (hâlâ aktif bir
 *      snippet varsa geçiş dönemi için okunur)
 *
 * @package QR_Menu_Official
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'QMO_Firestore' ) ) {

	/**
	 * Firestore / Identity Toolkit istemcisi.
	 */
	class QMO_Firestore {

		/** Firestore okuma-yazma kapsamı. */
		const SCOPE_DATASTORE = 'https://www.googleapis.com/auth/datastore';

		/** Hem Firestore hem Identity Toolkit (kullanıcı oluşturma) kapsamı. */
		const SCOPE_CLOUD = 'https://www.googleapis.com/auth/cloud-platform';

		/**
		 * Service account JSON metni.
		 *
		 * @return string
		 */
		public static function sa_json() {
			if ( defined( 'QMO_FIREBASE_SA_JSON' ) && QMO_FIREBASE_SA_JSON ) {
				return (string) QMO_FIREBASE_SA_JSON;
			}
			$opt = get_option( 'qmo_firebase_sa', '' );
			if ( $opt ) {
				return (string) $opt;
			}
			if ( function_exists( 'qrservis_service_account_json' ) ) {
				return (string) qrservis_service_account_json();
			}
			return '';
		}

		/**
		 * Çözümlenmiş service account dizisi.
		 *
		 * @return array
		 */
		public static function sa() {
			$json = self::sa_json();
			if ( '' === $json ) {
				return array();
			}
			$d = json_decode( $json, true );
			return is_array( $d ) ? $d : array();
		}

		/**
		 * Yapılandırma tamam mı?
		 *
		 * @return bool
		 */
		public static function hazir_mi() {
			$sa = self::sa();
			return ! empty( $sa['client_email'] ) && ! empty( $sa['private_key'] );
		}

		/**
		 * Firebase proje kimliği: servis hesabından; yoksa eşleştirmede kaydedilen qmo_proje_id.
		 *
		 * @return string
		 */
		public static function project_id() {
			$sa = self::sa();
			if ( ! empty( $sa['project_id'] ) ) {
				return (string) $sa['project_id'];
			}
			$p = (string) get_option( 'qmo_proje_id', '' );
			return preg_match( '/^[a-z0-9-]{4,40}$/', $p ) ? $p : '';
		}

		/**
		 * Bu sitenin şube kimliği.
		 *
		 * @return string
		 */
		public static function branch_id() {
			// Eski snippet'ler sabitle tanımlıyordu; varsa ona öncelik ver.
			if ( defined( 'QRSERVIS_BRANCH_ID' ) && QRSERVIS_BRANCH_ID ) {
				return (string) QRSERVIS_BRANCH_ID;
			}
			return (string) get_option( 'qmo_branch_id', '' );
		}

		/**
		 * base64url kodlama.
		 *
		 * @param string $data Veri.
		 * @return string
		 */
		public static function b64url_encode( $data ) {
			return rtrim( strtr( base64_encode( $data ), '+/', '-_' ), '=' );
		}

		/**
		 * base64url çözme.
		 *
		 * @param string $data Veri.
		 * @return string
		 */
		public static function b64url_decode( $data ) {
			$pad = strlen( $data ) % 4;
			if ( $pad ) {
				$data .= str_repeat( '=', 4 - $pad );
			}
			return base64_decode( strtr( $data, '-_', '+/' ) );
		}

		/**
		 * Service account ile OAuth2 access token üret (JWT bearer akışı).
		 * Token ~1 saat geçerli; kapsam başına 3500 sn cache'lenir.
		 *
		 * @param string $scope İstenen OAuth kapsamı.
		 * @return string|WP_Error
		 */
		public static function access_token( $scope = self::SCOPE_DATASTORE ) {
			// Servis hesabı kaldırıldıysa önbellekte kalmış token da kullanılmaz.
			if ( ! self::hazir_mi() ) {
				return new WP_Error( 'sa', 'Firebase service account tanımlı değil. QR Menü → Ayarlar bölümünden ekleyin.' );
			}

			$cache_key = 'qmo_gcp_token_' . substr( md5( $scope ), 0, 12 );
			$cached    = get_transient( $cache_key );
			if ( $cached ) {
				return $cached;
			}

			$sa = self::sa();
			if ( empty( $sa['client_email'] ) || empty( $sa['private_key'] ) ) {
				return new WP_Error( 'sa', 'Firebase service account tanımlı değil. QR Menü → Ayarlar bölümünden ekleyin.' );
			}

			$now   = time();
			$input = self::b64url_encode( wp_json_encode( array( 'alg' => 'RS256', 'typ' => 'JWT' ) ) ) . '.' .
				self::b64url_encode(
					wp_json_encode(
						array(
							'iss'   => $sa['client_email'],
							'scope' => $scope,
							'aud'   => 'https://oauth2.googleapis.com/token',
							'iat'   => $now,
							'exp'   => $now + 3600,
						)
					)
				);

			$sig = '';
			if ( ! openssl_sign( $input, $sig, $sa['private_key'], OPENSSL_ALGO_SHA256 ) ) {
				return new WP_Error( 'sign', 'JWT imzalanamadı (private_key hatalı olabilir).' );
			}

			$resp = wp_remote_post(
				'https://oauth2.googleapis.com/token',
				array(
					'timeout' => 15,
					'body'    => array(
						'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
						'assertion'  => $input . '.' . self::b64url_encode( $sig ),
					),
				)
			);
			if ( is_wp_error( $resp ) ) {
				return $resp;
			}

			$data = json_decode( wp_remote_retrieve_body( $resp ), true );
			if ( empty( $data['access_token'] ) ) {
				return new WP_Error( 'token', 'Access token alınamadı.' );
			}

			set_transient( $cache_key, $data['access_token'], 3500 );
			return $data['access_token'];
		}

		/**
		 * Çağıranın Firebase ID token'ını doğrula → uid.
		 *
		 * @param string $id_token   İstemciden gelen ID token.
		 * @param string $project_id Beklenen proje kimliği.
		 * @return string|WP_Error
		 */
		public static function id_token_dogrula( $id_token, $project_id ) {
			$parts = explode( '.', (string) $id_token );
			if ( 3 !== count( $parts ) ) {
				return new WP_Error( 'token', 'Token biçimi hatalı' );
			}

			$header  = json_decode( self::b64url_decode( $parts[0] ), true );
			$payload = json_decode( self::b64url_decode( $parts[1] ), true );
			if ( empty( $header['kid'] ) || empty( $payload ) ) {
				return new WP_Error( 'token', 'Token çözülemedi' );
			}

			// Google public sertifikaları (6 saat cache).
			$certs = get_transient( 'qrservis_secure_certs' );
			if ( ! $certs ) {
				$r = wp_remote_get(
					'https://www.googleapis.com/robot/v1/metadata/x509/securetoken@system.gserviceaccount.com',
					array( 'timeout' => 15 )
				);
				if ( is_wp_error( $r ) ) {
					return $r;
				}
				$certs = json_decode( wp_remote_retrieve_body( $r ), true );
				if ( ! $certs ) {
					return new WP_Error( 'certs', 'Sertifikalar alınamadı' );
				}
				set_transient( 'qrservis_secure_certs', $certs, 6 * HOUR_IN_SECONDS );
			}
			if ( empty( $certs[ $header['kid'] ] ) ) {
				return new WP_Error( 'token', 'Geçersiz anahtar' );
			}

			$ok = openssl_verify(
				$parts[0] . '.' . $parts[1],
				self::b64url_decode( $parts[2] ),
				$certs[ $header['kid'] ],
				OPENSSL_ALGO_SHA256
			);
			if ( 1 !== $ok ) {
				return new WP_Error( 'token', 'İmza doğrulanamadı' );
			}
			if ( ( $payload['aud'] ?? '' ) !== $project_id ) {
				return new WP_Error( 'token', 'aud uyuşmuyor' );
			}
			if ( ( $payload['iss'] ?? '' ) !== 'https://securetoken.google.com/' . $project_id ) {
				return new WP_Error( 'token', 'iss uyuşmuyor' );
			}
			if ( ( $payload['exp'] ?? 0 ) < time() ) {
				return new WP_Error( 'token', 'Token süresi dolmuş' );
			}
			if ( empty( $payload['sub'] ) ) {
				return new WP_Error( 'token', 'uid yok' );
			}

			return $payload['sub'];
		}

		/**
		 * Firestore users/{uid} dokümanını oku.
		 *
		 * @param string $token   Access token.
		 * @param string $project Proje kimliği.
		 * @param string $uid     Kullanıcı kimliği.
		 * @return array{rol:string,branchId:string}|WP_Error
		 */
		public static function kullanici_doc( $token, $project, $uid ) {
			$uid  = rawurlencode( $uid );
			$url  = "https://firestore.googleapis.com/v1/projects/{$project}/databases/(default)/documents/users/{$uid}";
			$resp = wp_remote_get(
				$url,
				array(
					'timeout' => 15,
					'headers' => array( 'Authorization' => 'Bearer ' . $token ),
				)
			);
			if ( is_wp_error( $resp ) ) {
				return $resp;
			}
			if ( 200 !== wp_remote_retrieve_response_code( $resp ) ) {
				return new WP_Error( 'nodoc', 'Kullanıcı kaydı bulunamadı' );
			}
			$d = json_decode( wp_remote_retrieve_body( $resp ), true );
			$f = $d['fields'] ?? array();
			return array(
				'rol'      => $f['rol']['stringValue'] ?? '',
				'branchId' => $f['branchId']['stringValue'] ?? '',
			);
		}

		/**
		 * branches/{id} belgesi var mı? (Şube kimliği kaydedilmeden önce doğrulama.)
		 *
		 * @param string $sube_id Şube kimliği.
		 * @return true|false|WP_Error true: var; false: yok (404 / geçersiz kimlik);
		 *                             WP_Error: doğrulanamadı (kimlik bilgisi, ağ, izin, 5xx).
		 */
		public static function sube_var_mi( $sube_id ) {
			$sube_id = (string) $sube_id;
			if ( '' === $sube_id || false !== strpos( $sube_id, '/' ) || '.' === $sube_id || '..' === $sube_id ) {
				return false;
			}

			$token = self::access_token( self::SCOPE_DATASTORE );
			if ( is_wp_error( $token ) ) {
				return $token;
			}

			$project = self::project_id();
			if ( '' === $project ) {
				return new WP_Error( 'proje', 'Firebase proje kimliği bulunamadı.' );
			}

			$resp = wp_remote_get(
				"https://firestore.googleapis.com/v1/projects/{$project}/databases/(default)/documents/branches/" . rawurlencode( $sube_id ),
				array(
					'timeout' => 8,
					'headers' => array( 'Authorization' => 'Bearer ' . $token ),
				)
			);
			if ( is_wp_error( $resp ) ) {
				return $resp;
			}

			$kod = (int) wp_remote_retrieve_response_code( $resp );
			if ( 200 === $kod ) {
				return true;
			}
			if ( 404 === $kod ) {
				return false;
			}

			return new WP_Error( 'firestore', 'Firestore hatası (' . $kod . ')' );
		}

		/**
		 * calls koleksiyonuna doküman yaz.
		 *
		 * @param array       $fields      Firestore alan dizisi.
		 * @param string|null $document_id İsteğe bağlı belge kimliği (ör. sipariş order_id).
		 * @return array{name:string}|WP_Error Oluşan dokümanın adı.
		 */
		public static function call_yaz( array $fields, $document_id = null ) {
			$token = self::access_token( self::SCOPE_DATASTORE );
			if ( is_wp_error( $token ) ) {
				return $token;
			}

			$project = self::project_id();
			if ( '' === $project ) {
				return new WP_Error( 'proje', 'Firebase proje kimliği bulunamadı.' );
			}

			$url = "https://firestore.googleapis.com/v1/projects/{$project}/databases/(default)/documents/calls";
			if ( null !== $document_id && '' !== (string) $document_id ) {
				$document_id = preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $document_id );
				if ( '' === $document_id ) {
					return new WP_Error( 'girdi', 'Geçersiz Firestore belge kimliği.' );
				}
				$url .= '?documentId=' . rawurlencode( $document_id );
			}

			$resp = wp_remote_post(
				$url,
				array(
					'timeout' => 15,
					'headers' => array(
						'Authorization' => 'Bearer ' . $token,
						'Content-Type'  => 'application/json',
					),
					'body'    => wp_json_encode( array( 'fields' => $fields ) ),
				)
			);
			if ( is_wp_error( $resp ) ) {
				$kod = $resp->get_error_code();
				if ( in_array( $kod, array( 'http_request_failed', 'http_request_not_executed' ), true ) ) {
					return new WP_Error( 'firestore_transport', $resp->get_error_message() );
				}
				return $resp;
			}

			$code = wp_remote_retrieve_response_code( $resp );
			if ( 409 === (int) $code ) {
				$govde = json_decode( wp_remote_retrieve_body( $resp ), true );
				$durum = is_array( $govde ) && isset( $govde['error']['status'] ) ? (string) $govde['error']['status'] : '';
				if ( 'ALREADY_EXISTS' === $durum || '' === $durum ) {
					return new WP_Error( 'firestore_conflict', 'Firestore belgesi zaten var (409).' );
				}
			}
			if ( $code < 200 || $code >= 300 ) {
				return new WP_Error( 'firestore', 'Firestore hatası (' . $code . ')' );
			}

			$created = json_decode( wp_remote_retrieve_body( $resp ), true );
			$name    = $created['name'] ?? '';
			if ( '' === $name && null !== $document_id && '' !== (string) $document_id ) {
				$name = self::call_doc_yolu( $document_id );
			}
			return array( 'name' => $name );
		}

		/**
		 * calls/{doc_id} tam kaynak yolu.
		 *
		 * @param string $doc_id Belge kimliği.
		 * @return string
		 */
		public static function call_doc_yolu( $doc_id ) {
			$doc_id  = preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $doc_id );
			$project = self::project_id();
			if ( '' === $doc_id || '' === $project ) {
				return '';
			}
			return "projects/{$project}/databases/(default)/documents/calls/{$doc_id}";
		}

		/**
		 * Garson / hesap çağrısı oluştur.
		 *
		 * @param string $masa Masa slug'ı (doğrulanmış oturumdan gelir).
		 * @param string $tip  'garson' | 'hesap'.
		 * @return true|WP_Error
		 */
		public static function cagri_olustur( $masa, $tip ) {
			$res = self::cagri_olustur_kayit( $masa, $tip );
			if ( is_wp_error( $res ) ) {
				return $res;
			}
			return true;
		}

		/**
		 * Garson / hesap çağrısı oluştur ve oluşan belgenin kimliğini döndür.
		 *
		 * cagri_olustur() ile aynı belgeyi aynı alanlarla yazar; farkı, ön yüzün
		 * durum sorgulayabilmesi için belge kimliği ile yazılan zamanı vermesidir.
		 *
		 * @param string $masa Masa slug'ı (doğrulanmış oturumdan gelir).
		 * @param string $tip  'garson' | 'hesap'.
		 * @return array{id:string,olusturma:string}|WP_Error id: Firestore sonuç adı çözülemezse boş.
		 */
		public static function cagri_olustur_kayit( $masa, $tip ) {
			$simdi = gmdate( 'Y-m-d\TH:i:s\Z' );
			$res   = self::call_yaz(
				array(
					'branchId'     => array( 'stringValue' => self::branch_id() ),
					'masaNo'       => array( 'stringValue' => (string) $masa ),
					'tip'          => array( 'stringValue' => (string) $tip ),
					'durum'        => array( 'stringValue' => 'bekliyor' ),
					'onaylayanUid' => array( 'stringValue' => '' ),
					'onaylayanAd'  => array( 'stringValue' => '' ),
					'createdAt'    => array( 'timestampValue' => $simdi ),
				)
			);
			if ( is_wp_error( $res ) ) {
				return $res;
			}
			$parca = explode( '/', (string) ( isset( $res['name'] ) ? $res['name'] : '' ) );
			return array(
				'id'        => preg_replace( '/[^A-Za-z0-9_-]/', '', (string) end( $parca ) ),
				'olusturma' => $simdi,
			);
		}

		/**
		 * Aynı şube + masa + tip için durumu "bekliyor" olan çağrıyı arar.
		 *
		 * TEK sorgu, limit 1, yalnızca eşitlik süzgeçleri: Firestore bunu mevcut tek
		 * alan indekslerinin birleşimiyle karşılar (bileşik indeks gerekmez; sıralama
		 * ve aralık süzgeci bilinçli olarak YOK). Maliyet: 1 sorgu = en fazla 1 okuma.
		 *
		 * @param string $masa    Masa slug'ı.
		 * @param string $tip     'garson' | 'hesap'.
		 * @param int    $timeout HTTP zaman aşımı (sn); müşteri isteğini geciktirmemek için kısa.
		 * @return array|null|WP_Error Normalize belge (id, createdAt, …); yoksa null;
		 *                             okunamadıysa WP_Error (çağıran çağrıyı yine de oluşturmalı).
		 */
		public static function bekleyen_cagri_bul( $masa, $tip, $timeout = 4 ) {
			// Şube kimliği yoksa süzgeç "branchId == ''" olurdu; sorgu atılmaz.
			if ( '' === self::branch_id() ) {
				self::hata_kaydi( 'bekleyen_cagri_sube_bos' );
				return new WP_Error( 'sube', 'Şube kimliği tanımlı değil.' );
			}

			$token = self::access_token( self::SCOPE_DATASTORE );
			if ( is_wp_error( $token ) ) {
				return $token;
			}

			$project = self::project_id();
			if ( '' === $project ) {
				return new WP_Error( 'proje', 'Firebase proje kimliği bulunamadı.' );
			}

			$esit = static function ( $alan, $deger ) {
				return array(
					'fieldFilter' => array(
						'field' => array( 'fieldPath' => $alan ),
						'op'    => 'EQUAL',
						'value' => array( 'stringValue' => (string) $deger ),
					),
				);
			};

			$sorgu = array(
				'structuredQuery' => array(
					'from'  => array( array( 'collectionId' => 'calls' ) ),
					'where' => array(
						'compositeFilter' => array(
							'op'      => 'AND',
							'filters' => array(
								$esit( 'branchId', self::branch_id() ),
								$esit( 'masaNo', $masa ),
								$esit( 'tip', $tip ),
								$esit( 'durum', 'bekliyor' ),
							),
						),
					),
					'limit' => 1,
				),
			);

			$resp = wp_remote_post(
				"https://firestore.googleapis.com/v1/projects/{$project}/databases/(default)/documents:runQuery",
				array(
					'timeout' => max( 1, min( 15, (int) $timeout ) ),
					'headers' => array(
						'Authorization' => 'Bearer ' . $token,
						'Content-Type'  => 'application/json',
					),
					'body'    => wp_json_encode( $sorgu ),
				)
			);
			if ( is_wp_error( $resp ) ) {
				return $resp;
			}

			$code = (int) wp_remote_retrieve_response_code( $resp );
			if ( $code < 200 || $code >= 300 ) {
				return new WP_Error( 'firestore', 'Firestore hatası (' . $code . ')' );
			}

			$ham = json_decode( wp_remote_retrieve_body( $resp ), true );
			if ( ! is_array( $ham ) ) {
				return new WP_Error( 'firestore', 'Firestore yanıtı çözülemedi.' );
			}

			foreach ( $ham as $satir ) {
				// Eşleşme yoksa runQuery yalnızca readTime içeren bir satır döner.
				if ( isset( $satir['document']['fields'] ) ) {
					return self::belge_coz( $satir['document'] );
				}
			}
			return null;
		}

		/** Bileşik indeks eksikliği bayrağı (transient adı). */
		const INDEKS_EKSIK_TRANSIENT = 'qmo_calls_indeks_eksik';

		/**
		 * Çağrı ve siparişleri listeler — YALNIZCA bu sitenin şubesi için.
		 *
		 * SORGU BİÇİMİ: `branchId ==` + `createdAt >=` + `createdAt` sıralaması.
		 * Bu birleşim `calls` üzerinde bileşik indeks ister:
		 *   koleksiyon `calls` · branchId ARTAN (ASC) · createdAt AZALAN (DESC)
		 * (sorgu kapsamı: Koleksiyon). İndeks yoksa Firestore 400 FAILED_PRECONDITION
		 * döner; bu durumda sorgu BİR KEZ eski biçime (şube süzgeci yok, PHP'de
		 * süzülür) düşer ve yönetici uyarısı bayrağı 1 saat kurulur. Bayrak
		 * sürerken eski biçim doğrudan kullanılır (her yoklamada başarısız istek yok).
		 *
		 * `branch_id()` boşsa Firestore'a hiç sorgu atılmaz: boş liste + hata kaydı.
		 * Servis hesabı rules'u atladığı için süzgeçsiz sorgu tüm şubelerin
		 * çağrılarını indirirdi.
		 *
		 * @param array $args {
		 *     @type string $since Bu andan sonrası (RFC3339, UTC).
		 *     @type int    $limit Azami kayıt (varsayılan 100, tavan 200).
		 * }
		 * @return array|WP_Error Normalize edilmiş kayıtlar.
		 */
		public static function call_listele( array $args = array() ) {
			$sube = self::branch_id();
			if ( '' === $sube ) {
				self::hata_kaydi( 'call_listele_sube_bos' );
				return array();
			}

			$token = self::access_token( self::SCOPE_DATASTORE );
			if ( is_wp_error( $token ) ) {
				return $token;
			}

			$project = self::project_id();
			if ( '' === $project ) {
				return new WP_Error( 'proje', 'Firebase proje kimliği bulunamadı.' );
			}

			$since = isset( $args['since'] ) && '' !== $args['since']
				? (string) $args['since']
				: gmdate( 'Y-m-d\TH:i:s\Z', time() - DAY_IN_SECONDS );

			$limit = isset( $args['limit'] ) ? (int) $args['limit'] : 100;
			$limit = max( 1, min( 200, $limit ) );

			$yanit = null;

			if ( false === get_transient( self::INDEKS_EKSIK_TRANSIENT ) ) {
				$yanit = self::calls_sorgula( $project, $token, self::call_listele_sorgusu( $since, $limit, $sube ) );

				if ( ! is_wp_error( $yanit ) && 400 === $yanit['kod'] && self::indeks_eksik_mi( $yanit['govde'] ) ) {
					set_transient( self::INDEKS_EKSIK_TRANSIENT, 1, HOUR_IN_SECONDS );
					self::hata_kaydi( 'call_listele_indeks_eksik' );
					$yanit = null; // Eski sorguya bir kez düş.
				}
			}

			if ( null === $yanit ) {
				$yanit = self::calls_sorgula( $project, $token, self::call_listele_sorgusu( $since, $limit, '' ) );
			}

			if ( is_wp_error( $yanit ) ) {
				return $yanit;
			}

			if ( $yanit['kod'] < 200 || $yanit['kod'] >= 300 ) {
				return new WP_Error( 'firestore', 'Firestore hatası (' . $yanit['kod'] . ')' );
			}

			$ham = $yanit['govde'];

			if ( ! is_array( $ham ) ) {
				return array();
			}

			$kayit = array();

			foreach ( $ham as $satir ) {
				// runQuery, eşleşme bulunmayan sayfalarda `document` alanı
				// olmayan satırlar döner; bunlar atlanır.
				if ( ! isset( $satir['document']['fields'] ) ) {
					continue;
				}

				$doc = self::belge_coz( $satir['document'] );

				// Savunma: sorgu süzgeci olsa da (ya da eski sorguya düşülse de) başka
				// şubenin ya da şubesi olmayan belge asla döndürülmez.
				if ( ! isset( $doc['branchId'] ) || $doc['branchId'] !== $sube ) {
					continue;
				}

				$kayit[] = $doc;
			}

			return $kayit;
		}

		/**
		 * call_listele runQuery gövdesi. SAF.
		 *
		 * @param string $since RFC3339 alt sınır.
		 * @param int    $limit Azami kayıt.
		 * @param string $sube  Doluysa `branchId ==` süzgeci AND ile eklenir.
		 * @return array
		 */
		public static function call_listele_sorgusu( $since, $limit, $sube = '' ) {
			$aralik = array(
				'fieldFilter' => array(
					'field' => array( 'fieldPath' => 'createdAt' ),
					'op'    => 'GREATER_THAN_OR_EQUAL',
					'value' => array( 'timestampValue' => (string) $since ),
				),
			);

			if ( '' !== (string) $sube ) {
				$where = array(
					'compositeFilter' => array(
						'op'      => 'AND',
						'filters' => array(
							array(
								'fieldFilter' => array(
									'field' => array( 'fieldPath' => 'branchId' ),
									'op'    => 'EQUAL',
									'value' => array( 'stringValue' => (string) $sube ),
								),
							),
							$aralik,
						),
					),
				);
			} else {
				$where = $aralik;
			}

			return array(
				'structuredQuery' => array(
					'from'    => array( array( 'collectionId' => 'calls' ) ),
					'where'   => $where,
					'orderBy' => array(
						array(
							'field'     => array( 'fieldPath' => 'createdAt' ),
							'direction' => 'DESCENDING',
						),
					),
					'limit'   => (int) $limit,
				),
			);
		}

		/**
		 * `calls` üzerinde runQuery gönderir.
		 *
		 * @param string $project Proje kimliği.
		 * @param string $token   Access token.
		 * @param array  $sorgu   Sorgu gövdesi.
		 * @return array{kod:int,govde:mixed}|WP_Error
		 */
		private static function calls_sorgula( $project, $token, array $sorgu ) {
			$resp = wp_remote_post(
				"https://firestore.googleapis.com/v1/projects/{$project}/databases/(default)/documents:runQuery",
				array(
					'timeout' => 15,
					'headers' => array(
						'Authorization' => 'Bearer ' . $token,
						'Content-Type'  => 'application/json',
					),
					'body'    => wp_json_encode( $sorgu ),
				)
			);

			if ( is_wp_error( $resp ) ) {
				return $resp;
			}

			return array(
				'kod'   => (int) wp_remote_retrieve_response_code( $resp ),
				'govde' => json_decode( wp_remote_retrieve_body( $resp ), true ),
			);
		}

		/**
		 * Firestore hata gövdesi FAILED_PRECONDITION (eksik indeks) mi? SAF.
		 *
		 * runQuery hatası tek nesne ya da tek elemanlı dizi olarak gelebilir.
		 *
		 * @param mixed $govde Çözülmüş JSON.
		 * @return bool
		 */
		public static function indeks_eksik_mi( $govde ) {
			if ( is_array( $govde ) && isset( $govde[0] ) && is_array( $govde[0] ) ) {
				$govde = $govde[0];
			}

			return is_array( $govde )
				&& isset( $govde['error']['status'] )
				&& 'FAILED_PRECONDITION' === $govde['error']['status'];
		}

		/**
		 * Sır içermeyen operasyonel hata kaydı (yalnız olay adı).
		 *
		 * @param string $olay Kısa olay adı.
		 * @return void
		 */
		private static function hata_kaydi( $olay ) {
			if ( function_exists( 'qmo_log_critical' ) ) {
				qmo_log_critical( 'QMO_Firestore ' . $olay );
			}
		}

		/**
		 * Belge bu sitenin şubesine mi ait? Boş şube yalnızca boş şubeli belgeyle eşleşir.
		 *
		 * @param array $belge belge_coz() çıktısı.
		 * @return bool
		 */
		public static function belge_sube_uygun( array $belge ) {
			return ( isset( $belge['branchId'] ) ? (string) $belge['branchId'] : '' ) === self::branch_id();
		}

		/**
		 * Bir çağrı/sipariş belgesini okur.
		 *
		 * @param string $doc_id  Belge kimliği (yol değil, yalnızca son parça).
		 * @param int    $timeout HTTP zaman aşımı (saniye); varsayılan 15.
		 * @return array|WP_Error Normalize edilmiş belge; başka şubenin belgesi için 'bulunamadi'.
		 */
		public static function call_oku( $doc_id, $timeout = 15 ) {
			$doc_id = preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $doc_id );

			if ( '' === $doc_id ) {
				return new WP_Error( 'girdi', 'Belge kimliği boş.' );
			}

			$token = self::access_token( self::SCOPE_DATASTORE );
			if ( is_wp_error( $token ) ) {
				return $token;
			}

			$project = self::project_id();
			if ( '' === $project ) {
				return new WP_Error( 'proje', 'Firebase proje kimliği bulunamadı.' );
			}

			$timeout = max( 1, min( 15, (int) $timeout ) );

			$url  = "https://firestore.googleapis.com/v1/projects/{$project}/databases/(default)/documents/calls/{$doc_id}";
			$resp = wp_remote_get(
				$url,
				array(
					'timeout' => $timeout,
					'headers' => array( 'Authorization' => 'Bearer ' . $token ),
				)
			);

			if ( is_wp_error( $resp ) ) {
				return $resp;
			}

			$code = wp_remote_retrieve_response_code( $resp );
			if ( 404 === (int) $code ) {
				return new WP_Error( 'bulunamadi', __( 'Kayıt bulunamadı.', 'qrms' ) );
			}
			if ( $code < 200 || $code >= 300 ) {
				return new WP_Error( 'firestore', 'Firestore hatası (' . $code . ')' );
			}

			$belge = json_decode( wp_remote_retrieve_body( $resp ), true );

			if ( empty( $belge['fields'] ) ) {
				return new WP_Error( 'bulunamadi', __( 'Kayıt bulunamadı.', 'qrms' ) );
			}

			$coz = self::belge_coz( $belge );

			// Başka şubenin belgesi "yok" sayılır (varlığı sızdırılmaz).
			if ( ! self::belge_sube_uygun( $coz ) ) {
				return new WP_Error( 'bulunamadi', __( 'Kayıt bulunamadı.', 'qrms' ) );
			}

			return $coz;
		}

		/**
		 * Bir çağrı/sipariş belgesini günceller.
		 *
		 * @param string $doc_id Belge kimliği (yol değil, yalnızca son parça).
		 * @param array  $fields Firestore biçiminde alanlar.
		 * @param bool   $sube_dogrulandi Çağıran belgeyi az önce call_oku() ile (şube kontrolüyle) okuduysa true;
		 *                               false iken yazmadan önce belge okunur ve başka şubeninse 'bulunamadi' döner.
		 * @return true|WP_Error
		 */
		public static function call_guncelle( $doc_id, array $fields, $sube_dogrulandi = false ) {
			$doc_id = preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $doc_id );

			if ( '' === $doc_id || empty( $fields ) ) {
				return new WP_Error( 'girdi', 'Belge kimliği ya da alanlar boş.' );
			}

			if ( ! $sube_dogrulandi ) {
				$mevcut = self::call_oku( $doc_id );
				if ( is_wp_error( $mevcut ) ) {
					return $mevcut;
				}
			}

			$token = self::access_token( self::SCOPE_DATASTORE );
			if ( is_wp_error( $token ) ) {
				return $token;
			}

			$project = self::project_id();
			if ( '' === $project ) {
				return new WP_Error( 'proje', 'Firebase proje kimliği bulunamadı.' );
			}

			// updateMask olmadan PATCH belgenin TAMAMINI değiştirir; maskesiz
			// gönderilse sipariş kalemleri silinirdi.
			$maske = '';
			foreach ( array_keys( $fields ) as $alan ) {
				$maske .= '&updateMask.fieldPaths=' . rawurlencode( $alan );
			}

			$url = "https://firestore.googleapis.com/v1/projects/{$project}/databases/(default)/documents/calls/{$doc_id}?" . ltrim( $maske, '&' );

			$resp = wp_remote_request(
				$url,
				array(
					'method'  => 'PATCH',
					'timeout' => 15,
					'headers' => array(
						'Authorization' => 'Bearer ' . $token,
						'Content-Type'  => 'application/json',
					),
					'body'    => wp_json_encode( array( 'fields' => $fields ) ),
				)
			);

			if ( is_wp_error( $resp ) ) {
				return $resp;
			}

			$code = wp_remote_retrieve_response_code( $resp );
			if ( $code < 200 || $code >= 300 ) {
				return new WP_Error( 'firestore', 'Firestore hatası (' . $code . ')' );
			}

			return true;
		}

		/**
		 * Firestore belgesini düz PHP dizisine çevirir.
		 *
		 * SAF fonksiyondur (ağa çıkmaz); testler doğrudan çağırır.
		 *
		 * @param array $belge Firestore belgesi (`name` + `fields`).
		 * @return array
		 */
		public static function belge_coz( array $belge ) {
			$cikti = array( 'id' => '' );

			if ( ! empty( $belge['name'] ) ) {
				$parca         = explode( '/', (string) $belge['name'] );
				$cikti['id']   = (string) end( $parca );
			}

			$alanlar = isset( $belge['fields'] ) && is_array( $belge['fields'] ) ? $belge['fields'] : array();

			foreach ( $alanlar as $ad => $deger ) {
				$cikti[ $ad ] = self::deger_coz( $deger );
			}

			return $cikti;
		}

		/**
		 * Tek bir Firestore değerini çözer.
		 *
		 * @param mixed $deger Sarmalanmış değer.
		 * @return mixed
		 */
		public static function deger_coz( $deger ) {
			if ( ! is_array( $deger ) ) {
				return $deger;
			}

			if ( isset( $deger['stringValue'] ) ) {
				return (string) $deger['stringValue'];
			}
			if ( isset( $deger['integerValue'] ) ) {
				return (int) $deger['integerValue'];
			}
			if ( isset( $deger['doubleValue'] ) ) {
				return (float) $deger['doubleValue'];
			}
			if ( isset( $deger['booleanValue'] ) ) {
				return (bool) $deger['booleanValue'];
			}
			if ( isset( $deger['timestampValue'] ) ) {
				return (string) $deger['timestampValue'];
			}
			if ( array_key_exists( 'nullValue', $deger ) ) {
				return null;
			}
			if ( isset( $deger['arrayValue'] ) ) {
				$liste = array();

				if ( ! empty( $deger['arrayValue']['values'] ) && is_array( $deger['arrayValue']['values'] ) ) {
					foreach ( $deger['arrayValue']['values'] as $oge ) {
						$liste[] = self::deger_coz( $oge );
					}
				}

				return $liste;
			}
			if ( isset( $deger['mapValue'] ) ) {
				$harita = array();

				if ( ! empty( $deger['mapValue']['fields'] ) && is_array( $deger['mapValue']['fields'] ) ) {
					foreach ( $deger['mapValue']['fields'] as $ad => $oge ) {
						$harita[ $ad ] = self::deger_coz( $oge );
					}
				}

				return $harita;
			}

			return '';
		}
	}
}

/* -------------------------------------------------------------------------
 * Eksik bileşik indeks uyarısı
 * ---------------------------------------------------------------------- */

if ( ! function_exists( 'qmo_calls_indeks_uyarisi' ) ) {
	/**
	 * `calls` bileşik indeksi eksikse yöneticiye (1 saat) gösterilir.
	 *
	 * @return void
	 */
	function qmo_calls_indeks_uyarisi() {
		if ( ! current_user_can( 'manage_options' ) || false === get_transient( QMO_Firestore::INDEKS_EKSIK_TRANSIENT ) ) {
			return;
		}
		echo '<div class="notice notice-warning"><p><strong>Firestore indeksi eksik:</strong> servis paneli şu an şube süzgeci olmadan (yavaş ve pahalı) sorgu kullanıyor. Firebase Console › Firestore › İndeksler: koleksiyon <code>calls</code>, alanlar <code>branchId</code> (Artan) + <code>createdAt</code> (Azalan), sorgu kapsamı Koleksiyon.</p></div>';
	}
	add_action( 'admin_notices', 'qmo_calls_indeks_uyarisi' );
}

/* -------------------------------------------------------------------------
 * Geriye dönük uyumluluk — eski snippet fonksiyon adları
 * ---------------------------------------------------------------------- */

if ( ! function_exists( 'qrservis_get_access_token' ) ) {
	/**
	 * @deprecated QMO_Firestore::access_token() kullanın.
	 * @return string|WP_Error
	 */
	function qrservis_get_access_token() {
		return QMO_Firestore::access_token( QMO_Firestore::SCOPE_DATASTORE );
	}
}

if ( ! function_exists( 'qrservis_firestore_create_call' ) ) {
	/**
	 * @deprecated QMO_Firestore::cagri_olustur() kullanın.
	 * @param string $masa Masa slug'ı.
	 * @param string $tip  Çağrı tipi.
	 * @return true|WP_Error
	 */
	function qrservis_firestore_create_call( $masa, $tip ) {
		return QMO_Firestore::cagri_olustur( $masa, $tip );
	}
}
