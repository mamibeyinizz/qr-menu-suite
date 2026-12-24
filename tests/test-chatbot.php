<?php
/**
 * Sepet kısa kodu ve QR Chatbot hub testleri.
 *
 * Yükleyen: tests/test-suite.php — doğrudan çalıştırmayın.
 *
 * @package QR_Menu_Suite
 */

require_once QRMS_PLUGIN_DIR . 'modules/_qmo-ortak/class-qmo-oturum.php';
require_once QRMS_PLUGIN_DIR . 'modules/_qmo-ortak/helpers.php';
require_once QRMS_PLUGIN_DIR . 'modules/qr-chatbot/includes/shortcode-sepet.php';

echo "\nQMO Sepet — masa kısıtı ve modal seçicileri\n";

qrms_test(
	'module.php init shortcode-sepet.php\'yi require eder',
	function () {
		$php = file_get_contents( QRMS_PLUGIN_DIR . 'modules/qr-chatbot/module.php' );

		qrms_assert_contains(
			"require_once __DIR__ . '/includes/shortcode-sepet.php'",
			$php,
			'init zincirinde require var'
		);
		qrms_assert_true(
			file_exists( QRMS_PLUGIN_DIR . 'modules/qr-chatbot/includes/shortcode-sepet.php' ),
			'dosya yolu gerçek'
		);
	}
);

qrms_test(
	'sepet JS/CSS kayıtlı handle ile enqueue edilir',
	function () {
		$kayit = file_get_contents( QRMS_PLUGIN_DIR . 'modules/qr-chatbot/chatbot.php' );
		$kisa  = file_get_contents( QRMS_PLUGIN_DIR . 'modules/qr-chatbot/includes/shortcode-sepet.php' );

		qrms_assert_contains( "wp_register_style( 'qmo-sepet'", $kayit, 'CSS kaydı' );
		qrms_assert_contains( "wp_register_script( 'qmo-sepet'", $kayit, 'JS kaydı' );
		qrms_assert_contains( 'css/sepet.css', $kayit, 'CSS yolu' );
		qrms_assert_contains( 'js/sepet.js', $kayit, 'JS yolu' );
		qrms_assert_contains( "qmo_asset_enqueue( 'qmo-sepet' )", $kisa, 'kısa kod render\'da enqueue' );
		qrms_assert_contains( 'ajax-sepet-analitik.php', $kayit, 'sepet analitik AJAX ucu yüklenir' );
		qrms_assert_true(
			file_exists( QRMS_PLUGIN_DIR . 'modules/qr-chatbot/ajax-sepet-analitik.php' ),
			'analitik AJAX dosyası durur'
		);
		qrms_assert_true(
			file_exists( QRMS_PLUGIN_DIR . 'modules/qr-chatbot/assets/js/sepet.js' ),
			'sepet.js durur'
		);
		qrms_assert_true(
			file_exists( QRMS_PLUGIN_DIR . 'modules/qr-chatbot/assets/css/sepet.css' ),
			'sepet.css durur'
		);
	}
);

qrms_test(
	'sepet analitik ucu nonce, oturum masası ve hız sınırı kullanır',
	function () {
		$php = file_get_contents( QRMS_PLUGIN_DIR . 'modules/qr-chatbot/ajax-sepet-analitik.php' );

		qrms_assert_contains( 'qmo_nonce_dogrula()', $php, 'nonce' );
		qrms_assert_contains( 'qmo_oturum()', $php, 'masa oturumdan' );
		qrms_assert_contains( "qmo_hiz_siniri( 'sepet_olay'", $php, 'hız sınırı' );
		qrms_assert_contains( "class_exists( 'QRMS_Analitik' )", $php, 'analitik yoksa no-op' );
		qrms_assert_contains( 'qmo_analitik_urun_alani', $php, 'yayın ürünü doğrulanır' );
		qrms_assert_contains( 'qmo_analitik_yaz', $php, 'kaydet köprüsü' );
		qrms_assert_contains( 'qmo_masa_session_id', $php, 'Phase 4 session_id' );
		qrms_assert_false( false !== strpos( $php, 'qmo_chatbot_oneri_durum_sessiz' ), 'menu cart legacy mutate yok' );
		qrms_assert_false( false !== strpos( $php, "\$_POST['masa" ), 'istemci masasına güvenilmez' );
	}
);

qrms_test(
	'sepet JS dış kapsayıcıyı qrms-detail-* ile arar, içerik class\'larına dokunmaz',
	function () {
		$js = file_get_contents( QRMS_PLUGIN_DIR . 'modules/qr-chatbot/assets/js/sepet.js' );

		qrms_assert_contains( "body.closest( '.qrms-detail-box, .rma-modal-box' )", $js, 'görsel kutusu yeni + eski dış class' );
		qrms_assert_contains( "kutu.querySelector( '.rma-modal-img' )", $js, 'görsel class\'ı AJAX içeriğinde durur' );
		qrms_assert_contains( "'.qrms-detail-overlay, .qrms-detail-box, .rma-modal-overlay, .rma-modal-box, .rma-modal-body'", $js, 'modalAcikMi yeni dış + duran iç class' );
		qrms_assert_contains( "'.rma-modal-body:not([data-qmo])'", $js, 'enjeksiyon hedefi hâlâ rma-modal-body' );
		qrms_assert_contains( "'.rma-modal-title'", $js, 'başlık class\'ı durur' );
		qrms_assert_contains( "'.rma-modal-price'", $js, 'fiyat class\'ı durur' );
		qrms_assert_contains( "'.rma-price-new, .qmo-kombin-new-price'", $js, 'yalnızca güncel fiyat span\'i' );
		qrms_assert_contains( 'fiyatMetni', $js, 'kampanyalı fiyatta eski+yeni birleşmez' );
		qrms_assert_contains( "'.rma-card, .qmo-slider-product'", $js, 'slider kartı da modal yakalar' );
		qrms_assert_contains( 'v && oku().length > 0', $js, 'QA-F1-03: dolu sepet modalda çubuğu gizlemez' );
		qrms_assert_contains( "gorunum = 'onay'", $js, 'sipariş sonrası kalıcı onay görünümü' );
		qrms_assert_contains( "KEY + ':gecmis'", $js, 'gönderilen siparişler masaya bağlı saklanır' );
		qrms_assert_contains( 'if ( n > 0 || gecmis > 0 )', $js, 'çizim sonrası çubuk tekrar görünür' );
		$css = file_get_contents( QRMS_PLUGIN_DIR . 'modules/qr-chatbot/assets/css/sepet.css' );
		qrms_assert_contains( 'z-index: 2147482700', $css, '#297 sepet çubuğu z-index korunur' );
		qrms_assert_contains( 'z-index: 2147482702', $css, '#297 çekmece z-index korunur' );
		$layers = file_get_contents( QRMS_PLUGIN_DIR . 'modules/_qmo-ortak/assets/css/floating-layer-states.css' );
		qrms_assert_contains( 'body:has(.rma-modal-overlay.open) .qmo-bar', $layers, 'ürün modalı açıkken hap gizlenir (not/miktar satırını kapatmasın)' );
		$chat = file_get_contents( QRMS_PLUGIN_DIR . 'modules/qr-chatbot/assets/css/chatbot.css' );
		qrms_assert_contains( '--gm-z: 2147482800', $chat, 'chatbot FAB sepetin üstünde kalır' );
		qrms_assert_contains( 'qmoSepet.endpoint', $js, 'sipariş qmoSepet.endpoint üzerinden gider' );
		qrms_assert_contains( 'qmo_sepet_olay', $js, 'sepet analitik ucu' );
		qrms_assert_contains( 'analitikKuyrukla', $js, 'sepet olayları kuyruklanır' );
		qrms_assert_contains( 'ANALITIK_PENCERE', $js, 'debounce penceresi' );
		qrms_assert_contains( 'body.getAttribute( \'data-id\' )', $js, 'ürün kimliği modal data-id' );
		$php = file_get_contents( QRMS_PLUGIN_DIR . 'modules/qr-chatbot/includes/shortcode-sepet.php' );
		qrms_assert_contains( 'qrservis/v1/order', $php, 'REST adresi shortcode\'da üretilir' );
		qrms_assert_contains( "'analitik'", $php, 'analitik bayrağı localize edilir' );
		qrms_assert_contains( 'QMO_NONCE_ACTION', $php, 'sepet analitik nonce\'u sipariş/AJAX deseni' );
	}
);

qrms_test(
	'sepet kampanyalı/kombin fiyatta yalnızca güncel tutarı okur',
	function () {
		$js     = file_get_contents( QRMS_PLUGIN_DIR . 'modules/qr-chatbot/assets/js/sepet.js' );
		$kamp   = file_get_contents( QRMS_PLUGIN_DIR . 'modules/restoran-menu/includes/class-kampanya.php' );
		$ajax   = file_get_contents( QRMS_PLUGIN_DIR . 'modules/restoran-menu/includes/trait-ajax.php' );
		$kombin = file_get_contents( QRMS_PLUGIN_DIR . 'modules/restoran-menu/includes/admin-kombin-meta.php' );

		qrms_assert_contains( 'class="rma-price-old"', $kamp, 'üstü çizili eski fiyat span\'i' );
		qrms_assert_contains( "'rma-price-new '", $kamp, 'güncel kampanya fiyatı span\'i' );
		qrms_assert_contains( 'class="rma-modal-price"', $ajax, 'modal fiyat kapsayıcısı' );
		qrms_assert_contains( 'qmo-kombin-old-price', $kombin, 'kombin eski fiyat' );
		qrms_assert_contains( 'qmo-kombin-new-price', $kombin, 'kombin yeni fiyat' );
		qrms_assert_contains( 'fiyatMetni( fiyatEl )', $js, 'parse kapsayıcının güncel span\'inden' );
		qrms_assert_false(
			false !== strpos( $js, 'fiyatEl ? fiyatEl.textContent' ),
			'kapsayıcının tüm metni (eski+yeni) parse edilmez'
		);
	}
);

qrms_test(
	'sepet TL yazımı kuruşu korur, tam sayıda ondalığı gizler',
	function () {
		$js = file_get_contents( QRMS_PLUGIN_DIR . 'modules/qr-chatbot/assets/js/sepet.js' );

		qrms_assert_contains( 'function fiyatYazi', $js, 'TL biçimleyici' );
		qrms_assert_contains( 'function fiyatGoster', $js, 'çeviri kalıbı' );
		qrms_assert_contains( 'rma_ceviri_fiyat_ayraclar()', $js, 'PHP ayraç tablosuyla aynı' );
		qrms_assert_contains( 'fiyatGoster( x.fiyat * x.adet )', $js, 'satır fiyatı' );
		qrms_assert_contains( 'barTot.textContent = n > 0 ? fiyatGoster( t )', $js, 'çubuk toplamı' );
		qrms_assert_contains( 'tot.textContent = fiyatGoster( t )', $js, 'çekmece toplamı' );
		qrms_assert_contains( "metin.slice( -3 ) === sifir", $js, 'tam sayıda ,00 gizlenir' );
		qrms_assert_contains( 'parseFloat( t )', $js, 'fiyat parseFloat' );
		qrms_assert_false( false !== strpos( $js, 'toFixed( 0 )' ), 'toFixed(0) boşluklu yok' );
		qrms_assert_false( false !== strpos( $js, 'toFixed(0)' ), 'toFixed(0) yok' );
	}
);

qrms_test(
	'AJAX ürün detayı hâlâ rma-modal-body ve rma-modal-img basar',
	function () {
		$php = file_get_contents( QRMS_PLUGIN_DIR . 'modules/restoran-menu/includes/trait-ajax.php' );
		$js  = file_get_contents( QRMS_PLUGIN_DIR . 'modules/restoran-menu/assets/js/rma-detail-modal.js' );

		qrms_assert_contains( 'class="rma-modal-body"', $php, 'iç HTML kökünde rma-modal-body' );
		qrms_assert_contains( 'data-id="%d"', $php, 'ürün kimliği modal gövdede' );
		qrms_assert_contains( 'class="rma-modal-img"', $php, 'img class\'ı rma-modal-img' );
		qrms_assert_contains( "inner.innerHTML = html", $js, 'içerik qrms-detail-inner\'a enjekte edilir' );
		qrms_assert_contains( "overlay.className = 'qrms-detail-overlay'", $js, 'dış overlay yeni class' );
		qrms_assert_contains( "'<div class=\"qrms-detail-box\">'", $js, 'dış kutu yeni class' );
	}
);

qrms_test(
	'masa oturumu yokken ve yönetici değilken sepet boş döner',
	function () {
		$GLOBALS['qrms_test']['can']       = false;
		$GLOBALS['qrms_test']['logged_in'] = false;
		unset( $_COOKIE[ QMO_Oturum::COOKIE ] );

		qrms_assert_false( qmo_sepet_izinli_mi(), 'izin yok' );
		qrms_assert_same( '', qmo_sepet_shortcode(), 'çıktı boş' );
	}
);

