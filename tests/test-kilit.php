<?php
/**
 * İç içe dosya kilidi (1.5.3): dış kilit sayaç kilidiyle aynı dosyayı paylaşmaz.
 *
 * Kilitlenme testi asmasın diye her senaryo ayrı süreçte, süre sınırıyla koşar.
 *
 * Yükleyen: tests/test-suite.php.
 *
 * @package QR_Menu_Suite
 */

echo "\nDosya kilitleri — iç içe kilit süreci asmaz\n";

/**
 * Senaryoyu boş bir geçici dizinde koşar; süre dolarsa süreci öldürür.
 *
 * @param string $senaryo kilit-cocuk.php senaryosu.
 * @param bool   $sayaclar_tutulu Bütün sayaç kilit dosyaları üst süreçte kilitli mi.
 * @return string Çocuğun çıktısı ya da 'ZAMAN ASIMI'.
 */
function qrms_kilit_kos( $senaryo, $sayaclar_tutulu = false ) {
	$dizin = sys_get_temp_dir() . '/qrms-kilit-' . bin2hex( random_bytes( 6 ) );
	mkdir( $dizin );

	$tutulan = array();
	for ( $i = 0; $sayaclar_tutulu && $i < 32; $i++ ) {
		$fp = fopen( $dizin . '/qmo-rl-' . $i . '.lock', 'c' );
		flock( $fp, LOCK_EX );
		$tutulan[] = $fp;
	}

	$cikti = $dizin . '/cikti';
	$surec = proc_open(
		array( PHP_BINARY, '-d', 'sys_temp_dir=' . $dizin, __DIR__ . '/kilit-cocuk.php', $senaryo ),
		array( 1 => array( 'file', $cikti, 'w' ), 2 => array( 'file', $cikti, 'a' ) ),
		$borular
	);

	$son   = microtime( true ) + 5;
	$sonuc = null;
	while ( proc_get_status( $surec )['running'] ) {
		if ( microtime( true ) > $son ) {
			proc_terminate( $surec, 9 );
			$sonuc = 'ZAMAN ASIMI';
			break;
		}
		usleep( 20000 );
	}
	proc_close( $surec );

	$sonuc = null === $sonuc ? (string) file_get_contents( $cikti ) : $sonuc;

	foreach ( $tutulan as $fp ) {
		fclose( $fp );
	}
	array_map( 'unlink', glob( $dizin . '/*' ) );
	rmdir( $dizin );

	return $sonuc;
}

qrms_test(
	'sipariş: idempotency ve sayaç kilidi aynı şeride düşse de süre içinde döner',
	function () {
		qrms_assert_same( 'kilit-gecildi', qrms_kilit_kos( 'siparis' ) );
	}
);

qrms_test(
	'sipariş iptali: dış kilit içinde aynı şeritten sayaç alınabilir',
	function () {
		qrms_assert_same( 'kilit-gecildi', qrms_kilit_kos( 'iptal' ) );
	}
);

qrms_test(
	'dış kilitler sayaç kilit dosyalarını hiç kullanmaz',
	function () {
		qrms_assert_same( 'kilit-gecildi', qrms_kilit_kos( 'ayri', true ) );
	}
);
