<?php
/**
 * AJAX: qmo_sepet_upsell — sepet için "yanına ekleyin" önerileri.
 *
 * Kaynak sırası: (1) sepetteki ürünler için yöneticinin tanımladığı
 * cross-sell kuralları (ağırlığa göre), (2) boşluk kalırsa öneri havuzundaki
 * yüksek ağırlıklı ürünler. Sepette zaten olan, tükenen, servis saati dışında
 * kalan ve porsiyon/ekstra seçimi gerektiren ürünler (tek dokunuşla yanlış
 * fiyatla eklenmesin diye) önerilmez. Fiyat sunucuda hesaplanır; istemci
 * yalnızca görüntüler ve sipariş uç noktası fiyatı yine kendi doğrular.
 *
 * @package QR_Menu_Suite
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'wp_ajax_qmo_sepet_upsell', 'qmo_ajax_sepet_upsell' );
add_action( 'wp_ajax_nopriv_qmo_sepet_upsell', 'qmo_ajax_sepet_upsell' );

/**
 * Ürün tek dokunuşla eklenebilir mi (porsiyon/ekstra seçimi yok)?
 *
 * @param int $id Ürün kimliği.
 * @return bool
 */
if ( ! function_exists( 'qmo_sepet_upsell_basit_mi' ) ) {
	function qmo_sepet_upsell_basit_mi( $id ) {
		if ( class_exists( 'RMA_Porsiyon' ) && RMA_Porsiyon::var_mi( $id ) ) {
			return false;
		}
		if ( class_exists( 'RMA_Ekstra' ) ) {
			if ( get_post_meta( $id, RMA_Ekstra::META_MANUEL, true ) || get_post_meta( $id, RMA_Ekstra::META_LISTE, true ) ) {
				return false;
			}
		}
		return true;
	}
}

/**
 * Önerileri hesaplar.
 *
 * @param int[] $sepet_idler Sepetteki ürün kimlikleri.
 * @param int   $sinir       En fazla öneri.
 * @return array<int,array<string,mixed>>
 */
if ( ! function_exists( 'qmo_sepet_upsell_hesapla' ) ) {
	function qmo_sepet_upsell_hesapla( $sepet_idler, $sinir = 3 ) {
		$sepet_idler = array_values( array_unique( array_filter( array_map( 'absint', (array) $sepet_idler ) ) ) );
		if ( empty( $sepet_idler ) || ! function_exists( 'qmo_chat_oneri_urun_katalogu' ) ) {
			return array();
		}

		$katalog = qmo_chat_oneri_urun_katalogu();
		$uygun   = array();
		foreach ( $katalog as $id => $urun ) {
			if ( in_array( (int) $id, $sepet_idler, true ) || ! qmo_chat_oneri_havuza_uygun_mu( $id, $urun ) ) {
				continue;
			}
			$uygun[ (int) $id ] = $urun;
		}

		$sirali = array();

		if ( class_exists( 'QMO_Chatbot_DB' ) ) {
			foreach ( $sepet_idler as $kaynak ) {
				foreach ( QMO_Chatbot_DB::kurallari_getir( $kaynak ) as $kural ) {
					$hedef = (int) $kural->hedef_urun;
					if ( isset( $uygun[ $hedef ] ) && ! in_array( $hedef, $sirali, true ) ) {
						$sirali[] = $hedef;
					}
				}
			}
		}

		// Sepetteki kategorilerden FARKLI olanlar önde (içeceğin yanına içecek değil).
		$sepet_kat = array();
		foreach ( $sepet_idler as $sid ) {
			if ( isset( $katalog[ $sid ]['kategori'] ) ) {
				$sepet_kat[ $katalog[ $sid ]['kategori'] ] = true;
			}
		}
		$yedek = $uygun;
		uasort(
			$yedek,
			function ( $a, $b ) use ( $sepet_kat ) {
				$fa = isset( $sepet_kat[ $a['kategori'] ] ) ? 1 : 0;
				$fb = isset( $sepet_kat[ $b['kategori'] ] ) ? 1 : 0;
				if ( $fa !== $fb ) {
					return $fa - $fb;
				}
				$wa = isset( $a['agirlik'] ) ? (int) $a['agirlik'] : 0;
				$wb = isset( $b['agirlik'] ) ? (int) $b['agirlik'] : 0;
				return $wb - $wa;
			}
		);
		foreach ( array_keys( $yedek ) as $id ) {
			if ( ! in_array( $id, $sirali, true ) ) {
				$sirali[] = $id;
			}
		}

		$cikti = array();
		foreach ( $sirali as $id ) {
			if ( ! qmo_sepet_upsell_basit_mi( $id ) ) {
				continue;
			}
			$fiyat = (float) $uygun[ $id ]['fiyat'];
			if ( $fiyat <= 0 ) {
				continue;
			}
			$gorsel  = has_post_thumbnail( $id ) ? (string) get_the_post_thumbnail_url( $id, 'thumbnail' ) : '';
			$cikti[] = array(
				'pid'   => $id,
				'ad'    => html_entity_decode( (string) $uygun[ $id ]['urunAdi'], ENT_QUOTES, 'UTF-8' ),
				'fiyat' => $fiyat,
				'img'   => $gorsel,
			);
			if ( count( $cikti ) >= $sinir ) {
				break;
			}
		}

		return $cikti;
	}
}

/**
 * Uç nokta.
 *
 * @return void
 */
if ( ! function_exists( 'qmo_ajax_sepet_upsell' ) ) {
	function qmo_ajax_sepet_upsell() {
		qmo_nonce_dogrula();

		$oturum = function_exists( 'qmo_oturum' ) ? qmo_oturum() : false;
		if ( ! $oturum && ! ( function_exists( 'qmo_masa_guvenligi_muaf_mi' ) && qmo_masa_guvenligi_muaf_mi() ) ) {
			wp_send_json_error( array( 'kod' => 'oturum' ), 403 );
		}

		$ham   = isset( $_POST['pids'] ) ? wp_unslash( $_POST['pids'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce yukarıda; rakama çevrilir.
		$idler = array_slice( array_map( 'absint', array_filter( explode( ',', (string) $ham ), 'is_numeric' ) ), 0, 30 );

		wp_send_json_success( array( 'oneriler' => qmo_sepet_upsell_hesapla( $idler, 3 ) ) );
	}
}
