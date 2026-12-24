<?php
/**
 * Paket Sipariş: tek option (qrms_paket_siparis), varsayılanlar, temizleme,
 * mesaj üretimi ve görünürlük yardımcıları.
 *
 * Bu dosya yalnızca fonksiyon tanımlar; hiçbir hook kaydetmez.
 *
 * @package QR_Menu_Suite
 */

defined( 'ABSPATH' ) || exit;

if ( ! defined( 'QRMS_PS_OPTION' ) ) {
	define( 'QRMS_PS_OPTION', 'qrms_paket_siparis' );
}

/*
 * Numara doğrulaması chatbot'taki WhatsApp düğmesiyle AYNI fonksiyondan gelir
 * (qmo_wa_numara_temizle). Dosya yalnızca function_exists korumalı tanımlar
 * içerir, hook kaydetmez; chatbot modülü kapalıyken de güvenle yüklenir.
 */
require_once QRMS_PLUGIN_DIR . 'modules/qr-chatbot/includes/shortcode-whatsapp.php';

/** Mesaj şablonunun uyarı eşiği (karakter). */
if ( ! defined( 'QRMS_PS_MESAJ_UYARI' ) ) {
	define( 'QRMS_PS_MESAJ_UYARI', 1500 );
}

/**
 * Modülün bu istekte yükleyici tarafından başlatıldığını işaretler / okur.
 *
 * Yalnızca qrms_module_qr_paket_siparis_init() true ile çağırır. İşaret tek
 * başına yetmez: qrms_paket_siparis_aktif_mi() lisans listesine de bakar.
 *
 * @param bool|null $isaretle true: işaretle; null: oku.
 * @return bool
 */
function qrms_ps_yuklendi( $isaretle = null ) {
	static $yuklendi = false;

	if ( true === $isaretle ) {
		$yuklendi = true;
	}

	return $yuklendi;
}

/**
 * Ödeme seçeneği anahtarları => etiket.
 *
 * @return array<string,string>
 */
function qrms_ps_odeme_turleri() {
	return array(
		'nakit'       => __( 'Nakit', 'qrms' ),
		'kart'        => __( 'Kredi / banka kartı', 'qrms' ),
		'yemek_karti' => __( 'Yemek kartı', 'qrms' ),
	);
}

/**
 * Varsayılan ayarlar.
 *
 * @return array
 */
function qrms_paket_siparis_varsayilan() {
	return array(
		'enabled'               => false,
		'wa_numara'             => '',
		'min_tutar'             => 0,
		'saate_bagla'           => false,
		'kapali_davranis'       => 'gizle',
		'kapali_mesaj'          => __( 'Şu anda paket sipariş almıyoruz. Çalışma saatlerimizde tekrar deneyin.', 'qrms' ),
		'teslimat_notu'         => '',
		'hazirlik_suresi_metni' => '',
		'odeme'                 => array(
			'nakit'       => true,
			'kart'        => true,
			'yemek_karti' => false,
		),
		'odeme_ozel'            => array(),
		'kvkk_metni'            => __( 'Siparişimin hazırlanması için ad, telefon ve adres bilgilerimin işlenmesini kabul ediyorum.', 'qrms' ),
		'mesaj_sablonu'         => __( "Merhaba, paket sipariş vermek istiyorum.\n\n{urunler}\n\nToplam: {toplam}\nÖdeme: {odeme}\n\nAd: {ad}\nTelefon: {telefon}\nAdres: {adres}\nNot: {not}", 'qrms' ),
		'urun_satiri'           => '{adet} x {urun} — {tutar}',
		'buton_metni'           => __( 'Paket Sipariş', 'qrms' ),
	);
}

/**
 * Kayıtlı ayarlar, varsayılanlarla birleşmiş.
 *
 * @return array
 */
function qrms_paket_siparis_ayarlar() {
	$kayitli = get_option( QRMS_PS_OPTION, array() );
	$vars    = qrms_paket_siparis_varsayilan();

	if ( ! is_array( $kayitli ) ) {
		return $vars;
	}

	$ayar          = array_merge( $vars, array_intersect_key( $kayitli, $vars ) );
	$ayar['odeme'] = array_merge( $vars['odeme'], is_array( $ayar['odeme'] ) ? $ayar['odeme'] : array() );

	return $ayar;
}

/**
 * Numarayı wa.me biçimine çevirir; geçersizse boş döner.
 *
 * @param string $ham Girdi.
 * @return string
 */
function qrms_ps_numara( $ham ) {
	return qmo_wa_numara_temizle( (string) $ham );
}

/**
 * Ham form girdisini temizler.
 *
 * Numara boş değil ama geçersizse önceki kayıtlı numara korunur ve hata
 * eklenir. Geçerli numara yoksa "enabled" sunucu tarafında da kapatılır.
 *
 * @param mixed      $raw     Ham girdi (wp_unslash edilmiş).
 * @param array|null $onceki  Önceki ayarlar; null ise kayıtlı olan okunur.
 * @param array      $hatalar Hata kodları buraya eklenir.
 * @return array
 */
