<?php
/**
 * Paket Sipariş modülü: option temizleme, numara doğrulama, aktif/uygun kuralları.
 *
 * Yükleyen: tests/test-suite.php — doğrudan çalıştırmayın.
 *
 * @package QR_Menu_Suite
 */

require_once QRMS_PLUGIN_DIR . 'modules/qr-paket-siparis/module.php';
require_once QRMS_PLUGIN_DIR . 'modules/qr-paket-siparis/includes/admin-sayfa.php';
require_once QRMS_PLUGIN_DIR . 'modules/_qmo-ortak/class-qmo-oturum.php';
require_once QRMS_PLUGIN_DIR . 'modules/_qmo-ortak/helpers.php';

echo "\nPaket Sipariş\n";

qrms_test(
	'modül kaydı: slug, ad, açıklama, init fonksiyonu; lisans dışı yükleme yok',
	function () {
		qrms_assert_true( QRMS_Helpers::is_valid_module( 'qr-paket-siparis' ), 'izinli listede' );
		qrms_assert_same( 'Paket Sipariş', QRMS_Helpers::get_module_name( 'qr-paket-siparis' ), 'ad' );
		qrms_assert_true( '' !== QRMS_Helpers::get_module_description( 'qr-paket-siparis' ), 'açıklama' );
		qrms_assert_same( 'qrms_module_qr_paket_siparis_init', QRMS_Module_Loader::get_init_function( 'qr-paket-siparis' ), 'init adı' );
		qrms_assert_true( function_exists( 'qrms_module_qr_paket_siparis_init' ), 'init tanımlı' );

		update_option( 'qrms_active_modules', array( 'qr-chatbot' ) );
		qrms_assert_false( QRMS_Module_Loader::is_module_active( 'qr-paket-siparis' ), 'lisans listesinde yoksa aktif değil' );

		$kod = file_get_contents( QRMS_PLUGIN_DIR . 'modules/qr-paket-siparis/includes/ayarlar.php' )
			. file_get_contents( QRMS_PLUGIN_DIR . 'modules/qr-paket-siparis/module.php' );
		qrms_assert_false( (bool) preg_match( '/apply_filters|define\(\s*\'QRMS_PS_(?!OPTION|MESAJ_UYARI)/', $kod ), 'lisansı atlayan filtre/sabit yok' );
		qrms_assert_false( (bool) preg_match( '/wp_enqueue_scripts|wp_footer|wp_head|add_shortcode/', $kod ), 'ön yüze kanca yok' );
	}
);

qrms_test(
	'numara doğrulama chatbot ile aynı kuralı izler',
	function () {
		qrms_assert_same( '905321234567', qrms_ps_numara( '0532 123 45 67' ), '0 ile başlayan' );
		qrms_assert_same( '905321234567', qrms_ps_numara( '+90 532 123 45 67' ), '+90' );
		qrms_assert_same( '905321234567', qrms_ps_numara( '5321234567' ), '10 hane' );
		qrms_assert_same( '4915112345678', qrms_ps_numara( '0049 151 12345678' ), '00 önekli' );
		qrms_assert_same( '', qrms_ps_numara( '12345' ), 'kısa' );
		qrms_assert_same( '', qrms_ps_numara( 'abc' ), 'harf' );
		qrms_assert_same( '', qrms_ps_numara( '1234567890123456' ), '16 hane' );
	}
);

qrms_test(
	'sanitize: varsayılanlar, sınırlar, geçersiz numara korunur ve hata verir',
	function () {
		$vars = qrms_paket_siparis_varsayilan();
		qrms_assert_false( $vars['enabled'], 'varsayılan kapalı' );
		qrms_assert_same( 'Paket Sipariş', $vars['buton_metni'], 'varsayılan düğme metni' );

		$h = array();
		$t = qrms_paket_siparis_sanitize(
			array(
				'enabled'         => '1',
				'wa_numara'       => '0532 123 45 67',
				'min_tutar'       => '-5',
				'kapali_davranis' => 'patlat',
				'odeme'           => array( 'nakit' => '1', 'bitcoin' => '1' ),
				'odeme_ozel'      => array( 'Havale', '', '<b>IBAN</b>', 'Çek', 'Fazla' ),
				'mesaj_sablonu'   => '',
				'buton_metni'     => '<script>x</script>',
				'bilinmeyen'      => 'x',
			),
			array(),
			$h
		);
		qrms_assert_same( array(), $h, 'hata yok' );
		qrms_assert_true( $t['enabled'], 'geçerli numarayla açılır' );
		qrms_assert_same( '905321234567', $t['wa_numara'], 'numara normalize' );
		qrms_assert_same( 0.0, $t['min_tutar'], 'negatif tutar 0' );
		qrms_assert_same( 'gizle', $t['kapali_davranis'], 'beyaz liste' );
		qrms_assert_same( array( 'nakit' => true, 'kart' => false, 'yemek_karti' => false ), $t['odeme'], 'ödeme anahtarları sabit' );
		qrms_assert_same( array( 'Havale', 'IBAN', 'Çek' ), $t['odeme_ozel'], 'en çok 3 özel, etiketsiz' );
		qrms_assert_same( $vars['mesaj_sablonu'], $t['mesaj_sablonu'], 'boş şablon varsayılana döner' );
		qrms_assert_false( strpos( $t['buton_metni'], '<' ) !== false, 'etiket temizlenir' );
		qrms_assert_false( isset( $t['bilinmeyen'] ), 'bilinmeyen anahtar atılır' );
		qrms_assert_same( 12.5, qrms_paket_siparis_sanitize( array( 'min_tutar' => '12,5' ), array() )['min_tutar'], 'virgüllü tutar' );

		$h = array();
		$t = qrms_paket_siparis_sanitize( array( 'enabled' => '1', 'wa_numara' => '123' ), array( 'wa_numara' => '905321234567' ), $h );
		qrms_assert_same( array( 'numara_gecersiz' ), $h, 'geçersiz numara hatası' );
		qrms_assert_same( '905321234567', $t['wa_numara'], 'önceki numara korunur' );
		qrms_assert_true( $t['enabled'], 'önceki geçerli numarayla açık kalabilir' );

		$h = array();
		$t = qrms_paket_siparis_sanitize( array( 'enabled' => '1', 'wa_numara' => '' ), array(), $h );
		qrms_assert_false( $t['enabled'], 'numarasız açılmaz' );
		qrms_assert_same( array( 'acilamadi' ), $h, 'açılamadı hatası' );
	}
);

