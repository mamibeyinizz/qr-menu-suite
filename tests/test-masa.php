<?php
/**
 * Güvenlik ayar kaydı ve QR Masa testleri.
 *
 * Yükleyen: tests/test-suite.php — doğrudan çalıştırmayın.
 *
 * @package QR_Menu_Suite
 */

require_once QRMS_PLUGIN_DIR . 'modules/_qmo-ortak/class-qmo-oturum.php';
require_once QRMS_PLUGIN_DIR . 'modules/qr-masa-oturum-guvenligi/oturum-ayarlari.php';
require_once QRMS_PLUGIN_DIR . 'modules/qr-masa-oturum-guvenligi/masa-dogrulama.php';

echo "\nGüvenlik Ayarı — ayar kaydı\n";

qrms_test(
	'ekrandaki HER form, register_setting ile kaydedilmiş bir gruba gönderir',
	function () {
		// Bu testin varlık sebebi gerçek bir hatadır: sayfa kilidi formu
		// 'qmo_sayfa_grup' grubuna gönderiyordu ama o grup hiçbir yerde
		// register_setting() ile kaydedilmemişti. WordPress gönderimi
		// "seçenekler sayfası bulunamadı" diyerek reddediyor, ayar sessizce
		// hiç yazılmıyor ve sayfa kilidi hiçbir zaman devreye girmiyordu.
		qmo_oturum_ayarlarini_kaydet();

		ob_start();
		qmo_oturum_ayar_sayfasi();
		ob_end_clean();

		$kayitli = array_keys( $GLOBALS['qrms_test']['settings'] );
		$formlar = $GLOBALS['qrms_test']['settings_fields'];

		qrms_assert_true( count( $formlar ) >= 2, 'ekranda en az iki ayar formu var' );

		foreach ( $formlar as $grup ) {
			qrms_assert_true(
				in_array( $grup, $kayitli, true ),
				$grup . ' grubu register_setting ile kaydedilmiş'
			);
		}
	}
);

qrms_test(
	'sayfa kilidi option\'ı kendi grubuyla ve temizleyicisiyle kaydedilir',
	function () {
		qmo_oturum_ayarlarini_kaydet();

		$kayitli = $GLOBALS['qrms_test']['settings'];

		qrms_assert_true(
			isset( $kayitli['qmo_sayfa_grup']['qmo_korumali_sayfalar'] ),
			'sayfa kilidi option\'ı kayıtlı'
		);
		qrms_assert_same(
			'qmo_korumali_sayfalar_temizle',
			$kayitli['qmo_sayfa_grup']['qmo_korumali_sayfalar']['sanitize_callback'],
			'temizleyici bağlı'
		);

		// Oturum limitleri ayrı grupta kalır; iki form birbirini ezmemeli.
		qrms_assert_true(
			isset( $kayitli['qr_masa_grup'][ QMO_Oturum::OPT ] ),
			'oturum limitleri kendi grubunda'
		);
	}
);

qrms_test(
	'slug listesi temizlenir: boşluk, büyük harf, Türkçe karakter, tekrar',
	function () {
		qrms_assert_same(
			'menu,menu-tr',
			qmo_korumali_sayfalar_temizle( ' Menu , Menu-TR ' ),
			'boşluk kırpılır, küçük harfe iner'
		);
		qrms_assert_same(
			'bahce-kat',
			qmo_korumali_sayfalar_temizle( 'Bahçe Kat' ),
			'Türkçe harfler indirgenir'
		);
		qrms_assert_same(
			'menu',
			qmo_korumali_sayfalar_temizle( 'menu,menu,,menu' ),
			'tekrarlar ve boşlar atılır'
		);
		qrms_assert_same( '', qmo_korumali_sayfalar_temizle( '' ), 'boş girdi boş kalır' );
	}
);

