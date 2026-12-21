<?php
/**
 * WP'nin kendi güncelleme ekranından tek tıkla güncelleme (lisans sunucusu /v1/update-check).
 *
 * Kütüphane yok; yalnız çekirdek kancaları:
 * - pre_set_site_transient_update_plugins: en çok 12 saatte bir denetim (hata: 1 saat geri çekilme).
 * - plugins_api: "Ayrıntıları görüntüle" penceresi.
 * - upgrader_pre_download: YALNIZ bu eklentinin paketi; boyut + SHA-256 imzalı değerlerle karşılaştırılır.
 * - upgrader_process_complete: önbellek temizliği + lisansın yeniden doğrulanması.
 *
 * Cevap Ed25519 ile imzalıdır (QRMS_License_Client::PUBLIC_KEY). İmza, alan adı, sürüm veya paket adresi
 * tutarsızsa cevap yok sayılır. Otomatik arka plan güncellemesine dokunulmaz (auto_update_plugin yok).
 * api_key ve indirme adresi hiçbir yere loglanmaz.
 *
 * @package QR_Menu_Suite
 */

defined( 'ABSPATH' ) || exit;

/**
 * Güncelleme istemcisi.
 */
class QRMS_Guncelleme {

	const SLUG          = 'qr-menu-suite';
	const BASENAME      = 'qr-menu-suite/qr-menu-suite.php';
	const ONBELLEK      = 'qrms_guncelleme_teklif';
	const ONBELLEK_SURE = 12 * HOUR_IN_SECONDS;
	const GERI_CEKILME  = HOUR_IN_SECONDS;
	const ENDPOINT_PATH = '/v1/update-check';
	const INDIRME_YOLU  = '/v1/download?t=';
	const ZAMAN_ASIMI   = 15;
	const SEMVER        = '/^(0|[1-9][0-9]{0,4})\.(0|[1-9][0-9]{0,4})\.(0|[1-9][0-9]{0,4})(-[0-9A-Za-z.-]{1,20})?$/';

	/**
	 * Yalnız testler: sabit saat ve sürüm.
	 *
	 * @var int|null
	 */
	public static $test_saat = null;

	/**
	 * Yalnız testler: QRMS_VERSION yerine.
	 *
	 * @var string|null
	 */
	public static $test_surum = null;

	/**
	 * Kancaları kaydeder (lisanstan bağımsız).
	 *
	 * @return void
	 */
	public static function init() {
		add_filter( 'pre_set_site_transient_update_plugins', array( __CLASS__, 'transient_ekle' ) );
		add_filter( 'plugins_api', array( __CLASS__, 'plugins_api' ), 10, 3 );
		add_filter( 'upgrader_pre_download', array( __CLASS__, 'on_indirme' ), 10, 4 );
		add_action( 'upgrader_process_complete', array( __CLASS__, 'guncelleme_bitti' ), 10, 2 );
		add_filter( 'plugin_row_meta', array( __CLASS__, 'satir_bilgisi' ), 10, 2 );
	}

	/**
	 * @return int
	 */
	private static function simdi() {
		return null !== self::$test_saat ? (int) self::$test_saat : time();
	}

	/**
	 * @return string
	 */
	public static function mevcut_surum() {
		if ( null !== self::$test_surum ) {
			return self::$test_surum;
		}

		return defined( 'QRMS_VERSION' ) ? (string) QRMS_VERSION : '';
	}

	/**
	 * Lisans kayıtlı ve son doğrulama aktif mi? (Kesin karar sunucunundur.)
	 *
	 * @return bool
	 */
	public static function lisans_var() {
		return '' !== QRMS_License_Client::get_api_key() && 'active' === QRMS_License_Client::get_last_status();
	}

