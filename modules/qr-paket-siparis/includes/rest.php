<?php
/**
 * Paket Sipariş: REST ucu (POST /wp-json/qrms/v1/paket-siparis).
 *
 * İstemci yalnızca ürün ID + adet + ürün notu + form alanlarını gönderir.
 * Fiyat, toplam, min_tutar ve çalışma saati SUNUCUDA hesaplanır/doğrulanır;
 * yanıt hazır wa.me bağlantısıdır. Ad, telefon ve adres HİÇBİR YERE yazılmaz
 * (option, transient, log, analitik yok); yalnızca dönen bağlantıda bulunur.
 *
 * @package QR_Menu_Suite
 */

defined( 'ABSPATH' ) || exit;

if ( ! defined( 'QRMS_PS_NONCE' ) ) {
	define( 'QRMS_PS_NONCE', 'qrms_paket_siparis' );
}

/** Ürün başına adet üst sınırı. */
if ( ! defined( 'QRMS_PS_ADET_TAVAN' ) ) {
	define( 'QRMS_PS_ADET_TAVAN', 20 );
}

/** Sepetteki satır üst sınırı. */
if ( ! defined( 'QRMS_PS_SATIR_TAVAN' ) ) {
	define( 'QRMS_PS_SATIR_TAVAN', 30 );
}

/**
 * Rotayı kaydeder.
 *
 * @return void
 */
function qrms_ps_rest_kaydet() {
	register_rest_route(
		'qrms/v1',
		'/paket-siparis',
		array(
			'methods'             => 'POST',
			'callback'            => 'qrms_ps_rest_siparis',
			// Ziyaretçi ucu: yetki aktif/uygun + nonce + rate limit ile callback'te.
			'permission_callback' => '__return_true',
		)
	);
}

/**
 * Hata yanıtı.
 *
 * @param string $kod    Hata kodu.
 * @param string $mesaj  Kullanıcıya gösterilecek metin.
 * @param int    $durum  HTTP durumu.
 * @param array  $ek     Ek alanlar.
 * @return WP_REST_Response
 */
function qrms_ps_rest_hata( $kod, $mesaj, $durum, $ek = array() ) {
	$yanit = new WP_REST_Response( array_merge( array( 'kod' => $kod, 'mesaj' => $mesaj ), $ek ), $durum );
	$yanit->header( 'Cache-Control', 'no-store, private' );

	return $yanit;
}

/**
 * Dakikalık sabit pencere sayacı (restoran-menu rma_sayac deseni).
 *
 * Anahtar yalnızca IP/sid özeti taşır; form verisi taşımaz.
 *
 * @param string $key Sayaç anahtarı.
 * @return int Yeni değer.
 */
function qrms_ps_sayac( $key ) {
	if ( wp_using_ext_object_cache() ) {
		wp_cache_add( $key, 0, 'qrms_ps_rl', MINUTE_IN_SECONDS );
		return (int) wp_cache_incr( $key, 1, 'qrms_ps_rl' );
	}

	$simdi = time();
	$kayit = get_transient( $key );
	if ( is_array( $kayit ) && isset( $kayit['n'], $kayit['t'] ) && ( $simdi - (int) $kayit['t'] ) < MINUTE_IN_SECONDS ) {
		$n = (int) $kayit['n'] + 1;
		$t = (int) $kayit['t'];
	} else {
		$n = 1;
		$t = $simdi;
	}
	set_transient( $key, array( 'n' => $n, 't' => $t ), max( 1, MINUTE_IN_SECONDS - ( $simdi - $t ) ) );

	return $n;
}

/**
 * IP + tarayıcı oturumu (sid) bazlı sınır aşıldı mı?
 *
 * Ziyaretçi başına dakikada 10, aynı IP'den toplam dakikada 60 istek.
 *
 * @param string $sid İstemcinin sekme kimliği.
 * @return bool true: sınır aşıldı.
 */
function qrms_ps_sinir_asildi( $sid ) {
	$ip  = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
	$sid = substr( preg_replace( '/[^a-z0-9]/', '', strtolower( (string) $sid ) ), 0, 24 );

	if ( qrms_ps_sayac( 'qrms_ps_rl_ip_' . md5( $ip ) ) > 60 ) {
		return true;
	}

	$key = strlen( $sid ) >= 8 ? 'qrms_ps_rl_' . md5( $ip . '|' . $sid ) : 'qrms_ps_rl_' . md5( $ip . '|-' );

	return qrms_ps_sayac( $key ) > 10;
}

