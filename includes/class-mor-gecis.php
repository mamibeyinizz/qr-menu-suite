<?php
/**
 * Mor tema geçişi: veritabanında kayıtlı eski siyah / altın / koyu yeşil renkleri
 * mor karşılıklarına bir kez dönüştürür.
 *
 * Eklenti kodundaki varsayılanlar zaten mor; ancak yönetici ekranlarından
 * kaydedilmiş ayarlar (header/footer, açılış ekranı, menü teması, giriş ekranı…)
 * eski renk kodlarını taşımaya devam eder. Bu sınıf onları, kaynak koddaki
 * dönüşümle AYNI kuralla (parlaklık korunur → kontrast oranları değişmez) çevirir.
 *
 * - Yalnızca eklentiye ait seçenek adları taranır (hfb_, qmo_, qrm_, qrms_, rma_ …).
 * - Yalnızca "#rrggbb" ve rgb()/rgba() değerleri değişir; başka hiçbir metne dokunulmaz.
 * - Bir kez çalışır (`qrms_mor_gecis_v2`), tekrar tetiklenmez.
 *
 * @package QR_Menu_Suite
 */

defined( 'ABSPATH' ) || exit;

class QRMS_Mor_Gecis {

	const FLAG = 'qrms_mor_gecis_v2';

	const FLAG_BEYAZ = 'qrms_mor_beyaz_v1';

	const FLAG_BEYAZ2 = 'qrms_mor_beyaz_v2';

	const FLAG_BEYAZ3 = 'qrms_mor_beyaz_v3';

	public static function init() {
		add_action( 'init', array( __CLASS__, 'calistir' ), 1 );
	}

	public static function calistir() {
		self::beyaz_menu();
		self::beyaz_menu_2();
		self::beyaz_menu_3();
		if ( get_option( self::FLAG ) ) {
			return;
		}
		update_option( self::FLAG, '1', true ); // Önce işaretle: çakışan isteklerde çift çalışmasın.
		self::tara();
		do_action( 'qrms_mor_gecis_tamamlandi' );
	}

	/**
	 * Menü ve header/footer: koyu zemin yerine beyaz zemin, mor vurgu (bir kez).
	 * Yönetici ekranındaki "Beyaz & Mor" paletiyle birebir aynı değerler.
	 *
	 * @return void
	 */
	public static function beyaz_menu() {
		if ( get_option( self::FLAG_BEYAZ ) ) {
			return;
		}
		update_option( self::FLAG_BEYAZ, '1', true );

		update_option(
			'rma_color_settings',
			array(
				'bg'                => '#ffffff',
				'card'              => '#ffffff',
				'text'              => '#2e1a47',
				'border'            => '#e6dcf5',
				'accent'            => '#7c3aed',
				'desc'              => '#6b5b84',
				'toolbar_bg'        => '#f7f3fd',
				'modal_bg'          => '#ffffff',
				'section_title'     => '#4c1d95',
				'filter_btn_border' => '#d9c9f3',
				'filter_btn_text'   => '#5b21b6',
			)
		);
		$nav = (array) get_option( 'rma_nav_design_settings', array() );
		update_option(
			'rma_nav_design_settings',
			array_merge(
				$nav,
				array(
					'preset'       => 'modern_white',
					'bg'           => '#ffffff',
					'text'         => '#6b5b84',
					'active'       => '#7c3aed',
					'border_color' => '#e6dcf5',
					'blur'         => '0',
				)
			)
		);

		$map = array(
			'#150f1d' => '#ffffff',
			'#150f1c' => '#ffffff',
			'#f2eff7' => '#2e1a47',
			'#c49aef' => '#7c3aed',
		);
		foreach ( array( 'hfb_header_options', 'hfb_footer_options', 'hfb_hamburger_options' ) as $opt ) {
			$v = get_option( $opt );
			if ( ! is_array( $v ) ) {
				continue;
			}
			foreach ( $v as $k => $x ) {
				if ( ! is_string( $x ) ) {
					continue;
				}
				$lx = strtolower( $x );
				if ( false !== strpos( $k, 'btn_text' ) && isset( $map[ $lx ] ) ) {
					$v[ $k ] = '#ffffff';
				} elseif ( isset( $map[ $lx ] ) ) {
					$v[ $k ] = $map[ $lx ];
				}
			}
			update_option( $opt, $v );
		}
		wp_cache_flush();
	}

