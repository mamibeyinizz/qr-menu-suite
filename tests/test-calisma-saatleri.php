<?php
/**
 * Çalışma Saatleri renk ve önizleme testleri.
 *
 * Yükleyen: tests/test-suite.php — doğrudan çalıştırmayın.
 *
 * @package QR_Menu_Suite
 */

echo "\nQR Çalışma Saatleri (renk + önizleme)\n";

qrms_test(
	'hiç renk seçilmemişken çıktı eskisiyle BİREBİR aynıdır',
	function () {
		// Bu modülün görünümü bugüne kadar stylesheet'teki sabit renklerden
		// geliyordu. Renk ayarı eklemek kimsenin sitesini değiştirmemeli:
		// seçilmemiş renk CSS değişkeni olarak hiç basılmaz, geri düşüş
		// devrede kalır.
		qrms_assert_same( '', qrms_cs_color_declarations(), 'bildirim yok' );
		qrms_assert_same( '', qrms_cs_inline_style_attr(), 'satır içi stil yok' );

		$html = qrms_cs_shortcode( array() );

		qrms_assert_contains( '<ul class="qrms-cs-list">', $html, 'kapsayıcı çıplak' );

		$css = file_get_contents( QRMS_PLUGIN_DIR . 'modules/qr-calisma-saatleri/assets/css/frontend.css' );

		qrms_assert_contains( 'var(--qrms-cs-today, #7c3aed)', $css, 'vurgu rengi geri düşüş' );
		qrms_assert_contains( 'var(--qrms-cs-divider, #e6dcf5)', $css, 'ayraç rengi geri düşüş' );
	}
);

qrms_test(
	'geçersiz renk ayarı yok sayılır, geçerli olan değişkene iner',
	function () {
		update_option(
			QRMS_CS_COLORS_OPTION,
			qrms_cs_sanitize_colors(
				array(
					'today'   => '#ff0000',
					'divider' => 'kırmızı',   // geçersiz -> devral
					'hours'   => '#0f0',      // kısa hex geçerli
					'uydurma' => '#431979',   // bilinmeyen anahtar
				)
			)
		);

		$colors = qrms_cs_get_colors();

		qrms_assert_same( '#ff0000', $colors['today'], 'geçerli hex korunur' );
		qrms_assert_same( '', $colors['divider'], 'geçersiz değer devralmaya düşer' );
		qrms_assert_same( '#0f0', $colors['hours'], 'kısa hex kabul' );
		qrms_assert_false( isset( $colors['uydurma'] ), 'bilinmeyen anahtar düşer' );

		$decl = qrms_cs_color_declarations();

		qrms_assert_contains( '--qrms-cs-today: #ff0000', $decl, 'seçilen renk basılır' );
		qrms_assert_false( strpos( $decl, '--qrms-cs-divider' ), 'seçilmeyen renk basılmaz' );

		qrms_assert_contains( '--qrms-cs-today: #ff0000', qrms_cs_shortcode( array() ), 'kısa kod değişkeni taşır' );
	}
);

qrms_test(
	'renkler saatlerden AYRI option\'da durur, biri diğerini bozmaz',
	function () {
		// qrms_cs_sanitize() diziyi gün anahtarlarına indirger; renkler aynı
		// option'da olsaydı ilk kayıtta sessizce silinirdi.
		update_option( QRMS_CS_OPTION, qrms_cs_sanitize( array( 'monday' => array( 'open' => '11:00', 'close' => '23:30' ) ) ) );
		update_option( QRMS_CS_COLORS_OPTION, qrms_cs_sanitize_colors( array( 'today' => '#431979' ) ) );

		$hours  = qrms_cs_get();
		$colors = qrms_cs_get_colors();

		qrms_assert_same( '11:00', $hours['monday']['open'], 'saat korundu' );
		qrms_assert_same( 7, count( $hours ), 'tam hafta' );
		qrms_assert_same( '#431979', $colors['today'], 'renk korundu' );
		qrms_assert_false( isset( $hours['today'] ), 'renk anahtarı saatlere sızmaz' );
	}
);