/**
 * Kısaltılmış metin (çok baytlı güvenli).
 *
 * @param string $metin Metin.
 * @param int    $sinir Karakter sınırı.
 * @return string
 */
function qrms_ps_kisalt( $metin, $sinir ) {
	$metin = (string) $metin;

	return function_exists( 'mb_substr' ) ? mb_substr( $metin, 0, $sinir, 'UTF-8' ) : substr( $metin, 0, $sinir );
}

/**
 * Seçilen porsiyonun katalog satırı.
 *
 * Seçim gelmeyen üründe farksız satır döner; listede
 * bulunmayan (adı değişmiş / uydurma) porsiyon null'dır — sessizce taban
 * fiyata düşmek müşteriye yanlış tutar gösterirdi.
 *
 * @param int    $id Ürün ID.
 * @param string $ad Porsiyon adı.
 * @return array{ad:string,fark:float}|null
 */
function qrms_ps_porsiyon( $id, $ad ) {
	$bos = array( 'ad' => '', 'fark' => 0.0 );

	if ( ! class_exists( 'RMA_Porsiyon' ) || ! RMA_Porsiyon::var_mi( $id ) ) {
		return '' === $ad ? $bos : null;
	}

	foreach ( (array) RMA_Porsiyon::gosterim_listesi( $id ) as $satir ) {
		// Ad gelmediyse farksız (standart) porsiyon seçilmiş sayılır.
		$uydu = '' === $ad ? abs( (float) $satir['fark'] ) < 0.005 : 0 === strcasecmp( (string) $satir['ad'], $ad );
		if ( $uydu ) {
			return array( 'ad' => (string) $satir['ad'], 'fark' => (float) $satir['fark'] );
		}
	}

	return null;
}

/**
 * Yayındaki, siparişe açık bir menü ürününün sunucu birim fiyatı.
 *
 * Porsiyon farkı ve ekstra tutarı KATALOGDAN okunur; istemciden yalnızca adlar gelir.
 *
 * @param int      $id        Ürün ID.
 * @param string   $porsiyon  Seçilen porsiyon adı.
 * @param string[] $ekstralar Seçilen ekstra adları.
 * @return array{ad:string,fiyat:float}|null Geçersizse null.
 */
function qrms_ps_urun( $id, $porsiyon = '', $ekstralar = array() ) {
	$id = absint( $id );
	if ( $id < 1 || 'rma_menu_item' !== get_post_type( $id ) || 'publish' !== get_post_status( $id ) || ! class_exists( 'RMA_Kampanya' ) ) {
		return null;
	}

	if ( class_exists( 'RMA_Tukendi' ) && RMA_Tukendi::urun_tukendi( $id ) ) {
		return null;
	}
	if ( class_exists( 'RMA_Servis_Saati' ) && RMA_Servis_Saati::servis_disi_mi( $id ) ) {
		return null;
	}

	$bilgi = RMA_Kampanya::fiyat_bilgisi( $id );
	if ( ! empty( $bilgi['aktif'] ) && null !== $bilgi['yeni'] ) {
		$fiyat = (float) $bilgi['yeni'];
	} elseif ( null !== $bilgi['orijinal'] ) {
		$fiyat = (float) $bilgi['orijinal'];
	} else {
		return null;
	}

	$secilen = qrms_ps_porsiyon( $id, (string) $porsiyon );
	if ( null === $secilen ) {
		return null;
	}
	$fiyat += $secilen['fark'];

	$ad = html_entity_decode( wp_strip_all_tags( (string) get_the_title( $id ) ), ENT_QUOTES, 'UTF-8' );
	if ( '' !== $secilen['ad'] ) {
		$ad .= ' (' . $secilen['ad'] . ')';
	}

	if ( $ekstralar && class_exists( 'RMA_Ekstra' ) ) {
		$secim = RMA_Ekstra::dogrula_secim( $id, $ekstralar );
		if ( count( $secim ) !== count( $ekstralar ) ) {
			return null;
		}
		$ad .= ' + ' . implode( ', ', wp_list_pluck( $secim, 'ad' ) );
		foreach ( $secim as $e ) {
			$fiyat += (float) $e['fiyat'];
		}
	}

	if ( $fiyat < 0 ) {
		return null;
	}

	return array(
		'ad'    => $ad,
		'fiyat' => $fiyat,
	);
}