qrms_test(
	'kaydedilen değer, kilidi okuyan taraf tarafından aynen çözülür',
	function () {
		// Asıl güvence: yazma tarafının ürettiği metin, okuma tarafının
		// (qmo_korumali_sluglar) beklediği biçimle birebir uyuşmalı.
		$kaydedilen = qmo_korumali_sayfalar_temizle( 'Menu, Bahçe Kat' );
		update_option( 'qmo_korumali_sayfalar', $kaydedilen );

		qrms_assert_same(
			array( 'menu', 'bahce-kat' ),
			array_values( qmo_korumali_sluglar() ),
			'okuma tarafı iki slug görür'
		);
	}
);

qrms_test(
	'ayar hiç kaydedilmemişken sayfa kilidi kapalıdır',
	function () {
		qrms_assert_same( array(), array_values( qmo_korumali_sluglar() ), 'boş liste' );
	}
);

/* ---------------------------------------------------------------------------
 * 9b. QR Masa — toplu oluşturma ve grup filtresi
 * ------------------------------------------------------------------------ */

// Sınıf dosya kapsamında yalnızca tanım ve bir add_shortcode kaydı yapar;
// sayfa dosyası da yalnızca fonksiyon tanımlar. Test edilenler $wpdb'ye
// dokunmayan saf dönüşümler ve DB'ye hiç gitmeyen doğrulama dalları.
require_once QRMS_PLUGIN_DIR . 'modules/qr-masa/class-qmo-masalar.php';
require_once QRMS_PLUGIN_DIR . 'modules/qr-masa/masalar-sayfasi.php';

echo "\nQR Masa toplu oluşturma\n";

qrms_test(
	'toplu slug önek ve numaradan üretilir',
	function () {
		qrms_assert_same( 'ic-masa-1', QMO_Masalar::toplu_slug( 'ic-masa', 1 ), 'düz önek' );
		qrms_assert_same( 'ic-masa-10', QMO_Masalar::toplu_slug( 'Ic Masa', 10 ), 'önek slug\'lanır' );
		qrms_assert_same( 'bahce-3', QMO_Masalar::toplu_slug( 'Bahçe', 3 ), 'Türkçe harfler indirgenir' );
	}
);

qrms_test(
	'geçersiz önek veya numara boş slug döndürür',
	function () {
		qrms_assert_same( '', QMO_Masalar::toplu_slug( '', 5 ), 'boş önek' );
		qrms_assert_same( '', QMO_Masalar::toplu_slug( '///', 5 ), 'slug\'a dönüşmeyen önek' );
		qrms_assert_same( '', QMO_Masalar::toplu_slug( 'ic-masa', 0 ), 'sıfır numara' );
	}
);

qrms_test(
	'görünen ad okunabilirdir AMA ürettiği slug her zaman beklenendir',
	function () {
		// Kritik değişmez: ekle() slug'ı ADDAN üretir. Ad ile beklenen slug
		// birbirinden kayarsa masa yanlış adreste açılır ve QR kodları tutmaz.
		$ornekler = array( 'ic-masa', 'Ic Masa', 'Bahçe', 'vip', 'VIP Salon', 'teras-ust' );

		foreach ( $ornekler as $onek ) {
			foreach ( array( 1, 7, 42 ) as $no ) {
				qrms_assert_same(
					QMO_Masalar::toplu_slug( $onek, $no ),
					sanitize_title( QMO_Masalar::toplu_ad( $onek, $no ) ),
					$onek . '-' . $no . ' adı doğru slug\'ı üretir'
				);
			}
		}

		qrms_assert_same( 'Ic Masa 7', QMO_Masalar::toplu_ad( 'ic-masa', 7 ), 'okunabilir ad' );
		qrms_assert_same( '', QMO_Masalar::toplu_ad( '', 7 ), 'geçersiz önek' );
	}
);

qrms_test(
	'toplu ekleme aralığı doğrulanır',
	function () {
		$hatali = array(
			array( '', 1, 10, 'onek' ),
			array( 'ic-masa', 0, 10, 'aralik' ),
			array( 'ic-masa', 5, 3, 'aralik' ),
			array( 'ic-masa', 1, 1000, 'sinir' ),
		);

		foreach ( $hatali as $durum ) {
			$sonuc = QMO_Masalar::toplu_aralik_dogrula( $durum[0], $durum[1], $durum[2] );

			qrms_assert_true( is_wp_error( $sonuc ), $durum[3] . ' hatası döner' );
			qrms_assert_same( $durum[3], $sonuc->get_error_code(), $durum[3] . ' kodu' );
		}
	}
);