qrms_test(
	'yönetici masa parametresi olmadan da sepeti görür',
	function () {
		$GLOBALS['qrms_test']['can']       = true;
		$GLOBALS['qrms_test']['logged_in'] = true;
		unset( $_COOKIE[ QMO_Oturum::COOKIE ] );

		qrms_assert_true( qmo_sepet_izinli_mi(), 'admin muaf' );
	}
);

qrms_test(
	'geçerli masa oturumu olan müşteri sepeti görür',
	function () {
		$GLOBALS['qrms_test']['can']       = false;
		$GLOBALS['qrms_test']['logged_in'] = false;
		$GLOBALS['qrms_test']['options'][ QMO_Oturum::OPT_KEY ] = 'test-hmac-anahtari-sepet-icin-yeterince-uzun';

		$token = QMO_Oturum::token_uret( 'masa-31' );
		$_COOKIE[ QMO_Oturum::COOKIE ] = $token;

		qrms_assert_true( qmo_sepet_izinli_mi(), 'oturum geçerli' );
		qrms_assert_true( false !== qmo_oturum(), 'qmo_oturum HMAC çerezini okur' );
		qrms_assert_same( 'masa-31', qmo_oturum()['masa'], 'masa slug\'ı korunur' );
	}
);

qrms_test(
	'sepet anahtarı varsayılan kapalıdır (opt-in)',
	function () {
		qrms_assert_false( qmo_sepet_aktif_mi(), 'option yokken kapalı' );
		qrms_assert_same( '<menu/>', qmo_sepet_menuye_ekle( '<menu/>' ), 'kapalıyken menü çıktısı değişmez' );
	}
);

qrms_test(
	'anahtar açık + masa oturumu yokken menü altına sepet basılmaz',
	function () {
		$GLOBALS['qrms_test']['can']       = false;
		$GLOBALS['qrms_test']['logged_in'] = false;
		unset( $_COOKIE[ QMO_Oturum::COOKIE ] );
		update_option( 'qmo_sepet_aktif', 1 );

		qrms_assert_true( qmo_sepet_aktif_mi(), 'anahtar açık' );
		qrms_assert_false( qmo_sepet_izinli_mi(), 'oturum yok' );
		qrms_assert_same( '<menu/>', qmo_sepet_menuye_ekle( '<menu/>' ), 'izin yokken enjeksiyon boş ekler' );
	}
);

qrms_test(
	'anahtar açık + masa oturumu varken menü altına sepet eklenir',
	function () {
		$GLOBALS['qrms_test']['can']       = false;
		$GLOBALS['qrms_test']['logged_in'] = false;
		$GLOBALS['qrms_test']['options'][ QMO_Oturum::OPT_KEY ] = 'test-hmac-anahtari-sepet-icin-yeterince-uzun';
		update_option( 'qmo_sepet_aktif', 1 );

		$token = QMO_Oturum::token_uret( 'masa-12' );
		$_COOKIE[ QMO_Oturum::COOKIE ] = $token;

		$html = qmo_sepet_menuye_ekle( '<div class="rma-wrap"></div>' );

		qrms_assert_contains( '<div class="rma-wrap"></div>', $html, 'menü durur' );
		qrms_assert_contains( 'id="qmo-sepet-root"', $html, 'sepet menünün altında' );
		qrms_assert_true(
			strpos( $html, 'id="qmo-sepet-root"' ) > strpos( $html, 'rma-wrap' ),
			'sepet menüden sonra gelir'
		);
	}
);

qrms_test(
	'aynı istekte sepet HTML\'i yalnızca bir kez basılır',
	function () {
		$GLOBALS['qrms_test']['can']       = true;
		$GLOBALS['qrms_test']['logged_in'] = true;

		$ilk = qmo_sepet_shortcode();
		$iki = qmo_sepet_shortcode();
		$uc  = qmo_sepet_menuye_ekle( '[elle]' );

		qrms_assert_contains( 'id="qmo-sepet-root"', $ilk, 'ilk çağrı basar' );
		qrms_assert_same( 1, substr_count( $ilk, 'id="qmo-sepet-root"' ), 'kök tekildir' );
		qrms_assert_same( '', $iki, 'ikinci kısa kod boş' );
		qrms_assert_same( '[elle]', $uc, 'otomatik enjeksiyon ikinci kopyayı eklemez' );
	}
);

qrms_test(
	'anahtar kapalıyken elle [qmo_sepet] hâlâ render edilir',
	function () {
		$GLOBALS['qrms_test']['can']       = true;
		$GLOBALS['qrms_test']['logged_in'] = true;
		update_option( 'qmo_sepet_aktif', 0 );

		qrms_assert_false( qmo_sepet_aktif_mi(), 'anahtar kapalı' );
		qrms_assert_same( '<menu/>', qmo_sepet_menuye_ekle( '<menu/>' ), 'otomatik ekleme yok' );
		qrms_assert_contains( 'id="qmo-sepet-root"', qmo_sepet_shortcode(), 'elle kısa kod çalışır' );
	}
);

qrms_test(
	'Diğer Ayarlar sayfasında sepet anahtarı ve kaydetme ucu vardır',
	function () {
		$sayfa = file_get_contents( QRMS_PLUGIN_DIR . 'modules/restoran-menu/includes/trait-admin-pages.php' );
		$boot  = file_get_contents( QRMS_PLUGIN_DIR . 'modules/restoran-menu/qr-menu.php' );
		$on    = file_get_contents( QRMS_PLUGIN_DIR . 'modules/restoran-menu/includes/trait-frontend.php' );
		$kisa  = file_get_contents( QRMS_PLUGIN_DIR . 'modules/qr-chatbot/includes/shortcode-sepet.php' );
		$css   = file_get_contents( QRMS_PLUGIN_DIR . 'modules/restoran-menu/assets/css/admin-ui.css' );

		qrms_assert_contains( 'Sepet ile Sipariş', $sayfa, 'bölüm başlığı' );
		qrms_assert_contains( 'Sepet ile siparişi etkinleştir', $sayfa, 'anahtar etiketi' );
		qrms_assert_contains( "id=\"rma-sepet-siparis\"", $sayfa, 'bölüm çapası' );
		qrms_assert_contains( "href=\"#rma-sepet-siparis\"", $sayfa, 'nav bağlantısı' );
		qrms_assert_contains( 'handle_sepet_ayar_save', $sayfa, 'kaydetme metodu' );
		qrms_assert_contains( "check_admin_referer( 'qmo_sepet_ayar_kaydet' )", $sayfa, 'nonce' );
		qrms_assert_contains( 'QRMS_Admin::CAPABILITY', $sayfa, 'yetki kontrolü' );
		qrms_assert_contains( "update_option( 'qmo_sepet_aktif'", $sayfa, 'option kaydı' );
		qrms_assert_contains( "admin_post_qmo_sepet_ayar_kaydet", $boot, 'admin-post ucu' );
		qrms_assert_contains( "function_exists( 'qmo_sepet_menuye_ekle' )", $on, 'menü render enjeksiyonu' );
		qrms_assert_contains( 'qmo_sepet_menuye_ekle', $on, 'enjeksiyon çağrısı' );
		qrms_assert_contains( 'add_shortcode( \'qmo_sepet\'', $kisa, 'elle kısa kod durur' );
		qrms_assert_contains( 'qmo_sepet_istekte_basildi', $kisa, 'çift-render bayrağı' );
		qrms_assert_contains( '.rma-admin .rma-switch', $css, 'ayar sayfası anahtar stili' );
	}
);

/* ---------------------------------------------------------------------------
 * 8d. QR Chatbot — kart tabanlı hub ve gizli alt sayfalar
 * ------------------------------------------------------------------------ */

require_once QRMS_PLUGIN_DIR . 'modules/qr-chatbot/includes/admin/admin-sayfa.php';
require_once QRMS_PLUGIN_DIR . 'modules/qr-chatbot/module.php';

echo "\nQR Chatbot hub\n";

qrms_test(
	'alt sayfalar tek kaynakta, hub grupları ve slug\'lar tanımlı',
	function () {
		$pages = qmo_chatbot_sayfalar();

		qrms_assert_same(
			array(
				'qrms-chatbot-bot-identity',
				'qrms-chatbot-appearance',
				'qrms-chatbot-quick-replies',
				'qrms-chatbot-visibility',
				'qrms-chatbot-gemini',
				'qrms-chatbot-ai-behavior',
				'qrms-chatbot-firebase',
				'qrms-chatbot-ana-site',
				'qrms-chatbot-history',
				'qrms-chatbot-canli',
				'qrms-chatbot-unanswered',
				'qrms-chatbot-oneri',
				'qrms-chatbot-oneri-rapor',
			),
			array_keys( $pages ),
			'sayfa listesi'
		);

		foreach ( $pages as $slug => $page ) {
			foreach ( array( 'title', 'render', 'desc', 'icon', 'group' ) as $key ) {
				qrms_assert_true( ! empty( $page[ $key ] ), $slug . ' -> ' . $key . ' dolu' );
			}
			qrms_assert_same( 0, strpos( $page['icon'], 'dashicons-' ), $slug . ' ikonu dashicon' );
			qrms_assert_true( is_callable( $page['render'] ), $slug . ' callback çağrılabilir' );
		}

		qrms_assert_same( 'Asistan Deneyimi', $pages['qrms-chatbot-bot-identity']['group'], 'Asistan Profili grubu' );
		qrms_assert_same( 'Asistan Deneyimi', $pages['qrms-chatbot-appearance']['group'], 'Görünüm deneyim grubunda' );
		qrms_assert_same( 'Asistan Deneyimi', $pages['qrms-chatbot-quick-replies']['group'], 'Hazır sorular deneyim grubunda' );
		qrms_assert_same( 'Asistan Deneyimi', $pages['qrms-chatbot-visibility']['group'], 'Görünürlük deneyim grubunda' );
		qrms_assert_same( 'Asistanın Zekâsı', $pages['qrms-chatbot-gemini']['group'], 'AI Motoru grubu' );
		qrms_assert_same( 'Asistanın Zekâsı', $pages['qrms-chatbot-ai-behavior']['group'], 'Davranış grubu' );
		qrms_assert_same( 'Entegrasyon', $pages['qrms-chatbot-firebase']['group'], 'Restoran Verisi grubu' );
		qrms_assert_same( 'Entegrasyon', $pages['qrms-chatbot-ana-site']['group'], 'Site Entegrasyonu grubu' );
		qrms_assert_same( 'Müşteri İçgörüleri', $pages['qrms-chatbot-history']['group'], 'Geçmiş içgörü grubunda' );
		qrms_assert_same( 'Müşteri İçgörüleri', $pages['qrms-chatbot-canli']['group'], 'Canlı Sohbetler içgörü grubunda' );
		qrms_assert_same( 'Müşteri İçgörüleri', $pages['qrms-chatbot-unanswered']['group'], 'Cevaplanamayan içgörü grubunda' );
		qrms_assert_same( 'Müşteri İçgörüleri', $pages['qrms-chatbot-oneri']['group'], 'Ürün Önerileri içgörü grubunda' );
		qrms_assert_same( 'Müşteri İçgörüleri', $pages['qrms-chatbot-oneri-rapor']['group'], 'Öneri Raporu içgörü grubunda' );
	}
);

qrms_test(
	'hub kart ızgarası form içermez, bölüm başlıkları ve kartlar basılır',
	function () {
		ob_start();
		qmo_chatbot_ayar_sayfasi();
		$html = ob_get_clean();

		qrms_assert_contains( 'qmo-cb-hub', $html, 'chatbot hub kapsülü' );
		qrms_assert_contains( 'AI Menü Asistanı', $html, 'hub başlığı' );
		qrms_assert_contains( 'Misafirlerinizin menünüz hakkında', $html, 'açıklama' );
		qrms_assert_contains( 'Kurulum Durumu', $html, 'kurulum durumu' );
		qrms_assert_contains( 'Asistanı Test Et', $html, 'birincil aksiyon' );
		qrms_assert_contains( 'qmo-cb-section-title', $html, 'bölüm başlığı' );
		qrms_assert_contains( 'qmo-cb-section-title">Asistan Deneyimi', $html, 'Asistan Deneyimi bölümü' );
		qrms_assert_contains( 'Asistanın Zekâsı', $html, 'Zekâ bölümü' );
		qrms_assert_contains( 'Entegrasyon', $html, 'Entegrasyon bölümü' );
		qrms_assert_contains( 'page=qrms-chatbot-bot-identity', $html, 'Bot Kimliği kartı' );
		qrms_assert_contains( 'page=qrms-chatbot-appearance', $html, 'Görünüm kartı' );
		qrms_assert_contains( 'page=qrms-chatbot-quick-replies', $html, 'Hazır Sorular kartı' );
		qrms_assert_contains( 'page=qrms-chatbot-visibility', $html, 'Görünürlük kartı' );
		qrms_assert_contains( 'page=qrms-chatbot-gemini', $html, 'Gemini kartı' );
		qrms_assert_contains( 'page=qrms-chatbot-ai-behavior', $html, 'Davranış kartı' );
		qrms_assert_contains( 'page=qrms-chatbot-firebase', $html, 'Firebase kartı' );
		qrms_assert_contains( 'page=qrms-chatbot-ana-site', $html, 'Ana site kartı' );
		qrms_assert_contains( 'page=qrms-chatbot-history', $html, 'Sohbet Geçmişi kartı' );
		qrms_assert_contains( 'page=qrms-chatbot-unanswered', $html, 'Cevaplanamayan kartı' );
		qrms_assert_contains( 'Sohbet Asistanı', $html, 'ana anahtar' );
		qrms_assert_contains( 'qmo-cb-hub-switch', $html, 'AJAX anahtar' );
		qrms_assert_contains( 'Müşteri İçgörüleri', $html, 'İçgörü bölümü' );
		qrms_assert_contains( 'Kurulum gerekiyor', $html, 'Restoran Verisi uyarı rozeti' );
		qrms_assert_false( false !== strpos( $html, '<form' ), 'hub form basmaz' );
		qrms_assert_false( false !== strpos( $html, 'nav-tab' ), 'eski sekmeler yok' );
	}
);

