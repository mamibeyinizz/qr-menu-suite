<?php
/**
 * Genel Bakış → Hızlı Ayarlar testleri.
 *
 * Doğrulananlar: kayıt defteri bütünlüğü; her anahtar için doğru okuma ve
 * modülün KENDİ option'ına yazma; yetkisiz / nonce'suz / kayıt dışı anahtar /
 * geçersiz değer reddi; lisanssız anahtarın kilidi; riskli yönde onay şartı;
 * önbellek temizliği; yalnız Genel Bakış'ta varlık yükleme.
 *
 * Yükleyen: tests/test-suite.php — doğrudan çalıştırmayın.
 *
 * @package QR_Menu_Suite
 */

foreach ( array(
	'QMO_Slider_Settings'        => 'modules/restoran-menu/includes/class-slider-settings.php',
	'QMO_Banner_Slider_Settings' => 'modules/restoran-menu/includes/class-banner-slider-settings.php',
	'QRMS_SP_Veri'               => 'modules/qr-servis-paneli/includes/class-qrms-sp-veri.php',
) as $sinif => $dosya ) {
	if ( ! class_exists( $sinif ) ) {
		require_once QRMS_PLUGIN_DIR . $dosya;
	}
}
if ( ! class_exists( 'QRMS_Ozellik_Arama' ) ) {
	require_once QRMS_PLUGIN_DIR . 'includes/class-ozellik-arama.php';
}
if ( ! function_exists( 'qrm_pro_get_settings' ) ) {
	require_once QRMS_PLUGIN_DIR . 'modules/yorum-feedback/includes/settings.php';
}
if ( ! function_exists( 'qmo_tum_onbellek_temizle' ) ) {
	require_once QRMS_PLUGIN_DIR . 'modules/_qmo-ortak/helpers.php';
}

/**
 * Temiz başlangıç: kancalar, kayıt defteri önbelleği, tüm modüller lisanslı.
 *
 * @return void
 */
function qrms_hz_hazirla() {
	QRMS_Hizli_Ayarlar::sifirla();
	add_filter( QRMS_Hizli_Ayarlar::FILTRE, array( 'QRMS_Hizli_Ayarlar', 'yerlesik_kayitlar' ), 5 );
	add_action( 'qrms_hizli_ayar_degisti', array( 'QRMS_Hizli_Ayarlar', 'galeri_onbellegi' ), 10, 3 );
	update_option( 'qrms_active_modules', QRMS_Helpers::MODULE_SLUGS );
	// Açılış ekranı satırı kurulmuş bir sitede vardır.
	update_option( 'splash_screen_options', array( 'ceviri_selector' => 0, 'lang_toggle' => 0 ) );
}

/**
 * Anahtarı AJAX ile ayarlar.
 *
 * @param string $anahtar Kayıt anahtarı.
 * @param string $deger   '0' | '1' (ya da geçersiz bir değer).
 * @param array  $ek      POST'u ezen alanlar (nonce, onay…).
 * @return array|null JSON yanıtı.
 */
function qrms_hz_istek( $anahtar, $deger, array $ek = array() ) {
	$_POST = array_merge(
		array(
			'nonce'   => wp_create_nonce( QRMS_Hizli_Ayarlar::NONCE ),
			'anahtar' => $anahtar,
			'deger'   => $deger,
			'onay'    => '1',
		),
		$ek
	);
	$GLOBALS['qrms_test']['json'] = null;
	QRMS_Hizli_Ayarlar::ajax_kaydet();

	return $GLOBALS['qrms_test']['json'];
}

echo "\nHızlı Ayarlar — kayıt defteri ve anahtarlar\n";

qrms_test(
	'kayıt defteri: grup/modül geçerli, anahtarlar benzersiz, her kayıt eksiksiz',
	function () {
		qrms_hz_hazirla();
		$kayit  = QRMS_Hizli_Ayarlar::kayit();
		$gruplar = array();
		foreach ( QRMS_Admin::get_nav_groups() as $g ) {
			$gruplar[] = $g['key'];
		}

		qrms_assert_true( count( $kayit ) >= 40, 'envanterdeki anahtarların hepsi kayıtlı (' . count( $kayit ) . ')' );

		foreach ( $kayit as $anahtar => $e ) {
			qrms_assert_same( sanitize_key( $anahtar ), $anahtar, $anahtar . ': anahtar sanitize_key ile aynı' );
			qrms_assert_true( in_array( $e['grup'], $gruplar, true ), $anahtar . ': grup kenar çubuğuyla aynı' );
			qrms_assert_true( QRMS_Helpers::is_valid_module( $e['modul'] ), $anahtar . ': lisans modülü geçerli' );
			qrms_assert_true( '' !== $e['etiket'] && '' !== $e['aciklama'], $anahtar . ': etiket + açıklama' );
			qrms_assert_true( is_callable( $e['oku'] ) && is_callable( $e['yaz'] ), $anahtar . ': okuma/yazma geri çağrıları' );
			qrms_assert_true( in_array( $e['risk'], array( 'normal', 'riskli' ), true ), $anahtar . ': risk düzeyi' );
			if ( 'riskli' === $e['risk'] ) {
				qrms_assert_true( '' !== QRMS_Hizli_Ayarlar::onay_metni( $e ), $anahtar . ': riskli anahtarın onay metni var' );
			}
		}
	}
);

