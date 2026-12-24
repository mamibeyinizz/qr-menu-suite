<?php
/**
 * Header Footer Builder — ön yüz render ve varlıklar.
 *
 * Varsayılan palet dark-gold'dur; kullanıcı ayarları `--hfb-*` CSS
 * değişkenleri olarak sarmalayıcıya yazılır. Markup tek kalır, görünüm
 * option'lardan gelir.
 *
 * @package QR_Menu_Suite
 */

defined( 'ABSPATH' ) || exit;

trait QRMS_HFB_Frontend {

	/**
	 * Header kısa kodu.
	 *
	 * @param array<string,string> $atts Nitelikler.
	 * @return string
	 */
	public function shortcode_header( $atts = array() ) {
		unset( $atts );

		if ( ! $this->should_render( 'header' ) ) {
			return '';
		}

		$opts = $this->get_header_options();
		$this->enqueue_frontend_styles();
		$this->enqueue_header_script();
		$this->mark_rendered( 'header' );

		return $this->render_header( $opts, $this->get_hamburger_options() );
	}

	/**
	 * Footer kısa kodu.
	 *
	 * @param array<string,string> $atts Nitelikler.
	 * @return string
	 */
	public function shortcode_footer( $atts = array() ) {
		unset( $atts );

		if ( ! $this->should_render( 'footer' ) ) {
			return '';
		}

		$opts = $this->get_footer_options();
		$this->enqueue_frontend_styles();
		$this->mark_rendered( 'footer' );

		return $this->render_footer( $opts );
	}

	/**
	 * Ön yüz varlıklarını gerektiğinde yükler.
	 *
	 * @return void
	 */
	public function maybe_enqueue_frontend_assets() {
		$needs_header = $this->page_has_hfb_shortcode( 'hfb_header' );
		$needs_footer = $this->page_has_hfb_shortcode( 'hfb_footer' );

		if ( ! $needs_header && ! $needs_footer ) {
			return;
		}

		$this->enqueue_frontend_styles();

		if ( $needs_header ) {
			$this->enqueue_header_script();
		}
	}

	/**
	 * Tema anahtarı (Koyu ↔ Açık) stili ve ilk boyamadan önce temayı uygulayan betik.
	 *
	 * Betik <head> içinde çalışır: kayıtlı tercih "light" ise <html>'e
	 * data-qrms-tema="light" eklenir, sayfa koyu açılıp sonra açığa dönmez.
	 *
	 * @return void
	 */
	public function enqueue_tema_assets() {
		if ( is_admin() ) {
			return;
		}
		$base = 'modules/header-footer-builder/assets/';
		wp_enqueue_style(
			'hfb-tema',
			QRMS_PLUGIN_URL . $base . 'css/tema.css',
			array(),
			QRMS_Helpers::asset_version( $base . 'css/tema.css' )
		);

		// Açık/koyu mod vurgusu sabit altın değil, menünün kayıtlı vurgu rengi.
		$renk   = get_option( 'rma_color_settings', array() );
		$vurgu  = is_array( $renk ) && ! empty( $renk['accent'] ) ? sanitize_hex_color( $renk['accent'] ) : '';
		$zemin  = is_array( $renk ) && ! empty( $renk['page_bg'] ) ? sanitize_hex_color( $renk['page_bg'] ) : '';
		$css    = $vurgu ? ':root{--qrms-accent:' . $vurgu . '}' : '';
		// Panelden "Sayfa Arka Planı" seçildiyse tema zemini yerine o kullanılır
		// (bölüm aralarındaki boşluklar). Boşsa temanın kendi zemini kalır.
		// Açık/koyu anahtarı seçilince tema.css paleti geçerlidir.
		if ( $zemin ) {
			$css .= 'html:not([data-qrms-tema]),html:not([data-qrms-tema]) body{background-color:' . $zemin . '}';
		}
		if ( '' !== $css ) {
			wp_add_inline_style( 'hfb-tema', $css );
		}
	}

	/**
	 * Kayıtlı tema tercihini ilk boyamadan önce uygular.
	 *
	 * @return void
	 */
	public function print_tema_head_script() {
		if ( is_admin() ) {
			return;
		}
		echo "<script>try{var t=localStorage.getItem('qrms_tema');if(t==='light'||t==='dark'){document.documentElement.setAttribute('data-qrms-tema',t);}}catch(e){}</script>\n";
	}

	/**
	 * Header sağ üst tema anahtarı. Açık (aria-checked=true) = koyu mod.
	 *
	 * @return string
	 */
	public function render_tema_switch() {
		$etiket = $this->hfb_cevir_ui( __( 'Koyu mod', 'qrms' ) );
		return '<button type="button" class="hfb-tema-switch" role="switch" aria-checked="true" aria-label="' . esc_attr( $etiket ) . '" title="' . esc_attr( $etiket ) . '">'
			. '<span class="hfb-tema-switch__iz" aria-hidden="true"><span class="hfb-tema-switch__top">'
			. '<svg class="hfb-tema-switch__ay" viewBox="0 0 24 24" fill="currentColor" focusable="false"><path d="M20 14.5A8.5 8.5 0 0 1 9.5 4a8.5 8.5 0 1 0 10.5 10.5z"/></svg>'
			. '<svg class="hfb-tema-switch__gunes" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" focusable="false"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/></svg>'
			. '</span></span></button>';
	}

	/**
	 * Bu sayfada HFB footer çağrı çubuğu kısa kod yerine geçer mi?
	 *
	 * @return bool
	 */
	public function footer_call_claims_shortcode_output() {
		if ( empty( $this->get_footer_options()['call_enabled'] ) || ! $this->call_module_licensed() ) {
			return false;
		}

		return $this->page_has_hfb_shortcode( 'hfb_footer' );
	}

	/**
	 * İçerik veya Elementor verisinde kısa kod arar.
	 *
	 * `is_singular()` yalnızca geçerli isteğin TEKİL bir yazı/sayfa olduğu
	 * durumları kapsar; ana sayfa (yazı listesi), arşivler, arama sonuçları
	 * ve 404 gibi durumlarda taranacak tek bir `post_content` yoktur. Header
	 * ve footer tam olarak bu sayfalarda da (hatta çoğunlukla SADECE
	 * bunlarda) görünmesi gereken bileşenler olduğu için, bu durumlarda
	 * tespit Elementor Pro Theme Builder şablon meta verisine bakılarak
	 * yapılır (bkz. theme_builder_documents_contain()). Statik ön sayfa da
	 * dahil gerçek tekil sayfalarda önceki davranış aynen korunur.
	 *
	 * @param string $tag Kısa kod etiketi.
	 * @return bool
	 */
	private function page_has_hfb_shortcode( $tag ) {
		if ( is_singular() ) {
			$post = get_post();

			if ( $post ) {
				if ( has_shortcode( $post->post_content, $tag ) ) {
					return true;
				}

				if ( $this->elementor_loaded() ) {
					$data = get_post_meta( $post->ID, '_elementor_data', true );
					if ( $this->elementor_data_contains( $tag, $data ) ) {
						return true;
					}
				}
			}
		}

		return $this->theme_builder_documents_contain( $tag );
	}

	/**
	 * Ortak ön yüz stili (tek dosya).
	 *
	 * Tüm kurallar `.hfb-header-wrap` / `.hfb-footer-wrap` altına
	 * kapsanmıştır; Elementor'un kendi stilleriyle seçici çakışmaz.
	 *
	 * @return void
	 */
	public function enqueue_frontend_styles() {
		if ( function_exists( 'qmo_varliklari_kaydet' ) ) {
			qmo_varliklari_kaydet();
		}

		$base = 'modules/header-footer-builder/assets/';

		wp_enqueue_style(
			'hfb-frontend',
			QRMS_PLUGIN_URL . $base . 'css/frontend.css',
			array( 'qmo-floating-layers' ),
			QRMS_Helpers::asset_version( $base . 'css/frontend.css' )
		);

		$header_opts = $this->get_header_options();
		if ( is_admin() || empty( $header_opts['no_google_fonts'] ) ) {
			wp_enqueue_style(
				'hfb-fonts',
				$this->google_fonts_url(),
				array(),
				null
			);
		}
	}

	/**
	 * Marka + hamburger blokları + footer'da seçilen Google Fonts adresi.
	 *
	 * @return string
	 */
	private function google_fonts_url() {
		$families = array( 'Playfair+Display:wght@400;500;600;700' );
		$catalog  = $this->font_catalog();
		$chosen   = $this->get_hamburger_options();
		$keys     = array();

		$panel_font = isset( $chosen['font_family'] ) ? (string) $chosen['font_family'] : '';
		if ( '' !== $panel_font ) {
			$keys[] = $panel_font;
		}

		if ( isset( $chosen['blocks'] ) && is_array( $chosen['blocks'] ) ) {
			foreach ( $chosen['blocks'] as $block ) {
				if ( ! is_array( $block ) || 'button' !== ( $block['type'] ?? '' ) || empty( $block['enabled'] ) ) {
					continue;
				}

				$btn_font = isset( $block['font'] ) ? (string) $block['font'] : '';
				if ( '' !== $btn_font ) {
					$keys[] = $btn_font;
				}
			}
		}

		$footer = $this->get_footer_options();
		foreach ( array(
			'brand_font_family',
			'menu_title_font_family',
			'menu_item_font_family',
			'text_body_font_family',
			'text_small_font_family',
			'hours_title_font_family',
			'hours_item_font_family',
			'contact_title_font_family',
			'contact_item_font_family',
			'copyright_font_family',
			'btn_font_family',
		) as $field ) {
			if ( ! empty( $footer[ $field ] ) ) {
				$keys[] = (string) $footer[ $field ];
			}
		}

		$keys = array_unique( array_filter( $keys ) );

		// Yönetimde canlı önizleme kaydetmeden font değiştirir; katalogdaki
		// Google yüzleri peşinen yüklenir ki --hfb-btn-font anında görünsün.
		if ( is_admin() ) {
			foreach ( array_keys( $catalog ) as $key ) {
				$keys[] = $key;
			}
			$keys = array_unique( array_filter( $keys ) );
		}

		foreach ( $keys as $key ) {
			if ( 'Playfair Display' === $key ) {
				continue;
			}

			if ( isset( $catalog[ $key ] ) && '' !== $catalog[ $key ]['google'] ) {
				$families[] = $catalog[ $key ]['google'];
			}
		}

		return 'https://fonts.googleapis.com/css2?family=' . implode( '&family=', array_unique( $families ) ) . '&display=swap';
	}

