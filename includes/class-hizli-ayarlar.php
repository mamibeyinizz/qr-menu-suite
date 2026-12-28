<?php
/**
 * Genel Bakış → "Hızlı Ayarlar": modüllerin açma/kapama (boolean) anahtarları tek yerde.
 *
 * TEK KAYNAK. Panel hiçbir değer saklamaz. Her anahtar, ilgili modülün zaten
 * kullandığı seçeneği (ya da modülün kendi okuma/kaydetme fonksiyonunu) okur ve
 * yazar; modülün kendi ayar sayfasındaki değerle her zaman aynıdır. Panel
 * modüllerin davranışını değiştirmez, yalnızca var olan seçenekleri çevirir.
 *
 * KAYIT DEFTERİ. Anahtarlar `qrms_hizli_ayarlar` filtresiyle toplanır; yerleşik
 * kayıtlar includes/hizli-ayarlar-kayit.php dosyasındadır. Yeni anahtar eklemek
 * tek kayıttır (bkz. kayit() içindeki alan listesi). Geçersiz kayıt sessizce düşer.
 *
 * GÜVENLİK. Her istekte nonce + yetki; girdi yalnızca kayıt defterindeki anahtar
 * ve yalnızca '0'/'1'. Lisansı olmayan modülün anahtarı değiştirilemez
 * (QRMS_License_Client sonucu). Riskli anahtarı riskli yöne çevirmek açık onay ister.
 *
 * @package QR_Menu_Suite
 */

defined( 'ABSPATH' ) || exit;

/**
 * Hızlı Ayarlar.
 */
class QRMS_Hizli_Ayarlar {

	const AJAX_ACTION = 'qrms_hizli_ayar_kaydet';
	const NONCE       = 'qrms_hizli_ayar';
	const FILTRE      = 'qrms_hizli_ayarlar';

	/**
	 * İstek başına normalleştirilmiş kayıt defteri.
	 *
	 * @var array<string,array>|null
	 */
	private static $kayit = null;

	/**
	 * Hook kayıtları.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'wp_ajax_' . self::AJAX_ACTION, array( __CLASS__, 'ajax_kaydet' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_filter( self::FILTRE, array( __CLASS__, 'yerlesik_kayitlar' ), 5 );
		add_action( 'qrms_hizli_ayar_degisti', array( __CLASS__, 'galeri_onbellegi' ), 10, 3 );
	}

	/**
	 * Galeri çıktısı transient'te tutulur ve ayar sayfası kaydı sürümü artırmaz;
	 * panelden değişen galeri anahtarı bu yüzden modülün kendi sürüm sayacını artırır
	 * (qrmgm_cache_version — modülün önbellek anahtarına giren değer).
	 *
	 * @param string $anahtar Kayıt anahtarı.
	 * @param bool   $acik    Yeni durum.
	 * @param array  $e       Kayıt.
	 * @return void
	 */
	public static function galeri_onbellegi( $anahtar, $acik, $e ) {
		unset( $anahtar, $acik );

		if ( is_array( $e ) && isset( $e['modul'] ) && 'qr-galeri' === $e['modul'] ) {
			update_option( 'qrmgm_cache_version', (int) get_option( 'qrmgm_cache_version', 1 ) + 1, false );
		}
	}

	/**
	 * Yerleşik kayıtları filtreye ekler.
	 *
	 * @param array $kayitlar Önceki kayıtlar.
	 * @return array
	 */
	public static function yerlesik_kayitlar( $kayitlar ) {
		$kayitlar = is_array( $kayitlar ) ? $kayitlar : array();

		return array_merge( $kayitlar, (array) require QRMS_PLUGIN_DIR . 'includes/hizli-ayarlar-kayit.php' );
	}

	/* ------------------------------------------------------------------ *
	 * Kayıt defteri
	 * ------------------------------------------------------------------ */

