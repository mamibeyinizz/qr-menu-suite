<?php
/**
 * Kısa kod: [qmo_sepet] — menüden direkt sipariş.
 *
 * OTURUM KOŞULU: Sepet yalnızca geçerli bir masa oturumu varken render
 * edilir (HMAC imzalı `qr_masa_token` çerezi). Cookie yalnızca kayıtlı
 * bir `?masa=` QR'ı okutulduğunda yazılır; doğrudan siteye giren
 * ziyaretçide boş string döner. Yöneticiler (manage_options) masa-dogrulama.php
 * ile aynı gerekçeyle muaf tutulur — test/geliştirme kolaylığı.
 *
 * Sipariş `POST /wp-json/qrservis/v1/order` ucuna gider (rest-order.php).
 *
 * @package QR_Menu_Official
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// WPCode / Code Snippets üzerindeki eski "QMO Sepet — Menüden Direkt
// Sipariş" snippet'i hâlâ [qmo_sepet] kaydediyorsa WordPress son
// add_shortcode çağrısını tutar — hangisinin kazandığı yükleme sırasına
// bağlıdır. Eski snippet'i kapatın; aksi halde bu kayıt ezilebilir.
add_shortcode( 'qmo_sepet', 'qmo_sepet_shortcode' );

/**
 * Sepetin gösterilip gösterilmeyeceğine karar verir.
 *
 * qmo_oturum() HMAC çerezini doğrular; çerez yalnızca geçerli bir masa
 * QR'ı okutulunca yazılır. Sayfa kilidi (qmo_korumali_sayfa_mi) bundan
 * bağımsızdır ve varsayılan kapalıdır — o yüzden genel kilit "oturum
 * açık" saymaz.
 *
 * @return bool
 */
if ( ! function_exists( 'qmo_sepet_izinli_mi' ) ) {
	function qmo_sepet_izinli_mi() {
		// masa-dogrulama.php: yöneticiler kilitlenmez.
		if ( function_exists( 'is_user_logged_in' ) && is_user_logged_in() && current_user_can( 'manage_options' ) ) {
			return true;
		}

		return function_exists( 'qmo_oturum' ) && (bool) qmo_oturum();
	}
}

/**
 * 1 TL'nin USD/EUR karşılığı. Yaklaşık fiyat satırı için.
 *
 * @return array{USD:float,EUR:float}
 */
if ( ! function_exists( 'qmo_sepet_kur' ) ) {
	function qmo_sepet_kur() {
		$saklanan = get_transient( 'qmo_sepet_kur' );
		if ( is_array( $saklanan ) && isset( $saklanan['USD'], $saklanan['EUR'] ) ) {
			return array(
				'USD' => (float) $saklanan['USD'],
				'EUR' => (float) $saklanan['EUR'],
			);
		}

		$kur = array(
			'USD' => 0.0207,
			'EUR' => 0.0179,
		);

		if ( function_exists( 'wp_remote_get' ) ) {
			$yanit = wp_remote_get( 'https://open.er-api.com/v6/latest/TRY', array( 'timeout' => 3 ) );
			if ( ! is_wp_error( $yanit ) ) {
				$data = json_decode( wp_remote_retrieve_body( $yanit ), true );
				$usd  = isset( $data['rates']['USD'] ) ? (float) $data['rates']['USD'] : 0.0;
				$eur  = isset( $data['rates']['EUR'] ) ? (float) $data['rates']['EUR'] : 0.0;

				// GÜVENLİK/SAĞLAMLIK: üçüncü taraf yanıtı doğrulanmadan doğrudan
				// müşteriye gösterilen fiyata dönüşüyordu. Sağlayıcı bozuk/boş bir
				// gövde (0, negatif, aşırı büyük bir değer) dönerse yanlış bir
				// yaklaşık fiyat basılmasın diye makul bir aralıkla sınırlanır;
				// aralık dışında kalırsa yukarıdaki sabit yedek kur korunur.
				if ( $usd > 0.00001 && $usd < 2 && $eur > 0.00001 && $eur < 2 ) {
					$kur['USD'] = $usd;
					$kur['EUR'] = $eur;
				}
			}
		}

		set_transient( 'qmo_sepet_kur', $kur, 12 * HOUR_IN_SECONDS );

		return $kur;
	}
}

/**
 * Sipariş REST adresi.
 *
 * @return string
 */