function qrms_paket_siparis_sanitize( $raw, $onceki = null, &$hatalar = array() ) {
	$raw    = is_array( $raw ) ? $raw : array();
	$vars   = qrms_paket_siparis_varsayilan();
	$onceki = is_array( $onceki ) ? array_merge( $vars, $onceki ) : qrms_paket_siparis_ayarlar();
	$temiz  = array();

	$metin = static function ( $anahtar, $sinir = 200 ) use ( $raw ) {
		$deger = isset( $raw[ $anahtar ] ) && is_scalar( $raw[ $anahtar ] ) ? sanitize_text_field( (string) $raw[ $anahtar ] ) : '';
		return function_exists( 'mb_substr' ) ? mb_substr( $deger, 0, $sinir ) : substr( $deger, 0, $sinir );
	};
	$uzun  = static function ( $anahtar, $sinir = 1000 ) use ( $raw ) {
		$deger = isset( $raw[ $anahtar ] ) && is_scalar( $raw[ $anahtar ] ) ? sanitize_textarea_field( (string) $raw[ $anahtar ] ) : '';
		return function_exists( 'mb_substr' ) ? mb_substr( $deger, 0, $sinir ) : substr( $deger, 0, $sinir );
	};

	// Numara.
	$ham_numara = isset( $raw['wa_numara'] ) && is_scalar( $raw['wa_numara'] ) ? trim( sanitize_text_field( (string) $raw['wa_numara'] ) ) : '';
	if ( '' === $ham_numara ) {
		$temiz['wa_numara'] = '';
	} else {
		$numara = qrms_ps_numara( $ham_numara );
		if ( '' === $numara ) {
			$hatalar[]          = 'numara_gecersiz';
			$temiz['wa_numara'] = qrms_ps_numara( $onceki['wa_numara'] );
		} else {
			$temiz['wa_numara'] = $numara;
		}
	}

	$temiz['enabled'] = ! empty( $raw['enabled'] ) && '' !== $temiz['wa_numara'];
	if ( ! empty( $raw['enabled'] ) && '' === $temiz['wa_numara'] ) {
		$hatalar[] = 'acilamadi';
	}

	$tutar              = isset( $raw['min_tutar'] ) && is_scalar( $raw['min_tutar'] ) ? str_replace( ',', '.', (string) $raw['min_tutar'] ) : '0';
	$tutar              = is_numeric( $tutar ) ? (float) $tutar : 0.0;
	$temiz['min_tutar'] = round( max( 0.0, min( $tutar, 1000000.0 ) ), 2 );

	$temiz['saate_bagla']     = ! empty( $raw['saate_bagla'] );
	$davranis                 = isset( $raw['kapali_davranis'] ) ? sanitize_key( (string) $raw['kapali_davranis'] ) : '';
	$temiz['kapali_davranis'] = in_array( $davranis, array( 'gizle', 'mesaj' ), true ) ? $davranis : 'gizle';
	$temiz['kapali_mesaj']    = $uzun( 'kapali_mesaj', 300 );

	$temiz['teslimat_notu']         = $uzun( 'teslimat_notu', 500 );
	$temiz['hazirlik_suresi_metni'] = $metin( 'hazirlik_suresi_metni', 100 );

	$odeme_raw      = isset( $raw['odeme'] ) && is_array( $raw['odeme'] ) ? $raw['odeme'] : array();
	$temiz['odeme'] = array();
	foreach ( array_keys( qrms_ps_odeme_turleri() ) as $tur ) {
		$temiz['odeme'][ $tur ] = ! empty( $odeme_raw[ $tur ] );
	}

	$ozel_raw            = isset( $raw['odeme_ozel'] ) && is_array( $raw['odeme_ozel'] ) ? array_values( $raw['odeme_ozel'] ) : array();
	$temiz['odeme_ozel'] = array();
	foreach ( $ozel_raw as $ozel ) {
		$ozel = is_scalar( $ozel ) ? trim( sanitize_text_field( (string) $ozel ) ) : '';
		if ( '' !== $ozel ) {
			$temiz['odeme_ozel'][] = function_exists( 'mb_substr' ) ? mb_substr( $ozel, 0, 60 ) : substr( $ozel, 0, 60 );
		}
		if ( 3 === count( $temiz['odeme_ozel'] ) ) {
			break;
		}
	}

	$temiz['kvkk_metni']    = $uzun( 'kvkk_metni', 500 );
	$temiz['mesaj_sablonu'] = $uzun( 'mesaj_sablonu', 4000 );
	if ( '' === trim( $temiz['mesaj_sablonu'] ) ) {
		$temiz['mesaj_sablonu'] = $vars['mesaj_sablonu'];
	}
	$temiz['urun_satiri'] = $metin( 'urun_satiri', 120 );
	if ( '' === $temiz['urun_satiri'] ) {
		$temiz['urun_satiri'] = $vars['urun_satiri'];
	}
	$temiz['buton_metni'] = $metin( 'buton_metni', 40 );
	if ( '' === $temiz['buton_metni'] ) {
		$temiz['buton_metni'] = $vars['buton_metni'];
	}

	return $temiz;
}

