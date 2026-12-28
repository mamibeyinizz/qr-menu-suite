<?php
/**
 * QR Chatbot — ayar okuma, renk türetme ve görünürlük kararları.
 *
 * Eski gemini_* option adları korunur. Yeni anahtarlar qmo_chatbot_* önekini
 * kullanır; kayıtlı sitelerde veri kaybı olmasın diye hiçbiri silinmez.
 *
 * @package QR_Menu_Suite
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Asistanın sitede görünüp görünmeyeceği (hub anahtarı). */
if ( ! defined( 'QMO_CHATBOT_OPT_AKTIF' ) ) {
	define( 'QMO_CHATBOT_OPT_AKTIF', 'qmo_chatbot_aktif' );
}

/**
 * Asistan açık mı? Kayıt yoksa açık kabul edilir (eski siteler bozulmasın).
 *
 * @return bool
 */
function qmo_chatbot_aktif_mi() {
	return 'no' !== get_option( QMO_CHATBOT_OPT_AKTIF, 'yes' );
}

/**
 * Yeni ayarların varsayılanları.
 *
 * @return array<string,mixed>
 */
function qmo_chatbot_yeni_varsayilanlar() {
	return array(
		QMO_CHATBOT_OPT_AKTIF              => 'yes',
		'qmo_chatbot_icon_preset'          => 'glint',
		'qmo_chatbot_icon_color'           => '#E8C766',
		'qmo_chatbot_icon_bg_color'        => '#0B0E0C',
		'qmo_chatbot_icon_bg_mode'         => 'solid',
		'qmo_chatbot_icon_color_mode'      => 'foil',
		'qmo_chatbot_icon_shape'           => 'circle',
		'qmo_chatbot_icon_ring'            => 'yes',
		'qmo_chatbot_ring_tone'            => 'copper',
		'qmo_chatbot_icon_size_preset'     => 'medium',
		'qmo_chatbot_position'             => 'right',
		'qmo_chatbot_offset'               => 'mid',
		'qmo_chatbot_attention'            => 'breath',
		'qmo_chatbot_badge'                => 'yes',
		'qmo_chatbot_advanced_colors'      => 'no',
		'qmo_chatbot_color_overrides'      => array(),
		'qmo_chatbot_radius_preset'        => 'soft',
		'qmo_chatbot_window_width'         => 'normal',
		'qmo_chatbot_welcome_screen'       => 'no',
		'qmo_chatbot_lang_switch'          => 'yes',
		'qmo_chatbot_welcome_intro'        => 'Menü, öneriler ve sipariş için buradayım.',
		'qmo_chatbot_welcome_btn'          => 'Sohbete Başla',
		'qmo_chatbot_teaser'               => 'no',
		'qmo_chatbot_teaser_text'          => 'Bir şey sormak ister misiniz?',
		'qmo_chatbot_teaser_delay'         => 4,
		'qmo_chatbot_quick_max'            => 5,
		'qmo_chatbot_auto_inject'          => 'yes',
		'qmo_chatbot_audience'             => 'session',
		'qmo_wa_aktif'                     => 'no',
		'qmo_wa_numara'                    => '',
		'qmo_wa_mesaj'                     => 'Merhaba, sipariş vermek istiyorum.',
		'qmo_wa_gorunurluk'                => 'herkes',
		'qmo_wa_konum'                     => 'karsi',
		'qmo_chatbot_devices'              => 'both',
		'qmo_chatbot_hide_after_hours'     => 'no',
		'qmo_chatbot_closed_behavior'      => 'hide',
		'qmo_chatbot_closed_message'       => 'Şu an kapalıyız, yakında görüşmek üzere.',
		// Sıfır "sınırsız" demektir; varsayılan olarak açık bırakmak Gemini
		// faturasını tavansız bırakıyordu. 2000, elli masalık bir işletmenin
		// günlük gerçek kullanımının çok üstünde ama kaçak tüketimi kesiyor.
		'qmo_chatbot_daily_limit'          => 2000,
		'qmo_chatbot_daily_limit_msg'      => 'Bugünkü soru hakkımız doldu. Lütfen biraz sonra tekrar deneyin.',
		'qmo_chatbot_rate_per_min'         => 8,
		'qmo_chatbot_banned_words'         => '',
		'qmo_chatbot_banned_msg'           => 'Bu konuda yardımcı olamam. Menü veya sipariş hakkında sorabilirsiniz.',
		'qmo_chatbot_retention_days'       => 30,
		'qmo_chatbot_eskalasyon'           => 'yes',
		'qmo_chatbot_eskalasyon_msg'       => 'Bu konuda emin olamadım. Garson çağırmamı ister misiniz?',
	);
}

/**
 * Tek bir yeni option'ı varsayılanıyla okur.
 *
 * @param string $anahtar Option adı.
 * @return mixed
 */
function qmo_chatbot_ayar( $anahtar ) {
	static $on_okundu = false;
	$d = qmo_chatbot_yeni_varsayilanlar();
	if ( ! $on_okundu ) {
		$on_okundu = true;
		// Kaydedilmemiş her ayar ayrı sorguydu; hepsi tek sorguda okunur (WP 6.4+).
		if ( function_exists( 'wp_prime_option_caches' ) ) {
			wp_prime_option_caches( array_keys( $d ) );
		}
	}
	if ( ! isset( $d[ $anahtar ] ) ) {
		return get_option( $anahtar, '' );
	}
	return get_option( $anahtar, $d[ $anahtar ] );
}