qrms_test(
	'mesaj üretimi değişkenleri doldurur; tekrar tarama yapmaz',
	function () {
		$ayar  = qrms_paket_siparis_varsayilan();
		$ayar['mesaj_sablonu'] = "{urunler}|{toplam}|{odeme}|{ad}|{not}";
		$ayar['urun_satiri']   = '{adet}x{urun}={tutar}';
		$sepet = array(
			'urunler' => array( array( 'adet' => 2, 'urun' => '{ad}', 'fiyat' => 10 ) ),
			'odeme'   => 'Nakit',
			'ad'      => 'Ali',
			'telefon' => '',
			'adres'   => '',
			'not'     => '',
		);
		qrms_assert_same( '2x{ad}=20.00 ₺|20.00 ₺|Nakit|Ali|', qrms_paket_siparis_mesaj( $ayar, $sepet ), 'mesaj' );
	}
);

qrms_test(
	'aktif_mi: yüklü + lisansta + açık + geçerli numara; WA düğmesi koşulu',
	function () {
		update_option( 'qrms_active_modules', array( 'qr-chatbot', 'qr-paket-siparis' ) );
		update_option( QRMS_PS_OPTION, array( 'enabled' => true, 'wa_numara' => '905321234567' ) );
		qrms_assert_false( qrms_paket_siparis_aktif_mi(), 'init çalışmadan aktif değil' );

		qrms_module_qr_paket_siparis_init();
		qrms_assert_true( qrms_paket_siparis_aktif_mi(), 'tüm koşullar sağlanınca aktif' );

		update_option( 'qrms_active_modules', array( 'qr-chatbot' ) );
		qrms_assert_false( qrms_paket_siparis_aktif_mi(), 'lisans listesinden çıkınca aktif değil' );

		update_option( 'qrms_active_modules', array( 'qr-paket-siparis' ) );
		update_option( QRMS_PS_OPTION, array( 'enabled' => false, 'wa_numara' => '905321234567' ) );
		qrms_assert_false( qrms_paket_siparis_aktif_mi(), 'kapalı' );

		update_option( QRMS_PS_OPTION, array( 'enabled' => true, 'wa_numara' => '12' ) );
		qrms_assert_false( qrms_paket_siparis_aktif_mi(), 'geçersiz numara' );

		$wa = file_get_contents( QRMS_PLUGIN_DIR . 'modules/qr-chatbot/includes/shortcode-whatsapp.php' );
		qrms_assert_contains( 'qrms_paket_siparis_ziyaretci_uygun_mu()', $wa, 'gizleme masa oturumuna bağlı' );
	}
);

qrms_test(
	'ziyaretci_uygun_mu: masa oturumu yoksa uygun, varsa değil; çerez yazılmaz',
	function () {
		$GLOBALS['qrms_test']['options'][ QMO_Oturum::OPT_KEY ] = 'test-hmac-paket-siparis-anahtari-yeterince-uzun';

		qrms_assert_true( qrms_paket_siparis_ziyaretci_uygun_mu(), 'çerez yok → uygun' );

		$_COOKIE[ QMO_Oturum::COOKIE ] = 'bozuk.token';
		qrms_assert_true( qrms_paket_siparis_ziyaretci_uygun_mu(), 'geçersiz çerez → uygun' );

		$_COOKIE[ QMO_Oturum::COOKIE ] = QMO_Oturum::token_uret( 'masa-3' );
		$once                          = $_COOKIE;
		qrms_assert_false( qrms_paket_siparis_ziyaretci_uygun_mu(), 'geçerli masa oturumu → uygun değil' );
		qrms_assert_same( $once, $_COOKIE, 'çerez değişmedi' );

		$kod = file_get_contents( QRMS_PLUGIN_DIR . 'modules/qr-paket-siparis/includes/ayarlar.php' );
		qrms_assert_false( (bool) preg_match( '/qmo_oturum_zorla\(\)|qmo_cookie_yaz|setcookie/', preg_replace( '#/\*.*?\*/#s', '', $kod ) ), 'oturum yazan çağrı yok' );
	}
);