qrms_test(
	'azami sınır tam sınırda geçer',
	function () {
		// 1..200 = 200 masa: sınırın kendisi reddedilmemeli.
		$tam = QMO_Masalar::toplu_aralik_dogrula( 'ic-masa', 1, QMO_Masalar::TOPLU_AZAMI );

		qrms_assert_false( is_wp_error( $tam ), 'tam sınır kabul edilir' );
		qrms_assert_same( QMO_Masalar::TOPLU_AZAMI, $tam['adet'], 'adet' );
		qrms_assert_same( 'ic-masa', $tam['onek'], 'önek normalize edilir' );

		qrms_assert_true(
			is_wp_error( QMO_Masalar::toplu_aralik_dogrula( 'ic-masa', 1, QMO_Masalar::TOPLU_AZAMI + 1 ) ),
			'sınırın bir fazlası reddedilir'
		);
	}
);

echo "\nQR Masa grup filtresi\n";

qrms_test(
	'grup adı sondaki numarayı atar',
	function () {
		qrms_assert_same( 'ic-masa', QMO_Masalar::grup_adi( 'ic-masa-12' ), 'çok haneli numara' );
		qrms_assert_same( 'vip', QMO_Masalar::grup_adi( 'vip-3' ), 'tek haneli numara' );
		qrms_assert_same( 'bahce', QMO_Masalar::grup_adi( 'bahce' ), 'numarasız slug' );
		qrms_assert_same( 'masa-2-kat', QMO_Masalar::grup_adi( 'masa-2-kat' ), 'ortadaki numara korunur' );
		qrms_assert_same( '12', QMO_Masalar::grup_adi( '12' ), 'tamamı sayı olan slug kendi grubudur' );
	}
);

qrms_test(
	'gruplar doğal sırayla ve sayılarıyla çıkarılır',
	function () {
		$masalar = array();

		foreach ( array( 'ic-masa-2', 'ic-masa-10', 'vip-1', 'bahce', 'ic-masa-1' ) as $slug ) {
			$masalar[] = (object) array( 'table_slug' => $slug );
		}

		qrms_assert_same(
			array(
				'bahce'   => 1,
				'ic-masa' => 3,
				'vip'     => 1,
			),
			qmo_masalar_gruplari( $masalar ),
			'grup => adet'
		);
	}
);

qrms_test(
	'slug\'ı olmayan satır grupları bozmaz',
	function () {
		$masalar = array( (object) array( 'table_slug' => 'vip-1' ), (object) array( 'id' => 3 ) );

		qrms_assert_same( array( 'vip' => 1 ), qmo_masalar_gruplari( $masalar ), 'eksik satır atlanır' );
		qrms_assert_same( array(), qmo_masalar_gruplari( array() ), 'boş liste' );
	}
);

echo "\nQR Masa toplu sonuç bildirimi\n";

qrms_test(
	'sonuç mesajı eklenen, atlanan ve hatalıyı ayrı ayrı söyler',
	function () {
		$mesaj = qmo_toplu_sonuc_mesaji(
			array(
				'eklenen' => 8,
				'atlanan' => array( 'ic-masa-3', 'ic-masa-7' ),
				'hata'    => array(),
			)
		);

		qrms_assert_contains( '8 masa oluşturuldu', $mesaj, 'eklenen sayısı' );
		qrms_assert_contains( '2 tanesi zaten vardı', $mesaj, 'atlanan sayısı' );
		qrms_assert_contains( 'ic-masa-3, ic-masa-7', $mesaj, 'atlanan slug\'ları' );
		qrms_assert_false( false !== strpos( $mesaj, 'kaydedilemedi' ), 'hata yokken hata cümlesi yok' );
	}
);