/**
 * Yönetici tarafından düzenlenebilen chatbot mesajının çevrilmiş hâli.
 *
 * Varsayılan metin sabit 'chat' kataloğunda durur; yönetici metni
 * değiştirdiyse katalogda yoktur — o durumda ayar çeviri defterinden
 * (rma_ceviri_option, hash kapılı) çevrilir. Önceden ikisi de sabit
 * kataloğa gidiyordu ve özel metin hiçbir dilde çevrilemiyordu.
 *
 * @param string $anahtar qmo_chatbot_banned_msg | qmo_chatbot_eskalasyon_msg.
 * @return string
 */
function qmo_chatbot_ayar_cevir( $anahtar ) {
	$deger      = (string) qmo_chatbot_ayar( $anahtar );
	$varsayilan = qmo_chatbot_yeni_varsayilanlar();
	$varsayilan = isset( $varsayilan[ $anahtar ] ) ? (string) $varsayilan[ $anahtar ] : '';

	if ( '' !== $deger && $deger !== $varsayilan && function_exists( 'rma_ceviri_option' ) ) {
		return rma_ceviri_option( $anahtar, $deger );
	}

	return function_exists( 'qmo_ceviri_chat' ) ? qmo_ceviri_chat( $deger ) : $deger;
}

/**
 * İkon boyutu hazır seçenek → piksel (gemini_icon_size ile senkron).
 *
 * @return array<string,int>
 */
function qmo_chatbot_boyut_haritasi() {
	return array(
		'small'  => 36,
		'medium' => 50,
		'large'  => 64,
	);
}

/**
 * Köşe yumuşaklığı hazır seçenek → piksel (gemini_border_radius ile senkron).
 *
 * @return array<string,int>
 */
function qmo_chatbot_kose_haritasi() {
	return array(
		'sharp' => 6,
		'soft'  => 16,
		'round' => 28,
	);
}

/**
 * Yerden yükseklik → alt boşluk (Garson/Hesap çubuğu VE [qmo_sepet] alt
 * çubuğunun üstü — sepet çubuğu 74px'den başlayıp ~48px yükseklikte).
 *
 * @return array<string,int>
 */
function qmo_chatbot_yukseklik_haritasi() {
	return array(
		'low' => 24,
		'mid' => 140,
		'high' => 168,
	);
}

/**
 * Pencere genişliği → piksel.
 *
 * @return array<string,int>
 */
function qmo_chatbot_genislik_haritasi() {
	return array(
		'narrow' => 340,
		'normal' => 380,
		'wide'   => 440,
		// 'full': masaüstünde tam ekran. Piksel değeri yalnızca yönetim önizlemesi içindir.
		'full'   => 440,
	);
}

/**
 * Hazır ikon galerisi — satır içi SVG.
 *
 * @return array<string,array{label:string,svg:string}>
 */
function qmo_chatbot_hazir_ikonlar() {
	$ortak = 'viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"';

	return array(
		'glint'    => array(
			'label' => __( 'Parıltı', 'qrms' ),
			// Dolgun, yuvarlak uçlu dört köşeli yıldız; ortada küçük elmas boşluk (iç yol ters yönlü → fill-rule gerekmez).
			'svg'   => '<svg viewBox="0 0 24 24" width="24" height="24" fill="currentColor" stroke="currentColor" stroke-width="1.3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 5.2Q13.6 10.4 18.8 12Q13.6 13.6 12 18.8Q10.4 13.6 5.2 12Q10.4 10.4 12 5.2ZM12 8.6Q11.3 11.3 8.6 12Q11.3 12.7 12 15.4Q12.7 12.7 15.4 12Q12.7 11.3 12 8.6Z"/></svg>',
		),
		'spark'    => array(
			'label' => __( 'Kıvılcımlı sohbet', 'qrms' ),
			'svg'   => '<svg ' . $ortak . '><path d="M4.6 6.4h10.6A2.15 2.15 0 0 1 17.35 8.55v6.1A2.15 2.15 0 0 1 15.2 16.8H9.15L5.7 19.4v-2.6H4.6A2.15 2.15 0 0 1 2.45 14.65v-6.1A2.15 2.15 0 0 1 4.6 6.4z"/><circle cx="7.15" cy="11.35" r="0.85" fill="currentColor" stroke="none"/><circle cx="10.05" cy="11.35" r="0.85" fill="currentColor" stroke="none"/><path d="M6.9 13.85h5.4"/><path class="gm-attn-spark" fill="currentColor" stroke="none" d="M19.15 2.2l.72 1.78 1.78.72-1.78.72-.72 1.78-.72-1.78-1.78-.72 1.78-.72z"/></svg>',
		),
		'bubble'   => array(
			'label' => __( 'Sohbet balonu', 'qrms' ),
			'svg'   => '<svg ' . $ortak . '><path d="M7.5 4.5h9A2.5 2.5 0 0 1 19 7v7a2.5 2.5 0 0 1-2.5 2.5H11l-4.5 3v-3H7.5A2.5 2.5 0 0 1 5 14V7A2.5 2.5 0 0 1 7.5 4.5z"/><path d="M8.5 9h7M8.5 12.5h4.5"/></svg>',
		),
		'waiter'   => array(
			'label' => __( 'Garson', 'qrms' ),
			'svg'   => '<svg ' . $ortak . '><circle cx="12" cy="5.5" r="2.2"/><path d="M8 20.5v-1.4c0-2.2 1.8-4 4-4s4 1.8 4 4v1.4"/><path d="M4.5 11h15"/><path d="M6 11v2.1A1.6 1.6 0 0 0 7.6 14.7h8.8A1.6 1.6 0 0 0 18 13.1V11"/></svg>',
		),
		'chef'     => array(
			'label' => __( 'Şef şapkası', 'qrms' ),
			'svg'   => '<svg ' . $ortak . '><path d="M7.2 11c-1.3 0-2.4-1.1-2.4-2.5 0-1.3 1-2.4 2.3-2.5.5-1.6 2-2.7 3.7-2.7 1.4 0 2.6.7 3.3 1.8.5-.3 1.1-.5 1.8-.5 1.5 0 2.7 1.2 2.7 2.8 0 1.4-1 2.5-2.4 2.8"/><path d="M7 11h10v3.2H7z"/><path d="M8 14.2h8V19H8z"/></svg>',
		),
		'star'     => array(
			'label' => __( 'Yıldız', 'qrms' ),
			'svg'   => '<svg ' . $ortak . '><path d="M12 3.6 14.1 8l4.9.7-3.5 3.5.8 4.9L12 15.4 7.7 17.1l.8-4.9L5 8.7 9.9 8z"/></svg>',
		),
		'coffee'   => array(
			'label' => __( 'Kahve fincanı', 'qrms' ),
			'svg'   => '<svg ' . $ortak . '><path d="M5 8.5h11v5.2A3.8 3.8 0 0 1 12.2 17.5H8.8A3.8 3.8 0 0 1 5 13.7z"/><path d="M16 10h1.7A2.1 2.1 0 0 1 19.8 12.1 2.1 2.1 0 0 1 17.7 14.2H16"/><path d="M7.5 20h9"/><path d="M8.5 4.2c.3.5.3 1.1 0 1.6M11.5 3.8c.3.5.3 1.1 0 1.6M14.5 4.2c.3.5.3 1.1 0 1.6"/></svg>',
		),
		'fork'     => array(
			'label' => __( 'Çatal-bıçak', 'qrms' ),
			'svg'   => '<svg ' . $ortak . '><path d="M6 3.5v6M8.5 3.5v6M11 3.5v6M8.5 9.5v11.5M6 9.5h5"/><path d="M16 3.5c1.4 0 2.3 1.2 2.3 2.8V11H16V3.5z"/><path d="M16 11v10"/></svg>',
		),
		'question' => array(
			'label' => __( 'Soru işareti', 'qrms' ),
			'svg'   => '<svg ' . $ortak . '><circle cx="12" cy="12" r="8.25"/><path d="M9.6 9.5a2.5 2.5 0 1 1 3.6 2.2c-.7.5-1.2 1-1.2 1.9V14.4"/><circle cx="12" cy="17.1" r="0.85" fill="currentColor" stroke="none"/></svg>',
		),
		'bell'     => array(
			'label' => __( 'Zil', 'qrms' ),
			'svg'   => '<svg ' . $ortak . '><path d="M6.5 17h11"/><path d="M8 17V10a4 4 0 1 1 8 0v7"/><path d="M10.4 17a1.6 1.6 0 0 0 3.2 0"/><path d="M12 4.2V6"/></svg>',
		),
	);
}

