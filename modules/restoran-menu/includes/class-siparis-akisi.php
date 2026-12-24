<?php
/**
 * QR Servis sipariş akışı (F5b): WP → Cloud Functions köprüsü.
 *
 * Sözleşme: mamibeyinizz/aiapp docs/F1_TASARIM.md (F2.1 syncMenu, F5a createQrOrder).
 *
 *  - createQrOrder ('servis_hesabi' modu): `calls/siparis` yazıldıktan sonra, dönen
 *    belge kimliği (callId) ile çağrılır. Müşteri beklemez (shutdown). 5xx / ağ hatası /
 *    429'da AYNI wpOrderId ile en çok 3 deneme (ortak sayaç); 4xx'te deneme yok.
 *  - createQrOrder ('anahtar' modu, 1.3.1): callId GÖNDERİLMEZ; sipariş çağrısını sunucu
 *    siparişle aynı transaction'da yazar ve callId'yi döner (sunucu_siparisi()). İstek
 *    yanıttan önce, eşzamanlı gider: müşteri sonucu görür, servis hesabı kullanılmaz.
 *  - syncMenu: ürün/kategori kaydında (debounce'lu) + günlük tam senkron.
 *
 * Ayar `qmo_siparis_akisi` KAPALIYKEN hiçbir kanca kaydedilmez, hiçbir HTTP
 * isteği atılmaz: davranış bugünküyle birebir aynıdır.
 *
 * Sırlar: siteKey'ler wp_options'ta (autoload=no) ya da wp-config sabitinde
 * (QMO_QR_SITE_KEY / QMO_MENU_SITE_KEY) tutulur; koda/depoya yazılmaz.
 *
 * @package QR_Menu_Suite
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'RMA_Siparis_Akisi' ) ) :

class RMA_Siparis_Akisi {

	const OPT_AKTIF    = 'qmo_siparis_akisi';
	const OPT_QR_KEY   = 'qmo_qr_site_key';
	const OPT_MENU_KEY = 'qmo_menu_site_key';
	const OPT_UYARI    = 'qmo_siparis_akisi_uyari';

	const HOOK_SIPARIS_TEKRAR = 'qmo_qr_siparis_tekrar';
	const HOOK_MENU           = 'qmo_menu_senkron';
	const HOOK_MENU_GUNLUK    = 'qmo_menu_senkron_gunluk';

	/** Toplam deneme (ilk istek dahil). 5xx / ağ / 429 ortak sayaç. */
	const MAX_DENEME = 3;

	/** syncMenu `masalar` üst sınırı (sunucu >300 → 400, hiçbir şey yazılmaz). */
	const MASA_MAX = 300;

	/** Sunucu porsiyon sınırı (F5d: 1–10). "Standart" satırı dahil. */
	const PORSIYON_MAX = 10;

	/** syncMenu üst sınırı (sunucu >2000 → 400). */
	const MENU_MAX = 2000;

	const OPT_STATUS = 'qmo_menu_status_son';

	/** menuStatus önbelleği (sözleşme önerisi: 60 sn transient). */
	const STATUS_TTL = 60;

	/** menuStatus hatasında (fail-open) yeniden denemeden önce bekleme. */
	const STATUS_HATA_TTL = 30;

	/** Menü senkronunu tetikleyen meta anahtarları. */
	const TETIK_META = array( '_rma_tukendi', '_rma_porsiyonlar', '_rma_ekstra_manuel', '_rma_ekstra_listeler', 'rma_price', '_qmo_kombin_fiyat', '_qmo_is_kombin' );

	/** @var bool Bu istekte menü senkronu zaten planlandı mı. */
	private static $menu_planlandi = false;

	/* =============================================================
	   KURULUM
	============================================================= */

	/**
	 * Kancaları kaydeder. Yönetim ayarı her zaman; akış kancaları yalnızca açıkken.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_post_qmo_siparis_akisi_kaydet', array( __CLASS__, 'ayar_kaydet' ) );
		add_action( 'admin_post_qmo_siparis_akisi_esitle', array( __CLASS__, 'elle_esitle' ) );
		add_action( 'admin_post_qmo_siparis_akisi_uyari_temizle', array( __CLASS__, 'uyari_temizle' ) );
		add_action( 'admin_post_qmo_siparis_akisi_masa_kontrol', array( __CLASS__, 'masa_kontrol' ) );

		if ( ! self::aktif() ) {
			return;
		}

		add_action( 'admin_notices', array( __CLASS__, 'uyari_goster' ) );

		add_action( self::HOOK_SIPARIS_TEKRAR, array( __CLASS__, 'siparis_gonder' ), 10, 3 );
		add_action( self::HOOK_MENU, array( __CLASS__, 'menu_senkron_calistir' ), 10, 1 );
		add_action( self::HOOK_MENU_GUNLUK, array( __CLASS__, 'menu_senkron_gunluk' ) );

		add_action( 'save_post_rma_menu_item', array( __CLASS__, 'menu_degisti_urun' ), 20, 2 );
		add_action( 'trashed_post', array( __CLASS__, 'menu_degisti_yazi' ), 20 );
		add_action( 'untrashed_post', array( __CLASS__, 'menu_degisti_yazi' ), 20 );
		add_action( 'deleted_post', array( __CLASS__, 'menu_degisti_yazi' ), 20 );
		add_action( 'created_rma_category', array( __CLASS__, 'menu_degisti' ), 20 );
		add_action( 'edited_rma_category', array( __CLASS__, 'menu_degisti' ), 20 );
		add_action( 'delete_rma_category', array( __CLASS__, 'menu_degisti' ), 20 );

		// Tükendi / porsiyon / ekstra / fiyat meta'sı ve ekstra listeleri değişince de senkron.
		add_action( 'added_post_meta', array( __CLASS__, 'meta_degisti' ), 20, 4 );
		add_action( 'updated_post_meta', array( __CLASS__, 'meta_degisti' ), 20, 4 );
		add_action( 'deleted_post_meta', array( __CLASS__, 'meta_degisti' ), 20, 4 );
		// Masa eklenince / silinince / adı değişince (QMO_Masalar do_action'ı).
		add_action( 'qmo_masalar_degisti', array( __CLASS__, 'menu_degisti' ), 20 );
		add_action( 'add_option_rma_ekstra_listeleri', array( __CLASS__, 'menu_degisti' ), 20 );
		add_action( 'update_option_rma_ekstra_listeleri', array( __CLASS__, 'menu_degisti' ), 20 );

		add_action( 'init', array( __CLASS__, 'gunluk_planla' ), 30 );
	}

	/**
	 * Akış açık mı? (Varsayılan: kapalı.)
	 *
	 * @return bool
	 */
	public static function aktif() {
		return 1 === (int) get_option( self::OPT_AKTIF, 0 );
	}

	/**
	 * Günlük tam senkronu (yoksa) zamanlar.
	 *
	 * @return void
	 */
	public static function gunluk_planla() {
		if ( ! wp_next_scheduled( self::HOOK_MENU_GUNLUK ) ) {
			wp_schedule_event( time() + 3600, 'daily', self::HOOK_MENU_GUNLUK );
		}
	}

	/* =============================================================
	   SIR / İMZA / HTTP
	============================================================= */

	/**
	 * siteKey'i döndürür (sabit > seçenek).
	 *
	 * @param string $tur 'qr' | 'menu'.
	 * @return string
	 */
	public static function anahtar( $tur ) {
		if ( class_exists( 'QMO_Baglanti' ) ) {
			return QMO_Baglanti::anahtar( $tur );
		}
		$sabit = 'qr' === $tur ? 'QMO_QR_SITE_KEY' : 'QMO_MENU_SITE_KEY';
		if ( defined( $sabit ) && '' !== trim( (string) constant( $sabit ) ) ) {
			return trim( (string) constant( $sabit ) );
		}

		return trim( (string) get_option( 'qr' === $tur ? self::OPT_QR_KEY : self::OPT_MENU_KEY, '' ) );
	}

	/**
	 * Yönetim ekranı için maskeli gösterim (son 4 karakter).
	 *
	 * @param string $anahtar Ham anahtar.
	 * @return string
	 */
	public static function maske( $anahtar ) {
		$anahtar = (string) $anahtar;
		if ( '' === $anahtar ) {
			return '';
		}

		return str_repeat( '•', 12 ) . substr( $anahtar, -4 );
	}

	/**
	 * `X-QRS-Signature` başlığı: t=<unix>,v1=<hex HMAC-SHA256(key, "<t>.<ham gövde>")>.
	 *
	 * @param string   $ham_govde Gönderilecek AYNI ham dizgi.
	 * @param string   $anahtar   siteKey.
	 * @param int|null $t         Unix saniye (test için).
	 * @return string
	 */
	public static function imza_basligi( $ham_govde, $anahtar, $t = null ) {
		if ( class_exists( 'QMO_Baglanti' ) ) {
			return QMO_Baglanti::imza_basligi( $ham_govde, $anahtar, $t ); // Ortak imza (createCall/callStatus da kullanır).
		}
		$t   = null === $t ? time() : (int) $t;
		$imz = hash_hmac( 'sha256', $t . '.' . $ham_govde, $anahtar );

		return 't=' . $t . ',v1=' . $imz;
	}

	/**
	 * Cloud Function adresi.
	 *
	 * @param string $fonksiyon createQrOrder | syncMenu.
	 * @return string Boşsa proje kimliği yok.
	 */
	public static function fonksiyon_url( $fonksiyon ) {
		// Eşleştirmeyle gelen uç adresi (beyaz listeden geçmiş) önceliklidir.
		$url = class_exists( 'QMO_Baglanti' ) ? QMO_Baglanti::uc_url( $fonksiyon ) : '';
		if ( '' === $url ) {
			$proje = class_exists( 'QMO_Firestore' ) ? QMO_Firestore::project_id() : '';
			if ( '' === $proje ) {
				return '';
			}
			$url = 'https://europe-west1-' . rawurlencode( $proje ) . '.cloudfunctions.net/' . $fonksiyon;
		}

		return (string) apply_filters( 'qmo_siparis_akisi_url', $url, $fonksiyon );
	}

	/**
	 * İmzalı POST. Ağ hatasında kod = 0.
	 *
	 * @param string $fonksiyon createQrOrder | syncMenu.
	 * @param array  $payload   Gövde.
	 * @param string $anahtar   siteKey.
	 * @param float  $timeout   Zaman aşımı (sn); varsayılan 15.
	 * @return array{kod:int,govde:array|null,hata:string}
	 */
	public static function istek( $fonksiyon, array $payload, $anahtar, $timeout = 15 ) {
		$url = self::fonksiyon_url( $fonksiyon );
		if ( '' === $url ) {
			return array( 'kod' => -1, 'govde' => null, 'hata' => 'Firebase proje kimliği yok' );
		}

		$ham = wp_json_encode( $payload ); // İmzalanan ve gönderilen AYNI dizgi.
		$yan = wp_remote_post(
			$url,
			array(
				'timeout' => $timeout,
				'headers' => array(
					'Content-Type'    => 'application/json',
					'X-QRS-Signature' => self::imza_basligi( $ham, $anahtar ),
				),
				'body'    => $ham,
			)
		);

		if ( is_wp_error( $yan ) ) {
			return array( 'kod' => 0, 'govde' => null, 'hata' => $yan->get_error_message() );
		}

		$govde = json_decode( wp_remote_retrieve_body( $yan ), true );

		return array(
			'kod'   => (int) wp_remote_retrieve_response_code( $yan ),
			'govde' => is_array( $govde ) ? $govde : null,
			'hata'  => '',
		);
	}

	/**
	 * Yanıt sınıfı: tamam | tekrar (5xx, ağ, 429) | kalici (diğer 4xx, yapılandırma).
	 *
	 * @param int $kod HTTP kodu (0 = ağ, -1 = yapılandırma).
	 * @return string
	 */
	public static function siniflandir( $kod ) {
		$kod = (int) $kod;
		if ( $kod >= 200 && $kod < 300 ) {
			return 'tamam';
		}
		if ( 0 === $kod || 429 === $kod || $kod >= 500 ) {
			return 'tekrar';
		}

		return 'kalici';
	}

	/**
	 * Bir sonraki denemeye kadar saniye. $deneme = az önce başarısız olan deneme no.
	 *
	 * @param int $kod    HTTP kodu.
	 * @param int $deneme Başarısız deneme no (1..).
	 * @return int
	 */
	public static function tekrar_gecikmesi( $kod, $deneme ) {
		if ( 429 === (int) $kod ) {
			return 65; // Sözleşme: dakika sonra.
		}

		return 1 === (int) $deneme ? 60 : 300;
	}

	/* =============================================================
	   SİPARİŞ → createQrOrder
	============================================================= */

	/**
	 * Firestore belge kimliğinden wpOrderId: yalnız harf/rakam/tire, 1-64.
	 *
	 * @param string $order_id calls belge kimliği.
	 * @return string Boşsa türetilemedi.
	 */
	public static function wp_order_id( $order_id ) {
		$s = preg_replace( '/[^A-Za-z0-9-]/', '', (string) $order_id );

		return substr( is_string( $s ) ? $s : '', 0, 64 );
	}

	/**
	 * Sözleşme gövdesi. Ad/istasyon gönderilmez; fiyat yalnız `birimFiyatKurus`
	 * (WP'nin sunucu hesabı). Geçersizse null.
	 *
	 * Kalem alanları: item_id, adet, not?, porsiyon_id?, ekstra_idler?, birim_kurus (int ≥ 0, zorunlu).
	 *
	 * @param string $branch_id Şube.
	 * @param string $masa      Masa no.
	 * @param string $order_id  calls belge kimliği (callId).
	 * @param array  $kalemler  Hazırlanmış kalemler.
	 * @return array|null
	 */
	public static function siparis_govdesi( $branch_id, $masa, $order_id, array $kalemler ) {
		$wp_id = self::wp_order_id( $order_id );
		if ( '' === $branch_id || '' === (string) $masa || '' === $wp_id || '' === (string) $order_id ) {
			return null;
		}
		if ( empty( $kalemler ) || count( $kalemler ) > 40 ) {
			return null;
		}

		$items = array();
		foreach ( $kalemler as $k ) {
			$id    = isset( $k['item_id'] ) ? (int) $k['item_id'] : 0;
			$kurus = isset( $k['birim_kurus'] ) ? $k['birim_kurus'] : null;
			if ( $id < 1 || ! is_int( $kurus ) || $kurus < 0 || $kurus > 10000000 ) {
				return null; // Çözülemeyen kalem/fiyat: sunucu tüm siparişi reddeder.
			}
			$satir = array( 'itemId' => (string) $id );
			if ( isset( $k['porsiyon_id'] ) && '' !== (string) $k['porsiyon_id'] ) {
				$satir['porsiyonId'] = mb_substr( (string) $k['porsiyon_id'], 0, 60 );
			}
			if ( ! empty( $k['ekstra_idler'] ) ) {
				$satir['ekstraIdler'] = array_slice( array_values( array_map( 'strval', (array) $k['ekstra_idler'] ) ), 0, 10 );
			}
			$satir['adet']            = max( 1, min( 50, (int) ( isset( $k['adet'] ) ? $k['adet'] : 1 ) ) );
			$satir['birimFiyatKurus'] = $kurus;
			$not                      = isset( $k['not'] ) ? trim( (string) $k['not'] ) : '';
			if ( '' !== $not ) {
				$satir['not'] = mb_substr( $not, 0, 140 );
			}
			$items[] = $satir;
		}

		return array(
			'branchId'  => (string) $branch_id,
			'masaNo'    => (string) $masa,
			'wpOrderId' => $wp_id,
			'callId'    => (string) $order_id,
			'items'     => $items,
		);
	}

	/**
	 * TL → tam sayı kuruş (yarım kuruş yukarı; float hatasına karşı round()).
	 *
	 * @param float|int|string $tl Tutar.
	 * @return int
	 */
	public static function kurus( $tl ) {
		return (int) round( (float) $tl * 100 );
	}

	/**
	 * Porsiyon seçenekleri (WP'de kimlik yok: kimlik = ad). "Standart" satırı WP'nin
	 * gösterim listesindeki gibi, fark 0 satırı yoksa eklenir; kimliği sabit 'Standart'
	 * (müşterinin gördüğü çevrilmiş etiket ayrıca kabul edilir).
	 *
	 * @param int $id Ürün.
	 * @return array<int,array{id:string,fark:float,etiketler:string[]}>
	 */
	public static function porsiyon_secenekleri( $id ) {
		if ( ! class_exists( 'RMA_Porsiyon' ) ) {
			return array();
		}
		$satirlar = RMA_Porsiyon::oku( $id );
		if ( empty( $satirlar ) ) {
			return array();
		}

		$sec = array();
		$gos = RMA_Porsiyon::gosterim_listesi( $id );
		if ( count( $gos ) > count( $satirlar ) ) {
			$sec[] = array(
				'id'        => 'Standart',
				'fark'      => 0.0,
				'etiketler' => array_values( array_unique( array( 'Standart', (string) $gos[0]['ad'] ) ) ),
			);
		}
		foreach ( $satirlar as $r ) {
			$sec[] = array( 'id' => (string) $r['ad'], 'fark' => (float) $r['fark'], 'etiketler' => array( (string) $r['ad'] ) );
		}

		return $sec;
	}

	/**
	 * Küçük harf + trim anahtarı; sunucunun `normKey`'i (Türkçe yerel ayar) ile aynı kural.
	 *
	 * @param string $s Metin.
	 * @return string
	 */
	private static function anahtar_norm( $s ) {
		// Sunucu: s.trim().toLocaleLowerCase("tr") — İ→i, I→ı (PHP'nin mb_strtolower'ı İ'yi "i̇" yapar).
		return mb_strtolower( strtr( trim( (string) $s ), array( 'İ' => 'i', 'I' => 'ı' ) ), 'UTF-8' );
	}

	/**
	 * TEK AYRIŞTIRICI: bugünkü "Ad (Porsiyon)" kalem adı ve ekstra ad dizisinden
	 * sözleşme alanları. Çağrıya (calls/siparis) yazılan alanlar buna bağlı DEĞİL.
	 *
	 * - Sondaki parantez, ürünün porsiyon etiketlerinden biriyle (büyük/küçük harf duyarsız)
	 *   eşleşirse porsiyondur; eşleşmezse ürün adının parçasıdır.
	 * - Ürünün porsiyonu var ama etiket yoksa/eşleşmediyse: fark 0 olan satır
	 *   (qmo_siparis_kalem_unit_price taban fiyatı ile tutarlı).
	 * - Ekstralar tekrarsız (harf duyarsız), ad olarak, en çok 10.
	 *
	 * @param string   $urun_adi       Kalem adı ("Lahmacun (Duble)").
	 * @param int      $item_id        Ürün.
	 * @param string[] $ekstra_adlari  Doğrulanmış ekstra adları.
	 * @return array{porsiyonId:string|null,ekstraIdler:string[]}
	 */
	public static function kalem_ayristir( $urun_adi, $item_id, array $ekstra_adlari = array() ) {
		$secenekler = self::porsiyon_secenekleri( (int) $item_id );
		$porsiyon   = null;

		if ( ! empty( $secenekler ) ) {
			$etiket = '';
			if ( preg_match( '/^(.*?)\s*\(([^()]*)\)\s*$/u', (string) $urun_adi, $m ) ) {
				$etiket = self::anahtar_norm( $m[2] );
			}
			if ( '' !== $etiket ) {
				foreach ( $secenekler as $o ) {
					foreach ( $o['etiketler'] as $e ) {
						if ( self::anahtar_norm( $e ) === $etiket ) {
							$porsiyon = $o['id'];
							break 2;
						}
					}
				}
			}
			if ( null === $porsiyon ) {
				foreach ( $secenekler as $o ) {
					if ( abs( $o['fark'] ) < 0.005 ) {
						$porsiyon = $o['id'];
						break;
					}
				}
			}
		}

		$ekstralar = array();
		$gorulen   = array();
		foreach ( $ekstra_adlari as $ad ) {
			$ad = trim( (string) $ad );
			$k  = self::anahtar_norm( $ad );
			if ( '' === $ad || isset( $gorulen[ $k ] ) ) {
				continue;
			}
			$gorulen[ $k ] = true;
			$ekstralar[]   = $ad;
			if ( count( $ekstralar ) >= 10 ) {
				break;
			}
		}

		return array( 'porsiyonId' => $porsiyon, 'ekstraIdler' => $ekstralar );
	}

	/**
	 * Temiz sipariş kalemlerini sözleşme kalemlerine çevirir. Fiyat çözülemezse null.
	 *
	 * @param array $temiz qmo_siparis_isle_govde() kalemleri.
	 * @return array|null
	 */
	public static function kalemleri_hazirla( array $temiz ) {
		$out = array();
		foreach ( $temiz as $k ) {
			$id = isset( $k['item_id'] ) ? (int) $k['item_id'] : 0;
			if ( $id < 1 || ! function_exists( 'qmo_siparis_kalem_unit_price' ) ) {
				return null;
			}
			$ekstra = isset( $k['ekstralar'] ) ? (array) $k['ekstralar'] : array();
			$ay     = self::kalem_ayristir( isset( $k['urunAdi'] ) ? $k['urunAdi'] : '', $id, $ekstra );
			$birim  = qmo_siparis_kalem_unit_price( $id, isset( $k['urunAdi'] ) ? $k['urunAdi'] : '', $ay['ekstraIdler'] );
			if ( null === $birim ) {
				return null;
			}
			$out[] = array(
				'item_id'      => $id,
				'adet'         => isset( $k['adet'] ) ? $k['adet'] : 1,
				'not'          => isset( $k['not'] ) ? $k['not'] : '',
				'porsiyon_id'  => $ay['porsiyonId'],
				'ekstra_idler' => $ay['ekstraIdler'],
				'birim_kurus'  => self::kurus( $birim ),
			);
		}

		return $out;
	}

	/**
	 * Sipariş yazıldıktan sonra çağrılır. Müşteriyi bekletmez: istek shutdown'da.
	 *
	 * @param string $order_id calls belge kimliği.
	 * @param string $masa     Masa.
	 * @param array  $temiz    Temiz kalemler.
	 * @return void
	 */
	public static function siparis_bildir( $order_id, $masa, array $temiz ) {
		if ( ! self::aktif() ) {
			return;
		}

		$branch  = class_exists( 'QMO_Firestore' ) ? QMO_Firestore::branch_id() : '';
		$kalem   = self::kalemleri_hazirla( $temiz );
		$payload = null === $kalem ? null : self::siparis_govdesi( $branch, $masa, $order_id, $kalem );
		if ( null === $payload ) {
			self::uyari_ekle(
				'siparis-yerel',
				'Sipariş QR Servis\'e iletilemedi: şube kimliği, masa, ürün kimliği ya da birim fiyat çözülemedi. Sipariş yalnızca garson çağrısı olarak düştü.'
			);
			return;
		}

		add_action(
			'shutdown',
			static function () use ( $payload ) {
				// Yanıt istemciye gittikten sonra çalış (FPM / LiteSpeed).
				if ( function_exists( 'fastcgi_finish_request' ) ) {
					fastcgi_finish_request();
				} elseif ( function_exists( 'litespeed_finish_request' ) ) {
					litespeed_finish_request();
				}
				self::siparis_gonder( $payload['wpOrderId'], $payload, 1 );
			},
			5
		);
	}

	/**
	 * createQrOrder isteği (ilk deneme shutdown'da, tekrarlar wp-cron'dan).
	 *
	 * @param string $wp_order_id wpOrderId.
	 * @param array  $payload     Gövde (aynı içerik her denemede).
	 * @param int    $deneme      Bu deneme no (1..MAX_DENEME).
	 * @return void
	 */
	public static function siparis_gonder( $wp_order_id, $payload, $deneme = 1 ) {
		if ( ! self::aktif() || ! is_array( $payload ) ) {
			return;
		}
		$deneme = max( 1, (int) $deneme );

		$anahtar = self::anahtar( 'qr' );
		if ( '' === $anahtar ) {
			self::uyari_ekle( 'siparis-anahtar', 'QR siparişi iletilemedi: QR siteKey tanımlı değil (Diğer Ayarlar › QR Servis Sipariş Akışı).' );
			return;
		}

		$r      = self::istek( 'createQrOrder', $payload, $anahtar );
		$sinif  = self::siniflandir( $r['kod'] );

		if ( 'tamam' === $sinif ) {
			return;
		}

		if ( 'tekrar' === $sinif && $deneme < self::MAX_DENEME ) {
			wp_schedule_single_event(
				time() + self::tekrar_gecikmesi( $r['kod'], $deneme ),
				self::HOOK_SIPARIS_TEKRAR,
				array( (string) $wp_order_id, $payload, $deneme + 1 )
			);
			return;
		}

		$ek = '';
		if ( 422 === $r['kod'] && is_array( $r['govde'] ) && ! empty( $r['govde']['itemIdler'] ) ) {
			$ek = ' Uygulamadaki menüde karşılığı olmayan / fiyatı bozuk ürün kimlikleri: '
				. implode( ', ', array_map( 'sanitize_text_field', array_map( 'strval', (array) $r['govde']['itemIdler'] ) ) )
				. '. Menü yeniden eşitleniyor; uyarı sürerse ürünlerin fiyatını kontrol edin.';
		}
		$neden = 'tekrar' === $sinif
			? 'tüm denemeler tükendi (HTTP ' . $r['kod'] . ')'
			: 'HTTP ' . $r['kod'] . ( isset( $r['govde']['kod'] ) ? ' / ' . sanitize_key( (string) $r['govde']['kod'] ) : '' );

		self::uyari_ekle(
			'siparis-' . ( 422 === $r['kod'] ? '422' : 'hata' ),
			'QR siparişi (' . $wp_order_id . ') QR Servis\'e iletilemedi: ' . $neden . '. Sipariş garson çağrısı olarak düştü, fiş oluşmadı.' . $ek
		);
	}

	/* =============================================================
	   SİPARİŞ → createQrOrder, servis hesabısız ('anahtar' modu)
	============================================================= */

	/** Sipariş → çağrı kaydı transient öneki (ardına md5(order_id)). */
	const CAGRI_ONEK = 'qmo_sip_cagri_';

	/** Kayıt ömrü: iptal uzlaştırma penceresinin (1 gün) üstünde. */
	const CAGRI_TTL = 2 * DAY_IN_SECONDS;

	/** callStatus kurtarma okuması zaman aşımı tavanı (sn). */
	const DURUM_TIMEOUT = 4;

	/** createQrOrder (servis hesabısız yol) zaman aşımı tavanı (sn). */
	const SIPARIS_TIMEOUT = 10;

	/** Garson yedeği (createCall) zaman aşımı tavanı (sn). */
	const YEDEK_TIMEOUT = 5;

	/** Toplam istek bütçesi varsayılanı ve sınırları (sn). */
	const TOPLAM_BUTCE = 22;

	/** Bir adım için kalan süre bundan azsa adım atlanır (sn). */
	const ADIM_ESIK = 3;

	/** @var float|null İstek son tarihi (microtime). */
	private static $bitis = null;

	/** @var array<int,string> Bütçe yüzünden atlanan adımlar. */
	private static $atlanan = array();

	/**
	 * Sipariş isteği için tek son tarih kurar. Toplam bütçe `qmo_siparis_toplam_butce`
	 * filtresiyle değişir, 10–25 sn arasına kısılır. İstek PHP başlangıcından beri çok
	 * geçmemişse (≤5 sn) o an başlangıç sayılır (kilit/önyükleme süresi bütçeden düşer).
	 *
	 * @return void
	 */
	public static function sure_baslat() {
		$butce = (float) apply_filters( 'qmo_siparis_toplam_butce', self::TOPLAM_BUTCE );
		$butce = max( 10.0, min( 25.0, $butce ) );
		$simdi = microtime( true );
		$bas   = $simdi;
		if ( ! empty( $_SERVER['REQUEST_TIME_FLOAT'] ) ) {
			$rt = (float) $_SERVER['REQUEST_TIME_FLOAT'];
			if ( $rt <= $simdi && ( $simdi - $rt ) <= 5.0 ) {
				$bas = $rt;
			}
		}
		self::$bitis   = $bas + $butce;
		self::$atlanan = array();
	}

	/**
	 * Kalan bütçe (sn). Son tarih kurulmamışsa büyük bir değer (sınırsız).
	 *
	 * @return float
	 */
	public static function kalan() {
		return null === self::$bitis ? 1000.0 : max( 0.0, self::$bitis - microtime( true ) );
	}

	/**
	 * Bir ağ çağrısının zaman aşımı: min(tavan, kalan − 1). 1 sn'den azsa 0 (çağrı yapılmaz).
	 *
	 * @param float $tavan Adımın kendi tavanı.
	 * @return float
	 */
	public static function sinirla( $tavan ) {
		$t = min( (float) $tavan, self::kalan() - 1.0 );

		return $t >= 1.0 ? $t : 0.0;
	}

	/**
	 * Kalan süre eşiğin (3 sn) üstünde mi? Değilse adım "atlandı" olarak kaydedilir.
	 *
	 * @param string $adim Adım adı (kurtarma | yedek).
	 * @return bool
	 */
	public static function adim_yapilabilir( $adim ) {
		if ( self::kalan() >= self::ADIM_ESIK ) {
			return true;
		}
		self::$atlanan[] = (string) $adim;

		return false;
	}

	/**
	 * Atlanan adımlar.
	 *
	 * @return array<int,string>
	 */
	public static function atlananlar() {
		return self::$atlanan;
	}

	/**
	 * Sipariş servis hesabısız yoldan mı gider? Bağlantı 'anahtar' (servis hesabı olsa da
	 * olmasa da) VE sipariş akışı açık. Akış kapalıyken ('wp' modu) sipariş servis
	 * hesabıyla `calls`'a yazılır; servis hesabı yoksa QR sipariş kapalıdır.
	 *
	 * @return bool
	 */
	public static function sunucu_yolu() {
		return self::aktif() && class_exists( 'QMO_Baglanti' ) && 'anahtar' === QMO_Baglanti::mod();
	}

	/**
	 * Sunucu çağrısı modunun gövdesi: callId yok; satır başına notTr (çevrildiyse) ve notDili.
	 *
	 * @param string $branch_id Şube.
	 * @param string $masa      Masa no (sunucu masa kaydıyla tutarlılığı denetler).
	 * @param string $order_id  WP sipariş kimliği (wpOrderId'nin kaynağı).
	 * @param array  $kalemler  kalemleri_hazirla() çıktısı.
	 * @param array  $not_trler Kalem sırası → Türkçe not (yalnız başarılı çeviriler).
	 * @param string $dil       Müşteri notlarının dili.
	 * @return array|null
	 */
	public static function sunucu_govdesi( $branch_id, $masa, $order_id, array $kalemler, array $not_trler, $dil ) {
		$p = self::siparis_govdesi( $branch_id, $masa, $order_id, $kalemler );
		if ( null === $p ) {
			return null;
		}
		unset( $p['callId'] );

		foreach ( $p['items'] as $i => $satir ) {
			$tr = isset( $not_trler[ $i ] ) ? trim( (string) $not_trler[ $i ] ) : '';
			if ( '' !== $tr && isset( $satir['not'] ) ) {
				$p['items'][ $i ]['notTr'] = mb_substr( $tr, 0, 280 );
			}
		}

		$dil = strtolower( trim( (string) $dil ) );
		if ( preg_match( '/^[a-z]{2,3}(-[a-z]{2,4})?$/', $dil ) ) {
			$p['notDili'] = $dil;
		}

		return $p;
	}

	/**
	 * Sözleşmedeki sunucu çağrı kimliği: calls/qr_<branchId>_<wpOrderId>_c.
	 *
	 * @param string $branch_id Şube.
	 * @param string $order_id  WP sipariş kimliği.
	 * @return string
	 */
	public static function sunucu_cagri_id( $branch_id, $order_id ) {
		$wp = self::wp_order_id( $order_id );
		if ( '' === (string) $branch_id || '' === $wp ) {
			return '';
		}

		return 'qr_' . $branch_id . '_' . $wp . '_c';
	}

	/**
	 * Siparişin çağrı kimliğini ve masasını saklar (durum/uzlaştırma callStatus'u bununla sorar).
	 *
	 * @param string $order_id WP sipariş kimliği.
	 * @param string $call_id  createQrOrder'ın döndürdüğü callId.
	 * @param string $masa     Masa.
	 * @return void
	 */
	public static function cagri_kaydet( $order_id, $call_id, $masa ) {
		set_transient( self::CAGRI_ONEK . md5( (string) $order_id ), array( 'c' => (string) $call_id, 'm' => (string) $masa ), self::CAGRI_TTL );
		if ( class_exists( 'QMO_Baglanti' ) ) {
			QMO_Baglanti::cagri_sahibi_yaz( $call_id, $masa );
		}
	}

	/**
	 * Siparişin kayıtlı çağrısı.
	 *
	 * @param string $order_id WP sipariş kimliği.
	 * @return array{call_id:string,masa:string}|null
	 */
	public static function cagri_kaydi( $order_id ) {
		$k = get_transient( self::CAGRI_ONEK . md5( (string) $order_id ) );
		if ( ! is_array( $k ) || empty( $k['c'] ) ) {
			return null;
		}
		$id = preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $k['c'] );

		return '' === $id ? null : array( 'call_id' => $id, 'masa' => isset( $k['m'] ) ? (string) $k['m'] : '' );
	}

	/**
	 * Servis hesabısız sipariş: createQrOrder (callId'siz) eşzamanlı.
	 *
	 * Ağ hatasında sipariş sunucuda yazılmış olabilir: sözleşmedeki çağrı kimliği callStatus
	 * ile sorulur (eski yoldaki call_oku kurtarmasının karşılığı). Başarısızlıkta yönetici
	 * uyarısı yazılır; 409 akis-kapali'de hiçbir belge yazılmamıştır.
	 *
	 * Veritabanı: dış istekler sürerken bağlantı bırakılır; gereken option'lar önceden
	 * okunur (çalışma zamanı önbelleğinde kalır).
	 *
	 * @param string $order_id  WP sipariş kimliği.
	 * @param string $masa      Masa.
	 * @param array  $temiz     Temiz kalemler.
	 * @param array  $not_trler Kalem sırası → Türkçe not.
	 * @param string $dil       Not dili.
	 * @return array{ok:bool,call_id:string,kod:int,sunucu_kod:string}
	 */
	public static function sunucu_siparisi( $order_id, $masa, array $temiz, array $not_trler, $dil ) {
		$sonuc  = array( 'ok' => false, 'call_id' => '', 'kod' => -1, 'sunucu_kod' => '' );
		$branch = class_exists( 'QMO_Firestore' ) ? QMO_Firestore::branch_id() : '';
		$kalem  = self::kalemleri_hazirla( $temiz );
		$p      = null === $kalem ? null : self::sunucu_govdesi( $branch, $masa, $order_id, $kalem, $not_trler, $dil );
		if ( null === $p ) {
			self::uyari_ekle(
				'siparis-yerel',
				'QR siparişi QR Servis\'e iletilemedi: şube kimliği, masa, ürün kimliği ya da birim fiyat çözülemedi. Müşteriye hata gösterildi.'
			);
			$sonuc['sunucu_kod'] = 'yerel';
			return $sonuc;
		}

		$anahtar = self::anahtar( 'qr' );
		self::fonksiyon_url( 'createQrOrder' ); // Option'lar bağlantı açıkken önbelleğe girsin.
		QMO_Baglanti::uc_url( 'callStatus' );

		$db_kapali = function_exists( 'qmo_db_serbest_birak' ) ? qmo_db_serbest_birak() : false;

		$t_istek = self::sinirla( self::SIPARIS_TIMEOUT );
		$r       = $t_istek > 0
			? self::istek( 'createQrOrder', $p, $anahtar, $t_istek )
			: array( 'kod' => 0, 'govde' => null, 'hata' => 'butce' );
		if ( $t_istek <= 0 ) {
			self::$atlanan[] = 'siparis';
		}
		$sonuc['kod']  = (int) $r['kod'];
		$govde         = is_array( $r['govde'] ) ? $r['govde'] : array();
		$call_id       = isset( $govde['callId'] ) ? preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $govde['callId'] ) : '';
		if ( 200 === $sonuc['kod'] && '' !== $call_id ) {
			$sonuc['ok']      = true;
			$sonuc['call_id'] = $call_id;
		} elseif ( 0 === $sonuc['kod'] ) {
			// Zaman aşımı yanıttan sonra da olabilir: sunucu yazdıysa çağrı vardır.
			$beklenen = self::sunucu_cagri_id( $branch, $order_id );
			$t_durum  = self::sinirla( self::DURUM_TIMEOUT );
			$d        = ( '' === $beklenen || ! self::adim_yapilabilir( 'kurtarma' ) || $t_durum <= 0 )
				? null
				: QMO_Baglanti::cagri_durumu( $beklenen, $t_durum );
			if ( is_array( $d ) && 'siparis' === $d['tip'] && '' !== $d['durum'] && 'yok' !== $d['durum'] ) {
				$sonuc['ok']      = true;
				$sonuc['call_id'] = $beklenen;
			}
		}

		if ( function_exists( 'qmo_db_geri_baglan' ) ) {
			qmo_db_geri_baglan( $db_kapali );
		}

		if ( $sonuc['ok'] ) {
			self::cagri_kaydet( $order_id, $sonuc['call_id'], $masa );
			self::uyari_kaldir( 'siparis-akis-kapali' );
			return $sonuc;
		}

		$sonuc['sunucu_kod'] = isset( $govde['kod'] ) ? sanitize_key( (string) $govde['kod'] ) : '';
		$wp_id               = self::wp_order_id( $order_id );

		if ( 401 === $sonuc['kod'] ) {
			QMO_Baglanti::imza_hatasi_kaydet( 'createQrOrder' );
		}
		if ( 409 === $sonuc['kod'] && 'akis-kapali' === $sonuc['sunucu_kod'] ) {
			self::uyari_ekle(
				'siparis-akis-kapali',
				'QR siparişi (' . $wp_id . ') alınamadı: Uygulamada bu şubenin Sipariş akışını \'Siparişler uygulamada\' yapın. Hiçbir sipariş belgesi yazılmadı; masaya garson çağrısı gönderilmeye çalışıldı.'
			);
			return $sonuc;
		}

		// Masa ya da ürün uygulamada yok: menü+masa listesi kendiliğinden yeniden gönderilir.
		if ( in_array( $sonuc['kod'], array( 404, 422 ), true ) ) {
			self::menu_degisti();
		}

		$ek = '';
		if ( 422 === $sonuc['kod'] && ! empty( $govde['itemIdler'] ) ) {
			$ek = ' Uygulamadaki menüde karşılığı olmayan / fiyatı bozuk ürün kimlikleri: '
				. implode( ', ', array_map( 'sanitize_text_field', array_map( 'strval', (array) $govde['itemIdler'] ) ) )
				. '. Menü yeniden eşitleniyor; uyarı sürerse ürünlerin fiyatını kontrol edin.';
		}
		$neden = 0 === $sonuc['kod']
			? ( in_array( 'kurtarma', self::$atlanan, true ) || in_array( 'siparis', self::$atlanan, true )
				? 'ağ hatası / zaman aşımı; süre bütçesi bittiği için sipariş durumu doğrulanamadı (uygulamada kontrol edin)'
				: 'ağ hatası / zaman aşımı, sipariş uygulamada bulunamadı' )
			: 'HTTP ' . $sonuc['kod'] . ( '' !== $sonuc['sunucu_kod'] ? ' / ' . $sonuc['sunucu_kod'] : '' );
		self::uyari_ekle(
			'siparis-' . ( 422 === $sonuc['kod'] ? '422' : 'hata' ),
			'QR siparişi (' . $wp_id . ') QR Servis\'e iletilemedi: ' . $neden . '. Müşteriye hata gösterildi; masaya garson çağrısı gönderilmeye çalışıldı.' . $ek
		);

		return $sonuc;
	}

	/**
	 * Sipariş iletilemediğinde masaya garson çağrısı (createCall) — sipariş sessizce kaybolmasın.
	 * Sunucu aynı masa+tip için bekleyen çağrıyı tekilleştirir.
	 *
	 * @param string $masa     Masa.
	 * @param string $order_id WP sipariş kimliği (istemciKimligi tohumu).
	 * @return bool Çağrı yazıldı / zaten bekliyor.
	 */
	public static function garson_yedegi( $masa, $order_id ) {
		if ( ! class_exists( 'QMO_Baglanti' ) ) {
			return false;
		}
		$t = self::sinirla( self::YEDEK_TIMEOUT );
		if ( ! self::adim_yapilabilir( 'yedek' ) || $t <= 0 ) {
			// Bütçe bitti: istek atılmaz; yönetici garsona elle bildirsin.
			self::uyari_ekle(
				'siparis-yedek-atlandi',
				'QR siparişi (' . self::wp_order_id( $order_id ) . ') iletilemedi ve süre bütçesi bittiği için masaya garson çağrısı gönderilemedi. Masayı (' . sanitize_text_field( (string) $masa ) . ') elle kontrol edin.'
			);
			return false;
		}
		$istemci = QMO_Baglanti::istemci_kimligi( (string) $masa, 0, 'siparis-yedek|' . $order_id, 1, 0 );
		$c       = QMO_Baglanti::cagri_olustur( (string) $masa, 'garson', $istemci, $t );
		if ( is_wp_error( $c ) ) {
			return false;
		}
		QMO_Baglanti::cagri_sahibi_yaz( $c['id'], $masa );

		return true;
	}

	/* =============================================================
	   MENÜ → syncMenu
	============================================================= */

	/**
	 * Ürün kaydı kancası.
	 *
	 * @param int          $post_id Ürün.
	 * @param WP_Post|null $post    Yazı.
	 * @return void
	 */
	public static function menu_degisti_urun( $post_id, $post = null ) {
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || function_exists( 'wp_is_post_revision' ) && wp_is_post_revision( $post_id ) ) {
			return;
		}
		unset( $post );
		self::menu_degisti();
	}

	/**
	 * Silme/çöp kancaları: yalnız menü ürünü için.
	 *
	 * @param int $post_id Yazı.
	 * @return void
	 */
	public static function menu_degisti_yazi( $post_id ) {
		if ( 'rma_menu_item' === get_post_type( $post_id ) ) {
			self::menu_degisti();
		}
	}

	/**
	 * Debounce: istek başına tek planlama; WP aynı argümanlı olayı 10 dk içinde tekrar kuyruğa almaz.
	 *
	 * @return void
	 */
	public static function menu_degisti() {
		if ( self::$menu_planlandi || ! self::aktif() ) {
			return;
		}
		self::$menu_planlandi = true;

		if ( ! wp_next_scheduled( self::HOOK_MENU, array( 1 ) ) ) {
			wp_schedule_single_event( time() + 15, self::HOOK_MENU, array( 1 ) );
		}
	}

	/**
	 * Liste tabanı fiyatı (kampanya DEĞİL; kombinde paket fiyatı), TL. Çözülemezse null.
	 *
	 * @param int $id Ürün.
	 * @return float|null
	 */
	public static function taban_tl( $id ) {
		if ( class_exists( 'RMA_Kampanya' ) ) {
			$b = RMA_Kampanya::fiyat_bilgisi( $id );
			$t = $b['orijinal'];
		} else {
			$ham = get_post_meta( $id, 'rma_price', true );
			$t   = is_numeric( $ham ) ? (float) $ham : null;
		}

		return ( null === $t || $t < 0 ) ? null : (float) $t;
	}

	/**
	 * Liste tabanı, tamsayı kuruş (0..10.000.000). Çözülemezse null.
	 *
	 * @param int $id Ürün.
	 * @return int|null
	 */
	public static function fiyat_kurus( $id ) {
		$tl = self::taban_tl( $id );
		if ( null === $tl ) {
			return null;
		}
		$k = self::kurus( $tl );

		return $k <= 10000000 ? $k : null;
	}

	/**
	 * Porsiyon satır sayısı sunucu sınırında mı? (1–10, "Standart" satırı dahil.)
	 *
	 * @param int $n Satır sayısı.
	 * @return bool
	 */
	public static function porsiyon_sayisi_gecerli( $n ) {
		return $n >= 1 && $n <= self::PORSIYON_MAX;
	}

	/**
	 * Porsiyonlar: MUTLAK fiyat = liste tabanı + fark. Hata → string (neden).
	 *
	 * @param int        $id    Ürün.
	 * @param float|null $taban Taban TL.
	 * @return array|string|null Satırlar, hata nedeni ya da (porsiyon yok) null.
	 */
	public static function porsiyon_satirlari( $id, $taban ) {
		$sec = self::porsiyon_secenekleri( $id );
		if ( empty( $sec ) ) {
			return null;
		}
		if ( ! self::porsiyon_sayisi_gecerli( count( $sec ) ) ) {
			return 'porsiyon sayısı ' . self::PORSIYON_MAX . '\'u aşıyor (Standart satırı dahil)';
		}
		$out   = array();
		$gorul = array();
		foreach ( $sec as $o ) {
			$ad = mb_substr( trim( $o['id'] ), 0, 60 );
			$k  = self::anahtar_norm( $ad );
			if ( '' === $ad || isset( $gorul[ $k ] ) ) {
				return 'porsiyon adı boş ya da yinelenen: ' . $ad;
			}
			$gorul[ $k ] = true;
			$kurus       = self::kurus( (float) $taban + $o['fark'] );
			if ( $kurus < 0 ) {
				return 'porsiyon fiyatı negatif: ' . $ad;
			}
			if ( $kurus > 10000000 ) {
				return 'porsiyon fiyatı sınırı aşıyor: ' . $ad;
			}
			$out[] = array( 'id' => $ad, 'ad' => $ad, 'fiyatKurus' => $kurus );
		}

		return $out;
	}

	/**
	 * Ekstralar: ürüne bağlı listeler + manuel satırların birleşimi. Aynı ad (harf duyarsız)
	 * farklı fiyatla ikinci kez geçerse hata nedeni döner.
	 *
	 * @param int $id Ürün.
	 * @return array|string|null Satırlar, hata nedeni ya da (ekstra yok) null.
	 */
	public static function ekstra_satirlari( $id ) {
		if ( ! class_exists( 'RMA_Ekstra' ) ) {
			return null;
		}
		$out = array();
		$idx = array();
		foreach ( RMA_Ekstra::gruplar( $id ) as $g ) {
			foreach ( (array) ( isset( $g['urunler'] ) ? $g['urunler'] : array() ) as $u ) {
				$ad = mb_substr( trim( isset( $u['ad'] ) ? (string) $u['ad'] : '' ), 0, 60 );
				if ( '' === $ad ) {
					continue;
				}
				$kurus = self::kurus( isset( $u['fiyat'] ) ? $u['fiyat'] : 0 );
				if ( $kurus < 0 || $kurus > 10000000 ) {
					return 'ekstra fiyatı geçersiz: ' . $ad;
				}
				$k = self::anahtar_norm( $ad );
				if ( isset( $idx[ $k ] ) ) {
					if ( $out[ $idx[ $k ] ]['fiyatKurus'] !== $kurus ) {
						return 'aynı ekstra adı farklı fiyatlarla: ' . $ad;
					}
					continue;
				}
				$idx[ $k ] = count( $out );
				$out[]     = array( 'id' => $ad, 'ad' => $ad, 'fiyatKurus' => $kurus );
			}
		}
		if ( empty( $out ) ) {
			return null;
		}

		return count( $out ) > 30 ? 'ekstra sayısı 30\'u aşıyor' : $out;
	}

	/**
	 * Tam menü kalemleri. Gönderilemeyenler (satılmaz) nedenleriyle ayrıca döner.
	 *
	 * @return array{items:array,atlanan:array<int,string>}
	 */
	public static function menu_kalemleri() {
		$yazilar = get_posts(
			array(
				'post_type'      => 'rma_menu_item',
				'post_status'    => array( 'publish', 'draft', 'pending', 'private' ),
				'posts_per_page' => self::MENU_MAX + 1,
				'orderby'        => 'menu_order',
				'order'          => 'ASC',
				'no_found_rows'  => true,
			)
		);

		$items   = array();
		$atlanan = array();

		foreach ( (array) $yazilar as $y ) {
			$id    = (int) $y->ID;
			$ad    = trim( html_entity_decode( wp_strip_all_tags( (string) $y->post_title ), ENT_QUOTES, 'UTF-8' ) );
			$kurus = self::fiyat_kurus( $id );
			$ist   = class_exists( 'RMA_Istasyon' ) ? RMA_Istasyon::uygulama_istasyonu( $id ) : 'mutfak';

			if ( '' === $ad ) {
				$atlanan[ $id ] = 'adsız';
				continue;
			}
			if ( null === $kurus ) {
				$atlanan[ $id ] = 'fiyat sayı değil';
				continue;
			}
			$porsiyonlar = self::porsiyon_satirlari( $id, self::taban_tl( $id ) );
			if ( is_string( $porsiyonlar ) ) {
				$atlanan[ $id ] = $porsiyonlar;
				continue;
			}
			$ekstralar = self::ekstra_satirlari( $id );
			if ( is_string( $ekstralar ) ) {
				$atlanan[ $id ] = $ekstralar;
				continue;
			}

			$kategori = 'Diğer';
			$terimler = get_the_terms( $id, 'rma_category' );
			if ( is_array( $terimler ) && ! empty( $terimler ) ) {
				$ilk = reset( $terimler );
				if ( ! empty( $ilk->name ) ) {
					$kategori = mb_substr( html_entity_decode( (string) $ilk->name, ENT_QUOTES, 'UTF-8' ), 0, 60 );
				}
			}

			$satir = array(
				'id'         => $id,
				'ad'         => mb_substr( $ad, 0, 120 ),
				'fiyatKurus' => $kurus,
				'istasyon'   => $ist,
				'kategori'   => $kategori,
				'aktif'      => 'publish' === $y->post_status,
				'sira'       => (int) $y->menu_order,
				'wpTukendi'  => class_exists( 'RMA_Tukendi' ) && RMA_Tukendi::urun_tukendi( $id ),
			);
			if ( ! empty( $porsiyonlar ) ) {
				$satir['porsiyonlar'] = $porsiyonlar;
			}
			if ( ! empty( $ekstralar ) ) {
				$satir['ekstralar'] = $ekstralar;
				$satir['ekstraMaks'] = class_exists( 'RMA_Ekstra' ) ? (int) RMA_Ekstra::AZAMI_SECIM : count( $ekstralar );
			}
			if ( ! empty( $y->post_modified_gmt ) && '0000-00-00 00:00:00' !== $y->post_modified_gmt ) {
				$ts = strtotime( $y->post_modified_gmt . ' UTC' );
				if ( $ts ) {
					$satir['wpUpdatedAt'] = gmdate( 'Y-m-d\TH:i:s\Z', $ts );
				}
			}
			$items[] = $satir;
		}

		return array( 'items' => $items, 'atlanan' => $atlanan );
	}

	/**
	 * Meta değişimi kancası: yalnız menüyü etkileyen anahtarlar ve menü ürünleri.
	 *
	 * @param mixed $meta_id  Meta kimliği.
	 * @param int   $post_id  Yazı.
	 * @param mixed $meta_key Anahtar.
	 * @param mixed $deger    Değer (kullanılmaz).
	 * @return void
	 */
	public static function meta_degisti( $meta_id, $post_id, $meta_key = '', $deger = null ) {
		unset( $meta_id, $deger );
		if ( ! in_array( $meta_key, self::TETIK_META, true ) ) {
			return;
		}
		if ( 'rma_menu_item' === get_post_type( $post_id ) ) {
			self::menu_degisti();
		}
	}

	/**
	 * syncMenu isteği (cron). $deneme = bu deneme no.
	 *
	 * @param int $deneme Deneme no.
	 * @return void
	 */
	public static function menu_senkron_calistir( $deneme = 1 ) {
		if ( ! self::aktif() ) {
			return;
		}
		$deneme  = max( 1, (int) $deneme );
		$anahtar = self::anahtar( 'menu' );
		$branch  = class_exists( 'QMO_Firestore' ) ? QMO_Firestore::branch_id() : '';
		if ( '' === $anahtar || '' === $branch ) {
			self::uyari_ekle( 'menu-anahtar', 'Menü senkronu yapılamadı: menü siteKey\'i ya da şube kimliği tanımlı değil.' );
			return;
		}

		$m = self::menu_kalemleri();
		if ( count( $m['items'] ) > self::MENU_MAX ) {
			self::uyari_ekle( 'menu-hata', 'Menü senkronu yapılamadı: ' . self::MENU_MAX . ' üründen fazla ürün var.' );
			return;
		}
		if ( empty( $m['items'] ) ) {
			// Geçici bir DB hatası tüm menüyü pasifleştirmesin.
			self::uyari_ekle( 'menu-hata', 'Menü senkronu atlandı: gönderilecek (fiyatlı) ürün yok.' );
			return;
		}

		$masa    = self::masalar_hazirla( self::masalari_oku() );
		if ( $masa['uyarilar'] ) {
			self::uyari_ekle( 'menu-masa', 'Masa senkronu: ' . implode( ' · ', array_slice( $masa['uyarilar'], 0, 10 ) ) . ( count( $masa['uyarilar'] ) > 10 ? ' …' : '' ) );
		} else {
			self::uyari_kaldir( 'menu-masa' );
		}

		$r     = self::istek( 'syncMenu', array_merge( array( 'branchId' => $branch, 'items' => $m['items'] ), $masa['alan'] ), $anahtar );
		$sinif = self::siniflandir( $r['kod'] );

		if ( 'tekrar' === $sinif && $deneme < self::MAX_DENEME ) {
			wp_schedule_single_event(
				time() + self::tekrar_gecikmesi( $r['kod'], $deneme ),
				self::HOOK_MENU,
				array( $deneme + 1 )
			);
			return;
		}
		if ( 'tamam' !== $sinif ) {
			self::uyari_ekle( 'menu-hata', 'Menü senkronu başarısız (HTTP ' . $r['kod'] . ( 'tekrar' === $sinif ? ', denemeler tükendi' : '' ) . '). Günlük senkron yeniden dener.' );
			return;
		}

		self::uyari_kaldir( 'menu-hata' );
		self::uyari_kaldir( 'menu-anahtar' );

		// Sunucunun masa raporu (yalnız `masalar` gönderildiyse).
		self::uyari_kaldir( 'menu-masa-sunucu' );
		if ( is_array( $r['govde'] ) && isset( $r['govde']['masalar'] ) && is_array( $r['govde']['masalar'] ) ) {
			$mr = $r['govde']['masalar'];
			if ( isset( $mr['atlandi'] ) ) {
				self::uyari_ekle( 'menu-masa-sunucu', 'Sunucu masa eşitlemesini ATLADI (' . sanitize_text_field( (string) $mr['atlandi'] ) . '). Boş liste onaysız geldi ve şubede aktif WP masası var; masalar değişmedi.' );
			} elseif ( ! empty( $mr['atlanan'] ) ) {
				$l = array();
				foreach ( array_slice( (array) $mr['atlanan'], 0, 10 ) as $a ) {
					$l[] = ( isset( $a['slug'] ) ? sanitize_text_field( (string) $a['slug'] ) : '?' ) . ' (' . ( isset( $a['neden'] ) ? sanitize_text_field( (string) $a['neden'] ) : '?' ) . ')';
				}
				self::uyari_ekle( 'menu-masa-sunucu', 'Sunucu bazı masaları atladı: ' . implode( ', ', $l ) );
			}
		}

		$mesaj = array();
		if ( is_array( $r['govde'] ) && ! empty( $r['govde']['atlanan'] ) ) {
			foreach ( (array) $r['govde']['atlanan'] as $a ) {
				$mesaj[] = ( isset( $a['id'] ) ? $a['id'] : '?' ) . ' (' . ( isset( $a['neden'] ) ? sanitize_text_field( (string) $a['neden'] ) : '?' ) . ')';
			}
		}
		if ( ! empty( $m['atlanan'] ) ) {
			$yerel = array();
			foreach ( array_slice( $m['atlanan'], 0, 20, true ) as $uid => $neden ) {
				$yerel[] = $uid . ' (' . $neden . ')';
			}
			$mesaj[] = 'WP\'de elenip hiç gönderilmeyen ürünler: ' . implode( ', ', $yerel ) . ( count( $m['atlanan'] ) > 20 ? ' …' : '' );
		}
		if ( $mesaj ) {
			self::uyari_ekle( 'menu-atlanan', 'Menü senkronunda satılamayan ürünler var: ' . implode( '; ', $mesaj ) . '. Fiyat sayı, porsiyon fiyatı ≥ 0 olsun; aynı ekstra adı iki listede farklı fiyatla olmasın.' );
		} else {
			self::uyari_kaldir( 'menu-atlanan' );
		}
	}

	/**
	 * Günlük tam senkron (deneme sayacı sıfırdan).
	 *
	 * @return void
	 */
	public static function menu_senkron_gunluk() {
		self::menu_senkron_calistir( 1 );
	}

	/* =============================================================
	   menuStatus — uygulamadaki (etkin) tükendi listesini ÇEK
	============================================================= */

	/** @var array|null İstek içi önbellek: id => true. */
	private static $status_bellek = null;

	/**
	 * `X-QRS-Signature` (menuStatus): t=<unix>,v1=<hex HMAC(siteKey, "<t>.menuStatus:<branchId>")>.
	 *
	 * @param string   $branch_id Şube.
	 * @param string   $anahtar   MENÜ siteKey'i.
	 * @param int|null $t         Unix saniye (test için).
	 * @return string
	 */
	public static function status_imza_basligi( $branch_id, $anahtar, $t = null ) {
		if ( class_exists( 'QMO_Baglanti' ) ) {
			return QMO_Baglanti::status_imza_basligi( $branch_id, $anahtar, $t );
		}
		$t = null === $t ? time() : (int) $t;

		return 't=' . $t . ',v1=' . hash_hmac( 'sha256', $t . '.menuStatus:' . $branch_id, $anahtar );
	}

	/**
	 * menuStatus GET isteği (5 sn). Başarısızsa null.
	 *
	 * @param string $branch_id Şube.
	 * @param string $anahtar   Menü siteKey'i.
	 * @return array|null {tukendiItemIds:[], surum:int}
	 */
	public static function status_cek( $branch_id, $anahtar ) {
		$url = self::fonksiyon_url( 'menuStatus' );
		if ( '' === $url ) {
			return null;
		}
		$yan = wp_remote_get(
			add_query_arg( 'branchId', rawurlencode( $branch_id ), $url ),
			array(
				'timeout' => 5,
				'headers' => array( 'X-QRS-Signature' => self::status_imza_basligi( $branch_id, $anahtar ) ),
			)
		);
		if ( is_wp_error( $yan ) || 200 !== (int) wp_remote_retrieve_response_code( $yan ) ) {
			return null;
		}
		$g = json_decode( wp_remote_retrieve_body( $yan ), true );
		if ( ! is_array( $g ) || empty( $g['ok'] ) || ! isset( $g['surum'] ) || ! isset( $g['tukendiItemIds'] ) || ! is_array( $g['tukendiItemIds'] ) ) {
			return null;
		}

		return $g;
	}

	/**
	 * Uygulamadaki tükendi kümesi (id => true). Kapalı / anahtarsız / hata → boş (FAIL-OPEN).
	 *
	 * 60 sn transient; `surum` değişmediyse liste yeniden işlenmez (önceki işlenmiş küme
	 * kullanılır). Küme değişince menü HTML önbelleği tazelenir.
	 *
	 * @return array<int,bool>
	 */
	public static function tukendi_kumesi() {
		if ( null !== self::$status_bellek ) {
			return self::$status_bellek;
		}
		self::$status_bellek = array();

		if ( ! self::aktif() ) {
			return self::$status_bellek;
		}
		$branch  = class_exists( 'QMO_Firestore' ) ? QMO_Firestore::branch_id() : '';
		$anahtar = self::anahtar( 'menu' );
		if ( '' === $branch || '' === $anahtar ) {
			return self::$status_bellek;
		}

		$tkey = 'qrs_menu_status_' . $branch;
		$onb  = get_transient( $tkey );
		if ( is_array( $onb ) && isset( $onb['set'] ) ) {
			self::$status_bellek = (array) $onb['set'];
			return self::$status_bellek;
		}
		if ( false !== get_transient( 'qrs_menu_status_hata_' . $branch ) ) {
			return self::$status_bellek; // Yakın zamanda hata: menüyü açık bırak, tekrar vurma.
		}

		$g = self::status_cek( $branch, $anahtar );
		if ( null === $g ) {
			set_transient( 'qrs_menu_status_hata_' . $branch, 1, self::STATUS_HATA_TTL );
			return self::$status_bellek;
		}

		$surum = (int) $g['surum'];
		$son   = get_option( self::OPT_STATUS, array() );
		if ( is_array( $son ) && isset( $son['surum'], $son['set'] ) && (int) $son['surum'] === $surum ) {
			$kume = (array) $son['set']; // Aynı sürüm: yeniden işleme yok.
		} else {
			$kume = array();
			foreach ( $g['tukendiItemIds'] as $v ) {
				$n = (int) $v;
				if ( $n > 0 ) {
					$kume[ $n ] = true;
				}
			}
			update_option( self::OPT_STATUS, array( 'surum' => $surum, 'set' => $kume ), false );
			if ( ! is_array( $son ) || ! isset( $son['set'] ) || array_keys( (array) $son['set'] ) !== array_keys( $kume ) ) {
				self::menu_onbellegini_tazele();
			}
		}

		set_transient( $tkey, array( 'surum' => $surum, 'set' => $kume ), self::STATUS_TTL );
		self::$status_bellek = $kume;

		return $kume;
	}

	/**
	 * Menü HTML önbelleğini geçersiz kıl (tükendi listesi değişti).
	 *
	 * @return void
	 */
	private static function menu_onbellegini_tazele() {
		if ( class_exists( 'Restaurant_Menu_Automation' ) && method_exists( 'Restaurant_Menu_Automation', 'get_instance' ) ) {
			Restaurant_Menu_Automation::get_instance()->bump_cache_version();
		}
	}

	/**
	 * Ürün uygulamada tükendi mi? (WP meta'sını İÇERMEZ; bkz. RMA_Tukendi::urun_tukendi_etkin.)
	 *
	 * @param int $post_id Ürün.
	 * @return bool
	 */
	public static function uygulamada_tukendi( $post_id ) {
		$k = self::tukendi_kumesi();

		return ! empty( $k[ (int) $post_id ] );
	}

	/** Test için istek içi önbelleği sıfırlar. */
	public static function status_bellegini_sifirla() {
		self::$status_bellek = null;
	}

	/* =============================================================
	   MASA KONTROLÜ (yalnız WP tarafı; Firestore'a okuma/yazma YOK)
	============================================================= */

	/**
	 * WP masa satırlarını okur (Masa kontrolü ile AYNI kaynak: QMO_Masalar::hepsi()).
	 *
	 * @return array|string Satırlar; 'yok' (masa modülü/tablosu yok → alan gönderilmez) ya da 'hata' (DB hatası).
	 */
	public static function masalari_oku() {
		$enjekte = apply_filters( 'qmo_siparis_akisi_masalar', null );
		if ( is_array( $enjekte ) ) {
			return $enjekte;
		}
		if ( ! class_exists( 'QMO_Masalar' ) || ! QMO_Masalar::tablo_var_mi() ) {
			return 'yok';
		}
		$satirlar = QMO_Masalar::hepsi();
		global $wpdb;
		if ( is_object( $wpdb ) && ! empty( $wpdb->last_error ) ) {
			return 'hata';
		}

		return (array) $satirlar;
	}

	/**
	 * syncMenu `masalar` alanı. Saf: okunan satırlar → gövdeye eklenecek alanlar + uyarılar.
	 *
	 * - slug `^[a-z0-9-]{1,64}$`; uymayan / yinelenen slug gönderilmez (uyarı).
	 * - Liste yalnızca WP'de GERÇEKTEN masa yoksa boş gider ve `masalarBosOnay:true` ile.
	 *   Masa var ama hiçbiri geçerli değilse ya da okunamadıysa `masalar` HİÇ gönderilmez
	 *   (sunucu masalara dokunmaz) — boş liste tüm WP masalarını pasifleştirirdi.
	 * - 300'den fazla geçerli masa: alan gönderilmez (sunucu 400 verir ve ürünleri de yazmaz).
	 *
	 * @param array|string $satirlar masalari_oku() sonucu.
	 * @return array{alan:array,uyarilar:string[]}
	 */
	public static function masalar_hazirla( $satirlar ) {
		if ( 'yok' === $satirlar ) {
			return array( 'alan' => array(), 'uyarilar' => array() );
		}
		if ( ! is_array( $satirlar ) ) {
			return array( 'alan' => array(), 'uyarilar' => array( 'Masa listesi okunamadı (veritabanı hatası); masalar bu senkronda gönderilmedi, uygulamadaki masalar değişmedi.' ) );
		}
		if ( empty( $satirlar ) ) {
			return array( 'alan' => array( 'masalar' => array(), 'masalarBosOnay' => true ), 'uyarilar' => array() );
		}

		$liste    = array();
		$uyarilar = array();
		$gorulen  = array();
		foreach ( $satirlar as $m ) {
			$m    = (object) $m;
			$slug = isset( $m->table_slug ) ? (string) $m->table_slug : '';
			$ad   = trim( wp_strip_all_tags( (string) ( isset( $m->table_name ) ? $m->table_name : '' ) ) );
			if ( 1 !== preg_match( '/^[a-z0-9-]{1,64}$/D', $slug ) ) {
				$uyarilar[] = 'Slug deseni geçersiz, gönderilmedi: "' . $slug . '" (' . $ad . ')';
				continue;
			}
			if ( isset( $gorulen[ $slug ] ) ) {
				$uyarilar[] = 'Yinelenen slug, gönderilmedi: ' . $slug;
				continue;
			}
			$gorulen[ $slug ] = true;
			$ad               = mb_substr( $ad, 0, 60 );
			$liste[]          = array( 'slug' => $slug, 'ad' => '' !== $ad ? $ad : $slug );
		}

		if ( count( $liste ) > self::MASA_MAX ) {
			$uyarilar[] = 'Masa sayısı ' . self::MASA_MAX . '\'ü aşıyor (' . count( $liste ) . '); masalar bu senkronda gönderilmedi.';
			return array( 'alan' => array(), 'uyarilar' => $uyarilar );
		}
		if ( empty( $liste ) ) {
			$uyarilar[] = 'WP\'de masa var ama hiçbiri geçerli slug taşımıyor; boş liste GÖNDERİLMEDİ (uygulamadaki masalar değişmedi).';
			return array( 'alan' => array(), 'uyarilar' => $uyarilar );
		}

		return array( 'alan' => array( 'masalar' => $liste ), 'uyarilar' => $uyarilar );
	}

	/**
	 * createQrOrder `masaNo` raporu. Saf: masa satırları → rapor.
	 *
	 * @param array $masalar Satırlar: table_name, table_slug.
	 * @return array{satirlar:array,uyarilar:string[]}
	 */
	public static function masa_raporu( array $masalar ) {
		$satirlar = array();
		$uyarilar = array();
		$gorulen  = array();

		foreach ( $masalar as $m ) {
			$m    = (object) $m;
			$slug = (string) ( isset( $m->table_slug ) ? $m->table_slug : '' );
			$ad   = (string) ( isset( $m->table_name ) ? $m->table_name : '' );
			$satirlar[] = array( 'ad' => $ad, 'masaNo' => $slug );

			$k = self::anahtar_norm( $slug );
			if ( '' === $slug ) {
				$uyarilar[] = 'Slug\'ı boş masa: ' . $ad;
			} elseif ( isset( $gorulen[ $k ] ) ) {
				$uyarilar[] = 'Yinelenen masaNo (şubede tek masayla eşleşmeli): ' . $slug;
			}
			$gorulen[ $k ] = true;
		}
		if ( empty( $satirlar ) ) {
			$uyarilar[] = 'WP\'de kayıtlı masa yok.';
		}

		return array( 'satirlar' => $satirlar, 'uyarilar' => $uyarilar );
	}

	/* =============================================================
	   YÖNETİCİ UYARILARI
	============================================================= */

	/**
	 * Uyarı ekler; aynı tipteki eski uyarının yerini alır. Son 20 tutulur. autoload=no.
	 *
	 * @param string $tip   Anahtar.
	 * @param string $mesaj Metin.
	 * @return void
	 */
	public static function uyari_ekle( $tip, $mesaj ) {
		$liste = (array) get_option( self::OPT_UYARI, array() );
		unset( $liste[ $tip ] );
		$liste[ $tip ] = array( 'mesaj' => (string) $mesaj, 'zaman' => time() );
		$liste         = array_slice( $liste, -20, 20, true );
		update_option( self::OPT_UYARI, $liste, false );
	}

	/**
	 * Uyarıyı kaldırır.
	 *
	 * @param string $tip Anahtar.
	 * @return void
	 */
	public static function uyari_kaldir( $tip ) {
		$liste = (array) get_option( self::OPT_UYARI, array() );
		if ( isset( $liste[ $tip ] ) ) {
			unset( $liste[ $tip ] );
			update_option( self::OPT_UYARI, $liste, false );
		}
	}

	/**
	 * Yönetici bildirimi.
	 *
	 * @return void
	 */
	public static function uyari_goster() {
		$yetki = class_exists( 'QRMS_Admin' ) ? QRMS_Admin::CAPABILITY : 'manage_options';
		if ( ! current_user_can( $yetki ) ) {
			return;
		}
		$liste = (array) get_option( self::OPT_UYARI, array() );
		if ( empty( $liste ) ) {
			return;
		}

		echo '<div class="notice notice-warning"><p><strong>QR Servis sipariş akışı:</strong></p><ul style="list-style:disc;margin-left:1.5em">';
		foreach ( $liste as $u ) {
			echo '<li>' . esc_html( (string) $u['mesaj'] ) . '</li>';
		}
		echo '</ul><p><a class="button" href="' . esc_url(
			wp_nonce_url( admin_url( 'admin-post.php?action=qmo_siparis_akisi_uyari_temizle' ), 'qmo_siparis_akisi_uyari_temizle' )
		) . '">Uyarıları temizle</a></p></div>';
	}

	/**
	 * `admin_post_qmo_siparis_akisi_uyari_temizle`.
	 *
	 * @return void
	 */
	public static function uyari_temizle() {
		self::yetki_kontrol( 'qmo_siparis_akisi_uyari_temizle' );
		delete_option( self::OPT_UYARI );
		self::geri_don( 'temizlendi' );
	}

	/* =============================================================
	   AYAR EKRANI (Diğer Ayarlar › bölüm)
	============================================================= */

	/**
	 * @param string $nonce_eylem Nonce eylemi.
	 * @return void
	 */
	private static function yetki_kontrol( $nonce_eylem ) {
		check_admin_referer( $nonce_eylem );
		$yetki = class_exists( 'QRMS_Admin' ) ? QRMS_Admin::CAPABILITY : 'manage_options';
		if ( ! current_user_can( $yetki ) ) {
			wp_die( esc_html__( 'Bu işlem için yetkiniz yok.', 'qrms' ), '', array( 'response' => 403 ) );
		}
	}

	/**
	 * @param string $mesaj Durum kodu.
	 * @return void
	 */
	private static function geri_don( $mesaj ) {
		wp_safe_redirect(
			add_query_arg(
				array( 'page' => 'qrms-rm-diger', 'sa_msg' => $mesaj ),
				admin_url( 'admin.php' )
			) . '#rma-siparis-akisi'
		);
		exit;
	}

	/**
	 * `admin_post_qmo_siparis_akisi_kaydet`.
	 *
	 * @return void
	 */
	public static function ayar_kaydet() {
		self::yetki_kontrol( 'qmo_siparis_akisi_kaydet' );

		$once  = self::aktif();
		$aktif = ( isset( $_POST['qmo_siparis_akisi'] ) && 1 === (int) $_POST['qmo_siparis_akisi'] ) ? 1 : 0;
		update_option( self::OPT_AKTIF, $aktif, false );

		// Boş bırakılan anahtar alanı mevcut değeri korur; "sil" kutusu temizler.
		foreach ( array( 'qr' => self::OPT_QR_KEY, 'menu' => self::OPT_MENU_KEY ) as $tur => $opt ) {
			if ( ! empty( $_POST[ 'qmo_sil_' . $tur . '_key' ] ) ) {
				delete_option( $opt );
				continue;
			}
			$yeni = isset( $_POST[ 'qmo_' . $tur . '_key' ] ) ? trim( sanitize_text_field( wp_unslash( $_POST[ 'qmo_' . $tur . '_key' ] ) ) ) : '';
			if ( '' !== $yeni && preg_match( '/^[A-Fa-f0-9]{32,128}$/', $yeni ) ) {
				update_option( $opt, $yeni, false );
			}
		}

		$degisen = 0;
		if ( isset( $_POST['qmo_istasyon'] ) && is_array( $_POST['qmo_istasyon'] ) && class_exists( 'RMA_Istasyon' ) ) {
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- kategorileri_yaz() izin listesiyle temizler.
			$degisen = RMA_Istasyon::kategorileri_yaz( wp_unslash( $_POST['qmo_istasyon'] ) );
		}

		// Menü ve masalar uygulamaya hemen gider: beklenirse arada verilen sipariş "masa bulunamadı" ile düşer.
		if ( $aktif && ( ! $once || $degisen ) ) {
			self::menu_senkron_calistir( 1 );
		}
		if ( ! $aktif ) {
			wp_clear_scheduled_hook( self::HOOK_MENU_GUNLUK );
		}

		self::geri_don( 'kaydedildi' );
	}

	/**
	 * "Menüyü şimdi eşitle".
	 *
	 * @return void
	 */
	public static function elle_esitle() {
		self::yetki_kontrol( 'qmo_siparis_akisi_esitle' );
		if ( self::aktif() ) {
			self::menu_senkron_calistir( 1 );
		}
		$u = (array) get_option( self::OPT_UYARI, array() );
		self::geri_don( isset( $u['menu-hata'] ) || isset( $u['menu-anahtar'] ) || wp_next_scheduled( self::HOOK_MENU, array( 2 ) ) ? 'esitleme-hata' : 'esitleme' );
	}

	/**
	 * "Masa kontrolü": WP masalarını okur, raporu kullanıcıya özel kısa ömürlü transient'e yazar.
	 *
	 * @return void
	 */
	public static function masa_kontrol() {
		self::yetki_kontrol( 'qmo_siparis_akisi_masa_kontrol' );

		$masalar = array();
		if ( class_exists( 'QMO_Masalar' ) && QMO_Masalar::tablo_var_mi() ) {
			$masalar = QMO_Masalar::hepsi();
		}
		set_transient( 'qmo_sa_masa_rapor_' . get_current_user_id(), self::masa_raporu( (array) $masalar ), 300 );

		self::geri_don( 'masa' );
	}

	/**
	 * Masa raporunu basar (varsa).
	 *
	 * @return void
	 */
	private static function render_masa_raporu() {
		$r = get_transient( 'qmo_sa_masa_rapor_' . get_current_user_id() );
		if ( ! is_array( $r ) ) {
			return;
		}
		$branch = class_exists( 'QMO_Firestore' ) ? QMO_Firestore::branch_id() : '';
		echo '<h3>Masa kontrolü</h3>';
		echo '<p class="description">Bu rapor yalnızca WP tarafını gösterir; uygulamadaki <code>tables</code> koleksiyonuyla karşılaştırma bu ekrandan yapılamaz (Firestore\'a okuma/yazma yok). QR siparişinde <code>createQrOrder</code>\'a <code>masaNo</code> olarak aşağıdaki <strong>slug</strong> gönderilir (<code>tableId</code> gönderilmez); şubedeki uygulama masasıyla <strong>tek masaya</strong> eşleşmelidir (sunucu metin/sayı dener). Şube: <code>' . esc_html( $branch ) . '</code>.</p>';
		if ( ! empty( $r['uyarilar'] ) ) {
			echo '<div class="notice notice-warning inline"><ul style="list-style:disc;margin-left:1.5em">';
			foreach ( $r['uyarilar'] as $u ) {
				echo '<li>' . esc_html( $u ) . '</li>';
			}
			echo '</ul></div>';
		}
		echo '<table class="widefat striped" style="max-width:520px"><thead><tr><th>Masa adı (WP)</th><th>masaNo (gönderilen)</th></tr></thead><tbody>';
		foreach ( $r['satirlar'] as $m ) {
			echo '<tr><td>' . esc_html( $m['ad'] ) . '</td><td><code>' . esc_html( $m['masaNo'] ) . '</code></td></tr>';
		}
		echo '</tbody></table>';
		if ( ! empty( $r['satirlar'] ) ) {
			echo '<p class="description">Örnek gövde parçası: <code>' . esc_html( wp_json_encode( array( 'branchId' => $branch, 'masaNo' => $r['satirlar'][0]['masaNo'] ) ) ) . '</code></p>';
		}
	}

	/**
	 * Bölümü basar.
	 *
	 * @return void
	 */
	public static function render_bolum() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$durum = isset( $_GET['sa_msg'] ) ? sanitize_key( wp_unslash( $_GET['sa_msg'] ) ) : '';
		$etiket = array(
			'kaydedildi'  => 'Ayarlar kaydedildi.',
			'esitleme'    => 'Menü ve masalar uygulamaya gönderildi.',
			'temizlendi'  => 'Uyarılar temizlendi.',
			'masa'        => 'Masa kontrolü hazır (aşağıda).',
		);
		if ( 'esitleme-hata' === $durum ) {
			echo '<div class="notice notice-error is-dismissible"><p>Menü uygulamaya gönderilemedi. Birkaç dakika sonra yeniden denenir; ayrıntı yukarıdaki uyarıda.</p></div>';
		}
		if ( isset( $etiket[ $durum ] ) ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( $etiket[ $durum ] ) . '</p></div>';
		}

		$aktif = self::aktif();
		$qr    = self::anahtar( 'qr' );
		$menu  = self::anahtar( 'menu' );
		?>
		<div class="rma-card" id="rma-siparis-akisi">
			<h2 class="rma-card-title">QR Servis Sipariş Akışı</h2>
			<p class="rma-card-desc">Müşterinin QR siparişi garsonun uygulamasına düşer; garson onaylayınca mutfak ve bar ekranına fiş açılır. Uygulamada "tükendi" işaretlenen ürün menüde de tükendi görünür.</p>
			<p class="description">Çalışması için: 1) site "Uygulamaya bağla" (Firebase &amp; Şube Ayarları) ile bağlanmış olmalı, 2) uygulamada şubenin sipariş akışı <strong>"Siparişler uygulamada"</strong> seçilmeli, 3) aşağıdaki anahtar açık olmalı. Servis hesabı dosyası gerekmez. Biri eksikse sipariş alınmaz, masaya garson çağrısı gider ve burada uyarı çıkar.</p>
			<?php
			if ( class_exists( 'QMO_Baglanti' ) && QMO_Baglanti::sa_ozellikleri_kapali() && ! $aktif ) {
				echo QMO_Baglanti::sa_gerekli_notu( 'QR sipariş (\'wp\' modu)' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- içerde kaçışlı.
			}
			?>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" autocomplete="off">
				<?php wp_nonce_field( 'qmo_siparis_akisi_kaydet' ); ?>
				<input type="hidden" name="action" value="qmo_siparis_akisi_kaydet">
				<input type="hidden" name="qmo_siparis_akisi" value="0">

				<label class="rma-check-row" for="qmo-siparis-akisi">
					<span class="rma-switch">
						<input type="checkbox" name="qmo_siparis_akisi" id="qmo-siparis-akisi" value="1" <?php checked( $aktif ); ?>>
						<span class="rma-slider"></span>
					</span>
					<span>Sipariş akışını etkinleştir</span>
				</label>

				<?php
				if ( class_exists( 'RMA_Istasyon' ) ) {
					RMA_Istasyon::kategori_tablosu();
				}
				?>

				<details class="qmo-gelismis">
				<summary><strong>Gelişmiş (elle kurulum)</strong> — siteKey'ler</summary>
				<table class="form-table" role="presentation">
					<?php
					foreach ( array(
						'qr'   => array( 'QR sipariş siteKey', $qr, 'QMO_QR_SITE_KEY' ),
						'menu' => array( 'Menü senkronu siteKey', $menu, 'QMO_MENU_SITE_KEY' ),
					) as $tur => $b ) {
						$sabit = defined( $b[2] ) && '' !== trim( (string) constant( $b[2] ) );
						?>
					<tr>
						<th scope="row"><label for="qmo-<?php echo esc_attr( $tur ); ?>-key"><?php echo esc_html( $b[0] ); ?></label></th>
						<td>
							<?php if ( $sabit ) : ?>
								<code><?php echo esc_html( self::maske( $b[1] ) ); ?></code> <span class="description">wp-config sabitinden (<?php echo esc_html( $b[2] ); ?>).</span>
							<?php else : ?>
								<input type="password" class="regular-text" name="qmo_<?php echo esc_attr( $tur ); ?>_key" id="qmo-<?php echo esc_attr( $tur ); ?>-key" value="" autocomplete="new-password" placeholder="<?php echo esc_attr( '' !== $b[1] ? self::maske( $b[1] ) : 'Tanımlı değil' ); ?>">
								<p class="description">Boş bırakırsanız mevcut anahtar korunur. Yalnızca onaltılık (hex) karakterler.</p>
								<?php if ( '' !== $b[1] ) : ?>
									<label><input type="checkbox" name="qmo_sil_<?php echo esc_attr( $tur ); ?>_key" value="1"> Kayıtlı anahtarı sil</label>
								<?php endif; ?>
							<?php endif; ?>
						</td>
					</tr>
					<?php } ?>
				</table>
				</details>

				<p class="rma-actions"><?php submit_button( 'Kaydet', 'primary', 'submit', false ); ?></p>
			</form>

			<?php if ( $aktif ) : ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( 'qmo_siparis_akisi_esitle' ); ?>
				<input type="hidden" name="action" value="qmo_siparis_akisi_esitle">
				<p class="rma-actions"><?php submit_button( 'Menüyü şimdi eşitle', 'secondary', 'submit', false ); ?></p>
				<p class="description">Her ürün/kategori/masa kaydında ve günde bir kez menünün ve masaların tamamı gönderilir. Uygulamada eksik ürün ya da masa görürseniz bu düğmeyi kullanın.</p>
			</form>
			<?php endif; ?>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( 'qmo_siparis_akisi_masa_kontrol' ); ?>
				<input type="hidden" name="action" value="qmo_siparis_akisi_masa_kontrol">
				<p class="rma-actions"><?php submit_button( 'Masa kontrolü', 'secondary', 'submit', false ); ?></p>
			</form>
			<?php self::render_masa_raporu(); ?>
		</div>
		<?php
	}
}

endif;