qrms_test(
	'hiç masa açılmadıysa bunu açıkça söyler',
	function () {
		$mesaj = qmo_toplu_sonuc_mesaji(
			array(
				'eklenen' => 0,
				'atlanan' => array( 'vip-1' ),
				'hata'    => array( 'vip-2' ),
			)
		);

		qrms_assert_contains( 'Hiç yeni masa oluşturulmadı', $mesaj, 'sıfır durumu' );
		qrms_assert_contains( '1 tanesi kaydedilemedi: vip-2', $mesaj, 'hata satırı' );
	}
);

qrms_test(
	'uzun slug listesi kısaltılır',
	function () {
		$sluglar = array( 'a-1', 'a-2', 'a-3', 'a-4', 'a-5', 'a-6', 'a-7' );

		qrms_assert_same(
			'a-1, a-2, a-3, a-4, a-5 ve 2 tane daha',
			qmo_slug_listesi( $sluglar ),
			'ilk beş + özet'
		);
		qrms_assert_same( 'a-1, a-2', qmo_slug_listesi( array( 'a-1', 'a-2' ) ), 'kısa liste olduğu gibi' );
	}
);

/* ---------------------------------------------------------------------------
 * 10. Yorum & Feedback — sayfa kayıt defteri, eski adresler, menü sıralaması
 * ------------------------------------------------------------------------ */

// menu.php sayfa tanımlarını ve adres yardımcılarını içerir; dosya kapsamında
// yalnızca bir add_action kaydı yapar (stub ortamında yan etkisizdir).
// module.php ise sıralama yardımcısını tanımlar — saf dizi dönüşümü.

qrms_test(
	'GÜVENLİK: masa slug taraması IP başına hız sınırlı',
	function () {
		$kaynak = file_get_contents( QRMS_PLUGIN_DIR . 'modules/qr-masa-oturum-guvenligi/masa-dogrulama.php' );

		// Geçerli/geçersiz slug için farklı yanıt (kilit ekranı vs normal sayfa)
		// bir numaralandırma orakülüdür; hız sınırı olmadan saniyeler içinde
		// binlerce slug denenip gerçek masa listesi çıkarılabilir.
		qrms_assert_contains( "qmo_sayac_arttir( 'qmo_masa_deneme_' . qmo_ip_hash(), MINUTE_IN_SECONDS )", $kaynak, 'IP başına dakikalık sayaç' );
		qrms_assert_contains( '$deneme > qmo_masa_deneme_limiti()', $kaynak, 'eşik aşıldığında kilitlenir' );

		// Sınır, gerçek geçerlilik kontrolünden ÖNCE uygulanmalı — aksi hâlde
		// saldırgan yine "geçerli mi değil mi" farkını görebilir.
		$sinir_pos = strpos( $kaynak, '$deneme > qmo_masa_deneme_limiti()' );
		$kontrol_pos = strpos( $kaynak, 'qmo_masa_gecerli_mi( $gelen_masa )' );
		qrms_assert_true( false !== $sinir_pos && false !== $kontrol_pos && $sinir_pos < $kontrol_pos, 'hız sınırı geçerlilik kontrolünden önce çalışır' );
	}
);

qrms_test(
	'GÜVENLİK: oturum HMAC anahtarı yarış durumunda kazananın değerine düşer',
	function () {
		$kaynak = file_get_contents( QRMS_PLUGIN_DIR . 'modules/_qmo-ortak/class-qmo-oturum.php' );

		// get_option()/add_option() atomik değildir; add_option() false
		// dönerse (başka bir istek aynı anda ekledi) kaybeden dal DB'deki
		// kazanan değeri tekrar okumalı — aksi hâlde kaybedenin imzaladığı
		// token hiçbir zaman doğrulanamaz.
		qrms_assert_contains( 'if ( add_option( self::OPT_KEY, $aday, \'\', \'no\' ) ) {', $kaynak, 'add_option sonucu kontrol edilir' );
		qrms_assert_contains( '$k = get_option( self::OPT_KEY );', $kaynak, 'kaybeden kazananın değerini okur' );
	}
);