/**
 * Seçili hazır ikonun SVG'si (yoksa varsayılan kıvılcım).
 *
 * @param string $slug Galeri anahtarı.
 * @return string
 */
function qmo_chatbot_ikon_svg( $slug ) {
	$liste = qmo_chatbot_hazir_ikonlar();
	if ( isset( $liste[ $slug ] ) ) {
		return $liste[ $slug ]['svg'];
	}
	return function_exists( 'qmo_varsayilan_ikon' ) ? qmo_varsayilan_ikon() : '';
}

/**
 * Satış odaklı varsayılan hazır sorular.
 *
 * @return array<int,array{id:string,label:string,question:string,enabled:int}>
 */
function qmo_chatbot_varsayilan_sorular() {
	$satirlar = array(
		array( 'Bugünün şef önerisi nedir?', 'Bugünün şef önerisi nedir?' ),
		array( 'En çok tercih edilen tatlı hangisi?', 'En çok tercih edilen tatlı hangisi?' ),
		array( 'Yanında ne iyi gider?', 'Yanında ne iyi gider?' ),
		array( 'Kampanyalı ürünler neler?', 'Kampanyalı ürünler neler?' ),
		array( 'Menüde ne var?', 'Menüde ne var?' ),
		array( 'Garson çağır', 'Garson çağırır mısınız?' ),
		array( 'Hesap iste', 'Hesap isterim.' ),
	);

	$liste = array();
	foreach ( $satirlar as $i => $satir ) {
		$liste[] = array(
			'id'       => 'd' . ( $i + 1 ),
			'label'    => $satir[0],
			'question' => $satir[1],
			'enabled'  => 1,
			'icon'     => qmo_chatbot_soru_varsayilan_ikon( 'd' . ( $i + 1 ) ),
		);
	}

	return $liste;
}

/**
 * Hazır soru ikon galerisi (24x24 çizgi ikonlar). Anahtar → etiket + path.
 *
 * @return array<string,array{label:string,path:string}>
 */
