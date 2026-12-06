<?php
/**
 * `php -S` yönlendiricisi — Yorum & Feedback ayar/form düzenleyicisi gidiş-dönüş testi.
 *
 * WordPress fonksiyonları tests/stubs-wordpress.php taklitleridir; option'lar ve
 * qrm_form_fields tablosu QRMS_GD_STATE dizinindeki JSON dosyalarında kalıcıdır,
 * böylece istekler arasında (kaydet → yeniden yükle) durum taşınır.
 * Sayfalar eklentinin gerçek PHP render/kayıt fonksiyonlarıyla üretilir.
 *
 * Kullanım: tests/yorum-gidis-donus.mjs başlatır.
 *
 * @package QR_Menu_Suite
 */

$kok   = dirname( __DIR__, 2 );
$yol   = parse_url( $_SERVER['REQUEST_URI'], PHP_URL_PATH );
$durum = getenv( 'QRMS_GD_STATE' ) ?: sys_get_temp_dir() . '/qrms-gd';

if ( 0 === strpos( $yol, '/modules/' ) || 0 === strpos( $yol, '/assets/' ) ) {
	return false; // Statik dosya (gerçek CSS/JS).
}

require_once $kok . '/tests/bootstrap.php';
if ( ! defined( 'QRMS_PLUGIN_DIR' ) ) {
	define( 'QRMS_PLUGIN_DIR', $kok . '/' );
}

$opt_dosya = $durum . '/options.json';
$alan_dosya = $durum . '/fields.json';
$GLOBALS['qrms_test']['options'] = is_file( $opt_dosya ) ? json_decode( file_get_contents( $opt_dosya ), true ) : array();

/** qrm_form_fields için dosya tabanlı asgari $wpdb. */
class QRMS_GD_Wpdb {
	public $prefix = 'wp_';
	public $rows   = array();
	private $dosya;
	public function __construct( $dosya ) {
		$this->dosya = $dosya;
		$this->rows  = is_file( $dosya ) ? json_decode( file_get_contents( $dosya ), true ) : array();
		if ( ! $this->rows ) { // install.php varsayılan alanları.
			$v = array(
				array( 'customer_name', 'Adınız Soyadınız', 'text', 0, 'half' ),
				array( 'customer_phone', 'Telefon Numaranız', 'text', 0, 'half' ),
				array( 'table_no', 'Masa No', 'text', 1, 'half' ),
				array( 'comment', 'Yorumunuz', 'textarea', 1, 'full' ),
				array( 'is_anonymous', 'İsmimi gizle (Anonim kal)', 'checkbox', 0, 'full' ),
			);
			foreach ( $v as $i => $f ) {
				$this->rows[] = array( 'id' => $i + 1, 'field_key' => $f[0], 'field_label' => $f[1], 'field_type' => $f[2], 'is_required' => $f[3], 'is_active' => 1, 'sort_order' => $i + 1, 'column_width' => $f[4] );
			}
		}
	}
	public function kaydet() {
		file_put_contents( $this->dosya, json_encode( $this->rows, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT ) );
	}
	public function get_results( $sql, $output = OBJECT ) {
		if ( false === strpos( $sql, 'qrm_form_fields' ) ) {
			return array();
		}
		$rows = $this->rows;
		if ( false !== strpos( $sql, 'is_active = 1' ) ) {
			$rows = array_filter( $rows, function ( $r ) { return (int) $r['is_active'] === 1; } );
		}
		usort( $rows, function ( $a, $b ) { return $a['sort_order'] <=> $b['sort_order']; } );
		return array_map( function ( $r ) use ( $output ) { return ARRAY_A === $output ? $r : (object) $r; }, array_values( $rows ) );
	}
	public function update( $table, $data, $where ) {
		foreach ( $this->rows as &$r ) {
			if ( (int) $r['id'] === (int) $where['id'] ) {
				$r = array_merge( $r, $data );
			}
		}
		unset( $r );
		$this->kaydet();
		return 1;
	}
	public function get_var( $sql ) { return 0; }
	public function get_row( $sql ) { return null; }
	public function get_col( $sql ) { return array(); }
	public function prepare( $sql, ...$a ) { return $sql; }
	public function query( $sql ) { return 0; }
	public function insert( $t, $d ) { return 1; }
	public function esc_like( $s ) { return $s; }
}
$GLOBALS['wpdb'] = new QRMS_GD_Wpdb( $alan_dosya );

// Router'a özgü eksik WP taklitleri (stubs-wordpress.php'de olmayanlar).
if ( ! function_exists( 'plugin_dir_path' ) ) {
	function plugin_dir_path( $f ) { return rtrim( dirname( $f ), '/' ) . '/'; }
}
if ( ! function_exists( 'plugin_dir_url' ) ) {
	function plugin_dir_url( $f ) { return '/modules/' . basename( dirname( $f ) ) . '/'; }
}
if ( ! function_exists( 'register_activation_hook' ) ) {
	function register_activation_hook( ...$a ) {}
}
if ( ! function_exists( 'register_deactivation_hook' ) ) {
	function register_deactivation_hook( ...$a ) {}
}
if ( ! function_exists( 'has_action' ) ) {
	function has_action( ...$a ) { return false; }
}
require_once $kok . '/modules/yorum-feedback/qr-menu-reviews.php';

$_SERVER['REQUEST_METHOD'] = $_SERVER['REQUEST_METHOD'] ?? 'GET';
ob_start();
switch ( $yol ) {
	case '/ayarlar':
		qrm_pro_admin_settings();
		break;
	case '/form':
		$_GET['system'] = 'review';
		qrm_cf_admin_form_editor_view();
		break;
	case '/onyuz':
		echo qrm_pro_shortcode();
		break;
	case '/durum':
		header( 'Content-Type: application/json' );
		echo json_encode( array( 'settings' => get_option( 'qrm_settings' ), 'fields' => $GLOBALS['wpdb']->rows ), JSON_UNESCAPED_UNICODE );
		break;
	default:
		http_response_code( 404 );
}
$html = ob_get_clean();
file_put_contents( $opt_dosya, json_encode( $GLOBALS['qrms_test']['options'], JSON_UNESCAPED_UNICODE ) );
if ( '/durum' === $yol ) {
	echo $html;
	return;
}
echo '<!doctype html><html lang="tr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>t</title></head><body class="wp-admin">' . $html . '</body></html>';