qrms_test(
	'eski ?tab= yer imleri ilgili alt sayfaya yönlenir',
	function () {
		$_GET['tab'] = 'gorunum';
		try {
			qmo_chatbot_ayar_sayfasi();
			qrms_assert_true( false, 'yönlendirme beklenirdi' );
		} catch ( QRMS_Test_Redirect $e ) {
			qrms_assert_contains( 'page=qrms-chatbot-appearance', $e->getMessage(), 'görünüm sayfası' );
		}

		$_GET['tab'] = 'yapayzeka';
		try {
			qmo_chatbot_ayar_sayfasi();
			qrms_assert_true( false, 'yönlendirme beklenirdi' );
		} catch ( QRMS_Test_Redirect $e ) {
			qrms_assert_contains( 'page=qrms-chatbot-ai-behavior', $e->getMessage(), 'davranış sayfası' );
		}
	}
);

qrms_test(
	'modül aktifken alt sayfalar gizli kayıtlıdır, option adları durur',
	function () {
		$GLOBALS['submenu'][ QRMS_Admin::MENU_SLUG ] = array(
			qrms_submenu_satiri( 'Chatbot Asistan', QRMS_Admin::get_module_page_slug( 'qr-chatbot' ) ),
		);

		qrms_module_qr_chatbot_admin_menu();

		$sluglar = array_map(
			function ( $item ) {
				return $item['slug'];
			},
			$GLOBALS['qrms_test']['submenus']
		);

		qrms_assert_same( array_keys( qmo_chatbot_sayfalar() ), $sluglar, 'kaydedilen sayfalar' );
		qrms_assert_true( QRMS_Admin::is_module_subpage( 'qrms-chatbot-bot-identity' ), 'kayıt defterinde' );
		qrms_assert_same( QRMS_Admin::MENU_SLUG, $GLOBALS['qrms_test']['submenus'][0]['parent'], 'üst menü' );

		$php = file_get_contents( QRMS_PLUGIN_DIR . 'modules/qr-chatbot/includes/admin/admin-sayfa.php' );
		foreach ( array(
			'gemini_api_key',
			'qmo_gemini_model',
			'gemini_bot_name',
			'gemini_welcome_text',
			'qmo_chatbot_greet_title',
			'qmo_chatbot_greet_sub',
			'gemini_placeholder_text',
			'gemini_show_toggle_text',
			'gemini_bot_icon',
			'gemini_icon_size',
			'gemini_border_radius',
			'gemini_system_prompt',
			'gemini_menu_json_data',
			'qmo_branch_id',
			'qmo_firebase_sa',
			'qmo_ana_site',
			'QMO_FIREBASE_SA_JSON',
		) as $alan ) {
			qrms_assert_contains( $alan, $php, $alan . ' durur' );
		}

		$modul = file_get_contents( QRMS_PLUGIN_DIR . 'modules/qr-chatbot/module.php' );
		qrms_assert_false( false !== strpos( $modul, 'modules/restoran-menu/assets/css/hub.css' ), 'yabancı modülün hub.css\'i yüklenmez' );
		qrms_assert_contains( "array( 'qrms-admin' )", $modul, 'ortak admin.css sonrası yüklenir' );
	}
);

qrms_test(
	'modül lisansta aktif değilken chatbot alt sayfası kaydedilmez',
	function () {
		qrms_module_qr_chatbot_admin_menu();
		qrms_assert_same( array(), $GLOBALS['qrms_test']['submenus'], 'kayıt yok' );
	}
);

qrms_test(
	'Bot Kimliği sayfasında geri bağlantısı, nonce ve Kaydet vardır',
	function () {
		ob_start();
		qmo_chatbot_sayfa_bot_kimligi();
		$html = ob_get_clean();

		qrms_assert_contains( 'qrms-back-link', $html, 'geri bağlantısı' );
		qrms_assert_contains( 'AI Menü Asistanı', $html, 'geri metni' );
		qrms_assert_contains( 'name="gemini_bot_name"', $html, 'bot adı alanı' );
		qrms_assert_contains( 'name="qmo_chatbot_greet_title"', $html, 'karşılama başlığı' );
		qrms_assert_contains( 'name="qmo_chatbot_greet_sub"', $html, 'karşılama alt metni' );
		qrms_assert_contains( 'name="gemini_placeholder_text"', $html, 'placeholder' );
		qrms_assert_contains( 'name="gemini_show_toggle_text"', $html, 'toggle' );
		qrms_assert_contains( 'name="gemini_bot_icon"', $html, 'ikon' );
		qrms_assert_contains( 'qmo_chatbot_nonce', $html, 'nonce' );
		qrms_assert_contains( 'Kaydet', $html, 'Kaydet' );
		qrms_assert_contains( "submit_button( __( 'Değişiklikleri Kaydet', 'qrms' ), 'primary qmo-cb-save-btn', 'qmo_chatbot_kaydet', false )", file_get_contents( QRMS_PLUGIN_DIR . 'modules/qr-chatbot/includes/admin/admin-sayfa.php' ), 'Kaydet düğmesi adı' );
		qrms_assert_false( false !== strpos( $html, 'name="gemini_api_key"' ), 'API anahtarı bu sayfada değil' );
	}
);

qrms_test(
	'Firebase sayfasında güvenlik açıklaması durur, ana site kutusu yoktur',
	function () {
		ob_start();
		qmo_chatbot_sayfa_firebase();
		$html = ob_get_clean();

		qrms_assert_contains( 'name="qmo_branch_id"', $html, 'şube kimliği' );
		qrms_assert_contains( 'name="qmo_firebase_sa"', $html, 'service account' );
		qrms_assert_contains( 'QMO_FIREBASE_SA_JSON', $html, 'wp-config önerisi' );
		qrms_assert_contains( '✗ Henüz yapılandırılmadı', $html, 'uyarı rozeti' );
		qrms_assert_contains( 'action="options.php"', $html, 'options.php' );
		qrms_assert_true( in_array( 'qmo_firebase_grup', $GLOBALS['qrms_test']['settings_fields'], true ), 'settings_fields grubu' );
		qrms_assert_false( false !== strpos( $html, 'Bu site ana site mi?' ), 'ana site kutusu bu sayfada değil' );
	}
);

require_once QRMS_PLUGIN_DIR . 'modules/_qmo-ortak/color-defaults.php';
require_once QRMS_PLUGIN_DIR . 'modules/qr-chatbot/includes/class-ayarlar.php';
require_once QRMS_PLUGIN_DIR . 'modules/qr-chatbot/includes/class-db.php';
require_once QRMS_PLUGIN_DIR . 'modules/qr-chatbot/includes/shortcode-chatbot.php';
require_once QRMS_PLUGIN_DIR . 'modules/_qmo-ortak/assets.php';

qrms_test(
	'üç ana renkten diğerleri türetilir ve yazı zemin üzerinde okunur',
	function () {
		$renkler = qmo_chatbot_renkleri_turetilsin( '#8a2be2', '#f8fafc', '#333333' );

		foreach ( array( 'gemini_header_bg_color', 'gemini_user_msg_color', 'gemini_bot_msg_color', 'gemini_send_btn_bg_color', 'gemini_border_color' ) as $alan ) {
			qrms_assert_true( isset( $renkler[ $alan ] ), $alan . ' türetilir' );
			qrms_assert_true( (bool) sanitize_hex_color( $renkler[ $alan ] ), $alan . ' geçerli renk' );
		}

		qrms_assert_same( '#8a2be2', $renkler['gemini_main_color'], 'ana renk korunur' );
		qrms_assert_same( '#f8fafc', $renkler['gemini_chat_bg_color'], 'zemin korunur' );
		$fark = abs( qmo_chatbot_parlaklik( $renkler['gemini_text_color'] ) - qmo_chatbot_parlaklik( $renkler['gemini_chat_bg_color'] ) );
		qrms_assert_true( $fark >= 0.35, 'yazı zemin üzerinde okunur' );
	}
);

qrms_test(
	'hub anahtarı AJAX ucu yetki ve nonce ister',
	function () {
		$php = file_get_contents( QRMS_PLUGIN_DIR . 'modules/qr-chatbot/includes/ajax-admin.php' );
		qrms_assert_contains( "wp_ajax_qmo_chatbot_toggle", $php, 'toggle eylemi' );
		qrms_assert_contains( "check_ajax_referer( 'qmo_chatbot_toggle'", $php, 'toggle nonce' );
		qrms_assert_contains( "current_user_can( 'manage_options' )", $php, 'yetki' );
		qrms_assert_contains( 'QMO_CHATBOT_OPT_AKTIF', $php, 'aktif option' );
	}
);

qrms_test(
	'sohbet tabloları dbDelta ile indexli kurulur',
	function () {
		$php = file_get_contents( QRMS_PLUGIN_DIR . 'modules/qr-chatbot/includes/class-db.php' );
		qrms_assert_contains( 'qmo_chatbot_mesajlar', $php, 'mesaj tablosu' );
		qrms_assert_contains( 'qmo_chatbot_bilinmeyen', $php, 'bilinmeyen tablosu' );
		qrms_assert_contains( 'dbDelta', $php, 'dbDelta' );
		qrms_assert_contains( 'KEY idx_created', $php, 'tarih index' );
		qrms_assert_contains( 'KEY idx_masa_created', $php, 'masa index' );
		qrms_assert_contains( 'KEY idx_oturum', $php, 'oturum index' );
		qrms_assert_contains( 'UNIQUE KEY idx_soru_norm', $php, 'soru norm unique' );
		qrms_assert_contains( 'KEY idx_resolved_tekrar', $php, 'tekrar index' );
	}
);

qrms_test(
	'asistan kapalıysa ön yüz varlıkları yüklenmez',
	function () {
		update_option( 'qmo_chatbot_aktif', 'no' );
		qrms_assert_false( qmo_chatbot_onyuz_yuklensin_mi(), 'yükleme kapalı' );
		qrms_assert_same( '', qmo_chatbot_shortcode(), 'kısa kod boş' );

		$varlik = file_get_contents( QRMS_PLUGIN_DIR . 'modules/_qmo-ortak/assets.php' );
		qrms_assert_contains( 'qmo_chatbot_onyuz_yuklensin_mi', $varlik, 'içerik tarayıcı atlar' );
		qrms_assert_contains( "'qmo-chatbot' === \$handle", $varlik, 'enqueue da atlar' );
	}
);

qrms_test(
	'chatbot otomatik enjeksiyon varsayılan açık; oturum yokken footer sessiz',
	function () {
		$GLOBALS['qrms_test']['logged_in'] = true;
		unset( $_COOKIE[ QMO_Oturum::COOKIE ] );

		qrms_assert_true( qmo_chatbot_otomatik_goster_mi(), 'varsayılan açık' );
		qrms_assert_true( qmo_chatbot_on_yuz_istegi_mi(), 'normal ön yüz isteği' );
		qrms_assert_false( qmo_chatbot_otomatik_basilmali_mi(), 'oturum yokken otomatik basılmaz' );
		qrms_assert_same( '', qmo_chatbot_html_uret( 'footer' ), 'footer modunda QR uyarısı yok' );
	}
);