function qmo_chatbot_soru_ikonlari() {
	return array(
		'sparkle' => array( 'label' => __( 'Parıltı', 'qrms' ), 'path' => '<path d="M12 3l1.8 5.2L19 10l-5.2 1.8L12 17l-1.8-5.2L5 10l5.2-1.8zM19 16l.8 2.2L22 19l-2.2.8L19 22l-.8-2.2L16 19l2.2-.8z"/>' ),
		'food'    => array( 'label' => __( 'Çatal-bıçak', 'qrms' ), 'path' => '<path d="M7 3v8M4 3v5a3 3 0 0 0 6 0V3M7 11v10M17 3c-2 2-3 5-3 8h3v10"/>' ),
		'dessert' => array( 'label' => __( 'Tatlı', 'qrms' ), 'path' => '<path d="M4 20h16M5 20v-6h14v6M5 14c0-3 3-4 7-4s7 1 7 4M12 10V6M12 6c-1-1-1-2 0-3 1 1 1 2 0 3"/>' ),
		'coffee'  => array( 'label' => __( 'Kahve', 'qrms' ), 'path' => '<path d="M5 8h11v6a4 4 0 0 1-4 4H9a4 4 0 0 1-4-4zM16 9h2a2 2 0 0 1 0 4h-2M8 3v2M12 3v2"/>' ),
		'star'    => array( 'label' => __( 'Yıldız', 'qrms' ), 'path' => '<path d="M12 3l2.6 5.6 6.1.7-4.5 4.2 1.2 6L12 16.5 6.6 19.5l1.2-6L3.3 9.3l6.1-.7z"/>' ),
		'fire'    => array( 'label' => __( 'Popüler', 'qrms' ), 'path' => '<path d="M12 3c1 3 5 5 5 10a5 5 0 0 1-10 0c0-2 1-3 2-4 0 2 1 3 2 3 0-3-1-6 1-9z"/>' ),
		'tag'     => array( 'label' => __( 'Kampanya', 'qrms' ), 'path' => '<path d="M3 12V4h8l10 10-8 8zM7.5 7.5h.01"/>' ),
		'list'    => array( 'label' => __( 'Menü', 'qrms' ), 'path' => '<path d="M8 6h13M8 12h13M8 18h13M3 6h.01M3 12h.01M3 18h.01"/>' ),
		'bell'    => array( 'label' => __( 'Garson', 'qrms' ), 'path' => '<path d="M6 16V11a6 6 0 0 1 12 0v5l2 2H4zM10 21h4"/>' ),
		'receipt' => array( 'label' => __( 'Hesap', 'qrms' ), 'path' => '<path d="M6 3h12v18l-3-2-3 2-3-2-3 2zM9 8h6M9 12h6"/>' ),
		'heart'   => array( 'label' => __( 'Favori', 'qrms' ), 'path' => '<path d="M12 20s-8-5-8-11a4.5 4.5 0 0 1 8-2.5A4.5 4.5 0 0 1 20 9c0 6-8 11-8 11z"/>' ),
	);
}

/**
 * Hazır soru ikon anahtarı geçerli mi; değilse varsayılan.
 *
 * @param string $anahtar İkon anahtarı.
 * @return string
 */
function qmo_chatbot_soru_ikon_temizle( $anahtar ) {
	$anahtar = sanitize_key( (string) $anahtar );
	$galeri  = qmo_chatbot_soru_ikonlari();
	return isset( $galeri[ $anahtar ] ) ? $anahtar : '';
}

/**
 * Varsayılan hazır soruların (d1..d7) ikonu; diğerleri 'sparkle'.
 *
 * @param string $id Soru kimliği.
 * @return string
 */
function qmo_chatbot_soru_varsayilan_ikon( $id ) {
	$harita = array(
		'd1' => 'food',
		'd2' => 'dessert',
		'd3' => 'coffee',
		'd4' => 'tag',
		'd5' => 'list',
		'd6' => 'bell',
		'd7' => 'receipt',
	);
	return isset( $harita[ $id ] ) ? $harita[ $id ] : 'sparkle';
}

/**
 * İkon için tam SVG işaretlemesi (yalnızca sabit galeri; kullanıcı girdisi içermez).
 *
 * @param string $anahtar İkon anahtarı.
 * @return string
 */
function qmo_chatbot_soru_ikon_svg( $anahtar ) {
	$galeri  = qmo_chatbot_soru_ikonlari();
	$anahtar = isset( $galeri[ $anahtar ] ) ? $anahtar : 'sparkle';
	return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $galeri[ $anahtar ]['path'] . '</svg>';
}

/**
 * Karşılama balonu: başlık + alt metin.
 *
 * Kaynak sırası: (1) yeni alanlar kaydedilmişse onlar; (2) eski tek
 * "Karşılama Mesajı" özelleştirilmişse o (alt metin olarak, başlıksız);
 * (3) varsayılan başlık + alt metin. Böylece mevcut özel metinler ezilmez.
 *
 * @return array{title:string,sub:string,kaynak:string}
 */
function qmo_chatbot_karsilama_parcalari() {
	$baslik = get_option( 'qmo_chatbot_greet_title', null );
	$alt    = get_option( 'qmo_chatbot_greet_sub', null );
	if ( null !== $baslik || null !== $alt ) {
		return array(
			'title'  => (string) $baslik,
			'sub'    => (string) $alt,
			'kaynak' => 'yeni',
		);
	}

	$eski = trim( (string) get_option( 'gemini_welcome_text', '' ) );
	if ( '' !== $eski && 'Merhaba! Size nasıl yardımcı olabilirim?' !== $eski ) {
		return array(
			'title'  => '',
			'sub'    => $eski,
			'kaynak' => 'eski',
		);
	}

	return array(
		'title'  => 'Merhaba! 👋',
		'sub'    => 'Bugün ne yemek istersiniz?',
		'kaynak' => 'varsayilan',
	);
}

/**
 * Kayıtlı hazır soruları okur; yoksa varsayılanları döner.
 *
 * @return array<int,array{id:string,label:string,question:string,enabled:int}>
 */
function qmo_chatbot_sorulari_oku() {
	$ham = get_option( 'qmo_chatbot_quick_replies', null );
	if ( ! is_array( $ham ) || empty( $ham ) ) {
		return qmo_chatbot_varsayilan_sorular();
	}

	$temiz = array();
	foreach ( $ham as $satir ) {
		if ( ! is_array( $satir ) ) {
			continue;
		}
		$etiket = isset( $satir['label'] ) ? sanitize_text_field( $satir['label'] ) : '';
		$soru   = isset( $satir['question'] ) ? sanitize_text_field( $satir['question'] ) : '';
		if ( '' === $etiket && '' === $soru ) {
			continue;
		}
		$id_temiz = isset( $satir['id'] ) ? sanitize_key( $satir['id'] ) : uniqid( 'q', false );
		$ikon     = isset( $satir['icon'] ) ? qmo_chatbot_soru_ikon_temizle( $satir['icon'] ) : '';
		$temiz[] = array(
			'id'       => $id_temiz,
			'label'    => '' !== $etiket ? $etiket : $soru,
			'question' => '' !== $soru ? $soru : $etiket,
			'enabled'  => empty( $satir['enabled'] ) ? 0 : 1,
			'icon'     => '' !== $ikon ? $ikon : qmo_chatbot_soru_varsayilan_ikon( $id_temiz ),
		);
	}

	return $temiz;
}