	/**
	 * Beyaz menü düzeltmesi (bir kez): footer koyu mor kalır (CSS'i koyu zemin
	 * kullanır, yazıları açık olmalı); ürün yazı/fiyat renkleri ve Elementor'daki
	 * siyah kapsayıcı beyaz zeminle uyumlu hale gelir.
	 *
	 * @return void
	 */
	public static function beyaz_menu_2() {
		if ( get_option( self::FLAG_BEYAZ2 ) ) {
			return;
		}
		update_option( self::FLAG_BEYAZ2, '1', true );

		$footer = get_option( 'hfb_footer_options' );
		if ( is_array( $footer ) ) {
			$geri = array(
				'#2e1a47' => '#f2eff7',
				'#7c3aed' => '#c49aef',
			);
			foreach ( $footer as $k => $x ) {
				if ( ! is_string( $x ) ) {
					continue;
				}
				$lx = strtolower( $x );
				if ( false !== strpos( $k, 'btn_text' ) && '#ffffff' === $lx ) {
					$footer[ $k ] = '#150f1d';
				} elseif ( isset( $geri[ $lx ] ) ) {
					$footer[ $k ] = $geri[ $lx ];
				}
			}
			update_option( 'hfb_footer_options', $footer );
		}

		$typo = get_option( 'rma_typo_settings' );
		if ( is_array( $typo ) ) {
			$map = array(
				'#f2eff7' => '#2e1a47',
				'#c49aef' => '#6d28d9',
				'#dabff5' => '#4c1d95',
			);
			foreach ( $typo as $k => $x ) {
				if ( is_string( $x ) && isset( $map[ strtolower( $x ) ] ) ) {
					$typo[ $k ] = $map[ strtolower( $x ) ];
				}
			}
			update_option( 'rma_typo_settings', $typo );
		}

		// Elementor: siyah kapsayıcı zeminleri beyaz.
		global $wpdb;
		$ids = $wpdb->get_col( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_elementor_data' AND meta_value LIKE '%\"background_color\":\"#000000\"%'" ); // phpcs:ignore
		foreach ( (array) $ids as $id ) {
			$raw = get_post_meta( (int) $id, '_elementor_data', true );
			if ( is_string( $raw ) && '' !== $raw ) {
				$yeni = str_replace( '"background_color":"#000000"', '"background_color":"#ffffff"', $raw );
				if ( $yeni !== $raw ) {
					update_post_meta( (int) $id, '_elementor_data', wp_slash( $yeni ) );
					delete_post_meta( (int) $id, '_elementor_css' );
				}
			}
		}
		if ( class_exists( '\\Elementor\\Plugin' ) && isset( \Elementor\Plugin::$instance->files_manager ) ) {
			\Elementor\Plugin::$instance->files_manager->clear_cache();
		}
		wp_cache_flush();
	}

	/**
	 * Çalışma saatleri kartı: kayıtlı koyu renkleri sil; stylesheet'in açık
	 * (beyaz/mor) varsayılanları geçerli olur (bir kez).
	 *
	 * @return void
	 */
	public static function beyaz_menu_3() {
		if ( get_option( self::FLAG_BEYAZ3 ) ) {
			return;
		}
		update_option( self::FLAG_BEYAZ3, '1', true );
		delete_option( 'qrms_calisma_saatleri_renkler' );
		wp_cache_flush();
	}

