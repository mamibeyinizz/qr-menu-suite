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
		qrms_assert_same( '2x{ad}=20 ₺|20 ₺|Nakit|Ali|', qrms_paket_siparis_mesaj( $ayar, $sepet ), 'mesaj' );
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
	'yüzen WhatsApp düğmesi: masada gizli, paket açıkken gizli, paket kapalıyken görünür',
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
		qrms_assert_false( $bas(), 'masa oturumu → gizli (Garson/Hesap/chatbot var)' );

		$_COOKIE = array();
		qrms_assert_false( $bas(), 'aktif + masa oturumu yok → gizli' );

		update_option( QRMS_PS_OPTION, array( 'enabled' => false, 'wa_numara' => '905321234567' ) );
		qrms_assert_true( $bas(), 'kapalı → görünür' );
	}
);

/* ---------------------------------------------------------------------------
 * Aşama 2: ön yüz + REST
 * ------------------------------------------------------------------------ */

if ( ! class_exists( 'WP_REST_Response' ) ) {
	// phpcs:ignore Generic.Files.OneObjectStructurePerFile.MultipleFound
	class WP_REST_Response {
		public $data;
		public $status;
		public $headers = array();
		public function __construct( $data = null, $status = 200 ) {
			$this->data   = $data;
			$this->status = $status;
		}
		public function header( $k, $v ) {
			$this->headers[ $k ] = $v;
		}
		public function get_status() {
			return $this->status;
		}
		public function get_data() {
			return $this->data;
		}
	}
}
if ( ! class_exists( 'WP_REST_Request' ) ) {
	// phpcs:ignore Generic.Files.OneObjectStructurePerFile.MultipleFound
	class WP_REST_Request {
		private $json;
		public function __construct( $json = array() ) {
			$this->json = $json;
		}
		public function get_json_params() {
			return $this->json;
		}
		public function get_body_params() {
			return array();
		}
		public function get_param( $k ) {
			return $this->json[ $k ] ?? null;
		}
		public function get_header( $k ) {
			return null;
		}
	}
}
if ( ! function_exists( 'wp_using_ext_object_cache' ) ) {
	function wp_using_ext_object_cache() {
		return false;
	}
}
if ( ! function_exists( 'determine_locale' ) ) {
	function determine_locale() {
		return 'tr_TR';
	}
}
if ( ! function_exists( 'get_privacy_policy_url' ) ) {
	function get_privacy_policy_url() {
		return 'https://example.test/gizlilik/';
	}
}

require_once QRMS_PLUGIN_DIR . 'modules/restoran-menu/includes/class-kampanya-db.php';
require_once QRMS_PLUGIN_DIR . 'modules/restoran-menu/includes/class-kampanya.php';
require_once QRMS_PLUGIN_DIR . 'modules/restoran-menu/includes/class-tukendi.php';
require_once QRMS_PLUGIN_DIR . 'modules/restoran-menu/includes/class-porsiyon.php';
require_once QRMS_PLUGIN_DIR . 'modules/restoran-menu/includes/class-ekstra.php';
require_once QRMS_PLUGIN_DIR . 'modules/restoran-menu/includes/class-servis-saati.php';
require_once QRMS_PLUGIN_DIR . 'modules/qr-calisma-saatleri/includes/hours.php';
require_once QRMS_PLUGIN_DIR . 'modules/qr-paket-siparis/includes/rest.php';
require_once QRMS_PLUGIN_DIR . 'modules/qr-paket-siparis/includes/onyuz.php';

/**
 * Paket testi ortamı: modül aktif, yüklü, numara geçerli, iki yayında ürün.
 *
 * @param array $ayar Ek ayarlar.
 * @return void
 */