	/**
	 * Header davranış script'i.
	 *
	 * @return void
	 */
	public function enqueue_header_script() {
		$base = 'modules/header-footer-builder/assets/';

		wp_enqueue_script(
			'hfb-frontend',
			QRMS_PLUGIN_URL . $base . 'js/frontend.js',
			array(),
			QRMS_Helpers::asset_version( $base . 'js/frontend.js' ),
			true
		);
	}

	/**
	 * Header üstü duyuru çubuğu (isteğe bağlı bağlantı, kapatılabilir).
	 *
	 * Kapatma tercihi tarayıcıda metnin özetiyle saklanır: metin değişince çubuk
	 * yeniden görünür. Kapatılmışsa ilk boyamada JS gizler (içerik kayması olmasın
	 * diye çubuk varsayılan görünür, kapatılmışsa hemen kaldırılır).
	 *
	 * @param array<string,mixed> $opts Header ayarları.
	 * @return string
	 */
	private function render_announce_bar( $opts ) {
		$text = isset( $opts['announce_text'] ) ? trim( (string) $opts['announce_text'] ) : '';
		if ( empty( $opts['announce_enabled'] ) || '' === $text ) {
			return '';
		}

		$text_out = $this->hfb_cevir_ui( $text );
		$url      = ! empty( $opts['announce_url'] ) ? esc_url( (string) $opts['announce_url'] ) : '';
		$dismiss  = ! empty( $opts['announce_dismiss'] );
		$key      = substr( md5( $text ), 0, 10 );

		$html  = '<div class="hfb-announce" role="region" aria-label="' . esc_attr( $this->hfb_cevir_ui( __( 'Duyuru', 'qrms' ) ) ) . '" data-hfb-announce="' . esc_attr( $key ) . '">';
		$html .= '<div class="hfb-announce__inner">';
		if ( '' !== $url ) {
			$html .= '<a class="hfb-announce__text" href="' . $url . '">' . esc_html( $text_out ) . '</a>';
		} else {
			$html .= '<span class="hfb-announce__text">' . esc_html( $text_out ) . '</span>';
		}
		if ( $dismiss ) {
			$html .= '<button type="button" class="hfb-announce__close" aria-label="' . esc_attr( $this->hfb_cevir_ui( __( 'Duyuruyu kapat', 'qrms' ) ) ) . '">'
				. '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg></button>';
		}
		$html .= '</div></div>';

		return $html;
	}