	/**
	 * Normalleştirilmiş kayıt defteri.
	 *
	 * Kayıt alanları:
	 *  - etiket    (string)   Satır başlığı.
	 *  - aciklama  (string)   Tek cümle.
	 *  - grup      (string)   QRMS_Admin::get_nav_groups() anahtarı (kenar çubuğuyla aynı).
	 *  - modul     (string)   Gerekli lisans modülü (geçerli modül slug'ı).
	 *  - oku       (callable) function(): bool — modülün kendi değerini okur (açık = true).
	 *  - yaz       (callable) function( bool $acik ): bool — modülün kendi seçeneğini yazar.
	 *  - secenekler(string[]) Okumada toplu ön yüklenecek option adları (isteğe bağlı).
	 *  - hazir     (callable) function(): bool — modülün okuyucu/kaydedici sınıfı yüklü mü?
	 *                         (false ise satır "Şu an kullanılamıyor" olarak kilitlenir; sessizce
	 *                         yanlış varsayılan gösterilmez.)
	 *  - risk      (string)   'normal' | 'riskli'.
	 *  - riskli_yon(string)   Onay isteyen yön: 'kapat' (varsayılan) | 'ac'.
	 *  - onay      (string)   Onay metni (boşsa genel metin).
	 *  - ayar      (string)   "Ayarlar →" bağlantısının sayfa slug'ı (boşsa modül ana sayfası).
	 *  - musteri   (bool)     Müşteri tarafını etkiler mi? (önbellek temizlenir; varsayılan true)
	 *  - kelime    (string)   Aramada eşanlamlı kelimeler.
	 *
	 * @return array<string,array>
	 */
	public static function kayit() {
		if ( null !== self::$kayit ) {
			return self::$kayit;
		}

		$ham      = apply_filters( self::FILTRE, array() );
		$gruplar  = array();
		$sonuc    = array();

		foreach ( QRMS_Admin::get_nav_groups() as $grup ) {
			$gruplar[ (string) $grup['key'] ] = true;
		}

		foreach ( (array) $ham as $anahtar => $e ) {
			$anahtar = is_string( $anahtar ) ? sanitize_key( $anahtar ) : '';

			if ( '' === $anahtar || ! is_array( $e ) || isset( $sonuc[ $anahtar ] ) ) {
				continue;
			}

			$e = array_merge(
				array(
					'etiket'     => '',
					'aciklama'   => '',
					'grup'       => '',
					'modul'      => '',
					'oku'        => null,
					'yaz'        => null,
					'secenekler' => array(),
					'hazir'      => null,
					'gerekli'    => array(),
					'risk'       => 'normal',
					'riskli_yon' => 'kapat',
					'onay'       => '',
					'ayar'       => '',
					'musteri'    => true,
					'kelime'     => '',
				),
				$e
			);

			if ( '' === $e['etiket'] || '' === $e['aciklama'] || ! isset( $gruplar[ $e['grup'] ] )
				|| ! QRMS_Helpers::is_valid_module( $e['modul'] )
				|| ! is_callable( $e['oku'] ) || ! is_callable( $e['yaz'] ) ) {
				continue;
			}

			$e['risk']       = 'riskli' === $e['risk'] ? 'riskli' : 'normal';
			$e['riskli_yon'] = 'ac' === $e['riskli_yon'] ? 'ac' : 'kapat';
			$e['musteri']    = (bool) $e['musteri'];
			$e['secenekler'] = array_values( array_filter( array_map( 'strval', (array) $e['secenekler'] ) ) );

			$sonuc[ $anahtar ] = $e;
		}

		self::$kayit = $sonuc;

		return self::$kayit;
	}

	/**
	 * Testler için kayıt defteri önbelleğini sıfırlar.
	 *
	 * @return void
	 */
	public static function sifirla() {
		self::$kayit = null;
	}

	/* ------------------------------------------------------------------ *
	 * Kayıt oluşturucular (okuma/yazma geri çağrıları)
	 * ------------------------------------------------------------------ */

	/**
	 * Değer açık mı? ('1', 1, true, 'yes', 'on', 'true' → açık)
	 *
	 * @param mixed $v Ham değer.
	 * @return bool
	 */
	public static function acik_mi( $v ) {
		if ( is_string( $v ) ) {
			$v = strtolower( trim( $v ) );
		}

		return in_array( $v, array( 1, '1', true, 'yes', 'on', 'true' ), true );
	}

