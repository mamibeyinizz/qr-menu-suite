<?php
/**
 * WordPress çekirdeğinin, testlerin ihtiyaç duyduğu fonksiyonlarının stub'ları.
 *
 * Gerçek bir WordPress kurulumu olmadan plugin mantığını (lisans dallarını,
 * modül yükleyiciyi, admin menüsünü) çalıştırabilmek için kullanılır.
 *
 * @package QR_Menu_Suite
 */

define( 'ABSPATH', __DIR__ . '/' );
define( 'DAY_IN_SECONDS', 86400 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'QRMS_VERSION', 'test' );
define( 'QRMS_PLUGIN_DIR', dirname( __DIR__ ) . '/' );
define( 'QRMS_PLUGIN_URL', 'https://example.test/wp-content/plugins/qr-menu-suite/' );

$GLOBALS['menu']    = array();
$GLOBALS['submenu'] = array();

$GLOBALS['qrms_test'] = array(
	'options'    => array(),
	'transients' => array(),
	'actions'    => array(),
	'cron'       => array(),
	'menus'      => array(),
	'submenus'   => array(),
	'removed'    => array(),
	'redirects'  => array(),
	'http'       => null, // wp_remote_post'un döndüreceği değer (veya callable).
	'http_calls' => array(),
	'can'        => true,
	'styles'     => array(),
	'shortcodes' => array(),
	'json'       => null,
);

/** Basit WP_Error taklidi. */
class WP_Error {
	/**
	 * Hata kodu.
	 *
	 * @var string
	 */
	public $code;

	/**
	 * Hata mesajı.
	 *
	 * @var string
	 */
	public $message;

	/**
	 * Kurucu.
	 *
	 * @param string $code    Kod.
	 * @param string $message Mesaj.
	 */
	public function __construct( $code = '', $message = '' ) {
		$this->code    = $code;
		$this->message = $message;
	}

	/**
	 * Hata kodu (çekirdekteki erişimcinin karşılığı).
	 *
	 * @return string
	 */
	public function get_error_code() {
		return $this->code;
	}

	/**
	 * Hata mesajı (çekirdekteki erişimcinin karşılığı).
	 *
	 * @return string
	 */
	public function get_error_message() {
		return $this->message;
	}
}

/** Basit WP_Post taklidi. */
class WP_Post {
	/**
	 * @var int
	 */
	public $ID = 0;

	/**
	 * @var string
	 */
	public $post_type = 'post';

	/**
	 * @var string
	 */
	public $post_title = '';

	/**
	 * @var string
	 */
	public $post_status = 'publish';

	/**
	 * @var string
	 */
	public $post_content = '';

	/**
	 * @var string
	 */
	public $post_excerpt = '';

	/**
	 * @var string
	 */
	public $post_mime_type = '';

	/**
	 * @var int
	 */
	public $post_parent = 0;

	/**
	 * @var int
	 */
	public $menu_order = 0;
}

/** Basit WP_User taklidi (login_redirect testleri). */
class WP_User {
	/**
	 * @var int
	 */
	public $ID = 0;

	/**
	 * @var string
	 */
	public $display_name = '';
}

/**
 * WP_Error mi?
 *
 * @param mixed $thing Değer.
 * @return bool
 */
function is_wp_error( $thing ) {
	return $thing instanceof WP_Error;
}

/**
 * Option okur.
 *
 * @param string $name    Option adı.
 * @param mixed  $default Varsayılan.
 * @return mixed
 */
function get_option( $name, $default = false ) {
	return array_key_exists( $name, $GLOBALS['qrms_test']['options'] )
		? $GLOBALS['qrms_test']['options'][ $name ]
		: $default;
}

/**
 * Option yazar.
 *
 * @param string    $name     Option adı.
 * @param mixed     $value    Değer.
 * @param bool|null $autoload Autoload (WP 6.4+; stub yok sayar).
 * @return bool
 */
function update_option( $name, $value, $autoload = null ) {
	$GLOBALS['qrms_test']['options'][ $name ] = $value;
	// Son yazımın autoload bayrağı (sır option'ları autoload=no yazılmalı).
	$GLOBALS['qrms_test']['autoload'][ $name ] = $autoload;

	return true;
}

/**
 * Option ekler (yalnızca yoksa; varsa false döner).
 *
 * @param string $name       Option adı.
 * @param mixed  $value      Değer.
 * @param string $deprecated Kullanılmıyor.
 * @param string $autoload   'yes' | 'no'.
 * @return bool
 */
function add_option( $name, $value = '', $deprecated = '', $autoload = 'yes' ) {
	if ( array_key_exists( $name, $GLOBALS['qrms_test']['options'] ) ) {
		return false;
	}
	$GLOBALS['qrms_test']['options'][ $name ] = $value;

	return true;
}

/**
 * Option siler.
 *
 * @param string $name Option adı.
 * @return bool
 */
function delete_option( $name ) {
	unset( $GLOBALS['qrms_test']['options'][ $name ] );

	return true;
}

/**
 * Transient yazar.
 *
 * @param string $name       Ad.
 * @param mixed  $value      Değer.
 * @param int    $expiration Süre.
 * @return bool
 */
function set_transient( $name, $value, $expiration = 0 ) {
	$GLOBALS['qrms_test']['transients'][ $name ] = $value;

	return true;
}

/**
 * Transient okur.
 *
 * @param string $name Ad.
 * @return mixed
 */
function get_transient( $name ) {
	return isset( $GLOBALS['qrms_test']['transients'][ $name ] )
		? $GLOBALS['qrms_test']['transients'][ $name ]
		: false;
}

/**
 * Transient siler.
 *
 * @param string $name Ad.
 * @return bool
 */
function delete_transient( $name ) {
	unset( $GLOBALS['qrms_test']['transients'][ $name ] );

	return true;
}

/**
 * Hook kaydını not eder.
 *
 * @param string   $hook     Hook adı.
 * @param callable $callback Callback.
 * @param int      $priority Öncelik.
 * @param int      $args     Argüman sayısı.
 * @return bool
 */
function add_action( $hook, $callback, $priority = 10, $args = 1 ) {
	$GLOBALS['qrms_test']['actions'][ $hook ][]    = $callback;
	$GLOBALS['qrms_test']['priorities'][ $hook ][] = $priority;

	return true;
}

/**
 * Kanca kaldırır (testte no-op yeter).
 *
 * @param string   $hook     Hook.
 * @param callable $callback Callback.
 * @param int      $priority Öncelik.
 * @return bool
 */
function remove_action( $hook, $callback, $priority = 10 ) {
	unset( $hook, $callback, $priority );

	return true;
}

/**
 * Filtre kaydı (test için action ile aynı).
 *
 * @param string   $hook     Hook adı.
 * @param callable $callback Callback.
 * @param int      $priority Öncelik.
 * @param int      $args     Argüman sayısı.
 * @return bool
 */
function add_filter( $hook, $callback, $priority = 10, $args = 1 ) {
	return add_action( $hook, $callback, $priority, $args );
}

/**
 * Şu an "çalışıyor" sayılan filtre adı. Gerçek WordPress'te apply_filters()
 * bunu otomatik izler; bu stub'da testler register_setting() sanitize
 * callback'i gibi current_filter()'a bakan kodu doğrudan çağırmadan önce
 * $GLOBALS['qrms_test']['current_filter'] değerini elle ayarlar.
 *
 * @return string
 */
function current_filter() {
	return $GLOBALS['qrms_test']['current_filter'] ?? '';
}

/**
 * Zamanlanmış cron var mı?
 *
 * @param string $hook Hook adı.
 * @return int|false
 */
function wp_next_scheduled( $hook ) {
	return isset( $GLOBALS['qrms_test']['cron'][ $hook ] )
		? $GLOBALS['qrms_test']['cron'][ $hook ]
		: false;
}

/**
 * Cron zamanlar.
 *
 * @param int    $timestamp Zaman.
 * @param string $recurrence Tekrar.
 * @param string $hook      Hook adı.
 * @return bool
 */
function wp_schedule_event( $timestamp, $recurrence, $hook ) {
	$GLOBALS['qrms_test']['cron'][ $hook ] = $timestamp;

	return true;
}

/**
 * Cron temizler.
 *
 * @param string $hook Hook adı.
 * @return int
 */
function wp_clear_scheduled_hook( $hook ) {
	unset( $GLOBALS['qrms_test']['cron'][ $hook ] );

	return 1;
}

/**
 * Tek seferlik cron zamanlar.
 *
 * @param int    $timestamp Zaman.
 * @param string $hook      Hook adı.
 * @param array  $args      Argümanlar.
 * @return bool
 */
function wp_schedule_single_event( $timestamp, $hook, $args = array() ) {
	$GLOBALS['qrms_test']['cron_args'][ $hook ][] = $args;
	$GLOBALS['qrms_test']['cron'][ $hook ]        = $timestamp;

	return true;
}

/**
 * Çalışan action kancası.
 *
 * @param string $hook Hook adı.
 * @return bool
 */
function doing_action( $hook = '' ) {
	$current = isset( $GLOBALS['qrms_test']['doing_action'] ) ? $GLOBALS['qrms_test']['doing_action'] : '';

	if ( '' === $hook ) {
		return '' !== $current;
	}

	return $hook === $current;
}

/**
 * HTTP POST taklidi.
 *
 * @param string $url  Adres.
 * @param array  $args Argümanlar.
 * @return array|WP_Error
 */
function wp_remote_post( $url, $args = array() ) {
	$GLOBALS['qrms_test']['http_calls'][] = array(
		'url'  => $url,
		'args' => $args,
	);

	$response = $GLOBALS['qrms_test']['http'];

	if ( is_callable( $response ) ) {
		return call_user_func( $response, $url, $args );
	}

	return $response;
}

/**
 * wp_remote_post'un SSRF korumalı gerçek varyantının taklidi. Testte davranış
 * aynıdır; gerçek WordPress'te bu varyant özel/yerel IP aralıklarına isteği
 * reddeder.
 *
 * @param string $url  Adres.
 * @param array  $args Argümanlar.
 * @return array|WP_Error
 */
function wp_safe_remote_post( $url, $args = array() ) {
	return wp_remote_post( $url, $args );
}

/**
 * HTTP GET taklidi.
 *
 * @param string $url  Adres.
 * @param array  $args Argümanlar.
 * @return array|WP_Error
 */
function wp_remote_get( $url, $args = array() ) {
	return wp_remote_post( $url, $args );
}

/**
 * HTTP isteği (PATCH vb.) taklidi.
 *
 * @param string $url  Adres.
 * @param array  $args Argümanlar.
 * @return array|WP_Error
 */
function wp_remote_request( $url, $args = array() ) {
	return wp_remote_post( $url, $args );
}

/**
 * HTTP cevap kodu.
 *
 * @param array|WP_Error $response Cevap.
 * @return int
 */
function wp_remote_retrieve_response_code( $response ) {
	if ( is_wp_error( $response ) ) {
		return 0;
	}

	return isset( $response['response']['code'] ) ? (int) $response['response']['code'] : 0;
}

/**
 * Cevap gövdesini döndürür.
 *
 * @param array|WP_Error $response Cevap.
 * @return string
 */
function wp_remote_retrieve_body( $response ) {
	return isset( $response['body'] ) ? (string) $response['body'] : '';
}

/**
 * JSON kodlar.
 *
 * @param mixed $data Veri.
 * @return string
 */
/**
 * Varsayılanların üstüne verilen değerleri yazar (WordPress ile aynı davranış).
 *
 * @param array|object|string $args     Gelen değerler.
 * @param array               $defaults Varsayılanlar.
 * @return array
 */
function wp_parse_args( $args, $defaults = array() ) {
	if ( is_object( $args ) ) {
		$args = get_object_vars( $args );
	} elseif ( ! is_array( $args ) ) {
		parse_str( (string) $args, $args );
	}

	return array_merge( $defaults, $args );
}

function wp_json_encode( $data ) {
	return wp_json_encode_impl( $data );
}

/**
 * json_encode sarmalayıcısı.
 *
 * @param mixed $data Veri.
 * @return string
 */