qrms_test(
	'kayıt defteri: eksik/bozuk kayıt sessizce düşer, geçerli ek kayıt tek girişle eklenir',
	function () {
		qrms_hz_hazirla();
		add_filter(
			QRMS_Hizli_Ayarlar::FILTRE,
			function ( $k ) {
				$k['bozuk-1'] = array( 'etiket' => 'X' );
				$k['bozuk-2'] = array_merge( QRMS_Hizli_Ayarlar::secenek( 'x_opt' ), array( 'etiket' => 'A', 'aciklama' => 'B', 'grup' => 'yok-grup', 'modul' => 'qr-masa' ) );
				$k['yeni']    = array_merge( QRMS_Hizli_Ayarlar::secenek( 'x_yeni_opt' ), array( 'etiket' => 'Yeni', 'aciklama' => 'Tek giriş.', 'grup' => 'genel', 'modul' => 'qr-masa' ) );

				return $k;
			},
			20
		);
		QRMS_Hizli_Ayarlar::sifirla();
		$kayit = QRMS_Hizli_Ayarlar::kayit();

		qrms_assert_false( isset( $kayit['bozuk-1'] ), 'alanları eksik kayıt düştü' );
		qrms_assert_false( isset( $kayit['bozuk-2'] ), 'bilinmeyen gruplu kayıt düştü' );
		qrms_assert_true( isset( $kayit['yeni'] ), 'tek girişle eklenen anahtar kayıtlı' );

		$yanit = qrms_hz_istek( 'yeni', '1' );
		qrms_assert_true( $yanit['success'], 'yeni anahtar kaydedilir' );
		qrms_assert_same( 1, get_option( 'x_yeni_opt' ), 'kendi option\'ına yazıldı' );
	}
);

qrms_test(
	'her anahtar: okuma doğru, yazma modülün KENDİ option\'ını değiştirir, geri alınabilir',
	function () {
		qrms_hz_hazirla();

		foreach ( QRMS_Hizli_Ayarlar::kayit() as $anahtar => $e ) {
			$once = (bool) call_user_func( $e['oku'] );
			$yeni = ! $once;

			$yanit = qrms_hz_istek( $anahtar, $yeni ? '1' : '0' );
			qrms_assert_true( $yanit && ! empty( $yanit['success'] ), $anahtar . ': yazma başarılı' );
			qrms_assert_same( $yeni, (bool) call_user_func( $e['oku'] ), $anahtar . ': modülün okuyucusu yeni değeri görüyor' );
			qrms_assert_same( $yeni, $yanit['data']['acik'], $anahtar . ': yanıt gerçek durumu bildiriyor' );

			// Geri al.
			$yanit = qrms_hz_istek( $anahtar, $once ? '1' : '0' );
			qrms_assert_true( ! empty( $yanit['success'] ), $anahtar . ': geri alma başarılı' );
			qrms_assert_same( $once, (bool) call_user_func( $e['oku'] ), $anahtar . ': eski değere dönüldü' );
		}
	}
);