	/**
	 * Bir option'ı (ya da bir option dizisinin tek anahtarını) açma/kapama olarak bağlar.
	 *
	 * Seçenekler ($o):
	 *  - tip        'int' (1/0, varsayılan) | 'yesno' ('yes'/'no') | 'strint' ('1'/'0').
	 *  - varsayilan Kayıt hiç yokken değer (bool).
	 *  - getir      callable|null  Modülün kendi okuyucusu (varsayılanlarla tamamlanmış dizi döner).
	 *  - kaydet     callable|null  Modülün kendi kaydedicisi (tam diziyi alır, temizleyip yazar).
	 *  - autoload   bool|null      Option hiç yokken oluşturulursa autoload.
	 *
	 * @param string      $option  Option adı.
	 * @param string|null $anahtar Dizi anahtarı; null ise option'ın kendisi değerdir.
	 * @param array       $o       Seçenekler.
	 * @return array{oku:callable,yaz:callable,secenekler:string[]}
	 */
	public static function secenek( $option, $anahtar = null, array $o = array() ) {
		$o = array_merge(
			array(
				'tip'        => 'int',
				'varsayilan' => false,
				'getir'      => null,
				'kaydet'     => null,
				'autoload'   => null,
				// true: yalnızca tam 'no' kapalı sayılır (modül `'no' !== get_option()` diyorsa).
				'sadece_kapali' => false,
				// true: option satırı yokken yazma reddedilir (ilk kurulum varsayılanları bozulmasın).
				'kayit_sart' => false,
			),
			$o
		);

		$ham = static function ( $acik ) use ( $o ) {
			if ( 'yesno' === $o['tip'] ) {
				return $acik ? 'yes' : 'no';
			}

			if ( 'strint' === $o['tip'] ) {
				return $acik ? '1' : '0';
			}

			return $acik ? 1 : 0;
		};

		$oku = static function () use ( $option, $anahtar, $o, $ham ) {
			$yedek = $ham( (bool) $o['varsayilan'] );

			if ( null === $anahtar ) {
				$v = get_option( $option, $yedek );

				return $o['sadece_kapali'] ? ( 'no' !== $v ) : self::acik_mi( $v );
			}

			$dizi = is_callable( $o['getir'] ) ? call_user_func( $o['getir'] ) : get_option( $option, array() );

			return self::acik_mi( ( is_array( $dizi ) && array_key_exists( $anahtar, $dizi ) ) ? $dizi[ $anahtar ] : $yedek );
		};

		$yaz = static function ( $acik ) use ( $option, $anahtar, $o, $ham ) {
			$deger = $ham( (bool) $acik );

			if ( $o['kayit_sart'] && null === get_option( $option, null ) ) {
				return false;
			}

			if ( null === $anahtar ) {
				$var = null !== get_option( $option, null );
				if ( ! $var && null !== $o['autoload'] ) {
					return (bool) add_option( $option, $deger, '', $o['autoload'] ? 'yes' : 'no' );
				}
				update_option( $option, $deger );

				return true;
			}

			if ( is_callable( $o['kaydet'] ) ) {
				$taban = is_callable( $o['getir'] ) ? call_user_func( $o['getir'] ) : array();
				$taban = is_array( $taban ) ? $taban : array();
				$taban[ $anahtar ] = $deger;
				call_user_func( $o['kaydet'], $taban );

				return true;
			}

			$dizi = get_option( $option, array() );
			$dizi = is_array( $dizi ) ? $dizi : array();
			$dizi[ $anahtar ] = $deger;

			if ( null === get_option( $option, null ) && null !== $o['autoload'] ) {
				return (bool) add_option( $option, $dizi, '', $o['autoload'] ? 'yes' : 'no' );
			}

			update_option( $option, $dizi );

			return true;
		};

		// Modülün getir/kaydet geri çağrısı yüklü değilse (ör. modül dosyası yüklenmedi)
		// okuma sessizce varsayılana düşerdi; bunun yerine satır kilitlenir.
		$hazir = static function () use ( $o ) {
			foreach ( array( 'getir', 'kaydet' ) as $alan ) {
				if ( null !== $o[ $alan ] && ! is_callable( $o[ $alan ] ) ) {
					return false;
				}
			}

			return true;
		};

		return array(
			'oku'        => $oku,
			'yaz'        => $yaz,
			'hazir'      => $hazir,
			'secenekler' => array( $option ),
		);
	}