	/**
	 * Sunucu cevabının imzalandığı mesaj. Sunucudaki Releases::signedMessage() ile BİREBİR aynı:
	 * qrmsu1 · status · domain · guncel(1|0) · version · sha256 · size · package_url · requires_php ·
	 * requires_wp · tested_wp · sha256(changelog) · neden · expires_at ("\n" ile).
	 *
	 * @param array $b Cevap gövdesi.
	 * @return string
	 */
	public static function imzali_mesaj( array $b ) {
		$s = function ( $k ) use ( $b ) {
			return isset( $b[ $k ] ) && ( is_string( $b[ $k ] ) || is_int( $b[ $k ] ) ) ? (string) $b[ $k ] : '';
		};

		return implode(
			"\n",
			array(
				'qrmsu1',
				$s( 'status' ),
				$s( 'domain' ),
				! empty( $b['guncel'] ) ? '1' : '0',
				$s( 'version' ),
				$s( 'sha256' ),
				$s( 'size' ),
				$s( 'package_url' ),
				$s( 'requires_php' ),
				$s( 'requires_wp' ),
				$s( 'tested_wp' ),
				hash( 'sha256', $s( 'changelog' ) ),
				$s( 'neden' ),
				$s( 'expires_at' ),
			)
		);
	}

	/**
	 * @param mixed $b Çözülmüş gövde.
	 * @return bool
	 */
	private static function imza_gecerli( $b ) {
		if ( ! is_array( $b ) || empty( $b['sig'] ) || ! is_string( $b['sig'] ) || ! function_exists( 'sodium_crypto_sign_verify_detached' ) ) {
			return false;
		}
		$sig = base64_decode( $b['sig'], true );
		$key = base64_decode( defined( 'QRMS_LICENSE_PUBKEY' ) ? QRMS_LICENSE_PUBKEY : QRMS_License_Client::PUBLIC_KEY, true );
		if ( false === $sig || false === $key || SODIUM_CRYPTO_SIGN_BYTES !== strlen( $sig ) || SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES !== strlen( $key ) ) {
			return false;
		}

		return sodium_crypto_sign_verify_detached( $sig, self::imzali_mesaj( $b ), $key );
	}