function qrms_ps_test_ortam( $ayar = array() ) {
	$GLOBALS['qrms_test']['is_admin'] = false;
	update_option( 'qrms_active_modules', array( 'qr-paket-siparis' ) );
	qrms_module_qr_paket_siparis_init();
	update_option(
		QRMS_PS_OPTION,
		array_merge(
			qrms_paket_siparis_varsayilan(),
			array(
				'enabled'   => true,
				'wa_numara' => '905321234567',
			),
			$ayar
		)
	);
	RMA_Kampanya::bellegi_bosalt();
	foreach ( array( 9101 => array( 'Lahmacun', '120' ), 9102 => array( 'Ayran', '30' ), 9103 => array( 'Taslak Ürün', '50' ) ) as $id => $u ) {
		$GLOBALS['qrms_test']['post_types'][ $id ] = 'rma_menu_item';
		$GLOBALS['qrms_test']['posts_by_id'][ $id ] = (object) array(
			'ID'         => $id,
			'post_title' => $u[0],
			'post_type'  => 'rma_menu_item',
		);
		$GLOBALS['qrms_test']['post_meta'][ $id ] = array( 'rma_price' => $u[1] );
	}
	$GLOBALS['qrms_test']['post_status'][9103] = 'draft';
	$_SERVER['REMOTE_ADDR'] = '203.0.113.' . wp_rand( 1, 250 );
}

/**
 * Geçerli bir istek gövdesi.
 *
 * @param array $ek Üzerine yazılacak alanlar.
 * @return array
 */
function qrms_ps_test_govde( $ek = array() ) {
	return array_merge(
		array(
			'nonce'    => wp_create_nonce( QRMS_PS_NONCE ),
			'sid'      => 'sid' . wp_rand( 100000, 999999 ) . 'x',
			'kalemler' => array(
				array( 'id' => 9101, 'adet' => 2, 'not' => 'Acısız' ),
				array( 'id' => 9102, 'adet' => 1, 'not' => '' ),
			),
			'ad'       => 'Zeynep Testoğlu',
			'telefon'  => '0555 444 33 22',
			'adres'    => 'Gizli Sokak No 42',
			'odeme'    => 'nakit',
			'not'      => 'Kapıyı çalın',
			'kvkk'     => 1,
			'web'      => '',
		),
		$ek
	);
}

/**
 * REST ucunu çağırır.
 *
 * @param array $govde Gövde.
 * @return WP_REST_Response
 */
function qrms_ps_test_cagir( $govde ) {
	return qrms_ps_rest_siparis( new WP_REST_Request( $govde ) );
}

echo "\nPaket Sipariş — ön yüz ve REST\n";

qrms_test(
	'modül kapalıyken ve masa oturumunda menüye hiçbir çıktı/CSS/JS eklenmez',
	function () {
		qrms_ps_test_ortam( array( 'enabled' => false ) );
		qrms_assert_same( '<menu/>', qrms_ps_menu_cikti( '<menu/>' ), 'kapalı → aynen' );
		qrms_assert_same( array(), $GLOBALS['qrms_test']['scripts'], 'kapalı → JS yok' );

		qrms_ps_test_ortam();
		update_option( 'qrms_active_modules', array() );
		qrms_assert_same( '<menu/>', qrms_ps_menu_cikti( '<menu/>' ), 'lisans dışı → aynen' );

		qrms_ps_test_ortam();
		$GLOBALS['qrms_test']['options'][ QMO_Oturum::OPT_KEY ] = 'test-hmac-paket-siparis-anahtari-yeterince-uzun';
		$_COOKIE[ QMO_Oturum::COOKIE ] = QMO_Oturum::token_uret( 'masa-7' );
		$once = $_COOKIE;
		qrms_assert_same( '<menu/>', qrms_ps_menu_cikti( '<menu/>' ), 'masa oturumu → aynen' );
		qrms_assert_same( array(), $GLOBALS['qrms_test']['scripts'], 'masa oturumu → JS yok' );
		qrms_assert_same( $once, $_COOKIE, 'çerez değişmedi' );

		$yanit = qrms_ps_test_cagir( qrms_ps_test_govde() );
		qrms_assert_same( 403, $yanit->get_status(), 'masa oturumunda uç 403' );

		$_COOKIE = array();
		update_option( QRMS_PS_OPTION, array( 'enabled' => false, 'wa_numara' => '905321234567' ) );
		qrms_assert_same( 403, qrms_ps_test_cagir( qrms_ps_test_govde() )->get_status(), 'kapalıyken uç 403' );
	}
);

