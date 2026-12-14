<?php
/**
 * Header Footer Builder — ana sınıf.
 *
 * @package QR_Menu_Suite
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/trait-settings-page.php';
require_once __DIR__ . '/trait-elementor.php';
require_once __DIR__ . '/trait-admin.php';
require_once __DIR__ . '/trait-frontend.php';
require_once __DIR__ . '/trait-live-preview.php';

/**
 * Header ve footer modülü.
 *
 * Varsayılan palet projenin dark-gold kimliğidir (siyah #0a0a0c + gold
 * #c9a84c); kullanıcı artık header görünümünü, logo boyutunu, ikon
 * renklerini ve hamburger panelini ayar sayfasından değiştirir.
 */
class QRMS_Header_Footer_Builder {

	use QRMS_HFB_Settings_Page;
	use QRMS_HFB_Elementor;
	use QRMS_HFB_Admin;
	use QRMS_HFB_Frontend;
	use QRMS_HFB_Live_Preview;

	/**
	 * Modül slug'ı.
	 */
	const MODULE = 'header-footer-builder';

	/**
	 * Çeviri modülünün dil seçici kısa kodu.
	 *
	 * Gevşek bağ: modül kapalıysa kısa kod kayıtlı olmaz, bayrak sessizce
	 * çıkmaz — hata üretilmez.
	 */
	const LANG_SHORTCODE = 'qrmenu_flags_only';

	/**
	 * Header ayar option anahtarı.
	 *
	 * @var string
	 */
	private $header_option = 'hfb_header_options';

	/**
	 * Footer ayar option anahtarı.
	 *
	 * @var string
	 */
	private $footer_option = 'hfb_footer_options';

	/**
	 * Hamburger panel ayar option anahtarı.
	 *
	 * @var string
	 */
	private $hamburger_option = 'hfb_hamburger_options';

	/**
	 * Logo genişlik aralığı (px).
	 */
	const LOGO_WIDTH_MIN = 80;
	const LOGO_WIDTH_MAX = 320;

	/**
	 * Hamburger panelindeki logo genişlik alt sınırı (px).
	 *
	 * Header logosu bir marka bloğudur ve 80px'in altında okunmaz; panel
	 * logosu ise tek sütunlu bir listenin başında durur ve çok daha küçük
	 * kullanılmak istenir. Bu yüzden alt sınır yalnızca panel için
	 * gevşetilir — header/footer LOGO_WIDTH_MIN'i kullanmaya devam eder.
	 */
	const PANEL_LOGO_WIDTH_MIN = 50;

	/**
	 * Logo yükseklik aralığı (px). 0 = otomatik oran.
	 */
	const LOGO_HEIGHT_MIN = 24;
	const LOGO_HEIGHT_MAX = 200;

	/**
	 * Header içerik genişliği aralığı (px). 0 = tam genişlik (max-width: none).
	 */
	const CONTENT_WIDTH_MIN = 960;
	const CONTENT_WIDTH_MAX = 1600;

	/**
	 * Header iç boşluk aralıkları (px). Mobil ayrı ve daha dar tutulur.
	 */
	const PADDING_X_MIN        = 0;
	const PADDING_X_MAX        = 80;
	const PADDING_Y_MIN        = 0;
	const PADDING_Y_MAX        = 40;
	const PADDING_X_MOBILE_MAX = 32;
	const PADDING_Y_MOBILE_MAX = 32;

	/**
	 * Yazı boyutu aralıkları (px).
	 *
	 * MOBILE seti footer'ın masaüstü/mobil ayrımı içindir. Hamburger paneli
	 * yalnızca mobilde açıldığı için tek bir sete indirgenmiştir ve
	 * FONT_SIZE_MIN/MAX kullanır.
	 */
	const FONT_SIZE_MIN         = 12;
	const FONT_SIZE_MAX         = 32;
	const FONT_SIZE_MOBILE_MIN  = 12;
	const FONT_SIZE_MOBILE_MAX  = 28;

	/**
	 * Hamburger panel arka plan görselinin örtü opaklığı (%).
	 *
	 * 0 = görsel tamamen saydam (yalnızca zemin rengi görünür),
	 * 100 = görsel zemin rengini tümüyle kapatır.
	 */
	const PANEL_BG_OPACITY_MIN = 0;
	const PANEL_BG_OPACITY_MAX = 100;

	/**
	 * Header varsayılanları.
	 *
	 * @var array<string,mixed>
	 */
	private $header_defaults;

	/**
	 * Footer varsayılanları.
	 *
	 * @var array<string,mixed>
	 */
	private $footer_defaults;

	/**
	 * Hamburger panel varsayılanları.
	 *
	 * @var array<string,mixed>
	 */
	private $hamburger_defaults;