	/**
	 * Sunucuya sorar ve cevabı doğrular.
	 *
	 * @return array{durum:string,teklif:array|null,neden?:string,requires_php?:string,engellenen_surum?:string} durum: teklif|guncel|lisans|hata
	 */
	public static function sor() {
		$api_key = QRMS_License_Client::get_api_key();
		if ( '' === $api_key ) {
			return array( 'durum' => 'lisans', 'teklif' => null );
		}
		$sunucu = QRMS_License_Client::normalize_server_url( QRMS_License_Client::get_server_url() );
		$domain = QRMS_Helpers::get_site_domain();
		$surum  = self::mevcut_surum();
		$wp     = isset( $GLOBALS['wp_version'] ) ? (string) $GLOBALS['wp_version'] : '';

		$cevap = wp_safe_remote_post(
			$sunucu . self::ENDPOINT_PATH,
			array(
				'timeout' => self::ZAMAN_ASIMI,
				'headers' => array(
					'Content-Type' => 'application/json',
					'Accept'       => 'application/json',
				),
				'body'    => wp_json_encode(
					array(
						'api_key' => $api_key,
						'domain'  => $domain,
						'version' => $surum,
						'php'     => PHP_VERSION,
						'wp'      => $wp,
					)
				),
			)
		);
		if ( is_wp_error( $cevap ) ) {
			return array( 'durum' => 'hata', 'teklif' => null );
		}
		$b = json_decode( (string) wp_remote_retrieve_body( $cevap ), true );

		if ( ! self::imza_gecerli( $b ) || ! isset( $b['domain'], $b['expires_at'], $b['status'] ) || ! is_string( $b['domain'] )
			|| strtolower( $b['domain'] ) !== $domain || ! is_int( $b['expires_at'] ) || $b['expires_at'] <= self::simdi() ) {
			return array( 'durum' => 'hata', 'teklif' => null );
		}
		if ( 'active' !== $b['status'] ) {
			return in_array( $b['status'], array( 'invalid', 'inactive', 'expired', 'domain_mismatch' ), true )
				? array( 'durum' => 'lisans', 'teklif' => null )
				: array( 'durum' => 'hata', 'teklif' => null );
		}
		if ( ! empty( $b['guncel'] ) ) {
			$sonuc = array( 'durum' => 'guncel', 'teklif' => null );
			if ( isset( $b['neden'] ) && 'php_yetersiz' === $b['neden'] ) {
				$sonuc['neden']            = 'php_yetersiz';
				$sonuc['requires_php']     = isset( $b['requires_php'] ) ? (string) $b['requires_php'] : '';
				$sonuc['engellenen_surum'] = isset( $b['engellenen_surum'] ) ? (string) $b['engellenen_surum'] : '';
			}

			return $sonuc;
		}

		$on_ek = $sunucu . self::INDIRME_YOLU;
		foreach ( array( 'version', 'sha256', 'package_url', 'changelog', 'requires_php', 'requires_wp', 'tested_wp' ) as $k ) {
			if ( ! isset( $b[ $k ] ) || ! is_string( $b[ $k ] ) ) {
				return array( 'durum' => 'hata', 'teklif' => null );
			}
		}
		if ( 1 !== preg_match( self::SEMVER, $b['version'] ) || version_compare( $b['version'], $surum, '<=' )
			|| 1 !== preg_match( '/^[a-f0-9]{64}$/', $b['sha256'] ) || ! isset( $b['size'] ) || ! is_int( $b['size'] ) || $b['size'] <= 0
			|| 0 !== strpos( $b['package_url'], $on_ek ) || strlen( $b['package_url'] ) <= strlen( $on_ek ) ) {
			return array( 'durum' => 'hata', 'teklif' => null );
		}

		return array(
			'durum'  => 'teklif',
			'teklif' => array(
				'version'      => $b['version'],
				'changelog'    => $b['changelog'],
				'requires_php' => $b['requires_php'],
				'requires_wp'  => $b['requires_wp'],
				'tested_wp'    => $b['tested_wp'],
				'sha256'       => $b['sha256'],
				'size'         => $b['size'],
				'package_url'  => $b['package_url'],
				'expires_at'   => $b['expires_at'],
			),
		);
	}

	/**
	 * Önbellekli denetim: başarıda 12 saat, hatada 1 saat sonra yeniden sorar.
	 *
	 * @param bool $zorla Önbelleği atla.
	 * @return array
	 */
	public static function denetle( $zorla = false ) {
		$kayit = get_site_transient( self::ONBELLEK );
		if ( ! $zorla && is_array( $kayit ) && isset( $kayit['sonraki'], $kayit['sonuc'] ) && (int) $kayit['sonraki'] > self::simdi()
			&& isset( $kayit['surum'] ) && self::mevcut_surum() === $kayit['surum'] ) {
			return $kayit['sonuc'];
		}
		$sonuc = self::sor();
		$sure  = 'hata' === $sonuc['durum'] ? self::GERI_CEKILME : self::ONBELLEK_SURE;
		set_site_transient(
			self::ONBELLEK,
			array(
				'sonraki' => self::simdi() + $sure,
				'surum'   => self::mevcut_surum(),
				'sonuc'   => $sonuc,
			),
			$sure
		);

		return $sonuc;
	}