qrms_test(
	'GÜVENLİK: qmo_ip_hash HMAC kullanır, ham birleştirme değil',
	function () {
		$kaynak = file_get_contents( QRMS_PLUGIN_DIR . 'modules/_qmo-ortak/helpers.php' );

		qrms_assert_contains( "hash_hmac( 'sha256', \$ip, wp_salt( 'auth' ) )", $kaynak, 'hash_hmac kullanılır' );
		qrms_assert_false( false !== strpos( $kaynak, "md5( \$ip . '|' . wp_salt( 'auth' ) )" ), 'eski md5 birleştirme kalmadı' );
	}
);

echo "\nMasa oturumu ↔ WordPress oturumu izolasyonu\n";

qrms_test(
	'GÜVENLİK: eklentinin hiçbir yeri WordPress kimlik oturumuna dokunmaz',
	function () {
		// Müşteri masa oturumu (qr_masa_token) ile WordPress kimlik oturumu
		// (auth cookie) tamamen ayrı yaşamalı. Masa süresi dolduğunda YALNIZCA
		// masa erişimi kapanır; yönetici WordPress oturumu etkilenmez. Bu test
		// o sınırı tüm eklenti kaynağı üzerinde bekçiler.
		$yasak = array(
			'wp_logout(',
			'wp_clear_auth_cookie(',
			'wp_set_auth_cookie(',
			'wp_destroy_current_session(',
			'wp_destroy_all_sessions(',
			'wp_destroy_other_sessions(',
			'WP_Session_Tokens',
			'session_start(',
			'session_destroy(',
			'session_regenerate_id(',
		);

		$yineleyici = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator( QRMS_PLUGIN_DIR, RecursiveDirectoryIterator::SKIP_DOTS )
		);

		$bulunan = array();

		foreach ( $yineleyici as $dosya ) {
			$yol = $dosya->getPathname();

			if ( 'php' !== strtolower( $dosya->getExtension() ) ) {
				continue;
			}
			// Testlerin kendisi bu adları metin olarak taşır.
			if ( false !== strpos( $yol, DIRECTORY_SEPARATOR . 'tests' . DIRECTORY_SEPARATOR ) ) {
				continue;
			}

			// Yorumlar ayıklanır: bu sınırı ANLATAN docblock'lar (ve bu
			// testin kendi listesi) bir ihlal değildir; aranan şey GERÇEK
			// çağrıdır.
			$kaynak = '';
			foreach ( token_get_all( file_get_contents( $yol ) ) as $parca ) {
				if ( is_array( $parca ) && in_array( $parca[0], array( T_COMMENT, T_DOC_COMMENT ), true ) ) {
					continue;
				}
				$kaynak .= is_array( $parca ) ? $parca[1] : $parca;
			}

			foreach ( $yasak as $cagri ) {
				if ( false !== strpos( $kaynak, $cagri ) ) {
					$bulunan[] = basename( $yol ) . ' → ' . $cagri;
				}
			}
		}

		qrms_assert_same( array(), $bulunan, 'kimlik/oturum sonlandıran çağrı yok' );
	}
);

qrms_test(
	'masa güvenliği muafiyeti YETENEK tabanlıdır, is_admin() değil',
	function () {
		$kaynak = file_get_contents( QRMS_PLUGIN_DIR . 'modules/_qmo-ortak/helpers.php' );

		qrms_assert_contains( 'function qmo_masa_guvenligi_muaf_mi()', $kaynak, 'tek kaynak yardımcı var' );
		qrms_assert_contains( 'is_user_logged_in()', $kaynak, 'önce oturum sorulur' );
		qrms_assert_contains( 'current_user_can( $yetenek )', $kaynak, 'sonra yetenek sorulur' );

		$govde = substr( $kaynak, strpos( $kaynak, 'function qmo_masa_guvenligi_muaf_mi()' ) );
		$govde = substr( $govde, 0, strpos( $govde, 'function qmo_nonce_dogrula' ) );

		// is_admin() "kullanıcı yönetici" demek DEĞİLDİR; admin-ajax.php ön yüz
		// isteklerinde de true döner. Muafiyet ölçütü olarak kullanılamaz.
		qrms_assert_false( false !== strpos( $govde, 'is_admin()' ), 'is_admin() muafiyet ölçütü değil' );
		qrms_assert_false( false !== strpos( $govde, '$_COOKIE' ), 'çerez varlığı muafiyet ölçütü değil' );
		qrms_assert_false( false !== strpos( $govde, 'HTTP_REFERER' ), 'referer muafiyet ölçütü değil' );
		qrms_assert_false( false !== strpos( $govde, 'user_login' ), 'kullanıcı adı muafiyet ölçütü değil' );
	}
);