qrms_test(
	'form tek Kaydet ile hem saatleri hem renkleri yazar',
	function () {
		$_POST = array(
			'qrms_cs_kaydet' => '1',
			'qrms_cs'        => array( 'friday' => array( 'open' => '10:00', 'close' => '02:00' ) ),
			'qrms_cs_renk'   => array( 'today' => '#d6c0f3', 'day' => 'bozuk' ),
		);

		ob_start();
		qrms_cs_admin_sayfasi();
		$html = ob_get_clean();

		qrms_assert_same( '10:00', qrms_cs_get()['friday']['open'], 'saat kaydedildi' );
		qrms_assert_same( '#d6c0f3', qrms_cs_get_colors()['today'], 'renk kaydedildi' );
		qrms_assert_same( '', qrms_cs_get_colors()['day'], 'bozuk renk devralmaya düştü' );
		qrms_assert_contains( 'Çalışma saatleri kaydedildi.', $html, 'kayıt bildirimi' );
	}
);

qrms_test(
	'yönetim ekranı renk alanlarını ve kısa kodun GERÇEK çıktısını basar',
	function () {
		ob_start();
		qrms_cs_admin_sayfasi();
		$html = ob_get_clean();

		foreach ( array_keys( qrms_cs_color_fields() ) as $key ) {
			qrms_assert_contains( 'name="qrms_cs_renk[' . $key . ']"', $html, $key . ' alanı' );
		}

		qrms_assert_contains( 'id="qrms-cs-preview"', $html, 'önizleme kutusu' );
		// Önizleme ayrı bir şablon değil, kısa kodun kendisi: aynı sınıflar.
		qrms_assert_contains( 'qrms-cs-list', $html, 'kısa kod listesi' );
		qrms_assert_contains( 'data-day="monday"', $html, 'satırlar gün anahtarı taşır' );
	}
);

qrms_test(
	'yeni görünüm alanları (zemin, kenar, yazı rengi) değişkene iner',
	function () {
		update_option(
			QRMS_CS_COLORS_OPTION,
			qrms_cs_sanitize_colors(
				array(
					'bg'     => '#ffffff',
					'border' => '#dddddd',
					'text'   => '#281d36',
				)
			)
		);

		$decl = qrms_cs_color_declarations();

		qrms_assert_contains( '--qrms-cs-bg: #ffffff', $decl, 'arka plan' );
		qrms_assert_contains( '--qrms-cs-border: #dddddd', $decl, 'kenar rengi' );
		qrms_assert_contains( '--qrms-cs-text: #281d36', $decl, 'yazı rengi' );

		// Kutu ölçüleri renklerle BİRLİKTE basılır: "1px solid transparent"
		// bile satırları kaydırırdı (bkz. frontend.css başlığı).
		qrms_assert_contains( '--qrms-cs-border-width: 1px', $decl, 'çerçeve kalınlığı' );
		qrms_assert_contains( '--qrms-cs-pad: 12px 16px', $decl, 'iç boşluk' );

		// Yalnızca zemin seçiliyken çerçeve kalınlığı basılmaz.
		$sadece_zemin = qrms_cs_color_declarations( qrms_cs_sanitize_colors( array( 'bg' => '#150f1d' ) ) );

		qrms_assert_contains( '--qrms-cs-pad', $sadece_zemin, 'zemin için boşluk' );
		qrms_assert_false( strpos( $sadece_zemin, '--qrms-cs-border-width' ), 'çerçeve istenmedi' );

		// Hiçbiri seçilmemişken tek bir ölçü bile basılmaz.
		qrms_assert_same( '', qrms_cs_color_declarations( qrms_cs_sanitize_colors( array() ) ), 'çıplak liste' );
	}
);