	/**
	 * pre_set_site_transient_update_plugins.
	 *
	 * @param mixed $transient update_plugins değeri.
	 * @return mixed
	 */
	public static function transient_ekle( $transient ) {
		if ( ! is_object( $transient ) ) {
			return $transient;
		}
		if ( isset( $transient->response ) && is_array( $transient->response ) ) {
			unset( $transient->response[ self::BASENAME ] );
		}
		$sonuc = self::lisans_var() ? self::denetle() : array( 'durum' => 'lisans', 'teklif' => null );
		$oge   = self::oge( $sonuc['teklif'] );
		if ( null !== $sonuc['teklif'] ) {
			if ( ! isset( $transient->response ) || ! is_array( $transient->response ) ) {
				$transient->response = array();
			}
			$transient->response[ self::BASENAME ] = $oge;
		} else {
			// no_update kaydı, WP'nin "otomatik güncellemeyi etkinleştir" bağlantısını gösterebilmesi içindir.
			if ( ! isset( $transient->no_update ) || ! is_array( $transient->no_update ) ) {
				$transient->no_update = array();
			}
			$transient->no_update[ self::BASENAME ] = $oge;
		}

		return $transient;
	}

	/**
	 * @param array|null $t Teklif.
	 * @return object
	 */
	private static function oge( $t ) {
		return (object) array(
			'id'           => 'qrmenuofficial.com/' . self::SLUG,
			'slug'         => self::SLUG,
			'plugin'       => self::BASENAME,
			'new_version'  => $t ? $t['version'] : self::mevcut_surum(),
			'url'          => QRMS_License_Client::DEFAULT_SERVER_URL,
			'package'      => $t ? $t['package_url'] : '',
			'requires'     => $t ? $t['requires_wp'] : '',
			'tested'       => $t ? $t['tested_wp'] : '',
			'requires_php' => $t ? $t['requires_php'] : '',
			'icons'        => array(),
			'banners'      => array(),
		);
	}

	/**
	 * plugins_api: yalnız bu eklentinin "Ayrıntılar" penceresi.
	 *
	 * @param false|object|array $sonuc  Önceki sonuç.
	 * @param string             $eylem  İstek türü.
	 * @param object             $args   Argümanlar.
	 * @return false|object|array
	 */
	public static function plugins_api( $sonuc, $eylem, $args ) {
		if ( 'plugin_information' !== $eylem || ! is_object( $args ) || ! isset( $args->slug ) || self::SLUG !== $args->slug ) {
			return $sonuc;
		}
		$d = self::lisans_var() ? self::denetle() : array( 'durum' => 'lisans', 'teklif' => null );
		$t = $d['teklif'];
		if ( null === $t ) {
			$notlar = 'lisans' === $d['durum'] ? __( 'Güncellemeler için lisans gerekli.', 'qrms' ) : __( 'Eklenti güncel.', 'qrms' );
			if ( isset( $d['neden'] ) && 'php_yetersiz' === $d['neden'] ) {
				/* translators: %s: gereken PHP sürümü. */
				$notlar = sprintf( __( 'Yeni sürüm PHP %s gerektiriyor; sunucunuzun PHP sürümünü yükseltin.', 'qrms' ), $d['requires_php'] );
			}
			$changelog = '<p>' . esc_html( $notlar ) . '</p>';
		} else {
			$changelog = wpautop( esc_html( $t['changelog'] ) );
		}

		return (object) array(
			'name'          => 'QR Menu Suite',
			'slug'          => self::SLUG,
			'version'       => $t ? esc_html( $t['version'] ) : esc_html( self::mevcut_surum() ),
			'author'        => 'QR Menu Official',
			'homepage'      => QRMS_License_Client::DEFAULT_SERVER_URL,
			'requires'      => $t ? esc_html( $t['requires_wp'] ) : '',
			'tested'        => $t ? esc_html( $t['tested_wp'] ) : '',
			'requires_php'  => $t ? esc_html( $t['requires_php'] ) : '',
			'download_link' => $t ? $t['package_url'] : '',
			'sections'      => array( 'changelog' => $changelog ),
		);
	}