	/**
	 * Header HTML çıktısı.
	 *
	 * @param array<string,mixed>      $opts      Header ayarları.
	 * @param array<string,mixed>|null $hamburger Hamburger ayarları; null ise depodan okunur.
	 * @return string
	 */
	public function render_header( $opts, $hamburger = null ) {
		if ( null === $hamburger ) {
			$hamburger = $this->get_hamburger_options();
		}

		$brand = $this->render_brand( $opts, 'header' );

		// Menü bir kez üretilir, iki kez basılır (masaüstü + mobil panel).
		// wp_nav_menu her <li>'ye `id` verdiği için kopyaların id'leri ayrı
		// bir ön ekle taşınır; aksi hâlde sayfada çift id oluşurdu.
		$nav_raw   = $this->render_nav_menu( (int) $opts['menu_id'], 'hfb-header__menu' );
		$nav       = $this->scope_nav_ids( $nav_raw, 'hfb-h-' );
		$panel_nav = $this->scope_nav_ids( $nav_raw, 'hfb-m-' );
		$social    = $this->render_social_icons( $opts );
		$lang      = $this->render_lang_switcher( $opts );
		$mobile_lang = $this->render_mobile_lang_switcher( $opts );

		$classes = 'hfb-header';
		if ( ! empty( $opts['sticky'] ) ) {
			$classes .= ' hfb-header--sticky';
		}
		if ( ! empty( $opts['sticky'] ) && ! empty( $opts['sticky_blur'] ) ) {
			$classes .= ' hfb-header--sticky-blur';
		}
		if ( ! empty( $opts['sticky'] ) && ! empty( $opts['sticky_hide_on_scroll'] ) ) {
			$classes .= ' hfb-header--hide-on-scroll';
		}
		if ( $this->elementor_is_edit_mode() ) {
			$classes .= ' hfb-header--editor';
		}

		$style = $this->header_css_vars( $opts, $hamburger );

		ob_start();
		?>
		<div class="hfb-header-wrap" data-hfb="header"<?php echo $style ? ' style="' . esc_attr( $style ) . '"' : ''; ?>>
			<?php if ( ! empty( $opts['skip_link'] ) && ! $this->elementor_is_edit_mode() ) : ?>
				<a class="hfb-skip-link" href="#icerige-gec" data-hfb-skip><?php echo esc_html( $this->hfb_cevir_ui( __( 'İçeriğe geç', 'qrms' ) ) ); ?></a>
			<?php endif; ?>
			<?php echo $this->render_announce_bar( $opts ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- esc_* içeride. ?>
			<header class="<?php echo esc_attr( $classes ); ?>" role="banner">
				<div class="hfb-header__inner">
					<?php echo $mobile_lang; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					<div class="hfb-header__brand"><?php echo $brand; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>

					<?php if ( $nav ) : ?>
						<nav class="hfb-header__nav" aria-label="<?php echo esc_attr( $this->hfb_cevir_ui( __( 'Ana menü', 'qrms' ) ) ); ?>">
							<?php echo $nav; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						</nav>
					<?php endif; ?>

					<div class="hfb-header__actions">
						<?php echo $social; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						<?php echo $lang; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					</div>

					<div class="hfb-header__end">
						<?php echo $this->render_tema_switch(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- esc_* içeride. ?>
						<button type="button" class="hfb-header__toggle" aria-expanded="false" aria-controls="hfb-mobile-panel" aria-label="<?php echo esc_attr( $this->hfb_cevir_ui( __( 'Menüyü aç', 'qrms' ) ) ); ?>">
							<span class="hfb-header__toggle-bar"></span>
							<span class="hfb-header__toggle-bar"></span>
							<span class="hfb-header__toggle-bar"></span>
						</button>
					</div>
				</div>
			</header>
			<?php echo $this->render_mobile_panel( $opts, $hamburger, $panel_nav, $brand, $social, $lang ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Header sarmalayıcısına yazılacak `--hfb-*` değişkenleri.
	 *
	 * @param array<string,mixed> $opts      Header ayarları.
	 * @param array<string,mixed> $hamburger Hamburger ayarları.
	 * @return string
	 */
	public function header_css_vars( $opts, $hamburger ) {
		$logo_h_desktop = ! empty( $opts['logo_height_auto_desktop'] ) ? 'auto' : (int) $opts['logo_height_desktop'] . 'px';
		$logo_h_tablet  = ! empty( $opts['logo_height_auto_tablet'] ) ? 'auto' : (int) $opts['logo_height_tablet'] . 'px';
		$logo_h_mobile  = ! empty( $opts['logo_height_auto_mobile'] ) ? 'auto' : (int) $opts['logo_height_mobile'] . 'px';

		// Tam genişlik seçiliyken `none` basılır: kural sabit bir piksel
		// değerine değil, her zaman değişkene bakar.
		$max_width = ! empty( $opts['content_full_width'] )
			? 'none'
			: (int) $opts['content_width'] . 'px';

		$vars = array(
			'--hfb-header-max-width'       => $max_width,
			'--hfb-header-padding-x'       => (int) $opts['padding_x_desktop'] . 'px',
			'--hfb-header-padding-y'       => (int) $opts['padding_y_desktop'] . 'px',
			'--hfb-header-padding-x-m'     => (int) $opts['padding_x_mobile'] . 'px',
			'--hfb-header-padding-y-m'     => (int) $opts['padding_y_mobile'] . 'px',
			'--hfb-header-bg'              => (string) $opts['bg_color'],
			'--hfb-icon-color'             => (string) $opts['icon_color'],
			'--hfb-gold'                   => (string) $opts['icon_color'],
			'--hfb-hamburger-icon'         => (string) $opts['hamburger_icon_color'],
			'--hfb-logo-w-desktop'         => (int) $opts['logo_width_desktop'] . 'px',
			'--hfb-logo-h-desktop'         => $logo_h_desktop,
			'--hfb-logo-w-tablet'          => (int) $opts['logo_width_tablet'] . 'px',
			'--hfb-logo-h-tablet'          => $logo_h_tablet,
			'--hfb-logo-w-mobile'          => (int) $opts['logo_width_mobile'] . 'px',
			'--hfb-logo-h-mobile'          => $logo_h_mobile,
			'--hfb-panel-bg'               => (string) $hamburger['panel_bg_color'],
			'--hfb-close-color'            => (string) $hamburger['close_icon_color'],
			'--hfb-panel-font'             => $this->font_stack( $hamburger['font_family'] ),
			'--hfb-panel-font-color'       => (string) $hamburger['font_color'],
			// Panel yalnızca mobilde açılır: tek yazı seti, kırılım yok.
			'--hfb-panel-font-size'        => (int) $hamburger['font_size'] . 'px',
			'--hfb-panel-font-weight'      => (string) (int) $hamburger['font_weight'],
			'--hfb-panel-font-align'       => (string) $hamburger['font_align'],
		);

		// Header yazı rengi zemine göre seçilir: sabit açık --hfb-text açık
		// zeminde (ör. #ffffff) menü linklerini görünmez yapıyordu.
		$vars = array_merge( $vars, $this->header_contrast_css_vars( (string) $opts['bg_color'] ) );

		return $this->css_vars_string( array_merge( $vars, $this->panel_appearance_css_vars( $hamburger ) ) );
	}

	/**
	 * Header zemini açıksa koyu yazı/çizgi değişkenleri döndürür.
	 *
	 * Koyu ya da okunamayan zeminde boş dizi döner; CSS varsayılanı kalır.
	 *
	 * @param string $bg Header zemin rengi (#rgb / #rrggbb).
	 * @return array<string,string>
	 */
	private function header_contrast_css_vars( $bg ) {
		$hex = ltrim( trim( $bg ), '#' );
		if ( 3 === strlen( $hex ) ) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}
		if ( ! preg_match( '/^[0-9a-f]{6}$/i', $hex ) ) {
			return array();
		}
		$lin = static function ( $c ) {
			$c /= 255;
			return $c <= 0.03928 ? $c / 12.92 : pow( ( $c + 0.055 ) / 1.055, 2.4 );
		};
		$l = 0.2126 * $lin( hexdec( substr( $hex, 0, 2 ) ) )
			+ 0.7152 * $lin( hexdec( substr( $hex, 2, 2 ) ) )
			+ 0.0722 * $lin( hexdec( substr( $hex, 4, 2 ) ) );
		if ( $l < 0.4 ) {
			return array();
		}
		return array(
			'--hfb-text'   => '#1c1a16',
			'--hfb-muted'  => '#5f5a52',
			'--hfb-border' => 'rgba(0,0,0,0.08)',
		);
	}

	/**
	 * Hamburger "Görünüm" adımının `--hfb-panel-*` değişkenleri.
	 *
	 * Boş dönen değer `css_vars_string()` tarafından atlanır; kural o zaman
	 * CSS'teki kendi fallback'ine düşer. Sosyal ikon zemini bu yolla
	 * varsayılan olarak şeffaf kalır.
	 *
	 * @param array<string,mixed> $hamburger Hamburger ayarları.
	 * @return array<string,string>
	 */
	private function panel_appearance_css_vars( $hamburger ) {
		// Panel logosu tek settir; kırılıma göre ikinci bir ölçü yoktur.
		$logo_h = ! empty( $hamburger['logo_height_auto'] ) ? 'auto' : (int) $hamburger['logo_height'] . 'px';

		$vars = array(
			'--hfb-panel-logo-w'        => (int) $hamburger['logo_width'] . 'px',
			'--hfb-panel-logo-h'        => $logo_h,
			'--hfb-panel-menu-color'    => (string) $hamburger['menu_link_color'],
			'--hfb-panel-menu-hover'    => (string) $hamburger['menu_hover_color'],
			'--hfb-panel-menu-divider'  => (string) $hamburger['menu_divider_color'],
			'--hfb-panel-menu-arrow'    => (string) $hamburger['menu_arrow_color'],
			'--hfb-panel-social-border' => (string) $hamburger['social_border_color'],
			'--hfb-panel-social-bg'     => (string) $hamburger['social_bg_color'],
			'--hfb-panel-social-icon'   => (string) $hamburger['social_icon_color'],
			'--hfb-panel-btn-bg'        => (string) $hamburger['btn_bg_color'],
			'--hfb-panel-btn-color'     => (string) $hamburger['btn_text_color'],
			'--hfb-panel-btn-radius'    => $this->button_radius( (string) $hamburger['btn_shape'] ),
			'--hfb-panel-btn-font'      => $this->font_stack( (string) $hamburger['btn_font_family'] ),
			'--hfb-panel-btn-size'      => (int) $hamburger['btn_font_size'] . 'px',
			'--hfb-panel-btn-weight'    => (string) (int) $hamburger['btn_font_weight'],
		);

		$bg_image = $this->panel_bg_image_url( $hamburger );

		if ( '' !== $bg_image ) {
			$vars['--hfb-panel-bg-image']   = 'url(' . $bg_image . ')';
			$vars['--hfb-panel-bg-opacity'] = (string) round( $this->panel_bg_opacity( $hamburger ), 2 );
		}

		return $vars;
	}

	/**
	 * Panel arka plan görselinin adresi (yoksa boş dize).
	 *
	 * @param array<string,mixed> $hamburger Hamburger ayarları.
	 * @return string
	 */
	private function panel_bg_image_url( $hamburger ) {
		$id = isset( $hamburger['panel_bg_image'] ) ? (int) $hamburger['panel_bg_image'] : 0;

		if ( $id <= 0 ) {
			return '';
		}

		$url = wp_get_attachment_image_url( $id, 'full' );

		return $url ? esc_url_raw( $url ) : '';
	}

	/**
	 * Panel arka plan görselinin örtü opaklığı (0–1).
	 *
	 * @param array<string,mixed> $hamburger Hamburger ayarları.
	 * @return float
	 */
	private function panel_bg_opacity( $hamburger ) {
		$percent = isset( $hamburger['panel_bg_opacity'] ) ? (int) $hamburger['panel_bg_opacity'] : self::PANEL_BG_OPACITY_MAX;
		$percent = max( self::PANEL_BG_OPACITY_MIN, min( self::PANEL_BG_OPACITY_MAX, $percent ) );

		return $percent / 100;
	}

	/**
	 * CSS değişken dizisini satır içi style değerine çevirir.
	 *
	 * @param array<string,string> $vars Ad => değer.
	 * @return string
	 */
	private function css_vars_string( $vars ) {
		$parts = array();
		foreach ( $vars as $name => $value ) {
			$value = trim( (string) $value );
			if ( '' === $value ) {
				continue;
			}
			$parts[] = $name . ':' . $value;
		}

		return implode( ';', $parts );
	}

	/**
	 * Footer HTML çıktısı.
	 *
	 * Yerleşim (satır → sütun → blok) `layout` seçeneğinden okunur; her
	 * satır kendi ızgarasıdır, sütun sayısı satırdaki sütun sayısı kadardır
	 * ve eşit genişliktedir (bkz. frontend.css `--hfb-footer-row-cols`).
	 * Garson/hesap butonları tüm satırların altında, sabit konumdadır.
	 *
	 * @param array<string,mixed> $opts Ayarlar.
	 * @return string
	 */
	public function render_footer( $opts ) {
		$rows = isset( $opts['layout']['rows'] ) && is_array( $opts['layout']['rows'] ) && ! empty( $opts['layout']['rows'] )
			? $opts['layout']['rows']
			: array();

		if ( empty( $rows ) ) {
			$fallback = $this->build_default_footer_layout( $opts );
			$rows     = $fallback['rows'];
		}

		$call  = $this->render_footer_call_buttons( $opts );
		$style = $this->footer_css_vars( $opts );
		$acc   = $this->footer_accordion_mode( $opts );
		if ( 'off' !== $acc ) {
			$this->enqueue_header_script();
		}

		ob_start();
		?>
		<div class="hfb-footer-wrap" data-hfb="footer"<?php echo 'off' !== $acc ? ' data-hfb-acc="' . esc_attr( $acc ) . '"' : ''; ?><?php echo $style ? ' style="' . esc_attr( $style ) . '"' : ''; ?>>
			<footer class="hfb-footer" role="contentinfo">
				<div class="hfb-footer__cq">
					<?php foreach ( $rows as $row_id => $row ) : ?>
						<?php
						$cols = isset( $row['cols'] ) && is_array( $row['cols'] ) ? $row['cols'] : array();

						// Bloğu olup hiçbir şey basmayan sütun ızgarada boş yer tutmasın.
						// Bilerek boş bırakılan (bloksuz) sütun aralık olarak kalır.
						$sutun_html = array();
						foreach ( $cols as $col_id => $col ) {
							$blocks = isset( $col['blocks'] ) && is_array( $col['blocks'] ) ? $col['blocks'] : array();
							$govde  = '';
							foreach ( $blocks as $block_id => $block ) {
								$govde .= $this->render_footer_block( $block, $opts, $row_id . '-' . $block_id );
							}
							if ( $blocks && '' === $govde && ! $this->hfb_onizleme_mi() ) {
								unset( $cols[ $col_id ] );
								continue;
							}
							$sutun_html[ $col_id ] = $govde;
						}

						if ( ! array_filter( $sutun_html ) && ! $this->hfb_onizleme_mi() ) {
							continue;
						}
						if ( empty( $cols ) ) {
							continue;
						}
						?>
						<div class="hfb-footer__row" style="--hfb-footer-row-cols:<?php echo (int) count( $cols ); ?>">
							<?php foreach ( $cols as $col_id => $col ) : ?>
								<?php
								$align  = isset( $col['align'] ) ? (string) $col['align'] : 'left';
								$align  = in_array( $align, array( 'left', 'center', 'right' ), true ) ? $align : 'left';
								?>
								<div class="hfb-footer__col" style="text-align:<?php echo esc_attr( $align ); ?>">
									<?php echo $sutun_html[ $col_id ]; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- bloklar içeride kaçırılır. ?>
								</div>
							<?php endforeach; ?>
						</div>
					<?php endforeach; ?>
				</div>

				<?php if ( $call ) : ?>
					<div class="hfb-footer__call-wrap">
						<?php echo $call; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					</div>
				<?php endif; ?>
			</footer>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Tek bir footer bloğunu tipe göre render eder.
	 *
	 * @param array<string,mixed> $block Blok verisi (`type` zorunlu).
	 * @param array<string,mixed> $opts  Footer ayarları.
	 * @param string              $uid   Satır+blok kimliğinden üretilen benzersiz anahtar (menü id çakışmasını önler).
	 * @return string
	 */
	private function render_footer_block( $block, $opts, $uid ) {
		if ( ! is_array( $block ) || empty( $block['type'] ) ) {
			return '';
		}

		switch ( (string) $block['type'] ) {
			case 'logo':
				return $this->render_footer_block_logo( $opts );
			case 'text':
				return $this->render_footer_block_text( $block );
			case 'image':
				return $this->render_footer_block_image( $block );
			case 'menu':
				return $this->render_footer_block_menu( $block, $uid, $opts );
			case 'hours':
				return $this->render_footer_block_hours( $opts );
			case 'contact':
				return $this->render_footer_block_contact( $opts );
			case 'copyright':
				return $this->render_footer_block_copyright( $opts );
		}

		return '';
	}

	/**
	 * Logo bloğu — tüm Logo bloklarının paylaştığı tek marka kaynağı.
	 *
	 * @param array<string,mixed> $opts Footer ayarları.
	 * @return string
	 */
	private function render_footer_block_logo( $opts ) {
		$brand = $this->render_brand( $opts, 'footer' );

		if ( '' === $brand ) {
			return '';
		}

		$html = '<div class="hfb-fb hfb-fb--logo">' . $brand;

		if ( ! empty( $opts['description'] ) ) {
			$html .= '<p class="hfb-footer__desc">' . esc_html( $this->hfb_cevir_option_metin( (string) $opts['description'], 'hfb_footer.description' ) ) . '</p>';
		}

		$html .= '</div>';

		return $html;
	}

	/**
	 * Metin bloğu — içerik blok bazlı, tipografi Elemanlar panelinden
	 * (gövde/küçük ön ayarı) gelir.
	 *
	 * @param array<string,mixed> $block Blok verisi.
	 * @return string
	 */
	private function render_footer_block_text( $block ) {
		$content = isset( $block['content'] ) ? trim( (string) $block['content'] ) : '';

		if ( '' === $content ) {
			return '';
		}

		$variant = isset( $block['variant'] ) && 'small' === $block['variant'] ? 'small' : 'body';

		// Yönetici metni; kataloğa hfb_ceviri_katalogu() ekler (ui_string, metinden anahtar).
		$content = $this->hfb_cevir_ui( $content );

		return '<div class="hfb-fb hfb-fb--text hfb-fb--text-' . esc_attr( $variant ) . '">' . nl2br( esc_html( $content ), false ) . '</div>';
	}

	/**
	 * Görsel bloğu — her örnek kendi görselini ve isteğe bağlı bağlantısını taşır.
	 *
	 * @param array<string,mixed> $block Blok verisi.
	 * @return string
	 */
	private function render_footer_block_image( $block ) {
		$id = isset( $block['image_id'] ) ? (int) $block['image_id'] : 0;

		if ( $id <= 0 ) {
			return '';
		}

		$alt = isset( $block['alt'] ) ? (string) $block['alt'] : '';
		$img = wp_get_attachment_image(
			$id,
			'medium',
			false,
			array(
				'class'   => 'hfb-fb__img',
				'loading' => 'lazy',
				'alt'     => $alt,
			)
		);

		if ( ! $img ) {
			return '';
		}

		$url = isset( $block['link_url'] ) ? esc_url( (string) $block['link_url'] ) : '';
		if ( '' !== $url ) {
			$img = '<a href="' . $url . '">' . $img . '</a>';
		}

		return '<div class="hfb-fb hfb-fb--image">' . $img . '</div>';
	}

	/**
	 * Menü bloğu — hangi WP menüsü ve başlık blok bazlı; tipografi/hover
	 * tüm Menü bloklarının paylaştığı tek ayardan gelir.
	 *
	 * @param array<string,mixed> $block Blok verisi.
	 * @param string              $uid   Menü id'lerini bu bloğa özel yapan anahtar.
	 * @return string
	 */
	private function render_footer_block_menu( $block, $uid, $opts = array() ) {
		$menu_id = isset( $block['menu_id'] ) ? (int) $block['menu_id'] : 0;
		$title   = isset( $block['title'] ) ? trim( (string) $block['title'] ) : '';
		$title   = '' !== $title ? $this->hfb_cevir_ui( $title ) : '';
		$nav     = $this->scope_nav_ids( $this->render_nav_menu( $menu_id, 'hfb-footer__menu' ), 'hfb-fm-' . sanitize_key( $uid ) . '-' );

		// Menü seçilmemişse canlıda yalnız başlık basmak boş sütun gösterir;
		// yönetim önizlemesinde ve Elementor düzenleyicisinde yer tutucu kalır.
		if ( ! $nav && ( '' === $title || ! $this->hfb_onizleme_mi() ) ) {
			return '';
		}

		$aria = esc_attr( '' !== $title ? $title : $this->hfb_cevir_ui( __( 'Hızlı Menü', 'qrms' ) ) );

		// Açılır/kapanır (akordiyon): yalnızca başlık VE liste varsa. JS yokken liste açık
		// kalır (içerik gizlenmez); kapatma CSS'i JS'in eklediği .is-acc-ready sınıfına bağlıdır.
		if ( 'off' !== $this->footer_accordion_mode( $opts ) && '' !== $title && $nav ) {
			$pid  = 'hfb-acc-' . sanitize_key( $uid );
			$html = '<nav class="hfb-fb hfb-fb--menu hfb-fb--acc" aria-label="' . $aria . '">';
			$html .= '<h3 class="hfb-footer__heading hfb-acc__heading"><button type="button" class="hfb-acc__btn" aria-expanded="false" aria-controls="' . esc_attr( $pid ) . '"><span class="hfb-acc__label">' . esc_html( $title ) . '</span><span class="hfb-acc__chev" aria-hidden="true"></span></button></h3>';
			$html .= '<div class="hfb-acc__panel" id="' . esc_attr( $pid ) . '"><div class="hfb-acc__inner">' . $nav . '</div></div>';
			$html .= '</nav>';
			return $html;
		}

		$html  = '<nav class="hfb-fb hfb-fb--menu" aria-label="' . $aria . '">';
		if ( '' !== $title ) {
			$html .= '<h3 class="hfb-footer__heading">' . esc_html( $title ) . '</h3>';
		}
		if ( $nav ) {
			$html .= $nav;
		}
		$html .= '</nav>';

		return $html;
	}

	/**
	 * Footer menü akordiyon modu: off | mobile | always (geçersiz değer → varsayılan).
	 *
	 * @param array<string,mixed> $opts Footer ayarları.
	 * @return string
	 */
	private function footer_accordion_mode( $opts ) {
		$mod = isset( $opts['menu_accordion'] ) ? (string) $opts['menu_accordion'] : (string) $this->footer_defaults['menu_accordion'];
		return in_array( $mod, array( 'off', 'mobile', 'always' ), true ) ? $mod : 'mobile';
	}

	/**
	 * Çalışma Saatleri bloğu — veri tek kaynaktan (qrms_cs_get); modül
	 * kapalıysa sessizce basılmaz.
	 *
	 * @param array<string,mixed> $opts Footer ayarları.
	 * @return string
	 */
	private function render_footer_block_hours( $opts ) {
		if ( ! function_exists( 'qrms_cs_get' ) || ! function_exists( 'qrms_cs_day_labels' ) || ! function_exists( 'qrms_cs_day_keys' ) ) {
			return '';
		}

		$title = $this->hfb_cevir_option_varsayilan(
			isset( $opts['hours_title'] ) ? $opts['hours_title'] : '',
			isset( $this->footer_defaults['hours_title'] ) ? (string) $this->footer_defaults['hours_title'] : 'Çalışma Saatlerimiz',
			'hfb_footer.hours_title'
		);

		$hours  = qrms_cs_get();
		$labels = qrms_cs_day_labels();
		$rows   = '';

		foreach ( qrms_cs_day_keys() as $key ) {
			$day   = isset( $hours[ $key ] ) ? $hours[ $key ] : array();
			$label = isset( $labels[ $key ] ) ? $labels[ $key ] : $key;
			$range = function_exists( 'qrms_cs_format_day' ) ? qrms_cs_format_day( $day ) : '';
			$rows .= '<li class="hfb-footer__hours-row">';
			$rows .= '<span class="hfb-footer__hours-day">' . esc_html( $label ) . '</span>';
			$rows .= '<span class="hfb-footer__hours-sep" aria-hidden="true"></span>';
			$rows .= '<span class="hfb-footer__hours-time">' . esc_html( $range ) . '</span>';
			$rows .= '</li>';
		}

		$html = '<div class="hfb-fb hfb-fb--hours">';
		if ( '' !== $title ) {
			$html .= '<h3 class="hfb-footer__heading">' . esc_html( $title ) . '</h3>';
		}
		$html .= '<ul class="hfb-footer__hours">' . $rows . '</ul>';
		$html .= '</div>';

		return $html;
	}

	/**
	 * İletişim bloğu — telefon/e-posta/adres/sosyal ikonlar tek ayardan;
	 * içerik bloktan bloğa değişmez, yalnızca nereye konduğu değişir.
	 *
	 * @param array<string,mixed> $opts Footer ayarları.
	 * @return string
	 */
	private function render_footer_block_contact( $opts ) {
		$contact = $this->render_contact_lines( $opts );
		$social  = $this->render_social_icons( $opts );
		$title   = $this->hfb_cevir_option_varsayilan(
			isset( $opts['contact_title'] ) ? $opts['contact_title'] : '',
			isset( $this->footer_defaults['contact_title'] ) ? (string) $this->footer_defaults['contact_title'] : 'İletişim',
			'hfb_footer.contact_title'
		);

		if ( ! $contact && ! $social && ( '' === $title || ! $this->hfb_onizleme_mi() ) ) {
			return '';
		}

		$html = '<div class="hfb-fb hfb-fb--contact">';
		if ( '' !== $title ) {
			$html .= '<h3 class="hfb-footer__heading">' . esc_html( $title ) . '</h3>';
		}
		$html .= $contact . $social;
		$html .= '</div>';

		return $html;
	}

	/**
	 * Telif Hakkı bloğu — kullanıcı bunu istediği satıra/sütuna koyar
	 * (örn. tam genişlik ikinci satır).
	 *
	 * @param array<string,mixed> $opts Footer ayarları.
	 * @return string
	 */
	private function render_footer_block_copyright( $opts ) {
		if ( empty( $opts['copyright'] ) ) {
			return '';
		}

		$text = $this->hfb_copyright_goruntule( $this->hfb_cevir_option_metin( (string) $opts['copyright'], 'hfb_footer.copyright' ) );

		if ( '' === $text ) {
			return '';
		}

		return '<p class="hfb-fb hfb-fb--copyright">' . esc_html( $text ) . '</p>';
	}

	/**
	 * Footer sarmalayıcısına yazılacak `--hfb-footer-*` değişkenleri.
	 *
	 * @param array<string,mixed> $opts Footer ayarları.
	 * @return string
	 */
	public function footer_css_vars( $opts ) {
		$logo_h_desktop = ! empty( $opts['logo_height_auto_desktop'] ) ? 'auto' : (int) $opts['logo_height_desktop'] . 'px';
		$logo_h_mobile  = ! empty( $opts['logo_height_auto_mobile'] ) ? 'auto' : (int) $opts['logo_height_mobile'] . 'px';

		$vars = array(
			'--hfb-footer-bg'                    => isset( $opts['bg_color'] ) ? (string) sanitize_hex_color( $opts['bg_color'] ) : '',
			'--hfb-footer-logo-w-desktop'        => (int) $opts['logo_width_desktop'] . 'px',
			'--hfb-footer-logo-h-desktop'        => $logo_h_desktop,
			'--hfb-footer-logo-w-mobile'         => (int) $opts['logo_width_mobile'] . 'px',
			'--hfb-footer-logo-h-mobile'         => $logo_h_mobile,
			'--hfb-footer-brand-font'            => $this->font_stack( (string) $opts['brand_font_family'] ),
			'--hfb-footer-brand-color'           => (string) $opts['brand_font_color'],
			'--hfb-footer-brand-weight'          => (string) (int) $opts['brand_font_weight'],
			'--hfb-footer-brand-size'            => (int) $opts['brand_font_size_desktop'] . 'px',
			'--hfb-footer-brand-size-mobile'     => (int) $opts['brand_font_size_mobile'] . 'px',
			'--hfb-footer-menu-title-font'       => $this->font_stack( (string) $opts['menu_title_font_family'] ),
			'--hfb-footer-menu-title-color'      => (string) $opts['menu_title_font_color'],
			'--hfb-gold'                         => (string) $opts['menu_title_font_color'],
			'--hfb-footer-menu-title-weight'     => (string) (int) $opts['menu_title_font_weight'],
			'--hfb-footer-menu-title-size'       => (int) $opts['menu_title_font_size_desktop'] . 'px',
			'--hfb-footer-menu-title-size-m'     => (int) $opts['menu_title_font_size_mobile'] . 'px',
			'--hfb-footer-menu-item-font'        => $this->font_stack( (string) $opts['menu_item_font_family'] ),
			'--hfb-footer-menu-item-color'       => (string) $opts['menu_item_font_color'],
			'--hfb-footer-menu-item-weight'      => (string) (int) $opts['menu_item_font_weight'],
			'--hfb-footer-menu-item-size'        => (int) $opts['menu_item_font_size_desktop'] . 'px',
			'--hfb-footer-menu-item-size-m'      => (int) $opts['menu_item_font_size_mobile'] . 'px',
			'--hfb-footer-menu-item-hover'       => (string) $opts['menu_item_hover_color'],
			'--hfb-footer-text-body-font'        => $this->font_stack( (string) $opts['text_body_font_family'] ),
			'--hfb-footer-text-body-color'       => (string) $opts['text_body_font_color'],
			'--hfb-footer-text-body-weight'      => (string) (int) $opts['text_body_font_weight'],
			'--hfb-footer-text-body-size'        => (int) $opts['text_body_font_size_desktop'] . 'px',
			'--hfb-footer-text-body-size-m'      => (int) $opts['text_body_font_size_mobile'] . 'px',
			'--hfb-footer-text-small-font'       => $this->font_stack( (string) $opts['text_small_font_family'] ),
			'--hfb-footer-text-small-color'      => (string) $opts['text_small_font_color'],
			'--hfb-footer-text-small-weight'     => (string) (int) $opts['text_small_font_weight'],
			'--hfb-footer-text-small-size'       => (int) $opts['text_small_font_size_desktop'] . 'px',
			'--hfb-footer-text-small-size-m'     => (int) $opts['text_small_font_size_mobile'] . 'px',
			'--hfb-footer-image-max-w'           => (int) $opts['image_max_width_desktop'] . 'px',
			'--hfb-footer-image-max-w-m'         => (int) $opts['image_max_width_mobile'] . 'px',
			'--hfb-footer-image-radius'          => ! empty( $opts['image_radius'] ) ? '12px' : '0',
			'--hfb-footer-hours-title-font'      => $this->font_stack( (string) $opts['hours_title_font_family'] ),
			'--hfb-footer-hours-title-color'     => (string) $opts['hours_title_font_color'],
			'--hfb-footer-hours-title-weight'    => (string) (int) $opts['hours_title_font_weight'],
			'--hfb-footer-hours-title-size'      => (int) $opts['hours_title_font_size_desktop'] . 'px',
			'--hfb-footer-hours-title-size-m'    => (int) $opts['hours_title_font_size_mobile'] . 'px',
			'--hfb-footer-hours-item-font'       => $this->font_stack( (string) $opts['hours_item_font_family'] ),
			'--hfb-footer-hours-item-color'      => (string) $opts['hours_item_font_color'],
			'--hfb-footer-hours-item-weight'     => (string) (int) $opts['hours_item_font_weight'],
			'--hfb-footer-hours-item-size'       => (int) $opts['hours_item_font_size_desktop'] . 'px',
			'--hfb-footer-hours-item-size-m'     => (int) $opts['hours_item_font_size_mobile'] . 'px',
			'--hfb-footer-contact-title-font'    => $this->font_stack( (string) $opts['contact_title_font_family'] ),
			'--hfb-footer-contact-title-color'   => (string) $opts['contact_title_font_color'],
			'--hfb-footer-contact-title-weight'  => (string) (int) $opts['contact_title_font_weight'],
			'--hfb-footer-contact-title-size'    => (int) $opts['contact_title_font_size_desktop'] . 'px',
			'--hfb-footer-contact-title-size-m'  => (int) $opts['contact_title_font_size_mobile'] . 'px',
			'--hfb-footer-contact-item-font'     => $this->font_stack( (string) $opts['contact_item_font_family'] ),
			'--hfb-footer-contact-item-color'    => (string) $opts['contact_item_font_color'],
			'--hfb-footer-contact-item-weight'   => (string) (int) $opts['contact_item_font_weight'],
			'--hfb-footer-contact-item-size'     => (int) $opts['contact_item_font_size_desktop'] . 'px',
			'--hfb-footer-contact-item-size-m'   => (int) $opts['contact_item_font_size_mobile'] . 'px',
			'--hfb-footer-copyright-font'        => $this->font_stack( (string) $opts['copyright_font_family'] ),
			'--hfb-footer-copyright-color'       => (string) $opts['copyright_font_color'],
			'--hfb-footer-copyright-weight'      => (string) (int) $opts['copyright_font_weight'],
			'--hfb-footer-copyright-size'        => (int) $opts['copyright_font_size_desktop'] . 'px',
			'--hfb-footer-copyright-size-m'      => (int) $opts['copyright_font_size_mobile'] . 'px',
		);

		$vars = array_merge( $vars, $this->button_style_css_vars( $opts ) );

		return $this->css_vars_string( $vars );
	}

	/**
	 * Footer garson/hesap butonları.
	 *
	 * AJAX uçları qr-chatbot'taki mevcut garson_cagir / hesap_iste
	 * mekanizmasıdır; burada yalnızca aynı `data-qmo-cagri` sözleşmesi
	 * bağlanır. Geçerli masa oturumu yoksa buton basılmaz, uyarı basılır.
	 * Yönetim önizlemesinde (oturum yok) stilli butonlar yine görünür.
	 *
	 * @param array<string,mixed> $opts Footer ayarları.
	 * @return string
	 */
	private function render_footer_call_buttons( $opts ) {
		if ( empty( $opts['call_enabled'] ) || ! $this->call_module_licensed() ) {
			return '';
		}

		$preview = $this->hfb_onizleme_mi();
		$session = function_exists( 'qmo_oturum' ) ? qmo_oturum() : false;
		$live    = $session && function_exists( 'qmo_asset_enqueue' );

		if ( ! $preview && ! $session ) {
			$msg = $this->hfb_cevir_ui( __( 'Lütfen QR kodunu okutarak masanızdan erişin', 'qrms' ) );
			return '<div class="hfb-footer__call hfb-footer__call--warn"><p class="hfb-footer__call-msg">' . esc_html( $msg ) . '</p></div>';
		}

		if ( $live ) {
			if ( function_exists( 'qmo_chatbot_buton_varliklarini_kaydet' ) ) {
				qmo_chatbot_buton_varliklarini_kaydet();
			}
			qmo_asset_enqueue( 'qmo-buttons' );
		}

		// Adım 5B: aynı chat satırı; tekrar sarılmaz.
		$garson_yedek = __( 'Garson Çağır', 'qrms' );
		$hesap_yedek  = __( 'Hesap İste', 'qrms' );
		if ( function_exists( 'qmo_ceviri_chat' ) ) {
			$garson_yedek = qmo_ceviri_chat( $garson_yedek );
			$hesap_yedek  = qmo_ceviri_chat( $hesap_yedek );
		}

		$garson_ham = isset( $opts['call_garson_label'] ) ? trim( (string) $opts['call_garson_label'] ) : '';
		$hesap_ham  = isset( $opts['call_hesap_label'] ) ? trim( (string) $opts['call_hesap_label'] ) : '';
		$garson_def = isset( $this->footer_defaults['call_garson_label'] ) ? (string) $this->footer_defaults['call_garson_label'] : 'Garson Çağır';
		$hesap_def  = isset( $this->footer_defaults['call_hesap_label'] ) ? (string) $this->footer_defaults['call_hesap_label'] : 'Hesap İste';

		// Boş veya kod varsayılanı: P0 chat satırı. Dolu özel metin: option (hash kapısı).
		if ( '' !== $garson_ham && $garson_ham !== $garson_def && function_exists( 'rma_ceviri_option' ) ) {
			$garson = rma_ceviri_option( 'hfb_footer.call_garson_label', $garson_ham );
		} else {
			$garson = '' !== $garson_ham && $garson_ham !== $garson_def ? $garson_ham : $garson_yedek;
		}
		if ( '' !== $hesap_ham && $hesap_ham !== $hesap_def && function_exists( 'rma_ceviri_option' ) ) {
			$hesap = rma_ceviri_option( 'hfb_footer.call_hesap_label', $hesap_ham );
		} else {
			$hesap = '' !== $hesap_ham && $hesap_ham !== $hesap_def ? $hesap_ham : $hesap_yedek;
		}

		// 'qmo-cagri-etiket': buttons.js'in state metnini YAZDIĞI span'i açıkça
		// işaretler (bkz. shortcode-buttons.php — orada ikon da bir span
		// olduğu için isimsiz 'span' seçici ikonu ezebiliyordu).
		$html  = '<div class="hfb-footer__call qmo-cagri-bar"' . ( $live ? ' data-qmo-oturum="1"' : '' ) . '>';
		$html .= '<button type="button" class="hfb-btn hfb-footer__call-btn hfb-footer__call-btn--primary"' . ( $live ? ' data-qmo-cagri="garson"' : '' ) . '>';
		$html .= $this->call_button_icon_svg( 'garson' );
		$html .= '<span class="qmo-cagri-etiket">' . esc_html( $garson ) . '</span></button>';
		$html .= '<button type="button" class="hfb-btn hfb-footer__call-btn hfb-footer__call-btn--secondary"' . ( $live ? ' data-qmo-cagri="hesap"' : '' ) . '>';
		$html .= $this->call_button_icon_svg( 'hesap' );
		$html .= '<span class="qmo-cagri-etiket">' . esc_html( $hesap ) . '</span></button>';
		$html .= '<p class="qmo-cagri-durum" role="status" aria-live="polite" hidden></p>';
		$html .= '</div>';

		return $html;
	}

	/**
	 * Garson (zil) / hesap (fiş) SVG ikonu. Rengi currentColor olduğu için
	 * `--hfb-btn-color` otomatik iner.
	 *
	 * @param string $tip garson|hesap.
	 * @return string
	 */
	private function call_button_icon_svg( $tip ) {
		if ( 'hesap' === $tip ) {
			$path = '<path d="M4 2v20l2-1 2 1 2-1 2 1 2-1 2 1 2-1 2 1V2l-2 1-2-1-2 1-2-1-2 1-2-1-2 1Z"/><path d="M8 7h8M8 11h8M8 15h5"/>';
		} else {
			$path = '<path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9"/><path d="M10.3 21a1.94 1.94 0 0 0 3.4 0"/>';
		}

		return '<svg class="hfb-icon hfb-icon--call" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">' . $path . '</svg>';
	}

	/**
	 * Mobil panel HTML.
	 *
	 * Logo, menü, sosyal, metin, buton ve dil blokları `blocks` dizisindeki
	 * sırayla gövdeye basılır; kapalı bloklar hiç görünmez. CTA telefon
	 * blok sırasının dışında altta kalır.
	 *
	 * @param array<string,mixed> $opts      Header ayarları.
	 * @param array<string,mixed> $hamburger Hamburger ayarları.
	 * @param string              $nav       Menü HTML.
	 * @param string              $brand     Marka HTML.
	 * @param string              $social    Sosyal ikon HTML.
	 * @param string              $lang      Dil seçici HTML.
	 * @return string
	 */
	private function render_mobile_panel( $opts, $hamburger, $nav, $brand, $social, $lang ) {
		$cta    = $this->render_cta( $opts );
		$blocks = isset( $hamburger['blocks'] ) && is_array( $hamburger['blocks'] )
			? $hamburger['blocks']
			: $this->hamburger_defaults['blocks'];

		// Arka plan görseli seçilmemişse katman hiç basılmaz: görsel
		// olmayan kurulumlarda panelin DOM'u değişmez.
		$has_bg_image = '' !== $this->panel_bg_image_url( $hamburger );

		ob_start();
		?>
		<div id="hfb-mobile-panel" class="hfb-mobile-panel" aria-hidden="true">
			<div class="hfb-mobile-panel__backdrop" tabindex="-1"></div>
			<div class="hfb-mobile-panel__sheet" role="dialog" aria-modal="true" aria-label="<?php echo esc_attr( $this->hfb_cevir_ui( __( 'Mobil menü', 'qrms' ) ) ); ?>">
				<?php if ( $has_bg_image ) : ?>
					<div class="hfb-mobile-panel__bg" aria-hidden="true"></div>
				<?php endif; ?>

				<div class="hfb-mobile-panel__topbar">
					<span class="hfb-mobile-panel__topbar-spacer" aria-hidden="true"></span>
					<button type="button" class="hfb-mobile-panel__close" aria-label="<?php echo esc_attr( $this->hfb_cevir_ui( __( 'Menüyü kapat', 'qrms' ) ) ); ?>">
						<svg class="hfb-icon hfb-icon--close" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg>
					</button>
				</div>

				<div class="hfb-mobile-panel__body">
					<?php
					foreach ( $blocks as $block ) {
						echo $this->render_hamburger_panel_block( $block, $opts, $hamburger, $nav, $brand, $social, $lang ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
					}
					?>
				</div>

				<?php if ( $cta ) : ?>
					<div class="hfb-mobile-panel__footer">
						<?php echo $cta; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					</div>
				<?php endif; ?>
			</div>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Tek bir hamburger panel bloğunu render eder.
	 *
	 * @param array<string,mixed> $block     Blok verisi.
	 * @param array<string,mixed> $opts      Header ayarları.
	 * @param array<string,mixed> $hamburger Hamburger ayarları (buton varsayılanları).
	 * @param string              $nav       Menü HTML.
	 * @param string              $brand     Marka HTML.
	 * @param string              $social    Sosyal ikon HTML.
	 * @param string              $lang      Dil seçici HTML.
	 * @return string
	 */
	private function render_hamburger_panel_block( $block, $opts, $hamburger, $nav, $brand, $social, $lang ) {
		if ( ! is_array( $block ) || empty( $block['enabled'] ) ) {
			return '';
		}

		$type  = isset( $block['type'] ) ? (string) $block['type'] : '';
		$align = isset( $block['align'] ) ? (string) $block['align'] : 'center';
		$align = in_array( $align, array( 'left', 'center', 'right' ), true ) ? $align : 'center';
		$inner = '';

		switch ( $type ) {
			case 'logo':
				if ( $brand ) {
					$inner       = $brand;
					$description = isset( $block['description'] ) ? trim( (string) $block['description'] ) : '';

					if ( '' !== $description ) {
						$block_id = isset( $block['id'] ) ? sanitize_key( (string) $block['id'] ) : '';
						if ( '' !== $block_id && function_exists( 'rma_ceviri_hamburger_blok_field' ) ) {
							$description = $this->hfb_cevir_option_metin(
								$description,
								rma_ceviri_hamburger_blok_field( $block_id, 'description' )
							);
						}
						$inner .= '<p class="hfb-mobile-panel__desc">' . esc_html( $description ) . '</p>';
					}
				}
				break;

			case 'menu':
				if ( $nav ) {
					$inner = '<nav class="hfb-mobile-panel__nav" aria-label="' . esc_attr( $this->hfb_cevir_ui( __( 'Mobil menü', 'qrms' ) ) ) . '">' . $nav . '</nav>';
				}
				break;

			case 'social':
				if ( $social ) {
					$inner = $social;
				}
				break;

			case 'text':
				// Çeviri kapsamı dışı (HTML). Düz metin modu eklenirse: metin düğümü eşleme (C)
				// veya doğrudan P1 option (hfb_hamburger.block.{id}.content) alınabilir.
				$content = isset( $block['content'] ) ? trim( (string) $block['content'] ) : '';
				if ( '' !== $content ) {
					$inner = '<div class="hfb-mobile-panel__text">' . wp_kses_post( $content ) . '</div>';
				}
				break;

			case 'button':
				$inner = $this->render_hamburger_button_block( $block, $hamburger );
				break;

			case 'lang':
				$inner = $this->render_panel_lang_switcher( $opts );
				break;
		}

		if ( '' === $inner ) {
			return '';
		}

		return '<div class="hfb-mobile-panel__block hfb-mobile-panel__block--' . esc_attr( $type ) . ' hfb-mobile-panel__block--align-' . esc_attr( $align ) . '">' . $inner . '</div>';
	}

	/**
	 * Hamburger panel buton bloğu.
	 *
	 * Blok kendi renk/şekil/tipografi değerini taşımıyorsa Görünüm
	 * adımındaki panel geneli buton varsayılanları kullanılır.
	 *
	 * @param array<string,mixed>      $block     Blok verisi.
	 * @param array<string,mixed>|null $hamburger Hamburger ayarları.
	 * @return string
	 */
	private function render_hamburger_button_block( $block, $hamburger = null ) {
		$label = isset( $block['label'] ) ? trim( (string) $block['label'] ) : '';
		if ( '' === $label ) {
			return '';
		}

		$varsayilan = __( 'Buton', 'qrms' );
		$block_id   = isset( $block['id'] ) ? sanitize_key( (string) $block['id'] ) : '';
		if ( $label === $varsayilan ) {
			$label = $this->hfb_cevir_ui( $varsayilan );
		} elseif ( '' !== $block_id && function_exists( 'rma_ceviri_hamburger_blok_field' ) && function_exists( 'rma_ceviri_option' ) ) {
			$label = rma_ceviri_option( rma_ceviri_hamburger_blok_field( $block_id, 'label' ), $label );
		}

		$btn    = $this->hamburger_button_defaults( is_array( $hamburger ) ? $hamburger : null );
		$url    = isset( $block['url'] ) ? esc_url( (string) $block['url'] ) : '';
		$shape  = isset( $block['shape'] ) ? sanitize_key( (string) $block['shape'] ) : sanitize_key( (string) $btn['shape'] );
		$shapes = array_keys( $this->hamburger_button_shapes() );
		$shape  = in_array( $shape, $shapes, true ) ? $shape : 'pill';

		$font_key = isset( $block['font'] ) ? (string) $block['font'] : (string) $btn['font'];
		$style    = sprintf(
			'background-color:%1$s;color:%2$s;font-family:%3$s;font-size:%4$dpx;font-weight:%5$d;',
			esc_attr( isset( $block['bg_color'] ) ? (string) $block['bg_color'] : (string) $btn['bg_color'] ),
			esc_attr( isset( $block['text_color'] ) ? (string) $block['text_color'] : (string) $btn['text_color'] ),
			esc_attr( $this->font_stack( $font_key ) ),
			isset( $block['font_size'] ) ? (int) $block['font_size'] : (int) $btn['font_size'],
			isset( $block['font_weight'] ) ? (int) $block['font_weight'] : (int) $btn['font_weight']
		);

		$tag   = $url ? 'a' : 'span';
		$attrs = $url ? ' href="' . $url . '"' : '';

		$classes = 'hfb-mobile-panel__btn hfb-mobile-panel__btn--' . $shape;
		if ( ! empty( $block['full_width'] ) ) {
			$classes .= ' hfb-mobile-panel__btn--full';
		}

		return sprintf(
			'<%1$s class="%2$s" style="%3$s"%4$s>%5$s</%1$s>',
			$tag,
			esc_attr( $classes ),
			$style,
			$attrs,
			esc_html( $label )
		);
	}

	/**
	 * Panel içi dil seçici (header lang_show ayarından bağımsız).
	 *
	 * @param array<string,mixed> $opts Header ayarları.
	 * @return string
	 */
	private function render_panel_lang_switcher( $opts ) {
		unset( $opts );

		if ( ! $this->lang_switcher_available() ) {
			return '';
		}

		$html = do_shortcode( '[' . self::LANG_SHORTCODE . ']' );

		if ( '' === trim( (string) $html ) ) {
			return '';
		}

		return '<div class="hfb-lang">' . $html . '</div>';
	}

	/**
	 * Çeviri modülünün dil seçicisi kullanılabilir mi?
	 *
	 * Gevşek bağ: çeviri modülü kapalıysa kısa kod hiç kayıtlı olmaz ve
	 * burada sessizce `false` döner — ölümcül hata veya boş kutu yok.
	 *
	 * @return bool
	 */
	public function lang_switcher_available() {
		return function_exists( 'shortcode_exists' ) && shortcode_exists( self::LANG_SHORTCODE );
	}

	/**
	 * Mobil header dil seçici (bayrak + hamburger arasında, yalnızca mobilde).
	 *
	 * @param array<string,mixed> $opts Header ayarları.
	 * @return string
	 */
	public function render_mobile_lang_switcher( $opts ) {
		if ( empty( $opts['lang_mobile_show'] ) || ! $this->lang_switcher_available() ) {
			return '';
		}

		$html = do_shortcode( '[' . self::LANG_SHORTCODE . ']' );

		if ( '' === trim( (string) $html ) ) {
			return '';
		}

		return '<div class="hfb-header__lang-mobile"><div class="hfb-lang">' . $html . '</div></div>';
	}

	/**
	 * Dil seçici (çeviri modülünün bayrak kısa kodu).
	 *
	 * @param array<string,mixed> $opts Header ayarları.
	 * @return string
	 */
	public function render_lang_switcher( $opts ) {
		if ( empty( $opts['lang_show'] ) || ! $this->lang_switcher_available() ) {
			return '';
		}

		$html = do_shortcode( '[' . self::LANG_SHORTCODE . ']' );

		if ( '' === trim( (string) $html ) ) {
			return '';
		}

		return '<div class="hfb-lang">' . $html . '</div>';
	}

	/**
	 * CTA (telefon) butonu.
	 *
	 * @param array<string,mixed> $opts Ayarlar.
	 * @return string
	 */
	private function render_cta( $opts ) {
		if ( empty( $opts['cta_phone'] ) ) {
			return '';
		}

		$tel  = preg_replace( '/[^0-9+]/', '', $opts['cta_phone'] );
		$icon = '<svg class="hfb-icon hfb-icon--phone" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72c.127.96.361 1.903.7 2.81a2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45c.907.339 1.85.573 2.81.7A2 2 0 0 1 22 16.92z"/></svg>';

		return '<a class="hfb-cta" href="tel:' . esc_attr( $tel ) . '">' . $icon . esc_html( $opts['cta_phone'] ) . '</a>';
	}

	/**
	 * İletişim satırları.
	 *
	 * @param array<string,mixed> $opts Ayarlar.
	 * @return string
	 */
	private function render_contact_lines( $opts ) {
		$html = '';

		if ( ! empty( $opts['address'] ) ) {
			$html .= '<p class="hfb-footer__contact hfb-footer__contact--address">'
				. $this->contact_icon_svg( 'pin' )
				. '<span>' . nl2br( esc_html( (string) $opts['address'] ), false ) . '</span></p>';
		}

		if ( ! empty( $opts['phone'] ) ) {
			$tel   = preg_replace( '/[^0-9+]/', '', $opts['phone'] );
			$html .= '<a class="hfb-footer__contact hfb-footer__contact--phone" href="tel:' . esc_attr( $tel ) . '">'
				. $this->contact_icon_svg( 'phone' )
				. '<span>' . esc_html( $opts['phone'] ) . '</span></a>';
		}

		if ( ! empty( $opts['email'] ) ) {
			$html .= '<a class="hfb-footer__contact hfb-footer__contact--email" href="mailto:' . esc_attr( $opts['email'] ) . '">'
				. $this->contact_icon_svg( 'mail' )
				. '<span>' . esc_html( $opts['email'] ) . '</span></a>';
		}

		return $html;
	}

	/**
	 * İletişim satırı ikonu (konum / telefon / zarf).
	 *
	 * @param string $icon pin|phone|mail.
	 * @return string
	 */
	private function contact_icon_svg( $icon ) {
		$paths = array(
			'pin'   => '<path d="M12 21s7-5.4 7-11a7 7 0 1 0-14 0c0 5.6 7 11 7 11z"/><circle cx="12" cy="10" r="2.2"/>',
			'phone' => '<path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72c.127.96.361 1.903.7 2.81a2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45c.907.339 1.85.573 2.81.7A2 2 0 0 1 22 16.92z"/>',
			'mail'  => '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 7l9 7 9-7"/>',
		);

		$path = isset( $paths[ $icon ] ) ? $paths[ $icon ] : $paths['pin'];

		return '<svg class="hfb-icon hfb-icon--contact" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">' . $path . '</svg>';
	}

	/**
	 * Marka bloğu: logo görseli varsa o, yoksa QR ikonu + iki satırlık ad.
	 *
	 * @param array<string,mixed> $opts    Ayarlar.
	 * @param string              $context header|footer.
	 * @return string
	 */
	private function render_brand( $opts, $context ) {
		$legacy = isset( $opts['logo'] ) ? (int) $opts['logo'] : 0;
		$id     = class_exists( 'QRMS_Brand_Identity' )
			? QRMS_Brand_Identity::resolve_logo_id( $legacy )
			: $legacy;
		$home = esc_url( home_url( '/' ) );

		if ( $id > 0 ) {
			$img = wp_get_attachment_image(
				$id,
				'medium',
				false,
				array(
					'class'   => 'hfb-brand__img',
					// Header logosu ilk ekrandadır: tembel yükleme LCP'yi geciktirir.
					'loading' => 'header' === $context ? 'eager' : 'lazy',
				)
			);

			if ( $img ) {
				return '<a href="' . $home . '" class="hfb-brand hfb-brand--image hfb-brand--' . esc_attr( $context ) . '">' . $img . '</a>';
			}
		}

		$defaults = 'header' === $context ? $this->header_defaults : $this->footer_defaults;
		$prefix   = 'header' === $context ? 'hfb_header' : 'hfb_footer';

		$legacy_line1 = isset( $opts['brand_line1'] ) ? trim( (string) $opts['brand_line1'] ) : '';
		$line1_raw    = class_exists( 'QRMS_Brand_Identity' )
			? QRMS_Brand_Identity::resolve_name( $legacy_line1 )
			: $legacy_line1;
		if ( '' === $line1_raw ) {
			$line1 = get_bloginfo( 'name' );
		} else {
			$line1 = $this->hfb_cevir_option_varsayilan(
				$line1_raw,
				isset( $defaults['brand_line1'] ) ? (string) $defaults['brand_line1'] : 'QR MENU',
				$prefix . '.brand_line1'
			);
		}

		$line2          = '';
		$legacy_line2   = isset( $opts['brand_line2'] ) ? trim( (string) $opts['brand_line2'] ) : '';
		$line2_raw      = class_exists( 'QRMS_Brand_Identity' )
			? QRMS_Brand_Identity::resolve_short_name( $legacy_line2 )
			: $legacy_line2;
		if ( '' !== $line2_raw ) {
			$line2 = $this->hfb_cevir_option_varsayilan(
				$line2_raw,
				isset( $defaults['brand_line2'] ) ? (string) $defaults['brand_line2'] : 'OFFİCİAL',
				$prefix . '.brand_line2'
			);
		}

		$html  = '<a href="' . $home . '" class="hfb-brand hfb-brand--' . esc_attr( $context ) . '">';
		$html .= $this->qr_mark_svg();
		$html .= '<span class="hfb-brand__text">';
		$html .= '<span class="hfb-brand__line hfb-brand__line--1">' . esc_html( $line1 ) . '</span>';

		if ( '' !== $line2 ) {
			$html .= '<span class="hfb-brand__line hfb-brand__line--2">' . esc_html( $line2 ) . '</span>';
		}

		$html .= '</span></a>';

		return $html;
	}

	/**
	 * Marka QR kod ikonu.
	 *
	 * @return string
	 */
	private function qr_mark_svg() {
		return '<svg class="hfb-brand__mark" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true" focusable="false">'
			. '<path d="M3 3h7v7H3V3zm2 2v3h3V5H5zM14 3h7v7h-7V3zm2 2v3h3V5h-3zM3 14h7v7H3v-7zm2 2v3h3v-3H5z"/>'
			. '<path d="M14 14h3v3h-3zM19 14h2v2h-2zM14 19h2v2h-2zM18 18h3v3h-3z"/>'
			. '</svg>';
	}

	/**
	 * wp_nav_menu çıktısı.
	 *
	 * @param int    $menu_id Menü ID.
	 * @param string $class   Menü sınıfı.
	 * @return string
	 */
	private function render_nav_menu( $menu_id, $class ) {
		if ( $menu_id <= 0 ) {
			return '';
		}

		return (string) wp_nav_menu(
			array(
				'menu'        => $menu_id,
				'container'   => false,
				'menu_class'  => $class,
				'menu_id'     => 'menu',
				'fallback_cb' => false,
				'echo'        => false,
				'depth'       => 2,
			)
		);
	}

	/**
	 * Menü HTML'indeki tüm `id` değerlerini bir ön eke taşır.
	 *
	 * Aynı menü sayfada birden çok yerde basıldığında (masaüstü + mobil
	 * panel, header + footer) çift id oluşmasını engeller.
	 *
	 * @param string $html   Menü HTML'i.
	 * @param string $prefix Ön ek.
	 * @return string
	 */
	private function scope_nav_ids( $html, $prefix ) {
		if ( '' === $html || '' === $prefix ) {
			return $html;
		}

		return (string) preg_replace( '/\bid="([^"]*)"/', 'id="' . $prefix . '$1"', $html );
	}

	/**
	 * Sosyal ikonlar HTML.
	 *
	 * @param array<string,mixed> $opts Ayarlar.
	 * @return string
	 */
	private function render_social_icons( $opts ) {
		$state = $this->resolve_social_media_state( $opts );
		$map   = $this->social_media_map();

		if ( empty( $state['active'] ) ) {
			return '';
		}

		$html = '<div class="hfb-social">';
		foreach ( $state['active'] as $key ) {
			if ( empty( $state['urls'][ $key ] ) || ! isset( $map[ $key ] ) ) {
				continue;
			}
			$label = $map[ $key ]['label'];
			$icon  = $this->social_icon_svg( $map[ $key ]['icon'] );
			$html .= '<a class="hfb-social__link hfb-social__link--' . esc_attr( $key ) . '" href="' . esc_url( $state['urls'][ $key ] ) . '" target="_blank" rel="noopener noreferrer" aria-label="' . esc_attr( $label ) . '">' . $icon . '</a>';
		}
		$html .= '</div>';

		return $html;
	}

	/**
	 * Sosyal ikon SVG.
	 *
	 * @param string $icon İkon anahtarı.
	 * @return string
	 */
	private function social_icon_svg( $icon ) {
		$paths = array(
			'instagram' => '<rect x="3" y="3" width="18" height="18" rx="5"/><circle cx="12" cy="12" r="4"/><circle cx="17.2" cy="6.8" r="0.9" fill="currentColor" stroke="none"/>',
			'facebook'  => '<path d="M15 3.5h-1.8A3.7 3.7 0 0 0 9.5 7.2V20.5"/><path d="M6.6 10.6h7.2"/>',
			'youtube'   => '<rect x="2.5" y="6" width="19" height="12" rx="4"/><path fill="currentColor" stroke="none" d="M10.3 9.3v5.4l4.9-2.7Z"/>',
			'x'         => '<path fill="currentColor" stroke="none" d="M3.5 3h3.4l13.6 18h-3.4z"/><path fill="currentColor" stroke="none" d="M18.2 3h2.3L6.1 21H3.8z"/>',
			'tiktok'    => '<path d="M14 3v10.6a3.4 3.4 0 1 1-3-3.37"/><path d="M14 3c.4 3.1 2.7 5.3 5.8 5.6"/>',
			'whatsapp'  => '<path d="M12 3a9 9 0 0 0-7.8 13.5L3 21l4.7-1.2A9 9 0 1 0 12 3Z"/>',
			'linkedin'  => '<rect x="3" y="3" width="18" height="18" rx="4"/><path d="M8 10.5V17"/><circle cx="8" cy="7.2" r="0.9" fill="currentColor" stroke="none"/><path d="M12.3 17v-4a2.4 2.4 0 0 1 4.8 0v4"/>',
			'pinterest' => '<circle cx="12" cy="12" r="9"/><path d="M10.4 19.2c-.3-1 0-2.3.3-3.3l1-4.2"/><path d="M8.6 9.9a3.4 3.4 0 1 1 6.8.4c0 2.3-1.2 3.9-2.9 3.9-.9 0-1.6-.7-1.4-1.6"/>',
		);

		$path = isset( $paths[ $icon ] ) ? $paths[ $icon ] : '<circle cx="12" cy="12" r="9"/>';

		return '<svg class="hfb-icon hfb-icon--social" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true">' . $path . '</svg>';
	}

	/**
	 * HFB chrome metni (aria, uyarı). item_type=ui_string — yeni tip yok.
	 *
	 * Adım 4 aria: splash tampon nitelik görmez; data-sp-attr + tüm diller
	 * splash.js ile yazılır. HFB'de o JS yok; splash'e bağlamak Elementor
	 * çıktısını bozar. Sunucu rma_ceviri_modul ile basar (sepet/yorum);
	 * frontend.js kapat etiketini PHP aria'sından okur.
	 *
	 * @param string $metin Türkçe kaynak (__( '…', 'qrms' )).
	 * @return string
	 */
	private function hfb_cevir_ui( $metin ) {
		$metin = (string) $metin;
		if ( function_exists( 'rma_ceviri_modul' ) ) {
			return rma_ceviri_modul( 'ui_string', $metin );
		}
		return $metin;
	}

	/**
	 * Yalnızca yönetici metni (P1 option, hash kapısı). ui_string yedeği yok.
	 *
	 * @param string $metin Canlı Türkçe metin.
	 * @param string $field Defter anahtarı (hfb_footer.description …).
	 * @return string
	 */
	private function hfb_cevir_option_metin( $metin, $field ) {
		$metin = trim( (string) $metin );
		if ( '' === $metin ) {
			return '';
		}

		if ( function_exists( 'rma_ceviri_option' ) ) {
			return rma_ceviri_option( $field, $metin );
		}

		return $metin;
	}

	/**
	 * Yönetim önizlemesi ya da Elementor düzenleyicisi mi?
	 *
	 * @return bool
	 */
	private function hfb_onizleme_mi() {
		return is_admin() || $this->elementor_is_edit_mode();
	}

	/**
	 * Telif satırında yılı çalışma anında yerleştir (hash yılı hariç tutar).
	 *
	 * @param string $metin Kayıtlı veya çevrilmiş telif metni.
	 * @return string
	 */
	private function hfb_copyright_goruntule( $metin ) {
		$metin = (string) $metin;
		if ( '' === $metin ) {
			return '';
		}

		// "© 2019–2026" aralığında yalnızca SON yıl güncellenir; ilk yıl kuruluş yılıdır.
		return (string) preg_replace( '/\b(?:19|20)\d{2}\b(?!.*\b(?:19|20)\d{2}\b)/su', wp_date( 'Y' ), $metin, 1 );
	}

	/**
	 * Option sütun başlığı.
	 *
	 * GEÇİCİ (P1): önce item_type=option (hash kapısı), yoksa ve değer kod
	 * sabitiyle aynıysa P0 ui_string. İki tip bir arada durur.
	 * Faz 9 temizlik: "HFB çeviri satırları iki tipte, tek tipe indirilsin mi?"
	 *
	 * Boş değer "başlık yok" demektir — varsayılana zorlanmaz (h3 basılmasın).
	 *
	 * @param string $deger      Option değeri.
	 * @param string $varsayilan Kod sabiti (footer_defaults).
	 * @param string $field      option field (hfb_footer.hours_title …).
	 * @return string
	 */
	private function hfb_cevir_option_varsayilan( $deger, $varsayilan, $field = '' ) {
		$deger      = trim( (string) $deger );
		$varsayilan = (string) $varsayilan;
		if ( '' === $deger ) {
			return '';
		}

		if ( '' !== $field && function_exists( 'rma_ceviri_option' ) ) {
			$option = rma_ceviri_option( $field, $deger );
			if ( $option !== $deger ) {
				return $option;
			}
		}

		if ( $deger === $varsayilan ) {
			return $this->hfb_cevir_ui( $varsayilan );
		}

		return $deger;
	}
}