qrms_test(
	'yazı tipi beyaz listeyle doğrulanır, uydurma değer devralmaya düşer',
	function () {
		// Değer doğrudan CSS'e iniyor: serbest metin kabul edilemez.
		$temiz = qrms_cs_sanitize_colors( array( 'font' => 'Poppins' ) );

		qrms_assert_same( 'Poppins', $temiz['font'], 'listedeki font' );
		qrms_assert_same(
			'',
			qrms_cs_sanitize_colors( array( 'font' => 'Comic Sans; color:red' ) )['font'],
			'liste dışı değer düşer'
		);

		update_option( QRMS_CS_COLORS_OPTION, $temiz );

		qrms_assert_same( 'Poppins', qrms_cs_get_font(), 'kayıtlı font' );
		qrms_assert_contains(
			"--qrms-cs-font: 'Poppins', system-ui, sans-serif",
			qrms_cs_color_declarations(),
			'font değişkeni sistem geri düşüşüyle basılır'
		);

		// Jenerik aile tırnaklanmaz; sistem fontu için dış istek yapılmaz.
		qrms_assert_same( 'serif', qrms_cs_font_family( 'serif' ), 'jenerik aile' );
		qrms_assert_same( '', qrms_cs_google_font_url( 'Georgia' ), 'sistem fontu' );
		qrms_assert_same( '', qrms_cs_google_font_url( '' ), 'seçim yok' );
		qrms_assert_contains( 'family=Poppins', qrms_cs_google_font_url( 'Poppins' ), 'Google adresi' );
	}
);

qrms_test(
	'font listesi Restoran Menü\'nün Görünüm sayfasıyla BİREBİR aynıdır',
	function () {
		// İki ekranda farklı listeler olsaydı restoran sahibi hangisini
		// seçtiğini karıştırırdı. Liste orada private bir metotta durduğu ve
		// modüller bağımsız lisanslandığı için kopya bilinçli — bu test
		// kopyanın ayrışmasını yakalar.
		$kaynak = file_get_contents( QRMS_PLUGIN_DIR . 'modules/restoran-menu/includes/trait-admin-pages.php' );

		preg_match( '/private function get_font_options\(\) \{\s*return \[(.*?)\];/s', $kaynak, $m );
		preg_match_all( "/'([^']+)'/", $m[1], $isimler );

		qrms_assert_same( $isimler[1], qrms_cs_font_options(), 'liste aynı' );
	}
);

qrms_test(
	'yönetim ekranı font seçicisini basar, önizleme anında yansır',
	function () {
		update_option( QRMS_CS_COLORS_OPTION, qrms_cs_sanitize_colors( array( 'font' => 'Lato' ) ) );

		ob_start();
		qrms_cs_admin_sayfasi();
		$html = ob_get_clean();

		qrms_assert_contains( 'name="qrms_cs_renk[font]"', $html, 'font alanı' );
		qrms_assert_contains( 'data-css-var="--qrms-cs-font"', $html, 'değişken adı' );
		qrms_assert_contains( 'value="Lato"', $html, 'seçenekler listelenir' );
		qrms_assert_contains( 'data-google="https://fonts.googleapis.com/css2?family=Lato', $html, 'Google adresi' );

		// Önizlemeyi JS besler: değişken önizleme listesine yazılır, Google
		// stylesheet'i seçim değişince eklenir.
		$js = file_get_contents( QRMS_PLUGIN_DIR . 'modules/qr-calisma-saatleri/assets/js/admin.js' );

		qrms_assert_contains( "getElementById('qrms-cs-renk-font')", $js, 'JS seçiciyi bulur' );
		qrms_assert_contains( 'function loadFont(url)', $js, 'JS fontu yükler' );
		qrms_assert_contains( 'function syncBox()', $js, 'JS kutu kuralını PHP ile eşler' );
	}
);

qrms_test(
	'seçilen font ön yüzde yalnızca gerektiğinde yüklenir',
	function () {
		update_option( QRMS_CS_COLORS_OPTION, qrms_cs_sanitize_colors( array( 'font' => 'Georgia' ) ) );
		qrms_cs_shortcode( array() );
		qrms_assert_same( null, qrms_ae_style( 'qrms-cs-font' ), 'sistem fontu için dış istek yok' );

		update_option( QRMS_CS_COLORS_OPTION, qrms_cs_sanitize_colors( array( 'font' => 'Inter' ) ) );
		qrms_cs_shortcode( array() );

		$stil = qrms_ae_style( 'qrms-cs-font' );

		qrms_assert_true( null !== $stil, 'adlandırılmış font yüklenir' );
		qrms_assert_contains( 'family=Inter', $stil['src'], 'doğru aile' );
	}
);