	/* ------------------------------------------------------------------ *
	 * Durum
	 * ------------------------------------------------------------------ */

	/**
	 * Lisansta etkin modüller.
	 *
	 * @return string[]
	 */
	private static function lisansli_moduller() {
		return QRMS_License_Client::get_active_modules();
	}

	/**
	 * Tüm kayıtların option'larını TEK sorguda önbelleğe alır (WP 6.4+).
	 *
	 * @return void
	 */
	private static function secenekleri_onyukle() {
		if ( ! function_exists( 'wp_prime_option_caches' ) ) {
			return;
		}

		$adlar = array();
		foreach ( self::kayit() as $e ) {
			foreach ( $e['secenekler'] as $ad ) {
				$adlar[ $ad ] = true;
			}
		}

		if ( $adlar ) {
			wp_prime_option_caches( array_keys( $adlar ) );
		}
	}

	/**
	 * Satır durumları: [anahtar => ['acik'=>bool,'kilitli'=>bool]].
	 *
	 * Kilit nedeni: 'lisans' (modül lisansta yok) | 'yuklenmedi' (modül kodu yüklü değil).
	 *
	 * @return array<string,array{acik:bool,kilitli:bool,neden:string}>
	 */
	public static function durumlar() {
		self::secenekleri_onyukle();

		$lisansli = self::lisansli_moduller();
		$durum    = array();

		foreach ( self::kayit() as $anahtar => $e ) {
			// Lisanssız modülün sınıfları yüklü değildir: okuyucu çağrılmaz.
			$neden = '';
			if ( ! in_array( $e['modul'], $lisansli, true ) || array_diff( (array) $e['gerekli'], $lisansli ) ) {
				$neden = 'lisans';
			} elseif ( ! self::hazir_mi( $e ) ) {
				$neden = 'yuklenmedi';
			}

			$durum[ $anahtar ] = array(
				'acik'    => '' === $neden ? (bool) call_user_func( $e['oku'] ) : false,
				'kilitli' => '' !== $neden,
				'neden'   => $neden,
			);
		}

		return $durum;
	}

	/**
	 * Modülün okuyucu/kaydedicisi yüklü mü?
	 *
	 * @param array $e Kayıt.
	 * @return bool
	 */
	private static function hazir_mi( array $e ) {
		return ! is_callable( $e['hazir'] ) || (bool) call_user_func( $e['hazir'] );
	}

	/**
	 * "Ayarlar →" bağlantısı.
	 *
	 * @param array $e Kayıt.
	 * @return string
	 */
	public static function ayar_url( array $e ) {
		$sayfa = '' !== $e['ayar'] ? $e['ayar'] : QRMS_Admin::get_module_page_slug( $e['modul'] );

		return admin_url( 'admin.php?page=' . rawurlencode( $sayfa ) );
	}

	/**
	 * Onay metni.
	 *
	 * @param array $e Kayıt.
	 * @return string
	 */
	public static function onay_metni( array $e ) {
		if ( '' !== $e['onay'] ) {
			return $e['onay'];
		}

		/* translators: %s: ayar adı */
		return sprintf( __( 'Müşteri tarafında “%s” kapanacak. Emin misiniz?', 'qrms' ), $e['etiket'] );
	}

	/* ------------------------------------------------------------------ *
	 * Önbellek
	 * ------------------------------------------------------------------ */

	/**
	 * GWS Cache (LiteSpeed Cache 7.9.1 türevi, ad alanı GWSCache) sayfa önbelleği temizleyici var mı?
	 *
	 * Kaynak: eklentinin Purge sınıfı — `purge_all_lscache()` genel statik yöntemdir ve
	 * yönetim çubuğundaki "Purge cached pages" ile aynı işi yapar (tüm önbellekli sayfalar).
	 * "Purge everything" (nesne önbelleği + opcode + CSS/JS) bilerek ÇAĞRILMAZ: bir ayar
	 * anahtarı için gereğinden geniş ve yavaştır.
	 *
	 * @return bool
	 */
	private static function gws_var_mi() {
		return class_exists( '\GWSCache\Purge' ) && is_callable( array( '\GWSCache\Purge', 'purge_all_lscache' ) );
	}

