<?php
/**
 * İletişim sayfası şablonu ve otomatik sayfa / menü bağlantısı.
 *
 * - [qrms_iletisim] kısa kodu: telefon, WhatsApp, e-posta, adres, harita ve
 *   "Yol tarifi" düğmeleri olan sade bir iletişim kartı basar.
 * - Bilgiler yönetimde Header & Footer → "İletişim Sayfası" sekmesinden girilir;
 *   boş bırakılan telefon/e-posta/adres footer ayarlarından alınır.
 * - "İletişim" ve (galeri modülü açıksa) "Galeri" sayfaları kendiliğinden
 *   oluşturulur; header/footer menüsündeki "#" bağlantılı Menü, Galeri ve
 *   İletişim öğeleri gerçek adreslere bağlanır.
 *
 * @package QR_Menu_Suite
 */

defined( 'ABSPATH' ) || exit;

/**
 * İletişim sayfası + otomatik sayfa/menü bağlantısı.
 */
final class QRMS_Iletisim_Sayfasi {

	const OPTION       = 'qrms_iletisim_options';
	const OPTION_PAGES = 'qrms_auto_pages';
	const OPTION_VER   = 'qrms_auto_pages_v';
	const VERSION      = 1;
	const SHORTCODE    = 'qrms_iletisim';

	/**
	 * Stili bir sayfada yalnızca bir kez basmak için.
	 *
	 * @var bool
	 */
	private static $style_printed = false;

	/**
	 * Kancaları bağlar.
	 *
	 * @return void
	 */
	public static function init() {
		add_shortcode( self::SHORTCODE, array( __CLASS__, 'render_shortcode' ) );
		add_action( 'admin_init', array( __CLASS__, 'maybe_bootstrap' ) );
	}

	/**
	 * Varsayılan ayarlar.
	 *
	 * @return array<string,mixed>
	 */
	public static function defaults() {
		return array(
			'intro'        => 'Bize ulaşmak için aşağıdaki bilgileri kullanabilirsiniz.',
			'phone'        => '',
			'whatsapp'     => '',
			'whatsapp_msg' => 'Merhaba, bilgi almak istiyorum.',
			'email'        => '',
			'address'      => '',
			'lat'          => '',
			'lng'          => '',
			'map_url'      => '',
			'map_embed'    => 1,
		);
	}

	/**
	 * Kayıtlı ayarlar (varsayılanlarla birleşik).
	 *
	 * @return array<string,mixed>
	 */
	public static function get_options() {
		$saved = get_option( self::OPTION, array() );

		return array_merge( self::defaults(), is_array( $saved ) ? $saved : array() );
	}

	/**
	 * Form girdisini temizler.
	 *
	 * @param array<string,mixed> $input   Ham girdi.
	 * @param array<string,mixed> $current Mevcut ayarlar.
	 * @return array<string,mixed>
	 */
	public static function sanitize( $input, $current ) {
		$out = is_array( $current ) ? $current : self::defaults();

		$text = array(
			'intro'        => 300,
			'phone'        => 30,
			'whatsapp'     => 30,
			'whatsapp_msg' => 200,
			'address'      => 250,
		);
		foreach ( $text as $key => $max ) {
			if ( isset( $input[ 'qrms_il_' . $key ] ) ) {
				$out[ $key ] = mb_substr( sanitize_text_field( (string) $input[ 'qrms_il_' . $key ] ), 0, $max );
			}
		}

		if ( isset( $input['qrms_il_email'] ) ) {
			$mail         = sanitize_email( (string) $input['qrms_il_email'] );
			$out['email'] = is_email( $mail ) ? $mail : '';
		}

		foreach ( array( 'lat' => 90, 'lng' => 180 ) as $key => $limit ) {
			if ( isset( $input[ 'qrms_il_' . $key ] ) ) {
				$val         = str_replace( ',', '.', trim( (string) $input[ 'qrms_il_' . $key ] ) );
				$out[ $key ] = ( '' !== $val && is_numeric( $val ) && abs( (float) $val ) <= $limit ) ? (string) (float) $val : '';
			}
		}

		if ( isset( $input['qrms_il_map_url'] ) ) {
			$url            = esc_url_raw( trim( (string) $input['qrms_il_map_url'] ), array( 'http', 'https' ) );
			$out['map_url'] = preg_match( '#^https?://#i', $url ) ? $url : '';
		}

		// Onay kutusu: bu sekme formda her zaman bulunur; gönderilmemişse kapalıdır.
		$out['map_embed'] = ! empty( $input['qrms_il_map_embed'] ) ? 1 : 0;

		return $out;
	}