qrms_test(
	'önizlemenin saat metni PHP ile aynı üç dala sahiptir',
	function () {
		// Metin iki yerde üretiliyor: sayfa açılışında PHP, değişiklikte JS.
		// Dallanma ayrışırsa önizleme yalan söyler; her iki taraf da burada
		// doğrulanıyor.
		qrms_assert_same( 'Kapalı', qrms_cs_format_day( array( 'closed' => true ) ), 'kapalı' );
		qrms_assert_same(
			'24 saat açık',
			qrms_cs_format_day( array( 'closed' => false, 'open' => '00:00', 'close' => '00:00' ) ),
			'eşit saat = 24 saat'
		);
		qrms_assert_same(
			'09:00 – 22:00',
			qrms_cs_format_day( array( 'closed' => false, 'open' => '09:00', 'close' => '22:00' ) ),
			'aralık'
		);

		$js = file_get_contents( QRMS_PLUGIN_DIR . 'modules/qr-calisma-saatleri/assets/js/admin.js' );

		qrms_assert_contains( 'if (closed) {', $js, 'JS: kapalı dalı' );
		qrms_assert_contains( 'if (open === close) {', $js, 'JS: 24 saat dalı' );
		qrms_assert_contains( 'L.kapali', $js, 'JS metni PHP\'den alır' );
		qrms_assert_contains( 'L.yirmiDort', $js, 'JS metni PHP\'den alır' );
		qrms_assert_contains( 'L.aralik', $js, 'JS metni PHP\'den alır' );
	}
);

qrms_test(
	'varsayılan (öznitelik verilmezse) tam genişlik DEĞİL — kart konteynerini doldurur',
	function () {
		// Önceden varsayılan '1' (kenardan kenara) idi; kullanıcı geri
		// bildirimiyle '0'a çevrildi — bare [qr_calisma_saatleri] artık
		// bulunduğu Elementor sütununun genişliğini doldurur, sayfaya
		// taşmaz. Kenardan kenara isteyen artık fullwidth="1" yazmalı.
		$html = qrms_cs_shortcode( array() );

		qrms_assert_false( false !== strpos( $html, 'qrms-cs--full' ), 'varsayılanda sınıf yok' );
		qrms_assert_contains( 'class="qrms-cs"', $html, 'sarmalayıcı durur' );
		qrms_assert_contains( 'qrms-cs-card', $html, 'kart durur' );
	}
);

qrms_test(
	'fullwidth=1 opt-in ile Elementor boxed kapsayıcıyı 100vw ile ezer',
	function () {
		$html = qrms_cs_shortcode( array( 'fullwidth' => '1' ) );

		qrms_assert_contains( 'qrms-cs--full', $html, 'full width sınıfı' );
		qrms_assert_contains( 'qrms-cs-inner', $html, 'içerik ortalanır' );
		qrms_assert_contains( 'qrms-cs-card', $html, 'kart durur' );
		qrms_assert_contains( 'qrms-cs-today-tag', $html, 'Bugün etiketi' );

		$css = file_get_contents( QRMS_PLUGIN_DIR . 'modules/qr-calisma-saatleri/assets/css/frontend.css' );

		qrms_assert_contains( 'width: 100vw', $css, 'viewport genişliği' );
		qrms_assert_contains( 'calc(50% - 50vw)', $css, 'kırılım hesabı' );
		qrms_assert_contains( 'overflow-x: clip', $css, 'yatay kaydırma yok' );
		qrms_assert_contains( '.elementor-widget:has(.qrms-cs--full)', $css, 'Elementor widget padding ezmesi' );
		qrms_assert_contains( '.e-con:has(.qrms-cs--full)', $css, 'Elementor container overflow ezmesi' );
		qrms_assert_contains( 'flex-wrap: nowrap', $css, 'gün ve saat tek satır' );
		qrms_assert_contains( 'max-width: 1100px', $css, 'içerik ortada kaplanır' );
	}
);