/**
 * Gösterilecek (açık) hazır sorular, azami adetle.
 *
 * @return array<int,array{id:string,label:string,question:string,enabled:int}>
 */
function qmo_chatbot_sorulari_aktif() {
	$azami = max( 1, min( 12, (int) qmo_chatbot_ayar( 'qmo_chatbot_quick_max' ) ) );
	$acik  = array();

	foreach ( qmo_chatbot_sorulari_oku() as $satir ) {
		if ( empty( $satir['enabled'] ) ) {
			continue;
		}
		$acik[] = $satir;
		if ( count( $acik ) >= $azami ) {
			break;
		}
	}

	return $acik;
}

/**
 * Hex rengi parçala.
 *
 * @param string $hex Renk.
 * @return array{0:int,1:int,2:int}
 */
function qmo_chatbot_hex_parcala( $hex ) {
	$temiz = sanitize_hex_color( $hex );
	if ( ! $temiz ) {
		$temiz = '#000000';
	}
	$temiz = ltrim( $temiz, '#' );
	if ( 3 === strlen( $temiz ) ) {
		$temiz = $temiz[0] . $temiz[0] . $temiz[1] . $temiz[1] . $temiz[2] . $temiz[2];
	}

	return array(
		hexdec( substr( $temiz, 0, 2 ) ),
		hexdec( substr( $temiz, 2, 2 ) ),
		hexdec( substr( $temiz, 4, 2 ) ),
	);
}

/**
 * RGB → hex.
 *
 * @param int $r Kırmızı.
 * @param int $g Yeşil.
 * @param int $b Mavi.
 * @return string
 */
function qmo_chatbot_rgb_hex( $r, $g, $b ) {
	return sprintf( '#%02x%02x%02x', max( 0, min( 255, $r ) ), max( 0, min( 255, $g ) ), max( 0, min( 255, $b ) ) );
}

/**
 * Göreli parlaklık (0–1).
 *
 * @param string $hex Renk.
 * @return float
 */
function qmo_chatbot_parlaklik( $hex ) {
	list( $r, $g, $b ) = qmo_chatbot_hex_parcala( $hex );
	return ( 0.2126 * $r + 0.7152 * $g + 0.0722 * $b ) / 255;
}

/**
 * İki rengi karıştır.
 *
 * @param string $hex   Kaynak.
 * @param string $hedef Hedef.
 * @param float  $oran  0 = kaynak, 1 = hedef.
 * @return string
 */
function qmo_chatbot_karistir( $hex, $hedef, $oran ) {
	$oran = max( 0, min( 1, (float) $oran ) );
	list( $r1, $g1, $b1 ) = qmo_chatbot_hex_parcala( $hex );
	list( $r2, $g2, $b2 ) = qmo_chatbot_hex_parcala( $hedef );

	return qmo_chatbot_rgb_hex(
		(int) round( $r1 + ( $r2 - $r1 ) * $oran ),
		(int) round( $g1 + ( $g2 - $g1 ) * $oran ),
		(int) round( $b1 + ( $b2 - $b1 ) * $oran )
	);
}

/**
 * Zemin üzerinde okunur yazı rengi.
 *
 * @param string $zemin Zemin rengi.
 * @return string
 */
function qmo_chatbot_kontrast_yazi( $zemin ) {
	return qmo_chatbot_parlaklik( $zemin ) > 0.55 ? '#1a1a1a' : '#ffffff';
}

/**
 * Yazı rengini zemin üzerinde okunur tut.
 *
 * @param string $yazi  İstenen yazı.
 * @param string $zemin Zemin.
 * @return string
 */
function qmo_chatbot_okunur_tut( $yazi, $zemin ) {
	$fark = abs( qmo_chatbot_parlaklik( $yazi ) - qmo_chatbot_parlaklik( $zemin ) );
	if ( $fark >= 0.35 ) {
		$temiz = sanitize_hex_color( $yazi );
		return $temiz ? $temiz : qmo_chatbot_kontrast_yazi( $zemin );
	}
	return qmo_chatbot_kontrast_yazi( $zemin );
}

/**
 * Üç ana renkten 14 alanı türetir.
 *
 * @param string $ana   Ana renk.
 * @param string $zemin Sohbet zemini.
 * @param string $yazi  Yazı rengi.
 * @return array<string,string>
 */