/**
 * Ayarda açık ödeme seçenekleri: anahtar => etiket.
 *
 * @param array $ayar Ayarlar.
 * @return array<string,string>
 */
function qrms_ps_acik_odemeler( $ayar ) {
	$liste = array();

	foreach ( qrms_ps_odeme_turleri() as $tur => $etiket ) {
		if ( ! empty( $ayar['odeme'][ $tur ] ) ) {
			$liste[ $tur ] = $etiket;
		}
	}
	foreach ( array_values( (array) $ayar['odeme_ozel'] ) as $i => $ozel ) {
		if ( '' !== (string) $ozel ) {
			$liste[ 'ozel_' . $i ] = (string) $ozel;
		}
	}

	return $liste;
}

/**
 * Restoran şu an paket siparişe kapalı mı? (saate_bagla + Çalışma Saatleri)
 *
 * @param array $ayar Ayarlar.
 * @return bool
 */
function qrms_ps_saat_kapali_mi( $ayar ) {
	return ! empty( $ayar['saate_bagla'] ) && function_exists( 'qrms_cs_is_open_at' ) && ! qrms_cs_is_open_at();
}

/**
 * Mesajı 1500 karakterin altına indirir.
 *
 * Sıra: (1) ürün notları düşer, (2) ürün adları 30 karaktere kısalır,
 * (3) satırlar azaltılıp "… ve N ürün daha" eklenir. Kısaltma olduysa
 * mesaja bir not satırı düşülür. Son çare olarak metin kesilir.
 *
 * @param array $ayar  Ayarlar.
 * @param array $sepet Mesaj sepeti (urunler[]: adet, urun, fiyat, not).
 * @return string
 */