qrms_test(
	'modülün kendi option biçimi korunur: int / yes-no / "1"-"0" / dizi anahtarı',
	function () {
		qrms_hz_hazirla();

		qrms_hz_istek( 'rm-sepet', '1' );
		qrms_assert_same( 1, get_option( 'qmo_sepet_aktif' ), 'sepet: int 1' );
		qrms_hz_istek( 'rm-sepet', '0' );
		qrms_assert_same( 0, get_option( 'qmo_sepet_aktif' ), 'sepet: int 0' );

		qrms_hz_istek( 'cb-whatsapp', '1' );
		qrms_assert_same( 'yes', get_option( 'qmo_wa_aktif' ), 'whatsapp: yes' );
		qrms_hz_istek( 'cb-whatsapp', '0' );
		qrms_assert_same( 'no', get_option( 'qmo_wa_aktif' ), 'whatsapp: no' );

		qrms_hz_istek( 'cs-siparis-engeli', '1' );
		qrms_assert_same( '1', get_option( 'qrms_calisma_saatleri_siparis_engeli' ), 'sipariş engeli: "1"' );
		qrms_hz_istek( 'cs-siparis-engeli', '0' );
		qrms_assert_same( '0', get_option( 'qrms_calisma_saatleri_siparis_engeli' ), 'sipariş engeli: "0"' );

		qrms_hz_istek( 'yf-herkese-acik', '1' );
		$yf = get_option( 'qrm_settings' );
		qrms_assert_same( 1, (int) $yf['public_reviews_show'], 'yorum: qrm_settings dizisinin anahtarı' );
		qrms_assert_true( isset( $yf['google_review_enabled'] ), 'yorum: diğer ayarlar dizide korunur' );

		qrms_hz_istek( 'hf-sticky-blur', '1' );
		$hf = get_option( 'hfb_header_options' );
		qrms_assert_same( 1, (int) $hf['sticky_blur'], 'header: hfb_header_options anahtarı' );

		qrms_hz_istek( 'hf-garson-hesap', '1' );
		$ft = get_option( 'hfb_footer_options' );
		qrms_assert_same( 1, (int) $ft['call_enabled'], 'footer: hfb_footer_options anahtarı' );

		qrms_hz_istek( 'rm-banner-ok', '0' );
		$bn = QMO_Banner_Slider_Settings::get();
		qrms_assert_same( 0, (int) $bn['show_nav'], 'banner: modülün kendi kaydedicisi (sanitize) üzerinden' );
		qrms_assert_true( isset( $bn['title_font'] ), 'banner: diğer ayarlar korunur' );
	}
);

qrms_test(
	'"sadece_kapali" semantiği: boş kayıt asistanı kapatmaz (modül gibi), yalnızca "no" kapatır',
	function () {
		qrms_hz_hazirla();
		$e = QRMS_Hizli_Ayarlar::kayit()['cb-aktif'];

		update_option( 'qmo_chatbot_aktif', '' );
		qrms_assert_true( call_user_func( $e['oku'] ), 'boş değer = açık (modül: \'no\' !== değer)' );
		update_option( 'qmo_chatbot_aktif', 'no' );
		qrms_assert_false( call_user_func( $e['oku'] ), '"no" = kapalı' );
		delete_option( 'qmo_chatbot_aktif' );
		qrms_assert_true( call_user_func( $e['oku'] ), 'kayıt yok = açık (varsayılan)' );
	}
);

qrms_test(
	'açılış ekranı: option satırı yokken yazma reddedilir (ilk kurulum paleti bozulmaz)',
	function () {
		qrms_hz_hazirla();
		delete_option( 'splash_screen_options' );

		$yanit = qrms_hz_istek( 'ae-dil-secici', '1' );
		qrms_assert_false( $yanit['success'], 'satır yokken reddedildi' );
		qrms_assert_same( null, get_option( 'splash_screen_options', null ), 'satır oluşturulmadı' );
	}
);

echo "\nHızlı Ayarlar — güvenlik\n";

qrms_test(
	'yetkisiz kullanıcı reddedilir (403) ve hiçbir şey yazılmaz',
	function () {
		qrms_hz_hazirla();
		$GLOBALS['qrms_test']['can_map']['manage_options'] = false;
		$GLOBALS['qrms_test']['can']                       = false;

		$yanit = qrms_hz_istek( 'rm-sepet', '1' );
		qrms_assert_false( $yanit['success'], 'reddedildi' );
		qrms_assert_same( 403, $yanit['status'], '403' );
		qrms_assert_same( null, get_option( 'qmo_sepet_aktif', null ), 'yazılmadı' );
	}
);

qrms_test(
	'nonce yok / yanlış nonce reddedilir (403) ve hiçbir şey yazılmaz',
	function () {
		qrms_hz_hazirla();

		$yanit = qrms_hz_istek( 'rm-sepet', '1', array( 'nonce' => '' ) );
		qrms_assert_false( $yanit['success'], 'nonce boş' );
		qrms_assert_same( 403, $yanit['status'], 'nonce boş: 403' );

		$yanit = qrms_hz_istek( 'rm-sepet', '1', array( 'nonce' => 'sahte' ) );
		qrms_assert_false( $yanit['success'], 'yanlış nonce' );
		qrms_assert_same( 403, $yanit['status'], 'yanlış nonce: 403' );

		unset( $_POST['nonce'] );
		$GLOBALS['qrms_test']['json'] = null;
		QRMS_Hizli_Ayarlar::ajax_kaydet();
		qrms_assert_same( 403, $GLOBALS['qrms_test']['json']['status'], 'nonce alanı hiç yok: 403' );
		qrms_assert_same( null, get_option( 'qmo_sepet_aktif', null ), 'yazılmadı' );
	}
);