qrms_test(
	'kapalı saat: "gizle" hiç basmaz; uç 409 + kapali_mesaj',
	function () {
		$kapali = array();
		foreach ( qrms_cs_day_keys() as $gun ) {
			$kapali[ $gun ] = array( 'closed' => true, 'open' => '09:00', 'close' => '17:00' );
		}
		qrms_ps_test_ortam( array( 'saate_bagla' => true, 'kapali_davranis' => 'gizle', 'kapali_mesaj' => 'Şimdi kapalıyız.' ) );
		update_option( QRMS_CS_OPTION, $kapali );

		qrms_assert_false( qrms_ps_onyuz_basilsin_mi( qrms_paket_siparis_ayarlar() ), 'gizle → basılmaz' );
		$y = qrms_ps_test_cagir( qrms_ps_test_govde() );
		qrms_assert_same( 409, $y->get_status(), 'kapalı → 409' );
		qrms_assert_same( 'Şimdi kapalıyız.', $y->get_data()['mesaj'], 'kapali_mesaj döner' );

		update_option( QRMS_PS_OPTION, array_merge( qrms_paket_siparis_ayarlar(), array( 'kapali_davranis' => 'mesaj' ) ) );
		qrms_assert_true( qrms_ps_onyuz_basilsin_mi( qrms_paket_siparis_ayarlar() ), 'mesaj → basılır (düğme pasif)' );

		update_option( QRMS_PS_OPTION, array_merge( qrms_paket_siparis_ayarlar(), array( 'saate_bagla' => false ) ) );
		qrms_assert_same( 200, qrms_ps_test_cagir( qrms_ps_test_govde() )->get_status(), 'saate bağlı değilse kapalı saat yok sayılır' );
		update_option( QRMS_CS_OPTION, array() );
	}
);

qrms_test(
	'fiyat sunucuda hesaplanır; istemci fiyatı yok sayılır; wa.me bağlantısı döner',
	function () {
		qrms_ps_test_ortam();
		$govde = qrms_ps_test_govde();
		$govde['kalemler'][0]['fiyat'] = 0.01;
		$govde['toplam']               = 1;

		$y = qrms_ps_test_cagir( $govde );
		qrms_assert_same( 200, $y->get_status(), '200' );
		$url = $y->get_data()['url'];
		qrms_assert_same( 0, strpos( $url, 'https://wa.me/905321234567?text=' ), 'kayıtlı numaraya wa.me' );
		$mesaj = rawurldecode( substr( $url, strpos( $url, '?text=' ) + 6 ) );
		qrms_assert_contains( '2 x Lahmacun (Acısız) — 240 ₺', $mesaj, 'sunucu birim fiyatı × adet, ürün notu' );
		qrms_assert_contains( 'Toplam: 270 ₺', $mesaj, 'sunucu toplamı' );
		qrms_assert_contains( 'Ödeme: Nakit', $mesaj, 'ödeme etiketi sunucudan' );
		qrms_assert_contains( 'Adres: Gizli Sokak No 42', $mesaj, 'adres mesajda' );
		qrms_assert_same( 'no-store, private', $y->headers['Cache-Control'], 'önbelleğe alınmaz' );
	}
);

