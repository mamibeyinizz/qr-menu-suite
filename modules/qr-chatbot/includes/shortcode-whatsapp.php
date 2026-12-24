<?php
/**
 * WhatsApp sohbet düğmesi.
 *
 * Müşteri düğmeye dokununca restoranın WhatsApp hattında hazır bir mesajla
 * sohbet açılır (wa.me). Yönetici numarayı, görünürlüğü (herkes / QR dışı
 * ziyaretçi) ve konumu (chatbotun karşısı, altı, üstü) Chatbot → Görünürlük
 * sayfasından seçer. Masa oturumu olan müşteriye düğme HİÇ basılmaz (Garson,
 * Hesap ve chatbot zaten var); eski "yalnızca QR" ('qr') değeri de düğmeyi
 * hiç basmaz.
 *
 * @package QR_Menu_Suite
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Telefon numarasını wa.me biçimine (yalnızca rakam, ülke kodlu) çevirir.
 *
 * "0532 123 45 67", "+90 532 123 45 67", "5321234567" → 905321234567.
 * Geçersiz numara boş döner (düğme basılmaz).
 *
 * @param string $ham Yöneticinin girdiği değer.
 * @return string
 */
if ( ! function_exists( 'qmo_wa_numara_temizle' ) ) {
	function qmo_wa_numara_temizle( $ham ) {
		$n = preg_replace( '/\D+/', '', (string) $ham );
		if ( ! is_string( $n ) || '' === $n ) {
			return '';
		}
		if ( 0 === strpos( $n, '00' ) ) {
			$n = substr( $n, 2 );
		} elseif ( 11 === strlen( $n ) && '0' === $n[0] ) {
			$n = '90' . substr( $n, 1 );
		} elseif ( 10 === strlen( $n ) && '5' === $n[0] ) {
			$n = '90' . $n;
		}
		return ( strlen( $n ) >= 10 && strlen( $n ) <= 15 ) ? $n : '';
	}
}

/**
 * WhatsApp düğmesi bu istekte basılsın mı?
 *
 * @param string $gorunurluk herkes | qr_disi | qr (eski değer: hiç basılmaz).
 * @param bool   $oturum_var Geçerli masa oturumu var mı.
 * @return bool
 */
if ( ! function_exists( 'qmo_wa_gorunsun_mu' ) ) {
	function qmo_wa_gorunsun_mu( $gorunurluk, $oturum_var ) {
		switch ( $gorunurluk ) {
			case 'qr':
				return false;
			case 'qr_disi':
				return ! $oturum_var;
			default:
				return true;
		}
	}
}

/**
 * Resmi WhatsApp simgesi (tek renkli glif, 24×24).
 *
 * @return string
 */
if ( ! function_exists( 'qmo_wa_ikon_svg' ) ) {
	function qmo_wa_ikon_svg() {
		return '<svg viewBox="0 0 24 24" width="100%" height="100%" aria-hidden="true" focusable="false" fill="currentColor"><path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 01-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 01-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 012.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0012.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 005.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 00-3.48-8.413Z"/></svg>';
	}
}

/**
 * wp_footer: WhatsApp düğmesini basar.
 *
 * @return void
 */
