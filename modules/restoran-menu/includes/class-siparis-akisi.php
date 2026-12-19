<?php
/**
 * QR Servis sipariş akışı (F5b): WP → Cloud Functions köprüsü.
 *
 * Sözleşme: mamibeyinizz/aiapp docs/F1_TASARIM.md (F2.1 syncMenu, F5a createQrOrder).
 *
 *  - createQrOrder: `calls/siparis` yazıldıktan sonra, dönen belge kimliği
 *    (callId) ile çağrılır. Müşteri beklemez (shutdown). 5xx / ağ hatası / 429'da
 *    AYNI wpOrderId ile en çok 3 deneme (ortak sayaç); 4xx'te deneme yok.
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

	/** syncMenu üst sınırı (sunucu >2000 → 400). */
	const MENU_MAX = 2000;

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
		$proje = class_exists( 'QMO_Firestore' ) ? QMO_Firestore::project_id() : '';
		if ( '' === $proje ) {
			return '';
		}
		$url = 'https://europe-west1-' . rawurlencode( $proje ) . '.cloudfunctions.net/' . $fonksiyon;

		return (string) apply_filters( 'qmo_siparis_akisi_url', $url, $fonksiyon );
	}

	/**
	 * İmzalı POST. Ağ hatasında kod = 0.
	 *
	 * @param string $fonksiyon createQrOrder | syncMenu.
	 * @param array  $payload   Gövde.
	 * @param string $anahtar   siteKey.
	 * @return array{kod:int,govde:array|null,hata:string}
	 */
	public static function istek( $fonksiyon, array $payload, $anahtar ) {
		$url = self::fonksiyon_url( $fonksiyon );
		if ( '' === $url ) {
			return array( 'kod' => -1, 'govde' => null, 'hata' => 'Firebase proje kimliği yok' );
		}

		$ham = wp_json_encode( $payload ); // İmzalanan ve gönderilen AYNI dizgi.
		$yan = wp_remote_post(
			$url,
			array(
				'timeout' => 15,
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
	 * Sözleşme gövdesi. Fiyat/ad/istasyon gönderilmez. Geçersizse null.
	 *
	 * @param string $branch_id Şube.
	 * @param string $masa      Masa no.
	 * @param string $order_id  calls belge kimliği (callId).
	 * @param array  $kalemler  Temiz kalemler (item_id, adet, not).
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
			$id = isset( $k['item_id'] ) ? (int) $k['item_id'] : 0;
			if ( $id < 1 ) {
				return null; // Çözülemeyen kalem: sunucu tüm siparişi reddeder.
			}
			$satir = array(
				'itemId' => (string) $id,
				'adet'   => max( 1, min( 50, (int) ( isset( $k['adet'] ) ? $k['adet'] : 1 ) ) ),
			);
			$not   = isset( $k['not'] ) ? trim( (string) $k['not'] ) : '';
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
		$payload = self::siparis_govdesi( $branch, $masa, $order_id, $temiz );
		if ( null === $payload ) {
			self::uyari_ekle(
				'siparis-yerel',
				'Sipariş QR Servis\'e iletilemedi: şube kimliği, masa ya da ürün kimliği eksik. Sipariş yalnızca garson çağrısı olarak düştü.'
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
			$ek = ' Menüde karşılığı olmayan / istasyonu ya da fiyatı bozuk ürün kimlikleri: '
				. implode( ', ', array_map( 'sanitize_text_field', array_map( 'strval', (array) $r['govde']['itemIdler'] ) ) )
				. '. Menü senkronunu ve ürünlerin kategori istasyonunu kontrol edin.';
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
	 * Tam menü kalemleri. Atlananlar ayrıca döner (satılmaz).
	 *
	 * @return array{items:array,atlanan:array}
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
			$ist   = class_exists( 'RMA_Istasyon' ) ? RMA_Istasyon::urun_istasyonu( $id ) : 'yok';

			if ( '' === $ad || null === $kurus || ! in_array( $ist, array( 'mutfak', 'bar' ), true ) ) {
				$atlanan[] = $id;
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
			);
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
	 * Müşterinin ödeyeceği taban birim fiyat (kampanya dahil), tamsayı kuruş. Çözülemezse null.
	 *
	 * @param int $id Ürün.
	 * @return int|null
	 */
	public static function fiyat_kurus( $id ) {
		$tl = null;
		if ( class_exists( 'RMA_Kampanya' ) ) {
			$b = RMA_Kampanya::fiyat_bilgisi( $id );
			if ( ! empty( $b['aktif'] ) && null !== $b['yeni'] ) {
				$tl = (float) $b['yeni'];
			} elseif ( null !== $b['orijinal'] ) {
				$tl = (float) $b['orijinal'];
			}
		} else {
			$ham = get_post_meta( $id, 'rma_price', true );
			$tl  = is_numeric( $ham ) ? (float) $ham : null;
		}
		if ( null === $tl || $tl < 0 ) {
			return null;
		}
		$kurus = (int) round( $tl * 100 );

		return $kurus <= 10000000 ? $kurus : null;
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
			self::uyari_ekle( 'menu-hata', 'Menü senkronu atlandı: gönderilecek (istasyonlu, fiyatlı) ürün yok.' );
			return;
		}

		$r     = self::istek( 'syncMenu', array( 'branchId' => $branch, 'items' => $m['items'] ), $anahtar );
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

		$mesaj = array();
		if ( is_array( $r['govde'] ) && ! empty( $r['govde']['atlanan'] ) ) {
			foreach ( (array) $r['govde']['atlanan'] as $a ) {
				$mesaj[] = ( isset( $a['id'] ) ? $a['id'] : '?' ) . ' (' . ( isset( $a['neden'] ) ? sanitize_text_field( (string) $a['neden'] ) : '?' ) . ')';
			}
		}
		if ( ! empty( $m['atlanan'] ) ) {
			$mesaj[] = 'istasyonu/fiyatı olmayan, hiç gönderilmeyen ürün kimlikleri: ' . implode( ', ', array_slice( $m['atlanan'], 0, 20 ) ) . ( count( $m['atlanan'] ) > 20 ? ' …' : '' );
		}
		if ( $mesaj ) {
			self::uyari_ekle( 'menu-atlanan', 'Menü senkronunda satılamayan ürünler var: ' . implode( '; ', $mesaj ) . '. Kategoriye mutfak/bar istasyonu atayın ve fiyatı sayı olarak girin.' );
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

		if ( $aktif && ! $once ) {
			wp_schedule_single_event( time() + 15, self::HOOK_MENU, array( 1 ) );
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
			wp_schedule_single_event( time() + 5, self::HOOK_MENU, array( 1 ) );
		}
		self::geri_don( 'esitleme' );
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
			'esitleme'    => 'Menü senkronu birkaç saniye içinde zamanlandı (WP-Cron çalışmalıdır).',
			'temizlendi'  => 'Uyarılar temizlendi.',
		);
		if ( isset( $etiket[ $durum ] ) ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( $etiket[ $durum ] ) . '</p></div>';
		}

		$aktif = self::aktif();
		$qr    = self::anahtar( 'qr' );
		$menu  = self::anahtar( 'menu' );
		?>
		<div class="rma-card" id="rma-siparis-akisi">
			<h2 class="rma-card-title">QR Servis Sipariş Akışı</h2>
			<p class="rma-card-desc">QR siparişlerini Mutfak/Bar/Garson uygulamasına bağlar ve menüyü uygulamayla eşitler. Kapalıyken eklenti bugünkü gibi çalışır, uygulamaya hiçbir istek gitmez. Varsayılan: kapalı. <strong>Anahtarları QR Servis yöneticisi verir; açmadan önce her iki anahtarı da girin.</strong></p>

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

				<p class="rma-actions"><?php submit_button( 'Kaydet', 'primary', 'submit', false ); ?></p>
			</form>

			<?php if ( $aktif ) : ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( 'qmo_siparis_akisi_esitle' ); ?>
				<input type="hidden" name="action" value="qmo_siparis_akisi_esitle">
				<p class="rma-actions"><?php submit_button( 'Menüyü şimdi eşitle', 'secondary', 'submit', false ); ?></p>
				<p class="description">Her ürün/kategori kaydında ve günde bir kez tam menü gönderilir. Uygulamanın satmaması için her ürünün kategorisine (ya da ürüne) Mutfak veya Bar istasyonu atanmış olmalı.</p>
			</form>
			<?php endif; ?>
		</div>
		<?php
	}
}

endif;