	/**
	 * Bu istekte hangi bölümler render edildi.
	 *
	 * Aynı sayfada kısa kod iki kez bulunursa (ör. hem Elementor şablonunda
	 * hem içerikte) ikinci çıktı basılmaz: mobil panel `id` çakışması ve
	 * çift sticky header oluşmasın.
	 *
	 * @var array<string,bool>
	 */
	private $rendered = array(
		'header' => false,
		'footer' => false,
	);

	/**
	 * Tek örnek.
	 *
	 * @var QRMS_Header_Footer_Builder|null
	 */
	private static $instance = null;

	/**
	 * Modülü başlatır.
	 *
	 * @return QRMS_Header_Footer_Builder
	 */
	public static function init() {
		if ( null === self::$instance ) {
			self::$instance = new self();
			self::$instance->register_hooks();
		}

		return self::$instance;
	}

	/**
	 * Kurulu örnek.
	 *
	 * @return QRMS_Header_Footer_Builder|null
	 */
	public static function instance() {
		return self::$instance;
	}

	/**
	 * Varsayılanları hazırlar.
	 */
	public function __construct() {
		$this->header_defaults = array(
			'logo'                     => 0,
			'brand_line1'              => 'QR MENU',
			'brand_line2'              => 'OFFİCİAL',
			'menu_id'                  => 0,
			'sticky'                   => 1,
			'sticky_blur'              => 0,
			'sticky_hide_on_scroll'    => 0,
			'skip_link'                => 1,
			'announce_enabled'         => 0,
			'announce_text'            => '',
			'announce_url'             => '',
			'announce_dismiss'         => 1,
			'no_google_fonts'          => 0,
			'cta_phone'                => '',
			'lang_show'                => 1,
			'lang_mobile_show'         => 1,
			'social_media'             => array(),
			'social_media_active'      => array( 'facebook', 'x', 'youtube' ),
			'logo_width_desktop'       => 160,
			'logo_height_desktop'      => 0,
			'logo_height_auto_desktop' => 1,
			'logo_width_tablet'        => 140,
			'logo_height_tablet'       => 0,
			'logo_height_auto_tablet'  => 1,
			'logo_width_mobile'        => 120,
			'logo_height_mobile'       => 0,
			'logo_height_auto_mobile'  => 1,
			'bg_color'                 => '#0a0a0c',
			'icon_color'               => '#c9a84c',
			'hamburger_icon_color'     => '#c9a84c',
			'content_width'            => 1200,
			'content_full_width'       => 0,
			'padding_x_desktop'        => 20,
			'padding_y_desktop'        => 12,
			'padding_x_mobile'         => 20,
			'padding_y_mobile'         => 12,
		);

		$this->footer_defaults = array(
			// Yerleşim: satır/sütun/blok ağacı. Boşken get_footer_options()
			// eski (veya salt varsayılan) tekil alanlardan tek seferlik bir
			// düzen üretir — bkz. build_default_footer_layout().
			'layout'                     => array(),

			// Logo elemanı — tüm Logo bloklarının tek, paylaşılan kaynağı.
			'logo'                       => 0,
			'brand_line1'                => 'QR MENU',
			'brand_line2'                => 'OFFİCİAL',
			'description'                => '',
			'logo_width_desktop'         => 160,
			'logo_height_desktop'        => 0,
			'logo_height_auto_desktop'   => 1,
			'logo_width_mobile'          => 120,
			'logo_height_mobile'         => 0,
			'logo_height_auto_mobile'    => 1,
			'brand_font_family'          => 'Playfair Display',
			'brand_font_color'           => '#f5f0e8',
			'brand_font_weight'          => 400,
			'brand_font_size_desktop'    => 16,
			'brand_font_size_mobile'     => 14,

			// Menü elemanı — her Menü bloğu (kaç tane olursa olsun) aynı
			// tipografiyi kullanır; içerik (hangi menü, başlık) blok bazlıdır.
			'menu_title_font_family'     => 'Playfair Display',
			'menu_title_font_color'      => '#c9a84c',
			'menu_title_font_weight'     => 600,
			'menu_title_font_size_desktop' => 18,
			'menu_title_font_size_mobile'  => 16,
			'menu_item_font_family'      => 'Playfair Display',
			'menu_item_font_color'       => '#f5f0e8',
			'menu_item_font_weight'      => 400,
			'menu_item_font_size_desktop' => 15,
			'menu_item_font_size_mobile'  => 14,
			'menu_item_hover_color'      => '#c9a84c',

			// Metin elemanı — iki boyut ön ayarı (gövde / küçük); her Metin
			// bloğu kendi içeriğini taşır, hangi ön ayarı kullanacağını seçer.
			'text_body_font_family'      => 'Playfair Display',
			'text_body_font_color'       => '#f5f0e8',
			'text_body_font_weight'      => 400,
			'text_body_font_size_desktop' => 15,
			'text_body_font_size_mobile'  => 14,
			'text_small_font_family'     => 'Playfair Display',
			'text_small_font_color'      => '#f5f0e8',
			'text_small_font_weight'     => 400,
			'text_small_font_size_desktop' => 13,
			'text_small_font_size_mobile'  => 12,

			// Görsel elemanı.
			'image_max_width_desktop'    => 200,
			'image_max_width_mobile'     => 160,
			'image_radius'               => 0,

			// Çalışma Saatleri elemanı — veri qr-calisma-saatleri modülünden
			// gelir; burada yalnızca başlık metni ve görünüm tutulur.
			'hours_title'                => 'Çalışma Saatlerimiz',
			'hours_title_font_family'    => 'Playfair Display',
			'hours_title_font_color'     => '#c9a84c',
			'hours_title_font_weight'    => 600,
			'hours_title_font_size_desktop' => 18,
			'hours_title_font_size_mobile'  => 16,
			'hours_item_font_family'     => 'Playfair Display',
			'hours_item_font_color'      => '#f5f0e8',
			'hours_item_font_weight'     => 400,
			'hours_item_font_size_desktop' => 14,
			'hours_item_font_size_mobile'  => 13,

			// İletişim elemanı — telefon/e-posta/adres/sosyal her zaman
			// birlikte gelir; İletişim bloğu bunları olduğu gibi basar.
			'phone'                      => '',
			'email'                      => '',
			'address'                    => '',
			'social_media'               => array(),
			'social_media_active'        => array( 'facebook', 'x', 'youtube' ),
			'contact_title'              => 'İletişim',
			'contact_title_font_family'  => 'Playfair Display',
			'contact_title_font_color'   => '#c9a84c',
			'contact_title_font_weight'  => 600,
			'contact_title_font_size_desktop' => 18,
			'contact_title_font_size_mobile'  => 16,
			'contact_item_font_family'   => 'Playfair Display',
			'contact_item_font_color'    => '#f5f0e8',
			'contact_item_font_weight'   => 400,
			'contact_item_font_size_desktop' => 14,
			'contact_item_font_size_mobile'  => 13,

			// Menü blokları açılır/kapanır (akordiyon): off | mobile | always.
			// Varsayılan 'mobile': dar ekranda başlığa dokununca liste açılır, geniş ekranda
			// her zaman açıktır. Yönetimden (Footer → Elemanlar → Menü) değiştirilir.
			'menu_accordion'             => 'mobile',

			// Telif Hakkı elemanı.
			'copyright'                  => '© ' . gmdate( 'Y' ) . ' ' . get_bloginfo( 'name' ),
			'copyright_font_family'      => 'Playfair Display',
			'copyright_font_color'       => '#f5f0e8',
			'copyright_font_weight'      => 400,
			'copyright_font_size_desktop' => 13,
			'copyright_font_size_mobile'  => 12,

			// Footer zemin rengi (yönetimden değiştirilebilir).
			'bg_color'                   => '#0a0a0c',

			// Garson/hesap çağrı butonları — yerleşimden bağımsız, sabit.
			'call_enabled'               => 0,
			'call_garson_label'          => 'Garson Çağır',
			'call_hesap_label'           => 'Hesap İste',
			'btn_bg_color'               => '#c9a84c',
			'btn_text_color'             => '#0a0a0c',
			'btn_shape'                  => 'pill',
			'btn_font_family'            => 'Playfair Display',
			'btn_font_size'              => 14,
			'btn_font_weight'            => 600,
		);

		$this->hamburger_defaults = array(
			'close_icon_color'     => '#c9a84c',
			'panel_bg_color'       => '#0a0a0c',
			'blocks'               => array(
				array(
					'id'      => 'blk_1',
					'type'    => 'logo',
					'enabled' => true,
					'align'   => 'center',
				),
				array(
					'id'      => 'blk_2',
					'type'    => 'menu',
					'enabled' => true,
					'align'   => 'center',
				),
				array(
					'id'      => 'blk_3',
					'type'    => 'social',
					'enabled' => true,
					'align'   => 'center',
				),
				array(
					'id'      => 'blk_4',
					'type'    => 'text',
					'enabled' => false,
					'align'   => 'center',
					'content' => '',
				),
			),
			'font_family'          => 'Playfair Display',
			'font_color'           => '#f5f0e8',

			/*
			 * Panel yalnızca mobilde açılır: header'da masaüstü hamburger
			 * ikonu yoktur. Bu yüzden yazı ve logo ölçüleri TEK settir —
			 * masaüstü/mobil ayrımı kaldırılmıştır (eski `*_desktop` /
			 * `*_mobile` kayıtları migrate_hamburger_breakpoints() ile
			 * buraya birleşir).
			 */
			'font_size'            => 16,
			'font_weight'          => 500,
			'font_align'           => 'center',

			/*
			 * Görünüm adımı. Varsayılanlar, adım eklenmeden ÖNCEKİ sabit
			 * görünümün birebir karşılığıdır: panel bu alanlar kaydedilmeden
			 * de bugünküyle aynı görünür.
			 *
			 * - Menü satırı/ok/ayraç ve sosyal çerçeve rengi eskiden
			 *   `--hfb-icon-color` (altın) üzerinden geliyordu.
			 * - Sosyal ikon zemini eskiden hiç boyanmıyordu; boş dize
			 *   "şeffaf" demektir ve CSS değişkeni hiç basılmaz.
			 * - Panel logosu eskiden header'ın mobil logo ölçüsünü
			 *   (120px + otomatik oran) kullanıyordu.
			 */
			'panel_bg_image'       => 0,
			'panel_bg_opacity'     => 100,
			'logo_width'           => 120,
			'logo_height'          => 0,
			'logo_height_auto'     => 1,
			'menu_link_color'      => '#f5f0e8',
			'menu_hover_color'     => '#c9a84c',
			'menu_divider_color'   => '#c9a84c',
			'menu_arrow_color'     => '#c9a84c',
			'social_border_color'  => '#c9a84c',
			'social_bg_color'      => '',
			'social_icon_color'    => '#c9a84c',
			'btn_bg_color'         => '#c9a84c',
			'btn_text_color'       => '#0a0a0c',
			'btn_shape'            => 'pill',
			'btn_font_family'      => 'Playfair Display',
			'btn_font_size'        => 15,
			'btn_font_weight'      => 600,
		);
	}