	/**
	 * upgrader_pre_download: yalnız bu eklentinin paketini indirir ve doğrular.
	 *
	 * @param mixed  $cevap      Önceki filtre sonucu (false = WP indirsin).
	 * @param string $paket      Paket adresi.
	 * @param object $upgrader   Yükseltici.
	 * @param array  $hook_extra Ek bilgi.
	 * @return mixed
	 */
	public static function on_indirme( $cevap, $paket, $upgrader = null, $hook_extra = array() ) {
		if ( false !== $cevap || ! is_string( $paket ) ) {
			return $cevap;
		}
		$on_ek = QRMS_License_Client::normalize_server_url( QRMS_License_Client::get_server_url() ) . self::INDIRME_YOLU;
		if ( 0 !== strpos( $paket, $on_ek ) ) {
			return $cevap;
		}
		if ( is_array( $hook_extra ) && isset( $hook_extra['plugin'] ) && self::BASENAME !== $hook_extra['plugin'] ) {
			return $cevap;
		}

		$kayit = get_site_transient( self::ONBELLEK );
		$t     = is_array( $kayit ) && isset( $kayit['sonuc']['teklif'] ) ? $kayit['sonuc']['teklif'] : null;
		// Belirteç 15 dk yaşar; WP ekranı saatlerce açık kalmış olabilir → taze teklif al.
		if ( null === $t || $t['package_url'] !== $paket || (int) $t['expires_at'] - 60 <= self::simdi() ) {
			$d = self::denetle( true );
			$t = $d['teklif'];
		}
		if ( null === $t ) {
			return new WP_Error( 'qrms_guncelleme_yok', __( 'Güncelleme paketi doğrulanamadı (lisans veya sunucu cevabı).', 'qrms' ) );
		}

		$dosya = download_url( $t['package_url'], 300 );
		if ( is_wp_error( $dosya ) ) {
			return new WP_Error( 'qrms_indirme', __( 'Güncelleme paketi indirilemedi.', 'qrms' ) );
		}
		$boyut = @filesize( $dosya ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		if ( (int) $boyut !== (int) $t['size'] || ! hash_equals( $t['sha256'], (string) hash_file( 'sha256', $dosya ) ) ) {
			wp_delete_file( $dosya );

			return new WP_Error( 'qrms_paket_dogrulanamadi', __( 'Güncelleme paketi bütünlük denetiminden geçmedi (boyut/SHA-256); kurulmadı.', 'qrms' ) );
		}

		return $dosya;
	}

	/**
	 * upgrader_process_complete: bu eklenti güncellendiyse önbelleği temizle, lisansı yeniden doğrulat.
	 *
	 * @param object $upgrader Yükseltici.
	 * @param array  $secenek  type/action/plugins.
	 * @return void
	 */
	public static function guncelleme_bitti( $upgrader, $secenek ) {
		if ( ! is_array( $secenek ) || ( $secenek['type'] ?? '' ) !== 'plugin' || ( $secenek['action'] ?? '' ) !== 'update' ) {
			return;
		}
		$liste = isset( $secenek['plugins'] ) && is_array( $secenek['plugins'] ) ? $secenek['plugins'] : array();
		if ( isset( $secenek['plugin'] ) ) {
			$liste[] = $secenek['plugin'];
		}
		if ( ! in_array( self::BASENAME, $liste, true ) ) {
			return;
		}
		delete_site_transient( self::ONBELLEK );
		// Modüller kapanmasın diye lisans option'ları silinmez; yeni sürümle hemen yeniden doğrulanır.
		// Sürüm sözleşmesi değişen ayarlar için ayrı bir migrasyon kancası yok (bkz. README "Güncelleme").
		wp_schedule_single_event( self::simdi() + 10, QRMS_License_Client::CRON_HOOK );
	}

	/**
	 * Eklentiler listesinde lisans yoksa tek satır bilgi.
	 *
	 * @param array  $meta   Satır bağlantıları.
	 * @param string $dosya  Eklenti dosyası.
	 * @return array
	 */
	public static function satir_bilgisi( $meta, $dosya ) {
		if ( self::BASENAME === $dosya && ! self::lisans_var() ) {
			$meta[] = esc_html__( 'Güncellemeler için lisans gerekli', 'qrms' );
		}

		return $meta;
	}
}
