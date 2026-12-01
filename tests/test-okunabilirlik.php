<?php
/**
 * OKH-1 okunabilirlik ve hiyerarşi kuralının CSS'te tanımlı ve tutarlı olduğunu doğrular.
 *
 * Yükleyen: tests/test-suite.php — doğrudan çalıştırmayın.
 *
 * @package QR_Menu_Suite
 */

echo "\nOKH-1 okunabilirlik ve hiyerarşi kuralı\n";

qrms_test(
	'yazı ölçeği jetonları 12–26 px aralığında ve kart başlığı mobilde gövdeden en az 2 px büyük',
	function () {
		$css = file_get_contents( QRMS_PLUGIN_DIR . 'assets/css/admin-type.css' );

		preg_match_all( '/--qa-fs-([a-z]+):\s*(\d+(?:\.\d+)?)px/', $css, $m, PREG_SET_ORDER );
		qrms_assert_true( count( $m ) >= 11, 'en az 11 rol jetonu tanımlı' );

		$ilk = array();
		foreach ( $m as $satir ) {
			$px = (float) $satir[2];
			qrms_assert_true( $px >= 12 && $px <= 26, '--qa-fs-' . $satir[1] . ' 12–26 px aralığında (' . $px . ')' );
			if ( ! isset( $ilk[ $satir[1] ] ) ) {
				$ilk[ $satir[1] ] = $px;
			}
		}
		qrms_assert_true( $ilk['kart'] - $ilk['govde'] >= 2, 'masaüstünde kart başlığı gövdeden ≥ 2 px büyük' );

		// Mobil bloğu: ikinci kart değeri.
		qrms_assert_true( (bool) preg_match( '/--qa-fs-kart:\s*17px;\s*--qa-fs-buton:\s*15px;/', $css ), 'mobilde kart başlığı 17 px (gövde 15 + 2)' );
	}
);

qrms_test(
	'başlık boşlukları, okuma ölçüsü ve kutu içi boşluk jetonları tanımlı ve kullanılıyor',
	function () {
		$css = file_get_contents( QRMS_PLUGIN_DIR . 'assets/css/admin-type.css' );

		qrms_assert_contains( '--qa-gap-h2: 14px', $css, 'H2 → içerik 14 px' );
		qrms_assert_contains( '--qa-gap-h3: 10px', $css, 'H3 → içerik 10 px' );
		qrms_assert_contains( '--qa-gap-h4: 8px', $css, 'H4 → içerik 8 px' );
		qrms_assert_contains( 'margin-bottom: var(--qa-gap-h2)', $css, 'H2 boşluğu jetondan' );
		qrms_assert_contains( 'max-width: 75ch', $css, 'akan metin 75 karakter' );
		qrms_assert_contains( '--qa-kutu-x: 14px', $css, 'kutu içi yatay boşluk ≥ 12 px' );
		qrms_assert_contains( 'text-wrap: balance', $css, 'başlıklar dengeli kırılır' );
		qrms_assert_contains( 'OKH-1', $css, 'kural dosyada adlandırılmış' );
	}
);

qrms_test(
	'kural belgesi ve denetim betiği depoda; kurallar R1–R7 belgede',
	function () {
		$belge = file_get_contents( QRMS_PLUGIN_DIR . 'docs/okunabilirlik-ve-hiyerarsi-kurali.md' );
		for ( $i = 1; $i <= 7; $i++ ) {
			qrms_assert_contains( '| R' . $i . ' |', $belge, 'R' . $i . ' tanımlı' );
		}
		qrms_assert_true( file_exists( QRMS_PLUGIN_DIR . 'scripts/okunabilirlik-denetimi.js' ), 'denetim betiği var' );
	}
);

qrms_test(
	'admin-type.css 12 px altında yazı boyutu bildirmez',
	function () {
		$css = file_get_contents( QRMS_PLUGIN_DIR . 'assets/css/admin-type.css' );
		qrms_assert_false( (bool) preg_match( '/font-size:\s*(?:1[01](?:\.\d+)?|[0-9](?:\.\d+)?)px/', $css ), '12 px altı font-size yok' );
	}
);