	/**
	 * Telefon numarasını tel: bağlantısı için temizler.
	 *
	 * @param string $phone Ham numara.
	 * @return string Yalnızca rakam ve baştaki +.
	 */
	public static function phone_digits( $phone ) {
		$phone = trim( (string) $phone );
		$plus  = ( '' !== $phone && '+' === $phone[0] ) ? '+' : '';

		return $plus . preg_replace( '/\D+/', '', $phone );
	}

	/**
	 * WhatsApp için uluslararası biçimde numara üretir (Türkiye varsayımı).
	 *
	 * 0542… → 90542…, 542… → 90542…, +90… / 90… olduğu gibi.
	 *
	 * @param string $phone Ham numara.
	 * @return string Yalnızca rakamlar; geçersizse boş.
	 */
	public static function whatsapp_number( $phone ) {
		$digits = preg_replace( '/\D+/', '', (string) $phone );

		if ( '' === $digits ) {
			return '';
		}
		if ( 0 === strpos( $digits, '00' ) ) {
			$digits = substr( $digits, 2 );
		} elseif ( 0 === strpos( $digits, '0' ) ) {
			$digits = '90' . substr( $digits, 1 );
		} elseif ( 10 === strlen( $digits ) && '5' === $digits[0] ) {
			$digits = '90' . $digits;
		}

		return ( strlen( $digits ) >= 10 && strlen( $digits ) <= 15 ) ? $digits : '';
	}

	/**
	 * Çeviri katalog metinleri (kısa kodun sabit etiketleri).
	 *
	 * @return string[]
	 */
	public static function catalog_strings() {
		return array( 'Telefon', 'WhatsApp', 'E-posta', 'Adres', 'Ara', 'WhatsApp\'tan yaz', 'Yol tarifi al', 'Harita' );
	}

	/**
	 * Etiketi çeviri modülünden geçirir.
	 *
	 * @param string $text Türkçe metin.
	 * @return string
	 */
	private static function t( $text ) {
		if ( function_exists( 'rma_ceviri_modul' ) ) {
			return (string) rma_ceviri_modul( 'ui_string', (string) $text );
		}

		return (string) $text;
	}

	/**
	 * Boş alanları footer ayarlarıyla doldurur.
	 *
	 * @return array<string,mixed>
	 */
	private static function resolved_options() {
		$o      = self::get_options();
		$footer = get_option( 'hfb_footer_options', array() );
		$footer = is_array( $footer ) ? $footer : array();

		foreach ( array( 'phone', 'email', 'address' ) as $key ) {
			if ( '' === trim( (string) $o[ $key ] ) && ! empty( $footer[ $key ] ) ) {
				$o[ $key ] = (string) $footer[ $key ];
			}
		}

		return $o;
	}

	/**
	 * Haritada aranacak ifade (koordinat varsa o, yoksa adres).
	 *
	 * @param array<string,mixed> $o Ayarlar.
	 * @return string
	 */
	private static function map_query( $o ) {
		if ( '' !== (string) $o['lat'] && '' !== (string) $o['lng'] ) {
			return $o['lat'] . ',' . $o['lng'];
		}

		return trim( (string) $o['address'] );
	}