	/**
	 * Hook kayıtları.
	 *
	 * @return void
	 */
	/**
	 * Google Fonts yükleniyorsa bağlantıyı erkenden kurar (ilk boyama gecikmesini azaltır).
	 *
	 * @param array<int,mixed> $urls          Kaynak ipuçları.
	 * @param string           $relation_type İlişki türü.
	 * @return array<int,mixed>
	 */
	public function font_resource_hints( $urls, $relation_type ) {
		if ( 'preconnect' !== $relation_type || is_admin() || ! wp_style_is( 'hfb-fonts', 'enqueued' ) ) {
			return $urls;
		}

		$urls[] = 'https://fonts.googleapis.com';
		$urls[] = array(
			'href'        => 'https://fonts.gstatic.com',
			'crossorigin' => 'anonymous',
		);

		return $urls;
	}

	public function register_hooks() {
		add_shortcode( 'hfb_header', array( $this, 'shortcode_header' ) );
		add_shortcode( 'hfb_footer', array( $this, 'shortcode_footer' ) );

		QRMS_Shortcodes::register(
			self::MODULE,
			function () {
				return array(
					array(
						'tag'   => 'hfb_header',
						'title' => __( 'Header', 'qrms' ),
						'desc'  => __( 'Yapılandırılmış header bileşenini sayfaya yerleştirir. Elementor Shortcode widget\'ında kullanın.', 'qrms' ),
					),
					array(
						'tag'   => 'hfb_footer',
						'title' => __( 'Footer', 'qrms' ),
						'desc'  => __( 'Yapılandırılmış footer bileşenini sayfaya yerleştirir. Elementor Shortcode widget\'ında kullanın.', 'qrms' ),
					),
					array(
						'tag'   => 'qrms_iletisim',
						'title' => __( 'İletişim sayfası', 'qrms' ),
						'desc'  => __( 'Telefon, WhatsApp, e-posta, adres ve haritadan oluşan iletişim kartını basar. Bilgiler Header & Footer → İletişim Sayfası sekmesinden girilir; sayfa otomatik oluşturulur.', 'qrms' ),
					),
				);
			}
		);

		add_action( 'wp_enqueue_scripts', array( $this, 'maybe_enqueue_frontend_assets' ) );
		// Tema anahtarı: header çoğu sitede içerik içinde kısa kodla basılır
		// (head geçtikten sonra). Tercihin ilk boyamadan önce uygulanması için
		// küçük stil + tek satırlık betik her ön yüz sayfasında head'e girer.
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_tema_assets' ), 20 );
		add_action( 'wp_head', array( $this, 'print_tema_head_script' ), 2 );
		add_filter( 'wp_resource_hints', array( $this, 'font_resource_hints' ), 10, 2 );

		if ( ! is_admin() ) {
			return;
		}

		QRMS_Admin::register_module_page( self::MODULE, array( $this, 'render_admin_page' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
		add_action( 'wp_ajax_hfb_preview', array( $this, 'ajax_preview' ) );
	}
}