if ( ! function_exists( 'qmo_sepet_order_url' ) ) {
	function qmo_sepet_order_url() {
		if ( function_exists( 'rest_url' ) ) {
			return esc_url_raw( rest_url( 'qrservis/v1/order' ) );
		}

		return esc_url_raw( home_url( '/wp-json/qrservis/v1/order' ) );
	}
}

/**
 * "Sepet ile Sipariş" anahtarı açık mı?
 *
 * Option yoksa (hiç kaydedilmemiş) kapalı kabul edilir — opt-in.
 *
 * @return bool
 */
if ( ! function_exists( 'qmo_sepet_aktif_mi' ) ) {
	function qmo_sepet_aktif_mi() {
		if ( (int) get_option( 'qmo_sepet_aktif', 0 ) !== 1 ) {
			return false; // Önce ucuz kontrol: kapalıyken bağlantı option'ları okunmaz.
		}
		// Site anahtarıyla bağlı, servis hesabı yok: sipariş yalnız "Siparişler uygulamada"
		// yolundan (sipariş akışı açık → createQrOrder) gider. Akış kapalıyken ('wp' modu)
		// sipariş calls'a servis hesabıyla yazılır; o zaman sepet gösterilmez — müşteri
		// sepeti doldurup hata almasın. Servis hesabı olan / bağlanmamış sitede eski davranış.
		if ( ! ( class_exists( 'QMO_Baglanti' ) && QMO_Baglanti::sa_ozellikleri_kapali() ) ) {
			return true;
		}

		return class_exists( 'RMA_Siparis_Akisi' ) && RMA_Siparis_Akisi::aktif();
	}
}

/**
 * Menü HTML'inin sonuna sepeti ekler — yalnızca ayar açıksa.
 *
 * restoran-menu `shortcode_menu()` burayı function_exists ile çağırır;
 * qr-chatbot yüklü değilse menü çıktısı değişmez.
 *
 * @param string $cikti Menü shortcode çıktısı.
 * @return string
 */
if ( ! function_exists( 'qmo_sepet_menuye_ekle' ) ) {
	function qmo_sepet_menuye_ekle( $cikti ) {
		if ( ! qmo_sepet_aktif_mi() ) {
			return (string) $cikti;
		}

		return (string) $cikti . qmo_sepet_shortcode();
	}
}

/**
 * Bu istekte sepet HTML'i basıldı mı?
 *
 * Aynı sayfada otomatik enjeksiyon + elle [qmo_sepet] çakışmasın diye
 * shortcode bir kez çıktı verdikten sonra bayrak kalkar. $ata verilirse
 * bayrağı yazar (testler false geçerek sıfırlar); null yalnızca okur.
 *
 * @param bool|null $ata true/false atar, null okur.
 * @return bool
 */
if ( ! function_exists( 'qmo_sepet_istekte_basildi' ) ) {
	function qmo_sepet_istekte_basildi( $ata = null ) {
		static $basildi = false;
		if ( null !== $ata ) {
			$basildi = (bool) $ata;
		}
		return $basildi;
	}
}

/**
 * Sepet çıktısı.
 *
 * Aynı istekte ikinci kez çağrılırsa boş döner: otomatik menü enjeksiyonu
 * ile elle yazılmış [qmo_sepet] aynı sayfada id="qmo-sepet-root" çakışması
 * üretmesin. Bayrak yalnızca HTML basıldığında kalkar; izin yokken boş
 * dönüş sonraki denemeyi engellemez.
 *
 * @return string
 */