qrms_test(
	'otomatik enjeksiyon kapalıyken yalnızca kısa kod çalışır',
	function () {
		update_option( 'qmo_chatbot_auto_inject', 'no' );
		$GLOBALS['qrms_test']['logged_in'] = true;
		$GLOBALS['qrms_test']['options'][ QMO_Oturum::OPT_KEY ] = 'test-hmac-anahtari-sepet-icin-yeterince-uzun';
		$token = QMO_Oturum::token_uret( 'masa-55' );
		$_COOKIE[ QMO_Oturum::COOKIE ] = $token;

		qrms_assert_false( qmo_chatbot_otomatik_goster_mi(), 'anahtar kapalı' );
		qrms_assert_false( qmo_chatbot_otomatik_basilmali_mi(), 'footer atlanır' );
		qrms_assert_contains( 'gemini-shortcode-container', qmo_chatbot_shortcode(), 'elle kısa kod çalışır' );
	}
);

qrms_test(
	'aynı istekte chatbot HTML\'i yalnızca bir kez basılır',
	function () {
		$GLOBALS['qrms_test']['logged_in'] = true;
		$GLOBALS['qrms_test']['options'][ QMO_Oturum::OPT_KEY ] = 'test-hmac-anahtari-sepet-icin-yeterince-uzun';
		$token = QMO_Oturum::token_uret( 'masa-77' );
		$_COOKIE[ QMO_Oturum::COOKIE ] = $token;

		$ilk = qmo_chatbot_shortcode();
		$iki = qmo_chatbot_shortcode();

		qrms_assert_contains( 'gemini-shortcode-container', $ilk, 'ilk kısa kod basar' );
		qrms_assert_same( '', $iki, 'ikinci kısa kod boş' );
		qrms_assert_false( qmo_chatbot_otomatik_basilmali_mi(), 'footer bayrağı görüp atlar' );
	}
);

qrms_test(
	'admin, 404, login ve Elementor önizlemede otomatik enjeksiyon yok',
	function () {
		$GLOBALS['qrms_test']['logged_in'] = true;
		$GLOBALS['qrms_test']['options'][ QMO_Oturum::OPT_KEY ] = 'test-hmac-anahtari-sepet-icin-yeterince-uzun';
		$token = QMO_Oturum::token_uret( 'masa-99' );
		$_COOKIE[ QMO_Oturum::COOKIE ] = $token;

		qrms_assert_true( qmo_chatbot_otomatik_basilmali_mi(), 'normal istekte basılır' );

		$GLOBALS['qrms_test']['is_admin'] = true;
		qrms_assert_false( qmo_chatbot_on_yuz_istegi_mi(), 'admin' );
		$GLOBALS['qrms_test']['is_admin'] = false;

		$GLOBALS['qrms_test']['is_404'] = true;
		qrms_assert_false( qmo_chatbot_on_yuz_istegi_mi(), '404' );
		$GLOBALS['qrms_test']['is_404'] = false;

		$GLOBALS['qrms_test']['is_login'] = true;
		qrms_assert_false( qmo_chatbot_on_yuz_istegi_mi(), 'login' );
		$GLOBALS['qrms_test']['is_login'] = false;

		$_GET['elementor-preview'] = '1';
		qrms_assert_false( qmo_chatbot_on_yuz_istegi_mi(), 'elementor önizleme' );
		unset( $_GET['elementor-preview'] );
	}
);

qrms_test(
	'Görünürlük sayfasında otomatik gösterim anahtarı vardır',
	function () {
		ob_start();
		qmo_chatbot_sayfa_gorunurluk();
		$html = ob_get_clean();

		qrms_assert_contains( 'name="qmo_chatbot_auto_inject"', $html, 'form alanı' );
		qrms_assert_contains( 'Asistanı otomatik göster', $html, 'etiket' );
		qrms_assert_contains( 'AI Menü Asistanını sitenizde otomatik olarak müşterilerinize gösterin.', $html, 'açıklama' );

		$boot = file_get_contents( QRMS_PLUGIN_DIR . 'modules/qr-chatbot/chatbot.php' );
		qrms_assert_contains( "add_action( 'wp_footer', 'qmo_chatbot_footer_bas'", $boot, 'footer kancası' );
		qrms_assert_contains( 'qmo_chatbot_istekte_basildi', file_get_contents( QRMS_PLUGIN_DIR . 'modules/qr-chatbot/includes/shortcode-chatbot.php' ), 'çift basım bayrağı' );
	}
);

qrms_test(
	'Görünüm ve Bot Kimliği Türkçe etiket kullanır, eski name durur',
	function () {
		$kimlik  = file_get_contents( QRMS_PLUGIN_DIR . 'modules/qr-chatbot/includes/admin/admin-sayfa.php' );
		$gorunum = file_get_contents( QRMS_PLUGIN_DIR . 'modules/qr-chatbot/includes/admin/sayfa-gorunum.php' );

		qrms_assert_contains( 'Mesaj Kutusu İpucu', $kimlik, 'ipucu etiketi' );
		qrms_assert_contains( 'Açma butonu yazısı', $gorunum, 'açma butonu' );
		qrms_assert_contains( 'qmo_chatbot_option_ac_kapa', $kimlik, 'option aç/kapa yardımcısı' );
		qrms_assert_contains( 'Kapalı halde ikonun yanında asistan adı görünsün.', $gorunum, 'ikon etiketi' );
		qrms_assert_contains( "qmo_chatbot_option_ac_kapa( 'gemini_show_toggle_text'", $gorunum, 'ikon etiketi alanı' );
		qrms_assert_contains( 'Köşe yumuşaklığı', $gorunum, 'köşe' );
		qrms_assert_contains( 'name="gemini_icon_size"', $gorunum, 'eski boyut alanı' );
		qrms_assert_contains( 'name="gemini_border_radius"', $gorunum, 'eski köşe alanı' );
		qrms_assert_contains( "'gemini_header_bg_color'", $gorunum, 'gelişmiş renk name' );
		qrms_assert_contains( 'data-color-key', $gorunum, 'renk alan name döngüsü' );
		qrms_assert_false( false !== strpos( $gorunum, 'Toggle' ), 'Toggle yok' );
		qrms_assert_false( false !== strpos( $gorunum, 'border radius' ), 'border radius yok' );
		qrms_assert_contains( 'Hazır Şablonlar', $gorunum, 'şablonlar' );
		qrms_assert_contains( 'qmo_renk_sablonlari', $gorunum, 'mevcut şablon kaynağı' );
		$sablon = file_get_contents( QRMS_PLUGIN_DIR . 'modules/_qmo-ortak/color-defaults.php' );
		qrms_assert_contains( 'Royal Violet & Gold', $sablon, 'royal' );
		qrms_assert_contains( 'Emerald Noir', $sablon, 'emerald' );
		qrms_assert_contains( 'Rose Blush', $sablon, 'rose' );
		qrms_assert_contains( 'Dark Mode', $sablon, 'dark' );
		qrms_assert_contains( 'Gelişmiş renk ayarları', $gorunum, 'gelişmiş' );
		qrms_assert_contains( 'qmo_chatbot_welcome_btn', $gorunum, 'karşılama butonu alanı' );
		qrms_assert_contains( "'qmo_chatbot_welcome_btn'", file_get_contents( QRMS_PLUGIN_DIR . 'modules/qr-chatbot/includes/class-ayarlar.php' ), 'karşılama varsayılanı' );
		qrms_assert_contains( 'Yukarı-aşağı süzülme', $gorunum, 'süzülme hareketi' );
		qrms_assert_contains( 'gemini-chat-overlay', $kimlik, 'önizleme penceresi ön yüz sınıfları' );
		qrms_assert_contains( 'gemini-chat-toggle-btn', $kimlik, 'önizleme ikonu ön yüz sınıfı' );
		qrms_assert_contains( 'qmo_chatbot_ikon_svg', $kimlik, 'ortak ikon kaynağı' );

		$ikonlar = file_get_contents( QRMS_PLUGIN_DIR . 'modules/qr-chatbot/includes/class-ayarlar.php' );
		qrms_assert_contains( 'viewBox="0 0 24 24"', $ikonlar, '24 viewBox' );
		qrms_assert_contains( 'stroke="currentColor"', $ikonlar, 'currentColor stroke' );
		qrms_assert_contains( "function qmo_chatbot_ikon_svg", $ikonlar, 'ortak svg fonksiyonu' );

		$css = file_get_contents( QRMS_PLUGIN_DIR . 'modules/qr-chatbot/assets/css/chatbot.css' );
		qrms_assert_contains( 'gm-attn-float', $css, 'süzülme animasyonu' );
		qrms_assert_contains( 'prefers-reduced-motion', $css, 'hareket azaltma' );
		qrms_assert_contains( '.gm-attn-core', $css, 'rozet kaymasın diye çekirdek' );

		$js = file_get_contents( QRMS_PLUGIN_DIR . 'modules/qr-chatbot/assets/js/admin-chatbot.js' );
		qrms_assert_contains( 'function render()', $js, 'tek render' );
		qrms_assert_contains( '--gm-header-bg', $js, 'ön yüz CSS değişkeni' );

		$mod = file_get_contents( QRMS_PLUGIN_DIR . 'modules/qr-chatbot/module.php' );
		qrms_assert_contains( 'qmo-chatbot-front', $mod, 'ön yüz CSS kuyruğu' );
	}
);

/* ---------------------------------------------------------------------------
 * 9. QR Analiz — hub + kategori alt sayfaları + eski adresin yönlendirmesi
 * ------------------------------------------------------------------------ */

// Dosyalar dosya kapsamında yalnızca fonksiyon ve sabit tanımlar; stub
// ortamında yan etkisiz yüklenir.


/* P2 çeviri testleri (birleşme sonrası taşındı) */

echo "\nQR Çeviri (P0 köprü / chatbot)\n";

require_once QRMS_PLUGIN_DIR . 'modules/qr-ceviri/includes/ui-stringler.php';
require_once QRMS_PLUGIN_DIR . 'modules/qr-ceviri/includes/fiyat.php';
require_once QRMS_PLUGIN_DIR . 'modules/yorum-feedback/includes/settings.php';
require_once QRMS_PLUGIN_DIR . 'modules/qr-ceviri/includes/veri-kaynaklar.php';
require_once QRMS_PLUGIN_DIR . 'modules/qr-ceviri/includes/kaynaklar.php';

qrms_test(
	'chat kaynak metinleri katalogda; Garson/Hesap tek satır',
	function () {
		$metinler = rma_ceviri_modul_stringleri( 'chat' );
		$beklenen = array(
			'Asistanı kullanmak için masanızdaki QR kodu okutun.',
			'Çevrimiçi',
			'Kapat',
			'Gönder',
			'Çağrı butonlarını kullanmak için masanızdaki QR kodu okutun.',
			'Garson Çağır',
			'Hesap İste',
			'Garson çağrınız iletildi.',
			'Hesap talebiniz iletildi.',
			'İstek iletilemedi, lütfen tekrar deneyin.',
			'Bağlantı hatası oluştu.',
			'Yazıyor...',
			'Siparişiniz iletilemedi, lütfen garsona bildirin.',
			'Oturum süreniz doldu. Devam etmek için masadaki QR kodu tekrar okutun.',
			'Bu oturum için mesaj limitine ulaştınız.',
			'Güvenlik doğrulaması başarısız. Lütfen sayfayı yenileyin.',
			'Geçersiz sipariş',
			'Sipariş iletilemedi, lütfen garsona bildirin.',
			'Çağrı sistemi şu anda kullanılamıyor.',
			'Çağrınız iletildi, lütfen bekleyin.',
			'İletildi',
			'Geçersiz istek',
			'Çağrı iletilemedi, lütfen tekrar deneyin.',
			'Talep alındı.',
			'Çok hızlı soru gönderiyorsunuz. Lütfen biraz bekleyin.',
			'Bu konuda yardımcı olamam.',
		);

		foreach ( $beklenen as $metin ) {
			qrms_assert_same(
				$metin,
				$metinler[ rma_ceviri_ui_anahtari( $metin ) ],
				$metin
			);
		}
	}
);