function qmo_chatbot_renkleri_turetilsin( $ana, $zemin, $yazi ) {
	$ana   = sanitize_hex_color( $ana ) ? sanitize_hex_color( $ana ) : '#8a2be2';
	$zemin = sanitize_hex_color( $zemin ) ? sanitize_hex_color( $zemin ) : '#f8fafc';
	$yazi  = sanitize_hex_color( $yazi ) ? sanitize_hex_color( $yazi ) : '#333333';

	$header_yazi = qmo_chatbot_kontrast_yazi( $ana );
	$koyu_zemin  = qmo_chatbot_parlaklik( $zemin ) < 0.35;

	if ( $koyu_zemin ) {
		$user_bg   = $ana;
		$bot_bg    = qmo_chatbot_karistir( $zemin, '#ffffff', 0.08 );
		$giris_bg  = qmo_chatbot_karistir( $zemin, '#ffffff', 0.06 );
		$alan_bg   = $zemin;
		$kenarlik  = qmo_chatbot_karistir( $zemin, '#ffffff', 0.14 );
	} else {
		$user_bg   = qmo_chatbot_karistir( $ana, '#ffffff', 0.78 );
		$bot_bg    = qmo_chatbot_karistir( $zemin, '#ffffff', 0.65 );
		$giris_bg  = qmo_chatbot_karistir( $zemin, '#ffffff', 0.35 );
		$alan_bg   = '#ffffff';
		$kenarlik  = qmo_chatbot_karistir( $zemin, $yazi, 0.16 );
	}

	$user_yazi = qmo_chatbot_okunur_tut( $koyu_zemin ? $header_yazi : $yazi, $user_bg );
	$bot_yazi  = qmo_chatbot_okunur_tut( $yazi, $bot_bg );
	$yazi      = qmo_chatbot_okunur_tut( $yazi, $zemin );

	return array(
		'gemini_main_color'          => $ana,
		'gemini_toggle_bg_color'     => $ana,
		'gemini_toggle_text_color'   => $header_yazi,
		'gemini_header_bg_color'     => $ana,
		'gemini_header_text_color'   => $header_yazi,
		'gemini_header_icon_color'   => $header_yazi,
		'gemini_text_color'          => $yazi,
		'gemini_border_color'        => $kenarlik,
		'gemini_bg_color'            => $zemin,
		'gemini_chat_bg_color'       => $zemin,
		'gemini_user_msg_color'      => $user_bg,
		'gemini_user_msg_text_color' => $user_yazi,
		'gemini_bot_msg_color'       => $bot_bg,
		'gemini_bot_msg_text_color'  => $bot_yazi,
		'gemini_input_bg_color'      => $giris_bg,
		'gemini_input_area_bg_color' => $alan_bg,
		'gemini_send_btn_bg_color'   => $ana,
		'gemini_send_btn_icon_color' => $header_yazi,
	);
}

/**
 * Elle değiştirilmiş renk anahtarları.
 *
 * @return string[]
 */
function qmo_chatbot_renk_elle_liste() {
	$ham = get_option( 'qmo_chatbot_color_overrides', array() );
	if ( ! is_array( $ham ) ) {
		return array();
	}
	return array_values( array_filter( array_map( 'sanitize_key', $ham ) ) );
}

/**
 * Türetilmiş + elle korunan renkleri birleştirip okur.
 *
 * @return array<string,string>
 */
function qmo_chatbot_renkleri_coz() {
	$kayit   = function_exists( 'qmo_chatbot_renkleri_oku' ) ? qmo_chatbot_renkleri_oku() : qmo_renk_varsayilanlari();
	$ana     = isset( $kayit['gemini_main_color'] ) ? $kayit['gemini_main_color'] : '#8a2be2';
	$zemin   = isset( $kayit['gemini_chat_bg_color'] ) ? $kayit['gemini_chat_bg_color'] : '#f8fafc';
	$yazi    = isset( $kayit['gemini_text_color'] ) ? $kayit['gemini_text_color'] : '#333333';
	$turetil = qmo_chatbot_renkleri_turetilsin( $ana, $zemin, $yazi );
	$elle    = qmo_chatbot_renk_elle_liste();

	foreach ( $elle as $anahtar ) {
		if ( isset( $kayit[ $anahtar ] ) ) {
			$turetil[ $anahtar ] = $kayit[ $anahtar ];
		}
	}

	$turetil['gemini_main_color']     = $ana;
	$turetil['gemini_chat_bg_color']  = $zemin;
	$turetil['gemini_text_color']     = $yazi;

	return $turetil;
}

/**
 * Çalışma saatleri dışında mıyız?
 *
 * @return bool
 */
function qmo_chatbot_mesai_disi_mi() {
	if ( 'yes' !== qmo_chatbot_ayar( 'qmo_chatbot_hide_after_hours' ) ) {
		return false;
	}
	if ( ! function_exists( 'qrms_cs_is_open_at' ) ) {
		return false;
	}
	return ! qrms_cs_is_open_at();
}

/**
 * Asistanın ön yüzde varlık yüklemesi / render etmesi gerekir mi?
 *
 * Kapalıysa veya mesai dışı + gizle ise false.
 *
 * @return bool
 */
function qmo_chatbot_onyuz_yuklensin_mi() {
	if ( ! qmo_chatbot_aktif_mi() ) {
		return false;
	}
	if ( qmo_chatbot_mesai_disi_mi() && 'hide' === qmo_chatbot_ayar( 'qmo_chatbot_closed_behavior' ) ) {
		return false;
	}
	return true;
}

/**
 * Chatbot wp_footer ile otomatik basılsın mı?
 *
 * Kapalıyken yalnızca [gemini_chatbot] kısa kodu çalışır — mevcut kurulumlar bozulmaz.
 *
 * @return bool
 */
function qmo_chatbot_otomatik_goster_mi() {
	return 'yes' === qmo_chatbot_ayar( 'qmo_chatbot_auto_inject' );
}

/**
 * Ön yüz HTML enjeksiyonu için uygun istek mi?
 *
 * Yönetim, AJAX, REST, feed, login, 404 ve Elementor önizlemesi dışarıda kalır.
 *
 * @return bool
 */
function qmo_chatbot_on_yuz_istegi_mi() {
	if ( is_admin() || wp_doing_ajax() || is_feed() || is_robots() ) {
		return false;
	}
	if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
		return false;
	}
	if ( defined( 'DOING_CRON' ) && DOING_CRON ) {
		return false;
	}
	if ( function_exists( 'is_login' ) && is_login() ) {
		return false;
	}
	if ( function_exists( 'is_404' ) && is_404() ) {
		return false;
	}
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended
	if ( isset( $_GET['elementor-preview'] ) ) {
		return false;
	}
	if ( function_exists( 'is_customize_preview' ) && is_customize_preview() ) {
		return false;
	}
	return true;
}