function wp_json_encode_impl( $data ) {
	return json_encode( $data ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode
}

/**
 * URL parçalar.
 *
 * @param string $url       URL.
 * @param int    $component Bileşen.
 * @return mixed
 */
function wp_parse_url( $url, $component = -1 ) {
	return parse_url( $url, $component ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url
}

/**
 * Site adresi.
 *
 * @param string $path Yol.
 * @return string
 */
function home_url( $path = '' ) {
	return 'https://restoran.test' . $path;
}

/**
 * Admin adresi.
 *
 * @param string $path Yol.
 * @return string
 */
function admin_url( $path = '' ) {
	return 'https://restoran.test/wp-admin/' . ltrim( $path, '/' );
}

/**
 * Adrese query arg ekler. WordPress'teki gibi iki çağrı biçimini de destekler:
 * dizi biçimi add_query_arg( array $args, $url ) ve tekli anahtar/değer biçimi
 * add_query_arg( $key, $value, $url ).
 *
 * @param array|string $args_or_key Dizi biçiminde argümanlar, ya da tekli
 *                                  biçimde anahtar adı.
 * @param mixed        $value_or_url Tekli biçimde değer; dizi biçiminde adres.
 * @param string       $url Tekli biçimde adres.
 * @return string
 */
function add_query_arg( $args_or_key, $value_or_url = '', $url = '' ) {
	if ( is_array( $args_or_key ) ) {
		$args = $args_or_key;
		$url  = $value_or_url;
	} else {
		$args = array( $args_or_key => $value_or_url );
	}

	$parcalar = explode( '?', (string) $url, 2 );
	$mevcut   = array();

	if ( isset( $parcalar[1] ) && '' !== $parcalar[1] ) {
		parse_str( $parcalar[1], $mevcut );
	}

	$birlesik = array_merge( $mevcut, $args );

	// WordPress ile aynı davranış: değeri false olan anahtar adresten DÜŞER.
	foreach ( $birlesik as $anahtar => $deger ) {
		if ( false === $deger ) {
			unset( $birlesik[ $anahtar ] );
		}
	}

	return empty( $birlesik ) ? $parcalar[0] : $parcalar[0] . '?' . http_build_query( $birlesik );
}

/**
 * Sayıyı yerelleştirir (testte düz biçimlendirme yeter).
 *
 * @param float $sayi    Sayı.
 * @param int   $ondalik Ondalık basamak.
 * @return string
 */
function number_format_i18n( $sayi, $ondalik = 0 ) {
	return number_format( (float) $sayi, (int) $ondalik );
}

/**
 * Yerelleştirilmiş tarih biçimi (testte düz gmdate yeter).
 *
 * @param string   $format Biçim.
 * @param int|null $ts     Zaman damgası.
 * @return string
 */
function date_i18n( $format, $ts = null ) {
	return gmdate( $format, null === $ts ? time() : (int) $ts );
}

/**
 * Tarih biçimlendirir.
 *
 * @param string $format    Format.
 * @param int    $timestamp Zaman damgası.
 * @return string
 */
function wp_date( $format, $timestamp = null ) {
	return gmdate( $format, null === $timestamp ? time() : (int) $timestamp );
}

/**
 * Anahtar temizler.
 *
 * @param string $key Değer.
 * @return string
 */
function sanitize_key( $key ) {
	return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $key ) );
}

/**
 * HTML class özniteliği için güvenli sınıf adı.
 *
 * @param string $class    Sınıf.
 * @param string $fallback Yedek.
 * @return string
 */
function sanitize_html_class( $class, $fallback = '' ) {
	$class = preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $class );
	return '' !== $class ? $class : $fallback;
}

/**
 * Dizideki her öğeden bir alan çeker (WP çekirdeğinin sade taklidi).
 *
 * @param array<int|string,array<string,mixed>|object> $input_list Liste.
 * @param string                                       $field      Alan adı.
 * @param string|null                                  $index_key  İsteğe bağlı indeks alanı.
 * @return array<int|string,mixed>
 */
function wp_list_pluck( $input_list, $field, $index_key = null ) {
	$output = array();

	foreach ( (array) $input_list as $item ) {
		if ( is_object( $item ) ) {
			$item = get_object_vars( $item );
		}

		if ( ! is_array( $item ) || ! array_key_exists( $field, $item ) ) {
			continue;
		}

		if ( null === $index_key ) {
			$output[] = $item[ $field ];
			continue;
		}

		$key = is_array( $item ) && array_key_exists( $index_key, $item )
			? $item[ $index_key ]
			: null;

		if ( null === $key || '' === $key ) {
			$output[] = $item[ $field ];
		} else {
			$output[ $key ] = $item[ $field ];
		}
	}

	return $output;
}

/**
 * Başlıktan slug üretir.
 *
 * Çekirdeğin sanitize_title()'ının test için yeterli sadeleştirmesi: Türkçe
 * harfler ASCII karşılığına indirgenir, harf/rakam dışındaki her şey tireye
 * dönüşür, baştaki ve sondaki tireler kırpılır.
 *
 * @param string $baslik Ham metin.
 * @return string
 */
function sanitize_title( $baslik ) {
	$harita = array(
		'ı' => 'i', 'İ' => 'i', 'ğ' => 'g', 'Ğ' => 'g', 'ü' => 'u', 'Ü' => 'u',
		'ş' => 's', 'Ş' => 's', 'ö' => 'o', 'Ö' => 'o', 'ç' => 'c', 'Ç' => 'c',
	);

	$slug = strtr( (string) $baslik, $harita );
	$slug = strtolower( $slug );
	$slug = preg_replace( '/[^a-z0-9]+/', '-', $slug );

	return trim( (string) $slug, '-' );
}

/**
 * Metin temizler.
 *
 * @param string $value Değer.
 * @return string
 */