qrms_test(
	'kayıt dışı anahtar ve geçersiz değer reddedilir (400); gerçek option adı anahtar olarak kabul edilmez',
	function () {
		qrms_hz_hazirla();

		foreach ( array( 'yok-boyle-bir-anahtar', 'qmo_sepet_aktif', 'qrm_settings', '../x', '' ) as $kotu ) {
			$yanit = qrms_hz_istek( $kotu, '1' );
			qrms_assert_false( $yanit['success'], '"' . $kotu . '" reddedildi' );
			qrms_assert_same( 400, $yanit['status'], '"' . $kotu . '": 400' );
		}
		qrms_assert_same( null, get_option( 'qmo_sepet_aktif', null ), 'option\'a dokunulmadı' );

		foreach ( array( '2', 'yes', '', ' 1', '1 ', 'true', '-1', '01' ) as $kotu ) {
			$yanit = qrms_hz_istek( 'rm-sepet', $kotu );
			qrms_assert_false( $yanit['success'], 'değer "' . $kotu . '" reddedildi' );
			qrms_assert_same( 400, $yanit['status'], 'değer "' . $kotu . '": 400' );
		}

		// Dizi gönderimi.
		$yanit = qrms_hz_istek( 'rm-sepet', '1', array( 'deger' => array( '1' ) ) );
		qrms_assert_false( $yanit['success'], 'dizi değer reddedildi' );
		qrms_assert_same( null, get_option( 'qmo_sepet_aktif', null ), 'hiçbir geçersiz istek yazmadı' );
	}
);

qrms_test(
	'lisanssız modülün anahtarı değiştirilemez (403), diğer modüller etkilenmez',
	function () {
		qrms_hz_hazirla();
		update_option( 'qrms_active_modules', array( 'qr-masa' ) );

		$yanit = qrms_hz_istek( 'rm-sepet', '1' );
		qrms_assert_false( $yanit['success'], 'lisanssız: reddedildi' );
		qrms_assert_same( 403, $yanit['status'], 'lisanssız: 403' );
		qrms_assert_same( null, get_option( 'qmo_sepet_aktif', null ), 'lisanssız: yazılmadı' );

		// Lisans modülü eklenince açılır.
		update_option( 'qrms_active_modules', array( 'restoran-menu' ) );
		$yanit = qrms_hz_istek( 'rm-sepet', '1' );
		qrms_assert_true( $yanit['success'], 'lisans gelince değişir' );
	}
);

qrms_test(
	'lisanssız satır kilitli çizilir (disabled, "Lisansınızda yok"), okuyucu çağrılmaz',
	function () {
		qrms_hz_hazirla();
		update_option( 'qrms_active_modules', array( 'qr-masa' ) );

		$durum = QRMS_Hizli_Ayarlar::durumlar();
		qrms_assert_true( $durum['rm-sepet']['kilitli'], 'kilitli işaretli' );
		qrms_assert_false( $durum['rm-sepet']['acik'], 'kilitli satır açık görünmez' );

		$html = QRMS_Hizli_Ayarlar::render();
		qrms_assert_contains( 'Lisansınızda yok', $html, 'etiket' );
		qrms_assert_true( (bool) preg_match( '/data-anahtar="rm-sepet"[^>]*disabled aria-disabled="true"/', $html ), 'anahtar disabled' );
		qrms_assert_true( (bool) preg_match( '/id="qhz-rm-sepet"[^>]*class="[^"]*is-kilitli|class="[^"]*is-kilitli[^"]*" id="qhz-rm-sepet"/', $html ), 'satır is-kilitli' );
	}
);

echo "\nHızlı Ayarlar — riskli anahtarlar ve önbellek\n";