qrms_test(
	'geçersiz ürün, adet, ödeme, form ve honeypot reddedilir',
	function () {
		qrms_ps_test_ortam();
		$kalem = static function ( $id, $adet ) {
			return qrms_ps_test_govde( array( 'kalemler' => array( array( 'id' => $id, 'adet' => $adet ) ) ) );
		};
		qrms_assert_same( 'urun', qrms_ps_test_cagir( $kalem( 9103, 1 ) )->get_data()['kod'], 'taslak ürün' );
		qrms_assert_same( 'urun', qrms_ps_test_cagir( $kalem( 999999, 1 ) )->get_data()['kod'], 'olmayan ürün' );
		$GLOBALS['qrms_test']['post_types'][9200] = 'post';
		qrms_assert_same( 'urun', qrms_ps_test_cagir( $kalem( 9200, 1 ) )->get_data()['kod'], 'menü ürünü değil' );
		$GLOBALS['qrms_test']['post_meta'][9101][ RMA_Tukendi::META ] = '1';
		qrms_assert_same( 'urun', qrms_ps_test_cagir( $kalem( 9101, 1 ) )->get_data()['kod'], 'tükenen ürün' );
		unset( $GLOBALS['qrms_test']['post_meta'][9101][ RMA_Tukendi::META ] );

		qrms_assert_same( 'adet', qrms_ps_test_cagir( $kalem( 9101, 21 ) )->get_data()['kod'], 'adet 21' );
		qrms_assert_same( 'adet', qrms_ps_test_cagir( $kalem( 9101, 0 ) )->get_data()['kod'], 'adet 0' );
		qrms_assert_same( 200, qrms_ps_test_cagir( $kalem( 9101, 20 ) )->get_status(), 'adet 20 geçer' );

		$cok = array_fill( 0, QRMS_PS_SATIR_TAVAN + 1, array( 'id' => 9102, 'adet' => 1 ) );
		qrms_assert_same( 'cok_satir', qrms_ps_test_cagir( qrms_ps_test_govde( array( 'kalemler' => $cok ) ) )->get_data()['kod'], 'satır tavanı' );
		qrms_assert_same( 'bos', qrms_ps_test_cagir( qrms_ps_test_govde( array( 'kalemler' => array() ) ) )->get_data()['kod'], 'boş sepet' );

		$f = qrms_ps_test_cagir( qrms_ps_test_govde( array( 'ad' => ' ', 'telefon' => '12', 'adres' => '', 'odeme' => 'bitcoin', 'kvkk' => 0 ) ) );
		qrms_assert_same( 400, $f->get_status(), 'form 400' );
		qrms_assert_same( array( 'ad', 'telefon', 'adres', 'odeme', 'kvkk' ), array_keys( $f->get_data()['alanlar'] ), 'alan hataları' );

		qrms_assert_same( 'gecersiz', qrms_ps_test_cagir( qrms_ps_test_govde( array( 'web' => 'http://spam' ) ) )->get_data()['kod'], 'honeypot' );
		qrms_assert_same( 'nonce', qrms_ps_test_cagir( qrms_ps_test_govde( array( 'nonce' => 'x' ) ) )->get_data()['kod'], 'nonce' );
	}
);

qrms_test(
	'min_tutar altında 422 + eksik tutar',
	function () {
		qrms_ps_test_ortam( array( 'min_tutar' => 300 ) );
		$y = qrms_ps_test_cagir( qrms_ps_test_govde() );
		qrms_assert_same( 422, $y->get_status(), '270 < 300' );
		qrms_assert_same( 30.0, $y->get_data()['eksik'], 'eksik 30' );

		update_option( QRMS_PS_OPTION, array_merge( qrms_paket_siparis_ayarlar(), array( 'min_tutar' => 270 ) ) );
		qrms_assert_same( 200, qrms_ps_test_cagir( qrms_ps_test_govde() )->get_status(), 'eşit tutar geçer' );
	}
);

qrms_test(
	'rate limit: ziyaretçi başına dakikada 10, sonra 429',
	function () {
		qrms_ps_test_ortam();
		$govde = qrms_ps_test_govde( array( 'sid' => 'sabitsid1234' ) );
		for ( $i = 0; $i < 10; $i++ ) {
			qrms_assert_same( 200, qrms_ps_test_cagir( $govde )->get_status(), 'istek ' . ( $i + 1 ) );
		}
		qrms_assert_same( 429, qrms_ps_test_cagir( $govde )->get_status(), '11. istek 429' );
		qrms_assert_same( 200, qrms_ps_test_cagir( qrms_ps_test_govde( array( 'sid' => 'baskasid5678' ) ) )->get_status(), 'aynı IP başka ziyaretçi geçer' );

		$_SERVER['REMOTE_ADDR'] = '198.51.100.9';
		$red = false;
		for ( $i = 0; $i < 65; $i++ ) {
			$red = 429 === qrms_ps_test_cagir( qrms_ps_test_govde( array( 'sid' => 'bot' . $i . 'abcdefgh' ) ) )->get_status() || $red;
		}
		qrms_assert_true( $red, 'sid değiştiren bot IP toplam tavanına takılır' );
	}
);