	/**
	 * Küçük çizgi simgeleri.
	 *
	 * @param string $name Simge adı.
	 * @return string
	 */
	private static function icon( $name ) {
		$paths = array(
			'phone'    => '<path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72c.127.96.361 1.903.7 2.81a2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45c.907.339 1.85.573 2.81.7A2 2 0 0 1 22 16.92z"/>',
			'whatsapp' => '<path d="M21 11.5a8.38 8.38 0 0 1-12.4 7.3L3 20.5l1.7-5.4A8.5 8.5 0 1 1 21 11.5z"/>',
			'mail'     => '<path d="M4 4h16a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2z"/><path d="M22 6l-10 7L2 6"/>',
			'pin'      => '<path d="M21 10c0 7-9 13-9 13S3 17 3 10a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/>',
		);

		return '<svg class="qrms-il__ic" viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
			. ( isset( $paths[ $name ] ) ? $paths[ $name ] : '' ) . '</svg>';
	}

	/**
	 * Kart satırı.
	 *
	 * @param string $icon  Simge adı.
	 * @param string $label Etiket.
	 * @param string $value Görünen değer (düz metin).
	 * @param string $href  Bağlantı (boşsa düz metin).
	 * @return string
	 */
	private static function row( $icon, $label, $value, $href = '' ) {
		$val = '' !== $href
			? '<a class="qrms-il__val" href="' . esc_url( $href, array( 'http', 'https', 'tel', 'mailto' ) ) . '">' . esc_html( $value ) . '</a>'
			: '<span class="qrms-il__val">' . esc_html( $value ) . '</span>';

		return '<li class="qrms-il__row">' . self::icon( $icon )
			. '<span class="qrms-il__txt"><span class="qrms-il__lbl">' . esc_html( $label ) . '</span>' . $val . '</span></li>';
	}

	/**
	 * [qrms_iletisim] kısa kodu.
	 *
	 * @return string
	 */
	public static function render_shortcode() {
		$o = self::resolved_options();

		$phone    = self::phone_digits( $o['phone'] );
		$wa       = self::whatsapp_number( $o['whatsapp'] );
		$mail     = (string) $o['email'];
		$address  = trim( (string) $o['address'] );
		$query    = self::map_query( $o );
		$maps_url = '' !== (string) $o['map_url']
			? (string) $o['map_url']
			: ( '' !== $query ? 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode( $query ) : '' );

		$rows = '';
		if ( '' !== $phone ) {
			$rows .= self::row( 'phone', self::t( 'Telefon' ), (string) $o['phone'], 'tel:' . $phone );
		}
		if ( '' !== $wa ) {
			$rows .= self::row( 'whatsapp', self::t( 'WhatsApp' ), (string) ( '' !== trim( (string) $o['whatsapp'] ) ? $o['whatsapp'] : $wa ), 'https://wa.me/' . $wa );
		}
		if ( '' !== $mail ) {
			$rows .= self::row( 'mail', self::t( 'E-posta' ), $mail, 'mailto:' . $mail );
		}
		if ( '' !== $address ) {
			$rows .= self::row( 'pin', self::t( 'Adres' ), $address );
		}

		$buttons = '';
		if ( '' !== $phone ) {
			$buttons .= '<a class="qrms-il__btn qrms-il__btn--call" href="' . esc_url( 'tel:' . $phone, array( 'tel' ) ) . '">' . self::icon( 'phone' ) . esc_html( self::t( 'Ara' ) ) . '</a>';
		}
		if ( '' !== $wa ) {
			$wa_url   = 'https://wa.me/' . $wa . ( '' !== trim( (string) $o['whatsapp_msg'] ) ? '?text=' . rawurlencode( (string) $o['whatsapp_msg'] ) : '' );
			$buttons .= '<a class="qrms-il__btn qrms-il__btn--wa" href="' . esc_url( $wa_url ) . '" target="_blank" rel="noopener noreferrer">' . self::icon( 'whatsapp' ) . esc_html( self::t( 'WhatsApp\'tan yaz' ) ) . '</a>';
		}
		if ( '' !== $maps_url ) {
			$buttons .= '<a class="qrms-il__btn qrms-il__btn--map" href="' . esc_url( $maps_url ) . '" target="_blank" rel="noopener noreferrer">' . self::icon( 'pin' ) . esc_html( self::t( 'Yol tarifi al' ) ) . '</a>';
		}

		$map = '';
		if ( ! empty( $o['map_embed'] ) && '' !== $query ) {
			$src = 'https://www.google.com/maps?q=' . rawurlencode( $query ) . '&z=16&output=embed';
			$map = '<div class="qrms-il__map"><iframe src="' . esc_url( $src ) . '" title="' . esc_attr( self::t( 'Harita' ) ) . '" loading="lazy" referrerpolicy="no-referrer-when-downgrade" allowfullscreen></iframe></div>';
		}

		if ( '' === $rows && '' === $buttons && '' === $map ) {
			// Hiç bilgi girilmemiş: ziyaretçiye boş kart gösterilmez; yöneticiye ipucu.
			if ( current_user_can( 'manage_options' ) ) {
				return '<p class="qrms-il__empty">' . esc_html__( 'İletişim bilgisi girilmemiş. Yönetim → Header & Footer → İletişim Sayfası sekmesinden ekleyin.', 'qrms' ) . '</p>';
			}

			return '';
		}

		$intro = trim( (string) $o['intro'] );
		$html  = self::style();
		$html .= '<section class="qrms-il">';
		if ( '' !== $intro ) {
			$html .= '<p class="qrms-il__intro">' . esc_html( self::t( $intro ) ) . '</p>';
		}
		if ( '' !== $rows ) {
			$html .= '<ul class="qrms-il__list">' . $rows . '</ul>';
		}
		if ( '' !== $buttons ) {
			$html .= '<div class="qrms-il__actions">' . $buttons . '</div>';
		}
		$html .= $map . '</section>';

		return $html;
	}