qrms_test(
	'shortcode ve HFB yedekleri aynı chat anahtarını kullanır',
	function () {
		$bot = file_get_contents( QRMS_PLUGIN_DIR . 'modules/qr-chatbot/includes/shortcode-chatbot.php' );
		$btn = file_get_contents( QRMS_PLUGIN_DIR . 'modules/qr-chatbot/includes/shortcode-buttons.php' );
		$hfb = file_get_contents( QRMS_PLUGIN_DIR . 'modules/header-footer-builder/includes/trait-frontend.php' );

		qrms_assert_contains( "qmo_ceviri_chat( __( 'Çevrimiçi', 'qrms' ) )", $bot, 'Çevrimiçi' );
		qrms_assert_contains( "qmo_ceviri_chat( __( 'Kapat', 'qrms' ) )", $bot, 'Kapat' );
		qrms_assert_false( (bool) preg_match( "/esc_attr_e\(\s*'Kapat'/", $bot ), 'teaser Kapat esc_attr_e kalmadı' );
		qrms_assert_contains( "qmo_ceviri_chat( __( 'Gönder', 'qrms' ) )", $bot, 'Gönder' );
		qrms_assert_contains( "rma_ceviri_option( 'gemini_bot_name'", $bot, 'bot adı option' );
		qrms_assert_contains( "rma_ceviri_option( 'gemini_placeholder_text'", $bot, 'placeholder option' );
		qrms_assert_contains( "rma_ceviri_option( 'qmo_chatbot_greet_title'", $bot, 'karşılama başlık option' );
		qrms_assert_contains( "rma_ceviri_option( 'qmo_chatbot_greet_sub'", $bot, 'karşılama alt metin option' );
		qrms_assert_contains( "qmo_ceviri_chat( __( 'Garson Çağır', 'qrms' ) )", $btn, 'shortcode Garson' );
		qrms_assert_contains( "qmo_ceviri_chat( __( 'Hesap İste', 'qrms' ) )", $btn, 'shortcode Hesap' );
		qrms_assert_contains( "qmo_ceviri_chat( \$garson_yedek )", $hfb, 'HFB aynı köprü' );
		qrms_assert_contains( "__( 'Garson Çağır', 'qrms' )", $hfb, 'HFB aynı Türkçe' );
		qrms_assert_contains( "__( 'Hesap İste', 'qrms' )", $hfb, 'HFB aynı Hesap' );
	}
);

qrms_test(
	'JS localize yedeği korur; Bağlantı hatası tek anahtar',
	function () {
		$assets = file_get_contents( QRMS_PLUGIN_DIR . 'modules/_qmo-ortak/assets.php' );
		$chat   = file_get_contents( QRMS_PLUGIN_DIR . 'modules/qr-chatbot/chatbot.php' );
		$btnjs  = file_get_contents( QRMS_PLUGIN_DIR . 'modules/qr-chatbot/assets/js/buttons.js' );
		$botjs  = file_get_contents( QRMS_PLUGIN_DIR . 'modules/qr-chatbot/assets/js/chatbot.js' );
		$sepet  = file_get_contents( QRMS_PLUGIN_DIR . 'modules/qr-chatbot/assets/js/sepet.js' );

		qrms_assert_contains( 'qmo_chat_js_metinleri', $assets, 'localize köprüsü' );
		qrms_assert_contains( "array( 'qmo-chatbot', 'qmo-buttons' )", $assets, 'yalnız chat/buton handle' );
		qrms_assert_false(
			(bool) preg_match( "/in_array\(\s*\\\$handle,\s*array\([^)]*qmo-sepet/", $assets ),
			'sepet qmoData\'da yok'
		);
		qrms_assert_contains( "'baglantiHatasi'", $chat, 'tek PHP anahtarı' );
		qrms_assert_contains( "metin( 'baglantiHatasi', 'Bağlantı hatası oluştu.' )", $btnjs, 'buttons yedek' );
		qrms_assert_contains( "metin( 'baglantiHatasi', 'Bağlantı hatası oluştu.' )", $botjs, 'chatbot yedek' );
		qrms_assert_contains( "metin( 'yaziyor', 'Yazıyor...' )", $botjs, 'Yazıyor yedek' );
		qrms_assert_contains( "metin( 'siparisIletilemedi'", $botjs, 'sipariş yedek' );
		qrms_assert_false( (bool) preg_match( '/qmoData\.i18n|baglantiHatasi/', $sepet ), 'sepet.js qmoData kullanmaz' );
	}
);

qrms_test(
	'AJAX/REST ziyaretçi mesajları chat köprüsünden geçer; oturum metni tek',
	function () {
		$help  = file_get_contents( QRMS_PLUGIN_DIR . 'modules/_qmo-ortak/helpers.php' );
		$ajax  = file_get_contents( QRMS_PLUGIN_DIR . 'modules/qr-chatbot/includes/ajax-chat.php' );
		$rest  = file_get_contents( QRMS_PLUGIN_DIR . 'modules/qr-chatbot/rest-order.php' );
		$cagri = file_get_contents( QRMS_PLUGIN_DIR . 'modules/qr-chatbot/ajax-waiter-bill.php' );
		$dil   = file_get_contents( QRMS_PLUGIN_DIR . 'modules/qr-ceviri/includes/dil.php' );

		qrms_assert_contains( 'function qmo_ceviri_chat', $help, 'köprü yardımcı' );
		qrms_assert_contains( "qmo_ceviri_chat( __( 'Oturum süreniz doldu. Devam etmek için masadaki QR kodu tekrar okutun.', 'qrms' ) )", $help, 'helpers oturum' );
		qrms_assert_contains( "qmo_ceviri_chat( __( 'Oturum süreniz doldu. Devam etmek için masadaki QR kodu tekrar okutun.', 'qrms' ) )", $rest, 'REST aynı oturum metni' );
		qrms_assert_false( (bool) preg_match( '/Masadaki QR kodu tekrar okutun\./', $rest ), 'eski REST oturum metni kalmadı' );
		qrms_assert_contains( "qmo_ceviri_chat( __( 'Asistan şu anda yanıt veremiyor, lütfen tekrar deneyin.', 'qrms' ) )", $ajax, 'asistan' );
		qrms_assert_contains( "qmo_ceviri_chat( __( 'Bağlantı hatası oluştu.', 'qrms' ) )", $ajax, 'bağlantı ziyaretçi' );
		qrms_assert_contains( "qmo_log( 'Gemini API anahtarı boş.' )", $ajax, 'API anahtarı log' );
		qrms_assert_false( (bool) preg_match( '/Ayarlar sayfasından API anahtarını/', $ajax ), 'admin API metni ziyaretçiye gitmez' );
		qrms_assert_false( (bool) preg_match( '/Yanıt alınamadı, sebep:/', $ajax ), 'finishReason ziyaretçiye gitmez' );
		qrms_assert_contains( "qmo_ceviri_chat( __( 'Geçersiz sipariş', 'qrms' ) )", $rest, 'geçersiz sipariş' );
		qrms_assert_contains( "qmo_ceviri_chat( __( 'Çağrı sistemi şu anda kullanılamıyor.', 'qrms' ) )", $cagri, 'çağrı sistemi' );
		qrms_assert_contains( "qmo_ceviri_chat( __( 'İletildi', 'qrms' ) )", $cagri, 'İletildi' );
		qrms_assert_contains( "qmo_ceviri_chat( __( 'Geçersiz istek', 'qrms' ) )", $cagri, 'geçersiz istek' );
		qrms_assert_contains( "qmo_ceviri_chat( __( 'Çağrı iletilemedi, lütfen tekrar deneyin.', 'qrms' ) )", $cagri, 'çağrı iletilemedi' );
		qrms_assert_contains( "qmo_ceviri_chat( __( 'Talep alındı.', 'qrms' ) )", $cagri, 'talep alındı' );
		qrms_assert_contains( "\$_REQUEST['lang']", $dil, 'AJAX lang parametresi' );
		qrms_assert_contains( 'admin-ajax.php', $dil, 'cookie admin-ajax notu' );
		qrms_assert_false( (bool) preg_match( '/HTTP_ACCEPT_LANGUAGE/', $dil ), 'AJAX Accept-Language yok' );
	}
);

qrms_test(
	'GÜVENLİK: sipariş kalemleri menüye karşı sunucuda doğrulanır',
	function () {
		$rest = file_get_contents( QRMS_PLUGIN_DIR . 'modules/qr-chatbot/rest-order.php' );

		// urunAdi istemciden gelir ve uca doğrudan POST atılabilir; menüde
		// karşılığı olmayan serbest metin mutfak fişine düşmemeli.
		qrms_assert_contains( 'function qmo_siparis_kalem_coz', $rest, 'kalem çözümleyici var' );
		qrms_assert_contains( "'post_status'            => 'publish'", $rest, 'yalnızca yayınlanmış ürün' );
		qrms_assert_contains( '$urun = qmo_siparis_kalem_coz( $it )', $rest, 'sipariş akışı çözümleyiciyi çağırır' );

		// Fişe yazılan ad sunucudan okunur, istemciden değil.
		qrms_assert_contains( 'get_the_title( $id )', $rest, 'ad sunucudan okunur' );
		qrms_assert_contains( '$ad      = $urun[\'ad\']', $rest, 'çözülen ad kaleme yazılır' );

		// Çözülemeyen kalem siparişin tamamını reddetmeli — sessizce
		// düşürmek müşteriye eksik sipariş verilmesine yol açar.
		qrms_assert_contains( '$cozulmedi = true', $rest, 'çözülemeyen kalem işaretlenir' );
		qrms_assert_contains( 'Menüde bulunmayan bir ürün var', $rest, 'sipariş reddedilir' );

		// Porsiyon eki uydurulamamalı: ürünün gerçek listesine karşı doğrulanır.
		qrms_assert_contains( 'RMA_Porsiyon::gosterim_listesi( $id )', $rest, 'porsiyon doğrulanır' );
	}
);

qrms_test(
	'qmo_ceviri_chat çeviri yoksa Türkçe döner; fetch çerez gönderir',
	function () {
		qrms_assert_same(
			'Çevrimiçi',
			qmo_ceviri_chat( 'Çevrimiçi' ),
			'tablo yokken Türkçe'
		);

		$shared = file_get_contents( QRMS_PLUGIN_DIR . 'modules/qr-chatbot/assets/js/qmo-chatbot-shared.js' );
		qrms_assert_contains( "credentials: 'same-origin'", $shared, 'ortak fetch cookie' );
	}
);

echo "\nQR Çeviri (P0 köprü / sepet)\n";

qrms_test(
	'cart kaynak metinleri katalogda; eski sepet-CSV yasağı kalktı',
	function () {
		$ui      = file_get_contents( QRMS_PLUGIN_DIR . 'modules/qr-ceviri/includes/ui-stringler.php' );
		$metinler = rma_ceviri_modul_stringleri( 'cart' );
		$beklenen = array(
			'Sepet',
			'Sepetiniz',
			'Toplam',
			'Siparişi Gönder',
			'Sepetiniz boş',
			'Ürün notu (isteğe bağlı)…',
			'Sepete eklendi',
			'Siparişiniz mutfağa iletildi ✓',
			'Gönderilemedi, tekrar deneyin',
			'Ödeme TL üzerinden alınır.',
			'Sepeti aç',
			'Sil',
			'Kapat',
			'Siparişiniz alındı',
			'Garson onayladığında mutfakta hazırlanmaya başlar.',
			'Menüye dön',
			'Siparişlerim',
		);

		foreach ( $beklenen as $metin ) {
			qrms_assert_same(
				$metin,
				$metinler[ rma_ceviri_ui_anahtari( $metin ) ],
				$metin
			);
		}

		qrms_assert_false(
			(bool) preg_match( '/CSV\'de hiçbir zaman eşleşmeyen satırlar/', $ui ),
			'eski sepet yasağı yorumu kalktı'
		);
		qrms_assert_contains( 'item_type=cart', $ui, 'yeni cart notu' );
	}
);

qrms_test(
	'sepet PHP iskeleti cart köprüsüyle sarılı; aria eksikleri de sarıldı',
	function () {
		$php = file_get_contents( QRMS_PLUGIN_DIR . 'modules/qr-chatbot/includes/shortcode-sepet.php' );

		qrms_assert_contains( "qmo_ceviri_cart( __( 'Sepeti aç', 'qrms' ) )", $php, 'Sepeti aç aria' );
		qrms_assert_contains( "qmo_ceviri_cart( __( 'Sepet', 'qrms' ) )", $php, 'Sepet' );
		qrms_assert_contains( "qmo_ceviri_cart( __( 'Sepetiniz', 'qrms' ) )", $php, 'Sepetiniz' );
		qrms_assert_contains( "qmo_ceviri_cart( __( 'Kapat', 'qrms' ) )", $php, 'Kapat aria' );
		qrms_assert_contains( "qmo_ceviri_cart( __( 'Toplam', 'qrms' ) )", $php, 'Toplam' );
		qrms_assert_contains( "qmo_ceviri_cart( __( 'Siparişi Gönder', 'qrms' ) )", $php, 'Siparişi Gönder' );
		qrms_assert_false( (bool) preg_match( '/aria-label="Sepeti aç"/', $php ), 'sabit Sepeti aç kalmadı' );
		qrms_assert_false( (bool) preg_match( '/aria-label="Sil"/', $php ), 'PHP\'de sabit Sil yok' );
	}
);

