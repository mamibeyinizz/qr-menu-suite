<?php
/**
 * Taşıma: başka sitenin Paket Sipariş numarası alınmaz.
 */

require_once dirname( __DIR__ ) . '/includes/class-tasima.php';

qrms_test(
	'taşıma: başka siteden gelen Paket Sipariş kapalı ve kaynağın numarası olmadan aktarılır',
	function () {
		$temizle = new ReflectionMethod( 'QRMS_Tasima', 'paket_siparis_temizle' );
		$temizle->setAccessible( true );
		unset( $GLOBALS['qrms_test']['options']['qrms_paket_siparis'] );
		$paket = array( 'enabled' => true, 'wa_numara' => '905321111111' );

		$baska = $temizle->invoke( null, $paket, false );
		qrms_assert_same( array( '', false ), array( $baska['wa_numara'], $baska['enabled'] ), 'başka site' );
		$ayni = $temizle->invoke( null, $paket, true );
		qrms_assert_same( array( '905321111111', true ), array( $ayni['wa_numara'], $ayni['enabled'] ), 'aynı site' );
		qrms_assert_same( null, $temizle->invoke( null, 'metin', false ), 'bozuk değer yazılmaz' );
	}
);

qrms_test(
	'taşıma: yazılan numara ekranıyla listelenir; boş alan ve numara olmayan bağlantı listelenmez',
	function () {
		$liste = new ReflectionMethod( 'QRMS_Tasima', 'numara_uyarilari' );
		$liste->setAccessible( true );

		$r = $liste->invoke( null, 'splash_screen_options', array( 'button_links' => array( 'btn1' => 'https://ornek.test', 'btn2' => 'tel:+905551112233' ), 'social_media' => array( 'whatsapp' => '' ) ) );
		qrms_assert_same( 1, count( $r ), 'yalnız tel bağlantısı' );
		qrms_assert_contains( 'Butonlar & Bağlantılar', $r[0], 'ekran' );
		qrms_assert_same( array(), $liste->invoke( null, 'hfb_header_options', 'metin' ), 'bozuk değer' );
		qrms_assert_same( array(), $liste->invoke( null, 'blogname', array( 'phone' => '1' ) ), 'ilgisiz ayar' );
	}
);
