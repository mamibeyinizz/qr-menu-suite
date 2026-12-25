<?php
/**
 * Kısa kod betiklerini içerik süzgecinin dışında basar.
 *
 * Blok temalar kısa kod çıktısını da wptexturize'dan geçirir; satır içi betikteki
 * "&&" "&#038;&#038;" olur ve betik ayrıştırılamaz.
 *
 * @package QRMenuSuite
 */

defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'qrms_betik_bas' ) ) {
	/**
	 * Betiği footer'a sıraya alır; footer betikleri çoktan basıldıysa (ya da AJAX,
	 * REST, yönetim gibi footer kuyruğu olmayan bağlamda) etiketi döndürür.
	 *
	 * @param string $js     Etiketsiz JS gövdesi.
	 * @param string $handle Sayfa içinde benzersiz tanıtıcı.
	 * @return string Sıraya alındıysa boş, aksi hâlde <script> etiketi.
	 */
	function qrms_betik_bas( $js, $handle ) {
		$js = trim( (string) $js );
		if ( '' === $js ) {
			return '';
		}

		$satir_ici = wp_doing_ajax() || is_admin() || ( defined( 'REST_REQUEST' ) && REST_REQUEST )
			|| did_action( 'wp_print_footer_scripts' );

		if ( $satir_ici ) {
			if ( function_exists( 'wp_print_inline_script_tag' ) ) {
				ob_start();
				wp_print_inline_script_tag( $js, array( 'id' => $handle ) );
				return (string) ob_get_clean();
			}
			return '<script id="' . esc_attr( $handle ) . '">' . $js . '</script>';
		}

		if ( ! wp_script_is( $handle, 'registered' ) ) {
			wp_register_script( $handle, false, array(), null, true ); // Dosyasız tanıtıcı: sürüm gereksiz.
			wp_add_inline_script( $handle, $js );
		}
		wp_enqueue_script( $handle );

		return '';
	}
}