qrms_test(
	'sepet.js iç tablo yedek kalır; localize tüm dilleri taşır',
	function () {
		$js   = file_get_contents( QRMS_PLUGIN_DIR . 'modules/qr-chatbot/assets/js/sepet.js' );
		$php  = file_get_contents( QRMS_PLUGIN_DIR . 'modules/qr-chatbot/includes/shortcode-sepet.php' );
		$help = file_get_contents( QRMS_PLUGIN_DIR . 'modules/_qmo-ortak/helpers.php' );

		qrms_assert_contains( "var TXT = {", $js, 'iç tablo durur' );
		qrms_assert_contains( "sepet: 'Cart'", $js, 'EN yedek' );
		qrms_assert_contains( "sepet: 'Warenkorb'", $js, 'DE yedek' );
		qrms_assert_contains( "sepet: 'السلة'", $js, 'AR yedek' );
		qrms_assert_contains( "function metin( anahtar, yedek )", $js, 'metin köprüsü' );
		qrms_assert_contains( 'qmoSepet.i18n', $js, 'localize okur' );
		qrms_assert_contains( "T( 'sil' )", $js, 'Sil aria T()' );
		qrms_assert_contains( "T( 'ac' )", $js, 'Sepeti aç T()' );
		qrms_assert_false( (bool) preg_match( "/aria-label',\s*'Sil'/", $js ), 'sabit Sil kalmadı' );
		qrms_assert_contains( 'qmo_ceviri_cart_js_metinleri', $php, 'localize tüm diller' );
		qrms_assert_contains( "'i18n'", $php, 'qmoSepet.i18n' );
		qrms_assert_contains( "cache'lenebilir", $php, 'cache gerekçesi shortcode' );
		qrms_assert_contains( 'function qmo_ceviri_cart', $help, 'PHP köprü' );
		qrms_assert_contains( 'function qmo_ceviri_cart_js_metinleri', $help, 'JS tablo' );
		qrms_assert_contains( 'tam sayfa cache', $help, 'cache gerekçesi helper' );
		qrms_assert_contains( 'rma_translate_field', $help, 'yalnız tablo satırı' );
	}
);

qrms_test(
	'qmo_ceviri_cart çeviri yoksa Türkçe; boş tablo localize\'i boş bırakır',
	function () {
		qrms_assert_same( 'Sepet', qmo_ceviri_cart( 'Sepet' ), 'tablo yokken Türkçe' );
		qrms_assert_same( 'Sepeti aç', qmo_ceviri_cart( 'Sepeti aç' ), 'aria Türkçe' );

		$i18n = qmo_ceviri_cart_js_metinleri();
		qrms_assert_true( is_array( $i18n ), 'i18n dizi' );
		qrms_assert_same( array(), $i18n, 'tablo boşken iç tablo yedek' );

		$anahtarlar = qmo_ceviri_cart_anahtarlari();
		qrms_assert_same( 'Ödeme TL üzerinden alınır.', $anahtarlar['tl'], 'TL metni olduğu gibi' );
		qrms_assert_same( 'Sepeti aç', $anahtarlar['ac'], 'denetim aria' );
		qrms_assert_same( 'Sil', $anahtarlar['sil'], 'denetim Sil' );
	}
);

echo "\nQR Çeviri (P0 köprü / yorum-feedback 7-1)\n";

qrms_test(
	'çağrı JS sunucu msg gövdesini okur; hız sınırı chat köprüsünde',
	function () {
		$js    = file_get_contents( QRMS_PLUGIN_DIR . 'modules/qr-chatbot/assets/js/buttons.js' );
		$ayar  = file_get_contents( QRMS_PLUGIN_DIR . 'modules/qr-chatbot/includes/class-ayarlar.php' );

		qrms_assert_contains( 'yanit.data.msg', $js, 'msg alanı' );
		qrms_assert_contains(
			"qmo_ceviri_chat( __( 'Çok hızlı soru gönderiyorsunuz. Lütfen biraz bekleyin.', 'qrms' ) )",
			$ayar,
			'hız sınırı'
		);
	}
);

/* -------------------------------------------------------------------------
 * Davranışsal testler — statik string doğrulaması değil, gerçek çağrı.
 * ---------------------------------------------------------------------- */

echo "\nQR Chatbot — davranışsal testler (hız sınırı, bilemedi, etiket doğrulama)\n";

require_once QRMS_PLUGIN_DIR . 'modules/qr-chatbot/includes/ajax-chat.php';

qrms_test(
	'qmo_sayac_arttir() sıralı ve doğru artar; qmo_hiz_siniri() ilk istekte true, pencerede sonrakinde false döner',
	function () {
		$k = 'qmo_test_sayac_' . uniqid();
		qrms_assert_same( 1, qmo_sayac_arttir( $k, 60 ), 'ilk çağrı 1 döner' );
		qrms_assert_same( 2, qmo_sayac_arttir( $k, 60 ), 'ikinci çağrı 2 döner' );
		qrms_assert_same( 3, qmo_sayac_arttir( $k, 60 ), 'üçüncü çağrı 3 döner' );

		qrms_assert_true( qmo_hiz_siniri( 'test_eylem', 'masa-1', 60 ), 'pencerede ilk istek izinli' );
		qrms_assert_false( qmo_hiz_siniri( 'test_eylem', 'masa-1', 60 ), 'aynı pencerede ikinci istek reddedilir' );
		qrms_assert_true( qmo_hiz_siniri( 'test_eylem', 'masa-2', 60 ), 'farklı masa ayrı anahtar kullanır' );
	}
);

qrms_test(
	'qmo_chatbot_sinir_kontrol() dakikalık limiti aştığında 429/limit döner, altındayken dönmez',
	function () {
		update_option( 'qmo_chatbot_rate_per_min', 2 );
		update_option( 'qmo_chatbot_daily_limit', 0 );
		$sess = array( 'masa' => 'masa-9', 'issued' => 1000 );

		$GLOBALS['qrms_test']['json'] = null;
		qmo_chatbot_sinir_kontrol( $sess );
		qrms_assert_true( null === $GLOBALS['qrms_test']['json'], '1. istek limit altında, hata yok' );

		$GLOBALS['qrms_test']['json'] = null;
		qmo_chatbot_sinir_kontrol( $sess );
		qrms_assert_true( null === $GLOBALS['qrms_test']['json'], '2. istek hâlâ limit altında (tam sınırda)' );

		$GLOBALS['qrms_test']['json'] = null;
		qmo_chatbot_sinir_kontrol( $sess );
		qrms_assert_true( is_array( $GLOBALS['qrms_test']['json'] ), '3. istek limiti aşar' );
		qrms_assert_same( 'limit', $GLOBALS['qrms_test']['json']['data']['kod'], 'hata kodu limit' );
	}
);

qrms_test(
	'qmo_chatbot_bilemedi_mi() [BILEMEDI] etiketini ve ipucu ifadelerini yakalar, kurtarma cümlesini yanlış pozitif saymaz',
	function () {
		qrms_assert_true( qmo_chatbot_bilemedi_mi( '[BILEMEDI] Bu konuda bilgim yok.' ), 'etiket doğrudan yakalanır' );
		qrms_assert_true( qmo_chatbot_bilemedi_mi( 'Üzgünüm, bilmiyorum.' ), 'düz ipucu yakalanır' );
		qrms_assert_true( qmo_chatbot_bilemedi_mi( 'Ne yazık ki bulamadım.' ), 'bulamadım tek başına bilemedi sayılır' );

		qrms_assert_false(
			qmo_chatbot_bilemedi_mi( 'Tam olarak onu bulamadım ama benzeri olan Lahmacun\'u önerebilirim.' ),
			'bulamadım + ama + öneri → yanlış pozitif olmamalı'
		);
		qrms_assert_false( qmo_chatbot_bilemedi_mi( 'Elbette, size yardımcı olabilirim!' ), 'normal cevap bilemedi değildir' );
	}
);

qrms_test(
	'qmo_chat_dogrulanmamis_etiketleri_temizle() onay/istek sinyali olmayan turda kontrol etiketlerini kaldırır',
	function () {
		$siparis_bloku = '[SIPARIS][{"urunAdi":"Lahmacun","adet":1,"not":""}][/SIPARIS] Afiyet olsun!';

		qrms_assert_true(
			false === strpos( qmo_chat_dogrulanmamis_etiketleri_temizle( $siparis_bloku, 'menüde ne var?' ), '[SIPARIS]' ),
			'onay sinyali yoksa [SIPARIS] bloğu kaldırılır'
		);
		qrms_assert_true(
			false !== strpos( qmo_chat_dogrulanmamis_etiketleri_temizle( $siparis_bloku, 'evet onaylıyorum' ), '[SIPARIS]' ),
			'onay sinyali varsa [SIPARIS] bloğu korunur'
		);
		qrms_assert_true(
			false !== strpos( qmo_chat_dogrulanmamis_etiketleri_temizle( $siparis_bloku, 'yes please' ), '[SIPARIS]' ),
			'İngilizce onay sinyali de kabul edilir'
		);

		qrms_assert_same(
			' Hemen geliyorum.',
			qmo_chat_dogrulanmamis_etiketleri_temizle( '[CALL_WAITER] Hemen geliyorum.', 'menü nedir' ),
			'garson sinyali yoksa [CALL_WAITER] kaldırılır'
		);
		qrms_assert_contains(
			'[CALL_WAITER]',
			qmo_chat_dogrulanmamis_etiketleri_temizle( '[CALL_WAITER] Hemen geliyorum.', 'garson bakar mısınız' ),
			'garson sinyali varsa [CALL_WAITER] korunur'
		);

		qrms_assert_same(
			' Hemen getiriyorum.',
			qmo_chat_dogrulanmamis_etiketleri_temizle( '[CALL_BILL] Hemen getiriyorum.', 'menü nedir' ),
			'hesap sinyali yoksa [CALL_BILL] kaldırılır'
		);
	}
);

echo "\nQR Chatbot — Canlı Sohbetler (admin devralma)\n";

qrms_test(
	'canlı sohbet tabloları ve metodları class-db.php\'de tanımlı, şema sürümü bump edilmiş',
	function () {
		$php = file_get_contents( QRMS_PLUGIN_DIR . 'modules/qr-chatbot/includes/class-db.php' );

		qrms_assert_contains( "const SURUM = '1.3.2'", $php, 'şema sürümü bump edildi' );
		qrms_assert_contains( 'idx_event_time', $php, 'recommendation events retention indeksi' );
		qrms_assert_contains( 'qmo_chatbot_recommendation_events', $php, 'Phase 4 recommendation events tablosu' );
		qrms_assert_contains( 'qmo_chatbot_canli', $php, 'canlı tablosu' );
		qrms_assert_contains( 'qmo_chatbot_personel_mesaj', $php, 'personel mesaj tablosu' );
		qrms_assert_contains( 'UNIQUE KEY idx_oturum', $php, 'oturum başına tek satır' );
		qrms_assert_contains( 'function canli_guncelle', $php, 'canli_guncelle metodu' );
		qrms_assert_contains( 'ON DUPLICATE KEY UPDATE', $php, 'atomik upsert' );
		qrms_assert_contains( 'function canli_liste', $php, 'canli_liste metodu' );
		qrms_assert_contains( 'function canli_kapat', $php, 'canli_kapat metodu' );
		qrms_assert_contains( 'function personel_mesaj_yaz', $php, 'personel_mesaj_yaz metodu' );
		qrms_assert_contains( 'function personel_mesajlari_al', $php, 'personel_mesajlari_al metodu' );
		qrms_assert_contains( "durum = 'kapatildi'", $php, 'eski_sil kapatılmış oturumları da temizler' );
	}
);

qrms_test(
	'ajax-chat.php eskalasyon sonrası canlı takibi günceller',
	function () {
		$php = file_get_contents( QRMS_PLUGIN_DIR . 'modules/qr-chatbot/includes/ajax-chat.php' );

		qrms_assert_contains( 'qmo_chatbot_canli_takip_guncelle( $sess, $message, $cevap )', $php, 'çağrı noktası' );
		qrms_assert_true(
			strpos( $php, 'qmo_chat_eskalasyon_uygula( $cevap )' ) < strpos( $php, 'qmo_chatbot_canli_takip_guncelle( $sess, $message, $cevap )' ),
			'eskalasyon uygulandıktan SONRA takip güncellenir ([ESCALATE] etiketi hâlâ mevcut olmalı)'
		);
		qrms_assert_contains( "strpos( (string) \$cevap, '[ESCALATE]' )", $php, 'eskalasyon bayrağı etiketten türetilir' );
	}
);