qrms_test(
	'riskli anahtar riskli yöne onaysız çevrilmez; onayla çevrilir; güvenli yön onaysız geçer',
	function () {
		qrms_hz_hazirla();
		update_option( 'qmo_sepet_aktif', 1 );

		$yanit = qrms_hz_istek( 'rm-sepet', '0', array( 'onay' => '0' ) );
		qrms_assert_false( $yanit['success'], 'sepet kapatma onaysız reddedildi' );
		qrms_assert_same( 1, get_option( 'qmo_sepet_aktif' ), 'değişmedi' );

		unset( $_POST['onay'] );
		$yanit = qrms_hz_istek( 'rm-sepet', '0' );
		$_POST = array();
		qrms_assert_true( $yanit['success'], 'onayla kapanır (onay=1 varsayılan istek)' );

		// Güvenli yön (açma) onay istemez.
		$yanit = qrms_hz_istek( 'rm-sepet', '1', array( 'onay' => '0' ) );
		qrms_assert_true( $yanit['success'], 'sepeti açmak onaysız geçer' );

		// Sipariş engeli: riskli yön AÇMA.
		$yanit = qrms_hz_istek( 'cs-siparis-engeli', '1', array( 'onay' => '0' ) );
		qrms_assert_false( $yanit['success'], 'sipariş engelini açmak onay ister' );
		$yanit = qrms_hz_istek( 'cs-siparis-engeli', '1' );
		qrms_assert_true( $yanit['success'], 'onayla açılır' );
		$yanit = qrms_hz_istek( 'cs-siparis-engeli', '0', array( 'onay' => '0' ) );
		qrms_assert_true( $yanit['success'], 'sipariş engelini kapatmak onay istemez' );
	}
);

qrms_test(
	'riskli satırlar data-riskli + onay metniyle çizilir; normal satırda yok',
	function () {
		qrms_hz_hazirla();
		$html = QRMS_Hizli_Ayarlar::render();

		qrms_assert_true( (bool) preg_match( '/data-anahtar="rm-sepet"\s+data-riskli="kapat"\s+data-onay="[^"]*Emin misiniz\?"/', $html ), 'sepet: kapat yönünde onay' );
		qrms_assert_true( (bool) preg_match( '/data-anahtar="cs-siparis-engeli"\s+data-riskli="ac"/', $html ), 'sipariş engeli: açma yönünde onay' );
		qrms_assert_true( (bool) preg_match( '/data-anahtar="rm-banner-ok"\s+data-riskli=""\s+data-onay=""/', $html ), 'normal anahtar onaysız' );
		foreach ( array( 'cb-whatsapp', 'hf-garson-hesap', 'cv-sayfa' ) as $a ) {
			qrms_assert_true( (bool) preg_match( '/data-anahtar="' . $a . '"\s+data-riskli="kapat"/', $html ), $a . ' riskli' );
		}
	}
);

qrms_test(
	'değişen müşteri-tarafı anahtar önbelleği temizler ve eylem tetikler; değişmeyen / yönetici-tarafı temizlemez',
	function () {
		qrms_hz_hazirla();
		$GLOBALS['qrms_test']['cache_flush'] = array();
		$GLOBALS['qrms_test']['fired_actions'] = array();

		qrms_hz_istek( 'rm-banner-ok', '0' );
		qrms_assert_true( ! empty( $GLOBALS['qrms_test']['cache_flush'] ), 'müşteri tarafını etkileyen değişiklik önbelleği temizledi' );
		qrms_assert_true( in_array( 'qrms_hizli_ayar_degisti', $GLOBALS['qrms_test']['fired_actions'], true ), 'eylem tetiklendi' );

		$GLOBALS['qrms_test']['cache_flush'] = array();
		qrms_hz_istek( 'rm-banner-ok', '0' );
		qrms_assert_true( empty( $GLOBALS['qrms_test']['cache_flush'] ), 'değer değişmediyse temizlenmedi' );

		qrms_hz_istek( 'sp-ses', '0' );
		qrms_assert_true( empty( $GLOBALS['qrms_test']['cache_flush'] ), 'yalnız personel panelini etkileyen anahtar temizlemez' );
	}
);

qrms_test(
	'galeri anahtarı galerinin kendi önbellek sürümünü artırır',
	function () {
		qrms_hz_hazirla();
		update_option( 'qrmgm_settings', array( 'lightbox' => 1 ) );
		update_option( 'qrmgm_cache_version', 7 );

		qrms_hz_istek( 'gl-lightbox', '0' );
		qrms_assert_same( 8, get_option( 'qrmgm_cache_version' ), 'sürüm artti' );
		$g = get_option( 'qrmgm_settings' );
		qrms_assert_same( 0, (int) $g['lightbox'], 'ayar yazıldı' );

		qrms_hz_istek( 'rm-banner-ok', '0' );
		qrms_assert_same( 8, get_option( 'qrmgm_cache_version' ), 'başka modül galeri sürümünü artırmaz' );
	}
);