qrms_test(
	'fullwidth=0 dar sütunda kırılımı kapatır, kart aynı kalır',
	function () {
		$html = qrms_cs_shortcode( array( 'fullwidth' => '0' ) );

		qrms_assert_false( false !== strpos( $html, 'qrms-cs--full' ), 'sınıf yok' );
		qrms_assert_contains( 'class="qrms-cs"', $html, 'sarmalayıcı durur' );
		qrms_assert_contains( 'qrms-cs-card', $html, 'kart durur' );
		qrms_assert_contains( 'qrms-cs-inner', $html, 'iç sarmalayıcı durur' );
	}
);

qrms_test(
	'yönetim önizlemesi full-bleed kırılımı almaz',
	function () {
		$GLOBALS['qrms_test']['is_admin'] = true;

		$html = qrms_cs_shortcode( array() );

		qrms_assert_false( false !== strpos( $html, 'qrms-cs--full' ), 'admin kırılmaz' );
		qrms_assert_contains( 'qrms-cs-card', $html, 'önizleme kartı' );
	}
);

qrms_test(
	'kartın altındaki arama notu ÖN YÜZDEN de kaldırıldı, boşluk bırakmaz',
	function () {
		// Not, kısa kodun (yani canlı önizlemenin de) parçasıydı. Önizleme
		// kısa kodun kendisi olduğu için tek kaldırma yeri burasıydı; ayrı
		// bir şablon açmak önizlemeyle ön yüzü ayrıştırırdı.
		$html = qrms_cs_shortcode( array() );

		qrms_assert_false( false !== strpos( $html, 'qrms-cs-note' ), 'not bloğu yok' );
		qrms_assert_false( false !== strpos( $html, 'rezervasyon' ), 'not metni yok' );

		// Listeden sonra doğrudan kapanış geliyor: altta boş bir kutu kalmaz.
		qrms_assert_contains( "</ul>\n\t\t</div>", $html, 'listeden sonra boşluk yok' );

		$css = file_get_contents( QRMS_PLUGIN_DIR . 'modules/qr-calisma-saatleri/assets/css/frontend.css' );

		qrms_assert_false( false !== strpos( $css, '.qrms-cs-note' ), 'ölü CSS kalmadı' );

		// Liste ve kart tasarımının geri kalanı DEĞİŞMEDİ.
		qrms_assert_contains( 'qrms-cs-head', $html, 'başlık satırı durur' );
		qrms_assert_contains( 'qrms-cs-status', $html, 'açık/kapalı rozeti durur' );
		qrms_assert_contains( 'qrms-cs-today-tag', $html, 'bugün etiketi durur' );
		qrms_assert_same( 7, substr_count( $html, '<li class="qrms-cs-item' ), 'yedi gün de basılır' );
	}
);