	/**
	 * Müşteri tarafını etkileyen değişiklikten sonra önbellekleri temizler.
	 *
	 * @return string[] Çağrılan temizleyiciler (yanıtta ve testlerde kanıt olarak döner).
	 */
	public static function onbellek_temizle() {
		$yapilan = array();

		if ( function_exists( 'qmo_tum_onbellek_temizle' ) ) {
			// Projenin ortak temizleyicisi (nesne önbelleği, WP Rocket, LiteSpeed, W3TC, Super Cache).
			qmo_tum_onbellek_temizle();
			$yapilan[] = 'qmo';
		}

		if ( self::gws_var_mi() ) {
			call_user_func( array( '\GWSCache\Purge', 'purge_all_lscache' ), 'Hızlı Ayarlar' );
			$yapilan[] = 'gws-cache';
		}

		return $yapilan;
	}

	/**
	 * Bilinen bir sayfa önbelleği temizleyicisi yok mu? (varsa panel not gösterir)
	 *
	 * @return bool
	 */
	private static function onbellek_notu_gerekli_mi() {
		return ! self::gws_var_mi()
			&& ! function_exists( 'rocket_clean_domain' )
			&& ! function_exists( 'litespeed_purge_all' )
			&& ! function_exists( 'w3tc_flush_all' )
			&& ! function_exists( 'wp_cache_clear_cache' );
	}

	/* ------------------------------------------------------------------ *
	 * AJAX
	 * ------------------------------------------------------------------ */

	/**
	 * Tek anahtar kaydı.
	 *
	 * Sıra: nonce → yetki → girdi (kayıt defteri + '0'/'1') → lisans → onay → yaz → doğrula.
	 *
	 * @return void
	 */
	public static function ajax_kaydet() {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- nonce aşağıda doğrulanır.
		$nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';

		if ( ! wp_verify_nonce( $nonce, self::NONCE ) ) {
			wp_send_json_error( array( 'mesaj' => __( 'Oturumunuz zaman aşımına uğradı. Sayfayı yenileyip tekrar deneyin.', 'qrms' ) ), 403 );
			return;
		}

		if ( ! current_user_can( QRMS_Admin::CAPABILITY ) ) {
			wp_send_json_error( array( 'mesaj' => __( 'Bu işlem için yetkiniz yok.', 'qrms' ) ), 403 );
			return;
		}

		$anahtar = isset( $_POST['anahtar'] ) ? sanitize_key( wp_unslash( $_POST['anahtar'] ) ) : '';
		$deger   = isset( $_POST['deger'] ) && is_string( $_POST['deger'] ) ? wp_unslash( $_POST['deger'] ) : '';
		$onay    = isset( $_POST['onay'] ) && '1' === $_POST['onay'];
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		$kayit = self::kayit();

		if ( '' === $anahtar || ! isset( $kayit[ $anahtar ] ) ) {
			wp_send_json_error( array( 'mesaj' => __( 'Bilinmeyen ayar.', 'qrms' ) ), 400 );
			return;
		}

		if ( ! in_array( $deger, array( '0', '1' ), true ) ) {
			wp_send_json_error( array( 'mesaj' => __( 'Geçersiz değer.', 'qrms' ) ), 400 );
			return;
		}

		$e    = $kayit[ $anahtar ];
		$acik = '1' === $deger;

		if ( ! in_array( $e['modul'], self::lisansli_moduller(), true ) || array_diff( (array) $e['gerekli'], self::lisansli_moduller() ) ) {
			wp_send_json_error( array( 'mesaj' => __( 'Bu ayar lisansınızda yok.', 'qrms' ) ), 403 );
			return;
		}

		$riskli_yone_gidiyor = 'riskli' === $e['risk'] && ( 'kapat' === $e['riskli_yon'] ? ! $acik : $acik );

		if ( $riskli_yone_gidiyor && ! $onay ) {
			wp_send_json_error( array( 'mesaj' => __( 'Bu değişiklik için onay gerekli.', 'qrms' ) ), 400 );
			return;
		}

		if ( ! self::hazir_mi( $e ) ) {
			wp_send_json_error( array( 'mesaj' => __( 'Bu ayar şu an kullanılamıyor: modül yüklenmedi.', 'qrms' ) ), 409 );
			return;
		}

		$simdi = (bool) call_user_func( $e['oku'] );

		$temizlenen = array();

		if ( $simdi !== $acik ) {
			$ok = call_user_func( $e['yaz'], $acik );

			// Yazma sonrası modülün kendi okuyucusundan doğrula: tutmadıysa hata dön.
			if ( false === $ok || (bool) call_user_func( $e['oku'] ) !== $acik ) {
				wp_send_json_error( array( 'mesaj' => __( 'Ayar kaydedilemedi. Değer eski haline döndürüldü.', 'qrms' ) ), 500 );
				return;
			}

			$temizlenen = $e['musteri'] ? self::onbellek_temizle() : array();

			/**
			 * Hızlı Ayarlar bir anahtarı değiştirdi.
			 *
			 * @param string $anahtar Kayıt anahtarı.
			 * @param bool   $acik    Yeni durum.
			 * @param array  $e       Kayıt.
			 */
			do_action( 'qrms_hizli_ayar_degisti', $anahtar, $acik, $e );
		}

		wp_send_json_success(
			array(
				'anahtar'    => $anahtar,
				'acik'       => $acik,
				'onbellek'   => $temizlenen,
				/* translators: 1: ayar adı, 2: Açık/Kapalı */
				'mesaj'   => sprintf( __( '%1$s: %2$s', 'qrms' ), $e['etiket'], $acik ? __( 'Açık', 'qrms' ) : __( 'Kapalı', 'qrms' ) ),
			)
		);
	}