qrms_test(
	'admin sayfası: yetki, nonce, tek H1, beş H2, anahtar deseni, sayaç',
	function () {
		$GLOBALS['qrms_test']['is_admin'] = true;
		update_option( QRMS_PS_OPTION, array() );

		ob_start();
		qrms_ps_admin_sayfasi();
		$html = ob_get_clean();

		qrms_assert_same( 1, substr_count( $html, '<h1' ), 'tek H1' );
		qrms_assert_same( 5, substr_count( $html, '<h2' ), 'beş H2' );
		qrms_assert_same( 0, preg_match( '/<h[3-6]/', $html ), 'H3+ yok' );
		foreach ( array( 'Genel', 'Sipariş koşulları', 'Müşteri formu', 'WhatsApp mesajı', 'Görünüm' ) as $b ) {
			qrms_assert_contains( '>' . $b . '</h2>', $html, $b );
		}
		qrms_assert_contains( 'role="switch"', $html, 'switch rolü' );
		qrms_assert_contains( 'aria-checked="false"', $html, 'kapalı' );
		qrms_assert_contains( ' disabled', $html, 'numarasız anahtar kilitli' );
		qrms_assert_contains( 'Aşama 2', $html, 'Aşama 2 uyarısı anahtarın yanında' );
		qrms_assert_contains( 'qrms_ps_nonce', $html, 'nonce alanı' );
		qrms_assert_contains( '/ 1500 karakter', $html, 'sayaç' );
		qrms_assert_false( strpos( $html, 'wa.me' ) !== false, 'numarasız test bağlantısı yok' );
		qrms_assert_false( (bool) preg_match( '/font-size/', $html . file_get_contents( QRMS_PLUGIN_DIR . 'modules/qr-paket-siparis/assets/css/admin.css' ) ), 'kendi font-size yok' );

		update_option( QRMS_PS_OPTION, array( 'wa_numara' => '905321234567' ) );
		ob_start();
		qrms_ps_admin_sayfasi();
		$html = ob_get_clean();
		qrms_assert_contains( 'https://wa.me/905321234567?text=', $html, 'test bağlantısı' );
		qrms_assert_contains( 'rel="noopener noreferrer"', $html, 'güvenli yeni sekme' );

		$kaynak = file_get_contents( QRMS_PLUGIN_DIR . 'modules/qr-paket-siparis/includes/admin-sayfa.php' );
		qrms_assert_contains( "check_admin_referer( 'qrms_ps_ayar', 'qrms_ps_nonce' )", $kaynak, 'nonce doğrulanır' );
		qrms_assert_true( substr_count( $kaynak, 'current_user_can( QRMS_Admin::CAPABILITY )' ) >= 2, 'yetki iki yerde' );
	}
);

qrms_test(
	'yüzen WhatsApp düğmesi: aktif+masa → görünür, aktif+masasız → gizli, kapalı → görünür',
	function () {
		$GLOBALS['qrms_test']['is_admin'] = false;
		require_once QRMS_PLUGIN_DIR . 'modules/qr-chatbot/includes/class-ayarlar.php';
		$GLOBALS['qrms_test']['options'][ QMO_Oturum::OPT_KEY ] = 'test-hmac-paket-siparis-anahtari-yeterince-uzun';
		update_option( 'qmo_wa_aktif', 'yes' );
		update_option( 'qmo_wa_numara', '0532 111 22 33' );
		update_option( 'qmo_wa_gorunurluk', 'herkes' );
		update_option( 'qrms_active_modules', array( 'qr-chatbot', 'qr-paket-siparis' ) );
		qrms_module_qr_paket_siparis_init();

		$bas = static function () {
			ob_start();
			qmo_wa_footer_bas();
			return false !== strpos( ob_get_clean(), 'qmo-wa-fab' );
		};

		update_option( QRMS_PS_OPTION, array( 'enabled' => true, 'wa_numara' => '905321234567' ) );
		$_COOKIE[ QMO_Oturum::COOKIE ] = QMO_Oturum::token_uret( 'masa-4' );
		qrms_assert_true( $bas(), 'aktif + masa oturumu → görünür' );

		$_COOKIE = array();
		qrms_assert_false( $bas(), 'aktif + masa oturumu yok → gizli' );

		update_option( QRMS_PS_OPTION, array( 'enabled' => false, 'wa_numara' => '905321234567' ) );
		qrms_assert_true( $bas(), 'kapalı → görünür' );
	}
);