qrms_test(
	'yönetim ekranı: yedi gün kartı, hızlı işlemler ve yeni metinler',
	function () {
		$_POST = array();

		ob_start();
		qrms_cs_admin_sayfasi();
		$html = ob_get_clean();

		// Gün kartları tek bir tabloya indirgenmedi: yedisi de kendi kartında.
		foreach ( qrms_cs_day_keys() as $key ) {
			qrms_assert_contains( 'name="qrms_cs[' . $key . '][open]"', $html, $key . ' açılış' );
			qrms_assert_contains( 'name="qrms_cs[' . $key . '][close]"', $html, $key . ' kapanış' );
		}

		qrms_assert_same( 7, substr_count( $html, 'class="qrms-cs-day"' ) + substr_count( $html, 'class="qrms-cs-day is-closed"' ), 'yedi gün kartı' );

		// Hızlı işlemler — beşi de duruyor, geri alma ile birlikte.
		foreach ( array( 'weekdays', 'weekend', 'all', 'open-all', 'close-all', 'undo' ) as $action ) {
			qrms_assert_contains( 'data-qrms-cs-action="' . $action . '"', $html, $action . ' düğmesi' );
		}

		qrms_assert_contains( 'id="qrms-cs-quick-day"', $html, 'kaynak gün seçici' );
		qrms_assert_contains( 'Hızlı işlemler', $html, 'hızlı işlemler başlığı' );

		// Yeni metinler.
		qrms_assert_contains( 'Açılış saati', $html, 'açılış etiketi' );
		qrms_assert_contains( 'Kapanış saati', $html, 'kapanış etiketi' );
		qrms_assert_contains( 'Liste görünümü', $html, 'görünüm başlığı' );
		qrms_assert_contains( 'Değişiklikleri kaydet', $html, 'kaydet düğmesi' );
		qrms_assert_contains( 'Açılış ve kapanış saatleri aynıysa restoran 24 saat açık kabul edilir.', $html, '24 saat notu' );
		qrms_assert_contains( 'Kapanış saati açılıştan önceyse çalışma süresi ertesi güne taşar.', $html, 'gece yarısı notu' );
		qrms_assert_contains( 'Kaydedilmemiş değişiklikleriniz var.', $html, 'kayıt uyarısı' );

		// Kısa kod BİLGİ ALANI kaldırıldı — kısa kodun kendisi duruyor.
		qrms_assert_false( false !== strpos( $html, '<code>[qr_calisma_saatleri]</code>' ), 'kısa kod kutusu yok' );
		qrms_assert_true( function_exists( 'qrms_cs_shortcode' ), 'kısa kod işlevi duruyor' );
	}
);

qrms_test(
	'kapalı günün saat alanları KİLİTLENMEZ — saatler kayıtta varsayılana düşmezdi',
	function () {
		// Eski davranış: kapalı günde alanlar disabled basılıyordu. Disabled
		// alan gönderilmez, qrms_cs_sanitize() de boş değeri varsayılanla
		// (09:00–22:00) doldurur — yani gün yeniden açıldığında restoranın
		// kendi saatleri kaybolmuş oluyordu.
		$_POST = array();

		update_option(
			QRMS_CS_OPTION,
			qrms_cs_sanitize( array( 'monday' => array( 'closed' => '1', 'open' => '11:00', 'close' => '23:30' ) ) )
		);

		ob_start();
		qrms_cs_admin_sayfasi();
		$html = ob_get_clean();

		qrms_assert_false( false !== strpos( $html, 'disabled' ), 'alan kilitlenmiyor' );
		qrms_assert_contains( 'class="qrms-cs-day is-closed"', $html, 'kart görsel olarak kapalı' );
		qrms_assert_contains( 'value="11:00"', $html, 'kapalı günün saati duruyor' );

		// Kapalı gün gönderilince saatler aynen korunur.
		$_POST = array(
			'qrms_cs_kaydet' => '1',
			'qrms_cs'        => array( 'monday' => array( 'closed' => '1', 'open' => '11:00', 'close' => '23:30' ) ),
		);

		ob_start();
		qrms_cs_admin_sayfasi();
		ob_end_clean();

		$monday = qrms_cs_get()['monday'];

		qrms_assert_true( $monday['closed'], 'gün kapalı' );
		qrms_assert_same( '11:00', $monday['open'], 'açılış korundu' );
		qrms_assert_same( '23:30', $monday['close'], 'kapanış korundu' );

		$_POST = array();
	}
);