	/* ------------------------------------------------------------------ *
	 * Varlıklar (yalnızca Genel Bakış)
	 * ------------------------------------------------------------------ */

	/**
	 * CSS/JS yalnızca Genel Bakış sayfasında yüklenir.
	 *
	 * @return void
	 */
	public static function enqueue() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$sayfa = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';

		if ( QRMS_Admin::MENU_SLUG !== $sayfa || ! current_user_can( QRMS_Admin::CAPABILITY ) ) {
			return;
		}

		wp_enqueue_style(
			'qrms-hizli-ayarlar',
			QRMS_PLUGIN_URL . 'assets/css/hizli-ayarlar.css',
			array( 'qrms-admin' ),
			QRMS_Helpers::asset_version( 'assets/css/hizli-ayarlar.css' )
		);

		wp_enqueue_script(
			'qrms-hizli-ayarlar',
			QRMS_PLUGIN_URL . 'assets/js/hizli-ayarlar.js',
			array(),
			QRMS_Helpers::asset_version( 'assets/js/hizli-ayarlar.js' ),
			true
		);

		wp_localize_script(
			'qrms-hizli-ayarlar',
			'qrmsHizli',
			array(
				'ajaxUrl'  => admin_url( 'admin-ajax.php' ),
				'action'   => self::AJAX_ACTION,
				'nonce'    => wp_create_nonce( self::NONCE ),
				'acik'     => __( 'Açık', 'qrms' ),
				'kapali'   => __( 'Kapalı', 'qrms' ),
				'hata'     => __( 'Kaydedilemedi. Ayar eski haline döndürüldü.', 'qrms' ),
				'ag'       => __( 'Sunucuya ulaşılamadı. Ayar eski haline döndürüldü.', 'qrms' ),
				'yok'      => __( 'Aramanızla eşleşen ayar yok.', 'qrms' ),
				'sonuc'    => __( '%d ayar bulundu.', 'qrms' ),
				'vazgec'   => __( 'Vazgeç', 'qrms' ),
				'onayla'   => __( 'Evet, değiştir', 'qrms' ),
				'acikSay'  => __( '%1$d açık / %2$d kapalı', 'qrms' ),
			)
		);
	}

	/* ------------------------------------------------------------------ *
	 * Görünüm
	 * ------------------------------------------------------------------ */

	/**
	 * Paneli basar.
	 *
	 * @return string HTML (boşsa gösterilecek anahtar yok).
	 */
	public static function render() {
		$kayit = self::kayit();

		if ( ! $kayit || ! current_user_can( QRMS_Admin::CAPABILITY ) ) {
			return '';
		}

		$durum  = self::durumlar();
		$cepler = array();

		foreach ( $kayit as $anahtar => $e ) {
			$cepler[ $e['grup'] ][ $anahtar ] = $e;
		}

		ob_start();
		?>
		<section class="qhz" id="qhz-panel" aria-labelledby="qhz-baslik">
			<div class="qhz-ust">
				<div class="qhz-ust-metin">
					<h2 class="qhz-baslik" id="qhz-baslik"><?php esc_html_e( 'Hızlı Ayarlar', 'qrms' ); ?></h2>
					<p class="qhz-giris"><?php esc_html_e( 'Modüllerin açma/kapama anahtarları tek yerde. Burada yaptığınız değişiklik, modülün kendi ayar sayfasına da aynen yansır.', 'qrms' ); ?></p>
				</div>
				<div class="qhz-ara">
					<label class="qhz-ara-etiket" for="qhz-ara"><?php esc_html_e( 'Hızlı ayar ara', 'qrms' ); ?></label>
					<input type="search" id="qhz-ara" class="qhz-ara-girdi" autocomplete="off" placeholder="<?php esc_attr_e( 'Örn: sepet, banner, sticky…', 'qrms' ); ?>">
				</div>
			</div>

			<?php if ( self::onbellek_notu_gerekli_mi() ) : ?>
				<p class="qhz-not"><?php esc_html_e( 'Müşteri tarafı değişikliği önbellek nedeniyle geç görünebilir.', 'qrms' ); ?></p>
			<?php endif; ?>

			<div class="qhz-bildirim" id="qhz-bildirim" role="status" aria-live="polite" aria-atomic="true"></div>

			<?php
			foreach ( QRMS_Admin::get_nav_groups() as $grup ) :
				$satirlar = isset( $cepler[ $grup['key'] ] ) ? $cepler[ $grup['key'] ] : array();

				if ( ! $satirlar ) {
					continue;
				}

				$toplam = 0;
				$acik   = 0;
				foreach ( $satirlar as $a => $e ) {
					if ( empty( $durum[ $a ]['kilitli'] ) ) {
						++$toplam;
						$acik += ! empty( $durum[ $a ]['acik'] ) ? 1 : 0;
					}
				}
				?>
				<details class="qhz-grup" style="--qhz-vurgu:<?php echo esc_attr( $grup['accent'] ); ?>" data-qhz-grup="<?php echo esc_attr( $grup['key'] ); ?>">
					<summary class="qhz-grup-ozet">
						<h3 class="qhz-grup-baslik"><?php echo esc_html( $grup['title'] ); ?></h3>
						<span class="qhz-grup-sayi" data-qhz-sayi><?php echo esc_html( sprintf( __( '%1$d açık / %2$d kapalı', 'qrms' ), $acik, $toplam - $acik ) ); ?></span>
					</summary>
					<ul class="qhz-liste">
						<?php foreach ( $satirlar as $anahtar => $e ) : ?>
							<?php self::render_satir( $anahtar, $e, $durum[ $anahtar ] ); ?>
						<?php endforeach; ?>
					</ul>
				</details>
			<?php endforeach; ?>

			<p class="qhz-bos" id="qhz-bos" hidden></p>

			<dialog class="qhz-onay" id="qhz-onay" aria-labelledby="qhz-onay-baslik" aria-describedby="qhz-onay-metin">
				<form method="dialog" class="qhz-onay-form">
					<h3 class="qhz-onay-baslik" id="qhz-onay-baslik"><?php esc_html_e( 'Onay gerekli', 'qrms' ); ?></h3>
					<p class="qhz-onay-metin" id="qhz-onay-metin"></p>
					<div class="qhz-onay-dugmeler">
						<button type="submit" value="vazgec" class="qhz-dugme"><?php esc_html_e( 'Vazgeç', 'qrms' ); ?></button>
						<button type="submit" value="onay" class="qhz-dugme qhz-dugme-tehlike"><?php esc_html_e( 'Evet, değiştir', 'qrms' ); ?></button>
					</div>
				</form>
			</dialog>
		</section>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Tek satır.
	 *
	 * @param string $anahtar Kayıt anahtarı.
	 * @param array  $e       Kayıt.
	 * @param array  $d       Durum.
	 * @return void
	 */
	private static function render_satir( $anahtar, array $e, array $d ) {
		$kilitli = ! empty( $d['kilitli'] );
		$acik    = ! empty( $d['acik'] ) && ! $kilitli;
		$modul   = QRMS_Helpers::get_module_name( $e['modul'] );

		if ( $kilitli ) {
			$durum_metni = 'yuklenmedi' === ( isset( $d['neden'] ) ? $d['neden'] : '' )
				? __( 'Şu an kullanılamıyor', 'qrms' )
				: __( 'Lisansınızda yok', 'qrms' );
		} else {
			$durum_metni = $acik ? __( 'Açık', 'qrms' ) : __( 'Kapalı', 'qrms' );
		}

		$ara   = function_exists( 'mb_strtolower' ) ? mb_strtolower( $e['etiket'] . ' ' . $e['aciklama'] . ' ' . $modul . ' ' . $e['kelime'], 'UTF-8' ) : strtolower( $e['etiket'] . ' ' . $e['aciklama'] . ' ' . $modul . ' ' . $e['kelime'] );
		$sinif = 'qhz-satir' . ( $kilitli ? ' is-kilitli' : ( $acik ? ' is-acik' : ' is-kapali' ) );
		?>
		<li class="<?php echo esc_attr( $sinif ); ?>" id="qhz-<?php echo esc_attr( $anahtar ); ?>" data-qhz-satir data-qhz-ara="<?php echo esc_attr( $ara ); ?>">
			<div class="qhz-metin">
				<span class="qhz-etiket" id="qhz-e-<?php echo esc_attr( $anahtar ); ?>"><?php echo esc_html( $e['etiket'] ); ?></span>
				<span class="qhz-aciklama"><?php echo esc_html( $e['aciklama'] ); ?></span>
				<span class="qhz-modul"><?php echo esc_html( $modul ); ?><?php echo 'riskli' === $e['risk'] ? ' · ' . esc_html__( 'Dikkat gerektirir', 'qrms' ) : ''; ?></span>
			</div>
			<div class="qhz-kontrol">
				<span class="qhz-durum" id="qhz-d-<?php echo esc_attr( $anahtar ); ?>" data-qhz-durum><?php echo esc_html( $durum_metni ); ?></span>
				<button type="button"
					class="qhz-sw<?php echo $acik ? ' on' : ''; ?>"
					role="switch"
					aria-checked="<?php echo $acik ? 'true' : 'false'; ?>"
					aria-labelledby="qhz-e-<?php echo esc_attr( $anahtar ); ?> qhz-d-<?php echo esc_attr( $anahtar ); ?>"
					data-qhz-sw
					data-anahtar="<?php echo esc_attr( $anahtar ); ?>"
					data-riskli="<?php echo 'riskli' === $e['risk'] ? esc_attr( $e['riskli_yon'] ) : ''; ?>"
					data-onay="<?php echo 'riskli' === $e['risk'] ? esc_attr( self::onay_metni( $e ) ) : ''; ?>"
					<?php echo $kilitli ? 'disabled aria-disabled="true"' : ''; ?>><span></span></button>
				<a class="qhz-link" href="<?php echo esc_url( self::ayar_url( $e ) ); ?>"><?php esc_html_e( 'Ayarlar', 'qrms' ); ?><span class="dashicons dashicons-arrow-right-alt" aria-hidden="true"></span></a>
			</div>
		</li>
		<?php
	}
}
