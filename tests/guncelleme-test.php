<?php
/**
 * Yalnız güncelleme istemcisi testleri (sahte HTTP).
 *
 *   php tests/guncelleme-test.php
 *
 * @package QR_Menu_Suite
 */

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/test-guncelleme.php';

if ( empty( $GLOBALS['qrms_failures'] ) ) {
	echo "\033[32mTüm testler geçti\033[0m (" . $GLOBALS['qrms_assertions'] . " doğrulama)\n";
	exit( 0 );
}
echo "\033[31m" . count( $GLOBALS['qrms_failures'] ) . " test başarısız\033[0m\n";
exit( 1 );