/**
 * wp_footer otomatik enjeksiyonu bu istekte çalışmalı mı?
 *
 * Sıra performans içindir — her sayfa yüklemesinde wp_footer'da çalışır:
 * 1) modül aktif, 2) otomatik ayar, 3) istek türü, 4) çift basım bayrağı,
 * 5) mesai dışı gizle, 6) oturum (en pahalı).
 *
 * @return bool
 */
function qmo_chatbot_otomatik_basilmali_mi() {
	if ( ! qmo_chatbot_aktif_mi() ) {
		return false;
	}
	if ( ! qmo_chatbot_otomatik_goster_mi() ) {
		return false;
	}
	if ( ! qmo_chatbot_on_yuz_istegi_mi() ) {
		return false;
	}
	if ( function_exists( 'qmo_chatbot_istekte_basildi' ) && qmo_chatbot_istekte_basildi() ) {
		return false;
	}
	if ( qmo_chatbot_mesai_disi_mi() && 'hide' === qmo_chatbot_ayar( 'qmo_chatbot_closed_behavior' ) ) {
		return false;
	}
	// Oturum zorunlu modda tanıtım sayfalarına QR uyarısı basma — sessiz kal.
	if ( qmo_chatbot_oturum_zorunlu_mu() && ( ! function_exists( 'qmo_oturum' ) || ! qmo_oturum() ) ) {
		return false;
	}
	return true;
}

/**
 * Masa oturumu zorunlu mu?
 *
 * @return bool
 */
function qmo_chatbot_oturum_zorunlu_mu() {
	return 'all' !== qmo_chatbot_ayar( 'qmo_chatbot_audience' );
}

/**
 * Yasaklı kelime listesi.
 *
 * @return string[]
 */
function qmo_chatbot_yasakli_kelimeler() {
	$ham = (string) qmo_chatbot_ayar( 'qmo_chatbot_banned_words' );
	$ham = str_replace( array( "\r\n", "\r" ), "\n", $ham );
	$satirlar = preg_split( '/[\n,]+/', $ham );
	$liste    = array();
	foreach ( (array) $satirlar as $kelime ) {
		$kelime = trim( (string) $kelime );
		if ( '' !== $kelime ) {
			$liste[] = $kelime;
		}
	}
	return $liste;
}

/**
 * Metinde yasaklı kelime var mı?
 *
 * @param string $metin Metin.
 * @return bool
 */
function qmo_chatbot_yasakli_mi( $metin ) {
	$metin = function_exists( 'mb_strtolower' ) ? mb_strtolower( $metin ) : strtolower( $metin );
	foreach ( qmo_chatbot_yasakli_kelimeler() as $kelime ) {
		$ara = function_exists( 'mb_strtolower' ) ? mb_strtolower( $kelime ) : strtolower( $kelime );
		if ( '' !== $ara && false !== strpos( $metin, $ara ) ) {
			return true;
		}
	}
	return false;
}

/**
 * Ziyaretçi anahtarı — oturum varsa masa+issued, yoksa IP.
 *
 * @param array $sess Oturum dizisi.
 * @return string
 */
function qmo_chatbot_ziyaretci_anahtar( $sess = array() ) {
	if ( ! empty( $sess['masa'] ) ) {
		$issued = isset( $sess['issued'] ) ? (string) $sess['issued'] : '';
		return 's_' . md5( $sess['masa'] . '_' . $issued );
	}

	$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '0';
	return 'i_' . md5( $ip );
}

/**
 * Günlük ve dakikalık mesaj sınırını uygular. Aşılırsa JSON hata basıp çıkar.
 *
 * @param array $sess Oturum.
 * @return void
 */
function qmo_chatbot_sinir_kontrol( $sess ) {
	$dakika = (int) qmo_chatbot_ayar( 'qmo_chatbot_rate_per_min' );
	if ( $dakika > 0 ) {
		$k = 'qmo_cb_rpm_' . qmo_chatbot_ziyaretci_anahtar( $sess );
		$n = qmo_sayac_arttir( $k, MINUTE_IN_SECONDS );
		if ( $n > $dakika ) {
			wp_send_json_error(
				array(
					'kod'   => 'limit',
					'mesaj' => qmo_ceviri_chat( __( 'Çok hızlı soru gönderiyorsunuz. Lütfen biraz bekleyin.', 'qrms' ) ),
				),
				429
			);
		}
	}

	// Yukarıdaki anahtar oturum varken masa+issued'a bağlıdır; yeni bir oturum
	// çerezi almak (?masa=X ile) o sayacı sıfırlar. Bu yüzden `issued`'dan
	// tamamen bağımsız, IP başına saatlik bir tavan da uygulanır: Gemini
	// faturasını döngüye giren bir istemciye karşı asıl koruyan sınır budur.
	// Restoran Wi-Fi'ı tek IP arkasında olabileceği için cömert tutulur.
	$ip_saatlik = (int) apply_filters( 'qmo_chatbot_ip_saatlik_limit', 400 );
	if ( $ip_saatlik > 0 && function_exists( 'qmo_ip_hash' ) ) {
		$k = 'qmo_cb_iph_' . qmo_ip_hash();
		$n = qmo_sayac_arttir( $k, HOUR_IN_SECONDS );
		if ( $n > $ip_saatlik ) {
			wp_send_json_error(
				array(
					'kod'   => 'limit',
					'mesaj' => qmo_ceviri_chat( __( 'Çok fazla soru gönderildi. Lütfen biraz sonra tekrar deneyin.', 'qrms' ) ),
				),
				429
			);
		}
	}

	$gunluk = (int) qmo_chatbot_ayar( 'qmo_chatbot_daily_limit' );
	if ( $gunluk > 0 ) {
		$k = 'qmo_cb_day_' . gmdate( 'Ymd' );
		$n = qmo_sayac_arttir( $k, DAY_IN_SECONDS );
		if ( $n > $gunluk ) {
			wp_send_json_error( qmo_ceviri_chat( qmo_chatbot_ayar( 'qmo_chatbot_daily_limit_msg' ) ) );
		}
	}
}