if ( ! function_exists( 'qmo_wa_footer_bas' ) ) {
	function qmo_wa_footer_bas() {
		if ( is_admin() || 'yes' !== qmo_chatbot_ayar( 'qmo_wa_aktif' ) ) {
			return;
		}

		// Paket Sipariş açıkken ve ziyaretçinin masa oturumu YOKKEN yüzen düğme
		// basılmaz; masadaki müşteri düğmeyi her zaman görür. Kapalıyken aynı.
		if ( function_exists( 'qrms_paket_siparis_aktif_mi' ) && qrms_paket_siparis_aktif_mi()
			&& qrms_paket_siparis_ziyaretci_uygun_mu() ) {
			return;
		}

		$numara = qmo_wa_numara_temizle( qmo_chatbot_ayar( 'qmo_wa_numara' ) );
		if ( '' === $numara ) {
			return;
		}

		$gorunurluk = (string) qmo_chatbot_ayar( 'qmo_wa_gorunurluk' );
		if ( ! in_array( $gorunurluk, array( 'herkes', 'qr', 'qr_disi' ), true ) ) {
			$gorunurluk = 'herkes';
		}
		$oturum = function_exists( 'qmo_oturum' ) ? qmo_oturum() : false;
		// Masa oturumu olan müşteride Garson, Hesap ve chatbot zaten var: yüzen
		// WhatsApp düğmesi gereksiz kalabalık. Yalnızca oturumsuz ziyaretçiye basılır.
		if ( $oturum ) {
			return;
		}
		if ( ! qmo_wa_gorunsun_mu( $gorunurluk, (bool) $oturum ) ) {
			return;
		}

		$konum = (string) qmo_chatbot_ayar( 'qmo_wa_konum' );
		if ( ! in_array( $konum, array( 'karsi', 'alt', 'ust' ), true ) ) {
			$konum = 'karsi';
		}
		$bot_sag = 'left' !== qmo_chatbot_ayar( 'qmo_chatbot_position' );
		// "Karşısı": chatbotun bulunduğu tarafın tersi. Alt/üst: aynı taraf.
		$sag = ( 'karsi' === $konum ) ? ! $bot_sag : $bot_sag;

		$yuk_map = qmo_chatbot_yukseklik_haritasi();
		$yuk     = (string) qmo_chatbot_ayar( 'qmo_chatbot_offset' );
		$alt     = isset( $yuk_map[ $yuk ] ) ? (int) $yuk_map[ $yuk ] : 108;
		$boyut   = max( 30, (int) get_option( 'gemini_icon_size', 50 ) );
		if ( 'alt' === $konum ) {
			$alt = max( 12, $alt - $boyut - 12 );
		} elseif ( 'ust' === $konum ) {
			$alt = $alt + $boyut + 12;
		}

		$mesaj = trim( (string) qmo_chatbot_ayar( 'qmo_wa_mesaj' ) );
		if ( is_array( $oturum ) && ! empty( $oturum['masa'] ) ) {
			$masa  = preg_match( '/^masa-(\d+)$/', (string) $oturum['masa'], $es ) ? $es[1] : (string) $oturum['masa'];
			$mesaj = trim( $mesaj . "\n" . sprintf( /* translators: %s: masa numarası */ __( 'Masa: %s', 'qrms' ), $masa ) );
		}
		$href = 'https://wa.me/' . $numara . ( '' !== $mesaj ? '?text=' . rawurlencode( $mesaj ) : '' );

		$etiket = __( 'WhatsApp ile yazın', 'qrms' );
		?>
		<style id="qmo-wa-css">
			.qmo-wa-fab{position:fixed;z-index:2147482700;width:var(--qmo-wa-size,50px);height:var(--qmo-wa-size,50px);border-radius:50%;background:#25d366;color:#fff;display:flex;align-items:center;justify-content:center;padding:calc(var(--qmo-wa-size,50px)*.2);box-sizing:border-box;box-shadow:0 4px 14px rgba(0,0,0,.35);text-decoration:none;transition:transform .2s ease,box-shadow .2s ease;bottom:calc(var(--qmo-wa-bottom,108px) + env(safe-area-inset-bottom,0px))}
			.qmo-wa-fab.is-right{right:max(20px,env(safe-area-inset-right,0px))}
			.qmo-wa-fab.is-left{left:max(20px,env(safe-area-inset-left,0px))}
			.qmo-wa-fab:hover,.qmo-wa-fab:focus-visible{transform:scale(1.08);box-shadow:0 6px 18px rgba(0,0,0,.45);color:#fff}
			.qmo-wa-fab:focus-visible{outline:3px solid #fff;outline-offset:3px}
			@media (prefers-reduced-motion:reduce){.qmo-wa-fab{transition:none}}
			body:has(#rma-modal.open) .qmo-wa-fab,body:has(#rma-panel-sheet.open) .qmo-wa-fab{display:none}
		</style>
		<a class="qmo-wa-fab <?php echo $sag ? 'is-right' : 'is-left'; ?>" href="<?php echo esc_url( $href ); ?>" target="_blank" rel="noopener noreferrer" aria-label="<?php echo esc_attr( $etiket ); ?>" title="<?php echo esc_attr( $etiket ); ?>" style="--qmo-wa-size:<?php echo (int) $boyut; ?>px;--qmo-wa-bottom:<?php echo (int) $alt; ?>px">
			<?php echo qmo_wa_ikon_svg(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- sabit SVG. ?>
		</a>
		<?php
	}
}