if ( ! function_exists( 'qmo_sepet_shortcode' ) ) {
	function qmo_sepet_shortcode() {
		if ( qmo_sepet_istekte_basildi() ) {
			return '';
		}

		// Sadece geçerli masa oturumu olan müşterilere (ve yöneticilere) göster.
		if ( ! qmo_sepet_izinli_mi() ) {
			return '';
		}

		qmo_sepet_istekte_basildi( true );

		if ( function_exists( 'qmo_asset_enqueue' ) ) {
			qmo_asset_enqueue( 'qmo-sepet' );
		}

		$oturum = function_exists( 'qmo_oturum' ) ? qmo_oturum() : false;
		$masa   = ( is_array( $oturum ) && ! empty( $oturum['masa'] ) )
			? sanitize_title( (string) $oturum['masa'] )
			: '';

		wp_localize_script(
			'qmo-sepet',
			'qmoSepet',
			array(
				'endpoint'  => qmo_sepet_order_url(),
				'restNonce' => wp_create_nonce( 'wp_rest' ),
				'kur'       => qmo_sepet_kur(),
				'ajaxUrl'   => admin_url( 'admin-ajax.php' ),
				'nonce'     => wp_create_nonce( QMO_NONCE_ACTION ),
				'analitik'  => class_exists( 'QRMS_Analitik' ),
				// HMAC oturumundaki slug; sepet.js depolama anahtarı buna bağlı.
				// Ham çerez httponly olduğu için JS buradan okur, çerezden değil.
				'masa'      => $masa,
				// Tüm diller: menü sayfası cache'lenebilir; tek dil ilk
				// ziyaretçiyi kilitler (splash data-sp-* ile aynı gerekçe).
				// Boşsa sepet.js iç tablosu yedek. Modül kapalıysa [].
				'i18n'      => function_exists( 'qmo_ceviri_cart_js_metinleri' )
					? qmo_ceviri_cart_js_metinleri()
					: array(),
				'para'      => function_exists( 'rma_ceviri_fiyat_js_kaliplari' )
					? rma_ceviri_fiyat_js_kaliplari()
					: array(
						'fiyat' => array( 'tr' => '{n} ₺' ),
					),
			)
		);

		// Hap, chatbot düğmesinin KARŞI kenarında durur (chatbot sağdaysa sol, soldaysa sağ).
		// Aynı kenara düşerse sepet.js onu chatbot düğmesinin üstüne istifler.
		$bar_sag = function_exists( 'qmo_chatbot_ayar' ) && 'left' === qmo_chatbot_ayar( 'qmo_chatbot_position' );

		ob_start();
		?>
		<div class="qmo-sepet-root" id="qmo-sepet-root">

			<div class="qmo-bar<?php echo $bar_sag ? ' qmo-bar--sag' : ''; ?>" id="qmo-bar" role="button" tabindex="0" aria-label="<?php echo esc_attr( qmo_ceviri_cart( __( 'Sepeti aç', 'qrms' ) ) ); ?>">
				<svg class="qmo-bar-ikon" viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" focusable="false" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="9" cy="20" r="1.5"/><circle cx="18" cy="20" r="1.5"/><path d="M2 3h3l2.7 12.4a1 1 0 0 0 1 .8h8.9a1 1 0 0 0 1-.8L20 7H6"/></svg>
				<span class="qmo-bar-badge" id="qmo-badge">0</span>
				<span class="qmo-bar-r" id="qmo-bar-tot"><?php echo esc_html( function_exists( 'rma_ceviri_fiyat' ) ? rma_ceviri_fiyat( 0 ) : '0 ₺' ); ?></span>
			</div>

			<div class="qmo-ov" id="qmo-ov"></div>

			<div class="qmo-dr" id="qmo-dr" role="dialog" aria-label="<?php echo esc_attr( qmo_ceviri_cart( __( 'Sepet', 'qrms' ) ) ); ?>">
				<div class="qmo-dr-h">
					<div class="qmo-dr-bas">
						<h3 id="qmo-dr-title"><?php echo esc_html( qmo_ceviri_cart( __( 'Sepetiniz', 'qrms' ) ) ); ?></h3>
						<span class="qmo-dr-sub" id="qmo-dr-sub"></span>
					</div>
					<button type="button" class="qmo-x" id="qmo-x" aria-label="<?php echo esc_attr( qmo_ceviri_cart( __( 'Kapat', 'qrms' ) ) ); ?>">×</button>
				</div>

				<div class="qmo-list" id="qmo-list"></div>

				<div class="qmo-ft">
					<div class="qmo-tot">
						<b id="qmo-t-top"><?php echo esc_html( qmo_ceviri_cart( __( 'Toplam', 'qrms' ) ) ); ?></b>
						<span id="qmo-tot"><?php echo esc_html( function_exists( 'rma_ceviri_fiyat' ) ? rma_ceviri_fiyat( 0 ) : '0 ₺' ); ?></span>
					</div>
					<div class="qmo-yak" id="qmo-yak"></div>
					<div class="qmo-tl" id="qmo-tl-not"></div>
					<button type="button" class="qmo-send" id="qmo-send"><?php echo esc_html( qmo_ceviri_cart( __( 'Siparişi Gönder', 'qrms' ) ) ); ?></button>
				</div>
			</div>

			<div class="qmo-toast" id="qmo-toast"></div>
		</div>
		<?php
		return ob_get_clean();
	}
}