echo "\nHızlı Ayarlar — görünüm ve varlıklar\n";

qrms_test(
	'görünüm: switch rolü, aria-checked, grup başlıkları kenar çubuğuyla aynı, "Ayarlar" bağlantısı',
	function () {
		qrms_hz_hazirla();
		update_option( 'qmo_sepet_aktif', 1 );
		$html = QRMS_Hizli_Ayarlar::render();

		qrms_assert_contains( 'role="switch"', $html, 'switch rolü' );
		qrms_assert_contains( 'id="qhz-bildirim"', $html, 'bildirim alanı' );
		qrms_assert_contains( 'aria-live="polite"', $html, 'aria-live' );
		qrms_assert_contains( 'type="search"', $html, 'arama kutusu' );
		qrms_assert_true( (bool) preg_match( '/id="qhz-rm-sepet"[^>]*>.*?aria-checked="true"/s', $html ), 'açık anahtar aria-checked=true' );
		qrms_assert_true( (bool) preg_match( '/id="qhz-rm-banner-ok"[^>]*>.*?aria-checked="true"/s', $html ), 'banner oku varsayılanı açık' );
		qrms_assert_contains( 'page=qrms-rm-diger', $html, 'Ayarlar → modülün kendi sayfasına' );
		qrms_assert_contains( 'dashicons-arrow-right-alt', $html, 'ok simgesi' );
		qrms_assert_false( false !== stripos( $html, 'text-decoration' ), 'satır içi altı çizili stil yok' );

		foreach ( QRMS_Admin::get_nav_groups() as $g ) {
			if ( in_array( $g['key'], array( 'menu-yonetimi', 'analiz', 'musteri-deneyimi', 'gorunum' ), true ) ) {
				qrms_assert_contains( '>' . $g['title'] . '<', $html, $g['title'] . ' grubu' );
			}
		}
	}
);

qrms_test(
	'görünüm: yetkisiz kullanıcıya hiçbir şey basılmaz',
	function () {
		qrms_hz_hazirla();
		$GLOBALS['qrms_test']['can'] = false;
		qrms_assert_same( '', QRMS_Hizli_Ayarlar::render(), 'boş' );
	}
);

qrms_test(
	'CSS/JS yalnızca Genel Bakış sayfasında kuyruğa alınır',
	function () {
		qrms_hz_hazirla();

		$_GET['page'] = 'qrms-rm-diger';
		QRMS_Hizli_Ayarlar::enqueue();
		qrms_assert_true( empty( $GLOBALS['qrms_test']['styles'] ) && empty( $GLOBALS['qrms_test']['scripts'] ), 'başka sayfada yüklenmez' );

		$_GET['page'] = QRMS_Admin::MENU_SLUG;
		QRMS_Hizli_Ayarlar::enqueue();
		$handles = array_column( $GLOBALS['qrms_test']['styles'], 'handle' );
		qrms_assert_true( in_array( 'qrms-hizli-ayarlar', $handles, true ), 'Genel Bakış\'ta CSS' );
		$handles = array_column( $GLOBALS['qrms_test']['scripts'], 'handle' );
		qrms_assert_true( in_array( 'qrms-hizli-ayarlar', $handles, true ), 'Genel Bakış\'ta JS' );

		$yerel = $GLOBALS['qrms_test']['localized'][0]['data'];
		qrms_assert_same( 'qrms_hizli_ayar_kaydet', $yerel['action'], 'AJAX eylemi' );
		qrms_assert_same( wp_create_nonce( QRMS_Hizli_Ayarlar::NONCE ), $yerel['nonce'], 'nonce' );
	}
);

qrms_test(
	'Genel Bakış panele bağlı; AJAX eylemi yalnızca oturum açmış kullanıcıya (wp_ajax_, nopriv yok)',
	function () {
		qrms_hz_hazirla();
		QRMS_Hizli_Ayarlar::init();

		qrms_assert_true( ! empty( $GLOBALS['qrms_test']['actions']['wp_ajax_qrms_hizli_ayar_kaydet'] ), 'wp_ajax_ kaydı' );
		qrms_assert_true( empty( $GLOBALS['qrms_test']['actions']['wp_ajax_nopriv_qrms_hizli_ayar_kaydet'] ), 'nopriv kaydı yok' );

		$admin = file_get_contents( QRMS_PLUGIN_DIR . 'includes/class-admin.php' );
		qrms_assert_contains( 'QRMS_Hizli_Ayarlar::render()', $admin, 'render_overview paneli basar' );
		$ana = file_get_contents( QRMS_PLUGIN_DIR . 'qr-menu-suite.php' );
		qrms_assert_contains( 'QRMS_Hizli_Ayarlar::init()', $ana, 'bootstrap\'ta başlatılır' );
	}
);