function qrms_ps_mesaj_sigdir( $ayar, $sepet ) {
	$sinir = QRMS_PS_MESAJ_UYARI;
	$uret  = static function ( $urunler, $kisaldi ) use ( $ayar, $sepet ) {
		$s            = $sepet;
		$s['urunler'] = $urunler;
		$mesaj        = qrms_paket_siparis_mesaj( $ayar, $s );

		return $kisaldi ? $mesaj . "\n" . __( '(Mesaj kısaltıldı; ayrıntıları sohbette yazabilirsiniz.)', 'qrms' ) : $mesaj;
	};
	$adli  = static function ( $urunler, $not_var ) {
		return array_map(
			static function ( $u ) use ( $not_var ) {
				$u['urun'] = ( $not_var && '' !== $u['not'] ) ? $u['urun'] . ' (' . $u['not'] . ')' : $u['urun'];
				return $u;
			},
			$urunler
		);
	};

	$urunler = $sepet['urunler'];
	$mesaj   = $uret( $adli( $urunler, true ), false );
	if ( qrms_ps_uzunluk( $mesaj ) <= $sinir ) {
		return $mesaj;
	}

	$mesaj = $uret( $adli( $urunler, false ), true );
	if ( qrms_ps_uzunluk( $mesaj ) <= $sinir ) {
		return $mesaj;
	}

	foreach ( $urunler as $i => $u ) {
		$urunler[ $i ]['urun'] = qrms_ps_kisalt( $u['urun'], 30 );
	}
	$mesaj = $uret( $adli( $urunler, false ), true );

	// Satır azaltma: satırlar önceden biçimlenir, {toplam} TÜM sepetten kalır.
	$toplam   = 0.0;
	$satirlar = array();
	foreach ( $urunler as $u ) {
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
	$hazir                  = $ayar;
	$hazir['urun_satiri']   = '{urun}';
	$hazir['mesaj_sablonu'] = str_replace( '{toplam}', qrms_ps_tutar( $toplam ), (string) $ayar['mesaj_sablonu'] );

	$adet = count( $satirlar );
	while ( qrms_ps_uzunluk( $mesaj ) > $sinir && $adet > 1 ) {
		--$adet;
		$gorunen   = array_slice( $satirlar, 0, $adet );
		/* translators: %d: mesaja sığmayan ürün sayısı */
		$gorunen[] = sprintf( __( '… ve %d ürün daha', 'qrms' ), count( $satirlar ) - $adet );
		$s         = $sepet;
		$s['urunler'] = array_map(
			static function ( $satir ) {
				return array( 'adet' => 1, 'urun' => $satir, 'fiyat' => 0 );
			},
			$gorunen
		);
		$mesaj = qrms_paket_siparis_mesaj( $hazir, $s ) . "\n" . __( '(Mesaj kısaltıldı; ayrıntıları sohbette yazabilirsiniz.)', 'qrms' );
	}

	return qrms_ps_uzunluk( $mesaj ) > $sinir ? qrms_ps_kisalt( $mesaj, $sinir ) : $mesaj;
}

/**
 * POST /qrms/v1/paket-siparis
 *
 * @param WP_REST_Request $istek İstek.
 * @return WP_REST_Response
 */
function qrms_ps_rest_siparis( $istek ) {
	if ( ! qrms_paket_siparis_aktif_mi() || ! qrms_paket_siparis_ziyaretci_uygun_mu() ) {
		return qrms_ps_rest_hata( 'yasak', __( 'Paket sipariş şu anda kullanılamıyor.', 'qrms' ), 403 );
	}

	$p = $istek->get_json_params();
	$p = is_array( $p ) ? $p : (array) $istek->get_body_params();

	$nonce = isset( $p['nonce'] ) && is_string( $p['nonce'] ) ? sanitize_text_field( $p['nonce'] ) : '';
	if ( ! wp_verify_nonce( $nonce, QRMS_PS_NONCE ) ) {
		return qrms_ps_rest_hata( 'nonce', __( 'Sayfanın süresi doldu. Lütfen sayfayı yenileyip tekrar deneyin.', 'qrms' ), 403 );
	}

	if ( qrms_ps_sinir_asildi( isset( $p['sid'] ) && is_string( $p['sid'] ) ? $p['sid'] : '' ) ) {
		return qrms_ps_rest_hata( 'limit', __( 'Çok sık denediniz. Bir dakika sonra tekrar deneyin.', 'qrms' ), 429 );
	}

	// Honeypot: insan bu alanı görmez.
	if ( ! empty( $p['web'] ) ) {
		return qrms_ps_rest_hata( 'gecersiz', __( 'Sipariş gönderilemedi.', 'qrms' ), 400 );
	}

	$ayar = qrms_paket_siparis_ayarlar();

	if ( qrms_ps_saat_kapali_mi( $ayar ) ) {
		return qrms_ps_rest_hata( 'kapali', (string) $ayar['kapali_mesaj'], 409 );
	}

	// Ürünler.
	$ham = isset( $p['kalemler'] ) && is_array( $p['kalemler'] ) ? array_values( $p['kalemler'] ) : array();
	if ( ! $ham ) {
		return qrms_ps_rest_hata( 'bos', __( 'Sepetiniz boş.', 'qrms' ), 400 );
	}
	if ( count( $ham ) > QRMS_PS_SATIR_TAVAN ) {
		return qrms_ps_rest_hata( 'cok_satir', __( 'Sepette çok fazla ürün var.', 'qrms' ), 400 );
	}

	$urunler = array();
	$toplam  = 0.0;
	foreach ( $ham as $k ) {
		$k    = is_array( $k ) ? $k : array();
		$adet = isset( $k['adet'] ) && is_numeric( $k['adet'] ) ? (int) $k['adet'] : 0;
		if ( $adet < 1 || $adet > QRMS_PS_ADET_TAVAN ) {
			/* translators: %d: adet sınırı */
			return qrms_ps_rest_hata( 'adet', sprintf( __( 'Bir üründen en çok %d adet sipariş verilebilir.', 'qrms' ), QRMS_PS_ADET_TAVAN ), 400 );
		}

		$ekstralar = array();
		foreach ( isset( $k['ekstralar'] ) && is_array( $k['ekstralar'] ) ? array_slice( array_values( $k['ekstralar'] ), 0, 10 ) : array() as $e ) {
			$e = is_string( $e ) ? qrms_ps_kisalt( trim( sanitize_text_field( $e ) ), 80 ) : '';
			if ( '' !== $e && ! in_array( $e, $ekstralar, true ) ) {
				$ekstralar[] = $e;
			}
		}
		$urun = qrms_ps_urun(
			isset( $k['id'] ) && is_numeric( $k['id'] ) ? (int) $k['id'] : 0,
			isset( $k['porsiyon'] ) && is_string( $k['porsiyon'] ) ? qrms_ps_kisalt( trim( sanitize_text_field( $k['porsiyon'] ) ), 80 ) : '',
			$ekstralar
		);
		if ( null === $urun ) {
			return qrms_ps_rest_hata( 'urun', __( 'Sepetteki bir ürün artık sipariş edilemiyor. Sepeti kontrol edin.', 'qrms' ), 400, array( 'id' => isset( $k['id'] ) ? absint( $k['id'] ) : 0 ) );
		}

		$not       = isset( $k['not'] ) && is_string( $k['not'] ) ? qrms_ps_kisalt( trim( sanitize_text_field( $k['not'] ) ), 100 ) : '';
		$toplam   += $adet * $urun['fiyat'];
		$urunler[] = array(
			'adet'  => $adet,
			'urun'  => $urun['ad'],
			'fiyat' => $urun['fiyat'],
			'not'   => $not,
		);
	}

	$min = (float) $ayar['min_tutar'];
	if ( $min > 0 && $toplam + 0.0001 < $min ) {
		return qrms_ps_rest_hata(
			'min_tutar',
			/* translators: %s: eksik tutar */
			sprintf( __( 'En az sipariş tutarına %s kaldı.', 'qrms' ), qrms_ps_tutar( $min - $toplam ) ),
			422,
			array( 'eksik' => round( $min - $toplam, 2 ) )
		);
	}

	// Form.
	$metin   = static function ( $anahtar, $sinir ) use ( $p ) {
		return isset( $p[ $anahtar ] ) && is_string( $p[ $anahtar ] ) ? qrms_ps_kisalt( trim( sanitize_text_field( $p[ $anahtar ] ) ), $sinir ) : '';
	};
	$ad      = $metin( 'ad', 80 );
	$telefon = $metin( 'telefon', 20 );
	$adres   = isset( $p['adres'] ) && is_string( $p['adres'] ) ? qrms_ps_kisalt( trim( sanitize_textarea_field( $p['adres'] ) ), 300 ) : '';
	$not     = isset( $p['not'] ) && is_string( $p['not'] ) ? qrms_ps_kisalt( trim( sanitize_textarea_field( $p['not'] ) ), 300 ) : '';
	$hatalar = array();

	if ( '' === $ad ) {
		$hatalar['ad'] = __( 'Ad soyad gerekli.', 'qrms' );
	}
	$rakam = preg_replace( '/\D+/', '', $telefon );
	if ( strlen( $rakam ) < 10 || strlen( $rakam ) > 15 ) {
		$hatalar['telefon'] = __( 'Geçerli bir telefon numarası girin.', 'qrms' );
	}
	if ( '' === $adres ) {
		$hatalar['adres'] = __( 'Teslimat adresi gerekli.', 'qrms' );
	}

	$odemeler = qrms_ps_acik_odemeler( $ayar );
	$odeme    = isset( $p['odeme'] ) && is_string( $p['odeme'] ) ? sanitize_key( $p['odeme'] ) : '';
	if ( $odemeler && ! isset( $odemeler[ $odeme ] ) ) {
		$hatalar['odeme'] = __( 'Bir ödeme tercihi seçin.', 'qrms' );
	}
	if ( empty( $p['kvkk'] ) ) {
		$hatalar['kvkk'] = __( 'Devam etmek için onay kutusunu işaretleyin.', 'qrms' );
	}

	if ( $hatalar ) {
		return qrms_ps_rest_hata( 'form', __( 'Lütfen işaretli alanları düzeltin.', 'qrms' ), 400, array( 'alanlar' => $hatalar ) );
	}

	$sepet = array(
		'urunler' => $urunler,
		'odeme'   => isset( $odemeler[ $odeme ] ) ? $odemeler[ $odeme ] : '',
		'ad'      => $ad,
		'telefon' => $telefon,
		'adres'   => $adres,
		'not'     => $not,
	);

	$mesaj  = qrms_ps_mesaj_sigdir( $ayar, $sepet );
	$numara = qrms_ps_numara( $ayar['wa_numara'] );

	$yanit = new WP_REST_Response( array( 'url' => 'https://wa.me/' . $numara . '?text=' . rawurlencode( $mesaj ) ), 200 );
	$yanit->header( 'Cache-Control', 'no-store, private' );

	return $yanit;
}