qrms_test(
	'mesaj 1500 karakteri aşınca kısaltılır ve not düşülür',
	function () {
		qrms_ps_test_ortam();
		$uzun_not = str_repeat( 'n', 100 );
		$kalemler = array();
		for ( $i = 0; $i < 30; $i++ ) {
			$kalemler[] = array( 'id' => 0 === $i % 2 ? 9101 : 9102, 'adet' => 1, 'not' => $uzun_not . $i );
		}
		$y = qrms_ps_test_cagir( qrms_ps_test_govde( array( 'kalemler' => $kalemler ) ) );
		qrms_assert_same( 200, $y->get_status(), '200' );
		$url   = $y->get_data()['url'];
		$mesaj = rawurldecode( substr( $url, strpos( $url, '?text=' ) + 6 ) );
		qrms_assert_true( qrms_ps_uzunluk( $mesaj ) <= 1500, '≤ 1500 karakter (' . qrms_ps_uzunluk( $mesaj ) . ')' );
		qrms_assert_contains( 'Mesaj kısaltıldı', $mesaj, 'kısaltma notu' );
		qrms_assert_contains( 'Toplam: 2,250 ₺', $mesaj, 'toplam tüm sepetten' );

		// Satır azaltma dalı: uzun ürün adları + dar sınır şablonu.
		$ayar                  = qrms_paket_siparis_ayarlar();
		$ayar['mesaj_sablonu'] = str_repeat( 'x', 1300 ) . "\n{urunler}\n{toplam}";
		$sepet                 = array( 'urunler' => array(), 'odeme' => '', 'ad' => '', 'telefon' => '', 'adres' => '', 'not' => '' );
		for ( $i = 0; $i < 20; $i++ ) {
			$sepet['urunler'][] = array( 'adet' => 1, 'urun' => 'Ürün ' . $i, 'fiyat' => 10, 'not' => '' );
		}
		$m = qrms_ps_mesaj_sigdir( $ayar, $sepet );
		qrms_assert_true( qrms_ps_uzunluk( $m ) <= 1500, 'satır azaltma ≤ 1500' );
		qrms_assert_contains( 'ürün daha', $m, '"… ve N ürün daha" satırı' );
		qrms_assert_contains( '200 ₺', $m, 'toplam kısaltılmış listeden değil' );
		qrms_assert_false( false !== strpos( $m, '0 x' ), 'bozuk "0 x" satırı yok' );
	}
);

qrms_test(
	'kişisel veri hiçbir option/transient\'a yazılmaz, loglanmaz',
	function () {
		qrms_ps_test_ortam();
		$opt_once = $GLOBALS['qrms_test']['options'];
		qrms_assert_same( 200, qrms_ps_test_cagir( qrms_ps_test_govde() )->get_status(), '200' );

		$depo = wp_json_encode( array( $GLOBALS['qrms_test']['options'], $GLOBALS['qrms_test']['transients'] ) );
		foreach ( array( 'Zeynep', 'Testoğlu', '0555 444', '5554443322', 'Gizli Sokak', 'Kapıyı çalın' ) as $iz ) {
			qrms_assert_false( false !== strpos( $depo, $iz ) || false !== strpos( $depo, wp_json_encode( $iz ) ), $iz . ' saklanmadı' );
		}
		qrms_assert_same( array_keys( $opt_once ), array_keys( $GLOBALS['qrms_test']['options'] ), 'yeni option yok' );
		foreach ( array_keys( $GLOBALS['qrms_test']['transients'] ) as $k ) {
			qrms_assert_true( 0 === strpos( $k, 'qrms_ps_rl_' ), 'yalnızca rate limit sayacı: ' . $k );
		}

		$kod = file_get_contents( QRMS_PLUGIN_DIR . 'modules/qr-paket-siparis/includes/rest.php' );
		qrms_assert_false( (bool) preg_match( '/error_log|update_option|add_option|wp_insert_post|\$wpdb|setcookie|qmo_cookie_yaz/', $kod ), 'kalıcı yazım çağrısı yok' );
		$js = preg_replace( '#/\*.*?\*/|//[^\n]*#s', '', file_get_contents( QRMS_PLUGIN_DIR . 'modules/qr-paket-siparis/assets/js/onyuz.js' ) );
		qrms_assert_false( (bool) preg_match( '/qrservis\/v1\/order|admin-ajax|qmo_sepet/', $js ), 'masa sepeti uçları çağrılmaz' );
	}
);