qrms_test(
	'üst arama dizini: lisanslı anahtarlar #qhz-çapasıyla Genel Bakış\'a gider; lisanssız olanlar yok',
	function () {
		qrms_hz_hazirla();
		update_option( 'qrms_active_modules', array( 'restoran-menu' ) );
		$GLOBALS['qrms_test']['is_admin'] = true;
		$ref = new ReflectionProperty( 'QRMS_Ozellik_Arama', 'dizin' );
		$ref->setAccessible( true );
		$ref->setValue( null, null );

		$urller = array_column( QRMS_Ozellik_Arama::dizin(), 'u' );
		$var    = false;
		$yok    = true;
		foreach ( $urller as $u ) {
			if ( false !== strpos( $u, '#qhz-rm-sepet' ) ) {
				$var = true;
			}
			if ( false !== strpos( $u, '#qhz-cb-aktif' ) ) {
				$yok = false;
			}
		}
		qrms_assert_true( $var, 'rm-sepet aramada' );
		qrms_assert_true( $yok, 'lisanssız chatbot aramada yok' );
		$ref->setValue( null, null );
	}
);

qrms_test(
	'tasarım kuralları: altı çizili metin yok, font-size yalnız OKH-1 ölçeğinde, anahtar ≥ 44px dokunma alanı',
	function () {
		$css = file_get_contents( QRMS_PLUGIN_DIR . 'assets/css/hizli-ayarlar.css' );

		qrms_assert_false( (bool) preg_match( '/text-decoration\s*:\s*underline/i', $css ), 'altı çizili yok' );
		qrms_assert_true( (bool) preg_match( '/a\.qhz-link\s*\{[^}]*text-decoration:\s*none/s', $css ), 'bağlantı altı çizgisiz' );
		qrms_assert_true( (bool) preg_match( '/\.qhz \.qhz-sw\s*\{[^}]*width:\s*60px;[^}]*height:\s*44px/s', $css ), 'anahtar 60×44 dokunma alanı' );
		qrms_assert_true( (bool) preg_match( '/a\.qhz-link\s*\{[^}]*min-height:\s*44px/s', $css ), 'bağlantı ≥ 44px' );
		qrms_assert_true( (bool) preg_match( '/\.qhz-ara-girdi\s*\{[^}]*min-height:\s*44px/s', $css ), 'arama kutusu ≥ 44px' );
		qrms_assert_true( (bool) preg_match( '/\.qhz \.qhz-dugme\s*\{[^}]*min-height:\s*44px/s', $css ), 'onay düğmeleri ≥ 44px' );
		qrms_assert_false( (bool) preg_match( '/opacity\s*:/', $css ), 'kapalı/kilitli satır soluklaştırılmaz (opacity yok)' );

		preg_match_all( '/font-size:\s*([^;]+);/', $css, $m );
		foreach ( $m[1] as $deger ) {
			if ( 0 === strpos( $deger, 'var(--qa-fs-' ) ) {
				continue;
			}
			// Jeton değil: yalnız OKH-1 ölçeğindeki piksel değerleri (R1).
			qrms_assert_true( in_array( trim( $deger ), array( '12px', '13px', '14px', '15px', '16px', '17px', '18px', '20px', '22px', '24px', '26px' ), true ), 'font-size ölçek dışı: ' . $deger );
		}
		qrms_assert_true( count( $m[1] ) >= 10, 'font-size bildirimleri jetonlu' );
	}
);

qrms_test(
	'modülün okuyucu sınıfı yüklü değilse satır "Şu an kullanılamıyor" diye kilitlenir (sessizce yanlış varsayılan gösterilmez)',
	function () {
		qrms_hz_hazirla();
		add_filter(
			QRMS_Hizli_Ayarlar::FILTRE,
			function ( $k ) {
				$k['eksik-modul'] = array_merge(
					QRMS_Hizli_Ayarlar::secenek( 'x_opt', 'a', array( 'getir' => array( 'Olmayan_Sinif_XYZ', 'get' ) ) ),
					array( 'etiket' => 'Eksik', 'aciklama' => 'Sınıf yok.', 'grup' => 'genel', 'modul' => 'qr-masa' )
				);

				return $k;
			},
			20
		);
		QRMS_Hizli_Ayarlar::sifirla();

		$durum = QRMS_Hizli_Ayarlar::durumlar();
		qrms_assert_true( $durum['eksik-modul']['kilitli'], 'kilitli' );
		qrms_assert_same( 'yuklenmedi', $durum['eksik-modul']['neden'], 'neden: yüklenmedi' );
		qrms_assert_contains( 'Şu an kullanılamıyor', QRMS_Hizli_Ayarlar::render(), 'etiket' );

		$yanit = qrms_hz_istek( 'eksik-modul', '1' );
		qrms_assert_false( $yanit['success'], 'yazma reddedildi' );
		qrms_assert_same( 409, $yanit['status'], '409' );
		qrms_assert_same( null, get_option( 'x_opt', null ), 'hiçbir şey yazılmadı' );
	}
);