	/**
	 * Kısa kodun stili (sayfada bir kez). Koyu/açık temada okunur kalması için
	 * renkler sitenin metin rengini miras alır.
	 *
	 * @return string
	 */
	private static function style() {
		if ( self::$style_printed ) {
			return '';
		}
		self::$style_printed = true;

		return '<style id="qrms-il-css">'
			. '.qrms-il{box-sizing:border-box;margin:0 auto;max-width:720px;padding:8px 0 24px;color:inherit}'
			. '.qrms-il *{box-sizing:border-box}'
			. '.qrms-il__intro{font-size:17px;line-height:1.6;margin:0 0 20px}'
			. '.qrms-il__list{list-style:none;margin:0 0 20px;padding:0;display:grid;gap:12px}'
			. '.qrms-il__row{align-items:flex-start;background:rgba(127,127,127,.12);border:1px solid rgba(127,127,127,.28);border-radius:14px;display:flex;gap:14px;padding:16px 18px}'
			. '.qrms-il__ic{color:#c9a84c;flex:none;margin-top:2px}'
			. '.qrms-il__txt{display:flex;flex-direction:column;gap:2px;min-width:0}'
			. '.qrms-il__lbl{font-size:13px;opacity:.75;text-transform:uppercase;letter-spacing:.06em}'
			. '.qrms-il__val{color:inherit;font-size:17px;line-height:1.45;overflow-wrap:anywhere;text-decoration:none}'
			. '.qrms-il a.qrms-il__val{color:inherit;font-weight:600;text-decoration:none}'
			. '.qrms-il a.qrms-il__btn,.qrms-il a.qrms-il__btn:hover{text-decoration:none}'
			. '.qrms-il__actions{display:flex;flex-wrap:wrap;gap:10px;margin:0 0 20px}'
			. '.qrms-il__btn{align-items:center;border-radius:999px;display:inline-flex;font-size:16px;font-weight:700;gap:8px;justify-content:center;min-height:48px;padding:0 20px;text-decoration:none}'
			. '.qrms-il__btn--call{background:#c9a84c;color:#0a0a0c}'
			. '.qrms-il__btn--wa{background:#25d366;color:#0a0a0c}'
			. '.qrms-il__btn--map{background:transparent;border:2px solid currentColor;color:inherit}'
			. '.qrms-il__btn:focus-visible,.qrms-il__val:focus-visible{outline:3px solid #c9a84c;outline-offset:3px}'
			. '.qrms-il__map{border-radius:14px;height:320px;overflow:hidden}'
			. '.qrms-il__map iframe{border:0;height:100%;width:100%}'
			. '.qrms-il__empty{opacity:.8}'
			// Sitenin temasına göre okunur renk: tema anahtarı html[data-qrms-eff] belirler;
			// tema metin rengi koyu zeminde koyu kalabildiği için açıkça verilir.
			. 'html[data-qrms-eff="dark"] .qrms-il{color:#f5f0e8}'
			. 'html[data-qrms-eff="light"] .qrms-il{color:#1d1c19}'
			. 'html[data-qrms-eff="dark"] .qrms-il__btn--call,html[data-qrms-eff="dark"] .qrms-il__btn--wa{color:#0a0a0c}'
			. '@media (max-width:520px){.qrms-il__btn{flex:1 1 100%}.qrms-il__map{height:260px}}'
			. '</style>';
	}