qrms_test(
	'muafiyet oturumsuz ziyaretçiye ASLA açılmaz, yetkili kullanıcıya açılır',
	function () {
		require_once QRMS_PLUGIN_DIR . 'modules/_qmo-ortak/helpers.php';

		$eski_oturum = isset( $GLOBALS['qrms_test']['logged_in'] ) ? $GLOBALS['qrms_test']['logged_in'] : null;
		$eski_can    = isset( $GLOBALS['qrms_test']['can'] ) ? $GLOBALS['qrms_test']['can'] : null;

		// Public ziyaretçi: yetenek stub'ı "evet" dese bile oturum yoksa muaf değil.
		$GLOBALS['qrms_test']['logged_in'] = false;
		$GLOBALS['qrms_test']['can']       = true;
		qrms_assert_false( qmo_masa_guvenligi_muaf_mi(), 'oturumsuz ziyaretçi muaf değil' );

		// Oturumu olan ama yetkisiz kullanıcı (ör. servis personeli).
		$GLOBALS['qrms_test']['logged_in'] = true;
		$GLOBALS['qrms_test']['can']       = false;
		qrms_assert_false( qmo_masa_guvenligi_muaf_mi(), 'yetkisiz kullanıcı muaf değil' );

		// Yetkili yönetici.
		$GLOBALS['qrms_test']['can'] = true;
		qrms_assert_true( qmo_masa_guvenligi_muaf_mi(), 'yetkili yönetici muaf' );

		$GLOBALS['qrms_test']['logged_in'] = $eski_oturum;
		$GLOBALS['qrms_test']['can']       = $eski_can;
	}
);

qrms_test(
	'masa doğrulama muafiyeti ortak yardımcıdan okur ve REST/AJAX/cron dışarıdadır',
	function () {
		$kaynak = file_get_contents( QRMS_PLUGIN_DIR . 'modules/qr-masa-oturum-guvenligi/masa-dogrulama.php' );

		qrms_assert_contains( 'qmo_masa_guvenligi_muaf_mi()', $kaynak, 'muafiyet tek kaynaktan' );
		qrms_assert_contains( 'wp_doing_ajax() || wp_doing_cron()', $kaynak, 'AJAX/cron dışarıda' );
		qrms_assert_contains( "defined( 'REST_REQUEST' ) && REST_REQUEST", $kaynak, 'REST dışarıda' );

		// Kilit ekranı yalnızca 403 basar; hiçbir çerez silmez.
		qrms_assert_contains( 'status_header( 403 )', $kaynak, 'kilit ekranı 403 döner' );
		qrms_assert_false( false !== strpos( $kaynak, 'setcookie' ), 'kilit ekranı çerez yazmaz/silmez' );
	}
);

qrms_test(
	'masa oturumu init edilirken REST istekleri dışarıdadır',
	function () {
		$kaynak = file_get_contents( QRMS_PLUGIN_DIR . 'modules/_qmo-ortak/class-qmo-oturum.php' );

		$govde = substr( $kaynak, strpos( $kaynak, 'function qmo_oturum_init()' ) );

		qrms_assert_contains( 'is_admin() || wp_doing_ajax() || wp_doing_cron()', $govde, 'admin/AJAX/cron dışarıda' );
		qrms_assert_contains( "defined( 'REST_REQUEST' ) && REST_REQUEST", $govde, 'REST dışarıda' );
	}
);
