<?php
/**
 * Paket Sipariş: ön yüz kökü ve varlıkları.
 *
 * Tek giriş noktası restoran-menu'nün `rma_menu_cikti` filtresidir: CSS/JS
 * ve kök HTML yalnızca menü kısa kodu basıldığında, yalnızca
 * qrms_paket_siparis_aktif_mi() VE qrms_paket_siparis_ziyaretci_uygun_mu()
 * true iken eklenir. Aksi halde menü çıktısı aynen döner.
 *
 * @package QR_Menu_Suite
 */

defined( 'ABSPATH' ) || exit;

/**
 * Ön yüz bu istekte basılmalı mı?
 *
 * Restoran kapalı ve davranış "gizle" ise akış hiç basılmaz.
 *
 * @param array $ayar Ayarlar.
 * @return bool
 */
function qrms_ps_onyuz_basilsin_mi( $ayar ) {
	if ( is_admin() || ! qrms_paket_siparis_aktif_mi() || ! qrms_paket_siparis_ziyaretci_uygun_mu() ) {
		return false;
	}

	return ! ( qrms_ps_saat_kapali_mi( $ayar ) && 'gizle' === $ayar['kapali_davranis'] );
}

/**
 * KVKK aydınlatma/açık rıza sayfası: WordPress gizlilik sayfası, yoksa
 * Yorumlar modülündeki aydınlatma metni bağlantısı.
 *
 * @return string
 */
function qrms_ps_kvkk_url() {
	$url = function_exists( 'get_privacy_policy_url' ) ? (string) get_privacy_policy_url() : '';
	if ( '' === $url && function_exists( 'qrm_pro_consent_page_url' ) ) {
		$url = (string) qrm_pro_consent_page_url();
	}

	return $url;
}

/**
 * `rma_menu_cikti` filtresi: uygun ziyaretçide kökü ekler, varlıkları kuyruğa alır.
 *
 * @param string $cikti Menü HTML'i.
 * @return string
 */
function qrms_ps_menu_cikti( $cikti ) {
	static $basildi = false;

	$ayar = qrms_paket_siparis_ayarlar();
	if ( $basildi || ! qrms_ps_onyuz_basilsin_mi( $ayar ) ) {
		return $cikti;
	}
	$basildi = true;

	$css = 'modules/qr-paket-siparis/assets/css/onyuz.css';
	$js  = 'modules/qr-paket-siparis/assets/js/onyuz.js';

	wp_enqueue_style( 'qrms-ps-onyuz', QRMS_PLUGIN_URL . $css, array(), QRMS_Helpers::asset_version( $css ) );
	wp_enqueue_script(
		'qrms-ps-onyuz',
		QRMS_PLUGIN_URL . $js,
		array(),
		QRMS_Helpers::asset_version( $js ),
		array(
			'in_footer' => true,
			'strategy'  => 'defer',
		)
	);

	$odemeler = array();
	foreach ( qrms_ps_acik_odemeler( $ayar ) as $anahtar => $etiket ) {
		$odemeler[] = array(
			'k' => $anahtar,
			'e' => $etiket,
		);
	}

	$kapali = qrms_ps_saat_kapali_mi( $ayar );

	wp_localize_script(
		'qrms-ps-onyuz',
		'QRMS_PS_ON',
		array(
			'uc'         => esc_url_raw( rest_url( 'qrms/v1/paket-siparis' ) ),
			'nonce'      => wp_create_nonce( QRMS_PS_NONCE ),
			'min'        => (float) $ayar['min_tutar'],
			'kapali'     => $kapali ? (string) $ayar['kapali_mesaj'] : '',
			'adetTavan'  => QRMS_PS_ADET_TAVAN,
			'satirTavan' => QRMS_PS_SATIR_TAVAN,
			'odemeler'   => $odemeler,
			'kvkk'       => (string) $ayar['kvkk_metni'],
			'kvkkUrl'    => esc_url_raw( qrms_ps_kvkk_url() ),
			'teslimat'   => (string) $ayar['teslimat_notu'],
			'hazirlik'   => (string) $ayar['hazirlik_suresi_metni'],
			'buton'      => (string) $ayar['buton_metni'],
			'para'       => __( '%s ₺', 'qrms' ),
			'yerel'      => str_replace( '_', '-', determine_locale() ),
			'i18n'       => array(
				'ekle'       => __( '+ Sepet', 'qrms' ),
				'eklendi'    => __( 'Paket sepetine eklendi.', 'qrms' ),
				'secenekli'  => __( 'Bu ürün için seçenekler var, lütfen WhatsApp\'tan yazın.', 'qrms' ),
				'adet'       => __( 'Adet', 'qrms' ),
				'azalt'      => __( 'Azalt', 'qrms' ),
				'arttir'     => __( 'Arttır', 'qrms' ),
				'sil'        => __( 'Sil', 'qrms' ),
				'urunNotu'   => __( 'Ürün notu (isteğe bağlı)', 'qrms' ),
				'cubuk'      => __( 'Paket sepeti', 'qrms' ),
				'urunSayisi' => __( '%d ürün', 'qrms' ),
				'baslik'     => __( 'Paket sepetiniz', 'qrms' ),
				'formBaslik' => __( 'Teslimat bilgileri', 'qrms' ),
				'kapat'      => __( 'Kapat', 'qrms' ),
				'geri'       => __( 'Sepete dön', 'qrms' ),
				'toplam'     => __( 'Toplam', 'qrms' ),
				'bos'        => __( 'Paket sepetiniz boş.', 'qrms' ),
				'eksik'      => __( 'En az sipariş tutarına %s kaldı.', 'qrms' ),
				'ad'         => __( 'Ad soyad', 'qrms' ),
				'telefon'    => __( 'Telefon', 'qrms' ),
				'adres'      => __( 'Teslimat adresi', 'qrms' ),
				'odeme'      => __( 'Kapıda ödeme tercihi', 'qrms' ),
				'odemeNot'   => __( 'Ödeme sitemizden alınmaz.', 'qrms' ),
				'not'        => __( 'Sipariş notu (isteğe bağlı)', 'qrms' ),
				'zorunlu'    => __( 'zorunlu', 'qrms' ),
				'kvkkLink'   => __( 'Aydınlatma metni', 'qrms' ),
				'gonder'     => __( 'WhatsApp ile gönder', 'qrms' ),
				'gonderiliyor' => __( 'Hazırlanıyor…', 'qrms' ),
				'hataGenel'  => __( 'Sipariş hazırlanamadı. Bağlantınızı kontrol edip tekrar deneyin.', 'qrms' ),
				'hataAlan'   => __( 'Lütfen işaretli alanları düzeltin.', 'qrms' ),
				'adGerek'    => __( 'Ad soyad gerekli.', 'qrms' ),
				'telGerek'   => __( 'Geçerli bir telefon numarası girin.', 'qrms' ),
				'adresGerek' => __( 'Teslimat adresi gerekli.', 'qrms' ),
				'odemeGerek' => __( 'Bir ödeme tercihi seçin.', 'qrms' ),
				'kvkkGerek'  => __( 'Devam etmek için onay kutusunu işaretleyin.', 'qrms' ),
				'tavan'      => __( 'Bir üründen en çok %d adet eklenebilir.', 'qrms' ),
			),
		)
	);

	return $cikti . '<div id="qrms-ps-root" class="qrms-ps-root" hidden></div>';
}