	/**
	 * Eklenti seçeneklerini tarar ve renkleri dönüştürür.
	 *
	 * @return int Güncellenen seçenek sayısı.
	 */
	public static function tara() {
		global $wpdb;
		$say  = 0;
		$rows = $wpdb->get_results(
			"SELECT option_name FROM {$wpdb->options}
			 WHERE option_name REGEXP '^(hfb|qmo|qrm|qrms|rma|qrmenu|splash|gemini)_'
			   AND option_name NOT LIKE '%license%' AND option_name NOT LIKE '%api_key%'
			   AND option_name NOT LIKE '%_pin%'" // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		);
		foreach ( (array) $rows as $r ) {
			$eski = get_option( $r->option_name );
			$yeni = self::deger_donustur( $eski );
			if ( $yeni !== $eski ) {
				update_option( $r->option_name, $yeni );
				++$say;
			}
		}
		// Üretilmiş CSS / önbellekler yeniden oluşsun.
		$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\_transient\_rma\_%' OR option_name LIKE '\_transient\_timeout\_rma\_%'" ); // phpcs:ignore
		if ( function_exists( 'wp_cache_flush' ) ) {
			wp_cache_flush();
		}
		return $say;
	}

	/**
	 * Dizi/nesne/metin içindeki renkleri özyinelemeli dönüştürür.
	 *
	 * @param mixed $v Değer.
	 * @return mixed
	 */
	public static function deger_donustur( $v ) {
		if ( is_string( $v ) ) {
			return self::metin( $v );
		}
		if ( is_array( $v ) ) {
			foreach ( $v as $k => $x ) {
				$v[ $k ] = self::deger_donustur( $x );
			}
		}
		return $v;
	}

	/**
	 * Metindeki #rrggbb ve rgb()/rgba() renklerini dönüştürür.
	 *
	 * @param string $s Metin.
	 * @return string
	 */
	public static function metin( $s ) {
		$s = preg_replace_callback(
			'/#([0-9a-fA-F]{6})(?![0-9a-fA-F])/',
			function ( $m ) {
				$v = $m[1];
				$c = self::donustur( hexdec( substr( $v, 0, 2 ) ), hexdec( substr( $v, 2, 2 ) ), hexdec( substr( $v, 4, 2 ) ) );
				if ( ! $c ) {
					return $m[0];
				}
				$o = sprintf( '#%02x%02x%02x', $c[0], $c[1], $c[2] );
				return ( strtoupper( $v ) === $v ) ? strtoupper( $o ) : $o;
			},
			$s
		);
		return preg_replace_callback(
			'/(rgba?\(\s*)(\d{1,3})(\s*,\s*)(\d{1,3})(\s*,\s*)(\d{1,3})/',
			function ( $m ) {
				$r = (int) $m[2];
				$g = (int) $m[4];
				$b = (int) $m[6];
				if ( max( $r, $g, $b ) > 255 ) {
					return $m[0];
				}
				$c = self::donustur( $r, $g, $b );
				return $c ? $m[1] . $c[0] . $m[3] . $c[1] . $m[5] . $c[2] : $m[0];
			},
			$s
		);
	}

	private static function lin( $c ) {
		return $c <= 0.03928 ? $c / 12.92 : pow( ( $c + 0.055 ) / 1.055, 2.4 );
	}

	private static function lum( $r, $g, $b ) {
		return 0.2126 * self::lin( $r ) + 0.7152 * self::lin( $g ) + 0.0722 * self::lin( $b );
	}

	/** @return array{0:float,1:float,2:float} h,l,s (0..1) */
	private static function rgb_hls( $r, $g, $b ) {
		$mx = max( $r, $g, $b );
		$mn = min( $r, $g, $b );
		$l  = ( $mn + $mx ) / 2.0;
		if ( $mn === $mx ) {
			return array( 0.0, $l, 0.0 );
		}
		$d = $mx - $mn;
		$s = $l <= 0.5 ? $d / ( $mx + $mn ) : $d / ( 2.0 - $mx - $mn );
		$rc = ( $mx - $r ) / $d;
		$gc = ( $mx - $g ) / $d;
		$bc = ( $mx - $b ) / $d;
		if ( $r === $mx ) {
			$h = $bc - $gc;
		} elseif ( $g === $mx ) {
			$h = 2.0 + $rc - $bc;
		} else {
			$h = 4.0 + $gc - $rc;
		}
		$h = fmod( $h / 6.0, 1.0 );
		if ( $h < 0 ) {
			$h += 1.0;
		}
		return array( $h, $l, $s );
	}

	private static function v( $m1, $m2, $h ) {
		$h = fmod( $h, 1.0 );
		if ( $h < 0 ) {
			$h += 1.0;
		}
		if ( $h < 1 / 6 ) {
			return $m1 + ( $m2 - $m1 ) * $h * 6.0;
		}
		if ( $h < 0.5 ) {
			return $m2;
		}
		if ( $h < 2 / 3 ) {
			return $m1 + ( $m2 - $m1 ) * ( 2 / 3 - $h ) * 6.0;
		}
		return $m1;
	}

	private static function hls_rgb( $h, $l, $s ) {
		if ( 0.0 === $s ) {
			return array( $l, $l, $l );
		}
		$m2 = $l <= 0.5 ? $l * ( 1.0 + $s ) : $l + $s - ( $l * $s );
		$m1 = 2.0 * $l - $m2;
		return array( self::v( $m1, $m2, $h + 1 / 3 ), self::v( $m1, $m2, $h ), self::v( $m1, $m2, $h - 1 / 3 ) );
	}

	/**
	 * Eski palet rengini mor karşılığına çevirir (yoksa null: renk paletin dışında).
	 * Kural, kaynak kod dönüşümüyle birebir aynıdır.
	 *
	 * @return int[]|null
	 */
	public static function donustur( $r8, $g8, $b8 ) {
		$r = $r8 / 255;
		$g = $g8 / 255;
		$b = $b8 / 255;
		list( $h, $l, $s ) = self::rgb_hls( $r, $g, $b );
		$H = $h * 360;
		$t = null;
		if ( $s < 0.04 ) {
			$t = $l < 0.36 ? array( 268, 0.30 ) : null;
		} elseif ( $H >= 40 && $H <= 47.5 && $s <= 0.78 ) {
			$t = array( 270, min( 0.72, $s * 1.5 ) );
		} elseif ( $H >= 34 && $H <= 55 && $l > 0.88 && $s <= 0.78 ) {
			$t = array( 264, $s * 0.8 );
		} elseif ( $H >= 148 && $H <= 168 && $l <= 0.22 && $s >= 0.08 ) {
			$t = array( 268, $s );
		} elseif ( $H >= 125 && $H <= 165 && $l >= 0.9 && $s < 0.45 ) {
			$t = array( 266, $s );
		} elseif ( $s < 0.15 && $H >= 70 && $H <= 175 ) {
			$t = array( 268, max( $s, 0.12 ) );
		} elseif ( $s < 0.15 && $H >= 20 && $H < 70 ) {
			$t = array( 268, max( $s, 0.12 ) );
		} elseif ( $l < 0.09 && $s < 0.5 ) {
			$t = array( 268, max( $s, 0.30 ) );
		} elseif ( $H >= 195 && $H <= 228 && $s >= 0.5 ) {
			$t = array( 266, min( 0.8, $s ) );
		}
		if ( ! $t ) {
			return null;
		}
		$Y  = max( self::lum( $r, $g, $b ), 0.006 );
		$th = $t[0] / 360;
		$ts = min( 1.0, $t[1] );
		$lo = 0.0;
		$hi = 1.0;
		for ( $i = 0; $i < 40; $i++ ) {
			$m   = ( $lo + $hi ) / 2;
			$rgb = self::hls_rgb( $th, $m, $ts );
			if ( self::lum( $rgb[0], $rgb[1], $rgb[2] ) < $Y ) {
				$lo = $m;
			} else {
				$hi = $m;
			}
		}
		$rgb = self::hls_rgb( $th, ( $lo + $hi ) / 2, $ts );
		return array( (int) round( $rgb[0] * 255 ), (int) round( $rgb[1] * 255 ), (int) round( $rgb[2] * 255 ) );
	}
}
