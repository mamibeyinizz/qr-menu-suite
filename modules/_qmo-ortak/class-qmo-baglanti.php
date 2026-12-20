<?php
/**
 * QMO Bağlantı — sitenin QR Servis'e nasıl bağlandığı (servis hesabı ya da site anahtarı).
 *
 * MODLAR
 *   - 'anahtar'       : qr + menü siteKey'i ve uç adresleri (createCall, callStatus) var.
 *                       Garson/hesap çağrısı ve durumu imzalı Cloud Function uçlarıyla gider.
 *                       Servis hesabı ayrıca duruyorsa ona bağlı özellikler çalışmaya devam eder.
 *   - 'servis_hesabi' : yalnız servis hesabı (eski kurulum). Kod yolları değişmedi.
 *   - 'yok'           : ikisi de yok.
 *
 * Eşleştirme: uygulamadan alınan tek kullanımlık kod → pairSite → anahtarlar
 * wp_options'a (autoload=no) yazılır. Anahtarlar tarayıcıya ve loga yazılmaz.
 *
 * Bağımlılık yok: restoran-menu (ortak.php'yi yüklemez) de bu dosyayı doğrudan
 * yükler; QMO_Firestore yalnızca class_exists ile kullanılır.
 *
 * @package QR_Menu_Suite
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'QMO_Baglanti' ) ) {

	/**
	 * Bağlantı katmanı.
	 */
	class QMO_Baglanti {

		const OPT_QR_KEY      = 'qmo_qr_site_key';
		const OPT_MENU_KEY    = 'qmo_menu_site_key';
		const OPT_PROJE       = 'qmo_proje_id';
		const OPT_UCLAR       = 'qmo_site_uclar';
		const OPT_EPOCH       = 'qmo_anahtar_epoch';
		const OPT_SON_ESLESME = 'qmo_son_eslesme';
		const OPT_SON_TEST    = 'qmo_baglanti_son_test';

		/** Site uçlarının adları (pairSite yanıtındaki `uclar` anahtarları). */
		const UC_ADLARI = array( 'createCall', 'callStatus', 'createQrOrder', 'syncMenu', 'menuStatus' );

		/** pairSite'ın varsayılan projesi (QMO_PAIR_URL sabiti / qmo_pair_url filtresi ezer). */
		const VARSAYILAN_PROJE = 'mami-af076';

		/** 401 (imza reddi) yönetici uyarısı. */
		const IMZA_HATASI_TRANSIENT = 'qmo_site_imza_hatasi';

		/** createCall'dan dönen çağrı kimliği → masa (durum ucu yalnız kendi masasını sorar). */
		const SAHIP_ONEK = 'qmo_cagri_sahip_';

		/** Eşleştirme yazımı sürerken qmo_branch_id doğrulayıcısı ağa çıkmasın. */
		private static $eslesme_yaziliyor = false;

		/* =============================================================
		   DURUM
		============================================================= */

		/**
		 * siteKey (sabit > seçenek).
		 *
		 * @param string $tur 'qr' | 'menu'.
		 * @return string
		 */
		public static function anahtar( $tur ) {
			$sabit = 'qr' === $tur ? 'QMO_QR_SITE_KEY' : 'QMO_MENU_SITE_KEY';
			if ( defined( $sabit ) && '' !== trim( (string) constant( $sabit ) ) ) {
				return trim( (string) constant( $sabit ) );
			}

			return trim( (string) get_option( 'qr' === $tur ? self::OPT_QR_KEY : self::OPT_MENU_KEY, '' ) );
		}

		/**
		 * Uç adresi beyaz listesi: yalnız https + *.cloudfunctions.net | *.run.app; kullanıcı/şifre/port yok.
		 *
		 * @param string $url Adres.
		 * @return bool
		 */
		public static function uc_url_gecerli( $url ) {
			$url = (string) $url;
			if ( '' === $url || strlen( $url ) > 300 || preg_match( '/[\s\\\\]/', $url ) ) {
				return false;
			}
			$p = wp_parse_url( $url );
			if ( ! is_array( $p ) || empty( $p['scheme'] ) || 'https' !== strtolower( $p['scheme'] ) || empty( $p['host'] ) ) {
				return false;
			}
			if ( isset( $p['user'] ) || isset( $p['pass'] ) || ( isset( $p['port'] ) && 443 !== (int) $p['port'] ) ) {
				return false;
			}

			return 1 === preg_match( '/^[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)*\.(cloudfunctions\.net|run\.app)$/i', $p['host'] );
		}

		/**
		 * Kayıtlı, geçerli uç adresleri (bilinen adlar).
		 *
		 * @return array<string,string>
		 */
		public static function uclar() {
			$ham = get_option( self::OPT_UCLAR, array() );
			$out = array();
			if ( ! is_array( $ham ) ) {
				return $out;
			}
			foreach ( self::UC_ADLARI as $ad ) {
				if ( isset( $ham[ $ad ] ) && self::uc_url_gecerli( $ham[ $ad ] ) ) {
					$out[ $ad ] = (string) $ham[ $ad ];
				}
			}

			return $out;
		}

		/**
		 * Tek uç adresi; kayıtlı değilse ''.
		 *
		 * @param string $ad Uç adı.
		 * @return string
		 */
		public static function uc_url( $ad ) {
			$u = self::uclar();

			return isset( $u[ $ad ] ) ? $u[ $ad ] : '';
		}

		/**
		 * Servis hesabı tanımlı mı?
		 *
		 * @return bool
		 */
		public static function servis_hesabi_var() {
			return class_exists( 'QMO_Firestore' ) && QMO_Firestore::hazir_mi();
		}

		/**
		 * Bağlantı modu.
		 *
		 * @return string 'anahtar' | 'servis_hesabi' | 'yok'
		 */
		public static function mod() {
			$u = self::uclar();
			if ( '' !== self::anahtar( 'qr' ) && '' !== self::anahtar( 'menu' ) && isset( $u['createCall'], $u['callStatus'] ) ) {
				return 'anahtar';
			}

			return self::servis_hesabi_var() ? 'servis_hesabi' : 'yok';
		}

		/**
		 * Site anahtarıyla bağlı ve servis hesabı YOK: servis hesabı isteyen özellikler kapalı.
		 * (Bu durumda ekranlarda "servis hesabı gerektirir" notu gösterilir.)
		 *
		 * @return bool
		 */
		public static function sa_ozellikleri_kapali() {
			// Servis hesabı olan (eski) sitelerde tek okuma; mod yalnız hesap yokken hesaplanır.
			return ! self::servis_hesabi_var() && 'anahtar' === self::mod();
		}

		/**
		 * "Bu özellik servis hesabı gerektirir" notu (HTML, kaçışlı).
		 *
		 * @param string $ozellik Özellik adı (ör. "Servis Paneli").
		 * @return string
		 */
		public static function sa_gerekli_notu( $ozellik ) {
			return '<div class="notice notice-info inline qmo-sa-gerekli"><p><strong>' . esc_html( (string) $ozellik ) . ':</strong> '
				. esc_html__( 'Bu özellik servis hesabı gerektirir; personel uygulamasını kullanın.', 'qrms' ) . '</p></div>';
		}

		/**
		 * pairSite adresi: QMO_PAIR_URL sabiti > varsayılan; qmo_pair_url filtresi.
		 *
		 * @return string Geçersizse ''.
		 */
		public static function pair_url() {
			$url = ( defined( 'QMO_PAIR_URL' ) && '' !== trim( (string) QMO_PAIR_URL ) )
				? trim( (string) QMO_PAIR_URL )
				: 'https://europe-west1-' . self::VARSAYILAN_PROJE . '.cloudfunctions.net/pairSite';
			$url = (string) apply_filters( 'qmo_pair_url', $url );

			return self::uc_url_gecerli( $url ) ? $url : '';
		}

		/**
		 * Eşleştirme yazımı sürüyor mu? (qmo_branch_id doğrulayıcısı için.)
		 *
		 * @return bool
		 */
		public static function eslesme_yaziliyor() {
			return self::$eslesme_yaziliyor;
		}

		/* =============================================================
		   İMZA / HTTP
		============================================================= */

		/**
		 * `X-QRS-Signature`: t=<unix>,v1=<hex HMAC-SHA256(key, "<t>.<ham gövde>")>.
		 *
		 * @param string   $ham_govde Gönderilecek AYNI ham dizgi.
		 * @param string   $anahtar   siteKey.
		 * @param int|null $t         Unix saniye (test için).
		 * @return string
		 */
		public static function imza_basligi( $ham_govde, $anahtar, $t = null ) {
			$t = null === $t ? time() : (int) $t;

			return 't=' . $t . ',v1=' . hash_hmac( 'sha256', $t . '.' . $ham_govde, (string) $anahtar );
		}

		/**
		 * menuStatus imzası: t=<unix>,v1=<hex HMAC(menü siteKey, "<t>.menuStatus:<branchId>")>.
		 *
		 * @param string   $branch_id Şube.
		 * @param string   $anahtar   Menü siteKey'i.
		 * @param int|null $t         Unix saniye (test için).
		 * @return string
		 */
		public static function status_imza_basligi( $branch_id, $anahtar, $t = null ) {
			$t = null === $t ? time() : (int) $t;

			return 't=' . $t . ',v1=' . hash_hmac( 'sha256', $t . '.menuStatus:' . $branch_id, (string) $anahtar );
		}

		/**
		 * İmzalı JSON POST. Ağ hatasında kod = 0, yapılandırma eksikse -1.
		 *
		 * @param string $url     Uç adresi.
		 * @param array  $payload Gövde.
		 * @param string $anahtar siteKey.
		 * @param int    $timeout Zaman aşımı (sn).
		 * @return array{kod:int,govde:array|null,hata:string}
		 */
		public static function imzali_post( $url, array $payload, $anahtar, $timeout = 10 ) {
			if ( '' === (string) $url || '' === (string) $anahtar ) {
				return array( 'kod' => -1, 'govde' => null, 'hata' => 'yapilandirma' );
			}

			$ham = wp_json_encode( $payload ); // İmzalanan ve gönderilen AYNI dizgi.
			$yan = wp_remote_post(
				$url,
				array(
					'timeout' => (int) $timeout,
					'headers' => array(
						'Content-Type'    => 'application/json',
						'X-QRS-Signature' => self::imza_basligi( $ham, $anahtar ),
					),
					'body'    => $ham,
				)
			);

			return self::yanit_coz( $yan );
		}

		/**
		 * HTTP yanıtını {kod, govde, hata} biçimine çevirir.
		 *
		 * @param array|WP_Error $yan Yanıt.
		 * @return array{kod:int,govde:array|null,hata:string}
		 */
		private static function yanit_coz( $yan ) {
			if ( is_wp_error( $yan ) ) {
				return array( 'kod' => 0, 'govde' => null, 'hata' => 'ag' );
			}
			$govde = json_decode( (string) wp_remote_retrieve_body( $yan ), true );

			return array(
				'kod'   => (int) wp_remote_retrieve_response_code( $yan ),
				'govde' => is_array( $govde ) ? $govde : null,
				'hata'  => '',
			);
		}

		/**
		 * 401 (imza reddi) → yönetici uyarısı (1 gün). Anahtar değeri yazılmaz.
		 *
		 * @param string $uc Uç adı.
		 * @return void
		 */
		public static function imza_hatasi_kaydet( $uc ) {
			set_transient(
				self::IMZA_HATASI_TRANSIENT,
				array(
					'uc'    => preg_replace( '/[^A-Za-z]/', '', (string) $uc ),
					'zaman' => time(),
				),
				DAY_IN_SECONDS
			);
			if ( function_exists( 'qmo_log' ) ) {
				qmo_log( 'QR Servis site imzası reddedildi (401): ' . preg_replace( '/[^A-Za-z]/', '', (string) $uc ) );
			}
		}

		/* =============================================================
		   GARSON / HESAP ÇAĞRISI (anahtar modu)
		============================================================= */

		/**
		 * createCall istemciKimligi: oturum + masa + tip + zaman kovası. Aynı kovadaki
		 * yeniden deneme aynı kimliği üretir (sunucu idempotent döner).
		 *
		 * @param string $masa   Masa slug'ı.
		 * @param int    $issued Oturumun başlangıcı.
		 * @param string $tip    garson | hesap.
		 * @param int    $kova   Kova uzunluğu (sn).
		 * @param int    $simdi  Unix saniye.
		 * @return string ^wp[0-9a-f]{40}$
		 */
		public static function istemci_kimligi( $masa, $issued, $tip, $kova, $simdi ) {
			$kova = max( 1, (int) $kova );
			$tuz  = function_exists( 'wp_salt' ) ? wp_salt( 'nonce' ) : 'qmo';
			$h    = hash_hmac( 'sha256', $masa . '|' . (int) $issued . '|' . $tip . '|' . (int) floor( (int) $simdi / $kova ), $tuz );

			return 'wp' . substr( $h, 0, 40 );
		}

		/**
		 * createCall. Başarıda {id, yeni}; hatada WP_Error (kod: imza|sube_pasif|limit|ag|yapilandirma|sunucu).
		 *
		 * @param string $masa     Masa slug'ı.
		 * @param string $tip      garson | hesap.
		 * @param string $istemci  istemciKimligi.
		 * @return array{id:string,yeni:bool}|WP_Error
		 */
		public static function cagri_olustur( $masa, $tip, $istemci, $timeout = 10 ) {
			$sube = class_exists( 'QMO_Firestore' ) ? QMO_Firestore::branch_id() : (string) get_option( 'qmo_branch_id', '' );
			if ( '' === $sube ) {
				return new WP_Error( 'yapilandirma', 'Şube kimliği yok.' );
			}

			$r = self::imzali_post(
				self::uc_url( 'createCall' ),
				array(
					'branchId'       => $sube,
					'masaNo'         => (string) $masa,
					'tip'            => (string) $tip,
					'istemciKimligi' => (string) $istemci,
				),
				self::anahtar( 'qr' ),
				$timeout
			);

			if ( 200 === $r['kod'] && is_array( $r['govde'] ) && isset( $r['govde']['id'] ) ) {
				$id = preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $r['govde']['id'] );
				if ( '' !== $id ) {
					return array(
						'id'   => $id,
						'yeni' => ! empty( $r['govde']['yeni'] ),
					);
				}
			}

			return self::hata_coz( $r, 'createCall' );
		}

		/**
		 * callStatus. {durum, tip, guncellenme} ('yok' dahil) ya da WP_Error.
		 * guncellenme: belgenin son yazım anı (ISO 8601, sunucunun updateTime'ı); yoksa ''.
		 *
		 * @param string $call_id Çağrı kimliği.
		 * @param int    $timeout Zaman aşımı.
		 * @return array{durum:string,tip:string,guncellenme:string}|WP_Error
		 */
		public static function cagri_durumu( $call_id, $timeout = 5 ) {
			$sube = class_exists( 'QMO_Firestore' ) ? QMO_Firestore::branch_id() : (string) get_option( 'qmo_branch_id', '' );
			if ( '' === $sube ) {
				return new WP_Error( 'yapilandirma', 'Şube kimliği yok.' );
			}

			$r = self::imzali_post(
				self::uc_url( 'callStatus' ),
				array(
					'branchId' => $sube,
					'callId'   => (string) $call_id,
				),
				self::anahtar( 'qr' ),
				$timeout
			);

			if ( 200 === $r['kod'] && is_array( $r['govde'] ) && isset( $r['govde']['durum'] ) ) {
				return array(
					'durum'       => sanitize_key( (string) $r['govde']['durum'] ),
					'tip'         => isset( $r['govde']['tip'] ) ? sanitize_key( (string) $r['govde']['tip'] ) : '',
					'guncellenme' => isset( $r['govde']['guncellenme'] ) && is_string( $r['govde']['guncellenme'] )
						? substr( preg_replace( '/[^0-9TZ:.+-]/', '', $r['govde']['guncellenme'] ), 0, 40 )
						: '',
				);
			}

			return self::hata_coz( $r, 'callStatus' );
		}

		/**
		 * Başarısız yanıtı WP_Error'a çevirir; 401'de yönetici uyarısı kurar.
		 *
		 * @param array  $r  imzali_post sonucu.
		 * @param string $uc Uç adı.
		 * @return WP_Error
		 */
		private static function hata_coz( array $r, $uc ) {
			$kod = (int) $r['kod'];
			if ( 401 === $kod ) {
				self::imza_hatasi_kaydet( $uc );
				return new WP_Error( 'imza', 'İmza reddedildi (401).' );
			}
			if ( 409 === $kod ) {
				$k = is_array( $r['govde'] ) && isset( $r['govde']['kod'] ) ? sanitize_key( (string) $r['govde']['kod'] ) : '';
				return new WP_Error( 'sube-pasif' === $k ? 'sube_pasif' : 'cakisma', 'HTTP 409 ' . $k );
			}
			if ( 429 === $kod ) {
				return new WP_Error( 'limit', 'HTTP 429' );
			}
			if ( 0 === $kod ) {
				return new WP_Error( 'ag', 'Ağ hatası' );
			}
			if ( -1 === $kod ) {
				return new WP_Error( 'yapilandirma', 'Uç adresi ya da anahtar yok.' );
			}

			return new WP_Error( 'sunucu', 'HTTP ' . $kod );
		}

		/**
		 * Çağrı kimliğini masaya bağlar (durum ucu başka masanın kimliğini sormasın).
		 *
		 * @param string $id   Çağrı kimliği.
		 * @param string $masa Masa.
		 * @return void
		 */
		public static function cagri_sahibi_yaz( $id, $masa ) {
			set_transient( self::SAHIP_ONEK . md5( (string) $id ), (string) $masa, 3 * HOUR_IN_SECONDS );
		}

		/**
		 * Çağrının kayıtlı masası ('' = bilinmiyor).
		 *
		 * @param string $id Çağrı kimliği.
		 * @return string
		 */
		public static function cagri_sahibi( $id ) {
			$m = get_transient( self::SAHIP_ONEK . md5( (string) $id ) );

			return is_string( $m ) ? $m : '';
		}

		/* =============================================================
		   EŞLEŞTİRME (pairSite)
		============================================================= */

		/**
		 * Kodu normalleştirir: büyük harf, tire/boşluk atılır. 8 harf/rakam değilse ''.
		 *
		 * @param string $kod Girdi.
		 * @return string
		 */
		public static function kod_normalize( $kod ) {
			$k = strtoupper( preg_replace( '/[\s\-]+/u', '', (string) $kod ) );

			return 1 === preg_match( '/^[0-9A-Z]{8}$/', $k ) ? $k : '';
		}

		/**
		 * pairSite yanıtını doğrular; geçersizse null.
		 *
		 * @param mixed $g Gövde.
		 * @return array|null
		 */
		public static function eslesme_yaniti_dogrula( $g ) {
			if ( ! is_array( $g ) ) {
				return null;
			}
			$proje = isset( $g['projectId'] ) ? (string) $g['projectId'] : '';
			$sube  = isset( $g['branchId'] ) ? (string) $g['branchId'] : '';
			$qr    = isset( $g['qrSiteKey'] ) ? (string) $g['qrSiteKey'] : '';
			$menu  = isset( $g['menuSiteKey'] ) ? (string) $g['menuSiteKey'] : '';
			$epoch = isset( $g['epoch'] ) ? $g['epoch'] : 0;

			if ( ! preg_match( '/^[a-z0-9-]{4,40}$/', $proje ) || ! preg_match( '/^[A-Za-z0-9_-]{1,128}$/', $sube ) ) {
				return null;
			}
			// Mevcut siteKey kuralı (Diğer Ayarlar › Sipariş Akışı): yalnız hex, 32-128.
			if ( ! preg_match( '/^[A-Fa-f0-9]{32,128}$/', $qr ) || ! preg_match( '/^[A-Fa-f0-9]{32,128}$/', $menu ) ) {
				return null;
			}
			if ( ! is_int( $epoch ) || $epoch < 0 ) {
				return null;
			}
			if ( ! isset( $g['uclar'] ) || ! is_array( $g['uclar'] ) ) {
				return null;
			}
			$uclar = array();
			foreach ( self::UC_ADLARI as $ad ) {
				if ( ! isset( $g['uclar'][ $ad ] ) || ! self::uc_url_gecerli( $g['uclar'][ $ad ] ) ) {
					return null;
				}
				$uclar[ $ad ] = (string) $g['uclar'][ $ad ];
			}

			return array(
				'proje' => $proje,
				'sube'  => $sube,
				'qr'    => $qr,
				'menu'  => $menu,
				'epoch' => $epoch,
				'uclar' => $uclar,
			);
		}

		/**
		 * Kodu sunucuya gönderir ve başarıda ayarları yazar.
		 *
		 * @param string $kod Kullanıcının girdiği kod.
		 * @return array{atlanan:string[]}|WP_Error Hata mesajları kullanıcıya gösterilecek Türkçe metindir.
		 */
		public static function esles( $kod ) {
			$k = self::kod_normalize( $kod );
			if ( '' === $k ) {
				return new WP_Error( 'kod_bicim', 'Kod 8 harf/rakamdan oluşmalı (ör. AB3D-EF7H). Uygulamadaki kodu olduğu gibi yapıştırın.' );
			}

			$site = untrailingslashit( (string) home_url( '/' ) );
			if ( 0 !== stripos( $site, 'https://' ) ) {
				return new WP_Error( 'site_https', 'Site adresi https:// ile başlamalı (Ayarlar › Genel). Eşleştirme yalnız güvenli adresle yapılır.' );
			}

			$url = self::pair_url();
			if ( '' === $url ) {
				return new WP_Error( 'yapilandirma', 'Eşleştirme adresi geçersiz (QMO_PAIR_URL). Yalnız https ve *.cloudfunctions.net / *.run.app kabul edilir.' );
			}

			$govde = array(
				'kod'     => $k,
				'siteUrl' => $site,
			);
			if ( defined( 'QRMS_VERSION' ) && preg_match( '/^[0-9A-Za-z.+-]{1,32}$/', (string) QRMS_VERSION ) ) {
				$govde['eklentiSurumu'] = (string) QRMS_VERSION;
			}

			$yan = wp_remote_post(
				$url,
				array(
					'timeout' => 15,
					'headers' => array( 'Content-Type' => 'application/json' ),
					'body'    => wp_json_encode( $govde ),
				)
			);
			$r   = self::yanit_coz( $yan );
			$hk  = is_array( $r['govde'] ) && isset( $r['govde']['hata'] ) ? (string) $r['govde']['hata'] : '';

			if ( 0 === $r['kod'] ) {
				return new WP_Error( 'ag', 'Bağlantı sunucusuna ulaşılamadı. İnternet bağlantısını kontrol edip tekrar deneyin; kod tüketilmedi.' );
			}
			if ( 401 === $r['kod'] ) {
				return new WP_Error( 'gecersiz_kod', 'Kod geçersiz veya süresi dolmuş; uygulamadan yeni kod alın.' );
			}
			if ( 429 === $r['kod'] ) {
				return 'cok-fazla-deneme' === $hk
					? new WP_Error( 'limit', 'Çok fazla hatalı deneme yapıldı. 15 dakika bekleyip uygulamadan yeni kod alın.' )
					: new WP_Error( 'limit', 'Çok fazla istek gönderildi. Bir dakika bekleyip tekrar deneyin.' );
			}
			if ( 400 === $r['kod'] && 'site-adresi-gecersiz' === $hk ) {
				return new WP_Error( 'site', 'Sunucu bu site adresini kabul etmedi. Ayarlar › Genel\'deki site adresini kontrol edin.' );
			}
			if ( 200 !== $r['kod'] ) {
				return new WP_Error( 'sunucu', 'Eşleştirme sunucusu isteği tamamlayamadı (HTTP ' . (int) $r['kod'] . '). Birkaç dakika sonra tekrar deneyin.' );
			}

			$v = self::eslesme_yaniti_dogrula( $r['govde'] );
			if ( null === $v ) {
				return new WP_Error( 'yanit', 'Sunucudan beklenmeyen yanıt alındı; hiçbir ayar değiştirilmedi.' );
			}

			return array( 'atlanan' => self::eslesme_yaz( $v ) );
		}

		/**
		 * Doğrulanmış eşleştirme verisini yazar. Sabitle tanımlı alanlar atlanır.
		 *
		 * @param array $v eslesme_yaniti_dogrula() çıktısı.
		 * @return string[] Atlanan alanların sabit adları.
		 */
		public static function eslesme_yaz( array $v ) {
			$atlanan = array();

			self::$eslesme_yaziliyor = true;
			if ( defined( 'QRSERVIS_BRANCH_ID' ) && QRSERVIS_BRANCH_ID ) {
				$atlanan[] = 'QRSERVIS_BRANCH_ID';
			} else {
				update_option( 'qmo_branch_id', $v['sube'] );
			}
			self::$eslesme_yaziliyor = false;

			foreach ( array( 'qr' => array( 'QMO_QR_SITE_KEY', self::OPT_QR_KEY ), 'menu' => array( 'QMO_MENU_SITE_KEY', self::OPT_MENU_KEY ) ) as $tur => $b ) {
				if ( defined( $b[0] ) && '' !== trim( (string) constant( $b[0] ) ) ) {
					$atlanan[] = $b[0];
					continue;
				}
				update_option( $b[1], $v[ $tur ], false );
			}

			update_option( self::OPT_PROJE, $v['proje'], false );
			update_option( self::OPT_UCLAR, $v['uclar'], false );
			update_option( self::OPT_EPOCH, (int) $v['epoch'], false );
			update_option( self::OPT_SON_ESLESME, time(), false );

			// Yeni anahtarlar: eski test sonucu, imza uyarısı ve menü durum önbelleği geçersiz.
			delete_option( self::OPT_SON_TEST );
			delete_transient( self::IMZA_HATASI_TRANSIENT );
			if ( class_exists( 'RMA_Siparis_Akisi' ) && method_exists( 'RMA_Siparis_Akisi', 'status_bellegini_sifirla' ) ) {
				RMA_Siparis_Akisi::status_bellegini_sifirla();
			}

			return $atlanan;
		}

		/* =============================================================
		   BAĞLANTI TESTİ
		============================================================= */

		/**
		 * menuStatus (menü anahtarı) + callStatus (QR anahtarı, sahte kimlik → "yok")
		 * imzalı çağrıları. Sonuç qmo_baglanti_son_test'e (autoload=no) yazılır.
		 *
		 * @return array{basarili:bool,mesaj:string,zaman:int}
		 */
		public static function test_et() {
			$sube  = class_exists( 'QMO_Firestore' ) ? QMO_Firestore::branch_id() : (string) get_option( 'qmo_branch_id', '' );
			$sonuc = array(
				'basarili' => false,
				'mesaj'    => '',
				'zaman'    => time(),
			);

			if ( 'anahtar' !== self::mod() || '' === $sube ) {
				$sonuc['mesaj'] = 'Site henüz uygulamaya bağlı değil.';
				update_option( self::OPT_SON_TEST, $sonuc, false );
				return $sonuc;
			}

			// 1) menuStatus (GET, menü anahtarı).
			$url = self::uc_url( 'menuStatus' );
			$yan = '' === $url ? new WP_Error( 'yok', 'yok' ) : wp_remote_get(
				add_query_arg( 'branchId', rawurlencode( $sube ), $url ),
				array(
					'timeout' => 8,
					'headers' => array( 'X-QRS-Signature' => self::status_imza_basligi( $sube, self::anahtar( 'menu' ) ) ),
				)
			);
			$m   = self::yanit_coz( $yan );
			$hm  = self::test_mesaji( $m['kod'], 'Menü anahtarı' );
			if ( null !== $hm ) {
				if ( 401 === $m['kod'] ) {
					self::imza_hatasi_kaydet( 'menuStatus' );
				}
				$sonuc['mesaj'] = $hm;
				update_option( self::OPT_SON_TEST, $sonuc, false );
				return $sonuc;
			}

			// 2) callStatus (POST, QR anahtarı): var olmayan kimlik → {durum:"yok"}.
			$c  = self::imzali_post(
				self::uc_url( 'callStatus' ),
				array(
					'branchId' => $sube,
					'callId'   => 'baglanti-testi',
				),
				self::anahtar( 'qr' ),
				8
			);
			$hc = self::test_mesaji( $c['kod'], 'Çağrı (QR) anahtarı' );
			if ( null !== $hc ) {
				if ( 401 === $c['kod'] ) {
					self::imza_hatasi_kaydet( 'callStatus' );
				}
				$sonuc['mesaj'] = $hc;
				update_option( self::OPT_SON_TEST, $sonuc, false );
				return $sonuc;
			}

			delete_transient( self::IMZA_HATASI_TRANSIENT );
			$surum             = is_array( $m['govde'] ) && isset( $m['govde']['surum'] ) ? (int) $m['govde']['surum'] : 0;
			$sonuc['basarili'] = true;
			$sonuc['mesaj']    = 'Bağlantı çalışıyor: menü durumu okundu (sürüm ' . $surum . '), çağrı ucu imzayı kabul etti.';
			update_option( self::OPT_SON_TEST, $sonuc, false );

			return $sonuc;
		}

		/**
		 * Test HTTP kodunu Türkçe mesaja çevirir; başarılıysa null.
		 *
		 * @param int    $kod  HTTP kodu (0 = ağ, -1 = yapılandırma).
		 * @param string $ad   Denetlenen anahtarın adı.
		 * @return string|null
		 */
		private static function test_mesaji( $kod, $ad ) {
			$kod = (int) $kod;
			if ( 200 === $kod ) {
				return null;
			}
			if ( 401 === $kod ) {
				return $ad . ' reddedildi (imza geçersiz ya da anahtar yenilenmiş). Uygulamadan yeni kod alıp "Yeniden bağla" ile bağlayın.';
			}
			if ( 404 === $kod ) {
				return 'Şube bulunamadı. Uygulamadan yeni kod alıp yeniden bağlayın.';
			}
			if ( 429 === $kod ) {
				return 'Çok fazla istek. Bir dakika sonra tekrar deneyin.';
			}
			if ( 0 === $kod ) {
				return 'Sunucuya ulaşılamadı. İnternet bağlantısını kontrol edip tekrar deneyin.';
			}
			if ( -1 === $kod ) {
				return 'Uç adresi ya da anahtar eksik. Yeniden bağlayın.';
			}

			return 'Beklenmeyen yanıt (HTTP ' . $kod . '). Birkaç dakika sonra tekrar deneyin.';
		}

		/**
		 * Son test sonucu.
		 *
		 * @return array{basarili:bool,mesaj:string,zaman:int}|null
		 */
		public static function son_test() {
			$t = get_option( self::OPT_SON_TEST, null );

			return is_array( $t ) && isset( $t['basarili'], $t['zaman'] ) ? $t : null;
		}

		/* =============================================================
		   SERVİS HESABINI KALDIRMA
		============================================================= */

		/**
		 * Servis hesabının kaynağı.
		 *
		 * @return string 'sabit' | 'option' | 'eski_fonksiyon' | 'yok'
		 */
		public static function sa_kaynagi() {
			if ( defined( 'QMO_FIREBASE_SA_JSON' ) && QMO_FIREBASE_SA_JSON ) {
				return 'sabit';
			}
			if ( get_option( 'qmo_firebase_sa', '' ) ) {
				return 'option';
			}
			if ( function_exists( 'qrservis_service_account_json' ) && qrservis_service_account_json() ) {
				return 'eski_fonksiyon';
			}

			return 'yok';
		}

		/**
		 * "Servis hesabını bu siteden kaldır" düğmesinin durumu.
		 *
		 * @return string 'etkin' | 'ana_site' | 'sabit' | 'eski_fonksiyon' | 'yok' | 'bagli_degil' | 'test_gerekli'
		 */
		public static function sa_kaldirma_durumu() {
			if ( get_option( 'qmo_ana_site' ) ) {
				return 'ana_site';
			}
			$kaynak = self::sa_kaynagi();
			if ( 'yok' === $kaynak ) {
				return 'yok';
			}
			if ( 'anahtar' !== self::mod() ) {
				return 'bagli_degil';
			}
			$t = self::son_test();
			if ( null === $t || empty( $t['basarili'] ) || (int) $t['zaman'] < (int) get_option( self::OPT_SON_ESLESME, 0 ) ) {
				return 'test_gerekli';
			}
			if ( 'sabit' === $kaynak || 'eski_fonksiyon' === $kaynak ) {
				return $kaynak;
			}

			return 'etkin';
		}

		/**
		 * Servis hesabı option'ını ve önbellekteki erişim token'larını siler.
		 *
		 * @return bool Silindiyse true (koşullar sağlanmıyorsa false).
		 */
		public static function sa_kaldir() {
			if ( 'etkin' !== self::sa_kaldirma_durumu() ) {
				return false;
			}
			delete_option( 'qmo_firebase_sa' );
			if ( class_exists( 'QMO_Firestore' ) ) {
				delete_transient( 'qmo_gcp_token_' . substr( md5( QMO_Firestore::SCOPE_DATASTORE ), 0, 12 ) );
				delete_transient( 'qmo_gcp_token_' . substr( md5( QMO_Firestore::SCOPE_CLOUD ), 0, 12 ) );
			}

			return true;
		}

		/* =============================================================
		   YÖNETİCİ UYARISI
		============================================================= */

		/**
		 * 401 imza uyarısı (manage_options).
		 *
		 * @return void
		 */
		public static function imza_uyarisi() {
			if ( ! current_user_can( 'manage_options' ) ) {
				return;
			}
			$u = get_transient( self::IMZA_HATASI_TRANSIENT );
			if ( ! is_array( $u ) ) {
				return;
			}
			echo '<div class="notice notice-error"><p><strong>QR Servis site anahtarı reddedildi.</strong> '
				. esc_html( 'Uygulama "' . ( isset( $u['uc'] ) ? (string) $u['uc'] : '' ) . '" isteğinin imzasını kabul etmedi (HTTP 401); garson/hesap çağrıları uygulamaya ulaşmıyor olabilir. Firebase & Şube Ayarları › Uygulamaya bağla bölümünden uygulamadan aldığınız yeni kodla yeniden bağlayın.' )
				. '</p></div>';
		}
	}

	add_action( 'admin_notices', array( 'QMO_Baglanti', 'imza_uyarisi' ) );
}