	/* ------------------------------------------------------------------ */
	/* Otomatik sayfa + menü bağlantısı                                    */
	/* ------------------------------------------------------------------ */

	/**
	 * Eklenti güncellemesinden sonra yönetim ekranına ilk girişte bir kez çalışır.
	 *
	 * @return void
	 */
	public static function maybe_bootstrap() {
		if ( (int) get_option( self::OPTION_VER, 0 ) >= self::VERSION || ! current_user_can( 'manage_options' ) ) {
			return;
		}

		self::sync( false );
		update_option( self::OPTION_VER, self::VERSION );
	}

	/**
	 * Sayfaları oluşturur ve menüleri bağlar.
	 *
	 * @param bool $force true: yöneticinin sildiği sayfalar da yeniden oluşturulur.
	 * @return array<string,int> Sayfa kimlikleri.
	 */
	public static function sync( $force = false ) {
		$ids = self::ensure_pages( $force );
		self::link_menus( $ids );

		return $ids;
	}

	/**
	 * Otomatik sayfa tanımları.
	 *
	 * @return array<string,array<string,string>>
	 */
	private static function page_defs() {
		$defs = array(
			'iletisim' => array(
				'title'     => 'İletişim',
				'slug'      => 'iletisim',
				'shortcode' => '[' . self::SHORTCODE . ']',
			),
		);

		if ( shortcode_exists( 'qrmenu_gallery' ) ) {
			$defs['galeri'] = array(
				'title'     => 'Galeri',
				'slug'      => 'galeri',
				'shortcode' => '[qrmenu_gallery]',
			);
		}

		return $defs;
	}

	/**
	 * Sayfaları yoksa oluşturur; varsa (aynı kısa kodu içeren) mevcut sayfayı sahiplenir.
	 *
	 * @param bool $force Yönetici tarafından silinmiş sayfaları da yeniden oluştur.
	 * @return array<string,int>
	 */
	public static function ensure_pages( $force = false ) {
		$ids = get_option( self::OPTION_PAGES, array() );
		$ids = is_array( $ids ) ? $ids : array();

		foreach ( self::page_defs() as $key => $def ) {
			$id = isset( $ids[ $key ] ) ? absint( $ids[ $key ] ) : 0;

			if ( $id && get_post( $id ) && 'trash' !== get_post_status( $id ) ) {
				continue;
			}
			if ( $id && ! $force ) {
				// Daha önce oluşturulup yönetici tarafından silinmiş: yeniden dayatma.
				continue;
			}

			$existing = get_page_by_path( $def['slug'] );
			if ( $existing && false !== strpos( (string) $existing->post_content, $def['shortcode'] ) && 'trash' !== $existing->post_status ) {
				$ids[ $key ] = (int) $existing->ID;
				continue;
			}

			$new_id = wp_insert_post(
				array(
					'post_type'    => 'page',
					'post_status'  => 'publish',
					'post_title'   => $def['title'],
					'post_name'    => $def['slug'],
					'post_content' => $def['shortcode'],
				)
			);

			if ( $new_id && ! is_wp_error( $new_id ) ) {
				$ids[ $key ] = (int) $new_id;
			}
		}

		update_option( self::OPTION_PAGES, $ids );

		return $ids;
	}