qrms_test(
	'uygun ziyaretçide kök + defer JS bir kez eklenir; restoran-menu tek kanca',
	function () {
		qrms_ps_test_ortam();
		$c = qrms_ps_menu_cikti( '<menu/>' );
		qrms_assert_contains( '<menu/><div id="qrms-ps-root"', $c, 'kök eklendi' );
		qrms_assert_same( 'qrms-ps-onyuz', $GLOBALS['qrms_test']['scripts'][0]['handle'], 'JS kuyrukta' );
		qrms_assert_true( isset( $GLOBALS['qrms_test']['localized']['qrms-ps-onyuz'] ) || ! empty( $GLOBALS['qrms_test']['localized'] ), 'yapılandırma' );
		qrms_assert_same( '<menu2/>', qrms_ps_menu_cikti( '<menu2/>' ), 'ikinci menüde tekrar basılmaz' );

		qrms_assert_contains( "'strategy'  => 'defer'", file_get_contents( QRMS_PLUGIN_DIR . 'modules/qr-paket-siparis/includes/onyuz.php' ), 'defer' );
		$tf = file_get_contents( QRMS_PLUGIN_DIR . 'modules/restoran-menu/includes/trait-frontend.php' );
		qrms_assert_same( 1, substr_count( $tf, "apply_filters( 'rma_menu_cikti'" ), 'tek kanca' );
		qrms_assert_false( (bool) preg_match( '/qrms_ps|paket_siparis/i', $tf ), 'restoran-menu modülü tanımıyor' );
	}
);

qrms_test(
	'porsiyon ve ekstra fiyatı katalogdan hesaplanır; uydurma seçenek reddedilir',
	function () {
		qrms_ps_test_ortam();
		$cagir = static function ( $kalem ) {
			return qrms_ps_test_cagir( qrms_ps_test_govde( array( 'kalemler' => array( array_merge( array( 'adet' => 1 ), $kalem ) ) ) ) );
		};
		$mesaj = static function ( $y ) {
			$url = $y->get_data()['url'];
			return rawurldecode( substr( $url, strpos( $url, '?text=' ) + 6 ) );
		};

		$GLOBALS['qrms_test']['post_meta'][9101][ RMA_Porsiyon::META ]     = array(
			array( 'ad' => 'Küçük', 'fark' => 0 ),
			array( 'ad' => 'Büyük', 'fark' => 40 ),
		);
		$GLOBALS['qrms_test']['post_meta'][9101][ RMA_Ekstra::META_MANUEL ] = array(
			array( 'ad' => 'Peynir', 'fiyat' => 15 ),
			array( 'ad' => 'Sos', 'fiyat' => 5 ),
		);

		$y = $cagir( array( 'id' => 9101, 'adet' => 2, 'porsiyon' => 'Büyük', 'ekstralar' => array( 'Peynir', 'Sos' ), 'fiyat' => 1 ) );
		qrms_assert_same( 200, $y->get_status(), 'seçenekli ürün geçer' );
		qrms_assert_contains( '2 x Lahmacun (Büyük) + Peynir, Sos — 360 ₺', $mesaj( $y ), '(120+40+15+5) × 2' );
		qrms_assert_contains( '1 x Lahmacun (Küçük) — 120 ₺', $mesaj( $cagir( array( 'id' => 9101 ) ) ), 'seçim yoksa standart porsiyon' );
		qrms_assert_same( 'urun', $cagir( array( 'id' => 9101, 'porsiyon' => 'Dev' ) )->get_data()['kod'], 'uydurma porsiyon' );
		qrms_assert_same( 'urun', $cagir( array( 'id' => 9101, 'ekstralar' => array( 'Havyar' ) ) )->get_data()['kod'], 'uydurma ekstra' );
		qrms_assert_same( 'urun', $cagir( array( 'id' => 9102, 'porsiyon' => 'Büyük' ) )->get_data()['kod'], 'porsiyonsuz üründe porsiyon' );
		unset( $GLOBALS['qrms_test']['post_meta'][9101][ RMA_Porsiyon::META ], $GLOBALS['qrms_test']['post_meta'][9101][ RMA_Ekstra::META_MANUEL ] );

		qrms_assert_true( ! empty( qrms_ps_taze_anahtar( array() )['paket'] ), 'önbellekli sayfada nonce tazelenir' );
		qrms_assert_contains( 'qmoTazeVeri.paket', file_get_contents( QRMS_PLUGIN_DIR . 'modules/qr-paket-siparis/assets/js/onyuz.js' ), 'betik taze nonce okur' );
	}
);