/**
 * Bot cevabı "bilemedi" mi?
 *
 * @param string $cevap Cevap.
 * @return bool
 */
function qmo_chatbot_bilemedi_mi( $cevap ) {
	$cevap = (string) $cevap;
	if ( false !== strpos( $cevap, '[BILEMEDI]' ) ) {
		return true;
	}

	$kucuk = function_exists( 'mb_strtolower' ) ? mb_strtolower( $cevap, 'UTF-8' ) : strtolower( $cevap );
	$ipucu = array(
		'bilemiyorum',
		'bilmiyorum',
		'emin değilim',
		'emin degilim',
		'menüde böyle',
		'menude boyle',
		'bu konuda yardımcı olamam',
		'bu konuda yardimci olamam',
		'bulamadım',
		'bulamadim',
	);

	// Modelin bir "bilemedi" ifadesinden HEMEN SONRA bir alternatif/öneri
	// sunduğu durumlar yanlış pozitiftir (ör. "bulamadım ama benzerini
	// önerebilirim") — bu aslında müşteriye yardımcı olan normal bir
	// yanıttır, "Cevaplanamayan Sorular" kuyruğuna düşmemeli. İfadeden
	// sonraki kısa bir pencerede bağlaç/öneri kelimesi varsa bu ipucu
	// "bilemedi" SAYILMAZ; diğer ipuçları yine ayrı ayrı kontrol edilir.
	$kurtarma_penceresi = 60;
	$kurtarma_kelimeler = array( 'ama ', 'ancak ', 'fakat ', 'yerine ', 'öner', 'oner', 'ister misiniz', 'ister misin' );

	foreach ( $ipucu as $parca ) {
		$konum = mb_strpos( $kucuk, $parca, 0, 'UTF-8' );
		if ( false === $konum ) {
			continue;
		}

		$sonrasi    = mb_substr( $kucuk, $konum + mb_strlen( $parca, 'UTF-8' ), $kurtarma_penceresi, 'UTF-8' );
		$kurtarildi = false;
		foreach ( $kurtarma_kelimeler as $kk ) {
			if ( false !== mb_strpos( $sonrasi, $kk, 0, 'UTF-8' ) ) {
				$kurtarildi = true;
				break;
			}
		}

		if ( ! $kurtarildi ) {
			return true;
		}
	}

	return false;
}

/**
 * İkon şekli: 'circle' | 'squircle'. Geçersiz değer varsayılana düşer.
 *
 * @return string
 */
function qmo_chatbot_ikon_sekli() {
	$v = (string) qmo_chatbot_ayar( 'qmo_chatbot_icon_shape' );
	return in_array( $v, array( 'circle', 'squircle' ), true ) ? $v : 'circle';
}

/**
 * Halka tonu: 'copper' | 'gold'.
 *
 * @return string
 */
function qmo_chatbot_halka_tonu() {
	$v = (string) qmo_chatbot_ayar( 'qmo_chatbot_ring_tone' );
	return in_array( $v, array( 'copper', 'gold' ), true ) ? $v : 'copper';
}

/**
 * Açma butonunun şekil/halka sınıfları (ön yüz + yönetim önizlemesi aynı).
 *
 * @return string
 */
function qmo_chatbot_toggle_siniflari() {
	$sinif   = array();
	$sinif[] = 'circle' === qmo_chatbot_ikon_sekli() ? 'gm-sekil-daire' : 'gm-sekil-kare';
	$glint = 'glint' === (string) qmo_chatbot_ayar( 'qmo_chatbot_icon_preset' );
	if ( $glint ) {
		$sinif[] = 'gm-ikon-tam';
	}
	if ( 'solid' !== (string) qmo_chatbot_ayar( 'qmo_chatbot_icon_bg_mode' ) ) {
		$sinif[] = 'gm-bg-seffaf';
	}
	if ( $glint && 'solid' !== (string) qmo_chatbot_ayar( 'qmo_chatbot_icon_color_mode' ) ) {
		$sinif[] = 'gm-ikon-yaldiz';
	}
	if ( 'no' !== (string) qmo_chatbot_ayar( 'qmo_chatbot_icon_ring' ) ) {
		$sinif[] = 'has-halka';
		$sinif[] = 'gm-halka-' . qmo_chatbot_halka_tonu();
	}
	return implode( ' ', $sinif );
}

/**
 * Altın yaldız degradesi (ikon çizgilerine CSS stroke:url(#gm-yaldiz) ile uygulanır).
 * Boyutsuz, görünmez SVG; ID sayfada tek kez bulunmalıdır.
 *
 * @return string
 */
function qmo_chatbot_yaldiz_tanimi() {
	return '<svg class="gm-yaldiz-tanim" width="0" height="0" aria-hidden="true" focusable="false"><defs>'
		. '<linearGradient id="gm-yaldiz" gradientUnits="userSpaceOnUse" x1="3" y1="3" x2="21" y2="21">'
		. '<stop offset="0" stop-color="#8a6a14"/><stop offset="0.22" stop-color="#e8c766"/>'
		. '<stop offset="0.42" stop-color="#fff3c4"/><stop offset="0.58" stop-color="#e8c766"/>'
		. '<stop offset="0.8" stop-color="#9a7418"/><stop offset="1" stop-color="#f1d98a"/>'
		. '</linearGradient></defs></svg>';
}
