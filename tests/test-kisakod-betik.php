<?php
/**
 * Kısa kod betikleri içerik süzgecine girmez (&& → &#038;&#038; hatası).
 *
 * @package QRMenuSuite
 */

require_once QRMS_PLUGIN_DIR . 'includes/betik.php';

qrms_test(
	'kısa kod betiği: footer öncesi sıraya alınır, sonrasında ve AJAX’ta etiket döner',
	function () {
		$onceki = $GLOBALS['qrms_test'];
		unset( $GLOBALS['qrms_test']['did_action'], $GLOBALS['qrms_test']['is_admin'], $GLOBALS['qrms_test']['doing_ajax'] );

		qrms_assert_same( '', qrms_betik_bas( 'if(a&&b){}', 'qrms-deneme' ), 'içeriğe betik yazılmaz' );
		qrms_assert_same( array( 'if(a&&b){}' ), $GLOBALS['qrms_test']['inline_scripts']['qrms-deneme'], 'footer kuyruğunda, değişmeden' );
		qrms_betik_bas( 'if(a&&b){}', 'qrms-deneme' );
		qrms_assert_same( 1, count( $GLOBALS['qrms_test']['inline_scripts']['qrms-deneme'] ), 'aynı betik bir kez' );

		$GLOBALS['qrms_test']['did_action']['wp_print_footer_scripts'] = 1;
		qrms_assert_contains( 'if(a&&b){}</script>', qrms_betik_bas( 'if(a&&b){}', 'qrms-gec' ), 'footer sonrası satır içi' );
		unset( $GLOBALS['qrms_test']['did_action'] );

		$GLOBALS['qrms_test']['doing_ajax'] = true;
		qrms_assert_contains( '<script', qrms_betik_bas( 'x()', 'qrms-ajax' ), 'AJAX yanıtında etiket' );

		$GLOBALS['qrms_test'] = $onceki;
	}
);

qrms_test(
	'kısa kod betiği: kısa kod çıktısı üreten dosyalarda ham <script> etiketi yok',
	function () {
		foreach ( array(
			'modules/qr-calisma-saatleri/includes/shortcode.php',
			'modules/yorum-feedback/includes/forms/render.php',
			'modules/yorum-feedback/includes/review-media.php',
		) as $dosya ) {
			qrms_assert_false( (bool) preg_match( '#^\s*<script\b#m', file_get_contents( QRMS_PLUGIN_DIR . $dosya ) ), $dosya );
		}
	}
);