qrms_test(
	'gün kartındaki durum etiketi PHP ve JS tarafında aynı üç dala sahiptir',
	function () {
		qrms_assert_same( array( 'is-shut', 'Kapalı' ), qrms_cs_admin_durum( array( 'closed' => true ) ), 'kapalı' );
		qrms_assert_same(
			array( 'is-open', '24 saat açık' ),
			qrms_cs_admin_durum( array( 'closed' => false, 'open' => '00:00', 'close' => '00:00' ) ),
			'24 saat'
		);
		qrms_assert_same(
			array( 'is-open', 'Açık' ),
			qrms_cs_admin_durum( array( 'closed' => false, 'open' => '09:00', 'close' => '22:00' ) ),
			'açık'
		);

		$js = file_get_contents( QRMS_PLUGIN_DIR . 'modules/qr-calisma-saatleri/assets/js/admin.js' );

		qrms_assert_contains( 'function stateLabel(closed, open, close)', $js, 'JS etiket fonksiyonu' );
		qrms_assert_contains( 'L.acik', $js, 'JS metni PHP\'den alır' );
		qrms_assert_contains( "getElementById('qrms-cs-quick-day')", $js, 'JS kaynak günü okur' );
		qrms_assert_contains( 'function restore(state)', $js, 'JS geri alma' );
		qrms_assert_contains( "addEventListener('beforeunload'", $js, 'kaydedilmemiş değişiklik uyarısı' );
	}
);


/* ---------------------------------------------------------------------------
 * 12. Toplu Fiyat Kampanyası
 *
 * Fiyat verisiyle DOĞRUDAN oynayan bir özellik olduğu için hesap katmanı
 * WordPress'ten tamamen bağımsız tutuldu: aşağıdaki fonksiyonların hepsi saf.
 * Yönetimdeki canlı önizleme, ön yüz render'ı ve bu testler aynı fonksiyonları
 * çağırır — dolayısıyla önizlemede görülen fiyat ile menüde çıkan fiyat tanım
 * gereği aynıdır.
 * ------------------------------------------------------------------------ */



/* P2 çeviri testleri (birleşme sonrası taşındı) */

echo "\nQR Çeviri (P0 köprü / çalışma saatleri)\n";

require_once QRMS_PLUGIN_DIR . 'modules/qr-ceviri/includes/ui-stringler.php';
require_once QRMS_PLUGIN_DIR . 'modules/qr-ceviri/includes/fiyat.php';
require_once QRMS_PLUGIN_DIR . 'modules/yorum-feedback/includes/settings.php';
require_once QRMS_PLUGIN_DIR . 'modules/qr-ceviri/includes/veri-kaynaklar.php';
require_once QRMS_PLUGIN_DIR . 'modules/qr-ceviri/includes/kaynaklar.php';
require_once QRMS_PLUGIN_DIR . 'modules/qr-calisma-saatleri/includes/hours.php';

qrms_test(
	'saat kaynak metinleri katalogda ve anahtarları kararlı',
	function () {
		$metinler = rma_ceviri_modul_stringleri( 'hours' );
		$beklenen = array(
			'Pazartesi',
			'Salı',
			'Çarşamba',
			'Perşembe',
			'Cuma',
			'Cumartesi',
			'Pazar',
			'Kapalı',
			'24 saat açık',
			'%1$s – %2$s',
			'Çalışma Saatleri',
			'Şu an açığız',
			'Şu an kapalıyız',
			'Bugün',
		);

		foreach ( $beklenen as $metin ) {
			qrms_assert_same(
				$metin,
				$metinler[ rma_ceviri_ui_anahtari( $metin ) ],
				$metin
			);
		}

		qrms_assert_same(
			'Pazartesi',
			rma_ceviri_guncel_orijinal( 0, 'hours', rma_ceviri_ui_anahtari( 'Pazartesi' ) ),
			'guncel orijinal'
		);
	}
);

