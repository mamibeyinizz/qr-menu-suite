<?php
/**
 * Premium admin shell — presentation layer for QRMS admin screens.
 *
 * @package QR_Menu_Suite
 */

defined( 'ABSPATH' ) || exit;

if ( ! defined( 'QRMS_PREMIUM_SHELL' ) ) {
	define( 'QRMS_PREMIUM_SHELL', true );
}

/**
 * Wraps QRMS admin screens in the premium SaaS chrome.
 */
class QRMS_Admin_Shell {

	/**
	 * Hook registrations.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
		add_filter( 'admin_body_class', array( __CLASS__, 'body_class' ) );
		add_action( 'admin_notices', array( __CLASS__, 'render_open' ), -99999 );
		// Panel ekranlarında başka eklentilerin reklam/anket bildirimleri (Elementor, UAE…) basılmaz.
		add_action( 'in_admin_header', array( __CLASS__, 'yabanci_bildirimleri_kaldir' ), PHP_INT_MAX );
		add_action( 'admin_notices', array( __CLASS__, 'render_native_hybrid_back_link' ), 0 );
		add_action( 'admin_footer', array( __CLASS__, 'render_close' ), 99999 );
		add_action( 'load-edit-tags.php', array( __CLASS__, 'terim_metinlerini_sadelestir' ) );
		add_action( 'load-term.php', array( __CLASS__, 'terim_metinlerini_sadelestir' ) );
	}

	/**
	 * Menü kategorisi/alerjen/malzeme ekranında WordPress'in blog odaklı açıklamaları
	 * (Jazz → Bebop örneği, "slug" anlatımı) restoran diline çevrilir.
	 *
	 * @return void
	 */
	public static function terim_metinlerini_sadelestir() {
		$tax = isset( $_GET['taxonomy'] ) ? sanitize_key( wp_unslash( $_GET['taxonomy'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( 0 !== strpos( $tax, 'rma_' ) ) {
			return;
		}

		$metin = array(
			'The name is how it appears on your site.' => __( 'Menüde görünecek ad (ör. Çorbalar).', 'qrms' ),
			'The &#8220;slug&#8221; is the URL-friendly version of the name. It is usually all lowercase and contains only letters, numbers, and hyphens.' => __( 'Boş bırakabilirsiniz; sistem addan otomatik oluşturur.', 'qrms' ),
			'Assign a parent term to create a hierarchy. The term Jazz, for example, would be the parent of Bebop and Big Band.' => __( 'Alt kategori yapmak için seçin (ör. “Sıcak İçecekler” altında “Çaylar”). Çoğu menüde gerekmez.', 'qrms' ),
			'The description is not prominent by default; however, some themes may show it.' => __( 'İsteğe bağlı kısa açıklama; menüde kategori başlığının altında görünebilir.', 'qrms' ),
		);

		// WordPress 6.6+: açıklamalar taksonomi etiketlerinden basılır (kayıtta çevrilmiş olur).
		$tax_nesne = get_taxonomy( $tax );
		if ( $tax_nesne && isset( $tax_nesne->labels ) ) {
			$etiket = array(
				'name_field_description'   => 'The name is how it appears on your site.',
				'slug_field_description'   => 'The &#8220;slug&#8221; is the URL-friendly version of the name. It is usually all lowercase and contains only letters, numbers, and hyphens.',
				'parent_field_description' => 'Assign a parent term to create a hierarchy. The term Jazz, for example, would be the parent of Bebop and Big Band.',
				'desc_field_description'   => 'The description is not prominent by default; however, some themes may show it.',
			);
			foreach ( $etiket as $alan => $asil ) {
				if ( property_exists( $tax_nesne->labels, $alan ) ) {
					$tax_nesne->labels->{$alan} = $metin[ $asil ];
				}
			}
		}

		add_filter(
			'gettext',
			function ( $ceviri, $asil, $alan ) use ( $metin ) {
				return ( 'default' === $alan && isset( $metin[ $asil ] ) ) ? $metin[ $asil ] : $ceviri;
			},
			10,
			3
		);
	}

	/**
	 * Feature flag master switch.
	 *
	 * @return bool
	 */
	public static function is_enabled() {
		/**
		 * Premium shell master toggle.
		 *
		 * @param bool $enabled Default from QRMS_PREMIUM_SHELL constant.
		 */
		return (bool) apply_filters( 'qrms_premium_shell_enabled', (bool) QRMS_PREMIUM_SHELL );
	}

	/**
	 * Shell active on this request.
	 *
	 * @return bool
	 */
	public static function is_active() {
		if ( ! self::is_enabled() ) {
			return false;
		}

		if ( ! is_admin() ) {
			return false;
		}

		if ( class_exists( 'QRMS_SP_Rol' ) && QRMS_SP_Rol::yalniz_servis_mi() ) {
			return self::is_servis_panel_screen();
		}

		if ( ! current_user_can( QRMS_Admin::CAPABILITY ) ) {
			return false;
		}

		$active = self::is_qrms_admin_screen();

		/**
		 * Whether the premium shell should wrap the current admin screen.
		 *
		 * @param bool   $active Default from QRMS screen detection.
		 * @param string $page   Current `page` query arg (may be empty on native screens).
		 */
		return (bool) apply_filters( 'qrms_premium_shell_active', $active, self::get_request_page() );
	}

	/**
	 * Markup for module page titles that duplicate the shell header H1.
	 *
	 * Visual title stays for layout/CSS (Fix 10A.1); premium shell screens
	 * expose a single real H1 in the accessibility tree (h1.qrms-shell__title).
	 *
	 * @return string Leading space + aria-hidden attribute, or empty when shell is off.
	 */
	public static function duplicate_page_title_a11y_attr() {
		if ( ! self::is_active() ) {
			return '';
		}

		return ' aria-hidden="true"';
	}

	/**
	 * Premium shell hybrid ürün ekle/düzenle (native post.php) ekranı.
	 *
	 * @return bool
	 */
	public static function is_hybrid_product_editor_screen() {
		if ( ! self::is_active() || ! self::is_native_hybrid_screen() ) {
			return false;
		}

		return class_exists( 'RMA_Urun_Editor' ) && RMA_Urun_Editor::ekran_mi();
	}

	/**
	 * Whether the current user is on the servis panel screen only.
	 *
	 * @return bool
	 */
	public static function is_servis_panel_screen() {
		if ( ! defined( 'QRMS_SP_PANEL_SAYFA' ) ) {
			return false;
		}

		return QRMS_SP_PANEL_SAYFA === self::get_request_page();
	}

	/**
	 * QRMS plugin admin screen (suite pages, subpages, hybrid native menu screens).
	 *
	 * @return bool
	 */
	public static function is_qrms_admin_screen() {
		$page = self::get_request_page();

		if ( QRMS_Admin::is_plugin_screen() ) {
			return true;
		}

		if ( '' !== $page && QRMS_Admin::is_module_subpage( $page ) ) {
			return true;
		}

		return self::is_native_hybrid_screen();
	}

	/**
	 * Restoran Menü native WordPress CPT/taxonomy screens (hybrid shell).
	 *
	 * @return bool
	 */
	public static function is_native_hybrid_screen() {
		return function_exists( 'qrms_module_restoran_menu_ekranimiz_mi' )
			&& qrms_module_restoran_menu_ekranimiz_mi();
	}

	/**
	 * Current admin `page` query argument.
	 *
	 * @return string
	 */
	public static function get_request_page() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
	}

	/**
	 * Visually hides core wp-admin chrome on shell screens (inline — keeps repo CSS scan clean).
	 *
	 * @return string
	 */
	private static function chrome_hide_css() {
		$css = 'body.qrms-premium-shell-active #adminmenuback,'
			. 'body.qrms-premium-shell-active #adminmenuwrap,'
			. 'body.qrms-premium-shell-active #wpadminbar{'
			. 'position:absolute;width:1px;height:1px;padding:0;margin:-1px;overflow:hidden;'
			. 'clip:rect(0,0,0,0);white-space:nowrap;border:0;}'
			. 'body.qrms-premium-shell-active #wpcontent,'
			. 'body.qrms-premium-shell-active #wpbody,'
			. 'body.qrms-premium-shell-active #wpbody-content{margin:0;padding:0;}'
			. 'body.qrms-premium-shell-active #wpcontent{margin-left:0!important;}'
			. 'body.qrms-premium-shell-active #wpbody-content{padding-bottom:0;}'
			. 'body.qrms-premium-shell-active #wpfooter{display:none;}'
			. 'html.wp-toolbar:has(body.qrms-premium-shell-active){padding-top:0!important;}';

		if ( ! self::is_native_hybrid_screen() ) {
			$css .= 'body.qrms-premium-shell-active #screen-meta,'
				. 'body.qrms-premium-shell-active #screen-meta-links{display:none;}';
		}

		return $css;
	}

	/**
	 * @param string $classes Space-separated admin body classes.
	 * @return string
	 */
	public static function body_class( $classes ) {
		if ( ! self::is_active() ) {
			return $classes;
		}

		$classes .= ' qrms-premium-shell qrms-premium-shell-active';

		if ( self::is_native_hybrid_screen() ) {
			$classes .= ' qrms-premium-shell-hybrid';
		}

		if ( class_exists( 'QRMS_SP_Rol' ) && QRMS_SP_Rol::yalniz_servis_mi() ) {
			$classes .= ' qrms-premium-shell-servis';
		}

		return trim( $classes );
	}

	/**
	 * @return void
	 */
	public static function enqueue_assets() {
		if ( ! self::is_active() ) {
			return;
		}

		self::ensure_qrms_admin_assets();

		wp_enqueue_style(
			'qrms-admin-shell',
			QRMS_PLUGIN_URL . 'assets/css/admin-shell.css',
			array( 'qrms-admin' ),
			QRMS_Helpers::asset_version( 'assets/css/admin-shell.css' )
		);

		wp_add_inline_style( 'qrms-admin-shell', self::chrome_hide_css() );

		// Tek tipografi ölçeği: modül stillerinden SONRA yüklenir (bağımlılık değil, admin_print_styles sırası).
		wp_enqueue_style(
			'qrms-admin-type',
			QRMS_PLUGIN_URL . 'assets/css/admin-type.css',
			array( 'qrms-admin-shell' ),
			QRMS_Helpers::asset_version( 'assets/css/admin-type.css' )
		);
		add_action( 'admin_head', array( __CLASS__, 'font_preload' ), 1 );

		wp_enqueue_script(
			'qrms-admin-shell',
			QRMS_PLUGIN_URL . 'assets/js/admin-shell.js',
			array(),
			QRMS_Helpers::asset_version( 'assets/js/admin-shell.js' ),
			true
		);

		if ( class_exists( 'QRMS_Ozellik_Arama' ) && QRMS_Ozellik_Arama::dizin() ) {
			wp_enqueue_script(
				'qrms-ozellik-arama',
				QRMS_PLUGIN_URL . 'assets/js/ozellik-arama.js',
				array(),
				QRMS_Helpers::asset_version( 'assets/js/ozellik-arama.js' ),
				true
			);

			wp_localize_script(
				'qrms-ozellik-arama',
				'qrmsOzAra',
				array(
					'dizin' => QRMS_Ozellik_Arama::dizin(),
					'metin' => array(
						'yok'   => __( 'Sonuç yok. Başka bir kelime deneyin (ör. sipariş, logo, saat).', 'qrms' ),
						'sonuc' => __( '%d sonuç', 'qrms' ),
					),
				)
			);
		}

		wp_localize_script(
			'qrms-admin-shell',
			'qrmsShell',
			array(
				'drawerLabel' => __( 'Ana menü', 'qrms' ),
				'openMenu'    => __( 'Menüyü aç', 'qrms' ),
				'closeMenu'   => __( 'Menüyü kapat', 'qrms' ),
			)
		);
	}

	/**
	 * Loads shared QRMS admin assets when the screen is hybrid/native (admin.css is otherwise skipped).
	 *
	 * @return void
	 */
	private static function ensure_qrms_admin_assets() {
		if ( wp_style_is( 'qrms-admin', 'enqueued' ) ) {
			return;
		}

		wp_enqueue_style( 'dashicons' );

		wp_enqueue_style(
			'qrms-admin',
			QRMS_PLUGIN_URL . 'assets/css/admin.css',
			array(),
			QRMS_Helpers::asset_version( 'assets/css/admin.css' )
		);

		wp_enqueue_script(
			'qrms-admin',
			QRMS_PLUGIN_URL . 'assets/js/admin.js',
			array(),
			QRMS_Helpers::asset_version( 'assets/js/admin.js' ),
			true
		);
	}

	/**
	 * Opens shell markup (content area stays open until admin_footer).
	 *
	 * @return void
	 */
	public static function render_open() {
		if ( ! self::is_active() ) {
			return;
		}

		$user   = wp_get_current_user();
		$nav    = self::build_sidebar_nav();
		$header = self::get_header_context();
		$role   = ( class_exists( 'QRMS_SP_Rol' ) && QRMS_SP_Rol::yalniz_servis_mi() )
			? __( 'Servis Personeli', 'qrms' )
			: __( 'Yönetici', 'qrms' );

		$content_class = 'qrms-shell__content';
		if ( self::is_native_hybrid_screen() ) {
			$content_class .= ' qrms-shell__content--hybrid';
		}
		?>
		<div class="qrms-shell" id="qrms-shell">
			<div class="qrms-shell__backdrop" id="qrms-shell-backdrop" hidden aria-hidden="true"></div>
			<aside class="qrms-shell__sidebar" id="qrms-shell-sidebar" aria-label="<?php esc_attr_e( 'QR Menü ana gezinme', 'qrms' ); ?>">
				<div class="qrms-shell__drawer-top">
					<?php QRMS_Brand_Identity::render_shell_brand(); ?>
					<button
						type="button"
						class="qrms-shell__drawer-close"
						id="qrms-shell-drawer-close"
						aria-label="<?php echo esc_attr( self::l10n( 'closeMenu' ) ); ?>"
					>
						<span class="qrms-shell__drawer-close-icon" aria-hidden="true"></span>
					</button>
				</div>
				<nav class="qrms-shell__nav" aria-label="<?php esc_attr_e( 'Panel', 'qrms' ); ?>">
					<ul class="qrms-shell__nav-list">
						<?php foreach ( $nav as $item ) : ?>
							<?php self::render_sidebar_row( $item ); ?>
						<?php endforeach; ?>
					</ul>
				</nav>
				<div class="qrms-shell__sidebar-foot">
					<?php if ( ! ( class_exists( 'QRMS_SP_Rol' ) && QRMS_SP_Rol::yalniz_servis_mi() ) ) : ?>
						<?php self::render_nav_item( self::get_settings_nav_item() ); ?>
					<?php endif; ?>
					<?php if ( current_user_can( 'manage_options' ) && ! ( class_exists( 'QRMS_SP_Rol' ) && QRMS_SP_Rol::yalniz_servis_mi() ) ) : ?>
						<a class="qrms-shell__wp-admin-link" href="<?php echo esc_url( QRMS_Admin_Shell_Auth::wordpress_admin_url() ); ?>">
							<span class="qrms-shell__wp-admin-icon dashicons dashicons-wordpress" aria-hidden="true"></span>
							<span class="qrms-shell__wp-admin-label"><?php esc_html_e( 'WordPress Yönetimi', 'qrms' ); ?></span>
						</a>
					<?php endif; ?>
					<?php self::render_account_control( $user, $role, 'sidebar' ); ?>
				</div>
			</aside>
			<div class="qrms-shell__main">
				<header class="qrms-shell__header">
					<div class="qrms-shell__header-start">
						<button type="button" class="qrms-shell__menu-toggle" id="qrms-shell-menu-toggle" aria-expanded="false" aria-controls="qrms-shell-sidebar">
							<span class="qrms-shell__menu-toggle-bar" aria-hidden="true"></span>
							<span class="qrms-shell__menu-toggle-bar" aria-hidden="true"></span>
							<span class="qrms-shell__menu-toggle-bar" aria-hidden="true"></span>
							<span class="qrms-shell__sr-only"><?php echo esc_html( self::l10n( 'openMenu' ) ); ?></span>
						</button>
						<div class="qrms-shell__titles">
							<?php self::render_breadcrumb( (string) $header['breadcrumb'], (string) $header['title'] ); ?>
							<h1 class="qrms-shell__title"><?php echo esc_html( $header['title'] ); ?></h1>
						</div>
					</div>
					<?php self::render_ozellik_arama(); ?>
					<div class="qrms-shell__header-end">
						<?php
						/**
						 * Üst çubuğa modüllerin hızlı eylem düğmeleri (hesap menüsünün solu).
						 * Düğme çıktısı `.qrms-shell__action` sınıfını kullanmalıdır.
						 */
						do_action( 'qrms_panel_header_actions' );
						self::render_account_control( $user, $role, 'header' );
						?>
					</div>
				</header>
				<div class="<?php echo esc_attr( $content_class ); ?>" id="qrms-shell-content">
		<?php
		self::render_yon_bilgisi();

		self::$sayfa_basligi = (string) $header['title'];
		if ( apply_filters( 'qrms_panel_baslik_duzeni', true ) ) {
			ob_start();
			self::$tampon_seviyesi = ob_get_level();
		}
	}

	/**
	 * Panel başlığı (render_close'da tekrar eden H1'i tanımak için).
	 *
	 * @var string
	 */
	private static $sayfa_basligi = '';

	/**
	 * render_open'ın açtığı çıktı tamponunun seviyesi (0: açılmadı).
	 *
	 * @var int
	 */
	private static $tampon_seviyesi = 0;

	/**
	 * Manrope'u erken yükler (Türkçe harfler latin-ext dosyasından gelir).
	 *
	 * @return void
	 */
	public static function font_preload() {
		foreach ( array( 'manrope-var-latin.woff2', 'manrope-var-latin-ext.woff2' ) as $dosya ) {
			printf( '<link rel="preload" href="%s" as="font" type="font/woff2" crossorigin>' . "\n", esc_url( QRMS_PLUGIN_URL . 'assets/fonts/' . $dosya ) );
		}
	}

	/**
	 * Sayfa içeriğindeki başlıkları tek hiyerarşiye sokar.
	 *
	 * - Tek H1 paneldedir: içerikteki H1, panel başlığıyla aynıysa gizlenir
	 *   (.qrms-baslik-tekrar), farklıysa H2 olur.
	 * - Seviye atlanmaz: bir başlık, öncekinden en fazla bir seviye derin olabilir (H1→H3 ⇒ H2).
	 * - Boş başlıklar (metinsiz) başlık olmaktan çıkar (div).
	 * - Sayfanın ilk başlığı panel başlığını tekrar ediyorsa gizlenir.
	 * - Önizleme/maket alanları ile script/template/textarea içerikleri dokunulmaz.
	 *
	 * @param string $html İçerik.
	 * @param string $baslik Panel başlığı.
	 * @return string
	 */
	public static function basliklari_duzenle( $html, $baslik ) {
		if ( '' === $html || false === stripos( $html, '<h' ) ) {
			return $html;
		}

		$katla = function ( $t ) {
			$t = html_entity_decode( wp_strip_all_tags( (string) $t ), ENT_QUOTES, 'UTF-8' );
			$t = preg_replace( '/[^\p{L}\p{N}]+/u', ' ', $t );
			return trim( function_exists( 'mb_strtolower' ) ? mb_strtolower( $t, 'UTF-8' ) : strtolower( $t ) );
		};

		$hedef  = $katla( $baslik );
		$yigin  = array(); // [ [orijinal seviye, yeni seviye], ... ] — kardeşler aynı seviyeyi alır.
		$ilk    = true;

		// Dokunulmayacak bloklar parçalara ayrılır; yalnız çift indeksli parçalar işlenir.
		$parcalar = preg_split( '#(<(script|template|textarea|style)\b[^>]*>.*?</\2>)#is', $html, -1, PREG_SPLIT_DELIM_CAPTURE );
		if ( ! is_array( $parcalar ) ) {
			return $html;
		}

		$sonuc = '';
		$adet  = count( $parcalar );
		for ( $i = 0; $i < $adet; $i++ ) {
			$p = $parcalar[ $i ];
			// DELIM_CAPTURE: [metin, blok, etiket-adı, metin, blok, etiket-adı, ...].
			if ( 1 === $i % 3 ) {
				$sonuc .= $p;
				continue;
			}
			if ( 2 === $i % 3 ) {
				continue;
			}

			$sonuc .= preg_replace_callback(
				'#<h([1-6])(\s[^>]*)?>(.*?)</h\1\s*>#is',
				function ( $m ) use ( $katla, $hedef, &$yigin, &$ilk ) {
					$seviye = (int) $m[1];
					$ozn    = isset( $m[2] ) ? (string) $m[2] : '';
					$ic     = $m[3];

					if ( preg_match( '/class\s*=\s*["\'][^"\']*(onizleme|preview|qrms-lp-)/i', $ozn ) ) {
						return $m[0];
					}

					$metin = $katla( $ic );

					if ( '' === $metin ) {
						return '<div' . $ozn . '>' . $ic . '</div>';
					}

					$gizle = function ( $ozn ) {
						if ( preg_match( '/class\s*=\s*(["\'])/i', $ozn ) ) {
							return preg_replace( '/class\s*=\s*(["\'])/i', 'class=$1qrms-baslik-tekrar ', $ozn, 1 );
						}
						return $ozn . ' class="qrms-baslik-tekrar"';
					};

					if ( 1 === $seviye ) {
						if ( '' !== $hedef && ( $metin === $hedef || false !== strpos( $ozn, 'aria-hidden' ) ) ) {
							return '<div' . $gizle( $ozn ) . '>' . $ic . '</div>';
						}
						$seviye = 2;
					}

					// Üstteki eşit/derin başlıklar kapanır; yeni seviye = ebeveyn + 1 (H1 panelde).
					while ( $yigin && end( $yigin )[0] >= $seviye ) {
						array_pop( $yigin );
					}
					$yeni    = $yigin ? min( 6, end( $yigin )[1] + 1 ) : 2;
					$yigin[] = array( $seviye, $yeni );
					$seviye  = $yeni;

					// İlk bölüm başlığı panel başlığını tekrar ediyorsa ekrandan kalkar ama
					// ekran okuyucu için yerinde durur (alttaki kartların seviyesi bozulmasın).
					if ( $ilk && '' !== $hedef && $metin === $hedef ) {
						$ilk = false;
						$ozn = preg_match( '/class\s*=\s*["\']/i', $ozn )
							? preg_replace( '/class\s*=\s*(["\'])/i', 'class=$1qrms-shell__sr-only ', $ozn, 1 )
							: $ozn . ' class="qrms-shell__sr-only"';
					}
					$ilk = false;

					return '<h' . $seviye . $ozn . '>' . $ic . '</h' . $seviye . '>';
				},
				$p
			);
		}

		return $sonuc;
	}

	/**
	 * Breadcrumb: sayfa başlığını tekrar etmez (başlık hemen altında H1); mobilde
	 * yalnız bir üst bölüm görünür (uzun yol menü düğmesini sıkıştırıyordu).
	 *
	 * @param string $yol    "Grup / Modül / Sayfa".
	 * @param string $baslik Sayfa başlığı.
	 * @return void
	 */
	private static function render_breadcrumb( $yol, $baslik ) {
		$parcalar = array_values( array_filter( array_map( 'trim', explode( ' / ', $yol ) ), 'strlen' ) );
		$katla    = function ( $t ) {
			return function_exists( 'mb_strtolower' ) ? mb_strtolower( trim( $t ), 'UTF-8' ) : strtolower( trim( $t ) );
		};

		while ( count( $parcalar ) > 1 && $katla( end( $parcalar ) ) === $katla( $baslik ) ) {
			array_pop( $parcalar );
		}
		// Tek parça ve başlıkla aynıysa (ör. "Genel Bakış") yine de bağlam olarak kalır.

		$son = array_pop( $parcalar );
		echo '<p class="qrms-shell__breadcrumb">';
		foreach ( $parcalar as $p ) {
			echo '<span class="qrms-shell__bc-ust">' . esc_html( $p ) . ' / </span>';
		}
		echo '<span class="qrms-shell__bc-son">' . esc_html( (string) $son ) . '</span></p>';
	}

	/**
	 * Genel bakış ve modül ana sayfalarında "Nereden başlamalıyım?" kutusu.
	 *
	 * @return void
	 */
	private static function render_yon_bilgisi() {
		if ( ! class_exists( 'QRMS_Yon_Bilgisi' ) || ( class_exists( 'QRMS_SP_Rol' ) && QRMS_SP_Rol::yalniz_servis_mi() ) ) {
			return;
		}

		$page = self::get_request_page();

		if ( QRMS_Admin::MENU_SLUG === $page ) {
			QRMS_Yon_Bilgisi::render( '_genel' );
			return;
		}

		$modul = self::module_slug_for_hub_page( $page );
		if ( '' !== $modul ) {
			QRMS_Yon_Bilgisi::render( $modul );
		}
	}

	/**
	 * Başlıktaki özellik arama kutusu (dizin boşsa basılmaz).
	 *
	 * @return void
	 */
	public static function render_ozellik_arama() {
		if ( ! class_exists( 'QRMS_Ozellik_Arama' ) || ! QRMS_Ozellik_Arama::dizin() ) {
			return;
		}
		?>
		<div class="qrms-oz" id="qrms-oz" role="search">
			<button type="button" class="qrms-oz__ac" id="qrms-oz-ac" aria-controls="qrms-oz-kutu" aria-expanded="false">
				<span class="dashicons dashicons-search" aria-hidden="true"></span>
				<span class="qrms-shell__sr-only"><?php esc_html_e( 'Özellik ara', 'qrms' ); ?></span>
			</button>
			<div class="qrms-oz__kutu" id="qrms-oz-kutu">
				<span class="qrms-oz__ikon dashicons dashicons-search" aria-hidden="true"></span>
				<label class="qrms-shell__sr-only" for="qrms-oz-girdi"><?php esc_html_e( 'Özellik ara', 'qrms' ); ?></label>
				<input
					type="search"
					id="qrms-oz-girdi"
					class="qrms-oz__girdi"
					placeholder="<?php esc_attr_e( 'Özellik ara… (ör. masa, çeviri, kampanya)', 'qrms' ); ?>"
					autocomplete="off"
					spellcheck="false"
					enterkeyhint="go"
					role="combobox"
					aria-autocomplete="list"
					aria-expanded="false"
					aria-controls="qrms-oz-liste"
				>
				<kbd class="qrms-oz__kisayol" aria-hidden="true">/</kbd>
				<button type="button" class="qrms-oz__kapat" id="qrms-oz-kapat">
					<span aria-hidden="true">×</span>
					<span class="qrms-shell__sr-only"><?php esc_html_e( 'Aramayı kapat', 'qrms' ); ?></span>
				</button>
				<ul class="qrms-oz__liste" id="qrms-oz-liste" role="listbox" hidden></ul>
				<p class="qrms-shell__sr-only" id="qrms-oz-durum" role="status" aria-live="polite"></p>
			</div>
		</div>
		<?php
	}

	/**
	 * Closes shell content wrapper.
	 *
	 * @return void
	 */
	public static function render_close() {
		if ( ! self::is_active() ) {
			return;
		}

		if ( self::$tampon_seviyesi > 0 && ob_get_level() === self::$tampon_seviyesi ) {
			self::$tampon_seviyesi = 0;
			echo self::basliklari_duzenle( (string) ob_get_clean(), self::$sayfa_basligi ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- zaten basılmış sayfa çıktısı.
		}
		?>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * @param string $key openMenu|closeMenu|accountMenu|logout.
	 * @return string
	 */
	private static function l10n( $key ) {
		$map = array(
			'openMenu'    => __( 'Menüyü aç', 'qrms' ),
			'closeMenu'   => __( 'Menüyü kapat', 'qrms' ),
			'accountMenu' => __( 'Hesap menüsü', 'qrms' ),
			'logout'      => __( 'Çıkış Yap', 'qrms' ),
		);

		return isset( $map[ $key ] ) ? $map[ $key ] : '';
	}

	/**
	 * Sidebar / header hesap kontrolü (dropdown + güvenli çıkış).
	 *
	 * @param WP_User $user       Oturum.
	 * @param string  $role       Görünen rol etiketi.
	 * @param string  $placement  sidebar|header.
	 * @return void
	 */
	private static function render_account_control( $user, $role, $placement ) {
		$placement = 'header' === $placement ? 'header' : 'sidebar';
		$menu_id   = 'qrms-shell-account-menu-' . $placement;
		$trigger_id = 'qrms-shell-account-trigger-' . $placement;
		$logout_url = QRMS_Admin_Shell_Auth::shell_logout_url();
		$initials   = self::user_initials( $user );
		$name       = $user->display_name;
		?>
		<div class="qrms-shell__account-wrap qrms-shell__account-wrap--<?php echo esc_attr( $placement ); ?>">
			<button
				type="button"
				class="qrms-shell__account-trigger"
				id="<?php echo esc_attr( $trigger_id ); ?>"
				aria-expanded="false"
				aria-haspopup="true"
				aria-controls="<?php echo esc_attr( $menu_id ); ?>"
			>
				<span class="qrms-shell__account-avatar<?php echo 'header' === $placement ? ' qrms-shell__account-avatar--sm' : ''; ?>" aria-hidden="true"><?php echo esc_html( $initials ); ?></span>
				<?php if ( 'sidebar' === $placement ) : ?>
					<span class="qrms-shell__account-meta">
						<span class="qrms-shell__account-name"><?php echo esc_html( $name ); ?></span>
						<span class="qrms-shell__account-role"><?php echo esc_html( $role ); ?></span>
					</span>
				<?php else : ?>
					<span class="qrms-shell__account-name"><?php echo esc_html( $name ); ?></span>
				<?php endif; ?>
				<span class="qrms-shell__sr-only"><?php echo esc_html( self::l10n( 'accountMenu' ) ); ?></span>
			</button>
			<div class="qrms-shell__account-menu" id="<?php echo esc_attr( $menu_id ); ?>" role="menu" hidden>
				<div class="qrms-shell__account-menu-meta" role="none">
					<span class="qrms-shell__account-name"><?php echo esc_html( $name ); ?></span>
					<span class="qrms-shell__account-role"><?php echo esc_html( $role ); ?></span>
				</div>
				<div class="qrms-shell__account-menu-divider" role="separator"></div>
				<a class="qrms-shell__account-logout" role="menuitem" href="<?php echo esc_url( $logout_url ); ?>">
					<?php echo esc_html( self::l10n( 'logout' ) ); ?>
				</a>
			</div>
		</div>
		<?php
	}

	/**
	 * Sidebar rows from existing menu groups (license + capability aware).
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private static function build_sidebar_nav() {
		if ( class_exists( 'QRMS_SP_Rol' ) && QRMS_SP_Rol::yalniz_servis_mi() ) {
			return array(
				self::nav_link_item(
					defined( 'QRMS_SP_PANEL_SAYFA' ) ? QRMS_SP_PANEL_SAYFA : QRMS_Admin::get_module_page_slug( 'qr-servis-paneli' ),
					__( 'Servis Paneli', 'qrms' ),
					true
				),
			);
		}

		$ctx   = self::resolve_screen_context();
		$rows  = array();
		$rows[] = self::nav_link_item( QRMS_Admin::MENU_SLUG, __( 'Genel Bakış', 'qrms' ), self::is_nav_current( QRMS_Admin::MENU_SLUG, $ctx ) );

		foreach ( QRMS_Admin::get_menu_groups() as $group ) {
			$group_items = array();

			foreach ( (array) $group['items'] as $page_slug ) {
				if ( QRMS_Admin::MENU_SLUG === $page_slug || QRMS_Admin::SETTINGS_SLUG === $page_slug ) {
					continue;
				}

				if ( ! self::user_can_view_menu_slug( $page_slug ) ) {
					continue;
				}

				$group_items[] = self::nav_link_item(
					$page_slug,
					self::label_for_menu_slug( $page_slug ),
					self::is_nav_current( $page_slug, $ctx )
				);
			}

			if ( empty( $group_items ) ) {
				continue;
			}

			$rows[] = array(
				'type'  => 'group',
				'title' => isset( $group['title'] ) ? (string) $group['title'] : '',
			);

			foreach ( $group_items as $item ) {
				$rows[] = $item;
			}
		}

		/**
		 * Premium shell sidebar rows (after defaults).
		 *
		 * @param array $rows  Nav rows (links + group headers).
		 * @param array $ctx   Screen context from resolve_screen_context().
		 */
		return apply_filters( 'qrms_premium_shell_nav', $rows, $ctx );
	}

	/**
	 * Kenar çubuğu satırları (özellik araması dizini için).
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function arama_nav_satirlari() {
		return self::build_sidebar_nav();
	}

	/**
	 * Panel (kabuk) ekranlarında, bu eklentinin dışındaki kodun bildirimlerini kaldırır.
	 *
	 * Elementor'un "Web tasarımının geleceği", Ultimate Addons'un "Help shape the future" gibi
	 * reklam/anket kutuları restoran sahibinin panelini dolduruyordu. Bir geri çağrının
	 * tanımlandığı dosya bu eklentinin klasöründe değilse kaldırılır (kendi lisans ve
	 * kaydetme bildirimlerimiz kalır). Yalnız panel ekranlarını etkiler; WordPress
	 * yönetiminin diğer sayfaları ve WordPress güncelleme ekranı olduğu gibi kalır.
	 *
	 * @return void
	 */
	public static function yabanci_bildirimleri_kaldir() {
		global $wp_filter;

		if ( ! self::is_active() ) {
			return;
		}

		/**
		 * Panelde başka eklentilerin bildirimleri gizlensin mi?
		 *
		 * @param bool $gizle Varsayılan true.
		 */
		if ( ! apply_filters( 'qrms_panel_yabanci_bildirimleri_gizle', true ) ) {
			return;
		}

		$kok = wp_normalize_path( QRMS_PLUGIN_DIR );

		foreach ( array( 'admin_notices', 'all_admin_notices', 'network_admin_notices', 'user_admin_notices' ) as $kanca ) {
			if ( empty( $wp_filter[ $kanca ] ) || ! is_object( $wp_filter[ $kanca ] ) ) {
				continue;
			}

			foreach ( (array) $wp_filter[ $kanca ]->callbacks as $oncelik => $geri_cagrilar ) {
				foreach ( (array) $geri_cagrilar as $kayit ) {
					if ( empty( $kayit['function'] ) ) {
						continue;
					}

					$dosya = self::geri_cagri_dosyasi( $kayit['function'] );

					// Dosyası bulunamayan (ör. dahili PHP fonksiyonu) geri çağrıya dokunulmaz.
					if ( '' === $dosya || 0 === strpos( wp_normalize_path( $dosya ), $kok ) ) {
						continue;
					}

					remove_action( $kanca, $kayit['function'], $oncelik );
				}
			}
		}
	}

	/**
	 * Bir geri çağrının tanımlandığı dosya.
	 *
	 * @param mixed $geri_cagri Geri çağrı.
	 * @return string
	 */
	private static function geri_cagri_dosyasi( $geri_cagri ) {
		try {
			if ( is_string( $geri_cagri ) && false !== strpos( $geri_cagri, '::' ) ) {
				$geri_cagri = explode( '::', $geri_cagri, 2 );
			}

			if ( is_array( $geri_cagri ) && 2 === count( $geri_cagri ) ) {
				$yansima = new ReflectionMethod( $geri_cagri[0], (string) $geri_cagri[1] );
			} elseif ( is_string( $geri_cagri ) || $geri_cagri instanceof Closure ) {
				$yansima = new ReflectionFunction( $geri_cagri );
			} elseif ( is_object( $geri_cagri ) && method_exists( $geri_cagri, '__invoke' ) ) {
				$yansima = new ReflectionMethod( $geri_cagri, '__invoke' );
			} else {
				return '';
			}

			$dosya = $yansima->getFileName();

			return is_string( $dosya ) ? $dosya : '';
		} catch ( ReflectionException $e ) {
			return '';
		}
	}

	/**
	 * @param string $page_slug Menu row slug.
	 * @param string $label     Link label.
	 * @param bool   $current   Active state.
	 * @return array<string,mixed>
	 */
	private static function nav_link_item( $page_slug, $label, $current ) {
		return array(
			'type'     => 'link',
			'label'    => $label,
			'url'      => admin_url( 'admin.php?page=' . rawurlencode( $page_slug ) ),
			'current'  => $current,
			'dashicon' => QRMS_Admin::get_menu_row_icon( $page_slug ),
		);
	}

	/**
	 * @param string $page_slug Admin menu row slug.
	 * @return bool
	 */
	private static function user_can_view_menu_slug( $page_slug ) {
		if ( QRMS_Admin::MENU_SLUG === $page_slug ) {
			return current_user_can( QRMS_Admin::CAPABILITY );
		}

		if ( QRMS_Admin::SETTINGS_SLUG === $page_slug ) {
			return current_user_can( QRMS_Admin::CAPABILITY );
		}

		if ( QRMS_Admin::SHORTCODES_SLUG === $page_slug ) {
			return QRMS_Shortcodes::has_any() && current_user_can( QRMS_Admin::CAPABILITY );
		}

		$prefix = QRMS_Admin::MODULE_PAGE_PREFIX;
		if ( 0 !== strpos( (string) $page_slug, $prefix ) ) {
			return false;
		}

		$module = substr( (string) $page_slug, strlen( $prefix ) );
		if ( ! QRMS_Helpers::is_valid_module( $module ) ) {
			return false;
		}

		if ( ! in_array( $module, QRMS_License_Client::get_active_modules(), true ) ) {
			return false;
		}

		return current_user_can( QRMS_Admin::get_module_page_capability( $module ) );
	}

	/**
	 * @param string $page_slug Menu row slug.
	 * @return string
	 */
	private static function label_for_menu_slug( $page_slug ) {
		if ( QRMS_Admin::SHORTCODES_SLUG === $page_slug ) {
			return __( 'Entegrasyonlar & Kısa Kodlar', 'qrms' );
		}

		$prefix = QRMS_Admin::MODULE_PAGE_PREFIX;
		if ( 0 === strpos( (string) $page_slug, $prefix ) ) {
			$module = substr( (string) $page_slug, strlen( $prefix ) );
			if ( QRMS_Helpers::is_valid_module( $module ) ) {
				return QRMS_Helpers::get_module_name( $module );
			}
		}

		return (string) $page_slug;
	}

	/**
	 * @return array{page:string,module:string,group:string}
	 */
	private static function resolve_screen_context() {
		$page   = self::get_request_page();
		$module = '';

		if ( '' !== $page ) {
			$module = QRMS_Admin::get_subpage_owner_module( $page );
			if ( '' === $module ) {
				$module = self::module_slug_for_hub_page( $page );
			}
		}

		if ( self::is_native_hybrid_screen() ) {
			$module = 'restoran-menu';
		}

		return array(
			'page'   => $page,
			'module' => $module,
			'group'  => self::group_title_for_module( $module, $page ),
		);
	}

	/**
	 * @param string $page Hub `page` slug.
	 * @return string Module slug or empty.
	 */
	private static function module_slug_for_hub_page( $page ) {
		$prefix = QRMS_Admin::MODULE_PAGE_PREFIX;
		if ( 0 !== strpos( (string) $page, $prefix ) ) {
			return '';
		}

		$module = substr( (string) $page, strlen( $prefix ) );

		return QRMS_Helpers::is_valid_module( $module ) ? $module : '';
	}

	/**
	 * @param string $menu_slug Menu row slug.
	 * @param array  $ctx       Screen context.
	 * @return bool
	 */
	private static function is_nav_current( $menu_slug, array $ctx ) {
		if ( (string) $menu_slug === (string) $ctx['page'] ) {
			return true;
		}

		if ( '' !== $ctx['module'] ) {
			return $menu_slug === QRMS_Admin::get_module_page_slug( $ctx['module'] );
		}

		return false;
	}

	/**
	 * @param string $module Module slug (may be empty).
	 * @param string $page   Current page slug.
	 * @return string
	 */
	private static function group_title_for_module( $module, $page ) {
		if ( QRMS_Admin::MENU_SLUG === $page ) {
			return __( 'Genel Bakış', 'qrms' );
		}

		if ( QRMS_Admin::SETTINGS_SLUG === $page ) {
			return __( 'Sistem', 'qrms' );
		}

		if ( QRMS_Admin::SHORTCODES_SLUG === $page ) {
			return __( 'Sistem', 'qrms' );
		}

		foreach ( QRMS_Admin::get_nav_groups() as $group ) {
			foreach ( (array) $group['items'] as $item ) {
				$slug = self::nav_item_to_menu_slug( $item );
				if ( '' === $slug ) {
					continue;
				}

				if ( $slug === $page ) {
					return isset( $group['overview_title'] ) ? (string) $group['overview_title'] : (string) $group['title'];
				}

				if ( '' !== $module ) {
					$item_module = QRMS_Helpers::is_valid_module( $item ) ? $item : self::module_slug_for_hub_page( $slug );
					if ( $module === $item_module ) {
						return isset( $group['overview_title'] ) ? (string) $group['overview_title'] : (string) $group['title'];
					}
				}
			}
		}

		if ( '' !== $module ) {
			return QRMS_Helpers::get_module_name( $module );
		}

		return __( 'QR Menü', 'qrms' );
	}

	/**
	 * Mirrors QRMS_Admin nav item → menu slug (public helpers only).
	 *
	 * @param string $item Nav group item key.
	 * @return string
	 */
	private static function nav_item_to_menu_slug( $item ) {
		if ( QRMS_Helpers::is_valid_module( $item ) ) {
			return QRMS_Admin::get_module_page_slug( $item );
		}

		if ( QRMS_Admin::OVERVIEW_CORE_SHORTCODES === $item ) {
			return QRMS_Admin::SHORTCODES_SLUG;
		}

		if ( QRMS_Admin::OVERVIEW_CORE_SETTINGS === $item ) {
			return QRMS_Admin::SETTINGS_SLUG;
		}

		if ( QRMS_Admin::MENU_SLUG === $item ) {
			return QRMS_Admin::MENU_SLUG;
		}

		return (string) $item;
	}

	/**
	 * Native ürün listesi (edit.php?post_type=rma_menu_item).
	 *
	 * @return bool
	 */
	private static function is_menu_item_list_screen() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

		return $screen && 'edit' === $screen->base && 'rma_menu_item' === $screen->post_type;
	}

	/**
	 * Native ürün ekle/düzenle (post-new.php / post.php).
	 *
	 * @return bool
	 */
	private static function is_menu_item_edit_screen() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

		return $screen && 'post' === $screen->base && 'rma_menu_item' === $screen->post_type;
	}

	/**
	 * Tükenen Ürünler modül alt sayfası.
	 *
	 * @return bool
	 */
	private static function is_urunum_yok_screen() {
		return 'qrms-rm-urunum-yok' === self::get_request_page();
	}

	/**
	 * Öne Çıkanlar modül alt sayfası.
	 *
	 * @return bool
	 */
	private static function is_one_cikanlar_screen() {
		return 'qrms-rm-one-cikanlar' === self::get_request_page();
	}

	/**
	 * Kampanya Görselleri modül alt sayfası.
	 *
	 * @return bool
	 */
	private static function is_kampanya_banner_screen() {
		return 'qrms-rm-kampanya-banner' === self::get_request_page();
	}

	/**
	 * @return array{breadcrumb:string,title:string}
	 */
	private static function get_header_context() {
		if ( self::is_menu_item_list_screen() ) {
			return array(
				'breadcrumb' => sprintf(
					/* translators: 1: module hub name, 2: screen title */
					__( '%1$s / %2$s', 'qrms' ),
					__( 'Menü Yönetimi', 'qrms' ),
					__( 'Ürünler', 'qrms' )
				),
				'title'      => __( 'Ürünler', 'qrms' ),
			);
		}

		if ( self::is_menu_item_edit_screen() ) {
			$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
			$is_new = $screen && 'add' === $screen->action;

			return array(
				'breadcrumb' => sprintf(
					/* translators: 1: module hub name, 2: screen title */
					__( '%1$s / %2$s', 'qrms' ),
					__( 'Menü Yönetimi', 'qrms' ),
					$is_new ? __( 'Ürün Ekle', 'qrms' ) : __( 'Ürünü Düzenle', 'qrms' )
				),
				'title'      => $is_new ? __( 'Ürün Ekle', 'qrms' ) : __( 'Ürünü Düzenle', 'qrms' ),
			);
		}

		if ( self::is_urunum_yok_screen() ) {
			return array(
				'breadcrumb' => sprintf(
					/* translators: 1: hub group label, 2: screen title */
					__( '%1$s / %2$s', 'qrms' ),
					__( 'Menü Yönetimi', 'qrms' ),
					__( 'Tükenen Ürünler', 'qrms' )
				),
				'title'      => __( 'Tükenen Ürünler', 'qrms' ),
			);
		}

		if ( self::is_one_cikanlar_screen() ) {
			return array(
				'breadcrumb' => sprintf(
					/* translators: 1: hub group label, 2: screen title */
					__( '%1$s / %2$s', 'qrms' ),
					__( 'Menü Yönetimi', 'qrms' ),
					__( 'Öne Çıkanlar', 'qrms' )
				),
				'title'      => __( 'Öne Çıkanlar', 'qrms' ),
			);
		}

		if ( self::is_kampanya_banner_screen() ) {
			return array(
				'breadcrumb' => sprintf(
					/* translators: 1: hub group label, 2: screen title */
					__( '%1$s / %2$s', 'qrms' ),
					__( 'Menü Yönetimi', 'qrms' ),
					__( 'Kampanya Görselleri', 'qrms' )
				),
				'title'      => __( 'Kampanya Görselleri', 'qrms' ),
			);
		}

		$taxonomy = self::get_restoran_taxonomy_screen_context();
		if ( null !== $taxonomy ) {
			return array(
				'breadcrumb' => self::breadcrumb_join(
					array(
						__( 'Menü Yönetimi', 'qrms' ),
						$taxonomy['label'],
					)
				),
				'title'      => $taxonomy['label'],
			);
		}

		$banner = self::get_banner_cpt_screen_context();
		if ( null !== $banner ) {
			return array(
				'breadcrumb' => self::breadcrumb_join(
					array(
						__( 'Menü Yönetimi', 'qrms' ),
						$banner['breadcrumb_leaf'],
					)
				),
				'title'      => $banner['title'],
			);
		}

		$ctx = self::resolve_screen_context();

		$title = function_exists( 'get_admin_page_title' ) ? get_admin_page_title() : '';
		if ( '' === $title && isset( $GLOBALS['title'] ) ) {
			$title = (string) $GLOBALS['title'];
		}

		if ( QRMS_Admin::MENU_SLUG === $ctx['page'] && '' === trim( $title ) ) {
			$title = __( 'QR Menü Kontrol Merkezi', 'qrms' );
		}

		if ( '' === trim( $title ) && '' !== $ctx['module'] ) {
			$title = QRMS_Helpers::get_module_name( $ctx['module'] );
		}

		return array(
			'breadcrumb' => self::build_shell_breadcrumb( $ctx, $title ),
			'title'      => $title,
		);
	}

	/**
	 * Breadcrumb parçalarını " / " ile birleştirir.
	 *
	 * @param string[] $parts Etiketler.
	 * @return string
	 */
	private static function breadcrumb_join( array $parts ) {
		$clean = array();

		foreach ( $parts as $part ) {
			$part = trim( (string) $part );
			if ( '' !== $part ) {
				$clean[] = $part;
			}
		}

		return implode( ' / ', $clean );
	}

	/**
	 * Shell üst breadcrumb — grup, modül hub ve alt sayfa tutarlılığı.
	 *
	 * @param array  $ctx   resolve_screen_context() çıktısı.
	 * @param string $title Görünen sayfa başlığı.
	 * @return string
	 */
	private static function build_shell_breadcrumb( array $ctx, $title ) {
		$group  = isset( $ctx['group'] ) ? (string) $ctx['group'] : '';
		$module = isset( $ctx['module'] ) ? (string) $ctx['module'] : '';
		$page   = isset( $ctx['page'] ) ? (string) $ctx['page'] : '';

		if ( 'qrms-analiz-ayarlar' === $page || 'qrms-guvenlik-oturum' === $page ) {
			return self::breadcrumb_join(
				array(
					$group,
					__( 'Masa Oturumu Güvenliği', 'qrms' ),
					$title,
				)
			);
		}

		if ( 'restoran-menu' === $module && class_exists( 'QRMS_Admin' ) ) {
			$hub_slug = QRMS_Admin::get_module_page_slug( 'restoran-menu' );

			if ( $page === $hub_slug ) {
				return self::breadcrumb_join(
					array(
						__( 'Menü Yönetimi', 'qrms' ),
					)
				);
			}

			if ( '' !== $page && QRMS_Admin::is_module_subpage( $page ) ) {
				return self::breadcrumb_join(
					array(
						__( 'Menü Yönetimi', 'qrms' ),
						$title,
					)
				);
			}
		}

		if ( '' !== $module && class_exists( 'QRMS_Admin' ) ) {
			$hub_slug = QRMS_Admin::get_module_page_slug( $module );
			$hub_name = QRMS_Helpers::get_module_name( $module );

			if ( '' !== $page && QRMS_Admin::is_module_subpage( $page ) ) {
				return self::breadcrumb_join( array( $group, $hub_name, $title ) );
			}

			if ( $page === $hub_slug ) {
				return self::breadcrumb_join( array( $group, $hub_name ) );
			}

			return self::breadcrumb_join( array( $group, $hub_name ) );
		}

		return $group;
	}

	/**
	 * Restoran menü taxonomy ekranı bağlamı (hybrid).
	 *
	 * @return array{label:string,back_url:string,back_label:string}|null
	 */
	private static function get_restoran_taxonomy_screen_context() {
		global $pagenow;

		if ( ! self::is_native_hybrid_screen() ) {
			return null;
		}

		if ( 'edit-tags.php' !== $pagenow && 'term.php' !== $pagenow ) {
			return null;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$taxonomy = isset( $_GET['taxonomy'] ) ? sanitize_key( wp_unslash( $_GET['taxonomy'] ) ) : '';

		if ( ! in_array( $taxonomy, array( 'rma_category', 'rma_allergen', 'rma_ingredient' ), true ) ) {
			return null;
		}

		$hub_labels = array(
			'rma_category'   => __( 'Kategoriler', 'qrms' ),
			'rma_allergen'   => __( 'Alerjenler', 'qrms' ),
			'rma_ingredient' => __( 'Malzemeler', 'qrms' ),
		);

		$tax_obj = get_taxonomy( $taxonomy );
		$label   = isset( $hub_labels[ $taxonomy ] )
			? $hub_labels[ $taxonomy ]
			: ( ( $tax_obj && isset( $tax_obj->labels->name ) ) ? (string) $tax_obj->labels->name : $taxonomy );

		return array(
			'label'       => $label,
			'back_url'    => QRMS_Admin::get_module_page_url( 'restoran-menu' ),
			'back_label'  => __( 'Menü Yönetimi\'ne Dön', 'qrms' ),
		);
	}

	/**
	 * Banner / slider CPT ekranı bağlamı (hybrid).
	 *
	 * @return array{title:string,breadcrumb_leaf:string,back_url:string,back_label:string}|null
	 */
	private static function get_banner_cpt_screen_context() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

		if ( ! $screen || ! in_array( $screen->post_type, array( 'qmo_slide', 'qmo_banner_slide' ), true ) ) {
			return null;
		}

		if ( 'qmo_slide' === $screen->post_type ) {
			return array(
				'title'           => __( 'Öne Çıkan Slider', 'qrms' ),
				'breadcrumb_leaf' => __( 'Öne Çıkanlar', 'qrms' ),
				'back_url'        => admin_url( 'admin.php?page=qrms-rm-one-cikanlar' ),
				'back_label'      => __( 'Öne Çıkanlar\'a Dön', 'qrms' ),
			);
		}

		return array(
			'title'           => __( 'Kampanya Görselleri', 'qrms' ),
			'breadcrumb_leaf' => __( 'Kampanya Görselleri', 'qrms' ),
			'back_url'        => admin_url( 'admin.php?page=qrms-rm-kampanya-banner' ),
			'back_label'      => __( 'Kampanya Görselleri\'ne Dön', 'qrms' ),
		);
	}

	/**
	 * Hybrid native ekranlarda eksik geri bağlantısı (ürün listesi/düzenleme, taxonomy, banner CPT).
	 *
	 * @return void
	 */
	public static function render_native_hybrid_back_link() {
		static $basildi = false;
		if ( $basildi || QRMS_Admin::$geri_baglanti_basildi || ! self::is_active() || ! self::is_native_hybrid_screen() ) {
			return;
		}
		// admin_notices bazı ekranlarda (başka eklenti yeniden tetikleyince) iki kez çalışır.
		$basildi                           = true;
		QRMS_Admin::$geri_baglanti_basildi = true;

		$page = self::get_request_page();
		if ( class_exists( 'QRMS_Admin' ) && '' !== $page && QRMS_Admin::is_module_subpage( $page ) ) {
			return;
		}

		$back = null;

		// Ürün ekle/düzenle ekranı kendi "Ürünlere Dön" bağlantısını basar; ikinci bağlantı gereksiz.
		if ( self::is_menu_item_list_screen() ) {
			$back = array(
				'back_url'   => QRMS_Admin::get_module_page_url( 'restoran-menu' ),
				'back_label' => __( 'Menü Yönetimi\'ne Dön', 'qrms' ),
			);
		}

		$taxonomy = self::get_restoran_taxonomy_screen_context();
		if ( null !== $taxonomy ) {
			$back = $taxonomy;
		} else {
			$banner = self::get_banner_cpt_screen_context();
			if ( null !== $banner ) {
				$back = array(
					'back_url'   => $banner['back_url'],
					'back_label' => $banner['back_label'],
				);
			}
		}

		if ( null === $back ) {
			return;
		}

		?>
		<div class="qrms-subpage-nav">
			<a class="qrms-back-link" href="<?php echo esc_url( $back['back_url'] ); ?>">
				<span class="dashicons dashicons-arrow-left-alt2" aria-hidden="true"></span>
				<?php echo esc_html( $back['back_label'] ); ?>
			</a>
		</div>
		<?php
	}

	/**
	 * @return array<string,mixed>
	 */
	private static function get_settings_nav_item() {
		return self::nav_link_item(
			QRMS_Admin::SETTINGS_SLUG,
			__( 'Ayarlar', 'qrms' ),
			QRMS_Admin::SETTINGS_SLUG === self::get_request_page()
		);
	}

	/**
	 * @param array<string,mixed> $row Nav row.
	 * @return void
	 */
	private static function render_sidebar_row( array $row ) {
		if ( isset( $row['type'] ) && 'group' === $row['type'] ) {
			echo '<li class="qrms-shell__nav-group" role="presentation">';
			echo '<span class="qrms-shell__nav-group-title">' . esc_html( isset( $row['title'] ) ? (string) $row['title'] : '' ) . '</span>';
			echo '</li>';
			return;
		}

		self::render_nav_item( $row );
	}

	/**
	 * @param array<string,mixed> $item Nav item.
	 * @return void
	 */
	private static function render_nav_item( array $item ) {
		$label    = isset( $item['label'] ) ? (string) $item['label'] : '';
		$current  = ! empty( $item['current'] );
		$url      = isset( $item['url'] ) ? (string) $item['url'] : '';
		$dashicon = isset( $item['dashicon'] ) ? (string) $item['dashicon'] : '';

		$classes = 'qrms-shell__nav-item';
		if ( $current ) {
			$classes .= ' is-current';
		}

		echo '<li class="' . esc_attr( $classes ) . '">';
		echo '<a class="qrms-shell__nav-link" href="' . esc_url( $url ) . '">';

		if ( '' !== $dashicon ) {
			echo '<span class="qrms-shell__nav-icon dashicons ' . esc_attr( $dashicon ) . '" aria-hidden="true"></span>';
		} else {
			echo '<span class="qrms-shell__nav-icon" aria-hidden="true"></span>';
		}

		echo '<span class="qrms-shell__nav-label">' . esc_html( $label ) . '</span>';
		echo '</a>';
		echo '</li>';
	}

	/**
	 * @param WP_User $user User object.
	 * @return string
	 */
	private static function user_initials( $user ) {
		if ( ! $user instanceof WP_User ) {
			return '?';
		}

		$name = trim( (string) $user->display_name );
		if ( '' === $name ) {
			return '?';
		}

		$parts = preg_split( '/\s+/u', $name );
		if ( ! is_array( $parts ) || empty( $parts ) ) {
			return mb_strtoupper( mb_substr( $name, 0, 1 ) );
		}

		$first = mb_substr( $parts[0], 0, 1 );
		$last  = count( $parts ) > 1 ? mb_substr( $parts[ count( $parts ) - 1 ], 0, 1 ) : '';

		return mb_strtoupper( $first . $last );
	}
}