qrms_test(
	'gruplar varsayılan KAPALI çizilir; başlıkta "N açık / M kapalı" özeti ve grup anahtarı var',
	function () {
		qrms_hz_hazirla();
		update_option( 'qmo_sepet_aktif', 1 );
		$html = QRMS_Hizli_Ayarlar::render();

		qrms_assert_false( (bool) preg_match( '/<details[^>]*\sopen[\s>]/', $html ), 'hiçbir details open değil' );
		qrms_assert_true( (bool) preg_match( '/data-qhz-grup="menu-yonetimi"/', $html ), 'grup anahtarı' );
		qrms_assert_true( (bool) preg_match( '/data-qhz-sayi>\d+ açık \/ \d+ kapalı</', $html ), 'özet biçimi' );

		$js = file_get_contents( QRMS_PLUGIN_DIR . 'assets/js/hizli-ayarlar.js' );
		qrms_assert_contains( 'localStorage', $js, 'durum localStorage\'da' );
	}
);

qrms_test(
	'önbellek: bilinen sayfa önbelleği yoksa panel "geç görünebilir" notunu gösterir',
	function () {
		qrms_hz_hazirla();
		qrms_assert_false( class_exists( '\GWSCache\Purge', false ), 'bu testte GWS Cache yok' );
		qrms_assert_contains( 'önbellek nedeniyle geç görünebilir', QRMS_Hizli_Ayarlar::render(), 'not gösterildi' );
	}
);

// GWS Cache'in gerçek sınıf imzası (eklenti kaynağı: src/purge.cls.php, ad alanı GWSCache,
// public static purge_all_lscache($reason)). Test, çağrıyı kaydeden bir kopya tanımlar.
if ( ! class_exists( '\GWSCache\Purge', false ) ) {
	eval( 'namespace GWSCache; class Purge { public static $calls = array(); public static function purge_all_lscache( $reason = false ) { self::$calls[] = $reason; } }' ); // phpcs:ignore Squiz.PHP.Eval.Discouraged
}

qrms_test(
	'önbellek: müşteri tarafı anahtarı GWS Cache sayfa önbelleğini GERÇEKTEN temizler; yönetici-tarafı/değişmeyen temizlemez',
	function () {
		qrms_hz_hazirla();
		\GWSCache\Purge::$calls = array();

		$yanit = qrms_hz_istek( 'rm-banner-ok', '0' );
		qrms_assert_same( 1, count( \GWSCache\Purge::$calls ), 'GWS purge_all_lscache bir kez çağrıldı' );
		qrms_assert_true( in_array( 'gws-cache', $yanit['data']['onbellek'], true ), 'yanıt hangi temizleyicinin çalıştığını bildirir' );

		qrms_hz_istek( 'rm-banner-ok', '0' );
		qrms_assert_same( 1, count( \GWSCache\Purge::$calls ), 'değer değişmedi: tekrar çağrılmadı' );

		qrms_hz_istek( 'sp-ses', '0' );
		qrms_assert_same( 1, count( \GWSCache\Purge::$calls ), 'yalnız personel panelini etkileyen anahtar: çağrılmadı' );

		qrms_hz_istek( 'rm-banner-ok', '1' );
		qrms_assert_same( 2, count( \GWSCache\Purge::$calls ), 'her müşteri tarafı değişikliğinde çağrılır' );

		qrms_assert_false( false !== strpos( QRMS_Hizli_Ayarlar::render(), 'önbellek nedeniyle geç görünebilir' ), 'GWS varken not gösterilmez' );

		// Reddedilen istek önbelleği temizlemez.
		$GLOBALS['qrms_test']['can'] = false;
		qrms_hz_istek( 'rm-banner-ok', '0' );
		qrms_assert_same( 2, count( \GWSCache\Purge::$calls ), 'yetkisiz istek: temizlik yok' );
	}
);