qrms_test(
	'canlı sohbet AJAX uçları yetki + nonce ister; müşteri yoklama ucu oturum_id\'yi istemciden almaz',
	function () {
		$php = file_get_contents( QRMS_PLUGIN_DIR . 'modules/qr-chatbot/ajax-canli-sohbet.php' );

		foreach ( array( 'qmo_chatbot_canli_liste', 'qmo_chatbot_canli_yazisma', 'qmo_chatbot_canli_mesaj_gonder', 'qmo_chatbot_canli_kapat' ) as $action ) {
			qrms_assert_contains( "wp_ajax_{$action}", $php, $action . ' kayıtlı' );
		}
		qrms_assert_contains( "wp_ajax_nopriv_qmo_chatbot_personel_yokla", $php, 'müşteri ucu nopriv' );
		qrms_assert_contains( "check_ajax_referer( 'qmo_chatbot_canli'", $php, 'yönetim nonce kontrolü' );
		qrms_assert_contains( "current_user_can( 'manage_options' )", $php, 'yönetim yetki kontrolü' );
		qrms_assert_contains( 'qmo_oturum_zorla()', $php, 'müşteri ucu oturum doğrular' );
		qrms_assert_false(
			(bool) preg_match( '/function qmo_ajax_personel_yokla.*?\$_POST\[.oturum_id.\]/s', $php ),
			'müşteri ucu $_POST[oturum_id] okumaz — sunucuda türetilir'
		);
		qrms_assert_contains( 'qmo_chatbot_ziyaretci_anahtar( $sess )', $php, 'oturum_id sunucuda türetilir' );

		qrms_assert_true(
			file_exists( QRMS_PLUGIN_DIR . 'modules/qr-chatbot/chatbot.php' ) &&
			false !== strpos( file_get_contents( QRMS_PLUGIN_DIR . 'modules/qr-chatbot/chatbot.php' ), "ajax-canli-sohbet.php" ),
			'chatbot.php dosyayı require eder'
		);
	}
);

qrms_test(
	'Canlı Sohbetler alt sayfası hub\'a kayıtlı, admin JS ilgili sayfada kuyruğa alınır',
	function () {
		$admin  = file_get_contents( QRMS_PLUGIN_DIR . 'modules/qr-chatbot/includes/admin/admin-sayfa.php' );
		$modul  = file_get_contents( QRMS_PLUGIN_DIR . 'modules/qr-chatbot/module.php' );
		$sayfa  = file_get_contents( QRMS_PLUGIN_DIR . 'modules/qr-chatbot/includes/admin/sayfa-canli-sohbet.php' );

		qrms_assert_contains( "'qrms-chatbot-canli'", $admin, 'sayfa slug\'ı hub dizisinde' );
		qrms_assert_contains( 'qmo_chatbot_sayfa_canli', $admin, 'render fonksiyonu eşleşir' );
		qrms_assert_contains( "'qrms-chatbot-canli' === \$page", $modul, 'JS yalnızca bu sayfada kuyruğa alınır' );
		qrms_assert_contains( 'admin-canli-sohbet.js', $modul, 'JS dosyası enqueue edilir' );
		qrms_assert_contains( "current_user_can( 'manage_options' )", $sayfa, 'sayfa yetki kontrolü' );
		qrms_assert_contains( "wp_create_nonce( 'qmo_chatbot_canli' )", $sayfa, 'nonce sayfada basılır' );
	}
);

qrms_test(
	'GÜVENLİK: Firebase ve Gemini sırları autoload dışında tutulur',
	function () {
		$help  = file_get_contents( QRMS_PLUGIN_DIR . 'modules/_qmo-ortak/helpers.php' );
		$ortak = file_get_contents( QRMS_PLUGIN_DIR . 'modules/_qmo-ortak/ortak.php' );
		$admin = file_get_contents( QRMS_PLUGIN_DIR . 'modules/qr-chatbot/includes/admin/admin-sayfa.php' );

		// autoload='yes' ile yazılan sır, her istekte alloptions'a yüklenir:
		// bir option dökümü ya da başka bir eklentideki açık anahtarı sızdırır.
		qrms_assert_contains( 'function qmo_autoload_kapat', $help, 'autoload kapatıcı' );
		qrms_assert_contains( "array( 'qmo_firebase_sa', 'gemini_api_key', 'qmo_qr_site_key', 'qmo_menu_site_key' )", $help, 'sır listesi' );
		qrms_assert_contains( 'function qmo_sirlari_autoload_disina_al', $help, 'tek seferlik göç' );

		// Hem kayıt anında hem mevcut kurulumlar için bağlanmalı.
		qrms_assert_contains( "add_action( 'updated_option', 'qmo_sir_autoload_duzelt'", $ortak, 'kayıtta düzeltilir' );
		qrms_assert_contains( "add_action( 'admin_init', 'qmo_sirlari_autoload_disina_al' )", $ortak, 'göç bağlı' );

		// Yeni kayıtlar da autoload'suz yazılmalı.
		qrms_assert_contains( "update_option( 'gemini_api_key', \$api_key, false )", $admin, 'anahtar autoload dışı yazılır' );

		// WP 6.4 öncesi için yedek yol korunmalı (eklenti 6.0 destekliyor).
		qrms_assert_contains( "function_exists( 'wp_set_option_autoload' )", $help, '6.4 API varsa kullanılır' );
	}
);

qrms_test(
	'GÜVENLİK: qmo_gemini_model whitelist dışı değeri reddeder',
	function () {
		update_option( 'qmo_gemini_model', 'gemini-2.5-flash' );
		qrms_assert_same( 'gemini-2.5-flash', qmo_gemini_model(), 'geçerli değer korunur' );

		update_option( 'qmo_gemini_model', "gemini?x=1\nHost: evil" );
		qrms_assert_same( 'gemini-3-flash-preview', qmo_gemini_model(), 'geçersiz karakter varsayılana düşer' );

		update_option( 'qmo_gemini_model', '' );
		qrms_assert_same( 'gemini-3-flash-preview', qmo_gemini_model(), 'boş değer varsayılana düşer' );

		delete_option( 'qmo_gemini_model' );
	}
);

qrms_test(
	'GÜVENLİK: deaktivasyonda qmo_chatbot_gecmis_temizle cron temizlenir',
	function () {
		$kok = file_get_contents( QRMS_PLUGIN_DIR . 'qr-menu-suite.php' );
		qrms_assert_contains( "wp_clear_scheduled_hook( 'qmo_chatbot_gecmis_temizle' )", $kok, 'deaktivasyon chatbot cronunu temizler' );
	}
);

qrms_test(
	'GÜVENLİK: sipariş toplam adedi tavanlı — kalem×adet çarpımı sınırsız değil',
	function () {
		$kaynak = file_get_contents( QRMS_PLUGIN_DIR . 'modules/qr-chatbot/rest-order.php' );

		// 20 kalem × kalem başına 20 adet = 400 birim; hız sınırının izin
		// verdiği her pencerede mutfak kuyruğunu/Firestore yazımlarını
		// boğabilirdi. Kalem sayısı VE kalem başına adet ayrı ayrı
		// sınırlansa da toplam hiç sınırlanmıyordu.
		qrms_assert_contains( "array_sum( wp_list_pluck( \$temiz, 'adet' ) )", $kaynak, 'toplam adet hesaplanır' );
		qrms_assert_contains( '$toplam_adet > 60', $kaynak, 'toplam tavana çekilir' );

		// Tavan, tükendi/kampanya filtrelerinden (qmo_siparis_onay_oncesi)
		// ÖNCE kontrol edilmeli — gereksiz iş yapılmasın.
		$tavan_pos  = strpos( $kaynak, '$toplam_adet > 60' );
		$filtre_pos = strpos( $kaynak, "apply_filters( 'qmo_siparis_onay_oncesi'" );
		qrms_assert_true( false !== $tavan_pos && false !== $filtre_pos && $tavan_pos < $filtre_pos, 'tavan filtreden önce kontrol edilir' );
	}
);

qrms_test(
	'GÜVENLİK: döviz kuru yanıtı makul aralık dışındaysa yedek kura düşer',
	function () {
		// Bozuk/manipüle bir yanıt (0, negatif, saçma büyük değer) doğrudan
		// müşteriye gösterilen yaklaşık fiyata dönüşmemeli.
		$GLOBALS['qrms_test']['http'] = function () {
			return array(
				'response' => array( 'code' => 200 ),
				'body'     => wp_json_encode( array( 'rates' => array( 'USD' => 0, 'EUR' => -5 ) ) ),
			);
		};
		delete_transient( 'qmo_sepet_kur' );
		$kur = qmo_sepet_kur();
		qrms_assert_same( 0.0207, $kur['USD'], 'sıfır USD yedeğe düşer' );
		qrms_assert_same( 0.0179, $kur['EUR'], 'negatif EUR yedeğe düşer' );

		$GLOBALS['qrms_test']['http'] = function () {
			return array(
				'response' => array( 'code' => 200 ),
				'body'     => wp_json_encode( array( 'rates' => array( 'USD' => 999, 'EUR' => 999 ) ) ),
			);
		};
		delete_transient( 'qmo_sepet_kur' );
		$kur2 = qmo_sepet_kur();
		qrms_assert_same( 0.0207, $kur2['USD'], 'aşırı büyük değer yedeğe düşer' );

		// Makul bir değer kabul edilir.
		$GLOBALS['qrms_test']['http'] = function () {
			return array(
				'response' => array( 'code' => 200 ),
				'body'     => wp_json_encode( array( 'rates' => array( 'USD' => 0.025, 'EUR' => 0.021 ) ) ),
			);
		};
		delete_transient( 'qmo_sepet_kur' );
		$kur3 = qmo_sepet_kur();
		qrms_assert_same( 0.025, $kur3['USD'], 'makul değer kabul edilir' );

		$GLOBALS['qrms_test']['http'] = null;
		delete_transient( 'qmo_sepet_kur' );
	}
);

echo "\nP0 order contract (kaynak)\n";

qrms_test(
	'sipariş akışı order_id, session_id ve Firestore belirsizlik doğrulaması içerir',
	function () {
		$rest = file_get_contents( QRMS_PLUGIN_DIR . 'modules/qr-chatbot/rest-order.php' );
		qrms_assert_contains( 'wp_generate_uuid4()', $rest, 'order_id üretimi' );
		qrms_assert_contains( '$order_id', $rest, 'Firestore custom document ID' );
		qrms_assert_contains( 'firestore_conflict', $rest, '409 sonrası okuma' );
		qrms_assert_contains( 'firestore_transport', $rest, 'timeout sonrası okuma' );
		qrms_assert_contains( 'firestore_not_created', $rest, '404 teyit yolu' );
		qrms_assert_contains( 'qmo_masa_session_id', $rest, 'REST session_id' );

		$yardimci = file_get_contents( QRMS_PLUGIN_DIR . 'modules/_qmo-ortak/helpers.php' );
		qrms_assert_contains( 'function qmo_masa_session_id', $yardimci, 'canonical session köprüsü' );
	}
);

qrms_test(
	'Phase 6.3-B / 6.4-B. sipariş analitiği bool + critical log, HTTP success korunur',
	function () {
		$rest = file_get_contents( QRMS_PLUGIN_DIR . 'modules/qr-chatbot/rest-order.php' );
		qrms_assert_contains( 'qmo_analitik_siparis_yaz(', $rest, 'sipariş analitik yazıcı çağrısı' );
		qrms_assert_contains( 'Order analytics partial failure', $rest, 'kısmi analitik critical log' );
		qrms_assert_contains( 'function qmo_analitik_siparis_yaz', $rest, 'sipariş analitik yazıcı' );
		qrms_assert_contains( 'return $tamam', $rest, 'kalem yazımı bool döner' );

		$analitik = file_get_contents( QRMS_PLUGIN_DIR . 'modules/qr-analiz/class-qrms-analitik.php' );
		qrms_assert_contains( 'kayit_hatasi_logla', $analitik, 'insert failure log' );

		$yardimci = file_get_contents( QRMS_PLUGIN_DIR . 'modules/_qmo-ortak/helpers.php' );
		qrms_assert_contains( 'function qmo_log_critical', $yardimci, 'production critical log' );

		$fs_hata_pos = strpos( $rest, 'if ( $fs_hata )' );
		$log_pos     = strpos( $rest, 'Firestore order write failed' );
		$success_pos = strpos( $rest, "'success' => true" );
		qrms_assert_true( false !== $fs_hata_pos && false !== $log_pos && false !== $success_pos, 'akış parçaları' );
		qrms_assert_true( $log_pos > $fs_hata_pos, 'FS critical log hata dönüşünde' );
	}
);

echo "\nPhase 6.5-A order idempotency (kaynak)\n";