	/**
	 * Header/footer menülerindeki yer tutucu ("#" veya boş) Menü / Galeri /
	 * İletişim öğelerini gerçek adreslere bağlar. Header menüsünde bu öğeler
	 * hiç yoksa ve sayfa varsa sonuna eklenir.
	 *
	 * @param array<string,int> $ids Sayfa kimlikleri.
	 * @return int Güncellenen/eklenen öğe sayısı.
	 */
	public static function link_menus( $ids ) {
		$header = get_option( 'hfb_header_options', array() );
		$footer = get_option( 'hfb_footer_options', array() );

		$header_menu = ( is_array( $header ) && ! empty( $header['menu_id'] ) ) ? (int) $header['menu_id'] : 0;
		$menu_ids    = $header_menu ? array( $header_menu ) : array();

		$rows = ( is_array( $footer ) && isset( $footer['layout']['rows'] ) && is_array( $footer['layout']['rows'] ) ) ? $footer['layout']['rows'] : array();
		foreach ( $rows as $row ) {
			foreach ( ( isset( $row['cols'] ) && is_array( $row['cols'] ) ) ? $row['cols'] : array() as $col ) {
				foreach ( ( isset( $col['blocks'] ) && is_array( $col['blocks'] ) ) ? $col['blocks'] : array() as $block ) {
					if ( is_array( $block ) && 'menu' === ( $block['type'] ?? '' ) && ! empty( $block['menu_id'] ) ) {
						$menu_ids[] = (int) $block['menu_id'];
					}
				}
			}
		}

		$changed = 0;
		foreach ( array_unique( array_filter( $menu_ids ) ) as $menu_id ) {
			$items = wp_get_nav_menu_items( $menu_id );
			$items = is_array( $items ) ? $items : array();
			$seen  = array();

			foreach ( $items as $item ) {
				$key = self::title_key( (string) $item->title );
				$url = trim( (string) $item->url );

				if ( ! in_array( $key, array( 'menu', 'galeri', 'iletisim' ), true ) ) {
					continue;
				}
				$seen[ $key ] = true;

				if ( '' !== $url && '#' !== $url ) {
					continue;
				}

				$args = self::item_args( $key, $ids );
				if ( ! $args ) {
					continue;
				}

				$args += array(
					'menu-item-title'     => (string) $item->title,
					'menu-item-position'  => (int) $item->menu_order,
					'menu-item-parent-id' => (int) $item->menu_item_parent,
					'menu-item-classes'   => is_array( $item->classes ) ? implode( ' ', $item->classes ) : '',
					'menu-item-target'    => (string) $item->target,
					'menu-item-attr-title' => (string) $item->attr_title,
					'menu-item-description' => (string) $item->description,
					'menu-item-xfn'       => (string) $item->xfn,
					'menu-item-status'    => 'publish',
				);

				wp_update_nav_menu_item( $menu_id, (int) $item->db_id, $args );
				++$changed;
			}

			// Yalnızca header menüsünde eksik Galeri / İletişim eklenir.
			if ( $menu_id === $header_menu ) {
				$pos = count( $items );
				foreach ( array( 'galeri', 'iletisim' ) as $key ) {
					if ( isset( $seen[ $key ] ) ) {
						continue;
					}
					$args = self::item_args( $key, $ids );
					if ( ! $args ) {
						continue;
					}
					$args += array(
						'menu-item-title'    => 'galeri' === $key ? 'Galeri' : 'İletişim',
						'menu-item-position' => ++$pos,
						'menu-item-status'   => 'publish',
					);
					wp_update_nav_menu_item( $menu_id, 0, $args );
					++$changed;
				}
			}
		}

		return $changed;
	}