qrms_test(
	'saat ön yüzü rma_ceviri_modul köprüsünü kullanır; çeviri yoksa Türkçe',
	function () {
		$kaynak = file_get_contents( QRMS_PLUGIN_DIR . 'modules/qr-calisma-saatleri/includes/hours.php' );

		qrms_assert_contains( "rma_ceviri_modul( 'hours'", $kaynak, 'köprü çağrısı' );
		qrms_assert_contains( "__( 'Pazartesi', 'qrms' )", $kaynak, 'textdomain gün adı' );
		qrms_assert_contains( "__( 'Kapalı', 'qrms' )", $kaynak, 'textdomain Kapalı' );
		qrms_assert_contains( "__( '24 saat açık', 'qrms' )", $kaynak, 'textdomain 24 saat' );
		qrms_assert_contains( "__( '%1\$s – %2\$s', 'qrms' )", $kaynak, 'textdomain biçim dizesi' );

		$sc = file_get_contents( QRMS_PLUGIN_DIR . 'modules/qr-calisma-saatleri/includes/shortcode.php' );
		qrms_assert_contains( "qrms_cs_cevir( __( 'Çalışma Saatleri', 'qrms' ) )", $sc, 'başlık hours' );
		qrms_assert_contains( "qrms_cs_cevir( __( 'Şu an açığız', 'qrms' ) )", $sc, 'durum açık hours' );
		qrms_assert_contains( "qrms_cs_cevir( __( 'Şu an kapalıyız', 'qrms' ) )", $sc, 'durum kapalı hours' );
		qrms_assert_contains( "qrms_cs_cevir( __( 'Kapanışa %d dk.', 'qrms' ) )", $sc, 'kapanışa hours' );
		qrms_assert_contains( "qrms_cs_cevir( __( 'Bugün', 'qrms' ) )", $sc, 'bugün hours' );

		$etiket = qrms_cs_day_labels();
		qrms_assert_same( 'Pazartesi', $etiket['monday'], 'Pazartesi' );
		qrms_assert_same( 'Pazar', $etiket['sunday'], 'Pazar' );
		qrms_assert_same( 'Kapalı', qrms_cs_format_day( array( 'closed' => true ) ), 'Kapalı' );
		qrms_assert_same(
			'24 saat açık',
			qrms_cs_format_day( array( 'closed' => false, 'open' => '00:00', 'close' => '00:00' ) ),
			'24 saat'
		);
		qrms_assert_same(
			'09:00 – 22:00',
			qrms_cs_format_day( array( 'closed' => false, 'open' => '09:00', 'close' => '22:00' ) ),
			'aralık biçimi'
		);
	}
);

echo "\nQR Çeviri (P0 köprü / kilit ekranı)\n";

qrms_test(
	'durum: açık / kapanışa az kaldı / kapalı + sonraki açılış, gece yarısını aşan mesai',
	function () {
		$h = qrms_cs_defaults(); // her gün 09:00–22:00
		$h['monday']['closed'] = true;
		$h['friday']   = array( 'closed' => false, 'open' => '18:00', 'close' => '02:00' );

		// 2026-11-29 Pazar (UTC stub).
		$d = qrms_cs_durum( strtotime( '2026-11-29 12:00:00 UTC' ), $h );
		qrms_assert_same( 'open', $d['durum'], 'öğlen açık' );

		$d = qrms_cs_durum( strtotime( '2026-11-29 21:45:00 UTC' ), $h );
		qrms_assert_same( 'closing', $d['durum'], 'kapanışa 15 dk' );
		qrms_assert_same( 15, $d['kalan'], 'kalan dakika' );

		$d = qrms_cs_durum( strtotime( '2026-11-29 23:10:00 UTC' ), $h );
		qrms_assert_same( 'closed', $d['durum'], 'gece kapalı' );
		qrms_assert_same( 'tuesday', $d['sonraki']['key'], 'pazartesi kapalı → salı açılır' );
		qrms_assert_same( 2, $d['sonraki']['gun'], 'iki gün sonra' );

		$d = qrms_cs_durum( strtotime( '2026-11-29 07:00:00 UTC' ), $h );
		qrms_assert_same( 0, $d['sonraki']['gun'], 'sabah: bugün açılır' );

		// Cuma 18:00–02:00 → Cumartesi 01:40 hâlâ açık, kapanışa 20 dk.
		$d = qrms_cs_durum( strtotime( '2026-11-28 01:40:00 UTC' ), $h );
		qrms_assert_same( 'closing', $d['durum'], 'gece yarısını aşan mesai' );
		qrms_assert_same( 20, $d['kalan'], 'önceki günden kalan' );

		$html = qrms_cs_shortcode( array() );
		qrms_assert_false( false !== strpos( $html, 'qrms-cs-fill' ), 'noktalı dolgu kaldırıldı' );
		qrms_assert_contains( 'data-cs=', $html, 'önbellek için istemci verisi' );
	}
);