/**
 * Tutarı metne çevirir (menüdeki gibi: kuruş yoksa ondalık yazılmaz).
 *
 * @param float $tutar Tutar.
 * @return string
 */
function qrms_ps_tutar( $tutar ) {
	/* translators: %s: tutar */
	return sprintf( __( '%s ₺', 'qrms' ), number_format_i18n( (float) $tutar, abs( $tutar - round( $tutar ) ) < 0.005 ? 0 : 2 ) );
}

/**
 * Önizleme ve test mesajı için örnek sepet / müşteri.
 *
 * @return array{urunler:array<int,array{adet:int,urun:string,fiyat:float}>,odeme:string,ad:string,telefon:string,adres:string,not:string}
 */
function qrms_ps_ornek_sepet() {
	return array(
		'urunler' => array(
			array( 'adet' => 2, 'urun' => __( 'Adana Dürüm', 'qrms' ), 'fiyat' => 180.0 ),
			array( 'adet' => 1, 'urun' => __( 'Ayran', 'qrms' ), 'fiyat' => 35.0 ),
		),
		'odeme'   => __( 'Nakit', 'qrms' ),
		'ad'      => __( 'Ayşe Yılmaz', 'qrms' ),
		'telefon' => '0532 000 00 00',
		'adres'   => __( 'Örnek Mah. Deneme Sk. No: 1', 'qrms' ),
		'not'     => __( 'Zili çalmayın.', 'qrms' ),
	);
}

/**
 * Şablon + sepetten WhatsApp mesaj metnini üretir.
 *
 * Değişkenler: {urunler} {toplam} {odeme} {ad} {telefon} {adres} {not};
 * ürün satırında {adet} {urun} {tutar}. JS önizleme aynı dallanmayı izler
 * (assets/js/admin.js).
 *
 * @param array $ayar  Ayarlar.
 * @param array $sepet qrms_ps_ornek_sepet() biçiminde sepet.
 * @return string
 */
function qrms_paket_siparis_mesaj( $ayar, $sepet ) {
	$satirlar = array();
	$toplam   = 0.0;

	foreach ( (array) $sepet['urunler'] as $u ) {
		$tutar      = (int) $u['adet'] * (float) $u['fiyat'];
		$toplam    += $tutar;
		$satirlar[] = strtr(
			(string) $ayar['urun_satiri'],
			array(
				'{adet}'  => (string) (int) $u['adet'],
				'{urun}'  => (string) $u['urun'],
				'{tutar}' => qrms_ps_tutar( $tutar ),
			)
		);
	}

	return strtr(
		(string) $ayar['mesaj_sablonu'],
		array(
			'{urunler}' => implode( "\n", $satirlar ),
			'{toplam}'  => qrms_ps_tutar( $toplam ),
			'{odeme}'   => (string) $sepet['odeme'],
			'{ad}'      => (string) $sepet['ad'],
			'{telefon}' => (string) $sepet['telefon'],
			'{adres}'   => (string) $sepet['adres'],
			'{not}'     => (string) $sepet['not'],
		)
	);
}

/**
 * Metnin karakter sayısı (çok baytlı güvenli).
 *
 * @param string $metin Metin.
 * @return int
 */
function qrms_ps_uzunluk( $metin ) {
	return function_exists( 'mb_strlen' ) ? mb_strlen( (string) $metin, 'UTF-8' ) : strlen( (string) $metin );
}

/**
 * Paket Sipariş bu istekte etkin mi? (modül yüklü + lisansta + açık + numara geçerli)
 *
 * @return bool
 */
function qrms_paket_siparis_aktif_mi() {
	if ( ! qrms_ps_yuklendi() || ! class_exists( 'QRMS_Module_Loader' ) || ! QRMS_Module_Loader::is_module_active( 'qr-paket-siparis' ) ) {
		return false;
	}

	$ayar = qrms_paket_siparis_ayarlar();

	return ! empty( $ayar['enabled'] ) && '' !== qrms_ps_numara( $ayar['wa_numara'] );
}

/**
 * Ziyaretçi paket siparişe uygun mu? (geçerli masa oturumu YOK)
 *
 * Yalnızca OKUR: qmo_masa_session_id() → qmo_oturum() çerezi doğrular, hiçbir
 * çerez yazmaz. qmo_oturum_zorla() bilinçli olarak çağrılmaz (nonce ister ve
 * oturumu tazeler). Masa oturumu altyapısı yüklü değilse oturum da olamaz.
 *
 * @return bool
 */
function qrms_paket_siparis_ziyaretci_uygun_mu() {
	if ( ! function_exists( 'qmo_masa_session_id' ) || ! function_exists( 'qmo_oturum' ) ) {
		return true;
	}

	return '' === qmo_masa_session_id();
}