qrms_test(
	'Phase 6.5-A. explicit idempotency key, replay, analytics skip, rate limit sırası',
	function () {
		$rest = file_get_contents( QRMS_PLUGIN_DIR . 'modules/qr-chatbot/rest-order.php' );
		$yardimci = file_get_contents( QRMS_PLUGIN_DIR . 'modules/_qmo-ortak/helpers.php' );
		qrms_assert_contains( 'function qmo_siparis_isle_govde', $rest, 'idempotency gövde' );
		qrms_assert_contains( 'qmo_idempotency_key_dogrula', $rest, 'key doğrulama' );
		qrms_assert_contains( 'qmo_siparis_idempotent_durum', $rest, 'replay durumu' );
		qrms_assert_contains( 'body_mismatch', $rest, 'aynı key farklı body' );
		qrms_assert_contains( 'firestore_items', $rest, 'analytics Firestore-first line identity' );
		qrms_assert_contains( 'qmo_siparis_line_keys_from_items', $yardimci, 'line_key üretimi' );
		qrms_assert_contains( 'qmo_kilitli_calistir', $rest, 'concurrent key lock' );
		qrms_assert_contains( 'Idempotency-Key', $rest, 'REST header' );
		qrms_assert_contains( "'new' === \$durum['type']", $rest, 'rate limit yalnızca yeni key' );
		qrms_assert_contains( 'function qmo_siparis_idempotency_hash', $yardimci, 'body hash' );
		qrms_assert_contains( 'function qmo_idempotency_order_id', $yardimci, 'order_id from key' );

		$analitik = file_get_contents( QRMS_PLUGIN_DIR . 'modules/qr-analiz/class-qrms-analitik.php' );
		qrms_assert_contains( 'function siparis_olayi_var_mi', $analitik, 'order_id event analitik kontrol' );
		qrms_assert_contains( 'qmo_siparis_canonical_firestore', $yardimci, 'Firestore kanonik hash' );

		$sepet = file_get_contents( QRMS_PLUGIN_DIR . 'modules/qr-chatbot/assets/js/sepet.js' );
		qrms_assert_contains( 'siparisIdempotencyKey', $sepet, 'web key lifecycle' );
		qrms_assert_contains( 'Idempotency-Key', $sepet, 'web header' );

		$chat = file_get_contents( QRMS_PLUGIN_DIR . 'modules/qr-chatbot/assets/js/chatbot.js' );
		qrms_assert_contains( 'idempotency_key', $chat, 'chatbot ajax key' );

		$ajax = file_get_contents( QRMS_PLUGIN_DIR . 'modules/qr-chatbot/ajax-order.php' );
		qrms_assert_contains( 'idempotency_key', $ajax, 'ajax key aktarımı' );
	}
);

qrms_test(
	'Phase 6.4-A. qmo_log_critical WP_DEBUG olmadan error_log kullanır',
	function () {
		$php = file_get_contents( QRMS_PLUGIN_DIR . 'modules/_qmo-ortak/helpers.php' );
		qrms_assert_contains( 'function qmo_log_critical', $php, 'critical helper' );
		qrms_assert_contains( '[CRITICAL]', $php, 'critical prefix' );
		qrms_assert_false(
			(bool) preg_match( '/function qmo_log_critical[\s\S]*?if\s*\(\s*defined\s*\(\s*[\'"]WP_DEBUG[\'"]\s*\)/', $php ),
			'critical log WP_DEBUG ile sınırlanmaz'
		);
	}
);

require_once QRMS_PLUGIN_DIR . 'modules/_qmo-ortak/helpers.php';

qrms_test(
	'qmo_masa_session_id yalnızca s_ öneki üretir',
	function () {
		$sid = qmo_masa_session_id(
			array(
				'masa'   => 'masa-9',
				'issued' => 1700000000,
			)
		);
		qrms_assert_same( 's_' . md5( 'masa-9_1700000000' ), $sid, 'canonical oturum' );
		qrms_assert_false( 0 === strpos( $sid, 'i_' ), 'IP yedeklenmez' );
	}
);

echo "\nWhatsApp sohbet düğmesi\n";

require_once QRMS_PLUGIN_DIR . 'modules/qr-chatbot/includes/shortcode-whatsapp.php';

qrms_test(
	'WhatsApp numarası wa.me biçimine çevrilir, geçersiz numara boş döner',
	function () {
		qrms_assert_same( '905321234567', qmo_wa_numara_temizle( '0532 123 45 67' ), 'başında 0' );
		qrms_assert_same( '905321234567', qmo_wa_numara_temizle( '+90 (532) 123-45-67' ), '+90 biçimi' );
		qrms_assert_same( '905321234567', qmo_wa_numara_temizle( '5321234567' ), 'ülke kodsuz 10 hane' );
		qrms_assert_same( '905321234567', qmo_wa_numara_temizle( '00905321234567' ), '00 ön eki' );
		qrms_assert_same( '', qmo_wa_numara_temizle( '123' ), 'çok kısa' );
		qrms_assert_same( '', qmo_wa_numara_temizle( 'abc' ), 'rakamsız' );
	}
);

qrms_test(
	'WhatsApp görünürlüğü: herkes / yalnızca QR / yalnızca QR dışı',
	function () {
		qrms_assert_true( qmo_wa_gorunsun_mu( 'herkes', true ) && qmo_wa_gorunsun_mu( 'herkes', false ), 'herkes' );
		qrms_assert_false( qmo_wa_gorunsun_mu( 'qr', true ) || qmo_wa_gorunsun_mu( 'qr', false ), 'eski qr değeri: kimseye basılmaz' );
		qrms_assert_false( qmo_wa_gorunsun_mu( 'qr_disi', true ), 'qr_disi: oturumlu görmez' );
		qrms_assert_true( qmo_wa_gorunsun_mu( 'qr_disi', false ), 'qr_disi: oturumsuz görür' );
	}
);

qrms_test(
	'WhatsApp yüzen düğmesi masa oturumu olan müşteride basılmaz, oturumsuzda mevcut kural sürer',
	function () {
		$GLOBALS['qrms_test']['options'][ QMO_Oturum::OPT_KEY ]  = 'test-hmac-anahtari-whatsapp-icin-yeterince-uzun';
		$GLOBALS['qrms_test']['options']['qmo_wa_aktif']         = 'yes';
		$GLOBALS['qrms_test']['options']['qmo_wa_numara']        = '05321234567';
		$GLOBALS['qrms_test']['options']['qmo_wa_gorunurluk']    = 'herkes';

		$_COOKIE[ QMO_Oturum::COOKIE ] = QMO_Oturum::token_uret( 'masa-12' );
		ob_start();
		qmo_wa_footer_bas();
		$oturumlu = ob_get_clean();
		qrms_assert_false( false !== strpos( $oturumlu, 'qmo-wa-fab' ), 'masa oturumunda (herkes ayarında bile) düğme yok' );

		unset( $_COOKIE[ QMO_Oturum::COOKIE ] );
		ob_start();
		qmo_wa_footer_bas();
		$oturumsuz = ob_get_clean();
		qrms_assert_true( false !== strpos( $oturumsuz, 'qmo-wa-fab' ), 'oturumsuz ziyaretçide düğme basılır' );

		$GLOBALS['qrms_test']['options']['qmo_wa_gorunurluk'] = 'qr_disi';
		ob_start();
		qmo_wa_footer_bas();
		$qr_disi = ob_get_clean();
		qrms_assert_true( false !== strpos( $qr_disi, 'qmo-wa-fab' ), 'qr_disi: oturumsuzda basılır' );

		$GLOBALS['qrms_test']['options']['qmo_wa_gorunurluk'] = 'qr';
		ob_start();
		qmo_wa_footer_bas();
		$eski_qr = ob_get_clean();
		qrms_assert_false( false !== strpos( $eski_qr, 'qmo-wa-fab' ), 'kayıtlı eski qr değeri: düğme hiç basılmaz' );
	}
);

qrms_test(
	'WhatsApp düğmesi footer\'a bağlı, ayarlar kaydedilir ve resmi ikon kullanılır',
	function () {
		$kayit = file_get_contents( QRMS_PLUGIN_DIR . 'modules/qr-chatbot/chatbot.php' );
		$php   = file_get_contents( QRMS_PLUGIN_DIR . 'modules/qr-chatbot/includes/shortcode-whatsapp.php' );
		$kaydet = file_get_contents( QRMS_PLUGIN_DIR . 'modules/qr-chatbot/includes/admin/admin-sayfa.php' );
		$sayfa  = file_get_contents( QRMS_PLUGIN_DIR . 'modules/qr-chatbot/includes/admin/sayfa-gorunurluk.php' );

		qrms_assert_contains( "'wp_footer', 'qmo_wa_footer_bas'", $kayit, 'footer kancası' );
		qrms_assert_contains( "'qmo_wa_numara'                => 'qmo_wa_numara_temizle'", $kaydet, 'numara temizleyiciyle kaydedilir' );
		qrms_assert_contains( 'name="qmo_wa_gorunurluk"', str_replace( "'qmo_wa_gorunurluk',", 'name="qmo_wa_gorunurluk"', $sayfa ), 'görünürlük seçeneği admin sayfasında' );
		qrms_assert_contains( 'https://wa.me/', $php, 'wa.me bağlantısı' );
		qrms_assert_false( false !== strpos( $sayfa, "'qr'      =>" ), 'yönetici ekranında "yalnızca QR" seçeneği yok' );
		qrms_assert_contains( "'qr_disi' =>", $sayfa, 'qr_disi seçeneği duruyor' );
		qrms_assert_contains( 'M17.472 14.382', $php, 'resmi WhatsApp glifi' );
	}
);

echo "\nSepet akıllı upsell + SMTP\n";

qrms_test(
	'sepet upsell ucu oturum ister, porsiyonlu ürünleri önermez ve sepete bağlı',
	function () {
		$ajax = file_get_contents( QRMS_PLUGIN_DIR . 'modules/qr-chatbot/ajax-sepet-upsell.php' );
		$js   = file_get_contents( QRMS_PLUGIN_DIR . 'modules/qr-chatbot/assets/js/sepet.js' );
		$kayit = file_get_contents( QRMS_PLUGIN_DIR . 'modules/qr-chatbot/chatbot.php' );

		qrms_assert_contains( 'qmo_nonce_dogrula()', $ajax, 'nonce' );
		qrms_assert_contains( "'oturum'", $ajax, 'oturumsuz istek reddedilir' );
		qrms_assert_contains( 'RMA_Porsiyon::var_mi', $ajax, 'porsiyonlu ürün önerilmez' );
		qrms_assert_contains( 'kurallari_getir', $ajax, 'yönetici cross-sell kuralları kullanılır' );
		qrms_assert_contains( "ajax-sepet-upsell.php'", $kayit, 'modül yükler' );
		qrms_assert_contains( 'qmo_sepet_upsell', $js, 'sepet.js uçtan öneri ister' );
		qrms_assert_contains( 'upsellCiz( s )', $js, 'sepet çizimi öneriyi basar' );
	}
);

qrms_test(
	'SMTP: parola şifreli saklanır, ayar sekmesi ve kancalar bağlı',
	function () {
		$php   = file_get_contents( QRMS_PLUGIN_DIR . 'includes/class-smtp.php' );
		$admin = file_get_contents( QRMS_PLUGIN_DIR . 'includes/class-admin.php' );
		$boot  = file_get_contents( QRMS_PLUGIN_DIR . 'qr-menu-suite.php' );

		qrms_assert_contains( 'sodium_crypto_secretbox', $php, 'parola şifrelenir' );
		qrms_assert_contains( "'phpmailer_init'", $php, 'PHPMailer SMTP\'ye çevrilir' );
		qrms_assert_contains( 'QRMS_SMTP_PASS', $php, 'wp-config sabiti desteklenir' );
		qrms_assert_contains( "'eposta' === \$aktif", $admin, 'sekme gövdesi bağlı' );
		qrms_assert_contains( 'QRMS_SMTP::init()', $boot, 'bootstrap' );
	}
);

qrms_test(
	'analiz: REST "bugün" site saatiyle hesaplanır, uç hız sınırlı; tekil toplamı kart değerini kullanır',
	function () {
		$rest = file_get_contents( QRMS_PLUGIN_DIR . 'modules/qr-analiz/rest-analytics.php' );
		$js   = file_get_contents( QRMS_PLUGIN_DIR . 'modules/qr-analiz/assets/js/analitik-genel.js' );
		$css  = file_get_contents( QRMS_PLUGIN_DIR . 'modules/qr-analiz/assets/css/analitik.css' );

		qrms_assert_contains( "current_time( 'Y-m-d' )", $rest, 'site saati' );
		qrms_assert_false( false !== strpos( $rest, "\$bitis = gmdate( 'Y-m-d' );" ), 'UTC bugün kalmadı' );
		qrms_assert_contains( "'qmo_an_'", $rest, 'IP başına hız sınırı' );
		qrms_assert_contains( 'toplamUv = ozet.uv', $js, 'tekil ziyaretçi toplamı dönemin tekil sayısı' );
		qrms_assert_contains( 'box-sizing: border-box;', $css, 'mobil kart taşması' );
	}
);

qrms_test(
	'chatbot ayar kaydı: Kaydet düğmesi submit sırasında değil, sonra devre dışı bırakılır',
	function () {
		$php = file_get_contents( QRMS_PLUGIN_DIR . 'modules/qr-chatbot/includes/admin/admin-sayfa.php' );
		qrms_assert_contains( 'setTimeout( function () {', $php, 'ertelenmiş devre dışı bırakma' );
		qrms_assert_false( false !== strpos( $php, "form.addEventListener( 'submit', function () {\n\t\t\t\t\tbtn.setAttribute" ), 'eşzamanlı disable kalmadı' );
	}
);