	/**
	 * Başlığı karşılaştırma anahtarına çevirir (Menü → menu, İletişim → iletisim).
	 *
	 * @param string $title Menü başlığı.
	 * @return string
	 */
	private static function title_key( $title ) {
		$title = function_exists( 'mb_strtolower' ) ? mb_strtolower( trim( $title ), 'UTF-8' ) : strtolower( trim( $title ) );

		return strtr( $title, array( 'ü' => 'u', 'ı' => 'i', 'i̇' => 'i', 'ş' => 's', 'ğ' => 'g', 'ö' => 'o', 'ç' => 'c' ) );
	}

	/**
	 * Öğenin bağlanacağı hedef.
	 *
	 * @param string            $key Menu / galeri / iletisim.
	 * @param array<string,int> $ids Sayfa kimlikleri.
	 * @return array<string,mixed> Boşsa bağlanacak hedef yok.
	 */
	private static function item_args( $key, $ids ) {
		if ( 'menu' === $key ) {
			return array(
				'menu-item-type' => 'custom',
				'menu-item-url'  => home_url( '/' ),
			);
		}

		$page = isset( $ids[ $key ] ) ? absint( $ids[ $key ] ) : 0;
		if ( ! $page || 'publish' !== get_post_status( $page ) ) {
			return array();
		}

		return array(
			'menu-item-type'      => 'post_type',
			'menu-item-object'    => 'page',
			'menu-item-object-id' => $page,
		);
	}

	/**
	 * Oluşturulan sayfaların durumu (yönetim ekranı için).
	 *
	 * @return array<string,array<string,mixed>>
	 */
	public static function page_status() {
		$ids = get_option( self::OPTION_PAGES, array() );
		$ids = is_array( $ids ) ? $ids : array();
		$out = array();

		foreach ( self::page_defs() as $key => $def ) {
			$id  = isset( $ids[ $key ] ) ? absint( $ids[ $key ] ) : 0;
			$ok  = $id && get_post( $id ) && 'publish' === get_post_status( $id );
			$out[ $key ] = array(
				'title' => $def['title'],
				'ok'    => (bool) $ok,
				'url'   => $ok ? get_permalink( $id ) : '',
				'edit'  => $ok ? get_edit_post_link( $id, 'raw' ) : '',
			);
		}

		return $out;
	}