function sanitize_text_field( $value ) {
	return trim( strip_tags( (string) $value ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags
}

function wp_specialchars_decode( $value, $quote_style = ENT_NOQUOTES ) {
	return htmlspecialchars_decode( (string) $value, $quote_style );
}

/**
 * Tüm HTML etiketlerini temizler (basitleştirilmiş yaklaşım).
 *
 * @param string $value Değer.
 * @return string
 */
function wp_strip_all_tags( $value ) {
	return trim( strip_tags( (string) $value ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags
}

/**
 * Slash temizler.
 *
 * @param mixed $value Değer.
 * @return mixed
 */
function wp_unslash( $value ) {
	return is_string( $value ) ? stripslashes( $value ) : $value;
}

/**
 * Slash ekler (testte kimlik dönüşü yeter).
 *
 * @param mixed $value Değer.
 * @return mixed
 */
function wp_slash( $value ) {
	return $value;
}

/**
 * Serileştirilmiş değeri çözer; değilse aynen döner (WP çekirdeğiyle aynı sözleşme).
 *
 * @param mixed $ham Ham değer.
 * @return mixed
 */
function maybe_unserialize( $ham ) {
	if ( ! is_string( $ham ) ) {
		return $ham;
	}

	if ( 'N;' === $ham ) {
		return null;
	}

	// @ ile bastırma WP çekirdeğindekiyle aynı: serileştirilmemiş rastgele
	// bir metin unserialize()'a verilirse PHP uyarı basar, WP bunu yutar.
	$cozuldu = @unserialize( $ham ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize

	return false !== $cozuldu ? $cozuldu : $ham;
}

/**
 * URL temizler.
 *
 * @param string $url URL.
 * @return string
 */
function esc_url_raw( $url ) {
	return filter_var( (string) $url, FILTER_SANITIZE_URL );
}

/**
 * URL'i çıktı için temizler.
 *
 * @param string $url URL.
 * @return string
 */
function esc_url( $url ) {
	return htmlspecialchars( (string) $url, ENT_QUOTES );
}

/**
 * Sondaki eğik çizgiyi atar.
 *
 * @param string $value Değer.
 * @return string
 */
function untrailingslashit( $value ) {
	return rtrim( (string) $value, '/\\' );
}

/**
 * HTML kaçışı.
 *
 * @param string $text Metin.
 * @return string
 */
function esc_html( $text ) {
	return htmlspecialchars( (string) $text, ENT_QUOTES );
}

/**
 * Attribute kaçışı.
 *
 * @param string $text Metin.
 * @return string
 */
function esc_attr( $text ) {
	return htmlspecialchars( (string) $text, ENT_QUOTES );
}

/**
 * JS dizesi kaçış stub'ı.
 *
 * @param string $text Metin.
 * @return string
 */
function esc_js( $text ) {
	return addslashes( (string) $text );
}

/**
 * Çeviri stub'ı.
 *
 * @param string $text   Metin.
 * @param string $domain Text domain.
 * @return string
 */
function __( $text, $domain = 'default' ) {
	if ( ! empty( $GLOBALS['qrms_test']['track_translate'] ) ) {
		$GLOBALS['qrms_test']['translate_calls'][] = array(
			'text'   => $text,
			'domain' => $domain,
			'hook'   => $GLOBALS['qrms_test']['current_filter'] ?? '',
		);
	}

	return $text;
}

/**
 * Çeviri + kaçış.
 *
 * @param string $text   Metin.
 * @param string $domain Text domain.
 * @return string
 */
function esc_html__( $text, $domain = 'default' ) {
	return esc_html( $text );
}

/**
 * Çeviri + kaçış + yazdırma.
 *
 * @param string $text   Metin.
 * @param string $domain Text domain.
 * @return void
 */
function esc_html_e( $text, $domain = 'default' ) {
	echo esc_html( $text );
}

/**
 * Oturum açmış kullanıcı var mı?
 *
 * @return bool
 */
function is_user_logged_in() {
	return ! empty( $GLOBALS['qrms_test']['logged_in'] );
}

/**
 * Yetki kontrolü.
 *
 * @param string $capability Yetki.
 * @return bool
 */
function current_user_can( $capability, ...$args ) {
	if ( 'edit_post' === $capability && isset( $args[0] ) ) {
		$post_id = (int) $args[0];

		if ( isset( $GLOBALS['qrms_test']['can_edit_post'][ $post_id ] ) ) {
			return (bool) $GLOBALS['qrms_test']['can_edit_post'][ $post_id ];
		}
	}

	// Belirli bir capability için ayrı bir değer tanımlanmışsa (bkz.
	// qrms_test['can_map']) o kullanılır; tanımlanmamışsa genel 'can'
	// bayrağına düşülür. Testlerin çoğunluğu tek bir genel bayrakla
	// çalışmaya devam eder; bu ek yalnızca "edit_posts var ama özel bir
	// capability yok" gibi ayrık senaryoları test etmek için eklendi.
	if ( isset( $GLOBALS['qrms_test']['can_map'][ $capability ] ) ) {
		return (bool) $GLOBALS['qrms_test']['can_map'][ $capability ];
	}

	return (bool) $GLOBALS['qrms_test']['can'];
}

/**
 * Belirli bir kullanıcı için yetki (login_redirect testleri).
 *
 * @param object $user        Kullanıcı (WP_User taklidi).
 * @param string $capability  Yetki.
 * @return bool
 */
function user_can( $user, $capability, ...$args ) {
	if ( ! is_object( $user ) ) {
		return false;
	}

	$user_id = isset( $user->ID ) ? (int) $user->ID : 0;

	if ( isset( $GLOBALS['qrms_test']['user_can'][ $user_id ][ $capability ] ) ) {
		return (bool) $GLOBALS['qrms_test']['user_can'][ $user_id ][ $capability ];
	}

	if ( get_current_user_id() === $user_id ) {
		return current_user_can( $capability, ...$args );
	}

	return false;
}

/**
 * Geçerli kullanıcının ID'si. Testte $GLOBALS['qrms_test']['current_user_id']
 * ile ayarlanabilir; varsayılan 1.
 *
 * @return int
 */
function get_current_user_id() {
	return isset( $GLOBALS['qrms_test']['current_user_id'] ) ? (int) $GLOBALS['qrms_test']['current_user_id'] : 1;
}

/**
 * Geçerli kullanıcı nesnesi taklidi (yalnızca testlerin ihtiyaç duyduğu
 * ID ve display_name alanlarını taşır).
 *
 * @return object
 */
function wp_get_current_user() {
	$kullanici               = new stdClass();
	$kullanici->ID           = get_current_user_id();
	$kullanici->display_name = isset( $GLOBALS['qrms_test']['current_user_display_name'] )
		? $GLOBALS['qrms_test']['current_user_display_name']
		: 'Test Kullanıcı';

	return $kullanici;
}

/**
 * Ölümcül hata.
 *
 * @param string $message Mesaj.
 * @return void
 */
function wp_die( $message = '' ) {
	throw new RuntimeException( 'wp_die: ' . $message );
}

/**
 * Ajax isteği mi?
 *
 * @return bool
 */
function wp_doing_ajax() {
	return ! empty( $GLOBALS['qrms_test']['doing_ajax'] );
}

/**
 * Cron isteği mi?
 *
 * @return bool
 */
function wp_doing_cron() {
	return ! empty( $GLOBALS['qrms_test']['doing_cron'] );
}

/**
 * HTTP durum başlığı.
 *
 * @param int $code Durum kodu.
 * @return void
 */
function status_header( $code ) {
	$GLOBALS['qrms_test']['status_header'] = (int) $code;
}

/**
 * Önbellek önleyici başlıklar.
 *
 * @return void
 */
function nocache_headers() {
	$GLOBALS['qrms_test']['nocache_headers'] = true;
}

/**
 * Sağdan sola dil mi?
 *
 * @return bool
 */
function is_rtl() {
	return ! empty( $GLOBALS['qrms_test']['is_rtl'] );
}

/**
 * Nonce alanı.
 *
 * @param string $action Action.
 * @param string $name   Alan adı.
 * @return void
 */
function wp_nonce_field( $action = '', $name = '_wpnonce' ) {
	echo '<input type="hidden" name="' . esc_attr( $name ) . '" value="test-nonce" />';
}

/**
 * Nonce doğrulaması (testte her zaman geçerli).
 *
 * @param string $action Action.
 * @param string $name   Alan adı.
 * @return bool
 */
function check_admin_referer( $action = -1, $name = '_wpnonce' ) {
	return true;
}

/**
 * Yönetim sayfasının başlığı. WordPress admin-header.php bunu $title
 * globaline yazar; alt sayfa breadcrumb'ı aynı kaynaktan okur.
 *
 * @return string
 */
function get_admin_page_title() {
	return isset( $GLOBALS['title'] ) ? (string) $GLOBALS['title'] : '';
}

/**
 * Ayar kaydı (testte hangi grubun hangi option'ı kaydettiği saklanır).
 *
 * @param string $group   Ayar grubu.
 * @param string $option  Option adı.
 * @param array  $args    Ek argümanlar (sanitize_callback vb.).
 * @return void
 */
function register_setting( $group, $option, $args = array() ) {
	$GLOBALS['qrms_test']['settings'][ $group ][ $option ] = $args;
}

/**
 * Ayar formunun gizli alanları.
 *
 * Çekirdekte bu çağrı, options.php'ye hangi ayar GRUBUNUN gönderileceğini
 * belirler. Testte grup adı hem çıktıya basılır hem de kaydedilir; böylece
 * "form şu grubu gönderiyor ama o grup register_setting ile hiç kaydedilmemiş"
 * hatası yakalanabilir.
 *
 * @param string $group Ayar grubu.
 * @return void
 */
function settings_fields( $group ) {
	$GLOBALS['qrms_test']['settings_fields'][] = $group;

	echo '<input type="hidden" name="option_page" value="' . esc_attr( $group ) . '" />';
}

/**
 * Ayar hatası/bildirim kutuları (testte çıktı üretmez).
 *
 * @return void
 */
function settings_errors() {}

/**
 * Gönder butonu.
 *
 * @param string $text Buton metni.
 * @return void
 */
function submit_button( $text = 'Kaydet' ) {
	echo '<button type="submit" class="button button-primary">' . esc_html( $text ) . '</button>';
}

/**
 * Yönlendirme (testte sadece kaydedilir).
 *
 * @param string $location Adres.
 * @return bool
 */
function wp_safe_redirect( $location ) {
	$GLOBALS['qrms_test']['redirects'][] = $location;

	throw new QRMS_Test_Redirect( $location );
}

/**
 * Yönlendirme (testte sadece kaydedilir).
 *
 * wp_safe_redirect() ile aynı davranışı taklit eder: üretim kodundaki
 * `wp_redirect(...); exit;` çiftinde `exit`'e hiç ulaşılmadan burada
 * fırlatılan istisnayla akış kesilir — admin-post işleyicileri (ör.
 * handle_ingredient_csv_import_confirm) gerçek gövdeleriyle test edilebilir.
 *
 * @param string $location Adres.
 * @param int    $status   HTTP durumu (testte dikkate alınmaz).
 * @return bool
 */
function wp_redirect( $location, $status = 302 ) {
	$GLOBALS['qrms_test']['redirects'][] = $location;

	throw new QRMS_Test_Redirect( $location );
}

/** Yönlendirmeyi test edilebilir kılmak için istisna. */
class QRMS_Test_Redirect extends RuntimeException {}

/**
 * Üst menü kaydı.
 *
 * @param string   $page_title Sayfa başlığı.
 * @param string   $menu_title Menü başlığı.
 * @param string   $capability Yetki.
 * @param string   $menu_slug  Slug.
 * @param callable $callback   Callback.
 * @param string   $icon       İkon.
 * @param int      $position   Konum.
 * @return string
 */
function add_menu_page( $page_title, $menu_title, $capability, $menu_slug, $callback = '', $icon = '', $position = null ) {
	$GLOBALS['qrms_test']['menus'][] = array(
		'slug'     => $menu_slug,
		'title'    => $menu_title,
		'position' => $position,
	);

	// WordPress menü satırlarını konumu anahtar yaparak $menu dizisinde tutar.
	if ( null === $position ) {
		$GLOBALS['menu'][] = array( $menu_title, $capability, $menu_slug );
	} else {
		$GLOBALS['menu'][ (string) $position ] = array( $menu_title, $capability, $menu_slug );
	}

	return 'toplevel_page_' . $menu_slug;
}

/**
 * Filtre uygulaması (testte varsayılan değer aynen döner).
 *
 * @param string $hook  Filtre adı.
 * @param mixed  $value Değer.
 * @return mixed
 */
function apply_filters( $hook, $value, ...$args ) {
	if ( empty( $GLOBALS['qrms_test']['actions'][ $hook ] ) ) {
		return $value;
	}

	foreach ( $GLOBALS['qrms_test']['actions'][ $hook ] as $callback ) {
		$value = call_user_func( $callback, $value, ...$args );
	}

	return $value;
}

/**
 * Eylem tetikleme — kayıtlı callback'leri çağırır ve tetiklemeyi not eder.
 *
 * @param string $hook Eylem adı.
 * @param mixed  ...$args Argümanlar.
 * @return void
 */
function do_action( $hook, ...$args ) {
	$GLOBALS['qrms_test']['fired_actions'][] = $hook;

	if ( empty( $GLOBALS['qrms_test']['actions'][ $hook ] ) ) {
		return;
	}

	foreach ( $GLOBALS['qrms_test']['actions'][ $hook ] as $callback ) {
		call_user_func_array( $callback, $args );
	}
}

/**
 * Nesne önbelleğini tümüyle boşaltır (testte yalnızca not edilir).
 *
 * @return bool
 */
function wp_cache_flush() {
	$GLOBALS['qrms_test']['cache_flush'][] = '*';

	return true;
}

/**
 * Nesne önbelleğinden tek bir anahtarı siler (testte yalnızca not edilir).
 *
 * @param int|string $key   Anahtar.
 * @param string     $group Grup.
 * @return bool
 */
function wp_cache_delete( $key, $group = '' ) {
	$GLOBALS['qrms_test']['cache_delete'][] = array( $key, $group );

	return true;
}

/**
 * Nesne önbelleği arka ucunun yeteneği.
 *
 * Varsayılan WordPress kurulumu (kalıcı obje önbelleği yok) grup bazlı
 * temizliği desteklemez; test de bu varsayılanı taklit eder.
 *
 * @param string $feature Yetenek adı.
 * @return bool
 */
function wp_cache_supports( $feature ) {
	return ! empty( $GLOBALS['qrms_test']['cache_supports'][ $feature ] );
}

/**
 * Tek bir önbellek grubunu boşaltır (testte yalnızca not edilir).
 *
 * @param string $group Grup adı.
 * @return bool
 */
function wp_cache_flush_group( $group ) {
	$GLOBALS['qrms_test']['cache_flush'][] = (string) $group;

	return true;
}

/**
 * Nonce üretimi (testte eylem adına bağlı, öngörülebilir bir değer).
 *
 * @param string $action Eylem adı.
 * @return string
 */
function wp_create_nonce( $action = -1 ) {
	return 'test-nonce-' . $action;
}

/**
 * REST API kök adresi.
 *
 * @param string $path   Yol.
 * @param string $scheme Şema.
 * @return string
 */
function rest_url( $path = '', $scheme = 'rest' ) {
	$path = ltrim( (string) $path, '/' );
	return 'https://example.test/wp-json/' . $path;
}

/**
 * Rastgele parola/anahtar üretimi.
 *
 * @param int  $length         Uzunluk.
 * @param bool $special_chars  Özel karakter.
 * @param bool $extra_special  Ek özel karakter.
 * @return string
 */
function wp_generate_password( $length = 12, $special_chars = true, $extra_special = false ) {
	$havuz = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';
	$out   = '';

	for ( $i = 0; $i < $length; $i++ ) {
		$out .= $havuz[ random_int( 0, strlen( $havuz ) - 1 ) ];
	}

	return $out;
}

/**
 * UUID v4 (test stub).
 *
 * @return string
 */
function wp_generate_uuid4() {
	$hex = bin2hex( random_bytes( 16 ) );
	return sprintf(
		'%s-%s-%s-%s-%s',
		substr( $hex, 0, 8 ),
		substr( $hex, 8, 4 ),
		'4' . substr( $hex, 13, 3 ),
		dechex( ( hexdec( substr( $hex, 16, 2 ) ) & 0x3f ) | 0x80 ) . substr( $hex, 18, 2 ),
		substr( $hex, 20, 12 )
	);
}

/**
 * Tuzlanmış hash.
 *
 * @param string $data   Veri.
 * @param string $scheme Şema.
 * @return string
 */
function wp_hash( $data, $scheme = 'auth' ) {
	return hash_hmac( 'md5', (string) $data, 'test-salt-' . $scheme );
}

/**
 * E-posta temizleme.
 *
 * @param string $email E-posta.
 * @return string
 */
function sanitize_email( $email ) {
	return trim( (string) $email );
}

/**
 * E-posta geçerli mi?
 *
 * @param string $email E-posta.
 * @return string|false
 */
function is_email( $email ) {
	return filter_var( (string) $email, FILTER_VALIDATE_EMAIL ) ? $email : false;
}

/**
 * Nonce doğrulaması.
 *
 * Gerçek doğrulamada olduğu gibi, nonce YALNIZCA üretildiği eylem için
 * geçerlidir; başka bir eylemin nonce'u ya da uydurma bir değer reddedilir.
 *
 * @param string $nonce  Gelen değer.
 * @param string $action Eylem adı.
 * @return int|false
 */
function wp_verify_nonce( $nonce, $action = -1 ) {
	return ( is_string( $nonce ) && $nonce === wp_create_nonce( $action ) ) ? 1 : false;
}

/**
 * Alt menü kaydı.
 *
 * @param string   $parent_slug Üst slug.
 * @param string   $page_title  Sayfa başlığı.
 * @param string   $menu_title  Menü başlığı.
 * @param string   $capability  Yetki.
 * @param string   $menu_slug   Slug.
 * @param callable $callback    Callback.
 * @return string
 */
function add_submenu_page( $parent_slug, $page_title, $menu_title, $capability, $menu_slug, $callback = '' ) {
	$GLOBALS['qrms_test']['submenus'][] = array(
		'parent'   => $parent_slug,
		'slug'     => $menu_slug,
		'title'    => $menu_title,
		'callback' => $callback,
	);

	// WordPress satırı $submenu dizisinde de tutar; gizleme mantığı (beyaz
	// liste + remove_submenu_page) doğrudan bu diziyle çalışır.
	$GLOBALS['submenu'][ $parent_slug ][] = array( $menu_title, $capability, $menu_slug, $page_title );

	return $parent_slug . '_page_' . $menu_slug;
}

/**
 * Alt menü kaldırır (menüden gizler).
 *
 * @param string $parent_slug Üst slug.
 * @param string $menu_slug   Slug.
 * @return bool
 */
function remove_submenu_page( $parent_slug, $menu_slug ) {
	$GLOBALS['qrms_test']['removed'][] = $menu_slug;

	foreach ( $GLOBALS['qrms_test']['submenus'] as $index => $item ) {
		if ( $item['parent'] === $parent_slug && $item['slug'] === $menu_slug ) {
			unset( $GLOBALS['qrms_test']['submenus'][ $index ] );
		}
	}

	$GLOBALS['qrms_test']['submenus'] = array_values( $GLOBALS['qrms_test']['submenus'] );

	// Çekirdek yalnızca $submenu satırını düşürür (anahtarlar seyrek kalır);
	// sayfa kaydı $_registered_pages'te durmaya devam eder.
	if ( isset( $GLOBALS['submenu'][ $parent_slug ] ) ) {
		foreach ( $GLOBALS['submenu'][ $parent_slug ] as $index => $row ) {
			if ( isset( $row[2] ) && $menu_slug === $row[2] ) {
				unset( $GLOBALS['submenu'][ $parent_slug ][ $index ] );
			}
		}
	}

	return true;
}

/**
 * İzin verilen etiketlerle HTML süzme (testte metin aynen döner).
 *
 * @param string $string             HTML.
 * @param array  $allowed_html       İzinli etiketler.
 * @param array  $allowed_protocols  İzinli protokoller.
 * @return string
 */
function wp_kses( $string, $allowed_html, $allowed_protocols = array() ) {
	return $string;
}

/**
 * Yayın için güvenli HTML (testte metin aynen döner).
 *
 * @param string $html HTML.
 * @return string
 */
function wp_kses_post( $html ) {
	return $html;
}

/**
 * Stil kaydı (no-op).
 *
 * @param string $handle Handle.
 * @param string $src    Kaynak.
 * @param array  $deps   Bağımlılıklar.
 * @param string $ver    Sürüm.
 * @return void
 */
function wp_enqueue_style( $handle, $src = '', $deps = array(), $ver = false ) {
	if ( ! isset( $GLOBALS['qrms_test']['styles'] ) ) {
		$GLOBALS['qrms_test']['styles'] = array();
	}

	$GLOBALS['qrms_test']['styles'][] = array(
		'handle' => $handle,
		'src'    => $src,
		'ver'    => $ver,
	);
}

/**
 * Script kaydı (no-op).
 *
 * @param string $handle    Handle.
 * @param string $src       Kaynak.
 * @param array  $deps      Bağımlılıklar.
 * @param string $ver       Sürüm.
 * @param bool   $in_footer Footer'da mı?
 * @return void
 */
function wp_enqueue_script( $handle, $src = '', $deps = array(), $ver = false, $in_footer = false ) {
	if ( ! isset( $GLOBALS['qrms_test']['scripts'] ) ) {
		$GLOBALS['qrms_test']['scripts'] = array();
	}

	$GLOBALS['qrms_test']['scripts'][] = array(
		'handle' => $handle,
		'src'    => $src,
		'ver'    => $ver,
	);
}

/**
 * Stil handle kaydı (no-op).
 *
 * @return void
 */
function wp_register_style( $handle, $src = '', $deps = array(), $ver = false ) {
	if ( ! isset( $GLOBALS['qrms_test']['registered_styles'] ) ) {
		$GLOBALS['qrms_test']['registered_styles'] = array();
	}
	$GLOBALS['qrms_test']['registered_styles'][ $handle ] = true;
}

/**
 * Script handle kaydı (no-op).
 *
 * @return void
 */
function wp_register_script( $handle, $src = '', $deps = array(), $ver = false, $in_footer = false ) {
	if ( ! isset( $GLOBALS['qrms_test']['registered_scripts'] ) ) {
		$GLOBALS['qrms_test']['registered_scripts'] = array();
	}
	$GLOBALS['qrms_test']['registered_scripts'][ $handle ] = true;
}

/**
 * Stil handle durumu.
 *
 * @param string $handle Handle.
 * @param string $status registered|enqueued.
 * @return bool
 */
function wp_style_is( $handle, $status = 'enqueued' ) {
	if ( 'registered' === $status ) {
		return ! empty( $GLOBALS['qrms_test']['registered_styles'][ $handle ] );
	}
	if ( 'enqueued' === $status && ! empty( $GLOBALS['qrms_test']['styles'] ) ) {
		foreach ( $GLOBALS['qrms_test']['styles'] as $style ) {
			if ( $style['handle'] === $handle ) {
				return true;
			}
		}
	}
	return false;
}

/**
 * Script handle durumu.
 *
 * @param string $handle Handle.
 * @param string $status registered|enqueued.
 * @return bool
 */
function wp_script_is( $handle, $status = 'enqueued' ) {
	if ( 'registered' === $status ) {
		return ! empty( $GLOBALS['qrms_test']['registered_scripts'][ $handle ] );
	}
	if ( 'enqueued' === $status && ! empty( $GLOBALS['qrms_test']['scripts'] ) ) {
		foreach ( $GLOBALS['qrms_test']['scripts'] as $script ) {
			if ( $script['handle'] === $handle ) {
				return true;
			}
		}
	}
	return false;
}

/**
 * Satır içi stil.
 *
 * @param string $handle Handle.
 * @param string $data   CSS.
 * @return bool
 */
function wp_add_inline_style( $handle, $data ) {
	if ( ! isset( $GLOBALS['qrms_test']['inline_styles'] ) ) {
		$GLOBALS['qrms_test']['inline_styles'] = array();
	}

	$GLOBALS['qrms_test']['inline_styles'][] = array(
		'handle' => $handle,
		'data'   => $data,
	);

	return true;
}

/**
 * Yönetim ekranı mı?
 *
 * @return bool
 */
function is_admin() {
	return ! empty( $GLOBALS['qrms_test']['is_admin'] );
}

/**
 * Yazar arşivi mi?
 *
 * @return bool
 */
function is_author() {
	return ! empty( $GLOBALS['qrms_test']['is_author'] );
}

/**
 * Feed isteği mi?
 *
 * @return bool
 */
function is_feed() {
	return ! empty( $GLOBALS['qrms_test']['is_feed'] );
}

/**
 * robots.txt isteği mi?
 *
 * @return bool
 */
function is_robots() {
	return ! empty( $GLOBALS['qrms_test']['is_robots'] );
}

/**
 * 404 sayfası mı?
 *
 * @return bool
 */
function is_404() {
	return ! empty( $GLOBALS['qrms_test']['is_404'] );
}

/**
 * wp-login.php mi?
 *
 * @return bool
 */
function is_login() {
	return ! empty( $GLOBALS['qrms_test']['is_login'] );
}

/**
 * Kısa kod kaydı.
 *
 * @param string   $tag      Etiket.
 * @param callable $callback Callback.
 * @return void
 */
function add_shortcode( $tag, $callback ) {
	if ( ! isset( $GLOBALS['qrms_test']['shortcodes'] ) ) {
		$GLOBALS['qrms_test']['shortcodes'] = array();
	}
	$GLOBALS['qrms_test']['shortcodes'][ $tag ] = $callback;
}

/**
 * Kısa kod öznitelik varsayılanları.
 *
 * @param array $pairs Varsayılanlar.
 * @param array $atts  Gelen.
 * @param string $shortcode Etiket.
 * @return array
 */
function shortcode_atts( $pairs, $atts, $shortcode = '' ) {
	$atts = is_array( $atts ) ? $atts : array();
	return array_merge( $pairs, $atts );
}

/**
 * Script'e veri geçirir.
 *
 * @param string $handle Handle.
 * @param string $name   Nesne adı.
 * @param array  $data   Veri.
 * @return void
 */
function wp_localize_script( $handle, $name, $data ) {
	$GLOBALS['qrms_test']['localized'][] = array(
		'handle' => $handle,
		'name'   => $name,
		'data'   => $data,
	);
}

/**
 * Negatif olmayan tam sayı.
 *
 * @param mixed $maybeint Değer.
 * @return int
 */
function absint( $maybeint ) {
	return abs( (int) $maybeint );
}

/**
 * Geçerli bir hex renk mi? Değilse null.
 *
 * @param string $color Renk.
 * @return string|null
 */
function sanitize_hex_color( $color ) {
	$color = (string) $color;

	return preg_match( '/^#([A-Fa-f0-9]{3}){1,2}$/', $color ) ? $color : null;
}

/**
 * Onay kutusu işaretli mi? (checked="checked")
 *
 * @param mixed $checked Değer.
 * @param mixed $current Karşılaştırılan.
 * @param bool  $echo    Basılsın mı.
 * @return string
 */
function checked( $checked, $current = true, $echo = true ) {
	$out = ( (string) $checked === (string) $current ) ? ' checked="checked"' : '';

	if ( $echo ) {
		echo $out; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	return $out;
}

/**
 * Seçili option mı? (selected="selected")
 *
 * @param mixed $selected Değer.
 * @param mixed $current  Karşılaştırılan.
 * @param bool  $echo     Basılsın mı.
 * @return string
 */
function selected( $selected, $current = true, $echo = true ) {
	$out = ( (string) $selected === (string) $current ) ? ' selected="selected"' : '';

	if ( $echo ) {
		echo $out; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	return $out;
}

/**
 * Devre dışı alan mı? (disabled='disabled' — WP __checked_selected_helper ile aynı biçim)
 *
 * @param mixed $disabled Değer.
 * @param mixed $current  Karşılaştırılan.
 * @param bool  $echo     Yazdır.
 * @return string
 */
function disabled( $disabled, $current = true, $echo = true ) {
	$out = ( (string) $disabled === (string) $current ) ? " disabled='disabled'" : '';

	if ( $echo ) {
		echo $out; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	return $out;
}

/**
 * Ek dosyanın adresi. Testte kimlik varsa sahte bir adres döner.
 *
 * @param int    $id   Ek dosya kimliği.
 * @param string $size Boyut.
 * @return string
 */
function wp_get_attachment_image_url( $id, $size = 'thumbnail' ) {
	$id = absint( $id );

	if ( ! $id ) {
		return '';
	}

	if ( isset( $GLOBALS['qrms_test']['missing_attachment_ids'][ $id ] ) ) {
		return '';
	}

	return 'https://restoran.test/wp-content/uploads/' . $id . '-' . $size . '.jpg';
}

/**
 * Ek dosyanın metadata'sı. Testte $GLOBALS['qrms_test']['attachment_meta'][id].
 *
 * Gerçek WordPress'te olduğu gibi: kayıt yoksa false döner, varsa
 * width/height ve (varsa) sizes dizisini taşıyan diziyi döndürür.
 *
 * @param int $id Ek dosya kimliği.
 * @return array|false
 */
function wp_get_attachment_metadata( $id ) {
	$id = absint( $id );

	return isset( $GLOBALS['qrms_test']['attachment_meta'][ $id ] )
		? $GLOBALS['qrms_test']['attachment_meta'][ $id ]
		: false;
}

/**
 * Ek dosyanın metadata'sını yazar.
 *
 * @param int   $id   Ek dosya kimliği.
 * @param array $data Metadata.
 * @return bool
 */
function wp_update_attachment_metadata( $id, $data ) {
	$GLOBALS['qrms_test']['attachment_meta'][ absint( $id ) ] = $data;

	return true;
}

/**
 * Ek metadata üretimi. Testte ölçü varsa onu, yoksa 1x1 PNG varsayar.
 *
 * @param int    $id   Ek kimliği.
 * @param string $file Dosya yolu.
 * @return array
 */
function wp_generate_attachment_metadata( $id, $file ) {
	$olcu = is_string( $file ) && is_readable( $file ) ? @getimagesize( $file ) : false;

	return array(
		'width'  => is_array( $olcu ) ? (int) $olcu[0] : 1,
		'height' => is_array( $olcu ) ? (int) $olcu[1] : 1,
		'file'   => is_string( $file ) ? basename( $file ) : (string) $id . '.png',
	);
}

/**
 * Ek MIME türü.
 *
 * @param int $post_id Ek kimliği.
 * @return string|false
 */
function get_post_mime_type( $post_id = 0 ) {
	$id = (int) $post_id;

	if ( isset( $GLOBALS['qrms_test']['post_mime'][ $id ] ) ) {
		return $GLOBALS['qrms_test']['post_mime'][ $id ];
	}

	$post = get_post( $id );
	if ( $post && ! empty( $post->post_mime_type ) ) {
		return (string) $post->post_mime_type;
	}

	if ( isset( $GLOBALS['qrms_test']['post_types'][ $id ] ) && 'attachment' === $GLOBALS['qrms_test']['post_types'][ $id ] ) {
		return 'image/jpeg';
	}

	// Banner testleri mime'i açık yazar (PDF/geçersiz). Yazılmamış kimlikler
	// (login/marka logosu) görsel kabul edilir; silinmiş ekler missing listesindedir.
	if ( $id > 0 && empty( $GLOBALS['qrms_test']['missing_attachment_ids'][ $id ] ) ) {
		return 'image/jpeg';
	}

	return false;
}

/**
 * Ek bir görsel mi?
 *
 * @param int $post_id Ek kimliği.
 * @return bool
 */
function wp_attachment_is_image( $post_id = 0 ) {
	$mime = get_post_mime_type( $post_id );

	return is_string( $mime ) && 0 === strpos( $mime, 'image/' );
}

/**
 * Yazı ekler.
 *
 * @param array $postarr Alanlar.
 * @param bool  $wp_error Hata nesnesi dönsün mü.
 * @return int|WP_Error
 */
function wp_insert_post( $postarr, $wp_error = false ) {
	if ( ! empty( $GLOBALS['qrms_test']['wp_insert_post_error'] ) ) {
		$err = new WP_Error( 'db_insert_error', 'Kayıt oluşturulamadı.' );

		return $wp_error ? $err : 0;
	}

	$tip_kontrol = isset( $postarr['post_type'] ) ? (string) $postarr['post_type'] : '';
	if ( $tip_kontrol && ! empty( $GLOBALS['qrms_test']['wp_insert_post_error_types'][ $tip_kontrol ] ) ) {
		$err = new WP_Error( 'db_insert_error', 'Kayıt oluşturulamadı.' );

		return $wp_error ? $err : 0;
	}

	$postarr = is_array( $postarr ) ? $postarr : array();
	$id      = isset( $postarr['ID'] ) ? absint( $postarr['ID'] ) : 0;

	if ( $id < 1 ) {
		$id = isset( $GLOBALS['qrms_test']['next_post_id'] ) ? (int) $GLOBALS['qrms_test']['next_post_id'] : 9000;
		$GLOBALS['qrms_test']['next_post_id'] = $id + 1;
	}

	qrms_test_yaziyi_yaz( $id, $postarr );

	return $id;
}

/**
 * Yazı günceller.
 *
 * @param array $postarr Alanlar.
 * @return int
 */
function wp_update_post( $postarr = array() ) {
	$id = isset( $postarr['ID'] ) ? absint( $postarr['ID'] ) : 0;

	if ( $id < 1 ) {
		return 0;
	}

	$mevcut = isset( $GLOBALS['qrms_test']['posts_by_id'][ $id ] ) ? (array) $GLOBALS['qrms_test']['posts_by_id'][ $id ] : array( 'ID' => $id );
	qrms_test_yaziyi_yaz( $id, array_merge( $mevcut, $postarr ) );

	return $id;
}

/**
 * Test yazı kutusunu doldurur.
 *
 * @param int   $id      Kimlik.
 * @param array $postarr Alanlar.
 * @return void
 */
function qrms_test_yaziyi_yaz( $id, array $postarr ) {
	$id    = (int) $id;
	$tip   = isset( $postarr['post_type'] ) ? (string) $postarr['post_type'] : ( isset( $GLOBALS['qrms_test']['post_types'][ $id ] ) ? (string) $GLOBALS['qrms_test']['post_types'][ $id ] : 'post' );
	$baslik = isset( $postarr['post_title'] ) ? (string) $postarr['post_title'] : ( $GLOBALS['qrms_test']['post_title'][ $id ] ?? '' );
	$icerik = isset( $postarr['post_content'] ) ? (string) $postarr['post_content'] : ( $GLOBALS['qrms_test']['post_content'][ $id ] ?? ( isset( $GLOBALS['qrms_test']['posts_by_id'][ $id ]->post_content ) ? (string) $GLOBALS['qrms_test']['posts_by_id'][ $id ]->post_content : '' ) );
	$ozet   = isset( $postarr['post_excerpt'] ) ? (string) $postarr['post_excerpt'] : ( $GLOBALS['qrms_test']['post_excerpt'][ $id ] ?? ( isset( $GLOBALS['qrms_test']['posts_by_id'][ $id ]->post_excerpt ) ? (string) $GLOBALS['qrms_test']['posts_by_id'][ $id ]->post_excerpt : '' ) );
	$durum  = isset( $postarr['post_status'] ) ? (string) $postarr['post_status'] : ( $GLOBALS['qrms_test']['post_status'][ $id ] ?? 'publish' );
	$mime   = isset( $postarr['post_mime_type'] ) ? (string) $postarr['post_mime_type'] : ( $GLOBALS['qrms_test']['post_mime'][ $id ] ?? '' );
	$parent = isset( $postarr['post_parent'] ) ? (int) $postarr['post_parent'] : (int) ( $GLOBALS['qrms_test']['post_parent'][ $id ] ?? 0 );
	$sira   = isset( $postarr['menu_order'] ) ? (int) $postarr['menu_order'] : (int) ( $GLOBALS['qrms_test']['menu_order'][ $id ] ?? 0 );

	$GLOBALS['qrms_test']['post_types'][ $id ]  = $tip;
	$GLOBALS['qrms_test']['post_title'][ $id ]  = $baslik;
	$GLOBALS['qrms_test']['post_content'][ $id ] = $icerik;
	$GLOBALS['qrms_test']['post_excerpt'][ $id ] = $ozet;
	$GLOBALS['qrms_test']['post_status'][ $id ] = $durum;
	$GLOBALS['qrms_test']['menu_order'][ $id ]  = $sira;
	$GLOBALS['qrms_test']['post_parent'][ $id ] = $parent;

	if ( '' !== $mime ) {
		$GLOBALS['qrms_test']['post_mime'][ $id ] = $mime;
	}

	$nesne                 = new WP_Post();
	$nesne->ID             = $id;
	$nesne->post_type      = $tip;
	$nesne->post_title     = $baslik;
	$nesne->post_content   = $icerik;
	$nesne->post_excerpt   = $ozet;
	$nesne->post_status    = $durum;
	$nesne->post_mime_type = $mime;
	$nesne->post_parent    = $parent;
	$nesne->menu_order     = $sira;

	$GLOBALS['qrms_test']['posts_by_id'][ $id ] = $nesne;
}

/**
 * Medya eki ekler.
 *
 * @param array       $args Alanlar.
 * @param string|false $file Dosya yolu.
 * @return int
 */
function wp_insert_attachment( $args, $file = false ) {
	$args               = is_array( $args ) ? $args : array();
	$args['post_type']  = 'attachment';
	$args['post_status'] = isset( $args['post_status'] ) ? $args['post_status'] : 'inherit';

	$id = wp_insert_post( $args, false );

	if ( $id && is_string( $file ) && '' !== $file ) {
		$GLOBALS['qrms_test']['attachment_file'][ $id ] = $file;
	}

	return $id;
}

/**
 * Ekin disk yolu.
 *
 * @param int  $id         Ek.
 * @param bool $unfiltered Yok sayılır.
 * @return string|false
 */
function get_attached_file( $id, $unfiltered = false ) {
	unset( $unfiltered );
	$id = absint( $id );

	if ( $id && ! empty( $GLOBALS['qrms_test']['attachment_file'][ $id ] ) ) {
		return $GLOBALS['qrms_test']['attachment_file'][ $id ];
	}

	return false;
}

/**
 * Dosyayı yükleme dizinine yazar.
 *
 * @param string      $name       Dosya adı.
 * @param null|string $deprecated Yok sayılır.
 * @param string      $bits       İçerik.
 * @return array
 */
function wp_upload_bits( $name, $deprecated, $bits ) {
	unset( $deprecated );

	if ( ! empty( $GLOBALS['qrms_test']['wp_upload_bits_error'] ) ) {
		return array(
			'error' => (string) $GLOBALS['qrms_test']['wp_upload_bits_error'],
		);
	}

	$dir  = sys_get_temp_dir() . '/qrms-banner-uploads';
	if ( ! is_dir( $dir ) ) {
		mkdir( $dir, 0777, true );
	}

	$path = $dir . '/' . preg_replace( '/[^a-zA-Z0-9._-]/', '-', (string) $name );
	$ok   = false !== file_put_contents( $path, $bits );

	if ( ! $ok ) {
		return array( 'error' => 'yazilamadi' );
	}

	$GLOBALS['qrms_test']['uploaded_files'][] = $path;

	return array(
		'file'  => $path,
		'url'   => 'https://restoran.test/wp-content/uploads/' . basename( $path ),
		'error' => false,
	);
}

/**
 * Dosya siler.
 *
 * @param string $file Yol.
 * @return bool
 */
function wp_delete_file( $file ) {
	if ( is_string( $file ) && is_file( $file ) ) {
		return unlink( $file );
	}

	return false;
}

/**
 * Görsel editörü. Test ortamında GD/Imagick yok; kırpma WP_Error döner,
 * banner kaydı yine tamamlanır.
 *
 * @param string $path Yol.
 * @return WP_Error
 */
function wp_get_image_editor( $path ) {
	unset( $path );

	return new WP_Error( 'image_no_editor', 'Görsel editörü yok.' );
}

/**
 * Eki siler.
 *
 * @param int  $id    Kimlik.
 * @param bool $force Zorla.
 * @return WP_Post|false
 */
function wp_delete_attachment( $id, $force = false ) {
	unset( $force );
	$id = absint( $id );

	if ( $id < 1 ) {
		return false;
	}

	if ( ! empty( $GLOBALS['qrms_test']['attachment_file'][ $id ] ) ) {
		wp_delete_file( $GLOBALS['qrms_test']['attachment_file'][ $id ] );
		unset( $GLOBALS['qrms_test']['attachment_file'][ $id ] );
	}

	$onceki = isset( $GLOBALS['qrms_test']['posts_by_id'][ $id ] ) ? $GLOBALS['qrms_test']['posts_by_id'][ $id ] : false;

	unset(
		$GLOBALS['qrms_test']['posts_by_id'][ $id ],
		$GLOBALS['qrms_test']['post_types'][ $id ],
		$GLOBALS['qrms_test']['post_mime'][ $id ],
		$GLOBALS['qrms_test']['attachment_meta'][ $id ]
	);

	return $onceki ? $onceki : false;
}

/**
 * Düzenleme bağlantısı.
 *
 * @param int    $id  Yazı.
 * @param string $ctx Bağlam.
 * @return string
 */
function get_edit_post_link( $id = 0, $ctx = 'display' ) {
	unset( $ctx );

	return 'https://restoran.test/wp-admin/post.php?post=' . absint( $id ) . '&action=edit';
}

if ( ! function_exists( 'wp_is_post_revision' ) ) {
	/**
	 * Testte revizyon yok.
	 *
	 * @param int $post_id Yazı.
	 * @return false
	 */
	function wp_is_post_revision( $post_id ) {
		unset( $post_id );

		return false;
	}
}

/**
 * Ek dosyanın belirli boyuttaki kaynağı.
 *
 * Gerçek WordPress davranışını taklit eder: istenen boyut metadata'nın
 * `sizes` dizisinde kayıtlıysa O kaydın dosyası ve ölçüleri döner; değilse
 * tam boyuta düşülür. QMO_Banner_Kirpma::gorsel() döndürülen genişliği
 * kayıtla karşılaştırarak "ek boyut gerçekten çözüldü mü" kontrolü yapar,
 * bu yüzden ölçülerin kayıtla birebir olması şart.
 *
 * @param int    $id   Ek dosya kimliği.
 * @param string $size Boyut adı.
 * @return array{0:string,1:int,2:int,3:bool}|false
 */
function wp_get_attachment_image_src( $id, $size = 'thumbnail' ) {
	$id   = absint( $id );
	$meta = wp_get_attachment_metadata( $id );

	if ( ! $id ) {
		return false;
	}

	if ( is_array( $meta ) && ! empty( $meta['sizes'][ $size ] ) && is_array( $meta['sizes'][ $size ] ) ) {
		$kayit = $meta['sizes'][ $size ];

		return array(
			'https://restoran.test/wp-content/uploads/' . (string) $kayit['file'],
			(int) $kayit['width'],
			(int) $kayit['height'],
			true,
		);
	}

	$en  = ( is_array( $meta ) && ! empty( $meta['width'] ) ) ? (int) $meta['width'] : 0;
	$boy = ( is_array( $meta ) && ! empty( $meta['height'] ) ) ? (int) $meta['height'] : 0;

	return array( wp_get_attachment_image_url( $id, 'full' ), $en, $boy, false );
}

/**
 * Ek dosyanın srcset'i.
 *
 * @param int    $id   Ek dosya kimliği.
 * @param string $size Boyut.
 * @return string
 */
function wp_get_attachment_image_srcset( $id, $size = 'medium' ) {
	$id = absint( $id );

	return $id ? wp_get_attachment_image_url( $id, $size ) . ' 1024w' : '';
}

/**
 * Ek dosyanın <img> etiketi.
 *
 * @param int    $id    Ek dosya kimliği.
 * @param string $size  Boyut.
 * @param bool   $icon  Kullanılmıyor.
 * @param array  $attrs Ek nitelikler.
 * @return string
 */
function wp_get_attachment_image( $id, $size = 'thumbnail', $icon = false, $attrs = array() ) {
	$id = absint( $id );

	if ( ! $id ) {
		return '';
	}

	$out = '<img src="' . esc_url( wp_get_attachment_image_url( $id, $size ) ) . '"';
	foreach ( (array) $attrs as $name => $value ) {
		$out .= ' ' . $name . '="' . esc_attr( $value ) . '"';
	}

	return $out . ' />';
}

/**
 * Medya kütüphanesi betikleri (no-op).
 *
 * @return void
 */
function wp_enqueue_media() {}

/**
 * Script'e ek veri işler (no-op).
 *
 * @param string $handle Handle.
 * @param string $key    Anahtar.
 * @param mixed  $value  Değer.
 * @return bool
 */
function wp_script_add_data( $handle, $key, $value ) {
	return true;
}

/**
 * Satır içi script ekler (no-op).
 *
 * @param string $handle   Handle.
 * @param string $data     Kod.
 * @param string $position Konum.
 * @return bool
 */
function wp_add_inline_script( $handle, $data, $position = 'after' ) {
	$GLOBALS['qrms_test']['inline_scripts'][ $handle ][] = $data;
	return true;
}

/**
 * Ana sayfada mıyız? Testte $GLOBALS['qrms_test']['is_front_page'] belirler.
 *
 * @return bool
 */
function is_front_page() {
	return ! empty( $GLOBALS['qrms_test']['is_front_page'] );
}

/**
 * Customizer önizlemesinde miyiz? Testte kapalıdır.
 *
 * @return bool
 */
function is_customize_preview() {
	return ! empty( $GLOBALS['qrms_test']['is_customize_preview'] );
}

/**
 * Sitenin yerel saatiyle "şimdi".
 *
 * Testte site saati UTC kabul edilir; sabit bir an gerekiyorsa
 * $GLOBALS['qrms_test']['now'] ile verilebilir.
 *
 * @param string $type      'mysql' | 'timestamp' | date() biçimi.
 * @param int    $gmt       Yok sayılır (test saati zaten UTC).
 * @return string|int
 */
function current_time( $type, $gmt = 0 ) {
	$now = isset( $GLOBALS['qrms_test']['now'] ) ? (int) $GLOBALS['qrms_test']['now'] : time();

	if ( 'timestamp' === $type ) {
		return $now;
	}

	if ( 'mysql' === $type ) {
		return gmdate( 'Y-m-d H:i:s', $now );
	}

	return gmdate( $type, $now );
}

/**
 * Sitenin saat dilimindeki "şimdi" (DateTimeImmutable).
 *
 * current_time() ile aynı test saatini paylaşır; test saati UTC kabul
 * edildiği için ofset her zaman 0'dır.
 *
 * @return DateTimeImmutable
 */
function current_datetime() {
	$now = isset( $GLOBALS['qrms_test']['now'] ) ? (int) $GLOBALS['qrms_test']['now'] : time();

	return ( new DateTimeImmutable( '@' . $now ) )->setTimezone( new DateTimeZone( 'UTC' ) );
}

/**
 * Metin alanı temizleme (çok satırlı).
 *
 * @param string $value Değer.
 * @return string
 */
function sanitize_textarea_field( $value ) {
	return trim( strip_tags( (string) $value ) );
}

/**
 * Kurulum tuzu.
 *
 * Gerçek wp_salt gibi şemaya göre farklı, çalışma boyunca sabit bir değer
 * döndürür; imzalı zaman tuzağı ve captcha testleri bunun kararlılığına dayanır.
 *
 * @param string $scheme Şema.
 * @return string
 */
function wp_salt( $scheme = 'auth' ) {
	return 'test-salt-' . $scheme;
}

/**
 * Rastgele tam sayı.
 *
 * @param int $min Alt sınır.
 * @param int $max Üst sınır.
 * @return int
 */
function wp_rand( $min = 0, $max = 0 ) {
	if ( $max <= $min ) {
		return $min;
	}

	return random_int( $min, $max );
}
/**
 * Öznitelik için kaçışlanmış metni basar.
 *
 * @param string $text   Metin.
 * @param string $domain Metin alanı.
 * @return void
 */
function esc_attr_e( $text, $domain = 'default' ) {
	echo esc_attr( $text ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
}

/**
 * Öznitelik için çeviri + kaçış.
 *
 * @param string $text   Metin.
 * @param string $domain Metin alanı.
 * @return string
 */
function esc_attr__( $text, $domain = 'default' ) {
	return esc_attr( $text );
}

/**
 * Çoğul çeviri stub'ı — sayıya göre tekil/çoğul kalıbı seçer.
 *
 * @param string $single Tekil kalıp.
 * @param string $plural Çoğul kalıp.
 * @param int    $number Sayı.
 * @param string $domain Metin alanı.
 * @return string
 */
function _n( $single, $plural, $number, $domain = 'default' ) {
	return 1 === (int) $number ? $single : $plural;
}

/**
 * AJAX nonce doğrulaması. Testlerde her zaman geçerli sayılır.
 *
 * @param string $action Eylem.
 * @param string $query  Alan adı.
 * @return bool
 */
function check_ajax_referer( $action = -1, $query = false ) {
	return true;
}

/**
 * Ham JSON yanıtı (success/data sarmalaması olmadan) — testlerde çıktı
 * yerine global'e yazılır. Gerçek WordPress'te bu fonksiyon wp_die() ile
 * isteği sonlandırır; stub bunu yapmaz, çağıran kodun kendi return'üne
 * güvenilir.
 *
 * $status_code, gerçek WP çekirdeğindeki gibi verildiğinde status_header()
 * çağırır — testler HTTP durumunu $GLOBALS['qrms_test']['status_header']
 * üzerinden diğer status_header() kullanımlarıyla aynı şekilde doğrular.
 *
 * @param mixed    $response    Yanıt.
 * @param int|null $status_code HTTP durum kodu (ops.).
 * @return void
 */
function wp_send_json( $response, $status_code = null ) {
	$GLOBALS['qrms_test']['json'] = $response;
	if ( null !== $status_code ) {
		status_header( $status_code );
	}
}

/**
 * Başarılı JSON yanıtı — testlerde çıktı yerine global'e yazılır.
 *
 * @param mixed $data Veri.
 * @return void
 */
function wp_send_json_success( $data = null ) {
	$GLOBALS['qrms_test']['json'] = array(
		'success' => true,
		'data'    => $data,
	);
}

/**
 * Hatalı JSON yanıtı.
 *
 * @param mixed $data   Veri.
 * @param int   $status HTTP durumu.
 * @return void
 */
function wp_send_json_error( $data = null, $status = 0 ) {
	$GLOBALS['qrms_test']['json'] = array(
		'success' => false,
		'data'    => $data,
		'status'  => $status,
	);
}

/**
 * Site bilgisi.
 *
 * @param string $show Alan adı.
 * @return string
 */
function get_bloginfo( $show = 'name' ) {
	$map = array(
		'name'        => 'Test Restoran',
		'description' => 'Test açıklaması',
		'url'         => 'https://restoran.test',
		'language'    => 'tr-TR',
	);

	return isset( $map[ $show ] ) ? $map[ $show ] : '';
}

/**
 * Kısa kod kayıtlı mı?
 *
 * @param string $tag Etiket.
 * @return bool
 */
function shortcode_exists( $tag ) {
	return isset( $GLOBALS['qrms_test']['shortcodes'][ $tag ] );
}

/**
 * Kısa kodu çalıştırır (yalnızca "[tag]" biçimini çözer — testler için yeter).
 *
 * @param string $content İçerik.
 * @return string
 */
function do_shortcode( $content ) {
	if ( ! preg_match( '/^\[([a-z0-9_]+)\]$/i', trim( (string) $content ), $m ) ) {
		return (string) $content;
	}

	if ( ! shortcode_exists( $m[1] ) ) {
		return (string) $content;
	}

	return (string) call_user_func( $GLOBALS['qrms_test']['shortcodes'][ $m[1] ], array() );
}

/**
 * İçerikte kısa kod var mı?
 *
 * @param string $content İçerik.
 * @param string $tag     Etiket.
 * @return bool
 */
function has_shortcode( $content, $tag ) {
	return false !== strpos( (string) $content, '[' . $tag );
}

/**
 * Tekil içerik görüntüleniyor mu?
 *
 * Varsayılan hayır. Testler `$GLOBALS['qrms_test']['is_singular']` ile
 * post tipi (string) verirse eşleşir.
 *
 * @param string|string[] $post_types Post tipi süzgeci.
 * @return bool
 */
function is_singular( $post_types = '' ) {
	$current = $GLOBALS['qrms_test']['is_singular'] ?? '';
	if ( '' === $current || false === $current ) {
		return false;
	}
	if ( '' === $post_types ) {
		return true;
	}
	$current_types = is_array( $current ) ? $current : array( $current );
	foreach ( (array) $post_types as $type ) {
		if ( in_array( $type, $current_types, true ) ) {
			return true;
		}
	}

	return false;
}

/**
 * Taksonomi arşivi mi?
 *
 * @param string|string[] $taxonomy Taksonomi süzgeci.
 * @param mixed           $term     Kullanılmıyor.
 * @return bool
 */
function is_tax( $taxonomy = '', $term = '' ) {
	unset( $term );
	$current = $GLOBALS['qrms_test']['is_tax'] ?? '';
	if ( '' === $current || false === $current ) {
		return false;
	}
	if ( '' === $taxonomy ) {
		return true;
	}
	$current_tax = is_array( $current ) ? $current : array( $current );
	foreach ( (array) $taxonomy as $tax ) {
		if ( in_array( $tax, $current_tax, true ) ) {
			return true;
		}
	}

	return false;
}

/**
 * CPT arşivi mi?
 *
 * @param string|string[] $post_types Post tipi süzgeci.
 * @return bool
 */
function is_post_type_archive( $post_types = '' ) {
	$current = $GLOBALS['qrms_test']['is_post_type_archive'] ?? '';
	if ( '' === $current || false === $current ) {
		return false;
	}
	if ( '' === $post_types ) {
		return true;
	}
	$current_types = is_array( $current ) ? $current : array( $current );
	foreach ( (array) $post_types as $type ) {
		if ( in_array( $type, $current_types, true ) ) {
			return true;
		}
	}

	return false;
}

/**
 * Yazı. Testte $GLOBALS['qrms_test']['posts_by_id'][id].
 *
 * @param int|WP_Post|null $post   Yazı veya kimlik.
 * @param string           $output Yok sayılır.
 * @param string           $filter Yok sayılır.
 * @return WP_Post|null
 */
function get_post( $post = null, $output = null, $filter = 'raw' ) {
	unset( $output, $filter );

	if ( null === $post ) {
		return null;
	}

	$id = is_object( $post ) && isset( $post->ID ) ? (int) $post->ID : (int) $post;

	if ( $id > 0 && isset( $GLOBALS['qrms_test']['posts_by_id'][ $id ] ) ) {
		return $GLOBALS['qrms_test']['posts_by_id'][ $id ];
	}

	if ( $id > 0 && isset( $GLOBALS['qrms_test']['post_types'][ $id ] ) ) {
		return (object) array(
			'ID'         => $id,
			'post_type'  => $GLOBALS['qrms_test']['post_types'][ $id ],
			'post_title' => isset( $GLOBALS['qrms_test']['post_title'][ $id ] )
				? (string) $GLOBALS['qrms_test']['post_title'][ $id ]
				: '',
		);
	}

	if ( is_object( $post ) ) {
		return $post;
	}

	return null;
}

/**
 * Yazı meta değeri. (Testlerde boş.)
 *
 * @param int    $post_id Yazı kimliği.
 * @param string $key     Anahtar.
 * @param bool   $single  Tek değer mi?
 * @return string
 */
function get_post_meta( $post_id, $key = '', $single = false ) {
	$meta = isset( $GLOBALS['qrms_test']['post_meta'][ $post_id ] )
		? $GLOBALS['qrms_test']['post_meta'][ $post_id ]
		: array();

	return isset( $meta[ $key ] ) ? $meta[ $key ] : '';
}

/**
 * Yazı meta değerini yazar.
 *
 * @param int    $post_id Yazı kimliği.
 * @param string $key     Anahtar.
 * @param mixed  $value   Değer.
 * @return bool
 */
function update_post_meta( $post_id, $key, $value ) {
	$GLOBALS['qrms_test']['post_meta'][ $post_id ][ $key ] = $value;

	return true;
}

/**
 * Yazı meta değerini siler.
 *
 * @param int    $post_id Yazı kimliği.
 * @param string $key     Anahtar.
 * @return bool
 */
function delete_post_meta( $post_id, $key ) {
	unset( $GLOBALS['qrms_test']['post_meta'][ $post_id ][ $key ] );

	return true;
}

/**
 * Yazı listesi. (Testte $GLOBALS['qrms_test']['posts'] döner; çağrı sayılır ki
 * ürün başına sorgu açılmadığı doğrulanabilsin.)
 *
 * @param array $args Sorgu argümanları.
 * @return array
 */
function get_posts( $args = array() ) {
	if ( ! isset( $GLOBALS['qrms_test']['get_posts_calls'] ) ) {
		$GLOBALS['qrms_test']['get_posts_calls'] = 0;
	}

	++$GLOBALS['qrms_test']['get_posts_calls'];

	$kayitlar = isset( $GLOBALS['qrms_test']['posts'] ) ? $GLOBALS['qrms_test']['posts'] : array();
	$limit    = isset( $args['posts_per_page'] ) ? (int) $args['posts_per_page'] : -1;
	$offset   = isset( $args['offset'] ) ? (int) $args['offset'] : 0;

	if ( $limit > 0 ) {
		return array_slice( $kayitlar, $offset, $limit );
	}

	return $offset > 0 ? array_slice( $kayitlar, $offset ) : $kayitlar;
}

/**
 * Yazının terimleri. (Testte $GLOBALS['qrms_test']['terms'] eşlemesi.)
 *
 * @param int    $post_id  Yazı kimliği.
 * @param string $taxonomy Taksonomi.
 * @return array|false
 */
function get_the_terms( $post_id, $taxonomy ) {
	if ( ! empty( $GLOBALS['qrms_test']['post_terms'][ $post_id ][ $taxonomy ] ) ) {
		return $GLOBALS['qrms_test']['post_terms'][ $post_id ][ $taxonomy ];
	}

	if ( empty( $GLOBALS['qrms_test']['terms'][ $post_id ] ) ) {
		return false;
	}

	return array( (object) array( 'name' => $GLOBALS['qrms_test']['terms'][ $post_id ] ) );
}

/**
 * Terim listesi — get_the_terms ile aynı kutu.
 *
 * @param int    $post_id  Yazı kimliği.
 * @param string $taxonomy Taksonomi.
 * @return array|WP_Error
 */
function wp_get_post_terms( $post_id, $taxonomy, $args = array() ) {
	unset( $args );
	$terimler = get_the_terms( $post_id, $taxonomy );

	return is_array( $terimler ) ? $terimler : array();
}

/**
 * Yazı başlığı.
 *
 * @param int $post_id Yazı kimliği.
 * @return string
 */
function get_the_title( $post_id = 0 ) {
	$post = get_post( $post_id );

	return ( $post && isset( $post->post_title ) ) ? (string) $post->post_title : '';
}

/**
 * Yazı alanı. Testte get_post() üzerinden okunur.
 *
 * @param string $field   Alan adı.
 * @param int    $post_id Yazı kimliği.
 * @return string
 */
function get_post_field( $field, $post_id = 0 ) {
	$post = get_post( $post_id );

	if ( ! $post || ! isset( $post->$field ) ) {
		return '';
	}

	return (string) $post->$field;
}

/**
 * Terim meta.
 *
 * @param int    $term_id Terim kimliği.
 * @param string $key     Anahtar.
 * @param bool   $single  Tek değer.
 * @return mixed
 */
function get_term_meta( $term_id, $key = '', $single = true ) {
	unset( $single );
	$meta = isset( $GLOBALS['qrms_test']['term_meta'][ $term_id ] )
		? $GLOBALS['qrms_test']['term_meta'][ $term_id ]
		: array();

	return isset( $meta[ $key ] ) ? $meta[ $key ] : '';
}

/**
 * Terim meta yazar.
 *
 * @param int    $term_id Terim kimliği.
 * @param string $key     Anahtar.
 * @param mixed  $value   Değer.
 * @return bool
 */
function update_term_meta( $term_id, $key, $value ) {
	$GLOBALS['qrms_test']['term_meta'][ $term_id ][ $key ] = $value;

	return true;
}

/**
 * Yazı durumu. Testte $GLOBALS['qrms_test']['post_status'][id] yoksa
 * pozitif ID "publish" sayılır (silinmiş senaryo açıkça işaretlenir).
 *
 * @param int|object|null $post Yazı veya ID.
 * @return string|false
 */
function get_post_status( $post = null ) {
	$id = is_object( $post ) && isset( $post->ID ) ? (int) $post->ID : (int) $post;

	if ( isset( $GLOBALS['qrms_test']['post_status'][ $id ] ) ) {
		return $GLOBALS['qrms_test']['post_status'][ $id ];
	}

	return $id > 0 ? 'publish' : false;
}

/**
 * Yazı sayısı. Testte $GLOBALS['qrms_test']['post_counts'][type].
 *
 * @param string $type Post type.
 * @return object
 */
function wp_count_posts( $type = 'post' ) {
	$n = isset( $GLOBALS['qrms_test']['post_counts'][ $type ] )
		? (int) $GLOBALS['qrms_test']['post_counts'][ $type ]
		: 0;

	return (object) array( 'publish' => $n );
}

/**
 * Taksonomi terimleri. (Testte yalnızca 'names' alanı desteklenir.)
 *
 * @param array $args Argümanlar.
 * @return array
 */
function get_terms( $args = array() ) {
	return isset( $GLOBALS['qrms_test']['term_names'] ) ? $GLOBALS['qrms_test']['term_names'] : array();
}

/**
 * Terim var mı? Testte $GLOBALS['qrms_test']['terms'][taksonomi][ad] = term_id
 * eşlemesine bakar; wp_insert_term() aynı eşlemeye yazar.
 *
 * @param string $term     Terim adı.
 * @param string $taxonomy Taksonomi.
 * @return array|false
 */
function term_exists( $term, $taxonomy = '' ) {
	if ( isset( $GLOBALS['qrms_test']['terms'][ $taxonomy ][ $term ] ) ) {
		$id = $GLOBALS['qrms_test']['terms'][ $taxonomy ][ $term ];
		return array(
			'term_id'          => $id,
			'term_taxonomy_id' => $id,
		);
	}
	return false;
}

/**
 * Yeni terim oluşturur (testte otomatik artan sahte ID ile).
 *
 * @param string $term     Terim adı.
 * @param string $taxonomy Taksonomi.
 * @param array  $args     (Testte dikkate alınmaz.)
 * @return array
 */
function wp_insert_term( $term, $taxonomy, $args = array() ) {
	if ( ! isset( $GLOBALS['qrms_test']['terms'][ $taxonomy ] ) ) {
		$GLOBALS['qrms_test']['terms'][ $taxonomy ] = array();
	}

	$id = 1000 + count( $GLOBALS['qrms_test']['terms'][ $taxonomy ] );
	$GLOBALS['qrms_test']['terms'][ $taxonomy ][ $term ] = $id;

	return array(
		'term_id'          => $id,
		'term_taxonomy_id' => $id,
	);
}

/**
 * Nesneye terim atar. Testte $GLOBALS['qrms_test']['object_terms'][nesne_id][taksonomi]
 * altında son atanan terim ID listesi olarak saklanır.
 *
 * @param int    $object_id Nesne kimliği.
 * @param mixed  $terms     Terim ID'leri.
 * @param string $taxonomy  Taksonomi.
 * @param bool   $append    (Testte dikkate alınmaz.)
 * @return array
 */
function wp_set_object_terms( $object_id, $terms, $taxonomy, $append = false ) {
	$GLOBALS['qrms_test']['object_terms'][ $object_id ][ $taxonomy ] = (array) $terms;

	return (array) $terms;
}

/**
 * Terim sayaç güncellemelerini erteler (testte no-op).
 *
 * @param bool $defer
 * @return bool
 */
function wp_defer_term_counting( $defer ) {
	return true;
}

/**
 * İçerik türü kayıtlı mı? (Testte her zaman evet.)
 *
 * @param string $tur Tür adı.
 * @return bool
 */
function post_type_exists( $tur ) {
	return true;
}

/**
 * Yazı tipi.
 *
 * @param int|object|null $post Yazı veya kimlik.
 * @return string|false
 */
function get_post_type( $post = null ) {
	if ( null === $post ) {
		return 'post';
	}

	$id = is_object( $post ) && isset( $post->ID ) ? (int) $post->ID : (int) $post;

	if ( $id < 1 ) {
		return false;
	}

	if ( isset( $GLOBALS['qrms_test']['post_types'][ $id ] ) ) {
		return $GLOBALS['qrms_test']['post_types'][ $id ];
	}

	return 'post';
}

/**
 * Kayıtlı post type'lar. Testte $GLOBALS['qrms_test']['post_types'] (slug => etiket).
 *
 * @param array  $args   Argümanlar (yok sayılır).
 * @param string $output names|objects.
 * @return array
 */
function get_post_types( $args = array(), $output = 'names' ) {
	$types = isset( $GLOBALS['qrms_test']['post_types'] ) ? $GLOBALS['qrms_test']['post_types'] : array();

	if ( 'objects' !== $output ) {
		return array_keys( $types );
	}

	$out = array();
	foreach ( $types as $slug => $label ) {
		$nesne                     = new stdClass();
		$nesne->labels             = new stdClass();
		$nesne->labels->singular_name = (string) $label;
		$out[ $slug ]              = $nesne;
	}

	return $out;
}

/**
 * Kayıtlı taxonomy'ler. Testte $GLOBALS['qrms_test']['taxonomies'] (slug => etiket).
 *
 * @param array  $args   Argümanlar (yok sayılır).
 * @param string $output names|objects.
 * @return array
 */
function get_taxonomies( $args = array(), $output = 'names' ) {
	$taks = isset( $GLOBALS['qrms_test']['taxonomies'] ) ? $GLOBALS['qrms_test']['taxonomies'] : array();

	if ( 'objects' !== $output ) {
		return array_keys( $taks );
	}

	$out = array();
	foreach ( $taks as $slug => $label ) {
		$nesne                     = new stdClass();
		$nesne->labels             = new stdClass();
		$nesne->labels->singular_name = (string) $label;
		$out[ $slug ]              = $nesne;
	}

	return $out;
}

/**
 * Taksonomi kayıtlı mı? (Testte her zaman evet.)
 *
 * @param string $taksonomi Taksonomi adı.
 * @return bool
 */
function taxonomy_exists( $taksonomi ) {
	return true;
}

/**
 * Taksonomideki terim sayısı. (Testte
 * $GLOBALS['qrms_test']['term_counts'][taksonomi]; yoksa 0.)
 *
 * WP 5.6+ dizi imzası kullanılır: wp_count_terms( [ 'taxonomy' => ... ] ).
 *
 * @param array $args Sorgu argümanları.
 * @return int
 */
function wp_count_terms( $args = array() ) {
	$taksonomi = isset( $args['taxonomy'] ) ? (string) $args['taxonomy'] : '';

	return isset( $GLOBALS['qrms_test']['term_counts'][ $taksonomi ] )
		? (int) $GLOBALS['qrms_test']['term_counts'][ $taksonomi ]
		: 0;
}

/**
 * Kanca kaç kez çalıştı?
 *
 * @param string $tag Kanca adı.
 * @return int
 */
function did_action( $tag ) {
	return isset( $GLOBALS['qrms_test']['did_action'][ $tag ] ) ? (int) $GLOBALS['qrms_test']['did_action'][ $tag ] : 0;
}

/**
 * Kayıtlı menüler. (Testlerde tek bir sahte menü.)
 *
 * @return object[]
 */
function wp_get_nav_menus() {
	$menu           = new stdClass();
	$menu->term_id  = 7;
	$menu->name     = 'Ana Menü';

	return array( $menu );
}

/**
 * Menü çıktısı.
 *
 * @param array $args Argümanlar.
 * @return string
 */
function wp_nav_menu( $args = array() ) {
	$class = isset( $args['menu_class'] ) ? $args['menu_class'] : 'menu';
	$id    = isset( $args['menu_id'] ) ? $args['menu_id'] : 'menu';

	// Gerçek wp_nav_menu her <li>'ye ve <ul>'ye id verir; çift basım
	// senaryosunu yakalayabilmek için stub da veriyor.
	$html = '<ul id="' . esc_attr( $id ) . '" class="' . esc_attr( $class ) . '">'
		. '<li id="menu-item-101" class="menu-item"><a href="#">Menü</a></li>'
		. '<li id="menu-item-102" class="menu-item"><a href="#">İletişim</a></li>'
		. '</ul>';

	if ( empty( $args['echo'] ) ) {
		return $html;
	}

	echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

	return '';
}

/**
 * Textarea içeriği kaçışlar.
 *
 * @param string $text Metin.
 * @return string
 */
function esc_textarea( $text ) {
	return htmlspecialchars( (string) $text, ENT_QUOTES );
}

if ( ! class_exists( 'WP_Query' ) ) {
	/**
	 * Test stub — QMO_Banner_CPT::query_banners() için minimal WP_Query taklidi.
	 *
	 * Gerçek WP_Query genişletilmez; yalnızca post_type + post_status filtreler
	 * $GLOBALS['qrms_test']['post_types'] kayıtlarını okur.
	 */
	class WP_Query {
		/** @var array */
		public $posts = array();

		/**
		 * @param array $args Sorgu argümanları.
		 */
		public function __construct( $args = array() ) {
			$post_type = isset( $args['post_type'] ) ? $args['post_type'] : '';
			$statuslar = isset( $args['post_status'] ) ? (array) $args['post_status'] : array( 'publish' );
			$tipler    = isset( $GLOBALS['qrms_test']['post_types'] ) ? $GLOBALS['qrms_test']['post_types'] : array();

			$idler = array();
			foreach ( $tipler as $id => $tip ) {
				if ( $tip !== $post_type ) {
					continue;
				}
				if ( ! in_array( get_post_status( $id ), $statuslar, true ) ) {
					continue;
				}
				$idler[] = $id;
			}

			$orderby = isset( $args['orderby'] ) ? $args['orderby'] : 'ID';
			if ( is_array( $orderby ) ) {
				usort(
					$idler,
					function ( $a, $b ) use ( $orderby ) {
						foreach ( $orderby as $alan => $yon ) {
							$asc = ( 'DESC' !== strtoupper( (string) $yon ) );
							$va  = 'menu_order' === $alan
								? (int) ( $GLOBALS['qrms_test']['menu_order'][ $a ] ?? 0 )
								: (int) $a;
							$vb  = 'menu_order' === $alan
								? (int) ( $GLOBALS['qrms_test']['menu_order'][ $b ] ?? 0 )
								: (int) $b;
							if ( $va === $vb ) {
								continue;
							}
							return $asc ? ( $va <=> $vb ) : ( $vb <=> $va );
						}
						return $a <=> $b;
					}
				);
			} else {
				sort( $idler, SORT_NUMERIC );
			}

			$this->posts = array_map(
				function ( $id ) {
					$baslik = isset( $GLOBALS['qrms_test']['post_title'][ $id ] ) ? $GLOBALS['qrms_test']['post_title'][ $id ] : '';
					return (object) array(
						'ID'         => $id,
						'post_title' => $baslik,
						'post_type'  => $GLOBALS['qrms_test']['post_types'][ $id ],
						'menu_order' => (int) ( $GLOBALS['qrms_test']['menu_order'][ $id ] ?? 0 ),
					);
				},
				$idler
			);
		}
	}
}

/**
 * Testte rol kaydı (WP add_role/remove_role/get_role).
 */
class QRMS_Test_WP_Role {
	/**
	 * Rol anahtarı.
	 *
	 * @var string
	 */
	public $name;

	/**
	 * Yetenekler.
	 *
	 * @var array<string,bool>
	 */
	public $capabilities = array();

	/**
	 * @param string               $name Rol anahtarı.
	 * @param array<string,bool> $caps Yetenekler.
	 */
	public function __construct( $name, $caps = array() ) {
		$this->name         = $name;
		$this->capabilities = $caps;
	}

	/**
	 * @param string $cap   Yetenek.
	 * @param bool   $grant Verilsin mi.
	 * @return void
	 */
	public function add_cap( $cap, $grant = true ) {
		$this->capabilities[ $cap ] = $grant;
		if ( isset( $GLOBALS['qrms_test']['roles'][ $this->name ] ) ) {
			$GLOBALS['qrms_test']['roles'][ $this->name ]['caps'][ $cap ] = $grant;
		}
	}
}

/**
 * @param string               $role         Rol anahtarı.
 * @param string               $display_name Görünen ad.
 * @param array<string,bool> $caps         Yetenekler.
 * @return QRMS_Test_WP_Role|null
 */
function add_role( $role, $display_name, $caps = array() ) {
	if ( ! isset( $GLOBALS['qrms_test']['roles'] ) ) {
		$GLOBALS['qrms_test']['roles'] = array();
	}

	$GLOBALS['qrms_test']['roles'][ $role ] = array(
		'name' => $display_name,
		'caps' => $caps,
	);

	return new QRMS_Test_WP_Role( $role, $caps );
}

/**
 * @param string $role Rol anahtarı.
 * @return void
 */
function remove_role( $role ) {
	unset( $GLOBALS['qrms_test']['roles'][ $role ] );
}

/**
 * @param string $role Rol anahtarı.
 * @return QRMS_Test_WP_Role|null
 */
function get_role( $role ) {
	if ( empty( $GLOBALS['qrms_test']['roles'][ $role ] ) ) {
		return null;
	}

	$kayit = $GLOBALS['qrms_test']['roles'][ $role ];

	return new QRMS_Test_WP_Role( $role, $kayit['caps'] );
}

/**
 * Site transient taklitleri (tek site: normal transient deposu).
 *
 * @param string $name Ad.
 * @return mixed
 */
function get_site_transient( $name ) {
	return get_transient( $name );
}

/**
 * @param string $name       Ad.
 * @param mixed  $value      Değer.
 * @param int    $expiration Süre.
 * @return bool
 */
function set_site_transient( $name, $value, $expiration = 0 ) {
	return set_transient( $name, $value, $expiration );
}

/**
 * @param string $name Ad.
 * @return bool
 */
function delete_site_transient( $name ) {
	return delete_transient( $name );
}

/**
 * wpautop taklidi: boş satırla ayrılan bloklar <p>, tek satır sonu <br />.
 *
 * @param string $text Metin.
 * @return string
 */
function wpautop( $text ) {
	$parcalar = preg_split( "/\n\s*\n/", trim( (string) $text ) );
	$cikti    = '';
	foreach ( $parcalar as $p ) {
		if ( '' !== $p ) {
			$cikti .= '<p>' . str_replace( "\n", "<br />\n", $p ) . "</p>\n";
		}
	}

	return $cikti;
}

/**
 * download_url taklidi: $GLOBALS['qrms_test']['download'] (dize gövde | WP_Error | callable) geçici dosyaya yazılır.
 *
 * @param string $url     Adres.
 * @param int    $timeout Süre.
 * @return string|WP_Error
 */
function download_url( $url, $timeout = 300 ) {
	$GLOBALS['qrms_test']['downloads'][] = $url;
	$d = isset( $GLOBALS['qrms_test']['download'] ) ? $GLOBALS['qrms_test']['download'] : new WP_Error( 'http_404', 'Not Found' );
	if ( is_callable( $d ) ) {
		$d = call_user_func( $d, $url );
	}
	if ( is_wp_error( $d ) ) {
		return $d;
	}
	$yol = tempnam( sys_get_temp_dir(), 'qrmsdl' );
	file_put_contents( $yol, (string) $d );

	return $yol;
}

require_once QRMS_PLUGIN_DIR . 'includes/class-helpers.php';
require_once QRMS_PLUGIN_DIR . 'includes/class-license-client.php';
require_once QRMS_PLUGIN_DIR . 'includes/class-module-loader.php';
require_once QRMS_PLUGIN_DIR . 'includes/class-wizard.php';
require_once QRMS_PLUGIN_DIR . 'includes/class-shortcodes.php';
require_once QRMS_PLUGIN_DIR . 'includes/class-admin.php';
require_once QRMS_PLUGIN_DIR . 'includes/class-brand-identity.php';
require_once QRMS_PLUGIN_DIR . 'includes/class-admin-shell.php';
require_once QRMS_PLUGIN_DIR . 'includes/class-admin-shell-auth.php';
require_once QRMS_PLUGIN_DIR . 'includes/class-qrms-login.php';
require_once QRMS_PLUGIN_DIR . 'includes/class-query-monitor.php';
require_once QRMS_PLUGIN_DIR . 'includes/class-qrms-hata-sayfalari.php';
require_once QRMS_PLUGIN_DIR . 'includes/class-hizli-ayarlar.php';
require_once QRMS_PLUGIN_DIR . 'includes/class-qrms-guncelleme.php';