	/**
	 * Yönetim: "İletişim Sayfası" sekmesinin alanları.
	 *
	 * @return void
	 */
	public static function render_admin_fields() {
		$o      = self::get_options();
		$status = self::page_status();
		$field  = static function ( $id, $label, $value, $placeholder = '', $type = 'text', $desc = '' ) {
			?>
			<div class="qrms-field">
				<label class="qrms-label" for="qrms_il_<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $label ); ?></label>
				<input type="<?php echo esc_attr( $type ); ?>" id="qrms_il_<?php echo esc_attr( $id ); ?>" name="qrms_il_<?php echo esc_attr( $id ); ?>" class="qrms-input" value="<?php echo esc_attr( (string) $value ); ?>" placeholder="<?php echo esc_attr( $placeholder ); ?>" />
				<?php if ( '' !== $desc ) : ?>
					<p class="description"><?php echo esc_html( $desc ); ?></p>
				<?php endif; ?>
			</div>
			<?php
		};
		?>
		<div class="qrms-card">
			<h2 class="qrms-card-title"><?php esc_html_e( 'İletişim Sayfası', 'qrms' ); ?></h2>
			<p class="description"><?php esc_html_e( 'Bu bilgiler "İletişim" sayfasında kart, düğme ve harita olarak gösterilir. Telefon, e-posta veya adres boş bırakılırsa Footer sekmesindeki değerler kullanılır.', 'qrms' ); ?></p>

			<div class="qrms-field">
				<strong><?php esc_html_e( 'Otomatik sayfalar', 'qrms' ); ?></strong>
				<ul>
					<?php foreach ( $status as $row ) : ?>
						<li>
							<?php echo esc_html( $row['title'] ); ?> —
							<?php if ( $row['ok'] ) : ?>
								<a href="<?php echo esc_url( $row['url'] ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Sayfayı görüntüle', 'qrms' ); ?></a>
								<?php if ( ! empty( $row['edit'] ) ) : ?>
									· <a href="<?php echo esc_url( $row['edit'] ); ?>"><?php esc_html_e( 'Düzenle', 'qrms' ); ?></a>
								<?php endif; ?>
							<?php else : ?>
								<em><?php esc_html_e( 'oluşturulmadı', 'qrms' ); ?></em>
							<?php endif; ?>
						</li>
					<?php endforeach; ?>
				</ul>
				<button type="submit" name="hfb_sync_pages" value="1" class="qrms-button">
					<?php esc_html_e( 'Sayfaları oluştur ve menüye bağla', 'qrms' ); ?>
				</button>
				<p class="description"><?php esc_html_e( 'Header/footer menüsündeki "#" bağlantılı Menü, Galeri ve İletişim öğeleri gerçek adreslere bağlanır. Menü → ana sayfa.', 'qrms' ); ?></p>
			</div>

			<?php
			$field( 'intro', __( 'Giriş metni', 'qrms' ), $o['intro'], '', 'text', __( 'Kartların üstünde görünen kısa metin (en fazla 300 karakter).', 'qrms' ) );
			$field( 'phone', __( 'Telefon', 'qrms' ), $o['phone'], '0850 346 6586', 'tel' );
			$field( 'whatsapp', __( 'WhatsApp numarası', 'qrms' ), $o['whatsapp'], '0542 204 35 87', 'tel', __( 'Başında 0 veya +90 olabilir; otomatik uluslararası biçime çevrilir.', 'qrms' ) );
			$field( 'whatsapp_msg', __( 'WhatsApp hazır mesajı', 'qrms' ), $o['whatsapp_msg'], '' );
			$field( 'email', __( 'E-posta', 'qrms' ), $o['email'], 'info@ornek.com', 'email' );
			$field( 'address', __( 'Adres', 'qrms' ), $o['address'], '', 'text', __( 'Haritada bu adres aranır (konum bilgisi girilmediyse).', 'qrms' ) );
			?>
			<div class="qrms-field">
				<label class="qrms-label"><?php esc_html_e( 'Konum (isteğe bağlı)', 'qrms' ); ?></label>
				<input type="text" inputmode="decimal" name="qrms_il_lat" class="qrms-input" value="<?php echo esc_attr( (string) $o['lat'] ); ?>" placeholder="<?php esc_attr_e( 'Enlem, örn: 41.0082', 'qrms' ); ?>" aria-label="<?php esc_attr_e( 'Enlem', 'qrms' ); ?>" />
				<input type="text" inputmode="decimal" name="qrms_il_lng" class="qrms-input" value="<?php echo esc_attr( (string) $o['lng'] ); ?>" placeholder="<?php esc_attr_e( 'Boylam, örn: 28.9784', 'qrms' ); ?>" aria-label="<?php esc_attr_e( 'Boylam', 'qrms' ); ?>" />
				<p class="description"><?php esc_html_e( 'Google Haritalar\'da yere sağ tıklayıp koordinatı kopyalayabilirsiniz. Girilirse harita ve yol tarifi tam bu noktayı gösterir.', 'qrms' ); ?></p>
			</div>
			<?php
			$field( 'map_url', __( 'Yol tarifi bağlantısı (isteğe bağlı)', 'qrms' ), $o['map_url'], 'https://maps.app.goo.gl/…', 'url', __( 'Girilirse "Yol tarifi al" düğmesi bu bağlantıyı açar; boşsa adres/konumdan otomatik üretilir.', 'qrms' ) );
			?>
			<div class="qrms-field">
				<label class="hfb-check-row">
					<input type="checkbox" name="qrms_il_map_embed" value="1" <?php checked( ! empty( $o['map_embed'] ) ); ?> />
					<span><?php esc_html_e( 'Sayfada harita göster (Google Haritalar)', 'qrms' ); ?></span>
				</label>
				<p class="description"><?php esc_html_e( 'Kapalıyken Google\'a istek gitmez; yalnızca düğmeler görünür.', 'qrms' ); ?></p>
			</div>
		</div>
		<?php
	}
}
